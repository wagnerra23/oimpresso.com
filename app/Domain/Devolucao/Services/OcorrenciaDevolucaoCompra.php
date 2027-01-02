<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\AccountTransaction;
use App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\PurchaseLine;
use App\Scopes\ScopeByBusiness;
use App\Services\Purchase\DevolucaoCompraServidor;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ocorrências de devolução de COMPRA (ADR 0465 item 11, onda 5 do roteiro Devolução V3.2).
 *
 * Uma compra aceita várias devoluções parciais ao fornecedor (decisão 5 do roteiro, a mesma da
 * venda). Cada uma é uma ocorrência `area = compra`, numerada DC-0001 por empresa. O acumulado
 * continua onde sempre esteve, para relatórios, razão do contato e telas antigas lerem uma
 * devolução por compra:
 *
 *   C1  saldo do item = comprado − vendido − ajustado − usado na produção − já devolvido (purchase_lines). É a mesma
 *       conta da onda 0 (o que a compra ainda tem em estoque), agora descontando o que já voltou.
 *       Conferido no servidor, com as linhas da compra travadas.
 *   C2  purchase_lines.quantity_returned = Σ itens das ocorrências efetivadas e não canceladas.
 *       Muda só por diferença, ao efetivar (+) ou cancelar (−), com o decreaseProductQuantity de sempre.
 *   C3  purchase_return da compra = Σ totais das ocorrências efetivadas. Criado na primeira,
 *       recalculado a cada efetivação ou cancelamento e excluído quando a soma zera.
 *   C4  ocorrência efetivada não se apaga: é cancelada, e o cancelamento desfaz o que ela fez.
 *       Recusado quando o fornecedor já pagou mais do que a devolução passaria a valer.
 *
 * Quando o estoque sai (onda 7, decisão 1 — ExpedicaoDaDevolucaoCompra): com a chave
 * `compras.devolucao_expedicao` desligada, concluir EFETIVA na hora e o estoque sai ao gravar, do local
 * da compra, como sempre saiu (PurchaseReturnController::store). Ligada: concluir soma no acumulado
 * (C2/C3) e o estoque sai do local escolhido em cada item — ao concluir, se a compra não tem nota
 * (estado "expedida"), ou quando a NF-e de devolução for autorizada (fica "concluida", a expedir).
 * Estados: rascunho → concluida → expedida (ou cancelada).
 *
 * Acerto no Financeiro (onda 7 — FinanceiroDaDevolucaoCompra): com a chave ligada, concluir grava a
 * escolha (abater, conta a receber ou crédito com o fornecedor); cancelar desfaz antes de tudo.
 *
 * Preço, desconto e imposto (regra mestre): Σ preço da linha com imposto × quantidade na unidade
 * base, menos a parte do desconto do total da compra (descontoRateado), mais o imposto da COMPRA sobre
 * o que sobra (DevolucaoCompraServidor::totais). Compra sem desconto no total = a conta do store antigo.
 * Nada de valor vem do navegador.
 *
 * Devolução gravada antes das ocorrências (tela antiga): na primeira ocorrência nova da compra, a
 * devolução antiga ganha uma ocorrência `legado`, concluída, com as quantidades e os totais COPIADOS
 * do que está gravado. Só cria linhas novas; não muda valor nem estoque do que já existia. Nenhum
 * backfill roda sozinho: acontece só quando a pessoa devolve de novo aquela compra, de hoje para frente.
 *
 * Tier 0 (ADR 0093): todo acesso filtra `business_id` explicitamente (o model das ocorrências é lido
 * sem o ScopeByBusiness, sempre com o where à mão). A compra é conferida contra a empresa antes de
 * qualquer escrita. Concorrência: trava a linha da empresa (número DC) e depois as linhas da compra.
 */
final class OcorrenciaDevolucaoCompra
{
    /** Tolerância de quantidade (unidade base, 4 casas). */
    private const EPS_QTD = 0.00001;

    /** Tolerância de valor (meio centavo). */
    private const EPS_VALOR = 0.005;

