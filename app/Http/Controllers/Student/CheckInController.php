<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\AttendanceVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Student check-in: scan QR -> allow location -> verify -> result. */
class CheckInController extends Controller
{
    /** Name of the long-lived cookie that identifies this browser/device. */
    private const DEVICE_COOKIE = 'sa_device';

    public function __construct(private AttendanceVerificationService $verifier)
    {
    }

    /** The scan page. */
    public function show(Request $request): View
    {
        $this->ensureDeviceCookie($request);

        $ticket = $request->filled('t')
            ? $this->verifier->issueScanTicket($request->user(), (string) $request->query('t'))
            : null;

        return view('student.scan', ['ticket' => $ticket]);
    }

    /** In-app scanner read a QR code: record the scan time and return a ticket. */
    public function scan(Request $request): JsonResponse
    {
        $data = $request->validate(['qr' => ['required', 'string', 'max:500']]);

        // The QR holds a link like https://.../student/check-in?t=TOKEN; accept a bare token too
        parse_str((string) parse_url($data['qr'], PHP_URL_QUERY), $query);
        $token = $query['t'] ?? $data['qr'];

        return response()->json(['ticket' => $this->verifier->issueScanTicket($request->user(), $token)]);
    }

    /** Final step: run the verification checks and record (or reject) the attendance. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ticket' => ['required', 'string'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ]);

        $result = $this->verifier->verify(
            $request->user(),
            $data['ticket'],
            isset($data['latitude']) ? (float) $data['latitude'] : null,
            isset($data['longitude']) ? (float) $data['longitude'] : null,
            isset($data['accuracy']) ? (float) $data['accuracy'] : null,
            [
                'ip' => $request->ip(),
                'browser_device_token' => $this->deviceFingerprint($request),
                'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            ],
        );

        if (! $result['accepted']) {
            return response()->json([
                'accepted' => false,
                'reason' => $result['reason'],
                'message' => $result['message'],
            ]);
        }

        // Students always see a plain "recorded" result — never whether it was flagged
        $session = $result['session'];
        $group = $session->classGroup;

        return response()->json([
            'accepted' => true,
            'course' => $group->course->name,
            'class' => $group->course->code . ' ' . $group->group_code,
            'venue' => $session->venue,
            'session_time' => $session->starts_at->format('g:i A') . ' – ' . $session->ends_at->format('g:i A'),
            'checked_in_at' => $result['record']->scanned_at->format('g:i A'),
        ]);
    }

    /** Gives this browser a random, permanent device ID (stored in an encrypted cookie). */
    private function ensureDeviceCookie(Request $request): void
    {
        if (! $request->cookie(self::DEVICE_COOKIE)) {
            Cookie::queue(self::DEVICE_COOKIE, (string) Str::uuid(), 60 * 24 * 365 * 5);
        }
    }

    private function deviceFingerprint(Request $request): string
    {
        $deviceId = $request->cookie(self::DEVICE_COOKIE) ?: 'no-device-cookie:' . $request->userAgent();

        return hash('sha256', $deviceId);
    }
}
