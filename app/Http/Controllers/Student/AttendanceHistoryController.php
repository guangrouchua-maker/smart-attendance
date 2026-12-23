<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\StudentHistoryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Student "Attendance history": every class this semester with its result. */
class AttendanceHistoryController extends Controller
{
    public function index(Request $request, StudentHistoryService $history): View
    {
        return view('student.history', ['data' => $history->data($request->user())]);
    }
}
