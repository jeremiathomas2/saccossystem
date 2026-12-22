<?php

/*
|--------------------------------------------------------------------------
| SACCOS MIS configuration
|--------------------------------------------------------------------------
| Roles, permissions, navigation and institutional defaults. Values here
| are seed data for the RBAC tables and the source of truth for navigation
| visibility. No closures are stored here so that config:cache is safe.
*/

return [

    'currency' => env('SACCOS_CURRENCY', 'TZS'),

    'institution' => [
        'name' => 'Umoja Savings and Credit Cooperative Society',
        'short_name' => 'UMOJA SACCOS',
        'registration_no' => 'SACCOS/TZ/2009/01482',
        'tin' => '108-472-913',
        'email' => 'info@umojasaccos.co.tz',
        'phone' => '+255 22 212 8800',
        'address' => 'Plot 24, Nyerere Road',
        'region' => 'Mwanza',
        'district' => 'Nyamagana',
    ],

    /*
    | Demonstration password for every seeded staff account.
    | Development only — never used in production.
    */
    'demo_password' => 'Saccos@2026!',

    'security' => [
        'max_failed_attempts' => 5,
        'lockout_minutes' => 15,
        'session_timeout_minutes' => 120,
        'password_min_length' => 12,
        'password_expiry_days' => 90,
    ],

    /*
    |--------------------------------------------------------------------------
    | Permission catalogue (grouped)
    |--------------------------------------------------------------------------
    */
    'permission_groups' => [
        'Organization' => [
            'organization.view' => 'View organization profile',
            'organization.manage' => 'Manage organization profile',
            'branch.view' => 'View branches',
            'branch.manage' => 'Manage branches',
            'department.view' => 'View departments',
            'department.manage' => 'Manage departments',
        ],
        'Staff & Access' => [
            'staff.view' => 'View staff and users',
            'staff.create' => 'Register staff',
            'staff.update' => 'Update staff',
            'staff.delete' => 'Delete staff',
            'staff.suspend' => 'Suspend or reactivate staff',
            'role.view' => 'View roles',
            'role.manage' => 'Manage roles and permissions',
            'settings.view' => 'View system configuration',
            'settings.manage' => 'Manage system configuration',
            'systemlog.view' => 'View audit log and system health',
        ],
        'Membership' => [
            'member.view' => 'View members',
            'member.create' => 'Register members',
            'member.update' => 'Update member records',
            'member.delete' => 'Delete member records',
            'member.verify' => 'Verify member applications',
            'member.activate' => 'Activate or suspend members',
            'member.exit' => 'Process member exit',
            'member.transfer' => 'Transfer members between branches',
        ],
        'Shares' => [
            'share.view' => 'View shares and capital',
            'share.create' => 'Record share purchases',
            'share.update' => 'Update share accounts',
            'share.approve' => 'Approve share transactions',
            'share.dividend' => 'Calculate and allocate dividends',
        ],
        'Savings & Deposits' => [
            'savings.view' => 'View savings accounts',
            'savings.create' => 'Open savings accounts',
            'savings.transaction' => 'Post savings transactions',
            'savings.approve' => 'Approve savings transactions',
            'savings.close' => 'Close savings accounts',
            'deposit.view' => 'View deposit accounts',
            'deposit.create' => 'Open deposit accounts',
            'deposit.transaction' => 'Post deposit transactions',
            'deposit.approve' => 'Approve deposit transactions',
        ],
        'Credit' => [
            'loan.view' => 'View loans',
            'loan.create' => 'Register loan applications',
            'loan.assess' => 'Assess loan applications',
            'loan.recommend' => 'Recommend loans',
            'loan.approve' => 'Approve or reject loans',
            'loan.disburse' => 'Disburse loans',
            'loan.repay' => 'Post loan repayments',
            'loan.restructure' => 'Restructure loans',
            'loan.writeoff' => 'Write off loans',
            'guarantee.view' => 'View guarantors and collateral',
            'guarantee.manage' => 'Manage guarantors and collateral',
        ],
        'Finance' => [
            'accounting.view' => 'View general ledger',
            'journal.create' => 'Create journal entries',
            'journal.post' => 'Post journal entries',
            'journal.reverse' => 'Reverse posted journals',
            'period.close' => 'Close fiscal periods',
            'statement.view' => 'View financial statements',
            'bank.reconcile' => 'Perform bank reconciliation',
            'cashier.view' => 'View cashier operations',
            'cashier.open' => 'Open teller session',
            'cashier.transaction' => 'Post cash transactions',
            'cashier.close' => 'Close teller session',
            'cashier.reconcile' => 'Reconcile cash drawer',
            'budget.view' => 'View budgets',
            'budget.create' => 'Prepare budgets',
            'budget.approve' => 'Approve budgets',
            'expense.view' => 'View expenses',
            'expense.create' => 'Raise expenses',
            'expense.approve' => 'Approve expenses',
            'expense.pay' => 'Pay expenses',
            'payment.view' => 'View payments',
            'payment.create' => 'Initiate payments',
            'payment.reconcile' => 'Reconcile payments',
        ],
        'Operations' => [
            'hr.view' => 'View HR records',
            'hr.manage' => 'Manage employees',
            'hr.payroll.prepare' => 'Prepare payroll',
            'hr.payroll.approve' => 'Approve payroll',
            'hr.leave.approve' => 'Approve leave',
            'procurement.view' => 'View procurement',
            'procurement.create' => 'Raise procurement requests',
            'procurement.approve' => 'Approve procurement',
            'inventory.view' => 'View inventory',
            'inventory.manage' => 'Manage inventory',
            'asset.view' => 'View fixed assets',
            'asset.create' => 'Register fixed assets',
            'asset.update' => 'Update fixed assets',
            'asset.depreciate' => 'Run depreciation',
            'asset.dispose' => 'Dispose fixed assets',
            'governance.view' => 'View governance records',
            'governance.manage' => 'Manage governance records',
            'meeting.manage' => 'Manage meetings',
            'resolution.manage' => 'Manage resolutions',
            'crm.view' => 'View CRM and support',
            'crm.manage' => 'Manage tickets',
            'ticket.assign' => 'Assign tickets',
        ],
        'Assurance' => [
            'audit.view' => 'View internal audit',
            'audit.manage' => 'Manage audit plan',
            'audit.finding.create' => 'Log audit findings',
            'risk.view' => 'View risk register',
            'risk.manage' => 'Manage risks',
            'compliance.view' => 'View compliance',
            'compliance.manage' => 'Manage compliance findings',
            'aml.view' => 'View AML monitoring',
            'fraud.view' => 'View fraud alerts',
            'fraud.investigate' => 'Investigate fraud alerts',
            'intelligence.view' => 'View financial intelligence',
            'ai.view' => 'View AI insights',
            'ai.review' => 'Review AI insights',
        ],
        'Platform' => [
            'report.view' => 'View reports',
            'report.export' => 'Export reports',
            'report.schedule' => 'Schedule reports',
            'portal.view' => 'View member portal activity',
            'portal.manage' => 'Manage member portal',
            'notification.view' => 'View notifications',
            'notification.manage' => 'Manage notification templates',
            'notification.send' => 'Send notifications',
            'document.view' => 'View documents',
            'document.upload' => 'Upload documents',
            'document.verify' => 'Verify documents',
            'document.delete' => 'Delete documents',
            'workflow.view' => 'View workflows',
            'workflow.manage' => 'Configure workflows',
            'approval.act' => 'Act on approvals',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    | `dashboard` selects the role dashboard view. `permissions` lists granted
    | permission slugs; "*" grants everything.
    */
    'roles' => [
        'super-admin' => [
            'name' => 'Super Administrator',
            'dashboard' => 'admin',
            'approval_limit' => 0,
            'permissions' => ['*'],
        ],
        'general-manager' => [
            'name' => 'General Manager',
            'dashboard' => 'management',
            'approval_limit' => 500000000,
            'permissions' => [
                'organization.view', 'branch.view', 'department.view',
                'staff.view', 'role.view',
                'member.view', 'member.verify', 'member.activate',
                'share.view', 'share.approve', 'share.dividend',
                'savings.view', 'deposit.view',
                'loan.view', 'loan.approve', 'loan.restructure', 'loan.writeoff', 'guarantee.view',
                'accounting.view', 'statement.view', 'journal.post', 'period.close',
                'cashier.view', 'budget.view', 'budget.approve',
                'expense.view', 'expense.approve', 'payment.view',
                'hr.view', 'hr.payroll.approve',
                'procurement.view', 'procurement.approve', 'inventory.view',
                'asset.view', 'governance.view', 'meeting.manage', 'resolution.manage',
                'crm.view', 'audit.view', 'risk.view', 'compliance.view',
                'intelligence.view', 'ai.view', 'ai.review',
                'report.view', 'report.export', 'portal.view', 'notification.view',
                'document.view', 'workflow.view', 'approval.act',
            ],
        ],
        'branch-manager' => [
            'name' => 'Branch Manager',
            'dashboard' => 'branch',
            'approval_limit' => 50000000,
            'permissions' => [
                'organization.view', 'branch.view', 'department.view',
                'staff.view', 'staff.create', 'staff.update',
                'member.view', 'member.create', 'member.update', 'member.verify', 'member.activate', 'member.transfer',
                'share.view', 'share.create', 'share.approve',
                'savings.view', 'savings.create', 'savings.transaction', 'savings.approve',
                'deposit.view', 'deposit.create', 'deposit.transaction',
                'loan.view', 'loan.assess', 'loan.recommend', 'loan.approve', 'loan.disburse', 'loan.repay', 'guarantee.view', 'guarantee.manage',
                'accounting.view', 'statement.view',
                'cashier.view', 'cashier.reconcile',
                'budget.view', 'expense.view', 'expense.create', 'expense.approve',
                'hr.view', 'procurement.view', 'procurement.create', 'inventory.view',
                'asset.view', 'governance.view', 'crm.view', 'crm.manage', 'ticket.assign',
                'report.view', 'report.export', 'portal.view', 'notification.view',
                'notification.send', 'document.view', 'document.upload', 'workflow.view', 'approval.act',
            ],
        ],
        'accountant' => [
            'name' => 'Accountant',
            'dashboard' => 'accounting',
            'approval_limit' => 10000000,
            'permissions' => [
                'organization.view', 'branch.view',
                'member.view', 'share.view', 'savings.view', 'deposit.view', 'loan.view',
                'accounting.view', 'journal.create', 'journal.post', 'journal.reverse', 'statement.view', 'bank.reconcile',
                'cashier.view', 'cashier.reconcile', 'budget.view', 'budget.create',
                'expense.view', 'expense.create', 'expense.pay', 'payment.view', 'payment.create', 'payment.reconcile',
                'asset.view', 'asset.depreciate', 'report.view', 'report.export', 'notification.view', 'document.view',
            ],
        ],
        'cashier' => [
            'name' => 'Cashier / Teller',
            'dashboard' => 'cashier',
            'approval_limit' => 0,
            'permissions' => [
                'member.view', 'savings.view', 'savings.transaction', 'deposit.view', 'deposit.transaction',
                'loan.view', 'loan.repay', 'share.view', 'share.create',
                'cashier.view', 'cashier.open', 'cashier.transaction', 'cashier.close', 'cashier.reconcile',
                'payment.view', 'payment.create', 'notification.view', 'document.view', 'report.view',
            ],
        ],
        'loan-officer' => [
            'name' => 'Loan Officer',
            'dashboard' => 'credit',
            'approval_limit' => 0,
            'permissions' => [
                'member.view', 'savings.view', 'share.view', 'deposit.view',
                'loan.view', 'loan.create', 'loan.assess', 'loan.recommend',
                'guarantee.view', 'guarantee.manage', 'report.view', 'document.view', 'document.upload',
                'notification.view', 'crm.view', 'workflow.view',
            ],
        ],
        'credit-manager' => [
            'name' => 'Credit Manager',
            'dashboard' => 'credit',
            'approval_limit' => 100000000,
            'permissions' => [
                'member.view', 'savings.view', 'share.view', 'deposit.view',
                'loan.view', 'loan.assess', 'loan.recommend', 'loan.approve', 'loan.restructure', 'loan.writeoff', 'loan.disburse',
                'guarantee.view', 'guarantee.manage', 'accounting.view', 'report.view', 'report.export',
                'document.view', 'notification.view', 'workflow.view', 'approval.act',
            ],
        ],
        'membership-officer' => [
            'name' => 'Membership Officer',
            'dashboard' => 'membership',
            'approval_limit' => 0,
            'permissions' => [
                'member.view', 'member.create', 'member.update', 'member.verify', 'member.activate', 'member.exit', 'member.transfer',
                'share.view', 'share.create', 'savings.view', 'savings.create', 'deposit.view', 'deposit.create',
                'document.view', 'document.upload', 'document.verify', 'notification.view', 'notification.send',
                'report.view', 'report.export', 'crm.view', 'portal.view', 'workflow.view',
            ],
        ],
        'internal-auditor' => [
            'name' => 'Internal Auditor',
            'dashboard' => 'audit',
            'approval_limit' => 0,
            'permissions' => [
                'organization.view', 'branch.view', 'department.view', 'staff.view', 'role.view',
                'member.view', 'share.view', 'savings.view', 'deposit.view', 'loan.view', 'guarantee.view',
                'accounting.view', 'statement.view', 'journal.create', 'cashier.view',
                'budget.view', 'expense.view', 'payment.view', 'hr.view', 'procurement.view', 'inventory.view',
                'asset.view', 'governance.view', 'crm.view',
                'audit.view', 'audit.manage', 'audit.finding.create', 'risk.view', 'compliance.view', 'fraud.view',
                'intelligence.view', 'systemlog.view', 'report.view', 'report.export', 'document.view',
                'notification.view', 'workflow.view',
            ],
        ],
        'compliance-officer' => [
            'name' => 'Risk and Compliance Officer',
            'dashboard' => 'compliance',
            'approval_limit' => 0,
            'permissions' => [
                'organization.view', 'branch.view', 'member.view', 'share.view', 'savings.view', 'deposit.view',
                'loan.view', 'guarantee.view', 'accounting.view', 'cashier.view', 'asset.view',
                'audit.view', 'risk.view', 'risk.manage', 'compliance.view', 'compliance.manage', 'aml.view',
                'fraud.view', 'fraud.investigate', 'intelligence.view', 'systemlog.view',
                'report.view', 'report.export', 'document.view', 'notification.view', 'workflow.view',
            ],
        ],
        'board-member' => [
            'name' => 'Board / Committee Member',
            'dashboard' => 'governance',
            'approval_limit' => 200000000,
            'permissions' => [
                'organization.view', 'branch.view', 'member.view', 'share.view', 'savings.view', 'deposit.view',
                'loan.view', 'guarantee.view', 'accounting.view', 'statement.view', 'cashier.view',
                'budget.view', 'budget.approve', 'expense.view', 'payment.view',
                'hr.view', 'procurement.view', 'inventory.view', 'asset.view', 'crm.view',
                'audit.view', 'risk.view', 'compliance.view', 'intelligence.view', 'ai.view',
                'governance.view', 'governance.manage', 'meeting.manage', 'resolution.manage',
                'report.view', 'report.export', 'document.view', 'notification.view', 'approval.act', 'workflow.view',
            ],
        ],
        'hr-officer' => [
            'name' => 'Human Resource Officer',
            'dashboard' => 'hr',
            'approval_limit' => 5000000,
            'permissions' => [
                'organization.view', 'branch.view', 'department.view', 'staff.view', 'staff.create', 'staff.update',
                'hr.view', 'hr.manage', 'hr.payroll.prepare', 'hr.leave.approve',
                'expense.view', 'procurement.view', 'asset.view', 'report.view', 'report.export',
                'document.view', 'document.upload', 'notification.view', 'notification.send', 'workflow.view',
            ],
        ],
        'procurement-officer' => [
            'name' => 'Procurement / Inventory Officer',
            'dashboard' => 'procurement',
            'approval_limit' => 20000000,
            'permissions' => [
                'organization.view', 'branch.view', 'department.view',
                'procurement.view', 'procurement.create', 'procurement.approve',
                'inventory.view', 'inventory.manage', 'asset.view', 'asset.create',
                'expense.view', 'expense.create', 'payment.view', 'hr.view',
                'report.view', 'report.export', 'document.view', 'document.upload', 'notification.view', 'workflow.view',
            ],
        ],
        'customer-service' => [
            'name' => 'Customer Service Officer',
            'dashboard' => 'membership',
            'approval_limit' => 0,
            'permissions' => [
                'member.view', 'member.update', 'share.view', 'savings.view', 'deposit.view', 'loan.view',
                'crm.view', 'crm.manage', 'ticket.assign', 'document.view', 'document.upload',
                'notification.view', 'notification.send', 'report.view', 'portal.view',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo usernames — maps each role slug to the seeded login username.
    |--------------------------------------------------------------------------
    */
    'role_usernames' => [
        'super-admin' => 'superadmin',
        'general-manager' => 'generalmanager',
        'branch-manager' => 'branchmanager',
        'accountant' => 'accountant',
        'cashier' => 'cashier',
        'loan-officer' => 'loanofficer',
        'credit-manager' => 'creditmanager',
        'membership-officer' => 'membership',
        'internal-auditor' => 'auditor',
        'compliance-officer' => 'compliance',
        'board-member' => 'boardmember',
        'hr-officer' => 'hr',
        'procurement-officer' => 'procurement',
        'customer-service' => 'customerservice',
    ],

    /*
    |--------------------------------------------------------------------------
    | Navigation — grouped, mirrors the reference design sidebar.
    |--------------------------------------------------------------------------
    */
    'nav' => [
        ['group' => 'Overview', 'icon' => 'o', 'items' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'o', 'permission' => null],
        ]],
        ['group' => 'Membership', 'icon' => 'mem', 'items' => [
            ['key' => 'members', 'label' => 'Members', 'icon' => 'mem', 'permission' => 'member.view'],
            ['key' => 'shares', 'label' => 'Shares', 'icon' => 'shr', 'permission' => 'share.view'],
            ['key' => 'savings', 'label' => 'Savings', 'icon' => 'sav', 'permission' => 'savings.view'],
            ['key' => 'deposits', 'label' => 'Deposits', 'icon' => 'dep', 'permission' => 'deposit.view'],
        ]],
        ['group' => 'Credit', 'icon' => 'lon', 'items' => [
            ['key' => 'loans', 'label' => 'Loans', 'icon' => 'lon', 'permission' => 'loan.view'],
            ['key' => 'guarantors', 'label' => 'Guarantors & collateral', 'icon' => 'gty', 'permission' => 'guarantee.view'],
        ]],
        ['group' => 'Finance', 'icon' => 'acc', 'items' => [
            ['key' => 'accounting', 'label' => 'Accounting', 'icon' => 'acc', 'permission' => 'accounting.view'],
            ['key' => 'cashier', 'label' => 'Cashier & teller', 'icon' => 'tel', 'permission' => 'cashier.view'],
            ['key' => 'banking', 'label' => 'Banking & payments', 'icon' => 'bnk', 'permission' => 'payment.view'],
            ['key' => 'budget', 'label' => 'Budget & planning', 'icon' => 'bdg', 'permission' => 'budget.view'],
        ]],
        ['group' => 'Operations', 'icon' => 'prc', 'items' => [
            ['key' => 'hr', 'label' => 'HR & payroll', 'icon' => 'hr', 'permission' => 'hr.view'],
            ['key' => 'procurement', 'label' => 'Procurement & inventory', 'icon' => 'prc', 'permission' => 'procurement.view'],
            ['key' => 'assets', 'label' => 'Fixed assets', 'icon' => 'ast', 'permission' => 'asset.view'],
            ['key' => 'governance', 'label' => 'Governance & AGM', 'icon' => 'gov', 'permission' => 'governance.view'],
            ['key' => 'crm', 'label' => 'CRM & support', 'icon' => 'crm', 'permission' => 'crm.view'],
        ]],
        ['group' => 'Assurance', 'icon' => 'gty', 'items' => [
            ['key' => 'audit', 'label' => 'Internal audit', 'icon' => 'aud', 'permission' => 'audit.view'],
            ['key' => 'risk', 'label' => 'Risk & compliance', 'icon' => 'rsk', 'permission' => 'risk.view'],
            ['key' => 'fraud', 'label' => 'Fraud detection', 'icon' => 'frd', 'permission' => 'fraud.view'],
            ['key' => 'intelligence', 'label' => 'Financial intelligence', 'icon' => 'int', 'permission' => 'intelligence.view'],
            ['key' => 'ai', 'label' => 'AI insights', 'icon' => 'ai', 'permission' => 'ai.view'],
        ]],
        ['group' => 'Platform', 'icon' => 'set', 'items' => [
            ['key' => 'reports', 'label' => 'Reports & BI', 'icon' => 'rep', 'permission' => 'report.view'],
            ['key' => 'portal', 'label' => 'Member portal', 'icon' => 'prt', 'permission' => 'portal.view'],
            ['key' => 'notifications', 'label' => 'Notifications', 'icon' => 'ntf', 'permission' => 'notification.view'],
            ['key' => 'documents', 'label' => 'Documents', 'icon' => 'doc', 'permission' => 'document.view'],
            ['key' => 'workflows', 'label' => 'Workflows', 'icon' => 'wfl', 'permission' => 'workflow.view'],
            ['key' => 'users', 'label' => 'Users & roles', 'icon' => 'usr', 'permission' => 'staff.view'],
            ['key' => 'settings', 'label' => 'Settings', 'icon' => 'set', 'permission' => 'settings.view'],
            ['key' => 'audit-log', 'label' => 'Audit log', 'icon' => 'lg', 'permission' => 'systemlog.view'],
        ]],
    ],

    /*
    | Dashboard view key => human label used by the login redirect and header.
    */
    'dashboard_labels' => [
        'admin' => 'Administration dashboard',
        'management' => 'Executive dashboard',
        'branch' => 'Branch management dashboard',
        'accounting' => 'Accounting dashboard',
        'cashier' => 'Cashier dashboard',
        'credit' => 'Credit dashboard',
        'membership' => 'Membership dashboard',
        'audit' => 'Internal audit dashboard',
        'compliance' => 'Risk and compliance dashboard',
        'governance' => 'Governance dashboard',
        'hr' => 'Human resources dashboard',
        'procurement' => 'Procurement and inventory dashboard',
    ],
];
