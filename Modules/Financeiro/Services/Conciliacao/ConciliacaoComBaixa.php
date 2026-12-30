<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Conciliacao;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\BaixaManual;
use Modules\Financeiro\Services\ContaAClassificar;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\Financeiro\Services\Recursos\AlcadaDePagamento;

/**
 * Conciliação que dá baixa (US-FIN-099, desligada por empresa). Sem a função, conciliar segue sendo só o vínculo.
 *
 * O que cada linha pagou fica em `fin_conciliacao_partes`, com a baixa que nasceu dela: é por ali que desfazer tira
 * exatamente o que a conciliação pôs, e nada mais.
 */
final class ConciliacaoComBaixa
{
    private const TABELAS = ['ofx' => 'fin_bank_statement_lines', 'api' => 'fin_extrato_lancamentos'];

    public function __construct(
        private readonly BaixaManual $baixa,
        private readonly LancamentoDeTitulo $lancamento,
        private readonly RegrasConciliacaoService $regras,
    ) {
    }

    /**
     * Uma linha paga uma ou várias contas. Com uma conta só, o que o banco trouxe a mais que o aberto é juros, e a menos
     * é baixa em parte. Com várias, a soma tem de fechar com a linha, no centavo.
     *
     * @param  list<array{titulo_id: int, valor?: float|null}>  $partes
     * @return list<int> títulos baixados
     */
    public function confirmar(int $businessId, string $origem, int $linhaId, array $partes, ?int $userId): array
    {
        $titulos = DB::transaction(function () use ($businessId, $origem, $linhaId, $partes, $userId): array {
            $linha = $this->linha($businessId, $origem, $linhaId);
            $conta = $this->conta($linha);
            $total = self::centavos($linha->valor);
            $feitos = [];
            $soma = 0;
            foreach ($partes as $p) {
                // SUPERADMIN: empresa do parâmetro (a baixa automática roda também sem sessão).
                $titulo = Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->lockForUpdate()->find($p['titulo_id']);
                abort_if($titulo === null, 404);
                if ($titulo->tipo !== $linha->lado) {
                    throw new \DomainException($linha->lado === 'pagar' ? 'Esta linha é uma saída do banco. Escolha contas a pagar.' : 'Esta linha é uma entrada no banco. Escolha contas a receber.');
                }
                $aberto = self::centavos($titulo->valor_aberto);
                $valor = count($partes) === 1 ? min($total, $aberto) : self::centavos($p['valor'] ?? $titulo->valor_aberto);
                if ($valor <= 0 || $valor > $aberto) {
                    throw new \DomainException("O valor para a conta {$titulo->numero} precisa ser maior que zero e caber no que falta nela.");
                }
                $juros = count($partes) === 1 ? $total - $valor : 0;
                $r = $this->baixa->gravar($titulo, $conta, $valor / 100, 'transferencia', $linha->dia, $this->autor($businessId, $userId), '',
                    ['juros' => $juros / 100], "Conciliada com o extrato de {$linha->dia}");
                $this->anotar($businessId, $origem, $linhaId, (int) $titulo->id, (int) $r['baixa']->id, $valor + $juros, false, $userId);
                $soma += $valor + $juros;
                $feitos[] = (int) $titulo->id;
            }
            if ($soma !== $total) {
                throw new \DomainException('A soma das contas não fecha com o valor da linha do extrato.');
            }
            $this->marcar($businessId, $origem, $linhaId, $feitos[0], $userId);

            return $feitos;
        });
        $this->baixa->acertarOrigem($businessId, ...$titulos);

        return $titulos;
    }

    /** A linha vira um lançamento já pago (tarifa, juros do banco, rendimento). */
    public function lancar(int $businessId, string $origem, int $linhaId, string $descricao, ?int $planoContaId, ?int $categoriaId, int $userId): Titulo
    {
        return AlcadaDePagamento::jaSaiu(fn () => DB::transaction(function () use ($businessId, $origem, $linhaId, $descricao, $planoContaId, $categoriaId, $userId): Titulo {
            $linha = $this->linha($businessId, $origem, $linhaId);
            $conta = $this->conta($linha);
            $valor = self::centavos($linha->valor) / 100;
            $titulo = $this->lancamento->criar([
                'business_id' => $businessId, 'tipo' => $linha->lado, 'valor_total' => $valor, 'emissao' => $linha->dia, 'vencimento' => $linha->dia,
                'competencia_mes' => substr($linha->dia, 0, 7), 'cliente_descricao' => mb_substr($descricao, 0, 255), 'plano_conta_id' => $planoContaId,
                'categoria_id' => $categoriaId, 'conta_bancaria_id' => $conta, 'created_by' => $userId,
                'observacoes' => 'Lançado pela linha do extrato: '.$linha->descricao,
            ]);
            $r = $this->baixa->gravar($titulo, $conta, null, 'transferencia', $linha->dia, $userId, '', [], "Lançada pelo extrato de {$linha->dia}");
            $this->anotar($businessId, $origem, $linhaId, (int) $titulo->id, (int) $r['baixa']->id, self::centavos($linha->valor), true, $userId);
            $this->marcar($businessId, $origem, $linhaId, (int) $titulo->id, $userId);

            return $titulo;
        }));
    }

