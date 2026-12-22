<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Demonstration staff accounts — one per seeded role. Every account shares the
 * development password from config('saccos.demo_password').
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        Model::unguarded(function () {
            $password = (string) config('saccos.demo_password');
            $branches = Branch::query()->pluck('id', 'code');
            $departments = Department::query()->pluck('id', 'code');
            $roles = Role::query()->pluck('id', 'slug');

            $people = [
                'super-admin' => ['name' => 'Juma Mkoba', 'job_title' => 'ICT Manager', 'branch' => 'HQ-001', 'department' => 'ICT', 'phone' => '+255 754 100 101'],
                'general-manager' => ['name' => 'Neema Mwakalinga', 'job_title' => 'General Manager', 'branch' => 'HQ-001', 'department' => 'ADM', 'phone' => '+255 754 100 102'],
                'branch-manager' => ['name' => 'Hassan Mnyika', 'job_title' => 'Branch Manager', 'branch' => 'MZA-002', 'department' => 'ADM', 'phone' => '+255 754 100 103'],
                'accountant' => ['name' => 'Grace Kimaro', 'job_title' => 'Accountant', 'branch' => 'HQ-001', 'department' => 'FIN', 'phone' => '+255 754 100 104'],
                'cashier' => ['name' => 'Fatuma Salum', 'job_title' => 'Cashier / Teller', 'branch' => 'HQ-001', 'department' => 'FIN', 'phone' => '+255 754 100 105'],
                'loan-officer' => ['name' => 'Baraka Mwangosi', 'job_title' => 'Loan Officer', 'branch' => 'MZA-002', 'department' => 'CRD', 'phone' => '+255 754 100 106'],
                'credit-manager' => ['name' => 'Elias Mwansasu', 'job_title' => 'Credit Manager', 'branch' => 'HQ-001', 'department' => 'CRD', 'phone' => '+255 754 100 107'],
                'membership-officer' => ['name' => 'Rehema Mushi', 'job_title' => 'Membership Officer', 'branch' => 'HQ-001', 'department' => 'MBR', 'phone' => '+255 754 100 108'],
                'internal-auditor' => ['name' => 'Peter Massawe', 'job_title' => 'Internal Auditor', 'branch' => 'HQ-001', 'department' => 'AUD', 'phone' => '+255 754 100 109'],
                'compliance-officer' => ['name' => 'Zainabu Hamisi', 'job_title' => 'Risk & Compliance Officer', 'branch' => 'HQ-001', 'department' => 'RSK', 'phone' => '+255 754 100 110'],
                'board-member' => ['name' => 'Samuel Kigoda', 'job_title' => 'Board Member', 'branch' => 'HQ-001', 'department' => 'ADM', 'phone' => '+255 754 100 111'],
                'hr-officer' => ['name' => 'Dorothy Shayo', 'job_title' => 'Human Resource Officer', 'branch' => 'HQ-001', 'department' => 'HRM', 'phone' => '+255 754 100 112'],
                'procurement-officer' => ['name' => 'Athumani Juma', 'job_title' => 'Procurement Officer', 'branch' => 'HQ-001', 'department' => 'PRC', 'phone' => '+255 754 100 113'],
                'customer-service' => ['name' => 'Lucy Mtei', 'job_title' => 'Customer Service Officer', 'branch' => 'HQ-001', 'department' => 'CSM', 'phone' => '+255 754 100 114'],
            ];

            $sequence = 1;
            $created = [];

            foreach (config('saccos.role_usernames') as $roleSlug => $username) {
                $person = $people[$roleSlug];
                $employeeNo = 'EMP-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);

                $user = User::query()->updateOrCreate(
                    ['username' => $username],
                    [
                        'name' => $person['name'],
                        'email' => $username.'@umojasaccos.co.tz',
                        'password' => $password,
                        'phone' => $person['phone'],
                        'employee_no' => $employeeNo,
                        'branch_id' => $branches[$person['branch']] ?? null,
                        'department_id' => $departments[$person['department']] ?? null,
                        'job_title' => $person['job_title'],
                        'status' => 'active',
                        'is_active' => true,
                        'email_verified_at' => now(),
                        'password_changed_at' => now(),
                        'must_change_password' => false,
                        'two_factor_enabled' => false,
                        'failed_login_attempts' => 0,
                        'locked_until' => null,
                        'last_login_ip' => '196.20.'.random_int(1, 250).'.'.random_int(1, 250),
                    ],
                );

                if (isset($roles[$roleSlug])) {
                    $user->roles()->sync([$roles[$roleSlug]]);
                }

                $created[$roleSlug] = $user;
                $sequence++;
            }

            // Wire branch managers and department heads.
            Branch::query()->where('code', 'HQ-001')->update(['manager_id' => $created['general-manager']->id]);
            Branch::query()->where('code', 'MZA-002')->update(['manager_id' => $created['branch-manager']->id]);

            $heads = [
                'ADM' => 'general-manager',
                'FIN' => 'accountant',
                'CRD' => 'credit-manager',
                'MBR' => 'membership-officer',
                'AUD' => 'internal-auditor',
                'RSK' => 'compliance-officer',
                'ICT' => 'super-admin',
                'HRM' => 'hr-officer',
                'PRC' => 'procurement-officer',
                'CSM' => 'customer-service',
            ];

            foreach ($heads as $code => $roleSlug) {
                Department::query()->where('code', $code)->update(['head_user_id' => $created[$roleSlug]->id]);
            }
        });
    }
}
