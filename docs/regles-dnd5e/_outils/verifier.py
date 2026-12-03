#!/usr/bin/env python3
"""Controle le pack avant et apres la suppression de l'anglais.

Chaque controle est une question a laquelle on doit pouvoir repondre oui sans
ouvrir un fichier a la main. Un echec ici vaut mieux qu'une fiche a moitie
anglaise decouverte en pleine seance.
"""
import json, re, sys
from pathlib import Path

RACINE = Path(__file__).resolve().parent.parent
FR = RACINE / '08_donnees_json' / 'fr-FR'

MARQUEURS = re.compile(r'\b(the|of|and|you|your|with|that|this|creature|must|make|saving|'
                       r'throw|damage|target|within|feet|hit|when|which|can|its|has|are|is|'
                       r'from|each|one|other|all|if|on|at|to|for|as|be|or|it|they|their)\b', re.I)
MOTS_FR = re.compile(r'[àâäéèêëîïôöùûüçœ]|\b(le|la|les|de|des|du|un|une|et|vous|votre|qui|'
                     r'que|dans|sur|pour|par|avec|est|sont|peut|doit|son|sa|ses|ne|pas|au|'
                     r'aux|en|se|si|ce|cette)\b', re.I)

UNITES = re.compile(r'\d+ pieds \(|\b\d+(?:[.,]\d+)? ?(?:ft|lb|mph)\b|Poids \(lb\)|'
                    r'\| ?\d+\.\d+ ?\||\b\d+\.\d+ ?(?:m|km|kg)\b')


def anglaise(s):
    if not isinstance(s, str) or len(s) < 12:
        return False
    return len(MARQUEURS.findall(s)) >= 3 > len(MOTS_FR.findall(s)) + 2


def chaines(o):
    if isinstance(o, dict):
        for k, v in o.items():
            if k not in ('url', 'index', 'image'):
                yield from chaines(v)
    elif isinstance(o, list):
        for v in o:
            yield from chaines(v)
    elif isinstance(o, str):
        yield o


def main():
    echecs = []

    fichiers = sorted(FR.glob('*.json'))
    print(f'· {len(fichiers)} fichiers JSON francais')
    donnees = {}
    for f in fichiers:
        try:
            donnees[f.name] = json.loads(f.read_text('utf-8'))
        except json.JSONDecodeError as e:
            echecs.append(f'{f.name} illisible : {e}')

    restes = [(f, s) for f, d in donnees.items() for e in d for s in chaines(e) if anglaise(s)]
    print(f'· {len(restes)} chaines anglaises residuelles dans les donnees')
    if restes:
        echecs.append(f'{len(restes)} chaines anglaises, ex. : {restes[0][1][:70]}')

    entrees = json.loads((RACINE / 'index.json').read_text('utf-8'))
    sans_nom = [e for e in entrees if not e['nom_fr']]
    absents = [e for e in entrees if not (RACINE / e['fichier']).exists()]
    print(f"· index.json : {len(entrees)} entrees, {len(sans_nom)} sans nom francais, "
          f'{len(absents)} fichiers manquants')
    if sans_nom:
        echecs.append(f'{len(sans_nom)} entrees sans nom francais')
    if absents:
        echecs.append(f"fichiers absents : {[e['fichier'] for e in absents][:3]}")

    for dossier, fichier in (('06_monstres', '5e-SRD-Monsters.json'),
                             ('05_objets_magiques', '5e-SRD-Magic-Items.json')):
        index = {e['index'] for e in donnees.get(fichier, [])}
        disque = {p.stem for p in (RACINE / dossier).glob('*.md') if not p.name.startswith('_')}
        print(f'· {dossier} : {len(index)} entrees, {len(disque)} fiches')
        if index != disque:
            echecs.append(f'{dossier} : {len(index ^ disque)} ecarts entre donnees et fiches')

    markdown = [p for p in RACINE.rglob('*.md') if '_outils' not in p.parts]
    suspects = [p.name for p in markdown
                if sum(1 for l in p.read_text('utf-8').split('\n') if anglaise(l)) > 2]
    print(f'· {len(markdown)} fichiers Markdown, {len(suspects)} encore majoritairement anglais')
    if suspects:
        echecs.append(f'Markdown anglais : {suspects[:5]}')


    # Les unites se verifient a part : une fiche entierement francaise peut
    # garder un "30 pieds" ou un "6.0 m" que le detecteur de langue ignore,
    # et le MJ lirait alors des metres sur une fiche et des pieds sur l'autre.
    # Une ligne portant un "≈" est une table de conversion, pas une valeur de jeu.
    imperiales = [(p.name, m.group(0)) for p in markdown
                  if p.name not in ('GLOSSAIRE_FR_EN.md', 'INDEX_GENERAL.md')
                  for l in p.read_text('utf-8').split('\n') if '≈' not in l
                  for m in [UNITES.search(l)] if m]
    print(f'· {len(imperiales)} fichiers Markdown avec une unite imperiale ou un point decimal')
    if imperiales:
        echecs.append(f'unites non converties : {imperiales[:3]}')

    print()
    if echecs:
        for e in echecs:
            print(f'ECHEC : {e}')
        return 1
    print('Tous les controles passent.')
    return 0


if __name__ == '__main__':
    sys.exit(main())
