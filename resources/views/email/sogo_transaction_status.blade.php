@extends('email.main')

@section('title', $status === 'success' ? 'Transaction Successful' : 'Transaction Refunded')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">
                @if($status === 'success')
                    <h1 class="greeting">Bill Payment Successful</h1>
                    <p class="message">
                        Hello {{ $user->first_name ?? 'there' }},<br><br>
                        Your payment of <strong>₦{{ number_format($transaction->amount, 2) }}</strong> for
                        <em>{{ $transaction->description }}</em> was processed successfully.
                    </p>

                    @php
                        $metadata = $webhookData['metadata'] ?? [];
                        $token = $metadata['electricity_token'] ?? null;
                        $units = $metadata['electricity_units'] ?? null;
                    @endphp

                    @if($token)
                        <div style="background-color: #eef9f1; border-radius: 8px; padding: 20px; margin: 20px 0; border-left: 4px solid #28a745;">
                            <h3 style="margin-top: 0; color: #155724;">Electricity Token Details</h3>
                            <p style="margin: 5px 0; font-size: 18px; font-weight: bold; color: #155724; letter-spacing: 1.5px;">
                                Token: {{ $token }}
                            </p>
                            @if($units)
                                <p style="margin: 5px 0; color: #155724; font-size: 14px;">Units: {{ $units }} kWh</p>
                            @endif
                        </div>
                    @endif
                @else
                    <h1 class="greeting" style="color: #dc3545;">Bill Payment Refunded</h1>
                    <p class="message">
                        Hello {{ $user->first_name ?? 'there' }},<br><br>
                        Your bill payment of <strong>₦{{ number_format($transaction->amount, 2) }}</strong> was declined or failed.
                        A full refund has been credited back to your wallet.
                    </p>

                    @if(!empty($webhookData['failure_reason']) || !empty($webhookData['reason']))
                        <div style="background-color: #fdf2f2; border-radius: 8px; padding: 15px; margin: 20px 0; border-left: 4px solid #dc3545;">
                            <p style="margin: 0; color: #721c24; font-size: 14px;">
                                <strong>Reason:</strong> {{ $webhookData['failure_reason'] ?? $webhookData['reason'] }}
                            </p>
                        </div>
                    @endif
                @endif

                <div style="background-color: #f8f9fa; border-radius: 8px; padding: 15px; margin: 20px 0;">
                    <p style="margin: 0; color: #6c757d; font-size: 14px; text-align: center;">
                        Need assistance? Contact our support team directly via your mobile app dashboard.
                    </p>
                </div>
            </td>
        </tr>
    </table>
@endsection
