<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Events\TransactionPaymentAdded;
use App\Events\TransactionPaymentDeleted;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que fazer com o valor de cada devolução ao fornecedor (Devolução V3.2, onda 7 — "Compras:
 * expedição e conta a pagar"). Espelho do FinanceiroDaDevolucao da venda (onda 3).
 *
 * Decisões do Luiz (2026-12-11): "vai depender do acordado com o fornecedor".
 *
 *  | Opção    | Quando                                   | O que grava                                         |
 *  |----------|------------------------------------------|-----------------------------------------------------|
 *  | abater   | a compra tem parcela a pagar em aberto   | parcela A RECEBER (compensação, hoje) para o        |
 *  |          |                                          | Financeiro agrupar com a parcela a pagar da compra  |
 *  | receber  | sempre (o fornecedor devolve o dinheiro) | conta a receber com forma e vencimento              |
 *  | credito  | sempre                                   | adiantamento CF-DC-x na devolução: o saldo com o    |
 *  |          |                                          | fornecedor sobe; não vence ("a regra é deles")      |
 *
 * Uma só verdade com o extrato do fornecedor (que já desconta a devolução):
 *  - abater: compra 1.000,00 − devolução 200,00 → o extrato diz 800,00; no Financeiro, 1.000,00 a
 *    pagar + 200,00 a receber, agrupadas = 800,00 a pagar;
 *  - receber: compra paga, devolução 200,00 → o extrato diz que o fornecedor deve 200,00; o
 *    Financeiro tem a conta a receber de 200,00;
 *  - crédito: "terei que pagar, então continua a parcela de 1000" → o adiantamento na devolução
 *    anula o desconto no extrato (deve 1.000,00) e põe 200,00 no saldo com o fornecedor; a parcela
 *    de 1.000,00 continua no Financeiro.
 * Por isso só o crédito grava pagamento na devolução: as parcelas do Financeiro já são a verdade.
 * Devolução sem escolha (antes da onda 7 ou com a chave desligada) não muda.
 *
 * Na empresa que liga `acerto_da_devolucao` (US-ESTOQUE-017), "abater" já agrupa: 300,00 a pagar e 20,00 devolvidos viram
 * uma conta de 280,00, e cancelar a devolução desfaz.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda leitura e escrita.
 */
final class FinanceiroDaDevolucaoCompra
{
    /** Prefixo do `transaction_no` do adiantamento que o crédito grava na devolução. */
    public const PREFIXO_CREDITO = 'CF-';

    /** Formas da conta a receber, na ordem da tela. */
    public const FORMAS_RECEBER = [
        'pix' => 'PIX',
        'transferencia' => 'Transferência',
        'dinheiro' => 'Dinheiro',
        'boleto' => 'Boleto do fornecedor',
    ];

    private const EPS = 0.005;

    public function __construct(private readonly TransactionUtil $transactionUtil)
    {
    }

    /** O módulo Financeiro está instalado (as parcelas dependem dele; o crédito, não). */
    public static function temFinanceiro(): bool
    {
        return class_exists(\Modules\Financeiro\Services\ParcelaDeDevolucaoAReceber::class) && Schema::hasTable('fin_titulos');
    }

    /**
     * Adiantamento numa devolução de COMPRA é o crédito com o fornecedor: ele passa a dever à
     * empresa, então o saldo SOBE (o contrário do adiantamento usado para pagar uma compra).
     * Lido pelos listeners de conta, como o vale-troca da venda.
     */
    public static function ehCreditoDoFornecedor(TransactionPayment $pagamento): bool
    {
        $metodo = (string) ($pagamento->getAttributes()['method'] ?? '');
        if ($metodo !== 'advance' || empty($pagamento->transaction_id)) {
            return false;
        }

        return DB::table('transactions')->where('id', $pagamento->transaction_id)->value('type') === 'purchase_return';
    }

    // ── Situação da compra (tela) ───────────────────────────────────────────────────────────

    /**
     * O que a tela de registro precisa para oferecer as opções: as parcelas a pagar da compra, o
     * saldo com o fornecedor e as formas da conta a receber. Só leitura.
     *
     * @return array{abate_na_hora: bool, opcoes: list<array{valor:string, rotulo:string, descricao:string, bloqueio:?string}>, padrao: ?string, parcelas: list<array{titulo_id:int, numero:string, vencimento:string, valor:float, aberto:float, status:string}>, em_aberto: float, financeiro: bool, saldo_fornecedor: float, formas_receber: list<array{valor:string, rotulo:string}>}
     */
    public function situacao(int $businessId, Transaction $compra): array
    {
        $financeiro = self::temFinanceiro();
        $parcelas = $financeiro ? $this->parcelas($businessId, (int) $compra->id) : [];
        $aberto = round(array_sum(array_column($parcelas, 'aberto')), 2);
        $semFinanceiro = $financeiro ? null : 'O Financeiro não está instalado nesta empresa.';
        $naHora = self::abateNaHora($businessId);

        $opcoes = [
            $this->opcao(
                DevolucaoOcorrencia::FIN_ABATER,
                $naHora ? 'O valor já sai do que falta pagar desta compra: fica uma conta só, com o que sobra.'
                    : 'Nasce uma parcela a receber do fornecedor, e o Financeiro a agrupa com a parcela a pagar da compra. A parcela da compra não muda.',
                $semFinanceiro ?? ($aberto <= self::EPS ? 'A compra não tem parcela a pagar em aberto no Financeiro.' : null)
            ),
            $this->opcao(
                DevolucaoOcorrencia::FIN_RECEBER,
                'O fornecedor devolve o dinheiro: conta a receber com forma e vencimento, baixada no Financeiro quando o dinheiro cair.',
                $semFinanceiro
            ),
            $this->opcao(
                DevolucaoOcorrencia::FIN_CREDITO,
                'O valor fica de saldo com o fornecedor, para usar ao pagar uma próxima compra. Não vence: a regra é do fornecedor.',
                null
            ),
        ];

        // Padrão: abater quando há o que abater; senão, a conta a receber; senão, o crédito.
        $padrao = null;
        foreach ($opcoes as $o) {
            if ($o['bloqueio'] === null) {
                $padrao = $o['valor'];
                break;
            }
        }

        return [
            'abate_na_hora' => $naHora,
            'opcoes' => $opcoes,
            'padrao' => $padrao,
            'parcelas' => $parcelas,
            'em_aberto' => $aberto,
            'financeiro' => $financeiro,
            'saldo_fornecedor' => round((float) DB::table('contacts')->where('business_id', $businessId)->where('id', $compra->contact_id)->value('balance'), 2),
            'formas_receber' => array_map(fn ($v, $r) => ['valor' => $v, 'rotulo' => $r], array_keys(self::FORMAS_RECEBER), self::FORMAS_RECEBER),
        ];
    }

    // ── Escolha ──────────────────────────────────────────────────────────────────────────────

    /**
     * Confere a escolha contra a compra e o valor da ocorrência e a guarda nela. `$escolha` null:
     * sem acerto (o Financeiro fica como antes da onda 7).
     *
     * @param  array{opcao?:string|null, forma?:string|null, vencimento?:string|null}|null  $escolha
     */
    public function guardarEscolha(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $compra, ?array $escolha): void
    {
        if ($escolha === null || empty($escolha['opcao'])) {
            return;
        }
        $opcao = (string) $escolha['opcao'];
        $situacao = $this->situacao($businessId, $compra);
        $disponivel = collect($situacao['opcoes'])->firstWhere('valor', $opcao);
        if ($disponivel === null) {
            throw new DevolucaoCompraRecusada('Escolha o que fazer com o valor da devolução: abater, receber do fornecedor ou crédito.');
        }
        if ($disponivel['bloqueio'] !== null) {
            throw new DevolucaoCompraRecusada($disponivel['bloqueio']);
        }

        $dados = ['valor' => round((float) $ocorrencia->total, 2)];
        if ($opcao === DevolucaoOcorrencia::FIN_RECEBER) {
            $forma = (string) ($escolha['forma'] ?? '');
            if (! array_key_exists($forma, self::FORMAS_RECEBER)) {
                throw new DevolucaoCompraRecusada('Escolha a forma em que o fornecedor vai devolver o dinheiro.');
            }
            $vencimento = (string) ($escolha['vencimento'] ?? '');
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $vencimento) || $vencimento < Carbon::today()->toDateString()) {
                throw new DevolucaoCompraRecusada('O vencimento da conta a receber tem de ser hoje ou depois.');
            }
            $dados += ['forma' => $forma, 'vencimento' => $vencimento];
        }
        if ($opcao === DevolucaoOcorrencia::FIN_ABATER) {
            // Só escolha nova: a gravada antes de a empresa ligar a regra segue à mão, como na venda (decisão 4).
            $dados += ['em_aberto' => $situacao['em_aberto']] + ($situacao['abate_na_hora'] ? ['agrupar_sozinho' => true] : []);
        }

        $ocorrencia->financeiro_opcao = $opcao;
        $ocorrencia->financeiro_dados = $dados;
        $ocorrencia->save();
    }

    // ── Efetivação e cancelamento ────────────────────────────────────────────────────────────

    /**
     * A ocorrência acabou de ser concluída (o acumulado já tem o valor dela): grava o que a escolha
     * pede. Sem escolha, ou já aplicada, não faz nada. Roda dentro da transação do concluir.
     */
    public function aplicar(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $acumulador, int $userId): void
    {
        $opcao = $ocorrencia->financeiro_opcao;
        if ($opcao === null || $ocorrencia->financeiro_aplicado_em !== null) {
            return;
        }
        $dados = (array) $ocorrencia->financeiro_dados;
        $numero = (string) $ocorrencia->numero;
        $valor = round((float) $ocorrencia->total, 2);
        $pagamentoId = null;
        $tituloId = null;

        if ($valor > self::EPS) {
            switch ($opcao) {
                case DevolucaoOcorrencia::FIN_ABATER:
                    $compra = Transaction::where('business_id', $businessId)->where('type', 'purchase')->findOrFail($ocorrencia->origem_transaction_id);
                    $titulo = $this->lancarParcela($businessId, $ocorrencia, $acumulador, $valor, 'acerto', Carbon::today()->toDateString(), true, $userId);
                    $tituloId = $titulo['id'];
                    $dados['titulo_numero'] = $titulo['numero'];
                    $dados['agrupar_com'] = array_values(array_map(
                        fn (array $p) => $p['numero'],
                        array_filter($this->parcelas($businessId, (int) $compra->id), fn (array $p) => $p['aberto'] > self::EPS)
                    ));
                    if (! empty($dados['agrupar_sozinho'])) {
                        $dados = $this->abater($businessId, (int) $compra->id, $titulo['id'], $valor, $userId) + $dados;
                    }
                    break;

                case DevolucaoOcorrencia::FIN_RECEBER:
                    $titulo = $this->lancarParcela($businessId, $ocorrencia, $acumulador, $valor, (string) $dados['forma'], (string) $dados['vencimento'], false, $userId);
                    $tituloId = $titulo['id'];
                    $dados['titulo_numero'] = $titulo['numero'];
                    break;

                case DevolucaoOcorrencia::FIN_CREDITO:
                    $valor = round(min($valor, $this->devido($businessId, $acumulador)), 2);
                    if ($valor > self::EPS) {
                        $pagamentoId = $this->creditar($businessId, $acumulador, $valor, self::PREFIXO_CREDITO.$numero, "Crédito com o fornecedor pela devolução {$numero}", $userId);
                    }
                    break;
            }
        }

        $dados['valor_aplicado'] = $valor;
        $ocorrencia->financeiro_dados = $dados;
        $ocorrencia->financeiro_pagamento_id = $pagamentoId;
        $ocorrencia->financeiro_titulo_id = $tituloId;
        $ocorrencia->financeiro_aplicado_em = now();
        $ocorrencia->save();
    }

    /**
     * A mercadoria saiu (NF-e autorizada ou saída registrada à mão): lança o acerto guardado ao
     * concluir. Sem escolha, ou já lançado, não faz nada.
     */
    public function aplicarNaSaida(int $businessId, DevolucaoOcorrencia $ocorrencia, int $userId): void
    {
        if ($ocorrencia->financeiro_opcao === null || $ocorrencia->financeiro_aplicado_em !== null) {
            return;
        }
        $acumulador = Transaction::where('business_id', $businessId)->where('type', 'purchase_return')
            ->where('return_parent_id', $ocorrencia->origem_transaction_id)->orderBy('id')->first();
        if ($acumulador === null) {
            throw new DevolucaoCompraRecusada("A {$ocorrencia->numero} está sem a devolução da compra. Fale com o suporte.");
        }
        $this->aplicar($businessId, $ocorrencia, $acumulador, $userId);
    }

    /** A NF-e foi cancelada e a devolução voltou a "a expedir": desfaz o acerto, que volta a esperar a saída. */
    public function suspender(int $businessId, DevolucaoOcorrencia $ocorrencia): void
    {
        if ($ocorrencia->financeiro_aplicado_em === null) {
            return;
        }
        $this->desfazer($businessId, $ocorrencia);
        $ocorrencia->financeiro_dados = array_diff_key((array) $ocorrencia->financeiro_dados, ['desfeito_em' => 1, 'valor_aplicado' => 1, 'titulo_numero' => 1, 'agrupar_com' => 1, 'agrupado_id' => 1, 'agrupado_em' => 1, 'agrupamento_pendente' => 1]);
        $ocorrencia->financeiro_aplicado_em = null;
        $ocorrencia->save();
    }

    /** Por que o acerto não pode mais ser desfeito (parcela agrupada ou recebida, crédito usado). Null: pode. */
    public function bloqueioParaDesfazer(int $businessId, DevolucaoOcorrencia $ocorrencia): ?string
    {
        if ($ocorrencia->financeiro_aplicado_em === null || isset(((array) $ocorrencia->financeiro_dados)['desfeito_em'])) {
            return null;
        }
        if (in_array($ocorrencia->financeiro_opcao, [DevolucaoOcorrencia::FIN_ABATER, DevolucaoOcorrencia::FIN_RECEBER], true) && self::temFinanceiro()) {
            $grupo = $this->abatimento($businessId, $ocorrencia);
            if ($grupo !== null) {
                $pago = (float) DB::table('fin_titulo_baixas')->where('business_id', $businessId)->where('titulo_id', $grupo->titulo_id)->sum('valor_baixa');

                return $pago > self::EPS ? "A conta que ficou depois do abatimento ({$grupo->numero}) já foi paga ou abatida de novo: desfaça isso antes." : null;
            }

            return app(\Modules\Financeiro\Services\ParcelaDeDevolucaoAReceber::class)->bloqueioParaCancelar($businessId, (int) $ocorrencia->id);
        }
        $pagamento = $ocorrencia->financeiro_pagamento_id === null ? null : TransactionPayment::query()
            ->where('business_id', $businessId)->find($ocorrencia->financeiro_pagamento_id);
        if ($pagamento === null) {
            return null;
        }
        // O crédito sai do saldo com o fornecedor: ele precisa ainda estar lá.
        $saldo = (float) DB::table('contacts')->where('business_id', $businessId)->where('id', $pagamento->payment_for)->value('balance');

        return $saldo + self::EPS < (float) $pagamento->amount ? 'O crédito que ela deu com o fornecedor já foi usado.' : null;
    }

    /**
     * A ocorrência vai ser cancelada: desfaz o acerto, ou recusa quando ele já andou (parcela
     * agrupada ou recebida, crédito já usado). Chamado antes de mexer no acumulado.
     */
    public function desfazer(int $businessId, DevolucaoOcorrencia $ocorrencia): void
    {
        if ($ocorrencia->financeiro_aplicado_em === null || $ocorrencia->financeiro_opcao === null) {
            return;
        }
        $dados = (array) $ocorrencia->financeiro_dados;
        if (isset($dados['desfeito_em'])) {
            return;
        }
        $numero = (string) $ocorrencia->numero;
        $opcao = $ocorrencia->financeiro_opcao;
        $bloqueio = $this->bloqueioParaDesfazer($businessId, $ocorrencia);
        if ($bloqueio !== null) {
            throw new DevolucaoCompraRecusada("A {$numero} não pode ser cancelada: ".lcfirst($bloqueio));
        }

        if (in_array($opcao, [DevolucaoOcorrencia::FIN_ABATER, DevolucaoOcorrencia::FIN_RECEBER], true) && self::temFinanceiro()) {
            $grupo = $this->abatimento($businessId, $ocorrencia);
            if ($grupo !== null) {
                // O que o sistema agrupou sozinho, ele desfaz sozinho: a parcela da compra volta ao valor de antes.
                app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)
                    ->desfazer($businessId, (int) $grupo->id, (int) (auth()->id() ?? $ocorrencia->created_by), "devolução {$numero} cancelada");
            }
            app(\Modules\Financeiro\Services\ParcelaDeDevolucaoAReceber::class)
                ->cancelar($businessId, (int) $ocorrencia->id, "Devolução {$numero} cancelada");
        }

        $pagamento = $ocorrencia->financeiro_pagamento_id === null ? null : TransactionPayment::query()
            ->where('business_id', $businessId)
            ->find($ocorrencia->financeiro_pagamento_id);
        if ($pagamento !== null) {
            $devolucaoId = (int) $pagamento->transaction_id;
            event(new TransactionPaymentDeleted($pagamento));
            $pagamento->delete();
            $pr = Transaction::where('business_id', $businessId)->where('type', 'purchase_return')->find($devolucaoId);
            if ($pr !== null) {
                $this->transactionUtil->updatePaymentStatus($pr->id, $pr->final_total);
            }
        }

        $dados['desfeito_em'] = now()->toIso8601String();
        $ocorrencia->financeiro_dados = $dados;
        $ocorrencia->financeiro_pagamento_id = null;
        $ocorrencia->financeiro_titulo_id = null;
        $ocorrencia->save();
    }

    // ── Gaveta ───────────────────────────────────────────────────────────────────────────────

    /**
     * O que o acerto da ocorrência gravou, para a gaveta. Null: sem acerto.
     *
     * @return array<string, mixed>|null
     */
    public function resumo(int $businessId, DevolucaoOcorrencia $ocorrencia): ?array
    {
        $opcao = $ocorrencia->financeiro_opcao;
        if ($opcao === null) {
            return null;
        }
        $dados = (array) $ocorrencia->financeiro_dados;
        $titulo = null;
        $agrupamento = null;
        // À espera da saída não há parcela: a que aparecesse seria a cancelada junto com a nota anterior.
        if ($ocorrencia->financeiro_aplicado_em !== null && in_array($opcao, [DevolucaoOcorrencia::FIN_ABATER, DevolucaoOcorrencia::FIN_RECEBER], true) && self::temFinanceiro()) {
            $t = app(\Modules\Financeiro\Services\ParcelaDeDevolucaoAReceber::class)->daOcorrencia($businessId, (int) $ocorrencia->id);
            if ($t !== null) {
                $titulo = [
                    'id' => (int) $t->id,
                    'numero' => (string) $t->numero,
                    'vencimento' => $t->vencimento->toDateString(),
                    'valor' => round((float) $t->valor_total, 2),
                    'aberto' => round((float) $t->valor_aberto, 2),
                    'status' => (string) $t->status,
                ];
                if (class_exists(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)) {
                    $g = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->doTitulo($businessId, (int) $t->id);
                    $agrupamento = $g === null ? null : ['numero' => $g['numero'], 'saldo' => $g['saldo'], 'titulo_numero' => $g['titulo_numero']];
                }
            }
        }

        return [
            'opcao' => $opcao,
            'rotulo' => DevolucaoOcorrencia::FIN_OPCOES_COMPRA[$opcao] ?? $opcao,
            'aplicada' => $ocorrencia->financeiro_aplicado_em !== null,
            'desfeita' => isset($dados['desfeito_em']),
            // Compra com NF-e: só é lançado quando a mercadoria sai.
            'aguardando' => $ocorrencia->financeiro_aplicado_em === null && $ocorrencia->contaNoAcumulado(),
            'valor' => round((float) ($dados['valor_aplicado'] ?? $dados['valor'] ?? $ocorrencia->total), 2),
            'forma' => isset($dados['forma']) ? (self::FORMAS_RECEBER[$dados['forma']] ?? $dados['forma']) : null,
            'vencimento' => $dados['vencimento'] ?? null,
            'titulo' => $titulo,
            'agrupar_com' => $opcao === DevolucaoOcorrencia::FIN_ABATER ? array_values((array) ($dados['agrupar_com'] ?? [])) : [],
            'agrupamento' => $agrupamento,
            'pendente' => $agrupamento === null ? ($dados['agrupamento_pendente'] ?? null) : null,
        ];
    }

    /**
     * Quanto da devolução de cada compra já foi acertado no Financeiro (abatido da conta da compra ou recebido do
     * fornecedor), em reais. A devolução no núcleo só conhece os pagamentos dela e seguiria "a receber".
     *
     * @param  list<int>  $compras
     * @return array<int, float> compra => acertado
     */
    public static function acertado(int $businessId, array $compras): array
    {
        if ($compras === [] || ! self::temFinanceiro()) {
            return [];
        }
        $compraDe = DB::table('devolucao_ocorrencias')->where('business_id', $businessId)->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->whereIn('origem_transaction_id', $compras)->whereNotNull('financeiro_titulo_id')->whereNull('cancelada_em')
            ->pluck('origem_transaction_id', 'financeiro_titulo_id');
        if ($compraDe->isEmpty()) {
            return [];
        }
        // A baixa em partes separa um pedaço da parcela num título filho: ele é da mesma devolução.
        $paiDe = $compraDe->keys()->mapWithKeys(fn ($id) => [(int) $id => (int) $id])->all();
        for ($nivel = 0, $pais = array_keys($paiDe); $nivel < 12 && $pais !== []; $nivel++) {
            $pais = DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('titulo_pai_id', $pais)->whereNotIn('id', array_keys($paiDe))
                ->get(['id', 'titulo_pai_id'])->map(function ($t) use (&$paiDe): int {
                    $paiDe[(int) $t->id] = $paiDe[(int) $t->titulo_pai_id];

                    return (int) $t->id;
                })->all();
        }
        $saida = [];
        foreach (DB::table('fin_titulo_baixas')->where('business_id', $businessId)->whereIn('titulo_id', array_keys($paiDe))->groupBy('titulo_id')
            ->selectRaw('titulo_id, SUM(valor_baixa) AS soma')->pluck('soma', 'titulo_id') as $titulo => $soma) {
            $compra = (int) $compraDe[$paiDe[(int) $titulo]];
            $saida[$compra] = round(($saida[$compra] ?? 0) + (float) $soma, 2);
        }

        return $saida;
    }

    /**
     * Parcelas a pagar da compra no Financeiro (o título da compra e os "restantes" de baixa
     * parcial), da primeira para a última. Lista vazia sem o Financeiro.
     *
     * @return list<array{titulo_id:int, numero:string, vencimento:string, valor:float, aberto:float, status:string}>
     */
    public function parcelas(int $businessId, int $compraId): array
    {
        if (! self::temFinanceiro()) {
            return [];
        }
        $base = fn () => DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'pagar')
            ->whereNull('deleted_at');
        $todos = $base()->where('origem', 'compra')->where('origem_id', $compraId)->get();
        $fronteira = $todos->pluck('id')->all();
        // Restantes de baixa parcial (títulos filhos), até 12 níveis — a mesma cadeia da venda. E a conta que ficou de um
        // abatimento anterior: é ela que ainda se deve por esta compra.
        for ($nivel = 0; $nivel < 12 && $fronteira !== []; $nivel++) {
            $filhos = $base()->whereNotIn('id', $todos->pluck('id')->all())
                ->where(fn ($q) => $q->whereIn('titulo_pai_id', $fronteira)->orWhereIn('id', $this->contasDosAbatimentos($businessId, $todos->pluck('id')->all())))->get();
            $todos = $todos->concat($filhos);
            $fronteira = $filhos->pluck('id')->all();
        }

        return $todos
            ->filter(fn ($t) => $t->status !== 'cancelado')
            ->sortBy(fn ($t) => sprintf('%s-%010d', (string) $t->vencimento, (int) $t->id))
            ->map(fn ($t) => [
                'titulo_id' => (int) $t->id,
                'numero' => (string) $t->numero,
                'vencimento' => substr((string) $t->vencimento, 0, 10),
                'valor' => round((float) $t->valor_total, 2),
                'aberto' => in_array($t->status, ['quitado', 'cancelado'], true) ? 0.0 : round((float) $t->valor_aberto, 2),
                'status' => (string) $t->status,
            ])
            ->values()
            ->all();
    }

    // ── Abater na hora ───────────────────────────────────────────────────────────────────────

    /** A empresa ligou `acerto_da_devolucao`: escolher "abater" já desconta da conta da compra, sem agrupar à mão. */
    public static function abateNaHora(int $businessId): bool
    {
        return app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada($businessId, 'acerto_da_devolucao')
            && class_exists(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class) && \Modules\Financeiro\Services\AgrupamentoDeTitulos::disponivel();
    }

    /**
     * Agrupa a parcela da devolução com as da compra, da que vence primeiro em diante, só até cobrir o valor: as outras
     * não mudam. O mesmo AgrupamentoDeTitulos do botão Agrupar. Se o Financeiro recusar (parcela sem aprovação, por
     * exemplo), a devolução vale do mesmo jeito e o motivo fica à vista.
     *
     * @return array{agrupado_id?:int, agrupado_em?:string, agrupar_com?:list<string>, agrupamento_pendente?:string}
     */
    private function abater(int $businessId, int $compraId, int $tituloDaDevolucao, float $valor, int $userId): array
    {
        $usadas = [];
        $falta = $valor;
        foreach ($this->parcelas($businessId, $compraId) as $p) {
            if ($p['aberto'] > self::EPS && $falta > self::EPS) {
                $usadas[] = $p;
                $falta = round($falta - $p['aberto'], 2);
            }
        }
        if ($usadas === []) {
            return ['agrupamento_pendente' => 'A compra não tem mais parcela a pagar em aberto.'];
        }
        try {
            $g = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)
                ->agrupar($businessId, [...array_column($usadas, 'titulo_id'), $tituloDaDevolucao], $userId);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return ['agrupamento_pendente' => $e->getMessage()];
        }

        return ['agrupado_id' => (int) $g['agrupamento_id'], 'agrupado_em' => (string) $g['numero'], 'agrupar_com' => array_column($usadas, 'numero')];
    }

    /** O agrupamento que o sistema fez para esta devolução, se ainda vale. */
    private function abatimento(int $businessId, DevolucaoOcorrencia $ocorrencia): ?object
    {
        $id = (int) (((array) $ocorrencia->financeiro_dados)['agrupado_id'] ?? 0);

        return $id === 0 ? null : DB::table('fin_titulo_agrupamentos')->where('business_id', $businessId)->where('id', $id)->whereNull('desfeito_em')->first();
    }

    /**
     * As contas a pagar que nasceram de agrupamentos em que o lado a pagar é todo destas parcelas. Agrupada com a de outra
     * compra, a conta não é só desta: quem abate é o Financeiro.
     *
     * @param  list<int>  $titulos
     * @return list<int>
     */
    private function contasDosAbatimentos(int $businessId, array $titulos): array
    {
        if (! Schema::hasTable('fin_titulo_agrupamento_itens')) {
            return [];
        }

        return DB::table('fin_titulo_agrupamentos as g')->where('g.business_id', $businessId)->whereNull('g.desfeito_em')->whereNotNull('g.titulo_id')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('fin_titulo_agrupamento_itens as i')->whereColumn('i.agrupamento_id', 'g.id')->where('i.business_id', $businessId)->whereIn('i.titulo_id', $titulos))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('fin_titulo_agrupamento_itens as o')->whereColumn('o.agrupamento_id', 'g.id')->where('o.business_id', $businessId)->where('o.tipo', 'pagar')->whereNotIn('o.titulo_id', $titulos))
            ->pluck('g.titulo_id')->map(fn ($id): int => (int) $id)->all();
    }

    // ── Peças ────────────────────────────────────────────────────────────────────────────────

    /** @return array{valor:string, rotulo:string, descricao:string, bloqueio:?string} */
    private function opcao(string $valor, string $descricao, ?string $bloqueio): array
    {
        return [
            'valor' => $valor,
            'rotulo' => DevolucaoOcorrencia::FIN_OPCOES_COMPRA[$valor],
            'descricao' => $descricao,
            'bloqueio' => $bloqueio,
        ];
    }

    /** O que a devolução ainda tem a acertar (total − pagamentos). */
    private function devido(int $businessId, Transaction $devolucao): float
    {
        $pago = (float) DB::table('transaction_payments')->where('business_id', $businessId)->where('transaction_id', $devolucao->id)->sum('amount');

        return round(max(0.0, (float) $devolucao->final_total - $pago), 2);
    }

    /** @return array{id:int, numero:string} */
    private function lancarParcela(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $acumulador, float $valor, string $forma, string $vencimento, bool $agrupar, int $userId): array
    {
        if (! self::temFinanceiro()) {
            throw new DevolucaoCompraRecusada('A parcela a receber precisa do módulo Financeiro.');
        }
        $contato = DB::table('contacts')->where('business_id', $businessId)->where('id', $acumulador->contact_id)->first(['id', 'name', 'supplier_business_name']);
        if ($contato === null) {
            throw new DevolucaoCompraRecusada('A compra não tem fornecedor cadastrado nesta empresa.');
        }
        try {
            $titulo = app(\Modules\Financeiro\Services\ParcelaDeDevolucaoAReceber::class)->lancar($businessId, [
                'ocorrencia_id' => (int) $ocorrencia->id,
                'numero' => (string) $ocorrencia->numero,
                'contato_id' => (int) $contato->id,
                'fornecedor' => (string) (($contato->supplier_business_name ?? '') ?: ($contato->name ?? 'Fornecedor')),
                'valor' => number_format($valor, 2, '.', ''),
                'vencimento' => $vencimento,
                'forma' => $forma,
                'criado_por' => $userId,
                'agrupar' => $agrupar,
            ]);
        } catch (\InvalidArgumentException $e) {
            throw new DevolucaoCompraRecusada($e->getMessage());
        }

        return ['id' => (int) $titulo->id, 'numero' => (string) $titulo->numero];
    }

    /**
     * O adiantamento na devolução que sobe o saldo com o fornecedor (do jeito do
     * TransactionPaymentController::store: número de referência e evento para a conta).
     */
    private function creditar(int $businessId, Transaction $devolucao, float $valor, string $numero, string $nota, int $userId): int
    {
        $ref = $this->transactionUtil->setAndGetReferenceCount('purchase_payment', $businessId);
        $pagamento = TransactionPayment::create([
            'business_id' => $businessId,
            'transaction_id' => $devolucao->id,
            'amount' => number_format($valor, 2, '.', ''),
            'is_return' => 0,
            'method' => 'advance',
            'transaction_no' => $numero,
            'paid_on' => now()->format('Y-m-d H:i:s'),
            'created_by' => $userId > 0 ? $userId : $devolucao->created_by,
            'payment_for' => $devolucao->contact_id,
            'note' => $nota,
            'payment_ref_no' => $this->transactionUtil->generateReferenceNumber('purchase_payment', $ref, $businessId),
        ]);
        event(new TransactionPaymentAdded($pagamento, ['transaction_type' => 'purchase_return', 'amount' => $pagamento->amount, 'method' => 'advance']));
        $this->transactionUtil->updatePaymentStatus($devolucao->id, $devolucao->final_total);

        return (int) $pagamento->id;
    }
}
