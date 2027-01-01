<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\ReservationCutImage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReservationImageController extends Controller
{
    public function preview(Request $request, string $draft, string $token, ReservationCutImage $images): Response
    {
        return $images->response($images->pendingPath($request->user()->id, $draft, $token));
    }

    public function show(Request $request, Reservation $reservation, ReservationCutImage $images): Response
    {
        $user = $request->user();
        abort_unless($user->can('access-admin') || $reservation->pet->user_id === $user->id, 404);

        return $images->response($reservation->cut_image_path);
    }
}
