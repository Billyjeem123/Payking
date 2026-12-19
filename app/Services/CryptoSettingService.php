<?php


namespace App\Services;

use App\Helpers\Web3Logger;
use App\Models\CryptoToCashDepositAddress;
use App\Models\User;
use App\Models\UserCryptoSetting;
use Illuminate\Support\Facades\DB;

class CryptoSettingService
{
    /**
     * Fetch or initialize crypto settings for a given user.
     */
    public function getUserSettings(User $user): UserCryptoSetting
    {
        return $user->cryptoSetting ?? UserCryptoSetting::firstOrCreate(
            ['user_id' => $user->id],
            ['settlement_destination' => 'in_app']
        );
    }

    /**
     * Update or create crypto settlement settings for a user.
     */
    public function updateUserSettings(User $user, array $data): UserCryptoSetting
    {
        return DB::transaction(function () use ($user, $data) {
            $setting = UserCryptoSetting::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'settlement_destination' => $data['settlement_destination'],
                    'bank_code' => $data['settlement_destination'] === 'external_bank' ? $data['bank_code'] : null,
                    'bank_name' => $data['settlement_destination'] === 'external_bank' ? $data['bank_name'] : null,
                    'account_number' => $data['settlement_destination'] === 'external_bank' ? $data['account_number'] : null,
                    'account_name' => $data['settlement_destination'] === 'external_bank' ? $data['account_name'] : null,
                ]
            );

            Web3Logger::log('User Crypto Settlement Settings Updated', [
                'user_id' => $user->id,
                'settlement_destination' => $setting->settlement_destination,
                'bank_code' => $setting->bank_code,
                'account_number' => $setting->account_number,
            ]);

            // Sync auto-settlement bank/flag to any active Breet deposit addresses owned by this user
            $hasBreetWallets = CryptoToCashDepositAddress::where('provider', BreetService::PROVIDER)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->whereNotNull('provider_wallet_id')
                ->exists();

            if ($hasBreetWallets) {
                app(BreetService::class)->syncUserAutoSettlement($user, $setting);
            }

            return $setting;
        });
    }
}
