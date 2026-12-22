<?php

namespace Database\Seeders;

use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\Member;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoanService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Credit products and a full loan book: applications awaiting appraisal,
 * approved facilities, a live performing portfolio, arrears for portfolio-at-risk
 * analysis, closed facilities and rejected applications.
 */
class LoanSeeder extends Seeder
{
    /**
     * @var array<string, LoanProduct>
     */
    protected array $products = [];

    /** How many active members have already been given a facility. */
    protected int $cursor = 0;

    /**
     * @var array<string, list<string>>
     */
    protected array $purposes = [
        'emergency' => ['Medical expenses', 'School fees arrears', 'Funeral expenses', 'Household emergency'],
        'development' => ['House construction', 'Business expansion', 'Farm inputs', 'Water connection'],
        'education' => ['University tuition fees', 'Secondary school fees', 'Vocational training'],
        'agricultural' => ['Cotton farming inputs', 'Fishing equipment', 'Livestock purchase', 'Seasonal inputs'],
        'business' => ['Stock purchase for retail shop', 'Working capital', 'Restaurant equipment', 'Transport business'],
        'asset_finance' => ['Motor vehicle purchase', 'Processing machinery', 'Refrigeration equipment'],
    ];

    public function run(): void
    {
        Model::unguarded(function () {
            $organization = Organization::current();

            $this->seedProducts($organization?->id);

            if (Loan::query()->exists()) {
                return;
            }

            $officer = User::query()->where('username', 'loanofficer')->first();
            $creditManager = User::query()->where('username', 'creditmanager')->first();

            if (! $creditManager) {
                return;
            }

            $this->seedPipeline($officer);
            $this->seedApproved($officer, $creditManager);
            $this->seedPerforming($officer, $creditManager);
            $this->seedArrears($officer, $creditManager);
            $this->seedClosed($officer, $creditManager);
            $this->seedRejected($officer, $creditManager);
        });
    }

    protected function seedProducts(?int $organizationId): void
    {
        $definitions = [
            ['code' => 'LNP-EMG', 'name' => 'Emergency Loan', 'category' => 'emergency', 'interest_rate' => 18, 'interest_method' => 'declining_balance', 'min_amount' => 50000, 'max_amount' => 5000000, 'min_term_months' => 1, 'max_term_months' => 12, 'repayment_frequency' => 'monthly', 'processing_fee_rate' => 2, 'insurance_fee_rate' => 1, 'penalty_rate' => 1, 'requires_guarantor' => true, 'requires_collateral' => false, 'max_loan_multiple' => 3],
            ['code' => 'LNP-DEV', 'name' => 'Development Loan', 'category' => 'development', 'interest_rate' => 15, 'interest_method' => 'declining_balance', 'min_amount' => 200000, 'max_amount' => 30000000, 'min_term_months' => 6, 'max_term_months' => 48, 'repayment_frequency' => 'monthly', 'processing_fee_rate' => 2, 'insurance_fee_rate' => 1, 'penalty_rate' => 1, 'requires_guarantor' => true, 'requires_collateral' => true, 'max_loan_multiple' => 3],
            ['code' => 'LNP-EDU', 'name' => 'Education Loan', 'category' => 'education', 'interest_rate' => 12, 'interest_method' => 'declining_balance', 'min_amount' => 100000, 'max_amount' => 10000000, 'min_term_months' => 6, 'max_term_months' => 24, 'repayment_frequency' => 'monthly', 'processing_fee_rate' => 1.5, 'insurance_fee_rate' => 1, 'penalty_rate' => 1, 'requires_guarantor' => true, 'requires_collateral' => false, 'max_loan_multiple' => 2],
            ['code' => 'LNP-AGR', 'name' => 'Agricultural Loan', 'category' => 'agricultural', 'interest_rate' => 14, 'interest_method' => 'flat', 'min_amount' => 100000, 'max_amount' => 20000000, 'min_term_months' => 6, 'max_term_months' => 18, 'repayment_frequency' => 'seasonal', 'processing_fee_rate' => 2, 'insurance_fee_rate' => 1, 'penalty_rate' => 1, 'requires_guarantor' => true, 'requires_collateral' => true, 'max_loan_multiple' => 3],
            ['code' => 'LNP-BIZ', 'name' => 'Business Loan', 'category' => 'business', 'interest_rate' => 16, 'interest_method' => 'declining_balance', 'min_amount' => 500000, 'max_amount' => 50000000, 'min_term_months' => 12, 'max_term_months' => 60, 'repayment_frequency' => 'monthly', 'processing_fee_rate' => 2.5, 'insurance_fee_rate' => 1, 'penalty_rate' => 1.5, 'requires_guarantor' => true, 'requires_collateral' => true, 'max_loan_multiple' => 4],
            ['code' => 'LNP-AST', 'name' => 'Asset Finance Loan', 'category' => 'asset_finance', 'interest_rate' => 17, 'interest_method' => 'declining_balance', 'min_amount' => 1000000, 'max_amount' => 60000000, 'min_term_months' => 12, 'max_term_months' => 48, 'repayment_frequency' => 'monthly', 'processing_fee_rate' => 2, 'insurance_fee_rate' => 1.5, 'penalty_rate' => 1, 'requires_guarantor' => true, 'requires_collateral' => true, 'max_loan_multiple' => 5],
        ];

        foreach ($definitions as $definition) {
            $product = LoanProduct::query()->updateOrCreate(
                ['code' => $definition['code']],
                $definition + ['organization_id' => $organizationId, 'status' => 'active'],
            );

            $this->products[$definition['code']] = $product;
        }
    }

