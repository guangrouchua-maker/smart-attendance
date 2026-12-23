<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function showRequestForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:255']], [
            'login.required' => 'Please enter your Student ID / Staff ID.',
        ]);

        $login = trim($data['login']);
        $user = User::where('id_number', strtoupper($login))->orWhere('email', strtolower($login))->first();

        $debugUrl = null;
        if ($user) {
            $tokens = Password::broker()->getRepository();

            // At most one email per minute per account (config: auth.passwords.users.throttle)
            if (! $tokens->recentlyCreatedToken($user)) {
                $token = $tokens->create($user);
                $user->sendPasswordResetNotification($token);

                if (config('app.debug') && config('mail.default') === 'log') {
                    $debugUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);
                }
            }
        }

        // Same answer whether or not the ID exists, so IDs can't be probed
        return redirect()->route('password.request')
            ->with('reset_sent', true)
            ->with('debug_reset_url', $debugUrl);
    }

    public function showResetForm(Request $request, string $token): View
    {
        $email = (string) $request->query('email', '');
        $user = User::where('email', $email)->first();

        return view('auth.reset-password', [
            'token' => $token,
            'email' => $email,
            'idNumber' => $user?->id_number,
            'maskedEmail' => $user ? $this->mask($user->email) : null,
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()->symbols()],
        ], [
            'password.confirmed' => "The new passwords don't match.",
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password, // hashed by the model cast
                    'password_changed_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();

                // Sign the account out everywhere
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                }

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors([
                'password' => $status === Password::INVALID_TOKEN
                    ? 'This reset link is invalid or has expired. Please request a new one.'
                    : 'We couldn\'t reset your password. Please request a new link.',
            ]);
        }

        return redirect()->route('login')->with('status', 'Your password has been reset. Sign in with your new password.');
    }

    /** a*****n@demo.test — enough for the user to recognise their address. */
    private function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $shown = mb_strlen($name) <= 2 ? mb_substr($name, 0, 1) : mb_substr($name, 0, 1) . str_repeat('*', max(1, mb_strlen($name) - 2)) . mb_substr($name, -1);

        return $shown . '@' . $domain;
    }
}
