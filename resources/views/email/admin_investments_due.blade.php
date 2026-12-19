@extends('email.main')

@section('title', 'Investments Due — Approve Payout')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting" style="margin-bottom: 8px;">Matured Investments Ready for Payout Approval</h1>

                <p class="message" style="margin-top: 0;">
                    Hello {{ $admin->first_name ?? 'Admin' }},<br><br>
                    <strong>{{ number_format($totalCount) }}</strong> active {{ $totalCount === 1 ? 'investment has' : 'investments have' }} reached maturity and {{ $totalCount === 1 ? 'has' : 'have' }} been moved to <strong>Due</strong> status.
                </p>

                <!-- Action Instruction Callout -->
                <table role="presentation" cellspacing="0" cellpadding="14" border="0" width="100%" style="background-color: #fff7ed; border-left: 4px solid #ff7200; border-radius: 6px; margin: 16px 0;">
                    <tr>
                        <td style="font-size: 13px; color: #7c2d12; line-height: 1.5;">
                            <strong>Required Action:</strong> Please log in to the admin portal, go to <strong>Investment Plans &rarr; Due Investments</strong>, and <strong>approve the payout</strong> for {{ $totalCount === 1 ? 'this investment' : 'these investments' }}. Approving the payout transitions the status from <strong>Due</strong> to <strong>Matured</strong> and releases the funds so {{ $totalCount === 1 ? 'the user' : 'users' }} can withdraw their money.
                        </td>
                    </tr>
                </table>

                <!-- KPI Summary Strip -->
                <table role="presentation" cellspacing="0" cellpadding="12" border="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin: 18px 0;">
                    <tr>
                        <td width="33%" style="border-right: 1px solid #e2e8f0; text-align: center;">
                            <div style="font-size: 11px; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px;">Due Investments</div>
                            <div style="font-size: 18px; font-weight: 700; color: #0f172a; margin-top: 4px;">{{ number_format($totalCount) }}</div>
                        </td>
                        <td width="33%" style="border-right: 1px solid #e2e8f0; text-align: center;">
                            <div style="font-size: 11px; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px;">Total Principal</div>
                            <div style="font-size: 18px; font-weight: 700; color: #0f172a; margin-top: 4px;">₦{{ number_format($totalCapital, 2) }}</div>
                        </td>
                        <td width="34%" style="text-align: center;">
                            <div style="font-size: 11px; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px;">Total Payout Due</div>
                            <div style="font-size: 18px; font-weight: 700; color: #d97706; margin-top: 4px;">₦{{ number_format($totalExpectedPayout, 2) }}</div>
                        </td>
                    </tr>
                </table>

                <!-- Scannable Breakdown Table -->
                <table role="presentation" cellspacing="0" cellpadding="8" border="0" width="100%" style="border-collapse: collapse; margin: 16px 0; font-size: 13px;">
                    <thead>
                    <tr style="background-color: #0f172a; color: #ffffff; text-align: left;">
                        <th style="padding: 10px 8px;">Reference</th>
                        <th style="padding: 10px 8px;">Investor</th>
                        <th style="padding: 10px 8px;">Plan</th>
                        <th style="padding: 10px 8px; text-align: right;">Payout Due</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($previewItems as $item)
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 9px 8px;"><code>{{ $item['reference'] }}</code></td>
                            <td style="padding: 9px 8px;">{{ $item['investor_name'] }}</td>
                            <td style="padding: 9px 8px;">{{ $item['plan_name'] }}</td>
                            <td style="padding: 9px 8px; text-align: right; font-weight: 700; color: #0f172a;">
                                ₦{{ number_format($item['payout'], 2) }}
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>

                @if($totalCount > count($previewItems))
                    <p style="font-size: 12px; color: #64748b; margin-top: 4px;">
                        Showing the first {{ count($previewItems) }} of {{ number_format($totalCount) }} due investments. Open the Due Investments section to view and approve all pending payouts.
                    </p>
                @endif

                <!-- Direct Action CTA -->
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin: 24px 0 12px 0;">
                    <tr>
                        <td align="center">
                            <a href="{{ $dueDashboardUrl }}"
                               style="display: inline-block; background-color: #ff7200; color: #ffffff; font-weight: 700; text-decoration: none; padding: 12px 26px; border-radius: 6px; font-size: 14px;">
                                Go to Due Investments &amp; Approve Payout &rarr;
                            </a>
                        </td>
                    </tr>
                </table>

                <p class="message" style="font-size: 13px; color: #64748b;">
                    Users cannot withdraw their matured investment funds until an admin approves the payout in the <strong>Due Investments</strong> section.
                </p>

            </td>
        </tr>
    </table>
@endsection
