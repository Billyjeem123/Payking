@extends('email.main')

@section('title', $status === 'success' ? 'Crypto Deposit Processed' : 'Crypto Deposit Failed')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">
                @if($status === 'success')
                    <h1 class="greeting">Crypto Deposit Successful</h1>
                    <p class="message">
                        Hello {{ $user->first_name ?? 'there' }},<br><br>
                        Your crypto liquidation request was completed successfully. Below is the financial breakdown of your transaction:
                    </p>

                    @php
                        $payload = is_string($transaction->payload) ? json_decode($transaction->payload, true) : ($transaction->payload ?? []);
                        $grossAmount    = (float) ($payload['gross_amount'] ?? $transaction->amount);
                        $platformCharge = (float) ($transaction->charges ?? $payload['platform_charge'] ?? 0);
                        $netPayout      = (float) $transaction->amount;
                        $cryptoAmount   = $payload['crypto_amount'] ?? '';
                        $asset          = strtoupper($payload['asset'] ?? 'USDT');
                    @endphp

                        <!-- Breakdown Box -->
                    <div style="background-color: #f8f9fa; border-radius: 8px; padding: 20px; margin: 20px 0; border: 1px solid #e9ecef;">
                        <h3 style="margin-top: 0; color: #212529; font-size: 16px; border-bottom: 1px solid #dee2e6; padding-bottom: 10px;">
                            Transaction Breakdown
                        </h3>

                        @if($cryptoAmount)
                            <p style="margin: 8px 0; font-size: 14px; color: #495057;">
                                <strong>Asset Deposited:</strong> {{ $cryptoAmount }} {{ $asset }}
                            </p>
                        @endif

                        <p style="margin: 8px 0; font-size: 14px; color: #495057;">
                            <strong>Gross Equivalent:</strong> ₦{{ number_format($grossAmount, 2) }}
                        </p>

                        <p style="margin: 8px 0; font-size: 14px; color: #dc3545;">
                            <strong>Service Charge / Fee:</strong> -₦{{ number_format($platformCharge, 2) }}
                        </p>

                        <hr style="border: none; border-top: 1px dashed #ced4da; margin: 12px 0;">

                        <p style="margin: 8px 0; font-size: 18px; font-weight: bold; color: #28a745;">
                            <strong>Net Credited Amount:</strong> ₦{{ number_format($netPayout, 2) }}
                        </p>
                    </div>

                    <p style="font-size: 14px; color: #6c757d;">
                        Reference: <code>{{ $transaction->transaction_reference }}</code>
                    </p>
                @else
                    <h1 class="greeting" style="color: #dc3545;">Crypto Deposit Failed</h1>
                    <p class="message">
                        Hello {{ $user->first_name ?? 'there' }},<br><br>
                        We encountered an issue processing your crypto liquidation.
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
                        Need assistance? Contact our support team directly via your app dashboard.
                    </p>
                </div>
            </td>
        </tr>
    </table>
@endsection
