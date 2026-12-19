<?php
// Erzeugt die PDF im Layout des Papierformulars (Maße in pt, y von oben).
declare(strict_types=1);
require_once __DIR__ . '/fpdf/fpdf.php';

function w1252(string $s): string { return (string)iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s); }

final class PruefPdf extends FPDF {
    const L = 56; const R = 568; const ZEILEN = 20;
    private array $lang = [];
    function __construct(private array $d, private string $signatur) {
        parent::__construct('P', 'pt', 'A4');
        $this->SetAutoPageBreak(false); $this->SetMargins(0, 0); $this->cMargin = 0;
        $this->SetTitle(w1252('Monatliche Überprüfung von Feuerwehrfahrzeugen'));
    }
    function txt(float $x, float $y, string $s, string $stil = '', float $g = 9.5, ?float $max = null): void {
        $s = w1252($s); $this->SetFont('Helvetica', $stil, $g);
        if ($max !== null) while ($g > 4 && $this->GetStringWidth($s) > $max) { $g -= .25; $this->SetFontSize($g); }
        $this->Text($x, $y, $s);
    }
    function mitte(float $a, float $b, float $y, string $s, string $stil, float $g): void {
        $this->SetFont('Helvetica', $stil, $g); $this->txt(($a + $b - $this->GetStringWidth(w1252($s))) / 2, $y, $s, $stil, $g);
    }
    function blau(bool $an = true): void { $an ? $this->SetTextColor(0, 0, 130) : $this->SetTextColor(0); }
    function linie(float $x1, float $y1, float $x2, float $y2, float $w): void { $this->SetLineWidth($w); $this->Line($x1, $y1, $x2, $y2); }

