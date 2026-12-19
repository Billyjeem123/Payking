<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Services\SogoWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class SugoWebhookAdminController extends Controller
{
    public function index(Request $request)
    {
        $activeTab = $request->get('status', 'all');

        $query = DB::table('sugo_webhook_events');

        $stats = [
            'total'     => (clone $query)->count(),
            'processed' => (clone $query)->where('status', 'processed')->count(),
            'received'  => (clone $query)->where('status', 'received')->count(),
            'failed'    => (clone $query)->where('status', 'failed')->count(),
        ];

        return view('dashboard.webhooks.sugo', [
            'page_title' => 'SUGO Webhook Ingestion Events',
            'active_tab' => $activeTab,
            'stats'      => $stats,
        ]);
    }

    public function eventsData(Request $request): JsonResponse
    {
        $status = $request->get('status', 'all');

        $query = DB::table('sugo_webhook_events')->latest('id');

        if (in_array($status, ['processed', 'received', 'failed'], true)) {
            $query->where('status', $status);
        }

        $events = $query->get();

        $formatted = $events->map(function ($item) {
            $badgeClass = match ($item->status) {
                'processed' => 'bg-success',
                'received'  => 'bg-info text-white',
                'failed'    => 'bg-danger',
                default     => 'bg-secondary'
            };

            $decodedPayload = json_decode($item->payload, true) ?: [];
            $txData = $decodedPayload['data'] ?? [];

            // Extract contextual transaction info based on SUGO structures
            $amount = data_get($txData, 'amount.formatted')
                ?? data_get($txData, 'original_amount')
                ?? 'N/A';

            $description = data_get($txData, 'description')
                ?? data_get($txData, 'reason')
                ?? 'N/A';

            $reference = data_get($txData, 'reference')
                ?? data_get($txData, 'transaction_reference')
                ?? 'N/A';

            return [
                'id'          => $item->id,
                'event_key'   => '<code>' . e(mb_strimwidth($item->event_key, 0, 32, '...')) . '</code>',
                'event_type'  => '<span class="badge bg-primary-lighten text-primary fw-bold">' . e($item->event_type) . '</span>',
                'reference'   => '<code>' . e($reference) . '</code>',
                'description' => '<strong>' . e(mb_strimwidth($description, 0, 45, '...')) . '</strong>',
                'amount'      => '<span class="text-success fw-bold">' . e(is_numeric($amount) ? 'NGN ' . number_format((float)$amount, 2) : $amount) . '</span>',
                'status'      => '<span class="badge ' . $badgeClass . '">' . strtoupper($item->status) . '</span>',
                'attempts'    => '<span class="badge bg-light text-dark border">' . $item->attempts . '</span>',
                'created_at'  => $item->created_at ? \Carbon\Carbon::parse($item->created_at)->format('Y-m-d H:i:s') : 'N/A',
                'raw_payload' => [
                    'id'              => $item->id,
                    'event_key'       => $item->event_key,
                    'event_type'      => $item->event_type,
                    'reference'       => $reference,
                    'description'     => $description,
                    'status'          => $item->status,
                    'attempts'        => $item->attempts,
                    'last_error'      => $item->last_error,
                    'last_attempt_at' => $item->last_attempt_at ? \Carbon\Carbon::parse($item->last_attempt_at)->format('Y-m-d H:i:s') : null,
                    'processed_at'    => $item->processed_at ? \Carbon\Carbon::parse($item->processed_at)->format('Y-m-d H:i:s') : null,
                    'created_at'      => $item->created_at ? \Carbon\Carbon::parse($item->created_at)->format('Y-m-d H:i:s') : null,
                    'payload'         => $decodedPayload,
                ]
            ];
        });

        return response()->json(['data' => $formatted]);
    }




    public function replay(Request $request, int $id, SogoWebhookService $sogoService): JsonResponse
    {
        try {
            return $sogoService->replayEvent($id);

        } catch (Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'SUGO replay failed: ' . $e->getMessage()
            ], 500);
        }
    }
}
