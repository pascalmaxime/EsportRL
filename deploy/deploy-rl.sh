#!/usr/bin/env bash
# Déploie le module Rocket League sur le NUC.
# Copie de référence : sur le NUC, ce fichier est ~/deploy-rl.sh (chmod +x).
# Seul public/ part dans le dossier web ; dev/ et .git n'y vont jamais.
set -euo pipefail

# Repo public : HTTPS sans clé. Repo privé : git@github-esportrl:pascalmaxime/EsportRL.git (deploy key dédiée).
REPO_URL="${REPO_URL:-https://github.com/pascalmaxime/EsportRL.git}"
SRC="$HOME/src/EsportRL"          # clone hors du dossier web
WEB="$HOME/portail/app/rl"        # = /var/www/html/rl dans le conteneur
CONTAINER="portail_web"

# 1. clone au premier lancement, puis mise à jour (le NUC ne modifie jamais ce clone)
if [ ! -d "$SRC/.git" ]; then
  mkdir -p "$(dirname "$SRC")"
  git clone --quiet "$REPO_URL" "$SRC"
fi
git -C "$SRC" fetch --quiet origin
git -C "$SRC" reset --hard --quiet origin/main

# 2. copie de public/ uniquement (le cache et un éventuel secrets.php sont conservés)
mkdir -p "$WEB"
rsync -a --delete --exclude cache/ --exclude secrets.php "$SRC/public/" "$WEB/"

# 3. droits : lecture pour Apache, cache/ inscriptible par www-data, pas de listing du cache
find "$WEB" -path "$WEB/cache" -prune -o -exec chmod a+rX {} +
docker exec "$CONTAINER" sh -c 'mkdir -p /var/www/html/rl/cache && touch /var/www/html/rl/cache/index.html && chown -R www-data: /var/www/html/rl/cache'

# 4. récapitulatif
echo "Déployé : $(git -C "$SRC" log -1 --format='%h %s (%cd)' --date=format:'%d/%m %H:%M')"
echo "Version : $(grep -o "RL_VERSION = '[^']*'" "$WEB/inc/layout.php" | cut -d"'" -f2)"
