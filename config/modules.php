<?php

/*
|--------------------------------------------------------------------------
| Toggleable School Modules
|--------------------------------------------------------------------------
| Each entry is a feature a super-admin can turn ON / OFF per school.
|
| 'links' lists the route names (admin + accounts panels) that belong to
| the module. These are used in two places:
|   1. Sidebar / Quick-Links / dashboard menu filtering (hide disabled).
|   2. The route guard middleware (App\Http\Middleware\EnsureModuleEnabled).
|
| IMPORTANT — backward compatibility:
|   * Any route NOT listed here is treated as a CORE feature and is ALWAYS
|     available (Home, Students, Teachers, Analytics, Profile, etc). Every
|     tile of the admin's More is a module since 2026-12-07.
|   * A school with NO saved configuration gets every module at its
|     'default' (true) — so existing schools keep ALL features. Nothing is
|     hidden until a super-admin explicitly turns something off.
*/

return [
    'fees' => [
        'label'   => 'Fees',
        'default' => true,
        'links'   => [
            'admin.fee',
            'admin.fee-structure',
            'accounts.fee-submission',
            'accounts.view-fee',
            'accounts.fee-structure',
            'accounts.payments',
            'accounts.penalties',
            'accounts.fee-cycles',
            'accounts.fee-concessions',
            // The accounts desk's Fees page, for a school on Custom Fee.
            'accounts.custom-fee',
        ],
    ],
    // Not a page: on = the school admin's Fee → Payments has a Delete on each
    // payment taken at the school (not one paid online in the app). OFF until
    // the Super Admin turns it on (App\Livewire\Concerns\HandlesPayments).
    'fee_delete' => [
        'label'   => 'Delete Fee',
        'default' => false,
        'links'   => [],
    ],
    'payroll' => [
        'label'   => 'Payroll',
        'default' => true,
        'links'   => ['admin.payroll', 'accounts.payroll'],
    ],
    'credit' => [
        'label'   => 'Credit',
        'default' => true,
        'links'   => ['admin.credit', 'accounts.credit'],
    ],
    'attendance' => [
        'label'   => 'Attendance',
        'default' => true,
        'links'   => ['admin.attendance', 'accounts.attendance'],
    ],
    'transport' => [
        'label'   => 'Transportation',
        'default' => true,
        'links'   => ['admin.transport', 'accounts.transport'],
    ],
    'homework' => [
        'label'   => 'Homework',
        'default' => true,
        'links'   => ['admin.homework'],
    ],
    'timetable' => [
        'label'   => 'Time Table',
        'default' => true,
        'links'   => ['admin.timetable', 'admin.arrangement'],
    ],
    'announcement' => [
        'label'   => 'Announcement',
        'default' => true,
        'links'   => ['admin.announcement'],
    ],
    'calendar' => [
        'label'   => 'Calendar',
        'default' => true,
        'links'   => ['admin.calender', 'accounts.calendar'],
    ],
    'syllabus' => [
        'label'   => 'Syllabus',
        'default' => true,
        'links'   => ['admin.syllabus'],
    ],
    'content' => [
        'label'   => 'Content',
        'default' => true,
        'links'   => ['admin.content'],
    ],
    // Key stays 'quiz' so schools that already toggled this module keep their setting.
    'quiz' => [
        'label'   => 'Assignments',
        'default' => true,
        'links'   => ['admin.assignments', 'admin.quiz'],
    ],
    'book' => [
        'label'   => 'Book / Library',
        'default' => true,
        'links'   => ['admin.book'],
    ],
    'enquiries' => [
        'label'   => 'Enquiries',
        'default' => true,
        'links'   => ['admin.enqueries'],
    ],
    'id_card' => [
        'label'   => 'ID Card',
        'default' => true,
        'links'   => ['admin.id-card', 'accounts.id-card'],
    ],
    'exam' => [
        'label'   => 'Exam',
        'default' => true,
        // Exam Copy is its own module since 2026-12-07 (exam_copy, below); a
        // school that had Exam off got Exam Copy off with it (migration
        // 2026_12_07_200000_split_exam_copy_module).
        'links'   => ['admin.add-exam', 'admin.seating-plan'],
    ],
    'admit_card' => [
        'label'   => 'Admit Card',
        'default' => true,
        'links'   => ['admin.admit-card', 'accounts.admit-card'],
    ],
    'performance' => [
        'label'   => 'Performance',
        'default' => true,
        'links'   => ['admin.performance'],
    ],
    'report_card' => [
        'label'   => 'Report Card',
        'default' => true,
        'links'   => ['admin.report-card', 'accounts.report-card'],
    ],
    'tc_certificate' => [
        'label'   => 'TC & Certificate',
        'default' => true,
        'links'   => ['admin.tc-certificate', 'accounts.tc-certificate'],
    ],
    'admissions' => [
        'label'   => 'Admissions',
        'default' => true,
        'links'   => ['admin.admissions', 'accounts.admissions'],
    ],

    // ── The admin's More screen (user's ask of 2026-12-07): every tile is a
    //    module the Super Admin picks, in the tiles' order. All on by default,
    //    so a school with nothing saved keeps every tile. (Admissions is above,
    //    Push Notification is the Notification module, kept last.)
    'messaging' => [
        'label'   => 'Messaging',
        'default' => true,
        'links'   => ['admin.messaging'],
    ],
    'reception' => [
        'label'   => 'Reception',
        'default' => true,
        'links'   => ['admin.reception'],
    ],
    'gatepass' => [
        'label'   => 'Gatepass',
        'default' => true,
        'links'   => ['admin.gatepass', 'admin.gatepass.pdf'],
    ],
    'users' => [
        'label'   => 'Users',
        'default' => true,
        'links'   => ['admin.users'],
    ],
    'boards' => [
        'label'   => 'Boards',
        'default' => true,
        'links'   => ['admin.boards'],
    ],
    'website_data' => [
        'label'   => 'Website Data',
        'default' => true,
        'links'   => ['admin.website-data'],
    ],
    'exam_copy' => [
        'label'   => 'Exam Copy',
        'default' => true,
        'links'   => ['admin.exam-copy'],
    ],
    'complaints' => [
        'label'   => 'Complaints',
        'default' => true,
        'links'   => ['admin.complaints'],
    ],
    'contact_admin' => [
        'label'   => 'Contact Admin',
        'default' => true,
        'links'   => ['admin.contact-admin'],
    ],
    'setting' => [
        'label'   => 'Setting',
        'default' => true,
        'links'   => ['admin.setting'],
    ],
    'rules' => [
        'label'   => 'Rules & Regulation',
        'default' => true,
        'links'   => ['admin.rules-and-regulation'],
    ],
    'about_app' => [
        'label'   => 'About App',
        'default' => true,
        'links'   => ['admin.about-app'],
    ],
    'rate_lms' => [
        'label'   => 'Rate LMS',
        'default' => true,
        'links'   => ['admin.rate-lms'],
    ],
    'terms_conditions' => [
        'label'   => 'Terms & Conditions',
        'default' => true,
        'links'   => ['admin.terms-and-condition'],
    ],
    'privacy_policy' => [
        'label'   => 'Privacy Policy',
        'default' => true,
        'links'   => ['admin.privacy-policy'],
    ],
    'terms_of_use' => [
        'label'   => 'Terms Of Use',
        'default' => true,
        'links'   => ['admin.terms-of-use'],
    ],
    // More → ITI: its own students, fees and receipts. OFF until the Super Admin
    // ticks it in the school's Other tab (App\Support\SchoolTools).
    'iti' => [
        'label'   => 'ITI',
        'default' => false,
        'links'   => ['admin.iti', 'admin.iti.receipt'],
    ],
    // App push notifications. Off = no push of any kind reaches the phones of
    // this school's students, teachers or staff (App\Services\FirebaseNotificationService),
    // and the admin's More → Push Notification is not there.
    'notification' => [
        'label'   => 'Notification',
        'default' => true,
        'links'   => ['admin.push-notification'],
    ],
];
