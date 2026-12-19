@extends('email.main')

@section('title', 'Passport Application Status Update')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting">Passport Application Update</h1>

                <p class="message">
                    Hello {{ $user->first_name ?? $user->name }},<br><br>

                    There is an update regarding your overall passport application status.
                </p>

                <table role="presentation" cellspacing="0" cellpadding="8" border="0" width="100%" style="background-color: #f8f9fa; border-radius: 6px; margin: 15px 0;">
                    <tr>
                        <td width="40%"><strong>Application Reference:</strong></td>
                        <td><code>{{ $application->application_reference ?? $application->id }}</code></td>
                    </tr>
                    <tr>
                        <td><strong>New Status:</strong></td>
                        <td><strong>{{ $status }}</strong></td>
                    </tr>
                    @if(!empty($remarks))
                        <tr>
                            <td><strong>Admin Remarks:</strong></td>
                            <td>{{ $remarks }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td><strong>Updated Date:</strong></td>
                        <td>{{ now()->format('Y-m-d H:i:s') }}</td>
                    </tr>
                </table>

                <p class="message">
                    Please log in to your account dashboard or mobile app to check your current application timeline and progress.
                </p>

            </td>
        </tr>
    </table>
@endsection
