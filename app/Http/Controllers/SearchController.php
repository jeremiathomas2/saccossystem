<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $q = trim((string) $request->query('q'));

        $groups = [];

        if ($q !== '') {
            $like = '%'.$q.'%';

            $groups[] = [
                'title' => 'Members',
                'route' => 'modules.index',
                'route_params' => ['module' => 'members'],
                'items' => \App\Models\Member::query()
                    ->where(fn ($w) => $w->where('member_no', 'like', $like)
                        ->orWhere('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('phone', 'like', $like))
                    ->limit(5)->get()
                    ->map(fn ($m) => ['label' => $m->member_no.' · '.$m->full_name, 'meta' => $m->phone]),
            ];

            $groups[] = [
                'title' => 'Loans',
                'route' => 'modules.index',
                'route_params' => ['module' => 'loans'],
                'items' => \App\Models\Loan::query()
                    ->with('member')
                    ->where(fn ($w) => $w->where('loan_no', 'like', $like)->orWhere('purpose', 'like', $like))
                    ->limit(5)->get()
                    ->map(fn ($l) => ['label' => $l->loan_no.' · '.($l->member?->full_name ?? ''), 'meta' => money_short($l->outstanding_balance)]),
            ];

            $groups[] = [
                'title' => 'Savings accounts',
                'route' => 'modules.index',
                'route_params' => ['module' => 'savings'],
                'items' => \App\Models\SavingsAccount::query()
                    ->with('member')
                    ->where('account_no', 'like', $like)
                    ->limit(5)->get()
                    ->map(fn ($a) => ['label' => $a->account_no.' · '.($a->member?->full_name ?? ''), 'meta' => money_short($a->balance)]),
            ];

            $groups[] = [
                'title' => 'Audit trail',
                'route' => 'modules.index',
                'route_params' => ['module' => 'audit-log'],
                'items' => ActivityLog::query()
                    ->where(fn ($w) => $w->where('action', 'like', $like)->orWhere('description', 'like', $like))
                    ->limit(5)->get()
                    ->map(fn ($a) => ['label' => $a->action, 'meta' => $a->description]),
            ];
        }

        return view('search', [
            'pageTitle' => 'Search',
            'pageSubtitle' => $q === '' ? 'Enter a term to search members, loans, savings and the audit trail' : 'Results for “'.$q.'”',
            'query' => $q,
            'groups' => $groups,
        ]);
    }
}
