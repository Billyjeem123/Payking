@extends('email.main')

@section('title', 'Investment Payout Successful')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting">Maturity Payout Credited!</h1>

                <p class="message">
                    Hello {{ $user->first_name ?? $user->name ?? 'there' }},<br><br>

                    Great news! Your investment in <strong>{{ $investment->plan->name ?? 'Investment Plan' }}</strong> has reached maturity and your payout has been processed.
                    <br><br>
                    A total payout of <strong>₦{{ number_format($investment->expected_total_return, 2) }}</strong> (Principal + ROI) has been credited directly to your Naira wallet.
                </p>

                <table role="presentation" cellspacing="0" cellpadding="8" border="0" width="100%" style="background-color: #f8f9fa; border-radius: 6px; margin: 15px 0;">
                    <tr>
                        <td width="45%"><strong>Investment Reference:</strong></td>
                        <td><code>{{ $investment->reference }}</code></td>
                    </tr>
                    <tr>
                        <td><strong>Payout Reference:</strong></td>
                        <td><code>{{ $payoutReference }}</code></td>
                    </tr>
                    <tr>
                        <td><strong>Capital Invested:</strong></td>
                        <td>₦{{ number_format($investment->amount, 2) }}</td>
                    </tr>
                    <tr>
                        <td><strong>ROI Earned ({{ $investment->roi_percentage }}%):</strong></td>
                        <td><strong style="color: #198754;">+₦{{ number_format($investment->expected_roi_amount, 2) }}</strong></td>
                    </tr>
                    <tr>
                        <td><strong>Total Amount Credited:</strong></td>
                        <td><strong style="color: #ff7200; font-size: 16px;">₦{{ number_format($investment->expected_total_return, 2) }}</strong></td>
                    </tr>
                </table>

                <p class="message">
                    The funds are immediately available in your wallet balance for withdrawal or new investments.
                </p>

            </td>
        </tr>
    </table>
@endsection
