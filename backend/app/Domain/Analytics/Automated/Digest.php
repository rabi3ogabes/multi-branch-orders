<?php

namespace App\Domain\Analytics\Automated;

use App\Domain\Analytics\Reports\Support\ReportResult;

/**
 * An automated report in one language: the words for push, WhatsApp and
 * e-mail, the spreadsheet's sheets, and the headline figures kept on the
 * run row.
 */
final readonly class Digest
{
    /**
     * @param  list<string>  $lines
     * @param  list<ReportResult>  $sheets
     * @param  array<string, mixed>  $figures
     */
    public function __construct(
        public string $title,
        public string $body,
        public array $lines,
        public array $sheets,
        public array $figures,
        public string $url,
        public string $fileName,
    ) {}
}
