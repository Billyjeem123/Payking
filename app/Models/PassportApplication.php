<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PassportApplication extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference',
        'passport_service_id',
        'first_name',
        'middle_name',
        'last_name',
        'user_email',
        'user_phone',
        'date_of_birth',
        'gender',
        'user_id',
        'place_of_birth',
        'nationality',
        'state_of_origin',
        'lga',
        'residential_address',
        'current_passport_number',
        'passport_issuing_date',
        'passport_expiring_date',
        'nin_number',
        'service_category',
        'passport_type',
        'processing_type',
        'government_fee',
        'processing_fee',
        'amount_paid',
        'status',
        'submitted_documents',
        'cbi_details',
        'admin_remarks',
        'current_passport_type',
        'status_of_current_passport'
    ];

    protected $casts = [
        'date_of_birth'          => 'date',
        'passport_issuing_date'  => 'date',
        'passport_expiring_date' => 'date',
        'government_fee'         => 'decimal:2',
        'processing_fee'         => 'decimal:2',
        'amount_paid'            => 'decimal:2',
        'submitted_documents'    => 'array',
        'cbi_details'            => 'array',
    ];

    /**
     * Relationship: Application belongs to a Passport Service configuration
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(PassportService::class, 'passport_service_id');
    }

    /**
     * Relationship: Application has many step-by-step progress tracking stages
     */
    public function stages(): HasMany
    {
        return $this->hasMany(PassportApplicationStage::class)->orderBy('sort_order', 'asc');
    }

    /**
     * Accessor for Applicant Full Name
     */
    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->middle_name} {$this->last_name}");
    }

    /**
     * Relationship: Passport Application belongs to the platform User who applied
     */
    public function applicantUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
