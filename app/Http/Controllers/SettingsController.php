<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CashTransaction;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SuspiciousActivity;
use App\Models\SystemSetting;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index()
    {
        $organization = Organization::current();

        $settings = SystemSetting::query()->orderBy('group')->orderBy('key')->get()->groupBy('group');

        $roles = Role::query()->withCount('permissions', 'users')->orderBy('name')->get();

        return view('settings.index', [
            'pageTitle' => 'System configuration',
            'pageSubtitle' => 'Institutional profile, roles, permissions and platform parameters',
            'organization' => $organization,
            'settings' => $settings,
            'roles' => $roles,
            'permissionGroups' => config('saccos.permission_groups'),
            'security' => config('saccos.security'),
            'institution' => institution(),
        ]);
    }

    public function update(Request $request)
    {
        $user = auth()->user();
        abort_unless(
            $user->isSuperAdmin() || $user->hasPermission('settings.manage') || $user->hasPermission('organization.manage'),
            403,
        );

        $data = $request->validate([
            'name' => ['required', 'string'],
            'short_name' => ['nullable', 'string'],
            'registration_no' => ['nullable', 'string'],
            'tin' => ['nullable', 'string'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'region' => ['nullable', 'string'],
            'district' => ['nullable', 'string'],
        ]);

        $organization = Organization::withTrashed()->first() ?? new Organization;
        if ($organization->trashed()) {
            $organization->restore();
        }
        $organization->fill($data)->save();

        SystemSetting::put('institution_name', $data['name'], 'general', 'string');

        ActivityLog::record('settings.update', 'Updated institutional profile');

        return back()->with('status', 'Institutional profile updated.');
    }

    public function intelligence()
    {
        $suspicious = SuspiciousActivity::query()
            ->selectRaw('type, count(*) as total, sum(amount) as amount')
            ->groupBy('type')
            ->orderByDesc('total')
            ->get();

        $highValue = CashTransaction::query()
            ->where('amount', '>=', 10000000)
            ->latest('transacted_at')
            ->limit(10)
            ->get();

        return view('settings.intelligence', [
            'pageTitle' => 'Financial intelligence',
            'pageSubtitle' => 'AML monitoring, suspicious transaction reporting and anomaly surveillance',
            'suspicious' => $suspicious,
            'highValue' => $highValue,
            'openAlerts' => SuspiciousActivity::where('status', 'open')->count(),
            'investigating' => SuspiciousActivity::where('status', 'investigating')->count(),
            'reported' => SuspiciousActivity::where('status', 'reported')->count(),
            'totalValue' => (float) SuspiciousActivity::sum('amount'),
        ]);
    }
}
