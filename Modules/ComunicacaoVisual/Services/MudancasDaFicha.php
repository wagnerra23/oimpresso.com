<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;

/**
 * O bloco "quando o combinado muda" da ficha da OS (US-COMVIS-024..030). Só lê. Traz apenas o que a empresa ligou,
 * e o histórico do que já aconteceu (que aparece mesmo se a função for desligada depois).
 *
 * Valor a cobrar só para quem vê orçamento, custo de terceiro só para quem cuida do custo: quem não pode recebe
 * nulo, e não um valor escondido na página. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class MudancasDaFicha
{
    public function __construct(
        private readonly RecursosDaGrafica $recursos,
        private readonly EntregasDaOs $entregas,
    ) {}

    /** @return array<string, mixed> */
    public function montar(int $businessId, int $osId, bool $veValor, bool $veCusto): array
    {
        $ligado = $this->recursos->daEmpresa($businessId);
        $dia = fn ($v) => $v === null ? null : Carbon::parse($v)->toDateString();
        $da = fn (string $tabela) => DB::table($tabela)->where($tabela.'.business_id', $businessId)->where($tabela.'.os_id', $osId);

        return [
            'ligado' => $ligado,
            'historico' => $da('comvis_os_mudancas')->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'comvis_os_mudancas.user_id')->where('u.business_id', $businessId))
                ->orderByDesc('comvis_os_mudancas.id')->limit(50)
                ->get(['comvis_os_mudancas.id', 'comvis_os_mudancas.tipo', 'comvis_os_mudancas.motivo', 'comvis_os_mudancas.responsavel', 'comvis_os_mudancas.valor_cobrar', 'comvis_os_mudancas.created_at', 'u.first_name'])
                ->map(fn ($m) => ['id' => (int) $m->id, 'tipo' => (string) $m->tipo, 'rotulo' => MudancaDaOs::TIPOS[$m->tipo] ?? (string) $m->tipo, 'motivo' => (string) $m->motivo,
                    'responsavel' => $m->responsavel, 'valor_cobrar' => $veValor && (float) $m->valor_cobrar > 0 ? (float) $m->valor_cobrar : null,
                    'quando' => Carbon::parse($m->created_at)->toIso8601String(), 'quem' => $m->first_name])->all(),
            'versao_aberta' => $ligado['mudar_aceito'] && $veValor
                ? DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('os_alterada_id', $osId)->whereNull('deleted_at')
                    ->whereIn('status', AceiteDoOrcamento::ABERTOS)->first(['id', 'numero', 'versao'])
                : null,
            'terceiros' => ! $ligado['terceiros'] ? [] : $da('comvis_terceiros')
                ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'comvis_terceiros.fornecedor_id')->where('c.business_id', $businessId))
                ->orderBy('comvis_terceiros.id')->select('comvis_terceiros.*', 'c.name as fornecedor')->get()
                ->map(fn ($t) => ['id' => (int) $t->id, 'tipo' => (string) $t->tipo, 'descricao' => (string) $t->descricao, 'fornecedor' => $t->fornecedor,
                    'custo' => $veCusto ? (float) $t->custo : null, 'prometido_para' => $dia($t->prometido_para), 'situacao' => (string) $t->situacao, 'motivo' => $t->motivo,
                    'atrasado' => $t->tipo === 'servico' && $t->situacao === 'enviado' && $t->prometido_para !== null && $dia($t->prometido_para) < Carbon::today()->toDateString(),
                    'refaz_id' => $t->refaz_id !== null ? (int) $t->refaz_id : null])->all(),
            'fornecedores' => ! $ligado['terceiros'] ? [] : DB::table('contacts')->where('business_id', $businessId)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')
                ->orderBy('name')->limit(300)->get(['id', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->all(),
            'saldo' => $ligado['entregas'] ? array_values($this->entregas->saldo($businessId, $osId)) : [],
            'entregas' => ! $ligado['entregas'] ? [] : $da('comvis_entregas')->orderByDesc('id')->limit(50)->get(['id', 'tipo', 'recebido_por', 'volumes', 'observacoes', 'created_at'])
                ->map(fn ($e) => ['id' => (int) $e->id, 'tipo' => (string) $e->tipo, 'recebido_por' => $e->recebido_por, 'volumes' => (int) $e->volumes,
                    'observacoes' => $e->observacoes, 'quando' => Carbon::parse($e->created_at)->toIso8601String()])->all(),
            'prateleira' => $ligado['entregas'] ? DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('prateleira') : null,
            'pendencias' => ! $ligado['pendencias'] ? [] : $da('comvis_os_pendencias')->orderBy('id')->get(['id', 'tipo', 'descricao', 'validade', 'resolvida_em'])
                ->map(fn ($p) => ['id' => (int) $p->id, 'tipo' => (string) $p->tipo, 'descricao' => (string) $p->descricao, 'validade' => $dia($p->validade), 'resolvida' => $p->resolvida_em !== null])->all(),
        ];
    }
}
