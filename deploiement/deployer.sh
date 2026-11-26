#!/usr/bin/env bash
# =============================================================================
# Déploiement de la plateforme de notation de films (PHP 8.3 + MySQL 8) sur Ubuntu Server 24.04 LTS
#
# Usage (en root, sur le serveur) :
#   sudo ./deployer.sh [--version REF] [--domaine NOM] [--https EMAIL] [--donnees-test] [--depot URL]
#   sudo ./deployer.sh --retour-arriere        # revient à la version précédente
#
# Ce que fait le script, dans l'ordre :
#   1. installe et met à jour les paquets (Apache, PHP-FPM, MySQL, Git, Composer)
#   2. crée l'utilisateur système « notation » qui exécute l'application (et rien d'autre)
#   3. clone le dépôt Git dans un nouveau dossier de version (releases/AAAAMMJJ-HHMMSS)
#   4. installe les dépendances PHP avec Composer (sans les outils de développement)
#   5. génère les mots de passe MySQL (première fois) et les range dans un fichier lisible par root seul
#   6. initialise la base (première fois), charge les données de test si demandé, crée les comptes MySQL
#   7. configure PHP-FPM, Apache, MySQL, la rotation des journaux, la sauvegarde et le pare-feu
#   8. vérifie la syntaxe PHP, bascule sur la nouvelle version, puis contrôle le site ;
#      en cas d'échec du contrôle, revient automatiquement à la version précédente
#
# Sécurité (recommandations ANSSI) : aucun secret n'est affiché, écrit dans un journal ni passé en
# argument de commande (visible dans la liste des processus) ; fichiers créés avec umask 027 ;
# code en lecture seule pour l'utilisateur qui exécute PHP ; moindre privilège partout.
# =============================================================================

set -Eeuo pipefail
umask 027
IFS=$'\n\t'

# ---------- Paramètres ----------
DEPOT="https://github.com/elfovo/notation-films.git"
VERSION="main"
DOMAINE="localhost"
EMAIL_HTTPS=""
DONNEES_TEST=0
RETOUR_ARRIERE=0

RACINE=/var/www/notation-films
SECRETS_DOSSIER=/etc/notation-films
SECRETS="$SECRETS_DOSSIER/secrets.env"
UTILISATEUR=notation
JOURNAUX=/var/log/notation-films
SESSIONS=/var/lib/notation-films/sessions
PHP=8.3
VERSIONS_CONSERVEES=3

usage() {
    sed -n '4,8p' "$0" | sed 's/^# \{0,1\}//'
    exit "${1:-0}"
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --depot) DEPOT="$2"; shift 2 ;;
        --version) VERSION="$2"; shift 2 ;;
        --domaine) DOMAINE="$2"; shift 2 ;;
        --https) EMAIL_HTTPS="$2"; shift 2 ;;
        --donnees-test) DONNEES_TEST=1; shift ;;
        --retour-arriere) RETOUR_ARRIERE=1; shift ;;
        -h|--help) usage 0 ;;
        *) echo "Option inconnue : $1" >&2; usage 1 ;;
    esac
done

# Contrôle des valeurs reçues : elles finissent dans des chemins et des fichiers de configuration
[[ "$VERSION" =~ ^[A-Za-z0-9._/-]+$ ]] || { echo "Version invalide : $VERSION" >&2; exit 1; }
[[ "$DOMAINE" =~ ^[A-Za-z0-9.-]+$ ]] || { echo "Domaine invalide : $DOMAINE" >&2; exit 1; }
[[ -z "$EMAIL_HTTPS" || "$EMAIL_HTTPS" =~ ^[^@[:space:]]+@[^@[:space:]]+$ ]] || { echo "Email invalide" >&2; exit 1; }

