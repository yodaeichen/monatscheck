<?php
// Verschickt E-Mails und legt Kopien auf der NAS-Freigabe ab. Läuft minütlich per cron als www-data.
//   php versand.php                offene Aufträge abarbeiten
// Fehlgeschlagenes wird wiederholt: 1, 5, 15, 60 Minuten, danach stündlich, höchstens 7 Tage.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

function mime_kopf(string $s): string { return mb_encode_mimeheader($s, 'UTF-8', 'B', "\r\n"); }
function empfaenger(array $cfg): array {
    return array_column(array_filter($cfg['adressbuch'], fn($a) => !empty($a['an'])), 'mail');
}
function mail_senden(array $cfg, string $betreff, string $text, ?string $pdf = null, string $id = ''): void {
    $an = empfaenger($cfg); $von = $cfg['mail_von'];
    if ($von === '') throw new RuntimeException('Der Absender fehlt (Einstellungen).');
    if (!$an) throw new RuntimeException('Im Adressbuch ist kein Empfänger angehakt.');
    $cfg['mail_art'] === 'graph' ? graph_senden($cfg, $von, $an, $betreff, $text, $pdf) : smtp_senden($cfg, $von, $an, $betreff, $text, $pdf, $id);
}
function smtp_senden(array $cfg, string $von, array $an, string $betreff, string $text, ?string $pdf, string $id): void {
    $g = 'fp' . bin2hex(random_bytes(12)); $dom = substr((string)strrchr($von, '@'), 1);
    // feste Message-ID je Prüfung: eine Wiederholung wird von vielen Programmen als dieselbe Mail erkannt
    $m = 'Date: ' . date('r') . "\r\nFrom: " . mime_kopf('Monatscheck') . " <$von>\r\nTo: " . implode(",\r\n ", $an)
       . "\r\nSubject: " . mime_kopf($betreff) . "\r\nMessage-ID: <" . ($id ?: bin2hex(random_bytes(16))) . "@$dom>\r\nMIME-Version: 1.0\r\n"
       . "Content-Type: multipart/mixed; boundary=\"$g\"\r\n\r\n--$g\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
       . chunk_split(base64_encode(str_replace("\n", "\r\n", $text)));
    if ($pdf !== null) $m .= "--$g\r\nContent-Type: application/pdf\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\""
       . basename($pdf) . "\"\r\n\r\n" . chunk_split(base64_encode(datei_inhalt($pdf)));
    $m .= "--$g--\r\n";
    $ssl = $cfg['smtp_sicherheit'] === 'ssl';
    $h = fopen('php://temp', 'r+'); fwrite($h, $m); rewind($h);
    $c = curl_init(($ssl ? 'smtps' : 'smtp') . '://' . $cfg['smtp_host'] . ':' . (int)$cfg['smtp_port'] . '/' . (gethostname() ?: 'localhost'));
    $o = [CURLOPT_MAIL_FROM => "<$von>", CURLOPT_MAIL_RCPT => array_map(fn($a) => "<$a>", $an), CURLOPT_UPLOAD => true, CURLOPT_INFILE => $h,
          CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 90, CURLOPT_PROXY => '',
          CURLOPT_USE_SSL => $ssl || $cfg['smtp_sicherheit'] === 'starttls' ? CURLUSESSL_ALL : CURLUSESSL_NONE];
    if ($cfg['smtp_user'] !== '') { $o[CURLOPT_USERNAME] = $cfg['smtp_user']; $o[CURLOPT_PASSWORD] = $cfg['smtp_pass']; }
    curl_setopt_array($c, $o);
    $ok = curl_exec($c); $err = curl_error($c); $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    if ($ok === false) throw new RuntimeException('SMTP: ' . $err . ($code ? " (Code $code)" : ''));
}
function http_post(string $url, string $body, array $kopf): array {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $kopf, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 90]);
    $r = curl_exec($c);
    if ($r === false) throw new RuntimeException('Microsoft 365: ' . curl_error($c));
    return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), json_decode((string)$r, true) ?: []];
}
function graph_senden(array $cfg, string $von, array $an, string $betreff, string $text, ?string $pdf): void {
    $login = getenv('FP_TEST_LOGIN') ?: 'https://login.microsoftonline.com'; $api = getenv('FP_TEST_GRAPH') ?: 'https://graph.microsoft.com';
    [$code, $t] = http_post("$login/" . rawurlencode($cfg['graph_tenant']) . '/oauth2/v2.0/token', http_build_query(['client_id' => $cfg['graph_client'],
        'client_secret' => $cfg['graph_secret'], 'scope' => 'https://graph.microsoft.com/.default', 'grant_type' => 'client_credentials']), ['Content-Type: application/x-www-form-urlencoded']);
    if ($code !== 200 || empty($t['access_token'])) throw new RuntimeException('Microsoft 365, Anmeldung: ' . mb_substr((string)($t['error_description'] ?? "Code $code"), 0, 200));
    $msg = ['subject' => $betreff, 'body' => ['contentType' => 'Text', 'content' => $text], 'toRecipients' => array_map(fn($a) => ['emailAddress' => ['address' => $a]], $an)];
    if ($pdf !== null) $msg['attachments'] = [['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => basename($pdf), 'contentType' => 'application/pdf', 'contentBytes' => base64_encode(datei_inhalt($pdf))]];
    [$code, $r] = http_post("$api/v1.0/users/" . rawurlencode($von) . '/sendMail', json_encode(['message' => $msg, 'saveToSentItems' => true], JSON_THROW_ON_ERROR),
        ['Content-Type: application/json', 'Authorization: Bearer ' . $t['access_token']]);
    if ($code !== 202) throw new RuntimeException('Microsoft 365, Versand: ' . mb_substr((string)($r['error']['message'] ?? "Code $code"), 0, 200));
}
function datei_inhalt(string $f): string {
    $s = @file_get_contents($f);
    if ($s === false || $s === '') throw new RuntimeException('PDF nicht lesbar: ' . basename($f));
    return $s;
}

/** Freigabe in Server/Freigabe/Unterordner zerlegen; Schreibweisen //nas/x und \\nas\x sind beide erlaubt. */
function smb_teile(string $pfad): array {
    $t = array_values(array_filter(explode('/', str_replace('\\', '/', $pfad)), fn($x) => $x !== ''));
    foreach ($t as $x) if ($x === '..' || !preg_match('/^[\p{L}\p{N} ._$-]+$/u', $x)) throw new RuntimeException('NAS-Pfad enthält unzulässige Zeichen.');
    if (count($t) < 2) throw new RuntimeException('NAS-Pfad muss wie //nas/freigabe/ordner aussehen.');
    return [$t[0], $t[1], array_slice($t, 2)];
}
function smb_befehl(array $cfg, string $befehl): array {
    [$srv, $frei] = smb_teile($cfg['smb_pfad']);
    $auth = tempnam(sys_get_temp_dir(), 'fp'); chmod($auth, 0600);
    file_put_contents($auth, "username={$cfg['smb_user']}\npassword={$cfg['smb_pass']}\n" . ($cfg['smb_domain'] !== '' ? "domain={$cfg['smb_domain']}\n" : ''));
    try {
        exec('timeout 60 smbclient ' . escapeshellarg("//$srv/$frei") . ' -A ' . escapeshellarg($auth) . ' -t 20 -c ' . escapeshellarg($befehl) . ' 2>&1', $aus, $code);
    } finally { @unlink($auth); }
    return [$code, trim(implode(' ', $aus))];
}
function smb_kopieren(array $cfg, string $quelle, array $unterordner): void {
    setlocale(LC_CTYPE, 'C.UTF-8');
    [, , $basis] = smb_teile($cfg['smb_pfad']);
    $weg = ''; $b = '';
    foreach (array_merge($basis, $unterordner) as $o) { $weg .= ($weg === '' ? '' : '/') . $o; $b .= "mkdir \"$weg\"; "; }   // vorhandene Ordner stören nicht
    $ziel = ($weg === '' ? '' : "$weg/") . basename($quelle);
    [$code, $aus] = smb_befehl($cfg, $b . "put \"$quelle\" \"$ziel\"");
    // Kontrolle: Datei muss in voller Größe angekommen sein
    if ($code === 0) {
        [$code, $ls] = smb_befehl($cfg, "ls \"$ziel\"");
        if ($code !== 0 || !preg_match('/\s' . filesize($quelle) . '\s/', $ls)) { $code = 1; $aus = "Datei nicht vollständig angekommen: $ls"; }
    }
    if ($code !== 0) {
        preg_match('/NT_STATUS_(?!OBJECT_NAME_COLLISION)\w+/', $aus, $m);
        $t = ['NT_STATUS_LOGON_FAILURE' => 'Anmeldung abgelehnt (Benutzer/Passwort)', 'NT_STATUS_BAD_NETWORK_NAME' => 'Freigabe nicht gefunden', 'NT_STATUS_ACCESS_DENIED' => 'Kein Schreibrecht', 'NT_STATUS_CONNECTION_REFUSED' => 'NAS nimmt keine Verbindung an', 'NT_STATUS_HOST_UNREACHABLE' => 'NAS nicht erreichbar', 'NT_STATUS_IO_TIMEOUT' => 'NAS antwortet nicht'];
        throw new RuntimeException('NAS: ' . ($t[$m[0] ?? ''] ?? ($m[0] ?? mb_substr($aus, 0, 200))));
    }
}

function versand_lauf(): void {
    $cfg = einstellungen(); $warten = [60, 300, 900, 3600];
    foreach (glob(FP_DATEN . '/daten/*.json') ?: [] as $f) {
        $d = json_lesen($f); if (!$d) continue;
        foreach (['mail', 'nas'] as $art) {
            $s = $d['versand'][$art] ?? null;
            if (!$s || $s['stand'] !== 'offen' || $s['naechster'] > time()) continue;
            try {
                $pdf = FP_DATEN . '/archiv/' . $d['pdf'];
                if ($art === 'mail') {
                    if ($cfg['mail_art'] === 'aus') $s['stand'] = 'aus';
                    else { mail_senden($cfg, betreff($d), mailtext($d), $pdf, $d['id']); $s['stand'] = 'ok'; }
                } else {
                    if (!$cfg['smb_an']) $s['stand'] = 'aus';
                    else { smb_kopieren($cfg, $pdf, explode('/', dirname($d['pdf']))); $s['stand'] = 'ok'; }
                }
                $s['fehler'] = ''; $s['zeit'] = time();
            } catch (Throwable $x) {
                $s['fehler'] = $x->getMessage(); $s['versuch']++;
                $s['naechster'] = time() + ($warten[$s['versuch'] - 1] ?? 3600);
                if (time() - $d['eingang'] > 7 * 86400 && $s['versuch'] > 20) $s['stand'] = 'fehler';
                fwrite(STDERR, date('c') . " $art {$d['id']}: {$s['fehler']}\n");
            }
            // sofort festhalten, damit nichts doppelt verschickt wird; inzwischen Gelöschtes nicht wieder anlegen
            $d['versand'][$art] = $s;
            gesperrt('daten', function () use ($f, $d) { if (is_file($f)) json_schreiben($f, $d); });
        }
    }
}
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) gesperrt('versand', fn() => versand_lauf(), false);
