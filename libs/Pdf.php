<?php

declare(strict_types=1);

/**
 * Kleiner PDF-Schreiber für alle Berichte: Überschriften, Absätze, Tabellen, Objektbaum, Inhaltsverzeichnis, ein Logo. Reines PHP, keine Bibliothek.
 * Schrift ist Helvetica (in jedem PDF-Betrachter vorhanden, nicht eingebettet) mit dem Zeichenvorrat Windows-1252.
 * Zeichen außerhalb davon werden ersetzt, Emojis entfallen.
 */
class ADOK_Pdf
{
    private const W = 595.28; // A4 in Punkt
    private const H = 841.89;
    private const LEFT = 42.0;
    private const RIGHT = 42.0;
    private const TOP = 46.0;
    private const BOTTOM = 56.0;
    /** Bis zu diesem Anteil der Seite bleibt eine Gruppe zusammen, sonst entstünden große Lücken */
    private const KEEP = 0.4;

    private const INK = '0.11 0.14 0.19';
    private const MUTE = '0.36 0.41 0.46';
    public const ERR = '0.70 0.15 0.12';
    private const ACCENT = '0.04 0.36 0.54';
    private const LINE = '0.84 0.85 0.88';
    private const SOFT = '0.95 0.96 0.97';

    // Zeichenbreiten (1/1000 der Schriftgröße) für die Codes 32 bis 255
    private const REGULAR = '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584 0 556 0 222 556 333 1000 556 556 333 1000 667 333 1000 0 611 0 0 222 222 333 333 350 556 1000 333 1000 500 333 944 0 500 667 278 333 556 556 556 556 260 556 333 737 370 556 584 333 737 552 400 549 333 333 333 576 537 333 333 333 365 556 834 834 834 611 667 667 667 667 667 667 1000 722 667 667 667 667 278 278 278 278 722 722 778 778 778 778 778 584 778 722 722 722 722 667 667 611 556 556 556 556 556 556 889 500 556 556 556 556 278 278 278 278 556 556 556 556 556 556 556 549 611 556 556 556 556 500 556 500';
    private const BOLD = '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 333 333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 611 722 667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 611 611 389 556 333 611 556 778 556 556 500 389 280 389 584 0 556 0 278 556 500 1000 556 556 333 1000 667 333 1000 0 611 0 0 278 278 500 500 350 556 1000 333 1000 556 333 944 0 500 667 278 333 556 556 556 556 280 556 333 737 370 556 584 333 737 552 400 549 333 333 333 576 556 333 333 333 365 556 834 834 834 611 722 722 722 722 722 722 1000 722 667 667 667 667 278 278 278 278 722 722 778 778 778 778 778 584 778 722 722 722 722 667 667 611 556 556 556 556 556 556 889 556 556 556 556 556 278 278 278 278 611 611 611 611 611 611 611 549 611 611 611 611 611 556 611 556';

    private const REPLACE = [
        '→' => '->', '←' => '<-', '⇒' => '=>', '↔' => '<->', '≥' => '>=', '≤' => '<=', '≠' => '!=', '≈' => '~', '−' => '-', '‑' => '-',
        '₂' => '2', '₃' => '3', 'Ω' => 'Ohm', 'Ω' => 'Ohm', 'μ' => 'µ', 'Δ' => 'Delta ', '∆' => 'Delta ', '✓' => 'ja', '✅' => 'ja', '❌' => 'nein',
    ];

    private string $title;
    private string $footer;
    private string $pageLabel;
    private int $created;
    /** @var string[] Inhalt je Seite, alle außer der letzten gepackt (siehe pack()) */
    private array $pages = [];
    private float $y = 0.0;
    /** Schriftgröße in Tabellen und im Objektbaum */
    private float $cell = 9.0;
    private float $pad = 4.0;
    /** @var array{page:int, y:float, heads:string[]}|null */
    private ?array $contents = null;
    /** @var array<int, array{title:string, page:int, y:float}> */
    private array $outline = [];
    /** @var array{w:int, h:int, filter:string, cs:string, data:string}|null */
    private ?array $image = null;
    /** @var array<string, int[]> */
    private array $widths = [];
    /** @var array<string, string> */
    private array $chars = [];

