<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Rien de tout cela n'appelle l'API : les tarifs viennent d'une
        // grille, les regles d'un Markdown, le prompt condense d'un fichier
        // redige a la main.
        $this->call([
            AiPriceSeeder::class,
            AiModelSeeder::class,
            RulesetSeeder::class,
        ]);

        if (! app()->environment('local')) {
            return;
        }

        // Compte d'amorcage : l'inscription est fermee, il faut bien une
        // premiere porte d'entree pour creer les invitations.
        User::firstOrCreate(
            ['email' => 'admin@jdr.test'],
            [
                'name' => 'Administrateur',
                'password' => 'password',
                'is_admin' => true,
                'email_verified_at' => now(),
            ],
        );

        $this->command?->info('Compte administrateur : admin@jdr.test / password');
    }
}
