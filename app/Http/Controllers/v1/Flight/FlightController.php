<?php

namespace App\Http\Controllers\v1\Flight;

use App\Helpers\FlightLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookFlightRequest;
use App\Mail\FlightBookingInvoice;
use App\Models\Airport;
use App\Models\FlightBooking;
use App\Models\FlightTransaction;
use App\Models\PaymentServiceCharges;
use App\Models\User;
use App\Services\FlightService;
use App\Helpers\Utility;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class FlightController extends Controller
{
    protected FlightService $flightService;

    public function __construct(FlightService $flightService)
    {
        $this->flightService = $flightService;
    }

    /**
     * Get airport list with search and limit
     */
    public function airports(): JsonResponse
    {
        try {
            $search = request()->query('search');

            $query = Airport::query();

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('country', 'LIKE', "%{$search}%")
                        ->orWhere('city', 'LIKE', "%{$search}%")
                        ->orWhere('city_country', 'LIKE', "%{$search}%");
                });
            }

            $airports = $query->limit(100)->get();

            if ($airports->isEmpty()) {
                return $this->handleApiResponse([
                    'success' => false,
                    'message' => 'No airport found',
                    'data' => [],
                    'status_code' => 404
                ], 'Airport not found');
            }

            return $this->handleApiResponse([
                'success' => true,
                'message' => 'Airport retrieved',
                'data' => $airports,
                'status_code' => 200
            ], 'Airport retrieved');

        } catch (\Exception $e) {
            return Utility::outputData(false, 'Unable to fetch airport list', [], 500);
        }
    }


    /**
     * Flight Search
     */
    public function searchFlights(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'adults' => 'integer|min:1|max:6',
                'children' => 'integer|min:0|max:4',
                'infants' => 'integer|min:0|max:4',
                'cabinClass' => 'in:F,C,W,Y',
                'currency' => 'in:NGN,GHS',
                'itineraries' => 'required|array|min:1',
                'itineraries.*.departure' => 'required|string|size:3',
                'itineraries.*.destination' => 'required|string|size:3',
                'itineraries.*.departureDate' => 'required|date|after_or_equal:today',
            ]);

            $params = array_merge([
                'adults' => 1,
                'children' => 0,
                'infants' => 0,
                'cabinClass' => 'Y',
                'currency' => 'NGN',
            ], $validated);

            $searchType = match (count($params['itineraries'])) {
                1 => "OneWay",
                2 => "Return",
                default => "Multidestination",
            };

            $itineraries = [];
            foreach ($params['itineraries'] as $itinerary) {
                $itineraries[] = [
                    "Departure" => strtoupper($itinerary['departure']),
                    "Destination" => strtoupper($itinerary['destination']),
                    "DepartureDate" => Carbon::parse($itinerary['departureDate'])->format("m/d/Y"),
                    "Ticketclass" => $params['cabinClass'],
                ];
            }

            $payload = [
                "FlightSearchType" => $searchType,
                "Ticketclass" => $params['cabinClass'],
                "Adults" => (int)$params['adults'],
                "Children" => (int)$params['children'],
                "Infants" => (int)$params['infants'],
                "TargetCurrency" => $params['currency'],
                "Itineraries" => $itineraries
            ];

            $response = $this->flightService->searchFlights($payload);

            $response['search_type'] = $searchType;
            $response['flight_count'] = (isset($response['data'])
                && is_array($response['data'])
                && array_is_list($response['data']))
                ? count($response['data'])
                : 0;

            return $this->handleApiResponse($response, 'Flight search completed');

        } catch (ValidationException $e) {
            return $this->handleApiResponse([
                'success' => false,
                'message' => 'Validation failed',
                'data'    => $e->errors(),
                'status_code' => 422,
            ], 'Validation failed');

        } catch (\Exception $e) {
            FlightLogger::error("Flight search error", [
                'error' => $e->getMessage(),
                'input' => $request->all()
            ]);

            return $this->handleApiResponse([
                'success' => false,
                'message' => 'Unable to search flights',
                'data'    => ['error' => $e->getMessage()],
                'status_code' => 500,
            ], 'Unable to search flights');
        }
    }


    /**
     * Select a flight for pricing details
     */
    public function selectFlight(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'selectData' => 'required|string',
                'currency' => 'sometimes|in:NGN,GHS',
            ]);

            $payload = [
                'selectData' => $validated['selectData'],
                'TargetCurrency' => $validated['currency'] ?? 'NGN'
            ];
            $response = $this->flightService->selectFlight($payload);

            if (is_array($response) && !isset($response['success'])) {
                $response = ['success' => true, 'data' => $response];
            }

            return $this->handleApiResponse($response, 'Flight selection completed');

        } catch (ValidationException $e) {
            return Utility::outputData(false, 'Validation failed', $e->errors(), 422);

        } catch (\Exception $e) {
            FlightLogger::error("Flight selection error", [
                'error' => $e->getMessage(),
                'input' => $request->all()
            ]);
            return Utility::outputData(false, 'Unable to select flight', [], 500);
        }
    }

    public function bookFlight(BookFlightRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $response = $this->flightService->bookFlight($validated);

            # Persist booking for later ticketing + user history (only on provider success)
            if (($response['success'] ?? false) && isset($response['data']) && is_array($response['data'])) {
                try {
                    $booking = $this->storeFlightBooking(
                        $request->user()->id,
                        $validated,
                        $response['data']
                    );

                    $response['booking'] = $booking;
                } catch (\Throwable $bookingError) {
                    FlightLogger::error("Flight booking persistence failed", [
                        'error' => $bookingError->getMessage(),
                        'booking_id' => $validated['BookingId'] ?? null,
                    ]);
                }
            }

            return $this->handleApiResponse($response, 'Flight booking completed');

        } catch (\Throwable $e) {
            FlightLogger::error("Flight booking error", [
                'error' => $e->getMessage(),
                'booking_id' => $request->input('booking_id')
            ]);
            return Utility::outputData(false, 'Unable to book flight', [], 500);
        }
    }

    public function ticketFlight(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'BookingId' => 'required|string',
            'PnrNumber' => 'required|string',
            'Amount' => 'required|numeric|min:1',
        ]);

        $idempotencyKey = $request->attributes->get('idempotency_key');

        if ($idempotencyKey) {
            $existingTransaction = FlightTransaction::where('idempotency_key', $idempotencyKey)->first();

            if ($existingTransaction) {
                FlightLogger::log("Duplicate flight ticketing request detected", [
                    'idempotency_key' => $idempotencyKey,
                    'booking_id' => $validated['BookingId'],
                    'existing_status' => $existingTransaction->status,
                ]);

                return response()->json([
                    'success' => in_array($existingTransaction->status, ['confirmed']),
                    'message' => 'Duplicate request detected - returning cached response',
                    'data' => $existingTransaction->response_data ?? [],
                    'status' => $existingTransaction->status,
                ], $existingTransaction->status === 'confirmed' ? 200 : 400);
            }
        }

        DB::beginTransaction();

        $walletReverted = false;
        $flightTransaction = null;
        $debitResult = null;
        $userId = null;
        $totalAmount = null;
        $bookingId = null;

        try {
            $user = $request->user();
            $userId = $user->id;

            $amount = $validated['Amount'];
            $bookingId = $validated['BookingId'];
            $pnrNumber = $validated['PnrNumber'];

            $charges = PaymentServiceCharges::get('flight', 0);
            $totalAmount = $amount + $charges;

            $debitResult = $this->flightService->debitWalletAndCreateLog(
                $userId,
                $amount,
                $charges,
                $totalAmount,
                $bookingId,
                'flight_ticketing_pending',
                $idempotencyKey
            );

            $debitSuccess = (bool) ($debitResult['success'] ?? $debitResult['status'] ?? false);

            if (!$debitSuccess) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'status' => false,
                    'message' => $debitResult['message'] ?? 'Wallet debit failed',
                    'data' => $debitResult['data'] ?? [],
                ], $debitResult['status_code'] ?? 400);
            }

            if (($debitResult['data']['duplicate'] ?? false) && $idempotencyKey) {
                $existingFlight = FlightTransaction::where('idempotency_key', $idempotencyKey)->first();
                if ($existingFlight) {
                    DB::rollBack();
                    return response()->json([
                        'success' => $existingFlight->status === 'confirmed',
                        'message' => 'Transaction already processed',
                        'data' => $existingFlight->response_data ?? [],
                        'status' => $existingFlight->status,
                    ], $existingFlight->status === 'confirmed' ? 200 : 400);
                }
            }

            $flightTransaction = $this->storeFlightTransaction(
                $userId,
                $bookingId,
                $totalAmount,
                'pending',
                ['pnr_number' => $pnrNumber],
                $idempotencyKey
            );

            $response = $this->flightService->ticketFlight($bookingId, $pnrNumber);

            FlightLogger::log("Raw ticketing API response", [
                'booking_id' => $bookingId,
                'full_response' => $response,
                'data_structure' => $response['data'] ?? null,
            ]);

            # Ensure a booking record exists (backwards compat for bookings made before persistence)
            try {
                $this->ensureFlightBookingExists($userId, $bookingId, $pnrNumber);
            } catch (\Throwable $bookingError) {
                FlightLogger::error("Flight booking ensure failed", [
                    'error' => $bookingError->getMessage(),
                    'booking_id' => $bookingId,
                ]);
            }

            $bookingStatusDetails = $response['data']['BookingStatusDetails'] ?? [];
            $pnrStatus = $bookingStatusDetails['PnrStatus'] ?? null;
            $paymentStatus = $bookingStatusDetails['PaymentStatus'] ?? null;

            FlightLogger::log("Extracted status values", [
                'booking_id' => $bookingId,
                'PnrStatus' => $pnrStatus,
                'PaymentStatus' => $paymentStatus,
                'BookingStatusDetails_keys' => array_keys($bookingStatusDetails),
            ]);

            if ($pnrStatus === 'Confirmed Pnr' && $paymentStatus === 'Success') {
                $flightTransaction->update([
                    'status' => 'confirmed',
                    'response_data' => $response
                ]);

                $this->markFlightBookingConfirmed(
                    $bookingId,
                    $response['data'] ?? [],
                    $amount,
                    $charges
                );

                DB::commit();


                try {
                    $this->sendBookingInvoice($userId, $response['data'], $amount, $charges);
                } catch (\Throwable $invoiceError) {
                    FlightLogger::error("Invoice sending failed", [
                        'booking_id' => $bookingId,
                        'error' => $invoiceError->getMessage(),
                    ]);
                }

                return response()->json($response, $response['status_code'] ?? 200);

            } else {
                $this->flightService->revertWalletDebit(
                    $userId,
                    $totalAmount,
                    $bookingId,
                    'flight_ticketing_failed_revert'
                );
                $walletReverted = true;

                $flightTransaction->update([
                    'status' => 'failed',
                    'response_data' => $response
                ]);

                FlightLogger::warning("Flight ticketing failed - conditions not met", [
                    'booking_id' => $bookingId,
                    'pnr_status' => $pnrStatus,
                    'payment_status' => $paymentStatus,
                    'expected' => 'PnrStatus: Confirmed Pnr, PaymentStatus: Success',
                ]);

                DB::rollBack();

                $this->markFlightBookingStatus($bookingId, FlightBooking::STATUS_FAILED, $response['data'] ?? null);

                return response()->json([
                    'success' => false,
                    'message' => 'Ticketing failed. Booking or payment not confirmed.',
                ], 400);
            }

        } catch (\Throwable $e) {
            DB::rollBack();

            FlightLogger::error("Flight ticketing transaction failed", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'booking_id' => $validated['BookingId'] ?? 'N/A',
                'pnr_number' => $validated['PnrNumber'] ?? 'N/A',
            ]);

            $debitSucceeded = is_array($debitResult ?? null)
                && (bool) ($debitResult['success'] ?? $debitResult['status'] ?? false);

            if (!$walletReverted && $debitSucceeded && isset($userId) && isset($totalAmount) && isset($bookingId)) {
                try {
                    $this->flightService->revertWalletDebit(
                        $userId,
                        $totalAmount,
                        $bookingId,
                        'flight_ticketing_exception_revert'
                    );

                    if ($flightTransaction) {
                        $flightTransaction->update(['status' => 'failed_exception']);
                    }

                    $this->markFlightBookingStatus($bookingId, FlightBooking::STATUS_FAILED_EXCEPTION);
                } catch (\Throwable $revertError) {
                    FlightLogger::critical("Failed to revert wallet after exception", [
                        'booking_id' => $bookingId,
                        'original_error' => $e->getMessage(),
                        'revert_error' => $revertError->getMessage(),
                    ]);
                }
            }

            return response()->json([
                'success' => false,
                'message' => 'Unable to issue ticket',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred',
            ], 500);
        }
    }

    /**
     * List the authenticated user's flight bookings with filters.
     *
     * Query params:
     * - status: pending|confirmed|failed|failed_exception
     * - trip: upcoming|past|all (derived from departure_date vs today)
     * - search: matches booking id, pnr, airline, passenger name, departure/arrival code
     * - date_from / date_to: filter by departure_date (Y-m-d)
     * - per_page: 1-100 (default 15)
     */
    public function bookings(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'status' => 'sometimes|in:pending,confirmed,failed,failed_exception',
                'trip' => 'sometimes|in:upcoming,past,all',
                'search' => 'sometimes|string|max:100',
                'date_from' => 'sometimes|date',
                'date_to' => 'sometimes|date|after_or_equal:date_from',
                'per_page' => 'sometimes|integer|min:1|max:100',
            ]);

            $query = FlightBooking::forUser($request->user()->id)
                ->orderByDesc('created_at');

            if (!empty($validated['status'])) {
                $query->where('status', $validated['status']);
            }

            $trip = $validated['trip'] ?? 'all';
            if ($trip === 'upcoming') {
                $query->upcoming();
            } elseif ($trip === 'past') {
                $query->past();
            }

            if (!empty($validated['date_from'])) {
                $query->whereDate('departure_date', '>=', $validated['date_from']);
            }

            if (!empty($validated['date_to'])) {
                $query->whereDate('departure_date', '<=', $validated['date_to']);
            }

            if (!empty($validated['search'])) {
                $search = $validated['search'];
                $query->where(function ($q) use ($search) {
                    $q->where('provider_booking_id', 'LIKE', "%{$search}%")
                        ->orWhere('pnr_number', 'LIKE', "%{$search}%")
                        ->orWhere('airline_name', 'LIKE', "%{$search}%")
                        ->orWhere('lead_passenger_name', 'LIKE', "%{$search}%")
                        ->orWhere('departure_code', 'LIKE', "%{$search}%")
                        ->orWhere('arrival_code', 'LIKE', "%{$search}%");
                });
            }

            $perPage = $validated['per_page'] ?? 15;
            $bookings = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'message' => 'Flight bookings retrieved',
                'data' => $bookings->items(),
                'pagination' => [
                    'current_page' => $bookings->currentPage(),
                    'per_page' => $bookings->perPage(),
                    'total' => $bookings->total(),
                    'last_page' => $bookings->lastPage(),
                ],
            ], 200);
        } catch (ValidationException $e) {
            return Utility::outputData(false, 'Validation failed', $e->errors(), 422);
        } catch (\Throwable $e) {
            FlightLogger::error("Flight bookings fetch error", ['error' => $e->getMessage()]);
            return Utility::outputData(false, 'Unable to fetch flight bookings', [], 500);
        }
    }

    /**
     * Get a single booking belonging to the authenticated user.
     * Identifier can be the local id, provider booking id, or pnr number.
     */
    public function bookingDetails(Request $request, string $identifier): JsonResponse
    {
        try {
            $booking = FlightBooking::forUser($request->user()->id)
                ->where(function ($q) use ($identifier) {
                    $q->where('id', $identifier)
                        ->orWhere('provider_booking_id', $identifier)
                        ->orWhere('pnr_number', $identifier);
                })
                ->first();

            if (!$booking) {
                return Utility::outputData(false, 'Flight booking not found', [], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Flight booking retrieved',
                'data' => $booking,
            ], 200);
        } catch (\Throwable $e) {
            FlightLogger::error("Flight booking details error", [
                'error' => $e->getMessage(),
                'identifier' => $identifier,
            ]);
            return Utility::outputData(false, 'Unable to fetch flight booking', [], 500);
        }
    }

    /**
     * Send booking invoice email to user
     */
    private function sendBookingInvoice($userId, $bookingData, $amount, $charges): void
    {
        try {
            $user = User::find($userId);

            $flightSummary = $bookingData['FlightBookingSummary'] ?? [];
            $flightDetails = $flightSummary['FlightSummaryModel']['FlightCombination'] ?? [];
            $travellers = $flightSummary['TravellerDetails'] ?? [];
            $leadPassenger = $travellers[0] ?? [];
            $paymentDetails = $bookingData['BookingPaymentDetails'] ?? [];

            $invoiceData = [
                'invoice_number' => $bookingData['BookingId'] ?? 'N/A',
                'booking_status' => $bookingData['BookingStatusDetails']['BookingStatus'] ?? 'N/A',
                'booking_date' => $flightSummary['PnrDate'] ?? now()->toDateTimeString(),
                'pnr_number' => $flightSummary['PnrReferenceNumber'] ?? 'N/A',

                'lead_passenger' => [
                    'name' => trim(($leadPassenger['Title'] ?? '') . ' ' .
                        ($leadPassenger['FirstName'] ?? '') . ' ' .
                        ($leadPassenger['MiddleName'] ?? '') . ' ' .
                        ($leadPassenger['LastName'] ?? '')),
                    'email' => $leadPassenger['Email'] ?? $user->email,
                    'phone' => $leadPassenger['PhoneNumber'] ?? 'N/A',
                    'address' => $leadPassenger['Address'] ?? $leadPassenger['Country'] ?? 'N/A',
                ],

                'other_passengers' => array_slice(array_map(function($passenger) {
                    return trim(($passenger['Title'] ?? '') . ' ' .
                        ($passenger['FirstName'] ?? '') . ' ' .
                        ($passenger['MiddleName'] ?? '') . ' ' .
                        ($passenger['LastName'] ?? ''));
                }, $travellers), 1),

                'flights' => array_map(function($flight) {
                    $leg = $flight['FlightLegs'][0] ?? [];
                    return [
                        'airline' => $flight['AirlineName'] ?? 'N/A',
                        'flight_number' => $flight['Name'] ?? 'N/A',
                        'cabin_class' => $leg['CabinClassName'] ?? 'N/A',
                        'booking_class' => $leg['BookingClass'] ?? 'N/A',
                        'departure_location' => $flight['DepartureName'] ?? 'N/A',
                        'departure_code' => $flight['DepartureCode'] ?? 'N/A',
                        'departure_date' => isset($flight['DepartureTime']) ?
                            date('Y-m-d', strtotime($flight['DepartureTime'])) : 'N/A',
                        'departure_time' => isset($flight['DepartureTime']) ?
                            date('H:i', strtotime($flight['DepartureTime'])) : 'N/A',
                        'arrival_location' => $flight['ArrivalName'] ?? 'N/A',
                        'arrival_code' => $flight['ArrivalCode'] ?? 'N/A',
                        'arrival_date' => isset($flight['ArrivalTime']) ?
                            date('Y-m-d', strtotime($flight['ArrivalTime'])) : 'N/A',
                        'arrival_time' => isset($flight['ArrivalTime']) ?
                            date('H:i', strtotime($flight['ArrivalTime'])) : 'N/A',
                    ];
                }, $flightDetails['FlightModels'] ?? []),

                'price_details' => [
                    'amount_paid' => number_format($amount, 2),
                    'charges' => number_format($charges, 2),
                    'total' => number_format($amount + $charges, 2),
                    'currency' => $paymentDetails['TotalPrice']['CurrencyCode'] ?? 'NGN',
                    'payment_status' => $paymentDetails['PaymentStatus'] ?? 'N/A',
                    'payment_method' => $paymentDetails['PaymentMethodName'] ?? 'N/A',
                ],
            ];

            Mail::to($invoiceData['lead_passenger']['email'])
                ->send(new FlightBookingInvoice($invoiceData));


        } catch (\Exception $e) {
            FlightLogger::error("Failed to send invoice email", [
                'error' => $e->getMessage(),
                'booking_id' => $bookingData['BookingId'] ?? 'Unknown',
            ]);
        }
    }


    /**
     * Get wallet balance
     */
    public
    function walletBalance(): JsonResponse
    {
        try {
            $response = $this->flightService->walletBalance();

            return $this->handleApiResponse($response, 'Wallet balance retrieved');

        } catch (\Exception $e) {
            FlightLogger::error("Error fetching wallet balance", ['error' => $e->getMessage()]);
            return Utility::outputData(false, 'Unable to fetch wallet balance', [], 500);
        }
    }


    /**
     * Unified API response handler
     */
    private function handleApiResponse(array $response, string $defaultMessage): JsonResponse
    {
        $isSuccess = $response['success'] ?? false;
        $statusCode = $response['status_code'] ?? ($isSuccess ? 200 : 400);

        if (!$isSuccess) {
            FlightLogger::error("API Error Response", [
                'message' => $response['message'] ?? $defaultMessage,
                'status_code' => $statusCode,
                'data' => $response['data'] ?? []
            ]);

            return response()->json([
                'success' => false,
                'message' => $response['message'] ?? 'An error occurred while processing your request',
                'data' => $response['data'] ?? [],
            ], $statusCode);
        }

        $output = [
            'success'     => true,
            'message'     => $response['message'] ?? $defaultMessage,
            'data'        => $response['data'] ?? [],
        ];

        $extras = collect($response)->except(['success', 'message', 'data', 'status_code'])->all();
        $output = array_merge($output, $extras);

        return response()->json($output, $statusCode);
    }

    /**
     * Store or update a flight transaction record.
     */
    private function storeFlightTransaction(
        int $userId,
        string $reference,
        float $amount,
        string $status,
        array $flightDetails,
        ?string $idempotencyKey = null
    ): FlightTransaction {
        $data = [
            'user_id' => $userId,
            'amount' => $amount,
            'status' => $status,
            'flight_details' => $flightDetails,
        ];

        if ($idempotencyKey !== null) {
            $data['idempotency_key'] = $idempotencyKey;
        }

        return FlightTransaction::updateOrCreate(
            ['reference' => $reference],
            $data
        );
    }

    /**
     * Persist the provider booking response as a first-class booking record.
     */
    private function storeFlightBooking(int $userId, array $validated, array $bookingData): FlightBooking
    {
        $details = $this->extractTripDetails($validated, $bookingData);

        return FlightBooking::updateOrCreate(
            ['provider_booking_id' => $details['provider_booking_id']],
            array_merge(['user_id' => $userId, 'status' => FlightBooking::STATUS_PENDING], $details)
        );
    }

    /**
     * Ensure a booking row exists before ticketing (covers legacy bookings
     * created before persistence was introduced).
     */
    private function ensureFlightBookingExists(int $userId, string $bookingId, ?string $pnrNumber = null): FlightBooking
    {
        $booking = FlightBooking::where('provider_booking_id', $bookingId)->first();

        if ($booking) {
            if ($pnrNumber && !$booking->pnr_number) {
                $booking->update(['pnr_number' => $pnrNumber]);
            }

            return $booking->refresh();
        }

        return FlightBooking::create([
            'user_id' => $userId,
            'provider_booking_id' => $bookingId,
            'pnr_number' => $pnrNumber,
            'status' => FlightBooking::STATUS_PENDING,
        ]);
    }

    /**
     * Mark a booking as confirmed after successful ticketing.
     */
    private function markFlightBookingConfirmed(
        string $bookingId,
        array $ticketData,
        float $amount,
        float $charges
    ): void {
        try {
            $booking = FlightBooking::where('provider_booking_id', $bookingId)->first();

            if (!$booking) {
                return;
            }

            $details = $this->extractTripDetails([], $ticketData);

            $update = [
                'status' => FlightBooking::STATUS_CONFIRMED,
                'ticket_data' => $ticketData,
                'amount' => $amount,
                'charges' => $charges,
                'total_amount' => $amount + $charges,
            ];

            foreach (['pnr_number', 'airline_name', 'departure_code', 'arrival_code', 'departure_name', 'arrival_name', 'departure_date', 'return_date', 'currency'] as $field) {
                if (!empty($details[$field])) {
                    $update[$field] = $details[$field];
                }
            }

            if (!empty($details['flight_details'])) {
                $update['flight_details'] = $details['flight_details'];
            }

            $booking->update($update);
        } catch (\Throwable $e) {
            FlightLogger::error("Flight booking confirm update failed", [
                'error' => $e->getMessage(),
                'booking_id' => $bookingId,
            ]);
        }
    }

    /**
     * Update booking status on ticketing failure.
     */
    private function markFlightBookingStatus(string $bookingId, string $status, ?array $ticketData = null): void
    {
        try {
            $booking = FlightBooking::where('provider_booking_id', $bookingId)->first();

            if (!$booking) {
                return;
            }

            $update = ['status' => $status];

            if (is_array($ticketData)) {
                $update['ticket_data'] = $ticketData;
            }

            $booking->update($update);
        } catch (\Throwable $e) {
            FlightLogger::error("Flight booking status update failed", [
                'error' => $e->getMessage(),
                'booking_id' => $bookingId,
            ]);
        }
    }

    /**
     * Pull the important, filterable trip details out of the
     * book/ticket request + provider response (defensively).
     */
    private function extractTripDetails(array $validated, array $data): array
    {
        $providerBookingId = $data['BookingId']
            ?? $validated['BookingId']
            ?? $data['bookingId']
            ?? null;

        $summary = $data['FlightBookingSummary'] ?? $data['flightBookingSummary'] ?? [];
        $combination = $summary['FlightSummaryModel']['FlightCombination'] ?? [];
        $flightModels = $combination['FlightModels'] ?? $data['FlightModels'] ?? [];
        $firstFlight = $flightModels[0] ?? [];
        $secondFlight = $flightModels[1] ?? [];

        $passengers = $validated['PassengerDetails']
            ?? $summary['TravellerDetails']
            ?? $data['TravellerDetails']
            ?? [];
        $leadPassenger = $passengers[0] ?? [];

        $paymentDetails = $data['BookingPaymentDetails'] ?? $data['bookingPaymentDetails'] ?? [];
        $totalPrice = $paymentDetails['TotalPrice'] ?? $data['TotalPrice'] ?? [];

        $departureDate = $firstFlight['DepartureTime']
            ?? $summary['PnrDate']
            ?? $validated['TravelDate']
            ?? null;

        $returnDate = $secondFlight['DepartureTime']
            ?? $validated['ReturningDate']
            ?? null;

        $leadName = trim(implode(' ', array_filter([
            $leadPassenger['Title'] ?? '',
            $leadPassenger['FirstName'] ?? '',
            $leadPassenger['MiddleName'] ?? '',
            $leadPassenger['LastName'] ?? '',
        ])));

        return [
            'provider_booking_id' => $providerBookingId,
            'pnr_number' => $summary['PnrReferenceNumber']
                ?? $data['PnrNumber']
                    ?? $data['PnrReferenceNumber']
                    ?? $data['pnrNumber']
                    ?? null,
            'airline_name' => $firstFlight['AirlineName'] ?? null,
            'departure_code' => $firstFlight['DepartureCode'] ?? null,
            'arrival_code' => $firstFlight['ArrivalCode'] ?? null,
            'departure_name' => $firstFlight['DepartureName'] ?? null,
            'arrival_name' => $firstFlight['ArrivalName'] ?? null,
            'departure_date' => $this->safeParseDate($departureDate),
            'return_date' => $this->safeParseDate($returnDate),
            'passenger_count' => is_array($passengers) ? max(count($passengers), 1) : 1,
            'lead_passenger_name' => $leadName !== '' ? $leadName : null,
            'lead_passenger_email' => $leadPassenger['Email'] ?? null,
            'currency' => $totalPrice['CurrencyCode'] ?? 'NGN',
            'passengers' => is_array($passengers) ? array_values($passengers) : null,
            'flight_details' => !empty($combination) ? $combination : (!empty($flightModels) ? ['FlightModels' => $flightModels] : null),
            'booking_data' => $data,
        ];
    }

    private function safeParseDate(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Get airports list (raw debug)
     */
    public function airportsRaw(): JsonResponse
    {
        try {
            $response = $this->flightService->getAirports();

            return Utility::outputData(
                $response['success'],
                $response['message'],
                $response['data'] ?? [],
                $response['status_code'] ?? ($response['success'] ? 200 : 400)
            );

        } catch (\Exception $e) {
            FlightLogger::error("Error fetching airports (raw)", ['error' => $e->getMessage()]);
            return Utility::outputData(false, 'Unable to fetch airports list', [], 500);
        }
    }


}
