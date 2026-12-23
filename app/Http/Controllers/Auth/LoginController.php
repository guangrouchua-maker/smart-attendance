<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function showLoginForm(Request $request): View
    {
        // Signed out because the password was changed on another device?
        if (Cache::pull('signed_out_reason:' . $request->session()->getId()) === 'password_changed') {
            $request->session()->now('status',
                'You were signed out because your password was changed on another device. Sign in with your new password.');
        }

        return view('auth.login');
    }

    /** Sign in with Student ID / Staff ID + password. */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'id_number' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $credentials['id_number'] = strtoupper(trim($credentials['id_number']));

        if (! Auth::attempt($credentials)) {   // no "remember me": sessions end on browser close / inactivity
            throw ValidationException::withMessages([
                'id_number' => 'The ID or password you entered is incorrect.',
            ]);
        }

        $request->session()->regenerate(); // prevents session fixation

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirect = redirect()->route('login');

        return $request->input('reason') === 'idle'
            ? $redirect->with('status', 'You were signed out after ' . config('session.lifetime') . ' minutes of inactivity.')
            : $redirect->with('status', 'You have signed out.');
    }

    /** Called by the "Stay signed in" button to refresh the session. */
    public function ping(): \Illuminate\Http\Response
    {
        return response()->noContent();
    }
}
