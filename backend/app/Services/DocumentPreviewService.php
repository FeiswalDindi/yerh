<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

final class DocumentPreviewService
{
    private const MAX_BLOCKS = 250;

    private const MAX_SLIDES = 40;

    private const MAX_SHEETS = 3;

    private const MAX_SHEET_ROWS = 120;

    private const MAX_SHEET_COLS = 20;

    private const MAX_TEXT_BYTES = 120_000;

    /**
     * Build a structured, XSS-safe preview payload for a stored CMS media file.
     *
     * @return array<string, mixed>
     */
    public function extract(
        string $absolutePath,
        string $uuid,
        string $originalName,
        string $mimeType,
        int $sizeBytes,
    ): array {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $embedUrl = '/api/v1/cms/media/'.$uuid;
        $downloadUrl = $embedUrl.'?download=1';

        $base = [
            'uuid' => $uuid,
            'filename' => $originalName,
            'extension' => $ext,
            'mimeType' => $mimeType,
            'sizeBytes' => $sizeBytes,
            'embedUrl' => $embedUrl,
            'downloadUrl' => $downloadUrl,
        ];

        if ($ext === 'pdf' || $mimeType === 'application/pdf') {
            return $base + ['kind' => 'pdf'];
        }

        if (str_starts_with($mimeType, 'image/') && $mimeType !== 'image/svg+xml') {
            return $base + ['kind' => 'image'];
        }

        if ($ext === 'docx') {
            return $base + $this->extractDocx($absolutePath);
        }

        if ($ext === 'pptx') {
            return $base + $this->extractPptx($absolutePath);
        }

        if ($ext === 'xlsx') {
            return $base + $this->extractXlsx($absolutePath);
        }

        if ($ext === 'odt') {
            return $base + $this->extractOdt($absolutePath);
        }

        if ($ext === 'csv' || $mimeType === 'text/csv') {
            return $base + $this->extractCsv($absolutePath, $originalName);
        }

        if (in_array($ext, ['txt', 'md', 'markdown'], true) || str_starts_with($mimeType, 'text/plain')) {
            return $base + $this->extractText($absolutePath, $ext === 'md' || $ext === 'markdown');
        }

        return $base + [
            'kind' => 'download',
            'message' => 'Inline preview is available for PDF, DOCX, PPTX, XLSX, ODT, CSV, TXT, and image files. Download this file to open it in its native application.',
        ];
    }

