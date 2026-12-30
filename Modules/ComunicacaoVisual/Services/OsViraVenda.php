<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\InvoiceScheme;
use App\Product;
use App\Utils\ContactUtil;
use App\Utils\TransactionUtil;
use App\Variation;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Entities\OrcamentoItem;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\NfeBrasil\Services\Tributacao\NaturezaFiscalService;

/**
 * OS de comunicação visual concluída → UMA venda do core (B1 da auditoria de uso, 2026-12-06).
 *
 * Desenho aprovado pelo [W]: uma venda (`transactions`, type=sell, status=final) com as linhas
 * separadas em dois produtos que a empresa cadastra no core, achados pelo SKU da config:
 *   - MATERIAL (`sku_material`): uma linha por peça do orçamento = subtotal da peça + acabamentos
 *     dela; e uma linha "Adicionais" com o `extras` positivo. Sai na NF-e (ICMS).
 *   - SERVIÇO  (`sku_servico`):  uma linha "Instalação" com o `custo_instalacao`. Sai na NFS-e (ISS).
 *   - `custo_entrega` vira o frete da venda (`shipping_charges`), que a separação da NF-e/NFS-e já
 *     manda inteiro para a NF-e (SeparacaoNotasDaVenda, regra [W] 2026-10-21).
 *   - `desconto` (e `extras` negativo) vira o desconto fixo da venda.
 * Quem separa a venda em NF-e + NFS-e é o NfeBrasil (SeparacaoNotasDaVenda); quem cria o título a
 * receber é o Financeiro (TransactionObserver). Nada disso é reimplementado aqui.
 * Com a função "faturar_os" ligada na empresa, os dois produtos que faltarem nascem na primeira venda, sem
 * estoque, sem preço e com o fiscal pendente do contador (`ProdutosDoFaturamento`).
 *
 * REGRA MESTRE de valor (proibicoes.md): NENHUM preço é recalculado. As linhas copiam os valores já
 * gravados no orçamento aceito; o `final_total` da venda É o `total` do orçamento, lido do banco. A
 * soma em centavos (linhas + frete − desconto) tem de bater com esse total, ou a venda não nasce.
 * Uma linha por produto, quantidade 1: o núcleo não aceita dois itens do mesmo produto numa venda
 * (UNIQUE `uk_tsl_dup_prevent` = transaction_id + product_id + variation_id). Então as peças e os
 * adicionais somam numa linha de material, e a nota da linha lista cada peça com o seu valor; a
 * instalação é a linha de serviço. Dividir por m² arredondaria centavo, por isso quantidade 1.
 *
 * Visita de instalação perdida por causa do cliente (US-COMVIS-025) entra como mais uma linha de serviço e soma ao
 * total; sem visita a cobrar, a venda é idêntica à de antes.
 *
 * OS cancelada com valor a cobrar (US-COMVIS-026) vira uma venda desse valor, mais a visita perdida e a arte extra já feitas,
 * numa linha de serviço.
 *
 * Estoque: não mexe. Produto com controle de estoque é recusado (a baixa de material da CV é outra
 * conversa, com dupla prova própria).
 *
 * Tributação: só classifica a linha (material × serviço). TODO(contador · US-COMVIS-006): natureza
 * fiscal dos dois produtos, item da LC 116, CFOP, CST e alíquota do CNAE 1813. Este serviço só chama
 * `NaturezaFiscalService::marcarPendente`, que nunca decide e nunca desfaz decisão (D-NATUREZA).
 *
 * Idempotente: trava a OS (`lockForUpdate`); OS com `transaction_id` devolve a mesma venda.
 * Tier 0 (ADR 0093): toda leitura tem `business_id` explícito; nada de outra empresa entra.
 */
final class OsViraVenda
{
    public const SOURCE = 'comunicacao_visual';

