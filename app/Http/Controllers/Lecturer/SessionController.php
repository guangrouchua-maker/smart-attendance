<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\Venue;
use App\Services\NotificationService;
use App\Services\QrTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Lecturer side of attendance sessions: list, create/open, live QR monitor, end. */
class SessionController extends Controller
{
    public function __construct(private QrTokenService $qr)
    {
    }

    /** List of the lecturer's active, upcoming and recent sessions. */
    public function index(Request $request): View
    {
        $groupIds = $request->user()->classGroupsTaught()->pluck('id');

        // Close any open session whose end time has already passed
        ClassSession::whereIn('class_group_id', $groupIds)
            ->where('status', 'open')
            ->where('ends_at', '<=', now())
            ->update(['status' => 'closed', 'closed_at' => DB::raw('ends_at')]);

        $base = fn () => ClassSession::with('classGroup.course')->whereIn('class_group_id', $groupIds);

        // Upcoming timetabled classes are shown one week at a time (?week=0 this week, 1 next week, …)
        $week = min(52, max(0, (int) $request->query('week', 0)));
        $weekStart = now()->startOfWeek()->addWeeks($week);
        $weekEnd = $weekStart->copy()->endOfWeek();
        $upcomingBase = fn () => $base()->whereIn('status', ['scheduled', 'cancelled'])->where('ends_at', '>', now());

        return view('lecturer.sessions.index', [
            'week' => $week,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'hasLaterWeeks' => $upcomingBase()->where('starts_at', '>', $weekEnd)->exists(),
            'nextUpcoming' => $upcomingBase()->where('starts_at', '>', $weekEnd)->orderBy('starts_at')->first(),
            'active' => $base()->where('status', 'open')->withCount('attendanceRecords')->orderBy('starts_at')->get(),
            'upcoming' => $upcomingBase()
                ->whereBetween('starts_at', [$weekStart, $weekEnd])
                ->orderBy('starts_at')->get(),
            'recent' => $base()->where('status', 'closed')
                ->withCount('attendanceRecords')
                ->orderByDesc('starts_at')->limit(10)->get(),
        ]);
    }

    /** "Create attendance session" form. */
    public function create(Request $request): View
    {
        $groups = $request->user()->classGroupsTaught()
            ->with('course')
            ->withCount('students')
            ->get()
            ->sortBy(fn ($g) => $g->course->code . $g->group_code)
            ->values();

        // For each class, the saved venue it used most recently (pre-selected on the form)
        $lastVenueByGroup = ClassSession::whereIn('class_group_id', $groups->pluck('id'))
            ->whereNotNull('venue_id')
            ->orderBy('starts_at')
            ->pluck('venue_id', 'class_group_id');

        return view('lecturer.sessions.create', [
            'groups' => $groups,
            'venues' => $request->user()->venues()->orderBy('name')->get(),
            'lastVenueByGroup' => $lastVenueByGroup,
            'radiusOptions' => config('attendance.radius_options'),
            'refreshOptions' => config('attendance.qr_refresh_options'),
        ]);
    }

