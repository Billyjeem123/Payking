@extends('email.main')

@section('title', 'Swap Failed')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <!-- Header -->
                <h1 class="greeting">Swap Failed</h1>

                <p class="message" style="font-size: 16px; line-height: 1.6;">
                    Hello {{ $transaction->user->first_name ?? 'there' }},<br><br>

                    Your request to swap {{ number_format($fromAmount, 4) }} {{ strtoupper($fromCurrency) }}
                    into {{ strtoupper($toCurrency) }} could not be completed on our processing engine.
                    Below are the transaction details for your records.
                </p>

                <!-- Swap Summary -->
                <div style="background-color: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; border: 1px solid black;">
                    <table role="presentation" width="100%" style="font-size: 14px;">

                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">Swapped From:</td>
                            <td style="padding: 6px 0; text-align: right; font-weight: bold;">
                                {{ number_format($fromAmount, 4) }} {{ strtoupper($fromCurrency) }}
                            </td>
                        </tr>

                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">Target Currency:</td>
                            <td style="padding: 6px 0; text-align: right; font-weight: bold;">
                                {{ strtoupper($toCurrency) }}
                            </td>
                        </tr>

                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">Transaction Type:</td>
                            <td style="padding: 6px 0; text-align: right;">
                                Asset Swap
                            </td>
                        </tr>

                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">Reference:</td>
                            <td style="padding: 6px 0; text-align: right; font-family: monospace;">
                                {{ $transaction->transaction_reference }}
                            </td>
                        </tr>

                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">Status:</td>
                            <td style="padding: 6px 0; text-align: right;">
                                FAILED
                            </td>
                        </tr>

                    </table>
                </div>

                <!-- Failure Notice -->
                <div style="border-radius: 8px; padding: 15px; margin: 20px 0; border-left: 4px solid #dc3545; background-color: #f8f8f8;">
                    <p style="margin: 0; font-size: 14px;">
                        <strong>Reason:</strong> {{ $reason ?? 'Trade execution window expired or liquidity unavailable on processing engine.' }}
                    </p>
                </div>

                <!-- Refund Notice -->
                <div style="border-radius: 8px; padding: 15px; margin: 20px 0; border-left: 4px solid #28a745; background-color: #f4fbf6;">
                    <p style="margin: 0; font-size: 14px;">
                        <strong>Safety Action:</strong>
                        Your funds have been automatically reversed and credited back to your {{ strtoupper($fromCurrency) }} wallet balance.
                    </p>
                </div>

            </td>
        </tr>
    </table>
@endsection
