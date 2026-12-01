"""Service de synthese vocale.

Un modele est charge UNE FOIS, a la premiere demande, puis garde : c'est la
seule operation couteuse, environ une demi-seconde. Ensuite la synthese
tourne a plus de cinquante fois le temps reel, ce qui rend la generation a
la demande imperceptible pour le joueur.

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
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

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

    tampon = io.BytesIO()

    with wave.open(tampon, "wb") as fichier:
        voix.synthesize_wav(
            texte,
            fichier,
            syn_config=SynthesisConfig(speaker_id=entree["locuteur"]),
        )

    return tampon.getvalue()


def disponibles() -> list:
    return [
        {"id": identifiant, "genre": entree["genre"]}
        for identifiant, entree in CATALOGUE.items()
    ]


print(f"Preparation de la voix {DEFAUT}...", flush=True)
charger(CATALOGUE[DEFAUT]["modele"])
print(f"Voix {DEFAUT} prete sur le port {PORT}.", flush=True)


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