    public function __construct(string $title, string $footer, int $created, string $pageLabel = 'Page')
    {
        $this->title = $title;
        $this->footer = $footer;
        $this->pageLabel = $pageLabel;
        $this->created = $created;
        $this->widths = ['F1' => array_map('intval', explode(' ', self::REGULAR)), 'F2' => array_map('intval', explode(' ', self::BOLD))];
        $this->newPage();
    }

    /**
     * Kopf mit Logo links und Firma rechts.
     *
     * @return bool false, wenn ein Logo da ist, aber nicht übernommen werden konnte
     */
    public function brand(string $logo, string $company, string $lines): bool
    {
        $logoOk = $logo === '' || $this->loadImage($logo);
        $top = $this->y;
        $bottom = $top;
        if ($this->image !== null) {
            $scale = min(180 / $this->image['w'], 58 / $this->image['h']);
            $w = $this->image['w'] * $scale;
            $h = $this->image['h'] * $scale;
            $this->out(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /I1 Do Q', $w, $h, self::LEFT, self::H - $top - $h));
            $bottom = $top + $h;
        }
        $y = $top;
        $max = $this->innerWidth() - 200;
        foreach ([[$company, 'F2', 10.5, self::INK], [$lines, 'F1', 9.5, self::MUTE]] as [$text, $font, $size, $color]) {
            if (trim($text) === '') {
                continue;
            }
            foreach ($this->wrap($text, $font, $size, $max) as $line) {
                $this->text(self::W - self::RIGHT - $this->width($line, $font, $size), $y, $line, $font, $size, $color);
                $y += $size * 1.35;
            }
        }
        $this->y = max($bottom, $y) + 22;
        return $logoOk;
    }

    /** Kleinere Tabellenschrift für umfangreiche Berichte */
    public function compact(): void
    {
        $this->cell = 7.5;
        $this->pad = 2.0;
    }

    /** Inhaltsverzeichnis, die Seitenzahlen kommen beim Ausgeben aus den Überschriften. @param string[] $heads */
    public function contents(string $title, array $heads): void
    {
        $this->paragraph($title, 'F2', 13.5);
        $this->contents = ['page' => count($this->pages) - 1, 'y' => $this->y, 'heads' => array_values($heads)];
        $this->y += count($heads) * 15;
    }

    /** Eine Zeile des Objektbaums, eingerückt nach Tiefe. */
    public function treeLine(int $depth, string $type, string $text): void
    {
        $x = self::LEFT + min($depth, 20) * 10;
        $label = $this->encode($type);
        $indent = $this->width($label, 'F1', $this->cell - 1) + 5;
        foreach ($this->wrap($text, 'F1', $this->cell, self::W - self::RIGHT - $x - $indent) as $n => $line) {
            if ($this->y + $this->cell * 1.3 > $this->limit()) {
                $this->newPage();
            }
            if ($n === 0) {
                $this->text($x, $this->y + 0.9, $label, 'F1', $this->cell - 1, self::MUTE);
            }
            $this->text($x + $indent, $this->y, $line, 'F1', $this->cell, self::INK);
            $this->y += $this->cell * 1.3;
        }
    }

    public function title(string $text): void
    {
        $this->paragraph($text, 'F2', 21, self::INK);
        $this->y += 4;
    }

    public function heading(string $text, int $level = 2): void
    {
        $size = $level === 2 ? 13.5 : 10.5;
        $lines = $this->wrap($text, 'F2', $size, $this->innerWidth());
        $h = count($lines) * $size * 1.3;
        $before = $level === 2 ? 16 : 8;
        // Nicht allein am Seitenende stehen lassen
        if ($this->y + $before + $h + 62 > $this->limit()) {
            $this->newPage();
        } else {
            $this->y += $before;
        }
        if ($level === 2) {
            $this->outline[] = ['title' => $text, 'page' => count($this->pages) - 1, 'y' => self::H - $this->y + 4];
        }
        foreach ($lines as $line) {
            $this->text(self::LEFT, $this->y, $line, 'F2', $size, self::INK);
            $this->y += $size * 1.3;
        }
        if ($level === 2) {
            $this->out(sprintf('%s RG 1.2 w %.2F %.2F m %.2F %.2F l S', self::ACCENT, self::LEFT, self::H - $this->y, self::W - self::RIGHT, self::H - $this->y));
            $this->y += 7;
        } else {
            $this->y += 2;
        }
    }

    public function paragraph(string $text, string $font = 'F1', float $size = 10, string $color = self::INK): void
    {
        foreach ($this->wrap($text, $font, $size, $this->innerWidth()) as $line) {
            if ($this->y + $size * 1.4 > $this->limit()) {
                $this->newPage();
            }
            $this->text(self::LEFT, $this->y, $line, $font, $size, $color);
            $this->y += $size * 1.4;
        }
        $this->y += 4;
    }

    /**
     * Zusammengehöriges (Überschrift, Text, kurze Tabelle) nicht auf zwei Seiten verteilen: Passt es nicht mehr auf die
     * Seite, beginnt es auf der nächsten. Größere Gruppen laufen normal weiter.
     */
    public function keep(callable $draw): void
    {
        $before = [$this->pages, $this->y, $this->outline];
        $draw();
        if (count($this->pages) === count($before[0])) {
            return;
        }
        $flow = [$this->pages, $this->y, $this->outline];
        [$this->pages, $this->y, $this->outline] = $before;
        $this->newPage();
        $page = count($this->pages);
        $draw();
        if (count($this->pages) > $page || $this->y - self::TOP > self::KEEP * ($this->limit() - self::TOP)) {
            [$this->pages, $this->y, $this->outline] = $flow;
        }
    }

    /** Zweispaltige Übersicht. @param array<int, array{0:string, 1:string}> $rows */
    public function keyValues(array $rows): void
    {
        $this->grid([], $rows, [0.32, 0.68], [0]);
    }

    /** Übersicht mit drei Paaren nebeneinander, für viele kurze Werte. */
    public function pairs(array $rows): void
    {
        $lines = array_map(fn ($three) => array_pad(array_merge(...$three), 6, ''), array_chunk($rows, 3));
        $this->grid([], $lines, [20, 13, 20, 13, 20, 13], [0, 2, 4]);
        $this->y -= 8; // die langen Werte schließen direkt an
    }

    /**
     * Tabelle, deren Kopf sich auf jeder Seite wiederholt.
     *
     * @param string[] $head
     * @param array    $rows    Zellen als Text oder ['text' => ..., 'err' => true, 'sub' => graue Zusatzzeile], ['group' => ...] ist eine Zwischenzeile über alle Spalten
     * @param float[]  $weights Spaltenanteile
     */
    public function table(array $head, array $rows, array $weights, bool $small = false): void
    {
        $normal = [$this->cell, $this->pad];
        if ($small) {
            $this->compact();
        }
        $this->grid($head, $rows, $weights, []);
        [$this->cell, $this->pad] = $normal;
    }

    private function grid(array $head, array $rows, array $weights, array $heads): void
    {
        $size = $this->cell;
        $pad = $this->pad;
        $lh = $size * 1.3;
        $sum = array_sum($weights);
        $cols = array_map(fn ($w) => $w / $sum * $this->innerWidth(), array_values($weights));
        if ($head) {
            $cols = $this->fitWords($cols, $head, $rows);
        }
        $prepare = function (array $cells, bool $isHead) use ($cols, $size, $pad, $heads): array {
            $out = [];
            if (isset($cells['group'])) {
                return [['lines' => $this->wrap($cells['group'], 'F1', $size, $this->innerWidth() - 2 * $pad), 'font' => 'F1', 'color' => self::MUTE, 'fill' => true]];
            }
            foreach (array_values($cells) as $c => $cell) {
                $err = is_array($cell) && !empty($cell['err']);
                $bold = $isHead || $err || in_array($c, $heads, true);
                $lines = $this->wrap(is_array($cell) ? (string) $cell['text'] : (string) $cell, $bold ? 'F2' : 'F1', $size, $cols[$c] - 2 * $pad);
                foreach (is_array($cell) && ($cell['sub'] ?? '') !== '' ? $this->wrap($cell['sub'], 'F1', $size, $cols[$c] - 2 * $pad) : [] as $line) {
                    $lines[] = [$line];
                }
                $out[] = [
                    'lines' => $lines,
                    'font'  => $bold ? 'F2' : 'F1',
                    'color' => $err ? self::ERR : self::INK,
                    'fill'  => $isHead || in_array($c, $heads, true),
                ];
            }
            return $out;
        };
        $height = fn (array $cells) => max(array_map(fn ($c) => count($c['lines']), $cells)) * $lh + 2 * $pad;
        $draw = function (array $cells) use ($cols, $size, $lh, $pad, $height): void {
            $h = $height($cells);
            $x = self::LEFT;
            $w = count($cells) === 1 ? [$this->innerWidth()] : $cols;
            foreach ($cells as $c => $cell) {
                $this->out(sprintf('%s rg %s RG 0.6 w %.2F %.2F %.2F %.2F re %s', $cell['fill'] ? self::SOFT : '1 1 1', self::LINE, $x, self::H - $this->y - $h, $w[$c], $h, 'B'));
                foreach ($cell['lines'] as $n => $line) {
                    $this->text($x + $pad, $this->y + $pad + $n * $lh, is_array($line) ? $line[0] : $line, is_array($line) ? 'F1' : $cell['font'], $size, is_array($line) ? self::MUTE : $cell['color']);
                }
                $x += $w[$c];
            }
            $this->y += $h;
        };

        $headCells = $head ? $prepare($head, true) : null;
        $headH = $headCells ? $height($headCells) : 0.0;
        $maxLines = max(1, (int) floor((self::H - self::TOP - self::BOTTOM - $headH - 2 * $pad) / $lh));
        $first = true;
        $rows = array_values($rows);
        foreach ($rows as $n => $row) {
            $rest = $prepare($row, false);
            // Die letzte Zeile nicht allein auf eine neue Seite setzen
            if ($n > 0 && $n === count($rows) - 2) {
                $h = $height($rest);
                $both = $h + $height($prepare($rows[$n + 1], false));
                if ($this->y + $h <= $this->limit() && $this->y + $both > $this->limit() && $both + $headH <= $this->limit() - self::TOP) {
                    $this->newPage();
                    $first = true;
                }
            }
            do {
                // Zeilen, die höher als eine Seite sind, auf mehrere Seiten verteilen
                $part = $rest;
                $more = false;
                foreach ($rest as $c => $cell) {
                    $part[$c]['lines'] = array_slice($cell['lines'], 0, $maxLines);
                    $rest[$c]['lines'] = array_slice($cell['lines'], $maxLines);
                    $more = $more || $rest[$c]['lines'];
                }
                $break = $this->y + ($first ? $headH : 0) + $height($part) + (isset($row['group']) ? 2 * $lh : 0) > $this->limit();
                if ($break) {
                    $this->newPage();
                }
                if ($headCells && ($first || $break)) {
                    $draw($headCells);
                }
                $first = false;
                $draw($part);
            } while ($more);
        }
        $this->y += 8;
    }

    /**
     * Kurze Wörter wie ein Datum nicht trennen: Zu schmale Spalten bekommen Platz von denen, die mehr haben als nötig.
     *
     * @param float[] $cols
     * @return float[]
     */
    private function fitWords(array $cols, array $head, array $rows): array
    {
        $words = array_fill(0, count($cols), []);
        foreach ($rows as $row) {
            foreach (isset($row['group']) ? [] : array_values($row) as $c => $cell) {
                $text = is_array($cell) ? $cell['text'] . ' ' . ($cell['sub'] ?? '') : (string) $cell;
                foreach (preg_split('/\s+/', $text) ?: [] as $word) {
                    if (strlen($word) <= 12) {
                        $words[$c][$word] = true;
                    }
                }
            }
        }
        $spare = [];
        $need = 0.0;
        foreach ($cols as $c => $w) {
            $min = 0.0;
            foreach (array_keys($words[$c]) as $word) {
                $min = max($min, $this->width($this->encode((string) $word), 'F1', $this->cell));
            }
            foreach (explode(' ', (string) $head[$c]) as $word) {
                $min = max($min, $this->width($this->encode($word), 'F2', $this->cell));
            }
            $spare[$c] = $w - $min - 2 * $this->pad - 0.1;
            $need -= min(0, $spare[$c]);
        }
        $free = array_sum(array_filter($spare, fn ($s) => $s > 0));
        if ($need <= 0 || $need > $free) {
            return $cols;
        }
        return array_map(fn ($w, $s) => $s < 0 ? $w - $s : $w - $s * $need / $free, $cols, $spare);
    }

    /** Neue Seite, damit ein Abschnitt für sich steht. */
    public function pageBreak(): void
    {
        $this->newPage();
    }

    /** Fertiges PDF als Zeichenkette. */
    public function output(): string
    {
        $count = count($this->pages);
        $contents = '';
        foreach ($this->contents['heads'] ?? [] as $n => $head) {
            $y = $this->contents['y'] + $n * 15;
            $no = (string) (($this->outline[$n]['page'] ?? 0) + 1);
            $contents .= $this->textOp(self::LEFT, $y, $this->fit($this->encode($head), 'F1', 10, 400), 'F1', 10, self::INK)
                . $this->textOp(self::W - self::RIGHT - $this->width($no, 'F1', 10), $y, $no, 'F1', 10, self::INK);
        }
        $obj = [];
        $kids = [];
        $page = fn (int $p) => 10 + 2 * $p;
        $outlineBase = 10 + 2 * $count;
        foreach ($this->pages as $p => $content) {
            $content = $p < $count - 1 ? $this->pack($content, true) : $content;
            $content .= $p === ($this->contents['page'] ?? -1) ? $contents : '';
            $foot = $this->fit($this->encode($this->footer), 'F1', 8, $this->innerWidth() - 90);
            $no = $this->encode($this->pageLabel . ' ' . ($p + 1) . ' / ' . $count);
            $content .= $this->textOp(self::LEFT, self::H - 30, $foot, 'F1', 8, self::MUTE)
                . $this->textOp(self::W - self::RIGHT - $this->width($no, 'F1', 8), self::H - 30, $no, 'F1', 8, self::MUTE);
            $kids[] = $page($p) . ' 0 R';
            $obj[$page($p)] = sprintf('<</Type/Page/Parent 2 0 R/MediaBox[0 0 %.2F %.2F]/Resources<</Font<</F1 3 0 R/F2 4 0 R>>%s>>/Contents %d 0 R>>', self::W, self::H, $this->image ? '/XObject<</I1 5 0 R>>' : '', $page($p) + 1);
            $obj[$page($p) + 1] = $this->stream($content);
        }
        $n = count($this->outline);
        $obj[1] = '<</Type/Catalog/Pages 2 0 R/Lang(' . ADOK_Text::t('en') . ')' . ($n ? '/Outlines 7 0 R' : '') . '>>';
        $obj[2] = '<</Type/Pages/Count ' . $count . '/Kids[' . implode(' ', $kids) . ']>>';
        $obj[3] = '<</Type/Font/Subtype/Type1/BaseFont/Helvetica/Encoding/WinAnsiEncoding>>';
        $obj[4] = '<</Type/Font/Subtype/Type1/BaseFont/Helvetica-Bold/Encoding/WinAnsiEncoding>>';
        if ($this->image) {
            $i = $this->image;
            $obj[5] = '<</Type/XObject/Subtype/Image/Width ' . $i['w'] . '/Height ' . $i['h'] . '/ColorSpace/' . $i['cs'] . '/BitsPerComponent 8/Filter/' . $i['filter']
                . '/Length ' . strlen($i['data']) . ">>\nstream\n" . $i['data'] . "\nendstream";
        }
        $obj[6] = '<</Title ' . $this->unicode($this->title) . '/Producer(AnlagenDoku)/CreationDate(D:' . date('YmdHis', $this->created) . ')>>';
        if ($n) {
            $obj[7] = '<</Type/Outlines/First ' . $outlineBase . ' 0 R/Last ' . ($outlineBase + $n - 1) . ' 0 R/Count ' . $n . '>>';
            foreach ($this->outline as $k => $o) {
                $id = $outlineBase + $k;
                $obj[$id] = '<</Title ' . $this->unicode($o['title']) . '/Parent 7 0 R'
                    . ($k > 0 ? '/Prev ' . ($id - 1) . ' 0 R' : '') . ($k < $n - 1 ? '/Next ' . ($id + 1) . ' 0 R' : '')
                    . sprintf('/Dest[%d 0 R/XYZ 0 %.2F null]>>', $page($o['page']), $o['y']);
            }
        }
        ksort($obj);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $size = max(array_keys($obj)) + 1;
        $xref = array_fill(0, $size, "0000000000 65535 f \n");
        foreach ($obj as $id => $body) {
            $xref[$id] = sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $start = strlen($pdf);
        return $pdf . "xref\n0 " . $size . "\n" . implode('', $xref) . 'trailer<</Size ' . $size . '/Root 1 0 R/Info 6 0 R>>' . "\nstartxref\n" . $start . "\n%%EOF\n";
    }

    // ---------------------------------------------------------------- intern

    private function innerWidth(): float
    {
        return self::W - self::LEFT - self::RIGHT;
    }

    private function limit(): float
    {
        return self::H - self::BOTTOM;
    }

    /** Hunderte Seiten Klartext würden das Speicherlimit von Symcon belasten. */
    private function pack(string $content, bool $undo = false): string
    {
        return function_exists('gzcompress') ? (string) ($undo ? gzuncompress($content) : gzcompress($content, 1)) : $content;
    }

    private function newPage(): void
    {
        if ($this->pages) {
            $last = count($this->pages) - 1;
            $this->pages[$last] = $this->pack($this->pages[$last]);
        }
        $this->pages[] = '';
        $this->y = self::TOP;
    }

    private function out(string $op): void
    {
        $this->pages[count($this->pages) - 1] .= $op . "\n";
    }

    /** Bereits kodierte Zeile, $y ist die Oberkante. */
    private function text(float $x, float $y, string $line, string $font, float $size, string $color): void
    {
        if ($line !== '') {
            $this->out($this->textOp($x, $y, $line, $font, $size, $color));
        }
    }

    private function textOp(float $x, float $y, string $line, string $font, float $size, string $color): string
    {
        return sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $color, $font, $size, $x, self::H - $y - $size * 0.95, strtr($line, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']));
    }

    private function width(string $line, string $font, float $size): float
    {
        $sum = 0;
        foreach (count_chars($line, 1) as $code => $n) {
            $sum += ($code >= 32 ? $this->widths[$font][$code - 32] : 0) * $n;
        }
        return $sum * $size / 1000;
    }

    /** Text in kodierte Zeilen umbrechen, überlange Wörter werden getrennt. @return string[] */
    private function wrap(string $text, string $font, float $size, float $max): array
    {
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [''] as $para) {
            $line = '';
            // Einheit bleibt bei der Zahl: €, %, °C
            foreach (preg_split('/ (?![\x80%\xB0])/', $this->encode($para)) ?: [] as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($this->width($try, $font, $size) <= $max) {
                    $line = $try;
                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                }
                while (strlen($word) > 1 && $this->width($word, $font, $size) > $max) {
                    $cut = 0;
                    $sum = 0;
                    $room = $max * 1000 / $size;
                    while ($cut < strlen($word) - 1 && ($sum += $this->widths[$font][ord($word[$cut]) - 32]) <= $room) {
                        $cut++;
                    }
                    $cut = max(1, $cut);
                    $lines[] = substr($word, 0, $cut);
                    $word = substr($word, $cut);
                }
                $line = $word;
            }
            $lines[] = $line;
        }
        return $lines;
    }

    private function fit(string $line, string $font, float $size, float $max): string
    {
        if ($this->width($line, $font, $size) <= $max) {
            return $line;
        }
        while ($line !== '' && $this->width($line . "\x85", $font, $size) > $max) {
            $line = substr($line, 0, -1);
        }
        return rtrim($line) . "\x85"; // Auslassungspunkte
    }

    /** UTF-8 nach Windows-1252. */
    private function encode(string $s): string
    {
        $s = mb_scrub($s, 'UTF-8');
        // Zerlegte Umlaute zusammensetzen (die Erweiterung intl fehlt in Symcon oft)
        $s = strtr($s, ["a\u{0308}" => 'ä', "o\u{0308}" => 'ö', "u\u{0308}" => 'ü', "A\u{0308}" => 'Ä', "O\u{0308}" => 'Ö', "U\u{0308}" => 'Ü', "e\u{0301}" => 'é', "e\u{0300}" => 'è']);
        $out = '';
        foreach (mb_str_split($s, 1, 'UTF-8') as $c) {
            $out .= strlen($c) === 1 ? $c : ($this->chars[$c] ??= $this->encodeChar($c));
        }
        return trim((string) preg_replace('/[\x00-\x20\x7F]+/', ' ', $out));
    }

    private function encodeChar(string $c): string
    {
        if (isset(self::REPLACE[$c])) {
            return (string) mb_convert_encoding(self::REPLACE[$c], 'Windows-1252', 'UTF-8');
        }
        if (preg_match('/^\p{Zs}$/u', $c)) {
            return ' ';
        }
        $b = mb_convert_encoding($c, 'Windows-1252', 'UTF-8');
        if (strlen($b) === 1 && mb_convert_encoding($b, 'UTF-8', 'Windows-1252') === $c) {
            return $b;
        }
        // Symbole, Emojis und unsichtbare Steuerzeichen weglassen, Buchstaben kenntlich machen
        return preg_match('/^[\p{S}\p{M}\p{C}]$/u', $c) ? '' : '?';
    }

    private function unicode(string $s): string
    {
        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding(mb_scrub($s, 'UTF-8'), 'UTF-16BE', 'UTF-8'))) . '>';
    }

