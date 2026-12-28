<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('mobile_pin')->nullable()->after('status');
            $table->timestamp('mobile_pin_set_at')->nullable()->after('mobile_pin');
            $table->timestamp('mobile_last_login_at')->nullable()->after('mobile_pin_set_at');
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['mobile_pin', 'mobile_pin_set_at', 'mobile_last_login_at']);
        });
    }
};
