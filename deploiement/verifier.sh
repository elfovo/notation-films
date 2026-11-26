#!/usr/bin/env bash
# =============================================================================
# Contrôle d'un déploiement de la plateforme de notation (lancé par deployer.sh, ou à la main)
#   sudo ./verifier.sh [/var/www/notation-films]
# Chaque contrôle affiche ✔ ou ✘ ; le script s'arrête en erreur si un seul échoue.
# =============================================================================
set -uo pipefail
RACINE="${1:-/var/www/notation-films}"
URL="http://localhost"
UTILISATEUR=notation
echecs=0

controle() {
    local description="$1"; shift
    if "$@" >/dev/null 2>&1; then
        printf '  \033[32m✔\033[0m %s\n' "$description"
    else
        printf '  \033[31m✘\033[0m %s\n' "$description"
        echecs=$((echecs + 1))
    fi
}

echo "Application"
controle "la liste des films répond (200) et affiche des films" \
    bash -c "[[ \$(curl -s -w '%{http_code}' '$URL/index.php' | tail -c 3) == 200 ]] && curl -s '$URL/index.php' | grep -q '<h1>Films</h1>'"
controle "une entrée invalide donne une page 400 propre, sans message technique" \
    bash -c "[[ \$(curl -s -o /dev/null -w '%{http_code}' '$URL/film.php?id=abc') == 400 ]] && ! curl -s '$URL/film.php?id=abc' | grep -qiE 'warning|fatal|stack|exception'"
controle "les actions refusent la méthode GET (405)" bash -c "[[ \$(curl -s -o /dev/null -w '%{http_code}' '$URL/supprimer.php') == 405 ]]"

echo "En-têtes HTTP"
controle "politique de sécurité du contenu (CSP)" bash -c "curl -s -D - -o /dev/null '$URL/index.php' | grep -qi '^Content-Security-Policy:'"
controle "X-Content-Type-Options: nosniff" bash -c "curl -s -D - -o /dev/null '$URL/index.php' | grep -qi '^X-Content-Type-Options: nosniff'"
controle "aucune version de PHP annoncée (X-Powered-By absent)" bash -c "! curl -s -D - -o /dev/null '$URL/index.php' | grep -qi '^X-Powered-By'"
controle "aucune version d'Apache annoncée (Server: Apache)" bash -c "curl -s -D - -o /dev/null '$URL/index.php' | grep -qiE '^Server: Apache\s*$'"
controle "feuille de style compressée (gzip)" bash -c "curl -s -H 'Accept-Encoding: gzip' -D - -o /dev/null '$URL/style.css' | grep -qi '^Content-Encoding: gzip'"
controle "feuille de style mise en cache par le navigateur" bash -c "curl -s -D - -o /dev/null '$URL/style.css' | grep -qi '^Cache-Control: public'"

echo "Fichiers non publics"
controle "le code hors du dossier public est inaccessible (bootstrap.php → 404)" bash -c "[[ \$(curl -s -o /dev/null -w '%{http_code}' '$URL/bootstrap.php') == 404 ]]"
controle "les fichiers cachés sont refusés (.env → 403 ou 404)" bash -c "[[ \$(curl -s -o /dev/null -w '%{http_code}' '$URL/.env') =~ ^40[34]$ ]]"
controle "pas de liste des fichiers d'un dossier" bash -c "! curl -s '$URL/' | grep -qi 'Index of'"
controle "pas d'historique Git sur le serveur" test ! -e "$RACINE/current/.git"

echo "Droits et secrets"
controle "fichier de secrets lisible par root seul (600 root:root)" \
    bash -c "[[ \$(stat -c '%a %U:%G' /etc/notation-films/secrets.env) == '600 root:root' ]]"
controle "configuration PHP-FPM (identifiants) lisible par root seul (640 root:root)" \
    bash -c "[[ \$(stat -c '%a %U:%G' /etc/php/8.3/fpm/pool.d/notation-films.conf) == '640 root:root' ]]"
controle "l'utilisateur qui exécute PHP ne peut pas modifier le code" \
    bash -c "! runuser -u $UTILISATEUR -- test -w '$RACINE/current/app/src/Vue.php'"
controle "l'utilisateur qui exécute PHP ne peut pas lire les secrets" \
    bash -c "! runuser -u $UTILISATEUR -- test -r /etc/notation-films/secrets.env"
controle "l'utilisateur qui exécute PHP n'a pas de shell" bash -c "[[ \$(getent passwd $UTILISATEUR | cut -d: -f7) == /usr/sbin/nologin ]]"
controle "aucun mot de passe dans le journal des déploiements" \
    bash -c "! grep -qE '[A-Za-z0-9]{32}' /var/log/notation-films/deploiements.log"

echo "Base de données"
controle "MySQL n'écoute que sur 127.0.0.1" bash -c "[[ \$(mysql -N -e 'SELECT @@bind_address') == 127.0.0.1 ]]"
controle "LOAD DATA LOCAL désactivé" bash -c "[[ \$(mysql -N -e 'SELECT @@local_infile') == 0 ]]"
controle "aucun compte MySQL accessible depuis le réseau (hôte %, rôles exclus)" \
    bash -c "[[ \$(mysql -N -e \"SELECT COUNT(*) FROM mysql.user WHERE host = '%' AND account_locked = 'N'\") == 0 ]]"
controle "root se connecte seulement par le socket local (auth_socket)" \
    bash -c "[[ \$(mysql -N -e \"SELECT plugin FROM mysql.user WHERE user='root' AND host='localhost'\") == auth_socket ]]"
controle "journal des requêtes lentes activé" bash -c "[[ \$(mysql -N -e 'SELECT @@slow_query_log') == 1 ]]"

echo "Journaux"
controle "les erreurs PHP sont journalisées dans /var/log/notation-films" test -f /var/log/notation-films/php-erreurs.log
controle "rotation des journaux configurée" test -f /etc/logrotate.d/notation-films
controle "sauvegarde quotidienne de la base installée" test -x /etc/cron.daily/notation-films-sauvegarde

if [[ $echecs -gt 0 ]]; then
    printf '\n%s contrôle(s) en échec.\n' "$echecs"
    exit 1
fi
printf '\nTous les contrôles sont réussis.\n'