    function kopf(): void {
        $this->AddPage();
        $this->txt(self::L, 50, 'Monatliche Überprüfung von', 'B', 15.5); $this->txt(self::L, 72, 'Feuerwehrfahrzeugen', 'B', 15.5);
        $this->txt(440, 45, 'Freiwillige Feuerwehr', 'B', 10);
        $this->Image(__DIR__ . '/logo.png', 432, 47.1, 135.6, 0, 'PNG');
        $this->linie(self::L, 107, self::R, 107, 1.3);
        foreach ([['Kennzeichen', 56, 220, 'kennzeichen'], ['Fahrzeugtyp', 232, 390, 'typ'], ['Einheit', 402, 568, 'einheit']] as [$n, $a, $b, $k]) {
            $this->mitte($a, $b, 118, $n, 'B', 9.5);
            $this->blau(); $this->txt($a + 2, 101, $this->d[$k], '', 12, $b - $a - 4); $this->blau(false);
        }
    }
    function seite1(): void {
        $p = require __DIR__ . '/punkte.php'; $this->kopf();
        foreach ([[56, 296, $p['links']], [306, 568, $p['rechts'] + $p['jn']]] as [$x0, $xe, $liste]) {
            $this->txt($x0, 138, 'i.O.', 'B', 9); $this->txt($x0 + 27, 138, 'S.', 'B', 9);
            $this->txt($x0 + 50, 138, 'i.O. = in Ordnung / S. Störung', 'BI', 7.5);
            $i = 0;
            foreach ($liste as $k => $name) {
                $y = 145 + $i++ * 26.2; $jn = isset($p['jn'][$k]); $w = $this->d['punkte'][$k]['w'] ?? '';
                foreach ($jn ? ['J', 'N'] : ['iO', 'S'] as $n => $wert) {
                    $x = $x0 + $n * 24; $this->SetLineWidth(.8); $this->SetDrawColor(0); $this->Rect($x, $y, 14, 14);
                    if ($jn) $this->mitte($x, $x + 14, $y + 10.2, $wert, '', 9);
                    if ($w === $wert) {
                        $this->SetDrawColor(0, 0, 153); $this->linie($x + 2.5, $y + 2.5, $x + 11.5, $y + 11.5, 1.6); $this->linie($x + 2.5, $y + 11.5, $x + 11.5, $y + 2.5, 1.6);
                    }
                }
                $this->txt($x0 + 50, $y + 10.2, $name); $xs = $x0 + 50 + $this->GetStringWidth(w1252($name)) + 5;
                $this->SetDrawColor(153); $this->linie($xs, $y + 13, $xe, $y + 13, .3); $this->SetDrawColor(0);
                $this->blau(); $this->notiz($xs + 2, $y, $xe - $xs - 3, $name, $this->d['punkte'][$k]['n'] ?? ''); $this->blau(false);
            }
        }
        $yb = 145 + 23 * 26.2 + 14;
        $this->txt(306, $yb + 12, 'J = weitergemeldet / N = nicht weitergemeldet', 'I', 8);
        $this->mitte(56, 568, $yb + 28, 'Bemerkungen zur Überprüfung auf der Rückseite ausführen!', 'B', 10);
    }
    /** Notiz neben dem Prüfpunkt: eine Zeile, sonst zwei kleinere. Zu lange Notizen kommen auf die Rückseite. */
    function notiz(float $x, float $y, float $b, string $name, string $s): void {
        if ($s === '') return;
        $this->SetFont('Helvetica', '', 7.5);
        if ($this->GetStringWidth(w1252($s)) <= $b) { $this->txt($x, $y + 10.2, $s, '', 9.5, $b); return; }
        $this->SetFont('Helvetica', '', 6.5); $z = $this->umbruch($s, $b);
        if (count($z) === 2) { $this->txt($x, $y + 4, $z[0], '', 6.5); $this->txt($x, $y + 11, $z[1], '', 6.5); return; }
        $this->txt($x, $y + 10.2, 'siehe Rückseite', 'I', 8, $b); $this->lang[] = "$name: $s";
    }
    /** Umbruch auf Breite $b mit der aktuellen Schrift; lange Wörter werden getrennt. */
    function umbruch(string $text, float $b): array {
        $r = [];
        foreach (explode("\n", $text) as $abs) {
            $z = '';
            foreach (explode(' ', $abs) as $wort) {
                $neu = $z === '' ? $wort : "$z $wort";
                if ($this->GetStringWidth(w1252($neu)) <= $b) { $z = $neu; continue; }
                if ($z !== '') $r[] = $z;
                $z = '';
                foreach (mb_str_split($wort) as $c) {
                    if ($z !== '' && $this->GetStringWidth(w1252($z . $c)) > $b) { $r[] = $z; $z = ''; }
                    $z .= $c;
                }
            }
            $r[] = $z;
        }
        return $r;
    }
    function bemerkungen(): void {
        $this->SetFont('Helvetica', '', 11.5);
        $text = trim(implode("\n", $this->lang) . "\n" . $this->d['bemerkungen']);
        $alle = $text === '' ? [] : $this->umbruch($text, self::R - self::L - 6);
        $seiten = array_chunk($alle, self::ZEILEN) ?: [[]];
        foreach ($seiten as $n => $zeilen) {
            $this->kopf(); $this->txt(self::L, 142, 'Bemerkungen zur Überprüfung:' . (count($seiten) > 1 ? ' (' . ($n + 1) . '/' . count($seiten) . ')' : ''), 'B', 13);
            for ($i = 0; $i < self::ZEILEN; $i++) {
                $y = 170 + $i * 28.2; $this->linie(self::L, $y, self::R, $y, .7);
                $this->blau(); $this->txt(self::L + 3, $y - 5, $zeilen[$i] ?? '', '', 11.5); $this->blau(false);
            }
        }
        $y = 743; $this->SetLineWidth(.8); $this->Rect(self::L, $y, 512, 42); $this->linie(135, $y, 135, $y + 42, .4); $this->linie(345, $y, 345, $y + 42, .4);
        $this->txt(59, $y - 4, 'Datum', '', 8.5); $this->txt(138, $y - 4, 'Name, Vorname', '', 8.5); $this->txt(348, $y - 4, 'Unterschrift', '', 8.5);
        $this->blau(); $this->txt(60, $y + 25, datum_de($this->d['datum']), '', 12); $this->txt(140, $y + 25, $this->d['name'], '', 12, 200); $this->blau(false);
        [$w, $h] = getimagesize($this->signatur); $f = min(215 / $w, 38 / $h);
        $this->Image($this->signatur, 349 + (215 - $w * $f) / 2, $y + 2 + (38 - $h * $f) / 2, $w * $f, $h * $f, 'PNG');
    }
}
function pdf_erzeugen(array $d, string $signatur, string $ziel): void {
    $p = new PruefPdf($d, $signatur); $p->seite1(); $p->bemerkungen(); $p->Output('F', $ziel);
}
