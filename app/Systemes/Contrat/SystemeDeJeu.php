<?php

declare(strict_types=1);

namespace App\Systemes\Contrat;

use App\Enums\CharacterStatus;

/**
 * Un jeu, vu par le moteur.
 *
 * Le moteur sait resoudre un tour de table : rassembler les actions,
 * assembler un prompt, appeler l'API une fois, appliquer ce qui revient. Il
 * ne sait rien de ce qu'est un personnage, ni de ce qui se passe quand on
 * lance un de. Tout cela est ici, et c'est la seule couture entre les deux.
 *
 * La regle qui gouverne la frontiere : **ce qui coute des tokens appartient
 * au moteur, ce qui se decide par les regles appartient au systeme.** Le
 * moteur decide OU va la ligne d'etat dans le prompt et quand elle est mise
 * en cache ; le systeme decide CE QU'ELLE DIT. Inverser les deux rendrait
 * chaque nouveau jeu capable de casser la discipline de cout, qui est la
 * contrainte numero un du projet.
 *
 * Une implementation n'ecrit jamais en base et ne connait aucun modele
 * Eloquent : elle recoit des tableaux et en rend. C'est ce qui la rend
 * testable sans migration, et ce qui empeche un systeme d'aller modifier
 * une partie par la bande.
 */
interface SystemeDeJeu
{
    /** L'identifiant porte par `rulesets.systeme`. Jamais traduit. */
    public function cle(): string;

    /** Le nom montre au joueur quand il choisit son jeu. */
    public function nom(): string;

    /**
     * Un exemple d'« univers et ton » pour ce jeu.
     *
     * Sert d'exemple au champ libre de la creation d'une partie : un
     * exemple ecrit pour un autre jeu laisserait croire a l'hote que le
     * champ ne concerne pas le sien.
     */
    public function exempleDUnivers(): string;

    /*
    |---------------------------------------------------------------------
    | Creation du personnage
    |---------------------------------------------------------------------
    */

    /**
     * Les questions posees au joueur, avec leurs choix proposes.
     *
     * « Choix proposes, reponse libre possible » : la liste oriente, elle
     * n'enferme pas. C'est le systeme qui tranche ensuite ce qu'il fait
     * d'une reponse qu'il ne connait pas.
     *
     * @return array<string, mixed>
     */
    public function questionsDeCreation(): array;

    /**
     * Les regles de validation des reponses, au format Laravel.
     *
     * @return array<string, mixed>
     */
    public function reglesDeCreation(): array;

    /**
     * Un refus argumente, ou null si les reponses passent.
     *
     * Rendre la PHRASE et pas un booleen : un refus muet laisse le joueur
     * devant un formulaire qui ne veut pas de lui sans lui dire pourquoi.
     *
     * Et rendre le CHAMP avec elle : le moteur attachait le message a un
     * champ « age », qui n'existe pas dans le formulaire de D&D. Le refus
     * partait, le joueur ne le voyait jamais, et son formulaire refusait de
     * s'envoyer sans dire pourquoi.
     *
     * @param  array<string, mixed>  $reponses
     * @return array{champ: string, message: string}|null
     */
    public function refusDeCreation(array $reponses): ?array;

    /**
     * Les des que le serveur lance, une fois pour toutes.
     *
     * Le serveur tire, l'IA repartit et habille. Une fiche regenerable
     * jusqu'a satisfaction serait une relance deguisee, et aucun des deux
     * jeux n'en admet a la creation.
     *
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageDeDepart(array $reponses): array;

    /**
     * Le meme tirage, rejoue pour une retouche.
     *
     * Une retouche depense un nouvel appel sur les MEMES des : regenerer
     * jusqu'a satisfaction serait une relance deguisee. Seul ce que la
     * reponse du joueur commande vraiment peut bouger, la fortune liee au
     * role par exemple.
     *
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageRejoue(array $tirage, array $reponses): array;

    /**
     * Ce que l'ecran de creation montre du tirage.
     *
     * Les regles de la Terre du Milieu veulent que TOUT jet soit affiche
     * avec son detail, celui-la comme les autres : le joueur doit pouvoir
     * retrouver d'ou viennent les points de sa fiche. Ce qu'il y a a
     * montrer depend du jeu, donc cela se demande au jeu.
     *
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageAffiche(array $tirage, array $reponses): array;

    /**
     * Les bornes de la repartition libre, ou null si ce jeu ne la permet pas.
     *
     * Quand un jeu les donne, le tirage devient un CAPITAL : la somme des
     * des, que le joueur repartit lui-meme entre les caracteristiques avant
     * l'envoi au MJ, ou que le MJ repartit a sa place s'il prefere deleguer.
     * Chaque caracteristique reste entre min et max.
     *
     * La Terre du Milieu rend null, et ce n'est pas un retard : ses regles
     * ecrites (section 2) placent les six d20 tels quels, et elles ne se
     * reinterpretent pas. Elle basculera le jour ou elles seront amendees,
     * comme il a ete decide pour l'age.
     *
     * @return array{min: int, max: int, caracteristiques: list<string>}|null
     */
    public function bornesDeRepartition(): ?array;

