<?php

declare(strict_types=1);

namespace Core\Pdf;

/** TCPDF with a public door to write raw PDF content-stream operators. */
final class RawTcpdf extends \TCPDF
{
    public function __construct(mixed ...$args)
    {
        parent::__construct(...$args);
        // No hidden "Powered by TCPDF" text in our documents.
        $this->tcpdflink = false;
    }

    public function raw(string $operators): void
    {
        $this->_out($operators);
    }

    /**
     * The escaped PDF string operand TCPDF would write for $text in the current font, including its
     * Thai upper/lower mark repositioning and glyph subsetting bookkeeping. Used for raw output.
     */
    public function encodeText(string $text): string
    {
        $this->SetXY(0, 0);
        $code = $this->getCellCode(0, 0, $text, 0, 0, 'L', false, '', 0, true, 'T', 'T');
        if (preg_match('/\[\((.*)\)\] TJ/s', $code, $m) || preg_match('/\((.*)\) Tj/s', $code, $m)) {
            return $m[1];
        }
        throw new \RuntimeException('Could not encode text');
    }

    /** @return array<string, mixed> */
    public function &currentFont(): array
    {
        return $this->CurrentFont;
    }
}
