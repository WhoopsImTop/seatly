<?php

namespace App\Services;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\TableStatus;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\Table;
use App\Models\TableBlock;
use Carbon\Carbon;

class AvailabilityService
{
    public function getSlots(string $tenantId, string $date, int $persons): array
    {
        $settings = RestaurantSettings::query()
            ->where('tenant_id', $tenantId)
            ->firstOrFail();

        $dayOfWeek = strtolower(Carbon::parse($date)->format('D'));
        $hours = $settings->opening_times[$dayOfWeek] ?? null;

        if (! $hours || ($hours['closed'] ?? true)) {
            return [];
        }

        $tables = Table::query()
            ->where('tenant_id', $tenantId)
            ->where('capacity', '>=', $persons)
            ->where('is_online_bookable', true)
            ->where('status', TableStatus::Active)
            ->get();

        if ($tables->isEmpty()) {
            return [];
        }

        $slots = [];
        $current = Carbon::parse($date.' '.$hours['open']);
        $close = Carbon::parse($date.' '.$hours['close']);
        $now = now();

        while ($current->copy()->addMinutes($settings->default_duration)->lte($close)) {
            $slotStart = $current->copy();
            $slotEnd = $current->copy()->addMinutes($settings->default_duration);

            if ($slotStart->isSameDay($now) && $slotStart->lte($now)) {
                $current->addMinutes($settings->default_duration);

                continue;
            }

            $availableTables = $tables->filter(function (Table $table) use ($slotStart, $slotEnd, $settings) {
                if (TableBlock::blocksTableAt($table->id, $slotStart, $slotEnd)) {
                    return false;
                }

                return ! Reservation::query()
                    ->where('table_id', $table->id)
                    ->whereIn('status', ReservationStatus::occupying())
                    ->where('start_time', '<', $slotEnd->copy()->addMinutes($settings->turnover_time))
                    ->where('end_time', '>', $slotStart)
                    ->exists();
            });

            $pendingDemand = $this->countUnassignedPendingForSlot(
                $tenantId,
                $slotStart,
                $slotEnd,
                $settings,
            );

            $effectiveAvailable = $availableTables->count() - $pendingDemand;

            if ($effectiveAvailable > 0) {
                $slots[] = [
                    'time' => $slotStart->format('H:i'),
                    'available_tables' => $effectiveAvailable,
                ];
            }

            $current->addMinutes($settings->default_duration);
        }

        return $slots;
    }

    public function isSlotAvailable(string $tenantId, string $date, string $time, int $persons): bool
    {
        $slots = $this->getSlots($tenantId, $date, $persons);

        foreach ($slots as $slot) {
            if ($slot['time'] === $time) {
                return true;
            }
        }

        return false;
    }

    protected function countUnassignedPendingForSlot(
        string $tenantId,
        Carbon $slotStart,
        Carbon $slotEnd,
        RestaurantSettings $settings,
    ): int {
        return Reservation::query()
            ->where('tenant_id', $tenantId)
            ->whereNull('table_id')
            ->where('status', ReservationStatus::Pending)
            ->where('source', ReservationSource::Online)
            ->where('start_time', '<', $slotEnd->copy()->addMinutes($settings->turnover_time))
            ->where('end_time', '>', $slotStart)
            ->count();
    }
}
