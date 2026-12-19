@extends('email.main')

@section('title', 'Passport Application Progress Update')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">

                <h1 class="greeting">Passport Application Progress Update</h1>

                <p class="message">
                    Hello {{ $user->first_name ?? $user->name }},<br><br>

                    There is an update on one of the processing stages for your passport application.
                </p>

                <table role="presentation" cellspacing="0" cellpadding="8" border="0" width="100%" style="background-color: #f8f9fa; border-radius: 6px; margin: 15px 0;">
                    <tr>
                        <td width="40%"><strong>Application Reference:</strong></td>
                        <td><code>{{ $application->application_reference ?? $application->id }}</code></td>
                    </tr>
                    <tr>
                        <td><strong>Stage Title:</strong></td>
                        <td><strong>{{ $stage->stage_title }}</strong></td>
                    </tr>
                    <tr>
                        <td><strong>Stage Details:</strong></td>
                        <td>{{ $stage->stage_description ?? 'N/A' }}</td>
                    </tr>
                    <tr>
                        <td><strong>Stage Status:</strong></td>
                        <td><strong>{{ $formattedStatus }}</strong></td>
                    </tr>
                    @if($stage->completed_at)
                        <tr>
                            <td><strong>Completed At:</strong></td>
                            <td>{{ \Carbon\Carbon::parse($stage->completed_at)->format('Y-m-d H:i:s') }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td><strong>Updated Date:</strong></td>
                        <td>{{ now()->format('Y-m-d H:i:s') }}</td>
                    </tr>
                </table>

                <p class="message">
                    You can log in to your account dashboard or mobile application to view all processing stages and track your full application progress.
                </p>

            </td>
        </tr>
    </table>
@endsection
