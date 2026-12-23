<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SuspiciousAttendanceController extends Controller
{
    public function __construct(private ReviewService $review)
    {
    }

    public function index(Request $request): View
    {
        return view('lecturer.suspicious', ['records' => $this->records($request)]);
    }

    /** Reloaded by the page every minute (and after the review period ends for a record). */
    public function data(Request $request): JsonResponse
    {
        return response()->json(['records' => $this->records($request)]);
    }

    /** Mark as normal / confirm as fraud — one record, a changed decision, or a bulk action. */
    public function decide(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['normal', 'fraud'])],
            'reason' => ['required', 'string', 'max:300'],
            'bulk' => ['boolean'],
        ]);

        $updated = $this->review->decide(
            $request->user(), $data['ids'], $data['action'], $data['reason'], $data['bulk'] ?? false
        );

        return response()->json([
            'records' => $updated->map(fn ($r) => $this->review->toArray($r))->values(),
            'pending' => $this->review->pendingCount($request->user()),
        ]);
    }

    private function records(Request $request): array
    {
        $this->review->autoResolveOverdue();

        return $this->review->recordsFor($request->user())
            ->with(['student', 'classSession.classGroup.course', 'fraudFlags', 'reviewActions.actor'])
            ->orderByRaw("status = 'flagged' desc")
            ->latest('scanned_at')
            ->get()
            ->map(fn ($r) => $this->review->toArray($r))
            ->all();
    }
}
