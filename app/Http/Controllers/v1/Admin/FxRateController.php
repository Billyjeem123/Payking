<?php

namespace App\Http\Controllers\v1\Admin;

use App\Exceptions\BridgeException;
use App\Http\Controllers\Controller;
use App\Models\Bridge\BridgePayout;
use App\Models\Ledger\CurrencyBalance;
use App\Models\Ledger\FxRate;
use App\Models\Ledger\FxRateChange;
use App\Services\Bridge\BridgeSettings;
use App\Services\Ledger\FxService;
use App\Services\Ledger\LedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Admin-managed conversion rates: every directed pair is set separately. */
class FxRateController extends Controller
{
    public function index(BridgeSettings $settings)
    {
        $rates = FxRate::all()->keyBy(fn ($rate) => $rate->from_currency.'_'.$rate->to_currency);
        $pairs = array_map(fn ($pair) => ['from' => $pair[0], 'to' => $pair[1], 'rate' => $rates[$pair[0].'_'.$pair[1]] ?? null], FxService::pairs());
        // Customer liabilities per currency, for reconciliation against the treasury.
        $liabilities = CurrencyBalance::selectRaw('currency, SUM(balance) as balance, SUM(locked_balance) as locked')
            ->groupBy('currency')->get()->keyBy('currency');

        return view('dashboard.settings.fx-rates', [
            'pairs' => $pairs,
            'changes' => FxRateChange::latest('id')->limit(50)->get(),
            'liabilities' => $liabilities,
            'heldPayouts' => BridgePayout::where('ledger_state', 'held')->count(),
            'fxEnabled' => (bool) $settings->values()['fx_enabled'],
        ]);
    }

    public function update(Request $request, FxService $fx, BridgeSettings $settings)
    {
        $data = $request->validate([
            'from' => ['required', Rule::in(LedgerService::CURRENCIES)],
            'to' => ['required', Rule::in(LedgerService::CURRENCIES), 'different:from'],
            'rate' => ['required', 'numeric', 'gt:0', 'max:100000000', 'decimal:0,10'],
            'active' => ['required', 'boolean'],
            'min_amount' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'max_amount' => ['nullable', 'numeric', 'gte:min_amount', 'decimal:0,2'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'confirm_large_change' => ['sometimes', 'boolean'],
        ]);
        $settings->apply();
        try {
            $fx->setRate($data['from'], $data['to'], [
                'rate' => (string) $data['rate'], 'active' => $request->boolean('active'),
                'min_amount' => (string) $data['min_amount'], 'max_amount' => $data['max_amount'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
            ], Auth::guard('admin')->id(), $request->boolean('confirm_large_change'));
        } catch (BridgeException $exception) {
            return back()->withInput()->withErrors(['rate' => $exception->getMessage()])
                ->with('confirm_pair', $exception->errorCode === 'FX_LARGE_CHANGE' ? $data['from'].'_'.$data['to'] : null);
        }

        return back()->with('success', strtoupper($data['from']).' → '.strtoupper($data['to']).' rate saved.');
    }

    /**
     * Saves every row of the rates table in one submission (all or nothing).
     * Rows left blank for a pair that was never set are ignored; unchanged rows are skipped.
     */
    public function bulkUpdate(Request $request, FxService $fx, BridgeSettings $settings)
    {
        $keys = array_map(fn ($pair) => $pair[0].'_'.$pair[1], FxService::pairs());
        $rules = ['rates' => ['required', 'array:'.implode(',', $keys)]];
        foreach ($keys as $key) {
            $rules["rates.$key"] = ['sometimes', 'array:rate,active,min_amount,max_amount,expires_at,confirm_large_change'];
            $rules["rates.$key.rate"] = ['nullable', 'numeric', 'gt:0', 'max:100000000', 'decimal:0,10'];
            $rules["rates.$key.active"] = ['sometimes', 'boolean'];
            $rules["rates.$key.min_amount"] = ['nullable', 'numeric', 'min:0', 'decimal:0,2'];
            $rules["rates.$key.max_amount"] = ['nullable', 'numeric', 'min:0', 'decimal:0,2'];
            $rules["rates.$key.expires_at"] = ['nullable', 'date'];
            $rules["rates.$key.confirm_large_change"] = ['sometimes', 'boolean'];
        }
        $input = $request->validate($rules)['rates'];

        $existing = FxRate::all()->keyBy(fn ($rate) => $rate->from_currency.'_'.$rate->to_currency);
        $rows = [];
        $errors = [];
        foreach ($input as $key => $row) {
            $label = strtoupper(str_replace('_', ' → ', $key));
            if (($row['rate'] ?? null) === null || $row['rate'] === '') {
                if (isset($existing[$key])) {
                    $errors["rates.$key.rate"] = "$label: a rate is required once set. Untick Active to stop offering the pair.";
                }
                continue;
            }
            $min = (string) ($row['min_amount'] ?? '0');
            $max = $row['max_amount'] ?? null;
            if ($max !== null && $max !== '' && bccomp((string) $max, $min, 2) < 0) {
                $errors["rates.$key.max_amount"] = "$label: the maximum must be at least the minimum.";
            }
            $rows[$key] = ['rate' => (string) $row['rate'], 'active' => filter_var($row['active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'min_amount' => $min, 'max_amount' => $max === '' ? null : $max, 'expires_at' => $row['expires_at'] ?? null,
                'confirm_large_change' => filter_var($row['confirm_large_change'] ?? false, FILTER_VALIDATE_BOOLEAN)];
            // A past expiry is only rejected when it is being set now, so an expired pair doesn't block saving the others.
            $current = $existing[$key] ?? null;
            if ($rows[$key]['expires_at'] && \Illuminate\Support\Carbon::parse($rows[$key]['expires_at'])->isPast()
                && $current?->expires_at?->format('Y-m-d H:i') !== \Illuminate\Support\Carbon::parse($rows[$key]['expires_at'])->format('Y-m-d H:i')) {
                $errors["rates.$key.expires_at"] = "$label: the expiry must be in the future.";
            }
        }
        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        $settings->apply();
        try {
            $saved = $fx->setRates($rows, Auth::guard('admin')->id());
        } catch (BridgeException $exception) {
            return back()->withInput()->withErrors(['rates' => $exception->getMessage()])
                ->with('confirm_pairs', $exception->data['pairs'] ?? []);
        }

        return back()->with('success', $saved
            ? count($saved).' rate(s) saved: '.implode(', ', array_map(fn ($key) => strtoupper(str_replace('_', ' → ', $key)), $saved)).'.'
            : 'No changes to save.');
    }
}
