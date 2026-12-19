<?php

namespace App\Http\Controllers\v1\Bridge;

use App\Exceptions\BridgeException;
use App\Http\Controllers\Controller;
use App\Models\Bridge\BridgeCustomer;
use App\Models\Ledger\FxConversion;
use App\Models\Ledger\FxQuote;
use App\Models\Ledger\LedgerEntry;
use App\Models\User;
use App\Services\Bridge\BridgeAccess;
use App\Services\Ledger\FxService;
use App\Services\Ledger\LedgerService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Multi-currency balances (NGN, USD, EUR, GBP) and conversions at admin-set rates. */
class FxController extends Controller
{
    public function __construct(private LedgerService $ledger, private FxService $fx, private BridgeAccess $access)
    {
    }

    private function ok(mixed $data, int $code = 200)
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    private function user(Request $request): User
    {
        abort_unless($request->user() instanceof User, 403);
        return $request->user();
    }

    /** Holding foreign-currency balances requires an approved Bridge customer. */
    private function guardWrite(Request $request, bool $idempotent = false): User
    {
        $user = $this->user($request);
        $this->access->user($user);
        $this->access->feature('fx');
        $customer = BridgeCustomer::where('user_id', $user->id)->where('environment', config('bridge.environment'))->first();
        if (!$customer) {
            throw new BridgeException('BRIDGE_KYC_REQUIRED', 'Complete Bridge verification and terms acceptance first.', 403);
        }
        $this->access->eligible($customer);
        if ($idempotent && !preg_match('/^[A-Za-z0-9_-]{8,128}$/D', (string) $request->header('Idempotency-Key'))) {
            throw new BridgeException('VALIDATION_ERROR', 'Provide an 8–128 character Idempotency-Key header (letters, digits, underscores or hyphens).');
        }
        return $user;
    }

    public function balances(Request $request)
    {
        return $this->ok(array_values($this->ledger->balances($this->user($request)->id)));
    }

    public function history(Request $request)
    {
        $data = $request->validate(['currency' => ['sometimes', Rule::in(LedgerService::CURRENCIES)]]);
        $entries = LedgerEntry::where('user_id', $this->user($request)->id)
            ->when($data['currency'] ?? null, fn ($query, $currency) => $query->where('currency', $currency))
            ->orderByDesc('id')->paginate(20);
        return $this->ok($entries);
    }

    public function rates(Request $request)
    {
        $this->user($request);
        return $this->ok([
            'enabled' => (bool) (config('bridge.enabled') && config('bridge.fx_enabled')),
            'quote_ttl_seconds' => (int) config('bridge.fx_quote_ttl_seconds'),
            'rates' => $this->fx->available()->map(fn ($rate) => [
                'from' => $rate->from_currency, 'to' => $rate->to_currency, 'rate' => $rate->rate,
                'min_amount' => $rate->min_amount, 'max_amount' => $rate->max_amount,
                'expires_at' => $rate->expires_at, 'updated_at' => $rate->updated_at,
            ])->values(),
        ]);
    }

    public function storeQuote(Request $request)
    {
        $user = $this->guardWrite($request);
        $data = $request->validate([
            'from' => ['required', Rule::in(LedgerService::CURRENCIES)],
            'to' => ['required', Rule::in(LedgerService::CURRENCIES), 'different:from'],
            'amount' => ['required', 'string', 'regex:/^[0-9]{1,15}(\.[0-9]{1,2})?$/D'],
        ]);
        $quote = $this->fx->quote($user->id, $data['from'], $data['to'], $data['amount']);
        return $this->ok($this->quoteData($quote), 201);
    }

    public function showQuote(Request $request, string $id)
    {
        return $this->ok($this->quoteData(FxQuote::where('user_id', $this->user($request)->id)->findOrFail($id)));
    }

    public function convert(Request $request)
    {
        $user = $this->guardWrite($request, true);
        $data = $request->validate(['quote_id' => ['required', 'uuid'], 'transaction_pin' => ['required', 'string', 'regex:/^[0-9]{4}$/D']]);
        if (!password_verify($data['transaction_pin'], (string) $user->pin)) {
            throw new BridgeException('INVALID_TRANSACTION_PIN', 'Invalid transaction PIN.', 403);
        }
        [$conversion, $created] = $this->fx->convert($user->id, $data['quote_id'], $request->header('Idempotency-Key'));
        return $this->ok($this->conversionData($conversion), $created ? 201 : 200);
    }

    public function conversions(Request $request)
    {
        $page = FxConversion::where('user_id', $this->user($request)->id)->orderByDesc('created_at')->paginate(20);
        $page->setCollection($page->getCollection()->map(fn ($conversion) => $this->conversionData($conversion, false)));
        return $this->ok($page);
    }

    public function conversion(Request $request, string $id)
    {
        return $this->ok($this->conversionData(FxConversion::where('user_id', $this->user($request)->id)->findOrFail($id)));
    }

    private function quoteData(FxQuote $quote): array
    {
        return ['id' => $quote->id, 'from' => $quote->from_currency, 'to' => $quote->to_currency,
            'from_amount' => $quote->from_amount, 'to_amount' => $quote->to_amount, 'rate' => $quote->rate,
            'expires_at' => $quote->expires_at, 'consumed_at' => $quote->consumed_at,
            'expired' => !$quote->consumed_at && $quote->expires_at->isPast()];
    }

    private function conversionData(FxConversion $conversion, bool $withBalances = true): array
    {
        $data = ['id' => $conversion->id, 'quote_id' => $conversion->quote_id, 'status' => $conversion->status,
            'from' => $conversion->from_currency, 'to' => $conversion->to_currency,
            'from_amount' => $conversion->from_amount, 'to_amount' => $conversion->to_amount,
            'rate' => $conversion->rate, 'created_at' => $conversion->created_at];
        if ($withBalances) {
            $balances = $this->ledger->balances($conversion->user_id);
            $data['balances'] = [$conversion->from_currency => $balances[$conversion->from_currency], $conversion->to_currency => $balances[$conversion->to_currency]];
        }
        return $data;
    }
}
