#!/usr/bin/env bash
# shellcheck disable=SC2016,SC2015
# Installiert oder aktualisiert den Monatscheck neben osTicket (Apache + PHP auf Debian/Ubuntu).
#   install.sh                 installieren oder aktualisieren (Einstellungen und Archiv bleiben erhalten)
#   install.sh --neue-zugaenge neue PIN und neues Passwort für den Benutzer admin erzeugen
#   install.sh --sicherung     Einstellungen + Archiv sichern, gibt den Dateipfad aus
#   install.sh --zurueck DATEI Sicherung zurückspielen
#   install.sh --entfernen     Seite abschalten (Archiv und Einstellungen bleiben liegen)
# osTicket selbst wird nicht verändert.
set -Eeuo pipefail

ZIEL="${ZIEL:-/opt/monatscheck}"
DATEN="${DATEN:-/var/lib/monatscheck}"
ADRESSE="${ADRESSE:-https://ticket.lg-eichen.de/monatscheck}"
OST_CONF="${OST_CONF:-/var/www/osticket/upload/include/ost-config.php}"
CONF=/etc/apache2/conf-available/monatscheck.conf
CRON=/etc/cron.d/monatscheck
SICHERUNG="${SICHERUNG:-/var/backups/monatscheck}"
HIER="$(cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")" && pwd)"

log() { printf '\033[1;32m==>\033[0m %s\n' "$*"; }
die() { printf '\033[1;31mFehler:\033[0m %s\n' "$*" >&2; exit 1; }
[ "$(id -u)" -eq 0 ] || die "Bitte als root ausführen."

sichern() {
  mkdir -p "$SICHERUNG"; chmod 700 "$SICHERUNG"
  local f; f="$SICHERUNG/monatscheck-$(date +%Y-%m-%d_%H%M%S).tar.gz"
  (umask 077; tar -C "$DATEN" -czf "$f" einstellungen.json daten archiv)
  find "$SICHERUNG" -maxdepth 1 -name 'monatscheck-*.tar.gz' | sort -r | tail -n +15 | xargs -r rm -f --
  echo "$f"
}
rechte() { chown -R www-data:www-data "$DATEN"; chmod 750 "$DATEN"; }

zugaenge() {
  local pin pw
  pin="$(php -r 'echo str_pad((string)random_int(0, 999999), 6, "0", STR_PAD_LEFT);')"
  pw="$(php -r 'echo substr(strtr(base64_encode(random_bytes(24)), "+/=", "xyz"), 0, 16);')"
  local mit_pin
  mit_pin="$(PIN="$pin" PW="$pw" ADR="$ADRESSE" FP_DATEN="$DATEN" php -r '
    require $argv[1] . "/app/lib.php"; $c = einstellungen();
    // eine abgeschaltete allgemeine PIN bleibt abgeschaltet
    $mit = $c["pin_hash"] !== "" || !$c["benutzer"];
    if ($mit) $c["pin_hash"] = password_hash(getenv("PIN"), PASSWORD_DEFAULT); 
    $c["benutzer"] = array_values(array_filter($c["benutzer"], fn($b) => mb_strtolower($b["name"]) !== "admin"));
    array_unshift($c["benutzer"], ["name" => "admin", "hash" => password_hash(getenv("PW"), PASSWORD_DEFAULT)]);
    if ($c["geheim"] === "") $c["geheim"] = bin2hex(random_bytes(32));
    if ($c["adresse"] === "") $c["adresse"] = rtrim(getenv("ADR"), "/");
    einstellungen_speichern($c); echo $mit ? 1 : 0;' "$ZIEL")"
  rechte
  echo; if [ "$mit_pin" = 1 ]; then echo "    PIN für die Tablets:    $pin"; fi; echo "    Benutzername:           admin"; echo "    Verwaltungspasswort:    $pw"
  echo "    (Wird nur jetzt angezeigt. Neu erzeugen: $ZIEL/install.sh --neue-zugaenge)"; echo
}

case "${1:-}" in
  "") ;;
  --neue-zugaenge) zugaenge; exit 0 ;;
  --sicherung) sichern; exit 0 ;;
  --zurueck)
    [ -f "${2:-}" ] || die "Aufruf: install.sh --zurueck DATEI"
    tar -tzf "$2" einstellungen.json >/dev/null 2>&1 || die "Keine gültige Sicherung."
    mkdir -p "$DATEN"; tar -C "$DATEN" --no-same-owner -xzf "$2"; rechte; log "Sicherung zurückgespielt."; exit 0 ;;
  --entfernen)
    a2disconf -q monatscheck >/dev/null 2>&1 || true; rm -f "$CONF" "$CRON"; systemctl reload apache2
    log "Abgeschaltet. Archiv und Einstellungen liegen weiter in $DATEN."; exit 0 ;;
  *) sed -n '2,8p' "$0"; exit 1 ;;
