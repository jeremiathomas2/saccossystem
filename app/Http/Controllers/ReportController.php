<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\ShareAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public const REPORTS = [
        'trial-balance' => 'Trial balance',
        'balance-sheet' => 'Statement of financial position',
        'income-statement' => 'Statement of profit or loss',
        'loan-portfolio' => 'Loan portfolio analysis',
        'savings' => 'Savings and deposits analysis',
        'par' => 'Portfolio at risk',
        'members' => 'Membership analysis',
    ];

    public function index(Request $request)
    {
        $report = (string) $request->query('report', 'trial-balance');
        if (! array_key_exists($report, self::REPORTS)) {
            $report = 'trial-balance';
        }

        $data = $this->build($report);

        return view('reports.index', [
            'pageTitle' => 'Reports & business intelligence',
            'pageSubtitle' => 'Financial statements, portfolio analytics and regulatory insight',
            'reports' => self::REPORTS,
            'current' => $report,
            'data' => $data,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $report = (string) $request->query('report', 'trial-balance');
        if (! array_key_exists($report, self::REPORTS)) {
            $report = 'trial-balance';
        }

        $data = $this->build($report);
        $filename = $report.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_merge([self::REPORTS[request()->query('report', 'trial-balance')]], ['Generated '.now()->toDateTimeString()]));
            fputcsv($out, []);
            fputcsv($out, $data['columns']);
            foreach ($data['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Render a print-friendly, standalone version of a report.
     */
    public function print(Request $request)
    {
        $report = (string) $request->query('report', 'trial-balance');
        if (! array_key_exists($report, self::REPORTS)) {
            $report = 'trial-balance';
        }

        return view('reports.print', [
            'title' => self::REPORTS[$report],
            'data' => $this->build($report),
            'institution' => institution(),
            'generatedAt' => now(),
        ]);
    }

    /**
     * Compile a report definition into columns, rows and a summary.
     *
     * @return array{columns: list<string>, rows: list<list<mixed>>, summary: list<array{label:string,value:string}>}
     */
    protected function build(string $report): array
    {
        return match ($report) {
            'balance-sheet' => $this->balanceSheet(),
            'income-statement' => $this->incomeStatement(),
            'loan-portfolio' => $this->loanPortfolio(),
            'savings' => $this->savings(),
            'par' => $this->par(),
            'members' => $this->members(),
            default => $this->trialBalance(),
        };
    }

    protected function trialBalance(): array
    {
        $rows = DB::table('journal_lines')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.status', 'posted')
            ->selectRaw('accounts.code as code, accounts.name as name, accounts.type as type, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit')
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->orderBy('accounts.code')
            ->get();

        $debit = (float) $rows->sum('debit');
        $credit = (float) $rows->sum('credit');

        return [
            'columns' => ['Code', 'Account', 'Type', 'Debit', 'Credit'],
            'rows' => $rows->map(fn ($r) => [$r->code, $r->name, ucfirst($r->type), number_format((float) $r->debit, 2), number_format((float) $r->credit, 2)])->all(),
            'summary' => [
                ['label' => 'Total debits', 'value' => money($debit)],
                ['label' => 'Total credits', 'value' => money($credit)],
                ['label' => 'Difference', 'value' => money($debit - $credit)],
            ],
        ];
    }

    protected function balanceSheet(): array
    {
        $group = fn (string $type) => Account::where('type', $type)->where('is_group', false)->orderBy('code')->get();

        $assets = $group('asset');
        $liabilities = $group('liability');
        $equity = $group('equity');

        $rows = [];
        foreach ($assets as $a) {
            $rows[] = ['Assets', $a->code.' · '.$a->name, number_format((float) $a->balance, 2)];
        }
        foreach ($liabilities as $a) {
            $rows[] = ['Liabilities', $a->code.' · '.$a->name, number_format((float) $a->balance, 2)];
        }
        foreach ($equity as $a) {
            $rows[] = ['Equity', $a->code.' · '.$a->name, number_format((float) $a->balance, 2)];
        }

        $totalAssets = (float) $assets->sum('balance');
        $totalLiabilities = (float) $liabilities->sum('balance');
        $totalEquity = (float) $equity->sum('balance');

        return [
            'columns' => ['Section', 'Account', 'Balance'],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Total assets', 'value' => money($totalAssets)],
                ['label' => 'Total liabilities', 'value' => money($totalLiabilities)],
                ['label' => 'Total equity', 'value' => money($totalEquity)],
                ['label' => 'Liabilities + equity', 'value' => money($totalLiabilities + $totalEquity)],
            ],
        ];
    }

    protected function incomeStatement(): array
    {
        $income = Account::where('type', 'income')->where('is_group', false)->orderBy('code')->get();
        $expense = Account::where('type', 'expense')->where('is_group', false)->orderBy('code')->get();

        $rows = [];
        foreach ($income as $a) {
            $rows[] = ['Income', $a->code.' · '.$a->name, number_format((float) $a->balance, 2)];
        }
        foreach ($expense as $a) {
            $rows[] = ['Expenditure', $a->code.' · '.$a->name, number_format((float) $a->balance, 2)];
        }

        $totalIncome = (float) $income->sum('balance');
        $totalExpense = (float) $expense->sum('balance');

        return [
            'columns' => ['Section', 'Account', 'Amount'],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Total income', 'value' => money($totalIncome)],
                ['label' => 'Total expenditure', 'value' => money($totalExpense)],
                ['label' => 'Surplus / (deficit)', 'value' => money($totalIncome - $totalExpense)],
            ],
        ];
    }

    protected function loanPortfolio(): array
    {
        $rows = LoanProduct::query()
            ->withCount('loans')
            ->withSum('loans as principal_sum', 'principal')
            ->withSum('loans as outstanding_sum', 'outstanding_balance')
            ->get();

        return [
            'columns' => ['Product', 'Code', 'Rate', 'Loans', 'Disbursed', 'Outstanding'],
            'rows' => $rows->map(fn ($p) => [
                $p->name, $p->code, pct($p->interest_rate), number_format($p->loans_count),
                number_format((float) $p->principal_sum, 2), number_format((float) $p->outstanding_sum, 2),
            ])->all(),
            'summary' => [
                ['label' => 'Gross portfolio', 'value' => money_short(Loan::sum('principal'))],
                ['label' => 'Outstanding', 'value' => money_short(Loan::sum('outstanding_balance'))],
                ['label' => 'Active loans', 'value' => number_format(Loan::whereIn('status', ['disbursed', 'active', 'overdue'])->count())],
                ['label' => 'Written off', 'value' => money_short(Loan::where('status', 'written_off')->sum('outstanding_balance'))],
            ],
        ];
    }

    protected function savings(): array
    {
        $rows = SavingsProduct::query()
            ->withCount('accounts')
            ->withSum('accounts as balance_sum', 'balance')
            ->get();

        return [
            'columns' => ['Product', 'Type', 'Rate', 'Accounts', 'Balance'],
            'rows' => $rows->map(fn ($p) => [
                $p->name, ucfirst(str_replace('_', ' ', $p->type)), pct($p->interest_rate),
                number_format($p->accounts_count), number_format((float) $p->balance_sum, 2),
            ])->all(),
            'summary' => [
                ['label' => 'Total savings', 'value' => money_short(SavingsAccount::sum('balance'))],
                ['label' => 'Active accounts', 'value' => number_format(SavingsAccount::where('status', 'active')->count())],
                ['label' => 'Interest accrued', 'value' => money_short(SavingsAccount::sum('interest_accrued'))],
            ],
        ];
    }

    protected function par(): array
    {
        $buckets = ['current', 'par30', 'par60', 'par90', 'par90plus'];

        $rows = collect($buckets)->map(function (string $bucket) {
            $query = Loan::where('par_bucket', $bucket);

            return [
                strtoupper($bucket),
                number_format($query->count()),
                number_format((float) Loan::where('par_bucket', $bucket)->sum('outstanding_balance'), 2),
            ];
        })->all();

        $total = (float) Loan::sum('outstanding_balance');
        $atRisk = (float) Loan::where('days_in_arrears', '>', 0)->sum('outstanding_balance');

        return [
            'columns' => ['Bucket', 'Loans', 'Outstanding'],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Portfolio at risk', 'value' => money_short($atRisk)],
                ['label' => 'PAR ratio', 'value' => $total > 0 ? pct($atRisk / $total * 100) : '0.0%'],
                ['label' => 'Loans in arrears', 'value' => number_format(Loan::where('days_in_arrears', '>', 0)->count())],
            ],
        ];
    }

    protected function members(): array
    {
        $rows = Branch::query()
            ->withCount('members')
            ->withSum('members as savings_sum', 'monthly_income')
            ->get();

        return [
            'columns' => ['Branch', 'Members', 'Share capital', 'Savings', 'Loans'],
            'rows' => $rows->map(fn ($b) => [
                $b->name,
                number_format($b->members_count),
                number_format((float) ShareAccount::whereHas('member', fn ($m) => $m->where('branch_id', $b->id))->sum('balance'), 2),
                number_format((float) SavingsAccount::where('branch_id', $b->id)->sum('balance'), 2),
                number_format((float) Loan::where('branch_id', $b->id)->sum('outstanding_balance'), 2),
            ])->all(),
            'summary' => [
                ['label' => 'Total members', 'value' => number_format(Member::count())],
                ['label' => 'Active members', 'value' => number_format(Member::where('status', 'active')->count())],
                ['label' => 'Branches', 'value' => number_format(Branch::count())],
            ],
        ];
    }
}
