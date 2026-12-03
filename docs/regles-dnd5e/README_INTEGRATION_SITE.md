# Intégrer ce pack dans le site (note pour le développeur)

Le pack fait plusieurs mégaoctets : il est **trop gros pour être envoyé en entier** à l'IA à chaque message. Il est donc organisé en deux niveaux.

## Niveau 1 — toujours chargé

Mettre le contenu de **`00_MJ_LIRE_EN_PREMIER.md`** (≈ 30 Ko) dans le *prompt système* du MJ, à chaque partie.
Il contient le rôle du MJ, l'aide-mémoire des règles et le sommaire de tous les fichiers. Avec ça seul, une partie simple tourne déjà.

## Niveau 2 — chargé à la demande

Donner à l'IA un ou deux **outils** (« tool use » / « function calling » de l'API Claude) :

| Outil | Paramètre | Ce que fait le site |
|---|---|---|
| `lire_fichier` | `chemin` (ex. `03_sorts/fireball.md`) | renvoie le contenu du fichier du pack |
| `chercher` | `terme` (ex. `boule de feu`, `goblin`) | cherche dans `index.json` (champs `nom_fr`, `nom_en`) et renvoie les 10 meilleures correspondances avec leur `fichier` |

L'IA lit le sommaire (niveau 1), puis appelle `chercher` / `lire_fichier` uniquement quand elle a besoin d'un détail : fiche d'un monstre au début d'un combat, description d'un sort lancé, objet trouvé dans un coffre…

Exemple de définition d'outils (API Claude, JavaScript) :

```js
const tools = [
  {
    name: "lire_fichier",
    description: "Lit un fichier du pack de règles D&D (chemin relatif depuis la racine du pack, ex. '06_monstres/goblin.md').",
    input_schema: { type: "object", properties: { chemin: { type: "string" } }, required: ["chemin"] }
  },
  {
    name: "chercher",
    description: "Cherche un sort, monstre, objet, aptitude, règle… par nom (français ou anglais) et renvoie les fichiers correspondants.",
    input_schema: { type: "object", properties: { terme: { type: "string" } }, required: ["terme"] }
  }
];
```

Côté serveur, `lire_fichier` doit refuser les chemins qui sortent du dossier du pack (`..`).

## Format de `index.json`

Une liste d'entrées :

```json
{ "categorie": "Sort", "nom_fr": "Boule de feu", "nom_en": "Fireball", "fichier": "03_sorts/fireball.md", "info": "Niveau 3, Évocation" }
```

Catégories : Règle, État, Compétence, Race, Sous-race, Classe, Sous-classe, Aptitude de classe, Historique, Don, Personnage, Sort, Arme, Armure, Équipement, Outil, Monture/véhicule, Objet magique, Monstre.
Toutes les entrées portent un `nom_fr`, monstres et objets magiques compris.

## Données brutes

`08_donnees_json/fr-FR/` contient les données structurées, en français : c'est de là que le site tire ce qu'il doit CALCULER lui-même (emplacements de sorts par classe et par niveau, dés de dégâts des armes, CA et PV des monstres, états). Ce dossier n'a pas besoin d'être lu par l'IA : il est fait pour le code.
