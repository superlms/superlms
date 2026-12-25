<?php

use App\Http\Controllers\Admin\CertificatePdfController;
use App\Http\Controllers\Admin\FeeReceiptController;
use App\Http\Controllers\Admin\ReportCardController;
use App\Http\Controllers\Admin\TimetablePdfController;
use App\Livewire\Admin\Home;
use App\Livewire\Admin\Standard;
use App\Livewire\Admin\Student;
use App\Livewire\Admin\Teacher;
use App\Livewire\Admin\Announcement;
use App\Livewire\Admin\TimeTable;
use App\Livewire\Admin\Arrangement;
use App\Livewire\Admin\Fee;
use App\Livewire\Admin\FeeStructure;
use App\Livewire\Admin\Homework;
use App\Livewire\Admin\Attendance;
use App\Livewire\Admin\Syllabus;
use App\Livewire\Admin\Calender;
use App\Livewire\Admin\RulesAndRegulation;
use App\Livewire\Admin\Content;
use App\Livewire\Admin\Performance;
use App\Livewire\Admin\Analytics;
use App\Livewire\Admin\Assignments;
use App\Livewire\Admin\Support;
use App\Livewire\Admin\IdCard;
use App\Livewire\Admin\AdmitCard;
use App\Livewire\Admin\SeatingPlan;
use App\Livewire\Admin\Setting;
use App\Livewire\Admin\ExamCopy;
use App\Livewire\Admin\ReportCard;
use App\Livewire\Admin\ContactAdmin;
use App\Livewire\Admin\AboutApp;
use App\Livewire\Admin\WebsiteData;
use App\Livewire\Admin\Documents;
use App\Livewire\Admin\AddExam;
use App\Livewire\Admin\Book;
use App\Livewire\Admin\Credit;
use App\Livewire\Admin\RateLms;
use App\Livewire\Admin\Enqueries;
use App\Livewire\Admin\Login;
use App\Livewire\Admin\Payroll;
use App\Livewire\Admin\PrivacyPolicy;
use App\Livewire\Admin\QuickLinks;
use App\Livewire\Admin\TcCertificate;
use App\Livewire\Admin\TermOfUse;
use App\Livewire\Admin\TermsAndCondition;
use App\Livewire\Admin\Transport;
use App\Livewire\Admin\AccountUsers;
use App\Livewire\Admin\Admissions;
use App\Livewire\Admin\Ledger;
use App\Livewire\Admin\Lists;
use App\Livewire\Admin\More;
use App\Livewire\Admin\Users;
use App\Livewire\AppLock;
use App\Livewire\Chat\Messenger;
use App\Livewire\Components\Notification;
use App\Livewire\Components\Profile;
use App\Livewire\ResetPassword;
use Illuminate\Support\Facades\Route;

// The login page shows its form even with a school already signed in on this
// browser (say, one the super-admin opened from Schools → Login): another
// school's admin signs in here and the browser moves to their school. It used
// to be guest-only, so it sent them straight back to the school already open.
Route::get('login', Login::class)->name('admin.login');

Route::middleware(['guest:admin'])->group(function () {
    Route::get('reset-password', ResetPassword::class)->name('reset.password');
});

// Public PWA launch entry — lives inside the admin app's /{organization}/ scope
// so the installed admin app doesn't claim super-admin/accounts URLs. The
// school's panel still open in some window or tab → the school home. Opened
// afresh → a code mailed to the account that signed in to this school on this
// device, and then the school home; nobody has → the admin login screen
// (App\Livewire\AppLock).
//
// The admin guard's session cookie is shared across every browser tab/installed
// shortcut, so a super-admin using "login as school" in one tab would silently
// flip every other installed admin shortcut to that school too. An installed
// shortcut stays pinned to the school it was installed for: its start_url names
// the school (see pwa.manifest in web.php), and the code it asks for signs the
// admin guard back onto that school regardless of whatever session state the
// browser side is currently in. The start_url's permanent signature used to
// sign the school's admin in by itself; it is no longer looked at — the code is
// what opens the app now.
//
// A school's id only: left open to any word, this route also took
// /accounts/launch — registered further down — and the accounts app opened the
// admin panel.
Route::get('/{organization}/launch', AppLock::class)
    ->whereNumber('organization')
    ->defaults('panel', 'admin')
    ->name('admin.launch');

