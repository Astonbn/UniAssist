<?php
namespace UniAssist\Modules;

/**
 * Exporters for report results: CSV (UTF-8 with BOM, formula-injection safe), XLSX (ZipArchive, inline strings so nothing is evaluated)
 * and PDF (small built-in writer, A4 landscape, Helvetica). No external libraries or network access.
 */
class Export
{
    /** Display text for a cell. */
    public static function text($v, $type)
    {
        if ($v === null || $v === '') {
            return '';
        }
        if ($type === 'money') {
            return number_format((float) $v, 2);
        }
        if ($type === 'percent') {
            return rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%';
        }
        if ($type === 'int') {
            return (string) (int) $v;
        }
        return (string) $v;
    }

    /** Neutralise spreadsheet formulas in text that starts with = + - @ tab or CR. */
    public static function safeText($s)
    {
        $s = (string) $s;
        if ($s !== '' && strpos("=+-@\t\r", $s[0]) !== false) {
            return "'" . $s;
        }
        return $s;
    }

    public static function filename($key, $ext)
    {
        return 'uniassist_' . preg_replace('/[^a-z0-9_]/', '', $key) . '_' . date('Ymd_His') . '.' . $ext;
    }

    private static function headerLines($title, array $filters)
    {
        $lines = array();
        foreach ($filters as $k => $v) {
            $lines[] = $k . ': ' . $v;
        }
        return $lines;
    }

    /* ---------------------------------------------------------------- CSV */

