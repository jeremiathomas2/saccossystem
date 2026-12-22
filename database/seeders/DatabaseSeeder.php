<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with a complete, realistic SACCOS
     * dataset covering every functional module.
     */
    public function run(): void
    {
        $this->call([
            OrganizationSeeder::class,
            BranchSeeder::class,
            DepartmentSeeder::class,
            RolePermissionSeeder::class,
            UserSeeder::class,
            AccountingSeeder::class,
            MemberSeeder::class,
            SavingsSeeder::class,
            LoanSeeder::class,
            TransactionSeeder::class,
            NotificationSeeder::class,
            AuditLogSeeder::class,
        ]);
    }
}
