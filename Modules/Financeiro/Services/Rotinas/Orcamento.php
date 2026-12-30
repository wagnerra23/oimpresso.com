<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\AgrupamentoDeTitulos;

/** Orçamento por conta do plano: grava o previsto e mostra ao lado o que já foi lançado no mês, a base da DRE (US-FIN-100). */
final class Orcamento extends Rotina
{
    public function chave(): string
    {
        return 'orcamento';
    }

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'mes', 'rotulo' => 'Mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->format('Y-m')],
            ['nome' => 'repetir', 'rotulo' => 'Repetir por quantos meses', 'tipo' => 'numero', 'padrao' => 1],
            ['nome' => 'previsto', 'rotulo' => 'Previsto por conta (deixe em branco o que não muda)', 'tipo' => 'pares', 'opcoes' => $this->opcoesDePlanos($biz, ['receita', 'despesa', 'custo'])],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$mes, , $novos] = $this->conta($biz, $d);
        $planos = DB::table('fin_planos_conta')->where('business_id', $biz)->whereIn('tipo', ['receita', 'despesa', 'custo'])->orderBy('codigo')->get(['id', 'codigo', 'nome', 'tipo'])->keyBy('id');
        $previsto = $novos + DB::table('fin_orcamentos')->where('business_id', $biz)->where('mes', $mes)->pluck('valor', 'plano_conta_id')->map(fn ($v) => self::centavos($v))->all();
        $real = DB::table('fin_titulos')->where('business_id', $biz)->where('competencia_mes', $mes)->where('status', '!=', 'cancelado')->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('origem_chave')->orWhere('origem_chave', 'not like', AgrupamentoDeTitulos::PREFIXO_CHAVE.'%'))
            ->groupBy('plano_conta_id')->selectRaw("plano_conta_id, SUM(IF(tipo = 'receber', valor_total, -valor_total)) AS soma")->pluck('soma', 'plano_conta_id');
        $linhas = [];
        $soma = ['receita' => [0, 0], 'gasto' => [0, 0]];
        foreach ($planos as $id => $p) {
            $lado = $p->tipo === 'receita' ? 'receita' : 'gasto';
            $r = self::centavos($real[$id] ?? 0) * ($lado === 'receita' ? 1 : -1);
            $pv = $previsto[$id] ?? 0;
            if ($r === 0 && $pv === 0) {
                continue;
            }
            $soma[$lado][0] += $pv;
            $soma[$lado][1] += $r;
            $passou = $lado === 'gasto' && $pv > 0 && $r > $pv;
            $linhas[] = ["{$p->codigo} {$p->nome}", $pv > 0 ? self::reais($pv) : 'Sem previsão', self::reais($r), self::reais($r - $pv).($passou ? ' (passou)' : '')];
        }

        return $this->quadro(['Conta', 'Previsto', 'Realizado', 'Diferença'], $linhas, [
            ['Receitas: previsto', self::reais($soma['receita'][0])], ['Receitas: realizado', self::reais($soma['receita'][1])],
            ['Gastos: previsto', self::reais($soma['gasto'][0])], ['Gastos: realizado', self::reais($soma['gasto'][1])]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$mes, $vezes, $novos] = $this->conta($biz, $d);
        if ($novos === []) {
            throw new \DomainException('Preencha o previsto de ao menos uma conta.');
        }
        $linhas = [];
        for ($i = 0; $i < $vezes; $i++) {
            $m = \Carbon\CarbonImmutable::parse($mes.'-01')->addMonthsNoOverflow($i)->format('Y-m');
            foreach ($novos as $plano => $c) {
                $linhas[] = ['business_id' => $biz, 'mes' => $m, 'plano_conta_id' => $plano, 'valor' => $c / 100, 'user_id' => $quem->id, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::table('fin_orcamentos')->upsert($linhas, ['business_id', 'mes', 'plano_conta_id'], ['valor', 'user_id', 'updated_at']);

        return "Orçamento de {$mes} gravado: ".count($novos).' conta(s)'.($vezes > 1 ? ", por {$vezes} meses" : '').'.';
    }

    /** @return array{0: string, 1: int, 2: array<int, int>} plano => centavos */
    private function conta(int $biz, array $d): array
    {
        $mes = (string) ($d['mes'] ?? '');
        $vezes = (int) ($d['repetir'] ?? 1);
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) || $vezes < 1 || $vezes > 24) {
            throw new \DomainException('Escolha o mês e de 1 a 24 repetições.');
        }
        $novos = [];
        foreach ((array) ($d['previsto'] ?? []) as $plano => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $c = self::centavos($v);
            $c >= 0 || throw new \DomainException('O previsto não pode ser negativo.');
            $novos[(int) $this->planoDaEmpresa($biz, $plano)] = $c;
        }

        return [$mes, $vezes, $novos];
    }
}
