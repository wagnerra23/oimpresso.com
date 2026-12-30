<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Scopes\ScopeByBusiness;
use App\Services\Acesso\ContasDaPessoa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Razão da devolução de venda (Devolução V3.2, onda 4 — revisão do Wagner no PR #12132).
 *
 * "A ocorrência é o atendimento; cada operação gera o seu documento e o seu lançamento." Ao efetivar,
 * cada PARTE de cada item grava uma linha em `devolucao_lancamentos`:
 *
 *  | efeito              | conta proposta [validar com o contador] | abate do cliente | documento            |
 *  |---------------------|-----------------------------------------|------------------|----------------------|
 *  | devolucao           | devolução de vendas                     | sim              | NF-e de devolução    |
 *  | abatimento          | abatimento concedido (desconto)         | sim              | Nota de Crédito, ou  |
 *  |                     |                                         |                  | só financeiro        |
 *  | retrabalho_garantia | perda de qualidade (despesa)            | não              | OS (custo real)      |
 *  | refacao_cobravel    | receita de vendas (a venda nova)        | não              | OS + venda nova      |
 *
 * Cada linha guarda motivo, causa (setor responsável), quantidade, percentual, valor e o destino
 * financeiro (a escolha da ocorrência: abater as parcelas, crédito, vale, parcela a pagar,
 * estorno, cobrar; ou `automatico`). Os documentos são anotados quando saem (anotarDocumento).
 *
 * REGRA MESTRE (valor): Σ valor das linhas que abatem do cliente = total da ocorrência.
 *   devolução: o total dos itens que voltam (o que o calculateInvoiceTotal devolveu, com desconto e
 *   imposto) rateado pelos itens na proporção do valor de cada um, em centavos; a última parte leva
 *   o resto do arredondamento. abatimento: o valor do item. refação: 0 (o custo é o da OS).
 *
 * Append-only: cancelar a ocorrência grava, para cada linha, o estorno (valor e quantidade
 * negativos, `estorno_de_id`); nada é apagado. Ocorrências anteriores ao razão não têm linhas: a
 * aba Rastro mostra os itens delas, sem gravar (empresa 4 intocada).
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda leitura e escrita.
 */
final class RazaoDaDevolucao
{
    public const EFEITO_DEVOLUCAO = 'devolucao';

    public const EFEITO_ABATIMENTO = 'abatimento';

    public const EFEITO_RETRABALHO = 'retrabalho_garantia';

    public const EFEITO_REFACAO_COBRAVEL = 'refacao_cobravel';

    /** Rótulo, conta proposta e se abate do cliente, por efeito. */
    public const EFEITOS = [
        self::EFEITO_DEVOLUCAO => ['rotulo' => 'Devolução', 'conta' => 'devolucao_vendas', 'abate_cliente' => true],
        self::EFEITO_ABATIMENTO => ['rotulo' => 'Abatimento', 'conta' => 'abatimento_concedido', 'abate_cliente' => true],
        self::EFEITO_RETRABALHO => ['rotulo' => 'Retrabalho em garantia', 'conta' => 'perda_qualidade', 'abate_cliente' => false],
        self::EFEITO_REFACAO_COBRAVEL => ['rotulo' => 'Refação cobrável', 'conta' => 'receita_vendas', 'abate_cliente' => false],
    ];

    /** Contas propostas pelo Luiz — [validar com o contador]. */
    public const CONTAS = [
        'devolucao_vendas' => 'Devolução de vendas',
        'abatimento_concedido' => 'Abatimento concedido',
        'perda_qualidade' => 'Perda de qualidade',
        'receita_vendas' => 'Receita de vendas',
    ];

    public const DESTINO_AUTOMATICO = 'automatico';

    public const DOC_NFE = 'nfe_devolucao';

    public const DOC_NOTA_CREDITO = 'nota_credito';

    public const DOC_FINANCEIRO = 'financeiro';

    public const DOC_OS = 'os';

    private static ?bool $temTabela = null;

    private static ?bool $temPartes = null;

    public function __construct(private readonly NotaDeCreditoDaOcorrencia $notaDeCredito)
    {
    }

    /** A migração do razão rodou? */
    public function disponivel(): bool
    {
        return self::$temTabela ??= Schema::hasTable('devolucao_lancamentos');
    }

    /** As colunas `parte` e `causa` existem nos itens? */
    public function temPartes(): bool
    {
        return self::$temPartes ??= Schema::hasColumn('devolucao_ocorrencia_itens', 'causa');
    }

    // ── Escrita ──────────────────────────────────────────────────────────────────────────────

    /**
     * A ocorrência acabou de ser efetivada: um lançamento por parte. Idempotente (não lança duas
     * vezes a mesma ocorrência enquanto os lançamentos dela valem).
     */
    public function lancarEfetivacao(int $businessId, DevolucaoOcorrencia $ocorrencia, int $userId): void
    {
        if (! $this->disponivel() || $ocorrencia->efetivada_em === null) {
            return;
        }
        if ($this->ativas($businessId, (int) $ocorrencia->id) !== []) {
            return;
        }

        $itens = $this->itens($businessId, (int) $ocorrencia->id);
        $valores = $this->valoresDasPartes($ocorrencia, $itens);
        $vendaId = (int) $ocorrencia->origem_transaction_id;
        $abateSoNoFinanceiro = $itens->contains(fn (DevolucaoOcorrenciaItem $i) => $i->resolucao === DevolucaoOcorrenciaItem::RESOLUCAO_ABATER)
            && $this->notaDeCredito->situacao($businessId, $vendaId)['modo'] === NotaDeCreditoDaOcorrencia::MODO_FINANCEIRO;
        $data = Carbon::parse($ocorrencia->efetivada_em)->toDateString();
        $agora = now();

        $linhas = [];
        foreach ($itens as $item) {
            $efeito = $this->efeitoDo($item, $ocorrencia);
            $regra = self::EFEITOS[$efeito];
            $linhas[] = [
                'business_id' => $businessId,
                'ocorrencia_id' => (int) $ocorrencia->id,
                'ocorrencia_item_id' => (int) $item->id,
                'transaction_sell_line_id' => $item->transaction_sell_line_id,
                'parte' => (int) ($item->getAttribute('parte') ?? 1),
                'efeito' => $efeito,
                'motivo' => $item->motivo,
                'causa' => $item->getAttribute('causa'),
                'quantidade' => round((float) $item->quantidade, 4),
                'percentual' => $item->percentual_abatimento,
                'valor' => $valores[(int) $item->id] ?? 0.0,
                'conta' => $regra['conta'],
                'abate_cliente' => $regra['abate_cliente'],
                'destino_financeiro' => $regra['abate_cliente'] ? ($ocorrencia->financeiro_opcao ?? self::DESTINO_AUTOMATICO) : null,
                'documento_tipo' => $efeito === self::EFEITO_ABATIMENTO && $abateSoNoFinanceiro ? self::DOC_FINANCEIRO : null,
                'documento_id' => null,
                'documento_numero' => null,
                'estorno_de_id' => null,
                'data' => $data,
                'created_by' => $userId > 0 ? $userId : null,
                'created_at' => $agora,
                'updated_at' => $agora,
            ];
        }
        if ($linhas !== []) {
            DB::table('devolucao_lancamentos')->insert($linhas);
        }
    }

    /** A ocorrência efetivada vai ser cancelada: o estorno de cada lançamento que vale. */
    public function estornar(int $businessId, DevolucaoOcorrencia $ocorrencia, int $userId): void
    {
        if (! $this->disponivel()) {
            return;
        }
        $agora = now();
        $estornos = [];
        foreach ($this->ativas($businessId, (int) $ocorrencia->id) as $l) {
            $estornos[] = [
                'business_id' => $businessId,
                'ocorrencia_id' => (int) $l->ocorrencia_id,
                'ocorrencia_item_id' => $l->ocorrencia_item_id,
                'transaction_sell_line_id' => $l->transaction_sell_line_id,
                'parte' => (int) $l->parte,
                'efeito' => (string) $l->efeito,
                'motivo' => $l->motivo,
                'causa' => $l->causa,
                'quantidade' => -1 * (float) $l->quantidade,
                'percentual' => $l->percentual,
                'valor' => -1 * (float) $l->valor,
                'conta' => (string) $l->conta,
                'abate_cliente' => (bool) $l->abate_cliente,
                'destino_financeiro' => $l->destino_financeiro,
                'documento_tipo' => $l->documento_tipo,
                'documento_id' => $l->documento_id,
                'documento_numero' => $l->documento_numero,
                'estorno_de_id' => (int) $l->id,
                'data' => $agora->toDateString(),
                'created_by' => $userId > 0 ? $userId : null,
                'created_at' => $agora,
                'updated_at' => $agora,
            ];
        }
        if ($estornos !== []) {
            DB::table('devolucao_lancamentos')->insert($estornos);
        }
    }

    /**
     * Anota o documento que saiu (NF-e de devolução, Nota de Crédito, OS) nas linhas que valem do
     * efeito (e do item, quando dado). Só preenche onde ainda não há documento.
     */
    public function anotarDocumento(int $businessId, int $ocorrenciaId, string $efeito, string $tipo, ?int $documentoId, ?string $numero, ?int $itemId = null): void
    {
        if (! $this->disponivel()) {
            return;
        }
        $ids = array_map(fn ($l) => (int) $l->id, array_filter(
            $this->ativas($businessId, $ocorrenciaId),
            fn ($l) => $l->efeito === $efeito && $l->documento_id === null && ($itemId === null || (int) $l->ocorrencia_item_id === $itemId)
        ));
        if ($ids === []) {
            return;
        }
        DB::table('devolucao_lancamentos')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->update(['documento_tipo' => $tipo, 'documento_id' => $documentoId, 'documento_numero' => $numero, 'updated_at' => now()]);
    }

    // ── Leitura ──────────────────────────────────────────────────────────────────────────────

    /**
     * Observação legível da baixa no Financeiro: "DV-0012 · abatimento 10% Banner · atraso
     * (Comercial); devolução 3 Placas · defeito (Produção)". Até 250 caracteres.
     */
    public function textoDaBaixa(int $businessId, DevolucaoOcorrencia $ocorrencia): string
    {
        $partes = [];
        $produtos = $this->produtos($businessId, (int) $ocorrencia->origem_transaction_id);
        foreach ($this->itens($businessId, (int) $ocorrencia->id) as $item) {
            $efeito = $this->efeitoDo($item, $ocorrencia);
            if (! self::EFEITOS[$efeito]['abate_cliente']) {
                continue;
            }
            $produto = $produtos[(int) $item->transaction_sell_line_id] ?? 'item';
            $quanto = $efeito === self::EFEITO_ABATIMENTO
                ? $this->numero((float) $item->percentual_abatimento) . '%'
                : $this->numero((float) $item->quantidade);
            $motivo = $item->motivo === null ? 'sem motivo' : mb_strtolower(DevolucaoOcorrenciaItem::MOTIVOS[$item->motivo]['rotulo'] ?? $item->motivo);
            $causa = $item->getAttribute('causa');
            $partes[] = mb_strtolower(self::EFEITOS[$efeito]['rotulo']) . " {$quanto} {$produto} · {$motivo}"
                . ($causa === null ? '' : ' (' . (DevolucaoOcorrenciaItem::CAUSAS[$causa] ?? $causa) . ')');
        }
        $texto = $ocorrencia->numero . ($partes === [] ? '' : ' · ' . implode('; ', $partes));

        return mb_strlen($texto) > 250 ? mb_substr($texto, 0, 249) . '…' : $texto;
    }

    /**
     * A aba "Rastro" da gaveta: cada efeito → para onde foi → valor, com os links; as baixas no
     * Financeiro desta ocorrência; e os totais por causa.
     *
     * @return array<string, mixed>
     */
    public function rastro(int $businessId, DevolucaoOcorrencia $ocorrencia): array
    {
        $produtos = $this->produtos($businessId, (int) $ocorrencia->origem_transaction_id);
        $itens = $this->itens($businessId, (int) $ocorrencia->id)->keyBy('id');
        $gravadas = $this->disponivel() ? DB::table('devolucao_lancamentos')
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrencia->id)
            ->orderBy('id')
            ->get() : collect();
        $doRazao = $gravadas->isNotEmpty();

        // Sem razão (ocorrência anterior a ele, ou ainda não efetivada): lido dos itens, sem gravar.
        if (! $doRazao) {
            $valores = $this->valoresDasPartes($ocorrencia, $itens->values());
            $gravadas = $itens->values()->map(function (DevolucaoOcorrenciaItem $i) use ($ocorrencia, $valores) {
                $efeito = $this->efeitoDo($i, $ocorrencia);

                return (object) [
                    'id' => null, 'ocorrencia_item_id' => (int) $i->id, 'transaction_sell_line_id' => $i->transaction_sell_line_id,
                    'parte' => (int) ($i->getAttribute('parte') ?? 1), 'efeito' => $efeito, 'motivo' => $i->motivo,
                    'causa' => $i->getAttribute('causa'), 'quantidade' => (float) $i->quantidade, 'percentual' => $i->percentual_abatimento,
                    'valor' => $valores[(int) $i->id] ?? 0.0, 'conta' => self::EFEITOS[$efeito]['conta'],
                    'abate_cliente' => self::EFEITOS[$efeito]['abate_cliente'],
                    'destino_financeiro' => self::EFEITOS[$efeito]['abate_cliente'] ? ($ocorrencia->financeiro_opcao ?? self::DESTINO_AUTOMATICO) : null,
                    'documento_tipo' => null, 'documento_id' => null, 'documento_numero' => null, 'estorno_de_id' => null,
                    'data' => $ocorrencia->efetivada_em === null ? null : Carbon::parse($ocorrencia->efetivada_em)->toDateString(),
                ];
            });
        }

        $documentos = $this->documentosVivos($businessId, $ocorrencia);
        $linhas = [];
        $porCausa = [];
        foreach ($gravadas as $l) {
            $item = $l->ocorrencia_item_id === null ? null : $itens->get((int) $l->ocorrencia_item_id);
            $documento = $this->documentoDaLinha($businessId, $l, $item, $documentos);
            $custo = $documento !== null && $documento['tipo'] === self::DOC_OS ? $documento['custo'] : null;
            $estorno = $l->estorno_de_id !== null;
            $causa = $l->causa === null ? null : (string) $l->causa;
            $valor = round((float) $l->valor, 2);
            $linhas[] = [
                'id' => $l->id === null ? null : (int) $l->id,
                'parte' => (int) $l->parte,
                'produto' => $produtos[(int) $l->transaction_sell_line_id] ?? '—',
                'efeito' => (string) $l->efeito,
                'efeito_rotulo' => self::EFEITOS[$l->efeito]['rotulo'] ?? (string) $l->efeito,
                'motivo' => $l->motivo === null ? null : (DevolucaoOcorrenciaItem::MOTIVOS[$l->motivo]['rotulo'] ?? (string) $l->motivo),
                'causa' => $causa === null ? null : (DevolucaoOcorrenciaItem::CAUSAS[$causa] ?? $causa),
                'quantidade' => round((float) $l->quantidade, 4),
                'percentual' => $l->percentual === null ? null : round((float) $l->percentual, 2),
                'valor' => $valor,
                'conta' => self::CONTAS[$l->conta] ?? (string) $l->conta,
                'abate_cliente' => (bool) $l->abate_cliente,
                'destino_financeiro' => $l->destino_financeiro === null ? null
                    : ($l->destino_financeiro === self::DESTINO_AUTOMATICO ? 'Financeiro abate o devido' : (DevolucaoOcorrencia::FIN_OPCOES[$l->destino_financeiro] ?? (string) $l->destino_financeiro)),
                'documento' => $documento,
                'custo' => $custo,
                'estorno' => $estorno,
                'data' => $l->data === null ? null : (string) $l->data,
            ];

            $chave = $causa ?? 'sem_causa';
            $porCausa[$chave] ??= ['causa' => $causa === null ? 'Sem causa' : (DevolucaoOcorrenciaItem::CAUSAS[$causa] ?? $causa), 'devolvido' => 0.0, 'abatido' => 0.0, 'retrabalho' => 0.0];
            if ($l->efeito === self::EFEITO_DEVOLUCAO) {
                $porCausa[$chave]['devolvido'] = round($porCausa[$chave]['devolvido'] + $valor, 2);
            } elseif ($l->efeito === self::EFEITO_ABATIMENTO) {
                $porCausa[$chave]['abatido'] = round($porCausa[$chave]['abatido'] + $valor, 2);
            } elseif ($custo !== null && ! $estorno) {
                $porCausa[$chave]['retrabalho'] = round($porCausa[$chave]['retrabalho'] + $custo['valor'], 2);
            }
        }

        $baixas = $this->baixasDaOcorrencia($businessId, (int) $ocorrencia->id);
        $abateCliente = round(array_sum(array_map(fn ($l) => $l['abate_cliente'] ? $l['valor'] : 0.0, $linhas)), 2);

        return [
            'do_razao' => $doRazao,
            'linhas' => $linhas,
            'baixas' => $baixas,
            'por_causa' => array_values($porCausa),
            'totais' => [
                // Prova da conta: o que abate do cliente bate com o total da ocorrência.
                'abate_cliente' => $abateCliente,
                'ocorrencia' => round((float) $ocorrencia->total, 2),
                'confere' => $ocorrencia->estado === DevolucaoOcorrencia::ESTADO_CANCELADA
                    || abs($abateCliente - round((float) $ocorrencia->total, 2)) < 0.005,
                'baixado' => round(array_sum(array_column($baixas, 'valor')), 2),
            ],
        ];
    }

    /**
     * As partes de várias ocorrências de uma vez, para o relatório por causa (só leitura). A mesma
     * regra do rastro: do razão, quando a ocorrência tem lançamentos que valem; senão, lidas dos
     * itens, sem gravar (ocorrência anterior ao razão, ou ainda aguardando o recebimento). O custo
     * é o da OS de retrabalho da parte (o mesmo da aba Rastro). Ocorrência com todos os lançamentos
     * estornados (cancelada) não tem parte. Poucas consultas para todas (não uma por ocorrência).
     *
     * @param  iterable<DevolucaoOcorrencia>  $ocorrencias  já conferidas contra a empresa
     * @return array<int, list<array{causa:?string, efeito:string, valor:float, custo:float}>> ocorrencia_id => partes
     */
    public function partesPorOcorrencia(int $businessId, iterable $ocorrencias): array
    {
        $porId = [];
        foreach ($ocorrencias as $o) {
            if ((int) $o->business_id === $businessId) {
                $porId[(int) $o->id] = $o;
            }
        }
        if ($porId === []) {
            return [];
        }

        $itens = [];
        $lancamentos = [];
        foreach (array_chunk(array_keys($porId), 500) as $lote) {
            DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->whereIn('ocorrencia_id', $lote)
                ->orderBy('id')
                ->get()
                ->each(function (DevolucaoOcorrenciaItem $i) use (&$itens) {
                    $itens[(int) $i->ocorrencia_id][(int) $i->id] = $i;
                });
            if ($this->disponivel()) {
                DB::table('devolucao_lancamentos')
                    ->where('business_id', $businessId)
                    ->whereIn('ocorrencia_id', $lote)
                    ->orderBy('id')
                    ->get(['id', 'ocorrencia_id', 'ocorrencia_item_id', 'efeito', 'causa', 'valor', 'documento_id', 'estorno_de_id'])
                    ->each(function ($l) use (&$lancamentos) {
                        $lancamentos[(int) $l->ocorrencia_id][] = $l;
                    });
            }
        }

        $custos = [];
        $saida = [];
        foreach ($porId as $id => $ocorrencia) {
            $doItem = $itens[$id] ?? [];
            $todas = collect($lancamentos[$id] ?? []);
            $partes = [];
            if ($todas->isNotEmpty()) {
                $estornadas = $todas->whereNotNull('estorno_de_id')->pluck('estorno_de_id')->map(fn ($x) => (int) $x)->all();
                foreach ($todas->whereNull('estorno_de_id') as $l) {
                    if (in_array((int) $l->id, $estornadas, true)) {
                        continue;
                    }
                    $item = $l->ocorrencia_item_id === null ? null : ($doItem[(int) $l->ocorrencia_item_id] ?? null);
                    $partes[] = $this->parteDoRelatorio($businessId, (string) $l->efeito, $l->causa, (float) $l->valor, $item?->ordem_id ?? $l->documento_id, $custos);
                }
            } else {
                $valores = $this->valoresDasPartes($ocorrencia, collect(array_values($doItem)));
                foreach ($doItem as $itemId => $item) {
                    $partes[] = $this->parteDoRelatorio($businessId, $this->efeitoDo($item, $ocorrencia), $item->getAttribute('causa'), $valores[$itemId] ?? 0.0, $item->ordem_id, $custos);
                }
            }
            $saida[$id] = $partes;
        }

        return $saida;
    }

    // ── Peças ────────────────────────────────────────────────────────────────────────────────

    /**
     * Uma parte do relatório. Custo só para retrabalho e refação com OS (como o rastro), lido uma
     * vez por OS.
     *
     * @param  array<int, float>  $custos  memória das OS já lidas
     * @return array{causa:?string, efeito:string, valor:float, custo:float}
     */
    private function parteDoRelatorio(int $businessId, string $efeito, mixed $causa, float $valor, mixed $ordemId, array &$custos): array
    {
        $custo = 0.0;
        if ($ordemId !== null && in_array($efeito, [self::EFEITO_RETRABALHO, self::EFEITO_REFACAO_COBRAVEL], true)) {
            $ordem = (int) $ordemId;
            $custos[$ordem] ??= (float) ($this->custoDaOs($businessId, $ordem)['valor'] ?? 0.0);
            $custo = $custos[$ordem];
        }

        return [
            'causa' => $causa === null || $causa === '' ? null : (string) $causa,
            'efeito' => $efeito,
            'valor' => round($valor, 2),
            'custo' => round($custo, 2),
        ];
    }

    private function efeitoDo(DevolucaoOcorrenciaItem $item, DevolucaoOcorrencia $ocorrencia): string
    {
        return match ($item->resolucao) {
            DevolucaoOcorrenciaItem::RESOLUCAO_ABATER => self::EFEITO_ABATIMENTO,
            DevolucaoOcorrenciaItem::RESOLUCAO_REFAZER => $ocorrencia->refacao_tipo === DevolucaoOcorrencia::REFACAO_COBRAVEL
                ? self::EFEITO_REFACAO_COBRAVEL
                : self::EFEITO_RETRABALHO,
            default => self::EFEITO_DEVOLUCAO,
        };
    }

    /**
     * Valor de cada parte, em reais (2 casas), pela regra do cabeçalho: abatimento = o valor do item;
     * devolução = o total da devolução da ocorrência (total − abatimento) rateado pelos itens que
     * voltam, em centavos, a última leva o resto; refação = 0.
     *
     * @param  \Illuminate\Support\Collection<int, DevolucaoOcorrenciaItem>  $itens
     * @return array<int, float> item_id => valor
     */
    private function valoresDasPartes(DevolucaoOcorrencia $ocorrencia, $itens): array
    {
        $valores = [];
        $devolver = [];
        foreach ($itens as $i) {
            if ($i->resolucao === DevolucaoOcorrenciaItem::RESOLUCAO_ABATER) {
                $valores[(int) $i->id] = round((float) $i->total, 2);
            } elseif ($i->resolucao === DevolucaoOcorrenciaItem::RESOLUCAO_REFAZER) {
                $valores[(int) $i->id] = 0.0;
            } else {
                $devolver[(int) $i->id] = (int) round((float) $i->total * 100);
            }
        }
        if ($devolver === []) {
            return $valores;
        }
        $alvo = (int) round(((float) $ocorrencia->total - (float) ($ocorrencia->abatimento_total ?? 0)) * 100);
        $soma = array_sum($devolver);
        $restante = $alvo;
        $ultimo = array_key_last($devolver);
        foreach ($devolver as $id => $centavos) {
            $parte = $id === $ultimo ? $restante : ($soma > 0 ? (int) round($centavos * $alvo / $soma) : 0);
            $restante -= $parte;
            $valores[$id] = $parte / 100;
        }

        return $valores;
    }

    /**
     * Lançamentos que valem: os normais que ainda não têm estorno.
     *
     * @return list<object>
     */
    private function ativas(int $businessId, int $ocorrenciaId): array
    {
        if (! $this->disponivel()) {
            return [];
        }
        $todas = DB::table('devolucao_lancamentos')
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId)
            ->orderBy('id')
            ->get();
        $estornadas = $todas->whereNotNull('estorno_de_id')->pluck('estorno_de_id')->map(fn ($id) => (int) $id)->all();

        return $todas->whereNull('estorno_de_id')->reject(fn ($l) => in_array((int) $l->id, $estornadas, true))->values()->all();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, DevolucaoOcorrenciaItem> */
    private function itens(int $businessId, int $ocorrenciaId)
    {
        return DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId)
            ->orderBy('id')
            ->get();
    }

    /** @return array<int, string> sell_line_id => nome do produto (com a variação) */
    private function produtos(int $businessId, int $vendaId): array
    {
        return DB::table('transaction_sell_lines as l')
            ->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
            ->where('t.business_id', $businessId)
            ->where('p.business_id', $businessId)
            ->where('l.transaction_id', $vendaId)
            ->get(['l.id', 'p.name', 'p.type', 'v.name as variacao'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => $r->type === 'variable' && $r->variacao ? "{$r->name} - {$r->variacao}" : (string) $r->name])
            ->all();
    }

    /**
     * NF-e de devolução e Nota de Crédito valendo para a ocorrência (lidas agora, com o número), e a
     * venda nova da refação cobrável.
     *
     * @return array{nfe:?array{id:int, numero:string, status:string}, nota_credito:?array{id:int, numero:string, status:string}, venda:?array{id:int, numero:string}}
     */
    private function documentosVivos(int $businessId, DevolucaoOcorrencia $ocorrencia): array
    {
        $nfe = null;
        if (class_exists(\Modules\NfeBrasil\Services\DevolucaoService::class) && Schema::hasTable('nfe_emissoes')) {
            $n = app(\Modules\NfeBrasil\Services\DevolucaoService::class)->nfeDaOcorrencia($businessId, (int) $ocorrencia->id);
            if ($n !== null) {
                $nfe = ['id' => (int) $n->id, 'numero' => (string) $n->numero, 'status' => (string) $n->status];
            }
        }
        $nc = $this->notaDeCredito->valendo($businessId, (int) $ocorrencia->id);
        $venda = null;
        if ($ocorrencia->refacao_venda_id !== null) {
            $v = DB::table('transactions')->where('business_id', $businessId)->where('id', (int) $ocorrencia->refacao_venda_id)->first(['id', 'invoice_no']);
            if ($v !== null) {
                $venda = ['id' => (int) $v->id, 'numero' => (string) $v->invoice_no];
            }
        }

        return [
            'nfe' => $nfe,
            'nota_credito' => $nc === null ? null : ['id' => $nc['id'], 'numero' => $nc['numero'], 'status' => $nc['status']],
            'venda' => $venda,
        ];
    }

    /**
     * O documento da linha, com o link: NF-e de devolução e Nota de Crédito (DANFE), OS da refação
     * (com o custo), ou "só no financeiro". Prefere o que está vivo agora ao anotado.
     *
     * @param  array{nfe:?array{id:int, numero:string, status:string}, nota_credito:?array{id:int, numero:string, status:string}, venda:?array{id:int, numero:string}}  $vivos
     * @return array{tipo:string, rotulo:string, numero:?string, link:?string, status:?string, custo:?array{valor:float, fechado:bool}, venda:?array{id:int, numero:string, link:string}}|null
     */
    private function documentoDaLinha(int $businessId, object $l, ?DevolucaoOcorrenciaItem $item, array $vivos): ?array
    {
        $base = ['numero' => null, 'link' => null, 'status' => null, 'custo' => null, 'venda' => null];
        if ($l->efeito === self::EFEITO_DEVOLUCAO) {
            $n = $vivos['nfe'];
            if ($n === null && $l->documento_numero === null) {
                return null;
            }

            return ['tipo' => self::DOC_NFE, 'rotulo' => 'NF-e de devolução'] + array_merge($base, [
                'numero' => $n !== null ? $n['numero'] : $l->documento_numero,
                'link' => $n === null ? null : "/nfe-brasil/emissoes/{$n['id']}/danfe-pdf",
                'status' => $n !== null ? $n['status'] : null,
            ]);
        }
        if ($l->efeito === self::EFEITO_ABATIMENTO) {
            $n = $vivos['nota_credito'];
            if ($n !== null || $l->documento_tipo === self::DOC_NOTA_CREDITO) {
                return ['tipo' => self::DOC_NOTA_CREDITO, 'rotulo' => 'Nota de Crédito'] + array_merge($base, [
                    'numero' => $n !== null ? $n['numero'] : $l->documento_numero,
                    'link' => $n === null ? null : "/nfe-brasil/emissoes/{$n['id']}/danfe-pdf",
                    'status' => $n !== null ? $n['status'] : null,
                ]);
            }

            return $l->documento_tipo === self::DOC_FINANCEIRO
                ? ['tipo' => self::DOC_FINANCEIRO, 'rotulo' => 'Só no financeiro (venda sem NF-e)'] + $base
                : null;
        }

        $ordemId = $item?->ordem_id ?? $l->documento_id;
        if ($ordemId === null) {
            return null;
        }
        $venda = $l->efeito === self::EFEITO_REFACAO_COBRAVEL && $vivos['venda'] !== null
            ? $vivos['venda'] + ['link' => "/sells/{$vivos['venda']['id']}/edit"]
            : null;

        return ['tipo' => self::DOC_OS, 'rotulo' => 'OS de retrabalho'] + array_merge($base, [
            'numero' => (string) $ordemId,
            'link' => "/producao/ordens/{$ordemId}",
            'custo' => $this->custoDaOs($businessId, (int) $ordemId),
            'venda' => $venda,
        ]);
    }

    /**
     * Custo real da OS: o congelado quando a OS terminou; senão o de agora (parcial), pela mesma
     * conta do CustoRealService. Null sem o módulo Produção.
     *
     * @return array{valor:float, fechado:bool}|null
     */
    private function custoDaOs(int $businessId, int $ordemId): ?array
    {
        if (! Schema::hasTable('pcp_ordens')) {
            return null;
        }
        $ordem = DB::table('pcp_ordens')->where('business_id', $businessId)->where('id', $ordemId)->first(['custo_real', 'custo_congelado_em']);
        if ($ordem === null) {
            return null;
        }
        if ($ordem->custo_congelado_em !== null && $ordem->custo_real !== null) {
            return ['valor' => round((float) $ordem->custo_real, 2), 'fechado' => true];
        }
        if (! class_exists(\Modules\Producao\Services\CustoRealService::class)) {
            return null;
        }
        $custo = app(\Modules\Producao\Services\CustoRealService::class)->daOs($businessId, 'pcp_ordem', $ordemId);

        return ['valor' => round((float) $custo['total'], 2), 'fechado' => false];
    }

    /**
     * Baixas de compensação no Financeiro que vieram desta ocorrência (com o estorno), com o título e
     * a parcela.
     *
     * @return list<array{titulo:string, parcela:?string, vencimento:?string, valor:float, estorno:bool, data:string, link:string}>
     */
    private function baixasDaOcorrencia(int $businessId, int $ocorrenciaId): array
    {
        if (! Schema::hasTable('fin_titulo_baixas') || ! Schema::hasColumn('fin_titulo_baixas', 'devolucao_ocorrencia_id')) {
            return [];
        }

        return ContasDaPessoa::limitar(DB::table('fin_titulo_baixas as b')
            ->join('fin_titulos as t', function ($j) use ($businessId) {
                $j->on('t.id', '=', 'b.titulo_id')->where('t.business_id', '=', $businessId);
            })
            ->where('b.business_id', $businessId)
            ->where('b.devolucao_ocorrencia_id', $ocorrenciaId)
            ->orderBy('b.id'), $businessId, 't')
            ->get(['b.valor_baixa', 'b.estorno_de_id', 'b.data_baixa', 't.numero', 't.parcela_numero', 't.parcela_total', 't.vencimento'])
            ->map(fn ($b) => [
                'titulo' => (string) $b->numero,
                'parcela' => $b->parcela_numero === null ? null : ($b->parcela_total ? "{$b->parcela_numero}/{$b->parcela_total}" : (string) $b->parcela_numero),
                'vencimento' => $b->vencimento === null ? null : (string) $b->vencimento,
                'valor' => round((float) $b->valor_baixa, 2),
                'estorno' => $b->estorno_de_id !== null,
                'data' => (string) $b->data_baixa,
                'link' => '/financeiro/unificado?' . http_build_query(['lente' => 'receber', 'busca' => (string) $b->numero]),
            ])
            ->values()
            ->all();
    }

    private function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, ',', '.'), '0'), ',');
    }
}
