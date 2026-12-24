<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Crm\Entities\Deal;
use Modules\Crm\Services\Vendas\AtencaoDeVendas;
use Modules\Crm\Services\Vendas\ContatoNovo;
use Modules\Crm\Services\Vendas\FunilDaEmpresa;
use Modules\Crm\Services\Vendas\HistoriaDoNegocio;
use Modules\Crm\Services\Vendas\ImplantacaoService;
use Modules\Crm\Services\Vendas\NegocioService;
use Modules\Crm\Services\Vendas\OfertaService;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\RelatoriosDeVendas;
use Modules\Crm\Services\Vendas\TarefasDoNegocio;

/**
 * Leitura e cadastro por integração (US-CRM-113), em `/connector/api/crm/*`. As outras ações usam os mesmos controllers das telas.
 * A empresa é a do usuário do token, nunca a do pedido, e valem as mesmas permissões, funções ligadas e visão das telas (ADR 0093).
 */
class VendasApiController extends VendasController
{
    public function negocios(Request $request, FunilDaEmpresa $funil): JsonResponse
    {
        $biz = $this->empresa('crm.funil.ver', 'negocio_completo');
        $x = $request->validate(['funil_id' => ['nullable', 'integer'], 'etapa' => ['nullable', 'string', 'max:40'], 'mudou_desde' => ['nullable', 'date'], 'por_pagina' => ['nullable', 'integer', 'between:1,200']]);
        $p = $funil->negocios($biz, isset($x['funil_id']) ? (int) $x['funil_id'] : null, $this->donos($biz))
            ->when($x['etapa'] ?? null, fn ($q, $e) => $q->where('crm_deals.stage', $e))->when($x['mudou_desde'] ?? null, fn ($q, $d) => $q->where('crm_deals.updated_at', '>=', Carbon::parse($d)))
            ->orderBy('crm_deals.id')->paginate((int) ($x['por_pagina'] ?? 50), ['crm_deals.*']);

        return response()->json(['data' => array_map($this->negocioPublico(...), $p->items()), 'pagina' => $p->currentPage(), 'paginas' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function mostrar(int $id): JsonResponse
    {
        $biz = $this->empresa('crm.funil.ver', 'negocio_completo');
        $d = $this->negocio($biz, $id);

        return response()->json(['data' => $this->negocioPublico($d) + ['pessoas' => app(NegocioService::class)->pessoas($biz, $id),
            'propostas' => app(RecursosDeVendas::class)->ligado($biz, 'proposta_com_itens') ? app(OfertaService::class)->doNegocio($biz, $id) : []]]);
    }

    public function criar(Request $request, ContatoNovo $novo, FunilDaEmpresa $funil): JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $x = $request->validate(['titulo' => ['required', 'string', 'max:191'], 'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)], 'valor_estimado' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'data_fechamento_prevista' => ['nullable', 'date'], 'funil_id' => ['nullable', 'integer'], 'origem' => ['nullable', 'string', 'max:20'], 'qualificacao' => ['nullable', 'array', 'max:30'], 'qualificacao.*' => ['nullable', 'string', 'max:300'], 'nao_repetir' => ['nullable', 'boolean']]);
        $f = collect($funil->funis($biz))->firstWhere('id', isset($x['funil_id']) ? (int) $x['funil_id'] : null) ?? abort(404);
        // A mesma chamada feita de novo devolve o negócio que já nasceu, em vez de criar outro.
        if (! empty($x['nao_repetir'])) {
            $ja = DB::table('crm_deals')->where('business_id', $biz)->whereNull('deleted_at')->where('contact_id', (int) $x['contact_id'])->where('titulo', $x['titulo'])->whereNotIn('stage', ['ganho', 'perdido'])->orderBy('id')->first();
            if ($ja !== null) {
                app(\Modules\Crm\Services\Vendas\VisaoDoVendedor::class)->exigir($biz, $this->pessoa(), (int) $ja->owner_user_id);

                return response()->json(['data' => $this->negocioPublico($ja)]);
            }
        }
        $d = Deal::query()->create(['business_id' => $biz, 'contact_id' => (int) $x['contact_id'], 'titulo' => $x['titulo'], 'stage' => $f['etapas'][0]['id'], 'funil_id' => $f['id'], 'origem' => $x['origem'] ?? 'integracao',
            'valor_estimado' => round((float) ($x['valor_estimado'] ?? 0), 2), 'data_fechamento_prevista' => $x['data_fechamento_prevista'] ?? null, 'qualificacao' => $x['qualificacao'] ?? null, 'owner_user_id' => (int) $this->pessoa()->id]);
        $novo->nasceu($biz, (int) $d->id, true);

        return response()->json(['data' => $this->negocioPublico(DB::table('crm_deals')->where('id', $d->id)->first())], 201);
    }

    public function editar(Request $request, int $id, NegocioService $negocios): JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $d = $this->negocio($biz, $id);
        $x = $request->validate(['versao' => ['required', 'integer', 'min:0'], 'titulo' => ['sometimes', 'required', 'string', 'max:191'], 'valor_estimado' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999'], 'data_fechamento_prevista' => ['sometimes', 'nullable', 'date'],
            'owner_user_id' => ['sometimes', 'required', 'integer'], 'contact_id' => ['sometimes', 'required', 'integer'], 'indicado_por_id' => ['sometimes', 'nullable', 'integer'], 'valor_confirmado' => ['sometimes', 'boolean'], 'qualificacao' => ['sometimes', 'array', 'max:30'], 'qualificacao.*' => ['nullable', 'string', 'max:300']]);
        abort_if(isset($x['owner_user_id']) && (int) $x['owner_user_id'] !== (int) $d->owner_user_id && $this->donos($biz) !== null, 403, 'Só quem gerencia vendas muda o responsável.');

        return $this->responder(function () use ($negocios, $biz, $id, $x) {
            $negocios->editar($biz, $id, array_diff_key($x, ['versao' => 1]), (int) $x['versao'], (int) $this->pessoa()->id);

            return $this->negocioPublico($this->negocio($biz, $id));
        });
    }

    public function etapa(Request $request, int $id, NegocioService $negocios): JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $this->negocio($biz, $id);
        $x = $request->validate(['etapa' => ['required', 'string', 'max:40'], 'motivo' => ['nullable', 'string', 'max:40'], 'texto' => ['nullable', 'string', 'max:500'], 'prometido' => ['nullable', 'string', 'max:5000']]);

        return $this->responder(function () use ($negocios, $biz, $id, $x) {
            $negocios->mover($biz, $id, $x['etapa'], $x, (int) $this->pessoa()->id);

            return $this->negocioPublico($this->negocio($biz, $id));
        });
    }

    public function tarefa(Request $request, int $id, TarefasDoNegocio $tarefas): JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $d = $this->negocio($biz, $id);
        $x = $request->validate(['tipo' => ['required', Rule::in(array_keys(TarefasDoNegocio::TIPOS))], 'titulo' => ['required', 'string', 'max:191'], 'vence_em' => ['required', 'date'], 'link' => ['nullable', 'string', 'max:500']]);

        return $this->responder(fn () => ['id' => $tarefas->criar($biz, $id, $x['tipo'], $x['titulo'], Carbon::parse($x['vence_em']), (int) $d->owner_user_id, null, $x['link'] ?? null)], 201);
    }

    public function concluirTarefa(Request $request, int $id, int $tarefa, TarefasDoNegocio $tarefas): JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $this->negocio($biz, $id);
        $x = $request->validate(['resultado' => ['nullable', 'string', 'max:1000']]);

        return $this->responder(function () use ($tarefas, $biz, $id, $tarefa, $x) {
            $tarefas->concluir($biz, $id, $tarefa, $x['resultado'] ?? null, (int) $this->pessoa()->id);

            return ['id' => $tarefa, 'feita' => true];
        });
    }

