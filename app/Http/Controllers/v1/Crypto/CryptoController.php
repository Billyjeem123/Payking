<?php

namespace App\Http\Controllers\v1\Crypto;

use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use App\Http\Controllers\Controller;
use App\Http\Requests\GetWithdrawalFeeRequest;
use App\Http\Requests\GlobalRequest;
use App\Http\Requests\SellCryptoRequest;
use App\Http\Resources\CryptoTransactionResource;
use App\Models\CryptoTransaction;
use App\Services\CryptoService;
use App\Services\QuidaxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CryptoController extends Controller
{
    private CryptoService $service;
    public  $tracker;
    public $quidaxService;

    public function __construct(CryptoService $service, QuidaxService $quidaxService){

        $this->service = $service;
        $this->quidaxService = $quidaxService;


    }
    public function allProviders($id = null): JsonResponse
    {
        try {
            if ($id !== null) {
                $provider = $this->service->fetchSingleProvider($id);

                return Utility::outputData(true, 'Provider fetched successfully', $provider, 200);
            }

            $providers = $this->service->fetchAllProviders();

            return Utility::outputData(true, 'Providers fetched successfully', $providers, 200);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            #   specifically handle not found
            return Utility::outputData(false, 'Provider not found', [], 404);

        } catch (\Throwable $e) {
            Log::error('Error fetching crypto providers: ' . $e->getMessage());

            return Utility::outputData(false, 'Unable to fetch providers', [], 500);
        }
    }

    public function sellCrypto(SellCryptoRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();

            $transaction = $this->service->processSellOrder($validatedData, auth()->id());

            return Utility::outputData(true, 'Transaction submitted successfully. Pending admin approval.', $transaction, 201);
        } catch (\Exception $e) {
            Log::error("Error during crypto sell: " . $e->getMessage());

            return Utility::outputData(false, $e->getMessage(), [], 500);
        }
    }


    public function getCryptoDashboard(): JsonResponse
    {
        try {
            $userId = auth()->id();

            #   Delegate data fetching and formatting to the Service
            $data = $this->service->getCryptoDashboardData($userId);

            return Utility::outputData(true, 'Crypto dashboard data retrieved successfully', $data, 200);
        } catch (\Exception $e) {
            Log::error("Error fetching Crypto Dashboard: " . $e->getMessage());

            return Utility::outputData(false, 'Unable to load dashboard data', [Utility::getExceptionDetails($e)], 500);
        }
    }


    public function myCryptoTransactionHistory(GlobalRequest $request, $id = null): JsonResponse
    {
        try {
            $filters = $request->validated();

            #   1. Single Transaction Detail View
            if ($id) {
                $transaction = $this->service->getUserCryptoTransactionById($id);
                if (!$transaction) {
                    return Utility::outputData(false, "Crypto transaction not found", null, 404);
                }
                return Utility::outputData(true, "Transaction retrieved", new UserTransactionResource($transaction), 200);
            }

            #   2. Paginated List View
            $transactions = $this->service->getAllUserCryptoTransactions($filters);

            return Utility::outputData(true, "Crypto transactions retrieved", [
                'data' => CryptoTransactionResource::collection($transactions['data']),
                'pagination' => $transactions['pagination']
            ], 200);

        } catch (Throwable $e) {
            Log::error("Crypto History Error: " . $e->getMessage());
            return Utility::outputData(false, "Unable to fetch crypto history", [], 500);
        }
    }

        public function getLivePreview001(Request $request)
        {
            $request->validate([
                'from_currency' => 'required|string', #   e.g., 'ngn' (for buy) or 'btc' (for sale)
                'to_currency'   => 'required|string', #   e.g., 'btc' (for buy) or 'ngn' (for sale)
                'amount'        => 'required|numeric|min:0', #   The user's typed input amount
            ]);

            $from = strtolower($request->from_currency);
            $to = strtolower($request->to_currency);
            $amountInput = (float) $request->amount;

            #   Identify if this is a BUY (Fiat to Crypto) or a SALE (Crypto to Fiat)
            $isBuyingCrypto = ($from === 'ngn');

            #   1. Fetch fee rules based on the crypto asset involved
            $cryptoAsset = $isBuyingCrypto ? $to : $from;
            $provider = DB::table('crypto_providers')
                ->where('service_id', $cryptoAsset)
                ->first();

            $feePercentage = $provider ? (float) $provider->transfer_fee : 1.0;
            $minimumAllowed = $provider ? (float) $provider->minimum_amount : 0;
            $user = Auth::user();

            $quidax_user_id = $user->quidaxAccount->quidax_user_id ;


            try {

                #   -----------------------------------------------------------------
                #    THE MATHEMATICAL ROUTING BLOCK (Based on our explanation)
                #   -----------------------------------------------------------------
                if ($isBuyingCrypto) {
                    #   CASE B: User wants to spend a total fixed amount of Naira (e.g., ₦100)
                    $user_pays_fiat_total = $amountInput;

                    #   Deduct your platform fee percentage upfront before asking Quidax
                    $net_fiat_sent_to_quidax = $user_pays_fiat_total / (1 + ($feePercentage / 100));
                    $your_platform_profit_fiat = $user_pays_fiat_total - $net_fiat_sent_to_quidax;


                    #   Request Quote from Quidax using the remaining clean Net Naira
                    $response = $this->quidaxService->createBuyAndSellSwapQuote($quidax_user_id, $from, $to, $net_fiat_sent_to_quidax);
                } else {
                    #   CASE A: User is selling a fixed amount of Crypto (e.g., 2.5 BTC)
                    #   Request Quote from Quidax for the raw, total crypto volume
                    $response = $this->quidaxService->createBuyAndSellSwapQuote($quidax_user_id, $from, $to, $amountInput);
                }



                #   Validate Quidax API execution status wrapper safely
                if (!$response || !isset($response['success']) || $response['success'] !== true) {
                    return Utility::outputData(false, $response['message'] ?? 'Failed to retrieve quotation data', [], 400);
                }


                $quoteData = $response['data']['data'] ?? [];
                if (!isset($quoteData['to_amount'])) {
                    return response()->json(['is_valid' => false, 'message' => 'Malformed quotation structure received from liquidity provider.'], 422);
                }

                $quidaxOutputAmount = (float) $quoteData['to_amount'];

                #   -----------------------------------------------------------------
                #   🎯 PAYOUT SUMMARY COMPUTATION BLOCK
                #   -----------------------------------------------------------------
                if ($isBuyingCrypto) {
                    #   Quidax tells us exactly how much crypto that Net Naira bought
                    $total_crypto_user_receives = $quidaxOutputAmount;
                    $isValid = $total_crypto_user_receives >= $minimumAllowed;

                    $payload = [
                        'swap_id'                    => $quoteData['id'],
                        'trade_type'                 => 'BUY_CRYPTO',
                        'user_pays_fiat_total'       => number_format($user_pays_fiat_total, 2, '.', ''),
                        'net_fiat_sent_to_quidax'    => number_format($net_fiat_sent_to_quidax, 2, '.', ''),
                        'platform_fee_percentage'    => $feePercentage,
                        'your_platform_profit_fiat'  => number_format($your_platform_profit_fiat, 2, '.', ''),
                        'total_crypto_user_receives' => number_format($total_crypto_user_receives, 8, '.', ''),
                    ];
                } else {
                    #   Quidax tells us the gross wholesale Naira generated from the crypto sale
                    $quidax_raw_fiat_generated = $quidaxOutputAmount;

                    #   Deduct your platform percentage fee profit cut from the Naira pool
                    $your_platform_profit_fiat = $quidax_raw_fiat_generated * ($feePercentage / 100);
                    $total_fiat_user_receives  = $quidax_raw_fiat_generated - $your_platform_profit_fiat;
                    $isValid = $amountInput >= $minimumAllowed;

                    $payload = [
                        'swap_id'                   => $quoteData['id'],
                        'trade_type'                => 'SELL_CRYPTO',
                        'input_crypto_amount'       => number_format($amountInput, 8, '.', ''),
                        'quidax_raw_fiat_generated' => number_format($quidax_raw_fiat_generated, 2, '.', ''),
                        'platform_fee_percentage'   => $feePercentage,
                        'your_platform_profit_fiat' => number_format($your_platform_profit_fiat, 2, '.', ''),
                        'total_fiat_user_receives'  => number_format($total_fiat_user_receives, 2, '.', ''),
                    ];
                }

                #   4. Calculate Quote Expiry Lifespan Window
                $expiresIn = 15;
                if (isset($quoteData['expires_at'], $quoteData['created_at'])) {
                    $expiresIn = strtotime($quoteData['expires_at']) - strtotime($quoteData['created_at']);
                }

                #   Append unified global control properties to payload
                $payload['is_valid']   = $isValid;
                $payload['expires_in'] = $expiresIn > 0 ? $expiresIn : 15;
                $payload['message']    = $isValid ? null : "Amount must satisfy minimum requirement profile of " . $minimumAllowed . " " . strtoupper($cryptoAsset);

                return response()->json($payload);

            } catch (\Throwable $e) {
                Web3Logger::error("Failed to generate combined swap matrix preview: " . $e->getMessage());

                return response()->json([
                    'is_valid' => false,
                    'message'  => 'Internal exchange pricing engine error.',
                    'data'     => method_exists(Utility::class, 'getExceptionDetails') ? Utility::getExceptionDetails($e) : ['error' => $e->getMessage()]
                ], 500);
            }
        }


    public function getLivePreview(Request $request)
    {
        try {
            $request->validate([
                'from_currency' => 'required|string', # e.g., 'ngn'
                'to_currency'   => 'required|string', # e.g., 'trx'
                'amount'        => 'required|numeric|gt:0',
                'network'       => 'nullable|string', # e.g., 'trc20'
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'is_valid' => false,
                'message'  => $e->validator->errors()->first(),
                'errors'   => $e->validator->errors()
            ], 422);
        }

        $from = strtolower($request->from_currency);
        $to = strtolower($request->to_currency);
        $amountInput = (float) $request->amount;
        $network = $request->input('network', 'trc20');

        $isBuyingCrypto = ($from === 'ngn');
        $cryptoAsset = $isBuyingCrypto ? $to : $from;

        // Check if the user is authenticated
        $user = Auth::user();
        if (!$user) {
            return response()->json([
                'is_valid' => false,
                'message'  => 'User authentication required.'
            ], 401);
        }

        // Check if the user's Quidax sub-account exists
        if (!$user->quidaxAccount || !$user->quidaxAccount->quidax_user_id) {
            return response()->json([
                'is_valid' => false,
                'message'  => 'Your account is not linked to the liquidity provider.'
            ], 403);
        }

        $quidax_user_id = $user->quidaxAccount->quidax_user_id;

        // Fetch provider settings
        $provider = DB::table('crypto_providers')->where('service_id', $cryptoAsset)->first();
        if (!$provider) {
            return response()->json([
                'is_valid' => false,
                'message'  => 'The requested crypto asset is currently unsupported.'
            ], 404);
        }

        $feePercentage = (float) ($provider->transfer_fee ?? 0.0);
        $minimumAllowed = (float) ($provider->minimum_amount ?? 0);

        try {
            # -----------------------------------------------------------------
            #  NETWORK GAS FEE RESOLUTION
            # -----------------------------------------------------------------
            $networkFeeCrypto = 0.0;
            $networkFeeFiat = 0.0;

            if ($isBuyingCrypto) {
                # Get the live network fee from Quidax for this asset/network combo
                $feeRules = $this->quidaxService->calculateWithdrawalFee($cryptoAsset, $amountInput, $network);
                if (!empty($feeRules['success'])) {
                    $networkFeeCrypto = (float) ($feeRules['quidax_network_fee'] ?? 0.0);
                }

                # Get the exact, live market rate of this specific coin in Naira
                $liveCoinNgnRate = (float) $this->quidaxService->getLiveNgnRateOfCrypto($cryptoAsset);

                # Multiply the crypto gas fee by its live NGN market value
                $networkFeeFiat = $networkFeeCrypto * $liveCoinNgnRate;
            }

            # -----------------------------------------------------------------
            #  MATHEMATICAL ROUTING WITH GAS INCLUDED
            # -----------------------------------------------------------------
            if ($isBuyingCrypto) {
                $user_pays_fiat_total = $amountInput;

                # 1. Deduct your platform percentage fee upfront
                $fiatAfterPlatformFee = $user_pays_fiat_total / (1 + ($feePercentage / 100));
                $your_platform_profit_fiat = $user_pays_fiat_total - $fiatAfterPlatformFee;

                # 2. Deduct the fiat cost of the network gas fee
                $net_fiat_sent_to_quidax = $fiatAfterPlatformFee - $networkFeeFiat;

                if ($net_fiat_sent_to_quidax <= 0) {
                    return response()->json([
                        'is_valid' => false,
                        'message'  => 'Amount entered is too low to cover network gas fees.'
                    ], 422);
                }

                # 3. Request quote using only the remaining clean Net Naira
                $response = $this->quidaxService->createBuyAndSellSwapQuote($quidax_user_id, $from, $to, $net_fiat_sent_to_quidax);
            } else {
                # Selling crypto (No withdrawal network fee applies to sales)
                $response = $this->quidaxService->createBuyAndSellSwapQuote($quidax_user_id, $from, $to, $amountInput);
            }

            # -----------------------------------------------------------------
            #  PAYOUT SUMMARY COMPUTATION
            # -----------------------------------------------------------------
            if (!$response || !isset($response['success']) || $response['success'] !== true) {
                return response()->json([
                    'is_valid' => false,
                    'message'  => $response['message'] ?? 'Unable to retrieve quotation data from liquidity provider.'
                ], 422);
            }

            $quoteData = $response['data']['data'] ?? [];
            if (!isset($quoteData['to_amount'])) {
                return response()->json([
                    'is_valid' => false,
                    'message'  => 'Malformed quotation structure received from liquidity provider.'
                ], 422);
            }

            $quidaxOutputAmount = (float) $quoteData['to_amount'];

            if ($isBuyingCrypto) {
                $total_crypto_user_receives = $quidaxOutputAmount;
                $isValid = $total_crypto_user_receives >= $minimumAllowed;

                $payload = [
                    'swap_id'                     => $quoteData['id'],
                    'trade_type'                  => 'BUY_CRYPTO',
                    'user_pays_fiat_total'        => number_format($user_pays_fiat_total, 2, '.', ''),
                    'network_gas_fee_fiat'        => number_format($networkFeeFiat, 2, '.', ''),
                    'network_gas_fee_crypto'      => number_format($networkFeeCrypto, 8, '.', ''),
                    'net_fiat_sent_to_quidax'     => number_format($net_fiat_sent_to_quidax, 2, '.', ''),
                    'your_platform_profit_fiat'   => number_format($your_platform_profit_fiat, 2, '.', ''),
                    'total_crypto_user_receives'  => number_format($total_crypto_user_receives, 8, '.', ''),
                    'platform_fee_percentage'     => $feePercentage,
                ];
            } else {
                $quidax_raw_fiat_generated = $quidaxOutputAmount;
                $your_platform_profit_fiat = $quidax_raw_fiat_generated * ($feePercentage / 100);
                $total_fiat_user_receives  = $quidax_raw_fiat_generated - $your_platform_profit_fiat;
                $isValid = $amountInput >= $minimumAllowed;

                $payload = [
                    'swap_id'                   => $quoteData['id'],
                    'trade_type'                => 'SELL_CRYPTO',
                    'input_crypto_amount'       => number_format($amountInput, 8, '.', ''),
                    'quidax_raw_fiat_generated' => number_format($quidax_raw_fiat_generated, 2, '.', ''),
                    'platform_fee_percentage'   => $feePercentage,
                    'your_platform_profit_fiat' => number_format($your_platform_profit_fiat, 2, '.', ''),
                    'total_fiat_user_receives'  => number_format($total_fiat_user_receives, 2, '.', ''),
                ];
            }

            $expiresIn = 15;
            if (isset($quoteData['expires_at'], $quoteData['created_at'])) {
                $expiresIn = strtotime($quoteData['expires_at']) - strtotime($quoteData['created_at']);
            }

            $payload['is_valid']   = $isValid;
            $payload['expires_in'] = $expiresIn > 0 ? $expiresIn : 15;
            $payload['message']    = $isValid ? null : "Amount must satisfy minimum requirement profile of " . $minimumAllowed . " " . strtoupper($cryptoAsset);

            if ($isValid && !empty($quoteData['id'])) {
                $quoteCacheTtl = (int) $payload['expires_in'];
                \Illuminate\Support\Facades\Cache::put(
                    "platform_trade_quote:{$user->id}:{$quoteData['id']}",
                    array_merge($payload, [
                        'user_id'    => $user->id,
                        'service_id' => $cryptoAsset,
                        'currency'   => 'NGN',
                        'network'    => $network,
                    ]),
                    now()->addSeconds($quoteCacheTtl)
                );
            }

            return response()->json($payload, 200);

        } catch (\GuzzleHttp\Exception\ClientException $e) {
            // Handle 4xx HTTP responses from Quidax API
            $responseBody = json_decode($e->getResponse()->getBody()->getContents(), true);
            $message = $responseBody['message'] ?? 'Liquidity provider rejected swap quotation request.';

            Web3Logger::error("Quidax client exception on swap preview: " . $e->getMessage());

            return response()->json([
                'is_valid' => false,
                'message'  => $message,
            ], 422);

        } catch (\GuzzleHttp\Exception\ServerException | \GuzzleHttp\Exception\ConnectException $e) {
            // Handle 5xx HTTP server timeouts or outages from Quidax
            Web3Logger::error("Quidax API connection/server failure: " . $e->getMessage());

            return response()->json([
                'is_valid' => false,
                'message'  => 'Liquidity provider service is temporarily unavailable. Please try again shortly.',
            ], 503);

        } catch (\Throwable $e) {
            // Handle true internal system crashes
            Web3Logger::error("Failed to generate combined swap matrix preview: " . $e->getMessage());

            return response()->json([
                'is_valid' => false,
                'message'  => 'Internal pricing calculation error.',
                'error'    => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }








}
