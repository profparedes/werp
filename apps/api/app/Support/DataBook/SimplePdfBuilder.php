<?php

declare(strict_types=1);

namespace App\Support\DataBook;

/**
 * Gerador mínimo de PDF (PDF 1.4) usado no Data Book (WERP-035).
 *
 * Gera páginas A4 com texto quebrado automaticamente usando as fontes padrão
 * Helvetica/Helvetica-Bold (WinAnsiEncoding), sem dependências externas — o
 * pacote fica leve para o Render free tier. Não renderiza imagens/tabelas
 * ricas nem assinatura digital (fora de escopo do ticket).
 */
final class SimplePdfBuilder
{
    private const PAGE_WIDTH = 595.28;

    private const PAGE_HEIGHT = 841.89;

    private const MARGIN_X = 40.0;

    private const MARGIN_TOP = 48.0;

    private const MARGIN_BOTTOM = 48.0;

    /** @var list<string> */
    private array $pages = [];

    /** @var list<string> */
    private array $currentCommands = [];

    private float $y = 0.0;

    private int $pageNumber = 0;

    public function title(string $text): void
    {
        $this->ensureSpace(24.0);
        $this->writeWrapped($text, 'F2', 16.0, 19.0);
        $this->addSpacer(6.0);
    }

    public function subtitle(string $text): void
    {
        $this->ensureSpace(14.0);
        $this->writeWrapped($text, 'F1', 9.5, 12.5);
    }

    public function heading(string $text): void
    {
        if ($this->pageNumber > 0) {
            $this->addSpacer(8.0);
        }

        $this->ensureSpace(20.0);
        $this->writeWrapped($text, 'F2', 11.5, 14.0);
        $this->addSpacer(2.0);
    }

    public function text(string $text, bool $bold = false, float $size = 9.0): void
    {
        if ($this->pageNumber === 0) {
            $this->newPage();
        }

        foreach (explode("\n", $text) as $line) {
            if (trim($line) === '') {
                $this->addSpacer(5.0);

                continue;
            }

            $this->writeWrapped($line, $bold ? 'F2' : 'F1', $size, $size * 1.45);
        }
    }

    public function bullet(string $text, float $size = 9.0): void
    {
        $this->text($text, false, $size);
    }

    public function spacer(float $height = 6.0): void
    {
        $this->addSpacer($height);
    }

    public function build(): string
    {
        if ($this->currentCommands !== []) {
            $this->flushPage();
        }

        if ($this->pages === []) {
            $this->newPage();
            $this->flushPage();
        }

        $pageCount = count($this->pages);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $kids = [];
        $pageObjects = [];

        foreach ($this->pages as $index => $commands) {
            $pageObjectId = 5 + ($index * 2);
            $contentObjectId = $pageObjectId + 1;
            $kids[] = sprintf('%d 0 R', $pageObjectId);

            $footer = $this->footerCommand($index + 1, $pageCount);
            $stream = implode("\n", array_merge($commands, [$footer]))."\n";

            $pageObjects[$pageObjectId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $this->formatNumber(self::PAGE_WIDTH),
                $this->formatNumber(self::PAGE_HEIGHT),
                $contentObjectId,
            );
            $pageObjects[$contentObjectId] = sprintf(
                "<< /Length %d >>\nstream\n%sendstream",
                strlen($stream),
                $stream,
            );
        }

        $objects[2] = sprintf(
            '<< /Type /Pages /Kids [%s] /Count %d >>',
            implode(' ', $kids),
            $pageCount,
        );

        foreach ($pageObjects as $objectId => $body) {
            $objects[$objectId] = $body;
        }

        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        $maxObjectId = max(array_keys($objects));

        foreach ($objects as $objectId => $body) {
            $offsets[$objectId] = strlen($pdf);
            $pdf .= sprintf("%d 0 obj\n%s\nendobj\n", $objectId, $body);
        }

        $xrefOffset = strlen($pdf);
        $pdf .= sprintf("xref\n0 %d\n", $maxObjectId + 1);
        $pdf .= "0000000000 65535 f \n";

        for ($objectId = 1; $objectId <= $maxObjectId; $objectId++) {
            if (isset($offsets[$objectId])) {
                $pdf .= sprintf("%010d 00000 n \n", $offsets[$objectId]);
            } else {
                $pdf .= "0000000000 65535 f \n";
            }
        }

        $pdf .= sprintf(
            "trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n",
            $maxObjectId + 1,
            $xrefOffset,
        );

        return $pdf;
    }

