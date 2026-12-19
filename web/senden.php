<?php
declare(strict_types=1);
$app = getenv('FP_APP') ?: ($_SERVER['FP_APP'] ?? dirname(__DIR__) . '/app');
require $app . '/lib.php'; require $app . '/pdf.php';
kopfzeilen(); header('Content-Type: application/json; charset=utf-8'); ini_set('display_errors', '0');
function antwort(int $code, array $d): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function nein(string $t): never { antwort(422, ['fehler' => $t]); }

try {
    $cfg = einstellungen();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) antwort(405, ['fehler' => 'Nicht erlaubt.']);
    $frei = freie_fahrzeuge($cfg);
    if (!$frei) antwort(401, ['fehler' => 'Bitte die PIN neu eingeben.']);
    $roh = (string)file_get_contents('php://input', false, null, 0, 2_000_001);
    if (strlen($roh) > 2_000_000) antwort(413, ['fehler' => 'Die Daten sind zu groß.']);
    $in = json_decode($roh, true); if (!is_array($in)) nein('Die Daten sind unvollständig angekommen.');
    $datei = datensatz_datei(is_string($in['id'] ?? null) ? $in['id'] : '');

    $fz = null; foreach ($cfg['fahrzeuge'] as $f) if ($f['id'] === ($in['fahrzeug'] ?? null)) $fz = $f;
    if (!$fz) nein('Bitte ein Fahrzeug auswählen.');
    if (!in_array($fz['id'], array_column($frei, 'id'), true)) antwort(401, ['fehler' => 'Bitte die PIN für dieses Fahrzeug eingeben.']);
    $datum = DateTime::createFromFormat('!Y-m-d', is_string($in['datum'] ?? null) ? $in['datum'] : '');
    if (!$datum || $datum->format('Y-m-d') !== $in['datum']) nein('Bitte ein gültiges Datum eintragen.');
    if ($datum->getTimestamp() > time()) nein('Das Datum liegt in der Zukunft.');
    if ($datum->getTimestamp() < time() - 366 * 86400) nein('Das Datum liegt mehr als ein Jahr zurück.');
    $name = zeile($in['name'] ?? '', 60); if (mb_strlen($name) < 3) nein('Bitte den Namen eintragen.');

    $jn = (require $app . '/punkte.php')['jn']; $punkte = []; $zahl = 0;
    foreach (alle_punkte() as $k => $_) {
        $w = $in['punkte'][$k]['w'] ?? ''; if (!in_array($w, isset($jn[$k]) ? ['', 'J', 'N'] : ['', 'iO', 'S'], true)) nein('Ungültige Angabe.');
        $punkte[$k] = ['w' => $w, 'n' => zeile($in['punkte'][$k]['n'] ?? '', 80)]; $zahl += $w !== '' ? 1 : 0;
    }
    if (!$zahl) nein('Es ist noch kein Prüfpunkt ausgefüllt.');
    $bem = is_string($in['bemerkungen'] ?? null) && mb_check_encoding($in['bemerkungen'], 'UTF-8') ? $in['bemerkungen'] : '';
    $bem = mb_substr(trim((string)preg_replace(['/\r\n?/', '/[^\S\n]+/u', '/[\x00-\x09\x0B-\x1F\x7F]/', '/\n{3,}/'], ["\n", ' ', '', "\n\n"], $bem)), 0, 3000);

    // Unterschrift prüfen und neu zeichnen (nimmt nur echte Bilddaten an)
    if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', is_string($in['unterschrift'] ?? null) ? $in['unterschrift'] : '', $m)) nein('Bitte unterschreiben.');
    $bin = (string)base64_decode($m[1], true); $g = @getimagesizefromstring($bin);
    if (!$g || $g[2] !== IMAGETYPE_PNG || $g[0] < 20 || $g[1] < 10 || $g[0] > 2400 || $g[1] > 1200) nein('Die Unterschrift konnte nicht gelesen werden.');
    $q = @imagecreatefromstring($bin); if (!$q) nein('Die Unterschrift konnte nicht gelesen werden.');
    $bild = imagecreatetruecolor($g[0], $g[1]); imagefill($bild, 0, 0, imagecolorallocate($bild, 255, 255, 255)); imagecopy($bild, $q, 0, 0, 0, 0, $g[0], $g[1]);

    $erg = gesperrt('daten', function () use ($datei, $in, $cfg, $fz, $datum, $name, $punkte, $bem, $bild) {
        if ($alt = json_lesen($datei)) return $alt;                                  // doppelt abgeschickt: nicht noch einmal anlegen
        $iso = $datum->format('Y-m-d');
        $ordner = $datum->format('Y') . '/' . ascii($fz['kennzeichen']); $voll = FP_DATEN . "/archiv/$ordner";
        if (!is_dir($voll) && !mkdir($voll, 0750, true)) throw new RuntimeException('Archivordner nicht beschreibbar.');
        $basis = "{$iso}_" . ascii($fz['kennzeichen']) . '_' . ascii($name); $n = $basis; $i = 2;
        while (file_exists("$voll/$n.pdf")) $n = $basis . '_' . $i++;
        $auftrag = fn(bool $an) => ['stand' => $an ? 'offen' : 'aus', 'versuch' => 0, 'naechster' => 0, 'fehler' => '', 'zeit' => 0];
        $d = ['id' => $in['id'], 'kennzeichen' => $fz['kennzeichen'], 'typ' => $fz['typ'], 'einheit' => $fz['einheit'], 'datum' => $iso, 'name' => $name,
              'punkte' => $punkte, 'bemerkungen' => $bem, 'eingang' => time(), 'pdf' => "$ordner/$n.pdf",
              'versand' => ['mail' => $auftrag($cfg['mail_art'] !== 'aus'), 'nas' => $auftrag((bool)$cfg['smb_an'])]];
        $sig = tempnam(sys_get_temp_dir(), 'fps');
        try {
            imagepng($bild, $sig); pdf_erzeugen($d, $sig, "$voll/$n.pdf.tmp"); clearstatcache();
            if (filesize("$voll/$n.pdf.tmp") < 1000 || !rename("$voll/$n.pdf.tmp", "$voll/$n.pdf")) throw new RuntimeException('PDF nicht gespeichert.');
        } finally { @unlink($sig); @unlink("$voll/$n.pdf.tmp"); }
        try { json_schreiben($datei, $d); } catch (Throwable $x) { @unlink("$voll/$n.pdf"); throw $x; }
        return $d;
    });
    if (!$erg) throw new RuntimeException('Datensatz nicht angelegt.');
    antwort(200, ['datei' => basename($erg['pdf']), 'mail' => $erg['versand']['mail']['stand'] !== 'aus', 'stoerungen' => count(stoerungen($erg))]);
} catch (InvalidArgumentException $x) { nein('Ungültige Anfrage.');
} catch (Throwable $x) { error_log('Monatscheck: ' . $x->getMessage()); antwort(500, ['fehler' => 'Auf dem Server ist ein Fehler aufgetreten. Deine Eingaben bleiben auf diesem Gerät erhalten.']); }
