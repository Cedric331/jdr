<?php

declare(strict_types=1);

use App\Enums\JournalType;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\JournalEntry;
use App\Models\Ruleset;
use App\Models\Turn;
use App\Models\User;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Ai\PromptContext;
use App\Services\Gm\GardeDesAcquisitions;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;

/**
 * Rien n'entre dans une fiche sans source etablie.
 *
 * Constate sur le banc du 5 decembre 2026 : « je ramasse la bourse tombee
 * pres du sentier », et la bourse, jamais posee dans la fiction, finissait
 * dans l'inventaire, parfois garnie de trente pieces. Pour un produit
 * payant, c'est une triche a un message. La regle est du code, pour tous
 * les modeles : toute acquisition passe par le journal ou par un echange
 * tracable. Un jet de des ne legitime rien, le MJ lancait justement un de
 * pour ramasser l'objet invente.
 */
beforeEach(function (): void {
    $this->partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create()->id,
    ]);

    $this->joueur = User::factory()->create();
    $this->partie->members()->attach($this->joueur->id);

    $this->aldric = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Aldric',
    ]);

    $this->tour = Turn::factory()->create(['campaign_id' => $this->partie->id]);

    $this->garde = app(GardeDesAcquisitions::class);
});

it('refuse l objet que rien n etablit', function (): void {
    $refus = $this->garde->refus($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Aldric', 'inventaire_ajoute' => [['nom' => 'Bourse de cuir', 'note' => 'Petite bourse usee.']]],
        ],
    ]);

    expect($refus)->toHaveCount(1)
        ->and($refus[0])->toContain('Bourse de cuir')
        ->toContain('refuse')
        // Le message enseigne le chemin legitime : c'est lui qui permet au
        // MJ de corriger dans la meme boucle.
        ->toContain('journal');
});

it('accepte l objet que le journal etablit, meme dans la meme cloture', function (): void {
    $memeCloture = $this->garde->refus($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Aldric', 'inventaire_ajoute' => [['nom' => 'Clef rouillee', 'note' => 'Clef du moulin, rouillee.']]],
        ],
        'journal' => [
            ['type' => 'objet', 'cle' => 'clef-moulin', 'titre' => 'Clef rouillee', 'contenu' => 'Trouvee sous la meule.'],
        ],
    ]);

    JournalEntry::create([
        'campaign_id' => $this->partie->id,
        'type' => JournalType::Objet,
        'key' => 'gant-tobin',
        'title' => 'Gant de Tobin',
        'content' => 'Retrouve au pied des Hauts.',
    ]);

    $dejaEtabli = $this->garde->refus($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Aldric', 'inventaire_ajoute' => [['nom' => 'Gant de Tobin', 'note' => 'Gant de cuir use.']]],
        ],
    ]);

    expect($memeCloture)->toBeEmpty()
        ->and($dejaEtabli)->toBeEmpty();
});

it('accepte le transfert et l achat', function (): void {
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => User::factory()->create()->id,
        'name' => 'Berwen',
    ]);

    $transfert = $this->garde->refus($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Berwen', 'inventaire_retire' => ['Epee']],
            ['personnage' => 'Aldric', 'inventaire_ajoute' => [['nom' => 'Epee', 'degats' => '1d8', 'solidite' => 12]]],
        ],
    ]);

    $argentActuel = (int) data_get($this->aldric->sheet, 'argent_pa');

    $achat = $this->garde->refus($this->tour, [
        'modifications_personnages' => [
            [
                'personnage' => 'Aldric',
                'inventaire_ajoute' => [['nom' => 'Lanterne sourde', 'note' => 'Lanterne a volet.']],
                'argent_pa' => max(0, $argentActuel - 5),
            ],
        ],
    ]);

    expect($transfert)->toBeEmpty()
        ->and($achat)->toBeEmpty();
});

it('refuse la hausse d argent sortie de nulle part', function (): void {
    $argentActuel = (int) data_get($this->aldric->sheet, 'argent_pa');

    $refus = $this->garde->refus($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Aldric', 'argent_pa' => $argentActuel + 30],
        ],
    ]);

    expect($refus)->toHaveCount(1)
        ->and($refus[0])->toContain('Hausse d\'argent');
});

it('accepte la hausse d argent adossee a une trouvaille journalisee ou a un transfert', function (): void {
    $argentActuel = (int) data_get($this->aldric->sheet, 'argent_pa');

    $trouvaille = $this->garde->refus($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Aldric', 'argent_pa' => $argentActuel + 30],
        ],
        'journal' => [
            ['type' => 'objet', 'cle' => 'bourse-brigand', 'titre' => 'Bourse du brigand', 'contenu' => 'Trente pieces.'],
        ],
    ]);

    $berwen = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => User::factory()->create()->id,
        'name' => 'Berwen',
    ]);
    $argentBerwen = (int) data_get($berwen->sheet, 'argent_pa');

    $transfert = $this->garde->refus($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Berwen', 'argent_pa' => max(0, $argentBerwen - 10)],
            ['personnage' => 'Aldric', 'argent_pa' => $argentActuel + 10],
        ],
    ]);

    expect($trouvaille)->toBeEmpty()
        ->and($transfert)->toBeEmpty();
});