    /* ------------------------------------------------------------------ */

    /**
     * Applications still moving through appraisal and credit review.
     */
    protected function seedPipeline(?User $officer): void
    {
        $plan = [
            ['stage' => 'submitted', 'product' => 'LNP-DEV', 'count' => 5],
            ['stage' => 'submitted', 'product' => 'LNP-EDU', 'count' => 3],
            ['stage' => 'under_review', 'product' => 'LNP-BIZ', 'count' => 4],
            ['stage' => 'recommended', 'product' => 'LNP-EMG', 'count' => 2],
        ];

        foreach ($plan as $group) {
            for ($i = 0; $i < $group['count']; $i++) {
                $member = $this->nextMember();
                $product = $this->products[$group['product']];
                $loan = $this->originate($member, $product, $this->amountFor($product, $i + $this->cursor), $this->termFor($product, $i), $officer, $i);

                if ($group['stage'] === 'under_review') {
                    $loan->update([
                        'status' => 'under_review',
                        'recommendation' => 'Appraisal completed — awaiting credit committee determination.',
                    ]);
                }

                if ($group['stage'] === 'recommended') {
                    $loan->update([
                        'status' => 'recommended',
                        'recommendation' => 'Recommended for approval by the loan officer subject to guarantor confirmation.',
                    ]);
                }
            }
        }
    }

    /**
     * Approved facilities awaiting disbursement.
     */
    protected function seedApproved(?User $officer, User $creditManager): void
    {
        $plan = ['LNP-DEV', 'LNP-BIZ', 'LNP-AGR', 'LNP-AST', 'LNP-EDU'];

        for ($i = 0; $i < 9; $i++) {
            $member = $this->nextMember();
            $product = $this->products[$plan[$i % count($plan)]];
            $loan = $this->originate($member, $product, $this->amountFor($product, $i), $this->termFor($product, $i), $officer, $i);

            LoanService::approve($loan, $creditManager, (float) $loan->principal, 'approved', 'Approved by the credit committee. Awaiting member collection of the facility.');
        }
    }

    /**
     * Disbursed facilities with a repayment record and a healthy balance.
     */
    protected function seedPerforming(?User $officer, User $creditManager): void
    {
        $plan = ['LNP-DEV', 'LNP-BIZ', 'LNP-AGR', 'LNP-EMG', 'LNP-EDU', 'LNP-AST'];

        for ($i = 0; $i < 24; $i++) {
            $member = $this->nextMember();
            $product = $this->products[$plan[$i % count($plan)]];
            $monthsBack = 3 + ($i % 6);

            $loan = $this->originate($member, $product, $this->amountFor($product, $i), $this->termFor($product, $i), $officer, $i, $monthsBack);
            LoanService::approve($loan, $creditManager, (float) $loan->principal, 'approved', 'Approved by the credit committee after branch appraisal.');
            $loan = LoanService::disburse($loan, $creditManager);

            $installments = 1 + ($i % 4);
            for ($n = 0; $n < $installments; $n++) {
                $schedule = $loan->schedules()->where('status', '!=', 'paid')->first();

                if (! $schedule) {
                    break;
                }

                $repayment = LoanService::repay($loan, $creditManager, (float) $schedule->total_due, 'cashier', 'Monthly installment');
                $this->backdate($repayment, now()->subMonthsNoOverflow(max(0, $monthsBack - 1 - $n))->startOfMonth()->addDays(5 + $i % 12)->toDateString());
                $loan->refresh();
            }
        }
    }

