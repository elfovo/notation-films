#!/bin/bash
# Sauvegarde quotidienne de la base notation_films (installé dans /etc/cron.daily par deployer.sh)
# Copie compressée, lisible par root seul, conservée 7 jours.
set -euo pipefail
umask 077
DOSSIER=/var/backups/notation-films
mkdir -p "$DOSSIER"
fichier="$DOSSIER/notation_films-$(date +%F).sql.gz"
mysqldump --single-transaction --routines --triggers notation_films | gzip -9 > "$fichier"
find "$DOSSIER" -name 'notation_films-*.sql.gz' -mtime +7 -delete
