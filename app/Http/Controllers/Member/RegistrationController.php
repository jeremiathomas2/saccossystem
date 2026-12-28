<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\MemberRegistrationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegistrationController extends Controller
{
    public function create(MemberRegistrationService $registration): View
    {
        $this->assertCan('member.create');

        return view('member.registration', [
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id'),
            'registration' => $registration,
            'pageTitle' => 'Member registration',
            'pageSubtitle' => 'Staff-assisted membership application (SACCOS MIS)',
        ]);
    }

    public function store(Request $request, MemberRegistrationService $registration)
    {
        $this->assertCan('member.create');

        $data = $request->validate($registration->rules());

        $channel = $data['application_channel'] ?? 'walk_in';
        unset($data['application_channel']);

        try {
            $member = $registration->create($data, $request->user(), 'pending', $channel);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()
            ->route('modules.index', 'members')
            ->with('status', 'Member '.$member->member_no.' ('.$member->full_name.') registered and pending verification.');
    }

    protected function assertCan(string $permission): void
    {
        $user = auth()->user();

        if (! $user || (! $user->isSuperAdmin() && ! $user->hasPermission($permission))) {
            abort(403, 'You do not have permission to register members.');
        }
    }
}
