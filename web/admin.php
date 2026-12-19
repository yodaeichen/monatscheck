<?php
declare(strict_types=1);
$app = getenv('FP_APP') ?: ($_SERVER['FP_APP'] ?? dirname(__DIR__) . '/app');
require $app . '/versand.php';
kopfzeilen(); ini_set('display_errors', '0'); $v = trim((string)@file_get_contents(dirname($app) . '/VERSION'));
$cfg = einstellungen();
session_save_path(FP_DATEN . '/sitzungen'); session_name('fp_verwaltung');
ini_set('session.use_strict_mode', '1'); ini_set('session.gc_maxlifetime', '28800');
ini_set('session.gc_probability', '1'); ini_set('session.gc_divisor', '50');
session_set_cookie_params(['path' => '/monatscheck/', 'secure' => ist_https(), 'httponly' => true, 'samesite' => 'Lax']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
$in = ($_SESSION['admin'] ?? '') !== '' && hash_equals($_SESSION['admin'], hash('sha256', $cfg['admin_hash'])) && time() - ($_SESSION['zeit'] ?? 0) < 28800;
$seite = in_array($_GET['s'] ?? '', ['archiv', 'fahrzeuge', 'qr', 'einstellungen'], true) ? $_GET['s'] : 'archiv';
$gut = $_SESSION['gut'] ?? ''; $fehler = $_SESSION['fehler'] ?? ''; unset($_SESSION['gut'], $_SESSION['fehler']);
function weiter(string $seite, string $gut = '', string $fehler = ''): never {
    if ($gut !== '') $_SESSION['gut'] = $gut; if ($fehler !== '') $_SESSION['fehler'] = $fehler;
    header("Location: admin.php?s=$seite", true, 303); exit;
}
function feld(string $n): string { return is_string($_POST[$n] ?? null) ? trim((string)preg_replace('/[\x00-\x1F\x7F]/', '', $_POST[$n])) : ''; }
function aendern(callable $f): void { gesperrt('einstellungen', function () use ($f) { $c = einstellungen(); $f($c); einstellungen_speichern($c); }); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], feld('csrf'))) { if (!$in) weiter('archiv', '', 'Bitte noch einmal anmelden.'); http_response_code(400); exit('Die Seite ist abgelaufen. Bitte neu laden.'); }
    $tat = feld('tat');
    if (!$in) {
        $ip = client_ip($cfg);
        if (!versuche('admin', $ip)) weiter('archiv', '', 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.');
        if ($cfg['admin_hash'] === '' || !password_verify((string)($_POST['passwort'] ?? ''), $cfg['admin_hash'])) { versuche('admin', $ip, true); weiter('archiv', '', 'Das Passwort stimmt nicht.'); }
        session_regenerate_id(true); $_SESSION = ['admin' => hash('sha256', $cfg['admin_hash']), 'zeit' => time(), 'csrf' => bin2hex(random_bytes(16))]; weiter('archiv');
    }
    try {
        switch ($tat) {
            case 'abmelden': $_SESSION = []; session_destroy(); header('Location: admin.php', true, 303); exit;
            case 'nochmal': case 'loeschen':
                $f = datensatz_datei(feld('id'));
                gesperrt('daten', function () use ($f, $tat) {
                    if (!($d = json_lesen($f))) return;
                    if ($tat === 'loeschen') { @unlink(FP_DATEN . '/archiv/' . $d['pdf']); unlink($f); return; }
                    $a = feld('art') === 'nas' ? 'nas' : 'mail'; $d['versand'][$a] = ['stand' => 'offen', 'versuch' => 0, 'naechster' => 0, 'fehler' => '', 'zeit' => 0]; json_schreiben($f, $d);
                });
                weiter('archiv', $tat === 'loeschen' ? 'Die Prüfung ist hier gelöscht. Bereits verschickte Mails und NAS-Kopien bleiben bestehen.' : 'Wird innerhalb einer Minute erneut versucht.');
            case 'fahrzeuge':
                $l = []; $ids = [];
                foreach ((array)($_POST['fz'] ?? []) as $z) {
                    if (!is_array($z)) continue;
                    $k = zeile($z['kennzeichen'] ?? '', 20); if ($k === '' || !empty($z['weg'])) continue;
                    $t = zeile($z['typ'] ?? '', 30); $h = zeile($z['einheit'] ?? '', 40);
                    if ($t === '' || $h === '') throw new RuntimeException("Bei $k fehlen Fahrzeugtyp oder Einheit.");
                    $i = strtolower(ascii($k)); if (isset($ids[$i])) throw new RuntimeException("$k ist doppelt eingetragen."); $ids[$i] = 1;
                    $l[] = ['id' => $i, 'kennzeichen' => $k, 'typ' => $t, 'einheit' => $h];
                }
                if (!$l) throw new RuntimeException('Mindestens ein Fahrzeug muss bleiben.');
                aendern(function (&$c) use ($l) { $c['fahrzeuge'] = $l; }); weiter('fahrzeuge', 'Fahrzeuge gespeichert.');
            case 'mail': case 'nas':
                aendern(function (&$c) use ($tat) {
                    if ($tat === 'mail') {
                        $c['mail_art'] = in_array(feld('mail_art'), ['aus', 'smtp', 'graph'], true) ? feld('mail_art') : 'aus';
                        foreach (['mail_an', 'mail_von', 'smtp_host', 'smtp_user', 'graph_tenant', 'graph_client'] as $k) $c[$k] = feld($k);
                        $c['smtp_port'] = (int)feld('smtp_port') ?: 587; $c['smtp_sicherheit'] = in_array(feld('smtp_sicherheit'), ['starttls', 'ssl', 'keine'], true) ? feld('smtp_sicherheit') : 'starttls';
                        foreach (['smtp_pass', 'graph_secret'] as $k) if (feld($k) !== '') $c[$k] = feld($k);
                        foreach (array_filter([...empfaenger($c), $c['mail_von']]) as $a) if (!filter_var($a, FILTER_VALIDATE_EMAIL)) throw new RuntimeException("$a ist keine gültige E-Mail-Adresse.");
                        if ($c['smtp_host'] !== '' && !preg_match('/^[A-Za-z0-9.-]+$/', $c['smtp_host'])) throw new RuntimeException('Der Mailserver-Name ist ungültig.');
                        if ($c['mail_art'] !== 'aus' && (!empfaenger($c) || $c['mail_von'] === '')) throw new RuntimeException('Bitte Absender und mindestens einen Empfänger eintragen.');
                        if ($c['mail_art'] === 'smtp' && $c['smtp_host'] === '') throw new RuntimeException('Bitte den Mailserver eintragen.');
                        if ($c['mail_art'] === 'graph' && ($c['graph_tenant'] === '' || $c['graph_client'] === '' || $c['graph_secret'] === '')) throw new RuntimeException('Bitte Mandanten-ID, Anwendungs-ID und Geheimnis eintragen.');
                    } else {
                        $c['smb_an'] = feld('smb_an') === '1';
                        foreach (['smb_pfad', 'smb_user', 'smb_domain'] as $k) $c[$k] = feld($k);
                        if (feld('smb_pass') !== '') $c['smb_pass'] = feld('smb_pass');
                        if ($c['smb_an'] || $c['smb_pfad'] !== '') smb_teile($c['smb_pfad']);
                    }
                });
                $cfg = einstellungen();
                if (feld('test') === '') weiter('einstellungen', 'Gespeichert.');
                if ($tat === 'mail') { if ($cfg['mail_art'] === 'aus') throw new RuntimeException('Der E-Mail-Versand ist ausgeschaltet.'); mail_senden($cfg, 'Monatscheck: Testmail', "Der E-Mail-Versand des Monatschecks funktioniert.\n"); weiter('einstellungen', 'Gespeichert. Die Testmail wurde an ' . $cfg['mail_an'] . ' übergeben.'); }
                if ($cfg['smb_pfad'] === '') throw new RuntimeException('Bitte den NAS-Pfad eintragen.');
                $t = sys_get_temp_dir() . '/Monatscheck-Test-' . bin2hex(random_bytes(3)) . '.txt'; file_put_contents($t, 'Test des Monatschecks ' . date('d.m.Y H:i') . "\n");
                try { smb_kopieren($cfg, $t, []); } finally { @unlink($t); }
                weiter('einstellungen', 'Gespeichert. Eine Testdatei liegt jetzt auf der NAS und kann gelöscht werden.');
            case 'zugang':
                $pin = feld('pin'); $pw = (string)($_POST['neu'] ?? ''); $url = rtrim(feld('adresse'), '/');
                if ($pin !== '' && !preg_match('/^\d{6,12}$/', $pin)) throw new RuntimeException('Die PIN braucht 6 bis 12 Ziffern.');
                if ($pw !== '' && strlen($pw) < 12) throw new RuntimeException('Das Verwaltungspasswort braucht mindestens 12 Zeichen.');
                if (!preg_match('#^https?://[A-Za-z0-9.:/_-]+$#', $url)) throw new RuntimeException('Die Adresse muss mit https:// beginnen.');
                aendern(function (&$c) use ($pin, $pw, $url) { $c['adresse'] = $url; if ($pin !== '') $c['pin_hash'] = password_hash($pin, PASSWORD_DEFAULT); if ($pw !== '') $c['admin_hash'] = password_hash($pw, PASSWORD_DEFAULT); });
                if ($pw !== '') $_SESSION['admin'] = hash('sha256', einstellungen()['admin_hash']);
                weiter('einstellungen', 'Gespeichert.' . ($pin !== '' ? ' Alle Geräte brauchen jetzt die neue PIN.' : ''));
        }
    } catch (Throwable $x) { weiter(in_array($tat, ['nochmal', 'loeschen'], true) ? 'archiv' : ($tat === 'fahrzeuge' ? 'fahrzeuge' : 'einstellungen'), '', $x->getMessage()); }
    weiter('archiv');
}
if ($in && isset($_GET['pdf'])) {
    try { $d = json_lesen(datensatz_datei((string)$_GET['pdf'])); } catch (Throwable) { $d = null; }
    $f = $d ? FP_DATEN . '/archiv/' . $d['pdf'] : '';
    if (!is_file($f)) { http_response_code(404); exit('Die Datei gibt es nicht mehr.'); }
    header('Content-Type: application/pdf'); header('Content-Length: ' . filesize($f)); header('Content-Disposition: inline; filename="' . basename($f) . '"'); readfile($f); exit;
}
$csrf = '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
$text = function (string $n, string $name, string $zusatz = '', string $hilfe = '', string $art = 'text') use ($cfg) {
    $geheim = $art === 'password';
    echo '<label>' . e($name) . '<input name="' . $n . '" type="' . $art . '" autocomplete="' . ($geheim ? 'new-password' : 'off') . '" value="' . ($geheim ? '' : e($cfg[$n])) . '"'
       . ($geheim && $cfg[$n] !== '' ? ' placeholder="gespeichert, leer lassen"' : ' placeholder="' . e($zusatz) . '"') . '>' . ($hilfe !== '' ? '<small>' . e($hilfe) . '</small>' : '') . '</label>';
};
$wahl = function (string $n, string $name, array $o) use ($cfg) {
    echo '<label>' . e($name) . '<select name="' . $n . '">'; foreach ($o as $k => $t) echo '<option value="' . e($k) . '"' . ((string)$cfg[$n] === (string)$k ? ' selected' : '') . '>' . e($t) . '</option>'; echo '</select></label>';
};
?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Monatscheck – Verwaltung</title><link rel="stylesheet" href="app.css?v=<?= e($v) ?>"></head><body>
<?php if (!$in): ?>
<main class="pin"><h1>Verwaltung des Monatschecks</h1><form method="post"><?= $csrf ?><label>Passwort<input type="password" name="passwort" required autofocus autocomplete="current-password"></label>
<?php if ($fehler): ?><p class="fehler" role="alert"><?= e($fehler) ?></p><?php endif ?><button class="haupt">Anmelden</button></form></main>
<?php else: ?>
<main><nav><?php foreach (['archiv' => 'Archiv', 'fahrzeuge' => 'Fahrzeuge', 'qr' => 'QR-Codes', 'einstellungen' => 'Einstellungen'] as $k => $n): ?><a href="?s=<?= $k ?>"<?= $k === $seite ? ' aria-current="page"' : '' ?>><?= $n ?></a><?php endforeach ?>
<a href="./">Formular</a><form method="post"><?= $csrf ?><button class="link" name="tat" value="abmelden">Abmelden</button></form></nav>
<?php if ($gut): ?><p class="gut" role="status"><?= e($gut) ?></p><?php endif ?><?php if ($fehler): ?><p class="fehler" role="alert"><?= e($fehler) ?></p><?php endif ?>

