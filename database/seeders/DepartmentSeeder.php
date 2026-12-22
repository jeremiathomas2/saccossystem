<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Organizational departments.
 */
class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        Model::unguarded(function () {
            $organization = Organization::current();

            $departments = [
                ['code' => 'ADM', 'name' => 'Administration', 'description' => 'Secretariat, general administration and management support'],
                ['code' => 'FIN', 'name' => 'Finance & Accounting', 'description' => 'General ledger, treasury, budgeting and financial reporting'],
                ['code' => 'CRD', 'name' => 'Credit & Loans', 'description' => 'Loan appraisal, credit committee support and portfolio monitoring'],
                ['code' => 'MBR', 'name' => 'Membership & Marketing', 'description' => 'Member recruitment, KYC verification and member services'],
                ['code' => 'AUD', 'name' => 'Internal Audit', 'description' => 'Independent assurance and compliance review'],
                ['code' => 'RSK', 'name' => 'Risk & Compliance', 'description' => 'Enterprise risk, AML monitoring and regulatory compliance'],
                ['code' => 'ICT', 'name' => 'Information Technology', 'description' => 'Core banking support, infrastructure and information security'],
                ['code' => 'HRM', 'name' => 'Human Resources', 'description' => 'Recruitment, payroll administration and staff welfare'],
                ['code' => 'PRC', 'name' => 'Procurement & Logistics', 'description' => 'Requisitions, purchasing, stores and inventory control'],
                ['code' => 'CSM', 'name' => 'Customer Service', 'description' => 'Member helpdesk, complaints and service level management'],
            ];

            foreach ($departments as $department) {
                Department::query()->updateOrCreate(
                    ['code' => $department['code'], 'organization_id' => $organization?->id],
                    $department + ['status' => 'active'],
                );
            }
        });
    }
}
