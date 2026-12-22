<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\SystemSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Institution profile and platform configuration.
 */
class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        Model::unguarded(function () {
            $institution = config('saccos.institution');

            $organization = Organization::updateOrCreate(
                ['registration_no' => $institution['registration_no']],
                [
                    'name' => $institution['name'],
                    'short_name' => $institution['short_name'],
                    'tin' => $institution['tin'],
                    'email' => $institution['email'],
                    'phone' => $institution['phone'],
                    'address' => $institution['address'],
                    'region' => $institution['region'],
                    'district' => $institution['district'],
                    'currency' => (string) config('saccos.currency', 'TZS'),
                    'financial_year_start' => now()->startOfYear()->toDateString(),
                    'financial_year_end' => now()->endOfYear()->toDateString(),
                    'settings' => [
                        'member_number_prefix' => 'SC',
                        'loan_number_prefix' => 'LN',
                        'default_interest_method' => 'declining_balance',
                        'sms_sender_id' => 'UMOJASAC',
                        'support_email' => 'support@umojasaccos.co.tz',
                    ],
                ],
            );

            foreach ($this->settings($organization->id) as $key => $definition) {
                SystemSetting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $definition['value'],
                        'group' => $definition['group'],
                        'type' => $definition['type'],
                        'description' => $definition['description'] ?? null,
                    ],
                );
            }
        });
    }

    /**
     * Seeded platform settings shown on the system configuration page.
     *
     * @return array<string, array{value:string,group:string,type:string,description?:string}>
     */
    protected function settings(int $organizationId): array
    {
        $institution = config('saccos.institution');
        $security = config('saccos.security');

        return [
            'institution_name' => ['value' => $institution['name'], 'group' => 'general', 'type' => 'string', 'description' => 'Registered name of the society'],
            'institution_short_name' => ['value' => $institution['short_name'], 'group' => 'general', 'type' => 'string'],
            'currency' => ['value' => 'TZS', 'group' => 'general', 'type' => 'string', 'description' => 'Reporting currency'],
            'timezone' => ['value' => 'Africa/Dar_es_Salaam', 'group' => 'general', 'type' => 'string'],
            'date_format' => ['value' => 'd M Y', 'group' => 'general', 'type' => 'string'],
            'close_of_business_time' => ['value' => '16:00', 'group' => 'general', 'type' => 'string', 'description' => 'Daily cut-off for back-office posting'],
            'fiscal_year_start_month' => ['value' => '1', 'group' => 'general', 'type' => 'number'],

            'member_number_prefix' => ['value' => 'SC', 'group' => 'membership', 'type' => 'string'],
            'default_member_category' => ['value' => 'ordinary', 'group' => 'membership', 'type' => 'string'],
            'membership_fee' => ['value' => '20000', 'group' => 'membership', 'type' => 'number', 'description' => 'One-off registration fee in TZS'],
            'allow_member_self_registration' => ['value' => '0', 'group' => 'membership', 'type' => 'boolean'],

            'share_value' => ['value' => '1000', 'group' => 'shares', 'type' => 'number', 'description' => 'Nominal value of one share'],
            'minimum_shares' => ['value' => '10', 'group' => 'shares', 'type' => 'number'],
            'dividend_rate' => ['value' => '12', 'group' => 'shares', 'type' => 'number'],

            'savings_interest_rate' => ['value' => '5', 'group' => 'savings', 'type' => 'number'],
            'minimum_savings_balance' => ['value' => '5000', 'group' => 'savings', 'type' => 'number'],
            'dormancy_period_days' => ['value' => '180', 'group' => 'savings', 'type' => 'number'],

            'loan_interest_rate' => ['value' => '18', 'group' => 'credit', 'type' => 'number'],
            'loan_processing_fee_rate' => ['value' => '2', 'group' => 'credit', 'type' => 'number'],
            'loan_insurance_fee_rate' => ['value' => '1', 'group' => 'credit', 'type' => 'number'],
            'loan_penalty_rate' => ['value' => '1', 'group' => 'credit', 'type' => 'number'],
            'max_loan_multiple' => ['value' => '3', 'group' => 'credit', 'type' => 'number', 'description' => 'Maximum loan as a multiple of savings'],
            'late_repayment_grace_days' => ['value' => '5', 'group' => 'credit', 'type' => 'number'],

            'cash_limit_per_teller' => ['value' => '50000000', 'group' => 'cashier', 'type' => 'number'],
            'daily_transaction_limit' => ['value' => '20000000', 'group' => 'cashier', 'type' => 'number'],

            'max_failed_login_attempts' => ['value' => (string) $security['max_failed_attempts'], 'group' => 'security', 'type' => 'number'],
            'account_lockout_minutes' => ['value' => (string) $security['lockout_minutes'], 'group' => 'security', 'type' => 'number'],
            'session_timeout_minutes' => ['value' => (string) $security['session_timeout_minutes'], 'group' => 'security', 'type' => 'number'],
            'password_min_length' => ['value' => (string) $security['password_min_length'], 'group' => 'security', 'type' => 'number'],
            'password_expiry_days' => ['value' => (string) $security['password_expiry_days'], 'group' => 'security', 'type' => 'number'],
            'force_two_factor_for_admin' => ['value' => '0', 'group' => 'security', 'type' => 'boolean'],

            'sms_enabled' => ['value' => '1', 'group' => 'notifications', 'type' => 'boolean'],
            'email_enabled' => ['value' => '1', 'group' => 'notifications', 'type' => 'boolean'],
            'notify_on_loan_due' => ['value' => '1', 'group' => 'notifications', 'type' => 'boolean'],
            'notify_on_large_transaction' => ['value' => '1', 'group' => 'notifications', 'type' => 'boolean'],

            'aml_reporting_threshold' => ['value' => '10000000', 'group' => 'compliance', 'type' => 'number', 'description' => 'Cash transactions at or above this amount are reportable'],
            'kyc_review_interval_months' => ['value' => '24', 'group' => 'compliance', 'type' => 'number'],
            'organization_id' => ['value' => (string) $organizationId, 'group' => 'general', 'type' => 'number', 'description' => 'Active organization record'],
        ];
    }
}
