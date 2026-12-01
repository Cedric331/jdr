#!/bin/bash
#
# Emet le certificat TLS, puis le renouvelle.
#
# Il y a un probleme d'oeuf et de poule : nginx refuse de demarrer si le
# certificat n'existe pas, et Let's Encrypt a besoin de nginx pour repondre
# au defi. On le casse en posant d'abord un certificat auto-signe jetable,
# juste assez pour que nginx demarre, puis en le remplacant par le vrai.
#
#   ./docker/certificat.sh emettre     une seule fois, a l'installation
#   ./docker/certificat.sh renouveler  depuis le cron, tous les jours
#
# Le renouvellement passe par le repertoire de defi servi par nginx : aucune
# coupure, le jeu continue de tourner pendant l'operation.

set -euo pipefail

RACINE="$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)"
cd "$RACINE"

COMPOSE="docker compose -f ${COMPOSE_FILE:-compose.prod.yaml}"

lire_env() {
    [ -f "$RACINE/.env" ] || return 0
    sed -n "s/^$1=//p" "$RACINE/.env" | tail -1 | tr -d "\"'"
}

DOMAINE="${JDR_DOMAINE:-$(lire_env JDR_DOMAINE)}"
COURRIEL="${CERTBOT_EMAIL:-$(lire_env CERTBOT_EMAIL)}"

if [ -z "$DOMAINE" ]; then
    echo "ECHEC: JDR_DOMAINE n'est pas renseigne dans .env" >&2
    exit 1
fi

emettre() {
    if [ -z "$COURRIEL" ]; then
        echo "ECHEC: renseignez CERTBOT_EMAIL dans .env (Let's Encrypt y previent" >&2
        echo "       si un renouvellement echoue, c'est le seul avertissement)." >&2
        exit 1
    fi

    echo "==> Certificat jetable, le temps que nginx accepte de demarrer"
    $COMPOSE run --rm --entrypoint sh certbot -c "
        mkdir -p /etc/letsencrypt/live/$DOMAINE &&
        openssl req -x509 -nodes -newkey rsa:2048 -days 1 \
            -keyout /etc/letsencrypt/live/$DOMAINE/privkey.pem \
            -out /etc/letsencrypt/live/$DOMAINE/fullchain.pem \
            -subj '/CN=$DOMAINE' 2>/dev/null"

    echo "==> Demarrage du serveur web"
    $COMPOSE up -d web

    # Certbot refuse de reprendre un repertoire live/ qu'il n'a pas cree et
    # s'arrete sur « live directory exists », en laissant derriere lui un
    # fichier de renouvellement qui fera suffixer la lignee suivante en
    # « -0001 ». nginx chercherait alors un chemin qui n'existe pas. On ecarte
    # donc le jetable : nginx l'a deja charge en memoire et continue de servir
    # pendant toute l'operation.
    $COMPOSE run --rm --entrypoint sh certbot -c "
        rm -rf /etc/letsencrypt/jetable &&
        mv /etc/letsencrypt/live/$DOMAINE /etc/letsencrypt/jetable"

    # Le defi se joue en HTTP sur le port 80 : le domaine doit deja pointer
    # sur cette machine, sinon Let's Encrypt interroge quelqu'un d'autre.
    echo "==> Demande du vrai certificat pour $DOMAINE"
    if ! $COMPOSE run --rm certbot certonly \
        --webroot -w /var/www/certbot \
        -d "$DOMAINE" \
        --email "$COURRIEL" \
        --agree-tos --no-eff-email
    then
        # Sans cette remise en place, nginx tournerait encore mais ne saurait
        # plus redemarrer : ses fichiers de certificat auraient disparu.
        echo "==> Echec : remise en place du certificat jetable" >&2
        $COMPOSE run --rm --entrypoint sh certbot -c "
            rm -rf /etc/letsencrypt/live/$DOMAINE &&
            mv /etc/letsencrypt/jetable /etc/letsencrypt/live/$DOMAINE"
        exit 1
    fi

    $COMPOSE run --rm --entrypoint sh certbot -c "rm -rf /etc/letsencrypt/jetable"

    echo "==> Rechargement de nginx"
    $COMPOSE exec web nginx -s reload

    echo "Certificat en place pour $DOMAINE."
}

renouveler() {
    # Certbot ne fait rien tant que l'echeance est loin : on peut l'appeler
    # tous les jours sans rien consommer.
    $COMPOSE run --rm certbot renew --webroot -w /var/www/certbot

    # Recharger meme si rien n'a bouge ne coute rien, et oublier de le faire
    # apres un renouvellement laisserait nginx servir l'ancien certificat
    # jusqu'au prochain redemarrage, c'est-a-dire jusqu'a l'expiration.
    $COMPOSE exec web nginx -s reload 2>/dev/null || true
}

case "${1:-}" in
    emettre)    emettre ;;
    renouveler) renouveler ;;
    *)
        echo "Usage: $0 {emettre|renouveler}" >&2
        exit 1
        ;;
esac
