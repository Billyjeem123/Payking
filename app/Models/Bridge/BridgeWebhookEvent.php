<?php

namespace App\Models\Bridge;

use Illuminate\Database\Eloquent\Model;

class BridgeWebhookEvent extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['payload' => 'encrypted:array'];
    protected $hidden = ['payload'];
}
