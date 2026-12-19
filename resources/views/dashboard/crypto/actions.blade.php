<div class="d-flex justify-content-end gap-1">
    <button type="button"
            class="btn btn-sm btn-soft-info btn-icon view-transaction"
            data-id="{{ $txn->id }}"
            data-user="{{ ($txn->user->first_name ?? 'N/A') . ' ' . ($txn->user->last_name ?? '') }}"
            data-email="{{ $txn->user->email ?? 'N/A' }}"
            data-asset="{{ $txn->provider->name ?? 'Unknown' }} ({{ $txn->provider->symbol ?? 'Asset' }})"
            data-usd="{{ number_format($txn->amount_usd, 2) }}"
            data-rate="{{ number_format($txn->rate_at_time, 2) }}"
            data-naira="{{ number_format($txn->expected_naira, 2) }}"
            data-hash="{{ $txn->transaction_hash }}"
            data-proof="{{ $txn->proof_image }}"
            data-status="{{ $txn->status }}"
             data-rejection="{{ $txn->rejection_reason }}">
        <i class="uil-eye"></i>
    </button>

    @if($txn->status === 'pending')
        {{-- Approve --}}
        <form action="{{ route('crypto.transactions.approve', $txn->id) }}" method="POST"
              onsubmit="return confirm('Approve transaction?')">
            @csrf
            <button type="submit" class="btn btn-sm btn-soft-success btn-icon">
                <i class="uil-check"></i>
            </button>
        </form>

        {{-- Reject --}}
        <button type="button"
                class="btn btn-sm btn-soft-danger btn-icon open-reject-modal"
                data-id="{{ $txn->id }}">
            <i class="uil-times"></i>
        </button>
    @endif
</div>


