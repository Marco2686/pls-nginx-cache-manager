#!/usr/bin/env sh
#
# Costruisce lo zip del plugin pronto per "Plugin → Aggiungi → Carica plugin"
# (o da scompattare in wp-content/plugins/). Riprende build/build.sh di
# mp-yootheme-translator, senza Composer (il plugin non ha dipendenze).
#
# Uso:    sh build/build.sh
# Output: dist/pls-nginx-cache-manager-<versione>.zip
#
set -eu

SLUG="pls-nginx-cache-manager"

SCRIPT_DIR=$(cd "$(dirname "$0")" && pwd)
PLUGIN_DIR=$(dirname "$SCRIPT_DIR")
MAIN="$PLUGIN_DIR/$SLUG.php"

[ -f "$MAIN" ] || { echo "File principale non trovato: $MAIN" >&2; exit 1; }

# Versione dall'header del plugin.
VERSION=$(grep -i 'Version:' "$MAIN" | head -1 | sed -E 's/.*Version:[[:space:]]*//' | tr -d '\r')
[ -n "$VERSION" ] || { echo "Impossibile leggere la versione dall'header." >&2; exit 1; }

DIST="$PLUGIN_DIR/dist"
STAGE="$DIST/$SLUG"
ZIP="$DIST/$SLUG-$VERSION.zip"

echo "==> Build $SLUG $VERSION"

# 1. Staging pulito.
rm -rf "$STAGE" "$ZIP"
mkdir -p "$STAGE"

# 2. Solo i file di runtime (niente .git, build/, dist/).
for item in "$SLUG.php" uninstall.php src templates assets README.md CHANGELOG.md; do
	if [ -e "$PLUGIN_DIR/$item" ]; then
		cp -R "$PLUGIN_DIR/$item" "$STAGE/"
	fi
done

# 3. Controllo: nessuna parte del plugin può mancare.
for item in "$SLUG.php" uninstall.php src templates assets; do
	[ -e "$STAGE/$item" ] || { echo "Manca $item nel pacchetto." >&2; exit 1; }
done

# 4. Zip con cartella top-level = slug (come si aspetta WordPress).
( cd "$DIST" && zip -rq "$ZIP" "$SLUG" -x '*/.DS_Store' '*/.git/*' )

# 5. Rimuovi lo staging, lascia solo lo zip.
rm -rf "$STAGE"

echo "==> Creato: $ZIP"
