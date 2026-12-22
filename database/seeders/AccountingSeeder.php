<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Expense;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\Organization;
use App\Models\User;
use App\Services\AccountingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Chart of accounts, fiscal period, opening financial position, banking,
 * budgets and operating expenditure.
 */
class AccountingSeeder extends Seeder
{
    /**
     * @var array<string, int>
     */
    protected array $accounts = [];

    public function run(): void
    {
        Model::unguarded(function () {
            $organization = Organization::current();

            FiscalPeriod::query()->updateOrCreate(
                ['name' => 'FY '.now()->year],
                [
                    'start_date' => now()->startOfYear()->toDateString(),
                    'end_date' => now()->endOfYear()->toDateString(),
                    'status' => 'open',
                ],
            );

            $this->seedChartOfAccounts($organization?->id);
            $this->seedOpeningPosition();
            $this->seedBanking();
            $this->seedBudgets($organization?->id);
            $this->seedExpenses($organization?->id);
        });
    }

    protected function seedChartOfAccounts(?int $organizationId): void
    {
        $structure = [
            // code => [name, type, normal_balance, is_group, parent]
            '1900' => ['Current Assets', 'asset', 'debit', true, null],
            '1950' => ['Non-current Assets', 'asset', 'debit', true, null],
            '2950' => ['Current Liabilities', 'liability', 'credit', true, null],
            '2960' => ['Long-term Liabilities', 'liability', 'credit', true, null],
            '3900' => ['Members Funds and Reserves', 'equity', 'credit', true, null],
            '4900' => ['Operating Income', 'income', 'credit', true, null],
            '5900' => ['Operating Expenditure', 'expense', 'debit', true, null],

            '1000' => ['Cash on Hand', 'asset', 'debit', false, '1900'],
            '1050' => ['Bank — CRDB Bank', 'asset', 'debit', false, '1900'],
            '1055' => ['Bank — NMB Bank', 'asset', 'debit', false, '1900'],
            '1060' => ['Bank — NBC Bank', 'asset', 'debit', false, '1900'],
            '1070' => ['Mobile Money Float', 'asset', 'debit', false, '1900'],
            '1100' => ['Loans and Advances to Members', 'asset', 'debit', false, '1900'],
            '1110' => ['Interest Receivable on Loans', 'asset', 'debit', false, '1900'],
            '1120' => ['Loan Loss Provision', 'asset', 'credit', false, '1900'],
            '1200' => ['Land and Buildings', 'asset', 'debit', false, '1950'],
            '1210' => ['Motor Vehicles', 'asset', 'debit', false, '1950'],
            '1220' => ['Furniture, Fixtures and Equipment', 'asset', 'debit', false, '1950'],
            '1230' => ['Computers and IT Equipment', 'asset', 'debit', false, '1950'],
            '1240' => ['Accumulated Depreciation', 'asset', 'credit', false, '1950'],
            '1300' => ['Prepayments and Other Assets', 'asset', 'debit', false, '1950'],

            '2000' => ['Member Savings Deposits', 'liability', 'credit', false, '2950'],
            '2050' => ['Member Fixed Deposits', 'liability', 'credit', false, '2950'],
            '2060' => ['Member Compulsory Deposits', 'liability', 'credit', false, '2950'],
            '2200' => ['Dividends Payable', 'liability', 'credit', false, '2950'],
            '2300' => ['Accounts Payable and Accruals', 'liability', 'credit', false, '2950'],
            '2400' => ['PAYE Payable', 'liability', 'credit', false, '2950'],
            '2410' => ['NSSF Payable', 'liability', 'credit', false, '2950'],
            '2500' => ['Bank Borrowings', 'liability', 'credit', false, '2960'],

            '2100' => ['Member Share Capital', 'equity', 'credit', false, '3900'],
            '2110' => ['Statutory Reserve', 'equity', 'credit', false, '3900'],
            '2120' => ['Accumulated Fund', 'equity', 'credit', false, '3900'],
            '2130' => ['Dividend Distribution', 'equity', 'debit', false, '3900'],

            '4000' => ['Interest Income on Loans', 'income', 'credit', false, '4900'],
            '4010' => ['Interest Income on Bank Deposits', 'income', 'credit', false, '4900'],
            '4100' => ['Loan Processing and Insurance Fees', 'income', 'credit', false, '4900'],
            '4150' => ['Membership and Registration Fees', 'income', 'credit', false, '4900'],
            '4200' => ['Fines and Penalties', 'income', 'credit', false, '4900'],
            '4300' => ['Other Operating Income', 'income', 'credit', false, '4900'],

            '5000' => ['Salaries and Wages', 'expense', 'debit', false, '5900'],
            '5010' => ['Staff Allowances and Benefits', 'expense', 'debit', false, '5900'],
            '5020' => ['NSSF Employer Contribution', 'expense', 'debit', false, '5900'],
            '5100' => ['Office Rent', 'expense', 'debit', false, '5900'],
            '5110' => ['Utilities — Water and Electricity', 'expense', 'debit', false, '5900'],
            '5120' => ['Communication and Internet', 'expense', 'debit', false, '5900'],
            '5130' => ['Travel and Transport', 'expense', 'debit', false, '5900'],
            '5140' => ['Stationery and Printing', 'expense', 'debit', false, '5900'],
            '5150' => ['Repairs and Maintenance', 'expense', 'debit', false, '5900'],
            '5200' => ['Depreciation Expense', 'expense', 'debit', false, '5900'],
            '5300' => ['Loan Loss Provision Expense', 'expense', 'debit', false, '5900'],
            '5400' => ['Audit and Professional Fees', 'expense', 'debit', false, '5900'],
            '5500' => ['Bank Charges', 'expense', 'debit', false, '5900'],
            '5600' => ['Training and Capacity Building', 'expense', 'debit', false, '5900'],
            '5700' => ['Board and Committee Expenses', 'expense', 'debit', false, '5900'],
            '5800' => ['AGM and Member Education', 'expense', 'debit', false, '5900'],
        ];

        foreach ($structure as $code => [$name, $type, $normal, $isGroup, $parent]) {
            $account = Account::query()->updateOrCreate(
                ['code' => (string) $code],
                [
                    'organization_id' => $organizationId,
                    'name' => $name,
                    'type' => $type,
                    'normal_balance' => $normal,
                    'is_group' => $isGroup,
                    'parent_id' => $parent ? ($this->accounts[$parent] ?? null) : null,
                    'status' => 'active',
                    'description' => $isGroup ? 'Group account — totals only' : null,
                ],
            );

            $this->accounts[(string) $code] = $account->id;
        }
    }

