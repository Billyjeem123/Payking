<?php

namespace App\Models\Bridge;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class BridgeCustomer extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['data' => 'encrypted:array', 'synced_at' => 'datetime'];
    protected $hidden = ['data'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