    /** Saves the new session and opens it immediately ("Create & show QR"). */
    public function store(Request $request): RedirectResponse
    {
        $groupIds = $request->user()->classGroupsTaught()->pluck('id')->all();

        $data = $request->validate([
            'class_group_id' => ['required', Rule::in($groupIds)],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
        ] + $this->settingsRules($request), [
            'class_group_id.required' => 'Please select a class.',
            'end_time.different' => 'The end time must be different from the start time.',
        ] + $this->settingsMessages());

        $startsAt = Carbon::createFromFormat('Y-m-d H:i', "{$data['date']} {$data['start_time']}");
        $endsAt = Carbon::createFromFormat('Y-m-d H:i', "{$data['date']} {$data['end_time']}");

        // A class that runs past midnight (e.g. 11:30 PM – 1:30 AM) ends on the next day
        if ($endsAt->lte($startsAt)) {
            $endsAt->addDay();
        }
        $maxHours = (int) config('attendance.max_session_hours', 6);
        if ($startsAt->diffInMinutes($endsAt) > $maxHours * 60) {
            return back()->withInput()->withErrors([
                'end_time' => "A session can't be longer than {$maxHours} hours. Check the start and end times.",
            ]);
        }

        if ($endsAt->isPast()) {
            return back()->withInput()->withErrors([
                'end_time' => 'This class has already ended. The session opens immediately, so choose a class that is running now or later today.',
            ]);
        }

        // The session opens immediately, so it must be for a class starting now (not hours later)
        $early = (int) config('attendance.start_early_minutes', 15);
        if ($startsAt->gt(now()->addMinutes($early))) {
            return back()->withInput()->withErrors([
                'start_time' => "The session opens as soon as you create it, so the start time can't be more than {$early} minutes from now. Create it when the class is about to start.",
            ]);
        }

        if (ClassSession::where('class_group_id', $data['class_group_id'])->where('status', 'open')->exists()) {
            return back()->withInput()->withErrors([
                'class_group_id' => 'This class already has an open session. End it before starting a new one.',
            ]);
        }

        $session = ClassSession::create($this->settingsFrom($request, $data) + [
            'source' => 'lecturer',
            'class_group_id' => $data['class_group_id'],
            'title' => 'Class - ' . $startsAt->format('d M'),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        app(NotificationService::class)->sessionStarted($session);

        return redirect()->route('lecturer.sessions.show', $session);
    }

    public function edit(Request $request, ClassSession $classSession): View|RedirectResponse
    {
        $this->authorizeOwner($request, $classSession);

        if ($classSession->status !== 'scheduled') {
            return redirect()->route('lecturer.sessions.show', $classSession);
        }

        $classSession->load('classGroup.course');
        $classSession->classGroup->loadCount('students');

        return view('lecturer.sessions.create', [
            'session' => $classSession,
            'canStart' => $this->startProblem($classSession) === null,
            'startProblem' => $this->startProblem($classSession),
            'groups' => collect([$classSession->classGroup]),
            'venues' => $request->user()->venues()->orderBy('name')->get(),
            'lastVenueByGroup' => collect(),
            'radiusOptions' => config('attendance.radius_options'),
            'refreshOptions' => config('attendance.qr_refresh_options'),
        ]);
    }

    /** Saves the settings of a timetabled session and, with action=start, opens it. */
    public function update(Request $request, ClassSession $classSession): RedirectResponse
    {
        $this->authorizeOwner($request, $classSession);

        if ($classSession->status !== 'scheduled') {
            return redirect()->route('lecturer.sessions.show', $classSession);
        }

        $data = $request->validate($this->settingsRules($request) + [
            'action' => ['required', Rule::in(['save', 'start'])],
            'apply_to_upcoming' => ['boolean'],
        ], $this->settingsMessages());

        $settings = $this->settingsFrom($request, $data);
        $classSession->update($settings);

        // Optionally remember these settings for the class's other upcoming timetabled sessions
        $alsoUpdated = 0;
        if ($request->boolean('apply_to_upcoming')) {
            $alsoUpdated = ClassSession::where('class_group_id', $classSession->class_group_id)
                ->where('status', 'scheduled')
                ->where('id', '!=', $classSession->id)
                ->where('starts_at', '>', now())
                ->update($settings);
        }

        if ($data['action'] === 'start') {
            if ($problem = $this->startProblem($classSession)) {
                return back()->withInput()->withErrors(['session' => $problem]);
            }
            $classSession->open();
            app(NotificationService::class)->sessionStarted($classSession);

            return redirect()->route('lecturer.sessions.show', $classSession);
        }

        return redirect()->route('lecturer.sessions.index')->with('status', 'Session settings saved'
            . ($alsoUpdated ? " (also applied to {$alsoUpdated} upcoming " . ($alsoUpdated === 1 ? 'class' : 'classes') . ')' : '') . '.');
    }

    /** Why a scheduled session can't be started right now (null = it can). */
    private function startProblem(ClassSession $session): ?string
    {
        if (! $session->starts_at->isToday()) {
            return 'This class can only be started on the day it is timetabled ('
                . $session->starts_at->format('D, j M') . ').';
        }
        if ($session->ends_at->isPast()) {
            return 'This class has already ended.';
        }
        if (now()->lt($session->opensFrom())) {
            return 'This class starts at ' . $session->starts_at->format('g:i A') . '. You can start the session from '
                . $session->opensFrom()->format('g:i A') . ' (' . config('attendance.start_early_minutes', 15) . ' minutes before).';
        }
        if (ClassSession::where('class_group_id', $session->class_group_id)->where('status', 'open')->exists()) {
            return 'This class already has an open session. End it before starting another.';
        }

        return null;
    }

    /** Validation rules for the venue / radius / QR settings (shared by create and edit). */
    private function settingsRules(Request $request): array
    {
        return [
            // Either a saved venue...
            'venue_id' => ['nullable', Rule::exists('venues', 'id')->where('lecturer_id', $request->user()->id)],
            // ...or a one-off location (optionally saved for next time)
            'venue' => ['required_without:venue_id', 'nullable', 'string', 'max:100'],
            'venue_latitude' => ['required_without:venue_id', 'nullable', 'numeric', 'between:-90,90'],
            'venue_longitude' => ['required_without:venue_id', 'nullable', 'numeric', 'between:-180,180'],
            'save_venue' => ['boolean'],
            'allowed_radius_m' => ['required', Rule::in(config('attendance.radius_options'))],
            'qr_refresh_seconds' => ['required', Rule::in(config('attendance.qr_refresh_options'))],
        ];
    }

    private function settingsMessages(): array
    {
        return [
            'venue_latitude.required_without' => 'Please choose a saved venue or capture the session location.',
            'venue.required_without' => 'Please enter the venue / room name.',
        ];
    }

    /** Venue + rules columns for a session (the session keeps its own copy of the name and coordinates). */
    private function settingsFrom(Request $request, array $data): array
    {
        if (! empty($data['venue_id'])) {
            $venue = Venue::find($data['venue_id']);
        } elseif ($request->boolean('save_venue')) {
            $venue = $request->user()->venues()->updateOrCreate(
                ['name' => $data['venue']],
                ['latitude' => $data['venue_latitude'], 'longitude' => $data['venue_longitude']],
            );
        } else {
            $venue = null; // one-off location
        }

        return [
            'venue_id' => $venue?->id,
            'venue' => $venue?->name ?? $data['venue'],
            'venue_latitude' => $venue?->latitude ?? $data['venue_latitude'],
            'venue_longitude' => $venue?->longitude ?? $data['venue_longitude'],
            'allowed_radius_m' => $data['allowed_radius_m'],
            'qr_refresh_seconds' => $data['qr_refresh_seconds'],
        ];
    }

    /** Deletes a session the lecturer created by mistake. */
    public function destroy(Request $request, ClassSession $classSession): RedirectResponse
    {
        $this->authorizeOwner($request, $classSession);

        if (! $classSession->isLecturerCreated()) {
            return back()->withErrors(['session' => 'Timetabled classes come from the university timetable and can\'t be deleted. Cancel the class instead.']);
        }
        if (! $classSession->canBeDeleted()) {
            return back()->withErrors(['session' => 'This session already has attendance recorded, so it can\'t be deleted.']);
        }

        $label = $classSession->classGroup->course->code . ' ' . $classSession->classGroup->group_code
            . ', ' . $classSession->starts_at->format('j M, g:i A');

        DB::transaction(function () use ($classSession) {
            $classSession->checkinRejections()->delete(); // rejected attempts for this wrong session
            $classSession->delete();                      // QR codes are deleted with it
        });

        return redirect()->route('lecturer.sessions.index')->with('status', "Session deleted ({$label}).");
    }

    /** Cancels a timetabled class (e.g. public holiday) — it stays listed as cancelled and isn't counted anywhere. */
    public function cancel(Request $request, ClassSession $classSession): RedirectResponse
    {
        $this->authorizeOwner($request, $classSession);

        $data = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:255'],
        ], ['cancel_reason.required' => 'Please give a reason for cancelling the class.']);

        if (! $classSession->canBeCancelled()) {
            return back()->withErrors(['session' => 'Only upcoming timetabled classes can be cancelled.']);
        }

        $classSession->update([
            'status' => 'cancelled',
            'cancel_reason' => $data['cancel_reason'],
            'cancelled_at' => now(),
        ]);
        app(NotificationService::class)->sessionCancelled($classSession);

        return redirect()->route('lecturer.sessions.index')->with('status', 'Class cancelled: '
            . $classSession->classGroup->course->code . ' ' . $classSession->classGroup->group_code
            . ', ' . $classSession->starts_at->format('D j M, g:i A') . '.');
    }

