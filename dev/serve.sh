#!/usr/bin/env bash
# Lance le module en local : http://localhost:8000/rl/
# Monte une fausse racine web identique à la prod (/config.php + /rl/ + /menu.php).
# Option : RL_DEV_DENY=1 ./dev/serve.sh  → simule un compte sans droit (403).
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
ROOT="/tmp/rl-test"
PORT="${PORT:-8000}"

rm -rf "$ROOT"
mkdir -p "$ROOT" "$REPO/public/cache"
cp "$REPO/dev/config.php" "$ROOT/config.php"
ln -s "$REPO/public" "$ROOT/rl"
cat > "$ROOT/menu.php" <<'EOF'
<!doctype html><meta charset="utf-8"><title>Portail (bouchon)</title>
<p style="font-family:system-ui;padding:2rem">Faux menu du portail (local). <a href="/rl/">→ Rocket League</a></p>
EOF

# http://localhost:8000/ redirige vers le module
echo '<?php header("Location: /rl/");' > "$ROOT/index.php"

echo "EsportRL → http://localhost:$PORT/rl/   (Ctrl+C pour arrêter)"
# 4 processus : les logos (img.php) se chargent en parallèle de la page
export PHP_CLI_SERVER_WORKERS=4
exec php -d display_errors=1 -d error_reporting=-1 -S "localhost:$PORT" -t "$ROOT"