    /**
     * Ne garde des reponses que ce que ce jeu attend, et coupe le reste.
     *
     * Ces reponses partent dans le prompt a chaque generation de fiche : un
     * champ libre et sans borne serait le moyen le plus simple d'alourdir
     * un appel.
     *
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function nettoyerLesReponses(array $reponses): array;

    /*
    |---------------------------------------------------------------------
    | La fiche
    |---------------------------------------------------------------------
    */

    /**
     * Le schema JSON que l'IA doit remplir pour rendre une fiche.
     *
     * @return array<string, mixed>
     */
    public function schemaDeFiche(): array;

    /**
     * Valide et corrige ce que l'IA a rendu.
     *
     * Rien de ce qui vient de l'IA n'est ecrit tel quel. Les corrections
     * sont rendues a part pour etre journalisees : une fiche redressee en
     * silence cache un prompt qui derive.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array{0: array<string, mixed>, 1: array<int, string>} [fiche, corrections]
     */
    public function normaliser(array $fiche, array $tirage, array $reponses): array;

    /**
     * Refuse une fiche rendue qui viole une regle que le serveur ne sait
     * pas corriger lui-meme.
     *
     * `normaliser()` redresse les chiffres ; ici, c'est ce qui demande un
     * CHOIX que seul le MJ peut faire, les deux talents de depart de la
     * section 18 par exemple. Le refus revient au modele en resultat
     * d'outil, comme la garde des acquisitions : il corrige dans la meme
     * boucle, sans payer un second appel complet.
     *
     * Le ruleset sert a verifier que ce que la fiche nomme EXISTE : une
     * aptitude ou un objet qui ne resout aucune entree du pack et ne porte
     * aucune note est une ligne muette au survol, et le joueur paiera un
     * tour pour demander ce que fait son propre materiel.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<int, string> Motifs de refus, vide si la fiche passe
     */
    public function refusDeFiche(array $fiche, array $tirage, array $reponses, int $rulesetId): array;

    /**
     * Un objet est MUET quand rien ne pourra l'expliquer au survol.
     *
     * Chaque jeu a sa voix : en D&D, l'entree du pack ou la note du MJ ;
     * en Terre du Milieu, qui n'a pas de catalogue, la note ou les
     * chiffres de la section 7. Sert a refuser, en boucle de cloture, un
     * ajout d'inventaire sans description : le joueur paierait un tour
     * pour demander ce que fait son propre materiel.
     *
     * @param  array<string, mixed>|string  $objet
     */
    public function objetEstMuet(array|string $objet, int $rulesetId): bool;

    /**
     * La fiche telle que l'ecran la lit, avec ce qui se DEDUIT d'elle.
     *
     * Ces valeurs ne sont jamais ecrites en base : un total calcule et
     * stocke devient faux au premier objet ramasse.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<string, mixed>
     */
    public function ficheEnrichie(array $fiche): array;

    /**
     * Les citations de regles attachees aux lignes de la fiche.
     *
     * Des citations LITTERALES, avec leur section. Une glose approximative
     * serait une reinterpretation qui ne dit pas son nom, et le joueur
     * n'aurait aucun moyen de savoir qu'il lit autre chose que la regle.
     *
     * @return array<string, mixed>
     */
    public function glossaire(): array;

    /**
     * Ce que disent les entrees du pack pour CETTE fiche.
     *
     * Le glossaire porte les termes du jeu, identiques pour toutes les
     * tables ; ceci depend du personnage : ses aptitudes, ses sorts, son
     * sac. Rangees sous le texte exact que l'ecran affiche, pour qu'il n'ait
     * qu'a lire une table.
     *
     * Un jeu dont les regles tiennent dans un seul document n'en a pas
     * besoin et rend un tableau vide : ses objets portent deja la note du
     * MJ, et ses termes sont au glossaire.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<string, array{titre: string, texte: string, section: string}>
     */
    public function noticesDeFiche(array $fiche, int $rulesetId): array;

