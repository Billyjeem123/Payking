<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use App\Models\GiftCardList;
use App\Services\GiftCardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminGiftCardController extends Controller
{
    protected GiftCardService $service;

    public function __construct(GiftCardService $service)
    {
        $this->service = $service;
    }

    /** List sellable cards
     */
    public function index(Request $request)
    {
        $cards = $this->service->listSellableCards($request->all());
        return response()->json([
            'status' => true,
            'data'   => $cards,
        ]);
    }

    /**
     * Get sub-categories for a category
     */
    public function subCategories(int $categoryId)
    {
        $subCategories = $this->service->getSubCategoriesByCategory($categoryId);
        return response()->json([
            'status' => true,
            'data'   => $subCategories,
        ]);
    }

    /**
     * List sellable cards for auth user
     */
    public function myList(Request $request)
    {
        $filters = $request->only(['status']);

        $cards = $this->service->getUserGiftCards($request->user(), $filters);

        return response()->json([
            'status' => true,
            'data'   => $cards,
        ]);
    }



    /**
     * Create a gift card sale
     */
    public function sell(Request $request)
    {
        $validated = $request->validate([
            'type_id'   => 'required|exists:gift_card_lists,id',
            'country'   => 'required|string|max:100',
            'amount'    => 'required|numeric|min:1',
            'image'     => 'required|file|mimes:jpg,jpeg,png|max:5120',
            'code'      => 'required|string|max:255',
        ]);

        $giftCard = $this->service->createGiftCard($validated, $request->user());

        return response()->json([
            'status'  => true,
            'message' => 'Gift card submitted for evaluation.',
            'data'    => $giftCard,
        ], 201);
    }


    public function store(Request $request)
    {
        $data = $request->validate([
            'category_id' => 'required|exists:gift_card_categories,id',
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string',
            'rate'        => 'required|numeric|min:1',
            'logo'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:12288',
            'status'      => 'nullable|in:active,inactive',
        ]);

        try {
            if ($request->hasFile('logo')) {
                $data['logo'] = $request->file('logo');
            }

            $this->service->store($data);

            return redirect()->back()->with('success', 'GiftCard type stored successfully.');
        } catch (\Throwable $e) {
            \Log::error('Failed to store GiftCard type', [
                'message'   => $e->getMessage(),
                'exception' => get_class($e),
                'has_file'  => $request->hasFile('logo'),
                'file_name' => $request->file('logo')?->getClientOriginalName(),
            ]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Failed to store GiftCard type: ' . $e->getMessage());
        }
    }


    /**
     * Update a gift card list item.
     */
    public function update(Request $request, GiftCardList $giftCardList)
    {
        $data = $request->validate([
            'category_id' => 'sometimes|exists:gift_card_categories,id',
            'name'        => 'sometimes|string|max:255',
            'rate'        => 'sometimes|numeric|min:1',
            'description' => 'nullable|string',
            'logo'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:12288',
            'status'      => 'nullable|in:active,inactive',
        ]);

        try {
            if ($request->hasFile('logo')) {
                $data['logo'] = $request->file('logo');
            }

            $this->service->update($giftCardList, $data);

            return redirect()->back()->with('success', 'GiftCard type updated successfully.');
        } catch (\Throwable $e) {
            \Log::error('Failed to update GiftCard type', [
                'id'        => $giftCardList->id,
                'message'   => $e->getMessage(),
                'exception' => get_class($e),
                'has_file'  => $request->hasFile('logo'),
                'file_name' => $request->file('logo')?->getClientOriginalName(),
            ]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Failed to update GiftCard type: ' . $e->getMessage());
        }
    }
    /** Confirm and pay a user
     * @param Request $request
     * @return RedirectResponse
     */
    public function confirm(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:gift_cards,id',
            'evaluated_value' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $giftCard = GiftCard::findOrFail($request->id);

        if ($request->filled('evaluated_value')) {
            $giftCard->update([
                'evaluated_value' => $request->evaluated_value,
                'notes' => $request->notes,
                'status' => 'evaluated',
            ]);
        }

        $this->service->confirmPayment($giftCard);

        return redirect()
            ->route('gift-cards.show', $giftCard->id)
            ->with('success', 'Gift card approved and user credited successfully.');
    }

    public function reject(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:gift_cards,id',
            'notes' => 'required|string|max:1000',
        ]);

        $giftCard = GiftCard::findOrFail($request->id);
        $giftCard->update([
            'status' => 'rejected',
            'notes' => $request->notes,
        ]);

        return redirect()
            ->route('gift-cards.show', $giftCard->id)
            ->with('success', 'Gift card transaction rejected successfully.');
    }


    /**
     * Delete a gift card list item.
     */
    public function destroy(GiftCardList $giftCardList): RedirectResponse
    {
        $this->service->delete($giftCardList);

        return redirect()->back()->with('success', 'Gift card list item deleted successfully.');
    }
}

