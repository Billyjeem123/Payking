<?php

namespace App\Http\Controllers\v1\Bridge;

use App\Exceptions\BridgeException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bridge\BridgeWriteRequest;
use App\Models\Bridge\BridgeAccount;
use App\Models\Bridge\BridgeCustomer;
use App\Models\Bridge\BridgeOperation;
use App\Models\Bridge\BridgePayout;
use App\Models\Bridge\BridgeQuote;
use App\Models\User;
use App\Services\Bridge\BridgeAccess;
use App\Services\Bridge\BridgeClient;
use App\Services\Bridge\BridgeOperations;
use App\Services\Bridge\BridgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class BridgeController extends Controller
{
    public function __construct(private BridgeService $bridge, private BridgeOperations $operations, private BridgeAccess $access)
    {
    }

    private function customerFor(Request $request): BridgeCustomer
    {
        abort_unless($request->user() instanceof User, 403);
        return DB::transaction(function () use ($request) {
            User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            return BridgeCustomer::firstOrCreate(['user_id' => $request->user()->id, 'environment' => config('bridge.environment')]);
        });
    }

    private function ok(mixed $data, int $code = 200)
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    public function capabilities(Request $request)
    {
        $customer = $this->customerFor($request);
        $routes = [];
        foreach (config('bridge.routes') as $currency => $route) {
            $eligible = true;
            $reason = null;
            $rails = [];
            foreach ($route['rails'] ?? [] as $rail => $pricing) {
                $railEligible = true;
                $railReason = null;
                try {
                    $this->access->feature('payouts');
                    $this->access->route($currency, $rail);
                    $this->access->eligible($customer, $currency, 'payout_fiat');
                } catch (BridgeException $exception) {
                    $railEligible = false;
                    $railReason = $exception->errorCode;
                }
                $rails[] = ['rail' => $rail, 'enabled' => (bool) $pricing['enabled'],
                    'fixed_fee' => $pricing['fixed_fee'], 'percent_fee' => $pricing['percent_fee'],
                    'payout_eligible' => $railEligible, 'reason' => $railReason];
            }
            $eligibleRails = array_filter($rails, fn ($item) => $item['payout_eligible']);
            $eligible = count($eligibleRails) > 0;
            $reason = $eligible ? null : ($rails[0]['reason'] ?? 'BRIDGE_RAIL_DISABLED');
            $routes[] = ['currency' => $currency, 'rail' => $route['rail'], 'enabled' => (bool) $route['enabled'],
                'payout_eligible' => $eligible, 'reason' => $reason, 'rails' => $rails];
        }
        return $this->ok(['enabled' => (bool) config('bridge.enabled'), 'environment' => config('bridge.environment'),
            'source_asset' => config('bridge.asset'), 'chain' => config('bridge.chain'),
            // Payout amounts/fees are in the payout currency and debited from that ledger balance;
            // minimum/maximum/daily limits are measured in the USD source amount.
            'amount_currency' => 'payout_currency', 'limits_currency' => 'usd',
            'payout_funding' => config('bridge.payout_funding'), 'fx_enabled' => (bool) config('bridge.fx_enabled'),
            'minimum_amount' => config('bridge.minimum_amount'), 'maximum_amount' => config('bridge.maximum_amount'),
            'daily_limit' => config('bridge.daily_limit'), 'onboarding_enabled' => (bool) config('bridge.onboarding_enabled'),
            'receiving_enabled' => (bool) config('bridge.receiving_enabled'), 'payouts_enabled' => (bool) config('bridge.payouts_enabled'), 'routes' => $routes]);
    }

    public function store(BridgeWriteRequest $request)
    {
        $customer = $this->customerFor($request);
        $this->access->user($request->user());
        $type = match ($request->route()->getName()) {
            'bridge.onboarding.store' => 'onboarding', 'bridge.accounts.store' => 'wallet',
            'bridge.virtual-accounts.store' => 'virtual_account', 'bridge.beneficiaries.store' => 'beneficiary',
            'bridge.quotes.store' => 'quote', 'bridge.payouts.store' => 'payout',
        };
        $this->access->feature(match ($type) { 'onboarding', 'wallet' => 'onboarding', 'virtual_account' => 'receiving', default => 'payouts' });
        $payload = $request->validated();
        if ($type === 'onboarding') {
            $firstName = trim((string) $request->user()->first_name);
            $lastName = trim((string) $request->user()->last_name);
            if (!$firstName || !$lastName || !filter_var($request->user()->email, FILTER_VALIDATE_EMAIL)) {
                throw new BridgeException('BRIDGE_PROFILE_INCOMPLETE', 'Set your name and email before onboarding.');
            }
            $payload = [];
            if ($request->filled('signed_agreement_id')) {
                $payload['signed_agreement_id'] = $request->validated('signed_agreement_id');
            }
        }
        if (isset($payload['currency'])) {
            $selectedRoute = $this->access->route($payload['currency'], $type === 'quote' ? ($payload['payment_rail'] ?? null) : null);
            if ($type === 'quote') {
                $payload['payment_rail'] = $selectedRoute['rail'];
            }
        }
        if (isset($payload['wallet_id'])) {
            $this->bridge->account($customer, $payload['wallet_id'], 'wallet');
        }
        if (isset($payload['beneficiary_id'])) {
            $this->bridge->account($customer, $payload['beneficiary_id'], 'beneficiary');
        }
        if ($type === 'quote') {
            $payload['amount'] = bcadd($payload['amount'], '0', 2);
            // Limits are in USD; non-USD payouts are checked against the USD source amount when quoted.
            if ($payload['currency'] === 'usd' && (bccomp($payload['amount'], (string) config('bridge.minimum_amount'), 2) < 0
                || bccomp($payload['amount'], (string) config('bridge.maximum_amount'), 2) > 0)) {
                throw new BridgeException('BRIDGE_AMOUNT_LIMIT', 'The amount is outside the configured payout limits.');
            }
        }
        if ($type === 'payout') {
            if (!password_verify($payload['transaction_pin'], (string) $request->user()->pin)) {
                throw new BridgeException('INVALID_TRANSACTION_PIN', 'Invalid transaction PIN.', 403);
            }
            unset($payload['transaction_pin']);
        }
        $operation = $this->operations->enqueue($customer, $type, $request->header('Idempotency-Key'), $payload);
        $data = ['operation_id' => $operation->id, 'status' => $operation->status,
            'status_url' => url('/api/bridge/operations/'.$operation->id),
            'payout_id' => $type === 'payout' ? $operation->id : null];
        if (in_array($type, ['onboarding', 'beneficiary'], true)) {
            // Run inline so the client gets the hosted link / created beneficiary without polling.
            // process() never throws; only a retryable provider failure stays pending for bridge:process.
            $this->operations->process($operation->id);
            $operation->refresh();
            $data = array_merge($data, ['status' => $operation->status, 'error_code' => $operation->error_code,
                'result' => $operation->result, 'next_attempt_at' => $operation->next_attempt_at]);
        }
        if ($type === 'beneficiary') {
            if ($operation->status === 'succeeded' && isset($operation->result['account_id'])) {
                $data['beneficiary'] = $this->accountData(BridgeAccount::findOrFail($operation->result['account_id']));
            }
            if ($operation->status === 'failed') {
                $duplicate = $operation->error_code === 'BRIDGE_BENEFICIARY_EXISTS';
                if ($duplicate && $existing = BridgeAccount::where('bridge_customer_id', $customer->id)->find($operation->error_detail['beneficiary_id'] ?? 0)) {
                    $data['beneficiary'] = $this->accountData($existing);
                }
                return response()->json(['status' => false, 'error_code' => $operation->error_code,
                    'message' => $operation->error_detail['message'] ?? 'The beneficiary could not be created.',
                    'data' => $data + ['error_detail' => $operation->error_detail]], $duplicate ? 409 : 422);
            }
        }
        return $this->ok($data, $operation->status === 'succeeded' ? 200 : 202);
    }

    public function customer(Request $request)
    {
        $customer = $this->customerFor($request);
        if ($customer->provider_id || $customer->kyc_link_id) {
            $customer = $this->bridge->syncCustomer($customer);
        }
        return $this->ok(['id' => $customer->id, 'provider_id' => $customer->provider_id, 'status' => $customer->status,
            'onboarding_stage' => data_get($customer->data, 'onboarding_stage'), 'synced_at' => $customer->synced_at,
            'verification' => Arr::only($customer->data ?? [], [
                'has_accepted_terms_of_service', 'endorsements', 'capabilities', 'requirements_due',
                'future_requirements_due', 'rejection_reasons',
            ])]);
    }

    public function operation(Request $request, string $id)
    {
        $operation = BridgeOperation::where('bridge_customer_id', $this->customerFor($request)->id)->findOrFail($id);
        return $this->ok(['id' => $operation->id, 'type' => $operation->type, 'status' => $operation->status,
            'error_code' => $operation->error_code, 'error_message' => $operation->error_detail['message'] ?? null,
            'error_detail' => $operation->error_detail, 'result' => $operation->result,
            'next_attempt_at' => $operation->next_attempt_at, 'created_at' => $operation->created_at]);
    }

    public function accounts(Request $request)
    {
        $kind = match ($request->route()->getName()) {
            'bridge.accounts.index' => 'wallet', 'bridge.virtual-accounts.index' => 'virtual_account', default => 'beneficiary',
        };
        $accounts = BridgeAccount::where('bridge_customer_id', $this->customerFor($request)->id)->where('kind', $kind)
            ->whereNull('deleted_at')->orderByDesc('id')->paginate(20);
        $accounts->setCollection($accounts->getCollection()->map(fn ($account) => $this->accountData($account)));
        return $this->ok($accounts);
    }

    public function showAccount(Request $request, int $id)
    {
        $customer = $this->customerFor($request);
        $account = BridgeAccount::where('bridge_customer_id', $customer->id)->whereNull('deleted_at')->findOrFail($id);
        return $this->ok($this->accountData($this->bridge->syncAccount($customer, $account)));
    }

    /** Deletes one of the customer's beneficiaries. Repeating the call for a deleted beneficiary succeeds. */
    public function destroyBeneficiary(Request $request, int $id)
    {
        $customer = $this->customerFor($request);
        $this->access->user($request->user());
        $account = BridgeAccount::where('bridge_customer_id', $customer->id)->where('kind', 'beneficiary')->findOrFail($id);
        $this->bridge->deleteBeneficiary($customer, $account);
        return $this->ok(['id' => $account->id, 'deleted' => true, 'deleted_at' => $account->fresh()->deleted_at]);
    }

    private function accountData(BridgeAccount $account): array
    {
        $data = $account->data;
        $details = match ($account->kind) {
            'wallet' => Arr::only($data, ['chain', 'balances', 'initiation_required']),
            'virtual_account' => Arr::only($data, ['status', 'source_deposit_instructions', 'destination']),
            default => Arr::only($data, ['bank_name', 'account_owner_name', 'last_4', 'account_type', 'currency', 'active', 'beneficiary_address_valid']),
        };
        return $account->toArray() + ['details' => $details];
    }

    public function history(Request $request, int $id)
    {
        $customer = $this->customerFor($request);
        $account = BridgeAccount::where('bridge_customer_id', $customer->id)->whereIn('kind', ['wallet', 'virtual_account'])->findOrFail($id);
        $query = $request->validate(['starting_after' => ['sometimes', 'string', 'max:100'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $collection = $account->kind === 'wallet' ? 'wallets' : 'virtual_accounts';
        $client = app(BridgeClient::class);
        $data = $client->request('GET', $this->bridge->customerPath($customer).'/'.$collection.'/'.$client->segment($account->provider_id).'/history', $query);
        $data['data'] = array_map(fn ($item) => Arr::only($item, ['id', 'type', 'state', 'amount', 'currency', 'created_at', 'updated_at', 'developer_fee_amount', 'exchange_fee_amount', 'transaction_hash', 'destination', 'receipt']), $data['data'] ?? []);
        return $this->ok($data);
    }

    public function rates(Request $request)
    {
        $data = $request->validate(['to' => ['required', 'in:eur,gbp']]);
        $this->access->route($data['to']);
        return $this->ok(['from' => 'usd', 'to' => $data['to'], 'indicative' => true, 'rates' => app(BridgeClient::class)->request('GET', '/exchange_rates', ['from' => 'usd', 'to' => $data['to']])]);
    }

    public function quote(Request $request, string $id)
    {
        $quote = BridgeQuote::where('bridge_customer_id', $this->customerFor($request)->id)->findOrFail($id);
        return $this->ok($quote->toArray() + ['preview' => Arr::except($quote->data, ['request'])]);
    }

    public function payouts(Request $request)
    {
        return $this->ok(BridgePayout::where('bridge_customer_id', $this->customerFor($request)->id)->latest()->paginate(20));
    }

    public function payout(Request $request, string $id)
    {
        $payout = BridgePayout::where('bridge_customer_id', $this->customerFor($request)->id)->findOrFail($id);
        $payout = $this->bridge->syncPayout($payout);
        return $this->ok($payout->toArray() + ['provider_details' => Arr::only($payout->data ?? [], ['receipt', 'return_details', 'exchange_details'])]);
    }
}