    /**
     * Bring forward the society's opening financial position.
     */
    protected function seedOpeningPosition(): void
    {
        $reference = 'OPENING-'.now()->year;

        if ($this->alreadyPosted($reference)) {
            return;
        }

        // [gl code, debit, credit]
        $lines = [
            ['1000', 60000000, 0],
            ['1050', 70000000, 0],
            ['1055', 40000000, 0],
            ['1060', 10000000, 0],
            ['1070', 5000000, 0],
            ['1200', 250000000, 0],
            ['1210', 45000000, 0],
            ['1220', 12000000, 0],
            ['1230', 8500000, 0],
            ['1240', 0, 22000000],
            ['2500', 0, 50000000],
            ['2120', 0, 428500000],
        ];

        AccountingService::postEntry([
            'entry_date' => now()->startOfYear()->toDateString(),
            'narration' => 'Opening balances brought forward at start of financial year',
            'reference' => $reference,
        ], array_map(fn (array $line) => [
            'account_id' => $this->accounts[$line[0]] ?? null,
            'debit' => $line[1],
            'credit' => $line[2],
        ], $lines), null, 'posted', 'OB');
    }

    protected function seedBanking(): void
    {
        $organization = Organization::current();

        $bankAccounts = [
            ['bank_name' => 'CRDB Bank PLC', 'account_name' => 'Umoja SACCOS Operations', 'account_no' => '0150 2345 6789 00', 'gl' => '1050', 'balance' => 70000000, 'branch' => 'HQ-001'],
            ['bank_name' => 'NMB Bank PLC', 'account_name' => 'Umoja SACCOS Collections', 'account_no' => '2011 8899 4410 2', 'gl' => '1055', 'balance' => 40000000, 'branch' => 'HQ-001'],
            ['bank_name' => 'NBC Bank', 'account_name' => 'Umoja SACCOS Loans Account', 'account_no' => '0119 5522 1004 8', 'gl' => '1060', 'balance' => 10000000, 'branch' => 'MZA-002'],
            ['bank_name' => 'M-Pesa Collections', 'account_name' => 'Umoja SACCOS Mobile Wallet', 'account_no' => 'M-PESA-254700', 'gl' => '1070', 'balance' => 5000000, 'branch' => 'HQ-001'],
        ];

        foreach ($bankAccounts as $definition) {
            $bank = BankAccount::query()->updateOrCreate(
                ['account_no' => $definition['account_no']],
                [
                    'organization_id' => $organization?->id,
                    'gl_account_id' => $this->accounts[$definition['gl']] ?? null,
                    'branch_id' => \App\Models\Branch::query()->where('code', $definition['branch'])->value('id'),
                    'bank_name' => $definition['bank_name'],
                    'account_name' => $definition['account_name'],
                    'currency' => 'TZS',
                    'balance' => $definition['balance'],
                    'status' => 'active',
                ],
            );

            BankReconciliation::query()->updateOrCreate(
                ['bank_account_id' => $bank->id, 'statement_date' => now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
                [
                    'statement_balance' => $definition['balance'],
                    'book_balance' => $definition['balance'],
                    'difference' => 0,
                    'status' => $bank->bank_name === 'NBC Bank' ? 'pending' : 'reconciled',
                    'reconciled_by' => $bank->bank_name === 'NBC Bank' ? null : User::query()->where('username', 'accountant')->value('id'),
                    'reconciled_at' => $bank->bank_name === 'NBC Bank' ? null : now()->subWeeks(2),
                ],
            );
        }
    }

    protected function seedBudgets(?int $organizationId): void
    {
        $lines = [
            ['cost_centre' => 'Staff costs', 'account' => '5000', 'allocated' => 140000000, 'actual' => 78000000],
            ['cost_centre' => 'Office rent', 'account' => '5100', 'allocated' => 24000000, 'actual' => 12000000],
            ['cost_centre' => 'Utilities', 'account' => '5110', 'allocated' => 9600000, 'actual' => 4200000],
            ['cost_centre' => 'Communication', 'account' => '5120', 'allocated' => 7200000, 'actual' => 3100000],
            ['cost_centre' => 'Travel and transport', 'account' => '5130', 'allocated' => 18000000, 'actual' => 6400000],
            ['cost_centre' => 'Stationery and printing', 'account' => '5140', 'allocated' => 6000000, 'actual' => 2100000],
            ['cost_centre' => 'Repairs and maintenance', 'account' => '5150', 'allocated' => 9000000, 'actual' => 2800000],
            ['cost_centre' => 'Audit and professional fees', 'account' => '5400', 'allocated' => 15000000, 'actual' => 9000000],
            ['cost_centre' => 'Training', 'account' => '5600', 'allocated' => 12000000, 'actual' => 3500000],
            ['cost_centre' => 'Board and committee', 'account' => '5700', 'allocated' => 16000000, 'actual' => 7200000],
            ['cost_centre' => 'AGM and member education', 'account' => '5800', 'allocated' => 10000000, 'actual' => 2000000],
        ];

        $allocated = array_sum(array_column($lines, 'allocated'));

        $budget = Budget::query()->updateOrCreate(
            ['name' => 'Operating Budget FY '.now()->year, 'financial_year' => (string) now()->year],
            [
                'organization_id' => $organizationId,
                'total_amount' => $allocated,
                'status' => 'approved',
                'notes' => 'Approved by the board of directors at the annual planning meeting.',
            ],
        );

        foreach ($lines as $line) {
            BudgetLine::query()->updateOrCreate(
                ['budget_id' => $budget->id, 'cost_centre' => $line['cost_centre']],
                [
                    'account_id' => $this->accounts[$line['account']] ?? null,
                    'allocated_amount' => $line['allocated'],
                    'actual_amount' => $line['actual'],
                    'period' => 'FY'.now()->year,
                ],
            );
        }

        $revision = Budget::query()->updateOrCreate(
            ['name' => 'Capital Expenditure Plan FY '.now()->year, 'financial_year' => (string) now()->year],
            [
                'organization_id' => $organizationId,
                'total_amount' => 85000000,
                'status' => 'draft',
                'notes' => 'Proposed branch expansion and fleet renewal — pending board approval.',
            ],
        );

        foreach ([
            ['cost_centre' => 'Branch expansion', 'allocated' => 55000000, 'actual' => 0],
            ['cost_centre' => 'Motor vehicles', 'allocated' => 20000000, 'actual' => 0],
            ['cost_centre' => 'IT equipment', 'allocated' => 10000000, 'actual' => 0],
        ] as $line) {
            BudgetLine::query()->updateOrCreate(
                ['budget_id' => $revision->id, 'cost_centre' => $line['cost_centre']],
                ['allocated_amount' => $line['allocated'], 'actual_amount' => $line['actual'], 'period' => 'FY'.now()->year],
            );
        }
    }

    protected function seedExpenses(?int $organizationId): void
    {
        $accountant = User::query()->where('username', 'accountant')->first();
        $generalManager = User::query()->where('username', 'generalmanager')->first();
        $organization = Organization::current();

        $expenses = [
            ['category' => 'Staff costs', 'account' => '5000', 'payee' => 'Staff payroll — '.now()->subMonths(2)->format('F Y'), 'description' => 'Monthly staff salaries', 'amount' => 8200000, 'status' => 'paid', 'method' => 'bank_transfer', 'months_ago' => 2],
            ['category' => 'Staff costs', 'account' => '5000', 'payee' => 'Staff payroll — '.now()->subMonth()->format('F Y'), 'description' => 'Monthly staff salaries', 'amount' => 8200000, 'status' => 'paid', 'method' => 'bank_transfer', 'months_ago' => 1],
            ['category' => 'Office rent', 'account' => '5100', 'payee' => 'Nyamagana Municipal Council', 'description' => 'Quarterly office rent — head office', 'amount' => 4500000, 'status' => 'paid', 'method' => 'bank_transfer', 'months_ago' => 1],
            ['category' => 'Utilities', 'account' => '5110', 'payee' => 'TANESCO', 'description' => 'Electricity for head office and branches', 'amount' => 1450000, 'status' => 'paid', 'method' => 'bank_transfer', 'months_ago' => 1],
            ['category' => 'Communication', 'account' => '5120', 'payee' => 'Vodacom Tanzania', 'description' => 'Bulk SMS and data bundle renewal', 'amount' => 980000, 'status' => 'paid', 'method' => 'mobile_money', 'months_ago' => 1],
            ['category' => 'Travel and transport', 'account' => '5130', 'payee' => 'Various staff', 'description' => 'Field visits to member groups in Mara region', 'amount' => 2100000, 'status' => 'paid', 'method' => 'cash', 'months_ago' => 1],
            ['category' => 'Stationery and printing', 'account' => '5140', 'payee' => 'Mwanza Stationers Ltd', 'description' => 'Receipt books, loan forms and ledger books', 'amount' => 720000, 'status' => 'paid', 'method' => 'cash', 'months_ago' => 1],
            ['category' => 'Repairs and maintenance', 'account' => '5150', 'payee' => 'Kilimanjaro Motors', 'description' => 'Service and repairs of branch utility vehicle', 'amount' => 1850000, 'status' => 'approved', 'method' => 'bank_transfer', 'months_ago' => 0],
            ['category' => 'Audit and professional fees', 'account' => '5400', 'payee' => 'Ernst & Young Tanzania', 'description' => 'Interim audit fees for the financial year', 'amount' => 6000000, 'status' => 'approved', 'method' => 'bank_transfer', 'months_ago' => 0],
            ['category' => 'Training', 'account' => '5600', 'payee' => 'TCDC Dodoma', 'description' => 'Credit appraisal training for loan officers', 'amount' => 3500000, 'status' => 'pending', 'method' => 'bank_transfer', 'months_ago' => 0],
            ['category' => 'Board and committee', 'account' => '5700', 'payee' => 'Board members', 'description' => 'Quarterly board sitting allowances', 'amount' => 4800000, 'status' => 'approved', 'method' => 'bank_transfer', 'months_ago' => 0],
            ['category' => 'AGM and member education', 'account' => '5800', 'payee' => 'Nyamagana Community Hall', 'description' => 'Venue and logistics for the annual general meeting', 'amount' => 5200000, 'status' => 'pending', 'method' => 'bank_transfer', 'months_ago' => 0],
        ];

        $sequence = 1;

        foreach ($expenses as $definition) {
            $total = round($definition['amount'] * 1.18, 2);
            $expense = Expense::query()->updateOrCreate(
                ['expense_no' => 'EXP-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT)],
                [
                    'organization_id' => $organization?->id,
                    'branch_id' => \App\Models\Branch::query()->where('code', 'HQ-001')->value('id'),
                    'account_id' => $this->accounts[$definition['account']] ?? null,
                    'category' => $definition['category'],
                    'payee' => $definition['payee'],
                    'description' => $definition['description'],
                    'amount' => $definition['amount'],
                    'tax' => round($total - $definition['amount'], 2),
                    'total' => $total,
                    'payment_method' => $definition['method'],
                    'requested_by' => $accountant?->id,
                    'status' => $definition['status'],
                    'approved_by' => in_array($definition['status'], ['approved', 'paid'], true) ? $generalManager?->id : null,
                    'approved_at' => in_array($definition['status'], ['approved', 'paid'], true) ? now()->subMonths($definition['months_ago'])->addDays(3) : null,
                    'paid_at' => $definition['status'] === 'paid' ? now()->subMonths($definition['months_ago'])->addDays(5) : null,
                ],
            );

            if ($definition['status'] === 'paid' && ! $this->alreadyPosted($expense->expense_no)) {
                AccountingService::postEntry([
                    'entry_date' => now()->subMonths($definition['months_ago'])->addDays(5)->toDateString(),
                    'narration' => 'Expense payment · '.$expense->expense_no.' · '.$definition['payee'],
                    'reference' => $expense->expense_no,
                    'source_type' => Expense::class,
                    'source_id' => $expense->id,
                ], [
                    ['account_id' => $this->accounts[$definition['account']] ?? null, 'debit' => round((float) $expense->total, 2), 'credit' => 0],
                    ['account_id' => $this->accounts[$definition['method'] === 'cash' ? '1000' : '1050'] ?? null, 'debit' => 0, 'credit' => round((float) $expense->total, 2)],
                ], $accountant, 'posted', 'PV');
            }

            $sequence++;
        }

        // Recognise membership and processing-fee income for the year to date.
        if (! $this->alreadyPosted('MEM-FEES')) {
            AccountingService::postEntry([
                'entry_date' => now()->subMonths(4)->toDateString(),
                'narration' => 'Membership registration fees received for the period',
                'reference' => 'MEM-FEES',
            ], [
                ['account_id' => $this->accounts['1000'] ?? null, 'debit' => 800000, 'credit' => 0],
                ['account_id' => $this->accounts['4150'] ?? null, 'debit' => 0, 'credit' => 800000],
            ], $accountant, 'posted', 'RC');
        }

        if (! $this->alreadyPosted('INT-BANK')) {
            AccountingService::postEntry([
                'entry_date' => now()->subMonths(3)->toDateString(),
                'narration' => 'Interest earned on bank deposits',
                'reference' => 'INT-BANK',
            ], [
                ['account_id' => $this->accounts['1050'] ?? null, 'debit' => 1650000, 'credit' => 0],
                ['account_id' => $this->accounts['4010'] ?? null, 'debit' => 0, 'credit' => 1650000],
            ], $accountant, 'posted', 'RC');
        }
    }

    /** Guard against duplicate postings when the seeder is re-run. */
    protected function alreadyPosted(string $reference): bool
    {
        return JournalEntry::query()->where('reference', $reference)->exists();
    }
}
