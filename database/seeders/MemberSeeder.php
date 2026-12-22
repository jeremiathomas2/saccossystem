<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\NextOfKin;
use App\Models\Organization;
use App\Models\ShareAccount;
use App\Models\ShareProduct;
use App\Models\User;
use App\Services\ShareService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Share products, the membership register (with next of kin and KYC documents)
 * and share capital holdings.
 */
class MemberSeeder extends Seeder
{
    /** @var array<string, int> */
    protected array $products = [];

    public function run(): void
    {
        Model::unguarded(function () {
            $organization = Organization::current();

            $this->seedShareProducts($organization?->id);
            $this->seedMembers($organization, User::query()->where('username', 'membership')->first());
            $this->seedShareCapital();
        });
    }

    protected function seedShareProducts(?int $organizationId): void
    {
        $definitions = [
            ['code' => 'SHR-ORD', 'name' => 'Ordinary Member Shares', 'share_value' => 1000, 'min_shares' => 10, 'max_shares' => 20000, 'dividend_rate' => 12],
            ['code' => 'SHR-PRE', 'name' => 'Preference Shares', 'share_value' => 5000, 'min_shares' => 5, 'max_shares' => 5000, 'dividend_rate' => 10],
            ['code' => 'SHR-INS', 'name' => 'Institutional Shares', 'share_value' => 10000, 'min_shares' => 1, 'max_shares' => 1000, 'dividend_rate' => 8],
        ];

        foreach ($definitions as $definition) {
            $product = ShareProduct::query()->updateOrCreate(
                ['code' => $definition['code']],
                $definition + ['organization_id' => $organizationId, 'status' => 'active'],
            );

            $this->products[$definition['code']] = $product->id;
        }
    }

