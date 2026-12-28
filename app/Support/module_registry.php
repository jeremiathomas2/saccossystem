<?php

/*
|--------------------------------------------------------------------------
| SACCOS module registry
|--------------------------------------------------------------------------
| Returned by App\Support\Modules::all(). Closures are permitted here because
| this file is loaded at runtime and never cached by config:cache.
*/

use App\Models\Account;
use App\Models\ActionItem;
use App\Models\ActivityLog;
use App\Models\AiInsight;
use App\Models\ApprovalRequest;
use App\Models\AssetDepreciation;
use App\Models\AuditFinding;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\Branch;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\CashierShift;
use App\Models\CashTransaction;
use App\Models\CommitteeMember;
use App\Models\ComplianceFinding;
use App\Models\Department;
use App\Models\Document;
use App\Models\Employee;
use App\Models\FixedAsset;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LeaveRequest;
use App\Models\Loan;
use App\Models\LoanCollateral;
use App\Models\LoanGuarantor;
use App\Models\LoanProduct;
use App\Models\LoginHistory;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Payroll;
use App\Models\PortalActivity;
use App\Models\ProcurementRequest;
use App\Models\PurchaseOrder;
use App\Models\Resolution;
use App\Models\Risk;
use App\Models\Role;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\ShareAccount;
use App\Models\ShareProduct;
use App\Models\Supplier;
use App\Models\SuspiciousActivity;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\CashierService;
use App\Services\LoanService;
use App\Services\SavingsService;
use App\Services\ShareService;
use Illuminate\Support\Facades\DB;

$branchOptions = fn () => Branch::query()->orderBy('name')->pluck('name', 'id')->all();
$memberOptions = fn () => Member::query()->orderBy('first_name')->limit(300)->get()
    ->mapWithKeys(fn ($m) => [$m->id => $m->member_no.' · '.$m->full_name])->all();
$userOptions = fn () => User::query()->orderBy('name')->pluck('name', 'id')->all();

