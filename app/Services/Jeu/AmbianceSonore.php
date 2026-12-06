<?php

declare(strict_types=1);

namespace App\Services\Jeu;

/**
 * La bibliotheque d'ambiances sonores.
 *
 * Des fichiers deposes dans un dossier du serveur, rien de plus : le nom
 * du fichier est le nom de l'ambiance (`taverne.ogg` donne « taverne »).
 * Le MJ recoit la liste dans le schema de cloture et declenche selon la
 * scene ; dossier vide, le champ n'existe pas et ne coute pas un token.
 *
 * Aucun service externe, aucune generation : deposer un son est un geste
 * d'administration de fichiers, pas un deploiement.
 */
class AmbianceSonore
{
    /** Ce que le navigateur sait jouer en boucle, et rien d'autre. */
    private const EXTENSIONS = ['ogg', 'mp3', 'm4a', 'wav'];

    /**
     * Les ambiances disponibles, par leur nom, triees.
     *
     * @return list<string>
     */
    public function catalogue(): array
    {
        $dossier = $this->dossier();

        if (! is_dir($dossier)) {
            return [];
        }

        $noms = [];

        foreach (scandir($dossier) ?: [] as $fichier) {
            $extension = strtolower(pathinfo($fichier, PATHINFO_EXTENSION));
            $nom = pathinfo($fichier, PATHINFO_FILENAME);

            if (in_array($extension, self::EXTENSIONS, true) && $nom !== '') {
                $noms[] = $nom;
            }
        }

        sort($noms);

        return array_values(array_unique($noms));
    }

    /**
     * Le chemin du fichier d'une ambiance, ou null.
     *
     * Le nom vient du navigateur : il n'entre JAMAIS tel quel dans un
     * chemin. On rebalaye le dossier et on compare aux noms qu'il porte
     * vraiment, ce qui ferme la porte aux traversees.
     */
    public function fichier(string $nom): ?string
    {
        if (! in_array($nom, $this->catalogue(), true)) {
            return null;
        }

        foreach (self::EXTENSIONS as $extension) {
            $chemin = $this->dossier().DIRECTORY_SEPARATOR.$nom.'.'.$extension;

            if (is_file($chemin)) {
                return $chemin;
            }
        }

        return null;
    }

    /**
     * Valide ce que le MJ declare : une ambiance du catalogue, ou le
     * silence.
     */
    public function valide(string $nom): bool
    {
        return $nom === 'silence' || in_array($nom, $this->catalogue(), true);
    }

    private function dossier(): string
    {
        return (string) config('jdr.ambiances_dossier');
    }
}
