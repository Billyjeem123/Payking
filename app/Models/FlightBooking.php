<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlightBooking extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_FAILED_EXCEPTION = 'failed_exception';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_FAILED,
        self::STATUS_FAILED_EXCEPTION,
    ];

    protected $fillable = [
        'user_id',
        'provider_booking_id',
        'pnr_number',
        'status',
        'airline_name',
        'departure_code',
        'arrival_code',
        'departure_name',
        'arrival_name',
        'departure_date',
        'return_date',
        'passenger_count',
        'lead_passenger_name',
        'lead_passenger_email',
        'amount',
        'charges',
        'total_amount',
        'currency',
        'passengers',
        'flight_details',
        'booking_data',
        'ticket_data',
    ];

    protected $casts = [
        'departure_date' => 'datetime',
        'return_date' => 'datetime',
        'passengers' => 'array',
        'flight_details' => 'array',
        'booking_data' => 'array',
        'ticket_data' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeWithStatus($query, ?string $status)
    {
        if ($status) {
            $query->where('status', $status);
        }

        return $query;
    }

    public function scopeUpcoming($query)
    {
        return $query->whereNotNull('departure_date')
            ->where('departure_date', '>=', now()->startOfDay());
    }

    public function scopePast($query)
    {
        return $query->whereNotNull('departure_date')
            ->where('departure_date', '<', now()->startOfDay());
    }

    public function getIsUpcomingAttribute(): ?bool
    {
        if (!$this->departure_date) {
            return null;
        }

        return $this->departure_date->gte(now()->startOfDay());
    }
}
