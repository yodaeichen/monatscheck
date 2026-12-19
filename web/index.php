<?php
declare(strict_types=1);
$app = getenv('FP_APP') ?: ($_SERVER['FP_APP'] ?? dirname(__DIR__) . '/app');
require $app . '/lib.php';
kopfzeilen(); ini_set('display_errors', '0');
$cfg = einstellungen(); $v = trim((string)@file_get_contents(dirname($app) . '/VERSION'));
$wahl = preg_match('/^[a-z0-9-]{1,60}$/', (string)($_GET['f'] ?? '')) ? $_GET['f'] : '';
$meldung = '';
if (!geraet_ok($cfg) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = client_ip($cfg); $pin = preg_replace('/\s+/', '', (string)($_POST['pin'] ?? ''));
    if (!versuche('pin', $ip)) { http_response_code(429); $meldung = 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.'; }
    elseif ($cfg['pin_hash'] !== '' && password_verify($pin, $cfg['pin_hash'])) {
        geraet_merken($cfg); header('Location: ./' . ($wahl !== '' ? '?f=' . $wahl : ''), true, 303); exit;
    } else { versuche('pin', $ip, true); http_response_code(403); $meldung = 'Die PIN stimmt nicht.'; }
}
$ok = geraet_ok($cfg); $p = require $app . '/punkte.php';
?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Monatscheck</title><meta name="theme-color" content="#ffffff"><meta name="format-detection" content="telephone=no">
<meta name="apple-mobile-web-app-title" content="Monatscheck"><link rel="stylesheet" href="app.css?v=<?= e($v) ?>"></head>
<body>
<?php if (!$ok): ?>
<main class="pin"><img src="logo.png" alt="Stadt Kreuztal" width="170"><h1>Monatscheck</h1>
<form method="post"><label for="pin">PIN</label>
<input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="off" required autofocus<?= $meldung ? ' aria-describedby="m"' : '' ?>>
<?php if ($meldung): ?><p class="fehler" id="m" role="alert"><?= e($meldung) ?></p><?php endif ?>
<button class="haupt">Weiter</button></form><p class="leise">Dieses Gerät bleibt danach 90 Tage freigeschaltet.</p></main>
<?php else:
function punkt(string $k, string $name, bool $jn): void { $w = $jn ? ['J' => ['J', 'weitergemeldet'], 'N' => ['N', 'nicht weitergemeldet']] : ['iO' => ['i.O.', 'in Ordnung'], 'S' => ['S.', 'Störung']]; ?>
<div class="punkt" data-k="<?= e($k) ?>" role="group" aria-labelledby="l-<?= e($k) ?>"><span class="name" id="l-<?= e($k) ?>"><?= e($name) ?></span>
<div class="wahl"><?php foreach ($w as $wert => [$t, $lang]): ?><button type="button" data-w="<?= $wert ?>" aria-pressed="false" aria-label="<?= e("$name: $lang") ?>"><?= $t ?></button><?php endforeach ?></div>
<input class="notiz" type="text" maxlength="80" placeholder="Notiz" aria-label="Notiz zu <?= e($name) ?>" autocomplete="off"></div>
<?php } ?>
<header class="leiste"><div><b>Monatscheck</b><span id="stand" aria-live="polite"></span></div><div class="balken"><i id="balken"></i></div></header>
<main id="formular" data-wahl="<?= e($wahl) ?>">
<section class="kopf">
<label>Fahrzeug<select id="fahrzeug"><option value="">Bitte wählen</option><?php foreach ($cfg['fahrzeuge'] as $f): ?><option value="<?= e($f['id']) ?>"><?= e("{$f['kennzeichen']} · {$f['typ']} · {$f['einheit']}") ?></option><?php endforeach ?></select></label>
<label>Datum<input id="datum" type="date"></label>
<label>Name, Vorname<input id="name" type="text" maxlength="60" autocomplete="off" autocapitalize="words"></label>
</section>
<div class="spalten">
<section><h2>Prüfpunkte 1–24</h2><?php foreach ($p['links'] as $k => $n) punkt($k, $n, false) ?></section>
<section><h2>Prüfpunkte 25–44</h2><?php foreach ($p['rechts'] as $k => $n) punkt($k, $n, false) ?>
<h2>Schäden und Meldungen <small>J = weitergemeldet, N = nicht weitergemeldet</small></h2><?php foreach ($p['jn'] as $k => $n) punkt($k, $n, true) ?></section>
</div>
<section><h2><label for="bemerkungen">Bemerkungen zur Überprüfung</label></h2><textarea id="bemerkungen" rows="6" maxlength="3000" placeholder="z. B. HU, AU, UVV, Service"></textarea></section>
<section><h2 id="us">Unterschrift</h2><div class="unterschrift"><canvas id="unterschrift" role="img" aria-labelledby="us"></canvas><span id="hinweis">Hier mit Finger oder Stift unterschreiben</span></div>
<button type="button" id="neu" class="neben">Unterschrift löschen</button></section>
<p class="fehler" id="fehler" role="alert" hidden></p>
<button type="button" class="haupt" id="senden">Prüfung absenden</button>
<p class="leise"><button type="button" class="link" id="leeren">Formular leeren</button></p>
</main>
<dialog id="frage"><h2 id="frage-t"></h2><p id="frage-x"></p><div class="knoepfe"><button type="button" class="neben" id="nein">Zurück</button><button type="button" class="haupt" id="ja"></button></div></dialog>
<main id="fertig" class="pin" hidden><h1>Prüfung gespeichert</h1><p id="fertig-x"></p><p class="leise" id="fertig-d"></p><button type="button" class="haupt" id="weiter">Nächstes Fahrzeug prüfen</button></main>
<script src="app.js?v=<?= e($v) ?>"></script>
<?php endif ?>
</body></html>
