<?php

namespace App\Models;

use App\Support\Allergies;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Guest extends Model
{
    /** @use HasFactory<\Database\Factories\GuestFactory> */
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'reservation_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'allergies',
    ];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function getFirstNameAttribute(?string $value): ?string
    {
        return $this->decryptAttribute($value);
    }

    public function setFirstNameAttribute(?string $value): void
    {
        $this->attributes['first_name'] = $this->encryptAttribute($value);
    }

    public function getLastNameAttribute(?string $value): ?string
    {
        return $this->decryptAttribute($value);
    }

    public function setLastNameAttribute(?string $value): void
    {
        $this->attributes['last_name'] = $this->encryptAttribute($value);
    }

    public function getEmailAttribute(?string $value): ?string
    {
        return $this->decryptAttribute($value);
    }

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $this->encryptAttribute($value);
    }

    public function getPhoneAttribute(?string $value): ?string
    {
        return $this->decryptAttribute($value);
    }

    public function setPhoneAttribute(?string $value): void
    {
        $this->attributes['phone'] = $this->encryptAttribute($value);
    }

    public function getAllergiesAttribute(?string $value): ?string
    {
        return Allergies::normalize($this->decryptAttribute($value));
    }

    public function setAllergiesAttribute(?string $value): void
    {
        $this->attributes['allergies'] = $this->encryptAttribute($value);
    }

    protected function decryptAttribute(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    protected function encryptAttribute(?string $value): ?string
    {
        return $value ? Crypt::encryptString($value) : null;
    }
}
