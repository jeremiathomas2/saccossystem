@extends('layouts.app')

@section('content')
@php
    $tabs = [
        'overview' => 'Overview',
        'personal' => 'Personal',
        'contact' => 'Contact',
        'beneficiaries' => 'Beneficiaries',
        'next-of-kin' => 'Next of kin',
        'documents' => 'Documents',
        'support' => 'Support',
    ];
    $activeTab = array_key_exists($tab, $tabs) ? $tab : 'overview';
@endphp

<div class="c s12">
    <div class="chead">
        <div>
            <h3>My profile</h3>
            <div class="more">{{ $member->member_no }} · {{ $member->branch?->name ?? 'Head office' }}</div>
        </div>
        <x-pill :status="$member->status" />
    </div>

    <div class="ptabs" role="tablist">
        @foreach ($tabs as $key => $label)
            <button type="button" class="ptab {{ $key === $activeTab ? 'on' : '' }}" data-ptab="{{ $key }}" role="tab" aria-selected="{{ $key === $activeTab ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>

    {{-- ============ OVERVIEW ============ --}}
    <div class="ptab-pane {{ $activeTab === 'overview' ? 'on' : '' }}" data-pane="overview">
        <div class="g">
            <div class="c s4">
                <div class="chead"><h3>Membership</h3></div>
                <div class="tw"><table><tbody>
                    <tr><td class="lb" style="width:42%">Member no</td><td><b>{{ $member->member_no }}</b></td></tr>
                    <tr><td class="lb">Full name</td><td><b>{{ $member->full_name }}</b></td></tr>
                    <tr><td class="lb">Status</td><td><x-pill :status="$member->status" /></td></tr>
                    <tr><td class="lb">Category</td><td>{{ \Illuminate\Support\Str::headline($member->member_category ?? 'ordinary') }}</td></tr>
                    <tr><td class="lb">Branch</td><td>{{ $member->branch?->name ?? '—' }}</td></tr>
                    <tr><td class="lb">Joined</td><td>{{ $member->joined_on?->format('d M Y') ?? '—' }}</td></tr>
                    <tr><td class="lb">Phone</td><td>{{ $member->phone ?? '—' }}</td></tr>
                    <tr><td class="lb">Email</td><td>{{ $member->email ?? '—' }}</td></tr>
                </tbody></table></div>
            </div>
            <div class="c s8">
                <div class="chead"><h3>Quick actions</h3></div>
                <div class="scs">
                    <a class="sc" href="{{ route('member.savings') }}"><span class="sc-ic"><x-icon name="sav" /></span><span class="sc-tx"><b>Savings</b><small>Accounts &amp; transactions</small></span><span class="sc-go"><x-icon name="next" /></span></a>
                    <a class="sc" href="{{ route('member.shares') }}"><span class="sc-ic"><x-icon name="shr" /></span><span class="sc-tx"><b>Shares</b><small>Share capital</small></span><span class="sc-go"><x-icon name="next" /></span></a>
                    <a class="sc" href="{{ route('member.loans') }}"><span class="sc-ic"><x-icon name="lon" /></span><span class="sc-tx"><b>Loans</b><small>Applications &amp; schedule</small></span><span class="sc-go"><x-icon name="next" /></span></a>
                    <a class="sc" href="{{ route('member.loans.apply') }}"><span class="sc-ic"><x-icon name="plus" /></span><span class="sc-tx"><b>Apply for loan</b><small>New credit application</small></span><span class="sc-go"><x-icon name="next" /></span></a>
                    <a class="sc" href="{{ route('member.payments') }}"><span class="sc-ic"><x-icon name="ref" /></span><span class="sc-tx"><b>Make payment</b><small>Repay, buy shares, top up</small></span><span class="sc-go"><x-icon name="next" /></span></a>
                    <a class="sc" href="{{ route('member.tickets') }}"><span class="sc-ic"><x-icon name="crm" /></span><span class="sc-tx"><b>Support</b><small>Tickets &amp; help</small></span><span class="sc-go"><x-icon name="next" /></span></a>
                    <a class="sc" href="{{ route('member.profile', ['tab' => 'documents']) }}"><span class="sc-ic"><x-icon name="doc" /></span><span class="sc-tx"><b>Documents</b><small>KYC uploads</small></span><span class="sc-go"><x-icon name="next" /></span></a>
                </div>
                <div class="sep" style="margin:18px 0"></div>
                <div class="chead"><h3>Recent support tickets</h3></div>
                <div class="tw">
                    <table>
                        <thead><tr><th>Ticket</th><th>Subject</th><th>Status</th><th>Opened</th></tr></thead>
                        <tbody>
                            @forelse ($tickets as $ticket)
                                <tr>
                                    <td><b>{{ $ticket->ticket_no }}</b></td>
                                    <td>{{ $ticket->subject }}</td>
                                    <td><x-pill :status="$ticket->status" /></td>
                                    <td>{{ $ticket->created_at?->format('d M Y') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4"><div class="empty"><p>No support tickets yet.</p></div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ PERSONAL ============ --}}
    <div class="ptab-pane {{ $activeTab === 'personal' ? 'on' : '' }}" data-pane="personal">
        @if ($errors->any())
            <div class="alert er">{{ $errors->first() }}</div>
        @endif
        <div class="g">
            <div class="c s4">
                <div class="chead"><h3>Profile photo</h3></div>
                @include('partials.photo-upload', [
                    'subject' => $member,
                    'uploadUrl' => route('member.profile.photo'),
                    'removeUrl' => route('member.profile.photo.destroy'),
                ])
                <p class="muted" style="font-size:12px;margin-top:10px">Shown to staff and on your member card.</p>
            </div>
            <div class="c s8">
                <div class="chead"><h3>Personal details</h3><span class="more">editable</span></div>
                <form method="POST" action="{{ route('member.profile.update') }}" data-guard>
                    @csrf @method('PUT')
                    <div class="grid2">
                        <div class="field"><label for="pp-first_name">First name</label><input class="inp" id="pp-first_name" name="first_name" value="{{ old('first_name', $member->first_name) }}"></div>
                        <div class="field"><label for="pp-middle_name">Middle name</label><input class="inp" id="pp-middle_name" name="middle_name" value="{{ old('middle_name', $member->middle_name) }}"></div>
                        <div class="field"><label for="pp-last_name">Last name</label><input class="inp" id="pp-last_name" name="last_name" value="{{ old('last_name', $member->last_name) }}"></div>
                        <div class="field"><label for="pp-date_of_birth">Date of birth</label><input class="inp" id="pp-date_of_birth" name="date_of_birth" type="date" value="{{ old('date_of_birth', $member->date_of_birth?->format('Y-m-d')) }}"></div>
                        <div class="field">
                            <label for="pp-gender">Gender</label>
                            <select class="inp" id="pp-gender" name="gender">
                                <option value="">—</option>
                                @foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $v => $l)
                                    <option value="{{ $v }}" @selected(old('gender', $member->gender) === $v)>{{ $l }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="pp-marital_status">Marital status</label>
                            <select class="inp" id="pp-marital_status" name="marital_status">
                                <option value="">—</option>
                                @foreach (['single' => 'Single', 'married' => 'Married', 'widowed' => 'Widowed', 'divorced' => 'Divorced'] as $v => $l)
                                    <option value="{{ $v }}" @selected(old('marital_status', $member->marital_status) === $v)>{{ $l }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field"><label for="pp-nationality">Nationality</label><input class="inp" id="pp-nationality" name="nationality" value="{{ old('nationality', $member->nationality) }}" placeholder="e.g. Tanzanian"></div>
                    </div>
                    <button class="bt" type="submit" style="margin-top:10px">Save personal details</button>
                </form>
                @error('date_of_birth')<div class="err">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="g" style="margin-top:14px">
            <div class="c s6">
                <div class="chead"><h3>Verified identity</h3><span class="more">read-only</span></div>
                <div class="tw"><table><tbody>
                    <tr><td class="lb" style="width:38%">ID type</td><td>{{ $member->id_type ? \Illuminate\Support\Str::headline(str_replace('_', ' ', $member->id_type)) : '—' }}</td></tr>
                    <tr><td class="lb">National ID</td><td>{{ $member->national_id ?? '—' }}</td></tr>
                    <tr><td class="lb">NIDA no</td><td>{{ $member->nida_no ?? '—' }}</td></tr>
                    <tr><td class="lb">Passport</td><td>{{ $member->passport_no ? $member->passport_no.' ('.$member->passport_country.')' : '—' }}</td></tr>
                    <tr><td class="lb">Passport expiry</td><td>{{ $member->passport_expiry_on?->format('d M Y') ?? '—' }}</td></tr>
                </tbody></table></div>
                <p class="muted" style="font-size:12px;margin-top:10px">Government ID details are verified by staff during onboarding. To correct them, visit the cooperative office or raise a support ticket.</p>
            </div>
            <div class="c s6">
                <div class="chead"><h3>Employment &amp; income</h3><span class="more">editable</span></div>
                <form method="POST" action="{{ route('member.profile.update') }}" data-guard>
                    @csrf @method('PUT')
                    <div class="grid2">
                        <div class="field"><label for="e-occupation">Occupation</label><input class="inp" id="e-occupation" name="occupation" value="{{ old('occupation', $member->occupation) }}"></div>
                        <div class="field"><label for="e-employer">Employer</label><input class="inp" id="e-employer" name="employer" value="{{ old('employer', $member->employer) }}"></div>
                        <div class="field"><label for="e-monthly_income">Monthly income (TZS)</label><input class="inp" id="e-monthly_income" name="monthly_income" type="number" step="any" min="0" value="{{ old('monthly_income', $member->monthly_income) }}"></div>
                        <div class="field"><label for="e-business_name">Business name</label><input class="inp" id="e-business_name" name="business_name" value="{{ old('business_name', $member->business_name) }}"></div>
                        <div class="field"><label for="e-business_type">Business type</label><input class="inp" id="e-business_type" name="business_type" value="{{ old('business_type', $member->business_type) }}"></div>
                    </div>
                    <button class="bt" type="submit" style="margin-top:10px">Save employment</button>
                </form>
            </div>
        </div>
    </div>

    {{-- ============ CONTACT (editable) ============ --}}
    <div class="ptab-pane {{ $activeTab === 'contact' ? 'on' : '' }}" data-pane="contact">
        @if ($errors->any())
            <div class="alert er">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('member.profile.update') }}" data-guard>
            @csrf @method('PUT')
            <div class="grid2">
                <div class="field"><label for="p-phone">Phone</label><input class="inp" id="p-phone" name="phone" value="{{ old('phone', $member->phone) }}"></div>
                <div class="field"><label for="p-alt_phone">Alternative phone</label><input class="inp" id="p-alt_phone" name="alt_phone" value="{{ old('alt_phone', $member->alt_phone) }}"></div>
                <div class="field"><label for="p-email">Email</label><input class="inp" id="p-email" name="email" type="email" value="{{ old('email', $member->email) }}"></div>
                <div class="field"><label for="p-region">Region</label><input class="inp" id="p-region" name="region" value="{{ old('region', $member->region) }}"></div>
                <div class="field"><label for="p-district">District</label><input class="inp" id="p-district" name="district" value="{{ old('district', $member->district) }}"></div>
                <div class="field"><label for="p-ward">Ward</label><input class="inp" id="p-ward" name="ward" value="{{ old('ward', $member->ward) }}"></div>
                <div class="field"><label for="p-village">Village / street</label><input class="inp" id="p-village" name="village" value="{{ old('village', $member->village) }}"></div>
                <div class="field"><label for="p-postal_address">Postal address</label><input class="inp" id="p-postal_address" name="postal_address" value="{{ old('postal_address', $member->postal_address) }}"></div>
                <div class="field" style="grid-column:1/-1"><label for="p-address">Residential address</label><input class="inp" id="p-address" name="address" value="{{ old('address', $member->address) }}"></div>
            </div>
            <button class="bt" type="submit" style="margin-top:10px">Save contact details</button>
        </form>
    </div>

    {{-- ============ BENEFICIARIES (editable) ============ --}}
    <div class="ptab-pane {{ $activeTab === 'beneficiaries' ? 'on' : '' }}" data-pane="beneficiaries">
        @if ($errors->any())
            <div class="alert er">{{ $errors->first() }}</div>
        @endif
        <div class="g">
            <div class="c s6">
                <div class="chead"><h3>Emergency contact</h3></div>
                <form method="POST" action="{{ route('member.profile.update') }}" data-guard>
                    @csrf @method('PUT')
                    <div class="grid2">
                        <div class="field"><label for="b-emergency_name">Name</label><input class="inp" id="b-emergency_name" name="emergency_name" value="{{ old('emergency_name', $member->emergency_name) }}"></div>
                        <div class="field"><label for="b-emergency_relationship">Relationship</label><input class="inp" id="b-emergency_relationship" name="emergency_relationship" value="{{ old('emergency_relationship', $member->emergency_relationship) }}"></div>
                        <div class="field"><label for="b-emergency_phone">Phone</label><input class="inp" id="b-emergency_phone" name="emergency_phone" value="{{ old('emergency_phone', $member->emergency_phone) }}"></div>
                    </div>
                    <button class="bt sm" type="submit" style="margin-top:8px">Save emergency contact</button>
                </form>
            </div>
            <div class="c s6">
                <div class="chead"><h3>Nominee / beneficiary</h3></div>
                <form method="POST" action="{{ route('member.profile.update') }}" data-guard>
                    @csrf @method('PUT')
                    <div class="grid2">
                        <div class="field"><label for="b-nominee_name">Name</label><input class="inp" id="b-nominee_name" name="nominee_name" value="{{ old('nominee_name', $member->nominee_name) }}"></div>
                        <div class="field"><label for="b-nominee_relationship">Relationship</label><input class="inp" id="b-nominee_relationship" name="nominee_relationship" value="{{ old('nominee_relationship', $member->nominee_relationship) }}"></div>
                        <div class="field"><label for="b-nominee_phone">Phone</label><input class="inp" id="b-nominee_phone" name="nominee_phone" value="{{ old('nominee_phone', $member->nominee_phone) }}"></div>
                        <div class="field" style="grid-column:1/-1"><label for="b-nominee_address">Address</label><input class="inp" id="b-nominee_address" name="nominee_address" value="{{ old('nominee_address', $member->nominee_address) }}"></div>
                    </div>
                    <button class="bt sm" type="submit" style="margin-top:8px">Save nominee</button>
                </form>
            </div>
        </div>
        <p class="muted" style="font-size:12px;margin-top:12px">Employment and income details live under <a href="{{ route('member.profile', ['tab' => 'personal']) }}">Personal → Employment &amp; income</a>.</p>
    </div>

    {{-- ============ NEXT OF KIN (CRUD) ============ --}}
    <div class="ptab-pane {{ $activeTab === 'next-of-kin' ? 'on' : '' }}" data-pane="next-of-kin">
        <div class="c s12">
            <div class="chead">
                <div>
                    <h3>Next of kin</h3>
                    <div class="more">{{ $member->nextOfKin->count() }} on record — people the cooperative contacts on your behalf</div>
                </div>
                <button class="bt sm" type="button" data-drawer="dr-nok-new"><x-icon name="plus" />Add next of kin</button>
            </div>

            <div class="kins">
                @forelse ($member->nextOfKin as $kin)
                    @php
                        $kinInitials = collect(explode(' ', trim($kin->name)))
                            ->filter()->map(fn ($w) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($w, 0, 1)))->take(2)->implode('');
                    @endphp
                    <div class="kin">
                        <span class="kin-av">{{ $kinInitials }}</span>
                        <div class="kin-main">
                            <div class="kin-top">
                                <b>{{ $kin->name }}</b>
                                @if ($kin->relationship)<span class="kin-rel">{{ \Illuminate\Support\Str::headline($kin->relationship) }}</span>@endif
                            </div>
                            <div class="kin-meta">
                                @if ($kin->phone)<span><x-icon name="tel" />{{ $kin->phone }}</span>@endif
                                @if ($kin->address)<span><x-icon name="doc" />{{ $kin->address }}</span>@endif
                            </div>
                        </div>
                        <div class="kin-act">
                            <button class="bt gh sm" type="button" data-drawer="dr-nok-{{ $kin->id }}">Edit</button>
                            <form method="POST" action="{{ route('member.nok.destroy', $kin) }}" data-confirm="Remove {{ $kin->name }} from your next of kin?" style="display:inline">
                                @csrf @method('DELETE')
                                <button class="bt gh sm rd" type="submit">Remove</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="empty"><p>No next of kin recorded yet — add someone the cooperative can reach in an emergency.</p></div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- ============ DOCUMENTS (upload + list) ============ --}}
    <div class="ptab-pane {{ $activeTab === 'documents' ? 'on' : '' }}" data-pane="documents">
        <div class="g">
            <div class="c s5">
                <div class="chead"><h3>Upload document</h3></div>
                <form method="POST" action="{{ route('member.documents.store') }}" enctype="multipart/form-data" data-guard>
                    @csrf
                    <div class="field">
                        <label for="d-type">Document type <span class="req">*</span></label>
                        <select class="inp" id="d-type" name="type" required>
                            @foreach ($docTypes as $value => $label)
                                <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field" style="margin-top:10px">
                        <label for="d-file">File (PDF or image, max 5 MB) <span class="req">*</span></label>
                        <input class="inp" id="d-file" name="file" type="file" accept=".pdf,image/jpeg,image/png,image/webp" required>
                    </div>
                    @error('file')<div class="err">{{ $message }}</div>@enderror
                    <button class="bt" type="submit" style="margin-top:12px">Upload</button>
                </form>
                <p class="muted" style="font-size:12px;margin-top:10px">Documents are verified by staff before they count towards your KYC.</p>
            </div>
            <div class="c s7">
                <div class="chead"><h3>Documents on file</h3><span class="more">{{ $documents->count() }}</span></div>
                <div class="tw">
                    <table>
                        <thead><tr><th>Document</th><th>Type</th><th>Status</th><th>Expires</th><th>Uploaded</th></tr></thead>
                        <tbody>
                            @forelse ($documents as $document)
                                <tr>
                                    <td><b>{{ $document->title ?? \Illuminate\Support\Str::headline($document->type) }}</b></td>
                                    <td>{{ \Illuminate\Support\Str::headline(str_replace('_', ' ', $document->type)) }}</td>
                                    <td><x-pill :status="$document->status" /></td>
                                    <td>{{ $document->expires_on?->format('d M Y') ?? '—' }}</td>
                                    <td>{{ $document->created_at?->format('d M Y') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><div class="empty"><p>No documents on file.</p></div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ SUPPORT ============ --}}
    <div class="ptab-pane {{ $activeTab === 'support' ? 'on' : '' }}" data-pane="support">
        <div class="chead"><h3>Recent support tickets</h3><a class="bt gh sm" href="{{ route('member.tickets') }}">Open support desk</a></div>
        <div class="tw">
            <table>
                <thead><tr><th>Ticket</th><th>Subject</th><th>Category</th><th>Priority</th><th>Status</th><th>Opened</th></tr></thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td><b>{{ $ticket->ticket_no }}</b></td>
                            <td>{{ $ticket->subject }}</td>
                            <td>{{ \Illuminate\Support\Str::headline($ticket->category) }}</td>
                            <td><x-pill :status="$ticket->priority" /></td>
                            <td><x-pill :status="$ticket->status" /></td>
                            <td>{{ $ticket->created_at?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty"><p>No support tickets yet.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Drawers: add + per-record edit (kept outside the card so position:fixed
     resolves against the viewport, not the animated .c wrapper) --}}
