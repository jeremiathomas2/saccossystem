<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('type')->default('ordinary');
            $table->decimal('interest_rate', 8, 4)->default(0);
            $table->string('interest_method')->default('simple');
            $table->decimal('min_balance', 18, 2)->default(0);
            $table->decimal('min_deposit', 18, 2)->default(0);
            $table->unsignedInteger('withdrawal_notice_days')->default(0);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('savings_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('savings_product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('account_no')->unique();
            $table->decimal('balance', 18, 2)->default(0);
            $table->decimal('available_balance', 18, 2)->default(0);
            $table->decimal('interest_accrued', 18, 2)->default(0);
            $table->string('status')->default('active');
            $table->date('opened_on')->nullable();
            $table->timestamp('last_transaction_at')->nullable();
            $table->date('maturity_on')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('savings_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('savings_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference')->unique();
            $table->string('type');
            $table->decimal('amount', 18, 2);
            $table->decimal('balance_after', 18, 2)->default(0);
            $table->string('channel')->default('cashier');
            $table->string('narration')->nullable();
            $table->string('status')->default('posted');
            $table->date('value_date')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversal_of')->nullable()->constrained('savings_transactions')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_transactions');
        Schema::dropIfExists('savings_accounts');
        Schema::dropIfExists('savings_products');
    }
};
