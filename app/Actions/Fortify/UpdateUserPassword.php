<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\Security\AccountSecurityService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordValidationRules;

    public function update(
        User $user,
        array $input
    ): void {

        Validator::make($input, [

            'current_password' => [
                'required',
                'string',
                'current_password:web',
            ],

            'password' => $this->passwordRules(),

        ], [

            'current_password.current_password' =>
                'The provided password does not match '
                . 'your current password.',

        ])->validateWithBag('updatePassword');

        if (
            Hash::check(
                $input['password'],
                $user->password
            )
        ) {
            throw ValidationException::withMessages([
                'password' =>
                    'Choose a password different '
                    . 'from your current password.',
            ])->errorBag('updatePassword');
        }

        if (
            config('hashing.driver') === 'bcrypt'
            && strlen($input['password']) > 72
        ) {
            throw ValidationException::withMessages([
                'password' =>
                    'The password exceeds the supported '
                    . 'password length.',
            ])->errorBag('updatePassword');
        }

        DB::transaction(function () use (
            $user,
            $input
        ) {

            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (\App\Support\StaffAccess::isManaged($lockedUser) && !hash_equals((string) $lockedUser->staff_access_version, (string) request()->session()->get('staff_access_version', ''))) {
                abort(403, 'Staff access changed. Sign in again.');
            }

            if (
                !Hash::check(
                    $input['current_password'],
                    $lockedUser->password
                )
            ) {
                throw ValidationException::withMessages([
                    'current_password' =>
                        'Your current password is incorrect.',
                ])->errorBag('updatePassword');
            }

            $lockedUser->forceFill([

                'password' => Hash::make(
                    $input['password']
                ),

                'remember_token' => Str::random(60),
                'staff_access_version' => \App\Support\StaffAccess::isManaged($lockedUser) ? (string) Str::uuid() : null,

            ])->save();

            if (config('session.driver') === 'database') {

                DB::connection(
                    config('session.connection')
                )->table(
                    config('session.table', 'sessions')
                )
                    ->where('user_id', $lockedUser->id)
                    ->where(
                        'id',
                        '!=',
                        request()->session()->getId()
                    )
                    ->delete();
            }

            $user->setRawAttributes(
                $lockedUser->getAttributes(),
                true
            );
        });

        request()->session()->regenerate();

        request()->session()->forget(
            'auth.password_confirmed_at'
        );

        request()->session()->put(
            'password_hash_web',
            $user->getAuthPassword()
        );

        if (\App\Support\StaffAccess::isManaged($user)) {
            request()->session()->put('staff_access_version', (string) $user->staff_access_version);
        }

        Auth::guard('web')->setUser($user);

        app(AccountSecurityService::class)
            ->recordSafely(
                $user,
                'password_changed',
                request()
            );
    }
}
