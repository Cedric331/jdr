"""Traduction deterministe des formules repetitives des fiches de creature.

Principe de surete : une chaine n'est renvoyee traduite que si le gabarit la
couvre ENTIEREMENT. Sinon la fonction renvoie None et l'appelant la range dans
la file de traduction manuelle. Une formule a moitie traduite serait pire
qu'une formule restee anglaise : elle passerait les controles sans etre juste.
"""
import json, re
from pathlib import Path

GLOSSAIRE = json.loads((Path(__file__).parent / 'glossaire.json').read_text('utf-8'))
DEGATS = GLOSSAIRE['degats_accordes']


def metres(pieds):
    """1 pied = 0,30 m, convention relevee dans les sorts francais."""
    v = int(pieds) * 0.3
    return (f'{v:.0f}' if abs(v - round(v)) < 1e-9 else f'{v:.2f}'.replace('.', ',')) + ' m'


_OUVERTURES = [
    (r'Melee or Ranged Weapon Attack:', "Attaque d'arme au corps à corps ou à distance :"),
    (r'Melee or Ranged Spell Attack:', 'Attaque de sort au corps à corps ou à distance :'),
    (r'Melee Weapon Attack:', "Attaque d'arme au corps à corps :"),
    (r'Ranged Weapon Attack:', "Attaque d'arme à distance :"),
    (r'Melee Spell Attack:', 'Attaque de sort au corps à corps :'),
    (r'Ranged Spell Attack:', 'Attaque de sort à distance :'),
]

CIBLES = {k: v for k, v in GLOSSAIRE['cibles_d_attaque'].items()
          if not k.startswith('_')}


def ligne_d_attaque(texte):
    """Traduit la formule d'attaque en tete d'une ligne.

    Renvoie (formule_francaise, reste_anglais) ou None si la tete n'est pas
    une formule d'attaque reconnue. Le reste, souvent une clause « If the
    target is a creature... », n'est PAS traduit ici : il part en file
    manuelle. Decouper ainsi garantit que les 532 formules du bestiaire sont
    rendues a l'identique, ce qu'une traduction phrase par phrase ne tiendrait
    pas sur 334 fiches.
    """
    reste = texte
    for motif, remplacement in _OUVERTURES:
        if re.match(motif, reste):
            sortie = remplacement
            reste = reste[len(re.match(motif, reste).group(0)):]
            break
    else:
        return None

    # +N to hit
    m = re.match(r'\s*([+-]\d+) to hit,', reste)
    if not m:
        return None
    sortie += f' {m.group(1)} au toucher,'
    reste = reste[m.end():]

    # allonge et/ou portee, dans l'ordre ou l'anglais les pose
    m = re.match(r'\s*reach (\d+) ft\. or range (\d+)/(\d+) ft\.,', reste)
    if m:
        sortie += (f' allonge {metres(m.group(1))} ou portée '
                   f'{metres(m.group(2))}/{metres(m.group(3))},')
    else:
        m = re.match(r'\s*reach (\d+) ft\.,', reste)
        if m:
            sortie += f' allonge {metres(m.group(1))},'
        else:
            m = re.match(r'\s*range (\d+)/(\d+) ft\.,', reste)
            if m:
                sortie += f' portée {metres(m.group(1))}/{metres(m.group(2))},'
            else:
                m = re.match(r'\s*range (\d+) ft\.,', reste)
                if not m:
                    return None
                sortie += f' portée {metres(m.group(1))},'
    reste = reste[m.end():]

    # La cible : tout ce qui precede « . Hit: ». La table est close, et un
    # segment absent fait echouer le gabarit plutot que d'etre devine.
    m = re.match(r'\s*(.+?)\.\s*(?=Hit:)', reste)
    if not m or m.group(1) not in CIBLES:
        return None
    sortie += f' {CIBLES[m.group(1)]}.'
    reste = reste[m.end():]

    # Hit: N (des) type damage[ plus N (des) type damage]*.
    m = re.match(r'\s*Hit:', reste)
    if not m:
        return None
    sortie += ' Touché :'
    reste = reste[m.end():]

    premier = True
    while True:
        m = re.match(r'\s*(?:(plus) )?(\d+)(?: \(([^)]+)\))? (\w+) damage', reste)
        if not m:
            return None
        if bool(m.group(1)) == premier:
            return None
        if m.group(4) not in DEGATS:
            return None
        liaison = ' plus' if m.group(1) else ''
        moyenne = f' ({m.group(3)})' if m.group(3) else ''
        sortie += f'{liaison} {m.group(2)}{moyenne} dégâts {DEGATS[m.group(4)]}'
        reste = reste[m.end():]
        premier = False
        if not re.match(r'\s*plus ', reste):
            break

    # La formule peut etre suivie d'une clause, soit apres un point, soit
    # rattachee par une virgule. Les deux cas se distinguent a la ponctuation.
    m = re.match(r'(\.|,)\s*', reste)
    if not m:
        return None
    suite = reste[m.end():]
    if not suite:
        return sortie + '.', ''
    return sortie + m.group(1), suite
