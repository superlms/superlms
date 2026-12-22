<?php

namespace App\Support\Import;

/**
 * What a student or teacher file can carry, and the headings schools write for
 * each — in English, Hindi and Hindi in English letters — so a school's own
 * list is read as it is.
 *
 * `is` headings are the field itself; `has` words find it inside a longer
 * heading ("Name of the Father"); `not` words rule it out ("Father's Mobile"
 * is no father's name).
 */
class ImportFields
{
    public const STUDENTS = 'students';
    public const TEACHERS = 'teachers';

    /** @return array<string, array{label: string, required: bool, example: string, is: list<string>, has: list<string>, not: list<string>}> */
    public static function for(string $kind): array
    {
        return $kind === self::TEACHERS ? self::teachers() : self::students();
    }

    public static function label(string $kind, string $field): string
    {
        return self::for($kind)[$field]['label'] ?? $field;
    }

    /**
     * Which column is which field, from the headings: each field takes the
     * column that fits it best, and no column is used twice.
     *
     * @param  list<string>  $headings
     * @return array<string, int> field => column number
     */
    public static function guess(string $kind, array $headings): array
    {
        $scores = [];
        $names  = array_map(fn ($h) => self::plain((string) $h), $headings);
        $order  = 0;

        foreach (self::for($kind) as $field => $def) {
            $order++;
            foreach ($names as $column => $name) {
                if ($score = self::score($name, $def)) {
                    $scores[] = [$score, -$order, -$column, $field, $column];
                }
            }
        }

        rsort($scores);

        $map  = [];
        $used = [];
        foreach ($scores as [, , , $field, $column]) {
            if (!isset($map[$field]) && !isset($used[$column])) {
                $map[$field]   = $column;
                $used[$column] = true;
            }
        }

        return $map;
    }

    private static function score(string $heading, array $def): int
    {
        if ($heading === '') {
            return 0;
        }

        foreach ($def['is'] as $i => $alias) {
            if ($heading === self::plain($alias)) {
                return 1000 - $i;   // the first ones are the surest
            }
        }

        $padded = ' ' . $heading . ' ';
        foreach ($def['not'] as $word) {
            if (str_contains($padded, ' ' . $word . ' ')) {
                return 0;
            }
        }

        $best = 0;
        foreach ($def['has'] as $words) {
            if (str_contains($padded, ' ' . self::plain($words) . ' ')) {
                $best = max($best, 100 + mb_strlen($words));
            }
        }

        return $best;
    }

    /** "Father's Name *" → "fathers name". */
    public static function plain(string $heading): string
    {
        $heading = mb_strtolower($heading);
        $heading = str_replace(["'", '’', '`', '.'], '', $heading);
        // "(DD/MM/YYYY)", "(as per Aadhaar)": how to fill it, not what it is.
        $heading = preg_replace('/\([^)]*\)/u', ' ', $heading);
        $heading = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', (string) $heading);

        return trim((string) $heading);
    }

