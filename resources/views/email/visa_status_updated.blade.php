@extends('email.main')

@section('title', 'Visa Application Update')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting">Visa Application Status Update</h1>

                <p class="message">
                    Hello {{ $user->first_name ?? $user->name }},<br><br>

                    There is an update regarding your visa application. Please review the details below.
                </p>

                <table role="presentation" cellspacing="0" cellpadding="8" border="0" width="100%" style="background-color: #f8f9fa; border-radius: 6px; margin: 15px 0;">
                    <tr>
                        <td width="40%"><strong>Application Reference:</strong></td>
                        <td><code>{{ $application->application_reference }}</code></td>
                    </tr>
                    <tr>
                        <td><strong>Visa Type:</strong></td>
                        <td>{{ $application->visaType->visa_name ?? 'N/A' }}</td>
                    </tr>
                    <tr>
                        <td><strong>Country:</strong></td>
                        <td>{{ $application->visaType->country_name ?? 'N/A' }}</td>
                    </tr>
                    <tr>
                        <td><strong>New Status:</strong></td>
                        <td><strong>{{ $status }}</strong></td>
                    </tr>
                    @if(!empty($adminNote))
                        <tr>
                            <td><strong>Note from Admin:</strong></td>
                            <td>{{ $adminNote }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td><strong>Updated Date:</strong></td>
                        <td>{{ now()->format('Y-m-d H:i:s') }}</td>
                    </tr>
                </table>

                <p class="message">
                    You can log in to your mobile app or account dashboard to check your application timeline and next steps.
                </p>

            </td>
        </tr>
    </table>
@endsection
