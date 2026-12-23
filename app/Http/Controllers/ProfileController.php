<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Services\StudentDashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** "Profile": account details (from the main system, read-only), contact number (editable) and password change. */
class ProfileController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->isStudent()) {
            return view('student.profile', [
                'user' => $user,
                'summary' => app(StudentDashboardService::class)->data($user), // same numbers as the dashboard
                'classes' => $user->classGroups()->with('course', 'lecturer:id,name')->get()
                    ->sortBy(fn ($g) => $g->course->code . $g->group_code)
                    ->map(fn ($g) => [
                        'course' => $g->course->name,
                        'code' => $g->course->code . ' ' . $g->group_code,
                        'type' => ucfirst($g->type),
                        'lecturer' => $g->lecturer?->name,
                    ])->values()->all(),
            ]);
        }

        return view('lecturer.profile', ['user' => $user, 'teaching' => $this->teaching($user)]);
    }

    /** Only the contact number can be changed here; everything else comes from the main system. */
    public function updateContact(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9\s\-]{6,18}$/'],
        ], [
            'phone.regex' => 'Enter a valid phone number, e.g. +60 12-345 6789.',
        ]);

        $request->user()->update(['phone' => $data['phone'] ? trim($data['phone']) : null]);

        return redirect()->route('profile.show')->with('status', 'Contact number updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password',
                Password::min(8)->mixedCase()->numbers()->symbols()],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.different' => 'Your new password must be different from your current password.',
            'password.confirmed' => "The new passwords don't match.",
        ]);

        $user = $request->user();
        $user->update(['password' => $request->input('password'), 'password_changed_at' => now()]);

        // Sign this account out everywhere else (other browsers / devices)
        $signedOut = 0;
        if (config('session.driver') === 'database') {
            $others = DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId());

            // Remember why those browsers were signed out, so their login page can say so
            foreach ((clone $others)->pluck('id') as $sessionId) {
                Cache::put("signed_out_reason:{$sessionId}", 'password_changed', now()->addDay());
            }
            $signedOut = $others->delete();
        }
        $request->session()->regenerate();

        return redirect()->route('profile.show')->with('password_status', 'Password updated.'
            . ($signedOut ? " You were signed out on {$signedOut} other " . ($signedOut === 1 ? 'device' : 'devices') . '.' : ''));
    }

    /** Lecturer: class groups taught this semester and a short teaching summary. */
    private function teaching($lecturer): array
    {
        $groups = $lecturer->classGroupsTaught()->with('course')->withCount('students')->get()
            ->sortBy(fn ($g) => $g->course->code . $g->group_code)->values();

        $held = ClassSession::whereIn('class_group_id', $groups->pluck('id'))
            ->whereIn('status', ['open', 'closed'])
            ->get(['id', 'class_group_id']);

        $records = AttendanceRecord::whereIn('class_session_id', $held->pluck('id'))
            ->selectRaw('class_session_id, status, count(*) as total')
            ->groupBy('class_session_id', 'status')
            ->get();

        // Same rule as everywhere else: counted present ÷ (enrolled − excused) over held sessions
        $present = $records->whereIn('status', AttendanceRecord::COUNTED_AS_PRESENT)->sum('total');
        $excused = $records->where('status', AttendanceRecord::EXCUSED)->sum('total');
        $seats = $held->sum(fn ($s) => $groups->firstWhere('id', $s->class_group_id)->students_count);
        $counted = $seats - $excused;

        $uniqueStudents = DB::table('class_group_student')
            ->whereIn('class_group_id', $groups->pluck('id'))
            ->distinct()->count('student_id');

        return [
            'groups' => $groups->map(fn ($g) => [
                'course' => $g->course->name,
                'code' => $g->course->code . ' ' . $g->group_code,
                'type' => ucfirst($g->type),
                'students' => $g->students_count,
                'sessions' => $held->where('class_group_id', $g->id)->count(),
            ])->all(),
            'courseCount' => $groups->pluck('course_id')->unique()->count(),
            'groupCount' => $groups->count(),
            'students' => $uniqueStudents,
            'sessionsHeld' => $held->count(),
            'avgRate' => $counted > 0 ? (int) round($present / $counted * 100) : null,
        ];
    }
}
