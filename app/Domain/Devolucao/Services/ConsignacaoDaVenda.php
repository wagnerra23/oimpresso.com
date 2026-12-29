<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Models\ConsignacaoRemessaItem;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Scopes\ScopeByBusiness;
use App\Services\Loja\Condicional;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Sells\SituacaoPagamentoVenda;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vendas › consignação (roteiro Devolução V3.2, onda 8): a remessa ao revendedor e o acerto.
 *
 * Decisões do Luiz (2026-12-14):
 *   1. A remessa sai SEM nota por padrão; ela guarda se é "com nota" (NF-e 5.917), mas a emissão da
 *      5.917 e do retorno 1.918/1.919 fica para depois do contador.
 *   2. O estoque da loja baixa na remessa; esta lista diz o que está em poder de cada revendedor
 *      (EstoqueDaRemessa: ajuste de estoque de valor 0).
 *   3. Tela própria Vendas › Consignações; o acerto abre dali e pelo filtro "Consignação" em Nova devolução.
 *   4. O vendido vira venda normal em nome do revendedor (VendaDoAcerto); a NF-e 5.102 sai dessa venda.
 *   5. Crédito do revendedor = crédito do cliente da onda 3 (saldo do contato); o que faltar fica a receber.
 *   6. Vale o preço da remessa.
 *   7. Caixa: cancelar o acerto é recusado só quando o recebimento entrou num caixa já fechado.
 *
 * O acerto (protótipo `renderAcerto`/`fecharAc`) é uma ocorrência `area = consig` (AC-0001…):
 *   - por item: Vendeu + Volta ≤ Em poder; nada informado → recusa;
 *   - o vendido e o que volta saem do ajuste da remessa (voltam à loja); o vendido sai de novo pela
 *     venda; o que volta vai ao depósito escolhido (transferência, se não for o local da remessa);
 *   - sobra em poder → a remessa continua aberta; tudo acertado → encerrada.
 * Cancelar o acerto desfaz tudo na ordem inversa e reabre a remessa.
 *
 * A CONDICIONAL da loja (UC-VLOJ-100 a 115) é o `tipo` condicional da mesma remessa: mesma baixa, mesmo acerto e mesma
 * venda. O que muda (prazo, crédito, preço, vendedora) está em `App\Services\Loja\Condicional`; as mensagens leem o tipo.
 *
 * A RESERVA (UC-VLOJ-350 a 357) é outro `tipo`: a peça fica guardada na loja, fora do saldo de venda. Tem o prazo e a
 * alçada de preço da condicional, sem a porta de crédito (nada saiu com o cliente). Sinal, entrega e etapas estão em
 * `App\Services\Loja\PedidosDaLoja`.
 *
 * REGRA MESTRE: só este serviço escreve nas quantidades da remessa. Tier 0 (ADR 0093): `business_id`
 * explícito em toda consulta; contato, local e produto conferidos contra a empresa.
 */
final class ConsignacaoDaVenda
{
    private const EPS = 0.00001;

    public function __construct(
        private readonly EstoqueDaRemessa $estoque,
        private readonly VendaDoAcerto $venda,
        private readonly TransferenciaDaExpedicao $transferencia,
        private readonly Condicional $condicional,
    ) {
    }

    /** Ligada pela empresa em Regras da loja (UC-VLOJ-812) ou pelo servidor (onda 8; lista vazia = todas). */
    public static function ligadaPara(int $businessId): bool
    {
        return self::ligadaNoServidor($businessId) || app(RegrasDaLoja::class)->ligada($businessId, 'consignacao_com_revendedora');
    }

    public static function ligadaNoServidor(int $businessId): bool
    {
        if (! config('sells.consignacao.ligada')) {
            return false;
        }
        $empresas = (array) config('sells.consignacao.business_ids', []);

        return $empresas === [] || in_array($businessId, $empresas, true);
    }

