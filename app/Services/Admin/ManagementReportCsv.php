<?php

namespace App\Services\Admin;

use Carbon\CarbonInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagementReportCsv
{
    /**
     * Export the already permission-filtered dashboard data. Never export
     * recent customer records, account information, or underlying evidence.
     */
    public function download(array $data, CarbonInterface $from, CarbonInterface $to, CarbonInterface $generatedAt): StreamedResponse
    {
        $filename = 'easysave-management-'.$from->toDateString().'_'.$to->toDateString().'.csv';

        return response()->streamDownload(function () use ($data, $from, $to, $generatedAt) {
            $stream = fopen('php://output', 'wb');
            try {
                // UTF-8 BOM for common spreadsheet applications.
                fwrite($stream, "\xEF\xBB\xBF");
                foreach ($this->rows($data, $from, $to, $generatedAt) as $row) {
                    fputcsv($stream, $row, ',', '"', '');
                }
            } finally {
                fclose($stream);
            }
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function rows(array $data, CarbonInterface $from, CarbonInterface $to, CarbonInterface $generatedAt): iterable
    {
        yield ['section', 'scope', 'metric', 'bucket_or_item', 'value', 'unit'];
        yield ['metadata', 'period', 'from', '', $from->toDateString(), 'date'];
        yield ['metadata', 'period', 'to_inclusive', '', $to->toDateString(), 'date'];
        yield ['metadata', 'current', 'generated_at', '', $generatedAt->toIso8601String(), 'Africa/Accra'];
        yield ['metadata', 'period', 'grouping', '', $data['group'], 'calendar bucket'];

        // Explicit allowlists keep sensitive future dashboard properties out of exports.
        $sections = [
            'customers' => [
                'current' => ['total_customers', 'pending_accounts', 'approved_accounts', 'pending_kyc', 'verified_kyc'],
                'period' => ['new_customers'],
            ],
            'savings' => [
                'current' => ['total_challenges', 'active_challenges', 'active_savers', 'pending_challenges',
                    'pending_payment', 'completed_challenges', 'suspended_challenges', 'target_amount',
                    'funded_amount', 'outstanding_target', 'overdue_schedules', 'overdue_challenges',
                    'upcoming_end_dates', 'past_end_dates'],
            ],
            'payments' => ['current' => ['pending_count', 'pending_amount']],
            'contributions' => ['period' => ['gross_amount', 'posting_count', 'contributing_customers']],
            'support' => ['current' => ['unresolved', 'urgent', 'unassigned']],
            'finance_exceptions' => ['current' => ['open', 'investigating', 'pending_approval']],
            'payouts' => ['current' => ['outstanding_count', 'outstanding_amount'],
                'period' => ['requested_count', 'requested_amount', 'settled_count', 'settled_amount']],
        ];

        foreach ($sections as $section => $scopes) {
            if (($data[$section] ?? null) === null) {
                continue;
            }
            foreach ($scopes as $scope => $metrics) {
                foreach ($metrics as $metric) {
                    $label = $section === 'payouts' && str_starts_with($metric, 'settled_')
                        ? 'recorded_test_'.$metric : $metric;
                    $unit = str_contains($metric, 'amount') || $metric === 'outstanding_target' ? 'GHS' : 'count';
                    yield [$section, $scope, $label, '', $data[$section][$metric], $unit];
                }
            }
        }

        if (($data['liability_breakdown'] ?? null) !== null) {
            foreach (['savings', 'withdrawals_payable', 'combined'] as $metric) {
                yield ['liability', 'current', $metric, '', $data['liability_breakdown'][$metric] ?? 'Unavailable', 'GHS'];
            }
        }
        foreach (['customers' => 'count', 'contributions' => 'GHS'] as $section => $unit) {
            foreach ($data[$section]['chart'] ?? [] as $item) {
                yield [$section, 'period', 'calendar_bucket', $item['key'], $item['amount'], $unit];
            }
        }
        foreach ($data['products'] ?? [] as $product) {
            $item = $this->safeText(($product->product_code ?? 'Unknown').' — '.($product->product_name ?? 'Archived product'));
            foreach (['challenge_count' => 'count', 'target_amount' => 'GHS', 'funded_amount' => 'GHS'] as $metric => $unit) {
                yield ['products_top_10', 'current', $metric, $item,
                    $unit === 'GHS' ? bcadd((string) $product->{$metric}, '0', 2) : (int) $product->{$metric}, $unit];
            }
        }
        foreach ($data['payouts']['statuses'] ?? [] as $status => $values) {
            $status = $status === 'settled' ? 'settled_test' : $status;
            yield ['payout_status', 'current', 'count', $status, $values['count'], 'count'];
            yield ['payout_status', 'current', 'request_net_amount', $status, $values['amount'], 'GHS'];
        }
        foreach ($data['queues'] ?? [] as $queue) {
            yield ['operational_queue', 'current', 'count', $this->safeText($queue['label']), $queue['count'], 'count'];
        }
    }

    private function safeText(string $value): string
    {
        // Neutralize spreadsheet formulas, including leading whitespace/control characters.
        return preg_match('/^[\x00-\x20]*[=+\-@]|^[\t\r\n]/u', $value)
            ? "'".$value : $value;
    }
}
