<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('nationality')->nullable()->after('gender');
            $table->string('id_type')->nullable()->after('nida_no');
            $table->string('passport_no')->nullable()->after('id_type');
            $table->string('passport_country')->nullable()->after('passport_no');
            $table->date('passport_expiry_on')->nullable()->after('passport_country');
            $table->text('postal_address')->nullable()->after('address');
            $table->string('emergency_name')->nullable()->after('postal_address');
            $table->string('emergency_relationship')->nullable()->after('emergency_name');
            $table->string('emergency_phone')->nullable()->after('emergency_relationship');
            $table->string('nominee_name')->nullable()->after('emergency_phone');
            $table->string('nominee_relationship')->nullable()->after('nominee_name');
            $table->string('nominee_phone')->nullable()->after('nominee_relationship');
            $table->text('nominee_address')->nullable()->after('nominee_phone');
            $table->string('application_channel')->nullable()->after('membership_fee');
            $table->date('applied_on')->nullable()->after('application_channel');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn([
                'nationality', 'id_type', 'passport_no', 'passport_country',
                'passport_expiry_on', 'postal_address',
                'emergency_name', 'emergency_relationship', 'emergency_phone',
                'nominee_name', 'nominee_relationship', 'nominee_phone', 'nominee_address',
                'application_channel', 'applied_on',
            ]);
        });
    }
};
