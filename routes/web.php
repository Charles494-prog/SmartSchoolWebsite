<?php

use App\Http\Controllers\AccountAccessController;
use App\Http\Controllers\AccountSetupController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AllocationController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CardImportController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ClassAttendanceController;
use App\Http\Controllers\ClassCardController;
use App\Http\Controllers\CollegeController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\ConferenceController;
use App\Http\Controllers\CourseOfferingController;
use App\Http\Controllers\CrudController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataMigrationController;
use App\Http\Controllers\DataSettingsController;
use App\Http\Controllers\DbHealthController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DevController;
use App\Http\Controllers\DisciplineController;
use App\Http\Controllers\EarlyWarningController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\FinanceSettingsController;
use App\Http\Controllers\FirstRunController;
use App\Http\Controllers\FormRecordsController;
use App\Http\Controllers\GateController;
use App\Http\Controllers\GoogleSignInController;
use App\Http\Controllers\GradeApprovalController;
use App\Http\Controllers\GradebookController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\MobileInviteController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\OfficialFormController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OnlinePaymentController;
use App\Http\Controllers\ParentAccessController;
use App\Http\Controllers\PayMongoController;
use App\Http\Controllers\PayPalController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PhoneAppController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PortalEnlistController;
use App\Http\Controllers\PostCommentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\RetentionSettingsController;
use App\Http\Controllers\RoomBookingController;
use App\Http\Controllers\ScheduleSettingsController;
use App\Http\Controllers\ScholarshipController;
use App\Http\Controllers\SchoolSetupController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SetupPresetController;
use App\Http\Controllers\SetupWizardController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\SignModeController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\SubstitutionController;
use App\Http\Controllers\SystemHealthController;
use App\Http\Controllers\TeacherAssignmentController;
use App\Http\Controllers\ThemePreviewController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\WelcomeController;
use App\Http\Middleware\ThrottleWrites;
use App\Mail\SignInCodeMail;
use App\Support\CountryPack;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

// ---------------------------------------------------------------- public
Route::get('/health', [HealthController::class, 'show'])->middleware('throttle:60,1')->name('health');
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/offline', [PwaController::class, 'offline'])->name('pwa.offline');
Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));
Route::get('/privacy', fn () => view('public.privacy'))->name('privacy');
Route::get('/school-logo', [AdminController::class, 'logo'])->name('school.logo');
Route::get('/app', PhoneAppController::class)->middleware('throttle:120,1')->name('phone.app');
Route::get('/m/link', [MobileInviteController::class, 'link'])->middleware('throttle:30,1')->name('mobile.link');
Route::get('/apply', [ApplicationController::class, 'create'])->name('apply.create');
Route::post('/apply', [ApplicationController::class, 'store'])->middleware('throttle:10,60')->name('apply.store');
Route::get('/apply/done', [ApplicationController::class, 'done'])->name('apply.done');
Route::get('/apply/status', [ApplicationController::class, 'status'])->middleware('throttle:30,1')->name('apply.status');
// One-time account setup links (student password / parent invite) and the slip's short code
Route::get('/account/setup', [AccountSetupController::class, 'codeForm'])->name('account.setup.code');
Route::post('/account/setup', [AccountSetupController::class, 'code'])->middleware('throttle:10,1')->name('account.setup.code.check');
Route::get('/account/setup/{token}', [AccountSetupController::class, 'show'])->middleware(['signed', 'throttle:30,1'])->name('account.setup');
Route::post('/account/setup/{token}', [AccountSetupController::class, 'store'])->middleware(['signed', 'throttle:10,1'])->name('account.setup.store');
Route::get('/certificates/verify', [CertificateController::class, 'verify'])->middleware('throttle:30,1')->name('certificates.verify');

Route::get('/login/google/callback', [GoogleSignInController::class, 'callback'])->middleware('throttle:20,1')->name('google.callback');

Route::middleware('guest')->group(function () {
    Route::get('/setup', [FirstRunController::class, 'show'])->name('first-run');
    Route::post('/setup', [FirstRunController::class, 'store'])->middleware('throttle:10,1')->name('first-run.store');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/login/code', [AuthController::class, 'showVerify'])->name('login.verify');
    Route::post('/login/code', [AuthController::class, 'verify'])->middleware('throttle:20,1');
    Route::post('/login/code/resend', [AuthController::class, 'resendCode'])->middleware('throttle:6,1')->name('login.resend');
    Route::get('/login/google', [GoogleSignInController::class, 'redirect'])->middleware('throttle:20,1')->name('google.redirect');
});

