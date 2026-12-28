<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\NextOfKin;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Member registration pipeline shared by the staff-assisted wizard and the
 * public online application (SRS 4.2.1 / 4.2.2). Creates the member record,
 * primary next of kin, profile photo and KYC documents atomically, and
 * enforces duplicate detection on government identifiers.
 */
class MemberRegistrationService
{
    /**
     * Identity fields that uniquely identify a person — duplicates block
     * registration. Phone/email are contact details and are not blocked.
     */
    protected const STRONG_ID_FIELDS = ['national_id', 'nida_no', 'passport_no'];

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(bool $requireBranch = true): array
    {
        return [
            // Personal details
            'first_name' => ['required', 'string', 'max:120'],
            'middle_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'string', 'in:male,female,other'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'marital_status' => ['nullable', 'string', 'in:single,married,widowed,divorced'],

            // Identification
            'id_type' => ['nullable', 'string', 'in:national_id,nida,passport,other'],
            'national_id' => ['nullable', 'string', 'max:80'],
            'nida_no' => ['nullable', 'string', 'max:80'],
            'passport_no' => ['nullable', 'string', 'max:80'],
            'passport_country' => ['nullable', 'string', 'max:80'],
            'passport_expiry_on' => ['nullable', 'date', 'after:today'],

            // Contact & address
            'phone' => ['required', 'string', 'max:40'],
            'alt_phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'region' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'ward' => ['nullable', 'string', 'max:120'],
            'village' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'postal_address' => ['nullable', 'string', 'max:255'],

            // Next of kin
            'nok_name' => ['nullable', 'string', 'max:160'],
            'nok_relationship' => ['nullable', 'string', 'max:80'],
            'nok_phone' => ['nullable', 'string', 'max:40'],
            'nok_address' => ['nullable', 'string', 'max:255'],

            // Nominee / beneficiary
            'nominee_name' => ['nullable', 'string', 'max:160'],
            'nominee_relationship' => ['nullable', 'string', 'max:80'],
            'nominee_phone' => ['nullable', 'string', 'max:40'],
            'nominee_address' => ['nullable', 'string', 'max:255'],

            // Emergency contact
            'emergency_name' => ['nullable', 'string', 'max:160'],
            'emergency_relationship' => ['nullable', 'string', 'max:80'],
            'emergency_phone' => ['nullable', 'string', 'max:40'],

            // Employment & membership
            'occupation' => ['nullable', 'string', 'max:120'],
            'employer' => ['nullable', 'string', 'max:160'],
            'monthly_income' => ['nullable', 'numeric', 'min:0'],
            'business_name' => ['nullable', 'string', 'max:160'],
            'business_type' => ['nullable', 'string', 'max:120'],
            'member_category' => ['nullable', 'string', 'in:ordinary,associate,honorary,corporate'],
            'branch_id' => [$requireBranch ? 'required' : 'nullable', 'integer', 'exists:branches,id'],
            'joined_on' => ['nullable', 'date'],
            'membership_fee' => ['nullable', 'numeric', 'min:0'],
            'application_channel' => ['nullable', 'string', 'in:walk_in,online,phone,referral'],
            'notes' => ['nullable', 'string', 'max:2000'],

            // Media & KYC documents
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'documents' => ['nullable', 'array', 'max:5'],
            'documents.*.type' => ['nullable', 'string', 'in:national_id,nida,passport,passport_photo,proof_of_address,birth_certificate,payslip,other'],
            'documents.*.file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * Existing members whose government identifiers match the submission.
     *
     * @return Collection<int, Member>
     */
    public function duplicates(array $data): Collection
    {
        $query = Member::query();
        $matched = false;

        foreach (self::STRONG_ID_FIELDS as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            if ($value !== '') {
                $query->orWhere($field, $value);
                $matched = true;
            }
        }

        return $matched ? $query->get() : collect();
    }

    /**
     * Register a member from validated input. Runs in a transaction so the
     * member, next of kin, photo and documents succeed or fail together.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when a duplicate identity is detected
     */
    public function create(array $data, ?User $actor, string $status, string $channel): Member
    {
        $duplicates = $this->duplicates($data);

        if ($duplicates->isNotEmpty()) {
            $names = $duplicates->map(fn (Member $m) => $m->member_no.' ('.$m->full_name.', '.$m->status.')')->implode('; ');

            throw ValidationException::withMessages([
                'form' => 'Possible duplicate member(s) found: '.$names.'. Verify the identification details before registering.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $status, $channel) {
            $member = Member::create([
                'organization_id' => Organization::current()?->id,
                'branch_id' => $data['branch_id'] ?? null,
                'member_no' => reference(Member::class, 'member_no', 'SC', 6),
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'gender' => $data['gender'] ?? null,
                'nationality' => $data['nationality'] ?? null,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'marital_status' => $data['marital_status'] ?? null,
                'national_id' => $data['national_id'] ?? null,
                'nida_no' => $data['nida_no'] ?? null,
                'id_type' => $data['id_type'] ?? null,
                'passport_no' => $data['passport_no'] ?? null,
                'passport_country' => $data['passport_country'] ?? null,
                'passport_expiry_on' => $data['passport_expiry_on'] ?? null,
                'member_category' => $data['member_category'] ?? 'ordinary',
                'phone' => $data['phone'],
                'alt_phone' => $data['alt_phone'] ?? null,
                'email' => $data['email'] ?? null,
                'region' => $data['region'] ?? null,
                'district' => $data['district'] ?? null,
                'ward' => $data['ward'] ?? null,
                'village' => $data['village'] ?? null,
                'address' => $data['address'] ?? null,
                'postal_address' => $data['postal_address'] ?? null,
                'emergency_name' => $data['emergency_name'] ?? null,
                'emergency_relationship' => $data['emergency_relationship'] ?? null,
                'emergency_phone' => $data['emergency_phone'] ?? null,
                'nominee_name' => $data['nominee_name'] ?? null,
                'nominee_relationship' => $data['nominee_relationship'] ?? null,
                'nominee_phone' => $data['nominee_phone'] ?? null,
                'nominee_address' => $data['nominee_address'] ?? null,
                'occupation' => $data['occupation'] ?? null,
                'employer' => $data['employer'] ?? null,
                'monthly_income' => $data['monthly_income'] ?? 0,
                'business_name' => $data['business_name'] ?? null,
                'business_type' => $data['business_type'] ?? null,
                'membership_fee' => $data['membership_fee'] ?? 0,
                'application_channel' => $channel,
                'applied_on' => now()->toDateString(),
                'joined_on' => $data['joined_on'] ?? now()->toDateString(),
                'status' => $status,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor?->id,
            ]);

            $this->storeNextOfKin($member, $data);
            $this->storePhoto($member, $data['photo'] ?? null);
            $this->storeDocuments($member, $data['documents'] ?? []);

            ActivityLog::record(
                'member.register',
                'Registered '.$member->member_no.' ('.$member->full_name.') via '.$channel,
                $member,
            );

            return $member;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function storeNextOfKin(Member $member, array $data): void
    {
        if (empty($data['nok_name'])) {
            return;
        }

        NextOfKin::create([
            'member_id' => $member->id,
            'name' => $data['nok_name'],
            'relationship' => $data['nok_relationship'] ?? null,
            'phone' => $data['nok_phone'] ?? null,
            'address' => $data['nok_address'] ?? null,
        ]);
    }

    protected function storePhoto(Member $member, mixed $photo): void
    {
        if (! $photo instanceof UploadedFile) {
            return;
        }

        $path = app(ProfilePhotoService::class)->replace($photo, 'members/avatars', null);

        $member->forceFill(['photo_path' => $path])->save();
    }

    /**
     * @param  array<int, array<string, mixed>>  $documents
     */
    protected function storeDocuments(Member $member, array $documents): void
    {
        foreach ($documents as $document) {
            $file = $document['file'] ?? null;
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $type = $document['type'] ?? 'other';
            $path = $file->store('member-documents/'.$member->member_no, 'public');

            MemberDocument::create([
                'member_id' => $member->id,
                'type' => $type,
                'title' => Str::headline($type),
                'file_path' => $path,
                'status' => 'pending',
            ]);
        }
    }
}
