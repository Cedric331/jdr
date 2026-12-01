# syntax=docker/dockerfile:1

###############################################################################
# Synthese vocale locale (Piper)
#
# Pourquoi un conteneur a part : l'image applicative est sur Alpine, dont la
# bibliotheque C n'execute pas les binaires de Piper. Et surtout, la voix
# n'a aucune raison de vivre dans le meme processus que le jeu : elle se
# coupe, se remplace ou se desactive sans toucher au reste.
#
# Pourquoi local plutot qu'une API : une narration de jeu de role produit
# beaucoup de caracteres, et les services de synthese se facturent au
# caractere. Ici le cout est nul, le son ne depend pas du navigateur du
# joueur, et une partie reste jouable hors ligne.
#
# Pourquoi PLUSIEURS voix : une voix de narration est une affaire de gout,
# et aucune n'est bonne pour tout le monde. Les trois modeles embarques
# donnent quatre voix (upmc en porte deux), ce qui laisse le joueur
# choisir dans ses reglages. Le catalogue francais de Piper s'arrete a la
# qualite `medium` : c'est le plafond, pas un reglage.
###############################################################################
FROM python:3.12-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/*

RUN pip install --no-cache-dir piper-tts

# Les modeles sont embarques dans l'image : au demarrage, le service ne
# telecharge rien et fonctionne sans acces a Internet.
ARG BASE=https://huggingface.co/rhasspy/piper-voices/resolve/main/fr/fr_FR
RUN set -eu; \
    for m in siwis/medium/fr_FR-siwis-medium \
             tom/medium/fr_FR-tom-medium \
             upmc/medium/fr_FR-upmc-medium; do \
        nom="${m##*/}"; \
        court="$(echo "${nom}" | cut -d- -f2)"; \
        mkdir -p "/voix/${court}"; \
        curl -fsSL -o "/voix/${court}/modele.onnx"      "${BASE}/${m}.onnx"; \
        curl -fsSL -o "/voix/${court}/modele.onnx.json" "${BASE}/${m}.onnx.json"; \
    done

COPY serveur.py /serveur.py

ENV VOIX_RACINE=/voix \
    VOIX_DEFAUT=siwis \
    PORT=5000

EXPOSE 5000

# Un utilisateur sans privileges : ce service lit du texte venu du jeu.
RUN useradd --system --create-home piper
USER piper

CMD ["python", "/serveur.py"]