    private static function students(): array
    {
        $people = ['mobile', 'phone', 'contact', 'whatsapp', 'number', 'no', 'email', 'mail', 'aadhar', 'aadhaar', 'occupation', 'income', 'qualification', 'age', 'photo'];

        return [
            'name' => self::field('Student Name', true, 'Aarav Sharma',
                ['student name', 'students name', 'name of student', 'name of the student', 'full name', 'name', 'student', 'student full name', 'pupil name', 'candidate name', 'child name', 'chhatra ka naam', 'bachche ka naam', 'naam', 'छात्र का नाम', 'विद्यार्थी का नाम', 'छात्र/छात्रा का नाम', 'नाम'],
                ['student name', 'name of student', 'student'],
                array_merge($people, ['father', 'fathers', 'mother', 'mothers', 'school', 'class', 'id', 'type', 'status', 'category', 'code', 'pen'])),

            'father_name' => self::field("Father's Name", true, 'Rakesh Sharma',
                ['father name', 'fathers name', 'name of father', 'father', 'f name', 'fname', 'father guardian name', 'guardian name', 'parent name', 'parents name', 'pita ka naam', 'pita', 'पिता का नाम', 'पिता'],
                ['father', 'fathers', 'guardian', 'pita', 'पिता'],
                array_merge($people, ['mother', 'mothers'])),

            'mother_name' => self::field("Mother's Name", false, 'Sunita Sharma',
                ['mother name', 'mothers name', 'name of mother', 'mother', 'm name', 'mname', 'mata ka naam', 'mata', 'माता का नाम', 'माता'],
                ['mother', 'mothers', 'mata', 'माता'],
                array_merge($people, ['father', 'fathers', 'tongue'])),

            'class' => self::field('Class', true, 'Class 6',
                ['class', 'standard', 'std', 'grade', 'class name', 'class section', 'class and section', 'class sec', 'class std', 'present class', 'current class', 'kaksha', 'कक्षा', 'क्लास'],
                ['class', 'standard', 'grade', 'kaksha', 'कक्षा'],
                ['teacher', 'roll', 'last', 'previous', 'admitted', 'admission', 'passed']),

            'section' => self::field('Section', true, 'A',
                ['section', 'sec', 'section name', 'division', 'div', 'varg', 'सेक्शन', 'वर्ग', 'अनुभाग'],
                ['section', 'सेक्शन'],
                ['class']),

            'dob' => self::field('Date of Birth', true, '15/08/2014',
                ['date of birth', 'dob', 'd o b', 'birth date', 'birthdate', 'birthday', 'janm tithi', 'janam tithi', 'जन्म तिथि', 'जन्मतिथि', 'जन्म दिनांक'],
                ['birth', 'dob', 'janm', 'जन्म'],
                ['place', 'certificate', 'words']),

            'gender' => self::field('Gender', true, 'Male',
                ['gender', 'sex', 'm f', 'male female', 'boy girl', 'ling', 'लिंग'],
                ['gender', 'sex', 'लिंग'],
                []),

            'mobile' => self::field('Mobile', true, '9876543210',
                ['mobile', 'mobile no', 'mobile number', 'student mobile', 'student mobile no', 'contact no', 'contact number', 'contact', 'phone', 'phone no', 'phone number', 'whatsapp no', 'whatsapp number', 'whatsapp', 'father mobile', 'father mobile no', 'fathers mobile no', 'fathers mobile', 'father contact no', 'parent mobile no', 'parents mobile no', 'mobile no 1', 'mobile 1', 'mob', 'mob no', 'mobail', 'मोबाइल', 'मोबाइल नंबर', 'मोबाइल नं', 'फोन नंबर'],
                ['mobile', 'phone', 'contact', 'whatsapp', 'मोबाइल', 'फोन'],
                ['emergency', 'alternate', 'alternative', 'other', 'person', 'name']),

            'email' => self::field('Email', false, 'parent@example.com',
                ['email', 'email id', 'e mail', 'mail', 'mail id', 'email address', 'student email', 'ईमेल'],
                ['email', 'e mail', 'ईमेल'],
                []),

            'registration_number' => self::field('Registration / Old Admission No.', false, '1245',
                ['registration no', 'registration number', 'reg no', 'regd no', 'regn no', 'admission no', 'admission number', 'adm no', 'admn no', 'old admission no', 'scholar no', 'scholar number', 'scholar register no', 'enrollment no', 'enrolment no', 'gr no', 'पंजीकरण संख्या', 'प्रवेश संख्या', 'प्रवेश क्रमांक'],
                ['registration', 'admission no', 'scholar', 'enrollment no'],
                ['date', 'fee', 'class', 'type']),

            'date_of_admission' => self::field('Date of Admission', false, '01/04/2025',
                ['date of admission', 'admission date', 'doa', 'adm date', 'date of joining', 'प्रवेश तिथि', 'प्रवेश दिनांक'],
                ['admission date', 'date of admission', 'प्रवेश तिथि'],
                []),

            'aadhar_no' => self::field('Aadhaar No.', false, '123412341234',
                ['aadhar no', 'aadhaar no', 'aadhar', 'aadhaar', 'aadhar number', 'aadhaar number', 'adhar no', 'adhar', 'adhaar no', 'aadhar card no', 'aadhaar card no', 'uid', 'uid no', 'student aadhar no', 'student aadhaar no', 'आधार', 'आधार नंबर', 'आधार संख्या', 'आधार कार्ड नंबर'],
                ['aadhar', 'aadhaar', 'adhar', 'आधार'],
                ['father', 'fathers', 'mother', 'mothers', 'name', 'guardian']),

            'appar_id' => self::field('Apaar ID', false, '123456789012',
                ['apaar id', 'apaar', 'appar id', 'apar id', 'apaar no', 'abc id', 'अपार आईडी'],
                ['apaar', 'appar'],
                []),

            'pen_no' => self::field('PEN No.', false, '20123456789',
                ['pen', 'pen no', 'pen number', 'permanent education number', 'permanent education no', 'student pen', 'udise pen'],
                ['pen', 'permanent education'],
                []),

            'religion' => self::field('Religion', false, 'Hindu',
                ['religion', 'dharm', 'dharma', 'धर्म'],
                ['religion', 'धर्म'],
                []),

            'local_address' => self::field('Address', false, 'House 12, Gandhi Nagar',
                ['address', 'local address', 'present address', 'current address', 'residential address', 'residence address', 'correspondence address', 'full address', 'village', 'pata', 'पता'],
                ['address', 'पता'],
                ['permanent', 'email', 'mail', 'school', 'office']),

            'permanent_address' => self::field('Permanent Address', false, 'House 12, Gandhi Nagar',
                ['permanent address', 'perm address', 'home address', 'sthayi pata', 'स्थायी पता'],
                ['permanent address', 'स्थायी पता'],
                []),

            'city' => self::field('City', false, 'Jaipur',
                ['city', 'town', 'district', 'dist', 'city town', 'shahar', 'शहर', 'जिला', 'ज़िला'],
                ['city', 'district'],
                []),

            'state' => self::field('State', false, 'Rajasthan',
                ['state', 'rajya', 'राज्य'],
                ['state'],
                []),

            'pincode' => self::field('Pincode', false, '302001',
                ['pincode', 'pin code', 'pin', 'postal code', 'zip', 'zip code', 'पिनकोड', 'पिन कोड'],
                ['pincode', 'pin code'],
                []),
        ];
    }

