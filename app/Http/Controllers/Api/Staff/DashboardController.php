<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\Member;
use App\Models\SavingsTransaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request): array
    {
        /** @var User $user */
        $user = $request->attributes->get('api_principal');

        $kpis = [];

        if ($user->hasPermission('member.view') || $user->isSuperAdmin()) {
            $kpis['members'] = Member::query()->where('status', 'active')->count();
            $kpis['savings_total'] = (float) DB::table('savings_accounts')->sum('balance');
            $kpis['share_capital'] = (float) DB::table('share_accounts')->sum('balance');
        }

        if ($user->hasPermission('loan.view') || $user->isSuperAdmin()) {
            $kpis['loans_outstanding'] = (float) Loan::query()
                ->whereIn('status', ['disbursed', 'active', 'overdue'])
                ->sum('outstanding_balance');
            $kpis['loans_active'] = Loan::query()
                ->whereIn('status', ['disbursed', 'active', 'overdue'])
                ->count();
            $kpis['pending_applications'] = Loan::query()
                ->whereIn('status', ['submitted', 'under_review', 'recommended'])
                ->count();
        }

        if ($user->hasPermission('cashier.view') || $user->isSuperAdmin()) {
            $today = now()->toDateString();
            $kpis['pending_deposit_requests'] = SavingsTransaction::query()
                ->where('status', 'pending')
                ->where('channel', 'mobile')
                ->count();
            $kpis['received_today'] = (float) SavingsTransaction::query()
                ->where('type', 'deposit')
                ->where('status', 'posted')
                ->whereDate('value_date', $today)
                ->sum('amount');
        }

        $recentLoans = Loan::query()
            ->with(['member:id,first_name,middle_name,last_name,member_no', 'product:id,name'])
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (Loan $l) => [
                'id' => $l->id,
                'loan_no' => $l->loan_no,
                'member' => $l->member?->full_name,
                'member_no' => $l->member?->member_no,
                'product' => $l->product?->name,
                'principal' => (float) $l->principal,
                'status' => $l->status,
                'applied_on' => $l->applied_on?->toDateString(),
            ])
            ->all();

        return [
            'user' => [
                'name' => $user->name,
                'role' => $user->primaryRole()?->slug,
                'role_name' => $user->primaryRole()?->name,
                'dashboard' => $user->dashboard(),
                'branch' => $user->branch?->name,
                'permissions' => $user->isSuperAdmin() ? ['*'] : $user->permissionSlugs(),
            ],
            'kpis' => $kpis,
            'recent_loans' => $recentLoans,
        ];
    }
}
