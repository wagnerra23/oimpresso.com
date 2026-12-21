<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController as OrdemDaCv;
use Modules\Producao\Entities\Ordem;

/**
 * Lista geral de Ordens de Serviço (protótipo `os-page.jsx`, rota `os`): todas as OS da empresa numa
 * tabela só, para todas as verticais. Só lê.
 *
 * Fontes (nenhuma tabela nova — o mesmo recorte do QuadroDaProducao):
 *  - `pcp_ordens` (OS por item, ADR 0436): etapa = nome da etapa FSM (`current_stage_id`).
 *  - `comvis_os` (Comunicação Visual): etapa = `status_etapa`.
 * OS da Oficina e folhas do Repair ficam onde estão (ADR 0436 item 1) e não entram aqui.
 *
 * `passo` é a posição no stepper do protótipo (0 orçado · 1 aprovação de arte · 2 produção ·
 * 3 acabamento · 4 expedição · 5 entregue); o rótulo mostrado é o da fonte (`etapa`).
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta e em todo join.
 */
class OrdensDeServico
{
    public const PASSOS = ['orcado', 'aprovacao', 'producao', 'acabamento', 'expedicao', 'entregue'];

    /** Etapa da OS da CV → passo. */
    private const PASSO_CV = ['arte' => 1, 'producao' => 2, 'finalizando' => 3, 'entrega' => 4, 'instalacao' => 4, 'concluida' => 5];

    /** Etapa FSM da OS por item → passo. Concluída é o fim do item; sem etapa = ainda não liberada. */
    private const PASSO_PCP = ['aguardando_liberacao' => 1, 'aguardando_material' => 2, 'na_fila' => 2, 'em_execucao' => 2,
        'pausada' => 2, 'retrabalho' => 2, 'concluida' => 5];

    private const LIMITE = 300;

    /**
     * @param  array{pcp: bool, cv: bool, valor: bool}  $pode
     * @return list<array<string, mixed>>
     */
    public function lista(int $biz, array $pode, CarbonInterface $hoje): array
    {
        $linhas = array_merge($pode['pcp'] ? $this->doPcp($biz, $pode['valor']) : [], $pode['cv'] ? $this->daCv($biz, $pode['valor']) : []);
        $dia = $hoje->toDateString();
        foreach ($linhas as &$l) {
            $l['atrasada'] = $l['aberta'] && $l['prazo'] !== null && $l['prazo'] < $dia;
        }
        unset($l);
        // Prazo que vence antes em cima; sem prazo no fim; empate pela mais nova.
        usort($linhas, fn ($a, $b) => [$a['prazo'] === null, $a['prazo'], -$a['id']] <=> [$b['prazo'] === null, $b['prazo'], -$b['id']]);

        return $linhas;
    }