    private function stream(string $data): string
    {
        $filter = '';
        if (function_exists('gzcompress')) {
            $data = (string) gzcompress($data);
            $filter = '/Filter/FlateDecode';
        }
        return '<<' . $filter . '/Length ' . strlen($data) . ">>\nstream\n" . $data . "\nendstream";
    }

    /** JPEG unverändert übernehmen, PNG und GIF über GD auf weißem Grund wandeln. */
    private function loadImage(string $bin): bool
    {
        $info = function_exists('getimagesizefromstring') ? @getimagesizefromstring($bin) : false;
        if (!$info || $info[0] < 1 || $info[1] < 1) {
            return false;
        }
        [$w, $h] = $info;
        if ($info[2] === IMAGETYPE_JPEG && in_array($info['channels'] ?? 0, [1, 3], true)) {
            $this->image = ['w' => $w, 'h' => $h, 'filter' => 'DCTDecode', 'cs' => $info['channels'] === 1 ? 'DeviceGray' : 'DeviceRGB', 'data' => $bin];
            return true;
        }
        // Obergrenze wegen des Speicherlimits: GD braucht rund 4 Byte je Bildpunkt
        if (!function_exists('imagecreatefromstring') || !function_exists('gzcompress') || $w * $h > 6000000) {
            return false;
        }
        $src = @imagecreatefromstring($bin);
        if (!$src) {
            return false;
        }
        $scale = min(1, 800 / $w, 400 / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $rgb = '';
        for ($y = 0; $y < $nh; $y++) {
            for ($x = 0; $x < $nw; $x++) {
                $rgb .= substr(pack('N', imagecolorat($dst, $x, $y) & 0xFFFFFF), 1);
            }
        }
        $this->image = ['w' => $nw, 'h' => $nh, 'filter' => 'FlateDecode', 'cs' => 'DeviceRGB', 'data' => (string) gzcompress($rgb)];
        return true;
    }
}
