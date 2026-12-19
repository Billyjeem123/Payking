@extends('email.main')

@section('title', 'Crypto Deposit Confirmed')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <!-- Header Message -->
                <h1 class="greeting" >Deposit Successful</h1>

                <p class="message" style="font-size: 16px; line-height: 1.6;">
                    Hello {{ $transaction->user->first_name ?? 'there' }},<br><br>

                    Great news! Your inbound blockchain transaction has achieved full confirmation status on the network layer. Your digital wallet has been instantly updated.
                </p>

                <!-- Transaction Summary Table Card -->
                <div style="background-color: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; border: 1px solid black;">
                    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="font-size: 14px; ">
                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">Amount Credited:</td>
                            <td style="padding: 6px 0; text-align: right; font-weight: bold; color: #28a745;">
                                {{ $transaction->amount }} {{ strtoupper($transaction->currency) }}
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">Blockchain Network:</td>
                            <td style="padding: 6px 0; text-align: right;">{{ strtoupper($transaction->network) }}</td>
                        </tr>
                        @if($transaction->tx_hash)
                            <tr>
                                <td style="padding: 6px 0; font-weight: bold; vertical-align: top;">Transaction Hash:</td>
                                <td style="padding: 6px 0; text-align: right; word-break: break-all; font-family: monospace; font-size: 12px; max-width: 200px; color: #6c757d;">
                                    {{ $transaction->tx_hash }}
                                </td>
                            </tr>
                        @endif
                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">System Reference:</td>
                            <td style="padding: 6px 0; text-align: right; font-family: monospace;">{{ $transaction->transaction_reference }}</td>
                        </tr>
                    </table>
                </div>

                <!-- Footer Support Action Block -->
                <div style="border-radius: 8px; padding: 15px; margin: 20px 0; border-left: 4px solid #28a745; background-color: #f4fbf6;">
                    <p style="margin: 0; color: #4b6251; font-size: 14px; text-align: left;">
                        <strong>Security Tip:</strong> Always make sure you verify the exact blockchain network address and layout specifications prior to initiating future deposit transmissions.
                    </p>
                </div>

            </td>
        </tr>
    </table>
@endsection
