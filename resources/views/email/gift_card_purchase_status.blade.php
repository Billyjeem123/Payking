@extends('email.main')

@section('title', $status === 'success' ? 'Gift Card Purchase Successful' : 'Gift Card Order Refunded')

@section('content')
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            <td class="content">
                @if($status === 'success')
                    <h1 class="greeting">Your Gift Card is Ready! 🎉</h1>
                    <p class="message">
                        Hello {{ $user->first_name ?? 'there' }},<br><br>
                        Your purchase of <strong>₦{{ number_format($transaction->amount, 2) }}</strong> for
                        <em>{{ $transaction->description }}</em> was processed successfully.
                        @if($brand && $faceValue)
                            <br>Card: <strong>{{ $brand }} {{ $faceValue }} {{ $faceCurrency }}</strong>
                            @if(($quantity ?? 1) > 1) (x{{ $quantity }}) @endif
                        @endif
                    </p>

                    @forelse($codes as $i => $card)
                        <div style="background-color: #eef9f1; border-radius: 8px; padding: 20px; margin: 20px 0; border-left: 4px solid #28a745;">
                            <h3 style="margin-top: 0; color: #155724;">
                                Gift Card Details
                                @if(count($codes) > 1) ({{ $i + 1 }} of {{ count($codes) }}) @endif
                            </h3>

                            @if($card['number'])
                                <p style="margin: 5px 0; font-size: 14px; color: #155724;">Card Code / Serial:</p>
                                <p style="margin: 5px 0; font-size: 18px; font-weight: bold; color: #155724; letter-spacing: 1px; font-family: monospace; word-break: break-all;">
                                    {{ $card['number'] }}
                                </p>
                            @endif

                            @if($card['pin'])
                                <p style="margin: 10px 0 5px 0; font-size: 14px; color: #155724;">PIN:</p>
                                <p style="margin: 0; font-size: 16px; font-weight: bold; color: #155724; font-family: monospace;">
                                    {{ $card['pin'] }}
                                </p>
                            @endif

                            @if($card['url'])
                                <div style="margin-top: 15px;">
                                    <a href="{{ $card['url'] }}" target="_blank" style="background-color: #28a745; color: #ffffff; padding: 10px 18px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;">
                                        Redeem Gift Card Online
                                    </a>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div style="background-color: #f8f9fa; border-radius: 8px; padding: 15px; margin: 20px 0; border-left: 4px solid #17a2b8;">
                            <p style="margin: 0; color: #0c5460; font-size: 14px;">
                                💡 <strong>Note:</strong> Your card details are being finalised. You can view them in your app transaction history shortly.
                            </p>
                        </div>
                    @endforelse

                    <p style="font-size: 13px; color: #6c757d;">
                        Keep these details private. Anyone with this code can use the card.
                    </p>
                @else
                    <h1 class="greeting" style="color: #dc3545;">Gift Card Order Refunded</h1>
                    <p class="message">
                        Hello {{ $user->first_name ?? 'there' }},<br><br>
                        Your gift card order of <strong>₦{{ number_format($transaction->amount, 2) }}</strong> could not be completed by the provider.
                        A full refund has been credited back to your NGN wallet balance.
                    </p>

                    @if($failureReason)
                        <div style="background-color: #fdf2f2; border-radius: 8px; padding: 15px; margin: 20px 0; border-left: 4px solid #dc3545;">
                            <p style="margin: 0; color: #721c24; font-size: 14px;">
                                <strong>Reason:</strong> {{ $failureReason }}
                            </p>
                        </div>
                    @endif
                @endif

                <div style="background-color: #f8f9fa; border-radius: 8px; padding: 15px; margin: 20px 0;">
                    <p style="margin: 0; color: #6c757d; font-size: 14px; text-align: center;">
                        Need assistance? Contact our support team directly via your mobile app dashboard.
                    </p>
                </div>
            </td>
        </tr>
    </table>
@endsection
