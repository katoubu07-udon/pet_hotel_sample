<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VaccineExpiryWarningTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('expiryDates')]
    public function test_all_four_pages_show_the_same_expiry_warning_based_on_the_japan_date(
        ?string $expiresOn,
        array $visible,
        array $hidden,
        array $styles,
    ): void {
        $this->travelTo(Carbon::parse('2027-01-10 15:00:00', 'UTC'));
        $owner = User::factory()->create();
        $pet = $owner->pets()->create([
            'name' => 'ポチ', 'vaccine_date' => '2025-01-01', 'vaccine_expires_at' => $expiresOn,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->book($pet);
        $editLink = route('pets.edit', $pet).'#vaccine_expires_at';

        foreach ([
            [$owner, route('pets.index')],
            [$owner, route('pets.show', $pet)],
            [$admin, route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-03-05'])],
            [$admin, route('admin.pets.record', $pet)],
        ] as [$viewer, $url]) {
            $response = $this->actingAs($viewer)->get($url)->assertOk()
                ->assertSeeText('ワクチン有効期限')
                ->assertSeeText($visible)->assertDontSeeText($hidden);
            foreach ($styles as $class => $displayed) {
                if ($displayed) {
                    $response->assertSee($class, false);
                } else {
                    $response->assertDontSee($class, false);
                }
            }
            if ($viewer->is($owner)) {
                $response->assertSee('href="'.$editLink.'"', false);
            } else {
                $response->assertDontSee($editLink, false);
            }
        }
    }

    public static function expiryDates(): array
    {
        $expired = 'vaccine-expiry--expired';
        $dueSoon = 'vaccine-expiry--due-soon';
        $missing = ['期限未登録', '有効期限を確認して登録してください'];
        $noWarning = [$expired => false, $dueSoon => false];

        return [
            'yesterday' => ['2027-01-10', ['期限切れ', '2027-01-10'],
                ['期限が近い', '本日期限', ...$missing], [$expired => true, $dueSoon => false]],
            'today' => ['2027-01-11', ['期限が近い', '2027-01-11', '本日期限'],
                ['期限切れ', ...$missing], [$expired => false, $dueSoon => true]],
            '30 days' => ['2027-02-10', ['期限が近い', '2027-02-10'],
                ['期限切れ', '本日期限', ...$missing], [$expired => false, $dueSoon => true]],
            '31 days' => ['2027-02-11', ['2027-02-11'],
                ['期限切れ', '期限が近い', '本日期限', ...$missing], $noWarning],
            'unregistered' => [null, $missing, ['期限切れ', '期限が近い', '本日期限'], $noWarning],
        ];
    }

    public function test_admin_pages_show_warnings_for_soft_deleted_pets(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 15:00:00', 'UTC'));
        $pet = User::factory()->create()->pets()->create(['name' => 'ポチ', 'vaccine_expires_at' => '2027-01-10']);
        $this->book($pet);
        $pet->delete();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-03-05']))->assertOk()
            ->assertSeeTextInOrder(['ポチ', '期限切れ', '2027-01-10']);
        $this->get(route('admin.pets.record', $pet))->assertOk()
            ->assertSeeTextInOrder(['飼い主側で削除済み', '期限切れ', '2027-01-10']);
    }

    public function test_changing_the_warning_configuration_changes_when_the_warning_appears(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 15:00:00', 'UTC'));
        config(['pets.vaccine_expiry_warning_days' => 7]);
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ', 'vaccine_expires_at' => '2027-01-19']);
        $url = route('pets.show', $pet);

        $this->actingAs($owner)->get($url)->assertOk()->assertDontSeeText('期限が近い');
        $pet->update(['vaccine_expires_at' => '2027-01-18']);
        $this->get($url)->assertOk()->assertSeeTextInOrder(['期限が近い', '2027-01-18']);
    }

    private function book(Pet $pet): void
    {
        $menu = Menu::create(['name' => 'ホテル', 'type' => Menu::TYPE_HOTEL, 'price' => 5500]);
        $pet->reservations()->create([
            'menu_id' => $menu->id,
            'start_at' => '2027-03-05 06:00:00',
            'end_at' => '2027-03-06 01:00:00',
        ]);
    }
}
