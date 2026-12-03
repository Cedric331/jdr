#!/usr/bin/env python3
"""Fabrique fr-FR/5e-SRD-Monsters.json et 5e-SRD-Magic-Items.json.

Trois sources, et une seule par terme :
  - les donnees fr-FR deja traduites, pour tout ce qui est reference croisee
    (equipement, etats, competences, types de degats) ;
  - glossaire.json, pour les listes closes propres aux creatures ;
  - traductions.json, pour les noms et la prose traduits a la main.

Une chaine sans traduction est laissee en anglais et COMPTEE. Le controle
final refuse un fichier qui en contiendrait : mieux vaut un assemblage qui
echoue qu'un bestiaire a moitie francais qui passe inapercu.
"""
import json, re, sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from gabarits import ligne_d_attaque, metres
from file import empreinte

RACINE = Path(__file__).resolve().parent.parent / '08_donnees_json'
OUTILS = Path(__file__).parent
GLOSSAIRE = json.loads((OUTILS / 'glossaire.json').read_text('utf-8'))
TRAD = json.loads((OUTILS / 'traductions.json').read_text('utf-8'))
ATTAQUE = re.compile(r'^(Melee|Ranged|Melee or Ranged) (Weapon|Spell) Attack:')
CHAMPS = ('special_abilities', 'actions', 'legendary_actions', 'reactions')

manquants = []


def t(texte):
    """Traduction manuelle d'une chaine, ou la chaine telle quelle."""
    if not texte or not texte.strip():
        return texte
    cle = empreinte(texte)
    if cle in TRAD:
        return TRAD[cle]
    manquants.append(texte)
    return texte


def canon_fr():
    """Nom francais de chaque entree, indexe par l'url que cite l'anglais.

    L'url vient de la version ANGLAISE, pas de la francaise : plusieurs
    fichiers fr-FR ont perdu ce champ a la traduction (les types de degats,
    entre autres). Les references imbriquees dans les fiches de creature, elles,
    portent toujours l'url anglaise. On apparie donc par `index`, fichier par
    fichier, et on retient l'url anglaise comme cle.
    """
    c = {}
    for f in sorted((RACINE / 'fr-FR').glob('*.json')):
        source = RACINE / 'en' / f.name
        if not source.exists():
            continue
        fr = {e['index']: e for e in json.loads(f.read_text('utf-8'))
              if isinstance(e, dict) and e.get('index')}
        for e in json.loads(source.read_text('utf-8')):
            if isinstance(e, dict) and e.get('url') and e['index'] in fr:
                nom = fr[e['index']].get('name')
                if nom:
                    c[e['url']] = nom
    return c


CANON = canon_fr()


def reference(o):
    """Traduit un {index, name, url} par son entree canonique francaise."""
    if isinstance(o, dict) and o.get('url') in CANON:
        o = dict(o)
        o['name'] = CANON[o['url']]
    return o


def distances(texte):
    """Convertit les pieds en metres dans une chaine libre."""
    texte = re.sub(r'(\d+)/(\d+) ft\.?',
                   lambda m: f'{metres(m.group(1))}/{metres(m.group(2))}', texte)
    return re.sub(r'(\d+) (?:ft\.|feet|foot)',
                  lambda m: metres(m.group(1)), texte)


def prose(texte):
    """Traduit un bloc, ligne par ligne, sauts de ligne preserves."""
    sorties = []
    for ligne in (texte or '').split('\n'):
        if not ligne.strip():
            sorties.append(ligne)
            continue
        if ATTAQUE.match(ligne):
            decoupe = ligne_d_attaque(ligne)
            if decoupe is not None:
                formule, suite = decoupe
                sorties.append(formule + (' ' + t(suite) if suite else ''))
                continue
        sorties.append(t(ligne))
    return '\n'.join(sorties)


def usage(u):
    if not u:
        return u
    u = dict(u)
    libelle = {'recharge on roll': 'recharge sur un jet',
               'per day': 'par jour',
               'recharge after rest': 'recharge après un repos'}
    u['type'] = libelle.get(u['type'], u['type'])
    if u.get('rest_types'):
        u['rest_types'] = [{'short': 'court', 'long': 'long'}.get(r, r)
                           for r in u['rest_types']]
    return u


