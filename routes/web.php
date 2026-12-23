<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Lecturer\AttendanceRecordsController;
use App\Http\Controllers\Lecturer\ManualAttendanceController;
use App\Http\Controllers\Lecturer\ReportController;
use App\Http\Controllers\Lecturer\SessionController;
use App\Http\Controllers\Lecturer\SuspiciousAttendanceController;
use App\Http\Controllers\Lecturer\VenueController;
use App\Http\Controllers\Student\AttendanceHistoryController;
use App\Http\Controllers\Student\CheckInController;
use Illuminate\Support\Facades\Route;

// ---- Guests (not logged in) ----
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware('throttle:5,1')   // max 5 login attempts per minute
        ->name('login.attempt');

    // Forgot / reset password (link emailed to the address on file)
    Route::get('/forgot-password', [PasswordResetController::class, 'showRequestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:5,1')
        ->name('password.update');
});

// ---- Logged-in users ----
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/session/ping', [LoginController::class, 'ping'])->name('session.ping');

    // Notifications (bell dropdown + full page)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/summary', [NotificationController::class, 'summary'])->name('notifications.summary');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.readAll');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');

    // Profile (lecturer and student): details from the main system, contact number, password
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile/contact', [ProfileController::class, 'updateContact'])->name('profile.contact');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:5,1')
        ->name('profile.password');

    // Sends each user to the dashboard for their role
    Route::get('/', [DashboardController::class, 'redirect'])->name('dashboard');

    Route::middleware('role:lecturer')->prefix('lecturer')->name('lecturer.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'lecturer'])->name('dashboard');
        Route::get('/dashboard/data', [DashboardController::class, 'lecturerData'])->name('dashboard.data');

        // Attendance sessions
        Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::get('/sessions/create', [SessionController::class, 'create'])->name('sessions.create');
        Route::post('/sessions', [SessionController::class, 'store'])->name('sessions.store');
        Route::get('/sessions/{classSession}', [SessionController::class, 'show'])->name('sessions.show');
        Route::get('/sessions/{classSession}/live', [SessionController::class, 'live'])->name('sessions.live');
        // Timetabled sessions: review/edit the settings, then start (opens the QR page)
        Route::get('/sessions/{classSession}/edit', [SessionController::class, 'edit'])->name('sessions.edit');
        Route::put('/sessions/{classSession}', [SessionController::class, 'update'])->name('sessions.update');
        Route::post('/sessions/{classSession}/end', [SessionController::class, 'end'])->name('sessions.end');
        Route::get('/sessions/{classSession}/roster', [AttendanceRecordsController::class, 'roster'])->name('sessions.roster');
        Route::delete('/sessions/{classSession}', [SessionController::class, 'destroy'])->name('sessions.destroy');
        Route::post('/sessions/{classSession}/cancel', [SessionController::class, 'cancel'])->name('sessions.cancel');
        Route::post('/sessions/{classSession}/restore', [SessionController::class, 'restore'])->name('sessions.restore');

        // Manual attendance (present / excused / absent) from the session roster, and evidence files
        Route::post('/sessions/{classSession}/attendance', [ManualAttendanceController::class, 'store'])->name('sessions.attendance.store');
        Route::get('/attendance-evidence/{reviewAction}', [ManualAttendanceController::class, 'evidence'])->name('attendance.evidence');

        // Saved venues
        Route::get('/venues', [VenueController::class, 'index'])->name('venues.index');
        Route::post('/venues', [VenueController::class, 'store'])->name('venues.store');
        Route::put('/venues/{venue}', [VenueController::class, 'update'])->name('venues.update');
        Route::delete('/venues/{venue}', [VenueController::class, 'destroy'])->name('venues.destroy');

        // Attendance records
        Route::get('/records', [AttendanceRecordsController::class, 'index'])->name('records.index');
        Route::get('/records/groups/{classGroup}/students/{student}', [AttendanceRecordsController::class, 'student'])->name('records.student');

        // Attendance reports
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

        // Suspicious attendance review
        Route::get('/suspicious', [SuspiciousAttendanceController::class, 'index'])->name('suspicious.index');
        Route::get('/suspicious/data', [SuspiciousAttendanceController::class, 'data'])->name('suspicious.data');
        Route::post('/suspicious/decide', [SuspiciousAttendanceController::class, 'decide'])->name('suspicious.decide');
    });

    Route::middleware('role:student')->prefix('student')->name('student.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'student'])->name('dashboard');
        Route::get('/dashboard/version', [DashboardController::class, 'studentVersion'])->name('dashboard.version');
        Route::get('/history', [AttendanceHistoryController::class, 'index'])->name('history');

        // Check-in (the QR code links to /student/check-in?t=...)
        Route::get('/scan', [CheckInController::class, 'show'])->name('scan');
        Route::get('/check-in', [CheckInController::class, 'show'])->name('checkin');
        Route::post('/check-in/scan', [CheckInController::class, 'scan'])->name('checkin.scan');
        Route::post('/check-in', [CheckInController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('checkin.store');
    });
});
