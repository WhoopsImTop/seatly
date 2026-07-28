<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Concerns\ApiResponses;
use App\Models\Reservation;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class ReportingController extends Controller
{
    use ApiResponses;

    public function index(): JsonResponse
    {
        $start = Carbon::today()->subDays(6);
        $days = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $date = $start->copy()->addDays($offset);
            $dateString = $date->toDateString();

            $days[] = [
                'date' => $dateString,
                'reservations' => Reservation::query()
                    ->whereDate('start_time', $dateString)
                    ->whereIn('status', ReservationStatus::occupying())
                    ->count(),
                'guests' => (int) Reservation::query()
                    ->whereDate('start_time', $dateString)
                    ->whereIn('status', ReservationStatus::occupying())
                    ->sum('persons'),
                'no_shows' => Reservation::query()
                    ->whereDate('start_time', $dateString)
                    ->where('status', ReservationStatus::NoShow)
                    ->count(),
                'cancelled' => Reservation::query()
                    ->whereDate('updated_at', $dateString)
                    ->where('status', ReservationStatus::Cancelled)
                    ->count(),
            ];
        }

        $totalReservations = collect($days)->sum('reservations');
        $totalNoShows = collect($days)->sum('no_shows');

        return $this->success([
            'days' => $days,
            'summary' => [
                'total_reservations' => $totalReservations,
                'total_no_shows' => $totalNoShows,
                'no_show_rate_percent' => $totalReservations > 0
                    ? round(($totalNoShows / $totalReservations) * 100, 1)
                    : 0,
            ],
        ]);
    }
}
