<?php

namespace App\Services;

use App\Models\GiftCard;
use App\Models\GiftCardCategory;
use App\Models\GiftCardList;
use App\Models\TransactionLog;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class GiftCardService
{
    protected UploadService $uploadService;

    public function __construct(UploadService $uploadService)
    {
        $this->uploadService = $uploadService;
    }

    public function listSellableCards(array $filters = []): JsonResponse
    {
        $cards = GiftCardCategory::query()
            ->where('status', 'active')
            ->when(!empty($filters['search']), fn($q) => $q->where('name', 'like', '%' . $filters['search'] . '%'))
            ->get();

        return response()->json([
            'status' => true,
            'data'   => $cards,
        ], 200);
    }

    /**
     * Get sub-categories for a selected category.
     */
    public function getSubCategoriesByCategory($categoryId): JsonResponse
    {
        $subCategories = GiftCardList::query()
            ->where('category_id', $categoryId)
            ->where('status', 'active')
            ->get();

        return response()->json([
            'status' => true,
            'data'   => $subCategories,
        ], 200);
    }



    /**
     * Store a new gift card list.
     *
     * @throws \Throwable
     */
    public function store(array $data): GiftCardList
    {
        $logoPath = $data['logo_path'] ?? null;

        if (!empty($data['logo'])) {
            $file = $data['logo'];

            if (!$file instanceof UploadedFile || !$file->isValid()) {
                $uploadError = $file instanceof UploadedFile
                    ? $file->getErrorMessage()
                    : 'No valid logo file was received.';

                throw new \RuntimeException('Logo upload failed: ' . $uploadError);
            }

            // Upload to Cloudinary via UploadService (same flow as uploadBanner)
            $uploaded = $this->uploadService->processSingleImageUpload([
                'image' => $file,
            ]);

            if (empty($uploaded['url']) || empty($uploaded['path'])) {
                throw new \RuntimeException('The image upload service did not return a valid upload response.');
            }

            $logoPath = $uploaded['url'];
        }

        return GiftCardList::create([
            'category_id' => $data['category_id'] ?? null,
            'name'        => $data['name'],
            'description' => $data['description'] ?? null,
            'rate'        => $data['rate'],
            'logo_path'   => $logoPath,
            'status'      => $data['status'] ?? 'active',
        ]);
    }

    /**
     * Update a gift card list item.
     *
     * @throws \Throwable
     */
    public function update(GiftCardList $giftCardList, array $data): GiftCardList
    {
        $logoPath = $data['logo_path'] ?? $giftCardList->logo_path;

        if (!empty($data['logo'])) {
            $file = $data['logo'];

            if (!$file instanceof UploadedFile || !$file->isValid()) {
                $uploadError = $file instanceof UploadedFile
                    ? $file->getErrorMessage()
                    : 'No valid logo file was received.';

                throw new \RuntimeException('Logo upload failed: ' . $uploadError);
            }

            $uploaded = $this->uploadService->processSingleImageUpload([
                'image' => $file,
            ]);

            if (empty($uploaded['url']) || empty($uploaded['path'])) {
                throw new \RuntimeException('The image upload service did not return a valid upload response.');
            }

            $logoPath = $uploaded['url'];
        }

        $giftCardList->update([
            'category_id' => $data['category_id'] ?? $giftCardList->category_id,
            'name'        => $data['name'] ?? $giftCardList->name,
            'rate'        => $data['rate'] ?? $giftCardList->rate,
            'description' => $data['description'] ?? $giftCardList->description,
            'logo_path'   => $logoPath,
            'status'      => $data['status'] ?? $giftCardList->status,
        ]);

        return $giftCardList->fresh();
    }

    /**
     * Delete a gift card list item.
     */
    public function delete(GiftCardList $giftCardList): bool
    {
        return $giftCardList->delete();
    }

    /**
     * Sell a Gift card.
     */
    public function createGiftCard(array $data, $user): GiftCard
    {
        $giftCardType = GiftCardList::findOrFail($data['type_id']);

        if (isset($data['image'])) {
            $path = $data['image']->store('giftcards', 'public');
            $data['image_path'] = $path;
        }

        $evaluatedValue = $giftCardType->rate * $data['amount'];

        return GiftCard::create([
            'user_id' => $user->id,
            'type_id' => $data['type_id'],
            'country' => $data['country'],
            'value' => $data['amount'],
            'evaluated_value' => $evaluatedValue,
            'code' => $data['code'] ?? null,
            'image_path' => $data['image_path'] ?? null,
            'currency' => $data['currency'] ?? 'USD',
            'status' => 'pending',
        ]);
    }


    /**
     * Get all gift cards belonging to a user
     */
    public function getUserGiftCards($user, array $filters = []): Collection|array
    {
        $query = GiftCard::with('type')
            ->where('user_id', $user->id);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->latest()->get();
    }


    public function confirmPayment(GiftCard $giftCard): GiftCard
    {
        return DB::transaction(function () use ($giftCard) {
            $giftCard->update(['status' => 'paid']);

            $user = $giftCard->user;
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $walletBalanceBefore = $wallet->amount;
            $wallet->amount += $giftCard->evaluated_value;
            $wallet->save();

            TransactionLog::create_transaction([
                'service_type' => 'giftcard',
                'user_id' => $giftCard->user_id,
                'amount' => $giftCard->evaluated_value,
                'amount_before' => $walletBalanceBefore,
                'amount_after' => $wallet->amount,
                'status' => 'success',
                'wallet_id' => $wallet->id,
                'provider' => 'system',
                'type' => 'credit',
                'description' => "Gift card credited ₦{$giftCard->evaluated_value}",
            ]);

            return $giftCard->fresh();
        });
    }


    public function sellGiftCard(array $data, $user): JsonResponse
    {
        $giftCardType = GiftCardList::findOrFail($data['type_id']);

//        if (isset($data['image'])) {
//            $path = $data['image']->store('giftcards', 'public');
//            $data['image_path'] = $path;
//        }

        $evaluatedValue = $giftCardType->rate * $data['amount'];

        $giftCard = GiftCard::create([
            'user_id'         => $user->id,
            'type_id'         => $data['type_id'],
            'country'         => $data['country'],
            'value'           => $data['amount'],
            'evaluated_value' => $evaluatedValue,
            'code'            => $data['code'] ?? null,
            'image_path'      => $data['image_path'] ?? null,
            'currency'        => $data['currency'] ?? 'USD',
            'status'          => 'pending',
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Gift card submitted for evaluation.',
            'data'    => $giftCard,
        ], 201);
    }


}
