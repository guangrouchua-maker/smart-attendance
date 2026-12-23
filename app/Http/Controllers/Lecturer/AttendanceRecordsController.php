<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\AttendanceRecordsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Attendance records" (by session / by student) and the per-session roster. */
class AttendanceRecordsController extends Controller
{
    public function __construct(private AttendanceRecordsService $records)
    {
    }

    public function index(Request $request): View
    {
        return view('lecturer.records', ['data' => $this->records->overview($request->user())]);
    }

    /** Check-in history of one student in one of the lecturer's class groups (loaded when a student is opened). */
    public function student(Request $request, ClassGroup $classGroup, User $student): JsonResponse
    {
        abort_unless((int) $classGroup->lecturer_id === (int) $request->user()->id, 403);
        abort_unless($classGroup->students()->whereKey($student->id)->exists(), 404);

        return response()->json(['checkins' => $this->records->studentCheckins($classGroup, $student)]);
    }

    /** Session roster: every enrolled student and their result for this session. */
    public function roster(Request $request, ClassSession $classSession): View
    {
        abort_unless((int) $classSession->classGroup->lecturer_id === (int) $request->user()->id, 403);
        $classSession->closeIfExpired();
        $classSession->load('classGroup.course');

        return view('lecturer.sessions.roster', [
            'session' => $classSession,
            'roster' => $this->records->roster($classSession),
        ]);
    }
}
