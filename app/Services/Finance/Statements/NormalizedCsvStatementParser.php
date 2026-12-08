<?php

namespace App\Services\Finance\Statements;

use App\Contracts\Finance\StatementParser;
use App\Data\Finance\ParsedStatement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use RuntimeException;

class NormalizedCsvStatementParser implements StatementParser
{
    public function parse(string $absolutePath): ParsedStatement
    {
        $handle = fopen($absolutePath, 'rb');

        if ($handle === false) {
            throw new RuntimeException(
                'Unable to open statement file.'
            );
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '');

            if (!$header) {
                throw new RuntimeException('Empty statement file.');
            }

            $header[0] = preg_replace(
                '/^\xEF\xBB\xBF/',
                '',
                $header[0]
            );

            $expected = [
                'provider_transaction_id',
                'transaction_at',
                'direction',
                'amount',
                'description',
            ];

            if ($header !== $expected) {
                throw new RuntimeException(
                    'Invalid statement CSV header.'
                );
            }

            $transactions = [];
            $seen = [];
            $lineNumber = 1;

            while (($row = fgetcsv(
                $handle,
                0,
                ',',
                '"',
                ''
            )) !== false) {
                $lineNumber++;

                if (count($row) !== count($expected)) {
                    throw new RuntimeException(
                        "Invalid CSV row {$lineNumber}."
                    );
                }

                $data = array_combine($expected, $row);

                $reference = trim(
                    $data['provider_transaction_id']
                );

                $direction = strtolower(
                    trim($data['direction'])
                );

                $amount = trim($data['amount']);
                $description = trim($data['description']);

                if (
                    $reference === ''
                    || strlen($reference) > 150
                    || mb_strlen($description) > 500
                    || isset($seen[$reference])
                ) {
                    throw new RuntimeException(
                        "Invalid or duplicate reference at row {$lineNumber}."
                    );
                }

                if (!in_array($direction, [
                    'credit',
                    'debit',
                ], true)) {
                    throw new RuntimeException(
                        "Invalid direction at row {$lineNumber}."
                    );
                }

                if (Money::toPesewas($amount) <= 0) {
                    throw new RuntimeException(
                        "Invalid amount at row {$lineNumber}."
                    );
                }

                $date = CarbonImmutable::createFromFormat(
                    '!Y-m-d H:i:s',
                    $data['transaction_at'],
                    'Africa/Accra'
                );

                if (
                    !$date
                    || $date->format('Y-m-d H:i:s')
                        !== $data['transaction_at']
                ) {
                    throw new RuntimeException(
                        "Invalid transaction date at row {$lineNumber}."
                    );
                }

                $seen[$reference] = true;

                $transactions[] = [
                    'line_number' => $lineNumber,
                    'provider_transaction_id' => $reference,
                    'transaction_at' => $date->utc(),
                    'direction' => $direction,
                    'amount' => $amount,
                    'description' => $description,
                ];

                if (count($transactions) > 50000) {
                    throw new RuntimeException(
                        'Statement transaction limit exceeded.'
                    );
                }
            }

            return new ParsedStatement(
                transactions: $transactions,
                parserVersion: 'normalized-csv-v1'
            );

        } finally {
            fclose($handle);
        }
    }
}
