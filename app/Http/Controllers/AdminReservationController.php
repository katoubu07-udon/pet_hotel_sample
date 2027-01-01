<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmReservationRequest;
use App\Models\Reservation;
use App\Services\ReservationWrite;
use App\Services\ReserveSlot;
use App\Support\AdminReservationFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminReservationController extends Controller
{
    public function index(Request $request, ReserveSlot $reserveSlot): View
    {
        $timezone = ConfirmReservationRequest::TIMEZONE;
        $day = $request->query('day', 'today');
        $date = $request->query('date');
        $validator = AdminReservationFilters::validator($day, $date);

        $currentPetCount = Reservation::query()
            ->where('status', Reservation::STATUS_ARRIVED)
            ->distinct()
            ->count('pet_id');

        $targetDay = null;
        $reservations = null;
        $availableHotelRooms = null;
        $listFilters = [];

        if ($validator->passes()) {
            $targetDay = match ($day) {
                'custom' => Carbon::createFromFormat('!Y-m-d', $date, $timezone),
                'tomorrow' => Carbon::tomorrow($timezone),
                default => Carbon::today($timezone),
            };
            // UTC で保存した予約と、日本時間の対象日を半開区間として比較する。
            $start = $targetDay->copy()->utc()->toDateTimeString();
            $end = $targetDay->copy()->addDay()->utc()->toDateTimeString();
            $availableHotelRooms = $reserveSlot->availableHotelRooms($start, $end);
            $reservations = Reservation::query()
                ->with(['pet.user', 'menu', 'statusHistories.changedBy:id,name'])
                ->overlapping($start, $end)
                ->orderBy('start_at')
                ->orderBy('id')
                ->paginate(10)
                ->appends($validator->validated());
            $listFilters = $validator->validated() + ['page' => $reservations->currentPage()];
        }

        return view('admin.reservations.index', [
            'day' => $day,
            'date' => is_string($date) ? $date : '',
            'listFilters' => $listFilters,
            'filterErrors' => $validator->errors(),
            'targetDay' => $targetDay,
            'timezone' => $timezone,
            'reservations' => $reservations,
            'currentPetCount' => $currentPetCount,
            'availableHotelRooms' => $availableHotelRooms,
            'hotelCapacity' => ReserveSlot::HOTEL_CAPACITY,
        ]);
    }

    public function updateStatus(Request $request, int $reservation, ReservationWrite $write): RedirectResponse
    {
        $redirectUrl = route('admin.reservations.index', AdminReservationFilters::returnQuery($request));

        $statusRules = ['bail', 'required', 'string', Rule::in(array_keys(Reservation::STATUS_LABELS))];
        $validator = Validator::make($request->only(['from_status', 'status']), [
            'from_status' => $statusRules,
            'status' => $statusRules,
        ], [
            'from_status.*' => '変更前のステータスが無効です。予約一覧を再読み込みしてください。',
            'status.*' => '有効な変更先を選択してください。',
        ]);
        if ($validator->fails()) {
            return redirect($redirectUrl)->withErrors($validator);
        }
        $data = $validator->validated();

        $write->run(function () use ($request, $reservation, $data, $redirectUrl): void {
            $current = Reservation::query()->findOrFail($reservation);

            if ($current->status !== $data['from_status']) {
                throw ValidationException::withMessages([
                    'status' => '予約のステータスが変更されています。予約一覧を再読み込みし、現在の状態を確認してください。',
                ])->redirectTo($redirectUrl);
            }

            if (! in_array($data['status'], $current->adminStatusOptions(), true)) {
                throw ValidationException::withMessages([
                    'status' => '現在のステータスからその状態には変更できません。',
                ])->redirectTo($redirectUrl);
            }

            $current->recordStatusChange($data['status'], $request->user(), now());
        }, 'status', $redirectUrl);

        return redirect($redirectUrl)->with('success', '予約のステータスを変更しました。');
    }
}
