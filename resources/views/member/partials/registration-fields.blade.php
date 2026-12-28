{{--
    Shared member-registration wizard fields (SRS 4.2.1).
    Expects: $branches (id => name collection), $requireBranch (bool),
    $showChannel (bool — staff-assisted applications only).
    Rendered inside a <form id="regForm">; panes are stepped by app.js.
--}}
@php
    $branches = $branches ?? collect();
    $requireBranch = $requireBranch ?? false;
    $showChannel = $showChannel ?? false;
    $docTypes = [
        'national_id' => 'National ID',
        'nida' => 'NIDA card',
        'passport' => 'Passport',
        'passport_photo' => 'Passport-size photo',
        'proof_of_address' => 'Proof of address',
        'birth_certificate' => 'Birth certificate',
        'payslip' => 'Payslip / income proof',
        'other' => 'Other',
    ];
    $val = fn (string $name) => old($name, '');
@endphp

<div class="wz-steps" aria-hidden="true">
    <span class="wz-dot" data-step-label="Personal"></span>
    <span class="wz-dot" data-step-label="ID"></span>
    <span class="wz-dot" data-step-label="Contact"></span>
    <span class="wz-dot" data-step-label="Contacts"></span>
    <span class="wz-dot" data-step-label="Membership"></span>
    <span class="wz-dot" data-step-label="Documents"></span>
</div>

{{-- Step 1 · Personal details --}}
<section class="wz-pane active" data-step="0">
    <h4 class="wz-title">Personal details</h4>
    <p class="wz-sub">Legal name and personal information as they appear on official documents.</p>
    <div class="grid2">
        <div class="field"><label for="f-first_name">First name <span class="req">*</span></label>
            <input class="inp" id="f-first_name" name="first_name" value="{{ $val('first_name') }}" data-req autocomplete="given-name"></div>
        <div class="field"><label for="f-middle_name">Middle name</label>
            <input class="inp" id="f-middle_name" name="middle_name" value="{{ $val('middle_name') }}"></div>
        <div class="field"><label for="f-last_name">Last name <span class="req">*</span></label>
            <input class="inp" id="f-last_name" name="last_name" value="{{ $val('last_name') }}" data-req autocomplete="family-name"></div>
        <div class="field"><label for="f-date_of_birth">Date of birth</label>
            <input class="inp" id="f-date_of_birth" name="date_of_birth" type="date" value="{{ $val('date_of_birth') }}"></div>
        <div class="field"><label for="f-gender">Gender</label>
            <select class="inp" id="f-gender" name="gender">
                <option value="">— select —</option>
                @foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $v => $l)
                    <option value="{{ $v }}" @selected($val('gender') === $v)>{{ $l }}</option>
                @endforeach
            </select></div>
        <div class="field"><label for="f-nationality">Nationality</label>
            <input class="inp" id="f-nationality" name="nationality" value="{{ $val('nationality') }}" placeholder="e.g. Tanzanian"></div>
        <div class="field"><label for="f-marital_status">Marital status</label>
            <select class="inp" id="f-marital_status" name="marital_status">
                <option value="">— select —</option>
                @foreach (['single' => 'Single', 'married' => 'Married', 'widowed' => 'Widowed', 'divorced' => 'Divorced'] as $v => $l)
                    <option value="{{ $v }}" @selected($val('marital_status') === $v)>{{ $l }}</option>
                @endforeach
            </select></div>
    </div>
</section>

{{-- Step 2 · Identification --}}
<section class="wz-pane" data-step="1">
    <h4 class="wz-title">Identification</h4>
    <p class="wz-sub">Government-issued identity used for KYC verification.</p>
    <div class="grid2">
        <div class="field"><label for="f-id_type">ID type</label>
            <select class="inp" id="f-id_type" name="id_type">
                <option value="">— select —</option>
                @foreach (['national_id' => 'National ID', 'nida' => 'NIDA card', 'passport' => 'Passport', 'other' => 'Other ID'] as $v => $l)
                    <option value="{{ $v }}" @selected($val('id_type') === $v)>{{ $l }}</option>
                @endforeach
            </select></div>
        <div class="field"><label for="f-national_id">National ID number</label>
            <input class="inp" id="f-national_id" name="national_id" value="{{ $val('national_id') }}"></div>
        <div class="field"><label for="f-nida_no">NIDA number</label>
            <input class="inp" id="f-nida_no" name="nida_no" value="{{ $val('nida_no') }}"></div>
        <div class="field"><label for="f-passport_no">Passport number</label>
            <input class="inp" id="f-passport_no" name="passport_no" value="{{ $val('passport_no') }}"></div>
        <div class="field"><label for="f-passport_country">Passport issuing country</label>
            <input class="inp" id="f-passport_country" name="passport_country" value="{{ $val('passport_country') }}"></div>
        <div class="field"><label for="f-passport_expiry_on">Passport expiry</label>
            <input class="inp" id="f-passport_expiry_on" name="passport_expiry_on" type="date" value="{{ $val('passport_expiry_on') }}"></div>
    </div>
