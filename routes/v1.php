<?php

use App\Http\Controllers\SendNotificationController;
use App\Http\Controllers\v1\AnnouncementController;
use App\Http\Controllers\v1\AttendanceController;
use App\Http\Controllers\v1\AuthController;
use App\Http\Controllers\v1\BookController;
use App\Http\Controllers\v1\CalendarController;
use App\Http\Controllers\v1\ChatController;
use App\Http\Controllers\v1\ContentController;
use App\Http\Controllers\v1\AnalyticsController;
use App\Http\Controllers\v1\DashboardController;
use App\Http\Controllers\v1\ExamController;
use App\Http\Controllers\v1\FeeController;
use App\Http\Controllers\v1\FilterController;
use App\Http\Controllers\v1\HomeWorkController;
use App\Http\Controllers\v1\IdCardController;
use App\Http\Controllers\v1\InstructorController;
use App\Http\Controllers\v1\LibraryController;
use App\Http\Controllers\v1\AccountsController;
use App\Http\Controllers\v1\AdminController;
use App\Http\Controllers\v1\AdminAnalyticsController;
use App\Http\Controllers\v1\AdminPanelController;
use App\Http\Controllers\v1\AdminChatController;
use App\Http\Controllers\v1\AdminProfileController;
use App\Http\Controllers\v1\AdminContentController;
use App\Http\Controllers\v1\AdminContactSuperAdminController;
use App\Http\Controllers\v1\AdminRulesController;
use App\Http\Controllers\v1\AdminSeatingController;
use App\Http\Controllers\v1\AdminStandardController;
use App\Http\Controllers\v1\AdminStudentController;
use App\Http\Controllers\v1\AdminTeacherController;
use App\Http\Controllers\v1\AdminLedgerController;
use App\Http\Controllers\v1\AdminPayrollController;
use App\Http\Controllers\v1\AdminFeeController;
use App\Http\Controllers\v1\AdminFeeSetupController;
use App\Http\Controllers\v1\AdminIdCardController;
use App\Http\Controllers\v1\AdminExamController;
use App\Http\Controllers\v1\AdminSyllabusController;
use App\Http\Controllers\v1\AdminChapterContentController;
use App\Http\Controllers\v1\AdminQuizController;
use App\Http\Controllers\v1\AssignmentController;
use App\Http\Controllers\v1\AssistantController;
use App\Http\Controllers\v1\AdminBookController;
use App\Http\Controllers\v1\AdminTimetableController;
use App\Http\Controllers\v1\AdminArrangementController;
use App\Http\Controllers\v1\AdminHomeworkController;
use App\Http\Controllers\v1\AdminAttendanceController;
use App\Http\Controllers\v1\AdminTransportController;
use App\Http\Controllers\v1\AdminCreditController;
use App\Http\Controllers\v1\AdminAdmitCardController;
use App\Http\Controllers\v1\AdminReportCardController;
use App\Http\Controllers\v1\AdminTcCertificateController;
use App\Http\Controllers\v1\McqController;
use App\Http\Controllers\v1\PaymentController;
use App\Http\Controllers\PhonePeController;
use App\Http\Controllers\v1\QrPaymentController;
use App\Http\Controllers\v1\ReportCardController;
use App\Http\Controllers\v1\Student\ExamCopyController as StudentExamCopyController;
use App\Http\Controllers\v1\Student\MarksController as StudentMarksController;
use App\Http\Controllers\v1\Teacher\AssignmentController as TeacherAssignmentController;
use App\Http\Controllers\v1\Teacher\ExamCopyController as TeacherExamCopyController;
use App\Http\Controllers\v1\Teacher\MarksController as TeacherMarksController;
use App\Http\Controllers\v1\Teacher\StudentController as TeacherStudentController;
use App\Http\Controllers\v1\SeatingPlanController;
use App\Http\Controllers\v1\StudentContactController;
use App\Http\Controllers\v1\SubjectController;
use App\Http\Controllers\v1\SyllabusController;
use App\Http\Controllers\v1\SwitchAccountController;
use App\Http\Controllers\v1\TeacherContactController;
use App\Http\Controllers\v1\TeacherController;
use App\Http\Controllers\v1\TeacherSalaryController;
use App\Http\Controllers\v1\StudentComplaintController;
use App\Http\Controllers\v1\TimeTableController;
use App\Http\Controllers\v1\TransportController;
use App\Http\Controllers\v1\UserController;
use Illuminate\Support\Facades\Route;

//Unauthentication Route
Route::get('/unauthenticate', [AuthController::class, 'unauthenticate'])->name('unauthenticate');

