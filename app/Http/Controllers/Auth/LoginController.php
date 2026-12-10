<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = Str::lower($credentials['email']);
        $throttleKey = $email.'|'.$request->ip();
        // Segundo limite só por e-mail, mais folgado: com o CRM público, quem troca de IP não ganha tentativas sem fim.
        $accountKey = 'login-account|'.$email;

        foreach ([$throttleKey => 5, $accountKey => 30] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'email' => 'Muitas tentativas. Tente de novo em '.RateLimiter::availableIn($key).' segundos.',
                ]);
            }
        }

        // No Postgres a busca diferencia maiúsculas (no MariaDB não): compara tudo em minúsculas.
        $byEmail = fn ($query) => $query->whereRaw('lower(email) = ?', [$email]);

        if (! Auth::attempt([$byEmail, 'password' => $credentials['password']], $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);
            RateLimiter::hit($accountKey, 900);

            throw ValidationException::withMessages(['email' => 'E-mail ou senha inválidos.']);
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($accountKey);
        $request->session()->regenerate();

        return redirect()->intended(route('painel.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