    /**
     * Facilities in arrears, feeding portfolio-at-risk reporting.
     */
    protected function seedArrears(?User $officer, User $creditManager): void
    {
        $plan = ['LNP-DEV', 'LNP-BIZ', 'LNP-AGR', 'LNP-DEV', 'LNP-EMG'];

        for ($i = 0; $i < 5; $i++) {
            $member = $this->nextMember();
            $product = $this->products[$plan[$i]];
            $monthsBack = 3 + $i;

            $loan = $this->originate($member, $product, $this->amountFor($product, $i + 2), $this->termFor($product, $i), $officer, $i, $monthsBack);
            LoanService::approve($loan, $creditManager, (float) $loan->principal, 'approved', 'Approved by the credit committee. Member has a clean repayment history.');
            $loan = LoanService::disburse($loan, $creditManager);

            $paid = 1 + ($i % 3);
            for ($n = 0; $n < $paid; $n++) {
                $schedule = $loan->schedules()->where('status', '!=', 'paid')->first();

                if (! $schedule) {
                    break;
                }

                $repayment = LoanService::repay($loan, $creditManager, (float) $schedule->total_due, 'cashier', 'Part instalment received');
                $this->backdate($repayment, now()->subMonthsNoOverflow($monthsBack - 1 - $n)->startOfMonth()->addDays(6)->toDateString());
                $loan->refresh();
            }

            $this->markArrears($loan);
        }
    }

    /**
     * Fully repaid facilities.
     */
    protected function seedClosed(?User $officer, User $creditManager): void
    {
        $plan = ['LNP-EMG', 'LNP-EDU', 'LNP-EMG', 'LNP-DEV'];

        for ($i = 0; $i < 4; $i++) {
            $member = $this->nextMember();
            $product = $this->products[$plan[$i]];
            $monthsBack = 9 + $i;

            $loan = $this->originate($member, $product, $this->amountFor($product, $i, 4), 6, $officer, $i, $monthsBack);
            LoanService::approve($loan, $creditManager, (float) $loan->principal, 'approved', 'Approved by the credit committee.');
            $loan = LoanService::disburse($loan, $creditManager);

            $repayment = LoanService::repay($loan, $creditManager, (float) $loan->total_repayable, 'cashier', 'Full and final settlement');
            $this->backdate($repayment, now()->subMonthsNoOverflow(2)->toDateString());
        }
    }

    /**
     * Applications declined at credit committee.
     */
    protected function seedRejected(?User $officer, User $creditManager): void
    {
        for ($i = 0; $i < 2; $i++) {
            $member = $this->nextMember();
            $product = $this->products['LNP-BIZ'];

            $loan = $this->originate($member, $product, $this->amountFor($product, $i + 3), 24 + ($i * 12), $officer, $i);
            LoanService::approve($loan, $creditManager, (float) $loan->principal, 'rejected', 'Declined — debt service ratio exceeds the society policy limit of 40% of net income.');
        }
    }

    /* ------------------------------------------------------------------ */

    /**
     * Register an application, build its schedule, guarantors and collateral,
     * optionally backdating the schedule so repayment history looks lived-in.
     */
    protected function originate(Member $member, LoanProduct $product, float $principal, int $term, ?User $officer, int $index, int $monthsBack = 0): Loan
    {
        $loan = LoanService::apply($officer, [
            'member_id' => $member->id,
            'loan_product_id' => $product->id,
            'principal' => $principal,
            'term_months' => $term,
            'branch_id' => $member->branch_id,
            'purpose' => $this->purposeFor($product, $index),
            'applied_on' => now()->subMonthsNoOverflow($monthsBack)->toDateString(),
        ]);

        if ($monthsBack > 0) {
            foreach ($loan->schedules()->get() as $schedule) {
                $schedule->update(['due_date' => $schedule->due_date->subMonthsNoOverflow($monthsBack)->toDateString()]);
            }
        }

        $this->seedGuarantors($loan, $member, $index);
        $this->seedCollateral($loan, $member, $index);

        return $loan;
    }

