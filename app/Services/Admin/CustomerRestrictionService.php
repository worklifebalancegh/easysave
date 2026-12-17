<?php

namespace App\Services\Admin;

use App\Models\AccountReview;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CustomerRestrictionService
{
    public function suspend(
        User $customer,
        User $actor,
        string $reason
    ): void {

        $this->transition(
            $customer,
            $actor,
            'approved',
            'suspended',
            'customers.suspend',
            $reason
        );
    }

    public function reinstate(
        User $customer,
        User $actor,
        string $reason
    ): void {

        $this->transition(
            $customer,
            $actor,
            'suspended',
            'approved',
            'customers.reinstate',
            $reason
        );
    }

    private function transition(
        User $customer,
        User $actor,
        string $expectedStatus,
        string $newStatus,
        string $permission,
        string $reason
    ): void {

        abort_unless(
            $actor->hasRole('admin')
            && $actor->is_active
            && $actor->can($permission),
            403
        );

        abort_unless(
            $actor->id !== $customer->id,
            403
        );

        validator(
            ['reason' => $reason],
            ['reason' => [
                'required',
                'string',
                'min:20',
                'max:1000',
            ]]
        )->validate();

        DB::transaction(function () use (
            $customer,
            $actor,
            $expectedStatus,
            $newStatus,
            $reason
        ) {

            $locked = User::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            abort_unless(
                $locked->hasRole('customer')
                && !$locked->hasRole('admin'),
                403
            );

            abort_unless(
                $locked->account_status === $expectedStatus,
                409,
                'The customer account status has changed.'
            );

            $locked->forceFill([
                'account_status' => $newStatus,
            ])->save();

            AccountReview::create([
                'user_id' => $locked->id,
                'reviewed_by' => $actor->id,
                'previous_status' => $expectedStatus,
                'new_status' => $newStatus,
                'reason' => $reason,
            ]);

            AdminAuditLog::create([
                'actor_id' => $actor->id,
                'subject_user_id' => $locked->id,
                'action' => $newStatus === 'suspended'
                    ? 'customer.account.suspended'
                    : 'customer.account.reinstated',

                'entity_type' => 'user',
                'entity_id' => $locked->id,

                'old_values' => [
                    'status' => $expectedStatus,
                ],

                'new_values' => [
                    'status' => $newStatus,
                ],

                'request_id' =>
                    request()->attributes->get('request_id'),

                'ip_address' => request()->ip(),

                'user_agent' => substr(
                    request()->userAgent() ?? '',
                    0,
                    1000
                ),
            ]);

        }, 3);
    }
}
