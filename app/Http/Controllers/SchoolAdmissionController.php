<?php

namespace App\Http\Controllers;

use App\Helpers\Constants;
use App\Models\Admin\AdmissionEnquiry;
use App\Models\SchoolWebsiteEnquiry;
use App\Models\Student\Standard;
use App\Support\AdmissionFile;
use App\Support\BoardClasses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/website/school-admission — a school website's Online Admission
 * form (user's ask of 2026-11-25): the fields of the admin's Add Student
 * form but its section, date of admission and transport, which are the
 * school's to fill in (user's ask of 2026-11-29), a student photo and a
 * signature of 15 KB to 25 KB each. A student asking for Class 11 must also
 * give their Class 10 board, their marks out of the total, and the Class 10
 * marksheet (a picture or a PDF, kept privately — App\Support\AdmissionFile).
 * One sending lands in both of the admin's inboxes: Admissions (a pending
 * admission, the photo, signature and marksheet as its documents, the form's
 * answers as its details) and Enquiries → Website Enquiries (an Online
 * Admission enquiry).
 */
class SchoolAdmissionController extends Controller
{
    /** The photo's and the signature's size, in KB (1 KB = 1024 bytes). */
    public const MIN_KB = 15;
    public const MAX_KB = 25;

    /** The class that asks for the Class 10 details. */
    public const TENTH_FOR = 11;

    /** The Class 10 boards to pick from; OTHER_BOARD is typed in. */
    public const BOARDS = ['CBSE', 'ICSE', 'UP Board', 'Bihar Board', 'Chhattisgarh Board', 'Haryana Board', 'Himachal Pradesh Board',
        'Jharkhand Board', 'Madhya Pradesh Board', 'Punjab Board', 'Rajasthan Board', 'Uttarakhand Board', 'NIOS', self::OTHER_BOARD];
    public const OTHER_BOARD = 'Other';

    /** The marksheet's largest size, in MB. */
    public const MARKSHEET_MB = 5;

    /** Whether a class of this name asks for the Class 10 details ("Class 11", "XI Science", "11th"…). */
    public static function asksTenth(?string $className): bool
    {
        return BoardClasses::level($className) === self::TENTH_FOR;
    }

    public const THANKS = 'Thank you! Your admission form has been sent to the school. The school office will get in touch with you soon.';

    public function store(Request $request): JsonResponse
    {
        $image = ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'min:' . self::MIN_KB, 'max:' . self::MAX_KB];
        $size  = self::MIN_KB . ' KB to ' . self::MAX_KB . ' KB';

        $v = $request->validate([
            'organization_id'     => 'required|integer|exists:organizations,id',
            'name'                => 'required|string|max:50',
            'email'               => 'nullable|email:rfc|max:191',
            'mobile'              => 'required|digits:10',
            'gender'              => 'required|in:' . implode(',', Constants::GENDER),
            'standard_id'         => 'nullable|integer',
            'class_name'          => 'required_without:standard_id|nullable|string|max:60',
            'dob'                 => 'required|date|before:today',
            'religion'            => 'nullable|string|max:20',
            'aadhar_no'           => 'nullable|digits:12',
            'father_name'         => 'required|string|max:50',
            'mother_name'         => 'nullable|string|max:50',
            'appar_id'            => 'nullable|string|max:25',
            'registration_number' => 'nullable|string|max:25',
            'state'               => 'nullable|string|max:60',
            'city'                => 'nullable|string|max:80',
            'pincode'             => 'nullable|digits:6',
            'local_address'       => 'nullable|string|max:250',
            // Sent only by a page opened before the two addresses were merged.
            'permanent_address'   => 'nullable|string|max:250',
            'photo'               => $image,
            'signature'           => $image,
        ], [
            'name.required'          => 'Please enter the full name.',
            'name.max'               => 'Full name may not be longer than 50 characters.',
            'email.email'            => 'Please enter a valid email address.',
            'mobile.required'        => 'Please enter the mobile number.',
            'mobile.digits'          => 'Mobile number must be exactly 10 digits.',
            'gender.required'        => 'Please select the gender.',
            'class_name.required_without' => 'Please select a class.',
            'dob.required'           => 'Please enter the date of birth.',
            'dob.before'             => 'The date of birth must be before today.',
            'aadhar_no.digits'       => 'Aadhar number must be exactly 12 digits.',
            'father_name.required'   => "Please enter the father's name.",
            'father_name.max'        => "Father's name may not be longer than 50 characters.",
            'mother_name.max'        => "Mother's name may not be longer than 50 characters.",
            'pincode.digits'         => 'Pincode must be exactly 6 digits.',
            'photo.required'         => 'Please add the student photo.',
            'photo.image'            => 'The student photo must be a JPG, PNG or WebP image.',
            'photo.mimes'            => 'The student photo must be a JPG, PNG or WebP image.',
            'photo.min'              => "The student photo must be {$size}.",
            'photo.max'              => "The student photo must be {$size}.",
            'signature.required'     => 'Please add the signature.',
            'signature.image'        => 'The signature must be a JPG, PNG or WebP image.',
            'signature.mimes'        => 'The signature must be a JPG, PNG or WebP image.',
            'signature.min'          => "The signature must be {$size}.",
            'signature.max'          => "The signature must be {$size}.",
        ]);

