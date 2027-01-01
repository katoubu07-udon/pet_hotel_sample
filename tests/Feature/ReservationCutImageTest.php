<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationCutImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReservationCutImageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private array $input;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now());
        $this->owner = User::factory()->create();
        $pet = $this->owner->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create(['name' => 'カット', 'type' => Menu::TYPE_TRIMMING, 'price' => 6000, 'duration_minutes' => 60]);
        $this->input = [
            'pet_id' => $pet->id, 'menu_id' => $menu->id,
            'start_at' => now('Asia/Tokyo')->addDay()->setTime(15, 0)->format('Y-m-d\TH:i'),
        ];
    }

    public function test_owner_can_preview_restore_and_confirm_an_image_with_private_delivery(): void
    {
        $draft = $this->draft();
        $file = UploadedFile::fake()->image('original.jpg', 30, 50);
        $response = $this->confirm($draft, ['cut_image' => $file, 'note' => '耳は長めに'])
            ->assertOk()->assertSee('カットイメージの参考画像')->assertDontSee('original.jpg');
        $token = $this->field($response, 'cut_image_token');
        $preview = $this->preview($draft, $token);
        $back = route('reservations.create', ['draft' => $draft]);
        $response->assertSee($preview)->assertSee($back);
        $this->assertDatabaseCount('reservations', 0);
        [$path] = Storage::disk('local')->allFiles('reservation-cut-images');
        $response->assertDontSee($path);
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->get($back)->assertOk()->assertSee($preview)->assertSee('耳は長めに');

        $this->app['auth']->forgetGuards();
        $this->get($preview)->assertRedirect(route('login'));
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($other)->get($preview)->assertNotFound();
        $this->actingAs($admin)->get($preview)->assertNotFound();

        $this->actingAs($this->owner)->post(route('reservations.store'), $this->input + [
            'reservation_draft' => $draft, 'cut_image_token' => $token, 'cut_image_path' => 'pet-photos/injected.jpg',
        ])->assertRedirect(route('reservations.create'))->assertSessionHas('success');
        $reservation = Reservation::query()->sole();
        $this->assertSame($path, $reservation->cut_image_path);
        $confirmed = route('reservations.cut-image', $reservation);
        $this->get($preview)->assertNotFound();
        $this->get(route('reservations.index'))->assertOk()->assertSee($confirmed)->assertDontSee($path);
        $reservation->pet->delete();
        $this->get($confirmed)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($other)->get($confirmed)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->get($confirmed)->assertRedirect(route('login'));
        $this->actingAs($admin)->get($confirmed)->assertOk();
        $this->get(route('admin.reservations.index', [
            'day' => 'custom', 'date' => substr($this->input['start_at'], 0, 10),
        ]))->assertOk()->assertSee($confirmed)->assertDontSee($path);

        $this->actingAs($this->owner)->post(route('reservations.store'), $this->input + [
            'reservation_draft' => $draft, 'cut_image_token' => $token,
        ])->assertSessionHasErrors();
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_invalid_types_content_size_and_dimensions_are_rejected(): void
    {
        $draft = $this->draft();
        $files = [
            UploadedFile::fake()->createWithContent('fake.jpg', 'not an image'),
            UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->image('large.jpg')->size(2049),
            UploadedFile::fake()->image('wide.png', 4097, 2),
            UploadedFile::fake()->image('tall.webp', 2, 4097),
        ];

        foreach ($files as $file) {
            $this->confirm($draft, ['cut_image' => $file])->assertRedirect(route('reservations.create', ['draft' => $draft]))
                ->assertSessionHasErrors('cut_image');
        }
        $this->assertSame([], Storage::disk('local')->allFiles('reservation-cut-images'));
    }

    public function test_hotel_rejects_an_upload_and_revalidates_an_attachment_at_checkout(): void
    {
        $draft = $this->draft();
        $hotel = Menu::create(['name' => 'ホテル', 'type' => Menu::TYPE_HOTEL, 'price' => 5000]);
        $hotelData = [
            'menu_id' => $hotel->id,
            'pickup_at' => Carbon::parse($this->input['start_at'], 'Asia/Tokyo')->addDay()->format('Y-m-d\TH:i'),
        ];
        $this->confirm($draft, $hotelData + ['cut_image' => UploadedFile::fake()->image('hotel.png')])
            ->assertSessionHasErrors(['cut_image' => 'ホテルの予約には参考画像を添付できません。']);
        $this->assertSame([], Storage::disk('local')->allFiles('reservation-cut-images'));

        $token = $this->upload($draft, 'cut.png');
        $this->post(route('reservations.store'), $hotelData + $this->input + [
            'reservation_draft' => $draft, 'cut_image_token' => $token,
        ])->assertSessionHasErrors(['cut_image' => 'ホテルの予約には参考画像を添付できません。']);
        $this->assertDatabaseCount('reservations', 0);
        $this->get($this->preview($draft, $token))->assertOk();
    }

    public function test_two_tabs_keep_separate_inputs_and_images_when_replacing_and_removing(): void
    {
        config(['cache.default' => 'database']);
        $firstDraft = $this->draft();
        $secondDraft = $this->draft();
        $this->assertNotSame($firstDraft, $secondDraft);
        $first = $this->upload($firstDraft, 'first.png', ['note' => '最初のタブ']);
        $second = $this->upload($secondDraft, 'second.webp', ['note' => '別のタブ']);
        $this->get($this->preview($firstDraft, $second))->assertNotFound();
        $this->confirm($firstDraft, ['cut_image_token' => $second])->assertSessionHasErrors('cut_image');
        $this->get(route('reservations.create', ['draft' => $secondDraft]))->assertOk()
            ->assertSee('別のタブ')->assertDontSee('最初のタブ')->assertSee($this->preview($secondDraft, $second));
        $this->get($this->preview($secondDraft, $second))->assertOk()->assertHeader('Content-Type', 'image/webp');

        $replacement = $this->upload($firstDraft, 'replacement.jpg');
        $this->get($this->preview($firstDraft, $first))->assertNotFound();
        $disk = Storage::disk('local');
        $disk->assertMissing('reservation-cut-images/'.$this->owner->id.'/'.$firstDraft.'/'.$first);
        $disk->assertExists('reservation-cut-images/'.$this->owner->id.'/'.$secondDraft.'/'.$second);
        $this->confirm($firstDraft, ['cut_image_token' => $replacement, 'remove_cut_image' => '1'])
            ->assertOk()->assertDontSee('name="cut_image_token"', false);
        $disk->assertMissing('reservation-cut-images/'.$this->owner->id.'/'.$firstDraft.'/'.$replacement);
        $this->get($this->preview($secondDraft, $second))->assertOk();
    }

    public function test_valid_upload_survives_input_errors_and_failed_reservation_insert_then_can_be_retried(): void
    {
        $draft = $this->draft();
        $back = route('reservations.create', ['draft' => $draft]);
        $this->confirm($draft, ['start_at' => '', 'cut_image' => UploadedFile::fake()->image('cut.png'), 'note' => "一行目\n二行目"])
            ->assertRedirect($back)->assertSessionHasErrors('start_at');
        $restored = $this->get($back)->assertOk()->assertSee('希望開始日時を入力してください。')->assertSee("一行目\n二行目", false);
        $token = $this->field($restored, 'cut_image_token');
        $this->confirm($draft, ['cut_image_token' => $token])->assertOk()->assertSee($this->preview($draft, $token));

        DB::unprepared("CREATE TEMP TRIGGER cancel_test_reservation_insert BEFORE INSERT ON reservations BEGIN SELECT RAISE(ABORT, 'test insert failure'); END");
        $submission = $this->input + ['reservation_draft' => $draft, 'cut_image_token' => $token];
        try {
            $this->post(route('reservations.store'), $submission)->assertRedirect($back)->assertSessionHasErrors('cut_image');
        } finally {
            DB::unprepared('DROP TRIGGER cancel_test_reservation_insert');
        }
        $this->assertDatabaseCount('reservations', 0);
        $this->get($back)->assertSee($this->preview($draft, $token));
        $this->get($this->preview($draft, $token))->assertOk();
        $this->post(route('reservations.store'), $submission)->assertSessionHas('success');
        $this->post(route('reservations.store'), $submission)->assertSessionHasErrors('cut_image');
        $this->assertDatabaseCount('reservations', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('reservation-cut-images'));
    }

    public function test_pruning_removes_only_expired_unconfirmed_images(): void
    {
        $abandonedDraft = $this->draft();
        $abandoned = $this->upload($abandonedDraft, 'abandoned.png');
        $bookedDraft = $this->draft();
        $booked = $this->upload($bookedDraft, 'booked.png');
        $this->post(route('reservations.store'), $this->input + [
            'reservation_draft' => $bookedDraft, 'cut_image_token' => $booked,
        ])->assertSessionHas('success');
        $bookedPath = Reservation::query()->sole()->cut_image_path;

        $freshDraft = $this->draft();
        $fresh = $this->upload($freshDraft, 'fresh.png');
        $disk = Storage::disk('local');
        $abandonedPath = 'reservation-cut-images/'.$this->owner->id.'/'.$abandonedDraft.'/'.$abandoned;
        $freshPath = 'reservation-cut-images/'.$this->owner->id.'/'.$freshDraft.'/'.$fresh;
        $expiredTime = now()->subHours(ReservationCutImage::LIFETIME_HOURS)->timestamp;
        touch($disk->path($abandonedPath), $expiredTime);
        touch($disk->path($bookedPath), $expiredTime);
        clearstatcache();

        $this->get($this->preview($abandonedDraft, $abandoned))->assertNotFound();
        $this->post(route('reservations.store'), $this->input + [
            'reservation_draft' => $abandonedDraft, 'cut_image_token' => $abandoned,
        ])->assertSessionHasErrors('cut_image');
        $this->artisan('reservations:prune-cut-images')->expectsOutput('1件の期限切れ画像を削除しました。')->assertSuccessful();
        $disk->assertMissing($abandonedPath);
        $disk->assertExists([$bookedPath, $freshPath]);
        $this->get($this->preview($freshDraft, $fresh))->assertOk();
    }

    public function test_pruning_also_removes_an_old_empty_draft_left_by_manually_removing_the_attachment(): void
    {
        $draft = $this->draft();
        $token = $this->upload($draft, 'removed.png');
        $this->confirm($draft, ['cut_image_token' => $token, 'remove_cut_image' => '1'])->assertOk();
        $disk = Storage::disk('local');
        $directory = 'reservation-cut-images/'.$this->owner->id.'/'.$draft;
        $this->assertSame([], $disk->files($directory));
        $this->assertDirectoryExists($disk->path($directory));

        touch($disk->path($directory), now()->subHours(ReservationCutImage::LIFETIME_HOURS)->timestamp);
        clearstatcache();
        $this->artisan('reservations:prune-cut-images')->expectsOutput('0件の期限切れ画像を削除しました。')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($disk->path($directory));
    }

    public function test_admin_ending_publication_after_confirmation_prevents_booking_but_preserves_the_draft(): void
    {
        $draft = $this->draft();
        $note = '耳を長めに';
        $token = $this->upload($draft, 'cut.png', ['note' => $note]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->patch(route('admin.menus.end', $this->input['menu_id']))->assertRedirect(route('admin.menus.index'));

        $back = route('reservations.create', ['draft' => $draft]);
        $this->actingAs($this->owner)->post(route('reservations.store'), $this->input + [
            'reservation_draft' => $draft, 'cut_image_token' => $token, 'note' => $note,
        ])->assertRedirect($back)->assertSessionHasErrors(['menu_id' => '現在選べるメニューを選択してください。']);
        $this->assertDatabaseCount('reservations', 0);
        $this->get($back)->assertOk()->assertSee($note)->assertSee($this->preview($draft, $token))
            ->assertDontSee('>カット（', false);
        $this->get($this->preview($draft, $token))->assertOk();
    }

    private function draft(): string
    {
        return $this->field($this->actingAs($this->owner)->get(route('reservations.create'))->assertOk(), 'reservation_draft');
    }

    private function upload(string $draft, string $filename, array $extra = []): string
    {
        return $this->field($this->confirm($draft, ['cut_image' => UploadedFile::fake()->image($filename)] + $extra)->assertOk(), 'cut_image_token');
    }

    private function confirm(string $draft, array $extra): TestResponse
    {
        return $this->post(route('reservations.confirm'), $extra + $this->input + ['reservation_draft' => $draft]);
    }

    private function preview(string $draft, string $token): string
    {
        return route('reservations.drafts.image', compact('draft', 'token'));
    }

    private function field(TestResponse $response, string $name): string
    {
        $found = preg_match('/name="'.preg_quote($name, '/').'" value="([^"]+)"/', $response->getContent(), $match);
        $this->assertSame(1, $found, 'Missing field: '.$name);

        return $match[1];
    }
}