    /**
     * Remet un inventaire d'accord avec les regles du jeu.
     *
     * Les objets ne sont pas que des noms : un de de degats, une
     * protection et une solidite sont des CHIFFRES que le jeu fixe, et que
     * le MJ ne devrait pas avoir a retenir. Il les inventait, et toujours
     * vers le bas.
     *
     * Appele a la creation ET a chaque objet ramasse en jeu : une epee
     * trouvee dans un coffre obeit aux memes tables que celle du depart.
     *
     * @param  array<int, mixed>  $inventaire
     * @param  array<int, string>  $corrections  Ce qui a ete redresse, pour le journal
     * @return array<int, mixed>
     */
    public function normaliserLInventaire(array $inventaire, array &$corrections): array;

    /**
     * Ce qu'il faut rappeler au MJ quand une etape de l'histoire se ferme.
     *
     * Le moteur sait QUAND la question se pose, une scene venant de
     * s'achever ; le jeu sait ce qu'elle veut dire chez lui. Un jeu qui
     * compte l'experience n'a rien a rappeler : ses paliers tombent tout
     * seuls, et il rend null.
     */
    public function rappelDEtape(): ?string;

    /**
     * Le palier d'experience du niveau suivant.
     *
     * C'est la seule valeur de la fiche qui se CALCULE au lieu de se citer :
     * elle depend du niveau atteint, donc aucune phrase du document ne peut
     * la porter telle quelle.
     */
    public function prochainPalier(int $niveau): int;

    /**
     * Les caracteristiques de ce jeu, dans l'ordre ou elles s'affichent.
     *
     * @return array<int, string>
     */
    public function caracteristiques(): array;

    /*
    |---------------------------------------------------------------------
    | Le tour
    |---------------------------------------------------------------------
    */

    /**
     * La ligne d'etat d'un personnage, pour le bloc du tour courant.
     *
     * Elle est injectee a CHAQUE tour, jamais mise en cache, et multipliee
     * par le nombre de personnages. Elle doit rester courte, et ne porter
     * que ce que le MJ doit avoir sous les yeux sans le demander.
     *
     * @param  array<string, mixed>  $fiche
     */
    public function ligneDEtat(string $nom, array $fiche): string;

    /**
     * Les champs que ce jeu ajoute a l'outil `lancer_des`.
     *
     * Au format JSON Schema, fusionnes dans la definition de l'outil, donc
     * dans le prefixe mis en cache : sans cout par tour.
     *
     * Ils existent pour une raison mesuree en partie reelle : laisser le MJ
     * composer "1d20+X" lui laisse l'arithmetique, et il la fait mal. Sur
     * un tour observe, une Discretion a +1 est partie a +0, sans le
     * desavantage de l'armure. Avec ces champs, il nomme la competence et
     * le serveur compose le jet depuis la fiche.
     *
     * @return array<string, mixed>
     */
    public function champsDeJet(): array;

    /**
     * Compose un jet depuis la fiche, quand la demande s'y prete.
     *
     * Rend null quand la demande ne reclame aucune composition (le MJ a
     * donne une expression brute : degats, jet du monde, PNJ). Rend
     * `['erreur' => ...]` quand elle reclame l'impossible, une competence
     * qui n'existe pas par exemple : lancer un de quand meme cacherait la
     * faute sous un resultat plausible.
     *
     * Sinon rend l'expression ET le detail du calcul : le detail est montre
     * aux joueurs avec le jet, parce qu'un modificateur sorti du serveur
     * doit pouvoir etre verifie comme un de.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $demande
     * @return array{expression: string, detail: string}|array{erreur: string}|null
     */
    public function composerUnJet(array $fiche, array $demande): ?array;

    /**
     * Ce que le MJ doit savoir pour DEMANDER un jet dans ce jeu.
     *
     * Les echelles de difficulte, la forme des expressions et ce qui fait
     * un critique ne sont pas les memes d'un jeu a l'autre : la Terre du
     * Milieu compte 20 facile et 35 heroique, D&D 10 facile et 20 tres
     * difficile. Ecrire les unes dans l'outil de des ferait annoncer au MJ
     * de D&D des difficultes trois fois trop hautes, et il les annonce AVANT
     * le jet : l'erreur serait invisible et jouee.
     *
     * @return array{expression: string, difficulte: string, critiques: string}
     */
    public function conventionsDeDes(): array;

    /**
     * Qui est ce personnage, en une ligne, dans les mots de ce jeu.
     *
     * « Nain · Guerrier niveau 3 » d'un cote, « Homme, Rodeur de Bree » de
     * l'autre. Le moteur s'en sert pour presenter la table au MJ : a
     * l'ouverture d'une scene, dans l'epilogue, et dans la Chronique.
     * Ecrite dans le moteur, cette phrase y parlait de peuples et
     * d'origines, et sortait VIDE sur une fiche de D&D.
     *
     * @param  array<string, mixed>  $fiche
     */
    public function presentation(array $fiche): string;

