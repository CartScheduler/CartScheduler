<?php

namespace App\Http\Controllers\Concerns;

use App\Settings\GeneralSettings;
use Illuminate\Http\Request;

trait EnsuresAllowedSettingsUser
{
    protected function ensureAllowedSettingsUser(Request $request): void
    {
        abort_unless(app(GeneralSettings::class)->isAllowedSettingsUser($request->user()), 404);
    }
}
