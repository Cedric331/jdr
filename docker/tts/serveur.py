"""Service de synthese vocale.

Le modele est charge UNE FOIS au demarrage : c'est la seule operation
couteuse, environ une demi-seconde. Ensuite la synthese tourne a plus de
cinquante fois le temps reel, ce qui rend la generation a la demande
imperceptible pour le joueur.

Volontairement ecrit sur la bibliotheque standard : ce service a une seule
route, et lui ajouter un cadre web serait trois cents megaoctets de plus
pour rien.
"""

import io
import json
import os
import sys
import wave
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

from piper import PiperVoice

MODELE = os.environ.get("VOIX_MODELE", "/voix/modele.onnx")
NOM = os.environ.get("VOIX_NOM", "inconnue")
PORT = int(os.environ.get("PORT", "5000"))

# Au-dela, ce n'est plus une narration : on refuse plutot que de faire
# tourner le processeur sur un texte envoye par erreur.
MAX_CARACTERES = 20_000

print(f"Chargement de la voix {NOM}...", flush=True)
VOIX = PiperVoice.load(MODELE)
print(f"Voix {NOM} prete sur le port {PORT}.", flush=True)


def synthetiser(texte: str) -> bytes:
    tampon = io.BytesIO()

    with wave.open(tampon, "wb") as fichier:
        VOIX.synthesize_wav(texte, fichier)

    return tampon.getvalue()


class Service(BaseHTTPRequestHandler):
    def do_GET(self):  # noqa: N802
        if self.path != "/sante":
            self.repondre(404, b"", "text/plain")
            return

        self.repondre(
            200,
            json.dumps({"voix": NOM, "pret": True}).encode(),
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
        except (ValueError, UnicodeDecodeError):
            self.erreur("Corps illisible.")
            return

        if not texte:
            self.erreur("Aucun texte.")
            return

        if len(texte) > MAX_CARACTERES:
            self.erreur(f"Texte trop long (max {MAX_CARACTERES} caracteres).")
            return

        try:
            audio = synthetiser(texte)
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
