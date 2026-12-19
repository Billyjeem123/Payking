<?php

namespace App\Models\Bridge;

use Illuminate\Database\Eloquent\Model;

class BridgeOperation extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $casts = ['payload' => 'encrypted:array', 'result' => 'encrypted:array', 'error_detail' => 'array', 'first_attempt_at' => 'datetime', 'lease_until' => 'datetime', 'next_attempt_at' => 'datetime'];
    protected $hidden = ['payload', 'result', 'payload_hash', 'client_key', 'provider_key'];
}
