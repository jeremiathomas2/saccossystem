<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('category')->default('development');
            $table->decimal('interest_rate', 8, 4)->default(0);
            $table->string('interest_method')->default('declining_balance');
            $table->decimal('min_amount', 18, 2)->default(0);
            $table->decimal('max_amount', 18, 2)->default(0);
            $table->unsignedInteger('min_term_months')->default(1);
            $table->unsignedInteger('max_term_months')->default(60);
            $table->string('repayment_frequency')->default('monthly');
            $table->decimal('processing_fee_rate', 8, 4)->default(0);
            $table->decimal('insurance_fee_rate', 8, 4)->default(0);
            $table->decimal('penalty_rate', 8, 4)->default(0);
            $table->boolean('requires_guarantor')->default(true);
            $table->boolean('requires_collateral')->default(false);
            $table->decimal('max_loan_multiple', 8, 2)->default(3);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->string('loan_no')->unique();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('loan_product_id')->constrained();
            $table->decimal('principal', 18, 2);
            $table->decimal('interest_rate', 8, 4)->default(0);
            $table->string('interest_method')->default('declining_balance');
            $table->unsignedInteger('term_months')->default(12);
            $table->string('repayment_frequency')->default('monthly');
            $table->string('purpose')->nullable();
            $table->date('applied_on')->nullable();
            $table->string('status')->default('submitted');
            $table->decimal('approved_amount', 18, 2)->default(0);
            $table->decimal('outstanding_balance', 18, 2)->default(0);
            $table->decimal('total_repayable', 18, 2)->default(0);
            $table->decimal('total_interest', 18, 2)->default(0);
            $table->decimal('total_paid', 18, 2)->default(0);
            $table->decimal('processing_fee', 18, 2)->default(0);
            $table->decimal('insurance_fee', 18, 2)->default(0);
            $table->date('disbursed_on')->nullable();
            $table->date('first_due_on')->nullable();
            $table->date('maturity_on')->nullable();
            $table->date('next_due_on')->nullable();
            $table->integer('days_in_arrears')->default(0);
            $table->string('par_bucket')->default('current');
            $table->foreignId('officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('credit_officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('recommendation')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('application_channel')->default('branch');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('loan_guarantors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guarantor_name');
            $table->string('phone')->nullable();
            $table->string('national_id')->nullable();
            $table->string('relationship')->nullable();
            $table->decimal('guaranteed_amount', 18, 2)->default(0);
            $table->string('status')->default('pending');
            $table->timestamp('consent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_collaterals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('description');
            $table->string('owner_name')->nullable();
            $table->decimal('estimated_value', 18, 2)->default(0);
            $table->decimal('verified_value', 18, 2)->default(0);
            $table->date('valuation_date')->nullable();
            $table->string('document_no')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('loan_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('stage');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approver_role')->nullable();
            $table->string('decision');
            $table->decimal('amount', 18, 2)->default(0);
            $table->text('comments')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('installment_no');
            $table->date('due_date');
            $table->decimal('principal_due', 18, 2)->default(0);
            $table->decimal('interest_due', 18, 2)->default(0);
            $table->decimal('fee_due', 18, 2)->default(0);
            $table->decimal('penalty_due', 18, 2)->default(0);
            $table->decimal('total_due', 18, 2)->default(0);
            $table->decimal('amount_paid', 18, 2)->default(0);
            $table->decimal('principal_paid', 18, 2)->default(0);
            $table->decimal('interest_paid', 18, 2)->default(0);
            $table->decimal('penalty_paid', 18, 2)->default(0);
            $table->decimal('balance_after', 18, 2)->default(0);
            $table->string('status')->default('pending');
            $table->date('paid_on')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_no')->unique();
            $table->unsignedInteger('installment_no')->nullable();
            $table->decimal('amount', 18, 2);
            $table->decimal('principal_amount', 18, 2)->default(0);
            $table->decimal('interest_amount', 18, 2)->default(0);
            $table->decimal('fee_amount', 18, 2)->default(0);
            $table->decimal('penalty_amount', 18, 2)->default(0);
            $table->string('channel')->default('cashier');
            $table->date('paid_on')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversal_of')->nullable()->constrained('loan_repayments')->nullOnDelete();
            $table->string('status')->default('posted');
            $table->string('narration')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('action_type');
            $table->text('description')->nullable();
            $table->date('action_date')->nullable();
            $table->decimal('amount_recovered', 18, 2)->default(0);
            $table->foreignId('officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('open');
            $table->date('follow_up_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_recoveries');
        Schema::dropIfExists('loan_repayments');
        Schema::dropIfExists('loan_schedules');
        Schema::dropIfExists('loan_approvals');
        Schema::dropIfExists('loan_collaterals');
        Schema::dropIfExists('loan_guarantors');
        Schema::dropIfExists('loans');
        Schema::dropIfExists('loan_products');
    }
};
