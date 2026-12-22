<?php

declare(strict_types=1);

namespace Werft\Studio;

use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AccountController
{
    private function firstRun(Request $request): bool
    {
        if (User::query()->exists()) {
            return false;
        }
        abort_unless(in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)
            && ! $request->headers->has('X-Forwarded-For') && ! $request->headers->has('Forwarded'), 403, 'Initialize Werft on loopback first.');

        return true;
    }

    public function index(Request $request): View
    {
        return view('account', ['setup' => $this->firstRun($request)]);
    }

    public function login(Request $request): RedirectResponse
    {
        $setup = $this->firstRun($request);
        $fields = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => $setup ? ['required', 'string', 'min:12', 'max:72', 'confirmed'] : ['required', 'string'],
        ]);
        if ($setup) {
            abort_if(strlen($fields['password']) > 72, 422, 'Password exceeds 72 bytes.');
            $user = new User;
            $user->setAttribute('id', 1);
            $user->setAttribute('email', $fields['email']);
            $user->setAttribute('password', Hash::make($fields['password']));
            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                abort(409);
            }
            Auth::login($user);
        } elseif (! Auth::attempt($fields)) {
            throw ValidationException::withMessages(['email' => 'The credentials did not match.']);
        }
        $request->session()->regenerate();

        return redirect()->route('werft.studio');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
