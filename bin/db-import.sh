#!/usr/bin/env bash
# Nur für den Server (All-Inkl) — lokal stehen in settings.php ebenfalls die Live-Zugangsdaten!
# Importiert den neuesten Dump aus ./sql/ (*.sql oder *.sql.gz) in die Datenbank aus config/system/settings.php.
# Vorher wird die aktuelle Datenbank nach ./sql/backup/ gesichert.
#
#   bin/db-import.sh          fragt vor dem Import nach
#   bin/db-import.sh -y       ohne Rückfrage
#
set -euo pipefail

cd "$(dirname "$0")/.."
ROOT=$(pwd)
PHP=/usr/bin/php85
[ -x "$PHP" ] || { echo "$PHP fehlt — Skript ist nur für den Server gedacht." >&2; exit 1; }

# neuester Dump direkt in ./sql/ (Unterordner wie backup/ zählen nicht)
DUMP=$(ls -t sql/*.sql sql/*.sql.gz 2>/dev/null | head -n 1 || true)
[ -n "$DUMP" ] || { echo "Kein Dump in $ROOT/sql/ gefunden." >&2; exit 1; }

# Zugangsdaten aus settings.php als mysql-Optionsdatei (Passwort taucht so nicht in der Prozessliste auf)
CNF=$(mktemp)
trap 'rm -f "$CNF"' EXIT
chmod 600 "$CNF"
"$PHP" -r '
    $db = (require $argv[1])["DB"]["Connections"]["Default"] ?? null;
    if (!$db) { fwrite(STDERR, "Keine DB-Verbindung in settings.php\n"); exit(1); }
    $q = fn($v) => "\"" . addcslashes((string)$v, "\\\"") . "\"";
    echo "[client]\n";
    echo "user=", $q($db["user"] ?? ""), "\n";
    echo "password=", $q($db["password"] ?? ""), "\n";
    echo "host=", $q($db["host"] ?? "localhost"), "\n";
    if (!empty($db["port"])) echo "port=", (int)$db["port"], "\n";
    if (!empty($db["unix_socket"])) echo "socket=", $q($db["unix_socket"]), "\n";
    echo "default-character-set=utf8mb4\n";
    echo "# dbname=", $db["dbname"] ?? "", "\n";
' "$ROOT/config/system/settings.php" > "$CNF"
DBNAME=$(sed -n 's/^# dbname=//p' "$CNF")
DBHOST=$(sed -n 's/^host="\(.*\)"$/\1/p' "$CNF")
[ -n "$DBNAME" ] || { echo "Kein dbname in settings.php." >&2; exit 1; }

echo "Dump:      $DUMP ($(du -h "$DUMP" | cut -f1), $(date -r "$DUMP" '+%d.%m.%Y %H:%M'))"
echo "Datenbank: $DBNAME @ $DBHOST"
if [ "${1:-}" != "-y" ]; then
    read -r -p "Datenbank wird überschrieben. Fortfahren? [j/N] " ok
    [[ "$ok" =~ ^[jJyY]$ ]] || { echo "Abgebrochen."; exit 1; }
fi

mkdir -p sql/backup
BACKUP="sql/backup/${DBNAME}-$(date +%Y%m%d-%H%M%S).sql.gz"
echo "Sichere aktuelle Datenbank nach $BACKUP …"
mysqldump --defaults-file="$CNF" --single-transaction --no-tablespaces "$DBNAME" | gzip > "$BACKUP"

echo "Importiere …"
case "$DUMP" in
    *.gz) gunzip -c "$DUMP" ;;
    *)    cat "$DUMP" ;;
esac | mysql --defaults-file="$CNF" "$DBNAME"

echo "Fertig. Danach: typo3 extension:setup && typo3 cache:flush"
