"""Service de synthese vocale.

Un modele est charge UNE FOIS, a la premiere demande, puis garde. Le
chargement n'est pas le poste couteux : la SYNTHESE l'est. Mesure sur une
narration ordinaire de 1 768 caracteres, machine a seize coeurs : 7 s avec
`siwis`, 26 s avec `tom`, dont le modele echantillonne plus haut. En
production, sur un VPS qui en a bien moins, le delai de trente secondes de
l'application etait depasse et le repli gratuit disparaissait en silence.

D'ou le decoupage par PHRASES, synthetisees en parallele : c'est deja ainsi
que Piper travaille en interne, une phrase a la fois, et rien n'oblige a les
attendre l'une apres l'autre. Le meme texte passe de 26 a 12 secondes.
L'inference relache le verrou global de Python, donc les fils travaillent
vraiment en meme temps.

Le chargement est PARESSEUX parce que le catalogue compte plusieurs voix :
charger les trois modeles au demarrage tiendrait plusieurs centaines de
megaoctets en memoire pour des voix que personne n'ecoutera peut-etre.
Seule la voix par defaut est prete d'avance, pour que la premiere narration
de la soiree ne paie pas l'attente.

Volontairement ecrit sur la bibliotheque standard : ce service a trois
routes, et lui ajouter un cadre web serait trois cents megaoctets de plus
pour rien.
"""

import io
import json
import os
import sys
import threading
import wave
from concurrent.futures import ThreadPoolExecutor
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

import numpy as np
from piper import PiperVoice, SynthesisConfig

RACINE = os.environ.get("VOIX_RACINE", "/voix")
PORT = int(os.environ.get("PORT", "5000"))

# Le catalogue : quatre voix pour trois modeles, `upmc` en portant deux.
# Les libelles affiches au joueur sont construits par l'application, qui
# a le droit aux accents : ici on s'en tient a l'identifiant et au genre.
CATALOGUE = {
    "siwis": {"modele": "siwis", "locuteur": None, "genre": "f"},
    "jessica": {"modele": "upmc", "locuteur": 0, "genre": "f"},
    "tom": {"modele": "tom", "locuteur": None, "genre": "m"},
    "pierre": {"modele": "upmc", "locuteur": 1, "genre": "m"},
}

DEFAUT = os.environ.get("VOIX_DEFAUT", "siwis")

if DEFAUT not in CATALOGUE:
    DEFAUT = "siwis"

# Au-dela, ce n'est plus une narration : on refuse plutot que de faire
# tourner le processeur sur un texte envoye par erreur.
MAX_CARACTERES = 20_000

# Phrases synthetisees en meme temps. Borne a quatre : au-dela le gain se
# tasse, parce qu'onnxruntime occupe deja plusieurs coeurs pour une seule
# phrase, et une narration ne doit pas prendre toute la machine, qui fait
# aussi tourner le jeu.
FILS = max(1, min(4, int(os.environ.get("VOIX_FILS", "0")) or (os.cpu_count() or 1)))

_executeur = ThreadPoolExecutor(max_workers=FILS, thread_name_prefix="synthese")

_modeles = {}
_verrou = threading.Lock()


def charger(modele: str) -> PiperVoice:
    """Le modele, charge une seule fois meme si quatre joueurs le demandent
    en meme temps : le verrou evite de le charger quatre fois en parallele."""
    with _verrou:
        if modele not in _modeles:
            print(f"Chargement du modele {modele}...", flush=True)
            _modeles[modele] = PiperVoice.load(f"{RACINE}/{modele}/modele.onnx")

        return _modeles[modele]


