<?php

namespace App\Actions\Fortify;

use App\Actions\GetUserValidationUtils;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'name' => GetUserValidationUtils::nameRules(),
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'photo' => ['prohibited'],
        ], [
            'name.not_regex' => 'The name must be on one line.',
        ])->validateWithBag('updateProfileInformation');

        //        if (isset($input['photo'])) {
        //            $user->updateProfilePhoto($input['photo']);
        //        }
        //
        if ($input['email'] !== $user->email && $user instanceof MustVerifyEmail) {
            /** @noinspection PhpParamsInspection */
            $this->updateVerifiedUser($user, $input);
        } else {
            $user->forceFill([
                'name' => $input['name'],
                'email' => $input['email'],
            ])->save();
        }
    }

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
