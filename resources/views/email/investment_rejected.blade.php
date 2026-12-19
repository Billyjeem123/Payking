@extends('email.main')

@section('title', 'Investment Request Declined')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting">Investment Request Update</h1>

                <p class="message">
                    Hello {{ $user->first_name ?? $user->name ?? 'there' }},<br><br>

                    We are writing to inform you that your investment subscription request for
                    <strong>{{ $investment->plan->name ?? 'Investment Plan' }}</strong> could not be processed at this time and has been declined.
                    <br><br>
                    <strong>Don't worry!</strong> The entire capital amount of <strong>₦{{ number_format($investment->amount, 2) }}</strong> has been fully refunded directly back to your Naira wallet balance.
                </p>

                <table role="presentation" cellspacing="0" cellpadding="8" border="0" width="100%" style="background-color: #f8f9fa; border-radius: 6px; margin: 15px 0;">
                    <tr>
                        <td width="45%"><strong>Investment Reference:</strong></td>
                        <td><code>{{ $investment->reference }}</code></td>
                    </tr>
                    <tr>
                        <td><strong>Refund Reference:</strong></td>
                        <td><code>{{ $refundReference }}</code></td>
                    </tr>
                    <tr>
                        <td><strong>Refunded Capital:</strong></td>
                        <td><strong style="color: #198754;">₦{{ number_format($investment->amount, 2) }}</strong></td>
                    </tr>
                    @if($investment->admin_notes)
                        <tr>
                            <td><strong>Reason / Remark:</strong></td>
                            <td style="color: #dc3545;"><em>{{ $investment->admin_notes }}</em></td>
                        </tr>
                    @endif
                </table>

                <p class="message">
                    The refunded balance is immediately available in your wallet for withdrawals or other transactions.
                </p>

            </td>
        </tr>
    </table>
@endsection