<?php if ($seite === 'archiv'): $alle = alle_datensaetze(); $monat = date('Y-m');
$da = []; foreach ($alle as $d) if (str_starts_with($d['datum'], $monat)) $da[$d['kennzeichen']] = 1; $fehlt = array_filter($cfg['fahrzeuge'], fn($f) => !isset($da[$f['kennzeichen']])); ?>
<h1>Archiv</h1><p><?= $fehlt ? 'Diesen Monat noch nicht geprüft: <b>' . e(implode(', ', array_column($fehlt, 'kennzeichen'))) . '</b>' : 'Diesen Monat sind alle Fahrzeuge geprüft.' ?></p>
<?php if (!$alle): ?><p class="leise">Noch keine Prüfungen vorhanden.</p><?php else: ?>
<div class="tab"><table><tr><th>Datum</th><th>Fahrzeug</th><th>Geprüft von</th><th>Störungen</th><th>E-Mail</th><th>NAS</th><th></th></tr>
<?php foreach ($alle as $d): $s = stoerungen($d); ?><tr><td class="nw"><a href="?pdf=<?= e($d['id']) ?>" target="_blank" rel="noopener"><?= e(datum_de($d['datum'])) ?></a></td><td><?= e($d['kennzeichen']) ?><br><span class="leise"><?= e("{$d['typ']}, {$d['einheit']}") ?></span></td><td><?= e($d['name']) ?></td><td<?= $s ? ' class="fehler"' : '' ?>><?= $s ? e(implode(', ', $s)) : 'keine' ?></td>
<?php foreach (['mail' => 'verschickt', 'nas' => 'gespeichert'] as $a => $ok): $x = $d['versand'][$a]; ?><td><?= e(['ok' => $ok, 'aus' => '–', 'offen' => $x['fehler'] ? 'wird wiederholt' : 'in Arbeit', 'fehler' => 'aufgegeben'][$x['stand']]) ?>
<?php if ($x['fehler']): ?><br><small class="fehler"><?= e($x['fehler']) ?></small><?php endif ?><?php if ($x['fehler'] || ($x['stand'] === 'aus' && ($a === 'mail' ? $cfg['mail_art'] !== 'aus' : $cfg['smb_an']))): ?><form method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= e($d['id']) ?>"><input type="hidden" name="art" value="<?= $a ?>"><button class="link" name="tat" value="nochmal">Jetzt senden</button></form><?php endif ?></td><?php endforeach ?>
<td><form method="post" data-frage="Prüfung von <?= e($d['kennzeichen']) ?> vom <?= e(datum_de($d['datum'])) ?> hier endgültig löschen?"><?= $csrf ?><input type="hidden" name="id" value="<?= e($d['id']) ?>"><button class="link" name="tat" value="loeschen">Löschen</button></form></td></tr><?php endforeach ?></table></div><?php endif ?>

