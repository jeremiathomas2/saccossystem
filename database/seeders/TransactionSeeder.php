<?php

namespace Database\Seeders;

use App\Models\ActionItem;
use App\Models\AiInsight;
use App\Models\ApprovalRequest;
use App\Models\AssetDepreciation;
use App\Models\Attendance;
use App\Models\AuditFinding;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\ComplianceFinding;
use App\Models\Department;
use App\Models\Document;
use App\Models\Employee;
use App\Models\FixedAsset;
use App\Models\GoodsReceived;
use App\Models\InventoryItem;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\Organization;
use App\Models\Payroll;
use App\Models\PortalActivity;
use App\Models\Position;
use App\Models\ProcurementRequest;
use App\Models\PurchaseOrder;
use App\Models\Resolution;
use App\Models\Risk;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SuspiciousActivity;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CashierService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Operational transaction data across the counter, HR, procurement, assets,
 * governance, customer service, assurance and platform modules — the records
 * every dashboard card, KPI and module register reads from.
 */
class TransactionSeeder extends Seeder
{
    /** @var array<string, User> */
    protected array $staff = [];

    /** @var array<string, int> */
    protected array $branches = [];

    /** @var array<string, int> */
    protected array $departments = [];

    public function run(): void
    {
        Model::unguarded(function () {
            $organization = Organization::current();

            $this->staff = User::query()->get()->keyBy('username')->all();
            $this->branches = Branch::query()->pluck('id', 'code')->all();
            $this->departments = Department::query()->pluck('id', 'code')->all();

            $this->seedTellerSessions();
            $this->seedHumanResources($organization?->id);
            $this->seedProcurement($organization?->id);
            $this->seedAssets($organization?->id);
            $this->seedGovernance($organization?->id);
            $this->seedCustomerService();
            $this->seedAssurance($organization?->id);
            $this->seedPlatform($organization?->id);
        });
    }

    /* ------------------------------------------------------------------ */
    /* Counter operations                                                  */
    /* ------------------------------------------------------------------ */

    protected function seedTellerSessions(): void
    {
        if (CashierShift::query()->exists()) {
            return;
        }

        $cashier = $this->staff['cashier'] ?? null;

        if (! $cashier) {
            return;
        }

        $members = Member::query()->where('status', 'active')->orderBy('id')->limit(40)->get();

        // Closed sessions for the preceding six working days.
        $tellers = array_values(array_filter([$cashier, $this->staff['customerservice'] ?? null]));
        $types = ['deposit', 'withdrawal', 'deposit', 'loan_repayment', 'deposit', 'withdrawal', 'loan_repayment', 'deposit'];

        foreach ($tellers as $teller) {
            foreach (range(1, 6) as $daysAgo) {
                $date = now()->subDays($daysAgo);
                if ($date->isWeekend()) {
                    continue;
                }

                $session = CashierService::openShift($teller, (int) $teller->branch_id, 1500000 + ($daysAgo * 100000));
                $session->update(['opened_at' => $date->copy()->setTime(8, 30), 'created_at' => $date->copy()->setTime(8, 30)]);

                foreach (array_slice($types, 0, 6 + ($daysAgo % 3)) as $index => $type) {
                    $member = $members[($daysAgo * 3 + $index) % $members->count()];
                    $transaction = CashierService::record($session, [
                        'member_id' => $member->id,
                        'type' => $type,
                        'direction' => in_array($type, ['deposit', 'loan_repayment'], true) ? 'in' : 'out',
                        'amount' => $this->counterAmount($type, $index + $daysAgo),
                        'channel' => 'cash',
                        'narration' => ucfirst(str_replace('_', ' ', $type)).' at the teller counter',
                    ]);

                    $transaction->update(['transacted_at' => $date->copy()->setTime(9 + $index % 7, 10 + ($index * 5) % 45)]);
                }

                $session->refresh();
                $variance = $daysAgo % 5 === 0 ? 2000.0 : 0.0;

                CashierService::closeShift(
                    $session,
                    $teller,
                    (float) $session->expected_cash - $variance,
                    $variance > 0 ? 'Till short by TZS 2,000 — under investigation by the branch manager.' : 'Drawer balanced at close of business.',
                );

                $session->update([
                    'opened_at' => $date->copy()->setTime(8, 30),
                    'closed_at' => $date->copy()->setTime(17, 15),
                    'created_at' => $date->copy()->setTime(8, 30),
                    'updated_at' => $date->copy()->setTime(17, 15),
                ]);
            }
        }

        // A live open session for the current cashier, opened last so the
        // historical close-out loop above is not blocked by it.
        $shift = CashierService::openShift($cashier, (int) $cashier->branch_id, 2500000);

        foreach (['deposit', 'deposit', 'withdrawal', 'loan_repayment', 'deposit', 'loan_disbursement', 'withdrawal', 'deposit', 'loan_repayment', 'deposit'] as $index => $type) {
            $member = $members[$index % $members->count()];
            $incoming = in_array($type, ['deposit', 'loan_repayment'], true);

            CashierService::record($shift, [
                'member_id' => $member->id,
                'type' => $type,
                'direction' => $incoming ? 'in' : 'out',
                'amount' => $this->counterAmount($type, $index),
                'channel' => $index % 4 === 0 ? 'mobile_money' : 'cash',
                'narration' => ucfirst(str_replace('_', ' ', $type)).' at the teller counter',
            ]);
        }
    }

    protected function counterAmount(string $type, int $index): float
    {
        return match ($type) {
            'loan_disbursement' => 1500000 + (($index * 430000) % 8500000),
            'loan_repayment' => 180000 + (($index * 65000) % 1250000),
            'withdrawal' => 50000 + (($index * 37000) % 640000),
            default => 30000 + (($index * 51000) % 980000),
        };
    }

    /* ------------------------------------------------------------------ */
    /* Human resources                                                     */
    /* ------------------------------------------------------------------ */