    /** @return array<string, mixed> */
    private function extractDocx(string $absolutePath): array
    {
        $xml = $this->readZipEntry($absolutePath, 'word/document.xml');
        if ($xml === null) {
            return $this->fallbackDownload('Could not read the Word document preview. Use Download to open the original file.');
        }

        $dom = $this->loadXmlSafely($xml);
        if (! $dom) {
            return $this->fallbackDownload('Could not parse the Word document preview. Use Download to open the original file.');
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $body = $xpath->query('//w:body')->item(0);
        if (! $body instanceof DOMElement) {
            return $this->fallbackDownload('This Word document appears to be empty.');
        }

        $blocks = [];
        $truncated = false;

        foreach ($body->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            if (count($blocks) >= self::MAX_BLOCKS) {
                $truncated = true;
                break;
            }

            if ($node->localName === 'p') {
                $text = $this->normalizeInlineText($this->collectWordParagraphText($xpath, $node));
                if ($text === '') {
                    continue;
                }
                $styleNode = $xpath->query('./w:pPr/w:pStyle/@w:val', $node)->item(0);
                $styleVal = strtolower((string) ($styleNode?->nodeValue ?? ''));
                $hasNumPr = $xpath->query('./w:pPr/w:numPr', $node)->length > 0;

                if (str_contains($styleVal, 'heading') || $styleVal === 'title' || $styleVal === 'subtitle') {
                    $blocks[] = ['type' => 'heading', 'text' => $text];
                } elseif ($hasNumPr || str_contains($styleVal, 'list')) {
                    $blocks[] = ['type' => 'list-item', 'text' => $text];
                } else {
                    $blocks[] = ['type' => 'paragraph', 'text' => $text];
                }
            } elseif ($node->localName === 'tbl') {
                $rows = [];
                foreach ($xpath->query('./w:tr', $node) as $tr) {
                    if (count($rows) >= 50) {
                        $truncated = true;
                        break;
                    }
                    $cells = [];
                    foreach ($xpath->query('./w:tc', $tr) as $tc) {
                        $cellParts = [];
                        foreach ($xpath->query('.//w:p', $tc) as $p) {
                            $t = $this->normalizeInlineText($this->collectWordParagraphText($xpath, $p));
                            if ($t !== '') {
                                $cellParts[] = $t;
                            }
                        }
                        $cells[] = implode(' ', $cellParts);
                    }
                    if ($cells !== []) {
                        $rows[] = $cells;
                    }
                }
                if ($rows !== []) {
                    $blocks[] = ['type' => 'table', 'rows' => $rows];
                }
            }
        }

        if ($blocks === []) {
            return $this->fallbackDownload('This Word document contains no extractable text preview. Download the file to view it.');
        }

        return [
            'kind' => 'document',
            'blocks' => $blocks,
            'truncated' => $truncated,
        ];
    }

    private function collectWordParagraphText(DOMXPath $xpath, DOMElement $paragraph): string
    {
        $parts = [];
        foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $paragraph) as $el) {
            if (! $el instanceof DOMElement) {
                continue;
            }
            if ($el->localName === 'tab') {
                $parts[] = ' ';
            } elseif ($el->localName === 'br') {
                $parts[] = "\n";
            } else {
                $parts[] = $el->textContent;
            }
        }

