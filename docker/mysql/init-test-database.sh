#!/bin/sh
# Pest tourne sur une base separee pour qu'un `migrate:fresh` de test ne vide
# jamais la partie en cours. Cree une seule fois, a la naissance du volume.
set -eu

DB_NAME="${MYSQL_DATABASE:-jdr}_testing"
DB_USER="${MYSQL_USER:-jdr}"

mysql --protocol=socket -uroot -p"${MYSQL_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'%';
FLUSH PRIVILEGES;
SQL

echo "Base de test ${DB_NAME} prete."
