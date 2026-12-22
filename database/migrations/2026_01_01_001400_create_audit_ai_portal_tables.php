<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ref_no')->unique();
            $table->string('title');
            $table->string('area');
            $table->text('description')->nullable();
            $table->string('risk_rating')->default('medium');
            $table->string('owner')->nullable();
            $table->date('due_on')->nullable();
            $table->text('recommendation')->nullable();
            $table->string('status')->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('module');
            $table->text('summary')->nullable();
            $table->unsignedInteger('confidence')->default(0);
            $table->string('status')->default('pending_review');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('portal_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('activity');
            $table->string('channel')->default('web_portal');
            $table->string('detail')->nullable();
            $table->string('status')->default('completed');
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_activities');
        Schema::dropIfExists('ai_insights');
        Schema::dropIfExists('audit_findings');
    }
};
