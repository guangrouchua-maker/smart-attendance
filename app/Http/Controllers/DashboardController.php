<?php

namespace App\Http\Controllers;

use App\Services\LecturerDashboardService;
use App\Services\StudentDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** "/" — send each user to the dashboard for their role. */
    public function redirect(Request $request): RedirectResponse
    {
        return $request->user()->isLecturer()
            ? redirect()->route('lecturer.dashboard')
            : redirect()->route('student.dashboard');
    }

    public function lecturer(Request $request, LecturerDashboardService $dashboard): View
    {
        return view('lecturer.dashboard', [
            'user' => $request->user(),
            'data' => $dashboard->data($request->user()),
        ]);
    }

    /** Live numbers for the lecturer dashboard (polled while a session is active). */
    public function lecturerData(Request $request, LecturerDashboardService $dashboard): JsonResponse
    {
        $data = $dashboard->data($request->user());

        return response()->json([
            'cards' => $data['cards'],
            'activeIds' => array_column($data['active'], 'id'),
            'active' => array_map(fn ($s) => ['id' => $s['id'], 'stats' => $s['stats']], $data['active']),
        ]);
    }

    /** Polled by the student dashboard: a fingerprint of its content, so the page can refresh itself. */
    public function studentVersion(Request $request, StudentDashboardService $dashboard): JsonResponse
    {
        return response()->json(['version' => $dashboard->data($request->user())['version']]);
    }

    public function student(Request $request, StudentDashboardService $dashboard): View
    {
        return view('student.dashboard', [
            'user' => $request->user(),
            'data' => $dashboard->data($request->user()),
        ]);
    }
}
