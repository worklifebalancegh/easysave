<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Validate and update the given user's profile information.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {

        if (\App\Support\StaffAccess::isManaged($user)) {
            throw ValidationException::withMessages(['email' => 'Staff contact identity is managed by the administrator.'])->errorBag('updateProfileInformation');
        }

        if ($user->hasRole('customer')) {

            throw \Illuminate\Validation\ValidationException::withMessages([
                'email' =>
                    'Customer profile and contact information '
                    . 'must be updated through the approved '
                    . 'profile correction process.',
            ]);
        }


        if ($user->hasRole('customer')) {

            throw ValidationException::withMessages([
                'profile' =>
                    'Please use your EasySaveGH account settings '
                    . 'to manage your personal information. '
                    . 'Changes to your registered name or email '
                    . 'require a separate verification process.',
            ])->errorBag('updateProfileInformation');
        }


        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
        ])->validateWithBag('updateProfileInformation');

        if ($input['email'] !== $user->email &&
            $user instanceof MustVerifyEmail) {
            $this->updateVerifiedUser($user, $input);
        } else {
            $user->forceFill([
                'name' => $input['name'],
                'email' => $input['email'],
            ])->save();
        }
    }

    /**
     * Update the given verified user's profile information.
     *
     * @param  array<string, string>  $input
     */
    protected function updateVerifiedUser(User $user, array $input): void
    {
        $user->forceFill([
            'name' => $input['name'],
            'email' => $input['email'],
            'email_verified_at' => null,
        ])->save();

        $user->sendEmailVerificationNotification();
    }
}
