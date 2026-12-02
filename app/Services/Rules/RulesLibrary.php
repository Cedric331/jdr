<?php

declare(strict_types=1);

namespace App\Services\Rules;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Le dossier ou vivent les fichiers de regles televerses.
 *
 * Un seul endroit, avec les noms d'origine conserves : c'est ce qui permet
 * de faire le menage a la main sans avoir a deviner ce que contient
 * `a7f3c9.md`. Rien n'est supprime automatiquement, et une version de
 * regles supprimee en base laisse son fichier derriere elle.
 *
 * Le contenu importe vit de toute facon en base, decoupe en sections : ces
 * fichiers sont une archive, pas une dependance. Les perdre ne casse
 * aucune partie.
 */
class RulesLibrary
{
    public const DOSSIER = 'regles';

    /**
     * Range un fichier televerse sans jamais en ecraser un autre.
     *
     * Un nom deja pris recoit un suffixe : `regles.md`, `regles-2.md`,
     * `regles-3.md`. L'alternative habituelle, un nom aleatoire, rendrait
     * le dossier illisible pour qui veut y faire le tri.
     */
    public function ranger(UploadedFile $fichier): string
    {
        $nom = $this->nomDisponible(
            $fichier->getClientOriginalName() ?: 'regles.md',
        );

        $this->disque()->putFileAs(self::DOSSIER, $fichier, $nom);

        return self::DOSSIER.'/'.$nom;
    }

    /**
     * Range un contenu deja lu, sous le meme principe.
     */
    public function rangerContenu(string $contenu, string $nomSouhaite): string
    {
        $nom = $this->nomDisponible($nomSouhaite);

        $this->disque()->put(self::DOSSIER.'/'.$nom, $contenu);

        return self::DOSSIER.'/'.$nom;
    }

    public function lire(string $chemin): ?string
    {
        return $this->disque()->exists($chemin)
            ? $this->disque()->get($chemin)
            : null;
    }

    /**
     * Les fichiers presents, du plus recent au plus ancien.
     *
     * @return array<int, array{chemin: string, nom: string, octets: int, date: int}>
     */
    public function inventaire(): array
    {
        $fichiers = [];

        foreach ($this->disque()->files(self::DOSSIER) as $chemin) {
            $fichiers[] = [
                'chemin' => $chemin,
                'nom' => basename($chemin),
                'octets' => $this->disque()->size($chemin),
                'date' => $this->disque()->lastModified($chemin),
            ];
        }

        usort($fichiers, fn (array $a, array $b) => $b['date'] <=> $a['date']);

        return $fichiers;
    }

    /**
     * Un nom libre dans le dossier, derive de celui d'origine.
     */
    private function nomDisponible(string $souhaite): string
    {
        // Le nom est assaini, extension COMPRISE : un fichier televerse ne
        // doit pas pouvoir sortir du dossier par un `../`, ni porter de
        // caracteres qui compliqueraient le menage.
        $extension = Str::slug(pathinfo($souhaite, PATHINFO_EXTENSION)) ?: 'md';
        $base = Str::slug(pathinfo($souhaite, PATHINFO_FILENAME)) ?: 'regles';

        $nom = "{$base}.{$extension}";
        $suffixe = 2;

        while ($this->disque()->exists(self::DOSSIER.'/'.$nom)) {
            $nom = "{$base}-{$suffixe}.{$extension}";
            $suffixe++;
        }

        return $nom;
    }

    private function disque(): Filesystem
    {
        // Disque local : ces fichiers n'ont rien a faire derriere une URL
        // publique, et l'administration les lit cote serveur.
        return Storage::disk('local');
    }
}
