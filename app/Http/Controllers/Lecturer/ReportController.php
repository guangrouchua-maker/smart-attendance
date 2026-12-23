<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Attendance reports": filter, preview, download as CSV or print/save as PDF. */
class ReportController extends Controller
{
    public function index(Request $request, ReportService $reports): View
    {
        return view('lecturer.reports', ['data' => $reports->data($request->user())]);
    }
}