//v1 version
Route::prefix('v1')->group(function () {
    // Login: per-email rate limit defined in AppServiceProvider.
    Route::middleware('throttle:login')->group(function () {
        // Unified login — auto-detects role from the identifier (admission no / email).
        Route::post('/login', [AuthController::class, 'login']);
        // Legacy per-role endpoints (kept for backward compatibility).
        Route::post('/user/login', [UserController::class, 'studentLogin']);
        Route::post('/teacher/login', [TeacherController::class, 'teacherLogin']);
        Route::post('/admin/login', [AdminController::class, 'login']);
        Route::post('/accounts/login', [AccountsController::class, 'login']);
        // Switch Account — `add` is public (login + return snapshot)
        Route::post('/switch-account/add', [SwitchAccountController::class, 'add']);
    });

    // OTP / password reset: per-email rate limit defined in AppServiceProvider.
    Route::middleware('throttle:otp')->group(function () {
        Route::post('/resend-otp', [AuthController::class, 'resendOtp']);
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
        // A school admin's emailed code — at login, and when the account is
        // added to the account switcher.
        Route::post('/login/verify-otp', [AuthController::class, 'verifyLoginOtp']);
        Route::post('/login/resend-otp', [AuthController::class, 'resendLoginOtp']);
        Route::post('/switch-account/add/verify-otp', [SwitchAccountController::class, 'verifyAddOtp']);
    });

    Route::get('/terms-and-conditions', [AuthController::class, 'termsAndConditions']);
    Route::get('/privacy-policy', [AuthController::class, 'privacyPolicy']);
    Route::get('/terms-of-use', [AuthController::class, 'termsOfUse']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('v1')->group(function () {

        //Save Fcm Token (legacy)
        Route::post('/save-fcm-token', [SendNotificationController::class, 'saveFcmToken']);

        //Device token registration for push (app)
        Route::post('/device-token', [SendNotificationController::class, 'registerDeviceToken']);
        Route::post('/device-token/remove', [SendNotificationController::class, 'removeDeviceToken']);

        //Auth Api
        Route::post('/update-password', [AuthController::class, 'updatePassword']);
        Route::get('/school-info', [AuthController::class, 'schoolInfo']);

        // LMS Assist — the web panel's assistant, for the app
        Route::get('/assistant', [AssistantController::class, 'status']);
        Route::post('/assistant/ask', [AssistantController::class, 'ask']);

        //Rules and Regulation
        Route::get('/rules-and-regulation', [AuthController::class, 'rulesAndRegulations']);

        //About App (auth-required)
        Route::get('/about-app', [AuthController::class, 'aboutApp']);

        // User routes here
        Route::prefix('user')->group(function () {
            Route::get('/profile', [UserController::class, 'studentProfile']);

            //Admin Api
            Route::prefix('admin')->group(function () {
                Route::post('/contact', [StudentContactController::class, 'studentAdminContact']);
                Route::get('/contact-list', [StudentContactController::class, 'studentAdminContactList']);
                Route::post('/contact-reply', [StudentContactController::class, 'studentAdminContactReply']);
            });
        });

        // Teacher routes here
        Route::prefix('teacher')->group(function () {
            Route::get('/profile', [TeacherController::class, 'teacherProfile']);
            Route::post('/profile/photo', [TeacherController::class, 'updateTeacherPhoto']);
            Route::get('/subject', [SubjectController::class, 'getTeacherSubject']);
            Route::get('/dashboard', [DashboardController::class, 'teacherDashboard']); // home
            Route::get('/analytics', [AnalyticsController::class, 'teacherAnalytics']);
            // Salaries: the teacher's own salary account (Payroll's months, read only)
            Route::get('/salaries', [TeacherSalaryController::class, 'index']);

            //Admin Api
            Route::prefix('admin')->group(function () {
                Route::post('/contact', [TeacherContactController::class, 'teacherAdminContact']);
                Route::get('/contact-list', [TeacherContactController::class, 'teacherAdminContactList']);
                Route::post('/contact-reply', [TeacherContactController::class, 'teacherAdminContactReply']);
            });
        });

        //Announcement Routes All
        Route::prefix('announcement')->group(function () {
            Route::post('/', [AnnouncementController::class, 'announcementList']);
            Route::post('/read', [AnnouncementController::class, 'markRead']);
            Route::get('/{id}', [AnnouncementController::class, 'getAnnouncement']);
        });

        //Library Routes All
        Route::prefix('library')->group(function () {
            Route::post('/', [LibraryController::class, 'libraryList']);
            Route::get('/{id}', [LibraryController::class, 'getLibraryItem']);
        });

        //Subject Routes All
        Route::prefix('subject')->group(function () {
            Route::get('/', [SubjectController::class, 'getAllSubject']);
        });

        //Content Routes All
        Route::prefix('content')->group(function () {
            Route::post('/upload', [ContentController::class, 'saveChapterTopic']);
            Route::post('/get', [ContentController::class, 'getChapterTopics']);
            Route::post('/chapter', [ContentController::class, 'createChapter']);          // create single chapter
            Route::post('/topic', [ContentController::class, 'createTopic']);              // create single topic
            Route::post('/chapter/{chapter_id}', [ContentController::class, 'updateChapterName']);
            Route::post('/chapter/{chapter_id}/complete', [ContentController::class, 'completeChapter'])->whereNumber('chapter_id');
            Route::delete('/chapter-delete/{chapter_id}', [ContentController::class, 'deleteChapter']);
            Route::post('/topic/{topic_id}', [ContentController::class, 'updateTopic']);
            Route::delete('/topic-delete/{topic_id}', [ContentController::class, 'deleteTopic']);
        });

        //Home Work Routes All
        Route::prefix('homework')->group(function () {
            Route::post('/upload', [HomeWorkController::class, 'uploadHomeWork']);
            Route::post('/get', [HomeWorkController::class, 'allHomeWork']);
            Route::post('/update/{homework_id}', [HomeWorkController::class, 'updateHomeWork']);
            Route::delete('/delete/{homework_id}', [HomeWorkController::class, 'destroyHomeWork']);
            Route::get('/get/{homework_id}', [HomeWorkController::class, 'showSingleHomeWork']);
            Route::post('/student', [HomeWorkController::class, 'studentHomeWork']);
            // Student marks a homework done / not done (body: completed=true|false).
            Route::post('/complete/{homework_id}', [HomeWorkController::class, 'markComplete']);
        });

        // Assignments — student side of the admin "Assignments" screen.
        Route::prefix('assignment')->group(function () {
            Route::post('/student',     [AssignmentController::class, 'studentAssignments']);
            Route::get('/{id}',         [AssignmentController::class, 'show'])->whereNumber('id');
            Route::post('/submit/{id}', [AssignmentController::class, 'submit'])->whereNumber('id');
        });

        //Quiz Routes All
        Route::prefix('quiz')->group(function () {
            Route::post('/upload', [McqController::class, 'uploadQuiz']);
            Route::post('/get', [McqController::class, 'viewAllQuizzes']);
            Route::post('/update/{id}', [McqController::class, 'updateQuiz']);   // teacher
            Route::delete('/delete/{id}', [McqController::class, 'deleteQuiz']); // teacher
            Route::post('/submit-answer', [McqController::class, 'submitAnswer']);
            Route::post('/get/user-answer', [McqController::class, 'getUserAnswers']);
        });

        // Attendance All Routes
        Route::prefix('attendance')->group(function () {
            Route::post('/', [AttendanceController::class, 'bulkSubmitAttendance']);
            Route::post('/mark-holiday', [AttendanceController::class, 'markHoliday']); // teacher marks a class holiday
            Route::post('/get-student-for-attendance', [AttendanceController::class, 'getStudentsForAttendance']);
            Route::post('/summary', [AttendanceController::class, 'getAttendanceSummary']);
            Route::post('/teacher', [AttendanceController::class, 'teacherAttendance']);
            Route::get('/today-teacher', [AttendanceController::class, 'todaysAttendance']);
            Route::get('/my', [AttendanceController::class, 'myAttendance']); // self view — student & teacher
        });

        // Syllabus Routes All
        Route::prefix('syllabus')->group(function () {
            Route::post('/', [SyllabusController::class, 'getSyllabuses']);
            Route::post('/upload', [SyllabusController::class, 'saveSyllabus']);
            Route::post('/update/{id}', [SyllabusController::class, 'updateSyllabus']);
            Route::delete('/delete/{id}', [SyllabusController::class, 'deleteSyllabus']);
            Route::post('/download/{id}', [SyllabusController::class, 'downloadSyllabus']);
        });

        //Filter Apis
        Route::prefix('filter')->group(function () {
            Route::get('/all', [AuthController::class, 'getCompleteCurriculumSimple']);
        });

        // ─── Teacher: Marks + Exam-Copy management ───────────────────────────
        // All endpoints scoped automatically to the (class, section, subject)
        // triples the teacher teaches via the timetable.
        Route::prefix('teacher')->group(function () {

            // Dropdown source — class+section+subject combos the teacher teaches
            Route::get('/classes-subjects', [TeacherMarksController::class, 'classesSubjects']);

            // Marks (text data)
            Route::prefix('marks')->group(function () {
                Route::get('/students',   [TeacherMarksController::class, 'students']); // ?standard_id=&section_id=
                Route::get('/classes',    [TeacherMarksController::class, 'examClasses']); // ?exam_id= — classes with progress
                Route::get('/sheet',      [TeacherMarksController::class, 'sheet']);       // ?exam_id=&standard_id=&section_id=&subject_id=
                Route::post('/sheet',     [TeacherMarksController::class, 'saveSheet']);   // whole class at once; blanks → absent
                Route::get('/',           [TeacherMarksController::class, 'index']);
                Route::post('/',          [TeacherMarksController::class, 'store']);
                Route::get('/{id}',       [TeacherMarksController::class, 'show'])->whereNumber('id');
                Route::put('/{id}',       [TeacherMarksController::class, 'update'])->whereNumber('id');
                Route::delete('/{id}',    [TeacherMarksController::class, 'destroy'])->whereNumber('id');
            });

            // Exam-copy PDFs
            Route::prefix('exam-copies')->group(function () {
                // Upload Copies: exam → class → students, as the admin panel does it
                Route::get('/classes',         [TeacherExamCopyController::class, 'examClasses']); // ?exam_id=
                Route::get('/sheet',           [TeacherExamCopyController::class, 'sheet']);       // ?exam_id=&standard_id=&section_id=&subject_id=
                Route::post('/sheet/upload',   [TeacherExamCopyController::class, 'uploadCopy']);  // multipart, one student's PDF
                Route::post('/sheet/remove',   [TeacherExamCopyController::class, 'removeCopy']);
                Route::get('/',           [TeacherExamCopyController::class, 'index']);
                Route::post('/',          [TeacherExamCopyController::class, 'store']);    // multipart
                Route::get('/{id}',       [TeacherExamCopyController::class, 'show'])->whereNumber('id');
                Route::post('/{id}',      [TeacherExamCopyController::class, 'update'])->whereNumber('id'); // multipart, accepts _method=PUT
                Route::put('/{id}',       [TeacherExamCopyController::class, 'update'])->whereNumber('id');
                Route::delete('/{id}',    [TeacherExamCopyController::class, 'destroy'])->whereNumber('id');
            });

            // Students — the admin panel's Students module, for the class a
            // teacher is class teacher of.
            Route::prefix('students')->group(function () {
                Route::get('/classes',  [TeacherStudentController::class, 'classes']);
                Route::get('/lookups',  [TeacherStudentController::class, 'lookups']);
                Route::get('/',         [TeacherStudentController::class, 'index']);
                Route::get('/{id}',     [TeacherStudentController::class, 'show'])->whereNumber('id');
                Route::post('/',        [TeacherStudentController::class, 'store']);
                Route::post('/{id}',    [TeacherStudentController::class, 'update'])->whereNumber('id');
                // The photo alone: a new one, the saved one cropped, or taken off.
                Route::post('/{id}/photo', [TeacherStudentController::class, 'photo'])->whereNumber('id');
                // The circle the lists show of the photo (Profile), the photo left as it is.
                Route::post('/{id}/photo-circle', [TeacherStudentController::class, 'photoCircle'])->whereNumber('id');
                Route::delete('/{id}',  [TeacherStudentController::class, 'destroy'])->whereNumber('id');
            });

            // Assignments — the admin panel's, for the teacher's classes and subjects
            Route::prefix('assignments')->group(function () {
                Route::get('/',      [TeacherAssignmentController::class, 'index']);
                Route::post('/',     [TeacherAssignmentController::class, 'store']);
                Route::get('/{id}',  [TeacherAssignmentController::class, 'show'])->whereNumber('id');
                Route::post('/{id}', [TeacherAssignmentController::class, 'update'])->whereNumber('id');
                Route::get('/{id}/submissions/{submissionId}', [TeacherAssignmentController::class, 'submission'])
                    ->whereNumber('id')->whereNumber('submissionId');
            });
        });

        // ─── Student: View own marks + own exam-copy PDFs ────────────────────
        // Read-only, always scoped to the authenticated student.
        Route::prefix('student')->group(function () {

            // Aggregated home-screen data
            Route::get('/dashboard', [DashboardController::class, 'studentDashboard']);
            Route::get('/analytics', [AnalyticsController::class, 'studentAnalytics']);
            // Complaints: what the school has recorded about the student (read only)
            Route::get('/complaints', [StudentComplaintController::class, 'index']);

            Route::prefix('marks')->group(function () {
                Route::get('/',                    [StudentMarksController::class, 'index']);
                Route::get('/overall-performance', [StudentMarksController::class, 'overallPerformance']);
                Route::get('/exams/{examId}',      [StudentMarksController::class, 'exam'])->whereNumber('examId');
            });

            Route::prefix('exam-copies')->group(function () {
                Route::get('/exams/{examId}', [StudentExamCopyController::class, 'exam'])->whereNumber('examId');
                Route::get('/',     [StudentExamCopyController::class, 'index']);
                Route::get('/{id}', [StudentExamCopyController::class, 'show'])->whereNumber('id');
            });
        });

        //TimeTable Routes All
        Route::prefix('time-table')->group(function () {
            Route::post('/', [TimeTableController::class, 'getTimeTable']);
            Route::get('/student', [TimeTableController::class, 'studentTimeTable']); // student weekly view
        });

        // Calenders Api
        Route::prefix('calendar')->group(function () {
            Route::post('/events', [CalendarController::class, 'getEvents']);
            Route::get('/events/today', [CalendarController::class, 'getTodayEvents']);
            Route::get('/events/{id}', [CalendarController::class, 'getEvent']);
        });

        // Id Card Api
        Route::prefix('id-card')->group(function () {
            Route::get('/student',    [IdCardController::class, 'getStudentIdCard']);
            Route::get('/teacher',    [IdCardController::class, 'getTeacherIdCard']);
            Route::get('/admit-card', [IdCardController::class, 'getStudentAdmitCard']);
        });

        // Books Api
        Route::prefix('books')->group(function () {
            Route::get('/',    [BookController::class, 'index']);
            Route::get('/{id}', [BookController::class, 'show']);
        });

        // Instructors Api
        Route::prefix('instructors')->group(function () {
            Route::get('/',    [InstructorController::class, 'index']);
            Route::get('/{id}', [InstructorController::class, 'show']);
        });

        // Chat — students with their teachers (app polling + push)
        Route::prefix('chat')->group(function () {
            Route::get('/contacts', [ChatController::class, 'contacts']);
            Route::get('/with/{userId}', [ChatController::class, 'messages'])->whereNumber('userId');
            Route::post('/with/{userId}', [ChatController::class, 'send'])->whereNumber('userId');
            Route::post('/messages/delete', [ChatController::class, 'deleteMessages']);
            Route::post('/messages/pin', [ChatController::class, 'pinMessages']);
            Route::post('/messages/forward', [ChatController::class, 'forwardMessages']);
            Route::post('/delivered', [ChatController::class, 'delivered']);
            Route::post('/block', [ChatController::class, 'block']);
            Route::post('/unblock', [ChatController::class, 'unblock']);
            Route::post('/attachments/received', [ChatController::class, 'attachmentsReceived']);
            Route::post('/conversations/delete', [ChatController::class, 'deleteConversations']);
        });

        // Platform fee (student only): a school whose students pay the Per
        // Student fee themselves shows its payment screen until it is paid
        // (App\Support\FeeAccess, App\Http\Middleware\PlatformFeeGate).
        Route::prefix('platform-fee')->group(function () {
            Route::get('/', [\App\Http\Controllers\v1\PlatformFeeController::class, 'show']);
            Route::post('/pay', [\App\Http\Controllers\v1\PlatformFeeController::class, 'pay'])->middleware('throttle:payments');
            Route::get('/pay/{merchantOrderId}', [\App\Http\Controllers\v1\PlatformFeeController::class, 'status']);
        });

        // Fees Api  (student only)
        Route::prefix('fees')->group(function () {
            Route::get('/summary',   [FeeController::class, 'summary']);
            Route::get('/structure', [FeeController::class, 'structure']);
            Route::get('/payments',  [FeeController::class, 'payments']);

            // Dynamic fee data (student dashboard, academic, transport, penalties)
            Route::get('/dashboard',  [FeeController::class, 'dashboard']);
            Route::get('/academic',   [FeeController::class, 'academic']);
            Route::get('/transport',  [FeeController::class, 'transport']);
            Route::get('/penalties',  [FeeController::class, 'penalties']);

            // One academic receipt as the school issues it (transport ones are
            // at /transport/receipt/{id}/pdf).
            Route::get('/receipt/{id}/pdf', [FeeController::class, 'receiptPdf'])->whereNumber('id');

            // Online fee payment (PhonePe) — initiation is rate-limited.
            Route::post('/pay', [PaymentController::class, 'initiate'])->middleware('throttle:payments');
            Route::get('/pay/{merchantOrderId}/status', [PaymentController::class, 'status']);

            // Fee Autopay (PhonePe UPI AutoPay): the mandate, set up and stopped
            // here; the installments are then paid on their own (App\Services\FeeAutopay).
            Route::get('/autopay', [\App\Http\Controllers\v1\AutopayController::class, 'show']);
            Route::post('/autopay/setup', [\App\Http\Controllers\v1\AutopayController::class, 'setup'])->middleware('throttle:payments');
            Route::post('/autopay/cancel', [\App\Http\Controllers\v1\AutopayController::class, 'cancel']);

            // Paying on the school's own UPI QR, then reporting it (UTR /
            // screenshot) for the school to check.
            Route::get('/qr', [QrPaymentController::class, 'show']);
            Route::post('/qr/submit', [QrPaymentController::class, 'submit'])->middleware('throttle:payments');
        });

        // School Admin Api (role: admin / sub-admin) — Phase 0
        Route::prefix('admin')->group(function () {
            Route::get('/me',        [AdminController::class, 'me']);
            // The admin app's home and Analytics, as the student and teacher ones
            Route::get('/dashboard',        [AdminAnalyticsController::class, 'dashboard']);
            Route::get('/analytics/school', [AdminAnalyticsController::class, 'analytics']);
            // The first admin app's analytics, for builds that still read it
            Route::get('/analytics', [AdminController::class, 'analytics']);
            // The web panel's Dashboard and Analytics, figure for figure and in
            // the panel's order (the same Livewire components, mounted for the app)
            Route::get('/panel/home',      [AdminPanelController::class, 'home']);
            Route::get('/panel/analytics', [AdminPanelController::class, 'analytics']);
            Route::post('/panel/arrangement/{id}', [AdminPanelController::class, 'assignArrangement'])->whereNumber('id');

            // More → Admissions / Users / Rate LMS
            Route::get('/admissions', [AdminController::class, 'admissions']);
            Route::get('/users',      [AdminController::class, 'users']);
            Route::get('/rating',     [AdminController::class, 'getRating']);
            Route::post('/rating',    [AdminController::class, 'submitRating']);

            // Performance & Exam Copies (read)
            Route::get('/performance', [AdminController::class, 'performance']);
            Route::get('/exam-copies', [AdminController::class, 'examCopies']);

            // Profile / School Info (mirrors web Components\Profile)
            Route::get('/profile',                   [AdminProfileController::class, 'show']);
            Route::post('/profile/logo',             [AdminProfileController::class, 'updateLogo']);
            Route::put('/profile/school-info',       [AdminProfileController::class, 'updateSchoolInfo']);
            Route::post('/profile/members',          [AdminProfileController::class, 'addMember']);
            Route::post('/profile/members/{id}',     [AdminProfileController::class, 'updateMember'])->whereNumber('id');
            Route::delete('/profile/members/{id}',   [AdminProfileController::class, 'deleteMember'])->whereNumber('id');
            Route::post('/profile/documents',        [AdminProfileController::class, 'addDocument']);
            Route::delete('/profile/documents/{id}', [AdminProfileController::class, 'deleteDocument'])->whereNumber('id');
            Route::post('/profile/password',         [AdminProfileController::class, 'updatePassword']);

            // Announcements (manage)
            Route::get('/announcements',         [AdminContentController::class, 'announcements']);
            Route::post('/announcements',        [AdminContentController::class, 'storeAnnouncement']);
            Route::post('/announcements/{id}',   [AdminContentController::class, 'updateAnnouncement'])->whereNumber('id');
            Route::delete('/announcements/{id}', [AdminContentController::class, 'deleteAnnouncement'])->whereNumber('id');

            // Calendar events (manage — listing/show reuse /calendar/* which is org-scoped)
            Route::post('/calendar/events',        [AdminContentController::class, 'storeEvent']);
            Route::put('/calendar/events/{id}',    [AdminContentController::class, 'updateEvent'])->whereNumber('id');
            // The same update as multipart, for an attachment
            Route::post('/calendar/events/{id}',   [AdminContentController::class, 'updateEvent'])->whereNumber('id');
            // The admin calendar: a month with the panel's counts, and the yearly view
            Route::get('/calendar/month',          [AdminContentController::class, 'calendarMonth']);
            Route::get('/calendar/year',           [AdminContentController::class, 'calendarYear']);
            Route::delete('/calendar/events/{id}', [AdminContentController::class, 'deleteEvent'])->whereNumber('id');

            // Enquiries (teacher / student)
            Route::get('/enquiries',                    [AdminContentController::class, 'enquiries']);
            Route::post('/enquiries/{tab}/{id}/reply',  [AdminContentController::class, 'replyEnquiry'])->whereNumber('id');
            Route::delete('/enquiries/{tab}/{id}',      [AdminContentController::class, 'deleteEnquiry'])->whereNumber('id');

            // More → Contact Admin: the school's messages to the Super Admin
            Route::get('/contact-super-admin',         [AdminContactSuperAdminController::class, 'index']);
            Route::post('/contact-super-admin',        [AdminContactSuperAdminController::class, 'store']);
            Route::post('/contact-super-admin/{id}',   [AdminContactSuperAdminController::class, 'update'])->whereNumber('id');
            Route::delete('/contact-super-admin/{id}', [AdminContactSuperAdminController::class, 'destroy'])->whereNumber('id');

            // More → Rules & Regulation: the panel's editor (students and
            // teachers read it at /rules-and-regulation, unchanged)
            Route::get('/rules-and-regulation',               [AdminRulesController::class, 'show']);
            Route::post('/rules-and-regulation',              [AdminRulesController::class, 'save']);
            Route::post('/rules-and-regulation/files/remove', [AdminRulesController::class, 'removeFile']);

            // Seating Plan — the panel's three tabs: Seating Plans, Rooms, Datesheet
            Route::prefix('seating')->group(function () {
                Route::get('/overview',                     [AdminSeatingController::class, 'overview']);
                Route::get('/lookups',                      [AdminSeatingController::class, 'lookups']);
                Route::get('/finder',                       [AdminSeatingController::class, 'finder']);
                Route::get('/plans/{id}',                   [AdminSeatingController::class, 'plan'])->whereNumber('id');
                Route::post('/plans/{id}/publish',          [AdminSeatingController::class, 'publish'])->whereNumber('id');
                Route::delete('/plans/{id}',                [AdminSeatingController::class, 'destroyPlan'])->whereNumber('id');
                Route::get('/plans/{id}/list-pdf',          [AdminSeatingController::class, 'listPdf'])->whereNumber('id');
                Route::get('/plans/{id}/rooms/{roomId}/pdf', [AdminSeatingController::class, 'roomPdf'])->whereNumber(['id', 'roomId']);
                Route::get('/generate/options',             [AdminSeatingController::class, 'generateOptions']);
                Route::post('/generate',                    [AdminSeatingController::class, 'generate']);
                Route::get('/rooms',                        [AdminSeatingController::class, 'rooms']);
                Route::post('/rooms',                       [AdminSeatingController::class, 'storeRoom']);
                Route::post('/rooms/{id}',                  [AdminSeatingController::class, 'updateRoom'])->whereNumber('id');
                Route::delete('/rooms/{id}',                [AdminSeatingController::class, 'destroyRoom'])->whereNumber('id');
                Route::get('/datesheet',                    [AdminSeatingController::class, 'datesheet']);
                Route::get('/datesheet/form',               [AdminSeatingController::class, 'datesheetForm']);
                Route::post('/datesheet',                   [AdminSeatingController::class, 'saveDatesheet']);
                Route::delete('/datesheet/{id}',            [AdminSeatingController::class, 'destroyDatesheet'])->whereNumber('id');
                Route::get('/datesheet/{id}/pdf',           [AdminSeatingController::class, 'datesheetPdf'])->whereNumber('id');
            });

            // Messages — the web panel's chat between admins, sub-admins and accounts
            Route::prefix('chat')->group(function () {
                Route::get('/contacts',              [AdminChatController::class, 'contacts']);
                Route::get('/with/{userId}',         [AdminChatController::class, 'messages'])->whereNumber('userId');
                Route::post('/with/{userId}',        [AdminChatController::class, 'send'])->whereNumber('userId');
                Route::post('/messages/delete',      [AdminChatController::class, 'deleteMessages']);
                Route::post('/messages/pin',         [AdminChatController::class, 'pinMessages']);
                Route::post('/messages/forward',     [AdminChatController::class, 'forwardMessages']);
                Route::post('/conversations/delete', [AdminChatController::class, 'deleteConversations']);
                Route::post('/conversations/pin',    [AdminChatController::class, 'pinConversations']);

                // Calls, as the web panels' (2026-12-22): v1\AdminCallController
                Route::post('/with/{userId}/conversation', [AdminChatController::class, 'conversation'])->whereNumber('userId');
                Route::controller(\App\Http\Controllers\v1\AdminCallController::class)->prefix('calls')->group(function () {
                    Route::get('/poll', 'poll');
                    Route::post('/', 'start')->middleware('throttle:20,1,app-call-start');
                    Route::post('/{call}/accept', 'accept')->whereNumber('call');
                    Route::post('/{call}/decline', 'decline')->whereNumber('call');
                    Route::post('/{call}/end', 'end')->whereNumber('call');
                    Route::post('/{call}/signal', 'signal')->whereNumber('call')->middleware('throttle:600,1,app-call-signal');
                });
            });

            // ─── Phase 1: Academic management (web parity) ───────────────────

            // Standards — Classes / Sections / Subjects
            Route::get('/academic-lookups', [AdminStandardController::class, 'lookups']);
            Route::get('/standards',         [AdminStandardController::class, 'standards']);
            Route::post('/standards',        [AdminStandardController::class, 'storeStandard']);
            Route::put('/standards/{id}',    [AdminStandardController::class, 'updateStandard'])->whereNumber('id');
            Route::delete('/standards/{id}', [AdminStandardController::class, 'deleteStandard'])->whereNumber('id');
            Route::get('/sections',          [AdminStandardController::class, 'sections']);
            Route::post('/sections',         [AdminStandardController::class, 'storeSection']);
            Route::put('/sections/{id}',     [AdminStandardController::class, 'updateSection'])->whereNumber('id');
            Route::delete('/sections/{id}',  [AdminStandardController::class, 'deleteSection'])->whereNumber('id');
            Route::get('/subjects',          [AdminStandardController::class, 'subjects']);
            Route::post('/subjects',         [AdminStandardController::class, 'storeSubject']);
            Route::post('/subjects/{id}',    [AdminStandardController::class, 'updateSubject'])->whereNumber('id');
            Route::delete('/subjects/{id}',  [AdminStandardController::class, 'deleteSubject'])->whereNumber('id');

            // Students
            Route::get('/students/lookups',  [AdminStudentController::class, 'lookups']);
            Route::get('/students/export',   [AdminStudentController::class, 'export']);
            Route::get('/students',          [AdminStudentController::class, 'index']);
            Route::get('/students/{id}',     [AdminStudentController::class, 'show'])->whereNumber('id');
            Route::post('/students',         [AdminStudentController::class, 'store']);
            Route::post('/students/{id}',    [AdminStudentController::class, 'update'])->whereNumber('id');
            Route::post('/students/{id}/photo', [AdminStudentController::class, 'photo'])->whereNumber('id');
            Route::delete('/students/{id}',  [AdminStudentController::class, 'destroy'])->whereNumber('id');

            // Teachers
            Route::get('/teachers',          [AdminTeacherController::class, 'index']);
            Route::get('/teachers/username-check', [AdminTeacherController::class, 'usernameCheck']);
            Route::get('/teachers/lookups',  [AdminTeacherController::class, 'lookups']);
            Route::get('/teachers/export',   [AdminTeacherController::class, 'export']);

            // Ledger — the panel's statement, manual credits and expenses, PDF
            Route::get('/ledger',              [AdminLedgerController::class, 'index']);
            Route::get('/ledger/statement',    [AdminLedgerController::class, 'statement']);
            Route::get('/ledger/entry/{id}',   [AdminLedgerController::class, 'show'])->whereNumber('id');
            Route::post('/ledger',             [AdminLedgerController::class, 'store']);
            Route::post('/ledger/{id}',        [AdminLedgerController::class, 'update'])->whereNumber('id');

            // Payroll — the panel's employees, staff attendance, salary and payments
            Route::get('/payroll/employees',                 [AdminPayrollController::class, 'employees']);
            Route::get('/payroll/employees/{id}',            [AdminPayrollController::class, 'employee'])->whereNumber('id');
            Route::post('/payroll/employees',                [AdminPayrollController::class, 'saveEmployee']);
            Route::post('/payroll/employees/{id}',           [AdminPayrollController::class, 'saveEmployee'])->whereNumber('id');
            Route::delete('/payroll/employees/{id}',         [AdminPayrollController::class, 'deleteEmployee'])->whereNumber('id');
            Route::get('/payroll/attendance/date',           [AdminPayrollController::class, 'attendanceDate']);
            Route::get('/payroll/attendance/employee/{id}',  [AdminPayrollController::class, 'attendanceEmployee'])->whereNumber('id');
            Route::post('/payroll/attendance',               [AdminPayrollController::class, 'markAttendance']);
            Route::get('/payroll/salary',                    [AdminPayrollController::class, 'salary']);
            Route::get('/payroll/salary/{id}',               [AdminPayrollController::class, 'salaryFor'])->whereNumber('id');
            Route::post('/payroll/salary/{id}',              [AdminPayrollController::class, 'pay'])->whereNumber('id');
            Route::get('/payroll/payments',                  [AdminPayrollController::class, 'payments']);

            // Fees — the panel's Fee Submission, View Fee, Payments, Analytics and QR Payments
            Route::get('/fees/lookups',                      [AdminFeeController::class, 'lookups']);
            Route::get('/fees/students',                     [AdminFeeController::class, 'students']);
            Route::get('/fees/students/{id}',                [AdminFeeController::class, 'ledger'])->whereNumber('id');
            Route::post('/fees/students/{id}/payments',      [AdminFeeController::class, 'collect'])->whereNumber('id');
            Route::get('/fees/receipt/{id}/pdf',             [AdminFeeController::class, 'receipt'])->whereNumber('id');
            Route::get('/fees/payments',                     [AdminFeeController::class, 'payments']);
            Route::get('/fees/analytics',                    [AdminFeeController::class, 'analytics']);
            Route::get('/fees/qr',                           [AdminFeeController::class, 'qrRequests']);
            Route::get('/fees/qr/{id}',                      [AdminFeeController::class, 'qrRequest'])->whereNumber('id');
            Route::post('/fees/qr/{id}/approve',             [AdminFeeController::class, 'qrApprove'])->whereNumber('id');
            Route::post('/fees/qr/{id}/reject',              [AdminFeeController::class, 'qrReject'])->whereNumber('id');

            // Fees — the rest of the panel's sections: Fee Structure (Add Dues, a
            // route's fee), Penalties, Fee Cycle (Calculator), Concession,
            // Payment QR and Accounts user
            Route::get('/fees/structure',                    [AdminFeeSetupController::class, 'structure']);
            Route::post('/fees/structure',                   [AdminFeeSetupController::class, 'addStructure']);
            Route::post('/fees/structure/group',             [AdminFeeSetupController::class, 'editStructure']);
            Route::delete('/fees/structure/group',           [AdminFeeSetupController::class, 'deleteStructure']);
            Route::get('/fees/structure/pdf',                [AdminFeeSetupController::class, 'structurePdf']);
            Route::get('/fees/structure/transport-pdf',      [AdminFeeSetupController::class, 'transportPdf']);
            Route::post('/fees/routes/{id}',                 [AdminFeeSetupController::class, 'saveRoute'])->whereNumber('id');
            Route::delete('/fees/routes/{id}',               [AdminFeeSetupController::class, 'deleteRoute'])->whereNumber('id');
            Route::get('/fees/dues',                         [AdminFeeSetupController::class, 'dues']);
            Route::post('/fees/dues',                        [AdminFeeSetupController::class, 'saveDues']);
            Route::get('/fees/penalties/class',              [AdminFeeSetupController::class, 'penaltyClass']);
            Route::post('/fees/penalties/{id}/waiver',       [AdminFeeSetupController::class, 'waivePenalty'])->whereNumber('id');
            Route::get('/fees/cycles',                       [AdminFeeSetupController::class, 'cycles']);
            Route::post('/fees/cycles',                      [AdminFeeSetupController::class, 'addCycles']);
            Route::get('/fees/cycles/bulk',                  [AdminFeeSetupController::class, 'cycleBulk']);
            Route::post('/fees/cycles/bulk',                 [AdminFeeSetupController::class, 'saveCycleBulk']);
            Route::get('/fees/cycles/csv',                   [AdminFeeSetupController::class, 'cycleCsv']);
            Route::get('/fees/cycles/calculator',            [AdminFeeSetupController::class, 'calculator']);
            Route::get('/fees/cycles/{id}',                  [AdminFeeSetupController::class, 'cycle'])->whereNumber('id');
            Route::get('/fees/cycles/{id}/preview',          [AdminFeeSetupController::class, 'cyclePreview'])->whereNumber('id');
            Route::post('/fees/cycles/{id}',                 [AdminFeeSetupController::class, 'saveCycle'])->whereNumber('id');
            Route::delete('/fees/cycles/{id}',               [AdminFeeSetupController::class, 'deleteCycle'])->whereNumber('id');
            Route::get('/fees/concessions',                  [AdminFeeSetupController::class, 'concessions']);
            Route::post('/fees/concessions',                 [AdminFeeSetupController::class, 'saveConcession']);
            Route::post('/fees/concessions/{id}',            [AdminFeeSetupController::class, 'saveConcession'])->whereNumber('id');
            Route::get('/fees/payment-qr',                   [AdminFeeSetupController::class, 'paymentQr']);
            Route::post('/fees/payment-qr',                  [AdminFeeSetupController::class, 'savePaymentQr']);
            Route::delete('/fees/payment-qr',                [AdminFeeSetupController::class, 'deletePaymentQr']);
            Route::get('/fees/account-users',                [AdminFeeSetupController::class, 'accountUsers']);
            Route::post('/fees/account-users',               [AdminFeeSetupController::class, 'saveAccountUser']);
            Route::get('/fees/account-users/{id}',           [AdminFeeSetupController::class, 'accountUserShow'])->whereNumber('id');
            Route::post('/fees/account-users/{id}',          [AdminFeeSetupController::class, 'saveAccountUser'])->whereNumber('id');
            Route::post('/fees/account-users/{id}/toggle',   [AdminFeeSetupController::class, 'toggleAccountUser'])->whereNumber('id');
            Route::post('/fees/account-users/{id}/remove-image', [AdminFeeSetupController::class, 'removeAccountUserImage'])->whereNumber('id');
            Route::delete('/fees/account-users/{id}',        [AdminFeeSetupController::class, 'deleteAccountUser'])->whereNumber('id');

            // Payroll — the panel's newer screens: Mark Attendance for everyone,
            // a date's statuses, Mark Salary (one person's months), Add → Driver
            Route::get('/payroll/attendance/day',            [AdminPayrollController::class, 'attendanceDay']);
            Route::get('/payroll/attendance/sheet',          [AdminPayrollController::class, 'attendanceSheet']);
            Route::post('/payroll/attendance/sheet',         [AdminPayrollController::class, 'saveAttendanceSheet']);
            Route::get('/payroll/account/{id}',              [AdminPayrollController::class, 'account'])->whereNumber('id');
            Route::post('/payroll/account/{id}/payments',    [AdminPayrollController::class, 'addAccountPayment'])->whereNumber('id');
            Route::get('/payroll/lookups',                   [AdminPayrollController::class, 'lookups']);
            Route::post('/payroll/drivers',                  [AdminPayrollController::class, 'addDriver']);

            Route::get('/teachers/{id}',     [AdminTeacherController::class, 'show'])->whereNumber('id');
            Route::post('/teachers',         [AdminTeacherController::class, 'store']);
            Route::post('/teachers/{id}',    [AdminTeacherController::class, 'update'])->whereNumber('id');
            Route::post('/teachers/{id}/photo', [AdminTeacherController::class, 'photo'])->whereNumber('id');
            Route::delete('/teachers/{id}',  [AdminTeacherController::class, 'destroy'])->whereNumber('id');

            // ID Cards (student / teacher / employee)
            Route::get('/id-cards',                 [AdminIdCardController::class, 'index']);
            Route::post('/id-cards/generate',       [AdminIdCardController::class, 'generate']);
            Route::get('/id-cards/{type}/{id}',     [AdminIdCardController::class, 'show'])->whereNumber('id');
            Route::put('/id-cards/{type}/{id}',     [AdminIdCardController::class, 'update'])->whereNumber('id');
            Route::delete('/id-cards/{type}/{id}',  [AdminIdCardController::class, 'destroy'])->whereNumber('id');

            // Exams + Syllabus
            Route::get('/exams/syllabus/options', [AdminExamController::class, 'syllabusOptions']);
            Route::get('/exams/syllabus',         [AdminExamController::class, 'syllabus']);
            Route::post('/exams/syllabus',        [AdminExamController::class, 'storeSyllabus']);
            Route::delete('/exams/syllabus',      [AdminExamController::class, 'deleteSyllabus']);
            // Exam Papers — a question paper PDF per exam, class, section and subject
            Route::get('/exams/papers/options',     [AdminExamController::class, 'paperOptions']);
            Route::get('/exams/papers',             [AdminExamController::class, 'papers']);
            Route::post('/exams/papers',            [AdminExamController::class, 'storePaper']);
            Route::post('/exams/papers/{id}',       [AdminExamController::class, 'updatePaper'])->whereNumber('id');
            Route::delete('/exams/papers/{id}',     [AdminExamController::class, 'destroyPaper'])->whereNumber('id');
            Route::get('/exams/papers/{id}/file',   [AdminExamController::class, 'paperFile'])->whereNumber('id');
            Route::get('/exams/{id}',             [AdminExamController::class, 'show'])->whereNumber('id');
            Route::get('/exams',                  [AdminExamController::class, 'index']);
            Route::post('/exams',                 [AdminExamController::class, 'store']);
            Route::put('/exams/{id}',             [AdminExamController::class, 'update'])->whereNumber('id');
            Route::post('/exams/{id}/toggle-publish', [AdminExamController::class, 'togglePublish'])->whereNumber('id');
            Route::delete('/exams/{id}',          [AdminExamController::class, 'destroy'])->whereNumber('id');

            // ─── Phase 1b: Curriculum modules (web parity) ───────────────────

            // Shared curriculum lookups (used by Syllabus / Content / Quiz)
            Route::get('/curriculum/subjects', [AdminSyllabusController::class, 'subjects']);
            Route::get('/curriculum/chapters', [AdminSyllabusController::class, 'chapters']);

            // Syllabus — chapters & topics
            Route::get('/syllabus/stats',          [AdminSyllabusController::class, 'stats']);
            Route::get('/syllabus',                [AdminSyllabusController::class, 'index']);
            Route::get('/syllabus/outline',        [AdminSyllabusController::class, 'outline']);
            Route::post('/syllabus/chapters/set',  [AdminSyllabusController::class, 'saveChapterSet']);
            Route::post('/syllabus/topics/set',    [AdminSyllabusController::class, 'saveTopicSet']);
            Route::post('/syllabus/chapters',      [AdminSyllabusController::class, 'storeChapters']);
            Route::put('/syllabus/chapters/{id}',  [AdminSyllabusController::class, 'updateChapter'])->whereNumber('id');
            Route::delete('/syllabus/chapters/{id}', [AdminSyllabusController::class, 'deleteChapter'])->whereNumber('id');
            Route::post('/syllabus/topics',        [AdminSyllabusController::class, 'storeTopics']);
            Route::put('/syllabus/topics/{id}',    [AdminSyllabusController::class, 'updateTopic'])->whereNumber('id');
            Route::delete('/syllabus/topics/{id}', [AdminSyllabusController::class, 'deleteTopic'])->whereNumber('id');

            // Content — chapter/topic learning content
            Route::get('/content/stats',          [AdminChapterContentController::class, 'stats']);
            Route::get('/content',                [AdminChapterContentController::class, 'index']);
            Route::post('/content',               [AdminChapterContentController::class, 'save']);
            Route::delete('/content/{type}/{id}', [AdminChapterContentController::class, 'clear'])->whereNumber('id');

            // Quiz — MCQs on chapters/topics
            Route::get('/quiz/stats',        [AdminQuizController::class, 'stats']);
            Route::get('/quiz',              [AdminQuizController::class, 'index']);
            Route::put('/quiz/mcqs',         [AdminQuizController::class, 'update']);
            Route::delete('/quiz/mcqs',      [AdminQuizController::class, 'destroy']);
            Route::get('/quiz/{type}/{id}',  [AdminQuizController::class, 'mcqs'])->whereNumber('id');
            Route::post('/quiz/{type}/{id}', [AdminQuizController::class, 'store'])->whereNumber('id');

            // Books (library)
            Route::get('/books/options', [AdminBookController::class, 'options']);
            Route::get('/books/overview', [AdminBookController::class, 'overview']);
            Route::get('/books/subjects', [AdminBookController::class, 'subjects']);
            Route::get('/books',         [AdminBookController::class, 'index']);
            Route::post('/books',        [AdminBookController::class, 'store']);
            Route::post('/books/{id}',   [AdminBookController::class, 'update'])->whereNumber('id');
            Route::delete('/books/{id}', [AdminBookController::class, 'destroy'])->whereNumber('id');

            // ─── Phase 1c: Timetable + Arrangement (web parity) ──────────────

            // Timetable
            Route::get('/timetable/lookups', [AdminTimetableController::class, 'lookups']);
            Route::get('/timetable/stats',   [AdminTimetableController::class, 'stats']);
            Route::get('/timetable/builder', [AdminTimetableController::class, 'builder']);
            Route::get('/timetable',         [AdminTimetableController::class, 'index']);
            Route::post('/timetable',        [AdminTimetableController::class, 'save']);
            Route::delete('/timetable',      [AdminTimetableController::class, 'destroy']);
            // The app's class → section → week, and the panel's row form
            Route::get('/timetable/overview', [AdminTimetableController::class, 'overview']);
            Route::get('/timetable/section',  [AdminTimetableController::class, 'section']);
            Route::get('/timetable/form',     [AdminTimetableController::class, 'form']);
            Route::post('/timetable/schedule',[AdminTimetableController::class, 'saveSchedule']);
            Route::get('/timetable/pdf',      [AdminTimetableController::class, 'pdf']);
            Route::get('/timetable/teacher-pdf', [AdminTimetableController::class, 'teacherPdf']);

            // Arrangement (substitutions)
            Route::get('/arrangement',         [AdminArrangementController::class, 'index']);
            Route::post('/arrangement',        [AdminArrangementController::class, 'assign']);
            Route::post('/arrangement/{id}',   [AdminArrangementController::class, 'update'])->whereNumber('id');
            Route::delete('/arrangement/{id}', [AdminArrangementController::class, 'destroy'])->whereNumber('id');

            // ─── Homework (web parity) ───────────────────────────────────────
            Route::get('/homework/lookups',  [AdminHomeworkController::class, 'lookups']);
            Route::get('/homework/subjects', [AdminHomeworkController::class, 'subjects']);
            Route::get('/homework/stats',    [AdminHomeworkController::class, 'stats']);
            Route::get('/homework/status',   [AdminHomeworkController::class, 'status']);
            Route::get('/homework/days',     [AdminHomeworkController::class, 'days']);
            Route::get('/homework',          [AdminHomeworkController::class, 'index']);
            Route::post('/homework',         [AdminHomeworkController::class, 'store']);
            Route::post('/homework/{id}',    [AdminHomeworkController::class, 'update'])->whereNumber('id');
            Route::delete('/homework/{id}',  [AdminHomeworkController::class, 'destroy'])->whereNumber('id');

            // ─── Attendance (web parity) ─────────────────────────────────────
            Route::get('/attendance/lookups',            [AdminAttendanceController::class, 'lookups']);
            Route::get('/attendance/students',           [AdminAttendanceController::class, 'students']);
            // Teacher
            Route::get('/attendance/teacher/mark',       [AdminAttendanceController::class, 'teacherMarkList']);
            Route::post('/attendance/teacher/mark',      [AdminAttendanceController::class, 'submitTeacherAttendance']);
            Route::get('/attendance/teacher/by-date',    [AdminAttendanceController::class, 'teacherByDate']);
            Route::get('/attendance/teacher/calendar',   [AdminAttendanceController::class, 'teacherCalendar']);
            Route::get('/attendance/teacher/month-grid', [AdminAttendanceController::class, 'teacherMonthGrid']);
            // Student
            Route::get('/attendance/student/mark',       [AdminAttendanceController::class, 'studentMarkList']);
            Route::post('/attendance/student/mark',      [AdminAttendanceController::class, 'submitStudentAttendance']);
            Route::get('/attendance/student/by-date',    [AdminAttendanceController::class, 'studentByDate']);
            Route::get('/attendance/student/calendar',   [AdminAttendanceController::class, 'studentCalendar']);
            // Class teachers
            Route::get('/attendance/class-teachers',       [AdminAttendanceController::class, 'classTeachers']);
            Route::post('/attendance/class-teachers',      [AdminAttendanceController::class, 'saveClassTeacher']);
            Route::delete('/attendance/class-teachers/{id}', [AdminAttendanceController::class, 'deleteClassTeacher'])->whereNumber('id');

            // ─── Transport (web parity) ──────────────────────────────────────
            Route::get('/transport/stats',          [AdminTransportController::class, 'stats']);
            Route::get('/transport/route-options',  [AdminTransportController::class, 'routeOptions']);
            // Routes
            Route::get('/transport/routes',              [AdminTransportController::class, 'routes']);
            Route::post('/transport/routes',             [AdminTransportController::class, 'saveRoute']);
            Route::post('/transport/routes/{id}',        [AdminTransportController::class, 'saveRoute'])->whereNumber('id');
            Route::post('/transport/routes/{id}/toggle', [AdminTransportController::class, 'toggleRoute'])->whereNumber('id');
            Route::delete('/transport/routes/{id}',      [AdminTransportController::class, 'deleteRoute'])->whereNumber('id');
            // Routes as the panel lists them: one per route, a row per vehicle type under it
            Route::get('/transport/route-groups',               [AdminTransportController::class, 'routeGroups']);
            Route::post('/transport/route-groups',              [AdminTransportController::class, 'saveRouteGroup']);
            Route::get('/transport/route-groups/{key}',         [AdminTransportController::class, 'routeGroup'])->where('key', '[A-Za-z0-9\-]+');
            Route::post('/transport/route-groups/{key}',        [AdminTransportController::class, 'saveRouteGroup'])->where('key', '[A-Za-z0-9\-]+');
            Route::post('/transport/route-groups/{key}/toggle', [AdminTransportController::class, 'toggleRouteGroup'])->where('key', '[A-Za-z0-9\-]+');
            Route::delete('/transport/route-groups/{key}',      [AdminTransportController::class, 'deleteRouteGroup'])->where('key', '[A-Za-z0-9\-]+');
            // Drivers
            Route::get('/transport/drivers',              [AdminTransportController::class, 'drivers']);
            Route::post('/transport/drivers',             [AdminTransportController::class, 'saveDriver']);
            Route::post('/transport/drivers/{id}',        [AdminTransportController::class, 'saveDriver'])->whereNumber('id');
            Route::post('/transport/drivers/{id}/toggle', [AdminTransportController::class, 'toggleDriver'])->whereNumber('id');
            Route::delete('/transport/drivers/{id}',      [AdminTransportController::class, 'deleteDriver'])->whereNumber('id');
            Route::get('/transport/drivers/{id}',         [AdminTransportController::class, 'driver'])->whereNumber('id');
            // Transport students (per-month billing)
            Route::get('/transport/students',        [AdminTransportController::class, 'students']);
            Route::post('/transport/students/months',[AdminTransportController::class, 'saveStudentMonths']);
            Route::delete('/transport/students',     [AdminTransportController::class, 'removeStudent']);
            // Fees
            Route::get('/transport/fees/students',       [AdminTransportController::class, 'feeStudents']);
            Route::get('/transport/fees/summary',        [AdminTransportController::class, 'feeSummary']);
            Route::post('/transport/fees/payment',       [AdminTransportController::class, 'recordPayment']);
            Route::delete('/transport/fees/payment/{id}',[AdminTransportController::class, 'deletePayment'])->whereNumber('id');
            Route::get('/transport/fees/payment/{id}/pdf',[AdminTransportController::class, 'receiptPdf'])->whereNumber('id');

            // ─── Credit (web parity) ─────────────────────────────────────────
            Route::get('/credit/stats',        [AdminCreditController::class, 'stats']);
            Route::post('/credit/suggest-end', [AdminCreditController::class, 'suggestEndDate']);
            Route::get('/credit',              [AdminCreditController::class, 'index']);
            Route::get('/credit/{id}',         [AdminCreditController::class, 'show'])->whereNumber('id');
            Route::post('/credit',             [AdminCreditController::class, 'store']);
            Route::post('/credit/{id}',        [AdminCreditController::class, 'update'])->whereNumber('id');
            Route::delete('/credit/{id}',      [AdminCreditController::class, 'destroy'])->whereNumber('id');

            // ─── Admit Card (web parity) ─────────────────────────────────────
            Route::get('/admit-card/lookups',   [AdminAdmitCardController::class, 'lookups']);
            Route::get('/admit-card/analytics', [AdminAdmitCardController::class, 'analytics']);
            Route::get('/admit-card/classes',   [AdminAdmitCardController::class, 'classes']);
            Route::get('/admit-card/printable', [AdminAdmitCardController::class, 'printable']);
            Route::post('/admit-card/print',    [AdminAdmitCardController::class, 'printCards']);
            Route::get('/admit-card/sheet',     [AdminAdmitCardController::class, 'sheet']);
            Route::post('/admit-card/{id}/unprinted', [AdminAdmitCardController::class, 'markUnprinted'])->whereNumber('id');
            Route::get('/admit-card',           [AdminAdmitCardController::class, 'index']);
            Route::post('/admit-card/issue',    [AdminAdmitCardController::class, 'issueOne']);
            Route::post('/admit-card/generate', [AdminAdmitCardController::class, 'generate']);
            Route::get('/admit-card/{id}',      [AdminAdmitCardController::class, 'show'])->whereNumber('id');
            Route::get('/admit-card/{id}/pdf',  [AdminAdmitCardController::class, 'pdf'])->whereNumber('id');
            Route::delete('/admit-card/{id}',   [AdminAdmitCardController::class, 'destroy'])->whereNumber('id');

            // ─── Report Card (web parity) ────────────────────────────────────
            Route::get('/report-card/lookups',        [AdminReportCardController::class, 'lookups']);
            Route::get('/report-card/stats',          [AdminReportCardController::class, 'stats']);
            Route::get('/report-card/issue-students', [AdminReportCardController::class, 'issueStudents']);
            Route::post('/report-card/issue',         [AdminReportCardController::class, 'issue']);
            Route::get('/report-card',                [AdminReportCardController::class, 'index']);
            Route::get('/report-card/{id}',           [AdminReportCardController::class, 'show'])->whereNumber('id');
            Route::get('/report-card/{id}/pdf',       [AdminReportCardController::class, 'pdf'])->whereNumber('id');
            Route::post('/report-card/{id}/revoke',   [AdminReportCardController::class, 'revoke'])->whereNumber('id');

            // ─── TC & Certificate (web parity) ───────────────────────────────
            Route::get('/tc-certificate/lookups',  [AdminTcCertificateController::class, 'lookups']);
            Route::get('/tc-certificate/stats',    [AdminTcCertificateController::class, 'stats']);
            Route::get('/tc-certificate/students', [AdminTcCertificateController::class, 'students']);
            Route::get('/tc-certificate',          [AdminTcCertificateController::class, 'index']);
            // Certificates (achievement / participation)
            Route::post('/tc-certificate/cert',          [AdminTcCertificateController::class, 'storeCert']);
            Route::get('/tc-certificate/cert/{id}/pdf',  [AdminTcCertificateController::class, 'certPdf'])->whereNumber('id');
            Route::post('/tc-certificate/cert/{id}',     [AdminTcCertificateController::class, 'updateCert'])->whereNumber('id');
            Route::delete('/tc-certificate/cert/{id}',   [AdminTcCertificateController::class, 'destroyCert'])->whereNumber('id');
            // Transfer certificates
            Route::post('/tc-certificate/tc',            [AdminTcCertificateController::class, 'storeTc']);
            Route::get('/tc-certificate/tc/{id}/pdf',    [AdminTcCertificateController::class, 'tcPdf'])->whereNumber('id');
            Route::post('/tc-certificate/tc/{id}',       [AdminTcCertificateController::class, 'updateTc'])->whereNumber('id');
            Route::delete('/tc-certificate/tc/{id}',     [AdminTcCertificateController::class, 'destroyTc'])->whereNumber('id');
        });

        // Accounts Api (role: accounts) — Phase 0
        Route::prefix('accounts')->group(function () {
            Route::get('/me',        [AccountsController::class, 'me']);
            Route::get('/dashboard', [AccountsController::class, 'dashboard']);
        });

        // Transport Api
        Route::prefix('transport')->group(function () {
            Route::get('/my-route', [TransportController::class, 'myRoute']);
            Route::get('/routes',   [TransportController::class, 'routes']);
            Route::get('/receipt/{id}/pdf', [TransportController::class, 'receiptPdf'])->whereNumber('id');
        });

        // Exams Api
        Route::prefix('exams')->group(function () {
            Route::get('/',                    [ExamController::class, 'index']);
            Route::get('/{id}',                [ExamController::class, 'show'])->whereNumber('id');
            Route::get('/{id}/syllabus',       [ExamController::class, 'syllabus'])->whereNumber('id');
            // The exam's date sheet: the student's class, or the teacher's classes and subjects
            Route::get('/{id}/datesheet',      [ExamController::class, 'datesheet'])->whereNumber('id');
            // Student: room and seat for each paper
            Route::get('/{id}/seating',        [ExamController::class, 'seating'])->whereNumber('id');
            // Student admit card for a specific exam (issued check + streamed PDF)
            Route::get('/{id}/admit-card',     [ExamController::class, 'admitCard'])->whereNumber('id');
            Route::get('/{id}/admit-card/pdf', [ExamController::class, 'admitCardPdf'])->whereNumber('id');
        });

        // Filters Api (cascading dropdowns for app UI)
        Route::prefix('filters')->group(function () {
            Route::get('/classes',  [FilterController::class, 'classes']);
            Route::get('/sections', [FilterController::class, 'sections']);
            Route::get('/subjects', [FilterController::class, 'subjects']);
            Route::get('/exams',    [FilterController::class, 'exams']);
        });

        // Seating Plan Api  (student only)
        Route::prefix('seating-plan')->group(function () {
            Route::get('/',    [SeatingPlanController::class, 'mySeating']);
            Route::get('/all', [SeatingPlanController::class, 'all']);
        });

        // Report Card Api  (student only)
        Route::prefix('report-card')->group(function () {
            Route::get('/',         [ReportCardController::class, 'index']);
            Route::get('/{id}',     [ReportCardController::class, 'show'])->whereNumber('id');
            Route::get('/{id}/pdf', [ReportCardController::class, 'pdf'])->whereNumber('id');
        });

        // Switch Account Api
        Route::prefix('switch-account')->group(function () {
            Route::get('/me',      [SwitchAccountController::class, 'me']);
            Route::post('/remove', [SwitchAccountController::class, 'remove']);
            Route::get('/schools', [SwitchAccountController::class, 'schools']);
            Route::post('/switch', [SwitchAccountController::class, 'switch']);
        });
    });


    Route::post('/notifications/send-to-me', [SendNotificationController::class, 'sendToMe']);
});

// PhonePe server-to-server webhook (public; verified by Authorization header).
Route::post('/v1/phonepe/webhook', [PhonePeController::class, 'handleWebhook']);

Route::get('/admit-card/verify/{admitCardNumber}', [IdCardController::class, 'verifyAdmitCard'])->name('admit-card.verify');
