<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Telas\ComTelaDeGestao;
use App\User;
use Illuminate\Http\Request;

/** Quem entra nas telas de lote recolhido, controlado e vacina. A mesma conta vale na leitura e na gravação. */
trait AcessoAoEstoqueClinico
{
    use ComTelaDeGestao;

    protected function area(): string
    {
        return 'clinica';
    }

    /** @return array{0: int, 1: User} sem permissão, 403; função desligada, 404 */
    protected function entrar(Request $r, string $permissao, string $funcao): array
    {
        $u = $this->pessoa($r);
        abort_unless($u->can('clinica.'.$permissao), 403);
        $this->exigirLigada($r, $funcao);

        return [$this->empresa($r), $u];
    }

    /** @return array{0: int, 1: User} */
    protected function entrarNosPacientes(Request $r): array
    {
        $u = $this->pessoa($r);
        abort_unless(self::vePacientes($u, $this->empresa($r)), 403);
        $this->exigirLigada($r, 'lote_recolhido');

        return [$this->empresa($r), $u];
    }

    /** A lista de pacientes de um lote: permissão própria, ou a recepção quando a clínica liberou. */
    public static function vePacientes(User $u, int $businessId): bool
    {
        return $u->can('clinica.lote.pacientes')
            || ($u->can('clinica.agenda') && (bool) app(FuncoesDaEmpresa::class)->ajuste($businessId, 'clinica', 'lote_recolhido', 'recepcao_avisa'));
    }
}
