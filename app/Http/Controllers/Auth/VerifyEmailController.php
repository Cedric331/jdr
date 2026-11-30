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

        // `User` n'annonce pas le contrat MustVerifyEmail — le declarer
        // rendrait la verification d'adresse OBLIGATOIRE, ce que cette
        // application sur invitation ne veut pas. Les methodes existent
        // bien : Authenticatable en porte le trait.
        if ($utilisateur->markEmailAsVerified()) {
            /** @phpstan-ignore argument.type */
            event(new Verified($utilisateur));
        }

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }
}