def bloc(a):
    a = dict(a)
    a['name'] = t(a['name'])
    if a.get('desc'):
        a['desc'] = prose(a['desc'])
    if a.get('usage'):
        a['usage'] = usage(a['usage'])
    for cle in ('damage', 'attacks', 'actions', 'action_options', 'options'):
        if cle in a:
            a[cle] = parcourir(a[cle])
    if a.get('dc'):
        a['dc'] = parcourir(a['dc'])
    return a


def parcourir(o):
    """Traduit en profondeur les references et les sous-blocs."""
    if isinstance(o, list):
        return [parcourir(v) for v in o]
    if isinstance(o, dict):
        if o.get('url') in CANON:
            return reference(o)
        return {k: (t(v) if k in ('name', 'desc') and isinstance(v, str)
                    else parcourir(v))
                for k, v in o.items()}
    return o


def monstre(m):
    g = GLOSSAIRE
    fr = dict(m)
    fr['name'] = t(m['name'])
    fr['size'] = g['taille'].get(m.get('size'), m.get('size'))
    fr['type'] = g['type'].get(m.get('type'), m.get('type'))
    if m.get('subtype'):
        fr['subtype'] = g['sous_type'].get(m['subtype'], m['subtype'])
    fr['alignment'] = g['alignement'].get(m.get('alignment'), m.get('alignment'))
    fr['speed'] = {g['vitesse'].get(k, k): (distances(v) if isinstance(v, str) else v)
                   for k, v in (m.get('speed') or {}).items()}
    fr['senses'] = {g['sens'].get(k, k): (distances(v) if isinstance(v, str) else v)
                    for k, v in (m.get('senses') or {}).items()}
    fr['armor_class'] = [
        dict(a, type=g['classe_armure'].get(a.get('type'), a.get('type')),
             **({'armor': [reference(x) for x in a['armor']]} if a.get('armor') else {}),
             **({'spell': reference(a['spell'])} if a.get('spell') else {}))
        for a in (m.get('armor_class') or [])]
    fr['proficiencies'] = [dict(p, proficiency=reference(p['proficiency']))
                           for p in (m.get('proficiencies') or [])]
    fr['condition_immunities'] = [reference(c) for c in (m.get('condition_immunities') or [])]
    for champ in ('damage_vulnerabilities', 'damage_resistances', 'damage_immunities'):
        fr[champ] = [t(v) for v in (m.get(champ) or [])]
    if m.get('languages'):
        fr['languages'] = t(m['languages'])
    if m.get('desc'):
        fr['desc'] = prose(m['desc'])
    for champ in CHAMPS:
        if m.get(champ):
            fr[champ] = [bloc(a) for a in m[champ]]
    return fr


def objet(o):
    fr = dict(o)
    fr['name'] = t(o['name'])
    if o.get('equipment_category'):
        fr['equipment_category'] = reference(o['equipment_category'])
    if o.get('rarity', {}).get('name'):
        fr['rarity'] = dict(o['rarity'],
                            name=GLOSSAIRE['rarete'].get(o['rarity']['name'],
                                                         o['rarity']['name']))
    if o.get('desc'):
        fr['desc'] = [prose(p) for p in o['desc']]
    if o.get('variants'):
        fr['variants'] = [reference(v) for v in o['variants']]
    return fr


def main():
    for fichier, transforme in (('5e-SRD-Monsters.json', monstre),
                                ('5e-SRD-Magic-Items.json', objet)):
        source = json.loads((RACINE / 'en' / fichier).read_text('utf-8'))
        avant = len(manquants)
        sortie = [transforme(e) for e in source]
        (RACINE / 'fr-FR' / fichier).write_text(
            json.dumps(sortie, indent=2, ensure_ascii=False) + '\n', 'utf-8')
        print(f'{fichier[8:-5]:16} {len(sortie):4} entrees, '
              f'{len(manquants) - avant:5} chaines sans traduction')

    distinctes = list(dict.fromkeys(manquants))
    print(f'\n{len(manquants)} chaines non traduites, {len(distinctes)} distinctes')
    for s in distinctes[:5]:
        print(f'   {s[:100]}')
    return 1 if manquants else 0


if __name__ == '__main__':
    sys.exit(main())
