<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('asset_code')->unique();
            $table->string('name');
            $table->string('category');
            $table->string('description')->nullable();
            $table->string('location')->nullable();
            $table->foreignId('custodian_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('acquisition_date')->nullable();
            $table->decimal('acquisition_cost', 18, 2)->default(0);
            $table->decimal('residual_value', 18, 2)->default(0);
            $table->unsignedInteger('useful_life_years')->default(5);
            $table->decimal('accumulated_depreciation', 18, 2)->default(0);
            $table->decimal('net_book_value', 18, 2)->default(0);
            $table->string('depreciation_method')->default('straight_line');
            $table->string('status')->default('in_use');
            $table->date('disposed_on')->nullable();
            $table->decimal('disposal_value', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_asset_id')->constrained()->cascadeOnDelete();
            $table->string('period');
            $table->decimal('amount', 18, 2)->default(0);
            $table->decimal('accumulated', 18, 2)->default(0);
            $table->date('posted_on')->nullable();
            $table->timestamps();
        });

        Schema::create('committees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('type')->nullable();
            $table->string('chairperson')->nullable();
            $table->string('frequency')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('committee_id')->constrained()->cascadeOnDelete();
            $table->string('member_name');
            $table->string('role')->nullable();
            $table->date('appointed_on')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('committee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('meeting_no')->unique();
            $table->string('title');
            $table->string('type')->default('board');
            $table->date('scheduled_on');
            $table->string('venue')->nullable();
            $table->text('agenda')->nullable();
            $table->text('minutes')->nullable();
            $table->unsignedInteger('attendance_count')->default(0);
            $table->string('status')->default('scheduled');
            $table->timestamps();
        });

        Schema::create('resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->string('resolution_no');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status')->default('proposed');
            $table->date('decided_on')->nullable();
            $table->string('owner')->nullable();
            $table->timestamps();
        });

        Schema::create('action_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('owner')->nullable();
            $table->date('due_on')->nullable();
            $table->string('status')->default('open');
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('action_items');
        Schema::dropIfExists('resolutions');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('committee_members');
        Schema::dropIfExists('committees');
        Schema::dropIfExists('asset_depreciations');
        Schema::dropIfExists('fixed_assets');
    }
};