<?php elseif ($seite === 'fahrzeuge'): ?>
<h1>Fahrzeuge</h1><form method="post"><?= $csrf ?><div class="tab"><table><tr><th>Kennzeichen</th><th>Fahrzeugtyp</th><th>Einheit</th><th>Entfernen</th></tr>
<?php $i = 0; foreach ([...$cfg['fahrzeuge'], ...array_fill(0, 4, null)] as $f): ?><tr><?php foreach (['kennzeichen' => 'Kennzeichen', 'typ' => 'Fahrzeugtyp', 'einheit' => 'Einheit'] as $k => $n): ?><td><input aria-label="<?= $n ?>" name="fz[<?= $i ?>][<?= $k ?>]" value="<?= e($f[$k] ?? '') ?>" placeholder="<?= $f ? '' : 'neu' ?>"></td><?php endforeach ?><td><?php if ($f): ?><input type="checkbox" aria-label="<?= e($f['kennzeichen']) ?> entfernen" name="fz[<?= $i ?>][weg]" value="1"><?php endif ?></td></tr><?php $i++; endforeach ?></table></div>
<p class="leise">Ältere Prüfungen bleiben im Archiv, auch wenn ein Fahrzeug entfernt wird. Nach einem neuen Kennzeichen den QR-Code neu drucken.</p><button class="haupt" name="tat" value="fahrzeuge">Speichern</button></form>

