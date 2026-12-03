#!/usr/bin/env python3
"""Applique corrections_vf.json aux donnees francaises du pack.

Re-jouable : une correction deja appliquee est signalee et ignoree. Un index
ou un chemin introuvable est signale comme ERREUR, jamais avale en silence :
une correction qui ne s'applique pas est un trou qui reste.
"""
import json, re, sys
from pathlib import Path

RACINE = Path(__file__).resolve().parent.parent
DONNEES = RACINE / '08_donnees_json' / 'fr-FR'
SEGMENT = re.compile(r'\.([A-Za-z_][A-Za-z0-9_]*)|\[(\d+)\]')


def chemin_vers_segments(chemin):
    position, segments = 0, []
    for m in SEGMENT.finditer(chemin):
        if m.start() != position:
            raise ValueError(f'chemin illisible : {chemin}')
        segments.append(m.group(1) if m.group(1) else int(m.group(2)))
        position = m.end()
    if position != len(chemin):
        raise ValueError(f'chemin illisible : {chemin}')
    return segments


def poser(entree, chemin, valeur):
    """Renvoie l'ancienne valeur, ou leve si le chemin n'existe pas."""
    segments = chemin_vers_segments(chemin)
    noeud = entree
    for s in segments[:-1]:
        noeud = noeud[s]
    ancienne = noeud[segments[-1]]
    noeud[segments[-1]] = valeur
    return ancienne


def main():
    corrections = json.loads((Path(__file__).parent / 'corrections_vf.json').read_text('utf-8'))
    applique = deja = erreurs = 0

    for fichier, parIndex in corrections.items():
        if fichier.startswith('_'):
            continue
        chemin_fichier = DONNEES / fichier
        donnees = json.loads(chemin_fichier.read_text('utf-8'))
        parCle = {e['index']: e for e in donnees}
        modifie = False

        for index, champs in parIndex.items():
            if index not in parCle:
                print(f'  ERREUR {fichier} : index introuvable « {index} »')
                erreurs += 1
                continue
            for chemin, valeur in champs.items():
                try:
                    ancienne = poser(parCle[index], chemin, valeur)
                except (KeyError, IndexError, TypeError, ValueError) as e:
                    print(f'  ERREUR {fichier} {index}{chemin} : {e}')
                    erreurs += 1
                    continue
                if ancienne == valeur:
                    deja += 1
                else:
                    applique += 1
                    modifie = True
                    court = (ancienne or '')[:58].replace('\n', ' ')
                    print(f'  {index}{chemin}\n      {court}\n   -> {valeur[:58]}')

        if modifie:
            chemin_fichier.write_text(
                json.dumps(donnees, indent=2, ensure_ascii=False) + '\n', 'utf-8')

    print(f'\n{applique} corrections appliquees, {deja} deja en place, {erreurs} erreurs')
    return 1 if erreurs else 0


if __name__ == '__main__':
    sys.exit(main())
