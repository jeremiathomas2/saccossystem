<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AuditLogSeeder extends Seeder
{
    /**
     * Seed the signed audit trail and access history so the audit dashboard,
     * system-health KPIs and the audit-log register are populated.
     */
    public function run(): void
    {
        if (ActivityLog::query()->exists() && LoginHistory::query()->exists()) {
            return;
        }

        $users = User::query()->get()->keyBy('username');
        $staff = $users->values();

        if ($staff->isEmpty()) {
            return;
        }

        $agents = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1.15',
            'Mozilla/5.0 (Linux; Android 13) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36',
        ];

        $ips = ['196.44.12.'.rand(10, 240), '41.86.'.rand(10, 240).'.'.rand(2, 250), '197.186.'.rand(10, 240).'.'.rand(2, 250), '102.68.'.rand(10, 240).'.'.rand(2, 250)];

        DB::transaction(function () use ($staff, $agents, $ips) {
            $this->seedActivityLogs($staff, $agents, $ips);
            $this->seedLoginHistory($staff, $agents, $ips);
        });
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     * @param  list<string>  $agents
     * @param  list<string>  $ips
     */
    protected function seedActivityLogs($staff, array $agents, array $ips): void
    {
        if (ActivityLog::query()->exists()) {
            return;
        }

        $events = [
            ['action' => 'auth.login', 'description' => 'Signed in to the system', 'weight' => 12],
            ['action' => 'loan.apply', 'description' => 'Captured a new loan application', 'weight' => 5],
            ['action' => 'loan.approved', 'description' => 'Approved a loan application', 'weight' => 3],
            ['action' => 'loan.rejected', 'description' => 'Declined a loan application', 'weight' => 1],
            ['action' => 'loan.disburse', 'description' => 'Disbursed loan funds to a member', 'weight' => 3],
            ['action' => 'loan.repay', 'description' => 'Posted a loan repayment', 'weight' => 6],
            ['action' => 'savings.deposit', 'description' => 'Posted a member savings deposit', 'weight' => 6],
            ['action' => 'savings.withdraw', 'description' => 'Processed a member withdrawal', 'weight' => 4],
            ['action' => 'cashier.open', 'description' => 'Opened a teller session', 'weight' => 4],
            ['action' => 'cashier.close', 'description' => 'Closed a teller session', 'weight' => 4],
            ['action' => 'member.created', 'description' => 'Registered a new member', 'weight' => 4],
            ['action' => 'share.approve', 'description' => 'Approved a share capital purchase', 'weight' => 2],
            ['action' => 'accounting.journal', 'description' => 'Posted a manual journal entry', 'weight' => 3],
            ['action' => 'accounting.approve', 'description' => 'Approved a payment voucher', 'weight' => 2],
            ['action' => 'approval.approve', 'description' => 'Approved a pending request', 'weight' => 3],
            ['action' => 'settings.update', 'description' => 'Updated institutional settings', 'weight' => 1],
            ['action' => 'report.export', 'description' => 'Exported a management report', 'weight' => 2],
            ['action' => 'hr.payroll.process', 'description' => 'Processed a payroll run', 'weight' => 1],
            ['action' => 'procurement.po.approve', 'description' => 'Approved a purchase order', 'weight' => 1],
        ];

        $rows = [];
        $now = now();

        foreach ($events as $event) {
            for ($i = 0; $i < $event['weight']; $i++) {
                $actor = $staff->random();
                $createdAt = $now->copy()->subDays(rand(0, 29))->subMinutes(rand(0, 1400));

                $rows[] = [
                    'user_id' => $actor->id,
                    'action' => $event['action'],
                    'description' => $event['description'],
                    'subject_type' => null,
                    'subject_id' => null,
                    'properties' => json_encode(['ip_region' => 'Tanzania', 'source' => 'seeder']),
                    'ip' => $ips[array_rand($ips)],
                    'user_agent' => substr($agents[array_rand($agents)], 0, 255),
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];
            }
        }

        // Guarantee entries today so the "Audit events today" KPI is non-zero.
        for ($i = 0; $i < 6; $i++) {
            $actor = $staff->random();
            $createdAt = $now->copy()->subHours(rand(0, 6))->subMinutes(rand(0, 50));

            $rows[] = [
                'user_id' => $actor->id,
                'action' => $i % 2 === 0 ? 'auth.login' : 'loan.repay',
                'description' => $i % 2 === 0 ? 'Signed in to the system' : 'Posted a loan repayment',
                'subject_type' => null,
                'subject_id' => null,
                'properties' => json_encode(['source' => 'seeder']),
                'ip' => $ips[array_rand($ips)],
                'user_agent' => substr($agents[array_rand($agents)], 0, 255),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            ActivityLog::query()->insert($chunk);
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     * @param  list<string>  $agents
     * @param  list<string>  $ips
     */
    protected function seedLoginHistory($staff, array $agents, array $ips): void
    {
        if (LoginHistory::query()->exists()) {
            return;
        }

        $rows = [];
        $now = now();

        foreach ($staff as $user) {
            $sessions = rand(3, 7);

            for ($i = 0; $i < $sessions; $i++) {
                $loggedIn = $now->copy()->subDays(rand(0, 29))->subMinutes(rand(0, 1400));
                $loggedOut = (clone $loggedIn)->addMinutes(rand(20, 480));
                $isToday = rand(1, 6) === 1;

                if ($isToday) {
                    $loggedIn = $now->copy()->subHours(rand(0, 8));
                    $loggedOut = (clone $loggedIn)->addMinutes(rand(15, 240));
                }

                $rows[] = [
                    'user_id' => $user->id,
                    'username' => $user->username,
                    'status' => 'success',
                    'ip' => $ips[array_rand($ips)],
                    'user_agent' => substr($agents[array_rand($agents)], 0, 255),
                    'logged_in_at' => $loggedIn,
                    'logged_out_at' => $loggedOut,
                    'created_at' => $loggedIn,
                    'updated_at' => $loggedOut,
                ];
            }
        }

        // A handful of failed attempts for the security / failed-login KPI.
        foreach ($staff->random(min(5, $staff->count())) as $user) {
            for ($i = 0; $i < rand(1, 3); $i++) {
                $attempt = $now->copy()->subDays(rand(0, 14))->subHours(rand(0, 20));

                $rows[] = [
                    'user_id' => null,
                    'username' => $user->username,
                    'status' => 'failed',
                    'ip' => $ips[array_rand($ips)],
                    'user_agent' => substr($agents[array_rand($agents)], 0, 255),
                    'logged_in_at' => null,
                    'logged_out_at' => null,
                    'created_at' => $attempt,
                    'updated_at' => $attempt,
                ];
            }
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            LoginHistory::query()->insert($chunk);
        }
    }
}
