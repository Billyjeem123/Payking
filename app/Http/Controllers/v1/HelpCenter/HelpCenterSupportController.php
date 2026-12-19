<?php

namespace App\Http\Controllers\v1\HelpCenter;

use App\Http\Controllers\Controller;
use App\Models\HelpCenterSupportAgent;
use Illuminate\Http\Request;

class HelpCenterSupportController extends Controller
{
    //
    public function index(Request $request)
    {
        $customMessage = $request->query('message');

        $agents = HelpCenterSupportAgent::query()
            ->active()
            ->orderByRaw("CASE WHEN status = 'online' THEN 0 ELSE 1 END")
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $primaryPhone = $agents->firstWhere('phone_number', '!=', null)?->phone_number ?? config('services.support.phone');
        $primaryEmail = $agents->firstWhere('support_email', '!=', null)?->support_email ?? config('services.support.email');

        return response()->json([
            'status' => true,
            'message' => 'Support agents retrieved successfully.',
            'data' => [
                'title' => 'Connect Via WhatsApp',
                'subtitle' => 'Choose an available support agent to chat with on WhatsApp. You’ll be connected directly and should receive a response within 1 – 2 minute.',
                'expected_response_window' => '1 – 2 hours',
                'agents' => $agents->map(function (HelpCenterSupportAgent $agent) use ($customMessage) {
                    return [
                        'id' => $agent->id,
                        'name' => $agent->name,
                        'role' => $agent->role ?? null,
                        'whatsapp_number' => $agent->normalized_whatsapp,
                        'avatar_url' => $agent->avatar_url,
                        'status' => $agent->status, // 'online' | 'offline'
                        'is_online' => $agent->status === 'online',
                        'availability_label' => $agent->availability_label,
                        'whatsapp_url' => $agent->buildWhatsappUrl($customMessage),
                        'cta_label' => "Chat on WhatsApp with {$agent->name}",
                    ];
                })->values(),
            ],
        ]);
    }
}
