<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmReservationRequest;
use App\Http\Requests\StoreCareRecordRequest;
use App\Models\Pet;
use App\Services\PetPhoto;
use App\Services\ReservationWrite;
use App\Support\AdminReservationFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminPetController extends Controller
{
    public function record(Request $request, int $pet, PetPhoto $photo): View
    {
        $pet = Pet::withTrashed()->with('user')->findOrFail($pet);
        $listFilters = AdminReservationFilters::returnQuery($request);
        $reservations = $pet->reservations()
            ->with('menu')
            ->orderByDesc('start_at')
            ->orderByDesc('id')
            ->paginate(10, pageName: 'history_page');
        $careRecords = $pet->careRecords()
            ->with(['reservation.menu', 'createdBy:id,name'])
            ->orderByDesc('recorded_at')
            ->orderByDesc('care_records.id')
            ->paginate(10, pageName: 'care_page');
        $reservations->appends($listFilters + ['care_page' => $careRecords->currentPage() > 1 ? $careRecords->currentPage() : null]);
        $careRecords->appends($listFilters + ['history_page' => $reservations->currentPage() > 1 ? $reservations->currentPage() : null]);
        $recordableReservations = $pet->reservations()
            ->eligibleForCareRecord()
            ->with('menu')
            ->orderByDesc('start_at')
            ->orderByDesc('id')
            ->get();

        return view('admin.pets.record', [
            'pet' => $pet,
            'hasPhoto' => $photo->exists($pet),
            'reservations' => $reservations,
            'recordableReservations' => $recordableReservations,
            'careRecords' => $careRecords,
            'listFilters' => $listFilters,
            'timezone' => ConfirmReservationRequest::TIMEZONE,
        ]);
    }

    public function storeCareRecord(StoreCareRecordRequest $request, int $pet, ReservationWrite $write): RedirectResponse
    {
        $pet = Pet::withTrashed()->findOrFail($pet);
        $data = $request->validated();
        $redirectUrl = $request->getRedirectUrl();

        $write->run(function () use ($pet, $request, $data, $redirectUrl): void {
            $reservation = $pet->reservations()->eligibleForCareRecord()->find($data['reservation_id']);
            if ($reservation === null) {
                throw ValidationException::withMessages([
                    'reservation_id' => 'このペットの来店済みまたは完了の予約を選択してください。',
                ])->redirectTo($redirectUrl);
            }

            $reservation->careRecords()->create([
                'created_by_user_id' => $request->user()->getKey(),
                'recorded_at' => ConfirmReservationRequest::parseDateTime($data['recorded_at'])->utc(),
                'content' => $data['content'],
            ]);
        }, 'reservation_id', $redirectUrl);

        return redirect($redirectUrl)->with('success', '施術・お預かり記録を保存しました。');
    }

    public function photo(int $pet, PetPhoto $photo): StreamedResponse
    {
        return $photo->response(Pet::withTrashed()->findOrFail($pet));
    }
}