        return implode('', $parts);
    }

    /** @return array<string, mixed> */
    private function extractOdt(string $absolutePath): array
    {
        $xml = $this->readZipEntry($absolutePath, 'content.xml');
        if ($xml === null) {
            return $this->fallbackDownload('Could not read the OpenDocument preview. Use Download to open the original file.');
        }

        $dom = $this->loadXmlSafely($xml);
        if (! $dom) {
            return $this->fallbackDownload('Could not parse the OpenDocument preview.');
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0');

        $blocks = [];
        $truncated = false;

        foreach ($xpath->query('//text:h | //text:p') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            if (count($blocks) >= self::MAX_BLOCKS) {
                $truncated = true;
                break;
            }
            $text = $this->normalizeInlineText($node->textContent);
            if ($text === '') {
                continue;
            }
            $blocks[] = [
                'type' => $node->localName === 'h' ? 'heading' : 'paragraph',
                'text' => $text,
            ];
        }

        if ($blocks === []) {
            return $this->fallbackDownload('No extractable text preview found. Download the file to view it.');
        }

        return [
            'kind' => 'document',
            'blocks' => $blocks,
            'truncated' => $truncated,
        ];
    }

    /** @return array<string, mixed> */
    private function extractPptx(string $absolutePath): array
    {
        if (! class_exists(ZipArchive::class)) {
            return $this->fallbackDownload('Presentation preview requires ZIP support. Download the file to open it.');
        }

        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            return $this->fallbackDownload('Could not read the presentation preview. Download the file to open it.');
        }

        $slideEntries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $m)) {
                $slideEntries[(int) $m[1]] = $name;
            }
        }
        ksort($slideEntries);

        $slides = [];
        $truncated = false;

        foreach ($slideEntries as $num => $entryName) {
            if (count($slides) >= self::MAX_SLIDES) {
                $truncated = true;
                break;
            }
            $xml = $zip->getFromName($entryName);
            if (! is_string($xml) || $xml === '') {
                continue;
            }
            $dom = $this->loadXmlSafely($xml);
            if (! $dom) {
                continue;
            }
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');

            $lines = [];
            foreach ($xpath->query('//a:p') as $p) {
                $runs = [];
                foreach ($xpath->query('.//a:t', $p) as $t) {
                    $runs[] = $t->textContent;
                }
                $line = $this->normalizeInlineText(implode('', $runs));
                if ($line !== '') {
                    $lines[] = $line;
                }
            }

            $title = $lines[0] ?? "Slide {$num}";
            $bodyLines = count($lines) > 1 ? array_slice($lines, 1) : [];

            $slides[] = [
                'number' => $num,
                'title' => $title,
                'lines' => $bodyLines,
            ];
        }

        $zip->close();

        if ($slides === []) {
            return $this->fallbackDownload('No slide text preview found. Download the presentation to view all visuals.');
        }

        return [
            'kind' => 'slides',
            'slides' => $slides,
            'truncated' => $truncated,
        ];
    }

    /** @return array<string, mixed> */
    private function extractXlsx(string $absolutePath): array
    {
        if (! class_exists(ZipArchive::class)) {
            return $this->fallbackDownload('Spreadsheet preview requires ZIP support. Download the file to open it.');
        }

        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            return $this->fallbackDownload('Could not read the spreadsheet preview. Download the file to open it.');
        }

        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($ssXml) && $ssXml !== '') {
            $ssDom = $this->loadXmlSafely($ssXml);
            if ($ssDom) {
                $ssXpath = new DOMXPath($ssDom);
                $ssXpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach ($ssXpath->query('//s:si') as $si) {
                    $parts = [];
                    foreach ($ssXpath->query('.//s:t', $si) as $t) {
                        $parts[] = $t->textContent;
                    }
                    $sharedStrings[] = implode('', $parts);
                }
            }
        }

        $sheetNames = [];
        $wbXml = $zip->getFromName('xl/workbook.xml');
        if (is_string($wbXml) && $wbXml !== '') {
            $wbDom = $this->loadXmlSafely($wbXml);
            if ($wbDom) {
                $wbXpath = new DOMXPath($wbDom);
                $wbXpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach ($wbXpath->query('//s:sheets/s:sheet') as $idx => $sheetNode) {
                    if ($sheetNode instanceof DOMElement) {
                        $sheetNames[$idx + 1] = $sheetNode->getAttribute('name') ?: ('Sheet '.($idx + 1));
                    }
                }
            }
        }

        $sheetEntries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet(\d+)\.xml$#', $name, $m)) {
                $sheetEntries[(int) $m[1]] = $name;
            }
        }
        ksort($sheetEntries);

        $sheets = [];
        $truncated = false;

        foreach ($sheetEntries as $sheetNum => $entryName) {
            if (count($sheets) >= self::MAX_SHEETS) {
                $truncated = true;
                break;
            }
            $xml = $zip->getFromName($entryName);
            if (! is_string($xml) || $xml === '') {
                continue;
            }
            $dom = $this->loadXmlSafely($xml);
            if (! $dom) {
                continue;
            }
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            $rows = [];
            $maxCols = 0;
            foreach ($xpath->query('//s:sheetData/s:row') as $rowNode) {
                if (count($rows) >= self::MAX_SHEET_ROWS) {
                    $truncated = true;
                    break;
                }
                if (! $rowNode instanceof DOMElement) {
                    continue;
                }
                $rowMap = [];
                foreach ($xpath->query('./s:c', $rowNode) as $cell) {
                    if (! $cell instanceof DOMElement) {
                        continue;
                    }
                    $ref = $cell->getAttribute('r');
                    $colIdx = $this->columnLettersToIndex(preg_replace('/\d+/', '', $ref) ?: 'A');
                    if ($colIdx >= self::MAX_SHEET_COLS) {
                        $truncated = true;
                        continue;
                    }
                    $type = $cell->getAttribute('t');
                    $val = '';
                    if ($type === 's') {
                        $vNode = $xpath->query('./s:v', $cell)->item(0);
                        $sIdx = (int) ($vNode?->textContent ?? -1);
                        $val = $sharedStrings[$sIdx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $tNodes = $xpath->query('.//s:t', $cell);
                        $parts = [];
                        foreach ($tNodes as $t) {
                            $parts[] = $t->textContent;
                        }
                        $val = implode('', $parts);
                    } else {
                        $vNode = $xpath->query('./s:v', $cell)->item(0);
                        $val = (string) ($vNode?->textContent ?? '');
                    }
                    $rowMap[$colIdx] = trim($val);
                    $maxCols = max($maxCols, $colIdx + 1);
                }
                if ($rowMap !== []) {
                    $rows[] = $rowMap;
                }
            }

            if ($rows !== [] && $maxCols > 0) {
                $normalized = [];
                foreach ($rows as $rowMap) {
                    $line = [];
                    for ($c = 0; $c < $maxCols; $c++) {
                        $line[] = $rowMap[$c] ?? '';
                    }
                    $normalized[] = $line;
                }
                $sheets[] = [
                    'name' => $sheetNames[$sheetNum] ?? "Sheet {$sheetNum}",
                    'rows' => $normalized,
                ];
            }
        }

        $zip->close();

        if ($sheets === []) {
            return $this->fallbackDownload('This spreadsheet has no previewable cells. Download it to inspect locally.');
        }

        return [
            'kind' => 'spreadsheet',
            'sheets' => $sheets,
            'truncated' => $truncated,
        ];
    }

    /** @return array<string, mixed> */
    private function extractCsv(string $absolutePath, string $originalName): array
    {
        $handle = @fopen($absolutePath, 'r');
        if (! $handle) {
            return $this->fallbackDownload('Could not read the CSV file.');
        }

        $rows = [];
        $truncated = false;
        while (($row = fgetcsv($handle)) !== false) {
            if (count($rows) >= self::MAX_SHEET_ROWS) {
                $truncated = true;
                break;
            }
            $cells = array_slice(array_map(static fn ($v) => trim((string) $v), $row), 0, self::MAX_SHEET_COLS);
            if (count($row) > self::MAX_SHEET_COLS) {
                $truncated = true;
            }
            $rows[] = $cells;
        }
        fclose($handle);

        if ($rows === []) {
            return $this->fallbackDownload('This CSV file is empty.');
        }

        return [
            'kind' => 'spreadsheet',
            'sheets' => [[
                'name' => pathinfo($originalName, PATHINFO_FILENAME) ?: 'Data',
                'rows' => $rows,
            ]],
            'truncated' => $truncated,
        ];
    }

    /** @return array<string, mixed> */
    private function extractText(string $absolutePath, bool $isMarkdown): array
    {
        $size = @filesize($absolutePath) ?: 0;
        $raw = @file_get_contents($absolutePath, false, null, 0, self::MAX_TEXT_BYTES);
        if (! is_string($raw)) {
            return $this->fallbackDownload('Could not read this text document.');
        }
        $clean = mb_convert_encoding($raw, 'UTF-8', 'UTF-8');

        return [
            'kind' => 'text',
            'format' => $isMarkdown ? 'markdown' : 'plain',
            'text' => $clean,
            'truncated' => $size > self::MAX_TEXT_BYTES,
        ];
    }

    private function readZipEntry(string $absolutePath, string $entry): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }
        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            return null;
        }
        $contents = $zip->getFromName($entry);
        $zip->close();

        return is_string($contents) && $contents !== '' ? $contents : null;
    }

    private function loadXmlSafely(string $xml): ?DOMDocument
    {
        // Reject DOCTYPE/ENTITY declarations to harden against XXE / billion laughs.
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            return null;
        }
        $dom = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $loaded = @$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $loaded ? $dom : null;
    }

    private function normalizeInlineText(string $text): string
    {
        $collapsed = preg_replace('/[ \t]+/', ' ', str_replace(["\r\n", "\r"], "\n", $text));

        return trim((string) $collapsed);
    }

    private function columnLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    /** @return array<string, mixed> */
    private function fallbackDownload(string $message): array
    {
        return [
            'kind' => 'download',
            'message' => $message,
        ];
    }
}
