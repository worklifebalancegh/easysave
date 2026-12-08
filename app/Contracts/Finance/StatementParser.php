<?php

namespace App\Contracts\Finance;

use App\Data\Finance\ParsedStatement;

interface StatementParser
{
    public function parse(string $absolutePath): ParsedStatement;
}
