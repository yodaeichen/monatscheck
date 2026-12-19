<?php
// Gemeinsame Funktionen des Monatschecks. Eigenständig, kein Zugriff auf osTicket.
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
umask(0027);

define('FP_DATEN', rtrim(getenv('FP_DATEN') ?: ($_SERVER['FP_DATEN'] ?? '/var/lib/monatscheck'), '/'));

const STANDARD = [
    'pin_hash' => '', 'geheim' => '', 'proxy' => '',
    'adresse' => '',                       // öffentliche Adresse für die QR-Codes
    'mail_art' => 'aus',                   // aus | smtp | graph
    'mail_von' => '',
    'benutzer' => [],                      // [['name' => …, 'hash' => …], …]
    'adressbuch' => [],                    // [['name' => …, 'mail' => …, 'an' => bekommt die Prüfungen], …]
    'smtp_host' => '', 'smtp_port' => 587, 'smtp_sicherheit' => 'starttls', 'smtp_user' => '', 'smtp_pass' => '',
    'graph_tenant' => '', 'graph_client' => '', 'graph_secret' => '',
    'smb_an' => false, 'smb_pfad' => '', 'smb_user' => '', 'smb_pass' => '', 'smb_domain' => '',
    'fahrzeuge' => [['id' => 'si-fw-2429', 'kennzeichen' => 'SI FW 2429', 'typ' => 'LF 10', 'einheit' => 'Eichen Ort']],
];

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function json_lesen(string $datei): ?array {
    if (!is_file($datei)) return null;
    $d = json_decode((string)file_get_contents($datei), true);
    return is_array($d) ? $d : null;
}
/** Erst in eine Zwischendatei schreiben, dann umbenennen: nie eine halbe Datei. */
function json_schreiben(string $datei, array $d): void {
    $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $s = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    if (file_put_contents($tmp, $s) !== strlen($s)) { @unlink($tmp); throw new RuntimeException('Speicher voll oder nicht beschreibbar.'); }
    chmod($tmp, 0640);
    if (!rename($tmp, $datei)) throw new RuntimeException('Datei konnte nicht gespeichert werden.');
}
function einstellungen(): array {
    $datei = FP_DATEN . '/einstellungen.json';
    $d = json_lesen($datei);
    if ($d === null) {
        if (is_file($datei)) throw new RuntimeException('einstellungen.json ist beschädigt.');
        $d = [];
    }
    // bis Version 1.1: ein gemeinsames Verwaltungspasswort und Empfänger als Textzeile
    if (($d['admin_hash'] ?? '') !== '' && empty($d['benutzer'])) $d['benutzer'] = [['name' => 'admin', 'hash' => $d['admin_hash']]];
    if (!isset($d['adressbuch'])) foreach (array_unique(preg_split('/[,;\s]+/', (string)($d['mail_an'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []) as $a) $d['adressbuch'][] = ['name' => strstr($a, '@', true) ?: $a, 'mail' => $a, 'an' => true];
    unset($d['admin_hash'], $d['mail_an']);
    return array_merge(STANDARD, $d);
}
function benutzer_finden(array $cfg, string $name): ?array {
    foreach ($cfg['benutzer'] as $b) if (mb_strtolower($b['name']) === mb_strtolower($name)) return $b;
    return null;
}
function einstellungen_speichern(array $e): void { json_schreiben(FP_DATEN . '/einstellungen.json', $e); }

/** Führt $f unter einer Dateisperre aus. */
function gesperrt(string $name, callable $f, bool $warten = true) {
    $h = fopen(FP_DATEN . "/$name.lock", 'c');
    if (!$h || !flock($h, $warten ? LOCK_EX : LOCK_EX | LOCK_NB)) return null;
    try { return $f(); } finally { flock($h, LOCK_UN); fclose($h); }
}

function client_ip(array $cfg): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '?';
    $proxys = array_filter(array_map('trim', explode(',', $cfg['proxy'])));
    if (in_array($ip, $proxys, true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $t = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim(end($t));
    }
    return $ip;
}
function ist_https(): bool {
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}
function kopfzeilen(): void {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
}

/** Bremse gegen Durchprobieren: je Adresse 8, insgesamt 60 Fehlversuche in 15 Minuten. */
function versuche(string $art, string $ip, bool $neu = false): bool {
    return (bool)gesperrt('versuche', function () use ($art, $ip, $neu) {
        $datei = FP_DATEN . '/versuche.json'; $jetzt = time();
        $v = array_values(array_filter(json_lesen($datei) ?? [], fn($x) => $x[0] > $jetzt - 900));
        if ($neu) { $v[] = [$jetzt, $art, $ip]; json_schreiben($datei, $v); }
        $alle = array_filter($v, fn($x) => $x[1] === $art);
        return count($alle) < 60 && count(array_filter($alle, fn($x) => $x[2] === $ip)) < 8;
    });
}

// ---- PIN: Die allgemeine PIN ('*') schaltet alle Fahrzeuge frei, eine Fahrzeug-PIN nur ihr Fahrzeug.
// Das Gerät merkt sich jede Freischaltung 90 Tage; eine geänderte PIN macht ihre Freischaltungen ungültig.
function pin_hashes(array $cfg): array {
    $r = $cfg['pin_hash'] !== '' ? ['*' => $cfg['pin_hash']] : [];
    foreach ($cfg['fahrzeuge'] as $f) if (($f['pin_hash'] ?? '') !== '') $r[$f['id']] = $f['pin_hash'];
    return $r;
}
function frei_wert(array $cfg, string $fuer, int $bis, string $hash): string {
    return "$fuer.$bis." . hash_hmac('sha256', "$fuer|$bis|$hash", $cfg['geheim']);
}
/** Gültige Freischaltungen dieses Geräts: ['*' => Wert, 'si-fw-2429' => Wert, …] */
function freischaltungen(array $cfg): array {
    $r = []; $h = pin_hashes($cfg); $c = $_COOKIE['fp_frei'] ?? '';
    if ($cfg['geheim'] === '' || !is_string($c)) return [];
    foreach (array_slice(explode('~', $c), 0, 60) as $w) {
        $t = explode('.', $w); if (count($t) !== 3) continue;
        if (isset($h[$t[0]]) && (int)$t[1] > time() && hash_equals(frei_wert($cfg, $t[0], (int)$t[1], $h[$t[0]]), $w)) $r[$t[0]] = $w;
    }
    return $r;
}
/** Fahrzeuge, die auf diesem Gerät geprüft werden dürfen. */
function freie_fahrzeuge(array $cfg): array {
    $f = freischaltungen($cfg);
    return array_values(array_filter($cfg['fahrzeuge'], fn($x) => isset($f['*']) || isset($f[$x['id']])));
}
/** Prüft die PIN gegen alle hinterlegten und merkt sich die Treffer. Liefert, was freigeschaltet wurde. */
function pin_pruefen(array $cfg, string $pin): array {
    $neu = [];
    foreach (pin_hashes($cfg) as $k => $h) if (password_verify($pin, $h)) $neu[] = (string)$k;
    if ($neu) {
        $bis = time() + 90 * 86400; $alle = freischaltungen($cfg); $h = pin_hashes($cfg);
        foreach ($neu as $k) $alle[$k] = frei_wert($cfg, $k, $bis, $h[$k]);
        setcookie('fp_frei', implode('~', $alle), ['expires' => $bis, 'path' => '/monatscheck/', 'secure' => ist_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }
    return $neu;
}
function pin_fehler(string $pin): string {
    if (!preg_match('/^\d{6,12}$/', $pin)) return 'Eine PIN braucht 6 bis 12 Ziffern.';
    if (preg_match('/^(\d)\1+$/', $pin) || str_contains('01234567890123', $pin) || str_contains('32109876543210', $pin)) return "Die PIN $pin ist zu leicht zu erraten.";
    return '';
}

// ---- Texte und Dateinamen
function ascii(string $s): string {
    $s = strtr($s, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue','ß'=>'ss']);
    $s = (string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    return trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-') ?: 'x';
}
function zeile($s, int $max): string {
    $s = is_string($s) && mb_check_encoding($s, 'UTF-8') ? $s : '';
    return mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $s)), 0, $max);
}
function alle_punkte(): array { $p = require __DIR__ . '/punkte.php'; return $p['links'] + $p['rechts'] + $p['jn']; }
function datum_de(string $iso): string { return date('d.m.Y', (int)strtotime($iso)); }

function stoerungen(array $d): array {
    $r = [];
    foreach (alle_punkte() as $k => $name) if (($d['punkte'][$k]['w'] ?? '') === 'S') $r[$k] = $name;
    return $r;
}
function betreff(array $d): string {
    $n = count($s = stoerungen($d));
    $kopf = 'Monatscheck ' . $d['kennzeichen'] . ' (' . $d['typ'] . ') vom ' . datum_de($d['datum']) . ': ';
    return $kopf . ($n === 0 ? 'keine Störung' : ($n === 1 ? '1 Störung' : "$n Störungen") . ' – ' . mb_strimwidth(implode(', ', $s), 0, 90, '…'));
}
function mailtext(array $d): string {
    $z = ["Monatliche Überprüfung", "",
        "Fahrzeug:  {$d['kennzeichen']}, {$d['typ']}, {$d['einheit']}", "Datum:     " . datum_de($d['datum']), "Geprüft:   {$d['name']}", ""];
    $namen = alle_punkte(); $s = stoerungen($d); $notiz = fn($k) => ($n = $d['punkte'][$k]['n'] ?? '') !== '' ? ": $n" : '';
    $z[] = $s ? 'Störungen:' : 'Keine Störungen.';
    foreach ($s as $k => $n) $z[] = "- $n" . $notiz($k);
    $p = require __DIR__ . '/punkte.php';
    $m = []; foreach ($p['jn'] as $k => $n) if (($d['punkte'][$k]['w'] ?? '') === 'J') $m[] = "- $n: weitergemeldet" . (($x = $d['punkte'][$k]['n'] ?? '') !== '' ? " ($x)" : '');
    if ($m) array_push($z, '', 'Schäden und Meldungen:', ...$m);
    $h = []; foreach ($namen as $k => $n) if (!isset($s[$k]) && ($d['punkte'][$k]['w'] ?? '') !== 'J' && $notiz($k) !== '') $h[] = "- $n" . $notiz($k);
    if ($h) array_push($z, '', 'Notizen:', ...$h);
    $o = []; foreach ($namen as $k => $n) if (($d['punkte'][$k]['w'] ?? '') === '') $o[] = $n;
    if ($o) array_push($z, '', 'Nicht ausgefüllt: ' . implode(', ', $o));
    if ($d['bemerkungen'] !== '') array_push($z, '', 'Bemerkungen:', $d['bemerkungen']);
    array_push($z, '', 'Das vollständige Formular ist als PDF angehängt.');
    return implode("\n", $z) . "\n";
}

// ---- Datensätze
function datensatz_datei(string $id): string {
    if (!preg_match('/^[a-f0-9-]{36}$/', $id)) throw new InvalidArgumentException('Ungültige Kennung.');
    return FP_DATEN . "/daten/$id.json";
}
function alle_datensaetze(): array {
    $r = [];
    foreach (glob(FP_DATEN . '/daten/*.json') ?: [] as $f) if ($d = json_lesen($f)) $r[] = $d;
    usort($r, fn($a, $b) => [$b['datum'], $b['eingang']] <=> [$a['datum'], $a['eingang']]);
    return $r;
}