esac

command -v apache2 >/dev/null && command -v php >/dev/null || die "Apache und PHP fehlen. Bitte im osTicket-Container ausführen."
export DEBIAN_FRONTEND=noninteractive
fehlt=()
for p in gd mbstring curl iconv; do php -r "exit(extension_loaded('$p') ? 0 : 1);" || fehlt+=("php-$p"); done
command -v smbclient >/dev/null || fehlt+=(smbclient)
command -v cron >/dev/null || fehlt+=(cron)
if [ "${#fehlt[@]}" -gt 0 ]; then log "Installiere ${fehlt[*]} ..."; apt-get update -qq; apt-get install -y -qq "${fehlt[@]}" >/dev/null; fi

if [ "$HIER" != "$ZIEL" ]; then
  log "Kopiere Programm nach $ZIEL ..."
  rm -rf "$ZIEL.neu"; mkdir -p "$ZIEL.neu"
  cp -r "$HIER"/{app,web,install.sh,VERSION,README.md,CHANGELOG.md} "$ZIEL.neu/"
  # eigenes Logo behalten
  for d in app web; do if [ -f "$ZIEL/$d/logo-eigen.png" ]; then cp "$ZIEL/$d/logo-eigen.png" "$ZIEL.neu/$d/"; cp "$ZIEL/$d/logo-eigen.png" "$ZIEL.neu/$d/logo.png"; fi; done
  chown -R root:root "$ZIEL.neu"; chmod -R u=rwX,go=rX "$ZIEL.neu"; chmod +x "$ZIEL.neu/install.sh"
  rm -rf "$ZIEL.alt"; if [ -d "$ZIEL" ]; then mv "$ZIEL" "$ZIEL.alt"; fi
  mv "$ZIEL.neu" "$ZIEL"; rm -rf "$ZIEL.alt"
fi
# Umstieg von der ersten Version, die noch "Fahrzeugprüfung" hieß: Einstellungen und Archiv mitnehmen
ALT=fahrzeugpruefung
if [ -f "/var/lib/$ALT/einstellungen.json" ] && [ ! -e "$DATEN" ]; then
  log "Übernehme Daten aus der bisherigen Fahrzeugprüfung ..."
  rm -f "/etc/cron.d/$ALT"; a2disconf -q "$ALT" >/dev/null 2>&1 || true; rm -f "/etc/apache2/conf-available/$ALT.conf"
  mv "/var/lib/$ALT" "$DATEN"; rm -rf "/opt/$ALT"
  sed -i 's#^\( *"adresse": ".*\)/pruefung"#\1/monatscheck"#' "$DATEN/einstellungen.json"
fi
mkdir -p "$DATEN"/{daten,archiv,sitzungen}; chmod 700 "$DATEN/sitzungen"; rechte

cat > "$CONF" <<EOF
# Monatscheck – von $ZIEL/install.sh erzeugt, unabhängig von osTicket
Alias /monatscheck $ZIEL/web
<Directory $ZIEL/web>
    Options -Indexes
    AllowOverride None
    Require all granted
    DirectoryIndex index.php
    SetEnv FP_DATEN $DATEN
    SetEnv FP_APP $ZIEL/app
</Directory>
EOF
a2enconf -q monatscheck >/dev/null
apache2ctl configtest 2>/dev/null || { a2disconf -q monatscheck >/dev/null; die "Apache-Konfiguration fehlerhaft, Änderung zurückgenommen."; }
cat > "$CRON" <<EOF
* * * * * www-data FP_DATEN=$DATEN php $ZIEL/app/versand.php 2>&1 | logger -t monatscheck
45 2 * * * root $ZIEL/install.sh --sicherung >/dev/null 2>&1
EOF
chmod 644 "$CRON"

# vertrauenswürdigen Proxy von osTicket übernehmen (für die Bremse gegen PIN-Raten je Gerät)
PROXY="$(sed -n "s/^[[:space:]]*define('TRUSTED_PROXIES', *'\([^']*\)').*/\1/p" "$OST_CONF" 2>/dev/null | head -n1 || true)"
PROXY="$PROXY" FP_DATEN="$DATEN" php -r 'require $argv[1] . "/app/lib.php"; $c = einstellungen(); if (getenv("PROXY") !== "") $c["proxy"] = getenv("PROXY"); einstellungen_speichern($c);' "$ZIEL"
rechte
systemctl reload apache2

log "Monatscheck $(cat "$ZIEL/VERSION") ist eingerichtet."
echo "    Formular:   $ADRESSE/"
echo "    Verwaltung: $ADRESSE/admin.php"
if php -r '$c = json_decode(file_get_contents($argv[1]), true); exit(empty($c["benutzer"]) ? 0 : 1);' "$DATEN/einstellungen.json"; then zugaenge; fi
