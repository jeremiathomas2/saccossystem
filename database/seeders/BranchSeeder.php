<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Branch network.
 */
class BranchSeeder extends Seeder
{
    public function run(): void
    {
        Model::unguarded(function () {
            $organization = Organization::current();

            $branches = [
                ['code' => 'HQ-001', 'name' => 'Head Office', 'region' => 'Mwanza', 'district' => 'Nyamagana', 'address' => 'Plot 24, Nyerere Road', 'phone' => '+255 22 212 8800', 'email' => 'headoffice@umojasaccos.co.tz', 'opened_on' => '2009-03-16'],
                ['code' => 'MZA-002', 'name' => 'Kirumba Branch', 'region' => 'Mwanza', 'district' => 'Ilemela', 'address' => 'Kirumba Commercial Complex, Block B', 'phone' => '+255 22 256 4110', 'email' => 'kirumba@umojasaccos.co.tz', 'opened_on' => '2014-08-01'],
                ['code' => 'BKB-003', 'name' => 'Bukoba Branch', 'region' => 'Kagera', 'district' => 'Bukoba Municipal', 'address' => 'Kashai Street, Bukoba', 'phone' => '+255 22 222 3344', 'email' => 'bukoba@umojasaccos.co.tz', 'opened_on' => '2017-02-20'],
                ['code' => 'MSM-004', 'name' => 'Musoma Branch', 'region' => 'Mara', 'district' => 'Musoma Municipal', 'address' => 'Bishop Balina Road', 'phone' => '+255 28 262 1188', 'email' => 'musoma@umojasaccos.co.tz', 'opened_on' => '2019-06-10'],
                ['code' => 'SHY-005', 'name' => 'Shinyanga Branch', 'region' => 'Shinyanga', 'district' => 'Shinyanga Municipal', 'address' => 'Kambarage Road', 'phone' => '+255 28 276 2210', 'email' => 'shinyanga@umojasaccos.co.tz', 'opened_on' => '2021-04-05'],
                ['code' => 'DOD-006', 'name' => 'Dodoma Branch', 'region' => 'Dodoma', 'district' => 'Dodoma Urban', 'address' => 'Uhuru Avenue', 'phone' => '+255 26 232 4477', 'email' => 'dodoma@umojasaccos.co.tz', 'opened_on' => '2023-01-09'],
            ];

            foreach ($branches as $branch) {
                Branch::query()->updateOrCreate(
                    ['code' => $branch['code']],
                    $branch + ['organization_id' => $organization?->id, 'status' => 'active'],
                );
            }
        });
    }
}
