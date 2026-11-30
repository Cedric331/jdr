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
###############################################################################
FROM python:3.12-slim

# Voix par defaut. Les autres voix francaises de Piper s'installent en
# changeant ces deux valeurs et en reconstruisant : `tom` (masculine),
# `upmc`, `gilles`.
ARG VOIX=fr_FR-siwis-medium
ARG VOIX_CHEMIN=fr/fr_FR/siwis/medium

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/*

RUN pip install --no-cache-dir piper-tts

# Le modele est embarque dans l'image : au demarrage, le service ne
# telecharge rien et fonctionne sans acces a Internet.
RUN mkdir -p /voix \
    && BASE=https://huggingface.co/rhasspy/piper-voices/resolve/main/${VOIX_CHEMIN} \
    && curl -fsSL -o /voix/modele.onnx      "${BASE}/${VOIX}.onnx" \
    && curl -fsSL -o /voix/modele.onnx.json "${BASE}/${VOIX}.onnx.json"

COPY serveur.py /serveur.py

ENV VOIX_MODELE=/voix/modele.onnx \
    VOIX_NOM=${VOIX} \
    PORT=5000

EXPOSE 5000

# Un utilisateur sans privileges : ce service lit du texte venu du jeu.
RUN useradd --system --create-home piper
USER piper

CMD ["python", "/serveur.py"]
