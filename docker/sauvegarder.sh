#!/bin/bash
#
# Sauvegarde la base, EN PLUS de l'instantane du fournisseur, jamais a sa
# place : un instantane de disque pris sur une base en ecriture n'est
# coherent que par chance, et ne se restaure pas partiellement.
#
# Le dump part du conteneur mysql et non du conteneur applicatif : l'image
# Alpine porte le client de MariaDB, qui ne sait pas s'authentifier aupres de
# MySQL 8 (« caching_sha2_password could not be loaded »). Le serveur, lui,
# sait toujours se dumper lui-meme.
#
# Appel depuis le cron de la machine :
#   30 4 * * * cd /srv/jdr && ./docker/sauvegarder.sh >> /var/log/jdr-sauvegarde.log 2>&1
#
# Usage : ./docker/sauvegarder.sh [retention_en_jours]

# `pipefail` est le coeur du sujet, et il impose bash : sans lui, le code de
# sortie d'un `mysqldump | gzip` est celui de gzip, qui reussit toujours, et
# une sauvegarde vide s'annoncerait comme un succes. Un fichier tronque est
# pire que pas de fichier, il inspire confiance et ne restaure rien.
#
# `set -o pipefail` est un builtin special : sous un shell qui l'ignore, il
# ne se rattrape pas par un `|| true`, il termine le script. D'ou bash, que
# le VPS a de toute facon.
set -euo pipefail

RACINE="$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)"
cd "$RACINE"

COMPOSE_FILE="${COMPOSE_FILE:-compose.prod.yaml}"
DESTINATION="${JDR_SAUVEGARDES:-$RACINE/sauvegardes}"
RETENTION="${1:-14}"

# Taille en dessous de laquelle le dump est forcement anormal. Une base de
# jeu vide pese deja plusieurs kilo-octets une fois les migrations passees.
PLANCHER_OCTETS=2048

# On LIT le .env, on ne le source pas. Deux raisons : sourcer executerait son
# contenu comme du shell, donc une valeur contenant des accents graves
# s'executerait, et surtout le fichier ecraserait ce que l'appelant a pose
# dans l'environnement, ce qui rend le script intestable.
lire_env() {
    [ -f "$RACINE/.env" ] || return 0
    sed -n "s/^$1=//p" "$RACINE/.env" | tail -1 | tr -d "\"'"
}

BASE="${DB_DATABASE:-$(lire_env DB_DATABASE)}"
UTILISATEUR="${DB_USERNAME:-$(lire_env DB_USERNAME)}"
MOT_DE_PASSE="${DB_PASSWORD:-$(lire_env DB_PASSWORD)}"

BASE="${BASE:-jdr}"
UTILISATEUR="${UTILISATEUR:-jdr}"

mkdir -p "$DESTINATION"
FICHIER="$DESTINATION/jdr-$(date +%Y-%m-%d-%H%M).sql.gz"

echo "$(date '+%F %T')  Sauvegarde vers $FICHIER"

# --single-transaction evite de verrouiller les tables : la sauvegarde peut
# tourner pendant une partie sans la figer.
if ! docker compose -f "$COMPOSE_FILE" exec -T \
        -e MYSQL_PWD="$MOT_DE_PASSE" mysql \
        mysqldump --single-transaction --quick --no-tablespaces \
                  -u"$UTILISATEUR" "$BASE" \
        | gzip > "$FICHIER"; then
    rm -f "$FICHIER"
    echo "ECHEC: le dump n'a pas abouti, rien n'a ete ecrit." >&2
    exit 1
fi

TAILLE=$(wc -c < "$FICHIER")

if [ "$TAILLE" -lt "$PLANCHER_OCTETS" ]; then
    rm -f "$FICHIER"
    echo "ECHEC: dump anormalement petit ($TAILLE octets), rejete." >&2
    exit 1
fi

echo "$(date '+%F %T')  Ecrit, $((TAILLE / 1024)) Ko"

# Sans rotation, le menage fait sur l'audio se reconstituerait ici, plus
# lentement mais tout aussi surement.
if [ "$RETENTION" -gt 0 ]; then
    RETIREES=$(find "$DESTINATION" -maxdepth 1 -name 'jdr-*.sql.gz' -mtime "+$RETENTION" -print -delete | wc -l)
    [ "$RETIREES" -gt 0 ] && echo "$(date '+%F %T')  $RETIREES sauvegardes retirees (> $RETENTION jours)"
fi

exit 0
