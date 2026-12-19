<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class NairaCard extends Model
{
    use HasFactory;

    protected $fillable = [
        'firstname',
        'lastname',
        'email',
        'phone',
        'nin',
        'dob',
        'line',
        'state',
        'city',
        'nearest_bus_stop',
        'house_no',
        'postcode',
        'user_id',
        'provider_user_id',
        'card_status',
        'api_response',
        'provider',
        'card_id',
        'security_code',
        'expiration',
        'status',
        'name',
        'balance',
        'type',
        'brand',
        'mask',
        'number',
        'last_used_on',
        'billing_address',
        'billing_city',
        'billing_state',
        'billing_zip_code',
        'billing_country',
        'card_type',
        'card_brand',
        'card_user_id',
        'reference',
        'customer_id'
    ];

    protected $casts = [
        'api_response' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected $hidden = [
        'nin',
        'number',
        'security_code',
        'api_response',
    ];

    public function getFullNameAttribute(): string
    {
        return $this->firstname . ' ' . $this->lastname;
    }

    public function isActive(): bool
    {
        return strtolower((string) $this->status) === 'active';
    }
}
