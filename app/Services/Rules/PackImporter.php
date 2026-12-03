<?php

declare(strict_types=1);

namespace App\Services\Rules;

use App\Models\RuleSection;
use App\Models\Ruleset;
use App\Services\Ai\TokenEstimator;
use App\Systemes\Registre;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Import d'un PACK de regles : un dossier, mille cinq cents entrees.
 *
 * Deux choses le separent de `RulesImporter`, qui decoupe un document par
 * titres.
 *
 * D'abord, une entree n'est pas un chapitre. C'est un sort, un monstre, un
 * etat, une arme. Rendre les dix mille tokens du chapitre des sorts pour une
 * question sur Boule de feu serait un gachis pur, paye a chaque consultation
 * et relu a chaque aller-retour. Le pack dit ou commence et ou finit chaque
 * entree ; c'est tout le travail de cette classe de l'extraire.
 *
 * Ensuite, tout entre EN UNE FOIS. Si chaque fichier s'importait pour son
 * compte, une partie epinglee verrait les races de la troisieme version et
 * les sorts de la deuxieme, sans que rien ne le signale. Un lot produit donc
 * UNE version, dans UNE transaction : elle naît complete ou elle ne naît pas.
 */
class PackImporter
{
    /** Le fichier qui dit ce que le pack contient. */
    public const INDEX = 'index.json';

    /** Les donnees calculables, celles que le serveur compte. */
    public const DONNEES = '08_donnees_json/fr-FR';

    /** Le prompt condense : ce que le MJ porte en permanence. */
    public const CORE_PROMPT = '00_MJ_LIRE_EN_PREMIER.md';

    public function __construct(
        private readonly TokenEstimator $estimateur,
        private readonly Registre $systemes,
    ) {}

    /**
     * Le meme pack, livre en archive.
     *
     * C'est par la que passe l'import depuis l'administration : on ne
     * televerse pas mille fiches une par une. L'archive est deballee dans un
     * dossier temporaire, lu, puis EFFACE : le contenu vit en base, et
     * garder onze megaoctets de copie a chaque import remplirait le disque
     * pour rien.
     */
    public function importerArchive(
        string $archive,
        string $slug,
        string $label,
        string $systeme,
        bool $publier = true,
        ?string $corePrompt = null,
    ): Ruleset {
        $temporaire = $this->deballer($archive);

        try {
            return $this->importer(
                dossier: $this->racineDuPack($temporaire),
                slug: $slug,
                label: $label,
                systeme: $systeme,
                publier: $publier,
                corePrompt: $corePrompt,
            );
        } finally {
            File::deleteDirectory($temporaire);
        }
    }

    /**
     * @param  string  $dossier  Racine du pack, celle qui porte `index.json`
     */
    public function importer(
        string $dossier,
        string $slug,
        string $label,
        string $systeme,
        bool $publier = true,
        ?string $corePrompt = null,
    ): Ruleset {
        $dossier = rtrim($dossier, '/');

        if (! $this->systemes->connait($systeme)) {
            throw new RuntimeException("Systeme de jeu inconnu : « {$systeme} ».");
        }

        $entrees = $this->lireLIndex($dossier);
        $donnees = $this->lireLesDonnees($dossier);
        $corePrompt = trim($corePrompt ?? $this->lireLeCorePrompt($dossier, $slug));

        if ($corePrompt === '') {
            throw new RuntimeException(
                'Aucun prompt condense : le pack doit porter un '
                .self::CORE_PROMPT.', ou vous devez en fournir un.'
            );
        }

        $precedente = Ruleset::query()
            ->where('slug', $slug)
            ->orderByDesc('version')
            ->first();

        return DB::transaction(function () use (
            $dossier, $entrees, $donnees, $corePrompt, $slug, $label,
            $systeme, $publier, $precedente
        ): Ruleset {
            $ruleset = Ruleset::create([
                'slug' => $slug,
                'systeme' => $systeme,
                'version' => ($precedente?->version ?? 0) + 1,
                'label' => $label,
                'core_prompt' => $corePrompt,
                'core_prompt_tokens' => $this->estimateur->estimer($corePrompt),
                'source_path' => $dossier,
                'source_hash' => hash('sha256', json_encode($entrees) ?: ''),
                'parent_id' => $precedente?->id,
                'published_at' => $publier ? now() : null,
            ]);

            $this->ecrireLesEntrees($ruleset, $dossier, $entrees, $donnees);

            return $ruleset->refresh();
        });
    }

