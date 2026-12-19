# Änderungen

## 1.3.0

- Neu: eigene PIN je Fahrzeug, generiert oder selbst vergeben (Seite „Fahrzeuge“). Sie schaltet am Gerät nur dieses Fahrzeug frei. Die bisherige PIN gilt als allgemeine PIN weiter für alle Fahrzeuge und lässt sich abschalten.
- Nach dem Update fragt jedes Gerät einmal neu nach der PIN.

## 1.2.0

- Neu: Anmeldung in der Verwaltung mit Benutzername und Passwort, mehrere Benutzer möglich (Seite „Benutzer“). Das bisherige Verwaltungspasswort gilt weiter, der Benutzername dazu ist `admin`.
- Neu: Adressbuch mit Mehrfachauswahl der Empfänger. Bisher eingetragene Empfänger werden übernommen und sind angehakt.

## 1.1.0

- Umbenannt in „Monatscheck“, neue Adresse `/monatscheck/`. Eine vorhandene Installation unter `/pruefung/` wird beim Installieren übernommen; QR-Codes danach neu drucken.

## 1.0.0

- Erste Version: Webformular mit Unterschrift, PDF im Papierlayout, Archiv, E-Mail (SMTP/Microsoft 365), NAS-Kopie (SMB), Verwaltung, QR-Codes.
