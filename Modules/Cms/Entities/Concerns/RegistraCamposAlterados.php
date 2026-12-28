<?php

namespace Modules\Cms\Entities\Concerns;

use Spatie\Activitylog\Contracts\Activity;

/**
 * Completa a linha do `activity_log` com qual registro mudou e o NOME dos campos alterados.
 *
 * O valor só sai para os campos de `logOnly()` do model. Texto livre, e-mail e telefone ficam de
 * fora: a trilha não é eliminada por prazo e não deve guardar dado pessoal (LGPD).
 */
trait RegistraCamposAlterados
{
    /** @param  \Spatie\Activitylog\Models\Activity  $activity */
    public function tapActivity(Activity $activity, string $eventName): void
    {
        $extra = ['registro' => $this->only($this->getActivitylogOptions()->logAttributes)];

        if ($eventName === 'updated') {
            $extra['campos'] = array_values(array_diff(array_keys($this->getChanges()), ['updated_at']));
        }

        $activity->properties = collect($activity->properties)->merge($extra);
    }
}
