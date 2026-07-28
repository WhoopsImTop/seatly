<?php

namespace App\Console\Commands;

use App\Enums\ReservationStatus;
use App\Mail\BookingReminderMail;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendBookingReminders extends Command
{
    protected $signature = 'bookings:send-reminders';

    protected $description = 'Send reminder emails for upcoming confirmed reservations';

    public function handle(): int
    {
        $settingsList = RestaurantSettings::query()
            ->where('reminder_enabled', true)
            ->get();

        foreach ($settingsList as $setting) {
            $tenant = Tenant::query()->find($setting->tenant_id);

            if (! $tenant) {
                continue;
            }

            tenancy()->initialize($tenant);

            $windowStart = now()->addHours($setting->reminder_hours_before)->subMinutes(15);
            $windowEnd = now()->addHours($setting->reminder_hours_before)->addMinutes(15);

            Reservation::query()
                ->where('status', ReservationStatus::Confirmed)
                ->where('reminder_sent', false)
                ->whereBetween('start_time', [$windowStart, $windowEnd])
                ->with('guest')
                ->each(function (Reservation $reservation): void {
                    if ($reservation->guest?->email) {
                        Mail::to($reservation->guest->email)
                            ->send(new BookingReminderMail($reservation));
                    }

                    $reservation->update(['reminder_sent' => true]);
                });

            tenancy()->end();
        }

        return self::SUCCESS;
    }
}
