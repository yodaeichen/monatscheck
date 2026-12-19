# Monatscheck

Monatliche Überprüfung der Feuerwehrfahrzeuge als Webformular für Tablet, Handy und PC. Läuft eigenständig neben osTicket auf demselben Server unter `https://ticket.lg-eichen.de/monatscheck/`. osTicket wird nicht verändert, es entstehen keine Tickets.

Ablauf: QR-Code im Fahrzeug scannen → ausfüllen → mit dem Finger unterschreiben → absenden. Der Server erzeugt die PDF im Layout des Papierformulars, legt sie im Archiv ab, verschickt sie per E-Mail und kopiert sie auf die NAS.

## Installation und Update

Im osTicket-Container als root (Debian/Ubuntu mit Apache und PHP):

```bash
rm -rf /tmp/fp && mkdir /tmp/fp && curl -fsSL https://github.com/yodaeichen/monatscheck/archive/refs/heads/main.tar.gz | tar -xz -C /tmp/fp --strip-components=1 && bash /tmp/fp/install.sh
```

Beim ersten Mal werden die PIN, der Benutzername `admin` und sein Passwort angezeigt. Derselbe Befehl aktualisiert später das Programm; Einstellungen und Archiv bleiben erhalten. Andere Adresse: `ADRESSE=https://… bash /tmp/fp/install.sh`.

Danach unter `/monatscheck/admin.php` Fahrzeuge, Adressbuch, E-Mail und NAS eintragen und die QR-Codes drucken. Am Nginx Proxy Manager ist nichts zu ändern, solange dort für `/monatscheck` keine eigene Regel (Custom Location) besteht.

## E-Mail

Empfänger werden im Adressbuch gepflegt. Wer dort angehakt ist, bekommt jede Prüfung.

- **SMTP:** beliebiger Mailserver mit Benutzer und Passwort.
- **Microsoft 365:** App-Registrierung in Entra ID mit der *Anwendungs*berechtigung `Mail.Send` (Microsoft Graph) und Administratorzustimmung. Ohne Einschränkung darf die App als jedes Postfach der Organisation senden. Deshalb am besten eine eigene App anlegen und sie in Exchange Online auf das Absenderpostfach begrenzen.

Klappt E-Mail oder NAS nicht, wird automatisch bis zu 7 Tage lang wiederholt. Der Stand steht in der Verwaltung unter „Archiv“.

## NAS

Über eine Windows-Freigabe (SMB), ohne Einhängen im Container. Ablage: `Jahr/Kennzeichen/2026-12-19_SI-FW-2429_Mueller-Joerg.pdf`. Am besten einen eigenen NAS-Benutzer nur für diesen Ordner verwenden.

## Befehle

| Befehl | Zweck |
|---|---|
| `/opt/monatscheck/install.sh --neue-zugaenge` | neue PIN und neues Passwort für den Benutzer `admin` (andere Benutzer bleiben) |
| `… --sicherung` | Einstellungen und Archiv sichern (läuft auch jede Nacht um 02:45 Uhr, 14 Stück bleiben) |
| `… --zurueck DATEI` | Sicherung zurückspielen |
| `… --entfernen` | Seite abschalten, Daten bleiben liegen |

Sicherungen liegen in `/var/backups/monatscheck` und enthalten die Zugangsdaten für E-Mail und NAS. `osticket-backup` sichert den Monatscheck **nicht** mit. Vor einem Neuaufbau des Containers die Datei herausholen.

## Anpassen

- Prüfpunkte: `app/punkte.php` (das PDF-Layout bietet Platz für 24 je Spalte)
- Eigenes Logo: als `app/logo-eigen.png` und `web/logo-eigen.png` unter `/opt/monatscheck` ablegen und installieren; es bleibt bei Updates erhalten

## Sicherheit

Das Formular ist mit PINs geschützt: Die allgemeine PIN gilt für alle Fahrzeuge (abschaltbar), eine eigene Fahrzeug-PIN nur für dieses Fahrzeug. Ein Gerät bleibt 90 Tage freigeschaltet, eine geänderte PIN hebt ihre Freischaltungen auf. Gespeichert werden nur Prüfsummen, vergessene PINs also neu vergeben. Die Verwaltung ist geschützt mit Benutzername und Passwort (mehrere Benutzer möglich). Nach 8 Fehlversuchen ist 15 Minuten Pause. Daten und Programm liegen außerhalb des Webverzeichnisses. Der Dienst läuft unter demselben Benutzer (`www-data`) wie osTicket.

## Neue Version veröffentlichen

`VERSION` erhöhen und in `CHANGELOG.md` einen Eintrag `## x.y.z` ergänzen, dann:

```bash
git add -A
git commit -m "1.1.1"
git tag v1.1.1
git push origin main --tags
```

Danach auf dem Server den Installationsbefehl erneut ausführen. Kleine Korrektur = letzte Stelle, neue Funktion = mittlere Stelle, grundlegender Umbau = erste Stelle.

## Lizenz

MIT (dieses Projekt, ohne das Logo der Stadt Kreuztal). Verwendet [FPDF](http://www.fpdf.org) und [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) (MIT).
