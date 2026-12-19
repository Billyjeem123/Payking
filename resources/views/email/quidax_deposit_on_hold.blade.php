@extends('email.main')

@section('title', 'Deposit Suspended - Below System Minimum Threshold')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting">Deposit On Hold</h1>

                <p class="message" style="font-size: 16px; line-height: 1.6;">
                    Hello {{ $transaction->user->first_name ?? 'there' }},<br><br>

                    We detected an incoming transfer of <strong>{{ $transaction->amount }} {{ strtoupper($transaction->currency) }}</strong> targeting your wallet address. However, this transaction cannot be credited because the amount falls **below the strict minimum threshold requirement** for this specific network.
                </p>

                <div style="background-color: #fff3cd; border-radius: 8px; padding: 20px; margin: 25px 0; border: 1px solid #ffeeba;">
                    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="font-size: 14px; color: #856404;">
                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">Amount Detected:</td>
                            <td style="padding: 6px 0; text-align: right; font-weight: bold;">
                                {{ $transaction->amount }} {{ strtoupper($transaction->currency) }}
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 0; font-weight: bold;">Target Network Layer:</td>
                            <td style="padding: 6px 0; text-align: right;">{{ strtoupper($transaction->network) }}</td>
                        </tr>
                        @if($transaction->tx_hash)
                            <tr>
                                <td style="padding: 6px 0; font-weight: bold; vertical-align: top;">Blockchain Txid:</td>
                                <td style="padding: 6px 0; text-align: right; word-break: break-all; font-family: monospace; font-size: 11px; max-width: 220px;">
                                    {{ $transaction->tx_hash }}
                                </td>
                            </tr>
                        @endif
                    </table>
                </div>

                <div style="border-radius: 8px; padding: 15px; margin: 20px 0; border-left: 4px solid black;">
                    <p style="margin: 0; color: #721c24; font-size: 14px; line-height: 1.5;">
                        <strong>What does this mean?</strong> On-chain assets sent below the network minimum boundary parameters are automatically isolated by our liquidity infrastructure provider node layers. To prevent funds from getting permanently stuck, always consult the specified minimum deposit constraints shown inside your deposit dashboard before initiating any digital token transfers.
                    </p>
                </div>

                <p class="message" style="font-size: 14px; color: #6c757d; margin-top: 25px; text-align: center;">
                    If you have questions regarding this network threshold hold-up, please reach out directly to our engineering support desk.
                </p>

            </td>
        </tr>
    </table>
@endsection