<?php elseif ($seite === 'qr'): ?>
<div class="nodruck"><h1>QR-Codes</h1><p>Ausdrucken und ins Fahrzeug kleben. Der Code öffnet das Formular mit dem passenden Fahrzeug.</p><button class="haupt" id="drucken">Drucken</button></div>
<div class="codes"><?php foreach ($cfg['fahrzeuge'] as $f): ?><div class="code" data-url="<?= e($cfg['adresse'] . '/?f=' . $f['id']) ?>"><b><?= e($f['kennzeichen']) ?></b><?= e("{$f['typ']}, {$f['einheit']}") ?><br><small>Monatliche Überprüfung</small></div><?php endforeach ?></div>

<?php else: ?>
<h1>Einstellungen</h1>
<form method="post"><?= $csrf ?><h2>E-Mail</h2><div class="raster"><?php
$wahl('mail_art', 'Versand über', ['aus' => 'ausgeschaltet', 'smtp' => 'Mailserver (SMTP)', 'graph' => 'Microsoft 365']);
$text('mail_an', 'Empfänger', 'geraetewart@…', 'Mehrere mit Komma trennen'); $text('mail_von', 'Absender', 'postfach@…', 'Muss zum Postfach passen'); ?></div>
<div data-nur="smtp"><h2>Mailserver</h2><div class="raster"><?php $text('smtp_host', 'Server', 'mail.example.de'); $text('smtp_port', 'Port', '587'); $wahl('smtp_sicherheit', 'Verschlüsselung', ['starttls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'keine' => 'keine (nur intern)']); $text('smtp_user', 'Benutzer'); $text('smtp_pass', 'Passwort', '', '', 'password') ?></div></div>
<div data-nur="graph"><h2>Microsoft 365</h2><div class="raster"><?php $text('graph_tenant', 'Verzeichnis-ID (Mandant)'); $text('graph_client', 'Anwendungs-ID (Client)'); $text('graph_secret', 'Geheimer Clientschlüssel (Wert)', '', '', 'password') ?></div><p class="leise">Die App-Registrierung braucht die Anwendungsberechtigung „Mail.Send“ von Microsoft Graph mit Administratorzustimmung.</p></div>
<input type="hidden" name="tat" value="mail"><p><button class="haupt">Speichern</button> <button class="neben" name="test" value="1">Speichern und Testmail senden</button></p></form>

<form method="post"><?= $csrf ?><h2>Kopie auf der NAS</h2><div class="raster"><?php $wahl('smb_an', 'Kopie speichern', ['' => 'nein', '1' => 'ja']); $text('smb_pfad', 'Windows-Freigabe (SMB)', '//192.168.178.10/Feuerwehr/Monatscheck', 'Unterordner für Jahr und Fahrzeug werden angelegt'); $text('smb_user', 'Benutzer', '', 'Am besten ein eigener Benutzer nur für diesen Ordner'); $text('smb_pass', 'Passwort', '', '', 'password'); $text('smb_domain', 'Domäne (falls nötig)') ?></div>
<input type="hidden" name="tat" value="nas"><p><button class="haupt">Speichern</button> <button class="neben" name="test" value="1">Speichern und Testdatei ablegen</button></p></form>

<form method="post"><?= $csrf ?><h2>Zugang</h2><div class="raster"><?php $text('adresse', 'Adresse des Formulars', '', 'Steht in den QR-Codes') ?><label>Neue PIN<input name="pin" inputmode="numeric" autocomplete="off"><small>Leer lassen, um sie zu behalten. Eine neue PIN sperrt alle Geräte.</small></label><label>Neues Verwaltungspasswort<input type="password" name="neu" autocomplete="new-password"><small>Mindestens 12 Zeichen, leer = unverändert</small></label></div>
<p><button class="haupt" name="tat" value="zugang">Speichern</button></p></form><p class="leise">Version <?= e($v) ?></p>
<?php endif ?></main><script src="qrcode.js?v=<?= e($v) ?>"></script><script src="admin.js?v=<?= e($v) ?>"></script>
<?php endif ?></body></html>
