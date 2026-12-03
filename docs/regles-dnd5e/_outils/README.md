# Outils de traduction du pack

Ce dossier n'est pas lu par le MJ. Il garde la trace de **comment** le pack est
passé en français intégral, pour que la même opération soit rejouable au lieu
d'être refaite à la main.

## Ce qui a été fait

Le pack d'origine était français sauf deux familles : les **334 monstres** et
les **362 objets magiques**, livrés en anglais faute de données traduites en
amont. S'y ajoutaient des trous dans la partie déjà française : des noms restés
anglais, des coquilles, et 475 références croisées qui avaient dérivé de
l'entrée qu'elles citaient.

Trois couches, de la plus sûre à la moins automatisable :

1. **Le dictionnaire.** `glossaire.json` ferme le vocabulaire propre aux
   créatures : tailles, types, alignements, vitesses, sens, raretés, types de
   dégâts accordés. Tout ce qui existait déjà en français (états, compétences,
   équipement, maîtrises) n'y est PAS : c'est lu depuis `08_donnees_json/fr-FR`,
   pour qu'il n'y ait jamais deux sources pour un même terme.
2. **Le gabarit.** `gabarits.py` traduit les 532 lignes d'attaque du bestiaire,
   qui ne diffèrent que par leurs nombres. Règle de sûreté : une ligne n'est
   rendue que si le gabarit la couvre **entièrement**. Sinon elle part en file
   manuelle. Une formule à moitié traduite passerait les contrôles sans être
   juste, ce qui est pire qu'une formule restée anglaise.
3. **La main.** Les 3 420 entrées de `traductions.json` : tous les noms, et
   toute la prose que le gabarit ne couvre pas. C'est le vrai travail, et c'est
   ce fichier qu'il faut garder.

## Les fichiers

| Fichier | Rôle |
|---|---|
| `glossaire.json` | vocabulaire fermé des fiches de créature |
| `corrections_vf.json` | trous de la VF d'origine, relevés par comparaison avec l'anglais |
| `traductions.json` | 3 420 traductions à la main, indexées par empreinte du texte source |
| `gabarits.py` | formules d'attaque, traduites sans intervention |
| `file.py` | construit la file de ce qui reste à traduire (`file.py etat`) |
| `appliquer_corrections.py` | applique `corrections_vf.json` |
| `synchroniser_references.py` | réaligne les références croisées sur le nom canonique |
| `assembler.py` | fabrique les deux JSON français à partir de l'anglais |
| `generer_markdown.py` | régénère les 696 fiches depuis le JSON français |
| `generer_index.py` | régénère `index.json`, `INDEX_GENERAL.md` et les deux index de dossier |
| `verifier.py` | contrôle final, à lancer après toute modification |

## L'ordre compte

```sh
python3 appliquer_corrections.py      # d'abord les noms canoniques fautifs
python3 assembler.py                  # puis l'assemblage des monstres et objets
python3 synchroniser_references.py    # puis les références croisées, qui citent les noms
python3 generer_markdown.py           # puis les fiches, dérivées du JSON
python3 generer_index.py              # puis les index, dérivés des fiches
python3 verifier.py                   # et on contrôle
```

Inverser deux étapes produit un pack qui a l'air juste : `synchroniser` avant
`assembler` laisse les références vers les objets magiques en anglais, et c'est
exactement ce qui est arrivé la première fois.

## L'anglais n'est plus là

`08_donnees_json/en/` a été supprimé, comme demandé : le pack ne porte plus
qu'une langue. `assembler.py` en a besoin et ne tourne donc plus en l'état.

Deux conséquences, et il faut choisir en connaissance de cause :

- **Une correction de traduction se fait désormais directement dans
  `08_donnees_json/fr-FR/`**, puis `generer_markdown.py` et `generer_index.py`
  la propagent aux fiches et aux index. C'est le chemin normal.
- **Pour rejouer l'assemblage complet**, il faut récupérer les données
  anglaises depuis leur source publique, citée dans `LICENCE_ET_SOURCES.md` :
  `5e-bits/5e-database` (licence MIT). Rien n'est perdu, mais ce n'est plus
  dans le pack.

Les fiches Markdown sont **dérivées** du JSON, jamais éditées à la main : une
correction faite dans une fiche serait écrasée au prochain `generer_markdown.py`.

## Les unités, et pourquoi elles ont demandé une seconde passe

Le 3 décembre, `verifier.py` a gagné un contrôle qui manquait : il cherchait
des **mots** anglais, jamais des **unités**. Une fiche entièrement française
pouvait donc garder « 30 pieds (9.0 m) » ou « 480 lb. » sans qu'il bronche, et
c'est arrivé : zones de sorts, vitesses de race, et les deux colonnes
chiffrées de la table des montures, restées intégralement en impérial.

Le contrôle refuse maintenant toute unité impériale et tout point décimal dans
le Markdown, en laissant passer les lignes qui portent un « ≈ », qui sont les
tables de conversion.

Deux choses à savoir avant d'y toucher :

- **Le Markdown est métrique, le JSON ne l'est pas.** Les champs numériques de
  `08_donnees_json/fr-FR/` gardent les unités du SRD (`"weight": 2` en livres,
  `"range": {"normal": 150}` en pieds) ; seules les chaînes en prose ont été
  converties. C'est la donnée source, elle reste telle quelle, mais tout code
  qui la lira devra convertir.
- **Seules les 696 fiches de monstres et d'objets magiques sont dérivées du
  JSON.** Les sorts, les races, les classes et l'équipement sont du Markdown
  de première main : `generer_markdown.py` ne les régénère pas, et les
  corrections d'unités qu'ils portent ne survivraient pas à un générateur qui
  les prendrait un jour en charge sans convertir.