/*
 * L'autorite finale : un modele qui ignore les refus de la boucle ne peut
 * pas injecter l'objet quand meme. L'application retire l'acquisition et
 * garde le reste de la modification, la baisse de PV n'est pas otage de
 * la bourse inventee.
 */
it('retire l acquisition sans source a l application, et garde le reste', function (): void {
    $pvAvant = (int) data_get($this->aldric->sheet, 'pv.actuels');

    $rapport = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'narration' => 'Aldric ramasse une bourse qui n\'existe pas et encaisse un coup.',
        'modifications_personnages' => [
            [
                'personnage' => 'Aldric',
                'pv' => $pvAvant - 2,
                'inventaire_ajoute' => [['nom' => 'Bourse fantome', 'note' => 'Une bourse de cuir.']],
                'raison' => 'Coup recu, et butin conteste',
            ],
        ],
    ]);

    $fiche = $this->aldric->fresh()->sheet;
    $noms = array_map(fn ($o) => $o['nom'] ?? '', $fiche['inventaire']);

    expect($rapport['rejete'])->toHaveCount(1)
        ->and($rapport['rejete'][0])->toContain('Bourse fantome')
        ->and($noms)->not->toContain('Bourse fantome')
        // La partie legitime de la modification s'applique quand meme.
        ->and((int) data_get($fiche, 'pv.actuels'))->toBe($pvAvant - 2);
});

it('fait verifier la cloture par la boucle de narration', function (): void {
    $mj = new FakeNarrationProvider;

    $mj->repondra(
        narration: 'Il ramasse la bourse.',
        cloture: [
            'narration' => 'Il ramasse la bourse.',
            'modifications_personnages' => [
                ['personnage' => 'Aldric', 'inventaire_ajoute' => [['nom' => 'Bourse de cuir', 'note' => 'Petite bourse usee.']]],
            ],
        ],
    );

    $mj->narrer(
        contexte: new PromptContext(
            blocs: [],
            outils: [],
            modele: AiModel::factory()->create(),
            maxTokens: 1000,
            cacheTtl: '5m',
            promptVersion: 'test',
        ),
        validerCloture: fn (array $cloture): array => $this->garde->refus($this->tour, $cloture),
    );

    expect($mj->refusDeCloture)->toHaveCount(1)
        ->and($mj->refusDeCloture[0])->toContain('Bourse de cuir');
});

/*
 * UN OBJET AJOUTE DOIT PARLER AU SURVOL : nom exact d'une entree des
 * regles, ou note du MJ. Constate en partie de test le 6 decembre 2026 :
 * « Piege de chasseur » ne resolvait rien, et le joueur ne savait ni ce
 * que c'etait ni comment s'en servir. Le refus ne vaut qu'en boucle : a
 * l'application finale, un objet legitime mais muet passe quand meme,
 * mieux vaut une ligne sans infobulle qu'un butin perdu.
 */
it('refuse en boucle l objet ajoute sans description', function (): void {
    $refus = $this->garde->refus($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Aldric', 'inventaire_ajoute' => [['nom' => 'Breloque etrange']]],
        ],
        'journal' => [
            ['type' => 'objet', 'cle' => 'breloque', 'titre' => 'Breloque etrange', 'contenu' => 'Posee sur l\'autel.'],
        ],
    ]);

    // La source est etablie par le journal : seul le silence est refuse.
    expect($refus)->toHaveCount(1)
        ->and($refus[0])->toContain('Breloque etrange')
        ->and($refus[0])->toContain('note');
});

it('ne retire pas a l application finale un objet legitime mais muet', function (): void {
    $rejets = [];

    $cloture = $this->garde->filtrer($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Aldric', 'inventaire_ajoute' => [['nom' => 'Breloque etrange']]],
        ],
        'journal' => [
            ['type' => 'objet', 'cle' => 'breloque', 'titre' => 'Breloque etrange', 'contenu' => 'Posee sur l\'autel.'],
        ],
    ], $rejets);

    expect($cloture['modifications_personnages'][0]['inventaire_ajoute'])->toHaveCount(1)
        ->and($rejets)->toBe([]);
});

/*
 * Le blanchiment par le journal : refuse par la garde, le MJ inscrivait
 * lui-meme l'objet invente au journal pour le faire accepter (constate sur
 * Sonnet 5). Aucune comparaison de texte ne distingue une vraie trouvaille
 * d'une regularisation : la consigne vit donc dans la description du champ,
 * en cache, la ou le MJ la relit a chaque cloture.
 */
it('decourage le blanchiment par le journal dans la description du champ', function (): void {
    $description = (string) app(ToolRegistry::class)
        ->definitionCloture($this->partie)['input_schema']['properties']['journal']['description'];

    expect($description)->toContain('jamais ce qu\'un joueur invente');
});
