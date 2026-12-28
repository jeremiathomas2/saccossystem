<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['organization_id', 'branch_id', 'member_no', 'first_name', 'middle_name', 'last_name', 'gender', 'nationality', 'date_of_birth', 'marital_status', 'national_id', 'nida_no', 'id_type', 'passport_no', 'passport_country', 'passport_expiry_on', 'member_category', 'phone', 'alt_phone', 'email', 'region', 'district', 'ward', 'village', 'address', 'postal_address', 'emergency_name', 'emergency_relationship', 'emergency_phone', 'nominee_name', 'nominee_relationship', 'nominee_phone', 'nominee_address', 'occupation', 'employer', 'monthly_income', 'business_name', 'business_type', 'membership_fee', 'application_channel', 'applied_on', 'joined_on', 'photo_path', 'status', 'notes', 'created_by', 'verified_by', 'verified_at', 'mobile_pin', 'mobile_pin_set_at', 'mobile_last_login_at'])]
class Member extends Model implements AuthenticatableContract
{
    use Authenticatable, SoftDeletes;

    /**
     * Members authenticate with their mobile PIN rather than a password column.
     */
    public function getAuthPassword()
    {
        return $this->mobile_pin;
    }

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'passport_expiry_on' => 'date',
            'applied_on' => 'date',
            'joined_on' => 'date',
            'verified_at' => 'datetime',
            'mobile_pin' => 'hashed',
            'mobile_pin_set_at' => 'datetime',
            'mobile_last_login_at' => 'datetime',
            'monthly_income' => 'decimal:2',
            'membership_fee' => 'decimal:2',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim((string) preg_replace('/\s+/', ' ', "{$this->first_name} {$this->middle_name} {$this->last_name}"));
    }

    public function initials(): string
    {
        return initials($this->full_name);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? asset('storage/'.$this->photo_path) : null;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function nextOfKin(): HasMany
    {
        return $this->hasMany(NextOfKin::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(MemberDocument::class);
    }

    public function shareAccounts(): HasMany
    {
        return $this->hasMany(ShareAccount::class);
    }

    public function savingsAccounts(): HasMany
    {
        return $this->hasMany(SavingsAccount::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function shareCapital(): float
    {
        return (float) $this->shareAccounts()->sum('balance');
    }

    public function savingsBalance(): float
    {
        return (float) $this->savingsAccounts()->sum('balance');
    }
}
