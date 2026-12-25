<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Números da gestão para planilha e ferramenta de BI, por um acesso próprio, só leitura.
 *
 * Cada acesso tem nome, validade e só os conjuntos escolhidos, e pode ser cortado a qualquer hora. A
 * chave aparece uma vez, na criação; no banco fica só o resumo dela. Salário, ponto e ficha de pessoa
 * não saem por aqui.
 *
 * Tier 0 (ADR 0093): a empresa vem do acesso, nunca do pedido.
 */
final class DadosParaFora
{
    public const CONJUNTOS = [
        'vendas' => 'Vendas por dia e loja', 'lucro_por_cliente' => 'Lucro por cliente e mês', 'metas' => 'Metas da empresa, da loja e do setor',
    ];

    /** Quantos meses para trás o arquivo pode ir de uma vez. */
    public const MESES = 24;

    public function __construct(private readonly LucroPorCliente $lucro, private readonly FuncoesDaGestao $funcoes)
    {
    }

    public function acessos(int $biz): Collection
    {
        return DB::table('gestao_acessos_dados')->where('business_id', $biz)->whereNull('cortado_em')->orderByDesc('id')->get(['id', 'nome', 'conjuntos', 'expira_em', 'usado_em'])
            ->map(fn ($a) => ['id' => $a->id, 'nome' => $a->nome, 'conjuntos' => json_decode($a->conjuntos, true), 'expira_em' => $a->expira_em, 'usado_em' => $a->usado_em]);
    }

    /** @param list<string> $conjuntos @return string a chave, que não volta a aparecer */
    public function criar(int $biz, int $quem, string $nome, array $conjuntos, int $dias): string
    {
        $conjuntos = array_values(array_intersect(array_keys(self::CONJUNTOS), $conjuntos));
        if ($conjuntos === []) {
            throw new DomainException('Escolha o que este acesso pode ler.');
        }
        $chave = Str::random(48);
        DB::table('gestao_acessos_dados')->insert(['business_id' => $biz, 'nome' => $nome, 'conjuntos' => json_encode($conjuntos), 'chave_resumo' => hash('sha256', $chave),
            'expira_em' => CarbonImmutable::today()->addDays($dias)->toDateString(), 'criado_por' => $quem, 'created_at' => now(), 'updated_at' => now()]);

        return $chave;
    }

    public function cortar(int $biz, int $id): void
    {
        DB::table('gestao_acessos_dados')->where('business_id', $biz)->where('id', $id)->whereNull('cortado_em')->update(['cortado_em' => now(), 'updated_at' => now()]);
    }

    /** Empresa da chave para aquele conjunto; null = não existe, venceu, foi cortada, não inclui ou a função está desligada. */
    public function empresaDaChave(string $chave, string $conjunto): ?int
    {
        // SUPERADMIN: sem login, a empresa é a do acesso; a chave de 48 letras é a prova.
        $a = $chave === '' ? null : DB::table('gestao_acessos_dados')->where('chave_resumo', hash('sha256', $chave))->whereNull('cortado_em')->where('expira_em', '>=', CarbonImmutable::today()->toDateString())->first();
        if (! $a || ! in_array($conjunto, (array) json_decode($a->conjuntos, true), true) || ! $this->funcoes->ligada((int) $a->business_id, 'dados')) {
            return null;
        }
        DB::table('gestao_acessos_dados')->where('business_id', $a->business_id)->where('id', $a->id)->update(['usado_em' => now()]);

        return (int) $a->business_id;
    }

    public function planilha(int $biz, string $conjunto, CarbonImmutable $de, CarbonImmutable $ate): string
    {
        $de = $de->max($ate->subMonthsNoOverflow(self::MESES)->startOfMonth());

        return match ($conjunto) {
            // Líquido de devolução, no dia em que ela aconteceu: soma igual ao "Vendas" do painel.
            'vendas' => Planilha::csv(['Dia', 'Loja', 'Vendas', 'Vendido'], DB::table('transactions as t')->leftJoin('business_locations as l', fn ($j) => $j->on('l.id', '=', 't.location_id')->where('l.business_id', $biz))
                ->where('t.business_id', $biz)->whereIn('t.type', ['sell', 'sell_return'])->where('t.status', 'final')->whereRaw(\App\Transaction::sqlSemBonificacao('t.sub_type'))->whereBetween('t.transaction_date', [$de->startOfDay(), $ate->endOfDay()])
                ->selectRaw("DATE(t.transaction_date) dia, l.name loja, SUM(t.type = 'sell') n, SUM(IF(t.type = 'sell', t.final_total, -t.final_total)) total")->groupByRaw('DATE(t.transaction_date), l.name')->orderByRaw('1, 2')->get()
                ->map(fn ($v) => [$v->dia, $v->loja, (int) $v->n, (float) $v->total])),
            'lucro_por_cliente' => Planilha::csv(['Mês', 'Cliente', 'Receita', 'Lucro'], $this->meses($de, $ate)->flatMap(fn ($m) => array_map(
                fn ($c) => [$m->format('Y-m'), $c['nome'], (float) $c['receita'], (float) $c['lucro']],
                $this->lucro->noPeriodo($biz, $m->max($de), $m->endOfMonth()->min($ate))['clientes']
            ))),
            'metas' => Planilha::csv(['Mês', 'Escopo', 'Meta', 'Alvo', 'Realizado'], DB::table('gestao_metas')->where('business_id', $biz)->where('escopo', '!=', 'pessoa')
                ->whereBetween('mes', [$de->startOfMonth()->toDateString(), $ate->toDateString()])->orderBy('mes')->orderBy('id')->get()
                ->map(fn ($m) => [substr((string) $m->mes, 0, 7), $m->escopo, $m->titulo, (float) $m->alvo, app(Metas::class)->realizadoDe($m)])),
            default => throw new DomainException('Conjunto de dados desconhecido.'),
        };
    }

    /** @return Collection<int, CarbonImmutable> */
    private function meses(CarbonImmutable $de, CarbonImmutable $ate): Collection
    {
        $r = collect();
        for ($m = $de->startOfMonth(); $m->lte($ate); $m = $m->addMonth()) {
            $r->push($m);
        }

        return $r;
    }
}
