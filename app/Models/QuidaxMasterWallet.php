<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuidaxMasterWallet extends Model
{
    protected $table = 'quidax_master_wallets';

    protected $fillable = [
        'quidax_wallet_id',
        'quidax_user_id',
        'name',
        'currency',
        'balance',
        'locked_balance',
        'staked_balance',
        'converted_balance',
        'reference_currency',
        'is_crypto',
        'blockchain_enabled',
        'default_network',
        'networks',
        'deposit_address',
        'destination_tag',
        'provider_created_at',
        'provider_updated_at',
        'raw_payload',
    ];
    protected $casts = [
            'is_crypto' => 'boolean',
            'blockchain_enabled' => 'boolean',
            'networks' => 'array',
            'raw_payload' => 'array',
            'provider_created_at' => 'datetime',
            'provider_updated_at' => 'datetime',
        ];
}