    /**
     * O depósito da operadora do cartão: a venda já foi recebida pelo valor cheio, então a linha não baixa nada de novo.
     * Ela fica resolvida, e a taxa que a operadora descontou vira despesa paga na mesma conta, repartida pelas linhas para
     * cada uma poder ser reaberta sozinha.
     *
     * @param  list<array{origem: string, id: int, valor: int}>  $linhas
     */
    public function depositoDoCartao(int $businessId, array $linhas, int $taxa, string $operadora, int $userId): void
    {
        AlcadaDePagamento::jaSaiu(fn () => DB::transaction(function () use ($businessId, $linhas, $taxa, $operadora, $userId): void {
            $total = max(1, array_sum(array_column($linhas, 'valor')));
            $resta = $taxa;
            $plano = $taxa > 0 ? ContaAClassificar::garantir($businessId, '5.3.99.906', 'Taxa de cartão', 'despesa', 'debito', '5.3') : null;
            foreach ($linhas as $n => $l) {
                $linha = $this->linha($businessId, $l['origem'], $l['id']);
                $conta = $this->conta($linha);
                $parte = $n === count($linhas) - 1 ? $resta : (int) floor($taxa * $l['valor'] / $total);
                $resta -= $parte;
                $titulo = null;
                if ($parte > 0) {
                    $titulo = $this->lancamento->criar(['business_id' => $businessId, 'tipo' => 'pagar', 'valor_total' => $parte / 100, 'emissao' => $linha->dia, 'vencimento' => $linha->dia, 'competencia_mes' => substr($linha->dia, 0, 7),
                        'cliente_descricao' => mb_substr('Taxa do cartão: '.$operadora, 0, 255), 'plano_conta_id' => $plano, 'conta_bancaria_id' => $conta, 'created_by' => $userId, 'observacoes' => 'Descontada no depósito: '.$linha->descricao]);
                    $r = $this->baixa->gravar($titulo, $conta, null, 'transferencia', $linha->dia, $userId, '', [], "Descontada pela operadora em {$linha->dia}");
                    $this->anotar($businessId, $l['origem'], $l['id'], (int) $titulo->id, (int) $r['baixa']->id, $parte, true, $userId);
                }
                $this->marcar($businessId, $l['origem'], $l['id'], $titulo === null ? null : (int) $titulo->id, $userId);
            }
        }));
    }

    /** Desfaz o que esta linha pôs: estorna as baixas e cancela o lançamento que nasceu dela. */
    public function desfazer(int $businessId, string $origem, int $linhaId, int $userId): int
    {
        $trava = app(PagamentoDaVendaPeloFinanceiro::class);
        $origens = DB::table('fin_conciliacao_partes')->where('business_id', $businessId)->where('origem', $origem)->where('linha_id', $linhaId)->whereNull('desfeita_em')
            ->pluck('titulo_id')->flatMap(fn ($id) => $trava->origensDoTitulo($businessId, (int) $id))->unique()->sort()->all();
        PagamentoDaVendaPeloFinanceiro::temTitulos(); // antes da transação: ver o motivo lá
        $titulos = DB::transaction(function () use ($businessId, $origem, $linhaId, $userId, $trava, $origens): array {
            array_map(fn (int $id) => $trava->travar($businessId, $id), $origens); // a venda primeiro, como quem recebe nela
            $partes = DB::table('fin_conciliacao_partes')->where('business_id', $businessId)->where('origem', $origem)->where('linha_id', $linhaId)
                ->whereNull('desfeita_em')->lockForUpdate()->get();
            foreach ($partes as $p) {
                $this->baixa->estornar($businessId, (int) $p->baixa_id, $userId, 'Conciliação desfeita');
                if ($p->criou_titulo) {
                    // SUPERADMIN: empresa explícita; é o lançamento que a própria linha criou.
                    Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->findOrFail($p->titulo_id)
                        ->fill(['status' => 'cancelado', 'updated_by' => $userId])->save();
                }
            }
            DB::table('fin_conciliacao_partes')->whereIn('id', $partes->pluck('id'))->update(['desfeita_em' => now(), 'updated_at' => now()]);

            return $partes->pluck('titulo_id')->map(fn ($v) => (int) $v)->all();
        });
        $this->baixa->acertarOrigem($businessId, ...$titulos);

        return count($titulos);
    }

