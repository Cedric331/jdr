<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\AuthorType;
use App\Enums\CampaignStatus;
use App\Enums\CharacterKind;
use App\Enums\ImageStatus;
use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\ChronicleEntry;
use App\Models\Message;
use Illuminate\Support\Facades\Storage;

/**
 * Le livre de la campagne : relier ce qui a ete joue.
 *
 * Une campagne finie, ce sont des dizaines de milliers de mots que la
 * table a payes et aimes, et qui dorment en base. Ce service les range en
 * chapitres, une scene chacun, pour la page d'impression : narrations du
 * MJ avec leurs repliques, actions des joueurs en retrait, illustrations
 * a leur place dans le recit.
 *
 * Le livre est l'histoire PARTAGEE : seul le canal public y entre. Les
 * messages prives et le hors-jeu n'appartiennent pas au recit, et un
 * livre se prete.
 */
class LivreDeCampagne
{
    /**
     * Range les segments recit / replique en PARAGRAPHES.
     *
     * Le fil affiche la narration en un bloc ; un livre se lit en
     * paragraphes. On coupe sur les lignes vides en PRESERVANT le marquage
     * des repliques : l'italique doit suivre le texte exactement comme a
     * l'ecran, c'est le meme decoupage qui dirige la voix.
     *
     * @param  list<array{texte: string, dialogue: bool}>  $segments
     * @return list<list<array{texte: string, dialogue: bool}>>
     */
    private function paragraphes(array $segments): array
    {
        $paragraphes = [[]];

        foreach ($segments as $segment) {
            $morceaux = preg_split('/\n{2,}/', (string) $segment['texte']) ?: [];

            foreach ($morceaux as $indice => $morceau) {
                if ($indice > 0) {
                    $paragraphes[] = [];
                }

                // Un retour simple est une respiration d'ecriture, pas un
                // paragraphe : le livre justifie, il n'a pas a le garder.
                $texte = (string) preg_replace('/\s*\n\s*/', ' ', $morceau);

                if (trim($texte) === '') {
                    continue;
                }

                $paragraphes[array_key_last($paragraphes)][] = [
                    'texte' => $texte,
                    'dialogue' => (bool) $segment['dialogue'],
                ];
            }
        }

        return array_values(array_filter($paragraphes, fn (array $p): bool => $p !== []));
    }

    /**
     * @return array<string, mixed>
     */
    public function relier(Campaign $partie): array
    {
        $scenes = $partie->scenes()->orderBy('number')->get();

        $tourVersScene = $partie->turns()->pluck('scene_id', 'id');

        $messages = $partie->messages()
            ->where('channel', MessageChannel::Public)
            ->whereNull('hidden_at')
            ->whereIn('author_type', [AuthorType::Mj, AuthorType::Joueur])
            ->with(['character:id,name', 'user:id,name'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        // Zero pour les images hors tour : aucun identifiant de scene ne
        // vaut zero, elles ne tombent dans aucun chapitre.
        $images = $partie->images()
            ->where('status', ImageStatus::Generee)
            ->get()
            ->groupBy(fn ($i): int => $i->turn_id === null
                ? 0
                : (int) ($tourVersScene[$i->turn_id] ?? 0));

        $premierTour = $partie->turns()->orderBy('number')->first();

        $chapitres = [];

        foreach ($scenes as $scene) {
            $duChapitre = $messages->filter(function (Message $m) use ($scene, $tourVersScene, $scenes, $premierTour) {
                if ($m->turn_id !== null) {
                    return ($tourVersScene[$m->turn_id] ?? null) === $scene->id;
                }

                // Hors tour : la scene d'ouverture, ecrite avant le premier
                // tour, ouvre le premier chapitre ; l'epilogue, ecrit apres
                // le dernier, ferme le dernier.
                $avantLeJeu = $premierTour?->created_at === null
                    || $m->created_at <= $premierTour->created_at;

                return $avantLeJeu
                    ? $scene->is($scenes->first())
                    : $scene->is($scenes->last());
            });

            $entrees = $duChapitre
                ->map(fn (Message $m) => $m->author_type === AuthorType::Mj
                    ? [
                        'type' => 'narration',
                        'paragraphes' => $this->paragraphes(
                            $m->segments() ?? [['texte' => $m->content, 'dialogue' => false]],
                        ),
                    ]
                    : [
                        'type' => 'action',
                        'personnage' => $m->character?->name ?? $m->user?->name ?? 'Un joueur',
                        'texte' => $m->content,
                    ])
                ->values()
                ->all();

            foreach ($images->get($scene->id, collect()) as $image) {
                $entrees[] = [
                    'type' => 'image',
                    'url' => Storage::disk(config('jdr.images.disque', 'public'))
                        ->url($image->path),
                ];
            }

            if ($entrees === []) {
                continue;
            }

            $chapitres[] = [
                'numero' => count($chapitres) + 1,
                'titre' => $scene->title,
                'entrees' => $entrees,
            ];
        }

        return [
            'titre' => $partie->title,
            'systeme' => $partie->ruleset->nomComplet(),
            'du' => $partie->created_at?->translatedFormat('j F Y'),
            'au' => $partie->last_played_at?->translatedFormat('j F Y'),
            // Une histoire en cours se relie aussi (8 decembre 2026), et la
            // page de titre ne doit pas faire croire qu'elle est finie :
            // « jouee du ... au ... » pour une chronique close, « commencee
            // le ... » pour celle qui continue.
            'close' => $partie->status === CampaignStatus::Terminee,
            'chapitres' => $chapitres,
            // La compagnie : les personnages joueurs, et ceux que leurs
            // joueurs ont laisses au MJ en quittant la table.
            'compagnie' => $partie->characters()
                ->with('user:id,name')
                ->orderBy('id')
                ->get()
                ->filter(fn ($p) => $p->kind === CharacterKind::Pj || $p->user_id !== null)
                ->map(fn ($p) => [
                    'nom' => $p->name,
                    'joueur' => $p->user?->name,
                    'destin' => $p->status->value,
                ])
                ->values()
                ->all(),
            // Ce que le monde retiendra : les entrees de Chronique publiees.
            'chroniques' => ChronicleEntry::query()
                ->where('campaign_id', $partie->id)
                ->publiee()
                ->get()
                ->map(fn (ChronicleEntry $e) => [
                    'nom' => $e->name,
                    'destin' => $e->fate->libelle(),
                    'actes' => $e->acts,
                ])
                ->all(),
        ];
    }
}
