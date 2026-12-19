<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class HelpCenterSupportAgent extends Model
{
    use HasFactory;

    protected $table = 'help_center_support_agents';

    protected $fillable = [
        'name',
        'whatsapp_number',
        'avatar_path',
        'status',
        'availability_label',
        'default_message',
        'phone_number',
        'support_email',
        'is_active',
        'sort_order',
        'role'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }


    public function getAvatarUrlAttribute(): ?string
    {
        if (!$this->avatar_path) {
            return null;
        }

        if (Str::startsWith($this->avatar_path, ['http://', 'https://'])) {
            return $this->avatar_path;
        }

        return Storage::disk('public')->url($this->avatar_path);
    }

    public function getNormalizedWhatsappAttribute(): string
    {
        return preg_replace('/\D+/', '', (string) $this->whatsapp_number);
    }

    public function buildWhatsappUrl(?string $customText = null): string
    {
        $phone = $this->normalized_whatsapp;
        $text = $customText ?? $this->default_message ?? "Hello {$this->name}, I need help from Support.";

        return "https://wa.me/{$phone}?text=" . urlencode($text);
    }
}
