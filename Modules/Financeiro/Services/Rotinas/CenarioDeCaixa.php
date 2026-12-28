<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\FluxoCaixaService;

/**
 * E se: o caixa dos próximos dias com atraso, venda menor ou um gasto a mais (US-FIN-101). Parte do mesmo fluxo da tela de
 * Fluxo de caixa e explica o resultado em português, com regra fixa: não usa IA nem gasta crédito.
 */
final class CenarioDeCaixa extends Consulta
{
    public function chave(): string
    {
        return 'cenarios';
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'dias', 'rotulo' => 'Quantos dias à frente', 'tipo' => 'numero', 'padrao' => 30, 'obrigatorio' => true],
            ['nome' => 'atraso', 'rotulo' => 'Os clientes atrasam quantos dias', 'tipo' => 'numero', 'padrao' => $this->atrasoMedio($biz), 'dica' => 'Já vem com o atraso médio dos seus recebimentos dos últimos seis meses.'],
            ['nome' => 'nao_pagam', 'rotulo' => 'Quanto não será pago (%)', 'tipo' => 'numero', 'padrao' => 0],
            ['nome' => 'gasto', 'rotulo' => 'Gasto a mais', 'tipo' => 'valor', 'padrao' => 0],
            ['nome' => 'gasto_em', 'rotulo' => 'Dia do gasto a mais', 'tipo' => 'data'],
            ['nome' => 'minimo', 'rotulo' => 'Saldo mínimo que quer manter', 'tipo' => 'valor', 'padrao' => 0],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$dias, $atraso, $perda] = [(int) ($d['dias'] ?? 30), (int) ($d['atraso'] ?? 0), (float) ($d['nao_pagam'] ?? 0)];
        [$gasto, $minimo] = [self::centavos($d['gasto'] ?? 0), self::centavos($d['minimo'] ?? 0)];
        if ($dias < 1 || $dias > 180 || $atraso < 0 || $atraso > 180 || $perda < 0 || $perda > 100 || $gasto < 0) {
            throw new \DomainException('Use de 1 a 180 dias, atraso de 0 a 180 e percentual de 0 a 100.');
        }
        $gastoEm = $gasto > 0 ? self::data($d, 'gasto_em')->toDateString() : null;
        $hoje = now()->startOfDay();
        $fluxo = collect(app(FluxoCaixaService::class)->projetar($biz, $dias)['dias'])->filter(fn (array $x) => $x['data'] >= $hoje->toDateString())->keyBy('data');
        $inicio = self::centavos($fluxo->first()['saldo_acumulado'] ?? 0) - self::centavos($fluxo->first()['liquido'] ?? 0);
        $chega = []; // entradas de cada dia, adiadas e descontadas do que não será pago
        foreach ($fluxo as $data => $x) {
            $quando = \Carbon\CarbonImmutable::parse($data)->addDays($atraso)->toDateString();
            $chega[$quando] = ($chega[$quando] ?? 0) + (int) round(self::centavos($x['entradas']) * (100 - $perda) / 100);
        }
        [$normal, $cenario] = [$inicio, $inicio];
        $linhas = [];
        $pior = ['saldo' => $inicio, 'data' => $hoje->toDateString()];
        $abaixo = null;
        for ($i = 0; $i <= $dias; $i++) {
            $data = $hoje->copy()->addDays($i)->toDateString();
            $x = $fluxo[$data] ?? null;
            [$entra, $sai] = [self::centavos($x['entradas'] ?? 0), self::centavos($x['saidas'] ?? 0)];
            $entra2 = $chega[$data] ?? 0;
            $sai2 = $sai + ($gastoEm === $data ? $gasto : 0);
            $normal += $entra - $sai;
            $cenario += $entra2 - $sai2;
            if ($cenario < $pior['saldo']) {
                $pior = ['saldo' => $cenario, 'data' => $data];
            }
            $abaixo ??= $cenario < $minimo ? $data : null;
            if ($entra + $sai + $entra2 + $sai2 !== 0 || $i === $dias) {
                $linhas[] = [self::dia($data), self::reais($normal), self::reais($entra2), self::reais($sai2), self::reais($cenario)];
            }
        }
        $explica = $abaixo === null
            ? 'Neste cenário o caixa não desce do mínimo de '.self::reais($minimo).'. O menor saldo é '.self::reais($pior['saldo']).', em '.self::dia($pior['data']).'.'
            : 'Neste cenário o caixa fica abaixo do mínimo de '.self::reais($minimo).' a partir de '.self::dia($abaixo).'. O pior dia é '.self::dia($pior['data']).', com '.self::reais($pior['saldo'])
                .': faltam '.self::reais($minimo - $pior['saldo']).'. Antecipar recebimentos ou adiar pagamentos até esse dia resolve.';

        return $this->quadro(['Dia', 'Sem mudança', 'Entra no cenário', 'Sai no cenário', 'Saldo no cenário'], $linhas,
            [['Saldo de hoje', self::reais($inicio)], ['Saldo no fim, sem mudança', self::reais($normal)], ['Saldo no fim, no cenário', self::reais($cenario)], ['Pior dia', self::dia($pior['data']).' com '.self::reais($pior['saldo'])]], [$explica]);
    }

    /** Dias entre o vencimento e o recebimento, em média pelo valor, nos últimos seis meses. Quem paga antes conta como em dia. */
    private function atrasoMedio(int $biz): int
    {
        return (int) round((float) $this->dinheiro($biz, now()->subMonthsNoOverflow(6)->toDateString(), now()->toDateString())->where('t.tipo', 'receber')->where('b.valor_baixa', '>', 0)->whereNull('b.estorno_de_id')
            ->selectRaw('SUM(GREATEST(0, DATEDIFF(b.data_baixa, t.vencimento)) * b.valor_baixa) / NULLIF(SUM(b.valor_baixa), 0) AS media')->value('media'));
    }
}
