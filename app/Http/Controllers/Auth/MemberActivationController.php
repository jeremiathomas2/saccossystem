<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\MemberAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class MemberActivationController extends Controller
{
    public function show(): View
    {
        return view('auth.activate-account', [
            'institution' => institution(),
        ]);
    }

    public function store(Request $request, MemberAuthService $memberAuth)
    {
        $data = $request->validate([
            'member_no' => ['required', 'string'],
            'phone' => ['required', 'string'],
            'pin' => ['required', 'string', 'digits_between:4,8'],
            'pin_confirmation' => ['required', 'same:pin'],
        ]);

        $member = $memberAuth->activate($data['member_no'], $data['phone'], $data['pin']);

        Auth::guard('members')->login($member);
        $request->session()->regenerate();

        return redirect()
            ->route('member.dashboard')
            ->with('status', 'Your account is activated. Welcome, '.$member->full_name.'.');
    }
}
