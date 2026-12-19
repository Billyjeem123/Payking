@extends('email.main')

@section('title', 'Swap Successful')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <!-- Header -->
                <h1 class="greeting">Swap Successful</h1>

                <p class="message" style="font-size: 16px; line-height: 1.6;">
                    Hello {{ $transaction->user->first_name ?? 'there' }},<br><br>

                    Your asset swap has been executed successfully on our processing engine.
                    Below are the full transaction details for your records.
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
                            <td style="padding: 6px 0; font-weight: bold;">Received:</td>
                            <td style="padding: 6px 0; text-align: right; font-weight: bold; color: #28a745;">
                                {{ number_format($toAmount, 6) }} {{ strtoupper($toCurrency) }}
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

                    </table>
                </div>

                <!-- Safety Notice -->
                <div style="border-radius: 8px; padding: 15px; margin: 20px 0; border-left: 4px solid #28a745; background-color: #f4fbf6;">
                    <p style="margin: 0; font-size: 14px; color: #4b6251;">
                        <strong>Note:</strong> Swap execution is irreversible once confirmed on the processing engine.
                        Always verify amounts before initiating transactions.
                    </p>
                </div>

            </td>
        </tr>
    </table>
@endsection
