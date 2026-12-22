<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['organization_id', 'branch_id', 'member_no', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'marital_status', 'national_id', 'nida_no', 'member_category', 'phone', 'alt_phone', 'email', 'region', 'district', 'ward', 'village', 'address', 'occupation', 'employer', 'monthly_income', 'business_name', 'business_type', 'membership_fee', 'joined_on', 'photo_path', 'status', 'notes', 'created_by', 'verified_by', 'verified_at'])]
class Member extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'joined_on' => 'date',
            'verified_at' => 'datetime',
            'monthly_income' => 'decimal:2',
            'membership_fee' => 'decimal:2',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->middle_name} {$this->last_name}");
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
