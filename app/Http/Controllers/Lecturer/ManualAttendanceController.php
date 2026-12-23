<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\ReviewAction;
use App\Models\User;
use App\Services\ManualAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManualAttendanceController extends Controller
{
    public function store(Request $request, ClassSession $classSession, ManualAttendanceService $manual): RedirectResponse
    {
        abort_unless((int) $classSession->classGroup->lecturer_id === (int) $request->user()->id, 403);

        $action = $request->input('action');
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'action' => ['required', Rule::in(array_keys(ManualAttendanceService::STATUS))],
            'reason' => ['required', Rule::in(array_keys(ManualAttendanceService::REASONS[$action] ?? []))],
            'note' => [Rule::requiredIf($request->input('reason') === 'other'), 'nullable', 'string', 'max:300'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], [
            'reason.required' => 'Please choose a reason.',
            'reason.in' => 'Please choose a reason.',
            'note.required' => 'Please describe the reason.',
            'evidence.mimes' => 'Evidence must be a JPG, PNG or PDF file.',
            'evidence.max' => 'Evidence file must be 5 MB or smaller.',
        ]);

        // Only students enrolled in this class group
        $student = $classSession->classGroup->students()->whereKey($data['student_id'])->first();
        abort_unless($student instanceof User, 404);

        $manual->record(
            $classSession, $student, $request->user(),
            $data['action'], $data['reason'], $data['note'] ?? null, $request->file('evidence'),
        );

        return redirect()->route('lecturer.sessions.roster', $classSession)
            ->with('status', ManualAttendanceService::ACTION_LABEL[$data['action']] . ": {$student->name} ({$student->id_number}).");
    }

    /** Shows an evidence file (image/PDF) — only to the lecturer who teaches that class. */
    public function evidence(Request $request, ReviewAction $reviewAction): StreamedResponse
    {
        $reviewAction->loadMissing('attendanceRecord.classSession.classGroup');
        $group = $reviewAction->attendanceRecord?->classSession?->classGroup;
        abort_unless($group && (int) $group->lecturer_id === (int) $request->user()->id, 403);
        abort_unless($reviewAction->attachment_path && Storage::disk('local')->exists($reviewAction->attachment_path), 404);

        return Storage::disk('local')->response(
            $reviewAction->attachment_path,
            $reviewAction->attachment_name,
            ['Content-Type' => $reviewAction->attachment_mime ?? 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff'],
            'inline',
        );
    }
}
