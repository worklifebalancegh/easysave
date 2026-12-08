<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Notification;
use App\Notifications\NewConsumerRegistered;
use App\Notifications\WelcomeUserNotification;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
          Validator::make($input, [
              'name' => ['required', 'string', 'max:255'],
              'email' => [
                  'required',
                  'string',
                  'email',
                  'max:255',
                  Rule::unique(User::class),
              ],
              'phone' => ['required', 'string', 'regex:/^[0-9]{10}$/', 'digits:10', 'max:10', Rule::unique(User::class)],
              'password' => $this->passwordRules(),
          ])->validate();

          $user =  User::create([
              'name' => $input['name'],
              'email' => $input['email'],
              'phone' => $input['phone'],
              'password' => Hash::make($input['password']),
          ]);

          // --- ASSIGN CONSUMER ROLE ---
          // We use firstOrCreate to ensure the role exists without crashing
          $customerRole = Role::firstOrCreate(['name' => 'customer']);
          $user->assignRole($customerRole);

          // Admin emails
          $adminEmails = ['admin1@yourdomain.com', 'admin2@yourdomain.com'];

          //Send the notification to admin
          // Notification::route('mail', $adminEmails)
          //   ->notify(new NewConsumerRegistered($user));

          //Send User an email
          //$user->notify(new WelcomeUserNotification());

          return $user;
    }
}
