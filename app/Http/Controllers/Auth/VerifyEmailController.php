<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified.
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        $utilisateur = $request->user();

        if ($utilisateur === null || $utilisateur->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
        }

        // `User` declare MustVerifyEmail depuis le 9 decembre 2026 : la
        // porte publique doit prouver son adresse (elle recoit les
        // courriels de securite). Aucune route ne porte le middleware
        // `verified` : le compte joue sans attendre, la verification est
        // une preuve, pas une barriere.
        if ($utilisateur->markEmailAsVerified()) {
            event(new Verified($utilisateur));
        }

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }
}