<x-drawer id="dr-nok-new" title="Add next of kin">
    <form method="POST" action="{{ route('member.nok.store') }}" data-guard>
        @csrf
        <div class="field" style="margin-bottom:10px">
            <label for="nok-name">Full name <span class="req">*</span></label>
            <input class="inp" id="nok-name" name="name" value="{{ old('name') }}" required>
            @error('name')<div class="err">{{ $message }}</div>@enderror
        </div>
        <div class="field" style="margin-bottom:10px">
            <label for="nok-relationship">Relationship</label>
            <input class="inp" id="nok-relationship" name="relationship" value="{{ old('relationship') }}" placeholder="e.g. Spouse, Parent, Sibling">
        </div>
        <div class="field" style="margin-bottom:10px">
            <label for="nok-phone">Phone</label>
            <input class="inp" id="nok-phone" name="phone" value="{{ old('phone') }}">
        </div>
        <div class="field" style="margin-bottom:14px">
            <label for="nok-address">Address</label>
            <input class="inp" id="nok-address" name="address" value="{{ old('address') }}">
        </div>
        <button class="bt" type="submit" style="width:100%">Add next of kin</button>
    </form>
</x-drawer>

@foreach ($member->nextOfKin as $kin)
    <x-drawer id="dr-nok-{{ $kin->id }}" :title="$kin->name">
        <form method="POST" action="{{ route('member.nok.update', $kin) }}" data-guard>
            @csrf @method('PUT')
            <div class="field" style="margin-bottom:10px">
                <label>Full name <span class="req">*</span></label>
                <input class="inp" name="name" value="{{ $kin->name }}" required>
            </div>
            <div class="field" style="margin-bottom:10px">
                <label>Relationship</label>
                <input class="inp" name="relationship" value="{{ $kin->relationship }}">
            </div>
            <div class="field" style="margin-bottom:10px">
                <label>Phone</label>
                <input class="inp" name="phone" value="{{ $kin->phone }}">
            </div>
            <div class="field" style="margin-bottom:14px">
                <label>Address</label>
                <input class="inp" name="address" value="{{ $kin->address }}">
            </div>
            <button class="bt" type="submit" style="width:100%">Save changes</button>
        </form>
    </x-drawer>
@endforeach
@endsection

@push('scripts')
<script>
(function () {
    const tabs = document.querySelectorAll('.ptab');
    const panes = document.querySelectorAll('.ptab-pane');
    if (!tabs.length) return;

    function activate(key, push) {
        tabs.forEach((t) => {
            const on = t.dataset.ptab === key;
            t.classList.toggle('on', on);
            t.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        panes.forEach((p) => p.classList.toggle('on', p.dataset.pane === key));
        if (push && history.replaceState) {
            history.replaceState(null, '', '?tab=' + key);
        }
    }

    tabs.forEach((t) => t.addEventListener('click', () => activate(t.dataset.ptab, true)));
    activate(@json($activeTab), false);
})();
</script>
@endpush