    /** Undo a cancellation while the class is still upcoming. */
    public function restore(Request $request, ClassSession $classSession): RedirectResponse
    {
        $this->authorizeOwner($request, $classSession);

        if (! $classSession->canBeRestored()) {
            return back()->withErrors(['session' => 'This class can no longer be restored.']);
        }

        $classSession->update(['status' => 'scheduled', 'cancel_reason' => null, 'cancelled_at' => null]);
        app(NotificationService::class)->sessionRestored($classSession);

        return redirect()->route('lecturer.sessions.index')->with('status', 'Class restored to the timetable.');
    }

    /** Live QR monitor page. */
    public function show(Request $request, ClassSession $classSession): View|RedirectResponse
    {
        $this->authorizeOwner($request, $classSession);
        if ($classSession->status === 'cancelled') {
            return redirect()->route('lecturer.sessions.index')->withErrors(['session' => 'That class was cancelled.']);
        }
        $classSession->closeIfExpired();
        $classSession->load('classGroup.course');

        return view('lecturer.sessions.show', ['session' => $classSession]);
    }

    /** Polled every ~2 seconds by the QR page: current QR code, countdowns, live counts and the latest check-ins. */
    public function live(Request $request, ClassSession $classSession): JsonResponse
    {
        $this->authorizeOwner($request, $classSession);
        $classSession->closeIfExpired();

        $qr = null;
        if ($classSession->isOpen()) {
            $token = $this->qr->current($classSession);
            $qr = [
                'url' => $this->qr->checkInUrl($token),
                'rotates_at' => $this->qr->rotatesAt($token)->getTimestampMs(),
                'refresh_seconds' => $classSession->qr_refresh_seconds,
            ];
        }

        $checkins = $classSession->attendanceRecords()
            ->whereNotNull('scanned_at') // QR check-ins only (not manual entries)
            ->with('student:id,name,id_number')
            ->latest('scanned_at')
            ->limit(8)
            ->get()
            ->map(fn ($r) => [
                'name' => $r->student->name,
                'id_number' => $r->student->id_number,
                'time' => $r->scanned_at->format('g:i:s A'),
                'status' => $r->status,
            ]);

        return response()->json([
            'status' => $classSession->status,
            'server_time' => now()->getTimestampMs(),
            'closes_at' => $classSession->ends_at->getTimestampMs(),
            'qr' => $qr,
            'stats' => $classSession->stats(),
            'checkins' => $checkins,
        ]);
    }

    /** "End session" button. */
    public function end(Request $request, ClassSession $classSession): JsonResponse|RedirectResponse
    {
        $this->authorizeOwner($request, $classSession);

        if ($classSession->isOpen()) {
            $classSession->close();
        }

        return $request->expectsJson()
            ? response()->json(['status' => $classSession->status])
            : redirect()->route('lecturer.sessions.show', $classSession);
    }

    /** Lecturers may only manage sessions of class groups they teach. */
    private function authorizeOwner(Request $request, ClassSession $session): void
    {
        abort_unless((int) $session->classGroup->lecturer_id === (int) $request->user()->id, 403);
    }
}
