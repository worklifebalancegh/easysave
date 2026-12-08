<?php

namespace App\Data\Finance;

final readonly class ParsedStatement
{
    public function __construct(
        public array $transactions,
        public string $parserVersion,
    ) {}
}