    protected function seedHumanResources(?int $organizationId): void
    {
        if (Employee::query()->exists()) {
            return;
        }

        $positions = [
            ['title' => 'General Manager', 'department' => 'ADM', 'grade' => 'GM-1', 'salary_scale' => 3200000],
            ['title' => 'Branch Manager', 'department' => 'ADM', 'grade' => 'BM-2', 'salary_scale' => 1800000],
            ['title' => 'Accountant', 'department' => 'FIN', 'grade' => 'ACC-3', 'salary_scale' => 1500000],
            ['title' => 'Cashier / Teller', 'department' => 'FIN', 'grade' => 'CSH-4', 'salary_scale' => 900000],
            ['title' => 'Loan Officer', 'department' => 'CRD', 'grade' => 'LO-4', 'salary_scale' => 1050000],
            ['title' => 'Credit Manager', 'department' => 'CRD', 'grade' => 'CM-3', 'salary_scale' => 1650000],
            ['title' => 'Membership Officer', 'department' => 'MBR', 'grade' => 'MO-4', 'salary_scale' => 980000],
            ['title' => 'Internal Auditor', 'department' => 'AUD', 'grade' => 'AUD-3', 'salary_scale' => 1550000],
            ['title' => 'Risk and Compliance Officer', 'department' => 'RSK', 'grade' => 'RCO-3', 'salary_scale' => 1500000],
            ['title' => 'ICT Officer', 'department' => 'ICT', 'grade' => 'ICT-4', 'salary_scale' => 1350000],
            ['title' => 'Human Resource Officer', 'department' => 'HRM', 'grade' => 'HR-4', 'salary_scale' => 1200000],
            ['title' => 'Procurement Officer', 'department' => 'PRC', 'grade' => 'PRC-4', 'salary_scale' => 1100000],
            ['title' => 'Customer Service Officer', 'department' => 'CSM', 'grade' => 'CS-4', 'salary_scale' => 850000],
            ['title' => 'Driver', 'department' => 'ADM', 'grade' => 'DRV-6', 'salary_scale' => 650000],
        ];

        $positionIds = [];

        foreach ($positions as $definition) {
            $position = Position::query()->updateOrCreate(
                ['title' => $definition['title']],
                [
                    'organization_id' => $organizationId,
                    'department_id' => $this->departments[$definition['department']] ?? null,
                    'grade' => $definition['grade'],
                    'salary_scale' => $definition['salary_scale'],
                    'status' => 'active',
                ],
            );

            $positionIds[$definition['title']] = $position->id;
        }

        $salaryFor = fn (string $title) => (float) (collect($positions)->firstWhere('title', $title)['salary_scale'] ?? 900000);

        $employees = [];

        foreach ($this->staff as $username => $user) {
            $employees[] = $this->createEmployee([
                'user' => $user,
                'title' => $user->job_title ?? 'Officer',
                'gender' => $user->name === 'Neema Mwakalinga' || in_array($username, ['accountant', 'cashier', 'membership', 'compliance', 'hr', 'customerservice'], true) ? 'female' : 'male',
                'salary' => $salaryFor($user->job_title ?? ''),
                'hired' => now()->subYears(3)->subMonths(intval(mb_strlen($username))),
                'position_ids' => $positionIds,
            ]);
        }

        $additional = [
            ['first' => 'Amina', 'last' => 'Mrisho', 'gender' => 'female', 'title' => 'Customer Service Officer', 'department' => 'CSM', 'branch' => 'MSM-004'],
            ['first' => 'Yohana', 'last' => 'Mwenda', 'gender' => 'male', 'title' => 'Driver', 'department' => 'ADM', 'branch' => 'HQ-001'],
            ['first' => 'Said', 'last' => 'Mrutu', 'gender' => 'male', 'title' => 'Driver', 'department' => 'ADM', 'branch' => 'BKB-003'],
            ['first' => 'Neema', 'last' => 'Mbwana', 'gender' => 'female', 'title' => 'Cashier / Teller', 'department' => 'FIN', 'branch' => 'MZA-002'],
            ['first' => 'Ibrahim', 'last' => 'Nyoni', 'gender' => 'male', 'title' => 'Membership Officer', 'department' => 'MBR', 'branch' => 'SHY-005'],
            ['first' => 'Christina', 'last' => 'Mwakyusa', 'gender' => 'female', 'title' => 'Customer Service Officer', 'department' => 'CSM', 'branch' => 'DOD-006'],
        ];

        foreach ($additional as $index => $person) {
            $employees[] = $this->createEmployee([
                'title' => $person['title'],
                'gender' => $person['gender'],
                'first_name' => $person['first'],
                'last_name' => $person['last'],
                'salary' => $salaryFor($person['title']),
                'hired' => now()->subYears(2)->subMonths($index * 3),
                'branch' => $this->branches[$person['branch']] ?? null,
                'department' => $this->departments[$person['department']] ?? null,
                'position_ids' => $positionIds,
                'sequence' => 15 + $index,
            ]);
        }

        $this->seedAttendance($employees);
        $this->seedLeave($employees);
        $this->seedPayroll($employees);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createEmployee(array $attributes): Employee
    {
        $user = $attributes['user'] ?? null;
        $name = $user?->name ?? $attributes['first_name'].' '.$attributes['last_name'];
        $parts = explode(' ', trim($name));
        $first = $parts[0];
        $last = count($parts) > 1 ? end($parts) : '';
        $sequence = $attributes['sequence'] ?? null;

        return Employee::query()->updateOrCreate(
            ['employee_no' => $user?->employee_no ?? 'EMP-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT)],
            [
                'user_id' => $user?->id,
                'branch_id' => $attributes['branch'] ?? $user?->branch_id,
                'department_id' => $attributes['department'] ?? $user?->department_id,
                'position_id' => $attributes['position_ids'][$attributes['title']] ?? null,
                'first_name' => $first,
                'last_name' => $last,
                'gender' => $attributes['gender'],
                'date_of_birth' => now()->subYears(30 + ($sequence ?? 5) % 18)->subDays(($sequence ?? 5) * 11)->toDateString(),
                'phone' => $user?->phone ?? '+255 7'.random_int(1, 8).' '.str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT).' '.str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT),
                'email' => $user?->email ?? strtolower($first.'.'.$last).'@umojasaccos.co.tz',
                'job_title' => $attributes['title'],
                'employment_type' => in_array($attributes['title'], ['Driver', 'Customer Service Officer'], true) ? 'contract' : 'permanent',
                'hired_on' => $attributes['hired']->toDateString(),
                'gross_salary' => $attributes['salary'],
                'status' => 'active',
                'bank_account' => 'CRDB-'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
                'nida_no' => '19'.str_pad((string) random_int(70000000, 99999999), 8, '0', STR_PAD_LEFT).'1234'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            ],
        );
    }

    /**
     * @param  list<Employee>  $employees
     */
    protected function seedAttendance(array $employees): void
    {
        for ($daysAgo = 20; $daysAgo >= 0; $daysAgo--) {
            $date = now()->subDays($daysAgo);

            if ($date->isWeekend()) {
                continue;
            }

            foreach ($employees as $index => $employee) {
                $status = match (true) {
                    ($daysAgo + $index) % 23 === 0 => 'absent',
                    ($daysAgo + $index) % 17 === 0 => 'on leave',
                    ($daysAgo + $index) % 29 === 0 => 'late',
                    default => 'present',
                };

                Attendance::query()->updateOrCreate(
                    ['employee_id' => $employee->id, 'date' => $date->toDateString()],
                    [
                        'check_in' => $status === 'absent' ? null : $date->copy()->setTime($status === 'late' ? 9 : 8, $status === 'late' ? 35 : 5),
                        'check_out' => $status === 'absent' ? null : $date->copy()->setTime(17, 5 + ($index % 30)),
                        'hours' => $status === 'absent' ? 0 : 8 + (($index % 5) * 0.25),
                        'status' => $status,
                        'notes' => $status === 'on leave' ? 'Approved annual leave.' : null,
                    ],
                );
            }
        }
    }

    /**
     * @param  list<Employee>  $employees
     */
    protected function seedLeave(array $employees): void
    {
        $generalManager = $this->staff['generalmanager'] ?? null;
        $hr = $this->staff['hr'] ?? null;

        $requests = [
            ['type' => 'annual', 'days' => 14, 'offset' => 10, 'status' => 'pending', 'reason' => 'Annual leave to travel upcountry.'],
            ['type' => 'sick', 'days' => 3, 'offset' => -6, 'status' => 'approved', 'reason' => 'Malaria treatment at Bugando Medical Centre.'],
            ['type' => 'maternity', 'days' => 90, 'offset' => 5, 'status' => 'pending', 'reason' => 'Maternity leave.'],
            ['type' => 'annual', 'days' => 7, 'offset' => -30, 'status' => 'approved', 'reason' => 'Family function.'],
            ['type' => 'study', 'days' => 5, 'offset' => 21, 'status' => 'pending', 'reason' => 'Examination leave for CPA studies.'],
            ['type' => 'compassionate', 'days' => 4, 'offset' => -12, 'status' => 'approved', 'reason' => 'Bereavement in the family.'],
            ['type' => 'annual', 'days' => 21, 'offset' => 40, 'status' => 'pending', 'reason' => 'Annual leave accrued from last year.'],
            ['type' => 'sick', 'days' => 2, 'offset' => -45, 'status' => 'rejected', 'reason' => 'Sickness not supported by a medical certificate.'],
        ];

        foreach ($requests as $index => $definition) {
            $employee = $employees[$index % count($employees)];
            $start = now()->addDays($definition['offset']);
            $decided = $definition['status'] !== 'pending';

            LeaveRequest::query()->updateOrCreate(
                ['employee_id' => $employee->id, 'start_date' => $start->toDateString(), 'type' => $definition['type']],
                [
                    'end_date' => $start->copy()->addDays($definition['days'])->toDateString(),
                    'days' => $definition['days'],
                    'reason' => $definition['reason'],
                    'status' => $definition['status'],
                    'approved_by' => $decided ? ($hr?->id ?? $generalManager?->id) : null,
                    'decided_at' => $decided ? $start->copy()->subDays(4) : null,
                ],
            );
        }
    }

