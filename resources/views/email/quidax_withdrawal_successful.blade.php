@extends('email.main')

@section('title', 'Withdrawal Successful')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting" style="color: #000000;">Withdrawal Successful</h1>

                <p class="message" style="font-size: 16px; line-height: 1.6;">
                    Hello {{ $transaction->user->first_name ?? 'there' }},<br><br>

                    Your cryptocurrency withdrawal request has been cleared on-chain successfully.
                    The asset package has been dispatched to your specified destination network rails.
                </p>

                <div style="background-color: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; border: 1px solid #e1e4e6;">
                    <table role="presentation" width="100%" style="font-size: 14px;">

                        <tr>
                            <td style="padding: 6px 0; font-weight: bold; color: #555555;">Amount Dispatched:</td>
                            <td style="padding: 6px 0; text-align: right; font-weight: bold; color: #dc3545;">
                                {{ number_format($amount, 4) }} {{ strtoupper($currency) }}
                            </td>
                        </tr>

                        <tr>
                            <td style="padding: 6px 0; font-weight: bold; color: #555555;">Destination Address:</td>
                            <td style="padding: 6px 0; text-align: right; font-family: monospace; font-size: 12px; word-break: break-all; max-width: 200px;">
                                {{ $address }}
                            </td>
                        </tr>

                        <tr>
                            <td style="padding: 6px 0; font-weight: bold; color: #555555;">Transaction Type:</td>
                            <td style="padding: 6px 0; text-align: right; color: #333333;">
                                Crypto Withdrawal
                            </td>
                        </tr>

                        <tr>
                            <td style="padding: 6px 0; font-weight: bold; color: #555555;">Reference ID:</td>
                            <td style="padding: 6px 0; text-align: right; font-family: monospace; color: #333333;">
                                {{ $transaction->transaction_reference }}
                            </td>
                        </tr>

                        @if(!empty($txHash))
                            <tr>
                                <td style="padding: 6px 0; font-weight: bold; color: #555555;">Blockchain TXID:</td>
                                <td style="padding: 6px 0; text-align: right; font-family: monospace; font-size: 11px; color: #007bff; word-break: break-all; max-width: 200px;">
                                    {{ $txHash }}
                                </td>
                            </tr>
                        @endif

                    </table>
                </div>

                <div style="border-radius: 8px; padding: 15px; margin: 20px 0; border-left: 4px solid #007bff; background-color: #f0f7ff;">
                    <p style="margin: 0; font-size: 14px; color: #384d61;">
                        <strong>Blockchain Speed:</strong> Transaction visibility on outer explorers depends directly on current block mining congestion. Funds should appear in your destination balance sheet momentarily.
                    </p>
                </div>

            </td>
        </tr>
    </table>
@endsection
