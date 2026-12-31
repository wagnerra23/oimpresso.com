<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Requests;

/**
 * D8.c Security Wave 10 — FormRequest extraido de Api\Crm\FollowUpController::update.
 *
 * Mesmas regras da criação: permissão de acompanhamentos e ids só da empresa do token.
 */
class UpdateFollowUpRequest extends StoreFollowUpRequest
{
}
