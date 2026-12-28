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
    public function usa(int $businessId): bool
    {
        return Licenca_Computador::query()->where('business_id', $businessId)->exists();
    }

    public function versoes(): array
    {
        return Licenca_Computador::query()->whereNotNull('versao_exe')->where('versao_exe', '!=', '')
            ->groupBy('business_id', 'versao_exe')->toBase()->selectRaw('business_id, versao_exe as numero, max(dt_ultimo_acesso) as visto_em')->get()->groupBy('business_id')
            ->map(function ($v): array {
                $ultima = $v->sort(fn (object $a, object $b): int => version_compare($a->numero, $b->numero))->last();

                return ['numero' => (string) $ultima->numero, 'visto_em' => $ultima->visto_em];
            })->all();
    }
}
