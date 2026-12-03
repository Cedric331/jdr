#!/usr/bin/env python3
"""Construit et sert la file de traduction manuelle.

Tout ce qu'un gabarit ne sait pas traduire atterrit ici, identifie par une
empreinte stable du texte anglais. L'empreinte, et non un numero d'ordre,
parce que la file se reconstruit a chaque appel : un identifiant positionnel
se decalerait des qu'une entree change, et invaliderait les traductions deja
faites.

  file.py etat                    ce qui reste a traduire, par famille
  file.py lot <famille> [taille]  sort un lot a traduire
"""
import hashlib, json, re, sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from gabarits import ligne_d_attaque

RACINE = Path(__file__).resolve().parent.parent
ANGLAIS = RACINE / '08_donnees_json' / 'en'
TRADUCTIONS = Path(__file__).parent / 'traductions.json'
ATTAQUE = re.compile(r'^(Melee|Ranged|Melee or Ranged) (Weapon|Spell) Attack:')
CHAMPS = ('special_abilities', 'actions', 'legendary_actions', 'reactions')


def empreinte(texte):
    return hashlib.sha1(texte.encode('utf-8')).hexdigest()[:10]


def construire():
    """Renvoie {famille: {empreinte: {'en': ..., 'contexte': ...}}}."""
    monstres = json.loads((ANGLAIS / '5e-SRD-Monsters.json').read_text('utf-8'))
    objets = json.loads((ANGLAIS / '5e-SRD-Magic-Items.json').read_text('utf-8'))
    file = {f: {} for f in ('nom_monstre', 'nom_action', 'trait_langues',
                            'trait_degats', 'prose_monstre', 'nom_objet',
                            'prose_objet')}

    def ajouter(famille, texte, contexte):
        """Une entree par LIGNE, jamais par bloc.

        Un bloc de prose porte ses propres sauts de ligne, et une traduction
        rendue en un seul morceau risquerait de ne pas les restituer a
        l'identique. Ligne a ligne, la structure se reconstruit exactement, et
        les lignes qui se repetent d'une fiche a l'autre ne sont traduites
        qu'une fois.
        """
        for ligne in (texte or '').split('\n'):
            if ligne.strip():
                file[famille].setdefault(empreinte(ligne),
                                         {'en': ligne, 'contexte': contexte})

    for m in monstres:
        ajouter('nom_monstre', m['name'], f"{m.get('size','')} {m.get('type','')}")
        ajouter('trait_langues', m.get('languages'), m['name'])
        for champ in ('damage_vulnerabilities', 'damage_resistances',
                      'damage_immunities'):
            for v in (m.get(champ) or []):
                ajouter('trait_degats', v, champ)
        ajouter('prose_monstre', m.get('desc'), m['name'])
        for champ in CHAMPS:
            for a in (m.get(champ) or []):
                ajouter('nom_action', a.get('name', ''), m['name'])
                desc = a.get('desc', '')
                if not desc:
                    continue
                if ATTAQUE.match(desc):
                    decoupe = ligne_d_attaque(desc)
                    if decoupe is None:
                        ajouter('prose_monstre', desc, f"{m['name']} / {a.get('name','')}")
                    elif decoupe[1]:
                        ajouter('prose_monstre', decoupe[1], f"{m['name']} / {a.get('name','')}")
                else:
                    ajouter('prose_monstre', desc, f"{m['name']} / {a.get('name','')}")

    for o in objets:
        ajouter('nom_objet', o['name'], o.get('equipment_category', {}).get('name', ''))
        for p in (o.get('desc') or []):
            ajouter('prose_objet', p, o['name'])

    return file


def faites():
    return json.loads(TRADUCTIONS.read_text('utf-8')) if TRADUCTIONS.exists() else {}


def main():
    file, deja = construire(), faites()
    action = sys.argv[1] if len(sys.argv) > 1 else 'etat'

    if action == 'etat':
        total = reste = 0
        for famille, entrees in file.items():
            manquants = [c for c in entrees if c not in deja]
            car = sum(len(entrees[c]['en']) for c in manquants)
            print(f'{famille:16} {len(entrees):5} entrees  {len(manquants):5} a faire  {car:7} car.')
            total += len(entrees); reste += len(manquants)
        orphelines = [c for c in deja if not any(c in e for e in file.values())]
        print(f'\n{total - reste}/{total} traduits, {reste} restants'
              + (f', {len(orphelines)} traductions orphelines' if orphelines else ''))

    elif action == 'lot':
        famille = sys.argv[2]
        taille = int(sys.argv[3]) if len(sys.argv) > 3 else 60
        entrees = file[famille]
        manquants = [c for c in entrees if c not in deja][:taille]
        for c in manquants:
            e = entrees[c]
            print(f'{c}\t{e["contexte"]}\t{e["en"]}')
        print(f'--- {len(manquants)} entrees, {sum(len(entrees[c]["en"]) for c in manquants)} car. ---',
              file=sys.stderr)


if __name__ == '__main__':
    main()
