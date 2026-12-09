<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\BienvenueAuSeuil;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\Courrier\CourrierSortant;
use App\Services\Economie\Bourse;
use App\Services\Invitations\InvitationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Inscription : publique derriere un interrupteur, ou sur invitation.
 *
 * L'inscription publique est une decision du 6 decembre 2026. Elle reste
 * gouvernee par l'administration : interrupteur coupe, les routes ouvertes
 * repondent 404 et on n'entre plus que par un lien, comme avant.
 * L'invitation garde ses deux privileges : elle vaut verification d'email,
 * et elle fait entrer directement dans une partie.
 */
class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly InvitationService $invitations,
    ) {}

    /** La porte publique : elle n'existe que si l'interrupteur le dit. */
    public function createOuvert(): Response
    {
        abort_unless(self::inscriptionOuverte(), 404);

        return Inertia::render('Auth/Register');
    }

    public function storeOuvert(Request $request): RedirectResponse
    {
        abort_unless(self::inscriptionOuverte(), 404);

        // La porte publique ne verifie plus d'office (9 decembre 2026) :
        // personne n'a prouve que l'adresse existe, et elle recevra les
        // courriels de securite. L'evenement Registered fait partir le
        // lien de confirmation ; le compte joue sans attendre, seule la
        // banniere du profil le lui rappelle.
        //
        // Sauf si le transport ne peut rien envoyer : on ne cree pas un
        // compte non verifiable en lui annoncant un courriel qui n'existera
        // pas. Voir CourrierSortant.
        $courrier = CourrierSortant::peutPartir();

        $utilisateur = $this->creerLeCompte(
            $request->validate(self::reglesDuCompte(), self::messagesDuCompte()),
            adresseVerifiee: ! $courrier,
        );

        event(new Registered($utilisateur));

        // Le mot de bienvenue ne part QUE par cette porte : l'invite, lui,
        // vient de recevoir son invitation.
        Mail::to($utilisateur)->queue(new BienvenueAuSeuil(
            prenom: strtok($utilisateur->name, ' ') ?: $utilisateur->name,
            lien: route('parties.index'),
        ));

        Auth::login($utilisateur);

        // Pas de partie a rejoindre : le registre vide fait l'accueil, et
        // son etat vide invite a creer sa premiere table.
        return redirect()
            ->route('parties.index')
            ->with('succes', $courrier
                ? 'Votre compte est créé. Un courriel vous attend pour confirmer votre adresse.'
                : 'Votre compte est créé. Bienvenue à la table.');
    }

    public function create(string $token): Response
    {
        $invitation = $this->invitations->trouverValide($token);

        if ($invitation === null) {
            // 404 plutot que 403 : un jeton invalide ne doit pas confirmer
            // qu'une invitation a existe.
            throw new NotFoundHttpException('Invitation introuvable ou expiree.');
        }

        return Inertia::render('Auth/Register', [
            'token' => $token,
            'email' => $invitation->email,
            'partie' => $invitation->campaign?->only(['title']),
            'parrain' => $invitation->invitedBy?->name,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->invitations->trouverValide($token);

        if ($invitation === null) {
            throw ValidationException::withMessages([
                'email' => 'Cette invitation n\'est plus valable.',
            ]);
        }

        $donnees = $request->validate(self::reglesDuCompte(), self::messagesDuCompte());

        // Une invitation nominative ne sert qu'a la personne visee.
        if ($invitation->email !== null && $invitation->email !== $donnees['email']) {
            throw ValidationException::withMessages([
                'email' => 'Cette invitation est reservee a '.$invitation->email.'.',
            ]);
        }

        // L'invitation vaut verification : le lien est arrive a cette
        // adresse, elle existe et son titulaire l'a ouverte.
        $utilisateur = $this->creerLeCompte($donnees, adresseVerifiee: true);

        $refus = null;

        try {
            $campagne = $this->invitations->accepter($invitation, $utilisateur);
        } catch (RuntimeException $e) {
            // Le compte est cree, et c'est voulu : l'invitation etait
            // valable, c'est la partie qui a commence entre-temps. On ne lui
            // referme pas la porte du site pour autant.
            $campagne = null;
            $refus = $e->getMessage();
        }

        event(new Registered($utilisateur));

        Auth::login($utilisateur);

        if ($campagne !== null) {
            return redirect()->route('parties.show', $campagne);
        }

        return redirect()
            ->route('parties.index')
            ->with('erreur', $refus);
    }

    /**
     * L'etat de la porte publique, lu partout au meme endroit : la route,
     * l'accueil et le pied du formulaire de connexion doivent repondre la
     * meme chose, sinon l'un promet ce que l'autre refuse.
     */
    public static function inscriptionOuverte(): bool
    {
        return AppSetting::actif('inscription_publique', true);
    }

    /**
     * Les memes regles pour les deux portes : un compte est un compte.
     *
     * Les deux cases ne sont pas des formalites : l'acceptation des CGU est
     * ce qui lie le joueur aux regles du site, et la declaration d'age est
     * le seuil du consentement numerique francais (quinze ans). Leurs
     * messages sont rediges, parce que « Le champ cgu doit etre accepte »
     * n'apprend rien a personne.
     *
     * @return array<string, array<int, mixed>>
     */
    private static function reglesDuCompte(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'cgu' => ['accepted'],
            'age_minimum' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function messagesDuCompte(): array
    {
        return [
            'cgu.accepted' => 'Pour créer un compte, acceptez les conditions d\'utilisation et la politique de confidentialité.',
            'age_minimum.accepted' => 'Le jeu est ouvert à partir de quinze ans.',
        ];
    }

    /**
     * @param  array{name: string, email: string, password: string}  $donnees
     */
    private function creerLeCompte(array $donnees, bool $adresseVerifiee): User
    {
        $utilisateur = new User([
            'name' => $donnees['name'],
            'email' => $donnees['email'],
            'password' => $donnees['password'],
        ]);

        // Ces champs ne sont pas assignables en masse, a juste titre :
        // passes a `create()`, ils seraient jetes EN SILENCE. L'invitation
        // vaut verification d'adresse ; la porte publique, elle, doit la
        // prouver par le courriel (9 decembre 2026). Les deux dates
        // d'acceptation sont la preuve de ce que le formulaire a fait
        // cocher : elles se posent ici et ne se modifient jamais.
        $utilisateur->forceFill([
            'email_verified_at' => $adresseVerifiee ? now() : null,
            'cgu_acceptees_at' => now(),
            'age_minimum_declare_at' => now(),
        ])->save();

        // L'essai gratuit : trente tours sur le modele des abonnes, le
        // seul moyen de montrer ce que le produit fait. Credite meme si
        // l'economie est encore eteinte : le jour ou elle s'allume, les
        // comptes existants ont leur essai comme les autres.
        app(Bourse::class)->crediterEssai($utilisateur);

        return $utilisateur;
    }
}
