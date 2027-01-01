<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReservationNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_note_is_preserved_and_escaped_through_confirmation_and_both_lists(): void
    {
        $input = $this->reservationInput();
        $note = "\n耳は長めに\n<em title=\"お願い\">食事</em> & お水\n";
        $escapedNote = e($note);

        $this->get(route('reservations.create'))->assertOk()
            ->assertSee('ご希望・備考（任意）')->assertSee('耳は長めに、食事についてのお願いなど')
            ->assertSee('name="note" rows="4" maxlength="2000"', false);
        $confirmation = $this->post(route('reservations.confirm'), $input + ['note' => str_replace("\n", "\r\n", $note)])
            ->assertOk()->assertSee('>'.$escapedNote.'</dd>', false)
            ->assertSee('name="note" value="'.$escapedNote.'"', false)
            ->assertDontSee('<em title="お願い">', false)
            ->assertSee('href="'.route('reservations.create').'"', false);
        $this->assertDatabaseCount('reservations', 0);
        $this->get(route('reservations.create'))->assertOk()
            ->assertSee(">\n".$escapedNote.'</textarea>', false)
            ->assertDontSee('<em title="お願い">', false);

        preg_match('/name="note" value="([^"]*)"/', $confirmation->getContent(), $hiddenNote);
        $this->post(route('reservations.store'), $input + ['note' => html_entity_decode($hiddenNote[1])])
            ->assertRedirect(route('reservations.create'))->assertSessionHas('success');
        $this->assertDatabaseHas('reservations', ['pet_id' => $input['pet_id'], 'note' => $note]);

        $this->post(route('reservations.store'), $input + ['note' => '二重送信の備考'])
            ->assertSessionHasErrors('start_at');
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseHas('reservations', ['pet_id' => $input['pet_id'], 'note' => $note]);

        $this->get(route('reservations.index'))->assertOk()
            ->assertSee('>'.$escapedNote.'</dd>', false)->assertDontSee('<em title="お願い">', false);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.reservations.index'))->assertOk()
            ->assertSee('>'.$escapedNote.'</div>', false)->assertDontSee('<em title="お願い">', false);
    }

    public function test_confirmation_and_storage_reject_an_overlong_note_and_restore_its_lines(): void
    {
        $input = $this->reservationInput();
        $allowed = str_repeat('あ', 1998)."\n食";
        $tooLong = $allowed.'事';
        $this->post(route('reservations.confirm'), $input + ['note' => $allowed])->assertOk();

        foreach (['reservations.confirm', 'reservations.store'] as $route) {
            $this->post(route($route), $input + ['note' => $tooLong])
                ->assertRedirect(route('reservations.create'))
                ->assertSessionHasErrors(['note' => 'ご希望・備考は2000文字以内で入力してください。']);
            $this->get(route('reservations.create'))->assertOk()
                ->assertSee('ご希望・備考は2000文字以内で入力してください。')
                ->assertSee(">\n".$tooLong.'</textarea>', false);
        }

        $this->assertDatabaseCount('reservations', 0);
        $this->post(route('reservations.store'), $input + ['note' => str_replace("\n", "\r\n", $allowed)])
            ->assertRedirect(route('reservations.create'))->assertSessionHas('success');
        $this->assertDatabaseHas('reservations', ['pet_id' => $input['pet_id'], 'note' => $allowed]);
    }

    public function test_invalid_note_type_is_rejected_and_input_page_remains_available(): void
    {
        $input = $this->reservationInput();

        foreach (['reservations.confirm', 'reservations.store'] as $route) {
            $this->post(route($route), $input + ['note' => ['入力文字列']])
                ->assertRedirect(route('reservations.create'))
                ->assertSessionHasErrors(['note' => 'ご希望・備考は文字列で入力してください。']);
            $this->get(route('reservations.create'))->assertOk()->assertSee('ご希望・備考は文字列で入力してください。');
        }

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_blank_and_existing_missing_notes_are_displayed_as_no_note(): void
    {
        $input = $this->reservationInput();
        $this->post(route('reservations.confirm'), $input + ['note' => ''])->assertOk()->assertSee('備考なし');
        $this->post(route('reservations.store'), $input + ['note' => ''])->assertSessionHas('success');
        $this->assertDatabaseHas('reservations', ['pet_id' => $input['pet_id'], 'note' => null]);

        $pet = User::factory()->create()->pets()->create(['name' => '以前の予約のペット']);
        $pet->reservations()->create([
            'menu_id' => $input['menu_id'], 'start_at' => '2027-01-11 01:00:00', 'end_at' => '2027-01-11 02:00:00',
        ]);
        $this->get(route('reservations.index'))->assertOk()->assertSee('備考なし');
        $this->actingAs($pet->user)->get(route('reservations.index'))->assertOk()->assertSee('備考なし');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.reservations.index'))->assertOk()
            ->assertSeeInOrder(['以前の予約のペット', '備考なし', 'ポチ', '備考なし']);
    }

    private function reservationInput(): array
    {
        $this->travelTo(Carbon::parse('2027-01-11 03:00:00', 'UTC'));
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create([
            'name' => 'カット', 'type' => Menu::TYPE_TRIMMING, 'price' => 6000, 'duration_minutes' => 60,
        ]);
        $page = $this->actingAs($owner)->get(route('reservations.create'))->assertOk();
        $sessionCookie = config('session.cookie');
        $this->withCookie($sessionCookie, $page->getCookie($sessionCookie)->getValue());

        return ['pet_id' => $pet->id, 'menu_id' => $menu->id, 'start_at' => '2027-01-11T15:00'];
    }
}
