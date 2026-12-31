<?php

declare(strict_types=1);

namespace Modules\Essentials\Http\Requests\Concerns;

use App\Contracts\Producao\OrdemDaTarefa;
use App\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Essentials\Entities\ToDo;

/**
 * Ligação da tarefa com a OS (US-ESS-024). O par `os_tipo` + `os_id` anda junto: os dois preenchidos ligam, os dois
 * nulos desligam, e a ausência dos dois não mexe na ligação que já existe.
 *
 * Tier 0 (ADR 0093): a OS tem de ser da empresa da sessão e visível para quem salva. A que já estava ligada passa sem
 * nova conferência, para quem não vê a OS poder editar o resto da tarefa.
 */
trait ValidaOsDaTarefa
{
    /** @return array<string, list<mixed>> */
    protected function regrasDaOs(): array
    {
        return [
            'os_tipo' => ['present_with:os_id', 'required_with:os_id', 'nullable', 'string', Rule::in(OrdemDaTarefa::TIPOS)],
            'os_id'   => ['present_with:os_tipo', 'required_with:os_tipo', 'nullable', 'integer', 'min:1'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $user = $this->user();
            if ($validator->errors()->isNotEmpty() || ! $this->filled('os_id') || $this->boolean('only_status') || ! $user instanceof User) {
                return;
            }
            $biz = (int) session('user.business_id');
            $tipo = (string) $this->input('os_tipo');
            $id = (int) $this->input('os_id');
            if ($this->jaLigada($biz, $tipo, $id)) {
                return;
            }
            if (app(OrdemDaTarefa::class)->achar($user, $biz, $tipo, $id) === null) {
                $validator->errors()->add('os_id', 'OS não encontrada nesta empresa ou sem acesso para você.');
            }
        }];
    }

    private function jaLigada(int $biz, string $tipo, int $id): bool
    {
        $tarefa = $this->route('todo');

        return $tarefa !== null && ToDo::where('business_id', $biz)->where('id', (int) $tarefa)
            ->where('os_tipo', $tipo)->where('os_id', $id)->exists();
    }
}
