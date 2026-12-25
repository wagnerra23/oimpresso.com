<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** O que falta para a sessão valer: configurar ou digitar o segundo fator, ou trocar a senha vencida. */
final class PassoPendente
{
    public function __construct(
        private readonly SegundoFator $fator,
        private readonly RegrasDaEmpresa $regras,
    ) {}

    /** 'codigo' | 'configurar' | 'senha' | null */
    public function qual(Request $request, User $u): ?string
    {
        if ((int) $request->session()->get('acesso.confirmado') !== (int) $u->id) {
            if ($this->fator->ligado($u)) {
                return 'codigo';
            }
            if ($this->fator->exigido($u)) {
                return 'configurar';
            }
        }

        return $this->senhaVencida($u) ? 'senha' : null;
    }

    public function confirmar(Request $request, User $u): void
    {
        $request->session()->put('acesso.confirmado', (int) $u->id);
    }

    private function senhaVencida(User $u): bool
    {
        $dias = (int) $this->regras->de((int) $u->business_id)['senha_validade_dias'];
        if ($dias <= 0) {
            return false;
        }
        $trocada = DB::table('acesso_contas')->where('user_id', $u->id)->value('senha_trocada_em') ?? $this->ligadaEm((int) $u->business_id);

        return $trocada !== null && now()->subDays($dias)->greaterThan($trocada);
    }

    /** Quem nunca trocou conta o prazo a partir do dia em que a regra foi ligada, não do cadastro. */
    private function ligadaEm(int $businessId): ?string
    {
        return DB::table('acesso_regras')->where('business_id', $businessId)->value('created_at');
    }
}