    /** Mensagem quando a compra ainda não entrou no estoque (a mesma da tela antiga). */
    public const SO_COMPRA_RECEBIDA = 'Só uma compra recebida pode ser devolvida: esta ainda não entrou no estoque.';

    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly DevolucaoCompraServidor $servidor,
        private readonly ExpedicaoDaDevolucaoCompra $expedicao,
        private readonly FinanceiroDaDevolucaoCompra $financeiro,
        private readonly CentavosDaDevolucao $centavos,
    ) {
    }

    // ── Ciclo de vida ──────────────────────────────────────────────────────────────────────────

    /**
     * Rascunho: guarda itens e totais, sem mexer em estoque, valor nem acumulado, e sem reservar saldo.
     * Com `$rascunhoId`, troca os itens do rascunho e mantém o número DC.
     *
     * @param  list<array{purchase_line_id:int|string, quantidade?:float|int|string|null}>  $itens  quantidade na unidade da LINHA
     * @param  array{motivo_geral?:string|null, created_by?:int|null, fiscal_parametros?:array<string,mixed>|null, locais?:array<int|string,mixed>|null, frete_volta?:bool|null}  $opcoes
     */
    public function salvarRascunho(int $businessId, int $compraId, array $itens, array $opcoes = [], ?int $rascunhoId = null): DevolucaoOcorrencia
    {
        return DB::transaction(function () use ($businessId, $compraId, $itens, $opcoes, $rascunhoId) {
            $this->travarEmpresa($businessId);
            $compra = $this->compra($businessId, $compraId);
            $linhas = $this->linhasDaCompra($businessId, $compraId, false);
            $montagem = $this->montar($businessId, $compra, $linhas, $itens, false, [], $this->freteVolta($opcoes));
            $locais = $this->locais($businessId, $opcoes);

            if ($rascunhoId !== null) {
                $ocorrencia = $this->rascunhoDaCompra($businessId, $rascunhoId, $compraId);
                $this->itensQuery($businessId, (int) $ocorrencia->id)->delete();
                $ocorrencia->fill($this->escolhaDoFrete($opcoes) + $montagem['totais']);
                if (array_key_exists('motivo_geral', $opcoes)) {
                    $ocorrencia->setAttribute('motivo_geral', $this->motivo($opcoes['motivo_geral']));
                }
                $this->guardarParametrosFiscais($ocorrencia, $opcoes);
                $ocorrencia->save();
            } else {
                $ocorrencia = $this->novaOcorrencia($businessId, $compra, [
                    'estado' => DevolucaoOcorrencia::ESTADO_RASCUNHO,
                    'canal' => DevolucaoOcorrencia::CANAL_TELA,
                    'motivo_geral' => $this->motivo($opcoes['motivo_geral'] ?? null),
                    'created_by' => $opcoes['created_by'] ?? null,
                ] + $this->escolhaDoFrete($opcoes) + $this->parametrosFiscais($opcoes) + $montagem['totais']);
            }
            $this->gravarItens($businessId, $ocorrencia, $montagem['itens'], $locais);

            return $this->comItens($businessId, $ocorrencia);
        });
    }

    /**
     * Concluir: confere o saldo (C1), grava a ocorrência e EFETIVA na hora — tira do estoque do local
     * da compra, soma no quantity_returned (C2) e recalcula o purchase_return (C3). Com `$rascunhoId`,
     * o rascunho vira a ocorrência concluída, com o mesmo número.
     *
     * Onda 7 (chave ligada): `locais` (purchase_line_id → local de saída) e `financeiro` (o acerto:
     * opcao abater|receber|credito, forma e vencimento da conta a receber). O estoque só sai aqui se a
     * compra não tem nota; com nota, sai quando a NF-e de devolução for autorizada.
     *
     * @param  list<array{purchase_line_id:int|string, quantidade?:float|int|string|null}>  $itens
     * @param  array{motivo_geral?:string|null, created_by?:int|null, fiscal_parametros?:array<string,mixed>|null, locais?:array<int|string,mixed>|null, frete_volta?:bool|null, financeiro?:array{opcao?:string|null, forma?:string|null, vencimento?:string|null}|null}  $opcoes
     */
    public function concluir(int $businessId, int $compraId, array $itens, array $opcoes = [], ?int $rascunhoId = null): DevolucaoOcorrencia
    {
        return DB::transaction(function () use ($businessId, $compraId, $itens, $opcoes, $rascunhoId) {
            $this->travarEmpresa($businessId);
            $compra = $this->compra($businessId, $compraId);
            if ($compra->status !== 'received') {
                throw new DevolucaoCompraRecusada(self::SO_COMPRA_RECEBIDA);
            }
            $linhas = $this->linhasDaCompra($businessId, $compraId, true);
            $this->garantirLegado($businessId, $compra, $linhas);
            $modo = $this->expedicao->modo($businessId, $compra);
            $locais = $modo === null ? [] : $this->locais($businessId, $opcoes);
            $montagem = $this->montar($businessId, $compra, $linhas, $itens, true, $locais, $this->freteVolta($opcoes));

            $dados = [
                'estado' => $modo === DevolucaoOcorrencia::EXPEDICAO_CONCLUSAO ? DevolucaoOcorrencia::ESTADO_EXPEDIDA : DevolucaoOcorrencia::ESTADO_CONCLUIDA,
                'efetivada_em' => now(),
                'expedicao' => $modo,
                'expedida_em' => $modo === DevolucaoOcorrencia::EXPEDICAO_CONCLUSAO ? now() : null,
            ] + $this->escolhaDoFrete($opcoes) + $montagem['totais'];

            if ($rascunhoId !== null) {
                $ocorrencia = $this->rascunhoDaCompra($businessId, $rascunhoId, $compraId);
                $this->itensQuery($businessId, (int) $ocorrencia->id)->delete();
                $ocorrencia->fill($dados);
                if (array_key_exists('motivo_geral', $opcoes)) {
                    $ocorrencia->setAttribute('motivo_geral', $this->motivo($opcoes['motivo_geral']));
                }
                $this->guardarParametrosFiscais($ocorrencia, $opcoes);
                $ocorrencia->save();
            } else {
                $ocorrencia = $this->novaOcorrencia($businessId, $compra, $dados + [
                    'canal' => DevolucaoOcorrencia::CANAL_TELA,
                    'motivo_geral' => $this->motivo($opcoes['motivo_geral'] ?? null),
                    'created_by' => $opcoes['created_by'] ?? null,
                ] + $this->parametrosFiscais($opcoes));
            }
            $this->gravarItens($businessId, $ocorrencia, $montagem['itens'], $locais);

            $this->moverAcumulado($businessId, $compra, $linhas, $montagem['itens'], 1);
            // Sem a chave (modo null) ou sem nota: o estoque sai agora. Com a nota, na autorização.
            if ($modo !== DevolucaoOcorrencia::EXPEDICAO_NOTA) {
                $this->expedicao->moverEstoque($businessId, $ocorrencia, $compra, -1);
            } else {
                $this->expedicao->conferirSaida($businessId, $ocorrencia, $compra, true);
            }
            $acumulador = $this->sincronizarAcumulador($businessId, $compra, (int) ($opcoes['created_by'] ?? 0));
            if ($acumulador !== null) {
                $ocorrencia->setAttribute('acumulador_transaction_id', $acumulador->id);
                $ocorrencia->save();
                // Onda 7: o acerto no Financeiro (só com a chave ligada e a escolha feita na tela).
                if ($modo !== null) {
                    $financeiro = $opcoes['financeiro'] ?? null;
                    $this->financeiro->guardarEscolha($businessId, $ocorrencia, $compra, is_array($financeiro) ? $financeiro : null);
                    // Com a NF-e, o acerto espera a mercadoria sair: a nota rejeitada não deixa parcela nem crédito.
                    if ($modo !== DevolucaoOcorrencia::EXPEDICAO_NOTA) {
                        $this->financeiro->aplicar($businessId, $ocorrencia, $acumulador, (int) ($opcoes['created_by'] ?? 0));
                    }
                }
            }

            return $this->comItens($businessId, $ocorrencia);
        });
    }

    /**
     * Cancela uma ocorrência concluída (C4): o quantity_returned desce, o purchase_return é recalculado
     * (some se zerar) e a mercadoria volta ao estoque do local de onde saiu — só se tinha saído (a
     * ocorrência "a expedir" não mexeu no estoque). O acerto no Financeiro é desfeito antes (onda 7).
     */
    public function cancelar(int $businessId, int $ocorrenciaId, string $motivo): DevolucaoOcorrencia
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new DevolucaoCompraRecusada('Diga por que a devolução está sendo cancelada.');
        }

        return DB::transaction(function () use ($businessId, $ocorrenciaId, $motivo) {
            $this->travarEmpresa($businessId);
            $ocorrencia = $this->ocorrencia($businessId, $ocorrenciaId);
            if ($ocorrencia->estado === DevolucaoOcorrencia::ESTADO_RASCUNHO) {
                throw new DevolucaoCompraRecusada("A {$ocorrencia->numero} é um rascunho: exclua em vez de cancelar.");
            }
            if (! $ocorrencia->contaNoAcumulado()) {
                throw new DevolucaoCompraRecusada("A {$ocorrencia->numero} já está cancelada.");
            }

            $compra = $this->compra($businessId, (int) $ocorrencia->origem_transaction_id);
            $linhas = $this->linhasDaCompra($businessId, (int) $compra->id, true);

            // Onda 7: o acerto sai primeiro (recusa se a parcela foi agrupada/recebida ou o crédito usado).
            $this->financeiro->desfazer($businessId, $ocorrencia);

            // Pago pelo fornecedor x quanto a devolução valerá depois do cancelamento.
            $acumulador = $this->acumulador($businessId, (int) $compra->id);
            if ($acumulador !== null) {
                $pago = (float) DB::table('transaction_payments')->where('transaction_id', $acumulador->id)->sum('amount');
                $depois = (float) $acumulador->final_total - (float) $ocorrencia->total;
                if ($pago > $depois + self::EPS_VALOR) {
                    throw new DevolucaoCompraRecusada(
                        "O fornecedor já pagou {$this->dinheiro($pago)} desta devolução e, sem a {$ocorrencia->numero}, ela passaria a valer {$this->dinheiro(max($depois, 0))}. "
                        .'Estorne o recebimento antes de cancelar.'
                    );
                }
            }

            $itens = $this->itensQuery($businessId, (int) $ocorrencia->id)->orderBy('id')->get()
                ->map(fn (DevolucaoOcorrenciaItem $i) => [
                    'linha' => $linhas->get((int) $i->purchase_line_id),
                    'base' => (float) $i->quantidade,
                ])->all();
            foreach ($itens as $item) {
                if ($item['linha'] === null) {
                    throw new DevolucaoCompraRecusada("Uma linha da {$ocorrencia->numero} não está mais na compra. Fale com o suporte.");
                }
            }
            /** @var list<array{linha:PurchaseLine, base:float}> $itens */
            $saiu = $ocorrencia->estoqueSaiu();
            $this->moverAcumulado($businessId, $compra, $linhas, $itens, -1);
            if ($saiu) {
                $this->expedicao->moverEstoque($businessId, $ocorrencia, $compra, 1);
            }

            $ocorrencia->fill([
                'estado' => DevolucaoOcorrencia::ESTADO_CANCELADA,
                'cancelada_em' => now(),
                'motivo_cancelamento' => mb_substr($motivo, 0, 255),
            ]);
            $ocorrencia->save();

            $this->sincronizarAcumulador($businessId, $compra, 0);

            return $this->comItens($businessId, $ocorrencia);
        });
    }

    /**
     * Onda 6 · troca o regime e os parâmetros da NF-e de devolução de uma ocorrência concluída que
     * ainda não tem a nota (a tela confere isso antes, pelo serviço da NF-e). Não mexe em estoque nem
     * em valor: são só as escolhas fiscais (finalidade, ST retido, IPI, PIS/COFINS, acessórios).
     *
     * @param  array<string,mixed>  $parametros
     */
    public function guardarParametros(int $businessId, int $ocorrenciaId, array $parametros): DevolucaoOcorrencia
    {
        return DB::transaction(function () use ($businessId, $ocorrenciaId, $parametros) {
            $ocorrencia = $this->ocorrencia($businessId, $ocorrenciaId);
            if (! $ocorrencia->contaNoAcumulado() && $ocorrencia->estado !== DevolucaoOcorrencia::ESTADO_RASCUNHO) {
                throw new DevolucaoCompraRecusada("A {$ocorrencia->numero} está cancelada.");
            }
            $this->guardarParametrosFiscais($ocorrencia, ['fiscal_parametros' => $parametros]);
            $ocorrencia->save();

            return $ocorrencia;
        });
    }

    /** Só rascunho se apaga (C4). */
    public function excluirRascunho(int $businessId, int $ocorrenciaId): void
    {
        DB::transaction(function () use ($businessId, $ocorrenciaId) {
            $ocorrencia = $this->ocorrencia($businessId, $ocorrenciaId);
            if ($ocorrencia->estado !== DevolucaoOcorrencia::ESTADO_RASCUNHO) {
                throw new DevolucaoCompraRecusada("Só rascunho pode ser excluído. A {$ocorrencia->numero} já foi concluída: cancele.");
            }
            $this->itensQuery($businessId, (int) $ocorrencia->id)->delete();
            $ocorrencia->delete();
        });
    }

    /**
     * Prévia dos totais, pela mesma conta do concluir. Não grava nada e não trava linha.
     *
     * @param  list<array{purchase_line_id:int|string, quantidade?:float|int|string|null}>  $itens
     * @param  array<int|string, mixed>  $locais  purchase_line_id → local de saída (onda 7)
     * @param  bool  $freteVolta  o frete da compra entra no valor (onda 7)
     * @return array{total_antes_imposto:float, imposto:float, desconto_valor:float, total:float}
     */
    public function simular(int $businessId, int $compraId, array $itens, array $locais = [], bool $freteVolta = true): array
    {
        $compra = $this->compra($businessId, $compraId);
        $linhas = $this->linhasDaCompra($businessId, $compraId, false);

        return $this->montar($businessId, $compra, $linhas, $itens, true, $this->locais($businessId, ['locais' => $locais]), $freteVolta)['totais'];
    }

    /**
     * Saldo por linha, para a tela (C1). Tudo na unidade BASE; a tela converte para a da linha.
     *
     * @return array<int, array{comprado:float, vendido:float, ajustado:float, usado:float, devolvido:float, saldo:float, saldo_outro_local:float}>
     */
    public function saldoPorLinha(int $businessId, int $compraId): array
    {
        $compra = $this->compra($businessId, $compraId);
        $saida = [];
        foreach ($this->linhasDaCompra($businessId, $compraId, false) as $linha) {
            $saida[(int) $linha->id] = [
                'comprado' => round((float) $linha->quantity, 4),
                'vendido' => round((float) $linha->quantity_sold, 4),
                'ajustado' => round((float) $linha->quantity_adjusted, 4),
                'usado' => round((float) $linha->mfg_quantity_used, 4),
                'devolvido' => round((float) $linha->quantity_returned, 4),
                'saldo' => round(max($this->saldo($linha), 0.0), 4),
                // O vendido também pode voltar se a peça estiver em outro local (0 = qualquer outro).
                'saldo_outro_local' => round(max($this->limite($businessId, $compra, $linha, 0), 0.0), 4),
            ];
        }

        return $saida;
    }

    /**
     * Em quais ocorrências cada linha já voltou ("já voltou 3 na DC-0004"). Só efetivadas e não
     * canceladas.
     *
     * @return array<int, list<array{numero:string, quantidade:float}>>
     */
    public function ocorrenciasPorLinha(int $businessId, int $compraId): array
    {
        $saida = [];
        DB::table('devolucao_ocorrencia_itens as i')
            ->join('devolucao_ocorrencias as o', 'o.id', '=', 'i.ocorrencia_id')
            ->where('i.business_id', $businessId)
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_COMPRA)
            ->where('o.origem_transaction_id', $compraId)
            ->whereNotNull('o.efetivada_em')
            ->whereNull('o.cancelada_em')
            ->whereNotNull('i.purchase_line_id')
            ->orderBy('o.sequencial')
            ->get(['i.purchase_line_id', 'o.numero', 'i.quantidade'])
            ->each(function ($r) use (&$saida) {
                $saida[(int) $r->purchase_line_id][] = ['numero' => (string) $r->numero, 'quantidade' => round((float) $r->quantidade, 4)];
            });

        return $saida;
    }

    /**
     * Conferência de C2 e C3 para uma compra (testes e suporte). Lista vazia = sem divergência.
     *
     * @return list<string>
     */
    public function divergencias(int $businessId, int $compraId): array
    {
        $erros = [];
        $porLinha = [];
        $somaTotal = 0.0;
        $temOcorrencia = false;
        DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->where('origem_transaction_id', $compraId)
            ->get()
            ->each(function (DevolucaoOcorrencia $o) use ($businessId, &$porLinha, &$somaTotal, &$temOcorrencia) {
                $temOcorrencia = true;
                if (! $o->contaNoAcumulado()) {
                    return;
                }
                $somaTotal += (float) $o->total;
                foreach ($this->itensQuery($businessId, (int) $o->id)->get() as $i) {
                    $porLinha[(int) $i->purchase_line_id] = ($porLinha[(int) $i->purchase_line_id] ?? 0.0) + (float) $i->quantidade;
                }
            });
        if (! $temOcorrencia) {
            return [];
        }
        foreach ($this->linhasDaCompra($businessId, $compraId, false) as $linha) {
            $esperado = $porLinha[(int) $linha->id] ?? 0.0;
            if (abs($esperado - (float) $linha->quantity_returned) > self::EPS_QTD) {
                $erros[] = "linha {$linha->id}: devolvido {$linha->quantity_returned} ≠ Σ ocorrências {$esperado}";
            }
        }
        $acumulador = $this->acumulador($businessId, $compraId);
        $gravado = $acumulador === null ? 0.0 : (float) $acumulador->final_total;
        if (abs($gravado - $somaTotal) > self::EPS_VALOR) {
            $erros[] = "purchase_return {$gravado} ≠ Σ ocorrências {$somaTotal}";
        }

        return $erros;
    }

    // ── Peças ──────────────────────────────────────────────────────────────────────────────────

    /**
     * Confere e monta os itens e os totais pelo servidor. Não grava.
     *
     * @param  Collection<int, PurchaseLine>  $linhas
     * @param  list<array{purchase_line_id:int|string, quantidade?:float|int|string|null}>  $itens
     * @param  array<int, int>  $locais  purchase_line_id → local de saída, já conferidos
     * @return array{itens: list<array{linha:PurchaseLine, base:float, total:float}>, totais: array{total_antes_imposto:float, imposto:float, desconto_valor:float, total:float}}
     */
    private function montar(int $businessId, Transaction $compra, Collection $linhas, array $itens, bool $conferirSaldo, array $locais = [], bool $freteVolta = true): array
    {
        $pedidoPorLinha = [];
        foreach ($itens as $item) {
            $linhaId = (int) $item['purchase_line_id'];
            $linha = $linhas->get($linhaId);
            if ($linha === null) {
                throw new DevolucaoCompraRecusada('Um dos itens não é desta compra.');
            }
            $quantidade = $this->numero($item['quantidade'] ?? null);
            if ($quantidade === null) {
                continue;
            }
            if ($quantidade < 0) {
                throw new DevolucaoCompraRecusada('A quantidade devolvida não pode ser negativa.');
            }
            if ($quantidade <= self::EPS_QTD) {
                continue;
            }
            $pedidoPorLinha[$linhaId] = ($pedidoPorLinha[$linhaId] ?? 0.0) + $quantidade * $this->multiplicador($linha);
        }
        if ($pedidoPorLinha === []) {
            throw new DevolucaoCompraRecusada('Informe a quantidade de pelo menos um item.');
        }

        $montados = [];
        $soma = 0.0;
        foreach ($pedidoPorLinha as $linhaId => $base) {
            /** @var PurchaseLine $linha */
            $linha = $linhas->get($linhaId);
            if ($conferirSaldo) {
                $local = $locais[$linhaId] ?? null;
                $saldo = $this->limite($businessId, $compra, $linha, $local);
                if ($base > $saldo + self::EPS_QTD) {
                    $multiplicador = $this->multiplicador($linha);
                    if ($this->expedicao->aceitaVendido($businessId, $compra, $linha, $local)) {
                        throw new DevolucaoCompraRecusada(
                            'A quantidade devolvida ('.$this->legivel($base / $multiplicador).') passa do que este item da compra ainda pode devolver ('
                            .$this->legivel(max($saldo, 0) / $multiplicador).'): comprado − ajustado − usado na produção − já devolvido.'
                        );
                    }
                    $dica = (float) $linha->quantity_sold > 0 && $this->expedicao->aceitaVendido($businessId, $compra, $linha, 0)
                        ? ' Se a peça vendida voltou e está em outra loja (ex.: garantia), escolha essa loja em "Sai de".'
                        : '';
                    throw new DevolucaoCompraRecusada(
                        'A quantidade devolvida ('.$this->legivel($base / $multiplicador).') passa do saldo deste item na compra ('
                        .$this->legivel(max($saldo, 0) / $multiplicador).'): comprado − vendido − ajustado − usado na produção − já devolvido.'.$dica
                    );
                }
            }
            $total = (float) $linha->purchase_price_inc_tax * $base;
            $soma += $total;
            $montados[] = ['linha' => $linha, 'base' => round($base, 4), 'total' => round($total, 4)];
        }

        // O desconto do total da compra volta na proporção do que é devolvido; o imposto da compra
        // incide depois do desconto, na mesma ordem da tela de compra (purchase.js::update_grand_total).
        $desconto = $this->descontoRateado($compra, $linhas, $soma);
        $t = $this->servidor->totais($businessId, $soma - $desconto, $compra->tax_id);
        // Onda 7: o frete e as despesas da compra (onde entram o IPI e o ST cobrados à parte) voltam na
        // mesma proporção, depois do imposto. Com a chave desligada, o total é o de antes.
        $comAcrescimos = $this->expedicao->modo($businessId, $compra) !== null;
        $acrescimos = $comAcrescimos ? round($this->acrescimosRateados($compra, $linhas, $soma, $freteVolta), 2) : 0.0;
        // UC-DCREG-25: cada parte ao centavo, como o título do fornecedor.
        $c = $this->centavos->arredondar(['total_before_tax' => $soma, 'tax' => $t['tax_amount'], 'discount' => $desconto, 'final_total' => 0.0]);
        $acerto = $this->acertoDoQueFaltava($businessId, $compra, $linhas, $pedidoPorLinha, $c['final_total'] + $acrescimos, $comAcrescimos, $freteVolta);
        $c = $this->centavos->comAcerto($c, $acerto);

        return [
            'itens' => $montados,
            'totais' => [
                'total_antes_imposto' => $c['total_before_tax'],
                'imposto' => $c['tax'],
                'desconto_valor' => $c['discount'],
                'total' => round($c['final_total'] + $acrescimos, 4),
            ],
        ];
    }

    /**
     * O centavo que falta ou sobra quando esta devolução leva tudo o que restava da compra: a soma das
     * ocorrências fecha com o que se deve ao fornecedor.
     *
     * @param  Collection<int, PurchaseLine>  $linhas
     * @param  array<int, float>  $pedido  purchase_line_id => unidades base que voltam agora
     */
    private function acertoDoQueFaltava(int $businessId, Transaction $compra, Collection $linhas, array $pedido, float $total, bool $comAcrescimos, bool $freteVolta): float
    {
        foreach ($linhas as $id => $linha) {
            if (abs((float) $linha->quantity - (float) $linha->quantity_returned - ($pedido[(int) $id] ?? 0.0)) > 0.00005) {
                return 0.0;
            }
        }
        $feitas = $this->efetivadasDa($businessId, (int) $compra->id)->selectRaw('COUNT(*) as n, COALESCE(SUM(total), 0) as total')->first();
        $fora = (float) $compra->getAttribute('round_off_amount') + ($comAcrescimos && $freteVolta ? 0.0 : (float) $compra->shipping_charges);
        foreach ($comAcrescimos ? [] : [1, 2, 3, 4] as $n) {
            $fora += (float) $compra->getAttribute("additional_expense_value_{$n}");
        }

        return $this->centavos->diferenca((float) $compra->final_total - $fora, (float) ($feitas->total ?? 0) + $total, (int) ($feitas->n ?? 0) + 1 + $linhas->count());
    }

    private function efetivadasDa(int $businessId, int $compraId): \Illuminate\Database\Query\Builder
    {
        return DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->where('origem_transaction_id', $compraId)
            ->whereNotNull('efetivada_em')
            ->whereNull('cancelada_em')
            ->where('estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
            ->toBase();
    }

    /**
     * A parte do desconto do total da compra que cabe ao que está sendo devolvido:
     * desconto da compra × (valor devolvido ÷ valor de todas as linhas). O desconto por linha já está
     * no preço da linha e não entra aqui.
     *
     * @param  Collection<int, PurchaseLine>  $linhas
     */
    private function descontoRateado(Transaction $compra, Collection $linhas, float $devolvido): float
    {
        $informado = (float) $compra->discount_amount;
        $todas = (float) $linhas->sum(fn (PurchaseLine $l) => (float) $l->purchase_price_inc_tax * (float) $l->quantity);
        if ($informado <= 0 || $todas <= 0) {
            return 0.0;
        }
        $fracao = $compra->discount_type === 'percentage' ? $informado / 100 : $informado / $todas;

        return round($devolvido * min($fracao, 1.0), 4);
    }

    /**
     * A parte do frete e das despesas da compra que cabe ao que está sendo devolvido. É o que falta
     * para a devolução de tudo valer o total da compra (o que se deve ao fornecedor):
     * itens − desconto + imposto + frete + despesas (purchase.js::update_grand_total). Sem o frete quando
     * a pessoa diz que o fornecedor não o devolve; as despesas (IPI, ST) voltam sempre.
     *
     * @param  Collection<int, PurchaseLine>  $linhas
     */
    private function acrescimosRateados(Transaction $compra, Collection $linhas, float $devolvido, bool $freteVolta): float
    {
        $acrescimos = $freteVolta ? (float) $compra->shipping_charges : 0.0;
        foreach ([1, 2, 3, 4] as $n) {
            $acrescimos += (float) $compra->getAttribute("additional_expense_value_{$n}");
        }
        $todas = (float) $linhas->sum(fn (PurchaseLine $l) => (float) $l->purchase_price_inc_tax * (float) $l->quantity);
        if ($acrescimos <= 0 || $todas <= 0) {
            return 0.0;
        }

        return round($acrescimos * min($devolvido / $todas, 1.0), 4);
    }

    /**
     * Soma (sinal +1) ou tira (−1) os itens do acumulado por linha (C2). O estoque é movido à parte,
     * por item e no local de saída dele (ExpedicaoDaDevolucaoCompra::moverEstoque), porque com a NF-e
     * ele só sai na autorização (onda 7).
     *
     * @param  Collection<int, PurchaseLine>  $linhas
     * @param  list<array{linha:PurchaseLine, base:float}>  $itens
     */
    private function moverAcumulado(int $businessId, Transaction $compra, Collection $linhas, array $itens, int $sinal): void
    {
        try { // US-ESTOQUE-012: com frete somado no custo, o crédito do fornecedor sairia maior.
            app(\App\Services\Suprimentos\DespesaNoCusto::class)->exigirSemDespesa($businessId, (int) $compra->id);
        } catch (\DomainException $e) {
            throw new DevolucaoCompraRecusada($e->getMessage());
        }
        foreach ($itens as $item) {
            /** @var PurchaseLine $linha */
            $linha = $linhas->get((int) $item['linha']->id);
            $antes = (float) $linha->quantity_returned;
            $depois = round($antes + $sinal * (float) $item['base'], 4);
            if ($depois < -self::EPS_QTD) {
                throw new DevolucaoCompraRecusada('A quantidade devolvida da linha ficaria negativa. Fale com o suporte.');
            }
            $depois = max($depois, 0.0);
            $linha->quantity_returned = $depois;
            $linha->save();
        }
    }

    /**
     * C3: o purchase_return da compra passa a valer a soma das ocorrências efetivadas. Os campos são
     * os mesmos que o store antigo gravava. Soma zero: o purchase_return é excluído, como o destroy
     * antigo fazia (o cancelar já garantiu que não há pagamento acima do novo valor).
     */
    private function sincronizarAcumulador(int $businessId, Transaction $compra, int $userId): ?Transaction
    {
        $acumulador = $this->acumulador($businessId, (int) $compra->id);
        $somas = $this->efetivadasDa($businessId, (int) $compra->id)
            ->selectRaw('COUNT(*) as n, SUM(total_antes_imposto) as antes, SUM(imposto) as imposto, SUM(desconto_valor) as desconto, SUM(total) as total')
            ->selectRaw('SUM(CASE WHEN canal = ? THEN 0 ELSE total - (total_antes_imposto - desconto_valor + imposto) END) as acrescimos', [DevolucaoOcorrencia::CANAL_LEGADO])
            ->first();
        $n = (int) ($somas->n ?? 0);

        if ($n === 0) {
            if ($acumulador !== null) {
                $id = (int) $acumulador->id;
                $acumulador->delete();
                AccountTransaction::where('transaction_id', $id)->delete();
            }

            return null;
        }

        $dados = [
            'total_before_tax' => round((float) $somas->antes, 4),
            'tax_amount' => round((float) $somas->imposto, 4),
            'final_total' => round((float) $somas->total, 4),
            'tax_id' => $compra->tax_id,
            'discount_type' => (float) $somas->desconto > 0 ? 'fixed' : null,
            'discount_amount' => round((float) $somas->desconto, 4),
            // Onda 7: frete e despesas devolvidos, num campo só (as partes da devolução fecham com o total).
            'shipping_charges' => round(max((float) $somas->acrescimos, 0.0), 4),
        ];

        if ($acumulador === null) {
            $contagem = $this->transactionUtil->setAndGetReferenceCount('purchase_return', $businessId);
            $acumulador = Transaction::create($dados + [
                'ref_no' => $this->transactionUtil->generateReferenceNumber('purchase_return', $contagem, $businessId),
                'business_id' => $businessId,
                'location_id' => $compra->location_id,
                'type' => 'purchase_return',
                'status' => 'final',
                'contact_id' => $compra->contact_id,
                'transaction_date' => Carbon::now(),
                'created_by' => $userId > 0 ? $userId : $compra->created_by,
                'return_parent_id' => $compra->id,
            ]);
            $this->transactionUtil->activityLog($acumulador, 'added');
        } else {
            $antes = $acumulador->replicate();
            $acumulador->update($dados);
            $this->transactionUtil->activityLog($acumulador, 'edited', $antes);
        }

        $this->transactionUtil->updatePaymentStatus($acumulador->id, $acumulador->final_total);

        DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->where('origem_transaction_id', $compra->id)
            ->whereNotNull('efetivada_em')
            ->whereNull('cancelada_em')
            ->update(['acumulador_transaction_id' => $acumulador->id]);

        return $acumulador;
    }

    /**
     * Devolução gravada pela tela antiga (sem ocorrência) ganha a ocorrência `legado` antes da
     * primeira ocorrência nova da compra: quantidades e totais COPIADOS, nada recalculado, nenhum
     * estoque mexido. Assim C2 e C3 continuam valendo com a soma.
     *
     * @param  Collection<int, PurchaseLine>  $linhas
     */
    private function garantirLegado(int $businessId, Transaction $compra, Collection $linhas): void
    {
        // Só as que já mexeram no acumulado contam: um rascunho salvo antes não cobre a devolução antiga.
        $existe = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->where('origem_transaction_id', $compra->id)
            ->whereNotNull('efetivada_em')
            ->exists();
        if ($existe) {
            return;
        }

        $devolvidas = $linhas->filter(fn (PurchaseLine $l) => (float) $l->quantity_returned > self::EPS_QTD);
        $acumulador = $this->acumulador($businessId, (int) $compra->id);
        if ($acumulador === null) {
            if ($devolvidas->isNotEmpty()) {
                throw new DevolucaoCompraRecusada('Esta compra tem quantidade devolvida sem a devolução gravada. Fale com o suporte antes de devolver de novo.');
            }

            return;
        }
        if ($devolvidas->isEmpty() && abs((float) $acumulador->final_total) <= self::EPS_VALOR) {
            return;
        }

        $ocorrencia = $this->novaOcorrencia($businessId, $compra, [
            'estado' => DevolucaoOcorrencia::ESTADO_CONCLUIDA,
            'canal' => DevolucaoOcorrencia::CANAL_LEGADO,
            'motivo_geral' => null,
            'created_by' => $acumulador->created_by,
            'acumulador_transaction_id' => $acumulador->id,
            'efetivada_em' => $acumulador->transaction_date ?? $acumulador->created_at ?? now(),
            'total_antes_imposto' => round((float) $acumulador->total_before_tax, 4),
            'imposto' => round((float) $acumulador->tax_amount, 4),
            'desconto_valor' => round((float) $acumulador->discount_amount, 4),
            'total' => round((float) $acumulador->final_total, 4),
        ]);
        $this->gravarItens($businessId, $ocorrencia, $devolvidas->values()->map(fn (PurchaseLine $l) => [
            'linha' => $l,
            'base' => round((float) $l->quantity_returned, 4),
            'total' => round((float) $l->purchase_price_inc_tax * (float) $l->quantity_returned, 4),
        ])->all());
    }

    /**
     * @param  list<array{linha:PurchaseLine, base:float, total:float}>  $itens
     * @param  array<int, int>  $locais  purchase_line_id → local de saída (onda 7; sem: o da compra)
     */
    private function gravarItens(int $businessId, DevolucaoOcorrencia $ocorrencia, array $itens, array $locais = []): void
    {
        foreach ($itens as $item) {
            $linha = $item['linha'];
            DevolucaoOcorrenciaItem::create([
                'business_id' => $businessId,
                'ocorrencia_id' => $ocorrencia->id,
                'purchase_line_id' => $linha->id,
                'quantidade' => $item['base'],
                'sub_unit_id' => $linha->sub_unit_id,
                'preco_unitario' => round((float) $linha->purchase_price_inc_tax, 4),
                'total' => $item['total'],
                'motivo' => null,
                // Compra: o local de onde a mercadoria SAI (onda 7). Null = o local da compra.
                'destino_location_id' => $locais[(int) $linha->id] ?? null,
                'destino_tipo' => DevolucaoOcorrenciaItem::DESTINO_ESTOQUE,
                'resolucao' => DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function novaOcorrencia(int $businessId, Transaction $compra, array $dados): DevolucaoOcorrencia
    {
        $sequencial = 1 + (int) DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->max('sequencial');

        return DevolucaoOcorrencia::create($dados + [
            'business_id' => $businessId,
            'area' => DevolucaoOcorrencia::AREA_COMPRA,
            'sequencial' => $sequencial,
            'numero' => DevolucaoOcorrencia::formatarNumero(DevolucaoOcorrencia::AREA_COMPRA, $sequencial),
            'origem_transaction_id' => $compra->id,
            'modo' => DevolucaoOcorrencia::MODO_COM_NFE,
        ]);
    }

    /**
     * Onda 7 · locais de saída pedidos pela tela, conferidos contra a empresa. Sem a chave: nenhum.
     *
     * @param  array<string, mixed>  $opcoes
     * @return array<int, int>
     */
    private function locais(int $businessId, array $opcoes): array
    {
        if (! ExpedicaoDaDevolucaoCompra::ligadaPara($businessId) || ! is_array($opcoes['locais'] ?? null)) {
            return [];
        }

        return $this->expedicao->conferirLocais($businessId, $opcoes['locais']);
    }

    /** C1: o que a linha ainda pode devolver, na unidade base. */
    private function saldo(PurchaseLine $linha): float
    {
        return (float) $linha->quantity
            - (float) $linha->quantity_sold
            - (float) $linha->quantity_adjusted
            - (float) $linha->mfg_quantity_used
            - (float) $linha->quantity_returned;
    }

    /**
     * Quanto a linha pode devolver saindo de `$local`. Saindo do local da compra, o saldo (C1). Saindo
     * de outro, o já vendido também conta: a peça voltou do cliente e está lá (onda 7).
     */
    private function limite(int $businessId, Transaction $compra, PurchaseLine $linha, ?int $local): float
    {
        return $this->saldo($linha)
            + ($this->expedicao->aceitaVendido($businessId, $compra, $linha, $local) ? (float) $linha->quantity_sold : 0.0);
    }

    /**
     * Subconsulta das listas de compra: quantas linhas ainda têm o que devolver (a regra de `limite`).
     * Para `addSelect` numa query sobre `transactions`.
     */
    public static function sqlLinhasComSaldo(int $businessId): string
    {
        $vendido = ExpedicaoDaDevolucaoCompra::ligadaPara($businessId) ? '' : ' - purchase_lines.quantity_sold';

        return '(SELECT COUNT(*) FROM purchase_lines WHERE purchase_lines.transaction_id = transactions.id'
            .' AND (purchase_lines.quantity'.$vendido.' - purchase_lines.quantity_adjusted - purchase_lines.mfg_quantity_used'
            .' - purchase_lines.quantity_returned) > 0.00001) as linhas_com_saldo';
    }

    /** Trava a linha da empresa: serializa as devoluções dela e o próximo número DC-xxxx. */
    private function travarEmpresa(int $businessId): void
    {
        if (DB::table('business')->where('id', $businessId)->lockForUpdate()->first() === null) {
            throw new DevolucaoCompraRecusada('Empresa não encontrada.');
        }
    }

    private function compra(int $businessId, int $compraId): Transaction
    {
        return Transaction::where('business_id', $businessId)
            ->where('type', 'purchase')
            ->findOrFail($compraId);
    }

    /**
     * Linhas da compra (já conferida contra a empresa), por id; travadas quando vão mudar.
     *
     * @return Collection<int, PurchaseLine>
     */
    private function linhasDaCompra(int $businessId, int $compraId, bool $travar): Collection
    {
        $q = PurchaseLine::query()
            ->join('transactions as t', 't.id', '=', 'purchase_lines.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('purchase_lines.transaction_id', $compraId)
            ->select('purchase_lines.*')
            ->orderBy('purchase_lines.id');
        if ($travar) {
            $q->lockForUpdate();
        }

        return $q->get()->keyBy('id');
    }

    private function ocorrencia(int $businessId, int $ocorrenciaId): DevolucaoOcorrencia
    {
        return DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->lockForUpdate()
            ->findOrFail($ocorrenciaId);
    }

    private function rascunhoDaCompra(int $businessId, int $rascunhoId, int $compraId): DevolucaoOcorrencia
    {
        $ocorrencia = $this->ocorrencia($businessId, $rascunhoId);
        if ((int) $ocorrencia->origem_transaction_id !== $compraId) {
            throw new DevolucaoCompraRecusada('Este rascunho é de outra compra.');
        }
        if ($ocorrencia->estado !== DevolucaoOcorrencia::ESTADO_RASCUNHO) {
            throw new DevolucaoCompraRecusada("A {$ocorrencia->numero} não está mais em rascunho.");
        }

        return $ocorrencia;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<DevolucaoOcorrenciaItem> */
    private function itensQuery(int $businessId, int $ocorrenciaId)
    {
        return DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId);
    }

    private function comItens(int $businessId, DevolucaoOcorrencia $ocorrencia): DevolucaoOcorrencia
    {
        $ocorrencia->setRelation('itens', $this->itensQuery($businessId, (int) $ocorrencia->id)->orderBy('id')->get());

        return $ocorrencia;
    }

    private function acumulador(int $businessId, int $compraId): ?Transaction
    {
        return Transaction::where('business_id', $businessId)
            ->where('type', 'purchase_return')
            ->where('return_parent_id', $compraId)
            ->orderBy('id')
            ->first();
    }

    /** Sub-unidade → unidade base (1 quando a linha não usou sub-unidade). */
    private function multiplicador(PurchaseLine $linha): float
    {
        if ($linha->sub_unit_id === null) {
            return 1.0;
        }
        $multiplicador = (float) (DB::table('units')->where('id', $linha->sub_unit_id)->value('base_unit_multiplier') ?? 0);

        return $multiplicador > 0 ? $multiplicador : 1.0;
    }

    private function motivo(mixed $motivo): ?string
    {
        $texto = trim((string) ($motivo ?? ''));

        return $texto === '' ? null : mb_substr($texto, 0, 191);
    }

    /**
     * Onda 6 · parâmetros fiscais vindos da tela, só com as chaves conhecidas e os tipos certos. Os
     * valores fora da lista (finalidade, modo do ST) o serviço da NF-e troca pelo padrão ao ler.
     *
     * @param  array<string,mixed>  $opcoes
     * @return array{fiscal_parametros?: array<string,mixed>}
     */
    private function parametrosFiscais(array $opcoes): array
    {
        if (! array_key_exists('fiscal_parametros', $opcoes) || ! is_array($opcoes['fiscal_parametros'])) {
            return [];
        }
        $p = $opcoes['fiscal_parametros'];
        $mapa = [];
        foreach ((array) ($p['itens_nota'] ?? []) as $linha => $nItem) {
            if ((int) $linha > 0 && (int) $nItem > 0) {
                $mapa[(string) (int) $linha] = (int) $nItem;
            }
        }

        return ['fiscal_parametros' => [
            'finalidade' => mb_substr((string) ($p['finalidade'] ?? 'comercializacao'), 0, 20),
            'motivo' => mb_substr(trim((string) ($p['motivo'] ?? '')), 0, 120),
            'st_modo' => mb_substr((string) ($p['st_modo'] ?? 'outro'), 0, 10),
            'contribuinte_ipi' => (bool) ($p['contribuinte_ipi'] ?? false),
            'estorno_pis_cofins' => (bool) ($p['estorno_pis_cofins'] ?? false),
            'acessorios' => (bool) ($p['acessorios'] ?? true),
            'itens_nota' => $mapa,
        ]];
    }

    /** @param  array<string,mixed>  $opcoes */
    private function guardarParametrosFiscais(DevolucaoOcorrencia $ocorrencia, array $opcoes): void
    {
        $p = $this->parametrosFiscais($opcoes);
        if ($p !== []) {
            $ocorrencia->setAttribute('fiscal_parametros', $p['fiscal_parametros']);
        }
    }

    /**
     * Onda 7 · o frete da compra volta no acerto? Sem resposta, volta.
     *
     * @param  array<string,mixed>  $opcoes
     */
    private function freteVolta(array $opcoes): bool
    {
        return (bool) ($opcoes['frete_volta'] ?? true);
    }

    /**
     * A escolha a gravar, só quando a tela mandou (chave da onda 7 ligada).
     *
     * @param  array<string,mixed>  $opcoes
     * @return array{frete_volta?: bool}
     */
    private function escolhaDoFrete(array $opcoes): array
    {
        return isset($opcoes['frete_volta']) ? ['frete_volta' => (bool) $opcoes['frete_volta']] : [];
    }

    /** Número digitado na tela ("1,5", "1.5", 2) ou null quando vazio. */
    private function numero(mixed $valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }
        $texto = trim((string) $valor);
        if (str_contains($texto, ',')) {
            $texto = str_replace(['.', ','], ['', '.'], $texto);
        }
        if (! is_numeric($texto)) {
            throw new DevolucaoCompraRecusada('Quantidade inválida: '.$valor);
        }

        return (float) $texto;
    }

    private function legivel(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, ',', '.'), '0'), ',');
    }

    private function dinheiro(float $n): string
    {
        return number_format($n, 2, ',', '.');
    }
}
