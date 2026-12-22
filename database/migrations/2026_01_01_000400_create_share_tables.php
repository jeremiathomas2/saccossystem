<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('share_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('code')->unique();
            $table->decimal('share_value', 18, 2)->default(0);
            $table->unsignedInteger('min_shares')->default(0);
            $table->unsignedInteger('max_shares')->nullable();
            $table->decimal('dividend_rate', 8, 4)->default(0);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('share_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('share_product_id')->constrained()->cascadeOnDelete();
            $table->string('account_no')->unique();
            $table->unsignedInteger('shares')->default(0);
            $table->decimal('balance', 18, 2)->default(0);
            $table->string('status')->default('active');
            $table->date('opened_on')->nullable();
            $table->timestamps();
        });

        Schema::create('share_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('share_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('reference')->unique();
            $table->string('type');
            $table->unsignedInteger('shares')->default(0);
            $table->decimal('amount', 18, 2)->default(0);
            $table->unsignedInteger('shares_after')->default(0);
            $table->decimal('balance_after', 18, 2)->default(0);
            $table->string('narration')->nullable();
            $table->string('status')->default('posted');
            $table->date('transacted_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('share_transactions');
        Schema::dropIfExists('share_accounts');
        Schema::dropIfExists('share_products');
    }
};
