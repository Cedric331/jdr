#!/usr/bin/env python3
"""Regenere les fiches Markdown de monstres et d'objets magiques, en francais.

Les fiches sont DERIVEES du JSON francais, jamais editees a la main : c'est la
seule facon de garantir qu'une correction de traduction se retrouve partout.
Le style suit celui des fiches deja francaises du pack (03_sorts/).
"""
import json, sys
from pathlib import Path

RACINE = Path(__file__).resolve().parent.parent
DONNEES = RACINE / '08_donnees_json' / 'fr-FR'
CHAMPS = (('special_abilities', 'Traits'), ('actions', 'Actions'),
          ('legendary_actions', 'Actions légendaires'), ('reactions', 'Réactions'))


def modificateur(valeur):
    m = (valeur - 10) // 2
    return f'{valeur} ({m:+d})'


def facteur(fp):
    return {0.125: '1/8', 0.25: '1/4', 0.5: '1/2'}.get(fp, f'{fp:g}')


def classe_armure(m):
    rendus = []
    for a in (m.get('armor_class') or []):
        detail = a.get('type', '')
        if a.get('armor'):
            detail += ' : ' + ', '.join(x['name'] for x in a['armor'])
        elif a.get('spell'):
            detail += ' : ' + a['spell']['name']
        elif a.get('condition'):
            detail += ' : ' + a['condition']['name']
        rendus.append(f"{a['value']} ({detail})" if detail else str(a['value']))
    return ', '.join(rendus)


def maitrises(m, prefixe):
    """Competences ou jets de sauvegarde, rendus « Nom +N »."""
    sorties = []
    for p in (m.get('proficiencies') or []):
        nom = p['proficiency']['name']
        if nom.startswith(prefixe):
            sorties.append(f"{nom[len(prefixe):]} {p['value']:+d}")
    return ', '.join(sorties)


def monstre(m):
    lignes = ['<!-- Fiche de créature SRD 5.1, traduite en français -->', '',
              f"# {m['name']}", '']
    sous = f" ({m['subtype']})" if m.get('subtype') else ''
    lignes += [f"*{m['size']} {m['type']}{sous}, {m['alignment']}* "
               f"(EN : {m['index'].replace('-', ' ')})", '']

    lignes.append(f"- **Classe d'armure** {classe_armure(m)}")
    lignes.append(f"- **Points de vie** {m['hit_points']} ({m['hit_dice']})")
    vitesse = ', '.join(f'{k} {v}' for k, v in (m.get('speed') or {}).items())
    lignes += [f'- **Vitesse** {vitesse}', '']

    lignes += ['| FOR | DEX | CON | INT | SAG | CHA |', '|---|---|---|---|---|---|',
               '| ' + ' | '.join(modificateur(m[c]) for c in (
                   'strength', 'dexterity', 'constitution',
                   'intelligence', 'wisdom', 'charisma')) + ' |', '']

    for libelle, prefixe in (('Jets de sauvegarde', 'Jet de sauvegarde : '),
                             ('Compétences', 'Compétence : ')):
        if (valeur := maitrises(m, prefixe)):
            lignes.append(f'- **{libelle}** {valeur}')
    for libelle, champ in (('Vulnérabilités', 'damage_vulnerabilities'),
                           ('Résistances', 'damage_resistances'),
                           ('Immunités aux dégâts', 'damage_immunities')):
        if m.get(champ):
            lignes.append(f"- **{libelle}** {', '.join(m[champ])}")
    if m.get('condition_immunities'):
        lignes.append('- **Immunités aux états** '
                      + ', '.join(c['name'] for c in m['condition_immunities']))
    sens = ', '.join(f'{k} {v}' for k, v in (m.get('senses') or {}).items())
    lignes.append(f'- **Sens** {sens}')
    lignes.append(f"- **Langues** {m.get('languages') or '—'}")
    lignes.append(f"- **Facteur de puissance** {facteur(m['challenge_rating'])} "
                  f"({m['xp']} XP), bonus de maîtrise +{m['proficiency_bonus']}")

    if m.get('desc'):
        lignes += ['', m['desc']]

    for champ, titre in CHAMPS:
        if not m.get(champ):
            continue
        lignes += ['', f'## {titre}', '']
        for a in m[champ]:
            usage = ''
            if a.get('usage'):
                u = a['usage']
                if u.get('min_value'):
                    usage = f" (recharge {u['min_value']}-6)"
                elif u.get('times'):
                    usage = f" ({u['times']}/jour)"
                elif u.get('rest_types'):
                    usage = ' (recharge après un repos '\
                            + ' ou '.join(u['rest_types']) + ')'
                else:
                    usage = f" ({u['type']})"
            lignes.append(f"***{a['name']}{usage}.*** {a.get('desc', '')}")
            lignes.append('')
        lignes.pop()

    return '\n'.join(lignes) + '\n'


def objet(o):
    categorie = o.get('equipment_category', {}).get('name', '')
    rarete = o.get('rarity', {}).get('name', '')
    blocs = ['<!-- Objet magique SRD 5.1, traduit en français -->',
             f"# {o['name']}",
             f"*{categorie}, rareté : {rarete}* (EN : {o['index'].replace('-', ' ')})"]
    blocs += [p for p in (o.get('desc') or []) if p.strip()]
    return '\n\n'.join(blocs) + '\n'


def main():
    ecrits = 0
    for fichier, dossier, rendu in (
            ('5e-SRD-Monsters.json', '06_monstres', monstre),
            ('5e-SRD-Magic-Items.json', '05_objets_magiques', objet)):
        cible = RACINE / dossier
        for e in json.loads((DONNEES / fichier).read_text('utf-8')):
            (cible / f"{e['index']}.md").write_text(rendu(e), 'utf-8')
            ecrits += 1
        print(f'{dossier} : fiches regenerees')
    print(f'{ecrits} fiches ecrites')


if __name__ == '__main__':
    sys.exit(main())
