<?php

namespace App\Services;

use App\Models\TransactionLog;
use App\Models\UsdtTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;

class TransactionService
{

    public function getAllNGNTransactions(array $filters = [], bool $paginate = true): array|Collection
    {
        $transactionLogs = $this->getFilteredTransactionLogs($filters, "ngn");

        if ($paginate) {
            return $this->paginateCollection($transactionLogs);
        }
        return $transactionLogs;
    }
    public function getAllCryptoTransactions(array $filters = [], bool $paginate = true): array|Collection
    {
        $transactionLogs = $this->getFilteredTransactionLogs($filters, "crypto");

        if ($paginate) {
            return $this->paginateCollection($transactionLogs);
        }

        return $transactionLogs;
    }

    private const INTERNAL_ADMIN_CATEGORIES = [
        'platform_fee_sweep',
        'admin_balance_reconciliation',
    ];

    public function getUserTransactionById($id)
    {
        $userId = Auth::id();

        $transaction = TransactionLog::where('user_id', $userId)
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('category')
                    ->orWhereNotIn('category', self::INTERNAL_ADMIN_CATEGORIES);
            })
            ->first();

        if ($transaction) {
            return $transaction;
        }

    }

    public function getFilteredTransactionLogs(array $filters, $type): Collection
    {
        $query = TransactionLog::where('user_id', Auth::id())
            ->where(function ($q) {
                $q->whereNull('category')
                    ->orWhereNotIn('category', self::INTERNAL_ADMIN_CATEGORIES);
            });
//            ->when($type === 'crypto', function ($query) {
//                $query->where('provider', 'quidax');
//            })
//            ->when($type === 'ngn', function ($query) {
//                $query->where('provider', '!=', 'quidax');
//            });


        if (!empty($filters['service_type'])) {
            $query->where('service_type', 'LIKE', '%' . $filters['service_type'] . '%');
        }

        if (!empty($filters['amount'])) {
            $query->where('amount', $filters['amount']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }

        if (!empty($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }

        if (!empty($filters['reference'])) {
            $query->where('transaction_reference', 'LIKE', '%' . $filters['reference'] . '%');
        }

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query->latest()->get();
    }


    protected function paginateCollection(Collection $collection, int $perPage = 10): array
    {
        $page = request()->get('page', 1);
        $total = $collection->count();

        $items = $collection->forPage($page, $perPage)->values();

        return [
            'data' => $items,
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => (int) ceil($total / $perPage),
                'from' => (($page - 1) * $perPage) + 1,
                'to' => min($page * $perPage, $total),
            ]
        ];
    }


    public function getRecentExternalBankTransfers(): array
    {
        $transactions = TransactionLog::where('user_id', Auth::id())
            ->whereIn('status', ['successful', 'success'])
            ->where(function ($q) {
                $q->whereNull('category')
                    ->orWhereNotIn('category', self::INTERNAL_ADMIN_CATEGORIES);
            })
            ->latest()
            ->limit(5)
            ->get();

        return [
            'data' => $transactions
        ];
    }


}