    public function historia(int $id): JsonResponse
    {
        $biz = $this->empresa('crm.funil.ver', 'negocio_completo');

        return response()->json(['data' => HistoriaDoNegocio::do($biz, $this->negocio($biz, $id))]);
    }

    /** O dia de quem vende e, com `metas_e_relatorios` ligada, as metas e os números do período. */
    public function painel(Request $request, AtencaoDeVendas $atencao, RelatoriosDeVendas $relatorios): JsonResponse
    {
        $biz = $this->empresa('crm.funil.ver', 'negocio_completo');
        $x = $request->validate(['de' => ['nullable', 'date'], 'ate' => ['nullable', 'date', 'after_or_equal:de']]);
        $de = Carbon::parse($x['de'] ?? now()->startOfMonth());
        $ate = Carbon::parse($x['ate'] ?? now());
        $donos = $this->donos($biz);
        $numeros = app(RecursosDeVendas::class)->ligado($biz, 'metas_e_relatorios');

        return response()->json(['periodo' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString()], 'hoje' => $atencao->hoje($biz, $donos), 'metas' => $numeros ? $relatorios->metas($biz, $ate, $donos) : null, 'relatorio' => $numeros ? $relatorios->periodo($biz, $de, $ate, $donos) : null]);
    }

    public function implantacoes(ImplantacaoService $implantacao): JsonResponse
    {
        return response()->json(['data' => $implantacao->quadro($this->empresa('crm.implantacao.ver', 'implantacao'))]);
    }

    public function implantacao(int $id, ImplantacaoService $implantacao): JsonResponse
    {
        $biz = $this->empresa('crm.implantacao.ver', 'implantacao');
        $i = $implantacao->linha($biz, $id);

        return response()->json(['data' => ['id' => (int) $i->id, 'titulo' => $i->titulo, 'situacao' => $i->situacao, 'inicio' => $i->inicio, 'prazo' => $i->prazo, 'tarefas' => $implantacao->tarefas($biz, $id)]]);
    }

    public function concluirTarefaDaImplantacao(int $id, int $tarefa, ImplantacaoService $implantacao): JsonResponse
    {
        $biz = $this->empresa('crm.implantacao.editar', 'implantacao');

        return $this->responder(function () use ($implantacao, $biz, $id, $tarefa) {
            $implantacao->concluirTarefa($biz, $id, $tarefa, (int) $this->pessoa()->id);

            return ['id' => $tarefa, 'feita' => true];
        });
    }

    /** Regra recusada volta 422 com o motivo. */
    private function responder(callable $fazer, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $fazer()], $status);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** @return array<string, mixed> */
    private function negocioPublico(object $d): array
    {
        return ['id' => (int) $d->id, 'titulo' => (string) $d->titulo, 'contact_id' => $d->contact_id !== null ? (int) $d->contact_id : null, 'funil_id' => $d->funil_id !== null ? (int) $d->funil_id : null, 'etapa' => (string) $d->stage, 'valor_estimado' => (float) $d->valor_estimado,
            'valor_confirmado' => (bool) $d->valor_confirmado, 'data_fechamento_prevista' => $d->data_fechamento_prevista ? Carbon::parse($d->data_fechamento_prevista)->toDateString() : null, 'owner_user_id' => (int) $d->owner_user_id, 'motivo_perda' => $d->motivo_perda,
            'origem' => $d->origem, 'versao' => (int) $d->versao, 'mudou_em' => Carbon::parse($d->updated_at)->toIso8601String()];
    }
}