    /**
     * @param  list<Employee>  $employees
     */
    protected function seedPayroll(array $employees): void
    {
        foreach (range(2, 0) as $monthsAgo) {
            $period = now()->subMonthsNoOverflow($monthsAgo)->format('Y-m');
            $status = $monthsAgo === 0 ? 'approved' : 'paid';

            foreach ($employees as $employee) {
                $gross = round((float) $employee->gross_salary + ($employee->id % 7) * 25000, 2);
                $paye = round($gross * 0.15, 2);
                $nssf = round($gross * 0.10, 2);
                $other = $employee->id % 4 === 0 ? 50000.0 : 0.0;

                Payroll::query()->updateOrCreate(
                    ['employee_id' => $employee->id, 'period' => $period],
                    [
                        'basic' => round((float) $employee->gross_salary, 2),
                        'allowances' => round($gross - (float) $employee->gross_salary, 2),
                        'gross' => $gross,
                        'paye' => $paye,
                        'nssf' => $nssf,
                        'other_deductions' => $other,
                        'net' => round($gross - $paye - $nssf - $other, 2),
                        'status' => $status,
                        'processed_at' => now()->subMonthsNoOverflow($monthsAgo)->endOfMonth()->subDays(2),
                    ],
                );
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* Procurement and stores                                              */
    /* ------------------------------------------------------------------ */

    protected function seedProcurement(?int $organizationId): void
    {
        if (Supplier::query()->exists()) {
            return;
        }

        $officer = $this->staff['procurement'] ?? null;
        $generalManager = $this->staff['generalmanager'] ?? null;

        $suppliers = [
            ['name' => 'Mwanza Stationers Limited', 'category' => 'Stationery and printing', 'contact' => 'Gerald Mwita'],
            ['name' => 'TechHub Tanzania Limited', 'category' => 'ICT equipment', 'contact' => 'Salma Kimaro'],
            ['name' => 'Kilimanjaro Motors', 'category' => 'Fleet and maintenance', 'contact' => 'Erick Mwaijande'],
            ['name' => 'Nyamagana Office Supplies', 'category' => 'Furniture and fittings', 'contact' => 'Hamisi Ally'],
            ['name' => 'CRDB Insurance Agency', 'category' => 'Insurance services', 'contact' => 'Judith Mrema'],
            ['name' => 'Lake Security Services', 'category' => 'Security services', 'contact' => 'Mathias Nyerere'],
        ];

        $supplierIds = [];

        foreach ($suppliers as $index => $definition) {
            $supplier = Supplier::query()->updateOrCreate(
                ['code' => 'SUP-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT)],
                [
                    'organization_id' => $organizationId,
                    'name' => $definition['name'],
                    'contact_person' => $definition['contact'],
                    'phone' => '+255 22 '.str_pad((string) (2128000 + $index * 37), 7, '0', STR_PAD_LEFT),
                    'email' => 'sales'.($index + 1).'@'.str()->slug($definition['name']).'.co.tz',
                    'address' => 'P.O. Box '.random_int(300, 4200).' Mwanza',
                    'tin' => '10'.str_pad((string) (8472913 + $index * 13), 7, '0', STR_PAD_LEFT),
                    'category' => $definition['category'],
                    'status' => 'active',
                ],
            );

            $supplierIds[$index + 1] = $supplier->id;
        }

        $requests = [
            ['title' => 'Supply of receipt books and member passbooks', 'department' => 'FIN', 'cost' => 4200000, 'status' => 'approved'],
            ['title' => 'Replacement of branch desktop computers', 'department' => 'ICT', 'cost' => 18500000, 'status' => 'pending'],
            ['title' => 'Servicing of branch utility vehicles', 'department' => 'ADM', 'cost' => 6500000, 'status' => 'approved'],
            ['title' => 'Office furniture for the Dodoma branch', 'department' => 'ADM', 'cost' => 9800000, 'status' => 'pending'],
            ['title' => 'Group personal accident insurance cover', 'department' => 'HRM', 'cost' => 12500000, 'status' => 'approved'],
            ['title' => 'Security guarding services for head office', 'department' => 'ADM', 'cost' => 18000000, 'status' => 'pending'],
            ['title' => 'Procurement of mobile money float devices', 'department' => 'FIN', 'cost' => 5400000, 'status' => 'approved'],
        ];

        $requestIds = [];

        foreach ($requests as $index => $definition) {
            $request = ProcurementRequest::query()->updateOrCreate(
                ['request_no' => 'PR-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                [
                    'organization_id' => $organizationId,
                    'branch_id' => $this->branches['HQ-001'] ?? null,
                    'department_id' => $this->departments[$definition['department']] ?? null,
                    'title' => $definition['title'],
                    'description' => 'Requisition raised in accordance with the society procurement policy and annual budget.',
                    'estimated_cost' => $definition['cost'],
                    'requested_by' => $officer?->id,
                    'status' => $definition['status'],
                    'approved_by' => $definition['status'] === 'approved' ? $generalManager?->id : null,
                    'approved_at' => $definition['status'] === 'approved' ? now()->subDays(30 - $index * 3) : null,
                ],
            );

            $requestIds[$index + 1] = $request->id;
        }

        $orders = [
            ['supplier' => 1, 'request' => 1, 'amount' => 4020000, 'status' => 'completed', 'offset' => 26],
            ['supplier' => 3, 'request' => 3, 'amount' => 6150000, 'status' => 'received', 'offset' => 18],
            ['supplier' => 5, 'request' => 5, 'amount' => 12100000, 'status' => 'approved', 'offset' => 9],
            ['supplier' => 2, 'request' => 2, 'amount' => 17900000, 'status' => 'draft', 'offset' => 4],
            ['supplier' => 1, 'request' => 7, 'amount' => 5150000, 'status' => 'approved', 'offset' => 2],
        ];

        foreach ($orders as $index => $definition) {
            $orderDate = now()->subDays($definition['offset']);

            $order = PurchaseOrder::query()->updateOrCreate(
                ['po_no' => 'PO-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                [
                    'supplier_id' => $supplierIds[$definition['supplier']],
                    'procurement_request_id' => $requestIds[$definition['request']],
                    'order_date' => $orderDate->toDateString(),
                    'expected_on' => $orderDate->copy()->addDays(14)->toDateString(),
                    'total_amount' => $definition['amount'],
                    'status' => $definition['status'],
                    'approved_by' => in_array($definition['status'], ['approved', 'received', 'completed'], true) ? $generalManager?->id : null,
                ],
            );

            if (in_array($definition['status'], ['received', 'completed'], true)) {
                GoodsReceived::query()->updateOrCreate(
                    ['grn_no' => 'GRN-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                    [
                        'purchase_order_id' => $order->id,
                        'received_on' => $orderDate->copy()->addDays(12)->toDateString(),
                        'total_amount' => $definition['amount'],
                        'received_by' => $officer?->id,
                        'status' => 'received',
                        'notes' => 'Goods inspected and confirmed against the delivery note.',
                    ],
                );
            }
        }

        $items = [
            ['sku' => 'STN-0001', 'name' => 'Receipt book (50 leaves)', 'category' => 'Stationery', 'unit' => 'book', 'quantity' => 420, 'reorder_level' => 150, 'cost' => 3500],
            ['sku' => 'STN-0002', 'name' => 'Member passbook', 'category' => 'Stationery', 'unit' => 'book', 'quantity' => 380, 'reorder_level' => 200, 'cost' => 5200],
            ['sku' => 'STN-0003', 'name' => 'A4 printing paper (ream)', 'category' => 'Stationery', 'unit' => 'ream', 'quantity' => 96, 'reorder_level' => 40, 'cost' => 12500],
            ['sku' => 'STN-0004', 'name' => 'Loan application form (pack of 100)', 'category' => 'Stationery', 'unit' => 'pack', 'quantity' => 64, 'reorder_level' => 30, 'cost' => 18000],
            ['sku' => 'ICT-0001', 'name' => 'Desktop computer (Core i5)', 'category' => 'ICT equipment', 'unit' => 'unit', 'quantity' => 12, 'reorder_level' => 5, 'cost' => 1450000],
            ['sku' => 'ICT-0002', 'name' => 'Laser printer', 'category' => 'ICT equipment', 'unit' => 'unit', 'quantity' => 8, 'reorder_level' => 3, 'cost' => 680000],
            ['sku' => 'ICT-0003', 'name' => 'Biometric fingerprint reader', 'category' => 'ICT equipment', 'unit' => 'unit', 'quantity' => 6, 'reorder_level' => 2, 'cost' => 320000],
            ['sku' => 'ICT-0004', 'name' => 'Network switch (24 port)', 'category' => 'ICT equipment', 'unit' => 'unit', 'quantity' => 4, 'reorder_level' => 2, 'cost' => 540000],
            ['sku' => 'FUR-0001', 'name' => 'Executive office desk', 'category' => 'Furniture', 'unit' => 'unit', 'quantity' => 9, 'reorder_level' => 3, 'cost' => 750000],
            ['sku' => 'FUR-0002', 'name' => 'Filing cabinet (4 drawer)', 'category' => 'Furniture', 'unit' => 'unit', 'quantity' => 14, 'reorder_level' => 5, 'cost' => 420000],
            ['sku' => 'FUR-0003', 'name' => 'Member service counter chair', 'category' => 'Furniture', 'unit' => 'unit', 'quantity' => 22, 'reorder_level' => 8, 'cost' => 165000],
            ['sku' => 'MIS-0001', 'name' => 'SACCOS banner and signage set', 'category' => 'Marketing', 'unit' => 'set', 'quantity' => 7, 'reorder_level' => 2, 'cost' => 380000],
        ];

        foreach ($items as $index => $definition) {
            $item = InventoryItem::query()->updateOrCreate(
                ['sku' => $definition['sku']],
                [
                    'organization_id' => $organizationId,
                    'name' => $definition['name'],
                    'category' => $definition['category'],
                    'unit' => $definition['unit'],
                    'quantity' => $definition['quantity'],
                    'reorder_level' => $definition['reorder_level'],
                    'unit_cost' => $definition['cost'],
                    'location' => ['Head office store', 'Branch store — Kirumba', 'ICT store room'][$index % 3],
                    'status' => 'active',
                ],
            );

            StockMovement::query()->create([
                'inventory_item_id' => $item->id,
                'type' => 'receipt',
                'quantity' => $definition['quantity'],
                'unit_cost' => $definition['cost'],
                'reference' => 'GRN-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'reason' => 'Opening stock received into the store.',
                'moved_on' => now()->subDays(40 - ($index % 20))->toDateString(),
                'created_by' => $officer?->id,
            ]);

            if ($index % 3 === 0) {
                StockMovement::query()->create([
                    'inventory_item_id' => $item->id,
                    'type' => 'issue',
                    'quantity' => -max(1, (int) ($definition['quantity'] * 0.15)),
                    'unit_cost' => $definition['cost'],
                    'reference' => 'REQ-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'reason' => 'Issued to branch on approved requisition.',
                    'moved_on' => now()->subDays(20 - ($index % 12))->toDateString(),
                    'created_by' => $officer?->id,
                ]);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* Fixed assets                                                        */
    /* ------------------------------------------------------------------ */

    protected function seedAssets(?int $organizationId): void
    {
        if (FixedAsset::query()->exists()) {
            return;
        }

        $accountant = $this->staff['accountant'] ?? null;

        $assets = [
            ['name' => 'Head office building', 'category' => 'Land and buildings', 'location' => 'Nyamagana, Mwanza', 'cost' => 240000000, 'residual' => 0, 'life' => 40, 'years' => 9],
            ['name' => 'Toyota Land Cruiser (branch supervision)', 'category' => 'Motor vehicles', 'location' => 'Head office', 'cost' => 95000000, 'residual' => 12000000, 'life' => 8, 'years' => 4],
            ['name' => 'Toyota Hilux double cabin', 'category' => 'Motor vehicles', 'location' => 'Kirumba branch', 'cost' => 68000000, 'residual' => 8000000, 'life' => 8, 'years' => 3],
            ['name' => 'Motorcycles for loan officers', 'category' => 'Motor vehicles', 'location' => 'Musoma branch', 'cost' => 14500000, 'residual' => 1500000, 'life' => 5, 'years' => 2],
            ['name' => 'Server and network equipment', 'category' => 'Computers and IT equipment', 'location' => 'Head office data room', 'cost' => 42000000, 'residual' => 2000000, 'life' => 5, 'years' => 3],
            ['name' => 'Desktop computers and printers', 'category' => 'Computers and IT equipment', 'location' => 'All branches', 'cost' => 28500000, 'residual' => 1000000, 'life' => 4, 'years' => 2],
            ['name' => 'Office furniture and fittings', 'category' => 'Furniture, fixtures and equipment', 'location' => 'Head office', 'cost' => 18500000, 'residual' => 500000, 'life' => 10, 'years' => 5],
            ['name' => 'Member service counters', 'category' => 'Furniture, fixtures and equipment', 'location' => 'Head office and branches', 'cost' => 9600000, 'residual' => 0, 'life' => 10, 'years' => 4],
            ['name' => 'Standby generator (60 kVA)', 'category' => 'Plant and machinery', 'location' => 'Head office', 'cost' => 22000000, 'residual' => 2000000, 'life' => 10, 'years' => 3],
            ['name' => 'Cash safe and strong room fittings', 'category' => 'Furniture, fixtures and equipment', 'location' => 'Head office', 'cost' => 7500000, 'residual' => 500000, 'life' => 15, 'years' => 6],
        ];

        foreach ($assets as $index => $definition) {
            $acquiredOn = now()->subYears($definition['years'])->startOfYear();
            $annual = $definition['life'] > 0 ? round(($definition['cost'] - $definition['residual']) / $definition['life'], 2) : 0.0;
            $accumulated = min($annual * $definition['years'], $definition['cost'] - $definition['residual']);

            $asset = FixedAsset::query()->updateOrCreate(
                ['asset_code' => 'FA-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                [
                    'organization_id' => $organizationId,
                    'branch_id' => $this->branches['HQ-001'] ?? null,
                    'name' => $definition['name'],
                    'category' => $definition['category'],
                    'description' => $definition['name'].' — acquired under the society capital expenditure plan.',
                    'location' => $definition['location'],
                    'custodian_id' => $accountant?->id,
                    'acquisition_date' => $acquiredOn->toDateString(),
                    'acquisition_cost' => $definition['cost'],
                    'residual_value' => $definition['residual'],
                    'useful_life_years' => $definition['life'],
                    'accumulated_depreciation' => $accumulated,
                    'net_book_value' => round($definition['cost'] - $accumulated, 2),
                    'depreciation_method' => 'straight_line',
                    'status' => 'in_use',
                ],
            );

            for ($year = $definition['years']; $year >= 1; $year--) {
                AssetDepreciation::query()->create([
                    'fixed_asset_id' => $asset->id,
                    'period' => 'FY '.(now()->year - $year),
                    'amount' => $annual,
                    'accumulated' => round($annual * ($definition['years'] - $year + 1), 2),
                    'posted_on' => now()->subYears($year)->endOfYear()->toDateString(),
                ]);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* Governance                                                          */
    /* ------------------------------------------------------------------ */

    protected function seedGovernance(?int $organizationId): void
    {
        if (Committee::query()->exists()) {
            return;
        }

        $committees = [
            ['name' => 'Board of Directors', 'type' => 'board', 'chairperson' => 'Samuel Kigoda', 'frequency' => 'Quarterly'],
            ['name' => 'Credit Committee', 'type' => 'credit', 'chairperson' => 'Elias Mwansasu', 'frequency' => 'Monthly'],
            ['name' => 'Supervisory Committee', 'type' => 'supervisory', 'chairperson' => 'Zainabu Mwakyusa', 'frequency' => 'Quarterly'],
            ['name' => 'Audit Committee', 'type' => 'audit', 'chairperson' => 'Peter Massawe', 'frequency' => 'Quarterly'],
        ];

        $committeeIds = [];

        foreach ($committees as $index => $definition) {
            $committee = Committee::query()->updateOrCreate(
                ['name' => $definition['name']],
                $definition + ['organization_id' => $organizationId, 'status' => 'active'],
            );

            $committeeIds[$index + 1] = $committee->id;
        }

        $memberships = [
            1 => [['Samuel Kigoda', 'Chairperson'], ['Neema Mwakalinga', 'Secretary'], ['Fatuma Salum', 'Member'], ['Athumani Juma', 'Member'], ['Salome Chacha', 'Member']],
            2 => [['Elias Mwansasu', 'Chairperson'], ['Grace Kimaro', 'Member'], ['Baraka Mwangosi', 'Secretary'], ['Hassan Mnyika', 'Member']],
            3 => [['Zainabu Mwakyusa', 'Chairperson'], ['Rehema Mushi', 'Secretary'], ['Joseph Mabula', 'Member']],
            4 => [['Peter Massawe', 'Chairperson'], ['Dorothy Shayo', 'Member'], ['Zainabu Hamisi', 'Secretary']],
        ];

        foreach ($memberships as $committee => $people) {
            foreach ($people as $person) {
                CommitteeMember::query()->updateOrCreate(
                    ['committee_id' => $committeeIds[$committee], 'member_name' => $person[0]],
                    [
                        'role' => $person[1],
                        'appointed_on' => now()->subYears(2)->toDateString(),
                        'status' => 'active',
                    ],
                );
            }
        }

        $meetings = [
            ['no' => 'BM-0001', 'committee' => 1, 'title' => 'Annual general meeting', 'type' => 'agm', 'offset' => -320, 'venue' => 'Nyamagana Community Hall', 'status' => 'completed', 'attendance' => 412],
            ['no' => 'BM-0002', 'committee' => 1, 'title' => 'Board meeting — first quarter', 'type' => 'board', 'offset' => -240, 'venue' => 'Head office boardroom', 'status' => 'completed', 'attendance' => 9],
            ['no' => 'BM-0003', 'committee' => 2, 'title' => 'Credit committee sitting', 'type' => 'credit_committee', 'offset' => -60, 'venue' => 'Head office boardroom', 'status' => 'completed', 'attendance' => 7],
            ['no' => 'BM-0004', 'committee' => 4, 'title' => 'Audit committee review of interim audit', 'type' => 'audit_committee', 'offset' => -30, 'venue' => 'Head office boardroom', 'status' => 'completed', 'attendance' => 6],
            ['no' => 'BM-0005', 'committee' => 1, 'title' => 'Board meeting — second quarter', 'type' => 'board', 'offset' => -12, 'venue' => 'Head office boardroom', 'status' => 'completed', 'attendance' => 10],
            ['no' => 'BM-0006', 'committee' => 2, 'title' => 'Credit committee sitting', 'type' => 'credit_committee', 'offset' => 14, 'venue' => 'Head office boardroom', 'status' => 'scheduled', 'attendance' => 0],
        ];

        $meetingIds = [];

        foreach ($meetings as $index => $definition) {
            $meeting = Meeting::query()->updateOrCreate(
                ['meeting_no' => $definition['no']],
                [
                    'organization_id' => $organizationId,
                    'committee_id' => $committeeIds[$definition['committee']],
                    'title' => $definition['title'],
                    'type' => $definition['type'],
                    'scheduled_on' => now()->addDays($definition['offset'])->toDateString(),
                    'venue' => $definition['venue'],
                    'agenda' => "1. Confirmation of previous minutes\n2. Review of financial performance\n3. Loan portfolio and arrears report\n4. Any other business",
                    'minutes' => $definition['status'] === 'completed' ? 'Minutes confirmed and signed by the chairperson. Resolutions recorded and action owners assigned.' : null,
                    'attendance_count' => $definition['attendance'],
                    'status' => $definition['status'],
                ],
            );

            $meetingIds[$index + 1] = $meeting->id;
        }

        $resolutions = [
            ['meeting' => 1, 'title' => 'Approval of audited financial statements', 'status' => 'passed', 'owner' => 'General Manager'],
            ['meeting' => 1, 'title' => 'Declaration of dividend at 12% of share capital', 'status' => 'passed', 'owner' => 'Accountant'],
            ['meeting' => 2, 'title' => 'Approval of the annual operating budget', 'status' => 'passed', 'owner' => 'Accountant'],
            ['meeting' => 2, 'title' => 'Opening of a new branch in Dodoma', 'status' => 'implemented', 'owner' => 'General Manager'],
            ['meeting' => 3, 'title' => 'Revision of the maximum loan multiple to three times savings', 'status' => 'passed', 'owner' => 'Credit Manager'],
            ['meeting' => 4, 'title' => 'Adoption of the audit committee charter', 'status' => 'passed', 'owner' => 'Internal Auditor'],
            ['meeting' => 4, 'title' => 'Implementation of quarterly branch surprise cash counts', 'status' => 'implemented', 'owner' => 'Internal Auditor'],
            ['meeting' => 5, 'title' => 'Write-off of three irrecoverable loans', 'status' => 'proposed', 'owner' => 'Credit Manager'],
        ];

        foreach ($resolutions as $index => $definition) {
            Resolution::query()->updateOrCreate(
                ['meeting_id' => $meetingIds[$definition['meeting']], 'resolution_no' => 'RES-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                [
                    'title' => $definition['title'],
                    'description' => 'Resolved by the committee and recorded in the official minute book.',
                    'status' => $definition['status'],
                    'decided_on' => now()->subDays(300 - ($index * 20))->toDateString(),
                    'owner' => $definition['owner'],
                ],
            );
        }

        $actions = [
            ['meeting' => 2, 'title' => 'Complete the roofing of the Bukoba branch office', 'owner' => 'Procurement Officer', 'due' => -20, 'status' => 'completed'],
            ['meeting' => 2, 'title' => 'Recruit two additional loan officers', 'owner' => 'Human Resource Officer', 'due' => -5, 'status' => 'in progress'],
            ['meeting' => 3, 'title' => 'Recover arrears exceeding 90 days from the top twenty borrowers', 'owner' => 'Credit Manager', 'due' => 10, 'status' => 'in progress'],
            ['meeting' => 3, 'title' => 'Review the loan appraisal tool for agricultural loans', 'owner' => 'Loan Officer', 'due' => 25, 'status' => 'open'],
            ['meeting' => 4, 'title' => 'Implement recommendations of the interim audit report', 'owner' => 'Internal Auditor', 'due' => 15, 'status' => 'in progress'],
            ['meeting' => 4, 'title' => 'Update the fixed asset register for disposed motorcycles', 'owner' => 'Accountant', 'due' => 30, 'status' => 'open'],
            ['meeting' => 5, 'title' => 'Install a standby generator at the Musoma branch', 'owner' => 'Procurement Officer', 'due' => 45, 'status' => 'open'],
            ['meeting' => 5, 'title' => 'Migrate member records to the digital core banking system', 'owner' => 'ICT Manager', 'due' => 60, 'status' => 'open'],
            ['meeting' => 5, 'title' => 'Conduct member education forums in all branches', 'owner' => 'Membership Officer', 'due' => 35, 'status' => 'in progress'],
            ['meeting' => 1, 'title' => 'Publish the audited accounts in the society newsletter', 'owner' => 'General Manager', 'due' => -30, 'status' => 'completed'],
        ];

        foreach ($actions as $index => $definition) {
            ActionItem::query()->updateOrCreate(
                ['title' => $definition['title']],
                [
                    'meeting_id' => $meetingIds[$definition['meeting']],
                    'owner' => $definition['owner'],
                    'due_on' => now()->addDays($definition['due'])->toDateString(),
                    'status' => $definition['status'],
                    'notes' => 'Progress reviewed at each subsequent committee sitting.',
                ],
            );
        }
    }

    /* ------------------------------------------------------------------ */
    /* Customer service                                                    */
    /* ------------------------------------------------------------------ */

    protected function seedCustomerService(): void
    {
        if (Ticket::query()->exists()) {
            return;
        }

        $agent = $this->staff['customerservice'] ?? null;
        $members = Member::query()->where('status', 'active')->orderBy('id')->limit(24)->get();

        $tickets = [
            ['category' => 'Account statement', 'subject' => 'Request for a six month account statement', 'priority' => 'normal', 'status' => 'resolved'],
            ['category' => 'Loan balance', 'subject' => 'Dispute on the loan balance after early settlement', 'priority' => 'high', 'status' => 'in progress'],
            ['category' => 'Mobile money', 'subject' => 'Deposit not reflected after an M-Pesa transfer', 'priority' => 'high', 'status' => 'open'],
            ['category' => 'Membership', 'subject' => 'Change of next of kin details', 'priority' => 'low', 'status' => 'resolved'],
            ['category' => 'Shares', 'subject' => 'Clarification on the number of shares held', 'priority' => 'normal', 'status' => 'closed'],
            ['category' => 'Savings', 'subject' => 'Request for a standing order from salary', 'priority' => 'normal', 'status' => 'in progress'],
            ['category' => 'Loan application', 'subject' => 'Delay in the processing of a development loan', 'priority' => 'high', 'status' => 'open'],
            ['category' => 'Guarantorship', 'subject' => 'Request for release from a guarantor obligation', 'priority' => 'normal', 'status' => 'open'],
            ['category' => 'Passbook', 'subject' => 'Replacement of a lost member passbook', 'priority' => 'normal', 'status' => 'resolved'],
            ['category' => 'Dividend', 'subject' => 'Enquiry on the declared dividend for the last financial year', 'priority' => 'low', 'status' => 'closed'],
            ['category' => 'Account statement', 'subject' => 'Statement sent to an incorrect postal address', 'priority' => 'normal', 'status' => 'in progress'],
            ['category' => 'Fixed deposit', 'subject' => 'Early withdrawal of a fixed deposit', 'priority' => 'high', 'status' => 'open'],
        ];

        foreach ($tickets as $index => $definition) {
            $member = $members[$index % $members->count()];
            $resolved = in_array($definition['status'], ['resolved', 'closed'], true);

            Ticket::query()->updateOrCreate(
                ['ticket_no' => 'TKT-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                [
                    'member_id' => $member->id,
                    'category' => $definition['category'],
                    'subject' => $definition['subject'],
                    'description' => $definition['subject'].' — raised by '.$member->full_name.' ('.$member->member_no.') through the member service desk.',
                    'assigned_to' => $agent?->id,
                    'priority' => $definition['priority'],
                    'status' => $definition['status'],
                    'resolution' => $resolved ? 'Resolved at the service desk and confirmed with the member.' : null,
                    'closed_at' => $resolved ? now()->subDays(20 - ($index % 15)) : null,
                ],
            );
        }
    }

    /* ------------------------------------------------------------------ */
    /* Assurance: risk, compliance, audit and fraud                        */
    /* ------------------------------------------------------------------ */

    protected function seedAssurance(?int $organizationId): void
    {
        if (Risk::query()->exists()) {
            return;
        }

        $risks = [
            ['title' => 'Concentration of the loan book in a single sector', 'category' => 'Credit risk', 'likelihood' => 4, 'impact' => 5, 'owner' => 'Credit Manager', 'status' => 'mitigating'],
            ['title' => 'Deterioration of the portfolio at risk above the regulatory threshold', 'category' => 'Credit risk', 'likelihood' => 3, 'impact' => 5, 'owner' => 'Credit Manager', 'status' => 'open'],
            ['title' => 'Inadequate liquidity to meet member withdrawal demands', 'category' => 'Liquidity risk', 'likelihood' => 2, 'impact' => 5, 'owner' => 'Accountant', 'status' => 'monitored'],
            ['title' => 'Weak internal controls over teller cash', 'category' => 'Operational risk', 'likelihood' => 3, 'impact' => 4, 'owner' => 'Internal Auditor', 'status' => 'mitigating'],
            ['title' => 'Fraud through collusion between staff and members', 'category' => 'Fraud risk', 'likelihood' => 2, 'impact' => 5, 'owner' => 'Risk and Compliance Officer', 'status' => 'open'],
            ['title' => 'Non-compliance with the co-operative societies regulations', 'category' => 'Compliance risk', 'likelihood' => 2, 'impact' => 4, 'owner' => 'Risk and Compliance Officer', 'status' => 'monitored'],
            ['title' => 'Loss of member data through a cyber security incident', 'category' => 'ICT risk', 'likelihood' => 3, 'impact' => 5, 'owner' => 'ICT Manager', 'status' => 'mitigating'],
            ['title' => 'Dependence on a single core banking vendor', 'category' => 'Strategic risk', 'likelihood' => 3, 'impact' => 3, 'owner' => 'General Manager', 'status' => 'monitored'],
            ['title' => 'Interest rate mismatch between member deposits and loans', 'category' => 'Financial risk', 'likelihood' => 2, 'impact' => 3, 'owner' => 'Accountant', 'status' => 'open'],
            ['title' => 'Understaffing of loan officers in the newly opened branches', 'category' => 'Human resource risk', 'likelihood' => 4, 'impact' => 2, 'owner' => 'Human Resource Officer', 'status' => 'mitigating'],
        ];

        foreach ($risks as $index => $definition) {
            $score = $definition['likelihood'] * $definition['impact'];

            Risk::query()->updateOrCreate(
                ['ref_no' => 'RSK-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                [
                    'organization_id' => $organizationId,
                    'title' => $definition['title'],
                    'category' => $definition['category'],
                    'description' => $definition['title'].' identified during the annual risk assessment workshop.',
                    'likelihood' => $definition['likelihood'],
                    'impact' => $definition['impact'],
                    'score' => $score,
                    'rating' => match (true) {
                        $score >= 20 => 'Critical',
                        $score >= 12 => 'High',
                        $score >= 6 => 'Medium',
                        default => 'Low',
                    },
                    'owner' => $definition['owner'],
                    'mitigation_plan' => 'Documented in the risk register with quarterly progress review by the audit committee.',
                    'status' => $definition['status'],
                    'review_date' => now()->addMonths(3)->toDateString(),
                ],
            );
        }

        if (ComplianceFinding::query()->exists()) {
            return;
        }

        $findings = [
            ['title' => 'Late submission of the annual regulatory return', 'area' => 'Regulatory reporting', 'severity' => 'high', 'body' => 'Ministry of Co-operatives', 'status' => 'open'],
            ['title' => 'Missing KYC documentation for twelve members', 'area' => 'Know your customer', 'severity' => 'high', 'body' => 'Bank of Tanzania', 'status' => 'mitigating'],
            ['title' => 'Incomplete statutory deductions remitted to NSSF', 'area' => 'Statutory deductions', 'severity' => 'medium', 'body' => 'NSSF', 'status' => 'open'],
            ['title' => 'Dividend payment without a general meeting resolution', 'area' => 'Corporate governance', 'severity' => 'medium', 'body' => 'Registrar of Co-operatives', 'status' => 'resolved'],
            ['title' => 'Loans granted above the approved single borrower limit', 'area' => 'Prudential limits', 'severity' => 'critical', 'body' => 'Bank of Tanzania', 'status' => 'open'],
            ['title' => 'Non-renewal of the fidelity insurance cover', 'area' => 'Insurance', 'severity' => 'medium', 'body' => 'Insurance regulator', 'status' => 'resolved'],
            ['title' => 'Inadequate AML screening of high value cash deposits', 'area' => 'Anti-money laundering', 'severity' => 'high', 'body' => 'Financial Intelligence Unit', 'status' => 'mitigating'],
        ];

        foreach ($findings as $index => $definition) {
            $resolved = $definition['status'] === 'resolved';

            ComplianceFinding::query()->updateOrCreate(
                ['ref_no' => 'CMP-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                [
                    'organization_id' => $organizationId,
                    'title' => $definition['title'],
                    'area' => $definition['area'],
                    'description' => $definition['title'].' raised following a regulatory compliance review.',
                    'severity' => $definition['severity'],
                    'regulatory_body' => $definition['body'],
                    'owner' => 'Risk and Compliance Officer',
                    'corrective_action' => 'Corrective action plan submitted and tracked through to closure.',
                    'due_on' => now()->addDays(30 + ($index * 10))->toDateString(),
                    'status' => $definition['status'],
                    'resolved_at' => $resolved ? now()->subDays(15) : null,
                ],
            );
        }

        if (AuditFinding::query()->exists()) {
            return;
        }

        $audits = [
            ['title' => 'Unreconciled mobile money collections account', 'area' => 'Cash and bank', 'rating' => 'high', 'status' => 'open'],
            ['title' => 'Loan files missing guarantor consent forms', 'area' => 'Credit administration', 'rating' => 'high', 'status' => 'mitigating'],
            ['title' => 'Expenditure incurred without an approved budget line', 'area' => 'Expenditure', 'rating' => 'medium', 'status' => 'open'],
            ['title' => 'Incomplete fixed asset tagging', 'area' => 'Fixed assets', 'rating' => 'low', 'status' => 'closed'],
            ['title' => 'Payroll changes not independently reviewed', 'area' => 'Payroll', 'rating' => 'medium', 'status' => 'open'],
            ['title' => 'Savings interest computation not validated quarterly', 'area' => 'Savings operations', 'rating' => 'medium', 'status' => 'mitigating'],
            ['title' => 'Segregation of duties over the loan disbursement process', 'area' => 'Credit operations', 'rating' => 'high', 'status' => 'open'],
            ['title' => 'Branch returns submitted after the statutory deadline', 'area' => 'Reporting', 'rating' => 'low', 'status' => 'closed'],
        ];

        foreach ($audits as $index => $definition) {
            $closed = $definition['status'] === 'closed';

            AuditFinding::query()->updateOrCreate(
                ['ref_no' => 'AUD-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                [
                    'organization_id' => $organizationId,
                    'title' => $definition['title'],
                    'area' => $definition['area'],
                    'description' => $definition['title'].' noted during the internal audit assignment.',
                    'risk_rating' => $definition['rating'],
                    'owner' => 'Internal Auditor',
                    'due_on' => now()->addDays(20 + ($index * 12))->toDateString(),
                    'recommendation' => 'Management to implement the recommended control and report progress to the audit committee.',
                    'status' => $definition['status'],
                    'closed_at' => $closed ? now()->subDays(10) : null,
                ],
            );
        }

        if (SuspiciousActivity::query()->exists()) {
            return;
        }

        $alerts = [
            ['type' => 'Structuring', 'amount' => 9600000, 'severity' => 'high', 'status' => 'investigating', 'description' => 'Repeated cash deposits just below the reporting threshold over three consecutive days.'],
            ['type' => 'Unusual deposit pattern', 'amount' => 14500000, 'severity' => 'critical', 'status' => 'open', 'description' => 'Large cash deposit inconsistent with the member declared income.'],
            ['type' => 'Rapid deposit and withdrawal', 'amount' => 7500000, 'severity' => 'medium', 'status' => 'cleared', 'description' => 'Immediate withdrawal following a deposit by a third party on behalf of the member.'],
            ['type' => 'Third party transactions', 'amount' => 4200000, 'severity' => 'medium', 'status' => 'investigating', 'description' => 'Multiple deposits made by non-members into a single member account.'],
            ['type' => 'Dormant account reactivation', 'amount' => 11200000, 'severity' => 'high', 'status' => 'open', 'description' => 'Reactivation of a dormant account followed by an immediate large withdrawal.'],
            ['type' => 'Loan proceeds diversion', 'amount' => 18500000, 'severity' => 'critical', 'status' => 'investigating', 'description' => 'Loan proceeds transferred to an unrelated business account within one hour of disbursement.'],
        ];

        $members = Member::query()->where('status', 'active')->orderBy('id')->limit(12)->get();

        foreach ($alerts as $index => $definition) {
            SuspiciousActivity::query()->updateOrCreate(
                ['ref_no' => 'AML-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT)],
                [
                    'member_id' => $members[$index % $members->count()]->id,
                    'type' => $definition['type'],
                    'description' => $definition['description'],
                    'amount' => $definition['amount'],
                    'channel' => $index % 2 === 0 ? 'cashier' : 'mobile_money',
                    'severity' => $definition['severity'],
                    'status' => $definition['status'],
                    'reported_to' => 'Financial Intelligence Unit',
                    'raised_at' => now()->subDays(45 - ($index * 6)),
                ],
            );
        }
    }

    /* ------------------------------------------------------------------ */
    /* Platform: documents, approvals, AI insights and portal activity     */
    /* ------------------------------------------------------------------ */

    protected function seedPlatform(?int $organizationId): void
    {
        $this->seedDocuments($organizationId);
        $this->seedApprovals();
        $this->seedInsights($organizationId);
        $this->seedPortalActivity();
    }

    protected function seedDocuments(?int $organizationId): void
    {
        if (Document::query()->exists()) {
            return;
        }

        $uploader = $this->staff['superadmin'] ?? null;
        $verifier = $this->staff['compliance'] ?? null;

        $documents = [
            ['category' => 'Policy', 'title' => 'Credit policy manual', 'status' => 'verified', 'expiry' => null],
            ['category' => 'Policy', 'title' => 'Savings and deposits policy', 'status' => 'verified', 'expiry' => null],
            ['category' => 'Policy', 'title' => 'Anti-money laundering policy', 'status' => 'verified', 'expiry' => null],
            ['category' => 'Financial statement', 'title' => 'Audited financial statements for the last financial year', 'status' => 'verified', 'expiry' => null],
            ['category' => 'Regulatory return', 'title' => 'Quarterly return to the Ministry of Co-operatives', 'status' => 'pending', 'expiry' => null],
            ['category' => 'Regulatory return', 'title' => 'Annual return to the Registrar of Co-operative Societies', 'status' => 'pending', 'expiry' => null],
            ['category' => 'Board minute', 'title' => 'Board of directors minutes — second quarter', 'status' => 'verified', 'expiry' => null],
            ['category' => 'Audit report', 'title' => 'Internal audit report on cash management', 'status' => 'verified', 'expiry' => null],
            ['category' => 'Insurance', 'title' => 'Fidelity insurance cover certificate', 'status' => 'verified', 'expiry' => 4],
            ['category' => 'Insurance', 'title' => 'Group personal accident insurance cover', 'status' => 'pending', 'expiry' => 9],
            ['category' => 'Contract', 'title' => 'Core banking system support contract', 'status' => 'verified', 'expiry' => 14],
            ['category' => 'Licence', 'title' => 'Society operating licence', 'status' => 'verified', 'expiry' => 7],
        ];

        foreach ($documents as $index => $definition) {
            Document::query()->updateOrCreate(
                ['title' => $definition['title']],
                [
                    'organization_id' => $organizationId,
                    'branch_id' => $this->branches['HQ-001'] ?? null,
                    'category' => $definition['category'],
                    'owner_type' => Organization::class,
                    'owner_id' => $organizationId,
                    'file_path' => 'documents/'.str()->slug($definition['title']).'.pdf',
                    'original_name' => str()->slug($definition['title']).'.pdf',
                    'mime' => 'application/pdf',
                    'size' => random_int(180000, 4200000),
                    'version' => 1 + ($index % 3),
                    'expiry_on' => $definition['expiry'] ? now()->addMonths($definition['expiry'])->toDateString() : null,
                    'status' => $definition['status'],
                    'uploaded_by' => $uploader?->id,
                    'verified_by' => $definition['status'] === 'verified' ? $verifier?->id : null,
                    'verified_at' => $definition['status'] === 'verified' ? now()->subDays(30 - $index) : null,
                ],
            );
        }
    }

    protected function seedApprovals(): void
    {
        if (ApprovalRequest::query()->exists()) {
            return;
        }

        $generalManager = $this->staff['generalmanager'] ?? null;

        $approvals = [
            ['workflow' => 'Loan approval', 'step' => 'Credit committee review', 'amount' => 8500000, 'status' => 'pending'],
            ['workflow' => 'Loan approval', 'step' => 'General manager authorisation', 'amount' => 45000000, 'status' => 'pending'],
            ['workflow' => 'Expense payment', 'step' => 'Accountant verification', 'amount' => 6000000, 'status' => 'pending'],
            ['workflow' => 'Expense payment', 'step' => 'General manager authorisation', 'amount' => 4800000, 'status' => 'approved'],
            ['workflow' => 'Procurement', 'step' => 'Procurement committee approval', 'amount' => 18500000, 'status' => 'pending'],
            ['workflow' => 'Procurement', 'step' => 'Tender award approval', 'amount' => 12100000, 'status' => 'approved'],
            ['workflow' => 'Budget revision', 'step' => 'Board approval', 'amount' => 85000000, 'status' => 'pending'],
            ['workflow' => 'Member write-off', 'step' => 'Board approval', 'amount' => 3200000, 'status' => 'pending'],
            ['workflow' => 'Dividend payment', 'step' => 'Annual general meeting approval', 'amount' => 68000000, 'status' => 'approved'],
            ['workflow' => 'Capital expenditure', 'step' => 'Board approval', 'amount' => 95000000, 'status' => 'rejected'],
        ];

        foreach ($approvals as $index => $definition) {
            ApprovalRequest::query()->create([
                'workflow' => $definition['workflow'],
                'transaction_ref' => 'APV-'.str_pad((string) ($index + 1), 5, '0', STR_PAD_LEFT),
                'subject_type' => null,
                'subject_id' => null,
                'amount' => $definition['amount'],
                'current_step' => $definition['step'],
                'approver_id' => $generalManager?->id,
                'status' => $definition['status'],
                'notes' => 'Submitted through the workflow engine for the required level of authorisation.',
                'decided_at' => $definition['status'] === 'pending' ? null : now()->subDays(12 - $index),
            ]);
        }
    }

    protected function seedInsights(?int $organizationId): void
    {
        if (AiInsight::query()->exists()) {
            return;
        }

        $reviewer = $this->staff['generalmanager'] ?? null;

        $insights = [
            ['title' => 'Portfolio at risk is trending upward', 'module' => 'Credit', 'summary' => 'Arrears in the 61 to 90 day bucket grew by 18% over the last quarter, driven by agricultural loans in the Musoma branch.', 'confidence' => 87, 'status' => 'pending_review'],
            ['title' => 'Savings mobilisation below target in two branches', 'module' => 'Savings', 'summary' => 'Bukoba and Shinyanga branches are 22% below the savings mobilisation target for the year to date.', 'confidence' => 74, 'status' => 'pending_review'],
            ['title' => 'Unusual teller cash variance pattern detected', 'module' => 'Cashier', 'summary' => 'Three teller sessions closed short within the same week at the Kirumba branch. Recommend a surprise cash count.', 'confidence' => 91, 'status' => 'approved'],
            ['title' => 'Members with dormant savings accounts', 'module' => 'Membership', 'summary' => 'One hundred and forty two members have not transacted for more than 180 days and may require reactivation campaigns.', 'confidence' => 82, 'status' => 'pending_review'],
            ['title' => 'Expenditure above budget on travel and transport', 'module' => 'Finance', 'summary' => 'Travel and transport expenditure has consumed 71% of the annual allocation within the first half of the year.', 'confidence' => 68, 'status' => 'reviewed'],
            ['title' => 'Loan repayment capacity score for repeat borrowers', 'module' => 'Credit', 'summary' => 'Repeat borrowers with a three year relationship have a 94% on-time repayment rate compared with 78% for first time borrowers.', 'confidence' => 89, 'status' => 'approved'],
        ];

        foreach ($insights as $index => $definition) {
            AiInsight::query()->updateOrCreate(
                ['title' => $definition['title']],
                [
                    'organization_id' => $organizationId,
                    'module' => $definition['module'],
                    'summary' => $definition['summary'],
                    'confidence' => $definition['confidence'],
                    'status' => $definition['status'],
                    'reviewed_by' => $definition['status'] === 'pending_review' ? null : $reviewer?->id,
                    'generated_at' => now()->subDays(35 - ($index * 5)),
                    'reviewed_at' => $definition['status'] === 'pending_review' ? null : now()->subDays(30 - ($index * 5)),
                ],
            );
        }
    }

    protected function seedPortalActivity(): void
    {
        if (PortalActivity::query()->exists()) {
            return;
        }

        $members = Member::query()->where('status', 'active')->orderBy('id')->limit(40)->get();

        $activities = [
            ['activity' => 'Member login', 'channel' => 'web_portal', 'detail' => 'Signed in to the member self service portal.'],
            ['activity' => 'Balance enquiry', 'channel' => 'mobile_app', 'detail' => 'Checked savings and share balances.'],
            ['activity' => 'Statement download', 'channel' => 'web_portal', 'detail' => 'Downloaded the account statement for the last six months.'],
            ['activity' => 'Loan repayment', 'channel' => 'mobile_app', 'detail' => 'Repaid a loan instalment through mobile money.'],
            ['activity' => 'Profile update', 'channel' => 'web_portal', 'detail' => 'Updated the contact telephone number.'],
            ['activity' => 'Loan application', 'channel' => 'web_portal', 'detail' => 'Submitted a development loan application online.'],
            ['activity' => 'Share purchase', 'channel' => 'ussd', 'detail' => 'Bought additional shares through the USSD menu.'],
            ['activity' => 'Password change', 'channel' => 'web_portal', 'detail' => 'Changed the portal password.'],
        ];

        for ($i = 0; $i < 32; $i++) {
            $definition = $activities[$i % count($activities)];
            $member = $members[$i % $members->count()];

            PortalActivity::query()->create([
                'member_id' => $member->id,
                'activity' => $definition['activity'],
                'channel' => $definition['channel'],
                'detail' => $definition['detail'],
                'status' => 'completed',
                'occurred_at' => now()->subDays(30 - ($i % 30))->setTime(7 + ($i % 12), ($i * 7) % 60),
            ]);
        }
    }
}
