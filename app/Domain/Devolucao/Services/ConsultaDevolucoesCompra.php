<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Utils\Util;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Leitura das devoluções de compra para a lista React de Compras › Devoluções (onda 5): abas por
 * estado, KPIs, linhas e a gaveta. Só lê.
 *
 * Valor (regra mestre): os números saem gravados das ocorrências (o serviço calculou) e vão como
 * número e como texto do `num_f`; a tela não calcula.
 *
 * Tier 0: a ocorrência e a compra são da empresa, e a compra está num local permitido ao usuário.
 */
final class ConsultaDevolucoesCompra
{
    /**
     * Estados da devolução de compra, na ordem da tela. Onda 7: "Expedida" = o estoque já saiu (pela
     * NF-e autorizada ou, sem nota, ao concluir). "Concluída" com a nota ainda não autorizada está a
     * expedir; a de antes da onda 7 já saiu ao concluir (a gaveta diz qual é qual).
     */
    public const ESTADOS = [
        DevolucaoOcorrencia::ESTADO_RASCUNHO => 'Rascunho',
        DevolucaoOcorrencia::ESTADO_CONCLUIDA => 'Concluída',
        DevolucaoOcorrencia::ESTADO_EXPEDIDA => 'Expedida',
        DevolucaoOcorrencia::ESTADO_CANCELADA => 'Cancelada',
    ];

    private const LIMITE = 300;

    public function __construct(private readonly Util $util)
    {
    }

    /** @return list<array{estado:string, rotulo:string, n:int}> */
    public function abas(int $businessId): array
    {
        $contagem = $this->base($businessId)
            ->groupBy('o.estado')
            ->select('o.estado', DB::raw('COUNT(*) as n'))
            ->pluck('n', 'o.estado');

        $abas = [];
        foreach (self::ESTADOS as $codigo => $rotulo) {
            $abas[] = ['estado' => $codigo, 'rotulo' => $rotulo, 'n' => (int) ($contagem[$codigo] ?? 0)];
        }

        return $abas;
    }

    /** @return array{registradas_mes:int, em_andamento:int, valor_mes:float, valor_mes_texto:string} */
    public function kpis(int $businessId): array
    {
        $inicio = now()->startOfMonth();
        $registradas = (int) $this->base($businessId)->where('o.created_at', '>=', $inicio)->where('o.canal', '<>', DevolucaoOcorrencia::CANAL_LEGADO)->count();
        $andamento = (int) $this->base($businessId)->where('o.estado', DevolucaoOcorrencia::ESTADO_RASCUNHO)->count();
        $valor = round((float) $this->base($businessId)
            ->whereNotNull('o.efetivada_em')
            ->whereNull('o.cancelada_em')
            ->where('o.efetivada_em', '>=', $inicio)
            ->where('o.canal', '<>', DevolucaoOcorrencia::CANAL_LEGADO)
            ->sum('o.total'), 2);

        return [
            'registradas_mes' => $registradas,
            'em_andamento' => $andamento,
            'valor_mes' => $valor,
            'valor_mes_texto' => $this->util->num_f($valor, true),
        ];
    }