    /** O que se soma ao orçamento aceito, já com o valor combinado (US-COMVIS-025, 035 e 065). */
    public const COBRADOS_NA_VENDA = ['visita_improdutiva', 'instalacao_incompleta', 'alteracao_arte', 'extra_no_local'];

    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly ContactUtil $contactUtil,
    ) {}

    /** Ligado para todas pela configuração, ou só nesta empresa pela função "faturar_os" (US-COMVIS-084). */
    public static function ligado(int $businessId): bool
    {
        return (bool) config('comunicacao-visual.faturamento.ligado') || app(RecursosDaGrafica::class)->ligado($businessId, 'faturar_os');
    }

    /**
     * Esta OS pode virar venda? A da loja de uma campanha em rede (G14) pede também a chave "faturar_por_loja", que espera a
     * regra do contador: cada loja tem CNPJ e cobrança dela, e ligar a venda da OS não pode cobrar por loja sozinha.
     */
    public static function ligadoNaOs(int $businessId, int $osId): bool
    {
        return self::ligado($businessId) && (app(RecursosDaGrafica::class)->ligado($businessId, 'faturar_por_loja') || ! self::deCampanha($businessId, $osId));
    }

    private static function deCampanha(int $businessId, int $osId): bool
    {
        return DB::table('comvis_campanha_lojas')->where('business_id', $businessId)->where('os_id', $osId)->exists();
    }

    private static function exigirPorLoja(int $businessId, int $osId): void
    {
        self::ligadoNaOs($businessId, $osId) || throw new \DomainException('A cobrança por loja da campanha está desligada nesta empresa.');
    }

    /**
     * @return array{0: int, 1: bool} id da venda e se ela foi criada agora
     *
     * @throws \DomainException motivo de não faturar (flag desligada, OS não concluída, cadastro faltando, total não bate)
     */
    public function faturar(int $businessId, int $osId, ?int $userId = null): array
    {
        if (! self::ligado($businessId)) {
            throw new \DomainException('Faturamento da Comunicação Visual desligado.');
        }

        return DB::transaction(function () use ($businessId, $osId, $userId) {
            $os = Os::query()->where('business_id', $businessId)->whereKey($osId)->lockForUpdate()->firstOrFail();
            if ($os->transaction_id !== null) {
                return [(int) $os->transaction_id, false];
            }
            self::exigirPorLoja($businessId, $osId);
            if (! in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
                throw new \DomainException(NumeroDaOs::com($os->numero)." ainda não está concluída.");
            }
            if ($os->orcamento_id === null) {
                throw new \DomainException(NumeroDaOs::com($os->numero)." não tem orçamento aceito: não há valor para faturar.");
            }

            $orc = Orcamento::query()->where('business_id', $businessId)->whereKey($os->orcamento_id)->firstOrFail();
            if ($orc->status !== 'aprovado') {
                throw new \DomainException("Orçamento {$orc->numero} não está aprovado.");
            }
            if ($os->status_etapa === 'cancelada') { // só o que se combinou cobrar pelo que já estava feito (US-COMVIS-026)
                $venda = $this->gravarVenda($businessId, $os, $orc, $this->cancelamento($businessId, $os), $userId, NumeroDaOs::com($os->numero)." cancelada · orçamento {$orc->numero}");
                $os->forceFill(['transaction_id' => (int) $venda->id])->save();

                return [(int) $venda->id, true];
            }
            $itens = OrcamentoItem::query()->where('business_id', $businessId)
                ->where('orcamento_id', $orc->id)->orderBy('ordem')->orderBy('id')->get();

            // US-COMVIS-046: o que as entregas já cobraram sai da venda final. Sem entrega faturada, nada muda.
            $cobrado = FaturaPorEntrega::cobrado($businessId, (int) $os->id);
            $porItem = $cobrado === [] ? [] : DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $os->id)->pluck('id', 'orcamento_item_id')->all();
            $descontar = fn (OrcamentoItem $i): int => $cobrado[(int) ($porItem[$i->id] ?? 0)] ?? 0;
            $plano = self::montar(
                $itens->map(fn (OrcamentoItem $i) => [
                    'descricao' => (string) $i->descricao,
                    'largura_m' => $i->largura_m, 'altura_m' => $i->altura_m,
                    'quantidade' => (int) $i->quantidade, 'area_m2' => $i->area_m2,
                    'subtotal' => $descontar($i) === 0 ? (string) $i->subtotal
                        : self::decimal(self::centavos((string) $i->subtotal) + self::centavos((string) ($i->valor_acabamentos ?? 0)) - $descontar($i)),
                    'valor_acabamentos' => $descontar($i) === 0 ? (string) ($i->valor_acabamentos ?? 0) : '0',
                ])->all(),
                [
                    'extras' => (string) $orc->extras, 'custo_instalacao' => (string) $orc->custo_instalacao,
                    'custo_entrega' => (string) $orc->custo_entrega, 'desconto' => (string) $orc->desconto,
                    'total' => $cobrado === [] ? (string) $orc->total : self::decimal(self::centavos((string) $orc->total) - (int) array_sum($cobrado)),
                ],
                $this->visitasACobrar($businessId, (int) $os->id),
            );

            $venda = $this->gravarVenda($businessId, $os, $orc, $plano, $userId, NumeroDaOs::com($os->numero)." · orçamento {$orc->numero}".($cobrado === [] ? '' : ' · parte final'));

            $os->forceFill(['transaction_id' => (int) $venda->id])->save();

            return [(int) $venda->id, true];
        }, 3);
    }

    /**
     * Venda das peças de uma entrega em partes (US-COMVIS-046). Idempotente: a mesma entrega devolve a mesma venda.
     *
     * @return array{0: int, 1: float, 2: bool} id da venda, valor e se foi criada agora
     *
     * @throws \DomainException faturamento desligado, OS já faturada, nada novo a cobrar, ou o desconto não caberia no fim
     */
    public function faturarEntrega(int $businessId, int $entregaId, ?int $userId = null): array
    {
        if (! self::ligado($businessId)) {
            throw new \DomainException('Faturamento da Comunicação Visual desligado.');
        }
        // UC-CVFPE-05: a OS da entrega sai antes de abrir a gravação, para a trava ser a primeira leitura lá dentro. Com a
        // entrega lida antes da trava, a segunda cobrança esperava a vez mas enxergava o banco de antes da primeira, e as
        // duas entregas cobravam o mesmo saldo.
        $osId = (int) (DB::table('comvis_entregas')->where('business_id', $businessId)->where('id', $entregaId)->where('tipo', 'entrega')->value('os_id')
            ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(Os::class, [$entregaId]));

        return DB::transaction(function () use ($businessId, $entregaId, $osId, $userId) {
            $os = Os::query()->where('business_id', $businessId)->whereKey($osId)->lockForUpdate()->firstOrFail();
            $ja = DB::table('comvis_faturas_parciais')->where('business_id', $businessId)->where('entrega_id', $entregaId)->first();
            if ($ja !== null) {
                return [(int) $ja->transaction_id, (float) $ja->valor, false];
            }
            self::exigirPorLoja($businessId, (int) $os->id);
            if ($os->transaction_id !== null || $os->orcamento_id === null || $os->status_etapa === 'cancelada') {
                throw new \DomainException("A ".NumeroDaOs::com($os->numero)." já foi faturada, foi cancelada ou não tem orçamento.");
            }
            $orc = Orcamento::query()->where('business_id', $businessId)->whereKey($os->orcamento_id)->firstOrFail();
            $itens = DB::table('comvis_os_itens as i')->join('comvis_orcamento_itens as q', fn ($j) => $j->on('q.id', '=', 'i.orcamento_item_id')->on('q.business_id', '=', 'i.business_id'))
                ->where('i.business_id', $businessId)->where('i.os_id', $os->id)->orderBy('i.ordem')->get(['i.id', 'i.descricao', 'i.quantidade', 'q.subtotal', 'q.valor_acabamentos'])->keyBy('id');
            $pecas = $itens->map(fn ($i) => ['cent' => self::centavos((string) $i->subtotal) + self::centavos((string) ($i->valor_acabamentos ?? '0')), 'quantidade' => (int) $i->quantidade])->all();
            $entregue = array_map(fn (array $p) => $p['entregue'], app(EntregasDaOs::class)->saldo($businessId, (int) $os->id));
            $cobrado = FaturaPorEntrega::cobrado($businessId, (int) $os->id);
            $agora = FaturaPorEntrega::parcela($pecas, $entregue, $cobrado);
            if ($agora === []) {
                throw new \DomainException('Não há valor novo para cobrar nesta entrega.');
            }
            $resta = array_sum(array_column($pecas, 'cent')) - array_sum($cobrado) - array_sum($agora) + max(self::centavos((string) $orc->extras), 0) + max(self::centavos((string) $orc->custo_instalacao), 0)
                + max(self::centavos((string) $orc->custo_entrega), 0) - max(self::centavos((string) $orc->desconto), 0) - max(-self::centavos((string) $orc->extras), 0);
            if ($resta <= 0) {
                throw new \DomainException('Esta é a última parte do pedido: ela sai na venda da OS, ao concluir.');
            }
            $linhas = [];
            foreach ($agora as $id => $cent) {
                $linhas[] = $itens[$id]->descricao.': R$ '.self::num($cent / 100, 2);
            }
            $valor = array_sum($agora) / 100;
            $plano = ['linhas' => [['natureza' => 'mercadoria', 'valor' => $valor, 'nota' => implode(' · ', $linhas)]], 'soma_linhas' => $valor, 'frete' => 0.0, 'desconto' => 0.0, 'final_total' => $valor];
            $venda = $this->gravarVenda($businessId, $os, $orc, $plano, $userId, NumeroDaOs::com($os->numero)." · orçamento {$orc->numero} · entrega {$entregaId}");
            DB::table('comvis_faturas_parciais')->insert(['business_id' => $businessId, 'os_id' => $os->id, 'entrega_id' => $entregaId, 'transaction_id' => $venda->id,
                'itens_json' => json_encode($agora), 'valor' => $valor, 'created_at' => now(), 'updated_at' => now()]);

            return [(int) $venda->id, $valor, true];
        }, 3); // o número da venda é disputado com o caixa: se o banco desfizer, repete
    }

    /**
     * A OS foi entregue com a função já ligada e a venda não nasceu (cadastro faltando, total que não bate). A ficha avisa
     * e deixa tentar de novo. A entregue antes de ligar não entra: a venda dela pode ter sido lançada à mão.
     */
    public function faltouNascer(int $businessId, Os $os): bool
    {
        if ($os->status_etapa !== 'concluida' || $os->transaction_id !== null || $os->orcamento_id === null || $os->data_conclusao === null || ! self::ligadoNaOs($businessId, (int) $os->id)) {
            return false;
        }

        return $this->entregueComAFuncao($businessId, $os) === true;
    }

    /**
     * A ficha pode prometer a venda desta OS? Com a função desligada, não. E não para a OS entregue antes de a função ligar
     * na empresa: essa não vira venda sozinha e pode ter sido lançada à mão, então a ficha segue mandando lançar.
     */
    public function prometeVenda(int $businessId, int $osId): bool
    {
        if (! self::ligadoNaOs($businessId, $osId)) {
            return false;
        }
        $os = Os::query()->where('business_id', $businessId)->whereKey($osId)->first();

        return $os === null || $os->status_etapa !== 'concluida' || $os->transaction_id !== null || $this->entregueComAFuncao($businessId, $os) !== false;
    }

    /**
     * A OS foi entregue com a função já ligada nesta empresa? A entregue antes não virou venda sozinha. No dia em que a
     * função ligou vale a hora em que a etapa foi gravada como entregue, lida da trilha da OS (a mesma do histórico da
     * ficha); sem trilha, a última gravação da OS. Nulo quando a venda está ligada só pela configuração, que não tem dia
     * de ligar.
     */
    private function entregueComAFuncao(int $businessId, Os $os): ?bool
    {
        $desde = DB::table('comvis_recursos')->where('business_id', $businessId)->where('recurso', 'faturar_os')->where('ligado', true)->value('updated_at');
        if ($desde === null || $os->data_conclusao === null) {
            return null;
        }
        [$desde, $dia] = [\Illuminate\Support\Carbon::parse($desde), \Illuminate\Support\Carbon::parse($os->data_conclusao)];
        if (! $dia->isSameDay($desde)) {
            return $dia->gt($desde);
        }
        // Tier 0 (ADR 0093): a trilha não guarda a empresa; o filtro é a própria OS, que quem chama já leu com a empresa.
        $entregue = (int) $os->business_id !== $businessId ? null : DB::table('activity_log')->where('subject_type', Os::class)->where('subject_id', $os->id)->where('event', 'updated')
            ->orderByDesc('id')->limit(50)->get(['properties', 'created_at'])
            ->first(fn ($a) => ((json_decode((string) $a->properties, true) ?: [])['attributes']['status_etapa'] ?? null) === 'concluida')?->created_at;
        $quando = $entregue !== null ? \Illuminate\Support\Carbon::parse($entregue) : $os->updated_at;

        return $quando !== null && $quando->gte($desde);
    }

    /**
     * O que a OS cancelada cobra: o combinado no cancelamento, mais a visita perdida e a arte extra já feitas. O serviço a mais
     * que não chegou a ser feito não entra. É a mesma conta do saldo da OS (SaldoDaOs).
     *
     * @return list<array{cent: int, nota: string}>
     */
    public function doCancelamento(int $businessId, Os $os): array
    {
        $combinado = self::centavos((string) DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('os_id', $os->id)->where('tipo', 'os_cancelada')->sum('valor_cobrar'));

        return [
            ...($combinado > 0 ? [['cent' => $combinado, 'nota' => "Serviço já feito na ".NumeroDaOs::com($os->numero).", cancelada"]] : []),
            ...array_map(fn (array $v) => ['cent' => self::centavos($v['valor']), 'nota' => $v['nota']], $this->visitasACobrar($businessId, (int) $os->id, ['extra_no_local'])),
        ];
    }

    /** @return array<string, mixed> plano de uma linha de serviço com o que se cobra da OS cancelada */
    private function cancelamento(int $businessId, Os $os): array
    {
        $partes = $this->doCancelamento($businessId, $os);
        if ($partes === []) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." foi cancelada sem valor a cobrar.");
        }
        $valor = array_sum(array_column($partes, 'cent')) / 100;
        $nota = count($partes) === 1 ? $partes[0]['nota'] : implode("\n", array_map(fn (array $p) => $p['nota'].' = '.self::num($p['cent'] / 100, 2), $partes));

        return ['linhas' => [['natureza' => 'servico', 'valor' => $valor, 'nota' => $nota]], 'soma_linhas' => $valor, 'frete' => 0.0, 'desconto' => 0.0, 'final_total' => $valor];
    }

    /** Quem vendeu recebe a comissão da venda como em qualquer outra; vendedor de outra empresa não entra (Tier 0). */
    private function vendedor(int $businessId, Os $os): ?int
    {
        return $os->vendedor_id === null ? null : (DB::table('users')->where('id', $os->vendedor_id)->where('business_id', $businessId)->whereNull('deleted_at')->value('id'));
    }

    /**
     * O que falta pagar vira as parcelas combinadas no orçamento ("30,60,90" dias), em centavos: a última leva a sobra.
     *
     * @return list<array{valor: string, vencimento: string, forma_pagamento: string}>
     */
    public static function parcelas(int $falta, string $dias, \Illuminate\Support\Carbon $de): array
    {
        $prazos = array_values(array_filter(array_map('trim', explode(',', $dias)), fn (string $d) => $d !== ''));
        if ($falta < count($prazos) || $prazos === []) {
            return [];
        }
        $parte = intdiv($falta, count($prazos));

        return array_map(fn (int $k, string $d) => ['valor' => self::decimal($k === count($prazos) - 1 ? $falta - $parte * $k : $parte),
            'vencimento' => $de->copy()->addDays((int) $d)->toDateString(), 'forma_pagamento' => 'outro'], array_keys($prazos), $prazos);
    }

    /** @param array<string, mixed> $plano saída de `montar` */
    private function gravarVenda(int $businessId, Os $os, Orcamento $orc, array $plano, ?int $userId, string $nota): \App\Transaction
    {
        $skus = [(string) config('comunicacao-visual.faturamento.sku_material'), (string) config('comunicacao-visual.faturamento.sku_servico')];
        $this->produtosDaPrimeiraVenda($businessId, $skus);
        $material = $this->produto($businessId, $skus[0]);
        $servico = $this->produto($businessId, $skus[1]);

        $local = $this->localQueNumera($businessId);
        $cliente = $this->cliente($businessId, $orc->contato_id);
        $business = Business::query()->findOrFail($businessId);
        $autor = $userId ?? (int) $business->owner_id;

        $linhas = array_map(fn (array $l) => [
            'product_id' => $l['natureza'] === 'servico' ? $servico['product_id'] : $material['product_id'],
            'variation_id' => $l['natureza'] === 'servico' ? $servico['variation_id'] : $material['variation_id'],
            'quantity' => 1,
            'unit_price' => $l['valor'],
            'unit_price_inc_tax' => $l['valor'],
            'item_tax' => 0,
            'tax_id' => null,
            'sell_line_note' => $l['nota'],
        ], $plano['linhas']);

        $venda = $this->transactionUtil->createSellTransaction($businessId, [
            'location_id' => (int) $local->id,
            'status' => 'final',
            'contact_id' => (int) $cliente->id,
            'transaction_date' => now()->format('Y-m-d H:i:s'),
            'final_total' => $plano['final_total'],
            'discount_type' => 'fixed',
            'discount_amount' => $plano['desconto'],
            'shipping_charges' => $plano['frete'],
            'source' => self::SOURCE,
            'commission_agent' => $this->vendedor($businessId, $os),
            'staff_note' => $nota,
            // US-COMVIS-043: o pedido de compra do cliente vai na observação da venda, que sai na cobrança.
            ...(empty($orc->pedido_cliente) ? [] : ['sale_note' => 'Pedido de compra do cliente: '.$orc->pedido_cliente]),
            'is_direct_sale' => 1,
        ], ['total_before_tax' => $plano['soma_linhas'], 'tax' => 0], $autor, false);

        $this->transactionUtil->createOrUpdateSellLines($venda, $linhas, (int) $local->id, false, null, [], false);
        // Sem pagamento lançado: o próprio núcleo deixa a venda "a receber" e o Financeiro cria o título.
        $this->transactionUtil->updatePaymentStatus($venda->id, $venda->final_total);

        // US-COMVIS-081: o sinal que o cliente já pagou entra como pagamento, e só o saldo fica a receber.
        app(SaldoDaOs::class)->lancarNaVenda($businessId, (int) $os->id, $venda, $autor);

        // US-COMVIS-084: o saldo sai nas parcelas combinadas; sem combinado, continua um título só.
        if (! empty($orc->parcelas_dias) && $os->status_etapa !== 'cancelada') {
            $pago = self::centavos((string) DB::table('transaction_payments')->where('business_id', $businessId)->where('transaction_id', $venda->id)->sum('amount'));
            app(\App\Services\Sells\PlanoDeParcelasDaVenda::class)->gravar($venda, self::parcelas(self::centavos((string) $venda->final_total) - $pago, (string) $orc->parcelas_dias, now()));
        }

        // Só aponta o caso para o contador; nunca decide nem desfaz decisão (D-NATUREZA).
        if (NaturezaFiscalService::disponivel()) {
            $natureza = app(NaturezaFiscalService::class);
            $natureza->marcarPendente($businessId, $material['product_id']);
            $natureza->marcarPendente($businessId, $servico['product_id']);
        }

        return $venda;
    }

    /**
     * O plano da venda a partir do orçamento aceito, sem banco. Tudo em centavos inteiros.
     * `pecas` é o detalhe de cada parcela; `linhas` agrupa as parcelas por natureza (uma por produto).
     *
     * @param  list<array{descricao:string,largura_m:mixed,altura_m:mixed,quantidade:int,area_m2:mixed,subtotal:string,valor_acabamentos:string}>  $itens
     * @param  array{extras:string,custo_instalacao:string,custo_entrega:string,desconto:string,total:string}  $cab
     * @param  list<array{valor:string,nota:string}>  $visitas  visita perdida por causa do cliente (US-COMVIS-025): soma ao total aceito, como serviço
     * @return array{pecas: list<array{natureza:string,valor:float,nota:string}>, linhas: list<array{natureza:string,valor:float,nota:string}>, soma_linhas: float, frete: float, desconto: float, final_total: float}
     *
     * @throws \DomainException a soma não bate com o total aceito
     */
    public static function montar(array $itens, array $cab, array $visitas = []): array
    {
        $linhas = [];
        foreach ($itens as $i) {
            $cent = self::centavos($i['subtotal']) + self::centavos($i['valor_acabamentos']);
            if ($cent <= 0) {
                continue;
            }
            $medida = ($i['largura_m'] !== null && $i['altura_m'] !== null)
                ? sprintf(' · %s × %s m × %d (%s m²)', self::num($i['largura_m'], 3), self::num($i['altura_m'], 3), $i['quantidade'], self::num($i['area_m2'] ?? 0, 3))
                : sprintf(' · %d un', $i['quantidade']);
            $linhas[] = ['natureza' => 'mercadoria', 'cent' => $cent, 'nota' => $i['descricao'].$medida];
        }

        $extras = self::centavos($cab['extras']);
        if ($extras > 0) {
            $linhas[] = ['natureza' => 'mercadoria', 'cent' => $extras, 'nota' => 'Adicionais do orçamento'];
        }
        $instalacao = self::centavos($cab['custo_instalacao']);
        if ($instalacao > 0) {
            $linhas[] = ['natureza' => 'servico', 'cent' => $instalacao, 'nota' => 'Instalação'];
        }
        $cobrancas = 0;
        foreach ($visitas as $v) {
            if (($cent = self::centavos($v['valor'])) > 0) {
                $linhas[] = ['natureza' => 'servico', 'cent' => $cent, 'nota' => $v['nota']];
                $cobrancas += $cent;
            }
        }
        if ($linhas === []) {
            throw new \DomainException('Orçamento sem valor a faturar.');
        }

        $frete = max(self::centavos($cab['custo_entrega']), 0);
        $desconto = max(self::centavos($cab['desconto']), 0) + max(-$extras, 0);
        $soma = (int) array_sum(array_column($linhas, 'cent'));
        $total = self::centavos($cab['total']) + $cobrancas;

        if ($soma + $frete - $desconto !== $total) {
            throw new \DomainException(sprintf(
                'Linhas (%s) + frete (%s) − desconto (%s) não batem com o total aceito do orçamento (%s). Venda não criada.',
                self::num($soma / 100, 2), self::num($frete / 100, 2), self::num($desconto / 100, 2), self::num($total / 100, 2)
            ));
        }

        $agrupadas = [];
        foreach (['mercadoria', 'servico'] as $natureza) {
            $doLado = array_values(array_filter($linhas, fn (array $l) => $l['natureza'] === $natureza));
            if ($doLado === []) {
                continue;
            }
            $agrupadas[] = [
                'natureza' => $natureza,
                'valor' => (float) (array_sum(array_column($doLado, 'cent')) / 100),
                'nota' => implode("\n", array_map(fn (array $l) => $l['nota'].' = '.self::num($l['cent'] / 100, 2), $doLado)),
            ];
        }

        return [
            'pecas' => array_map(fn (array $l) => ['natureza' => $l['natureza'], 'valor' => (float) ($l['cent'] / 100), 'nota' => $l['nota']], $linhas),
            'linhas' => $agrupadas,
            'soma_linhas' => (float) ($soma / 100),
            'frete' => (float) ($frete / 100),
            'desconto' => (float) ($desconto / 100),
            'final_total' => (float) ($total / 100),
        ];
    }

    /**
     * @param  list<string>  $menos  tipos que não entram
     * @return list<array{valor:string,nota:string}> visitas perdidas e alterações de arte além do combinado, que o cliente paga; vazio quando não houve
     */
    private function visitasACobrar(int $businessId, int $osId, array $menos = []): array
    {
        return DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('os_id', $osId)
            ->whereIn('tipo', array_values(array_diff(self::COBRADOS_NA_VENDA, $menos)))->where('valor_cobrar', '>', 0)->orderBy('id')->get(['tipo', 'valor_cobrar', 'motivo', 'created_at'])
            ->map(fn ($m) => ['valor' => (string) $m->valor_cobrar, 'nota' => (['alteracao_arte' => 'Alteração de arte em ', 'extra_no_local' => $m->motivo.', aceito em '][$m->tipo] ?? 'Visita de instalação sem conclusão em ').\Illuminate\Support\Carbon::parse($m->created_at)->format('d/m/Y')])->all();
    }

    /** Valor decimal gravado (string "123.45") em centavos, sem passar por float. */
    private static function centavos(mixed $v): int
    {
        $s = trim((string) ($v ?? '0'));
        if ($s === '') {
            return 0;
        }
        $neg = str_starts_with($s, '-');
        $s = ltrim($s, '-+');
        [$int, $dec] = array_pad(explode('.', $s, 2), 2, '');
        $dec = substr(str_pad($dec, 3, '0'), 0, 3);
        $c = ((int) $int) * 100 + intdiv((int) $dec, 10) + (((int) $dec) % 10 >= 5 ? 1 : 0);

        return $neg ? -$c : $c;
    }

    private static function decimal(int $cent): string
    {
        return sprintf('%s%d.%02d', $cent < 0 ? '-' : '', intdiv(abs($cent), 100), abs($cent) % 100);
    }

    private static function num(mixed $v, int $casas): string
    {
        return number_format((float) $v, $casas, ',', '.');
    }

    /**
     * US-COMVIS-089: a função "faturar_os" nasce ligada, então a empresa que nunca a ligou na tela ainda não tem os dois
     * produtos, e eles nascem na primeira venda. Uma venda de cada vez: a linha da função fica travada até a gravação
     * fechar, e a conferência depois da trava lê o banco de agora, não o retrato do começo da gravação (UC-CVFEC-10).
     * Sem a função ligada na empresa nada muda: produto que falta segue recusando a venda.
     *
     * @param  list<string>  $skus
     *
     * @throws \DomainException outra venda criou os produtos enquanto esta esperava, e esta gravação ainda não os enxerga
     */
    private function produtosDaPrimeiraVenda(int $businessId, array $skus): void
    {
        $funcao = fn () => DB::table('comvis_recursos')->where('business_id', $businessId)->where('recurso', 'faturar_os')->where('ligado', true);
        if ($this->quantosProdutosDaVenda($businessId, $skus, false) >= 2 || ! $funcao()->exists()) {
            return;
        }
        $funcao()->lockForUpdate()->value('id');
        if ($this->quantosProdutosDaVenda($businessId, $skus, true) < 2) {
            app(ProdutosDoFaturamento::class)->garantir($businessId);
        } elseif ($this->quantosProdutosDaVenda($businessId, $skus, false) < 2) {
            throw new \DomainException('Outra venda acabou de criar os produtos da venda da OS. Crie a venda de novo.');
        }
    }

    /**
     * @phpstan-impure outra venda pode criar os produtos entre uma leitura e a outra
     *
     * @param  list<string>  $skus
     * @param  bool  $agora  lê o banco de agora, travando, e não o retrato do começo da gravação
     */
    private function quantosProdutosDaVenda(int $businessId, array $skus, bool $agora): int
    {
        return ($agora ? Product::query()->lockForUpdate() : Product::query())->where('business_id', $businessId)->whereIn('sku', $skus)->count();
    }

    /** @return array{product_id:int, variation_id:int} */
    private function produto(int $businessId, string $sku): array
    {
        $produto = $sku === '' ? null : Product::query()->where('business_id', $businessId)->where('sku', $sku)->first();
        if ($produto === null) {
            throw new \DomainException("Cadastre no core o produto de SKU {$sku} para faturar a Comunicação Visual.");
        }
        if ((int) $produto->enable_stock === 1) {
            throw new \DomainException("O produto {$sku} controla estoque; a venda da CV não baixa estoque. Desligue o controle nesse produto.");
        }
        $variacao = Variation::query()->where('product_id', $produto->id)->orderBy('id')->value('id');
        if ($variacao === null) {
            throw new \DomainException("O produto {$sku} não tem variação.");
        }

        return ['product_id' => (int) $produto->id, 'variation_id' => (int) $variacao];
    }

    /**
     * Primeiro local ativo da empresa que consegue numerar a venda.
     *
     * O núcleo numera a venda final pela série do local (`invoice_scheme_id`) ou, sem ela, pela série
     * padrão da empresa (`TransactionUtil::getInvoiceScheme`); sem nenhuma das duas ele lê propriedade
     * de nulo e a venda quebra no meio. Local sem série válida é pulado; nenhum local que numere = recusa.
     */
    private function localQueNumera(int $businessId): BusinessLocation
    {
        $temPadrao = InvoiceScheme::query()->where('business_id', $businessId)->where('is_default', 1)->exists();
        $locais = BusinessLocation::query()->where('business_id', $businessId)
            ->whereNotIn('id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId)) // US-ESTOQUE-020
            ->where('is_active', 1)->orderBy('id')->get(['id', 'invoice_scheme_id']);
        foreach ($locais as $local) {
            $serieDoLocal = (int) $local->invoice_scheme_id > 0
                && InvoiceScheme::query()->where('business_id', $businessId)->whereKey($local->invoice_scheme_id)->exists();
            if ($serieDoLocal || $temPadrao) {
                return $local;
            }
        }

        throw new \DomainException('Empresa sem local de venda ativo com numeração de venda (série) configurada.');
    }

    /** O cliente do orçamento, se for desta empresa; sem cliente, o consumidor final da empresa. */
    private function cliente(int $businessId, ?int $contatoId): Contact
    {
        if ($contatoId !== null) {
            $c = Contact::query()->where('business_id', $businessId)->whereKey($contatoId)
                ->whereIn('type', ['customer', 'both'])->first();
            if ($c === null) {
                throw new \DomainException('O cliente do orçamento não é cliente desta empresa.');
            }

            return $c;
        }
        $walkIn = $this->contactUtil->getWalkInCustomer($businessId, false);
        if ($walkIn === null) {
            throw new \DomainException('Orçamento sem cliente e empresa sem consumidor final.');
        }

        return $walkIn;
    }
}
