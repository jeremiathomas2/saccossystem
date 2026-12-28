<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Services\MemberAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $member = $request->user('members')->loadMissing(['branch', 'organization']);

        return view('member.dashboard', [
            'member' => $member,
            'savingsTotal' => $member->savingsAccounts()->sum('available_balance'),
            'shareTotal' => $member->shareAccounts()->sum('balance'),
            'activeLoans' => $member->loans()->whereIn('status', ['active', 'disbursed'])->count(),
            'outstandingTotal' => $member->loans()->whereNotIn('status', ['rejected', 'cancelled'])->sum('outstanding_balance'),
            'analytics' => (new MemberAnalyticsService($member))->build($request->all()),
        ]);
    }
}
