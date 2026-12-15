<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Services\FluxoCaixaService;

/**
 * O caixa previsto ao lado da conversa da Jana, com a conta e a permissão de `/financeiro/fluxo`.
 *
 * Não é um registro: o número do endereço é quantos dias à frente (7 = a semana), de 7 a 30.
 */
final class CaixaAoLado implements FichaAoLado
{
    public function __construct(private readonly FluxoCaixaService $fluxo) {}

    public function tipo(): string
    {
        return 'caixa';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if (! $usuario->can('financeiro.dashboard.view')) {
            return null;
        }
        $n = max(7, min(30, $id));
        $projecao = $this->fluxo->projetar($businessId, $n);
        $dias = array_values(array_filter($projecao['dias'], fn (array $d) => ! $d['is_past']));
        $data = fn (array $d): string => Carbon::parse($d['data'])->format('d/m');
        $pior = collect($dias)->sortBy('saldo_acumulado')->first(); // empate: o primeiro dia
        $fim = end($dias);
        // Sem saldo de banco, a projeção partiria de zero: mostra só o que entra e o que sai.
        $temSaldo = ContaBancaria::query()->where('business_id', $businessId)->whereNotNull('saldo_cached')->exists();

        return new Ficha(
            caminho: 'Finanças › Fluxo de caixa',
            titulo: $n === 7 ? 'Caixa da semana' : "Caixa dos próximos {$n} dias",
            campos: Ficha::campos([
                ['saldo', 'Saldo nas contas', $temSaldo ? Ficha::reais($projecao['saldo_hoje']) : 'Nenhuma conta com saldo informado'],
                ['entra', "Entra até {$data($fim)}", Ficha::reais(array_sum(array_column($dias, 'entradas')))],
                ['sai', "Sai até {$data($fim)}", Ficha::reais(array_sum(array_column($dias, 'saidas')))],
                ['pior_dia', 'Dia mais apertado', $temSaldo ? $data($pior).', com '.Ficha::reais($pior['saldo_acumulado']) : ''],
                ['fim', "Saldo em {$data($fim)}", $temSaldo ? Ficha::reais($fim['saldo_acumulado']) : ''],
            ]),
            href: '/financeiro/fluxo',
            rotuloDoLink: 'Abrir em Fluxo de caixa',
            serie: $temSaldo ? array_map(fn (array $d) => ['rotulo' => $data($d), 'valor' => $d['saldo_acumulado']], $dias) : [],
        );
    }
}