    protected function seedGuarantors(Loan $loan, Member $borrower, int $index): void
    {
        if (! $loan->product?->requires_guarantor) {
            return;
        }

        $guarantors = Member::query()
            ->where('status', 'active')
            ->where('id', '!=', $borrower->id)
            ->orderBy('id')
            ->skip($index % 20)
            ->limit(2)
            ->get();

        foreach ($guarantors as $position => $guarantor) {
            $loan->guarantors()->create([
                'member_id' => $guarantor->id,
                'guarantor_name' => $guarantor->full_name,
                'phone' => $guarantor->phone,
                'national_id' => $guarantor->national_id,
                'relationship' => $position === 0 ? 'Fellow member' : 'Spouse',
                'guaranteed_amount' => round((float) $loan->principal / max(1, $guarantors->count()), 2),
                'status' => $position === 0 ? 'accepted' : 'pending',
                'consent_at' => $position === 0 ? now()->subDays(30 + $index) : null,
            ]);
        }
    }

    protected function seedCollateral(Loan $loan, Member $borrower, int $index): void
    {
        if (! $loan->product?->requires_collateral) {
            return;
        }

        $types = [
            ['type' => 'land', 'description' => 'Residential plot with survey certificate', 'multiple' => 2.2],
            ['type' => 'motor_vehicle', 'description' => 'Motor vehicle used for business transport', 'multiple' => 1.6],
            ['type' => 'household_assets', 'description' => 'Furniture and household appliances pledged', 'multiple' => 1.4],
        ];
        $definition = $types[$index % count($types)];
        $value = round((float) $loan->principal * $definition['multiple'], 2);

        $loan->collaterals()->create([
            'type' => $definition['type'],
            'description' => $definition['description'],
            'owner_name' => $borrower->full_name,
            'estimated_value' => $value,
            'verified_value' => round($value * 0.95, 2),
            'valuation_date' => now()->subMonths(2)->toDateString(),
            'document_no' => 'COLL-'.str_pad((string) ($loan->id), 5, '0', STR_PAD_LEFT),
            'status' => 'verified',
        ]);
    }

    /**
     * Flag a facility whose oldest unpaid instalment is past its due date.
     */
    protected function markArrears(Loan $loan): void
    {
        $oldest = $loan->schedules()->where('status', '!=', 'paid')->orderBy('due_date')->first();

        if (! $oldest || ! $oldest->due_date->isPast()) {
            return;
        }

        $days = (int) $oldest->due_date->diffInDays(now());

        $loan->update([
            'days_in_arrears' => $days,
            'par_bucket' => match (true) {
                $days <= 30 => 'par30',
                $days <= 60 => 'par60',
                $days <= 90 => 'par90',
                default => 'par90plus',
            },
            'status' => 'overdue',
        ]);
    }

    /**
     * Keep the repayment and its journal on the same historical date.
     */
    protected function backdate(LoanRepayment $repayment, string $date): void
    {
        $repayment->update(['paid_on' => $date]);

        JournalEntry::query()
            ->where('source_type', LoanRepayment::class)
            ->where('source_id', $repayment->id)
            ->update(['entry_date' => $date]);
    }

    /* ------------------------------------------------------------------ */

    protected function nextMember(): Member
    {
        $members = Member::query()->where('status', 'active')->orderBy('id')->get();
        $member = $members[$this->cursor % max(1, $members->count())];
        $this->cursor++;

        return $member;
    }

    /**
     * Pick a principal inside the product's lending band.
     */
    protected function amountFor(LoanProduct $product, int $index, int $steps = 6): float
    {
        $min = (float) $product->min_amount;
        $max = min((float) $product->max_amount, $min * 6);
        $value = $min + (($max - $min) / $steps) * ($index % $steps);

        return round($value, -3);
    }

    protected function termFor(LoanProduct $product, int $index): int
    {
        $min = max(1, (int) $product->min_term_months);
        $max = max($min, (int) $product->max_term_months);
        $span = $max - $min;

        return $min + ($span > 0 ? (($index * 3) % $span) : 0);
    }

    protected function purposeFor(LoanProduct $product, int $index): string
    {
        $options = $this->purposes[$product->category] ?? ['General purpose'];

        return $options[$index % count($options)];
    }
}