    /**
     * Baixa sozinha a linha que só pode ser de uma conta: mesmo valor, mesmo lado, vencimento na janela, uma conta
     * possível para a linha e uma linha possível para a conta. Na dúvida, não faz: a linha segue para a pessoa.
     *
     * @return int quantas baixou
     */
    public function automatica(int $businessId): int
    {
        $janela = max(0, (int) config('financeiro.conciliacao.janela_dias', 5));
        $usados = $this->conciliados($businessId);
        $daLinha = [];
        $linhasDoTitulo = [];
        foreach ($this->pendentes($businessId) as $l) {
            $ids = $this->regras->titulosPossiveis($businessId, $l['valor'], CarbonImmutable::parse($l['dia']), $janela)->limit(50)->pluck('id')
                ->map(fn ($id) => (int) $id)->reject(fn (int $id) => isset($usados[$id]))->values()->all();
            foreach ($ids as $id) {
                $linhasDoTitulo[$id] = ($linhasDoTitulo[$id] ?? 0) + 1;
            }
            $daLinha[] = $l + ['titulos' => $ids];
        }
        $feitas = 0;
        foreach ($daLinha as $l) {
            if (count($l['titulos']) !== 1 || $linhasDoTitulo[$l['titulos'][0]] !== 1) {
                continue;
            }
            try {
                $this->confirmar($businessId, $l['origem'], $l['id'], [['titulo_id' => $l['titulos'][0]]], null);
                $feitas++;
            } catch (\DomainException) {
                continue; // sem aprovação, por exemplo: quem decide é a pessoa, na tela
            }
        }

        return $feitas;
    }

    /**
     * O dinheiro desta linha já está lançado? Conta em aberto do mesmo valor perto da data, ou recebimento e pagamento desse
     * valor feito à mão e ainda sem linha do extrato. Lançar de novo contaria duas vezes: quem decide é a pessoa, na Conciliação.
     */
    public function jaLancada(int $businessId, string $lado, float $valor, string $dia, ?int $conta): bool
    {
        $janela = max(0, (int) config('financeiro.conciliacao.janela_dias', 5));
        $data = CarbonImmutable::parse(substr($dia, 0, 10));
        if ($this->algumSemLinha($businessId, $this->regras->titulosPossiveis($businessId, $lado === 'pagar' ? -abs($valor) : abs($valor), $data, $janela)->pluck('id'))) {
            return true;
        }
        $dias = [$data->subDays($janela)->toDateString(), $data->addDays($janela)->toDateString()];
        $feitas = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('b.business_id', $businessId)->where('t.business_id', $businessId)
            ->where('t.tipo', $lado)->whereBetween('b.data_baixa', $dias)->whereRaw('ABS(b.valor_baixa + b.juros + b.multa - b.desconto - ?) < 0.005', [abs($valor)])
            ->where(fn ($q) => $q->whereNull('b.conta_bancaria_id')->orWhere('b.conta_bancaria_id', $conta))
            ->where(fn ($q) => $q->whereNull('b.meio_pagamento')->orWhereNotIn('b.meio_pagamento', [...TituloBaixa::MEIOS_FORA_DO_CAIXA, 'dinheiro']))
            ->whereNull('b.estorno_de_id')->whereNotExists(fn ($e) => $e->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))
            ->whereNotExists(fn ($p) => $p->from('fin_conciliacao_partes as p')->whereColumn('p.baixa_id', 'b.id')->whereNull('p.desfeita_em'))->distinct()->pluck('t.id');
        if ($this->algumSemLinha($businessId, $feitas)) {
            return true;
        }
        if ($lado !== 'pagar') {
            return false;
        }

        // A despesa paga em Despesas não vira baixa: o pagamento dela é que conta.
        $despesas = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('t.business_id', $businessId)->where('t.type', 'expense')
            ->where('p.method', '!=', 'cash')->whereBetween(DB::raw('DATE(p.paid_on)'), $dias)->whereRaw('ABS(p.amount - ?) < 0.005', [abs($valor)])
            ->whereNotExists(fn ($b) => $b->from('fin_titulo_baixas as b')->whereColumn('b.transaction_payment_id', 'p.id'))->distinct()->pluck('t.id');
        $titulos = $despesas->isEmpty() ? collect() : DB::table('fin_titulos')->where('business_id', $businessId)->where('origem', 'despesa')->whereIn('origem_id', $despesas)->pluck('origem_id', 'id');

