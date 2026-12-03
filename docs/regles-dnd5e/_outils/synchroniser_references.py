#!/usr/bin/env python3
"""Realigne les references croisees francaises, l'anglais servant d'arbitre.

Les donnees du SRD repetent partout de petits objets {index, name, url} qui
pointent vers une entree definie ailleurs. Ces copies ont ete traduites
separement de l'entree qu'elles citent, donc elles ont derive : la meme
aptitude s'appelle « Conduit divin : Arme sacree » dans Features.json et
« Conduit Divin: Sacred Weapon » dans Levels.json.

Mais toute divergence n'est pas une derive. La source anglaise en porte
elle-meme : la sous-classe `lore` s'appelle « Lore » en entree canonique et
« College of Lore » la ou on la cite. Recopier le canonique y perdrait du sens.

D'ou la regle : on ne realigne une reference francaise QUE si la reference
anglaise correspondante est identique a son propre canonique. Si l'anglais
diverge, la divergence est voulue et le francais la garde.

L'`url` sert de cle plutot que l'`index` : plusieurs familles partagent le
meme index (« monk » est une classe ET une propriete d'arme). Une reference
sans canonique francais est laissee telle quelle, ce qui est le cas des objets
magiques tant qu'ils ne sont pas traduits.
"""
import json, sys
from pathlib import Path

RACINE = Path(__file__).resolve().parent.parent / '08_donnees_json'


def canonique(dossier):
    canon = {}
    for f in sorted((RACINE / dossier).glob('*.json')):
        for e in json.loads(f.read_text('utf-8')):
            if isinstance(e, dict) and e.get('url') and e.get('name'):
                canon[e['url']] = e['name']
    return canon


def realigner(fr, en, canonFr, canonEn, journal, racine=False):
    """Parcourt FR et EN en parallele ; les deux ont la meme forme."""
    if isinstance(fr, dict):
        if (not racine and 'name' in fr and fr.get('url') in canonFr
                and isinstance(en, dict) and 'name' in en):
            voulue = en['name'] != canonEn.get(en.get('url'))
            if not voulue and fr['name'] != canonFr[fr['url']]:
                journal.append((fr['name'], canonFr[fr['url']]))
                fr['name'] = canonFr[fr['url']]
        for k, v in fr.items():
            realigner(v, en.get(k) if isinstance(en, dict) else None,
                      canonFr, canonEn, journal)
    elif isinstance(fr, list):
        for i, v in enumerate(fr):
            realigner(v, en[i] if isinstance(en, list) and i < len(en) else None,
                      canonFr, canonEn, journal)


def main(ecrire=True):
    canonFr, canonEn = canonique('fr-FR'), canonique('en')
    total, gardees = [], 0

    for chemin in sorted((RACINE / 'fr-FR').glob('*.json')):
        fr = json.loads(chemin.read_text('utf-8'))
        en = json.loads((RACINE / 'en' / chemin.name).read_text('utf-8'))
        parIndexEn = {e['index']: e for e in en if isinstance(e, dict)}
        journal = []
        for e in fr:
            realigner(e, parIndexEn.get(e.get('index')), canonFr, canonEn,
                      journal, racine=True)
        if journal:
            print(f'{chemin.name[8:-5]:28} {len(journal):4} realignees')
            for avant, apres in list(dict.fromkeys(journal))[:3]:
                print(f'      {avant}  ->  {apres}')
            if ecrire:
                chemin.write_text(json.dumps(fr, indent=2, ensure_ascii=False) + '\n', 'utf-8')
        total += journal

    print(f'\n{len(total)} references realignees, {len(set(total))} distinctes'
          f'{"" if ecrire else "  (SIMULATION, rien ecrit)"}')
    return 0


if __name__ == '__main__':
    sys.exit(main(ecrire='--simuler' not in sys.argv))