def synthetiser(identifiant: str, texte: str) -> bytes:
    entree = CATALOGUE[identifiant]
    voix = charger(entree["modele"])
    reglage = SynthesisConfig(speaker_id=entree["locuteur"])

    # Piper decoupe deja en phrases pour phonemiser : on reprend SON
    # decoupage plutot que d'en inventer un, qui trancherait au mauvais
    # endroit sur une abreviation ou une enumeration.
    phrases = [p for p in voix.phonemize(texte) if p]

    def morceau(phonemes) -> np.ndarray:
        audio = voix.phoneme_ids_to_audio(voix.phonemes_to_ids(phonemes), reglage)

        if reglage.normalize_audio:
            crete = np.max(np.abs(audio))
            audio = np.zeros_like(audio) if crete < 1e-8 else audio / crete

        if reglage.volume != 1.0:
            audio = audio * reglage.volume

        return np.clip(audio, -1.0, 1.0)

    # L'ordre des resultats est celui des phrases, pas celui des fils :
    # `map` le garantit, et une narration remontee dans le desordre serait
    # pire qu'une narration lente.
    morceaux = list(_executeur.map(morceau, phrases))

    if not morceaux:
        return _wav(voix, b"")

    entier = np.concatenate(morceaux)

    return _wav(voix, (entier * 32767.0).astype("<i2").tobytes())


def _wav(voix: PiperVoice, pcm: bytes) -> bytes:
    """Le meme en-tete que celui qu'ecrivait Piper : 16 bits, mono, au
    taux d'echantillonnage du modele, qui n'est pas le meme pour tous."""
    tampon = io.BytesIO()

    with wave.open(tampon, "wb") as fichier:
        fichier.setnchannels(1)
        fichier.setsampwidth(2)
        fichier.setframerate(voix.config.sample_rate)
        fichier.writeframes(pcm)

    return tampon.getvalue()


def disponibles() -> list:
    return [
        {"id": identifiant, "genre": entree["genre"]}
        for identifiant, entree in CATALOGUE.items()
    ]


print(f"Preparation de la voix {DEFAUT}...", flush=True)
charger(CATALOGUE[DEFAUT]["modele"])
print(f"Voix {DEFAUT} prete sur le port {PORT}, {FILS} fils de synthese.", flush=True)


class Service(BaseHTTPRequestHandler):
    def do_GET(self):  # noqa: N802
        if self.path != "/sante":
            self.repondre(404, b"", "text/plain")
            return

        self.repondre(
            200,
            json.dumps(
                {
                    "pret": True,
                    # `voix` reste le nom de la voix servie par defaut :
                    # c'est ce que la salle affiche quand on ne choisit rien.
                    "voix": DEFAUT,
                    "defaut": DEFAUT,
                    "disponibles": disponibles(),
                }
            ).encode(),
            "application/json",
        )

    def do_POST(self):  # noqa: N802
        if self.path != "/synthese":
            self.repondre(404, b"", "text/plain")
            return

        taille = int(self.headers.get("Content-Length", 0))

        try:
            corps = json.loads(self.rfile.read(taille) or b"{}")
            texte = (corps.get("texte") or "").strip()
            demandee = (corps.get("voix") or "").strip()
        except (ValueError, UnicodeDecodeError, AttributeError):
            self.erreur("Corps illisible.")
            return

        if not texte:
            self.erreur("Aucun texte.")
            return

        if len(texte) > MAX_CARACTERES:
            self.erreur(f"Texte trop long (max {MAX_CARACTERES} caracteres).")
            return

        # Une voix inconnue n'est pas une panne : le joueur entend la voix
        # par defaut plutot qu'un silence inexplique.
        identifiant = demandee if demandee in CATALOGUE else DEFAUT

        try:
            audio = synthetiser(identifiant, texte)
        except Exception as e:  # noqa: BLE001
            print(f"Synthese en echec : {e}", file=sys.stderr, flush=True)
            self.erreur("La synthese a echoue.")
            return

        self.repondre(200, audio, "audio/wav")

    def erreur(self, message: str) -> None:
        self.repondre(
            400,
            json.dumps({"erreur": message}).encode(),
            "application/json",
        )

    def repondre(self, code: int, corps: bytes, type_contenu: str) -> None:
        self.send_response(code)
        self.send_header("Content-Type", type_contenu)
        self.send_header("Content-Length", str(len(corps)))
        self.end_headers()

        if corps:
            self.wfile.write(corps)

    def log_message(self, *args):
        """Silence : les journaux du jeu suffisent."""


if __name__ == "__main__":
    ThreadingHTTPServer(("0.0.0.0", PORT), Service).serve_forever()
