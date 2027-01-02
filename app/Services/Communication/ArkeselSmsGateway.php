<?php

namespace App\Services\Communication;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ArkeselSmsGateway
{
    public function send(string $phone, string $message): array
    {
        $key = config('sms_reminders.api_key');
        $sender = config('sms_reminders.sender');
        if (config('sms_reminders.dry_run') || !config('sms_reminders.live_enabled')
            || !is_string($key) || trim($key) === '' || !is_string($sender)
            || !preg_match('/^[A-Za-z0-9 ]{1,11}$/D', $sender)
            || ManualSavingsReminderService::phone($phone) !== $phone) {
            return $this->result('failed', 'Live Arkesel delivery is not configured or number is invalid.');
        }
        try {
            $response = Http::acceptJson()->asJson()->withHeaders(['api-key' => $key])
                ->connectTimeout(5)->timeout(12)->withoutRedirecting()
                ->post('https://sms.arkesel.com/api/v2/sms/send', [
                    'sender' => $sender,
                    'message' => $message,
                    'recipients' => [$phone],
                    'sandbox' => false,
                ]);
            if ($response->successful() && $response->json('status') === 'success') {
                $ref = $response->json('data.0.id') ?? $response->json('data.id');
                $ref = is_scalar($ref) && preg_match('/^[A-Za-z0-9_-]{1,150}$/D', (string) $ref) ? (string) $ref : null;
                if (!$ref) return $this->result('unknown', 'Provider response has no message reference; check Arkesel.');
                return $this->result('accepted', 'Provider accepted; delivery not confirmed.', $ref);
            }
            if ($response->clientError() && !in_array($response->status(), [408, 409, 425, 429], true)) {
                return $this->result('failed', 'Arkesel rejected request (HTTP '.$response->status().').');
            }
            return $this->result('unknown', 'Unconfirmed provider response; check Arkesel before resending.');
        } catch (ConnectionException) {
            return $this->result('unknown', 'Network timeout or connection failure; check Arkesel before resending.');
        }
    }

    private function result(string $status, string $detail, ?string $ref = null): array
    {
        return compact('status', 'detail', 'ref');
    }
}