    protected function seedMembers(?Organization $organization, ?User $officer): void
    {
        $branches = Branch::query()->pluck('id', 'code')->all();

        $male = ['Juma', 'Baraka', 'Hassan', 'Elias', 'Peter', 'Samuel', 'Athumani', 'Emmanuel', 'Joseph', 'Mussa', 'Rashid', 'Godfrey', 'Daudi', 'Frank', 'Shabani', 'Isaya'];
        $female = ['Neema', 'Grace', 'Fatuma', 'Rehema', 'Zainabu', 'Dorothy', 'Lucy', 'Anna', 'Halima', 'Mariam', 'Salome', 'Esther', 'Judith', 'Winfrida', 'Amina', 'Agnes'];
        $middle = ['John', 'Mkoba', 'Mwita', 'Salum', 'Kigoda', 'Massawe', 'Nyanda', 'Shayo', 'Mtei', 'Kessy', 'Mabula', 'Chacha', 'Nyambari', 'Magembe', 'Kabuje', 'Lugano'];
        $surnames = ['Mkwawa', 'Mwangosi', 'Kimaro', 'Mnyika', 'Hamisi', 'Mwansasu', 'Mushi', 'Juma', 'Kigoda', 'Mtei', 'Shayo', 'Massawe', 'Nyanda', 'Chacha', 'Mabula', 'Kabuje', 'Lugano', 'Mrema', 'Bakari', 'Mmari'];
        $locations = [
            ['Mwanza', 'Nyamagana', 'Mkuyuni', 'Butimba'],
            ['Mwanza', 'Ilemela', 'Kirumba', 'Nyakato'],
            ['Kagera', 'Bukoba Urban', 'Kashai', 'Hamugembe'],
            ['Mara', 'Musoma Urban', 'Mukendo', 'Nyasho'],
            ['Shinyanga', 'Shinyanga Urban', 'Kambarage', 'Lubaga'],
            ['Simiyu', 'Bariadi', 'Bariadi Mjini', 'Nguliguli'],
            ['Geita', 'Geita Urban', 'Kalangalala', "Nyang'hwale"],
            ['Dodoma', 'Dodoma Urban', 'Uhuru', 'Ipagala'],
        ];
        $occupations = [
            ['Primary school teacher', 'Nyamagana District Council', 780000],
            ['Small-scale trader', null, 950000],
            ['Subsistence farmer', null, 420000],
            ['Registered nurse', 'Bugando Medical Centre', 1120000],
            ['Boda boda operator', null, 550000],
            ['Public servant', 'President\'s Office — RAS Mwanza', 1340000],
            ['Fish trader', null, 880000],
            ['Tailor', null, 610000],
            ['Accountant', 'Nyanza Co-operative Union', 1560000],
            ['Livestock keeper', null, 700000],
            ['Shop owner', null, 1650000],
            ['Driver', 'Kilimanjaro Express', 690000],
        ];
        $branchCodes = ['HQ-001', 'MZA-002', 'BKB-003', 'MSM-004', 'SHY-005', 'DOD-006'];
        $total = 64;

        for ($i = 0; $i < $total; $i++) {
            $isFemale = $i % 2 === 1;
            $first = $isFemale ? $female[$i % count($female)] : $male[$i % count($male)];
            $location = $locations[$i % count($locations)];
            [$occupation, $employer, $income] = $occupations[$i % count($occupations)];
            $status = match (true) {
                $i % 19 === 0 => 'pending',
                $i % 31 === 0 => 'suspended',
                default => 'active',
            };
            $joinedOn = now()->subDays(48 + ($i * 9))->toDateString();

            $member = Member::query()->updateOrCreate(
                ['member_no' => 'SC-'.str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT)],
                [
                    'organization_id' => $organization?->id,
                    'branch_id' => $branches[$branchCodes[$i % count($branchCodes)]] ?? null,
                    'first_name' => $first,
                    'middle_name' => $middle[$i % count($middle)],
                    'last_name' => $surnames[$i % count($surnames)],
                    'gender' => $isFemale ? 'female' : 'male',
                    'date_of_birth' => now()->subYears(24 + ($i % 34))->subDays($i * 7)->toDateString(),
                    'marital_status' => ['single', 'married', 'married', 'widowed'][$i % 4],
                    'national_id' => 'NIDA-VOT-'.str_pad((string) (2714000 + $i), 7, '0', STR_PAD_LEFT),
                    'nida_no' => '19'.str_pad((string) (88010100 + $i), 8, '0', STR_PAD_LEFT).str_pad((string) (1234 + $i), 4, '0', STR_PAD_LEFT).'11',
                    'member_category' => ['ordinary', 'ordinary', 'ordinary', 'associate'][$i % 4],
                    'phone' => '+255 7'.random_int(1, 8).' '.str_pad((string) (100 + $i), 3, '0', STR_PAD_LEFT).' '.str_pad((string) (200 + ($i * 3)), 3, '0', STR_PAD_LEFT),
                    'email' => strtolower($first.'.'.$surnames[$i % count($surnames)]).($i + 1).'@example.co.tz',
                    'region' => $location[0],
                    'district' => $location[1],
                    'ward' => $location[2],
                    'village' => $location[3],
                    'address' => 'P.O. Box '.random_int(200, 3900).' '.$location[1],
                    'occupation' => $occupation,
                    'employer' => $employer,
                    'monthly_income' => $income,
                    'membership_fee' => 20000,
                    'joined_on' => $joinedOn,
                    'status' => $status,
                    'notes' => $status === 'suspended' ? 'Suspended pending settlement of a guarantor obligation.' : null,
                    'created_by' => $officer?->id,
                    'verified_by' => $status === 'active' ? $officer?->id : null,
                    'verified_at' => $status === 'active' ? now()->subDays(48 + ($i * 9) - 3) : null,
                ],
            );

            $this->seedNextOfKin($member, $surnames, $middle, $i);
            $this->seedDocuments($member, $officer, $i, $status);
        }
    }

    /**
     * @param  list<string>  $surnames
     * @param  list<string>  $middle
     */
    protected function seedNextOfKin(Member $member, array $surnames, array $middle, int $index): void
    {
        NextOfKin::query()->updateOrCreate(
            ['member_id' => $member->id, 'name' => $middle[$index % count($middle)].' '.$surnames[($index + 5) % count($surnames)]],
            [
                'relationship' => ['Spouse', 'Brother', 'Sister', 'Parent', 'Son', 'Daughter'][$index % 6],
                'phone' => '+255 7'.random_int(1, 8).' '.str_pad((string) (400 + $index), 3, '0', STR_PAD_LEFT).' '.str_pad((string) (700 + $index), 3, '0', STR_PAD_LEFT),
                'address' => $member->ward.', '.$member->district,
            ],
        );
    }

    protected function seedDocuments(Member $member, ?User $officer, int $index, string $status): void
    {
        $types = [
            ['type' => 'national_id', 'title' => 'National identification card'],
            ['type' => 'passport_photo', 'title' => 'Passport size photograph'],
            ['type' => 'payslip', 'title' => 'Latest salary payslip'],
        ];

        foreach ($types as $position => $definition) {
            // Only KYC documents for verified members are marked verified.
            $documentStatus = $status === 'active' ? 'verified' : 'pending';

            MemberDocument::query()->updateOrCreate(
                ['member_id' => $member->id, 'type' => $definition['type']],
                [
                    'title' => $definition['title'],
                    'file_path' => 'member-documents/'.$member->member_no.'/'.$definition['type'].'.pdf',
                    'status' => $position === 0 ? $documentStatus : ($documentStatus === 'verified' ? 'verified' : 'pending'),
                    'expires_on' => $definition['type'] === 'national_id' ? now()->addYears(4)->toDateString() : null,
                    'verified_by' => $documentStatus === 'verified' ? $officer?->id : null,
                    'verified_at' => $documentStatus === 'verified' ? now()->subDays(20 + $index) : null,
                ],
            );
        }
    }

    /**
     * Buy opening share capital for every verified member.
     */
    protected function seedShareCapital(): void
    {
        $ordinary = $this->products['SHR-ORD'] ?? null;
        $institutional = $this->products['SHR-INS'] ?? null;

        if (! $ordinary) {
            return;
        }

        $members = Member::query()->where('status', 'active')->orderBy('id')->get();

        foreach ($members as $index => $member) {
            if (ShareAccount::query()->where('member_id', $member->id)->exists()) {
                continue;
            }

            $shares = 10 + (($index * 7) % 90);

            if ($institutional && $index % 11 === 0) {
                ShareService::purchase($member->id, $institutional, 1 + ($index % 5));
            }

            ShareService::purchase($member->id, $ordinary, $shares);
        }
    }
}
