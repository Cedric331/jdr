#!/usr/bin/env python3
"""Regenere index.json, INDEX_GENERAL.md et les deux index de dossier.

Tout est derive du JSON francais. Les index etaient jusqu'ici muets sur les
noms francais des monstres et des objets magiques, puisqu'il n'en existait
pas : ils les portent desormais, et c'est par eux que le MJ retrouve une fiche.
"""
import json, sys
from pathlib import Path

RACINE = Path(__file__).resolve().parent.parent
DONNEES = RACINE / '08_donnees_json' / 'fr-FR'
sys.path.insert(0, str(Path(__file__).parent))
from generer_markdown import facteur, classe_armure

ANCIEN = '01_regles/07_progression_multiclassage_inspiration_EN.md'
NOUVEAU = '01_regles/07_progression_multiclassage_inspiration.md'


def charger(nom):
    return json.loads((DONNEES / nom).read_text('utf-8'))


def index_json(monstres, objets):
    """Remplit nom_fr pour les 696 entrees qui en etaient depourvues."""
    chemin = RACINE / 'index.json'
    entrees = json.loads(chemin.read_text('utf-8'))
    noms = {f"06_monstres/{m['index']}.md": m for m in monstres}
    noms.update({f"05_objets_magiques/{o['index']}.md": o for o in objets})

    remplis = 0
    for e in entrees:
        if e['fichier'] == ANCIEN:
            e['fichier'] = NOUVEAU
        source = noms.get(e['fichier'])
        if source is None:
            continue
        if not e['nom_fr']:
            e['nom_fr'] = source['name']
            remplis += 1
        if e['categorie'] == 'Monstre':
            sous = f" ({source['subtype']})" if source.get('subtype') else ''
            e['info'] = (f"FP {facteur(source['challenge_rating'])}, "
                         f"{source['size'].lower()} {source['type']}{sous}")
        else:
            e['info'] = (f"{source.get('equipment_category', {}).get('name', '')}, "
                         f"{source.get('rarity', {}).get('name', '')}")

    chemin.write_text(json.dumps(entrees, indent=1, ensure_ascii=False) + '\n', 'utf-8')
    print(f'index.json : {remplis} noms francais ajoutes, {len(entrees)} entrees')
    return entrees


def index_general(entrees):
    lignes = ['# Index général A → Z', '',
              'Toutes les entrées du pack, triées par nom français. Chercher le nom '
              '(français ou anglais) puis ouvrir le fichier indiqué.', '',
              '| Nom | Autre langue | Catégorie | Fichier | Précision |',
              '|---|---|---|---|---|']
    for e in sorted(entrees, key=lambda x: (x['nom_fr'] or x['nom_en']).lower()):
        lignes.append(f"| {e['nom_fr'] or e['nom_en']} | {e['nom_en'] if e['nom_fr'] else ''} "
                      f"| {e['categorie']} | `{e['fichier']}` | {e['info']} |")
    (RACINE / 'INDEX_GENERAL.md').write_text('\n'.join(lignes) + '\n', 'utf-8')
    print(f'INDEX_GENERAL.md : {len(entrees)} lignes')


def index_monstres(monstres):
    lignes = [f'# Index des monstres ({len(monstres)} créatures du SRD 5.1, en français)', '',
              'FP = facteur de puissance. Repère du SRD : un groupe de quatre aventuriers '
              'reposés peut en principe vaincre un monstre dont le FP est égal à son niveau.',
              'Les PNJ génériques (garde, bandit, mage, noble, prêtre, chevalier…) '
              'sont aussi dans ce dossier.', '']
    for fp in sorted({m['challenge_rating'] for m in monstres}):
        groupe = sorted((m for m in monstres if m['challenge_rating'] == fp),
                        key=lambda m: m['name'])
        lignes += [f'## FP {facteur(fp)} ({groupe[0]["xp"]} XP chacun)', '',
                   '| Créature | Type | Taille | CA | PV | Fichier |',
                   '|---|---|---|---|---|---|']
        for m in groupe:
            ca = classe_armure(m).split(' (')[0]
            lignes.append(f"| {m['name']} | {m['type']} | {m['size']} | {ca} "
                          f"| {m['hit_points']} | `06_monstres/{m['index']}.md` |")
        lignes.append('')
    (RACINE / '06_monstres' / '_INDEX_MONSTRES.md').write_text('\n'.join(lignes), 'utf-8')
    print(f'_INDEX_MONSTRES.md : {len(monstres)} créatures')


def index_objets(objets):
    ordre = ['commun', 'peu commun', 'rare', 'très rare', 'légendaire', 'artefact', 'variable']
    lignes = [f'# Index des objets magiques ({len(objets)} entrées du SRD 5.1, en français)', '',
              'Valeur indicative (règle de MJ) : commun 50-100 po, peu commun 101-500 po, '
              'rare 501-5 000 po, très rare 5 001-50 000 po, légendaire 50 001+ po.',
              'Les objets « variante » sont des déclinaisons (+1/+2/+3, par exemple) '
              "d'un objet parent.", '']
    par_rarete = {}
    for o in objets:
        par_rarete.setdefault(o.get('rarity', {}).get('name', 'variable'), []).append(o)
    for rarete in ordre + [r for r in par_rarete if r not in ordre]:
        groupe = sorted(par_rarete.get(rarete, []), key=lambda o: o['name'])
        if not groupe:
            continue
        lignes += [f'## {rarete.capitalize()} ({len(groupe)})', '',
                   '| Objet | Catégorie | Harmonisation | Fichier |', '|---|---|---|---|']
        for o in groupe:
            harmonise = 'oui' if any('harmonisation' in p for p in (o.get('desc') or [])[:1]) else ''
            lignes.append(f"| {o['name']} | {o.get('equipment_category', {}).get('name', '')} "
                          f"| {harmonise} | `05_objets_magiques/{o['index']}.md` |")
        lignes.append('')
    (RACINE / '05_objets_magiques' / '_INDEX_OBJETS_MAGIQUES.md').write_text('\n'.join(lignes), 'utf-8')
    print(f'_INDEX_OBJETS_MAGIQUES.md : {len(objets)} objets')


def main():
    monstres = charger('5e-SRD-Monsters.json')
    objets = charger('5e-SRD-Magic-Items.json')
    entrees = index_json(monstres, objets)
    index_general(entrees)
    index_monstres(monstres)
    index_objets(objets)


if __name__ == '__main__':
    sys.exit(main())
