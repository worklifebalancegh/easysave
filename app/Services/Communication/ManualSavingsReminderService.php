<?php

namespace App\Services\Communication;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use DateTimeInterface;
use Carbon\CarbonImmutable;

class ManualSavingsReminderService
{
    public function candidates(string $mode, string $search = ''): Builder
    {
        return User::role('customer')->where('is_active', true)
            ->where('account_status', 'approved')->whereNotNull('email_verified_at')
            ->whereHas('customerProfile', fn ($q) => $q->where('kyc_status', 'verified'))
            ->whereHas('savingsChallenges', fn ($q) => $this->challenges($q, $mode))
            ->when($search !== '', fn ($q) => $q->where(fn ($s) => $s
                ->where('name', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')));
    }

    private function challenges($q, string $mode)
    {
        return $q->whereIn('status', ['active', 'pending_payment'])
            ->where('target_amount', '>', 0)->where('total_contributed', '>=', 0)
            ->whereColumn('total_contributed', '<', 'target_amount')
            ->whereDoesntHave('payments', fn ($p) => $p->where('status', 'pending'))
            ->whereHas('schedules', fn ($s) => $s->where('paid_amount', '>=', 0)
                ->whereColumn('expected_amount', '>', 'paid_amount')
                ->when($mode === 'due', fn ($s) => $s->where('due_date', '<=', today('Africa/Accra')->toDateString())));
    }

    public static function phone(?string $input): ?string
    {
        $n = preg_replace('/[\s()\-]/', '', (string) $input);
        if (preg_match('/^0[25][0-9]{8}$/D', $n)) $n = '233'.substr($n, 1);
        $n = ltrim($n, '+');
        return preg_match('/^233[25][0-9]{8}$/D', $n) ? $n : null;
    }

    public static function hashPhone(string $phone): string
    {
        return hash_hmac('sha256', $phone, (string) config('app.key'));
    }

    public function consent(User $user): ?int
    {
        $preference = $user->communicationPreference()->first();
        if (!$preference || !$preference->allows('savings_reminders', 'sms')) return null;
        $event = $user->communicationConsentEvents()->where('preference_version', $preference->version)->first();
        if (!$event || data_get($event->new_settings, 'preferences.savings_reminders.sms') !== true
            || $event->consent_version !== config('communication.consent_version')
            || $event->consent_text !== config('communication.consent_text')) return null;
        return (int) $preference->version;
    }

    public function assessment(User $user, string $mode): array
    {
        $amount = '0.00';
        $phone = self::phone($user->phone);
        $version = $this->consent($user);
        $contact = DB::table('sms_reminder_contacts')->where('user_id', $user->id)->latest('id')->first();
        $confirmed = $phone && $version !== null && $contact
            && hash_equals($contact->phone_hash, self::hashPhone($phone))
            && (int) $contact->preference_version === $version;
        if ($this->candidates($mode)->whereKey($user->id)->exists()) {
            $challenges = $this->challenges($user->savingsChallenges(), $mode)->get();
            foreach ($challenges as $challenge) {
                $remaining = $challenge->remaining_target;
                if ($mode === 'due') {
                    $due = $challenge->schedules()->where('due_date', '<=', today('Africa/Accra')->toDateString())
                        ->where('paid_amount', '>=', 0)->whereColumn('expected_amount', '>', 'paid_amount')
                        ->selectRaw('COALESCE(SUM(expected_amount - paid_amount), 0) as balance')->first()->balance;
                    $due = bcadd((string) $due, '0', 2);
                    $remaining = bccomp($due, $remaining, 2) < 0 ? $due : $remaining;
                }
                $amount = bcadd($amount, $remaining, 2);
            }
        }
        $reason = match (true) {
            !$phone => 'Invalid Ghana mobile number',
            $version === null => 'SMS consent not recorded',
            !$confirmed => 'Phone confirmation required',
            bccomp($amount, '0.00', 2) <= 0 => 'No eligible outstanding contributions',
            default => null,
        };
        return ['amount' => $amount, 'phone' => $phone, 'version' => $version,
            'contact_id' => $confirmed ? $contact->id : null, 'reason' => $reason];
    }

    public static function message(
        string $mode,
        string $amount,
        ?string $customerName = null,
        ?DateTimeInterface $at = null
    ): string {
        // Use Ghana time, not the queue server's local timezone.
        $localTime = $at
            ? CarbonImmutable::instance($at)->setTimezone('Africa/Accra')
            : CarbonImmutable::now('Africa/Accra');

        $greeting = match (true) {
            $localTime->hour < 12 => 'Good morning',
            $localTime->hour < 18 => 'Good afternoon',
            default => 'Good evening',
        };

        // The customer account stores a full name. Use its first usable
        // word, ignoring common titles. ASCII keeps normal SMS concise.
        $name = trim(Str::ascii((string) $customerName));
        $name = preg_replace('/^(?:(?:mr|mrs|ms|miss|dr|prof|rev|hon)\.?\s+)+/i', '', $name);
        $firstName = preg_split('/\s+/', $name, 2)[0] ?? '';
        if (strlen($firstName) > 24 || !preg_match("/^[A-Za-z]+(?:['-][A-Za-z]+)*$/D", $firstName)) {
            $firstName = '';
        }
        if ($firstName !== '') {
            $greeting .= ', ' . $firstName;
        }

        // Format the decimal string without converting money to a float.
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '00');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);
        $displayAmount = $whole . ($fraction === '00' ? '' : '.' . $fraction);

        return $mode === 'due'
            ? "$greeting! GHS $displayAmount is due on your savings. Please make a deposit. If already paid, thank you! - EasySaveGH"
            : "$greeting! GHS $displayAmount left to reach your savings goal. Keep saving! - EasySaveGH";
    }
}