# ---------- Outils ----------
ETAPE="démarrage"
etape() {
    ETAPE="$1"
    printf '\n\033[1m==> %s\033[0m\n' "$1"
    journal "$1"
}
journal() {
    # journal des déploiements : ce qui a été fait, quand, par qui — jamais de secret
    if [[ -d "$JOURNAUX" ]]; then
        printf '%s [%s] %s\n' "$(date --iso-8601=seconds)" "${SUDO_USER:-root}" "$1" >> "$JOURNAUX/deploiements.log"
    fi
}
echec() {
    local code=$?
    printf '\n\033[31mÉchec pendant l étape : %s (code %s)\033[0m\n' "$ETAPE" "$code" >&2
    journal "ÉCHEC : $ETAPE"
    # une version à moitié installée n'est jamais laissée sur le disque
    if [[ -n "${RELEASE:-}" && -d "$RELEASE" && "$(readlink -f "$RACINE/current" 2>/dev/null)" != "$RELEASE" ]]; then
        rm -rf "$RELEASE"
    fi
    exit "$code"
}
trap echec ERR

# Démarrer ou recharger un service, avec systemd sur un vrai serveur, avec « service » dans un conteneur
service_ctl() {
    if [[ -d /run/systemd/system ]]; then
        systemctl "$1" "$2"
    else
        service "$2" "$1"
    fi
}

# Copie d'un modèle de configuration en remplaçant @RACINE@ et @DOMAINE@
installer_modele() {
    local source="$1" cible="$2" droits="$3" proprietaire="$4"
    sed -e "s|@RACINE@|$RACINE|g" -e "s|@DOMAINE@|$DOMAINE|g" "$source" > "$cible.tmp"
    chown "$proprietaire" "$cible.tmp"
    chmod "$droits" "$cible.tmp"
    mv -f "$cible.tmp" "$cible"
}

