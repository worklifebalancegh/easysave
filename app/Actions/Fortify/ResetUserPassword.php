<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        if (config('hashing.driver') === 'bcrypt' && strlen($input['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Password exceeds the supported length.']);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $input) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $updates = [
                'password' => Hash::make($input['password']),
                'must_change_password' => false,
                'remember_token' => \Illuminate\Support\Str::random(60),
            ];
            if (\App\Support\StaffAccess::isManaged($locked)) {
                abort_unless($locked->is_active && \App\Support\StaffAccess::isOperator($locked), 403);
                $updates['staff_access_version'] = (string) \Illuminate\Support\Str::uuid();
            }
            $locked->forceFill($updates)->save();
            $user->setRawAttributes($locked->getAttributes(), true);
        }, 3);
    }
}
