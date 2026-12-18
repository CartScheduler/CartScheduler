<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAllowedSettingsUsersRequest;
use App\Settings\GeneralSettings;
use Illuminate\Http\RedirectResponse;

class UpdateAllowedSettingsUsersController extends Controller
{
    public function __construct(private readonly GeneralSettings $settings) {}

    public function __invoke(UpdateAllowedSettingsUsersRequest $request): RedirectResponse
    {
        $this->settings->allowedSettingsUsers = array_values(array_unique(
            array_map(intval(...), $request->validated('allowedSettingsUsers'))
        ));
        $this->settings->save();

        return to_route('admin.settings');
    }
}
