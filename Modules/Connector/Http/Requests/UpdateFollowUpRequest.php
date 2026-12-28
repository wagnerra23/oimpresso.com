<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Requests;

use Illuminate\Support\Facades\Auth;

/**
 * D8.c Security Wave 10 — FormRequest extraido de Api\Crm\FollowUpController::update.
 *
 * Mesmas regras da criação, inclusive ids só da empresa do token. authorize() soma a permissão
 * (access_all_schedule OU access_own_schedule).
 */
class UpdateFollowUpRequest extends StoreFollowUpRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        $user = Auth::user();

        return $user->can('crm.access_all_schedule') || $user->can('crm.access_own_schedule');
    }
}
