<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\AuditFinding;
use App\Models\Branch;
use App\Models\Budget;
use App\Models\CashierShift;
use App\Models\CashTransaction;
use App\Models\ComplianceFinding;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\LeaveRequest;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\ProcurementRequest;
use App\Models\Risk;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\ShareAccount;
use App\Models\SuspiciousActivity;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;

/**
 * Single entry point for every role dashboard. Each role gets a purpose-built
 * payload of real metrics; the shared view renders whatever sections exist.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = auth()->user();
        $key = $user->dashboard();

        $data = match ($key) {
            'management' => $this->management(),
            'branch' => $this->branch(),
            'accounting' => $this->accounting(),
            'cashier' => $this->cashier(),
            'credit' => $this->credit(),
            'membership' => $this->membership(),
            'audit' => $this->audit(),
            'compliance' => $this->compliance(),
            'governance' => $this->governance(),
            'hr' => $this->hr(),
            'procurement' => $this->procurement(),
            default => $this->admin(),
        };

        return view('dashboard.index', [
            'pageTitle' => $user->dashboardLabel(),
            'pageSubtitle' => $user->name.' · '.($user->primaryRole()?->name ?? 'User'),
            'dash' => $data,
            'analytics' => (new AnalyticsService($user))->build($request->all()),
        ]);
    }

    /* ------------------------------------------------------------------ */

    protected function admin(): array
    {
        return [
            'kpis' => [
                ['label' => 'System users', 'value' => number_format(User::count()), 'highlight' => true],
                ['label' => 'Roles configured', 'value' => number_format(\App\Models\Role::count())],
                ['label' => 'Branches', 'value' => number_format(Branch::count())],
                ['label' => 'Audit events today', 'value' => number_format(ActivityLog::whereDate('created_at', today())->count())],
            ],
        ];
    }

    protected function management(): array
    {
        [$labels, $deposits] = $this->monthlySeries(SavingsTransaction::class, 'amount', ['type' => 'deposit'], 'value_date');
        [, $repayments] = $this->monthlySeries(LoanRepayment::class, 'amount', [], 'paid_on');

        $savings = (float) SavingsAccount::sum('balance');
        $loansOut = (float) Loan::whereIn('status', ['disbursed', 'active', 'overdue'])->sum('outstanding_balance');
        $shares = (float) ShareAccount::sum('balance');

        return [
            'kpis' => [
                ['label' => 'Total member savings', 'value' => money_short($savings), 'hint' => number_format(SavingsAccount::count()).' accounts', 'highlight' => true],
                ['label' => 'Loan portfolio outstanding', 'value' => money_short($loansOut), 'hint' => number_format(Loan::whereIn('status', ['disbursed', 'active', 'overdue'])->count()).' active loans'],
                ['label' => 'Share capital', 'value' => money_short($shares), 'hint' => number_format(Member::count()).' members'],
                ['label' => 'Portfolio at risk', 'value' => pct($this->parRatio()), 'hint' => 'loans in arrears'],
            ],
            'chart' => ['labels' => $labels, 'series' => [
                ['name' => 'Deposits', 'data' => $deposits],
                ['name' => 'Repayments', 'data' => $repayments],
            ]],
            'bars' => Branch::query()->withCount('members')->limit(5)->get()->map(function ($b) {
                $value = (float) SavingsAccount::where('branch_id', $b->id)->sum('balance');

                return ['label' => $b->name, 'value' => money_short($value), 'pct' => min(100, (int) ($value / max(1, (float) SavingsAccount::sum('balance')) * 100))];
            })->all(),
        ];
    }

    protected function branch(): array
    {
        $branchId = auth()->user()->branch_id;

        $members = Member::where('branch_id', $branchId)->count();
        $savings = (float) SavingsAccount::where('branch_id', $branchId)->sum('balance');
        $loans = (float) Loan::where('branch_id', $branchId)->whereIn('status', ['disbursed', 'active', 'overdue'])->sum('outstanding_balance');

        return [
            'kpis' => [
                ['label' => 'Branch members', 'value' => number_format($members), 'highlight' => true],
                ['label' => 'Branch savings', 'value' => money_short($savings)],
                ['label' => 'Loan book', 'value' => money_short($loans)],
                ['label' => 'Open teller sessions', 'value' => number_format(CashierShift::where('branch_id', $branchId)->where('status', 'open')->count())],
            ],
        ];
    }

    protected function accounting(): array
    {
        $trialDebit = (float) \App\Models\JournalLine::sum('debit');
        $trialCredit = (float) \App\Models\JournalLine::sum('credit');

        return [
            'kpis' => [
                ['label' => 'Total debits posted', 'value' => money_short($trialDebit), 'highlight' => true],
                ['label' => 'Total credits posted', 'value' => money_short($trialCredit)],
                ['label' => 'Journals today', 'value' => number_format(JournalEntry::whereDate('entry_date', today())->count())],
                ['label' => 'Draft / pending', 'value' => number_format(JournalEntry::whereIn('status', ['draft', 'pending'])->count())],
            ],
        ];
    }

    protected function cashier(): array
    {
        $shift = CashierShift::where('user_id', auth()->id())->where('status', 'open')->first();

        return [
            'kpis' => [
                ['label' => 'Session status', 'value' => $shift ? 'Open' : 'Closed', 'hint' => $shift?->shift_no, 'highlight' => true],
                ['label' => 'Opening cash', 'value' => money_short($shift?->opening_balance ?? 0)],
                ['label' => 'Cash in drawer', 'value' => money_short($shift?->expected_cash ?? 0)],
                ['label' => 'Transactions today', 'value' => number_format(CashTransaction::where('user_id', auth()->id())->whereDate('transacted_at', today())->count())],
            ],
        ];
    }

    protected function credit(): array
    {
        $submitted = Loan::whereIn('status', ['submitted', 'under_review', 'recommended'])->count();
        $disbursed = Loan::whereIn('status', ['disbursed', 'active'])->count();

        return [
            'kpis' => [
                ['label' => 'Applications pending', 'value' => number_format($submitted), 'highlight' => true],
                ['label' => 'Active loans', 'value' => number_format($disbursed)],
                ['label' => 'Portfolio outstanding', 'value' => money_short(Loan::whereIn('status', ['disbursed', 'active', 'overdue'])->sum('outstanding_balance'))],
                ['label' => 'Portfolio at risk', 'value' => pct($this->parRatio())],
            ],
            'bars' => collect(['current' => 'Current', 'par30' => '1-30 days', 'par60' => '31-60 days', 'par90' => '61-90 days', 'par90plus' => '90+ days'])
                ->map(function ($label, $bucket) {
                    $value = (float) Loan::where('par_bucket', $bucket)->sum('outstanding_balance');
                    $total = max(1, (float) Loan::sum('outstanding_balance'));

                    return ['label' => $label, 'value' => money_short($value), 'pct' => min(100, (int) ($value / $total * 100))];
                })->values()->all(),
        ];
    }

    protected function membership(): array
    {
        return [
            'kpis' => [
                ['label' => 'Total members', 'value' => number_format(Member::count()), 'highlight' => true],
                ['label' => 'Active', 'value' => number_format(Member::where('status', 'active')->count())],
                ['label' => 'Pending verification', 'value' => number_format(Member::whereIn('status', ['pending', 'submitted'])->count())],
                ['label' => 'New this month', 'value' => number_format(Member::where('created_at', '>=', now()->startOfMonth())->count())],
            ],
        ];
    }

    protected function audit(): array
    {
        return [
            'kpis' => [
                ['label' => 'Open findings', 'value' => number_format(AuditFinding::where('status', 'open')->count()), 'highlight' => true],
                ['label' => 'High risk', 'value' => number_format(AuditFinding::where('risk_rating', 'high')->count())],
                ['label' => 'Failed logins', 'value' => number_format(\App\Models\LoginHistory::where('status', 'failed')->count())],
                ['label' => 'Privileged actions', 'value' => number_format(ActivityLog::where('action', 'like', '%approve%')->count())],
            ],
        ];
    }

    protected function compliance(): array
    {
        return [
            'kpis' => [
                ['label' => 'Registered risks', 'value' => number_format(Risk::count()), 'highlight' => true],
                ['label' => 'High / critical risks', 'value' => number_format(Risk::high()->count())],
                ['label' => 'Open compliance findings', 'value' => number_format(ComplianceFinding::where('status', 'open')->count())],
                ['label' => 'AML alerts open', 'value' => number_format(SuspiciousActivity::where('status', 'open')->count())],
            ],
        ];
    }

    protected function governance(): array
    {
        return [
            'kpis' => [
                ['label' => 'Board & committee members', 'value' => number_format(\App\Models\CommitteeMember::where('status', 'active')->count()), 'highlight' => true],
                ['label' => 'Meetings this year', 'value' => number_format(Meeting::whereYear('scheduled_on', now()->year)->count())],
                ['label' => 'Open action items', 'value' => number_format(\App\Models\ActionItem::where('status', 'open')->count())],
                ['label' => 'Resolutions passed', 'value' => number_format(\App\Models\Resolution::where('status', 'passed')->count())],
            ],
        ];
    }

    protected function hr(): array
    {
        return [
            'kpis' => [
                ['label' => 'Employees', 'value' => number_format(Employee::count()), 'highlight' => true],
                ['label' => 'Monthly payroll cost', 'value' => money_short(Employee::sum('gross_salary'))],
                ['label' => 'Pending leave requests', 'value' => number_format(LeaveRequest::where('status', 'pending')->count())],
                ['label' => 'Present today', 'value' => number_format(Attendance::whereDate('date', today())->where('status', 'present')->count())],
            ],
        ];
    }

    protected function procurement(): array
    {
        return [
            'kpis' => [
                ['label' => 'Open requisitions', 'value' => number_format(ProcurementRequest::where('status', 'pending')->count()), 'highlight' => true],
                ['label' => 'Purchase orders', 'value' => number_format(\App\Models\PurchaseOrder::count())],
                ['label' => 'Stock value', 'value' => money_short(\App\Models\InventoryItem::sum(\Illuminate\Support\Facades\DB::raw('quantity * unit_cost')))],
                ['label' => 'Suppliers', 'value' => number_format(\App\Models\Supplier::count())],
            ],
        ];
    }

    /* ------------------------------------------------------------------ */

    /**
     * Sum a column grouped into the last six calendar months.
     *
     * @return array{0: list<string>, 1: list<float>}
     */
    protected function monthlySeries(string $model, string $column, array $wheres = [], ?string $dateColumn = null): array
    {
        $labels = [];
        $values = [];

        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $labels[] = $month->format('M');

            $query = $model::query();
            foreach ($wheres as $field => $value) {
                $query->where($field, $value);
            }

            if ($dateColumn) {
                $query->whereBetween($dateColumn, [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()]);
            }

            $values[] = (float) $query->sum($column);
        }

        return [$labels, $values];
    }

    /**
     * Share of the portfolio currently in arrears.
     */
    protected function parRatio(): float
    {
        $total = (float) Loan::whereIn('status', ['disbursed', 'active', 'overdue'])->sum('outstanding_balance');

        if ($total <= 0) {
            return 0.0;
        }

        $atRisk = (float) Loan::whereIn('status', ['disbursed', 'active', 'overdue'])->where('days_in_arrears', '>', 0)->sum('outstanding_balance');

        return round($atRisk / $total * 100, 1);
    }
}