        // The bot trap (a field no one sees), as on the website's other forms.
        if (filled($request->input('company'))) {
            return response()->json(['success' => true, 'message' => self::THANKS]);
        }

        $orgId = (int) $v['organization_id'];

        // The class must be the school's own.
        $standard = null;
        if (! empty($v['standard_id'])) {
            $standard = Standard::where('organization_id', $orgId)->where('is_active', true)->find((int) $v['standard_id']);
            if (! $standard) {
                throw ValidationException::withMessages(['standard_id' => 'Please select a class.']);
            }
        }

        $className = $standard ? trim((string) $standard->name) : trim((string) $v['class_name']);
        $tenth     = self::asksTenth($className) ? $this->tenth($request) : null;
        $date      = fn ($d) => $d ? Carbon::parse($d)->format('d M Y') : '';

        // Every answer, labelled and in the form's order.
        $answers = [
            'Full Name'           => $v['name'],
            'Email'               => $v['email'] ?? '',
            'Mobile'              => $v['mobile'],
            'Gender'              => ucfirst($v['gender']),
            'Class'               => $className,
            'Date of Birth'       => $date($v['dob']),
            'Class 10 Board'      => $tenth['board'] ?? '',
            'Class 10 Marks'      => $tenth['marks'] ?? '',
            'Religion'            => $v['religion'] ?? '',
            'Aadhar Number'       => $v['aadhar_no'] ?? '',
            "Father's Name"       => $v['father_name'],
            "Mother's Name"       => $v['mother_name'] ?? '',
            'Apaar ID'            => $v['appar_id'] ?? '',
            'Registration Number' => $v['registration_number'] ?? '',
            'State'               => $v['state'] ?? '',
            'City'                => $v['city'] ?? '',
            'Pincode'             => $v['pincode'] ?? '',
            'Address'             => ($v['local_address'] ?? null) ?: ($v['permanent_address'] ?? ''),
        ];
        $rows = [];
        foreach ($answers as $label => $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                $rows[] = ['label' => $label, 'value' => $value];
            }
        }

        $dir    = 'admin/admissions/website/' . $orgId;
        $sent   = [['Student Photo', 'photo', $dir], ['Signature', 'signature', $dir]];
        if ($tenth) {
            $sent[] = ['Class 10 Marksheet', 'marksheet', AdmissionFile::MARKSHEETS . '/' . $orgId];
        }
        $files = [];
        foreach ($sent as [$label, $field, $folder]) {
            $file = $request->file($field);
            $path = $file->store($folder, 's3');
            if (! $path) {
                // Nothing is saved without its files: they are asked to send it again.
                Storage::disk('s3')->delete(array_column($files, 'file'));

                return response()->json(['success' => false, 'message' => 'Your files could not be uploaded. Please try again.'], 503);
            }
            $files[] = ['label' => $label, 'file' => $path, 'original_name' => $file->getClientOriginalName()];
        }

        $message = implode("\n", array_map(
            fn ($r) => $r['label'] . ': ' . $r['value'],
            array_filter($rows, fn ($r) => ! in_array($r['label'], ['Full Name', 'Email', 'Mobile'], true)),
        ));

        DB::transaction(function () use ($orgId, $v, $standard, $className, $rows, $files, $message) {
            SchoolWebsiteEnquiry::create([
                'organization_id' => $orgId,
                'type'            => 'admission',
                'name'            => $v['name'],
                'email'           => $v['email'] ?? null,
                'phone'           => $v['mobile'],
                'subject'         => 'Online Admission' . ($className !== '' ? ' — ' . $className : ''),
                'message'         => $message,
                'data'            => array_merge($rows, array_map(fn ($f) => ['label' => $f['label'], 'value' => '', 'file' => $f['file']], $files)),
            ]);

            AdmissionEnquiry::create([
                'organization_id' => $orgId,
                'student_name'    => $v['name'],
                'email'           => $v['email'] ?? null,
                'mobile'          => $v['mobile'],
                'guardian_name'   => $v['father_name'],
                'address'         => ($v['local_address'] ?? null) ?: ($v['permanent_address'] ?? null),
                'standard_id'     => $standard?->id,
                'admission_fee'   => 0,
                'status'          => 'pending',
                'source'          => AdmissionEnquiry::SOURCE_WEBSITE,
                'details'         => $rows,
                'documents'       => array_map(fn ($f) => ['name' => $f['label'], 'path' => $f['file'], 'original_name' => $f['original_name']], $files),
            ]);
        });

        return response()->json(['success' => true, 'message' => self::THANKS]);
    }

    /**
     * A Class 11 student's Class 10 details, all of them required: the board
     * (typed in for Other), the marks out of the total, and the marksheet.
     *
     * @return array{board: string, marks: string}
     */
    private function tenth(Request $request): array
    {
        $mb = self::MARKSHEET_MB;

        $v = $request->validate([
            'tenth_board'       => 'required|in:' . implode(',', self::BOARDS),
            'tenth_board_other' => 'required_if:tenth_board,' . self::OTHER_BOARD . '|nullable|string|max:80',
            'tenth_obtained'    => 'required|numeric|decimal:0,2|gt:0|max:9999',
            'tenth_total'       => 'required|numeric|decimal:0,2|gt:0|max:9999|gte:tenth_obtained',
            'marksheet'         => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:' . ($mb * 1024)],
        ], [
            'tenth_board.required'          => 'Please select the Class 10 board.',
            'tenth_board.in'                => 'Please select the Class 10 board.',
            'tenth_board_other.required_if' => 'Please enter the name of the Class 10 board.',
            'tenth_board_other.max'         => "The board's name may not be longer than 80 characters.",
            'tenth_obtained.required'       => 'Please enter the marks obtained in Class 10.',
            'tenth_obtained.*'              => 'Please enter the marks obtained in Class 10 correctly.',
            'tenth_total.required'          => 'Please enter the total marks of Class 10.',
            'tenth_total.gte'               => 'Class 10 marks obtained may not be more than the total marks.',
            'tenth_total.*'                 => 'Please enter the total marks of Class 10 correctly.',
            'marksheet.required'            => 'Please add the Class 10 marksheet.',
            'marksheet.mimes'               => 'The Class 10 marksheet must be a JPG, PNG, WebP or PDF file.',
            'marksheet.max'                 => "The Class 10 marksheet must be {$mb} MB or smaller.",
            'marksheet.uploaded'            => "The Class 10 marksheet must be {$mb} MB or smaller.",
        ]);

        $got   = (float) $v['tenth_obtained'];
        $total = (float) $v['tenth_total'];

        return [
            'board' => $v['tenth_board'] === self::OTHER_BOARD ? trim((string) $v['tenth_board_other']) : $v['tenth_board'],
            'marks' => $got . ' out of ' . $total . ' (' . round($got / $total * 100, 2) . '%)',
        ];
    }
}