mot_de_passe_aleatoire() {
    # 32 caractères alphanumériques tirés du générateur aléatoire du système (environ 190 bits)
    local mdp=""
    while [[ ${#mdp} -lt 32 ]]; do
        mdp+=$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9')
    done
    printf '%s' "${mdp:0:32}"
}

# ---------- Contrôles préalables ----------
[[ $EUID -eq 0 ]] || { echo "Ce script doit être lancé en root (sudo)." >&2; exit 1; }

if [[ $RETOUR_ARRIERE -eq 1 ]]; then
    etape "Retour à la version précédente"
    [[ -L "$RACINE/current" ]] || { echo "Aucune version déployée." >&2; exit 1; }
    actuelle=$(readlink -f "$RACINE/current")
    precedente=$(find "$RACINE/releases" -mindepth 1 -maxdepth 1 -type d ! -path "$actuelle" | sort | tail -n 1)
    [[ -n "$precedente" ]] || { echo "Aucune version précédente." >&2; exit 1; }
    ln -sfn "$precedente" "$RACINE/current.tmp" && mv -Tf "$RACINE/current.tmp" "$RACINE/current"
    service_ctl reload "php$PHP-fpm"
    journal "retour à $(basename "$precedente") (depuis $(basename "$actuelle"))"
    echo "Version active : $(basename "$precedente")"
    exit 0
fi

# lu dans un sous-shell : /etc/os-release définit aussi une variable VERSION, qui écraserait la nôtre
SYSTEME=$(. /etc/os-release && echo "${ID:-} ${VERSION_ID:-}")
if [[ "$SYSTEME" != "ubuntu 24.04" ]]; then
    echo "Attention : script prévu pour Ubuntu 24.04 LTS (système détecté : $SYSTEME)." >&2
fi

# =============================================================================
etape "1. Installation et mise à jour des paquets"
export DEBIAN_FRONTEND=noninteractive
# nouvelles tentatives automatiques si le réseau ou un miroir répond mal
echo 'Acquire::Retries "5";' > /etc/apt/apt.conf.d/80-notation-retries
apt-get update -q
apt-get upgrade -y -q
paquets=(apache2 "php$PHP-fpm" "php$PHP-cli" "php$PHP-mysql" "php$PHP-opcache" mysql-server
         git unzip composer curl ca-certificates openssl logrotate cron unattended-upgrades)
[[ -n "$EMAIL_HTTPS" ]] && paquets+=(certbot python3-certbot-apache)
[[ -d /run/systemd/system ]] && paquets+=(ufw)
apt-get install -y -q --no-install-recommends "${paquets[@]}"

for service in mysql "php$PHP-fpm" apache2 cron; do service_ctl start "$service" >/dev/null 2>&1 || true; done

# =============================================================================
etape "2. Utilisateur système et dossiers"
groupadd -f "$UTILISATEUR"
if ! id "$UTILISATEUR" >/dev/null 2>&1; then
    # compte système : pas de mot de passe, pas de shell, pas de dossier personnel
    useradd --system --gid "$UTILISATEUR" --home-dir /nonexistent --no-create-home --shell /usr/sbin/nologin "$UTILISATEUR"
fi
usermod -aG "$UTILISATEUR" www-data     # Apache lit les fichiers statiques (groupe notation, lecture seule)

install -d -m 750 -o root -g "$UTILISATEUR" "$RACINE" "$RACINE/releases"
install -d -m 2750 -o "$UTILISATEUR" -g adm "$JOURNAUX"
install -d -m 700 -o "$UTILISATEUR" -g "$UTILISATEUR" "$SESSIONS"
install -d -m 700 -o root -g root "$SECRETS_DOSSIER"
touch "$JOURNAUX/deploiements.log" "$JOURNAUX/php-erreurs.log"
chown root:adm "$JOURNAUX/deploiements.log"; chmod 640 "$JOURNAUX/deploiements.log"
chown "$UTILISATEUR":adm "$JOURNAUX/php-erreurs.log"; chmod 640 "$JOURNAUX/php-erreurs.log"

# =============================================================================
etape "3. Récupération du code ($VERSION)"
RELEASE="$RACINE/releases/$(date +%Y%m%d-%H%M%S)"
git clone --quiet --depth 1 --branch "$VERSION" --single-branch "$DEPOT" "$RELEASE"
git -C "$RELEASE" rev-parse HEAD > "$RELEASE/REVISION"
rm -rf "$RELEASE/.git"                  # l'historique Git n'a rien à faire en production
journal "version $VERSION, commit $(cut -c1-7 "$RELEASE/REVISION")"
MODELES="$RELEASE/deploiement/modeles"

# =============================================================================
etape "4. Dépendances PHP (Composer, sans les outils de développement)"
# --no-plugins --no-scripts : aucun code tiers n'est exécuté en root pendant l'installation
COMPOSER_ALLOW_SUPERUSER=1 composer install --working-dir="$RELEASE/app" --no-dev --no-interaction \
    --no-progress --no-plugins --no-scripts --optimize-autoloader --classmap-authoritative
COMPOSER_ALLOW_SUPERUSER=1 composer check-platform-reqs --working-dir="$RELEASE/app" --no-dev >/dev/null

# =============================================================================
etape "5. Variables d'environnement et secrets"
if [[ ! -f "$SECRETS" ]]; then
    # générés une seule fois ; ils ne sont jamais affichés ni écrits ailleurs que dans ce fichier
    (
        umask 077
        {
            echo "# Identifiants MySQL de la plateforme de notation — générés le $(date +%F), lisibles par root seul"
            echo "MDP_ADMIN=$(mot_de_passe_aleatoire)"
            echo "MDP_USER=$(mot_de_passe_aleatoire)"
            echo "MDP_APP_LECTURE=$(mot_de_passe_aleatoire)"
            echo "MDP_APP_ECRITURE=$(mot_de_passe_aleatoire)"
        } > "$SECRETS"
    )
    journal "secrets générés dans $SECRETS"
fi
chown root:root "$SECRETS"; chmod 600 "$SECRETS"
# lecture du fichier clé par clé (pas de « source » : rien d'autre que ces quatre valeurs n'est interprété)
lire_secret() { grep -E "^$1=[A-Za-z0-9]+$" "$SECRETS" | cut -d= -f2; }
MDP_ADMIN=$(lire_secret MDP_ADMIN)
MDP_USER=$(lire_secret MDP_USER)
MDP_APP_LECTURE=$(lire_secret MDP_APP_LECTURE)
MDP_APP_ECRITURE=$(lire_secret MDP_APP_ECRITURE)
for v in MDP_ADMIN MDP_USER MDP_APP_LECTURE MDP_APP_ECRITURE; do
    valeur="${!v}"
    [[ ${#valeur} -eq 32 ]] || { echo "Secret $v absent ou invalide dans $SECRETS" >&2; exit 1; }
done
unset valeur

# =============================================================================
etape "6. Base de données et comptes MySQL"
# MySQL n'écoute que sur 127.0.0.1, sans LOAD DATA LOCAL, avec le journal des requêtes lentes
installer_modele "$MODELES/mysql-notation.cnf" /etc/mysql/mysql.conf.d/zz-notation.cnf 644 root:root
service_ctl restart mysql
for _ in $(seq 1 30); do mysqladmin ping --silent 2>/dev/null && break; sleep 1; done
# dossier du socket MySQL traversable (755, comme le crée systemd) : PHP s'y connecte en local
chmod 755 /run/mysqld
# root se connecte par le socket local (authentification du système, sans mot de passe à stocker)
if mysql -N -e "SHOW DATABASES LIKE 'notation_films'" | grep -q notation_films; then
    echo "Base existante conservée (aucune donnée n'est effacée)."
else
    mysql < "$RELEASE/sql/01_schema.sql"
    journal "base notation_films créée"
    if [[ $DONNEES_TEST -eq 1 ]]; then
        mysql < "$RELEASE/sql/02_donnees.sql"
        journal "données de test chargées"
    fi
fi
# les mots de passe passent par l'entrée standard de mysql, jamais par la ligne de commande
{
    printf "SET @mdp_admin='%s', @mdp_user='%s', @mdp_app_lecture='%s', @mdp_app_ecriture='%s';\n" \
        "$MDP_ADMIN" "$MDP_USER" "$MDP_APP_LECTURE" "$MDP_APP_ECRITURE"
    cat "$RELEASE/deploiement/comptes_production.sql"
} | mysql
unset MDP_ADMIN MDP_USER

# =============================================================================
etape "7. Configuration de PHP-FPM"
pool="/etc/php/$PHP/fpm/pool.d/notation-films.conf"
installer_modele "$MODELES/php-fpm-pool.conf" "$pool" 640 root:root
{
    echo "env[DB_HOST] = localhost"
    echo "env[DB_NAME] = notation_films"
    echo "env[DB_LECTURE_USER] = app_lecture"
    echo "env[DB_LECTURE_PASSWORD] = $MDP_APP_LECTURE"
    echo "env[DB_ECRITURE_USER] = app_ecriture"
    echo "env[DB_ECRITURE_PASSWORD] = $MDP_APP_ECRITURE"
} >> "$pool"
unset MDP_APP_LECTURE MDP_APP_ECRITURE
installer_modele "$MODELES/php-production.ini" "/etc/php/$PHP/fpm/conf.d/99-notation.ini" 644 root:root
# pool par défaut inutile : un processus de moins en mémoire
[[ -f "/etc/php/$PHP/fpm/pool.d/www.conf" ]] && mv "/etc/php/$PHP/fpm/pool.d/www.conf" "/etc/php/$PHP/fpm/pool.d/www.conf.desactive"
"php-fpm$PHP" -t 2>/dev/null

# =============================================================================
etape "8. Droits sur les fichiers de la nouvelle version"
# le code appartient à root : l'utilisateur « notation » qui exécute PHP peut le lire, jamais le modifier
chown -R root:"$UTILISATEUR" "$RELEASE"
find "$RELEASE" -type d -exec chmod 750 {} +
find "$RELEASE" -type f -exec chmod 640 {} +
chmod 750 "$RELEASE/deploiement/deployer.sh" "$RELEASE/deploiement/verifier.sh"

# =============================================================================
etape "9. Contrôle de la syntaxe PHP avant mise en service"
find "$RELEASE/app/public" "$RELEASE/app/src" "$RELEASE/app/bootstrap.php" -name '*.php' -print0 \
    | xargs -0 -n1 "php$PHP" -l >/dev/null

# =============================================================================
etape "10. Apache"
a2enmod -q proxy_fcgi setenvif headers deflate >/dev/null
installer_modele "$MODELES/apache-site.conf" /etc/apache2/sites-available/notation-films.conf 644 root:root
# « zz- » : chargé après security.conf d'Ubuntu, qui annonce sinon la version d'Apache
printf 'ServerTokens Prod\nServerSignature Off\nTraceEnable Off\n' > /etc/apache2/conf-available/zz-notation-securite.conf
a2enconf -q zz-notation-securite >/dev/null
a2dissite -q 000-default >/dev/null 2>&1 || true
a2ensite -q notation-films >/dev/null
apache2ctl configtest 2>/dev/null

# =============================================================================
etape "11. Journaux, sauvegarde et mises à jour automatiques"
installer_modele "$MODELES/logrotate.conf" /etc/logrotate.d/notation-films 644 root:root
installer_modele "$MODELES/sauvegarde.sh" /etc/cron.daily/notation-films-sauvegarde 750 root:root
echo 'APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";' > /etc/apt/apt.conf.d/20auto-upgrades

# =============================================================================
etape "12. Mise en service de la nouvelle version"
PRECEDENTE=""
[[ -L "$RACINE/current" ]] && PRECEDENTE=$(readlink -f "$RACINE/current")
ln -sfn "$RELEASE" "$RACINE/current.tmp"
mv -Tf "$RACINE/current.tmp" "$RACINE/current"      # bascule atomique : jamais de site à moitié déployé
service_ctl reload "php$PHP-fpm" || service_ctl restart "php$PHP-fpm"
service_ctl reload apache2 || service_ctl restart apache2

# =============================================================================
etape "13. Pare-feu et HTTPS"
if command -v ufw >/dev/null 2>&1 && [[ -d /run/systemd/system ]]; then
    ufw default deny incoming >/dev/null
    ufw default allow outgoing >/dev/null
    ufw allow OpenSSH >/dev/null
    ufw allow 'Apache Full' >/dev/null
    ufw --force enable >/dev/null
else
    echo "Pare-feu non configuré ici (conteneur de test) : à activer sur le serveur réel (ufw)."
fi
if [[ -n "$EMAIL_HTTPS" ]]; then
    # certificat Let's Encrypt, redirection HTTP → HTTPS et en-tête HSTS
    certbot --apache --non-interactive --agree-tos -m "$EMAIL_HTTPS" -d "$DOMAINE" --redirect --hsts
fi

# =============================================================================
etape "14. Vérification du site"
if ! "$RELEASE/deploiement/verifier.sh" "$RACINE"; then
    if [[ -n "$PRECEDENTE" && -d "$PRECEDENTE" && "$PRECEDENTE" != "$RELEASE" ]]; then
        echo "Vérification en échec : retour automatique à $(basename "$PRECEDENTE")." >&2
        ln -sfn "$PRECEDENTE" "$RACINE/current.tmp" && mv -Tf "$RACINE/current.tmp" "$RACINE/current"
        service_ctl reload "php$PHP-fpm"
        journal "vérification en échec, retour à $(basename "$PRECEDENTE")"
    else
        echo "Vérification en échec lors d'un premier déploiement : corriger puis relancer le script." >&2
        journal "vérification en échec (premier déploiement)"
    fi
    exit 1
fi

# =============================================================================
etape "15. Nettoyage des anciennes versions"
find "$RACINE/releases" -mindepth 1 -maxdepth 1 -type d | sort | head -n -"$VERSIONS_CONSERVEES" | xargs -r rm -rf

journal "déploiement réussi : $(basename "$RELEASE")"
cat <<FIN

Déploiement terminé.
  Site        : http${EMAIL_HTTPS:+s}://$DOMAINE/
  Version     : $VERSION ($(cut -c1-7 "$RELEASE/REVISION")), dossier $(basename "$RELEASE")
  Secrets     : $SECRETS (root seul) — les comptes admin et user devront changer de mot de passe
                à leur première connexion
  Journaux    : $JOURNAUX/ et /var/log/apache2/notation-films-*.log
  Retour      : sudo $RACINE/current/deploiement/deployer.sh --retour-arriere
FIN
