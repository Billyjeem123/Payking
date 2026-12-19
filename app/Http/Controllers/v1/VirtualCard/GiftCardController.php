<?php

namespace App\Http\Controllers\v1\VirtualCard;

use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use App\Models\GiftCardList;
use App\Services\GiftCardService;
use App\Services\GiftCardVendingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GiftCardController extends Controller
{
    protected GiftCardVendingService $vendingService;

    public function __construct(GiftCardVendingService $vendingService)
    {
        $this->vendingService = $vendingService;
    }

    /**
     * List sellable cards catalog dynamically
     */
    public function countries(Request $request): JsonResponse
    {
        return $this->vendingService->getBuyGiftCardAvailableContries($request->all());
    }


    /**
     * List sellable cards catalog dynamically
     */
    public function getProductByCountry(Request $request): JsonResponse
    {
        return $this->vendingService->getGiftCardProductByCountry($request->all());
    }

    /**
     * List sellable cards catalog dynamically
     */
    public function index(Request $request): JsonResponse
    {
        return $this->vendingService->listSellableCards($request->all());
    }

    /**
     * Get sub-categories/rates dynamically
     */
    public function subCategories($categoryId): JsonResponse
    {
        return $this->vendingService->getSubCategoriesByCategory($categoryId);
    }

    /**
     * Sell a gift card dynamically via Active Provider
     */
    public function sell(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type_id'          => 'required|string',
            'country'          => 'required|string|max:100',
            'amount'           => 'required|numeric|min:1',
            'image'            => 'nullable|file|mimes:jpg,jpeg,png|max:4096',
            'code'             => 'nullable|string|min:10|max:255', // Enforce min 10 chars required by Sogo
            'card_type'        => 'nullable|string|in:ecode,physical',
            'currency'         => 'nullable|string|max:10',
            'slug'             => 'nullable|string',
            'sub_type'         => 'nullable|string',
            'specific_country' => 'nullable|string',
        ]);

        return $this->vendingService->sellGiftCard($validated, $request->user());
    }

    public function calculatePrice(Request $request)
    {
        return $this->vendingService->calculatePrice($request->all(), $request->user());

    }

    public function purchase(Request $request )
    {
        return $this->vendingService->buyGiftCard($request->all(), $request->user());

    }
}
