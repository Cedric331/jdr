<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * La premiere porte d'entree d'une installation neuve.
 *
 * L'inscription est fermee : on n'entre dans le jeu que par un lien
 * d'invitation, et une invitation se fabrique depuis un compte. En
 * production le seeder d'amorcage ne cree rien, a juste titre, un compte
 * par defaut sur une machine joignable depuis Internet etant une porte
 * ouverte. Il faut donc un geste explicite, et c'est celui-ci.
 *
 * Il sert aussi a promouvoir un compte existant, par exemple quand on a
 * cree le sien par une invitation avant de s'apercevoir qu'il n'ouvrait pas
 * l'administration.
 */
class CreerAdminCommand extends Command
{
    protected $signature = 'jdr:creer-admin
                            {--nom= : Nom affiche}
                            {--email= : Adresse de connexion}
                            {--mot-de-passe= : A eviter, il reste dans l historique du shell}';

    protected $description = 'Cree le premier compte administrateur, ou promeut un compte existant';

    public function handle(): int
    {
        $email = (string) ($this->option('email') ?: $this->ask('Adresse de connexion'));

        $existant = User::where('email', $email)->first();

        if ($existant !== null) {
            if (! $this->confirm("Le compte {$email} existe deja. Le passer administrateur ?", true)) {
                return self::FAILURE;
            }

            $existant->forceFill(['is_admin' => true])->save();
            $this->info("{$email} est desormais administrateur.");

            return self::SUCCESS;
        }

        $nom = (string) ($this->option('nom') ?: $this->ask('Nom affiche'));

        // `secret()` n'affiche rien a la frappe. Le mot de passe peut aussi
        // arriver par option, mais il reste alors dans l'historique du shell
        // et dans la liste des processus : a reserver a l'automatisation.
        $motDePasse = (string) ($this->option('mot-de-passe') ?: $this->secret('Mot de passe'));

        $validation = Validator::make(
            ['name' => $nom, 'email' => $email, 'password' => $motDePasse],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                // Huit caracteres est le plancher de Laravel. Ce compte ouvre
                // l'administration et la facture : ce n'est pas l'endroit ou
                // economiser trois caracteres.
                'password' => ['required', 'string', 'min:12'],
            ],
        );

        if ($validation->fails()) {
            foreach ($validation->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        // `is_admin` et `email_verified_at` ne sont PAS remplissables, et c'est
        // voulu : aucun formulaire ne doit pouvoir se donner les droits. Un
        // `create()` les laisserait tomber en silence, et le compte naitrait
        // sans pouvoir ouvrir l'administration.
        $compte = new User;
        $compte->forceFill([
            'name' => $nom,
            'email' => $email,
            'password' => $motDePasse,
            'is_admin' => true,
            // Aucun relais SMTP n'est requis pour jouer : demander une
            // verification par courriel enfermerait dehors le seul compte
            // capable d'inviter.
            'email_verified_at' => now(),
        ])->save();

        $this->info("Compte administrateur cree : {$email}");
        $this->comment('Connectez-vous, puis fabriquez les invitations depuis une partie.');

        return self::SUCCESS;
    }
}
