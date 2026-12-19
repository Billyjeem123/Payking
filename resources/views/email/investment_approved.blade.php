@extends('email.main')

@section('title', 'Investment Approved')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting">Investment Approved!</h1>

                <p class="message">
                    Hello {{ $user->first_name ?? 'there' }},<br><br>

                    Great news! Your investment request for <strong>{{ $investment->plan->name ?? 'Investment Plan' }}</strong> has been verified and approved by our team.
                    <br><br>
                    Your investment timer is now active. Here are your subscription details:
                </p>

                <table role="presentation" cellspacing="0" cellpadding="8" border="0" width="100%" style="background-color: #f8f9fa; border-radius: 6px; margin: 15px 0;">
                    <tr>
                        <td width="45%"><strong>Investment Reference:</strong></td>
                        <td><code>{{ $investment->reference }}</code></td>
                    </tr>
                    <tr>
                        <td><strong>Amount Invested:</strong></td>
                        <td><strong>₦{{ number_format($investment->amount, 2) }}</strong></td>
                    </tr>
                    <tr>
                        <td><strong>Snapshot ROI:</strong></td>
                        <td>{{ $investment->roi_percentage }}%</td>
                    </tr>
                    <tr>
                        <td><strong>Expected Total Return:</strong></td>
                        <td><strong style="color: #ff7200;">₦{{ number_format($investment->expected_total_return, 2) }}</strong></td>
                    </tr>
                    <tr>
                        <td><strong>Start Date:</strong></td>
                        <td>{{ $investment->start_date ? $investment->start_date->format('Y-m-d H:i') : now()->format('Y-m-d H:i') }}</td>
                    </tr>
                    <tr>
                        <td><strong>Maturity Date:</strong></td>
                        <td>{{ $investment->maturity_date ? $investment->maturity_date->format('Y-m-d H:i') : 'N/A' }}</td>
                    </tr>
                </table>

                <p class="message">
                    You can track your active portfolio progress anytime directly from your dashboard.
                </p>

            </td>
        </tr>
    </table>
@endsection