    /**
     * Uma saída, um acerto ou um cancelamento por vez na empresa, dentro de uma transação (UC-VLOJ-783). Sem a fila, dois ao mesmo
     * tempo se travavam na numeração e no estoque, e um deles recebia erro 500. A fila é um nome no banco, e não a linha da
     * empresa: a venda comum precisa dessa linha para gravar e se travaria com a gente (UC-VLOJ-784). Entra antes de abrir a
     * transação, então quem espera já lê o número e o saldo que o outro gravou. Se ainda assim o banco recusar por trava, repete.
     *
     * @template T
     *
     * @param  \Closure(): T  $fazer
     * @return T
     */
    public static function umPorVez(int $businessId, \Closure $fazer): mixed
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return DB::transaction($fazer, 3);
        }
        $fila = substr('remessa:'.$businessId.':'.DB::getDatabaseName(), 0, 64);
        $entrou = (int) (DB::selectOne('SELECT GET_LOCK(?, 20) AS ok', [$fila], false)->ok ?? 0) === 1;
        try {
            return DB::transaction($fazer, 3);
        } finally {
            if ($entrou) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS ok', [$fila], false);
            }
        }
    }

    // ── Remessa ──────────────────────────────────────────────────────────────────────────────

    /**
     * @param  array{contact_id:int, location_id:int, rota?:?string, com_nota?:bool, observacao?:?string,
     *               tipo?:string, devolver_ate?:?string, vendedora_id?:?int, chave?:?string, sem_cadastro?:bool,
     *               itens: list<array{variation_id:int, quantidade:float, preco_unitario:float}>}  $dados
     */
    public function criarRemessa(int $businessId, array $dados, int $userId): ConsignacaoRemessa
    {
        $tipo = (string) ($dados['tipo'] ?? ConsignacaoRemessa::TIPO_CONSIGNACAO);
        $condicional = in_array($tipo, [ConsignacaoRemessa::TIPO_CONDICIONAL, ConsignacaoRemessa::TIPO_RESERVA], true);
        $p = ConsignacaoRemessa::palavras($tipo);
        $this->conferirQuemLeva($businessId, (int) $dados['contact_id'], $tipo, ! empty($dados['sem_cadastro']));
        $this->conferirLocal($businessId, (int) $dados['location_id']);
        $naoVende = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->recusa($businessId, (int) $dados['location_id']); // US-ESTOQUE-020
        if ($naoVende !== null) {
            throw new ConsignacaoRecusada($naoVende);
        }
        $itens = $this->conferirItens($businessId, (int) $dados['location_id'], $dados['itens'], $p['documento']);
        $chave = self::texto($dados['chave'] ?? null, 64);
        $prazo = $condicional ? $this->condicional->prazo($dados['devolver_ate'] ?? null, $p['documento']) : null;
        $vendedora = $condicional ? $this->condicional->conferirVendedora($businessId, $dados['vendedora_id'] ?? null) : null;

        return self::umPorVez($businessId, function () use ($businessId, $dados, $itens, $userId, $tipo, $condicional, $p, $chave, $prazo, $vendedora) {
            $sequencial = 1 + (int) ConsignacaoRemessa::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->lockForUpdate()
                ->max('sequencial');
            // O mesmo envio de novo (clique duplo, rede que caiu): devolve a saída que já existe.
            $repetida = $chave === null ? null : ConsignacaoRemessa::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)->where('chave_envio', $chave)->first();
            if ($repetida !== null) {
                return $this->saidaRepetida($repetida, (int) $dados['contact_id'], $itens);
            }
            if ($condicional) {
                $this->condicional->conferirSaida($businessId, (int) $dados['contact_id'], (int) $dados['location_id'], $itens,
                    $tipo === ConsignacaoRemessa::TIPO_CONDICIONAL);
            }
            $numero = ConsignacaoRemessa::formatarNumero($sequencial, $tipo);
            $revendedor = (string) DB::table('contacts')->where('business_id', $businessId)->where('id', $dados['contact_id'])->value('name');

            $ajuste = $this->estoque->criar(
                $businessId,
                (int) $dados['location_id'],
                $numero,
                $p['saida'].' '.$numero.' · '.$revendedor,
                array_map(fn ($i) => ['product_id' => $i['product_id'], 'variation_id' => $i['variation_id'], 'quantidade' => $i['quantidade']], $itens),
                $userId,
                $condicional,
                $p['documento']
            );

            $remessa = ConsignacaoRemessa::withoutGlobalScope(ScopeByBusiness::class)->create([
                'business_id' => $businessId,
                'tipo' => $tipo,
                'sequencial' => $sequencial,
                'numero' => $numero,
                'contact_id' => (int) $dados['contact_id'],
                'vendedora_id' => $vendedora,
                'location_id' => (int) $dados['location_id'],
                'rota' => self::texto($dados['rota'] ?? null, 120),
                'com_nota' => (bool) ($dados['com_nota'] ?? false),
                'estado' => ConsignacaoRemessa::ESTADO_ABERTA,
                'saida_em' => Carbon::today()->toDateString(),
                'devolver_ate' => $prazo?->toDateString(),
                'observacao' => self::texto($dados['observacao'] ?? null, 1000),
                'stock_adjustment_id' => $ajuste['ajuste'],
                'created_by' => $userId,
                'chave_envio' => $chave,
            ]);
            foreach ($itens as $n => $i) {
                ConsignacaoRemessaItem::withoutGlobalScope(ScopeByBusiness::class)->create([
                    'business_id' => $businessId,
                    'remessa_id' => $remessa->id,
                    'product_id' => $i['product_id'],
                    'variation_id' => $i['variation_id'],
                    'quantidade' => $i['quantidade'],
                    'preco_unitario' => $i['preco_unitario'],
                    'stock_adjustment_line_id' => $ajuste['linhas'][$n] ?? null,
                ]);
            }

            return $remessa;
        });
    }

    /**
     * Mesma chave e mesmo conteúdo é o mesmo envio; se a pessoa mudou algo depois, a tela está velha.
     *
     * @param  list<array{product_id:int, variation_id:int, quantidade:float, preco_unitario:float}>  $itens
     */
    private function saidaRepetida(ConsignacaoRemessa $feita, int $contatoId, array $itens): ConsignacaoRemessa
    {
        $linha = fn ($variacao, $qtd, $preco) => sprintf('%d|%.4f|%.4f', $variacao, $qtd, $preco);
        $pedido = array_map(fn ($i) => $linha($i['variation_id'], $i['quantidade'], $i['preco_unitario']), $itens);
        $gravado = ConsignacaoRemessaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $feita->business_id)->where('remessa_id', $feita->id)->get()
            ->map(fn ($i) => $linha($i->variation_id, (float) $i->quantidade, (float) $i->preco_unitario))->all();
        sort($pedido);
        sort($gravado);
        if ((int) $feita->contact_id !== $contatoId || $pedido !== $gravado) {
            $documento = ConsignacaoRemessa::palavras($feita->tipo)['documento'];
            throw new ConsignacaoRecusada("Esta {$documento} já foi registrada ({$feita->numero}). Recarregue a tela para fazer outra.");
        }

        return $feita;
    }

    /** Cancela a remessa sem acerto valendo: a mercadoria volta inteira à loja. */
    public function cancelarRemessa(int $businessId, int $remessaId): ConsignacaoRemessa
    {
        return self::umPorVez($businessId, function () use ($businessId, $remessaId) {
            $remessa = $this->remessa($businessId, $remessaId, true);
            $documento = ConsignacaoRemessa::palavras($remessa->tipo)['documento'];
            if ($remessa->estado === ConsignacaoRemessa::ESTADO_CANCELADA) {
                throw new ConsignacaoRecusada("A {$documento} já está cancelada.");
            }
            if ($this->acertosValendo($businessId, $remessa->id) > 0) {
                throw new ConsignacaoRecusada("A {$documento} tem acerto. Cancele os acertos antes de cancelar a {$documento}.");
            }
            if ($remessa->stock_adjustment_id !== null) {
                $this->estoque->excluir($businessId, $remessa->stock_adjustment_id);
            }
            $remessa->estado = ConsignacaoRemessa::ESTADO_CANCELADA;
            $remessa->cancelada_em = Carbon::now();
            $remessa->save();

            return $remessa;
        });
    }

    // ── Acerto ───────────────────────────────────────────────────────────────────────────────

    /**
     * Fecha o acerto da remessa.
     *
     * @param  array{itens: list<array{item_id:int, vendeu:float, volta:float}>, deposito_location_id?:?int,
     *               observacao?:?string, forma?:?string, vencimento?:?string, emitir_nfe?:bool, chave?:?string,
     *               venda?:array{abater?:float, frete?:float, endereco?:?string, envio?:?string, sem_caixa?:bool}}  $dados
     */
    public function fecharAcerto(int $businessId, int $remessaId, array $dados, int $userId): DevolucaoOcorrencia
    {
        return self::umPorVez($businessId, function () use ($businessId, $remessaId, $dados, $userId) {
            $remessa = $this->remessa($businessId, $remessaId, true);
            $p = ConsignacaoRemessa::palavras($remessa->tipo);
            $chave = self::texto($dados['chave'] ?? null, 64);
            $repetido = $chave === null ? null : $this->acertoRepetido($businessId, $remessa, $chave, $dados);
            if ($repetido !== null) {
                return $repetido;
            }
            if ($remessa->estado !== ConsignacaoRemessa::ESTADO_ABERTA) {
                throw new ConsignacaoRecusada("Só {$p['documento']} aberta recebe acerto.");
            }
            $deposito = (int) ($dados['deposito_location_id'] ?? 0) ?: $remessa->location_id;
            $this->conferirLocal($businessId, $deposito);

            $itens = ConsignacaoRemessaItem::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)->where('remessa_id', $remessa->id)
                ->lockForUpdate()->get()->keyBy('id');

            $acerto = [];
            foreach ($dados['itens'] as $linha) {
                $item = $itens->get((int) $linha['item_id']);
                if ($item === null) {
                    throw new ConsignacaoRecusada("Item fora desta {$p['documento']}.");
                }
                $vendeu = round((float) $linha['vendeu'], 4);
                $volta = round((float) $linha['volta'], 4);
                if ($vendeu < 0 || $volta < 0) {
                    throw new ConsignacaoRecusada('Quantidade negativa no acerto.');
                }
                if ($vendeu + $volta > $item->emPoder() + self::EPS) {
                    throw new ConsignacaoRecusada(sprintf('Quantidade acima do que está em poder do %s (%s).', $p['quem'], self::qtd($item->emPoder())));
                }
                if ($vendeu + $volta <= self::EPS) {
                    continue;
                }
                $acerto[] = ['item' => $item, 'vendeu' => $vendeu, 'volta' => $volta];
            }
            if ($acerto === []) {
                throw new ConsignacaoRecusada('Nada informado. Informe quanto foi vendido e quanto volta.');
            }

            if (in_array($remessa->tipo, [ConsignacaoRemessa::TIPO_CONDICIONAL, ConsignacaoRemessa::TIPO_RESERVA], true)) {
                $this->conferirCreditoDoAcerto($businessId, $remessa, $acerto, (string) ($dados['forma'] ?? ''),
                    (float) ($dados['venda']['frete'] ?? 0) - (float) ($dados['venda']['abater'] ?? 0));
            }

            // 1. O vendido e o que volta saem do ajuste da remessa: voltam ao local da remessa.
            foreach ($acerto as $a) {
                if ($a['item']->stock_adjustment_line_id !== null) {
                    $this->estoque->tirar($businessId, $a['item']->stock_adjustment_line_id, $a['vendeu'] + $a['volta']);
                }
            }

            $sequencial = 1 + (int) DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)->where('area', DevolucaoOcorrencia::AREA_CONSIGNACAO)
                ->lockForUpdate()->max('sequencial');
            $numero = DevolucaoOcorrencia::formatarNumero(DevolucaoOcorrencia::AREA_CONSIGNACAO, $sequencial);
            $nota = 'Acerto '.$numero.' · '.$p['nome'].' '.$remessa->numero;

            // 2. O vendido vira venda em nome do revendedor (sai de novo do local da remessa).
            $vendidos = array_values(array_filter($acerto, fn ($a) => $a['vendeu'] > self::EPS));
            $forma = (string) ($dados['forma'] ?? '');
            $venda = null;
            if ($vendidos !== []) {
                $venda = $this->venda->criar(
                    $businessId,
                    $remessa->location_id,
                    $remessa->contact_id,
                    array_map(fn ($a) => [
                        'product_id' => (int) $a['item']->product_id,
                        'variation_id' => (int) $a['item']->variation_id,
                        'quantidade' => $a['vendeu'],
                        'preco' => (float) $a['item']->preco_unitario,
                    ], $vendidos),
                    $forma,
                    isset($dados['vencimento']) ? (string) $dados['vencimento'] : null,
                    $nota,
                    $userId,
                    $p['quem'],
                    $remessa->vendedora_id,
                    $dados['venda'] ?? []
                );
            }

            // 3. O que volta vai ao depósito escolhido.
            $transferencia = null;
            if ($deposito !== $remessa->location_id) {
                $linhas = [];
                foreach ($acerto as $a) {
                    if ($a['volta'] > self::EPS && $this->estoque->temSaldo($businessId, (int) $a['item']->product_id)) {
                        $linhas[] = ['product_id' => (int) $a['item']->product_id, 'variation_id' => (int) $a['item']->variation_id, 'quantidade' => $a['volta']];
                    }
                }
                if ($linhas !== []) {
                    try {
                        $transferencia = $this->transferencia->transferir($businessId, $remessa->location_id, $deposito, $linhas, $userId, $nota.' · volta ao estoque');
                    } catch (DevolucaoCompraRecusada $e) {
                        throw new ConsignacaoRecusada($e->getMessage());
                    }
                }
            }

            $totalVendido = $venda === null ? 0.0 : round((float) $venda['venda']->final_total, 2);
            $pendente = $venda !== null && $venda['a_receber'] > 0.004;
            $ocorrencia = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->create([
                'business_id' => $businessId,
                'area' => DevolucaoOcorrencia::AREA_CONSIGNACAO,
                'sequencial' => $sequencial,
                'numero' => $numero,
                'origem_transaction_id' => (int) $remessa->stock_adjustment_id,
                'acumulador_transaction_id' => $venda === null ? null : (int) $venda['venda']->id,
                'consignacao_remessa_id' => $remessa->id,
                'consignacao_transferencia_id' => $transferencia,
                'modo' => DevolucaoOcorrencia::MODO_CONSIGNACAO,
                'estado' => $pendente ? DevolucaoOcorrencia::ESTADO_FINANCEIRO_PENDENTE : DevolucaoOcorrencia::ESTADO_CONCLUIDA,
                'motivo_geral' => self::texto($dados['observacao'] ?? null, 1000),
                'canal' => DevolucaoOcorrencia::CANAL_TELA,
                'total_antes_imposto' => $totalVendido,
                'imposto' => 0,
                'desconto_valor' => 0,
                'total' => $totalVendido,
                'efetivada_em' => Carbon::now(),
                'financeiro_opcao' => $venda === null ? null : $forma,
                'financeiro_dados' => [
                    'forma' => $venda === null ? null : $forma,
                    'vencimento' => $venda === null ? null : ($dados['vencimento'] ?? null),
                    'emitir_nfe' => $venda !== null && ! empty($dados['emitir_nfe']),
                    'deposito_location_id' => $deposito,
                    'pagamentos' => $venda['pagamentos'] ?? [],
                    'recebido' => $venda['recebido'] ?? 0,
                    'a_receber' => $venda['a_receber'] ?? 0,
                    'no_caixa' => $venda['no_caixa'] ?? false,
                ],
                'financeiro_aplicado_em' => $venda === null ? null : Carbon::now(),
                'created_by' => $userId,
                'chave_envio' => $chave,
            ]);

            foreach ($acerto as $a) {
                $item = $a['item'];
                DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)->create([
                    'business_id' => $businessId,
                    'ocorrencia_id' => $ocorrencia->id,
                    'consignacao_item_id' => $item->id,
                    'quantidade' => $a['volta'],
                    'quantidade_vendida' => $a['vendeu'],
                    'preco_unitario' => (float) $item->preco_unitario,
                    'total' => round($a['vendeu'] * (float) $item->preco_unitario, 2),
                    'motivo' => null,
                    'destino_location_id' => $deposito,
                    'destino_tipo' => DevolucaoOcorrenciaItem::DESTINO_ESTOQUE,
                    'resolucao' => DevolucaoOcorrenciaItem::RESOLUCAO_CONSIGNACAO,
                ]);
                $item->quantidade_vendida = (string) round((float) $item->quantidade_vendida + $a['vendeu'], 4);
                $item->quantidade_devolvida = (string) round((float) $item->quantidade_devolvida + $a['volta'], 4);
                $item->save();
            }

            $this->atualizarEstado($remessa, $itens->all());

            return $ocorrencia;
        });
    }

    /** Cancela o acerto: a venda some, o que voltou sai do depósito e tudo volta a ficar em poder do revendedor. */
    public function cancelarAcerto(int $businessId, int $ocorrenciaId, string $motivo): DevolucaoOcorrencia
    {
        if (mb_strlen(trim($motivo)) < 3) {
            throw new ConsignacaoRecusada('Informe o motivo do cancelamento.');
        }

        return DB::transaction(function () use ($businessId, $ocorrenciaId, $motivo) {
            $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)->where('area', DevolucaoOcorrencia::AREA_CONSIGNACAO)
                ->lockForUpdate()->find($ocorrenciaId);
            if ($o === null) {
                throw new ConsignacaoRecusada('Acerto não encontrado.');
            }
            if ($o->estado === DevolucaoOcorrencia::ESTADO_CANCELADA) {
                throw new ConsignacaoRecusada('O acerto já está cancelado.');
            }
            $remessa = $this->remessa($businessId, (int) $o->consignacao_remessa_id, true);
            $pagamentos = array_map('intval', (array) ($o->financeiro_dados['pagamentos'] ?? []));
            if ($o->acumulador_transaction_id !== null) {
                $bloqueio = $this->venda->bloqueio($businessId, $o->acumulador_transaction_id, $pagamentos);
                if ($bloqueio !== null) {
                    throw new ConsignacaoRecusada($bloqueio);
                }
            }

            $userId = (int) (auth()->id() ?? $o->created_by ?? 0);
            // Ordem inversa do fechamento: transferência → venda → volta ao ajuste.
            if ($o->consignacao_transferencia_id !== null) {
                try {
                    $this->transferencia->desfazer($businessId, $o->consignacao_transferencia_id, $userId, 'Cancelamento do acerto '.$o->numero);
                } catch (DevolucaoCompraRecusada $e) {
                    throw new ConsignacaoRecusada($e->getMessage());
                }
            }
            if ($o->acumulador_transaction_id !== null) {
                $this->venda->excluir($businessId, $o->acumulador_transaction_id);
            }

            $itensAcerto = DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)->where('ocorrencia_id', $o->id)->get();
            $itens = ConsignacaoRemessaItem::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)->where('remessa_id', $remessa->id)
                ->lockForUpdate()->get()->keyBy('id');
            foreach ($itensAcerto as $ia) {
                $item = $itens->get((int) $ia->consignacao_item_id);
                if ($item === null) {
                    continue;
                }
                $vendeu = (float) $ia->quantidade_vendida;
                $volta = (float) $ia->quantidade;
                if ($item->stock_adjustment_line_id !== null) {
                    $this->estoque->repor($businessId, $item->stock_adjustment_line_id, $vendeu + $volta, ConsignacaoRemessa::palavras($remessa->tipo)['documento']);
                }
                $item->quantidade_vendida = (string) round(max(0.0, (float) $item->quantidade_vendida - $vendeu), 4);
                $item->quantidade_devolvida = (string) round(max(0.0, (float) $item->quantidade_devolvida - $volta), 4);
                $item->save();
            }

            $o->estado = DevolucaoOcorrencia::ESTADO_CANCELADA;
            $o->cancelada_em = Carbon::now();
            $o->motivo_cancelamento = self::texto($motivo, 1000);
            $o->save();

            $this->atualizarEstado($remessa, $itens->all());

            return $o;
        });
    }

    // ── Leitura ──────────────────────────────────────────────────────────────────────────────

    public function remessa(int $businessId, int $remessaId, bool $travar = false): ConsignacaoRemessa
    {
        $q = ConsignacaoRemessa::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId);
        if ($travar) {
            $q->lockForUpdate();
        }
        $remessa = $q->find($remessaId);
        if ($remessa === null) {
            throw new ConsignacaoRecusada('Remessa não encontrada.');
        }

        return $remessa;
    }

    /**
     * Estado do acerto para mostrar: o que nasceu "financeiro pendente" passa a concluído quando a
     * venda dele é recebida, pelo pagamento da venda ou pela baixa do título no Financeiro. É
     * calculado na leitura (a coluna guarda como o acerto nasceu): estornado o recebimento, volta a
     * pendente sozinho.
     */
    public static function estadoDoAcerto(string $estado, ?string $pagamentoDaVenda, string $situacaoDoTitulo): string
    {
        $recebida = $pagamentoDaVenda === 'paid' || $situacaoDoTitulo === SituacaoPagamentoVenda::PAGO;

        return $estado === DevolucaoOcorrencia::ESTADO_FINANCEIRO_PENDENTE && $recebida
            ? DevolucaoOcorrencia::ESTADO_CONCLUIDA
            : $estado;
    }

    public function acertosValendo(int $businessId, int $remessaId): int
    {
        return DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_CONSIGNACAO)
            ->where('consignacao_remessa_id', $remessaId)
            ->where('estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
            ->count();
    }

    /**
     * O mesmo envio do acerto chegou de novo (clique duplo, rede que caiu): devolve o acerto que já existe, sem outra
     * venda e sem mexer no estoque. Se o conteúdo mudou, ou se o acerto foi cancelado, a tela está velha: recusa.
     *
     * @param  array<string, mixed>  $dados
     */
    private function acertoRepetido(int $businessId, ConsignacaoRemessa $remessa, string $chave, array $dados): ?DevolucaoOcorrencia
    {
        $feito = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)->where('chave_envio', $chave)->first();
        if ($feito === null) {
            return null;
        }
        $pedido = [];
        foreach ($dados['itens'] as $i) {
            if ((float) $i['vendeu'] > self::EPS || (float) $i['volta'] > self::EPS) {
                $pedido[(int) $i['item_id']] = [round((float) $i['vendeu'], 4), round((float) $i['volta'], 4)];
            }
        }
        $gravado = DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)->where('ocorrencia_id', $feito->id)->get()
            ->mapWithKeys(fn ($i) => [(int) $i->consignacao_item_id => [round((float) $i->quantidade_vendida, 4), round((float) $i->quantidade, 4)]])->all();
        ksort($pedido);
        ksort($gravado);
        if ((int) $feito->consignacao_remessa_id !== (int) $remessa->id || $pedido !== $gravado
            || $feito->estado === DevolucaoOcorrencia::ESTADO_CANCELADA) {
            throw new ConsignacaoRecusada("Este acerto já foi enviado ({$feito->numero}). Recarregue a tela para fazer outro.");
        }

        return $feito;
    }

    /**
     * Venda a prazo do que ficou: a mesma porta de crédito da saída. À vista passa sempre.
     *
     * @param  list<array{item: ConsignacaoRemessaItem, vendeu: float, volta: float}>  $acerto
     */
    private function conferirCreditoDoAcerto(int $businessId, ConsignacaoRemessa $remessa, array $acerto, string $forma, float $ajuste = 0.0): void
    {
        $vendido = $ajuste; // frete da entrega menos o sinal já pago
        $acertado = 0.0;
        foreach ($acerto as $a) {
            $vendido += $a['vendeu'] * (float) $a['item']->preco_unitario;
            $acertado += ($a['vendeu'] + $a['volta']) * (float) $a['item']->preco_unitario;
        }
        $aReceber = match ($forma) {
            'prazo' => round($vendido, 2),
            'credito' => round($vendido - $this->venda->creditoDisponivel($businessId, (int) $remessa->contact_id), 2),
            default => 0.0,
        };
        // A peça reservada está na loja, não com o cliente: não abate do que ele tem em condicional.
        $this->condicional->conferirAcerto($businessId, (int) $remessa->contact_id, $aReceber,
            $remessa->tipo === ConsignacaoRemessa::TIPO_CONDICIONAL ? round($acertado, 2) : 0.0);
    }

    // ── Conferências ─────────────────────────────────────────────────────────────────────────

    private function conferirQuemLeva(int $businessId, int $contatoId, string $tipo, bool $semCadastro = false): void
    {
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)
            ->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->first(['is_default']);
        if ($c === null) {
            throw new ConsignacaoRecusada(ucfirst(ConsignacaoRemessa::palavras($tipo)['quem']).' não encontrado.');
        }
        // Pedido do terminal de autoatendimento: a peça está com o cliente dentro da loja, por minutos, e ele pode não se identificar.
        if ((int) $c->is_default === 1 && ! $semCadastro) {
            throw new ConsignacaoRecusada(match ($tipo) {
                ConsignacaoRemessa::TIPO_CONDICIONAL => 'Consumidor final não leva condicional. Escolha o cliente cadastrado.',
                ConsignacaoRemessa::TIPO_RESERVA => 'Consumidor final não reserva peça. Escolha ou cadastre o cliente.',
                default => 'Consumidor final não recebe remessa em consignação. Escolha o revendedor.',
            });
        }
    }

    private function conferirLocal(int $businessId, int $localId): void
    {
        $ok = DB::table('business_locations')->where('business_id', $businessId)->where('id', $localId)->exists();
        if (! $ok) {
            throw new ConsignacaoRecusada('Local não encontrado.');
        }
        $permitidos = auth()->user()?->permitted_locations($businessId) ?? 'all';
        if ($permitidos !== 'all' && ! in_array($localId, array_map('intval', (array) $permitidos), true)) {
            throw new ConsignacaoRecusada('Você não tem acesso a este local.');
        }
    }

    /**
     * @param  list<array{variation_id:int, quantidade:float, preco_unitario:float}>  $itens
     * @return list<array{product_id:int, variation_id:int, quantidade:float, preco_unitario:float}>
     */
    private function conferirItens(int $businessId, int $localId, array $itens, string $documento = 'remessa'): array
    {
        if ($itens === []) {
            throw new ConsignacaoRecusada("Inclua ao menos um item na {$documento}.");
        }
        $vistos = [];
        $saida = [];
        foreach ($itens as $i) {
            $variationId = (int) $i['variation_id'];
            if (isset($vistos[$variationId])) {
                throw new ConsignacaoRecusada('O mesmo produto aparece duas vezes. Some as quantidades numa linha só.');
            }
            $vistos[$variationId] = true;
            $quantidade = round((float) $i['quantidade'], 4);
            $preco = round((float) $i['preco_unitario'], 4);
            if ($quantidade <= 0) {
                throw new ConsignacaoRecusada('A quantidade de cada item precisa ser maior que zero.');
            }
            if ($preco < 0) {
                throw new ConsignacaoRecusada('O preço não pode ser negativo.');
            }
            $p = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
                ->join('product_locations as pl', fn ($j) => $j->on('pl.product_id', '=', 'p.id')->where('pl.location_id', '=', $localId))
                ->where('p.business_id', $businessId)->where('v.id', $variationId)->whereNull('v.deleted_at')
                ->whereIn('p.type', ['single', 'variable'])
                ->first(['p.id']);
            if ($p === null) {
                throw new ConsignacaoRecusada('Produto não encontrado neste local.');
            }
            $saida[] = ['product_id' => (int) $p->id, 'variation_id' => $variationId, 'quantidade' => $quantidade, 'preco_unitario' => $preco];
        }

        return $saida;
    }

    /** @param  array<int|string, ConsignacaoRemessaItem>  $itens */
    private function atualizarEstado(ConsignacaoRemessa $remessa, array $itens): void
    {
        $emPoder = 0.0;
        foreach ($itens as $i) {
            $emPoder += max(0.0, $i->emPoder());
        }
        if ($emPoder <= self::EPS) {
            $remessa->estado = ConsignacaoRemessa::ESTADO_ENCERRADA;
            $remessa->encerrada_em = $remessa->encerrada_em ?? Carbon::now();
        } else {
            $remessa->estado = ConsignacaoRemessa::ESTADO_ABERTA;
            $remessa->encerrada_em = null;
        }
        $remessa->save();
    }

    private static function texto(mixed $valor, int $limite): ?string
    {
        $t = trim((string) ($valor ?? ''));

        return $t === '' ? null : mb_substr($t, 0, $limite);
    }

    private static function qtd(float $q): string
    {
        return rtrim(rtrim(number_format($q, 4, ',', '.'), '0'), ',');
    }
}
