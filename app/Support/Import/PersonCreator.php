<?php

namespace App\Support\Import;

use App\Models\Organization;
use App\Models\Student\Standard;
use App\Models\Student\StudentDetail;
use App\Models\Teacher\TeacherDetail;
use App\Models\User;
use App\Support\Credentials;
use App\Support\EmployeeIds;
use App\Support\StudentNumbers;
use App\Support\Usernames;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Adds one student or teacher out of a file, exactly as the Add forms do: the
 * same admission number, roll number, username and password, under the same
 * lock. No message goes out from here (App\Jobs\SendImportWelcomes).
 *
 * $added runs in the same transaction as the save, so a line is marked added
 * if and only if its person was.
 */
class PersonCreator
{
    /** A person the school got in the meantime — added by hand while the file was being checked. */
    public const ALREADY = 'Already in this school.';

    /** @var array<string, bool> */
    private static array $has = [];

    /** @throws ImportException when this person cannot be added, with the reason */
    public static function add(string $kind, Organization $org, array $data, bool $active, \Closure $added): User
    {
        return $kind === ImportFields::TEACHERS
            ? self::teacher($org, $data, $active, $added)
            : self::student($org, $data, $active, $added);
    }

    private static function student(Organization $org, array $d, bool $active, \Closure $added): User
    {
        $standard = Standard::where('organization_id', $org->id)->find((int) $d['standard_id']);
        if (!$standard || !\App\Models\Student\Section::where('standard_id', $standard->id)->whereKey((int) $d['section_id'])->exists()) {
            throw new ImportException('The class or section was changed since. Please pick it again.');
        }

        // Made before the lock is taken: hashing is the slow part.
        $userData = self::login($d, 'user', $org->id, $active);

        // The lock is held for one student at a time, so somebody adding by
        // hand in the same school meanwhile only waits a moment.
        return StudentNumbers::withCreationLock($org->id, function () use ($org, $d, $standard, $userData, $added) {
            if (self::studentExists((int) $org->id, $d)) {
                throw new ImportException(self::ALREADY);
            }

            return DB::transaction(function () use ($org, $d, $standard, $userData, $added) {
                $user = User::create($userData);

                $detail = [
                    'user_id'                 => $user->id,
                    'organization_id'         => $org->id,
                    'standard_id'             => $standard->id,
                    'section_id'              => (int) $d['section_id'],
                    'full_name'               => $d['name'],
                    'father_name'             => $d['father_name'],
                    'mother_name'             => ($d['mother_name'] ?? '') ?: null,
                    'email'                   => ($d['email'] ?? '') ?: null,
                    'dob'                     => $d['dob'],
                    'gender'                  => $d['gender'],
                    'religion'                => ($d['religion'] ?? '') ?: null,
                    'phone'                   => $d['mobile'],
                    'local_address'           => ($d['local_address'] ?? '') ?: null,
                    'permanent_address'       => ($d['permanent_address'] ?? '') ?: null,
                    'state'                   => ($d['state'] ?? '') ?: null,
                    'city'                    => ($d['city'] ?? '') ?: null,
                    'pincode'                 => ($d['pincode'] ?? '') ?: null,
                    'aadhar_no'               => ($d['aadhar_no'] ?? '') ?: null,
                    'board'                   => $standard->board ?: ($org->education_board ?: null),
                    'admission_no'            => StudentNumbers::admissionNumber($org, $d['dob']),
                    'date_of_admission'       => ($d['date_of_admission'] ?? '') ?: null,
                    'roll_no'                 => StudentNumbers::rollNumber($standard->id),
                    'transportation_required' => false,
                    'appar_id'                => ($d['appar_id'] ?? '') ?: null,
                    'registration_number'     => ($d['registration_number'] ?? '') ?: null,
                ];
                if (($d['pen_no'] ?? '') !== '' && self::hasColumn('student_details', 'pen_no')) {
                    $detail['pen_no'] = $d['pen_no'];
                }
                StudentDetail::create($detail);

                $added($user);

                return $user;
            });
        });
    }

    private static function teacher(Organization $org, array $d, bool $active, \Closure $added): User
    {
        if ($problem = EmployeeIds::problem((int) $org->id, $d['employee_id'])) {
            throw new ImportException($problem);
        }
        if (self::teacherExists((int) $org->id, $d)) {
            throw new ImportException(self::ALREADY);
        }

        $userData = self::login($d, 'teacher', $org->id, $active);
        foreach (['dob', 'gender'] as $column) {
            if (self::hasColumn('users', $column)) {
                $userData[$column] = $d[$column];
            }
        }

        // A username is free across every school; one taken between the look
        // and the save is asked for again.
        for ($try = 1; ; $try++) {
            try {
                return DB::transaction(function () use ($org, $d, $userData, $added) {
                    $user = User::create($userData + ['username' => Usernames::suggest($d['name'], $d['email'], (int) $org->id)]);

                    TeacherDetail::create([
                        'user_id'           => $user->id,
                        'organization_id'   => $org->id,
                        'employee_id'       => $d['employee_id'],
                        'date_of_joining'   => ($d['date_of_joining'] ?? '') ?: null,
                        'qualification'     => $d['qualification'],
                        'phone'             => $d['mobile'],
                        'address'           => $d['address'],
                        'city'              => ($d['city'] ?? '') ?: null,
                        'state'             => ($d['state'] ?? '') ?: null,
                        'pincode'           => $d['pincode'],
                        'emergency_contact' => ($d['emergency_contact'] ?? '') ?: null,
                    ]);

                    $added($user);

                    return $user;
                });
            } catch (QueryException $e) {
                if ($try >= 3 || !str_contains($e->getMessage(), 'username')) {
                    throw $e;
                }
            }
        }
    }

    /** The account they sign in with, as the Add forms make it. */
    private static function login(array $d, string $role, int $orgId, bool $active): array
    {
        $password = Credentials::generate();

        $data = [
            'name'            => $d['name'],
            // Empty, not null, when there is none: as the admin's Add Student saves it.
            'email'           => (string) ($d['email'] ?? ''),
            'mobile_number'   => $d['mobile'],
            'role'            => $role,
            'is_active'       => $active ? 1 : 0,
            'organization_id' => $orgId,
            'password'        => Hash::make($password),
        ];
        if (self::hasColumn('users', 'password_plain')) {
            $data['password_plain'] = Crypt::encryptString($password);
        }

        return $data;
    }

    private static function studentExists(int $orgId, array $d): bool
    {
        $key = ImportChecker::studentKey($d['name'], $d['father_name'], $d['dob']);

        return StudentDetail::where('organization_id', $orgId)->whereDate('dob', $d['dob'])->get(['full_name', 'father_name'])
            ->contains(fn ($s) => ImportChecker::studentKey((string) $s->full_name, (string) $s->father_name, $d['dob']) === $key)
            || (($d['aadhar_no'] ?? '') !== '' && StudentDetail::where('organization_id', $orgId)->where('aadhar_no', $d['aadhar_no'])->exists());
    }

    private static function teacherExists(int $orgId, array $d): bool
    {
        $key = ImportChecker::teacherKey($d['name'], $d['mobile']);

        return User::where('organization_id', $orgId)->where('role', 'teacher')->where('mobile_number', $d['mobile'])->pluck('name')
            ->contains(fn ($name) => ImportChecker::teacherKey((string) $name, $d['mobile']) === $key);
    }

    private static function hasColumn(string $table, string $column): bool
    {
        return self::$has["{$table}.{$column}"] ??= Schema::hasColumn($table, $column);
    }
}