</section>

{{-- Step 3 · Contact & address --}}
<section class="wz-pane" data-step="2">
    <h4 class="wz-title">Contact &amp; address</h4>
    <p class="wz-sub">How the cooperative reaches you and where you live.</p>
    <div class="grid2">
        <div class="field"><label for="f-phone">Phone <span class="req">*</span></label>
            <input class="inp" id="f-phone" name="phone" value="{{ $val('phone') }}" data-req autocomplete="tel"></div>
        <div class="field"><label for="f-alt_phone">Alternative phone</label>
            <input class="inp" id="f-alt_phone" name="alt_phone" value="{{ $val('alt_phone') }}"></div>
        <div class="field"><label for="f-email">Email</label>
            <input class="inp" id="f-email" name="email" type="email" value="{{ $val('email') }}" autocomplete="email"></div>
        <div class="field"><label for="f-region">Region</label>
            <input class="inp" id="f-region" name="region" value="{{ $val('region') }}"></div>
        <div class="field"><label for="f-district">District</label>
            <input class="inp" id="f-district" name="district" value="{{ $val('district') }}"></div>
        <div class="field"><label for="f-ward">Ward</label>
            <input class="inp" id="f-ward" name="ward" value="{{ $val('ward') }}"></div>
        <div class="field"><label for="f-village">Village / street</label>
            <input class="inp" id="f-village" name="village" value="{{ $val('village') }}"></div>
        <div class="field"><label for="f-postal_address">Postal address</label>
            <input class="inp" id="f-postal_address" name="postal_address" value="{{ $val('postal_address') }}"></div>
        <div class="field" style="grid-column:1/-1"><label for="f-address">Residential address</label>
            <input class="inp" id="f-address" name="address" value="{{ $val('address') }}" placeholder="House / plot, street"></div>
    </div>
</section>

{{-- Step 4 · Next of kin, nominee & emergency contact --}}
<section class="wz-pane" data-step="3">
    <h4 class="wz-title">Contacts &amp; beneficiaries</h4>
    <p class="wz-sub">Next of kin, nominee/beneficiary and emergency contact details.</p>
    <div class="grid2">
        <div class="field"><label for="f-nok_name">Next of kin — name</label>
            <input class="inp" id="f-nok_name" name="nok_name" value="{{ $val('nok_name') }}"></div>
        <div class="field"><label for="f-nok_relationship">Relationship</label>
            <input class="inp" id="f-nok_relationship" name="nok_relationship" value="{{ $val('nok_relationship') }}" placeholder="e.g. Spouse, Parent"></div>
        <div class="field"><label for="f-nok_phone">Phone</label>
            <input class="inp" id="f-nok_phone" name="nok_phone" value="{{ $val('nok_phone') }}"></div>
        <div class="field"><label for="f-nok_address">Address</label>
            <input class="inp" id="f-nok_address" name="nok_address" value="{{ $val('nok_address') }}"></div>
        <div class="field"><label for="f-nominee_name">Nominee — name</label>
            <input class="inp" id="f-nominee_name" name="nominee_name" value="{{ $val('nominee_name') }}"></div>
        <div class="field"><label for="f-nominee_relationship">Relationship</label>
            <input class="inp" id="f-nominee_relationship" name="nominee_relationship" value="{{ $val('nominee_relationship') }}"></div>
        <div class="field"><label for="f-nominee_phone">Phone</label>
            <input class="inp" id="f-nominee_phone" name="nominee_phone" value="{{ $val('nominee_phone') }}"></div>
        <div class="field"><label for="f-nominee_address">Address</label>
            <input class="inp" id="f-nominee_address" name="nominee_address" value="{{ $val('nominee_address') }}"></div>
        <div class="field"><label for="f-emergency_name">Emergency contact — name</label>
            <input class="inp" id="f-emergency_name" name="emergency_name" value="{{ $val('emergency_name') }}"></div>
        <div class="field"><label for="f-emergency_relationship">Relationship</label>
            <input class="inp" id="f-emergency_relationship" name="emergency_relationship" value="{{ $val('emergency_relationship') }}"></div>
        <div class="field"><label for="f-emergency_phone">Phone</label>
            <input class="inp" id="f-emergency_phone" name="emergency_phone" value="{{ $val('emergency_phone') }}"></div>
    </div>
