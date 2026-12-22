<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['loan_no', 'member_id', 'branch_id', 'loan_product_id', 'principal', 'interest_rate', 'interest_method', 'term_months', 'repayment_frequency', 'purpose', 'applied_on', 'status', 'approved_amount', 'outstanding_balance', 'total_repayable', 'total_interest', 'total_paid', 'processing_fee', 'insurance_fee', 'disbursed_on', 'first_due_on', 'maturity_on', 'next_due_on', 'days_in_arrears', 'par_bucket', 'officer_id', 'credit_officer_id', 'approved_by', 'recommendation', 'rejection_reason', 'application_channel'])]
class Loan extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'principal' => 'decimal:2',
            'interest_rate' => 'decimal:4',
            'approved_amount' => 'decimal:2',
            'outstanding_balance' => 'decimal:2',
            'total_repayable' => 'decimal:2',
            'total_interest' => 'decimal:2',
            'total_paid' => 'decimal:2',
            'processing_fee' => 'decimal:2',
            'insurance_fee' => 'decimal:2',
            'applied_on' => 'date',
            'disbursed_on' => 'date',
            'first_due_on' => 'date',
            'maturity_on' => 'date',
            'next_due_on' => 'date',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class, 'loan_product_id');
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'officer_id');
    }

    public function creditOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'credit_officer_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function guarantors(): HasMany
    {
        return $this->hasMany(LoanGuarantor::class);
    }

    public function collaterals(): HasMany
    {
        return $this->hasMany(LoanCollateral::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(LoanApproval::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(LoanSchedule::class)->orderBy('installment_no');
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class);
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(LoanRecovery::class);
    }

    public function progressPercent(): float
    {
        $total = (float) $this->total_repayable;

        return $total > 0 ? min(100.0, round((float) $this->total_paid / $total * 100, 1)) : 0.0;
    }
}
