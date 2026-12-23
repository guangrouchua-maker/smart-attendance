<?php

namespace App\Services;

use App\Models\ClassSession;
use App\Models\QrToken;
use Illuminate\Support\Str;

/** Issues the rotating QR codes for an open class session. */
class QrTokenService
{
    /** Returns the token that should be on screen right now, issuing a new one when due. */
    public function current(ClassSession $session): QrToken
    {
        $early = config('attendance.qr_rotate_early_seconds');
        $latest = $session->qrTokens()->latest('id')->first();

        if ($latest && $latest->expires_at->gt(now()->addSeconds($early))) {
            return $latest;
        }

        return $session->qrTokens()->create([
            'token' => Str::random(20),   // short token = simpler QR pattern, easier to scan from a distance
            'expires_at' => now()->addSeconds($session->qr_refresh_seconds + $early),
        ]);
    }

    /** The link encoded in the QR code; opening it on a phone starts the student check-in. */
    public function checkInUrl(QrToken $token): string
    {
        return url('/student/check-in') . '?t=' . $token->token;
    }

    /** When the screen should switch to the next code. */
    public function rotatesAt(QrToken $token): \Carbon\CarbonInterface
    {
        return $token->expires_at->copy()->subSeconds(config('attendance.qr_rotate_early_seconds'));
    }
}
