<?php

namespace Tests\Feature;

use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PetPhotoTest extends TestCase
{
    // テスト専用のDBとストレージを使用する
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_photo_upload_and_owner_can_view_it(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/pets', [
            'name' => '<ポチ>', 'photo' => UploadedFile::fake()->image('original.jpg', 60, 40),
            'photo_path' => 'other/path.jpg',
        ])->assertRedirect(route('pets.index'));
        $pet = $user->pets()->firstOrFail();
        $this->assertStringStartsWith('pet-photos/', $pet->photo_path);
        $this->assertStringNotContainsString('original', $pet->photo_path);
        Storage::disk('local')->assertExists($pet->photo_path);
        $this->get('/pets')->assertSee(route('pets.photo', $pet))->assertSee('alt="&lt;ポチ&gt;の写真"', false);
        $this->get(route('pets.photo', $pet))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_photo_is_optional_and_missing_photo_or_file_returns_404(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/pets', ['name' => '写真なし'])->assertRedirect(route('pets.index'));
        $pet = $user->pets()->firstOrFail();
        $this->assertNull($pet->photo_path);
        $this->get('/pets')->assertSee('写真なし');
        $this->get(route('pets.photo', $pet))->assertNotFound();
        $pet->photo_path = 'pet-photos/missing.jpg';
        $pet->save();
        $this->get(route('pets.photo', $pet))->assertNotFound();
    }

    public function test_only_owner_can_view_photo_and_deleted_pet_returns_404(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();
        Storage::disk('local')->put('pet-photos/test.jpg', 'test-image');
        $pet = $owner->pets()->create(['name' => 'ポチ', 'photo_path' => 'pet-photos/test.jpg']);
        $this->get(route('pets.photo', $pet))->assertRedirect(route('login'));
        $this->actingAs($other)->get(route('pets.photo', $pet))->assertNotFound();
        $this->actingAs($admin)->get(route('pets.photo', $pet))->assertNotFound();
        $pet->delete();
        $this->actingAs($owner)->get(route('pets.photo', $pet))->assertNotFound();
    }

    public function test_invalid_images_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $files = [
            UploadedFile::fake()->image('large.jpg')->size(2049),
            UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->createWithContent('false.jpg', 'not an image'),
            UploadedFile::fake()->image('wide.png', 4097, 2),
            UploadedFile::fake()->image('tall.png', 2, 4097),
        ];
        foreach ($files as $file) {
            $this->from('/pets/create')->post('/pets', ['name' => 'ポチ', 'photo' => $file])
                ->assertRedirect('/pets/create')->assertSessionHasErrors('photo')->assertSessionHasInput('name', 'ポチ');
        }
        $this->assertDatabaseCount('pets', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles('pet-photos'));
    }

    public function test_png_and_webp_are_accepted(): void
    {
        $user = User::factory()->create();
        foreach (['png', 'webp'] as $extension) {
            $this->actingAs($user)->post('/pets', [
                'name' => $extension, 'photo' => UploadedFile::fake()->image('photo.'.$extension),
            ])->assertRedirect(route('pets.index'))->assertSessionHasNoErrors();
        }
        $this->assertSame(2, $user->pets()->count());
        foreach ($user->pets as $pet) {
            Storage::disk('local')->assertExists($pet->photo_path);
        }
    }

    public function test_failed_file_write_does_not_create_pet(): void
    {
        $disk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        $factory = \Mockery::mock(\Illuminate\Contracts\Filesystem\Factory::class);
        $factory->shouldReceive('disk')->with('local')->once()->andReturn($disk);
        $this->app->instance(\Illuminate\Contracts\Filesystem\Factory::class, $factory);

        $this->actingAs(User::factory()->create())->from('/pets/create')
            ->post('/pets', ['name' => 'ポチ', 'photo' => UploadedFile::fake()->image('photo.jpg')])
            ->assertRedirect('/pets/create')->assertSessionHasErrors('photo')->assertSessionHasInput('name', 'ポチ');
        $this->assertDatabaseCount('pets', 0);
    }

    public function test_file_is_removed_if_database_insert_fails(): void
    {
        Storage::disk('local')->put('pet-photos/existing.jpg', 'existing');
        Pet::creating(function () { throw new RuntimeException('test failure'); });
        $this->actingAs(User::factory()->create())->post('/pets', ['name' => 'ポチ', 'photo' => UploadedFile::fake()->image('photo.png')])->assertStatus(500);
        $this->assertDatabaseCount('pets', 0);
        $this->assertSame(['pet-photos/existing.jpg'], Storage::disk('local')->allFiles('pet-photos'));
        Pet::flushEventListeners();
    }

    public function test_owner_can_add_and_replace_photo_from_edit_form(): void
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $disk = Storage::disk('local');
        $this->actingAs($owner)->get(route('pets.edit', $pet))->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('選択しなければ現在の写真が残ります');

        $this->post(route('pets.update', $pet), [
            '_method' => 'PATCH', 'name' => 'ポチ', 'photo' => UploadedFile::fake()->image('first.jpg'),
        ])->assertRedirect(route('pets.show', $pet));
        $oldPath = $pet->refresh()->photo_path;
        $disk->assertExists($oldPath);

        $this->patch(route('pets.update', $pet), [
            'name' => 'タマ', 'photo_path' => 'injected.jpg',
        ])->assertRedirect(route('pets.show', $pet));
        $this->assertSame($oldPath, $pet->refresh()->photo_path);
        $disk->assertExists($oldPath);

        $this->post(route('pets.update', $pet), [
            '_method' => 'PATCH', 'name' => 'タマ',
            'photo' => UploadedFile::fake()->image('replacement.png'), 'photo_path' => 'injected.jpg',
        ])->assertRedirect(route('pets.show', $pet));
        $newPath = $pet->refresh()->photo_path;
        $this->assertNotSame($oldPath, $newPath);
        $this->assertStringStartsWith('pet-photos/', $newPath);
        $this->assertStringNotContainsString('replacement', $newPath);
        $disk->assertExists($newPath);
        $disk->assertMissing($oldPath);
        $this->get(route('pets.photo', $pet))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_invalid_photo_and_non_owner_leave_existing_pet_and_photo_intact(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $oldPath = 'pet-photos/original.jpg';
        Storage::disk('local')->put($oldPath, 'original');
        $pet = $owner->pets()->create(['name' => 'ポチ', 'photo_path' => $oldPath]);

        $this->actingAs($owner)->from(route('pets.edit', $pet))->patch(route('pets.update', $pet), [
            'name' => '変更', 'photo' => UploadedFile::fake()->createWithContent('invalid.jpg', 'not an image'),
        ])->assertRedirect(route('pets.edit', $pet))->assertSessionHasErrors('photo');
        $this->actingAs($other)->patch(route('pets.update', $pet), [
            'name' => '変更', 'photo' => UploadedFile::fake()->image('replacement.png'),
        ])->assertNotFound();

        $this->assertDatabaseHas('pets', ['id' => $pet->id, 'name' => 'ポチ', 'photo_path' => $oldPath]);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles('pet-photos'));
    }

    public function test_failed_photo_write_cleans_up_partial_file_and_preserves_pet(): void
    {
        $owner = User::factory()->create();
        $oldPath = 'pet-photos/original.jpg';
        $realDisk = Storage::disk('local');
        $realDisk->put($oldPath, 'original');
        $pet = $owner->pets()->create(['name' => 'ポチ', 'photo_path' => $oldPath]);

        $disk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disk->shouldReceive('putFileAs')->once()->andReturnUsing(function ($directory, $file, $filename) use ($realDisk) {
            $realDisk->put($directory.'/'.$filename, 'partial');

            return false;
        });
        $disk->shouldReceive('delete')->once()->andReturnUsing(fn ($path) => $realDisk->delete($path));
        Storage::shouldReceive('disk')->with('local')->once()->andReturn($disk);

        $this->actingAs($owner)->from(route('pets.edit', $pet))->patch(route('pets.update', $pet), [
            'name' => '変更', 'photo' => UploadedFile::fake()->image('replacement.png'),
        ])->assertRedirect(route('pets.edit', $pet))->assertSessionHasErrors('photo');
        $this->assertDatabaseHas('pets', ['id' => $pet->id, 'name' => 'ポチ', 'photo_path' => $oldPath]);
        $this->assertSame([$oldPath], $realDisk->allFiles('pet-photos'));
    }

    public function test_database_update_failure_removes_only_new_photo(): void
    {
        $owner = User::factory()->create();
        $oldPath = 'pet-photos/original.jpg';
        Storage::disk('local')->put($oldPath, 'original');
        $pet = $owner->pets()->create(['name' => 'ポチ', 'photo_path' => $oldPath]);
        DB::unprepared("CREATE TEMP TRIGGER reject_pet_photo_update BEFORE UPDATE OF photo_path ON pets
            BEGIN SELECT RAISE(ABORT, 'test update failure'); END");

        try {
            $this->actingAs($owner)->patch(route('pets.update', $pet), [
                'name' => '変更', 'photo' => UploadedFile::fake()->image('replacement.png'),
            ])->assertStatus(500);
        } finally {
            DB::unprepared('DROP TRIGGER reject_pet_photo_update');
        }

        $this->assertDatabaseHas('pets', ['id' => $pet->id, 'name' => 'ポチ', 'photo_path' => $oldPath]);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles('pet-photos'));
    }

    public function test_failed_old_photo_deletion_is_logged_and_keeps_successful_update(): void
    {
        $owner = User::factory()->create();
        $oldPath = 'pet-photos/original.jpg';
        $realDisk = Storage::disk('local');
        $realDisk->put($oldPath, 'original');
        $pet = $owner->pets()->create(['name' => 'ポチ', 'photo_path' => $oldPath]);

        $disk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disk->shouldReceive('putFileAs')->once()->andReturnUsing(
            fn ($directory, $file, $filename) => $realDisk->putFileAs($directory, $file, $filename),
        );
        $disk->shouldReceive('delete')->with($oldPath)->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->once()->andReturn($disk);
        Log::spy();

        $this->actingAs($owner)->patch(route('pets.update', $pet), [
            'name' => 'タマ', 'photo' => UploadedFile::fake()->image('replacement.png'),
        ])->assertRedirect(route('pets.show', $pet))->assertSessionHas('success');
        $this->assertSame('タマ', $pet->refresh()->name);
        $this->assertNotSame($oldPath, $pet->photo_path);
        $realDisk->assertExists([$oldPath, $pet->photo_path]);
        Log::shouldHaveReceived('warning')->with(
            'Could not delete a pet photo from the local disk.',
            ['pet_id' => $pet->id, 'path' => $oldPath],
        )->once();
    }
}
