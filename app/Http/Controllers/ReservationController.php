<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmReservationRequest;
use App\Models\Menu;
use App\Models\Reservation;
use App\Services\ReservationCutImage;
use App\Services\ReservationDraft;
use App\Services\ReservationWrite;
use App\Services\ReserveSlot;
use App\Support\ReservationHours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public function index(Request $request): View
    {
        $reservations = $this->ownedReservations($request)
            ->with(['pet', 'menu'])
            ->orderByDesc('start_at')
            ->orderByDesc('id')
            ->paginate(10);

        return view('reservations.index', [
            'reservations' => $reservations,
            'timezone' => ConfirmReservationRequest::TIMEZONE,
            'now' => now(),
        ]);
    }

    public function cancel(Request $request, int $reservation, ReservationWrite $write): RedirectResponse
    {
        $write->run(function () use ($request, $reservation): void {
            $owned = $this->ownedReservations($request)->findOrFail($reservation);
            $changedAt = now();

            if (! $owned->canBeCancelledByOwner($changedAt)) {
                throw ValidationException::withMessages([
                    'cancellation' => '開始前の確定済み予約だけキャンセルできます。',
                ])->redirectTo(route('reservations.index'));
            }

            $owned->recordStatusChange(Reservation::STATUS_CANCELLED, $request->user(), $changedAt);
        }, 'cancellation', route('reservations.index'));

        return redirect()->route('reservations.index')->with('success', '予約をキャンセルしました。');
    }

    private function ownedReservations(Request $request): Builder
    {
        // Reservation::pet() は論理削除済みのペットも参照する。
        return Reservation::query()
            ->whereHas('pet', fn ($query) => $query->where('user_id', $request->user()->getKey()));
    }

    public function create(Request $request, ReservationDraft $drafts, ReservationCutImage $images): View
    {
        $pets = $request->user()->pets()->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $menus = Menu::query()->where('is_active', true)->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'type', 'price', 'duration_minutes']);
        $returnedDraft = $drafts->id($request->query('draft'));
        $draft = $returnedDraft ?? (string) Str::uuid();
        $data = [];
        if ($returnedDraft !== null || $request->old('reservation_draft') !== null) {
            $saved = $drafts->read($request->user()->id, $draft);
            $input = $saved['input'];
            $data['errors'] = (new ViewErrorBag)->put('default', new MessageBag($saved['errors']));
        } else {
            $input = $request->old();
        }
        $selectedMenuId = $input['menu_id'] ?? null;
        $selectedMenu = $menus->first(fn (Menu $menu) => in_array($selectedMenuId, [$menu->id, (string) $menu->id], true));
        $showPickup = $selectedMenu?->type === Menu::TYPE_HOTEL;
        $menuStartBounds = $menus->mapWithKeys(fn (Menu $menu) => [$menu->id => ReservationHours::startBounds($menu)]);
        $unselectedBounds = ['first' => 0, 'last' => 24 * 60 - ReservationHours::MINUTE_STEP];
        $startBounds = $selectedMenu ? $menuStartBounds[$selectedMenu->id] : $unselectedBounds;
        $pickupBounds = ReservationHours::hotelBounds();
        $cutImageToken = $drafts->id($input['cut_image_token'] ?? null);
        if ($cutImageToken !== null && $images->pendingPath($request->user()->id, $draft, $cutImageToken) === null) {
            $cutImageToken = null;
        }

        $now = now(ConfirmReservationRequest::TIMEZONE);
        $step = ReservationHours::MINUTE_STEP;
        $minimumStartDate = $now->addMinutes($step - $now->minute % $step)->toDateString();

        return view('reservations.create', $data + compact(
            'pets', 'menus', 'minimumStartDate', 'showPickup', 'draft', 'input', 'cutImageToken',
            'menuStartBounds', 'unselectedBounds', 'startBounds', 'pickupBounds',
        ));
    }

    public function confirm(Request $request, ReservationDraft $drafts, ReservationCutImage $images, ReservationWrite $write): View
    {
        $draft = $drafts->id($request->input('reservation_draft'));
        $cutImageToken = $drafts->id($request->input('cut_image_token'));

        try {
            $form = app(ConfirmReservationRequest::class);
            $data = $form->validated();
            if ($draft !== null) {
                if ($form->hasFile('cut_image') || $form->boolean('remove_cut_image')) {
                    $cutImageToken = $images->replace($request->user()->id, $draft, $form->file('cut_image'), $write);
                } else {
                    $this->pendingImage($request, $images, $draft, $cutImageToken);
                }
            }
        } catch (ValidationException $exception) {
            // 日時などの再入力が必要でも、検証を通った新規画像は同じ入力に残す。
            if ($draft !== null && $request->hasFile('cut_image')
                && ! $exception->validator->errors()->hasAny(['menu_id', 'reservation_draft', 'cut_image', 'cut_image_token', 'remove_cut_image'])) {
                try {
                    $cutImageToken = $images->replace($request->user()->id, $draft, $request->file('cut_image'), $write);
                } catch (ValidationException $uploadFailure) {
                    $exception->validator->errors()->merge($uploadFailure->errors());
                }
            }

            $this->restoreDraft($request, $drafts, $images, $draft, $cutImageToken, $exception);
            throw $exception;
        }

        $pet = $request->user()->pets()->findOrFail($data['pet_id']);
        $menu = $form->selectedMenu();
        $isHotel = $menu->type === Menu::TYPE_HOTEL;
        [$startAt, $endAt] = $form->timeRange();
        $note = $data['note'] ?? null;

        if ($draft !== null) {
            $drafts->remember($form, $draft, $cutImageToken);
        } else {
            $request->session()->flashInput($data);
        }

        return view('reservations.confirm', compact('pet', 'menu', 'startAt', 'endAt', 'isHotel', 'note', 'draft', 'cutImageToken'));
    }

    public function store(Request $request, ReserveSlot $reserveSlot, ReservationWrite $write, ReservationDraft $drafts, ReservationCutImage $images): RedirectResponse
    {
        $draft = $drafts->id($request->input('reservation_draft'));
        $token = $drafts->id($request->input('cut_image_token'));

        try {
            $write->run(function () use ($reserveSlot, $images, $drafts, $draft, $token): void {
                // 最新の予約条件と画像を SQLite の書き込み権取得後に確認する。
                $form = app(ConfirmReservationRequest::class);
                $pet = $form->user()->pets()->findOrFail($form->validated('pet_id'));
                [$startAt, $endAt] = $form->timeRange();
                $imagePath = $this->pendingImage($form, $images, $draft, $token);
                $reserveSlot->save($pet, $form->selectedMenu(), $startAt, $endAt, $form->validated('note'), $imagePath);
                if ($draft !== null) {
                    $drafts->forget($form->user()->id, $draft);
                }
            }, 'start_at', route('reservations.create'));
        } catch (ValidationException $exception) {
            $this->restoreDraft($request, $drafts, $images, $draft, $token, $exception);
            throw $exception;
        } catch (QueryException $exception) {
            if ($draft === null || $token === null) {
                throw $exception;
            }

            report($exception);
            $retry = ValidationException::withMessages(['cut_image' => '予約を保存できませんでした。内容を確認してもう一度お試しください。']);
            $this->restoreDraft($request, $drafts, $images, $draft, $token, $retry);
            throw $retry;
        }

        return redirect()->route('reservations.create')->with([
            'success' => '予約が確定しました。',
            'reservation_completed' => true,
        ]);
    }

    private function pendingImage(Request $request, ReservationCutImage $images, ?string $draft, ?string $token): ?string
    {
        if ($token === null || $draft === null) {
            return null;
        }

        return $images->pendingPath($request->user()->id, $draft, $token)
            ?? throw ValidationException::withMessages(['cut_image' => ReservationCutImage::UNAVAILABLE]);
    }

    private function restoreDraft(Request $request, ReservationDraft $drafts, ReservationCutImage $images, ?string $draft, ?string $token, ValidationException $exception): void
    {
        if ($draft !== null) {
            if ($token !== null && $images->pendingPath($request->user()->id, $draft, $token) === null) {
                $token = null;
            }
            $drafts->remember($request, $draft, $token, $exception->errors());
            $exception->redirectTo(route('reservations.create', ['draft' => $draft]));
        }
    }
}