Route::middleware(['auth:admin', 'admin', 'module'])->group(function () {
    Route::prefix('/{organization}')->group(function () {
        Route::get('/home', Home::class)->name('admin.home');
        Route::get('/quick-links', QuickLinks::class)->name('admin.quick-links');
        Route::get('/standard', Standard::class)->name('admin.standard');
        Route::get('/add-exam', AddExam::class)->name('admin.add-exam');
        Route::get('/student', Student::class)->name('admin.student');
        // A student's photo from this site: small for the list, whole for the cropper.
        Route::get('/student/{user}/photo', [\App\Http\Controllers\Admin\StudentPhotoController::class, 'show'])
            ->whereNumber('user')
            ->name('admin.student.photo');
        Route::get('/admissions', Admissions::class)->name('admin.admissions');
        // More → Boards: the Class 9–12 students only.
        Route::get('/boards', \App\Livewire\Admin\Boards::class)->name('admin.boards');
        Route::get('/lists',      Lists::class)->name('admin.lists');
        Route::get('/teacher', Teacher::class)->name('admin.teacher');
        // A teacher's photo from this site, whole, for the photo editor.
        Route::get('/teacher/{user}/photo', [\App\Http\Controllers\Admin\TeacherPhotoController::class, 'show'])
            ->whereNumber('user')
            ->name('admin.teacher.photo');
        Route::get('/announcement', Announcement::class)->name('admin.announcement');
        Route::get('/timetable', TimeTable::class)->name('admin.timetable');
        Route::get('/timetable/print', [TimetablePdfController::class, 'printList'])
            ->name('admin.timetable.print');
        Route::get('/timetable/{standard}/{section}/pdf', [TimetablePdfController::class, 'download'])
            ->whereNumber(['standard', 'section'])
            ->name('admin.timetable.pdf');
        Route::get('/timetable/teacher/{teacher}/pdf', [TimetablePdfController::class, 'downloadTeacher'])
            ->whereNumber('teacher')
            ->name('admin.timetable.teacher.pdf');
        Route::get('/arrangement', Arrangement::class)->name('admin.arrangement');
        Route::get('/fee', Fee::class)->name('admin.fee');
        Route::get('/fee-structure', FeeStructure::class)->name('admin.fee-structure');
        Route::get('/ledger', Ledger::class)->name('admin.ledger');
        Route::get('/more', More::class)->name('admin.more');
        // The school's messaging wallet, and its WhatsApp / email to many (More → Messaging).
        Route::get('/messaging', \App\Livewire\Admin\Messaging::class)->name('admin.messaging');
        // The school's own push notifications to its students and teachers (More → Push Notification).
        Route::get('/push-notification', \App\Livewire\Admin\PushNotification::class)->name('admin.push-notification');
        // More → Reception (the visitor book), Gatepass (a student let out, and its slip) and Complaints.
        Route::get('/reception', \App\Livewire\Admin\Reception::class)->name('admin.reception');
        // More → ITI (a school the Super Admin turned it on for), and its fee receipt.
        Route::get('/iti', \App\Livewire\Admin\Iti::class)->name('admin.iti');
        Route::get('/iti/receipt/{id}', [\App\Http\Controllers\Admin\ItiReceiptController::class, 'show'])
            ->whereNumber('id')
            ->name('admin.iti.receipt');
        Route::get('/gatepass', \App\Livewire\Admin\Gatepass::class)->name('admin.gatepass');
        Route::get('/gatepass/{id}/pdf', [\App\Http\Controllers\Admin\GatePassController::class, 'pdf'])
            ->whereNumber('id')
            ->name('admin.gatepass.pdf');
        Route::get('/complaints', \App\Livewire\Admin\Complaints::class)->name('admin.complaints');
        Route::get('/ledger/statement', [\App\Http\Controllers\Admin\LedgerStatementController::class, 'download'])
            ->name('admin.ledger.statement');
        Route::get('/fee-structure/pdf', [\App\Http\Controllers\Admin\FeeStructurePdfController::class, 'show'])
            ->name('admin.fee-structure.pdf');
        Route::get('/fee-structure/transport-pdf', [\App\Http\Controllers\Admin\FeeStructurePdfController::class, 'transport'])
            ->name('admin.fee-structure.transport-pdf');
        Route::get('/fee/receipt/{id}', [FeeReceiptController::class, 'show'])->name('admin.fee.receipt');
        // A Custom Fee payment's receipt (App\Support\CustomFee).
        Route::get('/fee/custom-receipt/{id}', [\App\Http\Controllers\Admin\CustomFeeReceiptController::class, 'show'])
            ->whereNumber('id')
            ->name('admin.fee.custom-receipt');
        Route::get('/homework', Homework::class)->name('admin.homework');
        Route::get('/attendance', Attendance::class)->name('admin.attendance');
        Route::get('/syllabus', Syllabus::class)->name('admin.syllabus');
        Route::get('/calender', Calender::class)->name('admin.calender');
        Route::get('/rules-and-regulation', RulesAndRegulation::class)->name('admin.rules-and-regulation');
        Route::get('/content', Content::class)->name('admin.content');
        Route::get('/performance', Performance::class)->name('admin.performance');
        Route::get('/analytics', Analytics::class)->name('admin.analytics');
        Route::get('/users', Users::class)->name('admin.users');
        Route::get('/messages', Messenger::class)->name('admin.messages');
        Route::get('/assignments', Assignments::class)->name('admin.assignments');
        // Old "Quiz" screen — kept so saved links / bookmarks land on its replacement.
        Route::get('/quiz', fn($organization) => redirect()->route('admin.assignments', ['organization' => $organization]))
            ->name('admin.quiz');
        Route::get('/book', Book::class)->name('admin.book');
        Route::get('/support', Support::class)->name('admin.support');
        Route::get('/id-card', IdCard::class)->name('admin.id-card');
        Route::get('/admit-card', AdmitCard::class)->name('admin.admit-card');
        Route::get('/seating-plan', SeatingPlan::class)->name('admin.seating-plan');
        Route::get('/exam-copy', ExamCopy::class)->name('admin.exam-copy');
        Route::get('/report-card', ReportCard::class)->name('admin.report-card');
        Route::get('/contact-admin', ContactAdmin::class)->name('admin.contact-admin');
        Route::get('/about-app', AboutApp::class)->name('admin.about-app');
        Route::get('/website-data', WebsiteData::class)->name('admin.website-data');
        Route::get('/documents', Documents::class)->name('admin.documents');
        Route::get('/rate-lms', RateLms::class)->name('admin.rate-lms');
        Route::get('/enqueries', Enqueries::class)->name('admin.enqueries');
        Route::get('/terms-and-condition', TermsAndCondition::class)->name('admin.terms-and-condition');
        Route::get('/payroll', Payroll::class)->name('admin.payroll');
        Route::get('/transport', Transport::class)->name('admin.transport');
        Route::get('/tc-certificate', TcCertificate::class)->name('admin.tc-certificate');
        Route::get('/privacy-policy', PrivacyPolicy::class)->name('admin.privacy-policy');
        Route::get('/credit', Credit::class)->name('admin.credit');
        Route::get('/terms-of-use', TermOfUse::class)->name('admin.terms-of-use');
        Route::get('/account-users', AccountUsers::class)->name('admin.account-users');
        Route::get('/setting', Setting::class)->name('admin.setting');

        //Navbar Route
        Route::get('/profile', Profile::class)->name('admin.profile');
        Route::get('/notification', Notification::class)->name('admin.notification');
        // What came in while the admin is working — a toast with a voice (partials.live-notify)
        Route::get('/notification/live', \App\Http\Controllers\LiveNotificationController::class)
            ->name('admin.notification.live');

        //Certificate PDF Download Routes
        Route::get('/certificates/{id}/download', [CertificatePdfController::class, 'downloadCert'])
            ->name('admin.cert.download');
        Route::get('/certificates/{id}/view', [CertificatePdfController::class, 'viewCert'])
            ->name('admin.cert.view');

        Route::get('/tc/{id}/download', [CertificatePdfController::class, 'downloadTc'])
            ->name('admin.tc.download');
        Route::get('/tc/{id}/view', [CertificatePdfController::class, 'viewTc'])
            ->name('admin.tc.view');

        // Character certificate (चरित्र प्रमाण-पत्र), in Hindi or English
        Route::get('/character-certificate/{id}/download', [CertificatePdfController::class, 'downloadCc'])
            ->name('admin.cc.download');
        Route::get('/character-certificate/{id}/view', [CertificatePdfController::class, 'viewCc'])
            ->name('admin.cc.view');

        // Report Card PDF Routes
        Route::get('/report-card/{id}/download', [ReportCardController::class, 'download'])
            ->name('admin.report-card.download');
        Route::get('/report-card/{id}/print', [ReportCardController::class, 'print'])
            ->name('admin.report-card.print');
        Route::get('/report-card/{id}/view', [ReportCardController::class, 'view'])
            ->name('admin.report-card.view');

        // Performance → Progress Report: one exam's A5 report card (App\Support\ProgressReport).
        // Named under admin.performance, so a sub-admin given Performance has them too.
        Route::get('/performance/progress-report/view', [\App\Http\Controllers\Admin\ProgressReportController::class, 'view'])
            ->name('admin.performance.progress-report.view');
        Route::get('/performance/progress-report/download', [\App\Http\Controllers\Admin\ProgressReportController::class, 'download'])
            ->name('admin.performance.progress-report.download');

        // Lists → custom list PDF
        Route::get('/lists/pdf', [\App\Http\Controllers\Admin\ListReportController::class, 'generate'])
            ->name('admin.lists.pdf');

        // Seating Plan printable chart
        Route::get('/seating-plan/{id}/print', [\App\Http\Controllers\Admin\SeatingPlanPrintController::class, 'print'])
            ->name('admin.seating-plan.print');
        // Who sits where for one session — the same landscape sheet printed or
        // downloaded, narrowed by room or by class.
        Route::get('/seating-plan/{id}/list', [\App\Http\Controllers\Admin\SeatingListController::class, 'print'])
            ->name('admin.seating-plan.list');
        Route::get('/seating-plan/{id}/list/pdf', [\App\Http\Controllers\Admin\SeatingListController::class, 'pdf'])
            ->name('admin.seating-plan.list-pdf');
        // Per-room seating chart as a downloadable PDF
        Route::get('/seating-plan/{id}/room/{roomId}/pdf', [\App\Http\Controllers\Admin\SeatingPlanPrintController::class, 'roomPdf'])
            ->name('admin.seating-plan.room-pdf');

        // Datesheet — the class's papers on one landscape page
        Route::get('/datesheet/{id}/print', [\App\Http\Controllers\Admin\DatesheetPrintController::class, 'print'])
            ->name('admin.datesheet.print');

        // ID Card printable / download
        Route::get('/id-card/{type}/{id}/print', [\App\Http\Controllers\Admin\IdCardPrintController::class, 'print'])
            ->name('admin.id-card.print');
        // ID Card → Export: the data (with photos) as a spreadsheet, columns as picked
        Route::get('/id-card/export', [\App\Http\Controllers\Admin\IdCardExportController::class, 'download'])
            ->name('admin.id-card.export');
        // …built a few seconds at a time, so a whole school's photos never hit the gateway's 60 s
        Route::post('/id-card/export/start', [\App\Http\Controllers\Admin\IdCardExportController::class, 'start'])
            ->name('admin.id-card.export.start');
        Route::post('/id-card/export/{id}/step', [\App\Http\Controllers\Admin\IdCardExportController::class, 'step'])
            ->where('id', '[A-Za-z0-9]{24}')->name('admin.id-card.export.step');
        Route::get('/id-card/export/{id}/file', [\App\Http\Controllers\Admin\IdCardExportController::class, 'file'])
            ->where('id', '[A-Za-z0-9]{24}')->name('admin.id-card.export.file');

        // Transport fee receipt
        Route::get('/transport/receipt/{id}', [\App\Http\Controllers\Admin\TransportReceiptController::class, 'show'])
            ->name('admin.transport.receipt');

        // Admit Card view / download / print-all
        Route::get('/admit-card/{id}/view', [\App\Http\Controllers\Admin\AdmitCardController::class, 'view'])
            ->name('admin.admit-card.view');
        Route::get('/admit-card/{id}/download', [\App\Http\Controllers\Admin\AdmitCardController::class, 'download'])
            ->name('admin.admit-card.download');
        Route::get('/admit-card/{id}/pdf', [\App\Http\Controllers\Admin\AdmitCardController::class, 'pdf'])
            ->name('admin.admit-card.pdf');
        Route::get('/admit-card/print-all', [\App\Http\Controllers\Admin\AdmitCardController::class, 'printAll'])
            ->name('admin.admit-card.print-all');
        Route::post('/admit-card/{id}/delete', [\App\Http\Controllers\Admin\AdmitCardController::class, 'destroy'])
            ->name('admin.admit-card.destroy');
    });
});
