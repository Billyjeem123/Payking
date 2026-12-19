@extends('email.main')

@section('title', 'New Investment Pending Approval')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting">New Investment Request</h1>

                <p class="message">
                    Hello {{ $admin->first_name ?? 'Admin' }},<br><br>

                    A user has just submitted a new investment subscription that requires your manual verification and approval.
                </p>

                <table role="presentation" cellspacing="0" cellpadding="8" border="0" width="100%" style="background-color: #f8f9fa; border-radius: 6px; margin: 15px 0;">
                    <tr>
                        <td width="40%"><strong>Investor Name:</strong></td>
                        <td>{{ $user->first_name }} ({{ $user->last_name }})</td>
                    </tr>
                    <tr>
                        <td><strong>Reference:</strong></td>
                        <td><code>{{ $investment->reference }}</code></td>
                    </tr>
                    <tr>
                        <td><strong>Plan Name:</strong></td>
                        <td>{{ $investment->plan->name ?? 'N/A' }}</td>
                    </tr>
                    <tr>
                        <td><strong>Capital Invested:</strong></td>
                        <td><strong>₦{{ number_format($investment->amount, 2) }}</strong></td>
                    </tr>
                    <tr>
                        <td><strong>Snapshot ROI:</strong></td>
                        <td>{{ $investment->roi_percentage }}%</td>
                    </tr>
                    <tr>
                        <td><strong>Expected Total Return:</strong></td>
                        <td>₦{{ number_format($investment->expected_total_return, 2) }}</td>
                    </tr>
                    <tr>
                        <td><strong>Submitted Date:</strong></td>
                        <td>{{ $investment->subscribed_at ? $investment->subscribed_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s') }}</td>
                    </tr>
                </table>

                <p class="message">
                    Please log in to the admin portal to review user details and activate or reject this investment request.
                </p>



            </td>
        </tr>
    </table>
@endsection