</section>

{{-- Step 5 · Employment & membership --}}
<section class="wz-pane" data-step="4">
    <h4 class="wz-title">Employment &amp; membership</h4>
    <p class="wz-sub">Occupation, income and membership preferences.</p>
    <div class="grid2">
        <div class="field"><label for="f-occupation">Occupation</label>
            <input class="inp" id="f-occupation" name="occupation" value="{{ $val('occupation') }}"></div>
        <div class="field"><label for="f-employer">Employer</label>
            <input class="inp" id="f-employer" name="employer" value="{{ $val('employer') }}"></div>
        <div class="field"><label for="f-monthly_income">Monthly income (TZS)</label>
            <input class="inp" id="f-monthly_income" name="monthly_income" type="number" step="any" min="0" value="{{ $val('monthly_income') }}"></div>
        <div class="field"><label for="f-business_name">Business name</label>
            <input class="inp" id="f-business_name" name="business_name" value="{{ $val('business_name') }}"></div>
        <div class="field"><label for="f-business_type">Business type</label>
            <input class="inp" id="f-business_type" name="business_type" value="{{ $val('business_type') }}"></div>
        <div class="field"><label for="f-member_category">Member category</label>
            <select class="inp" id="f-member_category" name="member_category">
                <option value="">— select —</option>
                @foreach (['ordinary' => 'Ordinary', 'associate' => 'Associate', 'honorary' => 'Honorary', 'corporate' => 'Corporate'] as $v => $l)
                    <option value="{{ $v }}" @selected($val('member_category') === $v)>{{ $l }}</option>
                @endforeach
            </select></div>
        <div class="field"><label for="f-branch_id">Preferred branch{{ $requireBranch ? ' <span class="req">*</span>' : '' }}</label>
            <select class="inp" id="f-branch_id" name="branch_id" @if ($requireBranch) data-req @endif>
                <option value="">— select —</option>
                @foreach ($branches as $id => $name)
                    <option value="{{ $id }}" @selected((string) $val('branch_id') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select></div>
        <div class="field"><label for="f-joined_on">Membership start date</label>
            <input class="inp" id="f-joined_on" name="joined_on" type="date" value="{{ $val('joined_on') }}"></div>
        <div class="field"><label for="f-membership_fee">Membership fee (TZS)</label>
            <input class="inp" id="f-membership_fee" name="membership_fee" type="number" step="any" min="0" value="{{ $val('membership_fee') }}"></div>
        @if ($showChannel)
            <div class="field"><label for="f-application_channel">Application channel</label>
                <select class="inp" id="f-application_channel" name="application_channel">
                    @foreach (['walk_in' => 'Walk-in (staff assisted)', 'online' => 'Online', 'phone' => 'Phone', 'referral' => 'Referral'] as $v => $l)
                        <option value="{{ $v }}" @selected($val('application_channel') === $v)>{{ $l }}</option>
                    @endforeach
                </select></div>
        @endif
        <div class="field" style="grid-column:1/-1"><label for="f-notes">Notes</label>
            <textarea class="inp" id="f-notes" name="notes" rows="2">{{ $val('notes') }}</textarea></div>
    </div>
</section>

{{-- Step 6 · Photo & documents --}}
<section class="wz-pane" data-step="5">
    <h4 class="wz-title">Photo &amp; documents</h4>
    <p class="wz-sub">A clear passport photo and up to three supporting documents (PDF or image, max 5 MB each).</p>
    <div class="grid2">
        <div class="field" style="grid-column:1/-1"><label for="f-photo">Member photograph</label>
            <input class="inp" id="f-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp"></div>
        @for ($i = 0; $i < 3; $i++)
            <div class="field"><label for="f-doc{{ $i }}-type">Document {{ $i + 1 }} — type</label>
                <select class="inp" id="f-doc{{ $i }}-type" name="documents[{{ $i }}][type]">
                    <option value="">— none —</option>
                    @foreach ($docTypes as $v => $l)
                        <option value="{{ $v }}">{{ $l }}</option>
                    @endforeach
                </select></div>
            <div class="field"><label for="f-doc{{ $i }}-file">File</label>
                <input class="inp" id="f-doc{{ $i }}-file" name="documents[{{ $i }}][file]" type="file" accept=".pdf,image/jpeg,image/png,image/webp"></div>
        @endfor
    </div>
</section>
