<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\MemberRegistrationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Public online membership application (SRS 4.2.2 — online applications).
 * Submissions land as 'submitted' members for staff verification.
 */
class MemberApplicationController extends Controller
{
    public function create(MemberRegistrationService $registration): View
    {
        return view('application.apply', [
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id'),
            'registration' => $registration,
        ]);
    }

    public function store(Request $request, MemberRegistrationService $registration)
    {
        $data = $request->validate($registration->rules(requireBranch: false));

        try {
            $member = $registration->create($data, null, 'submitted', 'online');
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()
            ->route('application.create')
            ->with('status', 'Application received. Your membership reference is '.$member->member_no.' — our team will verify your details and contact you.');
    }
}
