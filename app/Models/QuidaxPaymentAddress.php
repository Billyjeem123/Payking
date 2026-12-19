<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuidaxPaymentAddress extends Model
{


    protected $fillable = [
        'name',
        'img',
        'user_id',
        'currency',
        'network',
        'address',
        'quidax_address_id',
        'destination_tag',
        'status',
        'provider_response',
        'quidax_user_id',
        'quidax_account_id',
    ];

    protected $casts = ['provider_response' => 'array'];


    public function wallet()
    {
        return $this->hasOne(QuidaxWallet::class, 'user_id', 'user_id')
            ->whereColumn('quidax_wallets.currency', 'quidax_payment_addresses.currency');
    }


    public function quidaxAccount()
    {
        return $this->belongsTo(QuidaxAccount::class, 'quidax_account_id');
    }




}
