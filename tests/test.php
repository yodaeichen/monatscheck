<?php
require __DIR__ . '/../app/versand.php'; require __DIR__ . '/../app/pdf.php';
function soll(bool $b, string $t): void { if (!$b) { fwrite(STDERR, "FEHLER: $t\n"); exit(1); } echo "ok  $t\n"; }
$t = $argv[1]; $b = imagecreatetruecolor(200, 80); imagepng($b, "$t/s.png");
$p = []; foreach (alle_punkte() as $k => $_) $p[$k] = ['w' => 'iO', 'n' => ''];
$p['hupe'] = ['w' => 'S', 'n' => 'defekt']; $p['motorgeraete']['n'] = str_repeat('sehr lange Notiz ', 4);
$d = ['id' => 'x', 'kennzeichen' => 'SI FW 1', 'typ' => 'LF 10', 'einheit' => 'Test', 'datum' => '2026-01-31', 'name' => 'Müller, Jörg', 'punkte' => $p, 'bemerkungen' => '', 'eingang' => 0];
pdf_erzeugen($d, "$t/s.png", "$t/1.pdf"); soll(substr_count(file_get_contents("$t/1.pdf"), '/Type /Page' . "\n") === 2, 'PDF mit zwei Seiten');
$d['bemerkungen'] = str_repeat("Zeile\n", 30); pdf_erzeugen($d, "$t/s.png", "$t/2.pdf"); soll(substr_count(file_get_contents("$t/2.pdf"), '/Type /Page' . "\n") === 3, 'lange Bemerkungen: dritte Seite');
soll(count(alle_punkte()) === 48, '48 Prüfpunkte'); soll(str_contains(betreff($d), '1 Störung – Hupe'), 'Betreff'); soll(str_contains(mailtext($d), '- Hupe: defekt'), 'Mailtext');
soll(ascii('Müßig, Jörg/../x') === 'Muessig-Joerg-x', 'Dateiname');
foreach (['//nas/a/../b', '//nas/a;rm', '//nas', "//nas/a\"b"] as $x) { try { smb_teile($x); soll(false, "NAS-Pfad $x"); } catch (RuntimeException) { } } soll(smb_teile('\\\\nas\\a\\b ü') === ['nas', 'a', ['b ü']], 'NAS-Pfade');
