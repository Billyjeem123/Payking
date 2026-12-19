<?php

namespace App\Models\Bridge;

use Illuminate\Database\Eloquent\Model;

class BridgeAccount extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['data' => 'encrypted:array', 'active' => 'boolean', 'synced_at' => 'datetime', 'deleted_at' => 'datetime'];
    protected $hidden = ['data', 'resource_key', 'fingerprint'];
}