    private function deballer(string $archive): string
    {
        if (! is_file($archive)) {
            throw new RuntimeException("Archive introuvable : {$archive}.");
        }

        $zip = new ZipArchive;

        if ($zip->open($archive) !== true) {
            throw new RuntimeException('Archive illisible : ce n\'est pas un ZIP valide.');
        }

        // Une archive peut porter des chemins qui remontent (`../`) ou
        // absolus : les deballer tels quels ecrirait n'importe ou sur le
        // disque. On verifie AVANT d'extraire quoi que ce soit.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nom = (string) $zip->getNameIndex($i);

            if (str_starts_with($nom, '/') || str_contains($nom, '..')) {
                $zip->close();

                throw new RuntimeException("Archive refusee : chemin suspect « {$nom} ».");
            }
        }

        $temporaire = storage_path('app/packs/'.Str::random(16));
        File::ensureDirectoryExists($temporaire);

        $extrait = $zip->extractTo($temporaire);
        $zip->close();

        if (! $extrait) {
            File::deleteDirectory($temporaire);

            throw new RuntimeException('L\'archive n\'a pas pu etre deballee.');
        }

        return $temporaire;
    }

    /**
     * Le dossier qui porte vraiment `index.json`.
     *
     * Une archive fabriquee depuis le bureau enveloppe presque toujours son
     * contenu dans un dossier a son nom. Refuser pour cela seul obligerait
     * a expliquer comment zipper, et la correction est immediate.
     */
    private function racineDuPack(string $dossier): string
    {
        if (is_file($dossier.'/'.self::INDEX)) {
            return $dossier;
        }

        foreach (File::directories($dossier) as $sous) {
            if (is_file($sous.'/'.self::INDEX)) {
                return $sous;
            }
        }

        return $dossier;
    }

    /**
     * @param  array<int, array<string, mixed>>  $entrees
     * @param  array<string, array<string, mixed>>  $donnees
     */
    private function ecrireLesEntrees(
        Ruleset $ruleset,
        string $dossier,
        array $entrees,
        array $donnees,
    ): void {
        $fichiers = [];
        $compte = [];

        foreach ($entrees as $entree) {
            $compte[$entree['fichier']] = ($compte[$entree['fichier']] ?? 0) + 1;
        }

        // Les autres entrees du meme fichier. Une entree s'arrete la ou
        // commence sa voisine : sans cela, « Barbare » avalait les dix-sept
        // aptitudes de barbare, qui sont deja des entrees a part, et une
        // consultation de classe coutait neuf mille tokens au lieu de mille.
        $voisines = [];

        foreach ($entrees as $entree) {
            $voisines[$entree['fichier']][] = (string) $entree['nom_fr'];
        }

        $cles_calculees = $this->calculerLesCles($entrees, $compte);

        $lignes = [];
        $cles = [];

        foreach ($entrees as $ordre => $entree) {
            $chemin = $dossier.'/'.$entree['fichier'];
            $fichiers[$chemin] ??= is_file($chemin) ? (string) file_get_contents($chemin) : '';

            $cle = $cles_calculees[$ordre];
            $adresse = $entree['categorie'].'/'.$cle;

            // Une cle en double ferait perdre une entree EN SILENCE : la
            // seconde ecraserait la premiere, ou l'index unique ferait
            // echouer tout l'import sans dire laquelle.
            if (isset($cles[$adresse])) {
                throw new RuntimeException(
                    "Deux entrees se disputent l'adresse « {$adresse} » : "
                    ."« {$cles[$adresse]} » et « {$entree['nom_fr']} »."
                );
            }

            $cles[$adresse] = $entree['nom_fr'];

            $contenu = $this->extraire(
                $fichiers[$chemin],
                $entree,
                $compte[$entree['fichier']] > 1,
                $voisines[$entree['fichier']] ?? [],
            );

            $lignes[] = [
                'ruleset_id' => $ruleset->id,
                'categorie' => $entree['categorie'],
                'cle' => $cle,
                'nom_fr' => $entree['nom_fr'],
                'nom_en' => $entree['nom_en'] ?: null,
                // Le slug reste unique DANS la version, comme avant : il
                // porte la categorie, qui est ce qui separe deux entrees de
                // meme cle.
                'slug' => Str::slug($entree['categorie'].'-'.$cle),
                'title' => $entree['nom_fr'],
                'content' => $contenu,
                'donnees' => $this->donneesDe($donnees, $cle, $entree),
                'token_count' => $this->estimateur->estimer($contenu),
                'order' => $ordre,
                'content_hash' => hash('sha256', $contenu),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // Par paquets : mille cinq cents insertions une par une tiennent la
        // transaction ouverte bien plus longtemps, et l'import se fait
        // pendant qu'une table joue peut-etre sur la version precedente.
        foreach (array_chunk($lignes, 200) as $paquet) {
            RuleSection::insert($paquet);
        }
    }

    /**
     * L'enregistrement calculable d'une entree, s'il en existe un.
     *
     * Le pack indexe ses donnees sous la cle d'origine du SRD, qui est le
     * nom anglais en minuscules. Elle coincide avec notre cle quand
     * l'entree a son fichier a elle, et pas quand elle partage un tableau :
     * on essaie donc les deux, plutot que de perdre en silence les armes et
     * l'equipement, qui sont precisement ceux que le serveur aura a
     * calculer.
     *
     * @param  array<string, array<string, mixed>>  $donnees
     * @param  array<string, mixed>  $entree
     */
    private function donneesDe(array $donnees, string $cle, array $entree): ?string
    {
        $enregistrement = $donnees[$cle]
            ?? $donnees[Str::slug((string) ($entree['nom_en'] ?? ''))]
            ?? null;

        return $enregistrement === null ? null : json_encode($enregistrement);
    }

    /**
     * Les adresses stables de toutes les entrees, en deux passes.
     *
     * Une cle doit etre DEVINABLE. Le MJ la cherchera de tete, et une
     * recherche ratee coute le meme prefixe en cache qu'une reussie : il
     * faut qu'il puisse ecrire « blinded » ou « fireball » sans consulter
     * de table. D'ou la premiere passe, qui prend le nom anglais tel quel,
     * et la seconde, qui ne qualifie que ce qui s'entrechoque vraiment.
     *
     * Le nom ANGLAIS et pas le francais : c'est lui qui ne bouge pas. Une
     * traduction revue au prochain import changerait toutes les cles, et
     * les parties epinglees ne s'y retrouveraient plus.
     *
     * @param  array<int, array<string, mixed>>  $entrees
     * @param  array<string, int>  $compte
     * @return array<int, string>
     */
    private function calculerLesCles(array $entrees, array $compte): array
    {
        $candidates = [];
        $occurrences = [];

        foreach ($entrees as $ordre => $entree) {
            // Un fichier qui ne porte qu'une entree lui donne son nom : le
            // pack l'a deja nomme, et ce nom est celui du SRD.
            $candidates[$ordre] = $compte[$entree['fichier']] === 1
                ? $this->sansNumero(pathinfo((string) $entree['fichier'], PATHINFO_FILENAME))
                : Str::slug((string) ($entree['nom_en'] ?: $entree['nom_fr']));

            $occurrences[$entree['categorie'].'/'.$candidates[$ordre]][] = $ordre;
        }

        foreach ($entrees as $ordre => $entree) {
            $adresse = $entree['categorie'].'/'.$candidates[$ordre];

            if (count($occurrences[$adresse]) === 1) {
                continue;
            }

            // Deux entrees de meme nom dans une categorie : « Defense sans
            // armure » existe chez le barbare et chez le moine. Le fichier
            // les separe, et il dit lequel des deux.
            $candidates[$ordre] = mb_substr(
                $this->sansNumero(pathinfo((string) $entree['fichier'], PATHINFO_FILENAME))
                    .'-'.$candidates[$ordre],
                0,
                96,
            );
        }

        return $candidates;
    }

    /**
     * Le nom d'un fichier sans son rang.
     *
     * `06_etats_conditions` devient `etats-conditions` : une renumerotation
     * du pack au prochain import ne doit pas changer l'adresse de quinze
     * etats, ni celle des trente-six chapitres de regles.
     */
    private function sansNumero(string $nom): string
    {
        return Str::slug(preg_replace('/^\d+[_-]/', '', $nom) ?: $nom);
    }

    /**
     * Le texte de CETTE entree, et de rien d'autre.
     *
     * Trois formes dans le pack, et c'est tout : une entree seule dans son
     * fichier, une entree sous son titre, une entree sur une ligne de
     * tableau. Une ligne de tableau est rendue avec son en-tete, sinon ses
     * colonnes ne veulent rien dire.
     *
     * @param  array<string, mixed>  $entree
     * @param  array<int, string>  $voisines  Les autres entrees du meme fichier
     */
    private function extraire(string $document, array $entree, bool $partage, array $voisines): string
    {
        if ($document === '') {
            return '';
        }

        if (! $partage) {
            return trim($document);
        }

        $nom = preg_quote((string) $entree['nom_fr'], '/');

        $autres = array_values(array_filter(
            $voisines,
            static fn (string $v): bool => $v !== $entree['nom_fr'],
        ));

        return $this->sousSonTitre($document, $nom, $autres)
            ?? $this->saLigneDeTableau($document, $nom)
            // Mieux vaut le fichier entier qu'une entree vide : une regle
            // qu'on ne trouve plus est pire qu'une regle trop longue.
            ?? trim($document);
    }

    /**
     * @param  array<int, string>  $autres
     */
    private function sousSonTitre(string $document, string $nom, array $autres = []): ?string
    {
        if (! preg_match('/^(#{1,4}) [^\n]*'.$nom.'[^\n]*$/mu', $document, $trouve, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $niveau = strlen($trouve[1][0]);
        $debut = (int) $trouve[0][1];
        $suite = substr($document, $debut + strlen($trouve[0][0]));

        // Jusqu'au prochain titre de meme rang ou plus haut : les
        // sous-titres appartiennent a l'entree.
        $fin = preg_match('/^#{1,'.$niveau.'} /mu', $suite, $_, PREG_OFFSET_CAPTURE)
            ? (int) $_[0][1]
            : strlen($suite);

        // ... et jusqu'a la voisine la plus proche, quel que soit son rang :
        // ce qui appartient a une autre entree n'appartient pas a celle-ci,
        // et le redire la ferait payer deux fois.
        foreach ($autres as $voisine) {
            if (preg_match(
                '/^#{1,6} [^\n]*'.preg_quote($voisine, '/').'[^\n]*$/mu',
                $suite, $debutVoisine, PREG_OFFSET_CAPTURE,
            )) {
                $fin = min($fin, (int) $debutVoisine[0][1]);
            }
        }

        return trim($trouve[0][0]."\n".substr($suite, 0, $fin));
    }

    private function saLigneDeTableau(string $document, string $nom): ?string
    {
        if (! preg_match('/^\| *'.$nom.' *\|.*$/mu', $document, $trouve, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $lignes = explode("\n", substr($document, 0, (int) $trouve[0][1]));
        $entete = [];

        // L'en-tete est la derniere ligne de separation rencontree, et la
        // ligne de titres juste avant. Sans elles, « 2 po | 1d4 perforant |
        // 1 | Finesse, Legere » ne dit pas de quoi il parle.
        for ($i = count($lignes) - 1; $i >= 0; $i--) {
            if (preg_match('/^\|[\s\-:|]+\|$/', trim($lignes[$i]))) {
                $entete = [trim($lignes[$i - 1] ?? ''), trim($lignes[$i])];

                break;
            }
        }

        return trim(implode("\n", array_filter([...$entete, trim($trouve[0][0])])));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lireLIndex(string $dossier): array
    {
        $chemin = $dossier.'/'.self::INDEX;

        if (! is_file($chemin)) {
            throw new RuntimeException('Pack sans '.self::INDEX." : {$chemin} est introuvable.");
        }

        $entrees = json_decode((string) file_get_contents($chemin), true);

        if (! is_array($entrees) || $entrees === []) {
            throw new RuntimeException(self::INDEX.' est vide ou illisible.');
        }

        foreach ($entrees as $entree) {
            foreach (['categorie', 'nom_fr', 'fichier'] as $champ) {
                if (! isset($entree[$champ]) || trim((string) $entree[$champ]) === '') {
                    throw new RuntimeException(
                        "Une entree de l'index n'a pas de « {$champ} » : "
                        .(json_encode($entree, JSON_UNESCAPED_UNICODE) ?: '?')
                    );
                }
            }
        }

        return array_values($entrees);
    }

    /**
     * Les enregistrements calculables, indexes par leur cle d'origine.
     *
     * Le pack les range par fichier thematique ; ici on les aplatit, parce
     * qu'une entree ne sait pas de quel fichier elle vient, seulement
     * comment elle s'appelle.
     *
     * @return array<string, array<string, mixed>>
     */
    private function lireLesDonnees(string $dossier): array
    {
        $racine = $dossier.'/'.self::DONNEES;

        if (! is_dir($racine)) {
            return [];
        }

        $par_cle = [];

        foreach (glob($racine.'/*.json') ?: [] as $fichier) {
            $contenu = json_decode((string) file_get_contents($fichier), true);

            foreach (is_array($contenu) ? $contenu : [] as $enregistrement) {
                if (is_array($enregistrement) && isset($enregistrement['index'])) {
                    $par_cle[(string) $enregistrement['index']] = $enregistrement;
                }
            }
        }

        return $par_cle;
    }

    private function lireLeCorePrompt(string $dossier, string $slug): string
    {
        foreach ([
            $dossier.'/'.self::CORE_PROMPT,
            base_path("database/data/core-prompt-{$slug}.md"),
        ] as $chemin) {
            if (is_file($chemin)) {
                return (string) file_get_contents($chemin);
            }
        }

        return (string) Ruleset::query()
            ->where('slug', $slug)
            ->orderByDesc('version')
            ->value('core_prompt');
    }
}
