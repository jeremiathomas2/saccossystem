<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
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
            'institution' => config('saccos.institution'),
        ]);
    }

    public function update(Request $request)
    {
        $user = auth()->user();
        abort_unless($user->isSuperAdmin() || $user->hasPermission('settings.manage'), 403);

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

        $organization = Organization::current();

        if ($organization) {
            $organization->update($data);
        }

        SystemSetting::put('institution_name', $data['name'], 'general', 'string');

        \App\Models\ActivityLog::record('settings.update', 'Updated institutional profile');

        return back()->with('status', 'Institutional profile updated.');
    }

    public function intelligence()
    {
        $suspicious = \App\Models\SuspiciousActivity::query()
            ->selectRaw('type, count(*) as total, sum(amount) as amount')
            ->groupBy('type')
            ->orderByDesc('total')
            ->get();

        $highValue = \App\Models\CashTransaction::query()
            ->where('amount', '>=', 10000000)
            ->latest('transacted_at')
            ->limit(10)
            ->get();

        return view('settings.intelligence', [
            'pageTitle' => 'Financial intelligence',
            'pageSubtitle' => 'AML monitoring, suspicious transaction reporting and anomaly surveillance',
            'suspicious' => $suspicious,
            'highValue' => $highValue,
            'openAlerts' => \App\Models\SuspiciousActivity::where('status', 'open')->count(),
            'investigating' => \App\Models\SuspiciousActivity::where('status', 'investigating')->count(),
            'reported' => \App\Models\SuspiciousActivity::where('status', 'reported')->count(),
            'totalValue' => (float) \App\Models\SuspiciousActivity::sum('amount'),
        ]);
    }
}