return [

    /* ------------------------------------------------------------------ */
    'members' => [
        'title' => 'Members',
        'subtitle' => 'Registration, KYC verification and member lifecycle',
        'permission' => 'member.view',
        'model' => Member::class,
        'with' => ['branch'],
        'search' => ['member_no', 'first_name', 'last_name', 'phone', 'email', 'national_id', 'nida_no'],
        'sort' => ['member_no', 'first_name', 'last_name', 'status', 'joined_on'],
        'default_sort' => 'member_no',
        'filters' => [
            'status' => [
                'label' => 'Status',
                'options' => [
                    'pending' => 'Pending', 'submitted' => 'Submitted', 'verified' => 'Verified',
                    'active' => 'Active', 'suspended' => 'Suspended', 'exited' => 'Exited',
                ],
            ],
            'branch_id' => ['label' => 'Branch', 'options' => $branchOptions],
            'member_category' => [
                'label' => 'Category',
                'options' => ['ordinary' => 'Ordinary', 'associate' => 'Associate', 'honorary' => 'Honorary', 'corporate' => 'Corporate'],
            ],
        ],
        'columns' => [
            ['label' => 'Member No', 'field' => 'member_no', 'type' => 'strong'],
            ['label' => 'Full name', 'type' => 'avatar', 'value' => fn (Member $m) => [
                'url' => $m->photoUrl(),
                'name' => $m->full_name,
                'initials' => $m->initials(),
            ]],
            ['label' => 'Phone', 'field' => 'phone'],
            ['label' => 'Branch', 'field' => 'branch.name'],
            ['label' => 'Category', 'field' => 'member_category', 'type' => 'title'],
            ['label' => 'Share capital', 'value' => fn ($m) => money_short($m->shareCapital())],
            ['label' => 'Savings', 'value' => fn ($m) => money_short($m->savingsBalance())],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Total members', 'value' => fn () => number_format(Member::count()), 'highlight' => true],
            ['label' => 'Active members', 'value' => fn () => number_format(Member::where('status', 'active')->count())],
            ['label' => 'Pending verification', 'value' => fn () => number_format(Member::whereIn('status', ['pending', 'submitted'])->count())],
            ['label' => 'New this month', 'value' => fn () => number_format(Member::where('created_at', '>=', now()->startOfMonth())->count())],
        ],
        'form' => [
            'title' => 'Quick add member',
            'fields' => [
                ['name' => 'first_name', 'label' => 'First name', 'required' => true],
                ['name' => 'middle_name', 'label' => 'Middle name'],
                ['name' => 'last_name', 'label' => 'Last name', 'required' => true],
                ['name' => 'gender', 'label' => 'Gender', 'type' => 'select', 'options' => ['Male' => 'Male', 'Female' => 'Female']],
                ['name' => 'date_of_birth', 'label' => 'Date of birth', 'type' => 'date'],
                ['name' => 'national_id', 'label' => 'National ID'],
                ['name' => 'nida_no', 'label' => 'NIDA number'],
                ['name' => 'phone', 'label' => 'Phone', 'required' => true],
                ['name' => 'email', 'label' => 'Email', 'type' => 'email'],
                ['name' => 'region', 'label' => 'Region'],
                ['name' => 'district', 'label' => 'District'],
                ['name' => 'occupation', 'label' => 'Occupation'],
                ['name' => 'monthly_income', 'label' => 'Monthly income (TZS)', 'type' => 'number'],
                ['name' => 'member_category', 'label' => 'Category', 'type' => 'select', 'options' => ['ordinary' => 'Ordinary', 'associate' => 'Associate', 'honorary' => 'Honorary', 'corporate' => 'Corporate']],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions, 'required' => true],
                ['name' => 'joined_on', 'label' => 'Joined on', 'type' => 'date'],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['pending' => 'Pending', 'active' => 'Active', 'suspended' => 'Suspended']],
            ],
        ],
        'store' => function (array $data) {
            $data['member_no'] = reference(Member::class, 'member_no', 'SC', 6);
            $data['organization_id'] = Organization::current()?->id;
            $data['created_by'] = auth()->id();
            $data['joined_on'] ??= now()->toDateString();

            return Member::create($data);
        },
        // Status transitions are governed by member.activate/member.exit, so the
        // generic edit form must not expose the status field.
        'editable' => 'member.update',
        'update_exclude' => ['status'],
        'toolbar_actions' => fn () => view('modules.members.toolbar')->render(),
        'actions' => [
            'verify' => [
                'label' => 'Verify application',
                'permission' => 'member.verify',
                'visible' => fn (Member $member) => in_array($member->status, ['pending', 'submitted'], true),
                'fields' => [
                    ['name' => 'notes', 'label' => 'Verification notes', 'type' => 'textarea'],
                ],
                'call' => function (Member $member, array $data, $user) {
                    $member->forceFill([
                        'status' => 'verified',
                        'verified_by' => $user?->id,
                        'verified_at' => now(),
                    ])->save();
                    if (! empty($data['notes'])) {
                        $member->notes = trim(($member->notes ? $member->notes."\n" : '').'[VERIFIED '.now()->format('d M Y').'] '.$data['notes']);
                        $member->save();
                    }
                },
                'submit' => 'Mark verified',
                'success' => 'Application verified — ready for activation.',
            ],
            'activate' => [
                'label' => 'Activate',
                'permission' => 'member.activate',
                'visible' => fn (Member $member) => in_array($member->status, ['pending', 'submitted', 'verified'], true),
                'fields' => [
                    ['name' => 'membership_fee', 'label' => 'Membership fee (TZS)', 'type' => 'number'],
                ],
                'call' => function (Member $member, array $data, $user) {
                    $member->forceFill([
                        'status' => 'active',
                        'verified_by' => $member->verified_by ?? $user?->id,
                        'verified_at' => $member->verified_at ?? now(),
                        'joined_on' => $member->joined_on ?? now()->toDateString(),
                        'membership_fee' => isset($data['membership_fee']) ? (float) $data['membership_fee'] : $member->membership_fee,
                    ])->save();
                },
                'submit' => 'Activate membership',
                'success' => 'Membership activated.',
            ],
            'suspend' => [
                'label' => 'Suspend',
                'permission' => 'member.activate',
                'visible' => fn (Member $member) => $member->status === 'active',
                'fields' => [
                    ['name' => 'reason', 'label' => 'Reason for suspension', 'type' => 'textarea', 'required' => true],
                ],
                'call' => function (Member $member, array $data, $user) {
                    $member->forceFill(['status' => 'suspended'])->save();
                    $member->notes = trim(($member->notes ? $member->notes."\n" : '').'[SUSPENDED '.now()->format('d M Y').'] '.($data['reason'] ?? ''), "\n");
                    $member->save();
                },
                'submit' => 'Suspend member',
                'success' => 'Member suspended.',
            ],
            'reinstate' => [
                'label' => 'Reinstate',
                'permission' => 'member.activate',
                'visible' => fn (Member $member) => $member->status === 'suspended',
                'call' => function (Member $member) {
                    $member->forceFill(['status' => 'active'])->save();
                    $member->notes = trim(($member->notes ? $member->notes."\n" : '').'[REINSTATED '.now()->format('d M Y').']', "\n");
                    $member->save();
                },
                'confirm' => 'Reinstate this membership?',
                'success' => 'Membership reinstated.',
            ],
            'exit' => [
                'label' => 'Exit / terminate',
                'permission' => 'member.exit',
                'visible' => fn (Member $member) => $member->status !== 'exited',
                'fields' => [
                    ['name' => 'exit_type', 'label' => 'Exit type', 'type' => 'select', 'options' => ['resignation' => 'Resignation', 'termination' => 'Termination', 'deceased' => 'Deceased', 'other' => 'Other'], 'required' => true],
                    ['name' => 'reason', 'label' => 'Reason / settlement notes', 'type' => 'textarea'],
                ],
                'call' => function (Member $member, array $data, $user) {
                    $member->forceFill(['status' => 'exited'])->save();
                    $member->notes = trim(($member->notes ? $member->notes."\n" : '').'[EXIT '.strtoupper($data['exit_type'] ?? 'other').' '.now()->format('d M Y').'] '.($data['reason'] ?? ''), "\n");
                    $member->save();
                },
                'submit' => 'Process exit',
                'success' => 'Member exit processed.',
            ],
            'transfer' => [
                'label' => 'Transfer branch',
                'permission' => 'member.transfer',
                'visible' => fn (Member $member) => $member->status === 'active',
                'fields' => [
                    ['name' => 'branch_id', 'label' => 'New branch', 'type' => 'select', 'options' => $branchOptions, 'required' => true],
                    ['name' => 'reason', 'label' => 'Reason for transfer', 'type' => 'textarea'],
                ],
                'call' => function (Member $member, array $data, $user) {
                    $member->forceFill(['branch_id' => (int) $data['branch_id']])->save();
                    $reason = trim((string) ($data['reason'] ?? ''));
                    $member->notes = trim(($member->notes ? $member->notes."\n" : '').'[TRANSFER '.now()->format('d M Y').'] to branch #'.$data['branch_id'].($reason !== '' ? ' — '.$reason : ''), "\n");
                    $member->save();
                },
                'submit' => 'Transfer member',
                'success' => 'Member transferred to the selected branch.',
            ],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'shares' => [
        'title' => 'Shares & capital',
        'subtitle' => 'Share products, purchases, transfers and dividends',
        'permission' => 'share.view',
        'model' => ShareAccount::class,
        'with' => ['member', 'product'],
        'search' => ['account_no'],
        'sort' => ['account_no', 'shares', 'balance', 'status'],
        'default_sort' => 'account_no',
        'columns' => [
            ['label' => 'Share account', 'field' => 'account_no', 'type' => 'strong'],
            ['label' => 'Member', 'field' => 'member.full_name'],
            ['label' => 'Product', 'field' => 'product.name'],
            ['label' => 'Shares held', 'field' => 'shares', 'type' => 'number'],
            ['label' => 'Value', 'field' => 'balance', 'type' => 'money_full'],
            ['label' => 'Opened', 'field' => 'opened_on', 'type' => 'date'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Total share capital', 'value' => fn () => money_short(ShareAccount::sum('balance')), 'highlight' => true],
            ['label' => 'Members holding shares', 'value' => fn () => number_format(ShareAccount::distinct('member_id')->count('member_id'))],
            ['label' => 'Share price', 'value' => fn () => money_short(ShareProduct::query()->value('share_value') ?? 0)],
            ['label' => 'Dividend rate', 'value' => fn () => pct(ShareProduct::query()->max('dividend_rate') ?? 0)],
        ],
        'form' => [
            'title' => 'Record share purchase',
            'fields' => [
                ['name' => 'member_id', 'label' => 'Member', 'type' => 'select', 'options' => $memberOptions, 'required' => true],
                ['name' => 'share_product_id', 'label' => 'Share product', 'type' => 'select', 'options' => fn () => ShareProduct::pluck('name', 'id')->all(), 'required' => true],
                ['name' => 'shares', 'label' => 'Number of shares', 'type' => 'number', 'required' => true],
            ],
        ],
        'store' => fn (array $data) => ShareService::purchase(
            (int) $data['member_id'], (int) $data['share_product_id'], (int) $data['shares']
        ),
    ],

    /* ------------------------------------------------------------------ */
    'savings' => [
        'title' => 'Savings',
        'subtitle' => 'Savings products, contributions, interest and dormancy',
        'permission' => 'savings.view',
        'model' => SavingsAccount::class,
        'with' => ['member', 'product', 'branch'],
        'search' => ['account_no'],
        'sort' => ['account_no', 'balance', 'status', 'last_transaction_at'],
        'default_sort' => 'account_no',
        'columns' => [
            ['label' => 'Account', 'field' => 'account_no', 'type' => 'strong'],
            ['label' => 'Member', 'field' => 'member.full_name'],
            ['label' => 'Product', 'field' => 'product.name'],
            ['label' => 'Balance', 'field' => 'balance', 'type' => 'money_full'],
            ['label' => 'Last transaction', 'field' => 'last_transaction_at', 'type' => 'date'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Total member savings', 'value' => fn () => money_short(SavingsAccount::sum('balance')), 'highlight' => true],
            ['label' => 'Active accounts', 'value' => fn () => number_format(SavingsAccount::where('status', 'active')->count())],
            ['label' => 'Interest rate', 'value' => fn () => pct(SavingsProduct::query()->max('interest_rate') ?? 0)],
            ['label' => 'Dormant accounts', 'value' => fn () => number_format(SavingsAccount::where('status', 'dormant')->count())],
        ],
        'form' => [
            'title' => 'Open savings account',
            'fields' => [
                ['name' => 'member_id', 'label' => 'Member', 'type' => 'select', 'options' => $memberOptions, 'required' => true],
                ['name' => 'savings_product_id', 'label' => 'Savings product', 'type' => 'select', 'options' => fn () => SavingsProduct::whereNotIn('type', ['fixed', 'compulsory_deposit'])->pluck('name', 'id')->all(), 'required' => true],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions],
                ['name' => 'opening_deposit', 'label' => 'Opening deposit (TZS)', 'type' => 'number'],
            ],
        ],
        'store' => fn (array $data) => SavingsService::openAccount(
            (int) $data['member_id'], (int) $data['savings_product_id'], $data['branch_id'] ?? null, (float) ($data['opening_deposit'] ?? 0)
        ),
        'actions' => [
            'deposit' => [
                'label' => 'Deposit',
                'permission' => 'savings.transaction',
                'visible' => fn (SavingsAccount $account) => $account->status === 'active',
                'fields' => [
                    ['name' => 'amount', 'label' => 'Amount (TZS)', 'type' => 'number', 'required' => true],
                    ['name' => 'channel', 'label' => 'Channel', 'type' => 'select', 'options' => ['cashier' => 'Cashier', 'mobile_money' => 'Mobile money', 'bank_transfer' => 'Bank transfer'], 'default' => 'cashier'],
                    ['name' => 'narration', 'label' => 'Narration', 'type' => 'textarea'],
                ],
                'call' => fn (SavingsAccount $account, array $data, $user) => SavingsService::deposit($account, (float) $data['amount'], $data['channel'] ?? 'cashier', $data['narration'] ?? null),
                'submit' => 'Post deposit',
                'success' => 'Deposit posted.',
            ],
            'withdraw' => [
                'label' => 'Withdraw',
                'permission' => 'savings.transaction',
                'visible' => fn (SavingsAccount $account) => $account->status === 'active',
                'fields' => [
                    ['name' => 'amount', 'label' => 'Amount (TZS)', 'type' => 'number', 'required' => true],
                    ['name' => 'channel', 'label' => 'Channel', 'type' => 'select', 'options' => ['cashier' => 'Cashier', 'mobile_money' => 'Mobile money', 'bank_transfer' => 'Bank transfer'], 'default' => 'cashier'],
                    ['name' => 'narration', 'label' => 'Narration', 'type' => 'textarea'],
                ],
                'call' => fn (SavingsAccount $account, array $data, $user) => SavingsService::withdraw($account, (float) $data['amount'], $data['channel'] ?? 'cashier', $data['narration'] ?? null),
                'submit' => 'Post withdrawal',
                'success' => 'Withdrawal posted.',
            ],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'deposits' => [
        'title' => 'Deposits',
        'subtitle' => 'Deposit products, terms, maturity and interest accrual',
        'permission' => 'deposit.view',
        'model' => SavingsAccount::class,
        'with' => ['member', 'product', 'branch'],
        'query' => fn ($q) => $q->whereHas('product', fn ($p) => $p->whereIn('type', ['fixed', 'compulsory_deposit'])),
        'search' => ['account_no'],
        'sort' => ['account_no', 'balance', 'maturity_on', 'status'],
        'default_sort' => 'account_no',
        'columns' => [
            ['label' => 'Account', 'field' => 'account_no', 'type' => 'strong'],
            ['label' => 'Member', 'field' => 'member.full_name'],
            ['label' => 'Product', 'field' => 'product.name'],
            ['label' => 'Principal', 'field' => 'balance', 'type' => 'money_full'],
            ['label' => 'Maturity', 'field' => 'maturity_on', 'type' => 'date'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Total deposits', 'value' => fn () => money_short(SavingsAccount::whereHas('product', fn ($p) => $p->whereIn('type', ['fixed', 'compulsory_deposit']))->sum('balance')), 'highlight' => true],
            ['label' => 'Fixed-term accounts', 'value' => fn () => number_format(SavingsAccount::whereHas('product', fn ($p) => $p->where('type', 'fixed'))->count())],
            ['label' => 'Interest accrued', 'value' => fn () => money_short(SavingsAccount::sum('interest_accrued'))],
            ['label' => 'Matured unpaid', 'value' => fn () => number_format(SavingsAccount::where('status', 'matured')->count())],
        ],
        'form' => [
            'title' => 'Record deposit account',
            'fields' => [
                ['name' => 'member_id', 'label' => 'Member', 'type' => 'select', 'options' => $memberOptions, 'required' => true],
                ['name' => 'savings_product_id', 'label' => 'Deposit product', 'type' => 'select', 'options' => fn () => SavingsProduct::whereIn('type', ['fixed', 'compulsory_deposit'])->pluck('name', 'id')->all(), 'required' => true],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions],
                ['name' => 'opening_deposit', 'label' => 'Principal (TZS)', 'type' => 'number'],
                ['name' => 'term_months', 'label' => 'Term (months)', 'type' => 'number'],
            ],
        ],
        'store' => fn (array $data) => SavingsService::openAccount(
            (int) $data['member_id'], (int) $data['savings_product_id'], $data['branch_id'] ?? null,
            (float) ($data['opening_deposit'] ?? 0), isset($data['term_months']) ? (int) $data['term_months'] : null
        ),
        'actions' => [
            'deposit' => [
                'label' => 'Deposit',
                'permission' => 'deposit.transaction',
                'visible' => fn (SavingsAccount $account) => $account->status === 'active',
                'fields' => [
                    ['name' => 'amount', 'label' => 'Amount (TZS)', 'type' => 'number', 'required' => true],
                    ['name' => 'channel', 'label' => 'Channel', 'type' => 'select', 'options' => ['cashier' => 'Cashier', 'mobile_money' => 'Mobile money', 'bank_transfer' => 'Bank transfer'], 'default' => 'cashier'],
                    ['name' => 'narration', 'label' => 'Narration', 'type' => 'textarea'],
                ],
                'call' => fn (SavingsAccount $account, array $data, $user) => SavingsService::deposit($account, (float) $data['amount'], $data['channel'] ?? 'cashier', $data['narration'] ?? null),
                'submit' => 'Post deposit',
                'success' => 'Deposit posted.',
            ],
            'withdraw' => [
                'label' => 'Withdraw',
                'permission' => 'deposit.transaction',
                'visible' => fn (SavingsAccount $account) => $account->status === 'active',
                'fields' => [
                    ['name' => 'amount', 'label' => 'Amount (TZS)', 'type' => 'number', 'required' => true],
                    ['name' => 'channel', 'label' => 'Channel', 'type' => 'select', 'options' => ['cashier' => 'Cashier', 'mobile_money' => 'Mobile money', 'bank_transfer' => 'Bank transfer'], 'default' => 'cashier'],
                    ['name' => 'narration', 'label' => 'Narration', 'type' => 'textarea'],
                ],
                'call' => fn (SavingsAccount $account, array $data, $user) => SavingsService::withdraw($account, (float) $data['amount'], $data['channel'] ?? 'cashier', $data['narration'] ?? null),
                'submit' => 'Post withdrawal',
                'success' => 'Withdrawal posted.',
            ],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'loans' => [
        'title' => 'Loans',
        'subtitle' => 'Application, assessment, approval, disbursement and repayment',
        'permission' => 'loan.view',
        'model' => Loan::class,
        'with' => ['member', 'product', 'branch'],
        'search' => ['loan_no', 'purpose', 'status'],
        'sort' => ['loan_no', 'principal', 'outstanding_balance', 'status', 'applied_on'],
        'default_sort' => 'loan_no',
        'filters' => [
            'status' => ['label' => 'Status', 'options' => fn () => Loan::query()->distinct()->orderBy('status')->pluck('status', 'status')->all()],
            'loan_product_id' => ['label' => 'Product', 'options' => fn () => LoanProduct::pluck('name', 'id')->all()],
        ],
        'columns' => [
            ['label' => 'Loan No', 'field' => 'loan_no', 'type' => 'strong'],
            ['label' => 'Member', 'field' => 'member.full_name'],
            ['label' => 'Product', 'field' => 'product.name'],
            ['label' => 'Principal', 'field' => 'principal', 'type' => 'money_full'],
            ['label' => 'Outstanding', 'field' => 'outstanding_balance', 'type' => 'money_full'],
            ['label' => 'Next due', 'field' => 'next_due_on', 'type' => 'date'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Gross loan portfolio', 'value' => fn () => money_short(Loan::whereIn('status', ['disbursed', 'active', 'overdue'])->sum('principal')), 'highlight' => true],
            ['label' => 'Outstanding balance', 'value' => fn () => money_short(Loan::whereIn('status', ['disbursed', 'active', 'overdue'])->sum('outstanding_balance'))],
            ['label' => 'Active loans', 'value' => fn () => number_format(Loan::whereIn('status', ['disbursed', 'active', 'overdue'])->count())],
            ['label' => 'Loans in arrears', 'value' => fn () => number_format(Loan::where('days_in_arrears', '>', 0)->count())],
        ],
        'extras' => 'modules.partials.loan-aging',
        'detail' => true,
        'form' => [
            'title' => 'Register loan application',
            'fields' => [
                ['name' => 'member_id', 'label' => 'Member', 'type' => 'select', 'options' => $memberOptions, 'required' => true],
                ['name' => 'loan_product_id', 'label' => 'Loan product', 'type' => 'select', 'options' => fn () => LoanProduct::pluck('name', 'id')->all(), 'required' => true],
                ['name' => 'principal', 'label' => 'Amount requested (TZS)', 'type' => 'number', 'required' => true],
                ['name' => 'term_months', 'label' => 'Term (months)', 'type' => 'number', 'required' => true],
                ['name' => 'purpose', 'label' => 'Purpose', 'type' => 'textarea'],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions],
            ],
        ],
        'store' => fn (array $data) => LoanService::apply(auth()->user(), $data),
        'actions' => [
            'decision' => [
                'label' => 'Credit decision',
                'permission' => 'loan.approve',
                'visible' => fn (Loan $loan) => in_array($loan->status, ['submitted', 'under_review', 'recommended'], true),
                'fields' => [
                    ['name' => 'approved_amount', 'label' => 'Approved amount (TZS)', 'type' => 'number', 'required' => true],
                    ['name' => 'decision', 'label' => 'Decision', 'type' => 'select', 'options' => ['approved' => 'Approve', 'rejected' => 'Reject'], 'default' => 'approved'],
                    ['name' => 'comments', 'label' => 'Comments', 'type' => 'textarea'],
                ],
                'call' => fn (Loan $loan, array $data, $user) => LoanService::approve($loan, $user, (float) $data['approved_amount'], $data['decision'] ?? 'approved', $data['comments'] ?? null),
                'submit' => 'Record decision',
                'success' => 'Credit decision recorded.',
            ],
            'disburse' => [
                'label' => 'Disburse',
                'permission' => 'loan.disburse',
                'visible' => fn (Loan $loan) => $loan->status === 'approved',
                'confirm' => 'Disburse this loan? The proceeds will be posted to the ledger.',
                'call' => fn (Loan $loan, array $data, $user) => LoanService::disburse($loan, $user),
                'success' => 'Loan disbursed.',
            ],
            'repay' => [
                'label' => 'Record repayment',
                'permission' => 'loan.repay',
                'visible' => fn (Loan $loan) => in_array($loan->status, ['disbursed', 'active', 'overdue'], true),
                'fields' => [
                    ['name' => 'amount', 'label' => 'Amount (TZS)', 'type' => 'number', 'required' => true],
                    ['name' => 'channel', 'label' => 'Channel', 'type' => 'select', 'options' => ['cashier' => 'Cashier', 'mobile_money' => 'Mobile money', 'bank_transfer' => 'Bank transfer'], 'default' => 'cashier'],
                    ['name' => 'narration', 'label' => 'Narration', 'type' => 'textarea'],
                ],
                'call' => fn (Loan $loan, array $data, $user) => LoanService::repay($loan, $user, (float) $data['amount'], $data['channel'] ?? 'cashier', $data['narration'] ?? null),
                'submit' => 'Post repayment',
                'success' => 'Repayment posted.',
            ],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'guarantors' => [
        'title' => 'Guarantors & collateral',
        'subtitle' => 'Guarantee exposure, valuation and release',
        'permission' => 'guarantee.view',
        'model' => LoanGuarantor::class,
        'with' => ['loan', 'member'],
        'search' => ['guarantor_name', 'phone', 'national_id'],
        'sort' => ['guarantor_name', 'guaranteed_amount', 'status'],
        'default_sort' => 'guarantor_name',
        'columns' => [
            ['label' => 'Guarantor', 'field' => 'guarantor_name', 'type' => 'strong'],
            ['label' => 'Loan', 'field' => 'loan.loan_no'],
            ['label' => 'Relationship', 'field' => 'relationship'],
            ['label' => 'Guaranteed amount', 'field' => 'guaranteed_amount', 'type' => 'money_full'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Active guarantees', 'value' => fn () => number_format(LoanGuarantor::where('status', 'active')->count()), 'highlight' => true],
            ['label' => 'Guaranteed exposure', 'value' => fn () => money_short(LoanGuarantor::sum('guaranteed_amount'))],
            ['label' => 'Collateral registered', 'value' => fn () => number_format(LoanCollateral::count())],
            ['label' => 'Collateral value', 'value' => fn () => money_short(LoanCollateral::sum('verified_value') ?: LoanCollateral::sum('estimated_value'))],
        ],
        'form' => [
            'title' => 'Register guarantor',
            'fields' => [
                ['name' => 'loan_id', 'label' => 'Loan', 'type' => 'select', 'options' => fn () => Loan::orderByDesc('id')->limit(200)->pluck('loan_no', 'id')->all(), 'required' => true],
                ['name' => 'guarantor_name', 'label' => 'Guarantor name', 'required' => true],
                ['name' => 'phone', 'label' => 'Phone'],
                ['name' => 'national_id', 'label' => 'National ID'],
                ['name' => 'relationship', 'label' => 'Relationship'],
                ['name' => 'guaranteed_amount', 'label' => 'Guaranteed amount (TZS)', 'type' => 'number', 'required' => true],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['pending' => 'Pending', 'accepted' => 'Accepted', 'released' => 'Released']],
            ],
        ],
        'editable' => 'guarantee.manage',
        'deletable' => 'guarantee.manage',
    ],

    /* ------------------------------------------------------------------ */
    'accounting' => [
        'title' => 'Accounting & general ledger',
        'subtitle' => 'Double-entry journals, periods and financial statements',
        'permission' => 'accounting.view',
        'model' => JournalEntry::class,
        'with' => ['branch', 'postedBy'],
        'search' => ['journal_no', 'narration', 'reference'],
        'sort' => ['journal_no', 'entry_date', 'total_debit', 'status'],
        'default_sort' => 'entry_date',
        'filters' => [
            'status' => ['label' => 'Status', 'options' => ['draft' => 'Draft', 'pending' => 'Pending', 'posted' => 'Posted', 'reversed' => 'Reversed']],
        ],
        'columns' => [
            ['label' => 'Journal', 'field' => 'journal_no', 'type' => 'strong'],
            ['label' => 'Date', 'field' => 'entry_date', 'type' => 'date'],
            ['label' => 'Description', 'field' => 'narration'],
            ['label' => 'Debit', 'field' => 'total_debit', 'type' => 'money_full'],
            ['label' => 'Credit', 'field' => 'total_credit', 'type' => 'money_full'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Trial balance', 'value' => fn () => money_short(JournalLine::sum('debit')), 'highlight' => true],
            ['label' => 'Journals today', 'value' => fn () => number_format(JournalEntry::whereDate('entry_date', today())->count())],
            ['label' => 'Draft journals', 'value' => fn () => number_format(JournalEntry::whereIn('status', ['draft', 'pending'])->count())],
            ['label' => 'Posted journals', 'value' => fn () => number_format(JournalEntry::where('status', 'posted')->count())],
        ],
        'form' => [
            'title' => 'Post manual journal',
            'fields' => [
                ['name' => 'entry_date', 'label' => 'Entry date', 'type' => 'date', 'required' => true],
                ['name' => 'narration', 'label' => 'Narration', 'required' => true],
                ['name' => 'debit_account_id', 'label' => 'Debit account', 'type' => 'select', 'options' => fn () => Account::where('is_group', false)->orderBy('code')->pluck('name', 'id')->all(), 'required' => true],
                ['name' => 'credit_account_id', 'label' => 'Credit account', 'type' => 'select', 'options' => fn () => Account::where('is_group', false)->orderBy('code')->pluck('name', 'id')->all(), 'required' => true],
                ['name' => 'amount', 'label' => 'Amount (TZS)', 'type' => 'number', 'required' => true],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions],
            ],
        ],
        'store' => fn (array $data) => AccountingService::postManual(auth()->user(), $data),
        'actions' => [
            'reverse' => [
                'label' => 'Reverse journal',
                'permission' => 'journal.reverse',
                'visible' => fn (JournalEntry $entry) => $entry->status === 'posted',
                'confirm' => 'Reverse this journal entry? A reversing entry will be posted.',
                'call' => fn (JournalEntry $entry, array $data, $user) => AccountingService::reverse($entry, $user),
                'success' => 'Journal entry reversed.',
            ],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'cashier' => [
        'title' => 'Cashier & teller',
        'subtitle' => 'Sessions, cash limits, receipts and balancing',
        'permission' => 'cashier.view',
        'model' => CashierShift::class,
        'with' => ['user', 'branch'],
        'search' => ['shift_no'],
        'sort' => ['shift_no', 'opened_at', 'status'],
        'default_sort' => 'shift_no',
        'columns' => [
            ['label' => 'Session', 'field' => 'shift_no', 'type' => 'strong'],
            ['label' => 'Teller', 'field' => 'user.name'],
            ['label' => 'Branch', 'field' => 'branch.name'],
            ['label' => 'Opening', 'field' => 'opening_balance', 'type' => 'money_full'],
            ['label' => 'Movement', 'value' => fn ($s) => money_short((float) $s->deposits_total - (float) $s->withdrawals_total + (float) $s->repayments_total)],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Open teller sessions', 'value' => fn () => number_format(CashierShift::where('status', 'open')->count()), 'highlight' => true],
            ['label' => 'Cash in hand', 'value' => fn () => money_short(CashierShift::where('status', 'open')->sum('expected_cash'))],
            ['label' => 'Transactions today', 'value' => fn () => number_format(CashTransaction::whereDate('transacted_at', today())->count())],
            ['label' => 'Over / short', 'value' => fn () => money_short(CashierShift::sum('variance'))],
        ],
        'form' => [
            'title' => 'Open teller session',
            'fields' => [
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions, 'required' => true],
                ['name' => 'opening_balance', 'label' => 'Opening cash (TZS)', 'type' => 'number', 'required' => true],
            ],
        ],
        'store' => fn (array $data) => CashierService::openShift(auth()->user(), (int) $data['branch_id'], (float) $data['opening_balance']),
        'actions' => [
            'transaction' => [
                'label' => 'Record cash transaction',
                'permission' => 'cashier.transaction',
                'visible' => fn (CashierShift $shift) => $shift->status === 'open',
                'fields' => [
                    ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => ['miscellaneous' => 'Miscellaneous', 'deposit' => 'Deposit', 'withdrawal' => 'Withdrawal', 'loan_repayment' => 'Loan repayment', 'loan_disbursement' => 'Loan disbursement'], 'default' => 'miscellaneous'],
                    ['name' => 'direction', 'label' => 'Direction', 'type' => 'select', 'options' => ['in' => 'Cash in', 'out' => 'Cash out'], 'default' => 'in'],
                    ['name' => 'amount', 'label' => 'Amount (TZS)', 'type' => 'number', 'required' => true],
                    ['name' => 'member_id', 'label' => 'Member', 'type' => 'select', 'options' => $memberOptions],
                    ['name' => 'narration', 'label' => 'Narration', 'type' => 'textarea'],
                ],
                'call' => fn (CashierShift $shift, array $data, $user) => CashierService::record($shift, $data),
                'submit' => 'Record',
                'success' => 'Cash transaction recorded.',
            ],
            'close' => [
                'label' => 'Close session',
                'permission' => 'cashier.close',
                'visible' => fn (CashierShift $shift) => $shift->status === 'open',
                'fields' => [
                    ['name' => 'counted_cash', 'label' => 'Counted cash (TZS)', 'type' => 'number', 'required' => true],
                    ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
                ],
                'call' => fn (CashierShift $shift, array $data, $user) => CashierService::closeShift($shift, $user, (float) $data['counted_cash'], $data['notes'] ?? null),
                'submit' => 'Close session',
                'success' => 'Teller session closed.',
            ],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'banking' => [
        'title' => 'Banking & payments',
        'subtitle' => 'Mobile money, bank transfers and reconciliation',
        'permission' => 'payment.view',
        'model' => BankAccount::class,
        'with' => ['branch', 'glAccount'],
        'search' => ['bank_name', 'account_name', 'account_no'],
        'sort' => ['bank_name', 'balance', 'status'],
        'default_sort' => 'bank_name',
        'columns' => [
            ['label' => 'Account no', 'field' => 'account_no', 'type' => 'strong'],
            ['label' => 'Bank', 'field' => 'bank_name'],
            ['label' => 'Account name', 'field' => 'account_name'],
            ['label' => 'Currency', 'field' => 'currency'],
            ['label' => 'Balance', 'field' => 'balance', 'type' => 'money_full'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Bank balances', 'value' => fn () => money_short(BankAccount::sum('balance')), 'highlight' => true],
            ['label' => 'Connected accounts', 'value' => fn () => number_format(BankAccount::count())],
            ['label' => 'Pending reconciliation', 'value' => fn () => number_format(BankReconciliation::where('status', 'pending')->count())],
            ['label' => 'Reconciled this month', 'value' => fn () => number_format(BankReconciliation::where('status', 'reconciled')->where('statement_date', '>=', now()->startOfMonth())->count())],
        ],
        'form' => [
            'title' => 'Add bank account',
            'fields' => [
                ['name' => 'bank_name', 'label' => 'Bank name', 'required' => true],
                ['name' => 'account_name', 'label' => 'Account name', 'required' => true],
                ['name' => 'account_no', 'label' => 'Account number', 'required' => true],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions],
                ['name' => 'currency', 'label' => 'Currency', 'default' => 'TZS'],
                ['name' => 'balance', 'label' => 'Opening balance (TZS)', 'type' => 'number'],
            ],
        ],
        'editable' => 'payment.create',
    ],

    /* ------------------------------------------------------------------ */
    'budget' => [
        'title' => 'Budget & financial planning',
        'subtitle' => 'Budgets, revisions, expenditure control and variance',
        'permission' => 'budget.view',
        'model' => Budget::class,
        'search' => ['name', 'financial_year'],
        'sort' => ['name', 'financial_year', 'total_amount', 'status'],
        'default_sort' => 'financial_year',
        'columns' => [
            ['label' => 'Budget', 'field' => 'name', 'type' => 'strong'],
            ['label' => 'Financial year', 'field' => 'financial_year'],
            ['label' => 'Approved budget', 'field' => 'total_amount', 'type' => 'money_full'],
            ['label' => 'Utilization', 'value' => fn ($b) => pct($b->utilizedPercent())],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Approved budget', 'value' => fn () => money_short(Budget::where('status', 'approved')->sum('total_amount')), 'highlight' => true],
            ['label' => 'Actual year to date', 'value' => fn () => money_short(BudgetLine::sum('actual_amount'))],
            ['label' => 'Cost centres', 'value' => fn () => number_format(BudgetLine::distinct('cost_centre')->count('cost_centre'))],
            ['label' => 'Budgets in draft', 'value' => fn () => number_format(Budget::where('status', 'draft')->count())],
        ],
        'form' => [
            'title' => 'Prepare budget',
            'fields' => [
                ['name' => 'name', 'label' => 'Budget name', 'required' => true],
                ['name' => 'financial_year', 'label' => 'Financial year', 'required' => true, 'type' => 'number', 'default' => 2026],
                ['name' => 'total_amount', 'label' => 'Total amount (TZS)', 'type' => 'number', 'required' => true],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['draft' => 'Draft', 'approved' => 'Approved', 'closed' => 'Closed']],
                ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
            ],
        ],
        'editable' => 'budget.create',
        'update_exclude' => ['status'],
        'deletable' => 'budget.create',
        'destroy' => function ($budget) {
            if ($budget->status !== 'draft') {
                throw new RuntimeException('Only draft budgets can be deleted.');
            }
            $budget->delete();
        },
    ],

    /* ------------------------------------------------------------------ */
    'hr' => [
        'title' => 'HR & payroll',
        'subtitle' => 'Employees, attendance, leave and payroll processing',
        'permission' => 'hr.view',
        'model' => Employee::class,
        'with' => ['branch', 'department', 'position'],
        'search' => ['employee_no', 'first_name', 'last_name', 'job_title'],
        'sort' => ['employee_no', 'last_name', 'gross_salary', 'status'],
        'default_sort' => 'employee_no',
        'columns' => [
            ['label' => 'Employee', 'field' => 'employee_no', 'type' => 'strong'],
            ['label' => 'Name', 'value' => fn ($e) => $e->full_name],
            ['label' => 'Job title', 'field' => 'job_title'],
            ['label' => 'Branch', 'field' => 'branch.name'],
            ['label' => 'Gross pay', 'field' => 'gross_salary', 'type' => 'money_full'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Employees', 'value' => fn () => number_format(Employee::count()), 'highlight' => true],
            ['label' => 'Payroll this month', 'value' => fn () => money_short(Payroll::where('period', now()->format('Y-m'))->sum('net'))],
            ['label' => 'Pending leave requests', 'value' => fn () => number_format(LeaveRequest::where('status', 'pending')->count())],
            ['label' => 'Monthly payroll cost', 'value' => fn () => money_short(Employee::sum('gross_salary'))],
        ],
        'form' => [
            'title' => 'Register employee',
            'fields' => [
                ['name' => 'first_name', 'label' => 'First name', 'required' => true],
                ['name' => 'last_name', 'label' => 'Last name', 'required' => true],
                ['name' => 'job_title', 'label' => 'Job title'],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions],
                ['name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'options' => fn () => Department::pluck('name', 'id')->all()],
                ['name' => 'phone', 'label' => 'Phone'],
                ['name' => 'email', 'label' => 'Email', 'type' => 'email'],
                ['name' => 'hired_on', 'label' => 'Hired on', 'type' => 'date'],
                ['name' => 'gross_salary', 'label' => 'Gross salary (TZS)', 'type' => 'number', 'required' => true],
                ['name' => 'employment_type', 'label' => 'Employment type', 'type' => 'select', 'options' => ['permanent' => 'Permanent', 'contract' => 'Contract', 'probation' => 'Probation']],
            ],
        ],
        'store' => function (array $data) {
            $data['employee_no'] = reference(Employee::class, 'employee_no', 'EMP', 4);
            $data['organization_id'] = Organization::current()?->id;

            return Employee::create($data);
        },
        'editable' => 'hr.manage',
        'deletable' => 'hr.manage',
    ],

    /* ------------------------------------------------------------------ */
    'procurement' => [
        'title' => 'Procurement & inventory',
        'subtitle' => 'Requisitions, quotations, orders and stock control',
        'permission' => 'procurement.view',
        'model' => ProcurementRequest::class,
        'with' => ['requester', 'branch'],
        'search' => ['request_no', 'title'],
        'sort' => ['request_no', 'estimated_cost', 'status'],
        'default_sort' => 'request_no',
        'columns' => [
            ['label' => 'Reference', 'field' => 'request_no', 'type' => 'strong'],
            ['label' => 'Title', 'field' => 'title'],
            ['label' => 'Estimated cost', 'field' => 'estimated_cost', 'type' => 'money_full'],
            ['label' => 'Requested by', 'field' => 'requester.name'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Open requisitions', 'value' => fn () => number_format(ProcurementRequest::where('status', 'pending')->count()), 'highlight' => true],
            ['label' => 'Purchase orders', 'value' => fn () => number_format(PurchaseOrder::count())],
            ['label' => 'Stock value', 'value' => fn () => money_short(InventoryItem::sum(DB::raw('quantity * unit_cost')))],
            ['label' => 'Suppliers', 'value' => fn () => number_format(Supplier::count())],
        ],
        'form' => [
            'title' => 'Create requisition',
            'fields' => [
                ['name' => 'title', 'label' => 'Title', 'required' => true],
                ['name' => 'description', 'label' => 'Description', 'type' => 'textarea'],
                ['name' => 'estimated_cost', 'label' => 'Estimated cost (TZS)', 'type' => 'number', 'required' => true],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions],
            ],
        ],
        'store' => function (array $data) {
            $data['request_no'] = reference(ProcurementRequest::class, 'request_no', 'PR', 4);
            $data['organization_id'] = Organization::current()?->id;
            $data['requested_by'] = auth()->id();
            $data['status'] = 'pending';

            return ProcurementRequest::create($data);
        },
        'editable' => 'procurement.create',
        'deletable' => 'procurement.create',
        'destroy' => function ($request) {
            if ($request->status !== 'pending') {
                throw new RuntimeException('Only pending requisitions can be deleted.');
            }
            $request->delete();
        },
    ],

    /* ------------------------------------------------------------------ */
    'assets' => [
        'title' => 'Fixed assets',
        'subtitle' => 'Asset register, depreciation, transfers and disposal',
        'permission' => 'asset.view',
        'model' => FixedAsset::class,
        'with' => ['branch', 'custodian'],
        'search' => ['asset_code', 'name', 'category', 'location'],
        'sort' => ['asset_code', 'name', 'acquisition_cost', 'net_book_value', 'status'],
        'default_sort' => 'asset_code',
        'columns' => [
            ['label' => 'Asset code', 'field' => 'asset_code', 'type' => 'strong'],
            ['label' => 'Description', 'field' => 'name'],
            ['label' => 'Category', 'field' => 'category'],
            ['label' => 'Cost', 'field' => 'acquisition_cost', 'type' => 'money_full'],
            ['label' => 'Net book value', 'field' => 'net_book_value', 'type' => 'money_full'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Total asset cost', 'value' => fn () => money_short(FixedAsset::sum('acquisition_cost')), 'highlight' => true],
            ['label' => 'Net book value', 'value' => fn () => money_short(FixedAsset::sum('net_book_value'))],
            ['label' => 'Depreciation YTD', 'value' => fn () => money_short(AssetDepreciation::sum('amount'))],
            ['label' => 'Assets in use', 'value' => fn () => number_format(FixedAsset::where('status', 'in_use')->count())],
        ],
        'form' => [
            'title' => 'Register asset',
            'fields' => [
                ['name' => 'name', 'label' => 'Description', 'required' => true],
                ['name' => 'category', 'label' => 'Category', 'type' => 'select', 'options' => ['Motor vehicle' => 'Motor vehicle', 'Building' => 'Building', 'IT equipment' => 'IT equipment', 'Furniture' => 'Furniture', 'Machinery' => 'Machinery', 'Land' => 'Land'], 'required' => true],
                ['name' => 'location', 'label' => 'Location'],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions],
                ['name' => 'custodian_id', 'label' => 'Custodian', 'type' => 'select', 'options' => $userOptions],
                ['name' => 'acquisition_date', 'label' => 'Acquisition date', 'type' => 'date'],
                ['name' => 'acquisition_cost', 'label' => 'Acquisition cost (TZS)', 'type' => 'number', 'required' => true],
                ['name' => 'residual_value', 'label' => 'Residual value (TZS)', 'type' => 'number'],
                ['name' => 'useful_life_years', 'label' => 'Useful life (years)', 'type' => 'number', 'default' => 5],
            ],
        ],
        'store' => function (array $data) {
            $data['asset_code'] = reference(FixedAsset::class, 'asset_code', 'FA', 4);
            $data['organization_id'] = Organization::current()?->id;
            $cost = (float) ($data['acquisition_cost'] ?? 0);
            $residual = (float) ($data['residual_value'] ?? 0);
            $data['net_book_value'] = $cost;
            $data['accumulated_depreciation'] = 0;
            $data['status'] = 'in_use';

            return FixedAsset::create($data);
        },
        'editable' => 'asset.update',
        'update' => function ($asset, array $data) {
            $asset->fill($data);
            // Keep net book value consistent with cost less accumulated depreciation.
            $asset->net_book_value = round((float) $asset->acquisition_cost - (float) $asset->accumulated_depreciation, 2);
            $asset->save();
        },
    ],

    /* ------------------------------------------------------------------ */
    'governance' => [
        'title' => 'Governance & AGM',
        'subtitle' => 'Board, committees, meetings, resolutions and annual general meeting',
        'permission' => 'governance.view',
        'model' => Meeting::class,
        'with' => ['committee'],
        'search' => ['meeting_no', 'title', 'type'],
        'sort' => ['meeting_no', 'scheduled_on', 'status'],
        'default_sort' => 'scheduled_on',
        'columns' => [
            ['label' => 'Meeting', 'field' => 'meeting_no', 'type' => 'strong'],
            ['label' => 'Title', 'field' => 'title'],
            ['label' => 'Type', 'field' => 'type', 'type' => 'title'],
            ['label' => 'Date', 'field' => 'scheduled_on', 'type' => 'date'],
            ['label' => 'Attendance', 'field' => 'attendance_count', 'type' => 'number'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Board members', 'value' => fn () => number_format(CommitteeMember::where('status', 'active')->count()), 'highlight' => true],
            ['label' => 'Meetings this year', 'value' => fn () => number_format(Meeting::whereYear('scheduled_on', now()->year)->count())],
            ['label' => 'Open action items', 'value' => fn () => number_format(ActionItem::where('status', 'open')->count())],
            ['label' => 'Resolutions passed', 'value' => fn () => number_format(Resolution::where('status', 'passed')->count())],
        ],
        'form' => [
            'title' => 'Schedule meeting',
            'fields' => [
                ['name' => 'title', 'label' => 'Title', 'required' => true],
                ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => ['board' => 'Board', 'credit_committee' => 'Credit committee', 'supervisory' => 'Supervisory committee', 'agm' => 'AGM'], 'required' => true],
                ['name' => 'scheduled_on', 'label' => 'Scheduled on', 'type' => 'date', 'required' => true],
                ['name' => 'venue', 'label' => 'Venue'],
                ['name' => 'agenda', 'label' => 'Agenda', 'type' => 'textarea'],
            ],
        ],
        'store' => function (array $data) {
            $data['meeting_no'] = reference(Meeting::class, 'meeting_no', 'M', 4);
            $data['organization_id'] = Organization::current()?->id;
            $data['status'] = 'scheduled';

            return Meeting::create($data);
        },
        'editable' => 'meeting.manage',
    ],

    /* ------------------------------------------------------------------ */
    'crm' => [
        'title' => 'CRM & member support',
        'subtitle' => 'Inquiries, complaints, escalation and service levels',
        'permission' => 'crm.view',
        'model' => Ticket::class,
        'with' => ['member', 'assignee'],
        'search' => ['ticket_no', 'subject', 'category'],
        'sort' => ['ticket_no', 'status', 'priority', 'created_at'],
        'default_sort' => 'ticket_no',
        'columns' => [
            ['label' => 'Ticket', 'field' => 'ticket_no', 'type' => 'strong'],
            ['label' => 'Member', 'field' => 'member.full_name'],
            ['label' => 'Category', 'field' => 'category'],
            ['label' => 'Assigned', 'field' => 'assignee.name'],
            ['label' => 'Priority', 'field' => 'priority', 'type' => 'title'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Open tickets', 'value' => fn () => number_format(Ticket::where('status', 'open')->count()), 'highlight' => true],
            ['label' => 'In progress', 'value' => fn () => number_format(Ticket::whereIn('status', ['in_progress', 'escalated'])->count())],
            ['label' => 'Resolved', 'value' => fn () => number_format(Ticket::where('status', 'resolved')->count())],
            ['label' => 'Total tickets', 'value' => fn () => number_format(Ticket::count())],
        ],
        'form' => [
            'title' => 'Open ticket',
            'fields' => [
                ['name' => 'member_id', 'label' => 'Member', 'type' => 'select', 'options' => $memberOptions],
                ['name' => 'category', 'label' => 'Category', 'required' => true],
                ['name' => 'subject', 'label' => 'Subject', 'required' => true],
                ['name' => 'description', 'label' => 'Description', 'type' => 'textarea'],
                ['name' => 'assigned_to', 'label' => 'Assign to', 'type' => 'select', 'options' => $userOptions],
                ['name' => 'priority', 'label' => 'Priority', 'type' => 'select', 'options' => ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent']],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'], 'default' => 'open'],
            ],
        ],
        'store' => function (array $data) {
            $data['ticket_no'] = reference(Ticket::class, 'ticket_no', 'TK', 4);

            return Ticket::create($data);
        },
        'editable' => 'crm.manage',
        'deletable' => 'crm.manage',
    ],

    /* ------------------------------------------------------------------ */
    'audit' => [
        'title' => 'Internal audit',
        'subtitle' => 'Audit planning, findings, corrective actions and follow-up',
        'permission' => 'audit.view',
        'model' => AuditFinding::class,
        'search' => ['ref_no', 'title', 'area', 'owner'],
        'sort' => ['ref_no', 'risk_rating', 'due_on', 'status'],
        'default_sort' => 'ref_no',
        'columns' => [
            ['label' => 'Finding', 'field' => 'ref_no', 'type' => 'strong'],
            ['label' => 'Area', 'field' => 'area'],
            ['label' => 'Risk rating', 'field' => 'risk_rating', 'type' => 'pill'],
            ['label' => 'Owner', 'field' => 'owner'],
            ['label' => 'Due', 'field' => 'due_on', 'type' => 'date'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Open findings', 'value' => fn () => number_format(AuditFinding::where('status', 'open')->count()), 'highlight' => true],
            ['label' => 'High risk', 'value' => fn () => number_format(AuditFinding::where('risk_rating', 'high')->count())],
            ['label' => 'In progress', 'value' => fn () => number_format(AuditFinding::where('status', 'in_progress')->count())],
            ['label' => 'Closed', 'value' => fn () => number_format(AuditFinding::where('status', 'closed')->count())],
        ],
        'form' => [
            'title' => 'Log finding',
            'fields' => [
                ['name' => 'title', 'label' => 'Title', 'required' => true],
                ['name' => 'area', 'label' => 'Audit area', 'required' => true],
                ['name' => 'risk_rating', 'label' => 'Risk rating', 'type' => 'select', 'options' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'], 'required' => true],
                ['name' => 'owner', 'label' => 'Owner'],
                ['name' => 'due_on', 'label' => 'Due on', 'type' => 'date'],
                ['name' => 'recommendation', 'label' => 'Recommendation', 'type' => 'textarea'],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['open' => 'Open', 'in_progress' => 'In progress', 'closed' => 'Closed']],
            ],
        ],
        'store' => function (array $data) {
            $data['ref_no'] = reference(AuditFinding::class, 'ref_no', 'AF', 4);
            $data['organization_id'] = Organization::current()?->id;

            return AuditFinding::create($data);
        },
        'editable' => 'audit.manage',
        'deletable' => 'audit.manage',
    ],

    /* ------------------------------------------------------------------ */
    'risk' => [
        'title' => 'Risk & compliance',
        'subtitle' => 'Risk register, KYC, AML monitoring and regulatory reporting',
        'permission' => 'risk.view',
        'model' => Risk::class,
        'search' => ['ref_no', 'title', 'category', 'owner'],
        'sort' => ['ref_no', 'score', 'rating', 'status'],
        'default_sort' => 'ref_no',
        'columns' => [
            ['label' => 'Ref', 'field' => 'ref_no', 'type' => 'strong'],
            ['label' => 'Risk', 'field' => 'title'],
            ['label' => 'Category', 'field' => 'category'],
            ['label' => 'Score', 'value' => fn ($r) => $r->score.' · '.$r->rating],
            ['label' => 'Owner', 'field' => 'owner'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Registered risks', 'value' => fn () => number_format(Risk::count()), 'highlight' => true],
            ['label' => 'High or critical', 'value' => fn () => number_format(Risk::high()->count())],
            ['label' => 'Open compliance findings', 'value' => fn () => number_format(ComplianceFinding::where('status', 'open')->count())],
            ['label' => 'AML alerts open', 'value' => fn () => number_format(SuspiciousActivity::where('status', 'open')->count())],
        ],
        'form' => [
            'title' => 'Register risk',
            'fields' => [
                ['name' => 'title', 'label' => 'Risk title', 'required' => true],
                ['name' => 'category', 'label' => 'Category', 'type' => 'select', 'options' => ['Credit' => 'Credit', 'Operational' => 'Operational', 'Compliance' => 'Compliance', 'Financial' => 'Financial', 'Strategic' => 'Strategic'], 'required' => true],
                ['name' => 'likelihood', 'label' => 'Likelihood (1-5)', 'type' => 'number', 'default' => 3],
                ['name' => 'impact', 'label' => 'Impact (1-5)', 'type' => 'number', 'default' => 3],
                ['name' => 'owner', 'label' => 'Owner'],
                ['name' => 'mitigation_plan', 'label' => 'Mitigation plan', 'type' => 'textarea'],
            ],
        ],
        'store' => function (array $data) {
            $data['ref_no'] = reference(Risk::class, 'ref_no', 'RK', 3);
            $data['organization_id'] = Organization::current()?->id;
            $data['score'] = (int) ($data['likelihood'] ?? 1) * (int) ($data['impact'] ?? 1);
            $data['rating'] = $data['score'] >= 15 ? 'High' : ($data['score'] >= 8 ? 'Medium' : 'Low');
            $data['status'] = $data['status'] ?? 'open';

            return Risk::create($data);
        },
        'editable' => 'risk.manage',
        'deletable' => 'risk.manage',
        'update' => function ($risk, array $data) {
            $risk->fill($data);
            $risk->score = (int) ($risk->likelihood ?? 1) * (int) ($risk->impact ?? 1);
            $risk->rating = $risk->score >= 15 ? 'High' : ($risk->score >= 8 ? 'Medium' : 'Low');
            $risk->save();
        },
    ],

    /* ------------------------------------------------------------------ */
    'fraud' => [
        'title' => 'Fraud detection',
        'subtitle' => 'Anomaly alerts, investigation cases and outcomes',
        'permission' => 'fraud.view',
        'model' => SuspiciousActivity::class,
        'with' => ['member'],
        'search' => ['ref_no', 'type', 'description'],
        'sort' => ['ref_no', 'amount', 'severity', 'status'],
        'default_sort' => 'ref_no',
        'columns' => [
            ['label' => 'Alert', 'field' => 'ref_no', 'type' => 'strong'],
            ['label' => 'Type', 'field' => 'type'],
            ['label' => 'Member', 'field' => 'member.full_name'],
            ['label' => 'Amount', 'field' => 'amount', 'type' => 'money_full'],
            ['label' => 'Severity', 'field' => 'severity', 'type' => 'pill'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Open alerts', 'value' => fn () => number_format(SuspiciousActivity::where('status', 'open')->count()), 'highlight' => true],
            ['label' => 'Under investigation', 'value' => fn () => number_format(SuspiciousActivity::where('status', 'investigating')->count())],
            ['label' => 'High severity', 'value' => fn () => number_format(SuspiciousActivity::where('severity', 'high')->count())],
            ['label' => 'Resolved', 'value' => fn () => number_format(SuspiciousActivity::where('status', 'resolved')->count())],
        ],
        'form' => [
            'title' => 'Raise alert',
            'fields' => [
                ['name' => 'type', 'label' => 'Alert type', 'required' => true],
                ['name' => 'member_id', 'label' => 'Member', 'type' => 'select', 'options' => $memberOptions],
                ['name' => 'amount', 'label' => 'Amount (TZS)', 'type' => 'number'],
                ['name' => 'channel', 'label' => 'Channel'],
                ['name' => 'severity', 'label' => 'Severity', 'type' => 'select', 'options' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['open' => 'Open', 'investigating' => 'Investigating', 'resolved' => 'Resolved', 'reported' => 'Reported'], 'default' => 'open'],
                ['name' => 'description', 'label' => 'Description', 'type' => 'textarea'],
            ],
        ],
        'store' => function (array $data) {
            $data['ref_no'] = reference(SuspiciousActivity::class, 'ref_no', 'AL', 4);
            $data['raised_at'] = now();
            $data['status'] = $data['status'] ?? 'open';

            return SuspiciousActivity::create($data);
        },
        'editable' => 'fraud.investigate',
    ],

    /* ------------------------------------------------------------------ */
    'ai' => [
        'title' => 'AI insights',
        'subtitle' => 'Assistive analysis with mandatory human oversight',
        'permission' => 'ai.view',
        'model' => AiInsight::class,
        'with' => ['reviewer'],
        'search' => ['title', 'module'],
        'sort' => ['title', 'confidence', 'status', 'generated_at'],
        'default_sort' => 'generated_at',
        'columns' => [
            ['label' => 'Insight', 'field' => 'title', 'type' => 'strong'],
            ['label' => 'Module', 'field' => 'module'],
            ['label' => 'Generated', 'field' => 'generated_at', 'type' => 'datetime'],
            ['label' => 'Confidence', 'field' => 'confidence', 'type' => 'pct', 'decimals' => 0],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Insights generated', 'value' => fn () => number_format(AiInsight::count()), 'highlight' => true],
            ['label' => 'Awaiting review', 'value' => fn () => number_format(AiInsight::where('status', 'pending_review')->count())],
            ['label' => 'Reviewed', 'value' => fn () => number_format(AiInsight::where('status', 'reviewed')->count())],
            ['label' => 'Average confidence', 'value' => fn () => pct(AiInsight::avg('confidence') ?? 0, 0)],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'portal' => [
        'title' => 'Member self-service portal',
        'subtitle' => 'Secure member access to accounts, applications and statements',
        'permission' => 'portal.view',
        'model' => PortalActivity::class,
        'with' => ['member'],
        'search' => ['activity', 'detail', 'channel'],
        'sort' => ['occurred_at', 'activity', 'status'],
        'default_sort' => 'occurred_at',
        'columns' => [
            ['label' => 'Activity', 'field' => 'activity', 'type' => 'strong'],
            ['label' => 'Member', 'field' => 'member.full_name'],
            ['label' => 'Channel', 'field' => 'channel', 'type' => 'title'],
            ['label' => 'Detail', 'field' => 'detail'],
            ['label' => 'Time', 'field' => 'occurred_at', 'type' => 'datetime'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Portal users', 'value' => fn () => number_format(Member::where('status', 'active')->count()), 'highlight' => true],
            ['label' => 'Activities today', 'value' => fn () => number_format(PortalActivity::whereDate('occurred_at', today())->count())],
            ['label' => 'Loan applications online', 'value' => fn () => number_format(PortalActivity::where('activity', 'like', '%Loan application%')->count())],
            ['label' => 'Statements downloaded', 'value' => fn () => number_format(PortalActivity::where('activity', 'like', '%Statement%')->count())],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'notifications' => [
        'title' => 'Notifications & communication',
        'subtitle' => 'SMS, email, in-app and push with delivery tracking',
        'permission' => 'notification.view',
        'model' => Notification::class,
        'with' => ['user'],
        'search' => ['title', 'body', 'type'],
        'sort' => ['created_at', 'type', 'level'],
        'default_sort' => 'created_at',
        'columns' => [
            ['label' => 'Title', 'field' => 'title', 'type' => 'strong'],
            ['label' => 'Type', 'field' => 'type', 'type' => 'title'],
            ['label' => 'Recipient', 'field' => 'user.name'],
            ['label' => 'Level', 'field' => 'level', 'type' => 'pill'],
            ['label' => 'Sent', 'field' => 'created_at', 'type' => 'datetime'],
            ['label' => 'Status', 'value' => fn ($n) => $n->read_at ? 'Read' : 'Delivered'],
            ['label' => 'State', 'value' => fn ($n) => $n->read_at ? 'read' : 'delivered', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Sent today', 'value' => fn () => number_format(Notification::whereDate('created_at', today())->count()), 'highlight' => true],
            ['label' => 'Unread', 'value' => fn () => number_format(Notification::whereNull('read_at')->count())],
            ['label' => 'Total notices', 'value' => fn () => number_format(Notification::count())],
            ['label' => 'Warning level', 'value' => fn () => number_format(Notification::whereIn('level', ['warning', 'critical'])->count())],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'documents' => [
        'title' => 'Document management',
        'subtitle' => 'Repository, versioning, expiry control and e-signature',
        'permission' => 'document.view',
        'model' => Document::class,
        'with' => ['uploader'],
        'search' => ['title', 'category', 'original_name'],
        'sort' => ['title', 'category', 'expiry_on', 'status'],
        'default_sort' => 'title',
        'columns' => [
            ['label' => 'Document', 'field' => 'title', 'type' => 'strong'],
            ['label' => 'Category', 'field' => 'category'],
            ['label' => 'Version', 'field' => 'version', 'type' => 'number'],
            ['label' => 'Uploaded by', 'field' => 'uploader.name'],
            ['label' => 'Expiry', 'field' => 'expiry_on', 'type' => 'date'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Documents stored', 'value' => fn () => number_format(Document::count()), 'highlight' => true],
            ['label' => 'Pending verification', 'value' => fn () => number_format(Document::where('status', 'pending')->count())],
            ['label' => 'Expiring soon', 'value' => fn () => number_format(Document::whereNotNull('expiry_on')->where('expiry_on', '<=', now()->addDays(30))->count())],
            ['label' => 'Verified', 'value' => fn () => number_format(Document::where('status', 'verified')->count())],
        ],
        'form' => [
            'title' => 'Register document',
            'fields' => [
                ['name' => 'title', 'label' => 'Title', 'required' => true],
                ['name' => 'category', 'label' => 'Category', 'type' => 'select', 'options' => ['KYC' => 'KYC', 'Loan' => 'Loan', 'Governance' => 'Governance', 'Asset' => 'Asset', 'HR' => 'HR', 'Collateral' => 'Collateral'], 'required' => true],
                ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => $branchOptions],
                ['name' => 'expiry_on', 'label' => 'Expiry date', 'type' => 'date'],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['pending' => 'Pending', 'verified' => 'Verified', 'expiring' => 'Expiring', 'signed' => 'Signed']],
            ],
        ],
        'store' => function (array $data) {
            $data['organization_id'] = Organization::current()?->id;
            $data['uploaded_by'] = auth()->id();
            $data['version'] = 1;

            return Document::create($data);
        },
        'editable' => 'document.upload',
        'update_exclude' => ['status'],
        'deletable' => 'document.delete',
    ],

    /* ------------------------------------------------------------------ */
    'workflows' => [
        'title' => 'Workflow automation',
        'subtitle' => 'Approval hierarchies, delegation, escalation and versioning',
        'permission' => 'workflow.view',
        'model' => ApprovalRequest::class,
        'with' => ['approver'],
        'search' => ['workflow', 'transaction_ref', 'current_step'],
        'sort' => ['workflow', 'amount', 'created_at', 'status'],
        'default_sort' => 'created_at',
        'columns' => [
            ['label' => 'Workflow', 'field' => 'workflow', 'type' => 'strong'],
            ['label' => 'Transaction', 'field' => 'transaction_ref'],
            ['label' => 'Current step', 'field' => 'current_step'],
            ['label' => 'Approver', 'field' => 'approver.name'],
            ['label' => 'Amount', 'field' => 'amount', 'type' => 'money_full'],
            ['label' => 'Status', 'field' => 'status', 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'Pending approvals', 'value' => fn () => number_format(ApprovalRequest::where('status', 'pending')->count()), 'highlight' => true],
            ['label' => 'Approved', 'value' => fn () => number_format(ApprovalRequest::where('status', 'approved')->count())],
            ['label' => 'Escalated', 'value' => fn () => number_format(ApprovalRequest::where('status', 'escalated')->count())],
            ['label' => 'Value awaiting approval', 'value' => fn () => money_short(ApprovalRequest::where('status', 'pending')->sum('amount'))],
        ],
    ],

    /* ------------------------------------------------------------------ */
    'audit-log' => [
        'title' => 'Audit log & system health',
        'subtitle' => 'Signed audit trail, access history and monitoring',
        'permission' => 'systemlog.view',
        'model' => ActivityLog::class,
        'with' => ['user'],
        'search' => ['action', 'description', 'ip'],
        'sort' => ['created_at', 'action'],
        'default_sort' => 'created_at',
        'columns' => [
            ['label' => 'Time', 'field' => 'created_at', 'type' => 'datetime'],
            ['label' => 'User', 'field' => 'user.name'],
            ['label' => 'Action', 'field' => 'action'],
            ['label' => 'Description', 'field' => 'description'],
            ['label' => 'IP', 'field' => 'ip'],
        ],
        'kpis' => [
            ['label' => 'Entries today', 'value' => fn () => number_format(ActivityLog::whereDate('created_at', today())->count()), 'highlight' => true],
            ['label' => 'Failed logins', 'value' => fn () => number_format(LoginHistory::where('status', 'failed')->count())],
            ['label' => 'Privileged actions', 'value' => fn () => number_format(ActivityLog::where('action', 'like', '%approve%')->count())],
            ['label' => 'Total entries', 'value' => fn () => number_format(ActivityLog::count())],
        ],
        'rows_only' => true,
    ],

    /* ------------------------------------------------------------------ */
    'users' => [
        'title' => 'Users & roles',
        'subtitle' => 'RBAC, maker-checker, delegated access and MFA',
        'permission' => 'staff.view',
        'model' => User::class,
        'with' => ['roles', 'branch', 'department'],
        'search' => ['name', 'email', 'username', 'employee_no'],
        'sort' => ['name', 'username', 'employee_no', 'email', 'status', 'last_login_at'],
        'default_sort' => 'name',
        'filters' => [
            'status' => [
                'label' => 'Status',
                'options' => ['active' => 'Active', 'suspended' => 'Suspended'],
                'apply' => fn ($query, $value) => $value === 'active'
                    ? $query->where('is_active', true)
                    : $query->where('is_active', false),
            ],
            'role_id' => [
                'label' => 'Role',
                'options' => fn () => Role::query()->orderBy('name')->pluck('name', 'id')->all(),
                'apply' => fn ($query, $value) => $query->whereHas('roles', fn ($r) => $r->where('roles.id', $value)),
            ],
            'branch_id' => ['label' => 'Branch', 'options' => $branchOptions],
            'mfa' => [
                'label' => 'MFA',
                'options' => ['enabled' => 'Enabled', 'disabled' => 'Disabled'],
                'apply' => fn ($query, $value) => $query->where('two_factor_enabled', $value === 'enabled'),
            ],
            'locked' => [
                'label' => 'Locked',
                'options' => ['locked' => 'Locked', 'unlocked' => 'Unlocked'],
                'apply' => fn ($query, $value) => $value === 'locked'
                    ? $query->where('locked_until', '>', now())
                    : $query->where(fn ($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<=', now())),
            ],
        ],
        'columns' => [
            ['label' => 'User', 'type' => 'avatar', 'value' => fn (User $u) => [
                'url' => $u->avatarUrl(),
                'name' => $u->name,
                'initials' => $u->initials(),
            ]],
            ['label' => 'Username', 'field' => 'username'],
            ['label' => 'Employee No', 'field' => 'employee_no'],
            ['label' => 'Email', 'field' => 'email'],
            ['label' => 'Role', 'value' => fn ($u) => $u->primaryRole()?->name ?? '—'],
            ['label' => 'Branch', 'field' => 'branch.name'],
            ['label' => 'MFA', 'value' => fn ($u) => $u->two_factor_enabled ? 'Enabled' : 'Disabled'],
            ['label' => 'Last login', 'field' => 'last_login_at', 'type' => 'datetime'],
            ['label' => 'Status', 'value' => fn ($u) => $u->isLocked() ? 'locked' : ($u->is_active ? 'active' : 'suspended'), 'type' => 'pill'],
        ],
        'kpis' => [
            ['label' => 'System users', 'value' => fn () => number_format(User::count()), 'highlight' => true],
            ['label' => 'Roles', 'value' => fn () => number_format(Role::count())],
            ['label' => 'Active accounts', 'value' => fn () => number_format(User::where('is_active', true)->count())],
            ['label' => 'Suspended accounts', 'value' => fn () => number_format(User::where('is_active', false)->count())],
        ],
        'extras' => 'modules.partials.user-extras',
        'detail' => true,
        'detail_view' => 'modules.partials.user-detail',
        'toolbar_actions' => fn () => view('modules.users.toolbar')->render(),
        'row_actions' => fn (User $user) => view('modules.users.row-actions', ['user' => $user])->render(),
        'panel_actions' => fn (User $user) => view('modules.users.panel-actions', ['user' => $user])->render(),
    ],
];
