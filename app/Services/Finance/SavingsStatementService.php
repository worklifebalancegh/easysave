<?php

namespace App\Services\Finance;

use App\Models\Payment;
use App\Models\SavingsChallenge;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class SavingsStatementService
{
    public function generate(
        SavingsChallenge $challenge,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        $start = $from->startOfDay();
        $end = $to->endOfDay();

        $payments = Payment::query()
            ->where('user_id', $challenge->user_id)
            ->where('savings_challenge_id', $challenge->id)
            ->where('status', 'approved')
            ->whereHas('ledgerTransaction')
            ->with([
                'ledgerTransaction',
                'receipt',
                'allocations.schedule',
                'reconciliation.walletTransaction',
            ])
            ->get()
            ->sortBy(fn ($payment) =>
                $payment->ledgerTransaction->posted_at
            );

        $opening = 0;
        $period = 0;
        $rows = [];

        foreach ($payments as $payment) {
            $postedAt = CarbonImmutable::parse(
                $payment->ledgerTransaction->posted_at
            );

            $amount = $this->pesewas(
                (string) $payment->amount
            );

            if ($postedAt->lt($start)) {
                $opening += $amount;
                continue;
            }

            if ($postedAt->gt($end)) {
                continue;
            }

            $period += $amount;

            $rows[] = [
                'date' => $postedAt,
                'payment_code' => $payment->payment_code,
                'receipt_number' =>
                    $payment->receipt?->receipt_number,
                'provider_reference' =>
                    $payment->reconciliation
                        ?->walletTransaction
                        ?->provider_transaction_id,
                'amount' => $this->ghs($amount),
                'allocations' => $payment->allocations,
            ];
        }

        $challenge->loadMissing('user');

        $pending = Payment::query()
            ->where('user_id', $challenge->user_id)
            ->where('savings_challenge_id', $challenge->id)
            ->where('status', 'pending')
            ->whereBetween('submitted_at', [$start, $end])
            ->get();

        return [
            'challenge' => $challenge,
            'from' => $start,
            'to' => $end,
            'opening' => $this->ghs($opening),
            'period_total' => $this->ghs($period),
            'closing' => $this->ghs($opening + $period),
            'rows' => $rows,
            'pending_claims' => $pending,
            'generated_at' => now(),
        ];
    }

    private function pesewas(string $amount): int
    {
        if (!preg_match('/^\d{1,13}\.\d{2}$/', $amount)) {
            throw new \InvalidArgumentException('Invalid amount.');
        }

        [$whole, $fraction] = explode('.', $amount);

        return ((int) $whole * 100) + (int) $fraction;
    }

    private function ghs(int $pesewas): string
    {
        return intdiv($pesewas, 100) . '.' .
            str_pad(
                (string) ($pesewas % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
    }
}