    /** @return list<array<string, mixed>> */
    private function doPcp(int $biz, bool $valor): array
    {
        return DB::table('pcp_ordens as po')
            ->leftJoin('sale_process_stages as st', 'st.id', '=', 'po.current_stage_id')
            ->leftJoin('sale_processes as sp', fn ($j) => $j->on('sp.id', '=', 'st.process_id')->where('sp.business_id', $biz))
            ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'po.product_id')->where('p.business_id', $biz))
            ->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'po.transaction_id')->where('t.business_id', $biz))
            ->leftJoin('transaction_sell_lines as tsl', fn ($j) => $j->on('tsl.id', '=', 'po.transaction_sell_line_id')->on('tsl.transaction_id', '=', 't.id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 't.contact_id')->where('c.business_id', $biz))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'po.funcionario_id')->where('u.business_id', $biz))
            ->where('po.business_id', $biz)
            ->orderByDesc('po.id')->limit(self::LIMITE)
            ->get(['po.id', 'po.quantidade', 'po.prazo_prometido', 'po.funcionario_id', 'po.created_at', 't.invoice_no',
                'p.name as produto', 'c.name as cliente', 'c.mobile', 'st.key as etapa_chave', 'st.name as etapa',
                'st.is_terminal', 'sp.id as processo', 'tsl.unit_price_inc_tax', 'tsl.quantity as qtd_venda',
                'u.first_name', 'u.last_name'])
            ->map(function ($o) use ($valor) {
                // Etapa de outro processo/empresa não é lida (o join do processo exige a empresa).
                $chave = $o->processo !== null ? (string) $o->etapa_chave : null;

                return [
                    'tipo' => Ordem::OS_TIPO, 'id' => (int) $o->id, 'numero' => 'OP '.$o->id,
                    'href' => '/producao/ordens/'.$o->id, 'venda' => $o->invoice_no,
                    'cliente' => $o->cliente, 'contato' => $o->mobile,
                    'produto' => $o->produto, 'quantidade' => $o->quantidade !== null ? (float) $o->quantidade : null,
                    'etapa' => $chave !== null ? (string) $o->etapa : 'Aguardando liberação',
                    'etapa_chave' => $chave, 'passo' => self::PASSO_PCP[$chave] ?? 1,
                    'cancelada' => $chave === 'cancelada',
                    'aberta' => ! ($chave !== null && (bool) $o->is_terminal),
                    'responsavel_id' => $o->funcionario_id !== null ? (int) $o->funcionario_id : null,
                    'responsavel' => $this->nome($o->first_name, $o->last_name),
                    'prazo' => $o->prazo_prometido !== null ? substr((string) $o->prazo_prometido, 0, 10) : null,
                    'valor' => $valor && $o->unit_price_inc_tax !== null
                        ? round((float) $o->unit_price_inc_tax * (float) $o->qtd_venda, 2) : null,
                ];
            })->all();
    }

    /** @return list<array<string, mixed>> */
    private function daCv(int $biz, bool $valor): array
    {
        $os = DB::table('comvis_os as os')
            ->leftJoin('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'os.orcamento_id')->where('orc.business_id', $biz))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'orc.contato_id')->where('c.business_id', $biz))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'os.responsavel_producao_id')->where('u.business_id', $biz))
            ->where('os.business_id', $biz)->whereNull('os.deleted_at')
            ->orderByDesc('os.id')->limit(self::LIMITE)
            ->get(['os.id', 'os.numero', 'os.orcamento_id', 'os.status_etapa', 'os.data_prazo', 'os.valor_total',
                'os.responsavel_producao_id', 'c.name as cliente', 'c.mobile', 'u.first_name', 'u.last_name']);
        $itens = DB::table('comvis_orcamento_itens')->where('business_id', $biz)
            ->whereIn('orcamento_id', $os->pluck('orcamento_id')->filter()->unique()->all())
            ->orderBy('ordem')->orderBy('id')->get(['orcamento_id', 'descricao'])->groupBy('orcamento_id');

        return $os->map(fn ($o) => [
            'tipo' => 'comvis_os', 'id' => (int) $o->id, 'numero' => (string) $o->numero,
            'href' => '/comunicacao-visual/ordens/'.$o->id, 'venda' => null,
            'cliente' => $o->cliente, 'contato' => $o->mobile,
            'produto' => $o->orcamento_id !== null
                ? (($itens[$o->orcamento_id] ?? collect())->pluck('descricao')->filter()->take(2)->implode(' + ') ?: null) : null,
            'quantidade' => null,
            'etapa' => OrdemDaCv::rotulo((string) $o->status_etapa), 'etapa_chave' => (string) $o->status_etapa,
            'passo' => self::PASSO_CV[$o->status_etapa] ?? 1,
            'cancelada' => $o->status_etapa === 'cancelada',
            'aberta' => ! in_array($o->status_etapa, ['concluida', 'cancelada'], true),
            'responsavel_id' => $o->responsavel_producao_id !== null ? (int) $o->responsavel_producao_id : null,
            'responsavel' => $this->nome($o->first_name, $o->last_name),
            'prazo' => $o->data_prazo !== null ? substr((string) $o->data_prazo, 0, 10) : null,
            'valor' => $valor ? round((float) $o->valor_total, 2) : null,
        ])->all();
    }

    private function nome(?string $primeiro, ?string $ultimo): ?string
    {
        $n = trim(($primeiro ?? '').' '.($ultimo ?? ''));

        return $n !== '' ? $n : null;
    }
}
