<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Kyc extends Model
{
    use HasFactory;


    protected $table = 'kyc';

    protected $guarded = [];

    protected $casts =[
        'webhook' => 'array',
        'bv_is_available' => 'boolean',
    ];


    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getSelfieImageAttribute($value): ?string
    {
        return self::normalizeDocumentUrl($value);
    }

    public function getIdImageUrlAttribute($value): ?string
    {
        return self::normalizeDocumentUrl($value);
    }

    public function getIdBackUrlAttribute($value): ?string
    {
        return self::normalizeDocumentUrl($value);
    }

    public function getBvImageUrlAttribute($value): ?string
    {
        return self::normalizeDocumentUrl($value);
    }

    public function getUtilityBillAttribute($value): ?string
    {
        return self::normalizeDocumentUrl($value);
    }

    public function getAdditionalDocUrlAttribute($value): ?string
    {
        return self::normalizeDocumentUrl($value);
    }

    public static function normalizeDocumentUrl($value): ?string
    {
        $url = trim((string) $value);
        if ($url === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $url) || str_starts_with($url, '/')) {
            return $url;
        }

        // Fix host-prefixed URLs saved when APP_URL lacked a scheme (e.g. "staging.paykingweb.com/storage/...")
        if (preg_match('#^[a-z0-9.-]+\.[a-z]{2,}(:\d+)?/#i', $url)) {
            return 'https://' . ltrim($url, '/');
        }

        return Storage::disk('public')->url(ltrim($url, '/'));
    }
}