    private function newPage(): void
    {
        $this->pageNumber++;
        $this->currentCommands = [];
        $this->y = self::PAGE_HEIGHT - self::MARGIN_TOP;
    }

    private function flushPage(): void
    {
        $this->pages[] = $this->currentCommands;
        $this->currentCommands = [];
    }

    private function ensureSpace(float $height): void
    {
        if ($this->pageNumber === 0) {
            $this->newPage();
        }

        if (($this->y - $height) < self::MARGIN_BOTTOM) {
            $this->flushPage();
            $this->newPage();
        }
    }

    private function addSpacer(float $height): void
    {
        if ($this->pageNumber === 0) {
            $this->newPage();
        }

        $this->y -= $height;

        if ($this->y < self::MARGIN_BOTTOM) {
            $this->flushPage();
            $this->newPage();
        }
    }

    private function writeWrapped(string $text, string $font, float $size, float $lineHeight): void
    {
        $availableWidth = self::PAGE_WIDTH - (self::MARGIN_X * 2);
        $maxChars = max(24, (int) floor($availableWidth / ($size * 0.52)));

        foreach ($this->wrapLines($text, $maxChars) as $line) {
            $this->ensureSpace($lineHeight);
            $this->currentCommands[] = sprintf(
                'BT /%s %s Tf 1 0 0 1 %s %s Tm (%s) Tj ET',
                $font,
                $this->formatNumber($size),
                $this->formatNumber(self::MARGIN_X),
                $this->formatNumber(max(self::MARGIN_BOTTOM, $this->y - $size)),
                $this->escape($line),
            );
            $this->y -= $lineHeight;
        }
    }

    /**
     * @return list<string>
     */
    private function wrapLines(string $text, int $maxChars): array
    {
        $normalized = trim(str_replace(["\r\n", "\r", "\t"], [' ', "\n", ' '], $text));

        if ($normalized === '') {
            return [''];
        }

        $lines = [];

        foreach (explode("\n", $normalized) as $paragraph) {
            $words = preg_split('/\s+/u', trim($paragraph)) ?: [];
            $current = '';

            foreach ($words as $word) {
                if ($word === '') {
                    continue;
                }

                while (mb_strlen($word, 'UTF-8') > $maxChars) {
                    if ($current !== '') {
                        $lines[] = $current;
                        $current = '';
                    }

                    $lines[] = mb_substr($word, 0, $maxChars, 'UTF-8');
                    $word = mb_substr($word, $maxChars, null, 'UTF-8');
                }

                $candidate = $current === '' ? $word : $current.' '.$word;

                if (mb_strlen($candidate, 'UTF-8') <= $maxChars) {
                    $current = $candidate;
                } else {
                    if ($current !== '') {
                        $lines[] = $current;
                    }

                    $current = $word;
                }
            }

            $lines[] = $current;
        }

        return $lines;
    }

    private function footerCommand(int $page, int $totalPages): string
    {
        $label = sprintf('Data Book WERP — página %d de %d', $page, $totalPages);

        return sprintf(
            'BT /F1 8 Tf 1 0 0 1 %s %s Tm (%s) Tj ET',
            $this->formatNumber(self::MARGIN_X),
            $this->formatNumber(24.0),
            $this->escape($label),
        );
    }

    private function escape(string $text): string
    {
        $encoded = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        $encoded = str_replace(["\r", "\n"], ' ', $encoded);

        return strtr($encoded, [
            '\\' => '\\\\',
            '(' => '\\(',
            ')' => '\\)',
        ]);
    }

    private function formatNumber(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
