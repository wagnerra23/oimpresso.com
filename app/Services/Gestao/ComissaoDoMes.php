<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\Domain\Devolucao\Services\AbatimentoNaComissao;
use App\Services\Sells\RegrasDeComissao;
use App\Transaction;
use App\Utils\TransactionUtil;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Comissão do mês por pessoa, venda a venda, e o fechamento dela.
 *
 * A base segue a escolha da empresa (venda feita no mês ou dinheiro recebido no mês) e as regras de
 * `RegrasDeComissao`. Cada linha é arredondada a 2 casas e o total é a soma das linhas: o que a tela
 * lista fecha no centavo com o que é pago.
 *
 * Percentual da pessoa: o do cadastro dela, ou o da faixa que a base do mês alcançou. Com
 * `comissao_por_regra` ligada, a regra do produto ou da categoria vence na linha.
 *
 * Além de quem vendeu: o responsável do setor (`papel` gerente) ganha sobre a base da equipe, e o
 * parceiro (`papel` parceiro) sobre a venda dos clientes que trouxe.
 *
 * Fechar grava as linhas e gera uma conta a pagar por pessoa, uma vez só. Depois disso o mês não
 * muda. O que mudou nele depois (devolução, venda aumentada, lançada ou baixada tarde, mensalidade
 * devolvida) entra como acerto no primeiro mês aberto de cada um que ganhou: quem vendeu, o
 * responsável do setor e o parceiro. Correção entra como ajuste, com motivo.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class ComissaoDoMes
{
    public function __construct(
        private readonly RegrasDeComissao $regras,
        private readonly FuncoesDaGestao $funcoes,
        private readonly TransactionUtil $transactionUtil,
    ) {
    }

    /**
     * @return array{mes:string, base:string, fechado:bool, pessoas:list<array<string,mixed>>, total:float}
     */
    public function doMes(int $biz, CarbonImmutable $mes, ?int $soUsuario = null): array
    {
        $mes = $mes->startOfMonth();
        $fechados = DB::table('gestao_comissao_fechamentos')->where('business_id', $biz)->where('mes', $mes->toDateString())->get()->keyBy('user_id');
        $linhas = $this->linhasEmAberto($biz, $mes)->reject(fn ($l) => $fechados->has($l['user_id']));
        if ($fechados->isNotEmpty()) {
            $linhas = $linhas->concat(DB::table('gestao_comissao_linhas')->where('business_id', $biz)->whereIn('fechamento_id', $fechados->pluck('id'))->orderBy('id')->get()
                ->map(fn ($l) => ['user_id' => (int) $l->user_id, 'venda_id' => $l->venda_id ? (int) $l->venda_id : null, 'tipo' => $l->tipo, 'descricao' => $l->descricao,
                    'papel' => $l->papel, 'de_user_id' => $l->de_user_id, 'fatura_id' => $l->fatura_id, 'de_mes' => $l->de_mes,
                    'base' => (float) $l->base, 'percentual' => $l->percentual !== null ? (float) $l->percentual : null, 'comissao' => (float) $l->comissao]));
        }
        if ($soUsuario !== null) {
            $linhas = $linhas->where('user_id', $soUsuario);
        }

        $nomes = $this->nomes($biz, $linhas->pluck('user_id')->unique()->all());
        $vendas = DB::table('transactions')->where('business_id', $biz)->whereIn('id', $linhas->pluck('venda_id')->filter()->unique()->all())
            ->get(['id', 'invoice_no', 'transaction_date'])->keyBy('id');

        $pessoas = $linhas->groupBy('user_id')->map(function (Collection $da, $userId) use ($nomes, $fechados, $vendas) {
            $f = $fechados->get($userId);

            return [
                'user_id' => (int) $userId,
                'nome' => $nomes[$userId] ?? "Pessoa {$userId}",
                'base' => round((float) $da->where('tipo', 'venda')->sum('base'), 2),
                'total' => round((float) $da->sum('comissao'), 2),
                'fechado' => $f !== null,
                'conta_id' => $f?->transaction_id ? (int) $f->transaction_id : null,
                'linhas' => $da->map(fn ($l) => $l + [
                    'numero' => $l['venda_id'] ? (string) ($vendas[$l['venda_id']]->invoice_no ?? $l['venda_id']) : null,
                    'data' => $l['venda_id'] ? substr((string) ($vendas[$l['venda_id']]->transaction_date ?? ''), 0, 10) : null,
                ])->values()->all(),
            ];
        })->sortBy([['total', 'desc'], ['nome', 'asc']])->values();

        return [
            'mes' => $mes->format('Y-m'),
            'base' => $this->porRecebimento($biz) ? 'recebido' : 'vendido',
            'fechado' => $pessoas->isNotEmpty() && $pessoas->every(fn ($p) => $p['fechado']),
            'pessoas' => $pessoas->all(),
            'total' => round((float) $pessoas->sum('total'), 2),
        ];
    }

    /**
     * Fecha o mês de quem ainda não foi fechado e gera a conta a pagar de cada um.
     *
     * @return int quantas pessoas foram fechadas agora
     */
    public function fechar(int $biz, CarbonImmutable $mes, int $quem): int
    {
        $mes = $mes->startOfMonth();
        if ($mes->endOfMonth()->isFuture()) {
            throw new DomainException('O mês ainda não terminou.');
        }
        if (DB::table('gestao_comissao_ajustes')->where('business_id', $biz)->where('mes', $mes->toDateString())->where('situacao', 'pedido')->exists()) {
            throw new DomainException('Há contestação sem resposta neste mês. Responda antes de fechar.');
        }

        return DB::transaction(function () use ($biz, $mes, $quem) {
            // Trava a empresa: dois cliques em "Fechar" não geram duas contas a pagar.
            DB::table('business')->where('id', $biz)->lockForUpdate()->first(['id']);
            $fechados = 0;
            // As regras do fechamento ficam gravadas: mudar a regra depois não mexe no que já foi pago.
            $regras = json_encode(['regras' => $this->regras->daEmpresa($biz), 'recebido' => $this->porRecebimento($biz)]);
            foreach ($this->doMes($biz, $mes)['pessoas'] as $p) {
                if ($p['fechado'] || $p['linhas'] === []) {
                    continue;
                }
                $ajustes = round((float) collect($p['linhas'])->whereIn('tipo', ['ajuste', 'acerto', 'atrasada'])->sum('comissao'), 2);
                $id = DB::table('gestao_comissao_fechamentos')->insertGetId([
                    'business_id' => $biz, 'user_id' => $p['user_id'], 'mes' => $mes->toDateString(), 'base' => $p['base'], 'regras' => $regras,
                    'comissao' => round($p['total'] - $ajustes, 2), 'ajustes' => $ajustes, 'total' => $p['total'],
                    'fechado_por' => $quem, 'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach (array_chunk($p['linhas'], 200) as $lote) {
                    DB::table('gestao_comissao_linhas')->insert(array_map(fn ($l) => [
                        'business_id' => $biz, 'fechamento_id' => $id, 'user_id' => $p['user_id'], 'venda_id' => $l['venda_id'], 'tipo' => $l['tipo'],
                        'papel' => $l['papel'] ?? null, 'de_user_id' => $l['de_user_id'] ?? null, 'fatura_id' => $l['fatura_id'] ?? null, 'de_mes' => $l['de_mes'] ?? null,
                        'descricao' => $l['descricao'] !== null ? mb_substr($l['descricao'], 0, 191) : null, 'base' => $l['base'], 'percentual' => $l['percentual'], 'comissao' => $l['comissao'],
                        'created_at' => now(), 'updated_at' => now(),
                    ], $lote));
                }
                // Total negativo (devolução maior que a comissão) não vira conta: fica no saldo do mês seguinte.
                if ($p['total'] > 0) {
                    DB::table('gestao_comissao_fechamentos')->where('id', $id)->update(['transaction_id' => $this->contaAPagar($biz, $mes, $p, $quem)]);
                }
                $fechados++;
            }

            return $fechados;
        });
    }

    /** Correção com motivo. Em mês já fechado, entra no primeiro mês aberto da pessoa. */
    public function ajustar(int $biz, int $userId, CarbonImmutable $mes, float $valor, string $motivo, int $quem): void
    {
        $this->exigirPessoa($biz, $userId);
        DB::table('gestao_comissao_ajustes')->insert([
            'business_id' => $biz, 'user_id' => $userId, 'mes' => $this->mesAberto($biz, $userId, $mes)->toDateString(), 'valor' => round($valor, 2),
            'motivo' => $motivo, 'situacao' => 'aceito', 'criado_por' => $quem, 'decidido_por' => $quem, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A pessoa contesta a própria comissão; quem decide aceita com um valor ou recusa com motivo. */
    public function contestar(int $biz, int $userId, CarbonImmutable $mes, string $motivo): int
    {
        $this->exigirPessoa($biz, $userId);

        return DB::table('gestao_comissao_ajustes')->insertGetId([
            'business_id' => $biz, 'user_id' => $userId, 'mes' => $this->mesAberto($biz, $userId, $mes)->toDateString(), 'valor' => null,
            'motivo' => $motivo, 'situacao' => 'pedido', 'criado_por' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function responder(int $biz, int $ajusteId, bool $aceita, ?float $valor, string $resposta, int $quem): void
    {
        $a = DB::table('gestao_comissao_ajustes')->where('business_id', $biz)->where('id', $ajusteId)->where('situacao', 'pedido')->first();
        if (! $a) {
            throw new DomainException('Esta contestação já foi respondida.');
        }
        if ((int) $a->user_id === $quem) {
            throw new DomainException('Outra pessoa precisa responder a sua contestação.');
        }
        if ($aceita && ! $valor) {
            throw new DomainException('Informe o valor do ajuste.');
        }
        DB::table('gestao_comissao_ajustes')->where('id', $ajusteId)->update([
            'situacao' => $aceita ? 'aceito' : 'recusado', 'valor' => $aceita ? round((float) $valor, 2) : null,
            'resposta' => $resposta, 'decidido_por' => $quem, 'updated_at' => now(),
        ]);
    }

    // ---- conta ----------------------------------------------------------------------------------

    /** Todas as linhas do mês ainda não fechado: vendas, equipe, parceiro, mensalidade, acertos e ajustes. */
    private function linhasEmAberto(int $biz, CarbonImmutable $mes): Collection
    {
        $vendas = $this->basesPorVenda($biz, $mes, $this->regras->daEmpresa($biz), $this->porRecebimento($biz));

        return $this->linhasDasVendas($biz, $vendas)
            ->concat($this->funcoes->ligada($biz, 'comissao_por_regra') ? $this->daMensalidade($biz, $mes) : [])
            ->concat($this->mudouDepoisDeFechar($biz, $mes))
            ->concat($this->saldoNegativo($biz, $mes))
            ->concat(DB::table('gestao_comissao_ajustes')->where('business_id', $biz)->where('mes', $mes->toDateString())->where('situacao', 'aceito')->orderBy('id')->get()
                ->map(fn ($a) => ['user_id' => (int) $a->user_id, 'venda_id' => null, 'tipo' => 'ajuste', 'descricao' => $a->motivo, 'base' => 0.0, 'percentual' => null, 'comissao' => round((float) $a->valor, 2)]))
            ->values();
    }

    /**
     * O que estas vendas pagam a quem vendeu e, com `comissao_por_regra`, ao responsável e ao parceiro.
     *
     * @param array<int, float> $baseAntes base que a pessoa já tinha no mês, para achar a faixa dela
     */
    private function linhasDasVendas(int $biz, array $vendas, array $baseAntes = []): Collection
    {
        $porRegra = $this->funcoes->ligada($biz, 'comissao_por_regra');
        $pct = DB::table('users')->where('business_id', $biz)->pluck('cmmsn_percent', 'id');
        $catalogo = DB::table('commission_rules')->where('business_id', $biz)->where('ativo', 1)->get();

        $partes = [];
        foreach ($vendas as $v) {
            foreach ($this->basePorPessoa($v) as $userId => $b) {
                $partes[] = ['user_id' => $userId, 'venda' => $v, 'base' => $b];
            }
        }
        $basePorPessoa = collect($partes)->groupBy('user_id')->map(fn ($p, $u) => round((float) $p->sum('base') + ($baseAntes[$u] ?? 0), 2));
        $pctDe = fn (int $u): float => ($porRegra ? $this->percentualDaFaixa($biz, $u, (float) ($basePorPessoa[$u] ?? 0)) : null) ?? (float) ($pct[$u] ?? 0);

        $itens = $porRegra ? $this->itensDasVendas($biz, array_unique(array_column(array_column($partes, 'venda'), 'id'))) : collect();
        $linhas = collect();
        foreach ($partes as $p) {
            $percentual = $pctDe($p['user_id']);
            $comissao = $porRegra
                ? $this->comissaoPorItem($itens->get($p['venda']['id'], collect()), $catalogo, $p['user_id'], $p['base'], $percentual)
                : round($p['base'] * $percentual / 100, 2);
            if ($p['base'] == 0.0 && $comissao == 0.0) {
                continue;
            }
            $linhas->push(['user_id' => $p['user_id'], 'venda_id' => $p['venda']['id'], 'tipo' => 'venda', 'papel' => 'vendedor', 'descricao' => null, 'base' => $p['base'],
                'percentual' => $p['base'] != 0.0 ? round($comissao / $p['base'] * 100, 4) : null, 'comissao' => $comissao]);
        }

        return $porRegra ? $linhas->concat($this->daEquipe($biz, $catalogo, $partes))->concat($this->doParceiro($catalogo, $vendas)) : $linhas;
    }

    /** Base de cada pessoa na venda. A última parte leva a diferença do arredondamento. @return array<int, float> */
    private function basePorPessoa(array $venda): array
    {
        $resta = $venda['base'];
        $n = count($venda['partes']);
        $r = [];
        foreach ($venda['partes'] as $i => [$userId, $parte]) {
            $b = $i === $n - 1 ? round($resta, 2) : round($venda['base'] * $parte, 2);
            $resta -= $b;
            $r[$userId] = round(($r[$userId] ?? 0) + $b, 2);
        }

        return $r;
    }

    /**
     * Base de cada venda no mês: o vendido líquido, ou o dinheiro que entrou no mês.
     *
     * @return list<array{id:int, contact_id:?int, base:float, partes:list<array{0:int,1:float}>}>
     */
    private function basesPorVenda(int $biz, CarbonImmutable $mes, array $regras, bool $recebido): array
    {
        $periodo = [$mes->startOfMonth()->toDateString(), $mes->endOfMonth()->toDateString()];
        $q = DB::table('transactions as t')->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final');

        if ($recebido) {
            $bases = $q->join('transaction_payments as tp', 'tp.transaction_id', '=', 't.id')
                ->whereBetween(DB::raw('DATE(tp.paid_on)'), $periodo)
                ->groupBy('t.id', 't.contact_id')
                ->selectRaw('t.id, t.contact_id, SUM(IF(tp.is_return = 0, tp.amount, tp.amount * -1)) as base')->get()->keyBy('id');
            // US-FIN-096: o recebido direto no Financeiro entra; o devolvido ao cliente sai. A mesma conta do relatório.
            $aMais = $this->transactionUtil->recebidoAMaisPorVenda($biz, fn () => null, $periodo);
            $contatos = DB::table('transactions')->where('business_id', $biz)->whereIn('id', array_keys($aMais))->pluck('contact_id', 'id');
            foreach ($aMais as $id => $valor) {
                $bases[$id] = (object) ['id' => $id, 'contact_id' => $contatos[$id] ?? null, 'base' => (float) ($bases[$id]->base ?? 0) + $valor];
            }
            $bases = $bases->sortKeys()->values();
        } else {
            $fator = $regras['sem_desconto'] ? ' * ' . RegrasDeComissao::fatorDoDesconto('t') : '';
            $bases = $q->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')
                ->whereBetween(DB::raw('DATE(t.transaction_date)'), $periodo)
                ->groupBy('t.id', 't.contact_id')
                ->selectRaw('t.id, t.contact_id, SUM(((l.quantity - l.quantity_returned) * l.unit_price - ' . AbatimentoNaComissao::porLinha('l', 't') . "){$fator}) as base")->get();
        }

        $quem = DB::query()->fromSub(RegrasDeComissao::partes($biz, $regras['divide']), 'pt')
            ->whereIn('pt.venda_id', $bases->pluck('id'))->orderBy('pt.pessoa_id')->get()->groupBy('venda_id');

        return $bases->filter(fn ($b) => $quem->has($b->id))->map(fn ($b) => [
            'id' => (int) $b->id, 'contact_id' => $b->contact_id ? (int) $b->contact_id : null, 'base' => round((float) $b->base, 2),
            'partes' => $quem[$b->id]->map(fn ($p) => [(int) $p->pessoa_id, (float) $p->parte])->values()->all(),
        ])->values()->all();
    }

    /** Percentual da maior faixa alcançada; faixa da pessoa vence a de todos. Sem faixa, null. */
    private function percentualDaFaixa(int $biz, int $userId, float $base): ?float
    {
        $f = DB::table('gestao_comissao_faixas')->where('business_id', $biz)
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhereNull('user_id'))
            ->where('a_partir_de', '<=', $base)
            ->orderByRaw('user_id IS NULL')->orderByDesc('a_partir_de')->first();

        return $f ? (float) $f->percentual : null;
    }

    private function itensDasVendas(int $biz, array $vendas): Collection
    {
        return DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('p.business_id', $biz)->whereIn('l.transaction_id', $vendas)->whereNull('l.parent_sell_line_id')
            ->orderBy('l.id')
            ->get(['l.transaction_id', 'l.product_id', 'p.category_id', 'l.quantity', 'l.quantity_returned', 'l.unit_price'])
            ->groupBy('transaction_id');
    }

    /** Rateia a base da pessoa pelos itens e aplica a regra de cada item; sem regra, o percentual dela. */
    private function comissaoPorItem(Collection $itens, Collection $catalogo, int $userId, float $base, float $percentual): float
    {
        $valor = fn ($i) => ((float) $i->quantity - (float) $i->quantity_returned) * (float) $i->unit_price;
        $cheia = (float) $itens->sum($valor);
        if ($cheia <= 0) {
            return round($base * $percentual / 100, 2);
        }
        $fracao = $base / $cheia; // parte da pessoa, desconto e quanto já foi recebido
        $soma = 0.0;
        foreach ($itens as $i) {
            $r = $this->regraDoItem($catalogo, $userId, (int) $i->product_id, $i->category_id ? (int) $i->category_id : null);
            $soma += match (true) {
                $r === null => $valor($i) * $fracao * $percentual / 100,
                $r->tipo === 'valor' => ((float) $i->quantity - (float) $i->quantity_returned) * $fracao * (float) $r->valor,
                default => $valor($i) * $fracao * (float) $r->valor / 100,
            };
        }

        return round($soma, 2);
    }

    /** Produto vence categoria, que vence a regra geral; no mesmo escopo, a da pessoa vence a de todos. */
    private function regraDoItem(Collection $catalogo, int $userId, int $produto, ?int $categoria): ?object
    {
        return $catalogo
            ->filter(fn ($r) => $r->papel === 'vendedor' && ($r->user_id === null || (int) $r->user_id === $userId) && match ($r->escopo) {
                'produto' => (int) $r->product_id === $produto,
                'categoria' => $categoria !== null && (int) $r->category_id === $categoria,
                default => true,
            })
            ->sortByDesc(fn ($r) => [['produto' => 3, 'categoria' => 2][$r->escopo] ?? 1, $r->user_id !== null ? 1 : 0, (int) $r->id])
            ->first();
    }

    /** O responsável do setor ganha sobre cada venda da equipe dele (não sobre a própria). */
    private function daEquipe(int $biz, Collection $catalogo, array $partes): Collection
    {
        $gerentes = $catalogo->where('papel', 'gerente')->whereNotNull('user_id')->keyBy('user_id');
        if ($gerentes->isEmpty()) {
            return collect();
        }
        $de = DB::table('gestao_setor_responsaveis as s')->join('users as u', 'u.essentials_department_id', '=', 's.setor_id')
            ->where('s.business_id', $biz)->where('u.business_id', $biz)->whereIn('s.user_id', $gerentes->keys())->whereColumn('u.id', '!=', 's.user_id')
            ->pluck('s.user_id', 'u.id');

        return collect($partes)->filter(fn ($p) => isset($de[$p['user_id']]))->map(function ($p) use ($de, $gerentes) {
            $pct = (float) $gerentes[$de[$p['user_id']]]->valor;

            return ['user_id' => (int) $de[$p['user_id']], 'venda_id' => $p['venda']['id'], 'tipo' => 'equipe', 'papel' => 'gerente', 'de_user_id' => $p['user_id'], 'descricao' => 'Venda da equipe',
                'base' => $p['base'], 'percentual' => $pct, 'comissao' => round($p['base'] * $pct / 100, 2)];
        })->filter(fn ($l) => $l['base'] != 0.0)->values();
    }

    /** O parceiro ganha sobre a venda inteira dos clientes que trouxe. */
    private function doParceiro(Collection $catalogo, array $vendas): Collection
    {
        $parceiros = $catalogo->where('papel', 'parceiro')->whereNotNull('user_id')->whereNotNull('contact_id')->groupBy('contact_id');

        return collect($vendas)->flatMap(fn ($v) => $parceiros->get($v['contact_id'], collect())->map(fn ($r) => [
            'user_id' => (int) $r->user_id, 'venda_id' => $v['id'], 'tipo' => 'parceiro', 'papel' => 'parceiro', 'descricao' => 'Cliente indicado', 'base' => $v['base'],
            'percentual' => (float) $r->valor, 'comissao' => round($v['base'] * (float) $r->valor / 100, 2),
        ]))->filter(fn ($l) => $l['comissao'] != 0.0)->values();
    }

    /** Mensalidade paga no mês: ganha quem tem regra para aquele cliente, enquanto o cliente pagar. */
    private function daMensalidade(int $biz, CarbonImmutable $mes, ?string $regraAte = null): Collection
    {
        $regras = DB::table('commission_rules')->where('business_id', $biz)->where('ativo', 1)->where('papel', 'parceiro')->whereNotNull('user_id')->whereNotNull('contact_id')
            ->when($regraAte !== null, fn ($q) => $q->where('created_at', '<=', $regraAte))->get()->groupBy('contact_id');
        if ($regras->isEmpty()) {
            return collect();
        }

        return DB::table('rb_invoices')->where('business_id', $biz)->whereNull('deleted_at')->where('status', 'paid')->whereIn('contact_id', $regras->keys())
            ->whereBetween('pago_em', [$mes->startOfMonth(), $mes->endOfMonth()])->orderBy('id')->get(['id', 'contact_id', 'numero_documento', 'valor'])
            ->flatMap(fn ($f) => $regras[$f->contact_id]->map(fn ($r) => [
                'user_id' => (int) $r->user_id, 'venda_id' => null, 'fatura_id' => (int) $f->id, 'tipo' => 'mensalidade', 'papel' => 'mensalidade', 'descricao' => "Mensalidade {$f->numero_documento}", 'base' => round((float) $f->valor, 2),
                'percentual' => (float) $r->valor, 'comissao' => round((float) $f->valor * (float) $r->valor / 100, 2),
            ]))->values();
    }

    /**
     * O que mudou num mês depois de fechado. Refaz a conta daquele mês com as regras gravadas no
     * fechamento e compara, venda a venda e pessoa a pessoa, com o que já foi pago por ele:
     *
     * - base diferente (devolução, cancelamento, venda aumentada, pagamento corrigido, mensalidade
     *   devolvida): paga ou desconta a diferença com o percentual que foi pago;
     * - venda ou mensalidade que não estava lá (lançada ou baixada depois): paga pela regra, com a
     *   faixa que a pessoa alcança somando a base já fechada.
     *
     * Cada pessoa recebe o acerto no primeiro mês aberto dela, uma vez: a linha guarda de que mês é.
     */
    private function mudouDepoisDeFechar(int $biz, CarbonImmutable $mes): Collection
    {
        $fechamentos = DB::table('gestao_comissao_fechamentos')->where('business_id', $biz)->where('mes', '>=', $mes->subYear()->toDateString())->get();
        $fechado = $fechamentos->map(fn ($f) => "{$f->user_id}|{$f->mes}")->flip();
        $linhas = collect();
        foreach ($fechamentos->where('mes', '<', $mes->toDateString())->groupBy('mes') as $doMes => $fs) {
            $do = CarbonImmutable::parse($doMes);
            $donos = $fs->pluck('user_id')->map(fn ($u) => (int) $u)->filter(function (int $u) use ($do, $mes, $fechado) {
                for ($m = $do; $fechado->has("{$u}|{$m->toDateString()}"); $m = $m->addMonth());

                return $m->equalTo($mes);
            })->flip();
            if ($donos->isEmpty()) {
                continue;
            }
            $gravado = (array) json_decode((string) $fs->first()->regras, true);
            $vendas = collect($this->basesPorVenda($biz, $do, $gravado['regras'], $gravado['recebido']))->keyBy('id');
            $agora = $vendas->map(fn ($v) => $this->basePorPessoa($v));

            // Tudo o que já foi pago por este mês, no fechamento dele e nos acertos seguintes.
            $pagos = DB::table('gestao_comissao_linhas')->where('business_id', $biz)->whereNotNull('papel')
                ->where(fn ($q) => $q->where('de_mes', $doMes)->orWhere(fn ($w) => $w->whereNull('de_mes')->whereIn('fechamento_id', $fs->pluck('id'))))
                ->groupBy('user_id', 'papel', 'venda_id', 'de_user_id', 'fatura_id')
                ->selectRaw("user_id, papel, venda_id, de_user_id, fatura_id, SUM(base) as base, MAX(IF(tipo <> 'acerto', percentual, NULL)) as percentual")->get();
            $faturas = DB::table('rb_invoices')->where('business_id', $biz)->whereIn('id', $pagos->pluck('fatura_id')->filter())->whereNull('deleted_at')->where('status', 'paid')
                ->whereBetween('pago_em', [$do, $do->endOfMonth()])->pluck('valor', 'id');

            foreach ($pagos->filter(fn ($p) => $donos->has((int) $p->user_id)) as $p) {
                $base = (float) match ($p->papel) {
                    'mensalidade' => $faturas[$p->fatura_id] ?? 0,
                    'parceiro' => $vendas[$p->venda_id]['base'] ?? 0,
                    default => $agora[$p->venda_id][$p->de_user_id ?? $p->user_id] ?? 0,
                };
                $dif = round($base - (float) $p->base, 2);
                $linhas->push([
                    'user_id' => (int) $p->user_id, 'venda_id' => $p->venda_id ? (int) $p->venda_id : null, 'fatura_id' => $p->fatura_id, 'tipo' => 'acerto', 'papel' => $p->papel, 'de_user_id' => $p->de_user_id, 'de_mes' => $doMes,
                    'descricao' => ($dif < 0 ? 'Devolvido ou cancelado depois de fechar ' : 'Aumentou depois de fechar ') . $do->format('m/Y'),
                    'base' => $dif, 'percentual' => (float) $p->percentual, 'comissao' => round($dif * (float) $p->percentual / 100, 2),
                ]);
            }

            $chave = fn (array $l) => implode('|', [$l['papel'], $l['user_id'], $l['venda_id'], $l['fatura_id'] ?? '']);
            $jaPago = $pagos->map(fn ($p) => $chave((array) $p))->flip();
            $conhecidas = $pagos->pluck('venda_id')->filter()->flip();
            $faltam = $vendas->filter(fn ($v) => collect($v['partes'])->contains(fn ($q) => ! $jaPago->has("vendedor|{$q[0]}|{$v['id']}|")));
            $linhas = $linhas->concat(
                $this->linhasDasVendas($biz, $faltam->values()->all(), $fs->pluck('base', 'user_id')->map(fn ($b) => (float) $b)->all())
                    // Venda já paga a alguém não ganha parceiro nem responsável por regra criada depois.
                    ->reject(fn ($l) => $l['papel'] !== 'vendedor' && $conhecidas->has($l['venda_id']))
                    ->concat($this->funcoes->ligada($biz, 'comissao_por_regra') ? $this->daMensalidade($biz, $do, (string) $fs->min('created_at')) : [])
                    ->filter(fn ($l) => $donos->has($l['user_id']) && ! $jaPago->has($chave($l)))
                    ->map(fn ($l) => ['tipo' => 'atrasada', 'de_mes' => $doMes, 'descricao' => trim("{$l['descricao']} Lançada depois de fechar {$do->format('m/Y')}")] + $l)
            );
        }

        return $linhas->filter(fn ($l) => $l['comissao'] != 0.0)->values();
    }

    /** Mês fechado com total negativo não gerou conta: o que ficou devendo entra no mês seguinte. */
    private function saldoNegativo(int $biz, CarbonImmutable $mes): Collection
    {
        return DB::table('gestao_comissao_fechamentos')->where('business_id', $biz)->where('mes', $mes->subMonth()->toDateString())->where('total', '<', 0)->get()
            ->map(fn ($f) => ['user_id' => (int) $f->user_id, 'venda_id' => null, 'tipo' => 'ajuste', 'descricao' => 'Saldo negativo do mês anterior', 'base' => 0.0, 'percentual' => null, 'comissao' => round((float) $f->total, 2)]);
    }

    private function contaAPagar(int $biz, CarbonImmutable $mes, array $pessoa, int $quem): int
    {
        $categoria = DB::table('expense_categories')->where('business_id', $biz)->where('name', 'Comissões')->whereNull('deleted_at')->value('id')
            ?: DB::table('expense_categories')->insertGetId(['name' => 'Comissões', 'business_id' => $biz, 'created_at' => now(), 'updated_at' => now()]);
        $local = DB::table('business_locations')->where('business_id', $biz)->whereNull('deleted_at')->orderByDesc('is_active')->orderBy('id')->value('id');
        $n = $this->transactionUtil->setAndGetReferenceCount('expense', $biz);

        return (int) Transaction::create([
            'business_id' => $biz, 'location_id' => $local, 'type' => 'expense', 'status' => 'final', 'payment_status' => 'due',
            'ref_no' => $this->transactionUtil->generateReferenceNumber('expense', $n, $biz),
            'expense_category_id' => $categoria, 'expense_for' => $pessoa['user_id'],
            'transaction_date' => $mes->endOfMonth()->startOfDay()->toDateTimeString(),
            'total_before_tax' => $pessoa['total'], 'final_total' => $pessoa['total'],
            'additional_notes' => "Comissão de {$mes->format('m/Y')}: {$pessoa['nome']}", 'created_by' => $quem,
        ])->id;
    }

    private function porRecebimento(int $biz): bool
    {
        $pos = json_decode((string) DB::table('business')->where('id', $biz)->value('pos_settings'), true);

        return (is_array($pos) ? ($pos['cmmsn_calculation_type'] ?? '') : '') === 'payment_received';
    }

    private function mesAberto(int $biz, int $userId, CarbonImmutable $mes): CarbonImmutable
    {
        $mes = $mes->startOfMonth();
        while (DB::table('gestao_comissao_fechamentos')->where('business_id', $biz)->where('user_id', $userId)->where('mes', $mes->toDateString())->exists()) {
            $mes = $mes->addMonth();
        }

        return $mes;
    }

    private function exigirPessoa(int $biz, int $userId): void
    {
        if (! DB::table('users')->where('business_id', $biz)->where('id', $userId)->exists()) {
            throw new DomainException('Pessoa não encontrada nesta empresa.');
        }
    }

    /** @return array<int, string> */
    private function nomes(int $biz, array $ids): array
    {
        return DB::table('users')->where('business_id', $biz)->whereIn('id', $ids)->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [$u->id => trim("{$u->first_name} {$u->last_name}")])->all();
    }
}
