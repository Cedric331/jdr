"""
docx vers markdown, pour les documents de reference du projet.

Pandoc n'est pas installe et ne doit pas le devenir : le projet n'a aucune
dependance hors Docker. Ce convertisseur ne vise pas le cas general, il vise
CES documents : titres, gras, listes a puces et tableaux. Les tableaux sont
l'essentiel ici, ils portent les ages, les talents et les langues.
"""
import re
import sys
import zipfile
from html import unescape
from xml.etree import ElementTree as ET

W = '{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'


def texte_du_run(run):
    """Le texte d'un run, avec son gras rendu en markdown."""
    morceaux = []
    for noeud in run.iter():
        if noeud.tag == W + 't':
            morceaux.append(noeud.text or '')
        elif noeud.tag == W + 'tab':
            morceaux.append(' ')
        elif noeud.tag == W + 'br':
            morceaux.append('\n')

    texte = ''.join(morceaux)
    if not texte.strip():
        return texte

    props = run.find(W + 'rPr')
    gras = props is not None and props.find(W + 'b') is not None

    if gras:
        # Le gras ne doit pas avaler les espaces de bord, sinon markdown
        # ne le reconnait pas.
        avant = texte[: len(texte) - len(texte.lstrip())]
        apres = texte[len(texte.rstrip()) :]
        return avant + '**' + texte.strip() + '**' + apres

    return texte


def texte_du_paragraphe(p):
    morceaux = [texte_du_run(r) for r in p.findall(W + 'r')]
    # Les hyperliens portent leurs runs dans un noeud a part.
    for lien in p.findall(W + 'hyperlink'):
        morceaux.extend(texte_du_run(r) for r in lien.findall(W + 'r'))

    texte = ''.join(morceaux)
    # Deux gras colles (« **a****b** ») viennent d'un decoupage Word.
    texte = texte.replace('****', '')
    return re.sub(r'[ \t]+', ' ', texte).strip()


def style(p):
    props = p.find(W + 'pPr')
    if props is None:
        return '', False

    nom = ''
    st = props.find(W + 'pStyle')
    if st is not None:
        nom = st.get(W + 'val') or ''

    puce = props.find(W + 'numPr') is not None
    return nom, puce


def niveau_de_titre(nom):
    m = re.match(r'^(?:Heading|Titre)(\d)$', nom)
    return int(m.group(1)) if m else None


def convertir(chemin):
    with zipfile.ZipFile(chemin) as z:
        racine = ET.fromstring(z.read('word/document.xml'))

    corps = racine.find(W + 'body')
    lignes = []

    for enfant in corps:
        if enfant.tag == W + 'p':
            nom, puce = style(enfant)
            texte = texte_du_paragraphe(enfant)

            if not texte:
                lignes.append('')
                continue

            niveau = niveau_de_titre(nom)
            if niveau is not None:
                lignes.append('')
                lignes.append('#' * min(niveau + 1, 6) + ' ' + texte.replace('**', ''))
                lignes.append('')
            elif puce:
                lignes.append('- ' + texte)
            else:
                lignes.append(texte)
                lignes.append('')

        elif enfant.tag == W + 'tbl':
            rangees = []
            for tr in enfant.findall(W + 'tr'):
                cellules = []
                for tc in tr.findall(W + 'tc'):
                    contenu = ' '.join(
                        texte_du_paragraphe(p) for p in tc.findall(W + 'p')
                    ).strip()
                    cellules.append(contenu.replace('|', '\\|'))
                if cellules:
                    rangees.append(cellules)

            if not rangees:
                continue

            largeur = max(len(r) for r in rangees)
            rangees = [r + [''] * (largeur - len(r)) for r in rangees]

            lignes.append('')
            lignes.append('| ' + ' | '.join(rangees[0]) + ' |')
            lignes.append('|' + '---|' * largeur)
            for r in rangees[1:]:
                lignes.append('| ' + ' | '.join(r) + ' |')
            lignes.append('')

    # Au plus une ligne vide d'affilee.
    sortie = []
    for ligne in lignes:
        if ligne == '' and sortie and sortie[-1] == '':
            continue
        sortie.append(ligne)

    # Les documents du projet partent a « ## » pour leur titre, la ou
    # l'importeur decoupe les sections sur le niveau 2. Tout remonte d'un
    # cran : sans cela, le document entier ne ferait qu'une seule section.
    remontees = []
    for ligne in sortie:
        m = re.match(r'^(#{2,6}) (.*)$', ligne)
        remontees.append(
            '#' * (len(m.group(1)) - 1) + ' ' + m.group(2) if m else ligne
        )

    return unescape('\n'.join(remontees).strip()) + '\n'


if __name__ == '__main__':
    sys.stdout.write(convertir(sys.argv[1]))