    /**
     * @return array{linhas: list<array<string, mixed>>, truncado: bool}
     */
    public function linhas(int $businessId, string $estado, string $q): array
    {
        $query = $this->base($businessId)
            ->leftJoin('contacts as c', 'c.id', '=', 'cp.contact_id')
            ->select(
                'o.id', 'o.numero', 'o.estado', 'o.canal', 'o.motivo_geral', 'o.total', 'o.created_at', 'o.efetivada_em',
                'cp.id as compra_id', 'cp.ref_no as compra_ref', 'cp.chave_entrada',
                'c.name as contato', 'c.supplier_business_name',
                DB::raw('(SELECT COUNT(*) FROM devolucao_ocorrencia_itens i WHERE i.ocorrencia_id = o.id AND i.business_id = o.business_id) as n_itens'),
                DB::raw('(SELECT d.chave_44 FROM nfe_dfe_recebidos d WHERE d.business_id = o.business_id AND d.transaction_id = cp.id LIMIT 1) as chave_dfe')
            );
        if ($estado !== '') {
            $query->where('o.estado', $estado);
        }
        if ($q !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
            $digitos = preg_replace('/\D/', '', $q) ?? '';
            $query->where(function ($w) use ($like, $digitos) {
                $w->where('o.numero', 'like', $like)
                    ->orWhere('cp.ref_no', 'like', $like)
                    ->orWhere('c.name', 'like', $like)
                    ->orWhere('c.supplier_business_name', 'like', $like);
                if ($digitos !== '' && strlen($digitos) <= 9) {
                    $w->orWhereRaw('SUBSTRING(cp.chave_entrada, 26, 9) = ?', [str_pad(ltrim($digitos, '0') ?: '0', 9, '0', STR_PAD_LEFT)]);
                }
            });
        }

        $linhas = $query->orderByDesc('o.created_at')->orderByDesc('o.id')->limit(self::LIMITE + 1)->get();
        $truncado = $linhas->count() > self::LIMITE;

        return [
            'linhas' => $linhas->take(self::LIMITE)->map(function ($r) {
                $chave = $this->chave((string) ($r->chave_entrada ?? '')) ?? $this->chave((string) ($r->chave_dfe ?? ''));

                return [
                    'id' => (int) $r->id,
                    'numero' => (string) $r->numero,
                    'data' => $this->data($r->efetivada_em ?? $r->created_at),
                    'fornecedor' => $this->fornecedor($r->supplier_business_name, $r->contato),
                    'compra_id' => (int) $r->compra_id,
                    'compra_ref' => (string) ($r->compra_ref ?? ''),
                    'nota' => $chave === null ? null : (string) (int) substr($chave, 25, 9),
                    'motivo' => $r->motivo_geral,
                    'itens' => (int) $r->n_itens,
                    'total' => round((float) $r->total, 2),
                    'total_texto' => $this->util->num_f((float) $r->total, true),
                    'estado' => (string) $r->estado,
                    'estado_rotulo' => self::ESTADOS[$r->estado] ?? (string) $r->estado,
                    'legado' => $r->canal === DevolucaoOcorrencia::CANAL_LEGADO,
                ];
            })->values()->all(),
            'truncado' => $truncado,
        ];
    }

