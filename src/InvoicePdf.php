<?php

declare(strict_types=1);

namespace SavageSoftware\ToolboxShop;

/**
 * An invoice or credit note as PDF (Client::invoicePdf).
 */
final class InvoicePdf
{
    /**
     * @param string $content  the PDF
     * @param string $filename its file name, such as 202601000042.pdf
     */
    public function __construct(
        public readonly string $content,
        public readonly string $filename,
    ) {
    }
}
