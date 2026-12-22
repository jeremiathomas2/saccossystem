<?php

namespace Database\Seeders;

use App\Models\Loan;
use App\Models\Member;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NotificationSeeder extends Seeder
{
    /**
     * Seed in-app notifications so the header bell, notification centre and
     * dashboard alert widgets have realistic content for every demo role.
     */
    public function run(): void
    {
        if (Notification::query()->exists()) {
            return;
        }

        $users = User::query()->get()->keyBy('username');
        $members = Member::query()->inRandomOrder()->take(4)->get();
        $loans = Loan::query()->whereIn('status', ['submitted', 'under_review', 'recommended'])->take(3)->get();
        $overdue = Loan::query()->where('days_in_arrears', '>', 0)->take(3)->get();

        $definitions = [
            'superadmin' => [
                ['type' => 'system', 'level' => 'info', 'title' => 'System backup completed', 'body' => 'The nightly database backup completed successfully at 02:00.', 'action_url' => '/settings'],
                ['type' => 'security', 'level' => 'warning', 'title' => 'Two failed login attempts detected', 'body' => 'Failed sign-in attempts were recorded for the cashier account from an unrecognised device.', 'action_url' => '/settings/security'],
                ['type' => 'compliance', 'level' => 'critical', 'title' => 'Statutory return due in 5 days', 'body' => 'The quarterly BOT return must be filed before the end of the month.', 'action_url' => '/compliance'],
            ],
            'generalmanager' => [
                ['type' => 'loan', 'level' => 'info', 'title' => 'Loan awaiting your approval', 'body' => 'A development loan above the branch limit requires general manager sign-off.', 'action_url' => '/loans'],
                ['type' => 'performance', 'level' => 'info', 'title' => 'Monthly performance summary ready', 'body' => 'The consolidated performance pack for the month is available for review.', 'action_url' => '/reports'],
                ['type' => 'savings', 'level' => 'info', 'title' => 'Deposit mobilisation target', 'body' => 'Deposit mobilisation has reached 86% of the quarterly target.', 'action_url' => '/reports'],
            ],
            'branchmanager' => [
                ['type' => 'loan', 'level' => 'warning', 'title' => 'Overdue accounts in your branch', 'body' => 'Three loans in your branch have moved past 30 days in arrears.', 'action_url' => '/loans/aging'],
                ['type' => 'membership', 'level' => 'info', 'title' => 'New members awaiting approval', 'body' => 'Five membership applications captured at the branch require verification.', 'action_url' => '/members'],
                ['type' => 'cash', 'level' => 'info', 'title' => 'Branch cash position', 'body' => 'Branch cash on hand is within the approved limit for today.', 'action_url' => '/cashier'],
            ],
            'accountant' => [
                ['type' => 'accounting', 'level' => 'info', 'title' => 'Journal entries awaiting review', 'body' => 'Manual journals posted today require a second review before period close.', 'action_url' => '/accounting'],
                ['type' => 'cash', 'level' => 'warning', 'title' => 'Teller variance recorded', 'body' => 'A cash shortage was recorded during the last teller session close.', 'action_url' => '/cashier'],
                ['type' => 'payment', 'level' => 'info', 'title' => 'Payment voucher registered', 'body' => 'A supplier payment voucher was registered and is ready for approval.', 'action_url' => '/accounting'],
            ],
            'cashier' => [
                ['type' => 'cash', 'level' => 'info', 'title' => 'Teller session open', 'body' => 'Your current teller session is open and ready to receive transactions.', 'action_url' => '/cashier'],
                ['type' => 'savings', 'level' => 'info', 'title' => 'Deposit target close', 'body' => 'You are close to reaching today\'s deposit target.', 'action_url' => '/cashier'],
            ],
            'loanofficer' => [
                ['type' => 'loan', 'level' => 'info', 'title' => 'Loan application submitted', 'body' => 'A new credit application has been submitted for appraisal.', 'action_url' => '/loans'],
                ['type' => 'loan', 'level' => 'warning', 'title' => 'Follow-up visit due', 'body' => 'A borrower in arrears requires a scheduled follow-up visit.', 'action_url' => '/loans/recovery'],
                ['type' => 'loan', 'level' => 'info', 'title' => 'Guarantor confirmation pending', 'body' => 'A guarantor has not yet confirmed a pending application.', 'action_url' => '/loans'],
            ],
            'creditmanager' => [
                ['type' => 'loan', 'level' => 'info', 'title' => 'Applications awaiting appraisal', 'body' => 'Credit applications are queued for credit committee review.', 'action_url' => '/loans'],
                ['type' => 'loan', 'level' => 'critical', 'title' => 'Portfolio at risk rising', 'body' => 'Portfolio at risk has moved above the internal threshold this week.', 'action_url' => '/reports'],
                ['type' => 'loan', 'level' => 'warning', 'title' => 'Recovery action required', 'body' => 'A written-off candidate loan requires recovery escalation.', 'action_url' => '/loans/recovery'],
            ],
            'membership' => [
                ['type' => 'membership', 'level' => 'info', 'title' => 'Membership applications pending', 'body' => 'New membership applications are awaiting verification of KYC documents.', 'action_url' => '/members'],
                ['type' => 'membership', 'level' => 'warning', 'title' => 'KYC documents expiring', 'body' => 'Several member identification documents are nearing expiry.', 'action_url' => '/members/kyc'],
            ],
            'auditor' => [
                ['type' => 'audit', 'level' => 'info', 'title' => 'Audit finding open', 'body' => 'An audit finding from the last review remains open past its due date.', 'action_url' => '/audit'],
                ['type' => 'audit', 'level' => 'warning', 'title' => 'Control exception observed', 'body' => 'A teller session closed with a variance that requires explanation.', 'action_url' => '/audit'],
            ],
            'compliance' => [
                ['type' => 'compliance', 'level' => 'critical', 'title' => 'Suspicious activity reported', 'body' => 'An AML alert has been escalated for reporting to the FIU.', 'action_url' => '/compliance'],
                ['type' => 'compliance', 'level' => 'warning', 'title' => 'Compliance finding overdue', 'body' => 'A compliance remediation action is past its target date.', 'action_url' => '/compliance'],
            ],
            'boardmember' => [
                ['type' => 'governance', 'level' => 'info', 'title' => 'Board meeting scheduled', 'body' => 'The next board meeting has been scheduled with the papers attached.', 'action_url' => '/governance'],
                ['type' => 'governance', 'level' => 'info', 'title' => 'Resolution awaiting ratification', 'body' => 'A committee resolution requires board ratification.', 'action_url' => '/governance'],
            ],
            'hr' => [
                ['type' => 'hr', 'level' => 'info', 'title' => 'Leave request submitted', 'body' => 'A staff leave request has been submitted for your approval.', 'action_url' => '/hr/leave'],
                ['type' => 'hr', 'level' => 'info', 'title' => 'Payroll period ready', 'body' => 'The payroll period has been prepared for processing.', 'action_url' => '/hr/payroll'],
            ],
            'procurement' => [
                ['type' => 'procurement', 'level' => 'info', 'title' => 'Purchase request pending', 'body' => 'A procurement request is awaiting your review.', 'action_url' => '/procurement'],
                ['type' => 'procurement', 'level' => 'warning', 'title' => 'Stock reorder level reached', 'body' => 'An inventory item has fallen to its minimum reorder level.', 'action_url' => '/procurement/inventory'],
            ],
            'customerservice' => [
                ['type' => 'support', 'level' => 'info', 'title' => 'New member ticket', 'body' => 'A member has raised a support ticket through the service desk.', 'action_url' => '/customer-service'],
                ['type' => 'support', 'level' => 'warning', 'title' => 'Ticket approaching SLA breach', 'body' => 'An open ticket is approaching its service level deadline.', 'action_url' => '/customer-service'],
            ],
        ];

        DB::transaction(function () use ($users, $members, $loans, $overdue, $definitions) {
            foreach ($definitions as $username => $items) {
                $user = $users->get($username);

                if (! $user) {
                    continue;
                }

                foreach ($items as $index => $item) {
                    Notification::query()->create([
                        'user_id' => $user->id,
                        'type' => $item['type'],
                        'title' => $item['title'],
                        'body' => $item['body'],
                        'level' => $item['level'],
                        'action_url' => $item['action_url'],
                        'data' => ['generated_by' => 'seeder'],
                        'read_at' => $index === 0 ? null : now()->subHours(3 + $index),
                        'created_at' => now()->subHours(2 + $index),
                        'updated_at' => now()->subHours(2 + $index),
                    ]);
                }
            }

            // Shared operational alerts for every staff account.
            foreach ($users as $user) {
                $member = $members->isNotEmpty() ? $members->random() : null;
                $loan = $loans->isNotEmpty() ? $loans->random() : null;

                if ($member) {
                    Notification::query()->create([
                        'user_id' => $user->id,
                        'type' => 'membership',
                        'title' => 'New member registered',
                        'body' => "{$member->full_name} ({$member->member_no}) completed registration.",
                        'level' => 'info',
                        'action_url' => '/members',
                        'data' => ['member_id' => $member->id],
                        'read_at' => null,
                        'created_at' => now()->subDays(1),
                        'updated_at' => now()->subDays(1),
                    ]);
                }

                if ($loan) {
                    Notification::query()->create([
                        'user_id' => $user->id,
                        'type' => 'loan',
                        'title' => 'Loan application in progress',
                        'body' => "Loan {$loan->loan_no} is currently {$loan->status}.",
                        'level' => 'warning',
                        'action_url' => '/loans',
                        'data' => ['loan_id' => $loan->id],
                        'read_at' => now()->subHours(6),
                        'created_at' => now()->subDays(2),
                        'updated_at' => now()->subDays(2),
                    ]);
                }
            }

            // Arrears escalations for credit staff.
            foreach (['creditmanager', 'loanofficer', 'branchmanager'] as $username) {
                $user = $users->get($username);

                if (! $user) {
                    continue;
                }

                foreach ($overdue as $loan) {
                    Notification::query()->create([
                        'user_id' => $user->id,
                        'type' => 'loan',
                        'title' => 'Loan in arrears',
                        'body' => "Loan {$loan->loan_no} is {$loan->days_in_arrears} days in arrears ({$loan->par_bucket}).",
                        'level' => 'critical',
                        'action_url' => '/loans/aging',
                        'data' => ['loan_id' => $loan->id, 'days_in_arrears' => $loan->days_in_arrears],
                        'read_at' => null,
                        'created_at' => now()->subHours(12),
                        'updated_at' => now()->subHours(12),
                    ]);
                }
            }
        });
    }
}