        return $despesas->diff($titulos->only(array_keys($this->conciliados($businessId, $titulos->keys())))->values())->isNotEmpty();
    }

    /** @param Collection<int, mixed> $titulos @return bool se algum deles ainda não está ligado a uma linha do extrato */
    private function algumSemLinha(int $businessId, Collection $titulos): bool
    {
        return $titulos->isNotEmpty() && $titulos->diff(array_keys($this->conciliados($businessId, $titulos)))->isNotEmpty();
    }

    /** @return list<array{origem: string, id: int, dia: string, valor: float}> linhas sem dono, com conta e valor com sinal */
    private function pendentes(int $businessId): array
    {
        $ofx = DB::table(self::TABELAS['ofx'])->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('status', ['pendente', 'sugerido'])
            ->whereNotNull('conta_bancaria_id')->orderBy('id')->get(['id', 'data_movimento as dia', 'valor'])
            ->map(fn ($l) => ['origem' => 'ofx', 'id' => (int) $l->id, 'dia' => substr((string) $l->dia, 0, 10), 'valor' => (float) $l->valor]);
        if (Schema::hasColumn(self::TABELAS['api'], 'status')) {
            $ofx = $ofx->concat(DB::table(self::TABELAS['api'])->where('business_id', $businessId)
                ->where(fn ($q) => $q->whereNull('status')->orWhereIn('status', ['pendente', 'sugerido']))->orderBy('id')->get(['id', 'data as dia', 'valor', 'tipo'])
                ->map(fn ($l) => ['origem' => 'api', 'id' => (int) $l->id, 'dia' => substr((string) $l->dia, 0, 10),
                    'valor' => ($l->tipo === 'D' ? -1 : 1) * abs((float) $l->valor)]));
        }

        return $ofx->values()->all();
    }

    /**
     * @param  Collection<int, mixed>|null  $so  só estes títulos: a empresa pode ter dezenas de milhares de linhas conciliadas
     * @return array<int, true> títulos já ligados a uma linha conciliada
     */
    private function conciliados(int $businessId, ?Collection $so = null): array
    {
        $partes = $so === null ? [null] : $so->chunk(1000)->all();
        $ids = collect(self::TABELAS)->filter(fn (string $t) => Schema::hasColumn($t, 'status'))->crossJoin($partes)
            ->flatMap(fn (array $x) => DB::table($x[0])->where('business_id', $businessId)->where('status', 'conciliado')->whereNotNull('titulo_id')
                ->when($x[1], fn ($q, $parte) => $q->whereIn('titulo_id', $parte->values()))->pluck('titulo_id'));

        return array_fill_keys($ids->map(fn ($id) => (int) $id)->all(), true);
    }

    private function linha(int $businessId, string $origem, int $linhaId): \stdClass
    {
        $l = DB::table(self::TABELAS[$origem] ?? self::TABELAS['ofx'])->where('business_id', $businessId)->where('id', $linhaId)->lockForUpdate()->first();
        abort_if($l === null, 404);
        if (in_array($l->status, ['conciliado', 'ignorado'], true)) {
            throw new \DomainException('Esta linha já foi resolvida. Reabra antes de mudar.');
        }
        $saida = $origem === 'api' ? $l->tipo === 'D' : (float) $l->valor < 0;

        return (object) ['valor' => abs((float) $l->valor), 'lado' => $saida ? 'pagar' : 'receber', 'conta' => $l->conta_bancaria_id,
            'dia' => substr((string) ($origem === 'api' ? $l->data : $l->data_movimento), 0, 10), 'descricao' => (string) $l->descricao];
    }

    private function conta(\stdClass $linha): int
    {
        return $linha->conta === null
            ? throw new \DomainException('Importe este extrato escolhendo a conta do banco: a baixa precisa saber em que conta o dinheiro andou.')
            : (int) $linha->conta;
    }

    private function marcar(int $businessId, string $origem, int $linhaId, ?int $tituloId, ?int $userId): void
    {
        DB::table(self::TABELAS[$origem])->where('business_id', $businessId)->where('id', $linhaId)
            ->update(['status' => 'conciliado', 'titulo_id' => $tituloId, 'conciliado_by' => $userId, 'conciliado_at' => now(), 'updated_at' => now()]);
    }

    private function anotar(int $businessId, string $origem, int $linhaId, int $tituloId, int $baixaId, int $centavos, bool $criou, ?int $userId): void
    {
        DB::table('fin_conciliacao_partes')->insert(['business_id' => $businessId, 'origem' => $origem, 'linha_id' => $linhaId, 'titulo_id' => $tituloId,
            'baixa_id' => $baixaId, 'valor' => $centavos / 100, 'criou_titulo' => $criou, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A baixa automática não tem pessoa: entra em nome do dono da empresa, com a observação dizendo de onde veio. */
    private function autor(int $businessId, ?int $userId): int
    {
        return $userId ?? (int) DB::table('business')->where('id', $businessId)->value('owner_id');
    }

    private static function centavos(mixed $v): int
    {
        return (int) round(abs((float) $v) * 100);
    }
}