// ---------------------------------------------------------------- signed-in
Route::middleware(['auth', ThrottleWrites::class])->group(function () {
    Route::get('/welcome', [WelcomeController::class, 'show'])->name('welcome');
    Route::post('/welcome', [WelcomeController::class, 'save'])->middleware('throttle:10,1')->name('welcome.save');
    Route::post('/dev/unlock', [DevController::class, 'unlock'])->middleware('throttle:5,1')->name('dev.unlock');
    Route::post('/dev/mode', [DevController::class, 'mode'])->name('dev.mode');
    Route::post('/dev/login', [DevController::class, 'login'])->name('dev.login');
    Route::post('/dev/back', [DevController::class, 'back'])->name('dev.back');
    Route::post('/dev/setup', [DevController::class, 'setup'])->name('dev.setup');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->middleware('throttle:10,1')->name('profile.password');
    Route::post('/profile/google', [GoogleSignInController::class, 'link'])->middleware('throttle:10,1')->name('google.link');
    Route::delete('/profile/google', [GoogleSignInController::class, 'unlink'])->middleware('throttle:10,1')->name('google.unlink');
    Route::post('/students/{student}/parent-access', [ParentAccessController::class, 'update'])->middleware(['role:admin,registrar,student', 'throttle:20,1'])->name('students.parent-access');
    Route::get('/profile/photo/{user}', [ProfileController::class, 'photo'])->name('profile.photo');
    Route::post('/language', [OnboardingController::class, 'locale'])->middleware('throttle:30,1')->name('locale.update');
    Route::get('/getting-started/{item}', [OnboardingController::class, 'go'])->name('onboarding.go');
    Route::post('/getting-started/{item}/done', [OnboardingController::class, 'done'])->middleware('throttle:60,1')->name('onboarding.done');
    Route::post('/getting-started/dismiss', [OnboardingController::class, 'dismiss'])->middleware('throttle:30,1')->name('onboarding.dismiss');
    Route::get('/password', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('/password', [AuthController::class, 'updatePassword'])->name('password.update');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/how-it-works', [HelpController::class, 'guide'])->name('guide');
    Route::post('/how-it-works/checklist', [HelpController::class, 'checklist'])->middleware('throttle:60,1')->name('guide.checklist');
    Route::get('/notifications', [CommunicationController::class, 'notifications'])->name('notifications');
    Route::post('/notifications', [CommunicationController::class, 'updateNotifications'])->middleware('throttle:120,1')->name('notifications.update');
    Route::get('/notifications/{id}/open', [CommunicationController::class, 'openNotification'])->name('notifications.open');

    // Communication (everyone)
    Route::get('/announcements', [CommunicationController::class, 'announcements'])->name('announcements.index');
    Route::post('/announcements', [CommunicationController::class, 'postAnnouncement'])->name('announcements.store');
    Route::delete('/announcements/{announcement}', [CommunicationController::class, 'deleteAnnouncement'])->name('announcements.destroy');
    Route::patch('/announcements/{announcement}/schedule', [CommunicationController::class, 'updateAnnouncementSchedule'])->name('announcements.schedule');
    Route::post('/announcements/{announcement}/read', [CommunicationController::class, 'readAnnouncement'])->name('announcements.read');
    Route::get('/announcements/{announcement}/image', [CommunicationController::class, 'announcementImage'])->name('announcements.image');
    Route::get('/announcements/{announcement}/content', [CommunicationController::class, 'announcementContent'])->name('announcements.content');
    Route::get('/calendar', [CommunicationController::class, 'calendar'])->name('calendar');
    Route::get('/messages', fn () => view('messages.chat'))->name('messages.index');
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/contacts', [ChatController::class, 'contacts'])->name('chat.contacts');
    Route::post('/chat/start', [ChatController::class, 'start'])->middleware('throttle:30,1')->name('chat.start');
    Route::get('/chat/{conversation}', [ChatController::class, 'messages'])->name('chat.messages');
    Route::post('/chat/{conversation}', [ChatController::class, 'send'])->middleware('throttle:60,1')->name('chat.send');
    Route::get('/messages/{conversation}', fn () => redirect()->route('messages.index'))->name('messages.show');

    // Portal (students & parents)
    Route::middleware('role:student,parent')->prefix('portal')->group(function () {
        Route::get('/', [PortalController::class, 'home'])->name('portal');
        Route::get('/grades', [PortalController::class, 'grades'])->name('portal.grades');
        Route::get('/attendance', [PortalController::class, 'attendance'])->name('portal.attendance');
        Route::get('/schedule', [PortalController::class, 'schedule'])->name('portal.schedule');
        Route::get('/section-choice', [AllocationController::class, 'choice'])->middleware('role:student')->name('portal.section-choice');
        Route::post('/section-choice', [AllocationController::class, 'choose'])->middleware(['role:student', 'throttle:20,1'])->name('portal.section-choose');
        // College self-enlistment (404 unless the school runs a college division).
        Route::get('/enlist', [PortalEnlistController::class, 'index'])->middleware('role:student')->name('portal.enlist');
        Route::post('/enlist', [PortalEnlistController::class, 'store'])->middleware(['role:student', 'throttle:30,1'])->name('portal.enlist.store');
        Route::delete('/enlist/{enlistment}', [PortalEnlistController::class, 'destroy'])->middleware(['role:student', 'throttle:30,1'])->name('portal.enlist.drop');
        Route::get('/account', [PortalController::class, 'account'])->middleware('module:finance')->name('portal.account');
        Route::get('/plan', [PortalController::class, 'plan'])->middleware('module:finance')->name('portal.plan');
        Route::post('/plan', [PortalController::class, 'choosePlan'])->middleware(['module:finance', 'throttle:10,1'])->name('portal.plan.choose');
        Route::get('/assignments', [PortalController::class, 'assignments'])->name('portal.assignments');
        Route::post('/assignments/{assignment}', [PortalController::class, 'submit'])->name('portal.submit');
        Route::get('/classes', [PortalController::class, 'classes'])->name('portal.classes');
        Route::get('/id-card', [PortalController::class, 'idCard'])->name('portal.id');
        Route::get('/scholarships', [ScholarshipController::class, 'portal'])->name('portal.scholarships');
        Route::post('/scholarships', [ScholarshipController::class, 'apply'])->middleware('throttle:10,1')->name('portal.scholarships.apply');
        Route::post('/scholarships/{application}/withdraw', [ScholarshipController::class, 'withdraw'])->name('portal.scholarships.withdraw');
        Route::get('/services', [ServiceController::class, 'index'])->middleware('module:document_requests')->name('portal.services');
        Route::post('/services/{student}', [ServiceController::class, 'request'])->middleware('module:document_requests')->name('portal.services.request');
        Route::get('/my-requests', [ServiceController::class, 'mine'])->middleware('module:document_requests')->name('portal.requests');
        Route::get('/shop', [ShopController::class, 'store'])->middleware('module:bookstore')->name('portal.shop');
        Route::post('/shop/{student}', [ShopController::class, 'checkout'])->middleware('module:bookstore')->name('portal.shop.checkout');
        Route::post('/pay/{student}', [OnlinePaymentController::class, 'submit'])->middleware(['module:online_payments', 'throttle:10,1'])->name('portal.pay');
        Route::post('/pay-online/{student}', [PayMongoController::class, 'checkout'])->middleware(['module:online_payments', 'throttle:10,1'])->name('portal.paymongo');
        Route::post('/pay-gateway/{student}/{gateway}', [PayMongoController::class, 'checkout'])->whereIn('gateway', ['paymongo', 'paypal'])->middleware(['module:online_payments', 'throttle:10,1'])->name('portal.gateway');
        Route::get('/pay-online/paypal/return', [PayPalController::class, 'returned'])->middleware(['module:online_payments', 'throttle:20,1'])->name('portal.paypal.return');
        Route::get('/quiz/{assignment}', [QuizController::class, 'take'])->name('quiz.take');
        Route::post('/quiz/{assignment}/start', [QuizController::class, 'start'])->name('quiz.start');
        Route::post('/quiz-attempts/{attempt}', [QuizController::class, 'submit'])->name('quiz.submit');
        Route::post('/quiz-attempts/{attempt}/away', [QuizController::class, 'away'])->middleware('throttle:120,1')->name('quiz.away');
        Route::get('/classes/{class}', [PortalController::class, 'classroom'])->name('portal.class');
        Route::post('/classes/{class}/color', [PortalController::class, 'color'])->name('portal.color');
    });

    // Group 3 / Phase 10: departments editor (Manage → Departments and the setup wizard)
    Route::middleware('role:admin,principal,dean')->prefix('departments-manage')->name('departments.')->group(function () {
        Route::get('/', [DepartmentController::class, 'index'])->name('manage');
        Route::middleware('throttle:60,1')->group(function () {
            Route::post('/', [DepartmentController::class, 'store'])->name('store');
            Route::post('/reorder', [DepartmentController::class, 'reorder'])->name('reorder');
            Route::post('/auto-map', [DepartmentController::class, 'autoMap'])->name('auto-map');
            Route::put('/subjects/{subject}', [DepartmentController::class, 'assignSubject'])->name('subject');
            Route::put('/{department}', [DepartmentController::class, 'update'])->name('update');
            Route::delete('/{department}', [DepartmentController::class, 'destroy'])->name('destroy');
        });
    });

    // Phase 6: students hub, scholarships, room reservations
    Route::get('/students-hub', [StudentController::class, 'hub'])->middleware('role:admin,registrar,principal,dean')->name('students.hub');
    Route::middleware('role:admin,registrar,principal')->group(function () {
        Route::get('/scholarships', [ScholarshipController::class, 'index'])->name('scholarships.index');
        Route::get('/scholarships/{application}', [ScholarshipController::class, 'show'])->name('scholarships.show');
        Route::post('/scholarships/{application}/decide', [ScholarshipController::class, 'decide'])->name('scholarships.decide');
        Route::post('/room-bookings/{booking}/decide', [RoomBookingController::class, 'decide'])->name('rooms.bookings.decide');
    });
    // Who may assign teachers follows the teacher_assign_by policy, checked in the controller (Hierarchy::canAssignTeacher).
    Route::get('/teacher-assignments', [TeacherAssignmentController::class, 'index'])->middleware('role:admin,principal,dean,head,teacher')->name('teacher-assignments.index');
    Route::put('/classes/{class}', [SectionController::class, 'updateClass'])->middleware(['role:admin,registrar,principal,dean,head,teacher', 'throttle:60,1'])->name('classes.update');
    Route::middleware('role:admin,registrar,principal,dean,head,teacher,cashier,librarian,nurse,guidance,hr,bookstore')->group(function () {
        Route::get('/room-bookings', [RoomBookingController::class, 'index'])->name('rooms.bookings');
        Route::post('/room-bookings', [RoomBookingController::class, 'store'])->middleware('throttle:30,1')->name('rooms.bookings.store');
        Route::post('/room-bookings/{booking}/cancel', [RoomBookingController::class, 'cancel'])->name('rooms.bookings.cancel');
    });

    // Students (view rules are checked per student inside the controller)
    Route::get('/students', [StudentController::class, 'index'])->middleware('role:admin,registrar,cashier,nurse,guidance,principal,dean,auditor')->name('students.index');
    Route::get('/quick/students', [StudentController::class, 'quick'])->name('students.quick');
    Route::get('/students/create', [StudentController::class, 'create'])->name('students.create');
    Route::get('/students/lrn', [StudentController::class, 'lrnIndex'])->name('students.lrn');
    Route::get('/students/lrn/check', [StudentController::class, 'lrnCheck'])->name('students.lrn-check');
    Route::post('/students/{student}/lrn', [StudentController::class, 'lrnSave'])->name('students.lrn.save');
    Route::post('/students', [StudentController::class, 'store'])->name('students.store');
    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
    Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
    Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
    Route::post('/students/{student}/guardians', [StudentController::class, 'addGuardian'])->name('students.guardians.add');
    Route::delete('/students/{student}/guardians/{guardian}', [StudentController::class, 'removeGuardian'])->name('students.guardians.remove');
    Route::post('/students/{student}/account', [StudentController::class, 'studentAccount'])->name('students.account');
    Route::get('/students/{student}/account-slip', [AccountSetupController::class, 'slip'])->name('students.account.slip');
    Route::post('/students/{student}/account/resend', [AccountSetupController::class, 'resend'])->middleware('throttle:20,1')->name('students.account.resend');
    Route::post('/students/{student}/enroll', [StudentController::class, 'enroll'])->name('students.enroll');
    Route::post('/students/{student}/transfer', [StudentController::class, 'transferOut'])->name('students.transfer');
    Route::get('/students/{student}/photo', [StudentController::class, 'photo'])->name('students.photo');
    Route::get('/students/{student}/id-card', [StudentController::class, 'idCard'])->name('students.id');
    Route::get('/students/{student}/sf10', [StudentController::class, 'permanentRecord'])->name('students.sf10');
    Route::get('/students/{student}/export', [StudentController::class, 'export'])->name('students.export');
    Route::get('/report-card/{enrollment}', [StudentController::class, 'reportCard'])->name('students.sf9');
    Route::get('/sections/{section}/id-cards', [StudentController::class, 'sectionIdCards'])->name('sections.ids');

    // Finance documents (parents can open their own child's receipts/SOA)
    Route::get('/finance/receipt/{payment}', [FinanceController::class, 'receipt'])->name('finance.receipt');
    Route::get('/bookstore-items/{item}/image', [ShopController::class, 'image'])->name('shop.image');
    Route::get('/payment-methods/{channel}/qr', [OnlinePaymentController::class, 'qr'])->name('channels.qr');
    Route::get('/payment-proofs/{proof}', [OnlinePaymentController::class, 'screenshot'])->name('proofs.screenshot');
    Route::get('/finance/soa/{enrollment}', [FinanceController::class, 'soa'])->name('finance.soa');
    Route::get('/assignments/{assignment}/attachment', [AssignmentController::class, 'attachment'])->name('assignments.attachment');
    Route::get('/assignments/{assignment}/attachment/preview', [AssignmentController::class, 'attachmentPreview'])->name('assignments.attachment.preview');
    Route::get('/assignments/{assignment}/content', [AssignmentController::class, 'content'])->name('assignments.content');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/posts/{assignment}/comments', [PostCommentController::class, 'store'])->name('posts.comments.store');
        Route::delete('/post-comments/{comment}', [PostCommentController::class, 'destroy'])->name('posts.comments.destroy');
        Route::post('/posts/{assignment}/settings', [PostCommentController::class, 'settings'])->name('posts.settings');
        Route::post('/classes/{class}/mute/{user}', [PostCommentController::class, 'mute'])->name('posts.mute');
    });
    Route::post('/posts/{assignment}/read', [PostCommentController::class, 'read'])->middleware('throttle:120,1')->name('posts.read');

    // Registrar & admin
    Route::middleware('role:admin,registrar')->group(function () {
        // Account access (record-level checks in AccountAccess::canManage)
        Route::get('/accounts/{user}', [AccountAccessController::class, 'show'])->name('accounts.show');
        Route::middleware('throttle:20,1')->group(function () {
            Route::post('/accounts/{user}/reset-password', [AccountAccessController::class, 'resetPassword'])->name('accounts.reset');
            Route::post('/accounts/{user}/sign-out', [AccountAccessController::class, 'signOut'])->name('accounts.signout');
            Route::post('/accounts/{user}/deactivate', [AccountAccessController::class, 'deactivate'])->name('accounts.deactivate');
            Route::post('/accounts/{user}/restore', [AccountAccessController::class, 'restore'])->name('accounts.restore');
            Route::put('/accounts/{user}/email', [AccountAccessController::class, 'email'])->name('accounts.email');
        });
        Route::post('/students-bulk/reset-passwords', [AccountAccessController::class, 'bulkReset'])->middleware('throttle:5,1')->name('students.bulk-reset');
        Route::get('/applications', [ApplicationController::class, 'index'])->name('applications.index');
        Route::get('/applications/{application}', [ApplicationController::class, 'show'])->name('applications.show');
        Route::post('/applications/{application}/decide', [ApplicationController::class, 'decide'])->name('applications.decide');
        Route::get('/application-documents/{document}', [ApplicationController::class, 'document'])->name('applications.document');

        Route::get('/sections', [SectionController::class, 'index'])->name('sections.index');
        Route::post('/sections', [SectionController::class, 'store'])->name('sections.store');
        Route::post('/rooms/generate', [SectionController::class, 'generateRooms'])->name('rooms.generate');
        Route::get('/sections/unsectioned', [SectionController::class, 'unsectioned'])->name('sections.unsectioned');
        Route::post('/sections/unsectioned', [SectionController::class, 'placeUnsectioned'])->name('sections.unsectioned.place');
        Route::get('/sections/{section}', [SectionController::class, 'show'])->name('sections.show');
        Route::put('/sections/{section}', [SectionController::class, 'update'])->name('sections.update');
        Route::delete('/sections/{section}', [SectionController::class, 'destroy'])->name('sections.destroy');
        Route::post('/sections/{section}/students', [SectionController::class, 'assignStudents'])->name('sections.students.assign');
        Route::delete('/sections/{section}/students/{enrollment}', [SectionController::class, 'removeStudent'])->name('sections.students.remove');
        Route::post('/sections/{section}/classes', [SectionController::class, 'addClass'])->name('classes.store');
        Route::delete('/classes/{class}', [SectionController::class, 'removeClass'])->name('classes.destroy');
        Route::post('/classes/{class}/slots', [SectionController::class, 'addSlot'])->name('slots.store');
        Route::post('/classes/{class}/place', [SectionController::class, 'placeSlot'])->name('slots.place');
        Route::patch('/slots/{slot}', [SectionController::class, 'moveSlot'])->name('slots.move');
        Route::delete('/slots/{slot}', [SectionController::class, 'removeSlot'])->name('slots.destroy');
        Route::get('/qr-cards', [HelpController::class, 'qrCards'])->name('qr.cards');
        Route::get('/promotion', [SectionController::class, 'promotion'])->name('promotion.index');
        Route::post('/promotion', [SectionController::class, 'promote'])->name('promotion.run');
        Route::get('/allocation', [AllocationController::class, 'index'])->name('allocation.index');
        Route::post('/allocation', [AllocationController::class, 'start'])->name('allocation.start');
        Route::get('/allocation/{a}/step/{step}', [AllocationController::class, 'step'])->whereNumber('step')->name('allocation.step');
        Route::post('/allocation/{a}/sections/{section?}', [AllocationController::class, 'saveSection'])->name('allocation.section');
        Route::post('/allocation/{a}/rooms', [AllocationController::class, 'generateRooms'])->name('allocation.rooms');
        Route::post('/allocation/{a}/method', [AllocationController::class, 'method'])->name('allocation.method');
        Route::post('/allocation/{a}/reshuffle', [AllocationController::class, 'reshuffle'])->name('allocation.reshuffle');
        Route::post('/allocation/{a}/plan', [AllocationController::class, 'savePlan'])->name('allocation.plan');
        Route::post('/allocation/{a}/commit', [AllocationController::class, 'commit'])->name('allocation.commit');
        Route::post('/allocation/{a}/undo', [AllocationController::class, 'undo'])->name('allocation.undo');
        Route::post('/allocation/{a}/close', [AllocationController::class, 'close'])->name('allocation.close');
    });

    // Grade approvals and Sign Mode: heads, principals, deans and the registrar (each controller checks what this person may act on).
    Route::middleware('role:admin,registrar,principal,dean,head,teacher')->group(function () {
        Route::post('/grade-submissions/{submission}', [GradebookController::class, 'review'])->name('gradebook.review');
        Route::get('/grade-approvals', [GradeApprovalController::class, 'index'])->name('approvals.index');
        Route::post('/grade-approvals/bulk', [GradeApprovalController::class, 'bulk'])->name('approvals.bulk');
        Route::get('/grade-approvals/{submission}', [GradeApprovalController::class, 'show'])->name('approvals.show');
        Route::get('/sign', [SignModeController::class, 'index'])->name('sign.index');
    });

    // Read-only school-wide views: principals and deans see them in their Leadership menu.
    Route::middleware('role:admin,registrar,teacher,principal,dean')->group(function () {
        Route::get('/timetable', [SectionController::class, 'timetable'])->name('timetable');
        Route::get('/honors', [GradebookController::class, 'honors'])->name('honors');
        Route::get('/honors/student/{student}', [GradebookController::class, 'journey'])->name('honors.journey');
    });

    // QR scanning: guard at the gate, teachers in their own classes, admin/registrar both
    Route::middleware('role:admin,registrar,teacher,guard')->group(function () {
        Route::get('/attendance/scan', [AttendanceController::class, 'scan'])->name('attendance.scan');
        Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn'])->middleware('throttle:240,1')->name('attendance.checkin');
    });

    // Gate visitor passes and logbook (Phase 5)
    Route::middleware(['role:admin,guard', 'module:gate'])->prefix('gate')->name('gate.')->group(function () {
        Route::get('/visitors', [GateController::class, 'index'])->name('visitors');
        Route::post('/passes', [GateController::class, 'store'])->middleware('throttle:30,1')->name('passes.store');
        Route::get('/passes/{pass}', [GateController::class, 'print'])->name('passes.print');
        Route::post('/passes/{pass}/reissue', [GateController::class, 'reissue'])->middleware('throttle:30,1')->name('passes.reissue');
        Route::post('/passes/{pass}/check-out', [GateController::class, 'checkOut'])->middleware('throttle:60,1')->name('passes.checkout');
        Route::post('/passes/{pass}/revoke', [GateController::class, 'revoke'])->middleware('throttle:60,1')->name('passes.revoke');
        Route::post('/settings', [GateController::class, 'settings'])->middleware('throttle:30,1')->name('settings');
        Route::post('/scan', [GateController::class, 'scan'])->middleware('throttle:120,1')->name('passes.scan');
    });

    // Teaching
    Route::middleware('role:admin,registrar,teacher')->group(function () {
        Route::get('/gradebook', [GradebookController::class, 'index'])->name('gradebook.index');
        Route::get('/gradebook/{class}', [GradebookController::class, 'show'])->name('gradebook.show');
        Route::post('/gradebook/{class}/assessments', [GradebookController::class, 'addAssessment'])->name('gradebook.assessments.store');
        Route::delete('/assessments/{assessment}', [GradebookController::class, 'deleteAssessment'])->name('gradebook.assessments.destroy');
        Route::post('/gradebook/{class}/scores', [GradebookController::class, 'saveScores'])->name('gradebook.scores');
        Route::post('/gradebook/{class}/submit', [GradebookController::class, 'submit'])->name('gradebook.submit');
        Route::post('/gradebook/{class}/weights', [GradebookController::class, 'requestWeights'])->name('gradebook.weights');
        Route::post('/grading-requests/{gradingRequest}', [GradebookController::class, 'reviewWeights'])->name('gradebook.weights.review');
        Route::delete('/gradebook/{class}/weights', [GradebookController::class, 'resetWeights'])->name('gradebook.weights.reset');
        Route::post('/honors/awards', [GradebookController::class, 'saveAward'])->name('honors.awards.store');
        Route::post('/honors/sections/{section}/top', [GradebookController::class, 'setTopN'])->name('honors.top');
        Route::post('/honors/awards/{award}/toggle', [GradebookController::class, 'toggleAward'])->name('honors.awards.toggle');
        Route::post('/honors/nominations', [GradebookController::class, 'nominate'])->name('honors.nominate');
        Route::post('/honors/nominations/{nomination}', [GradebookController::class, 'reviewNomination'])->name('honors.nominations.review');

        Route::get('/attendance/start', [HelpController::class, 'attendance'])->name('attendance.start');
        Route::get('/attendance', [AttendanceController::class, 'sheet'])->name('attendance.sheet');
        Route::post('/attendance', [AttendanceController::class, 'saveSheet'])->middleware('throttle:60,1')->name('attendance.save');
        Route::get('/attendance/report', [AttendanceController::class, 'report'])->name('attendance.report');
        Route::get('/classes/{class}/attendance', [ClassAttendanceController::class, 'show'])->name('class-attendance.show');
        Route::post('/classes/{class}/attendance/start', [ClassAttendanceController::class, 'start'])->middleware('throttle:30,1')->name('class-attendance.start');
        Route::post('/classes/{class}/attendance', [ClassAttendanceController::class, 'save'])->middleware('throttle:120,1')->name('class-attendance.save');
        Route::get('/advisory', [ClassAttendanceController::class, 'advisory'])->name('attendance.advisory');

        Route::get('/assignments', [AssignmentController::class, 'index'])->name('assignments.index');
        Route::post('/assignments', [AssignmentController::class, 'store'])->name('assignments.store');
        Route::get('/assignments/class/{class}', [AssignmentController::class, 'classroom'])->name('assignments.class');
        Route::post('/assignments/class/{class}/color', [AssignmentController::class, 'color'])->name('assignments.color');
        Route::delete('/assignments/{assignment}', [AssignmentController::class, 'destroy'])->name('assignments.destroy');
        Route::put('/assignments/{assignment}', [AssignmentController::class, 'update'])->name('assignments.update');
        Route::post('/assignments/{assignment}/students/{student}/grade', [AssignmentController::class, 'gradeStudent'])->name('assignments.grade-student');
        Route::get('/assignments/{assignment}/quiz', [QuizController::class, 'edit'])->name('quiz.edit');
        Route::put('/assignments/{assignment}/quiz', [QuizController::class, 'save'])->name('quiz.save');
        Route::post('/assignments/{assignment}/quiz/import', [QuizController::class, 'import'])->name('quiz.import');
        Route::post('/assignments/{assignment}/quiz/import/preview', [QuizController::class, 'previewImport'])->middleware('throttle:60,1')->name('quiz.import.preview');
        Route::get('/assignments/{assignment}/quiz/export', [QuizController::class, 'export'])->name('quiz.export');
        Route::get('/assignments/{assignment}/quiz/results', [QuizController::class, 'results'])->name('quiz.results');
        Route::post('/quiz-attempts/{attempt}/review', [QuizController::class, 'review'])->name('quiz.review');
        Route::get('/assignments/{assignment}', [AssignmentController::class, 'show'])->name('assignments.show');
        Route::post('/submissions/{submission}/grade', [AssignmentController::class, 'grade'])->name('assignments.grade');
        Route::get('/submissions/{submission}/file', [AssignmentController::class, 'file'])->name('assignments.file');
        Route::get('/submissions/{submission}/view', [AssignmentController::class, 'submissionView'])->name('assignments.file.view');
        Route::get('/submissions/{submission}/preview', [AssignmentController::class, 'filePreview'])->name('assignments.file.preview');
    });

    // Phase 11a: official forms for advisers and teachers (record checks in the controller)
    Route::middleware(['role:teacher', 'module:official_forms'])->group(function () {
        Route::get('/sections/{section}/forms', [OfficialFormController::class, 'index'])->name('forms.index');
        Route::post('/sections/{section}/forms', [OfficialFormController::class, 'generate'])->middleware('throttle:20,1')->name('forms.generate');
        Route::post('/generated-forms/{form}/submit', [OfficialFormController::class, 'submit'])->name('forms.submit');
        Route::post('/classes/{class}/forms', [OfficialFormController::class, 'generateClass'])->middleware('throttle:20,1')->name('forms.generate-class');
        Route::get('/sections/{section}/core-values', [FormRecordsController::class, 'coreValues'])->name('forms.core-values');
        Route::put('/sections/{section}/core-values', [FormRecordsController::class, 'saveCoreValues'])->middleware('throttle:30,1')->name('forms.core-values.save');
        Route::get('/sections/{section}/measurements', [FormRecordsController::class, 'measurements'])->name('forms.measurements');
        Route::put('/sections/{section}/measurements', [FormRecordsController::class, 'saveMeasurements'])->middleware('throttle:30,1')->name('forms.measurements.save');
    });
    // Phase 11b: the school head reviews submitted forms (approve and lock, return with a comment, unlock with a reason)
    Route::middleware(['role:teacher,admin,principal,head,dean', 'module:official_forms'])->group(function () {
        Route::get('/generated-forms/{form}', [OfficialFormController::class, 'download'])->name('forms.download');
    });
    Route::middleware(['role:admin,principal,head,dean', 'module:official_forms'])->group(function () {
        Route::get('/forms/review', [OfficialFormController::class, 'queue'])->name('forms.review');
        Route::post('/generated-forms/{form}/review', [OfficialFormController::class, 'review'])->middleware('throttle:60,1')->name('forms.review.decide');
        Route::post('/generated-forms/{form}/unlock', [OfficialFormController::class, 'unlock'])->middleware('throttle:20,1')->name('forms.unlock');
    });

    // Phase 8: class card sections, order, rules, certificates, export/import (owner checks in the controller)
    Route::middleware('role:admin,registrar,teacher')->group(function () {
        Route::post('/class-cards/{class}/sections', [ClassCardController::class, 'storeSection'])->name('class-cards.sections.store');
        Route::put('/course-sections/{section}', [ClassCardController::class, 'updateSection'])->name('class-cards.sections.update');
        Route::delete('/course-sections/{section}', [ClassCardController::class, 'destroySection'])->name('class-cards.sections.destroy');
        Route::post('/class-cards/{class}/order', [ClassCardController::class, 'reorder'])->name('class-cards.order');
        Route::get('/assignments/{assignment}/rules', [ClassCardController::class, 'rules'])->name('class-cards.rules');
        Route::put('/assignments/{assignment}/rules', [ClassCardController::class, 'saveRules'])->name('class-cards.rules.save');
        Route::post('/class-cards/{class}/certificate', [ClassCardController::class, 'certificateSettings'])->name('class-cards.certificate');
        Route::get('/class-cards/{class}/certificates', [ClassCardController::class, 'certificates'])->name('class-cards.certificates');
        Route::post('/certificates/{certificate}/revoke', [ClassCardController::class, 'revoke'])->name('class-cards.certificates.revoke');
        Route::get('/class-cards/{class}/export', [ClassCardController::class, 'export'])->name('class-cards.export');
        Route::post('/class-cards/{class}/import', [ClassCardController::class, 'requestImport'])->middleware('throttle:10,1')->name('class-cards.import');
    });
    Route::middleware('role:admin,principal,dean,head,teacher')->group(function () {
        Route::get('/card-imports', [CardImportController::class, 'index'])->name('card-imports.index');
        Route::get('/card-imports/{import}', [CardImportController::class, 'show'])->name('card-imports.show');
        Route::post('/card-imports/{import}', [CardImportController::class, 'decide'])->name('card-imports.decide');
    });
    Route::middleware('role:student,parent')->prefix('portal')->group(function () {
        Route::post('/posts/{assignment}/unlock', [CertificateController::class, 'unlock'])->middleware(['role:student', 'throttle:10,1'])->name('portal.unlock');
        Route::get('/classes/{class}/certificate', [CertificateController::class, 'download'])->name('portal.certificate');
    });

    // Finance
    // Phase 12: teacher substitution, parent-teacher conferences, discipline records
    Route::middleware(['role:admin,principal,dean,head', 'module:substitution'])->prefix('substitutions')->name('substitutions.')->group(function () {
        Route::get('/', [SubstitutionController::class, 'index'])->name('index');
        Route::post('/', [SubstitutionController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('/{absence}', [SubstitutionController::class, 'show'])->whereNumber('absence')->name('show');
        Route::post('/{absence}/slots/{slot}', [SubstitutionController::class, 'assign'])->middleware('throttle:60,1')->name('assign');
        Route::delete('/{absence}', [SubstitutionController::class, 'destroy'])->name('destroy');
        Route::delete('/covers/{substitution}', [SubstitutionController::class, 'unassign'])->name('unassign');
    });
    Route::get('/my-substitutions', [SubstitutionController::class, 'mine'])->middleware(['role:teacher', 'module:substitution'])->name('substitutions.mine');
    Route::middleware(['role:teacher', 'module:conferences'])->prefix('conferences')->name('conferences.')->group(function () {
        Route::get('/', [ConferenceController::class, 'index'])->name('index');
        Route::post('/', [ConferenceController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::delete('/{slot}', [ConferenceController::class, 'destroy'])->name('destroy');
    });
    Route::middleware(['role:parent', 'module:conferences'])->prefix('portal/conferences')->group(function () {
        Route::get('/', [ConferenceController::class, 'portal'])->name('portal.conferences');
        Route::post('/{slot}/book', [ConferenceController::class, 'book'])->middleware('throttle:20,1')->name('portal.conferences.book');
        Route::post('/{slot}/cancel', [ConferenceController::class, 'cancel'])->middleware('throttle:20,1')->name('portal.conferences.cancel');
    });
    Route::middleware(['role:admin,guidance,teacher', 'module:discipline'])->prefix('discipline')->name('discipline.')->group(function () {
        Route::get('/', [DisciplineController::class, 'index'])->name('index');
        Route::get('/create', [DisciplineController::class, 'create'])->name('create');
        Route::post('/', [DisciplineController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('/{incident}', [DisciplineController::class, 'show'])->name('show');
        Route::get('/{incident}/edit', [DisciplineController::class, 'edit'])->name('edit');
        Route::put('/{incident}', [DisciplineController::class, 'update'])->name('update');
        Route::post('/{incident}/resolve', [DisciplineController::class, 'resolve'])->name('resolve');
        Route::delete('/{incident}', [DisciplineController::class, 'destroy'])->name('destroy');
    });
    Route::get('/portal/conduct', [DisciplineController::class, 'portal'])->middleware(['role:student,parent', 'module:discipline'])->name('portal.discipline');

    Route::middleware(['role:admin,cashier', 'module:finance'])->prefix('finance')->group(function () {
        Route::get('/bookstore', [ShopController::class, 'awaitingPayment'])->name('finance.bookstore');
        Route::get('/document-requests', [ServiceController::class, 'finance'])->middleware('module:document_requests')->name('finance.requests');
        Route::post('/document-requests/{req}', [ServiceController::class, 'financeAct'])->middleware(['module:document_requests', 'throttle:60,1'])->name('finance.requests.act');
        Route::get('/', [FinanceController::class, 'index'])->name('finance.index');
        Route::get('/payments', [FinanceController::class, 'payments'])->name('finance.payments');
        Route::get('/overdue', [FinanceController::class, 'overdue'])->name('finance.overdue');
        Route::post('/remind', [FinanceController::class, 'remind'])->name('finance.remind');
        Route::get('/accounts/{enrollment}', [FinanceController::class, 'show'])->name('finance.show');
        Route::post('/accounts/{enrollment}/assess', [FinanceController::class, 'assess'])->name('finance.assess');
        Route::post('/accounts/{enrollment}/schedule', [FinanceController::class, 'schedule'])->name('finance.schedule');
        Route::post('/accounts/{enrollment}/pay', [FinanceController::class, 'pay'])->name('finance.pay');
        Route::post('/payments/{payment}/void', [FinanceController::class, 'void'])->middleware('throttle:30,1')->name('finance.void');
        Route::get('/accounts/{enrollment}/ledger', [FinanceController::class, 'ledger'])->name('finance.ledger');
        Route::post('/accounts/{enrollment}/adjust', [FinanceController::class, 'adjust'])->middleware('throttle:30,1')->name('finance.adjust');
        Route::post('/ledger/{entry}/reverse', [FinanceController::class, 'reverse'])->middleware('throttle:30,1')->name('finance.reverse');
        Route::get('/online', [OnlinePaymentController::class, 'proofs'])->middleware('module:online_payments')->name('finance.proofs');
        Route::post('/online/{proof}', [OnlinePaymentController::class, 'review'])->middleware(['module:online_payments', 'throttle:60,1'])->name('finance.proofs.review');
    });

    // Library
    Route::middleware(['role:admin,librarian', 'module:library'])->prefix('library')->group(function () {
        Route::get('/', [LibraryController::class, 'index'])->name('library.index');
        Route::post('/books', [LibraryController::class, 'saveBook'])->name('library.books.store');
        Route::post('/books/{book}', [LibraryController::class, 'saveBook'])->name('library.books.update');
        Route::post('/loans', [LibraryController::class, 'borrow'])->name('library.borrow');
        Route::post('/loans/{loan}/return', [LibraryController::class, 'return'])->name('library.return');
        Route::get('/books/{book}/cover', [LibraryController::class, 'cover'])->name('library.cover');
    });

    // HR & payroll
    Route::middleware(['role:admin,hr', 'module:payroll'])->prefix('payroll')->group(function () {
        Route::get('/', [PayrollController::class, 'index'])->name('payroll.index');
        Route::post('/', [PayrollController::class, 'store'])->name('payroll.store');
        Route::get('/rates', [PayrollController::class, 'rates'])->name('payroll.rates');
        Route::put('/rates', [PayrollController::class, 'saveRates'])->name('payroll.rates.update');
        Route::post('/rates/reset', [PayrollController::class, 'resetRates'])->name('payroll.rates.reset');
        Route::get('/{payroll}', [PayrollController::class, 'show'])->name('payroll.show');
        Route::delete('/{payroll}', [PayrollController::class, 'destroy'])->name('payroll.destroy');
        Route::post('/{payroll}/finalize', [PayrollController::class, 'finalize'])->name('payroll.finalize');
        Route::get('/{payroll}/payslips', [PayrollController::class, 'payslips'])->name('payroll.payslips');
        Route::post('/{payroll}/paid', [PayrollController::class, 'markPaid'])->name('payroll.paid');
        Route::get('/items/{item}/payslip', [PayrollController::class, 'payslip'])->name('payroll.payslip');
        Route::put('/items/{item}', [PayrollController::class, 'updateItem'])->name('payroll.items.update');
    });

    // Administration
    Route::middleware(['role:admin,registrar', 'module:document_requests'])->prefix('requests')->group(function () {
        Route::get('/', [ServiceController::class, 'manage'])->name('services.manage');
        Route::post('/services', [ServiceController::class, 'save'])->name('services.store');
        Route::post('/services/{service}', [ServiceController::class, 'save'])->name('services.update');
        Route::post('/{req}/notify', [ServiceController::class, 'notify'])->name('services.requests.notify');
        Route::post('/{req}', [ServiceController::class, 'update'])->middleware('throttle:60,1')->name('services.requests.update');
    });
    Route::middleware(['role:admin,bookstore', 'module:bookstore'])->prefix('bookstore')->group(function () {
        Route::get('/', [ShopController::class, 'manage'])->name('shop.manage');
        Route::get('/orders.json', [ShopController::class, 'orders'])->name('shop.orders');
        Route::get('/students', [ShopController::class, 'studentLookup'])->middleware('throttle:120,1')->name('shop.students');
        Route::post('/walk-in', [ShopController::class, 'walkIn'])->middleware('throttle:30,1')->name('shop.walkin');
        Route::get('/orders/{order}/slip', [ShopController::class, 'slip'])->name('shop.slip');
        Route::post('/items', [ShopController::class, 'saveItem'])->name('shop.items.store');
        Route::post('/items/{item}', [ShopController::class, 'saveItem'])->name('shop.items.update');
        Route::delete('/items/{item}', [ShopController::class, 'deleteItem'])->name('shop.items.destroy');
        Route::post('/orders/{order}/notify', [ShopController::class, 'notify'])->name('shop.orders.notify');
        Route::post('/orders/{order}', [ShopController::class, 'setStatus'])->name('shop.orders.status');
    });
    Route::middleware('role:admin')->group(function () {
        Route::get('/mobile/invites', [MobileInviteController::class, 'index'])->middleware('needs:mobile_app')->name('mobile.invites.index');
        Route::get('/mobile/print', [MobileInviteController::class, 'notice'])->middleware(['needs:mobile_app', 'throttle:30,1'])->name('mobile.print');
        Route::get('/mobile/qr.png', [MobileInviteController::class, 'picture'])->middleware(['needs:mobile_app', 'throttle:30,1'])->name('mobile.picture');
        Route::post('/mobile/card/hide', [MobileInviteController::class, 'hideCard'])->middleware(['needs:mobile_app', 'throttle:30,1'])->name('mobile.card.hide');
        Route::post('/mobile/address', [MobileInviteController::class, 'useAddress'])->middleware(['needs:mobile_app', 'throttle:30,1'])->name('mobile.address');
        Route::post('/mobile/settings', [MobileInviteController::class, 'settings'])->middleware(['needs:mobile_app', 'throttle:30,1'])->name('mobile.settings');
        Route::post('/mobile/check', [MobileInviteController::class, 'check'])->middleware(['needs:mobile_app', 'throttle:10,1'])->name('mobile.check');
        Route::post('/mobile/invites/cancel', [MobileInviteController::class, 'cancelInvites'])->middleware(['needs:mobile_app', 'throttle:30,1'])->name('mobile.invites.cancel');
        Route::post('/mobile/devices/disconnect', [MobileInviteController::class, 'disconnectPhones'])->middleware(['needs:mobile_app', 'throttle:30,1'])->name('mobile.devices.disconnect');
        Route::post('/settings/country-pack', function (Request $r) {
            $key = $r->validate(['pack' => ['required', Rule::in(array_keys(CountryPack::all()))]])['pack'];
            CountryPack::apply($key);

            return redirect()->route('crud.index', 'identifier-types')->with('ok', __('crud.flash_country_pack'));
        })->name('country-pack.apply');
        Route::get('/settings/data', [DataSettingsController::class, 'edit'])->name('data-settings.edit');
        Route::get('/settings/retention', [RetentionSettingsController::class, 'edit'])->name('retention.edit');
        Route::post('/settings/retention', [RetentionSettingsController::class, 'update'])->middleware('throttle:30,1')->name('retention.update');
        Route::get('/settings/data/migrate', [DataMigrationController::class, 'index'])->name('data-migrate.index');
        Route::post('/settings/data/migrate/export', [DataMigrationController::class, 'export'])->middleware('throttle:5,1')->name('data-migrate.export');
        Route::get('/settings/data/migrate/download/{export}', [DataMigrationController::class, 'download'])->middleware(['signed', 'throttle:20,1'])->name('data-migrate.download');
        Route::post('/settings/data/migrate/preview', [DataMigrationController::class, 'preview'])->middleware('throttle:10,1')->name('data-migrate.preview');
        Route::post('/settings/data/migrate/apply', [DataMigrationController::class, 'apply'])->middleware('throttle:5,1')->name('data-migrate.apply');
        Route::get('/settings/finance', [FinanceSettingsController::class, 'edit'])->name('finance-settings.edit');
        Route::post('/settings/finance', [FinanceSettingsController::class, 'update'])->middleware('throttle:30,1')->name('finance-settings.update');
        Route::post('/settings/data', [DataSettingsController::class, 'update'])->middleware('throttle:30,1')->name('data-settings.update');
        Route::get('/settings/school-setup/{section?}', [SchoolSetupController::class, 'edit'])->name('school-setup.edit');
        Route::post('/settings/school-setup/{section}', [SchoolSetupController::class, 'update'])->middleware('throttle:30,1')->name('school-setup.update');
        Route::post('/settings/connection-test', [SchoolSetupController::class, 'testConnection'])->middleware('throttle:10,1')->name('connection.test');
        Route::post('/settings/chat-test', [SchoolSetupController::class, 'testChat'])->middleware('throttle:6,1')->name('chat.test');
        Route::get('/settings/modules', [ModuleController::class, 'edit'])->name('modules.edit');
        Route::post('/settings/modules', [ModuleController::class, 'update'])->name('modules.update');
        Route::get('/settings/schedules', [ScheduleSettingsController::class, 'edit'])->name('schedules.edit');
        Route::post('/settings/schedules', [ScheduleSettingsController::class, 'update'])->middleware('throttle:30,1')->name('schedules.update');
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/settings/schedule-templates', [ScheduleSettingsController::class, 'store'])->name('schedule-templates.store');
            Route::put('/settings/schedule-templates/{template}', [ScheduleSettingsController::class, 'updateTemplate'])->name('schedule-templates.update');
            Route::post('/settings/schedule-templates/{template}/duplicate', [ScheduleSettingsController::class, 'duplicate'])->name('schedule-templates.duplicate');
            Route::delete('/settings/schedule-templates/{template}', [ScheduleSettingsController::class, 'destroy'])->name('schedule-templates.destroy');
        });
        Route::get('/payment-methods', [OnlinePaymentController::class, 'channels'])->middleware('module:online_payments')->name('channels.index');
        Route::post('/payment-methods/cash', [OnlinePaymentController::class, 'saveCash'])->middleware('module:online_payments')->name('channels.cash');
        Route::post('/payment-methods', [OnlinePaymentController::class, 'saveChannel'])->middleware('module:online_payments')->name('channels.store');
        Route::post('/payment-methods/{channel}', [OnlinePaymentController::class, 'saveChannel'])->middleware('module:online_payments')->name('channels.update');
        Route::delete('/payment-methods/{channel}', [OnlinePaymentController::class, 'deleteChannel'])->middleware('module:online_payments')->name('channels.destroy');
        Route::get('/settings/paymongo', [PayMongoController::class, 'edit'])->middleware('module:online_payments')->name('paymongo.edit');
        Route::post('/settings/paymongo', [PayMongoController::class, 'update'])->middleware(['module:online_payments', 'throttle:30,1'])->name('paymongo.update');
        Route::post('/settings/paymongo/test', [PayMongoController::class, 'test'])->middleware(['module:online_payments', 'throttle:10,1'])->name('paymongo.test');
        Route::post('/settings/paymongo/webhook', [PayMongoController::class, 'registerWebhook'])->middleware(['module:online_payments', 'throttle:10,1'])->name('paymongo.webhook.register');
        Route::post('/settings/paymongo/test-payment', [PayMongoController::class, 'testPayment'])->middleware(['module:online_payments', 'throttle:10,1'])->name('paymongo.test-payment');
        Route::get('/settings/paypal', [PayPalController::class, 'edit'])->middleware('module:online_payments')->name('paypal.edit');
        Route::post('/settings/paypal', [PayPalController::class, 'update'])->middleware(['module:online_payments', 'throttle:30,1'])->name('paypal.update');
        Route::post('/settings/paypal/test', [PayPalController::class, 'test'])->middleware(['module:online_payments', 'throttle:10,1'])->name('paypal.test');
        Route::post('/settings/paypal/webhook', [PayPalController::class, 'registerWebhook'])->middleware(['module:online_payments', 'throttle:10,1'])->name('paypal.webhook.register');
        Route::post('/settings/payment-confirmation', [OnlinePaymentController::class, 'saveConfirmation'])->middleware(['module:online_payments', 'throttle:30,1'])->name('payments.confirmation');
        Route::get('/setup-preset/export', [SetupPresetController::class, 'export'])->middleware('throttle:20,1')->name('setup.preset.export');
        Route::post('/setup-preset/preview', [SetupPresetController::class, 'preview'])->middleware('throttle:10,1')->name('setup.preset.preview');
        Route::post('/setup-preset/apply', [SetupPresetController::class, 'apply'])->middleware('throttle:10,1')->name('setup.preset.apply');
        Route::middleware('throttle:20,1')->prefix('saved-presets')->name('presets.')->group(function () {
            Route::post('/', [SetupPresetController::class, 'saveNamed'])->name('store');
            Route::put('/{preset}', [SetupPresetController::class, 'rename'])->name('rename');
            Route::delete('/{preset}', [SetupPresetController::class, 'destroy'])->name('destroy');
            Route::get('/{preset}/download', [SetupPresetController::class, 'download'])->name('download');
            Route::post('/{preset}/load', [SetupPresetController::class, 'load'])->name('load');
        });
        Route::post('/setup-preset/cancel', [SetupPresetController::class, 'cancel'])->middleware('throttle:30,1')->name('setup.preset.cancel');
        Route::get('/setup-wizard/{step?}', [SetupWizardController::class, 'show'])->name('setup.wizard');
        Route::post('/setup-wizard/run-again', [SetupWizardController::class, 'rerun'])->middleware('throttle:10,1')->name('setup.rerun');
        Route::post('/setup-wizard/finish', [SetupWizardController::class, 'finish'])->middleware('throttle:10,1')->name('setup.finish');
        Route::post('/setup-wizard/{step}/draft', [SetupWizardController::class, 'draft'])->middleware('throttle:60,1')->name('setup.draft');
        Route::delete('/setup-wizard/{step}/draft', [SetupWizardController::class, 'discardDraft'])->middleware('throttle:60,1')->name('setup.draft.discard');
        Route::post('/setup-wizard/staff/{user}/reset', [SetupWizardController::class, 'resetPassword'])->middleware('throttle:10,1')->name('setup.reset');
        Route::post('/setup-wizard/{step}', [SetupWizardController::class, 'save'])->middleware('throttle:60,1')->name('setup.save');
        Route::get('/settings', [AdminController::class, 'settings'])->name('settings.edit');
        Route::put('/settings', [AdminController::class, 'saveSettings'])->name('settings.update');
        Route::get('/settings/email-preview', fn () => new SignInCodeMail('482915', explode(' ', auth()->user()->name)[0]))->middleware('needs:email_notifications')->name('settings.email-preview');
        Route::post('/settings/test-email', [AdminController::class, 'testEmail'])->middleware(['needs:email_notifications', 'throttle:5,1'])->name('settings.test-email');
        Route::get('/audit', [AdminController::class, 'audit'])->name('audit');
        Route::get('/go-online', [HelpController::class, 'goOnline'])->name('help.go-online');
        Route::get('/backups', [AdminController::class, 'backups'])->name('backups.index');
        Route::post('/backups', [AdminController::class, 'runBackup'])->middleware('throttle:5,1')->name('backups.run');
        Route::get('/backups/{backup}', [AdminController::class, 'downloadBackup'])->middleware('throttle:20,1')->name('backups.download');
        Route::delete('/backups/{backup}', [AdminController::class, 'deleteBackup'])->name('backups.destroy');
        Route::get('/database-health', [DbHealthController::class, 'index'])->name('db-health.index');
        Route::post('/database-health/check', [DbHealthController::class, 'check'])->middleware('throttle:5,1')->name('db-health.check');
        Route::post('/database-health/archive/{schoolYear}', [DbHealthController::class, 'archive'])->middleware('throttle:5,1')->name('db-health.archive');
        Route::post('/database-health/restore/{run}', [DbHealthController::class, 'restore'])->middleware('throttle:5,1')->name('db-health.restore');
    });

    // Phase 12: bulk import wizard (each type also checks its own roles)
    Route::middleware('role:admin,registrar,hr')->prefix('imports')->name('imports.')->group(function () {
        Route::get('/', [ImportController::class, 'index'])->name('index');
        Route::get('/template/{type}', [ImportController::class, 'template'])->whereIn('type', ['students', 'staff', 'sections', 'subjects'])->name('template');
        Route::post('/', [ImportController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/{batch}', [ImportController::class, 'show'])->name('show');
        Route::post('/{batch}/map', [ImportController::class, 'map'])->middleware('throttle:30,1')->name('map');
        Route::post('/{batch}/remap', [ImportController::class, 'remap'])->middleware('throttle:30,1')->name('remap');
        Route::post('/{batch}/commit', [ImportController::class, 'commit'])->middleware('throttle:10,1')->name('commit');
        Route::post('/{batch}/rollback', [ImportController::class, 'rollback'])->middleware('throttle:10,1')->name('rollback');
        Route::delete('/{batch}', [ImportController::class, 'destroy'])->middleware('throttle:30,1')->name('destroy');
    });

    // Simple record screens (each resource checks its own roles)
    // Tertiary division (404 unless the school runs a college division).
    Route::middleware('role:admin')->prefix('college')->name('college.')->group(function () {
        Route::get('/settings', [CollegeController::class, 'settings'])->name('settings');
        Route::post('/settings', [CollegeController::class, 'saveSettings'])->middleware('throttle:30,1')->name('settings.save');
    });
    Route::middleware('role:admin,registrar,dean')->prefix('college')->name('college.')->group(function () {
        Route::get('/curricula/{curriculum}/builder', [CollegeController::class, 'builder'])->name('builder');
        Route::post('/curricula/{curriculum}/builder', [CollegeController::class, 'saveBuilder'])->middleware('throttle:60,1')->name('builder.save');
        Route::get('/students', [CollegeController::class, 'students'])->name('students');
        Route::post('/enrollments/{enrollment}/program', [CollegeController::class, 'saveProgram'])->middleware('throttle:60,1')->name('enrollment.program');
        Route::post('/enrollments/{enrollment}/enlist', [CollegeController::class, 'enlist'])->middleware('throttle:60,1')->name('enrollment.enlist');
        Route::delete('/enrollments/{enrollment}/enlist/{enlistment}', [CollegeController::class, 'drop'])->middleware('throttle:60,1')->name('enrollment.drop');
        Route::post('/enrollments/{enrollment}/grades', [CollegeController::class, 'grades'])->middleware('throttle:60,1')->name('enrollment.grades');
        Route::get('/offerings', [CourseOfferingController::class, 'index'])->name('offerings');
        Route::post('/offerings', [CourseOfferingController::class, 'store'])->middleware('throttle:60,1')->name('offerings.store');
        Route::delete('/offerings/{offering}', [CourseOfferingController::class, 'destroy'])->middleware('throttle:60,1')->name('offerings.destroy');
        Route::post('/offerings/generate', [CourseOfferingController::class, 'generate'])->middleware('throttle:20,1')->name('offerings.generate');
        Route::post('/enrollments/{enrollment}/assess', [CollegeController::class, 'assess'])->middleware('throttle:30,1')->name('enrollment.assess');
    });
    // A program adviser (often a teacher) approves class choices too; the controller checks who may approve which step.
    Route::middleware('role:admin,registrar,dean,teacher')->prefix('college')->name('college.')->group(function () {
        Route::get('/enrollments/{enrollment}', [CollegeController::class, 'enrollment'])->name('enrollment');
        Route::post('/enrollments/{enrollment}/enlist/{enlistment}/approve', [CollegeController::class, 'approve'])->middleware('throttle:60,1')->name('enrollment.approve');
    });

    // Phase 12: trash and undo, early-warning digest, system health.
    Route::get('/trash', [TrashController::class, 'index'])->name('trash.index');
    Route::post('/trash/undo', [TrashController::class, 'undo'])->middleware('throttle:30,1')->name('trash.undo');
    Route::post('/trash/{type}/{id}/restore', [TrashController::class, 'restore'])->whereNumber('id')->middleware('throttle:60,1')->name('trash.restore');
    Route::delete('/trash/{type}/{id}', [TrashController::class, 'destroy'])->whereNumber('id')->middleware('throttle:60,1')->name('trash.destroy');
    Route::get('/early-warnings', [EarlyWarningController::class, 'index'])->middleware('role:admin,principal,guidance,teacher')->name('early-warning.index');
    Route::post('/early-warnings/settings', [EarlyWarningController::class, 'settings'])->middleware(['role:admin', 'throttle:30,1'])->name('early-warning.settings');
    Route::get('/system-health', [SystemHealthController::class, 'index'])->middleware('role:admin')->name('system-health.index');
    Route::post('/system-health/start/{worker}', [SystemHealthController::class, 'start'])->whereIn('worker', ['scheduler', 'queue', 'reverb'])->middleware(['role:admin', 'throttle:6,1'])->name('system-health.start');
    Route::post('/system-health/backup', [SystemHealthController::class, 'backup'])->middleware(['role:admin', 'throttle:3,1'])->name('system-health.backup');

    Route::get('/manage/{resource}', [CrudController::class, 'index'])->name('crud.index');
    Route::get('/manage/{resource}/create', [CrudController::class, 'create'])->name('crud.create');
    Route::post('/manage/{resource}', [CrudController::class, 'store'])->name('crud.store');
    Route::get('/manage/{resource}/{id}/edit', [CrudController::class, 'edit'])->name('crud.edit');
    Route::put('/manage/{resource}/{id}', [CrudController::class, 'update'])->name('crud.update');
    Route::delete('/manage/{resource}/{id}', [CrudController::class, 'destroy'])->name('crud.destroy');
    Route::post('/manage/{resource}/bulk-delete', [CrudController::class, 'bulkDestroy'])->name('crud.bulk-destroy');
});

// Dev only: compare three type directions (404 outside APP_ENV=local).
Route::get('/dev/theme-preview', [ThemePreviewController::class, 'show'])->name('dev.theme-preview');

// Unknown URLs: run through the web group (session + SetLocale) so the 404 page uses the person's language.
Route::fallback(fn () => abort(404));
