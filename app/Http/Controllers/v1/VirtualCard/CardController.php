<?php

namespace App\Http\Controllers\v1\VirtualCard;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateNairaCardRequest;
use App\Http\Requests\UpdateNairaCardDeliveryRequest;
use App\Models\CardTransaction;
use App\Services\CardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CardController extends Controller
{
    protected CardService $cardService;

    public function __construct(CardService $cardService)
    {
        $this->cardService = $cardService;
    }

    /**
     * Create a new Naira card for the authenticated user
     */
    public function createNairaCard(CreateNairaCardRequest $request)
    {
        $validated = $request->validated();
        $user = $request->user();

        try {
            $this->cardService->createNairaCardUser($user, $validated['address'] ?? []);

            $result = $this->cardService->createNairaCard(
                $user,
                $validated['type'],
                $validated['brand'],
                $validated['address'] ?? [],
                $validated['number'] ?? null
            );

            return response()->json($result, 200);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'trace'   => config('app.debug') ? $e->getTrace() : [],
            ], 400);
        }
    }

    /**
     * View the physical card for the authenticated user.
     */
    public function viewPhysicalCard(Request $request): JsonResponse
    {
        $user = $request->user();
        $card = $user->physical_card;

        if (!$card) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No physical card found for this user.'
            ], 404);
        }

        try {
            $data = $this->cardService->viewCard($card->card_id);

            return response()->json([
                'status' => 'success',
                'data'   => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }


    /**
     * View the history of physical card for the authenticated user.
     */
    public function viewCardHistory(Request $request): JsonResponse
    {
        $user = $request->user();
        $card = $user->physical_card;

        if (!$card) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No physical card found for this user.'
            ], 404);
        }

        try {
            $data = $this->cardService->viewCardHistory($card->card_id);

            return response()->json([
                'status' => 'success',
                'data'   => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Change the pin of physical card for the authenticated user.
     */
    public function changePin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'old_pin' => 'required|string|size:4',
            'new_pin' => 'required|string|size:4',
        ]);

        $user = $request->user();
        $card = $user->physical_card;

        if (!$card) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No physical card found for this user.'
            ], 404);
        }

        try {
            $data = $this->cardService->changePin(
                $card->card_id,
                $validated['old_pin'],
                $validated['new_pin']
            );

            return response()->json([
                'status' => 'success',
                'message' => 'PIN changed successfully',
                'data'   => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reset the pin of the physical card for the authenticated user.
     */
    public function resetPin(Request $request): JsonResponse
    {
        $isWhiteProvider = strtolower($this->cardService->getNairaCardProvider()) === 'white';

        $validated = $request->validate([
            'new_pin' => 'required|string|size:4',
            'cvv'     => $isWhiteProvider ? 'required|string|size:3' : 'nullable|string|size:3',
        ]);

        $user = $request->user();
        $card = $user->physical_card;

        if (!$card) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No physical card found for this user.'
            ], 404);
        }

        try {
            $data = $this->cardService->resetPin(
                $card->card_id,
                $validated['new_pin'],
                $validated['cvv'] ?? null
            );

            return response()->json([
                'status'  => 'success',
                'message' => 'PIN reset successfully',
                'data'    => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Enable 2FA for the physical card for the authenticated user.
     */
    public function  enable2fa(Request $request): JsonResponse
    {
        $user = $request->user();
        $card = $user->physical_card;

        if (!$card) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No physical card found for this user.'
            ], 404);
        }

        try {
            $data = $this->cardService->enable2fa($card->card_id);

            return response()->json([
                'status' => 'success',
                'data'   => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * create Dispute for the physical card for the authenticated user.
     */
    public function createDispute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reason'         => 'required|string|in:other,canceled,not_received,fraudulent,duplicate,product_not_as_described,service_not_as_described',
            'explanation'    => 'required|string|min:10',
            'transaction_id' => 'required|string',
        ]);

        $user = $request->user();
        $ownsTransaction = CardTransaction::where('transaction_id', $validated['transaction_id'])
            ->where('user_id', $user->id)
            ->exists();

        if (!$ownsTransaction) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Transaction not found for your card.',
            ], 403);
        }

        try {
            $data = $this->cardService->createDispute(
                $validated['reason'],
                $validated['explanation'],
                $validated['transaction_id']
            );

            return response()->json([
                'status'     => 'success',
                'message'    => 'Dispute created successfully',
                'dispute_id' => $data['dispute_id'] ?? null,
                'data'       => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update card status (activate/deactivate)
     */
    public function updateCardStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:active,inactive',
        ]);

        $user = $request->user();
        $card = $user->physical_card;

        if (!$card) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No physical card found for this user.'
            ], 404);
        }

        try {
            $data = $this->cardService->updateCardStatus(
                $card->card_id,
                $validated['status']
            );

            $card->update(['status' => $validated['status']]);

            return response()->json([
                'status' => 'success',
                'message' => "Card {$validated['status']} successfully",
                'data'   => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store delivery details for the authenticated user's card.
     */
    public function updateAddress(UpdateNairaCardDeliveryRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $card = $user->physical_card;

            if (!$card) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'No card found for this user'
                ], 404);
            }

            $attributes = $request->deliveryAttributes();
            if (empty($attributes)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'At least one delivery address field is required.'
                ], 422);
            }

            $card->update($attributes);

            return response()->json([
                'status'  => 'success',
                'message' => 'Delivery details updated successfully',
                'data'    => $card->fresh()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }


    /**
     * Get charges and delivery fees for a card.
     */
    public function getFees(Request $request): JsonResponse
    {
        try
        {
        $data = $this->cardService->getTransactionFees($request->input('type', 'physical_card'), $request->input('state', 'lagos'));

            return response()->json([
                'status' => 'success',
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }



}
