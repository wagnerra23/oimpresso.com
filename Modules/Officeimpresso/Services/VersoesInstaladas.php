<?php

declare(strict_types=1);

namespace Modules\Officeimpresso\Services;

use App\Contracts\Tarefas\ProgramaInstalado;
use Modules\Officeimpresso\Entities\Licenca_Computador;

/**
 * SUPERADMIN: a versão de cada cliente é para a equipe da plataforma. Sai só o número da versão,
 * nunca máquina, usuário ou senha.
 */
final class VersoesInstaladas implements ProgramaInstalado
{
    public function versoes(): array
    {
        return Licenca_Computador::query()->whereNotNull('versao_exe')->where('versao_exe', '!=', '')
            ->distinct()->get(['business_id', 'versao_exe'])->groupBy('business_id')
            ->map(fn ($v): string => (string) $v->pluck('versao_exe')->sort(version_compare(...))->last())->all();
    }
}