    /**
     * Gaveta: a ocorrência com itens, compra, nota e a devolução da compra (o acumulado).
     *
     * @param  array{cancelar:bool, editar:bool}  $pode
     * @return array<string, mixed>|null
     */
    public function detalhe(int $businessId, int $id, array $pode): ?array
    {
        $o = $this->base($businessId)
            ->leftJoin('contacts as c', 'c.id', '=', 'cp.contact_id')
            ->leftJoin('business_locations as l', 'l.id', '=', 'cp.location_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.created_by')
            ->where('o.id', $id)
            ->first([
                'o.*', 'cp.id as compra_id', 'cp.ref_no as compra_ref', 'cp.transaction_date as compra_data', 'cp.chave_entrada', 'cp.location_id as compra_location_id',
                'c.name as contato', 'c.supplier_business_name', 'l.name as local', 'u.first_name', 'u.last_name',
            ]);
        if ($o === null) {
            return null;
        }

        $itens = DB::table('devolucao_ocorrencia_itens as i')
            ->join('purchase_lines as pl', 'pl.id', '=', 'i.purchase_line_id')
            ->join('products as p', 'p.id', '=', 'pl.product_id')
            ->leftJoin('variations as v', 'v.id', '=', 'pl.variation_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('i.business_id', $businessId)
            ->where('p.business_id', $businessId)
            ->where('i.ocorrencia_id', $o->id)
            ->orderBy('i.id')
            ->leftJoin('business_locations as ls', function ($j) use ($businessId) {
                $j->on('ls.id', '=', 'i.destino_location_id')->where('ls.business_id', '=', $businessId);
            })
            ->get(['i.quantidade', 'i.preco_unitario', 'i.total', 'p.name', 'p.type', 'v.name as variacao', 'v.sub_sku', 'u.short_name', 'ls.name as local_saida'])
            ->map(fn ($i) => [
                'produto' => (string) $i->name.($i->type === 'variable' && $i->variacao ? ' — '.$i->variacao : ''),
                'sku' => $i->sub_sku,
                'quantidade' => round((float) $i->quantidade, 4),
                'unidade' => (string) ($i->short_name ?? ''),
                'preco_texto' => $this->util->num_f((float) $i->preco_unitario, true),
                'total_texto' => $this->util->num_f((float) $i->total, true),
                // Onda 7: de onde o item sai (null = o local da compra).
                'local_saida' => $i->local_saida === null ? null : (string) $i->local_saida,
            ])->all();

        $chave = $this->chave((string) ($o->chave_entrada ?? ''))
            ?? $this->chave((string) (DB::table('nfe_dfe_recebidos')->where('business_id', $businessId)->where('transaction_id', $o->compra_id)->value('chave_44') ?? ''));

        $acumulador = DB::table('transactions as pr')
            ->leftJoin('transaction_payments as tp', 'tp.transaction_id', '=', 'pr.id')
            ->where('pr.business_id', $businessId)
            ->where('pr.type', 'purchase_return')
            ->where('pr.return_parent_id', $o->compra_id)
            ->groupBy('pr.id', 'pr.ref_no', 'pr.final_total', 'pr.payment_status')
            ->orderBy('pr.id')
            ->first(['pr.id', 'pr.ref_no', 'pr.final_total', 'pr.payment_status', DB::raw('COALESCE(SUM(tp.amount), 0) as pago')]);

        $acertado = FinanceiroDaDevolucaoCompra::acertado($businessId, [(int) $o->compra_id])[(int) $o->compra_id] ?? 0.0;

        $estado = (string) $o->estado;
        $vale = $o->efetivada_em !== null && $o->cancelada_em === null;
        // Onda 7: como a mercadoria sai (e se já saiu) e o acerto no Financeiro.
        $modelo = DevolucaoOcorrencia::withoutGlobalScope(\App\Scopes\ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->find($o->id);

        return [
            'id' => (int) $o->id,
            'numero' => (string) $o->numero,
            'estado' => $estado,
            'estado_rotulo' => self::ESTADOS[$estado] ?? $estado,
            'legado' => $o->canal === DevolucaoOcorrencia::CANAL_LEGADO,
            'motivo' => $o->motivo_geral,
            'criada_em' => $this->data($o->created_at),
            'efetivada_em' => $this->data($o->efetivada_em),
            'cancelada_em' => $this->data($o->cancelada_em),
            'motivo_cancelamento' => $o->motivo_cancelamento,
            'por' => trim(((string) ($o->first_name ?? '')).' '.((string) ($o->last_name ?? ''))) ?: null,
            'fornecedor' => $this->fornecedor($o->supplier_business_name, $o->contato),
            'compra' => [
                'id' => (int) $o->compra_id,
                'ref_no' => (string) ($o->compra_ref ?? ''),
                'data' => $this->data($o->compra_data),
                'local' => $o->local,
            ],
            'nota' => $chave === null ? null : [
                'chave' => $chave,
                'numero' => (string) (int) substr($chave, 25, 9),
                'serie' => (string) (int) substr($chave, 22, 3),
            ],
            'itens' => $itens,
            'antes_imposto_texto' => $this->util->num_f((float) $o->total_antes_imposto, true),
            'desconto_texto' => (float) $o->desconto_valor > 0 ? $this->util->num_f((float) $o->desconto_valor, true) : null,
            'imposto_texto' => $this->util->num_f((float) $o->imposto, true),
            'sem_frete' => $modelo !== null && $modelo->frete_volta === false,
            'acrescimos_texto' => $modelo !== null && $modelo->acrescimos() > 0.005 ? $this->util->num_f($modelo->acrescimos(), true) : null,
            'total' => round((float) $o->total, 2),
            'total_texto' => $this->util->num_f((float) $o->total, true),
            'devolucao_compra' => ($vale && $acumulador !== null) ? [
                'id' => (int) $acumulador->id,
                'ref_no' => (string) $acumulador->ref_no,
                'total_texto' => $this->util->num_f((float) $acumulador->final_total, true),
                'pago_texto' => $this->util->num_f((float) $acumulador->pago, true),
                'acertado_texto' => $acertado > 0.005 ? $this->util->num_f($acertado, true) : null,
                'devido_texto' => $this->util->num_f(max(0.0, (float) $acumulador->final_total - (float) $acumulador->pago - $acertado), true),
            ] + self::situacaoDoAcerto((string) $acumulador->payment_status, (float) $acumulador->final_total - (float) $acumulador->pago, $acertado) : null,
            'expedicao' => $modelo === null || $estado === DevolucaoOcorrencia::ESTADO_RASCUNHO
                ? null
                : $this->expedicao($businessId, $modelo, (int) ($o->compra_location_id ?? 0), $pode['editar']),
            'financeiro' => $modelo === null ? null : $this->financeiro($businessId, $modelo),
            'acoes' => [
                'continuar' => $estado === DevolucaoOcorrencia::ESTADO_RASCUNHO && $pode['editar'],
                'excluir' => $estado === DevolucaoOcorrencia::ESTADO_RASCUNHO && $pode['editar'],
                'cancelar' => $vale && $pode['cancelar'],
            ],
        ];
    }

    /**
     * Onda 7 · a expedição da ocorrência; registrar a saída à mão só para quem pode editar.
     *
     * @return array<string, mixed>|null
     */
    private function expedicao(int $businessId, DevolucaoOcorrencia $o, int $localDaCompra, bool $podeEditar): ?array
    {
        $r = app(ExpedicaoDaDevolucaoCompra::class)->resumo($businessId, $o, $localDaCompra);
        if ($r !== null) {
            $r['pode_registrar_saida'] = $r['pode_registrar_saida'] && $podeEditar;
        }

        return $r;
    }

    /**
     * Onda 7 · o acerto da ocorrência no Financeiro, com os valores também em texto (a tela não formata).
     *
     * @return array<string, mixed>|null
     */
    private function financeiro(int $businessId, DevolucaoOcorrencia $o): ?array
    {
        $r = app(FinanceiroDaDevolucaoCompra::class)->resumo($businessId, $o);
        if ($r === null) {
            return null;
        }
        $r['valor_texto'] = $this->util->num_f((float) $r['valor'], true);
        $r['vencimento_texto'] = $this->data($r['vencimento']);
        if ($r['titulo'] !== null) {
            $r['titulo']['valor_texto'] = $this->util->num_f((float) $r['titulo']['valor'], true);
            $r['titulo']['aberto_texto'] = $this->util->num_f((float) $r['titulo']['aberto'], true);
            $r['titulo']['vencimento_texto'] = $this->data($r['titulo']['vencimento']);
        }
        if ($r['agrupamento'] !== null) {
            $r['agrupamento']['saldo_texto'] = $this->util->num_f(abs((float) $r['agrupamento']['saldo']), true);
        }

        return $r;
    }

    /** Ocorrências de compra da empresa, com a compra da empresa num local permitido. */
    private function base(int $businessId): Builder
    {
        $query = DB::table('devolucao_ocorrencias as o')
            ->join('transactions as cp', function ($j) use ($businessId) {
                $j->on('cp.id', '=', 'o.origem_transaction_id')
                    ->where('cp.business_id', '=', $businessId)
                    ->where('cp.type', '=', 'purchase');
            })
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_COMPRA);

        // permitted_locations() devolve 'all' ou a lista de ids (o docblock dele diz só "string").
        $permitidos = auth()->user()->permitted_locations($businessId);
        if ($permitidos !== 'all') {
            $query->whereIn('cp.location_id', array_map('intval', (array) $permitidos));
        }

        return $query;
    }

    /**
     * A situação da devolução para a tela: a do núcleo, ou "Acertada" quando o Financeiro já cobriu o que faltava.
     *
     * @return array{pagamento: string, pagamento_rotulo: string}
     */
    public static function situacaoDoAcerto(string $doNucleo, float $devido, float $acertado): array
    {
        if ($doNucleo !== 'paid' && $acertado > 0.005) {
            $falta = $devido - $acertado > 0.005;

            return ['pagamento' => $falta ? 'partial' : 'paid', 'pagamento_rotulo' => $falta ? (string) __('lang_v1.partial') : 'Acertada'];
        }

        return ['pagamento' => $doNucleo, 'pagamento_rotulo' => (string) ($doNucleo === 'paid' ? __('lang_v1.received') : __('lang_v1.'.$doNucleo))];
    }

    private function fornecedor(?string $empresa, ?string $nome): ?string
    {
        $texto = trim((string) (($empresa ?? '') !== '' ? $empresa : ($nome ?? '')));

        return $texto === '' ? null : $texto;
    }

    private function chave(string $texto): ?string
    {
        $d = preg_replace('/\D/', '', $texto) ?? '';

        return strlen($d) === 44 ? $d : null;
    }

    private function data(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return \Carbon::parse((string) $valor)->format('d/m/Y H:i');
    }
}
