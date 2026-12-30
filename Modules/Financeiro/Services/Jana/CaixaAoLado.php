<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Modules\Financeiro\Services\ContasDoDia;
use Modules\Financeiro\Services\FluxoCaixaService;
use Modules\Financeiro\Services\Recursos\ContasDaLoja;

/**
 * O caixa previsto ao lado da conversa da Jana, com a conta e a permissão de `/financeiro/fluxo`.
 *
 * Não é um registro: o número do endereço é quantos dias à frente (7 = a semana), de 7 a 30.
 */
final class CaixaAoLado implements FichaAoLado
{
    public function __construct(private readonly FluxoCaixaService $fluxo, private readonly ContasDoDia $contas) {}

    public function tipo(): string
    {
        return 'caixa';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        // O caixa soma a empresa inteira, como a tela do Fluxo: quem só vê a própria loja não o recebe (US-FIN-102).
        if (! $usuario->can('financeiro.dashboard.view') || ($usuario instanceof User && app(ContasDaLoja::class)->limitada($businessId, $usuario))) {
            return null;
        }
        $n = max(7, min(30, $id));
        $projecao = $this->fluxo->projetar($businessId, $n);
        $dias = array_values(array_filter($projecao['dias'], fn (array $d) => ! $d['is_past']));
        $data = fn (array $d): string => Carbon::parse($d['data'])->format('d/m');
        $pior = collect($dias)->sortBy('saldo_acumulado')->first(); // empate: o primeiro dia
        $fim = end($dias);
        // Sem saldo em nenhuma conta, a projeção partiria de zero: mostra só o que entra e o que sai.
        $temSaldo = $projecao['tem_saldo'];

        // US-FIN-102: "quanto tenho a receber e a pagar?" é tudo o que está em aberto, não só o que vence no prazo.
        $aberto = $this->contas->ver($businessId, now()->toDateString(), $usuario instanceof User ? $usuario : null);
        $dizer = fn (array $a): string => Ficha::reais($a['total']).($a['atrasado'] > 0 ? ', sendo '.Ficha::reais($a['atrasado']).' em atraso' : '');

        return new Ficha(
            caminho: 'Finanças › Fluxo de caixa',
            titulo: $n === 7 ? 'Caixa da semana' : "Caixa dos próximos {$n} dias",
            campos: Ficha::campos([
                ['saldo', 'Saldo nas contas', $temSaldo ? Ficha::reais($projecao['saldo_hoje']) : 'Nenhuma conta com saldo informado'],
                ['entra', "Entra até {$data($fim)}", Ficha::reais(array_sum(array_column($dias, 'entradas')))],
                ['sai', "Sai até {$data($fim)}", Ficha::reais(array_sum(array_column($dias, 'saidas')))],
                ['pior_dia', 'Dia mais apertado', $temSaldo ? $data($pior).', com '.Ficha::reais($pior['saldo_acumulado']) : ''],
                ['fim', "Saldo em {$data($fim)}", $temSaldo ? Ficha::reais($fim['saldo_acumulado']) : ''],
                ['a_receber', 'Total a receber em aberto', $dizer($aberto['receber'])],
                ['a_pagar', 'Total a pagar em aberto', $dizer($aberto['pagar'])],
            ]),
            href: '/financeiro/fluxo',
            rotuloDoLink: 'Abrir em Fluxo de caixa',
            serie: $temSaldo ? array_map(fn (array $d) => ['rotulo' => $data($d), 'valor' => $d['saldo_acumulado']], $dias) : [],
        );
    }
}