    private static function teachers(): array
    {
        $other = ['father', 'fathers', 'mother', 'mothers', 'husband', 'spouse', 'school', 'emergency'];

        return [
            'name' => self::field('Teacher Name', true, 'Meera Sharma',
                ['teacher name', 'teachers name', 'name of teacher', 'name of the teacher', 'full name', 'name', 'teacher', 'staff name', 'employee name', 'faculty name', 'shikshak ka naam', 'naam', 'शिक्षक का नाम', 'अध्यापक का नाम', 'नाम'],
                ['teacher name', 'staff name', 'employee name', 'name of teacher'],
                array_merge($other, ['mobile', 'phone', 'email', 'id', 'code'])),

            'employee_id' => self::field('Employee ID', true, 'EMP001',
                ['employee id', 'emp id', 'employee code', 'emp code', 'employee no', 'emp no', 'staff id', 'staff code', 'teacher id', 'teacher code', 'employee number', 'कर्मचारी आईडी'],
                ['employee id', 'employee code', 'emp id', 'staff id', 'teacher id'],
                ['name']),

            'email' => self::field('Email', true, 'meera@example.com',
                ['email', 'email id', 'e mail', 'mail', 'mail id', 'email address', 'ईमेल'],
                ['email', 'e mail', 'ईमेल'],
                []),

            'mobile' => self::field('Mobile', true, '9876543210',
                ['mobile', 'mobile no', 'mobile number', 'contact no', 'contact number', 'contact', 'phone', 'phone no', 'phone number', 'whatsapp no', 'whatsapp number', 'mob', 'mob no', 'मोबाइल', 'मोबाइल नंबर', 'मोबाइल नं'],
                ['mobile', 'phone', 'contact', 'whatsapp', 'मोबाइल'],
                array_merge($other, ['alternate', 'alternative', 'other', 'name', 'person'])),

            'dob' => self::field('Date of Birth', true, '05/03/1988',
                ['date of birth', 'dob', 'd o b', 'birth date', 'birthdate', 'janm tithi', 'जन्म तिथि', 'जन्मतिथि'],
                ['birth', 'dob', 'जन्म'],
                ['place']),

            'gender' => self::field('Gender', true, 'Female',
                ['gender', 'sex', 'm f', 'male female', 'ling', 'लिंग'],
                ['gender', 'sex', 'लिंग'],
                []),

            'qualification' => self::field('Qualification', true, 'M.Sc., B.Ed.',
                ['qualification', 'qualifications', 'educational qualification', 'education', 'highest qualification', 'degree', 'yogyata', 'योग्यता', 'शैक्षिक योग्यता'],
                ['qualification', 'योग्यता'],
                []),

            'address' => self::field('Address', true, 'House 12, Gandhi Nagar',
                ['address', 'local address', 'present address', 'current address', 'residential address', 'permanent address', 'full address', 'pata', 'पता'],
                ['address', 'पता'],
                ['email', 'mail', 'school']),

            'pincode' => self::field('Pincode', true, '302001',
                ['pincode', 'pin code', 'pin', 'postal code', 'zip', 'zip code', 'पिनकोड', 'पिन कोड'],
                ['pincode', 'pin code'],
                []),

            'date_of_joining' => self::field('Date of Joining', false, '01/07/2020',
                ['date of joining', 'joining date', 'doj', 'join date', 'date of appointment', 'appointment date', 'नियुक्ति तिथि'],
                ['joining', 'appointment', 'नियुक्ति'],
                []),

            'city' => self::field('City', false, 'Jaipur',
                ['city', 'town', 'district', 'dist', 'शहर', 'जिला', 'ज़िला'],
                ['city', 'district'],
                []),

            'state' => self::field('State', false, 'Rajasthan',
                ['state', 'राज्य'],
                ['state'],
                []),

            'emergency_contact' => self::field('Emergency Contact', false, '9876500000',
                ['emergency contact', 'emergency contact no', 'emergency contact number', 'emergency no', 'emergency number', 'emergency mobile', 'alternate mobile', 'alternate mobile no', 'alternate number', 'alternate no'],
                ['emergency', 'alternate'],
                ['name', 'person']),
        ];
    }

    private static function field(string $label, bool $required, string $example, array $is, array $has, array $not): array
    {
        return compact('label', 'required', 'example', 'is', 'has', 'not');
    }
}