    /**
     * Les trois rubriques d'identite que la Chronique garde d'un
     * personnage : son peuple, son epoque, son rang.
     *
     * Elles ont des noms differents d'un jeu a l'autre, et la Chronique est
     * la seule chose qui franchit la frontiere d'une partie : laisser ces
     * colonnes vides effacerait de l'histoire du monde ce qui fait
     * justement reconnaitre un personnage.
     *
     * @param  array<string, mixed>  $fiche
     * @return array{people: ?string, era: ?string, rank: ?string}
     */
    public function identiteDeChronique(array $fiche): array;

    /**
     * Ce que le MJ doit savoir pour composer une fiche de CE jeu.
     *
     * Ce texte etait ecrit dans le moteur, et il y parlait de peuples,
     * d'origines et de barre d'ame : une table de D&D recevait donc la
     * consigne de batir un personnage de Tolkien, avec un schema de sortie
     * qui reclamait une race et une classe. Le MJ repondait a la question
     * qu'on lui posait, pas a celle qu'on attendait.
     *
     * Le moteur garde ce qui ne depend d'aucun jeu : le role du MJ, la
     * forme de la reponse, et l'interdiction du tiret cadratin.
     */
    public function consignesDeCreation(): string;

    /**
     * Le tirage et les reponses du joueur, mis en mots pour le prompt.
     *
     * Etiquetes plutot qu'en bloc : « Peuple : Nain » ne laisse aucune
     * place a l'interpretation, la ou un paragraphe libre obligeait l'IA a
     * deviner ce que le joueur avait voulu dire.
     *
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     */
    public function briefDeCreation(array $tirage, array $reponses): string;

    /**
     * Les ADRESSES des entrees de regles que ce personnage possede deja.
     *
     * Ses aptitudes de classe, ses sorts prepares : ce qu'il a sous la
     * main et dont le MJ aura besoin a chaque round. Le moteur les resout
     * en texte et les pose dans le bloc systeme, donc dans le prefixe mis
     * en cache : lues une fois, relues gratuitement a chaque tour.
     *
     * C'est le levier principal du cout de ce jeu. Neuf consultations sur
     * dix portent sur ce que la table possede deja, et chacune coute un
     * aller-retour qui relit TOUT le prefixe : les porter en permanence
     * revient moins cher que de les demander une seule fois par seance.
     *
     * Le systeme rend des ADRESSES et pas du texte : il ne lit pas la base,
     * et c'est ce qui le garde testable sans migration.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<int, string>
     */
    public function acquisAConsulter(array $fiche): array;

    /**
     * Les champs que ce systeme ajoute a `cloturer_tour`.
     *
     * Rendus au format JSON Schema, fusionnes dans la definition de
     * l'outil. C'est sans cout : les definitions d'outils sont le premier
     * bloc du prefixe mis en cache.
     *
     * @return array<string, mixed>
     */
    public function champsDeCloture(): array;

    /**
     * Le champ de fiche qui porte l'argent, dans la monnaie de CE jeu.
     *
     * La garde des acquisitions en a besoin pour reperer une hausse
     * d'argent sans source : le moteur ne sait pas si la monnaie est en
     * pieces d'argent ou d'or, et c'est voulu. Null si le jeu n'a pas de
     * monnaie.
     */
    public function champMonetaire(): ?string;

    /**
     * Applique a une fiche ce que le MJ a declare pour ce personnage.
     *
     * Le MJ declare, le serveur compte : un deplacement d'ame de -3 a +3
     * devient une barre bornee, des semaines d'etude deviennent des points
     * de langue. Lui laisser l'arithmetique se paierait en tokens de
     * SORTIE, les plus chers, pour un calcul qu'il fait mal.
     *
     * Rend le correctif a appliquer et les refus a journaliser, jamais la
     * fiche entiere : un diff qui reecrirait toute la fiche gonflerait
     * `character_revisions` a chaque tour.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @return array{0: array<string, mixed>, 1: array<int, string>} [correctif, refus]
     */
    public function appliquerAuPersonnage(array $fiche, array $declare): array;

    /**
     * Le destin que la FICHE impose, quoi que le MJ ait declare.
     *
     * Certaines fins ne dependent pas de sa vigilance : un personnage a
     * 0 PV est mort, un personnage au fond de la barre d'Ombre est perdu.
     * Les laisser au MJ, c'est accepter qu'un oubli fasse survivre un
     * personnage a sa propre mort.
     *
     * Rend null quand la fiche n'impose rien, et le statut declare reste.
     * Le statut declare est donne pour que le jeu puisse en tenir compte :
     * la mort s'impose a tout, mais on ne « perd » que quelqu'un de vivant.
     *
     * @param  array<string, mixed>  $fiche
     */
    public function destinImpose(array $fiche, CharacterStatus $declare): ?CharacterStatus;
}