    public static function csv($title, array $res, array $filters)
    {
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array(self::safeText(setting('institution_name', 'Mukuni University') . ' - ' . $title)));
        fputcsv($fh, array('Generated: ' . date('Y-m-d H:i')));
        foreach (self::headerLines($title, $filters) as $l) {
            fputcsv($fh, array($l));
        }
        fputcsv($fh, array());
        $head = array();
        foreach ($res['columns'] as $c) {
            $head[] = self::safeText($c[1]);
        }
        fputcsv($fh, $head);
        foreach ($res['rows'] as $r) {
            $line = array();
            foreach ($res['columns'] as $i => $c) {
                $v = $r[$i];
                if ($c[2] === 'money' && $v !== null) {
                    $line[] = number_format((float) $v, 2, '.', '');
                } elseif (($c[2] === 'int' || $c[2] === 'percent') && $v !== null) {
                    $line[] = (string) $v;
                } else {
                    $line[] = self::safeText($v === null ? '' : $v);
                }
            }
            fputcsv($fh, $line);
        }
        rewind($fh);
        $out = stream_get_contents($fh);
        fclose($fh);
        return $out;
    }

    /* --------------------------------------------------------------- XLSX */

    private static function colName($i)
    {
        $s = '';
        $i++;
        while ($i > 0) {
            $m = ($i - 1) % 26;
            $s = chr(65 + $m) . $s;
            $i = intdiv($i - 1, 26);
        }
        return $s;
    }

    private static function x($s)
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $s);
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function sCell($ref, $text, $style = 0)
    {
        return '<c r="' . $ref . '" t="inlineStr"' . ($style ? ' s="' . $style . '"' : '') . '><is><t xml:space="preserve">' . self::x($text) . '</t></is></c>';
    }

    /** Returns the .xlsx bytes, or null when ZipArchive is missing. */
    public static function xlsx($title, array $res, array $filters)
    {
        if (!class_exists('ZipArchive')) {
            return null;
        }
        $rowsXml = '';
        $n = 1;
        $rowsXml .= '<row r="' . $n . '">' . self::sCell('A' . $n, setting('institution_name', 'Mukuni University') . ' - ' . $title, 1) . '</row>';
        $n++;
        $rowsXml .= '<row r="' . $n . '">' . self::sCell('A' . $n, 'Generated: ' . date('Y-m-d H:i')) . '</row>';
        foreach (self::headerLines($title, $filters) as $l) {
            $n++;
            $rowsXml .= '<row r="' . $n . '">' . self::sCell('A' . $n, $l) . '</row>';
        }
        $n += 2;
        $cells = '';
        foreach ($res['columns'] as $i => $c) {
            $cells .= self::sCell(self::colName($i) . $n, $c[1], 2);
        }
        $rowsXml .= '<row r="' . $n . '">' . $cells . '</row>';
        foreach ($res['rows'] as $r) {
            $n++;
            $cells = '';
            foreach ($res['columns'] as $i => $c) {
                $ref = self::colName($i) . $n;
                $v = $r[$i];
                if ($v === null || $v === '') {
                    continue;
                }
                if ($c[2] === 'money') {
                    $cells .= '<c r="' . $ref . '" s="3"><v>' . (float) $v . '</v></c>';
                } elseif ($c[2] === 'int' || $c[2] === 'percent') {
                    $cells .= '<c r="' . $ref . '"><v>' . (float) $v . '</v></c>';
                } else {
                    $cells .= self::sCell($ref, self::safeText($v));
                }
            }
            $rowsXml .= '<row r="' . $n . '">' . $cells . '</row>';
        }
        $cols = '<cols>';
        foreach ($res['columns'] as $i => $c) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . ($c[2] === 'text' ? 28 : 16) . '" customWidth="1"/>';
        }
        $cols .= '</cols>';
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $cols . '<sheetData>' . $rowsXml . '</sheetData></worksheet>';
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="0"/><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        $tmp = tempnam(sys_get_temp_dir(), 'uax');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            return null;
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
        $bytes = file_get_contents($tmp);
        @unlink($tmp);
        return $bytes;
    }

    /* ---------------------------------------------------------------- PDF */

    private static function pdfStr($s)
    {
        $s = (string) $s;
        $c = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $s);
        if ($c === false) {
            $c = preg_replace('/[^\x20-\x7E]/', '?', $s);
        }
        $c = preg_replace('/[\x00-\x1F]/', ' ', $c);
        return str_replace(array('\\', '(', ')'), array('\\\\', '\\(', '\\)'), $c);
    }

    /** Approximate Helvetica width at 1pt (average 0.5em, digits 0.556). Good enough for fitting columns. */
    private static function fit($s, $maxPt, $size)
    {
        $s = (string) $s;
        $maxChars = max(1, (int) floor($maxPt / ($size * 0.52)));
        if (function_exists('mb_strlen') && mb_strlen($s, 'UTF-8') > $maxChars) {
            return mb_substr($s, 0, max(1, $maxChars - 1), 'UTF-8') . '...';
        }
        return $s;
    }

    public static function pdf($title, array $res, array $filters)
    {
        $W = 842.0;
        $H = 595.0;
        $mx = 36.0;
        $top = 40.0;
        $bottom = 40.0;
        $size = 8.5;
        $lh = 13.0;
        $cols = $res['columns'];
        $usable = $W - 2 * $mx;
        // column widths: text columns get 2 shares, others 1
        $shares = 0;
        foreach ($cols as $c) {
            $shares += $c[2] === 'text' ? 2 : 1;
        }
        $widths = array();
        foreach ($cols as $c) {
            $widths[] = $usable * ($c[2] === 'text' ? 2 : 1) / $shares;
        }
        $pages = array();
        $cur = '';
        $y = 0.0;
        $pageNo = 0;
        $generated = date('Y-m-d H:i');
        $newPage = function () use (&$cur, &$y, &$pages, &$pageNo, $H, $top) {
            if ($cur !== '') {
                $pages[] = $cur;
            }
            $cur = '';
            $y = $H - $top;
            $pageNo++;
        };
        $text = function ($x, $yy, $s, $sz, $bold = false) {
            return 'BT /' . ($bold ? 'F2' : 'F1') . ' ' . $sz . ' Tf ' . round($x, 2) . ' ' . round($yy, 2) . ' Td (' . self::pdfStr($s) . ') Tj ET' . "\n";
        };
        $newPage();
        $cur .= '0.078 0.169 0.29 rg 0 ' . ($H - 30) . ' ' . $W . " 30 re f\n1 1 1 rg\n";
        $cur .= $text($mx, $H - 20, mb_strtoupper(setting('institution_name', 'Mukuni University')), 11, true);
        $cur .= '0 0 0 rg' . "\n";
        $y = $H - 56;
        $cur .= $text($mx, $y, $title, 14, true);
        $y -= 16;
        $cur .= $text($mx, $y, 'Generated: ' . $generated, 8.5);
        $y -= 11;
        foreach (self::headerLines($title, $filters) as $l) {
            $cur .= $text($mx, $y, $l, 8.5);
            $y -= 11;
        }
        foreach ($res['summary'] as $k => $v) {
            $cur .= $text($mx, $y, $k . ': ' . $v, 9, true);
            $y -= 12;
        }
        $y -= 6;
        $drawHead = function () use (&$cur, &$y, $cols, $widths, $mx, $size, $lh, $W, $text) {
            $cur .= '0.878 0.918 0.969 rg ' . $mx . ' ' . round($y - 4, 2) . ' ' . ($W - 2 * $mx) . ' ' . $lh . " re f\n0 0 0 rg\n";
            $x = $mx;
            foreach ($cols as $i => $c) {
                $cur .= $text($x + 2, $y, Export::fitPublic($c[1], $widths[$i] - 4, $size), $size, true);
                $x += $widths[$i];
            }
            $y -= $lh;
        };
        $drawHead();
        $zebra = false;
        foreach ($res['rows'] as $r) {
            if ($y < $bottom) {
                $newPage();
                $y = $H - $top;
                $drawHead();
                $zebra = false;
            }
            if ($zebra) {
                $cur .= '0.965 0.973 0.988 rg ' . $mx . ' ' . round($y - 4, 2) . ' ' . ($W - 2 * $mx) . ' ' . $lh . " re f\n0 0 0 rg\n";
            }
            $zebra = !$zebra;
            $x = $mx;
            foreach ($cols as $i => $c) {
                $s = self::text($r[$i], $c[2]);
                $s = self::fit($s, $widths[$i] - 4, $size);
                if ($c[2] === 'text' || $c[2] === 'date') {
                    $cur .= $text($x + 2, $y, $s, $size);
                } else {
                    $cur .= $text($x + $widths[$i] - 2 - strlen($s) * $size * 0.52, $y, $s, $size);
                }
                $x += $widths[$i];
            }
            $y -= $lh;
        }
        if (!$res['rows']) {
            $cur .= $text($mx, $y, 'No data for the selected filters.', 9);
            $y -= $lh;
        }
        if (!empty($res['notes'])) {
            if ($y < $bottom + 14) {
                $newPage();
            }
            $y -= 8;
            $cur .= $text($mx, $y, self::fit($res['notes'], $usable, 8), 8);
        }
        $pages[] = $cur;
        $total = count($pages);
        // build objects
        $objs = array();
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = array();
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $next = 5;
        foreach ($pages as $i => $content) {
            $content .= 'BT /F1 8 Tf ' . ($W - $mx - 60) . ' 20 Td (Page ' . ($i + 1) . ' of ' . $total . ') Tj ET' . "\n";
            $content .= 'BT /F1 8 Tf ' . $mx . ' 20 Td (' . self::pdfStr(setting('institution_name', 'Mukuni University')) . ' - confidential, for authorised use only) Tj ET' . "\n";
            $cid = $next++;
            $pid = $next++;
            $objs[$cid] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . 'endstream';
            $objs[$pid] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $W . ' ' . $H . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $cid . ' 0 R >>';
            $kids[] = $pid . ' 0 R';
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objs);
        $out = "%PDF-1.4\n";
        $offsets = array();
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $max = max(array_keys($objs));
        $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $out .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $out;
    }

    public static function fitPublic($s, $maxPt, $size)
    {
        return self::fit($s, $maxPt, $size);
    }
}
