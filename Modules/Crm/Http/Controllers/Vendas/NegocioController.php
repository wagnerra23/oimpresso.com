<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Crm\Entities\Deal;
use Modules\Crm\Services\ContatoRepetido;
use Modules\Crm\Services\Vendas\AjudaDaIa;
use Modules\Crm\Services\Vendas\AtencaoDeVendas;
use Modules\Crm\Services\Vendas\ContatoNovo;
use Modules\Crm\Services\Vendas\FechamentoService;
use Modules\Crm\Services\Vendas\FunilDaEmpresa;
use Modules\Crm\Services\Vendas\HistoriaDoNegocio;
use Modules\Crm\Services\Vendas\NegocioService;
use Modules\Crm\Services\Vendas\OfertaService;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\RelatoriosDeVendas;
use Modules\Crm\Services\Vendas\TarefasDoNegocio;

/** Página do negócio e o que se faz nele (US-CRM-100 a US-CRM-103). Função `negocio_completo`. */
class NegocioController extends VendasController
{
    public function __construct(
        private readonly NegocioService $negocios,
        private readonly TarefasDoNegocio $tarefas,
        private readonly FunilDaEmpresa $funil,
        private readonly RecursosDeVendas $recursos,
    ) {}

    public function show(int $id): Response
    {
        $biz = $this->empresa('crm.funil.ver', 'negocio_completo');
        $d = $this->negocio($biz, $id);
        $funilId = $d->funil_id !== null ? (int) $d->funil_id : null;
        $ligadas = $this->recursos->daEmpresa($biz);
        $c = DB::table('contacts')->where('business_id', $biz)->where('id', $d->contact_id)->first(['id', 'name', 'supplier_business_name', 'mobile', 'email']);

        return Inertia::render('Crm/Negocio/Index', [
            'negocio' => [
                'id' => (int) $d->id, 'titulo' => (string) $d->titulo, 'etapa' => (string) $d->stage, 'funil_id' => $funilId, 'valor' => (float) $d->valor_estimado, 'valor_confirmado' => (bool) $d->valor_confirmado,
                'fechamento_previsto' => $d->data_fechamento_prevista, 'versao' => (int) $d->versao, 'responsavel_id' => (string) $d->owner_user_id, 'motivo_perda' => NegocioService::MOTIVOS[$d->motivo_perda] ?? null,
                'qualificacao' => (object) ((array) json_decode((string) $d->qualificacao, true)), 'indicado_por_id' => $d->indicado_por_id, 'indicado_por' => $d->indicado_por_id ? DB::table('contacts')->where('business_id', $biz)->where('id', $d->indicado_por_id)->value('name') : null,
                'contato' => $c === null ? null : ['id' => (int) $c->id, 'nome' => trim((string) ($c->supplier_business_name ?: $c->name)), 'telefone' => $c->mobile !== '0' ? $c->mobile : null, 'email' => $c->email],
            ],
            'etapas' => $this->funil->etapas($biz, $funilId),
            'motivos' => NegocioService::MOTIVOS,
            'tipos_de_tarefa' => TarefasDoNegocio::TIPOS,
            'perguntas' => app(\Modules\Crm\Services\Vendas\AjustesDeVendas::class)->ler($biz, 'perguntas')['ramos'],
            'roteiro' => collect(app(\Modules\Crm\Services\Vendas\AjustesDeVendas::class)->ler($biz, 'roteiros')['ramos'])->firstWhere('ramo', ((array) json_decode((string) $d->qualificacao, true))['ramo'] ?? 'geral'),
            'ramos' => \Modules\Crm\Services\Vendas\ModelosDeImplantacao::RAMOS,
            'equipe' => $this->equipe($biz),
            'pode_editar' => $this->pessoa()->can('crm.funil.editar'),
            'pode_gerir' => $this->pessoa()->can('crm.vendas.gerir'),
            'eu' => (int) $this->pessoa()->id,
            'funcoes' => $ligadas,
            'historia' => Inertia::defer(fn () => HistoriaDoNegocio::do($biz, $d)),
            'tarefas' => Inertia::defer(fn () => $this->listaDeTarefas($biz, $id)),
            'pessoas' => $this->negocios->pessoas($biz, $id),
            'propostas' => $ligadas['proposta_com_itens'] ? app(OfertaService::class)->doNegocio($biz, $id) : [],
            'ganho' => $ligadas['fechamento'] && ! in_array($d->stage, ['ganho', 'perdido'], true) ? app(FechamentoService::class)->previa($biz, $id, $d->contact_id !== null ? (int) $d->contact_id : null, (float) $d->valor_estimado, (bool) $d->valor_confirmado) : null,
            'veio_de' => collect((array) (((array) json_decode((string) $d->metadata, true))['transitions'] ?? []))->last()['from'] ?? null,
            'contrato' => $ligadas['fechamento'] ? app(FechamentoService::class)->contrato($biz, $id) : null,
            'implantacao_id' => $ligadas['implantacao'] ? DB::table('crm_implantacoes')->where('business_id', $biz)->where('deal_id', $id)->value('id') : null,
            'ajuda' => fn () => ['nota' => app(AtencaoDeVendas::class)->nota($biz, $d), 'mensagem' => app(AtencaoDeVendas::class)->mensagem($biz, $d), 'chance' => app(RelatoriosDeVendas::class)->chancePeloHistorico($biz, $funilId, (string) $d->stage)],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $d = $this->negocio($biz, $id);
        $dados = $request->validate([
            'versao' => ['required', 'integer', 'min:0'], 'titulo' => ['sometimes', 'required', 'string', 'max:191'], 'valor_estimado' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999'],
            'data_fechamento_prevista' => ['sometimes', 'nullable', 'date'], 'owner_user_id' => ['sometimes', 'required', 'integer'], 'contact_id' => ['sometimes', 'nullable', 'integer'], 'indicado_por_id' => ['sometimes', 'nullable', 'integer'],
            'valor_confirmado' => ['sometimes', 'boolean'], 'qualificacao' => ['sometimes', 'array', 'max:30'], 'qualificacao.*' => ['nullable', 'string', 'max:300'],
        ]);
        // Quem só vê os seus não passa negócio adiante sem gerir vendas.
        if (isset($dados['owner_user_id']) && (int) $dados['owner_user_id'] !== (int) $d->owner_user_id && $this->donos($biz) !== null) {
            return $this->tentar(fn () => throw new \DomainException('Só quem gerencia vendas muda o responsável.'), '');
        }

        return $this->tentar(fn () => $this->negocios->editar($biz, $id, array_diff_key($dados, ['versao' => 1]), (int) $dados['versao'], (int) $this->pessoa()->id), 'Negócio atualizado.');
    }

    public function etapa(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $this->negocio($biz, $id);
        $x = $request->validate(['etapa' => ['required', 'string', 'max:40'], 'motivo' => ['nullable', 'string', 'max:40'], 'texto' => ['nullable', 'string', 'max:500'], 'prometido' => ['nullable', 'string', 'max:5000']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->negocios->mover($biz, $id, $x['etapa'], $x, (int) $this->pessoa()->id);
        }, 'Negócio atualizado.');
    }

    public function reabrir(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $this->negocio($biz, $id);
        $x = $request->validate(['etapa' => ['required', 'string', 'max:40'], 'motivo' => ['required', 'string', 'max:500']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->negocios->reabrir($biz, $id, $x['etapa'], $x['motivo'], (int) $this->pessoa()->id);
        }, 'Negócio reaberto.');
    }

    public function tarefa(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $d = $this->negocio($biz, $id);
        $x = $request->validate(['tipo' => ['required', Rule::in(array_keys(TarefasDoNegocio::TIPOS))], 'titulo' => ['required', 'string', 'max:191'], 'vence_em' => ['required', 'date'], 'responsavel_id' => ['nullable', 'integer'], 'link' => ['nullable', 'string', 'max:500']]);

        return $this->tentar(function () use ($biz, $id, $x, $d) {
            $this->tarefas->criar($biz, $id, $x['tipo'], $x['titulo'], Carbon::parse($x['vence_em']), (int) ($x['responsavel_id'] ?? $d->owner_user_id), null, $x['link'] ?? null);
        }, 'Tarefa marcada.');
    }

    public function mudarTarefa(Request $request, int $id, int $tarefa): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $d = $this->negocio($biz, $id);
        $x = $request->validate(['feita' => ['nullable', 'boolean'], 'resultado' => ['nullable', 'string', 'max:1000'], 'vence_em' => ['required_without:feita', 'nullable', 'date'],
            'proxima' => ['nullable', 'array'], 'proxima.titulo' => ['required_with:proxima', 'string', 'max:191'], 'proxima.vence_em' => ['required_with:proxima', 'date']]);

        return $this->tentar(function () use ($biz, $id, $tarefa, $x, $d) {
            if (empty($x['feita'])) {
                $this->tarefas->remarcar($biz, $id, $tarefa, Carbon::parse($x['vence_em']), (int) $this->pessoa()->id);

                return;
            }
            // O próximo passo nasce junto: o negócio não fica sem tarefa depois de uma demonstração.
            DB::transaction(function () use ($biz, $id, $tarefa, $x, $d) {
                $aberta = DB::table('crm_negocio_tarefas')->where('business_id', $biz)->where('deal_id', $id)->where('id', $tarefa)->whereNull('feita_em')->lockForUpdate()->exists();
                $this->tarefas->concluir($biz, $id, $tarefa, $x['resultado'] ?? null, (int) $this->pessoa()->id);
                if ($aberta && ! empty($x['proxima'])) {
                    $this->tarefas->criar($biz, $id, 'retorno', $x['proxima']['titulo'], Carbon::parse($x['proxima']['vence_em']), (int) $d->owner_user_id);
                }
            });
        }, empty($x['feita']) ? 'Tarefa remarcada.' : 'Tarefa feita.');
    }

    public function pessoas(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $this->negocio($biz, $id);
        $x = $request->validate(['versao' => ['required', 'integer', 'min:0'], 'pessoas' => ['present', 'array', 'max:20'], 'pessoas.*.nome' => ['required', 'string', 'max:120'], 'pessoas.*.papel' => ['required', Rule::in(['decide', 'usa', 'paga', 'influencia'])], 'pessoas.*.email' => ['nullable', 'email', 'max:160'], 'pessoas.*.telefone' => ['nullable', 'string', 'max:30']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->negocios->definirPessoas($biz, $id, $x['pessoas'], (int) $x['versao'], (int) $this->pessoa()->id);
        }, 'Pessoas atualizadas.');
    }

    public function anotar(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $this->negocio($biz, $id);
        $x = $request->validate(['texto' => ['required', 'string', 'max:1000']], ['texto.required' => 'Escreva a anotação.']);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->negocios->comentar($biz, $id, $x['texto'], (int) $this->pessoa()->id);
        }, 'Anotado.');
    }

    /** Um vendedor saiu, ou uma seleção muda de mãos. Só quem gerencia vendas. */
    public function transferir(Request $request): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'negocio_completo');
        $x = $request->validate(['ids' => ['required_without:de', 'array', 'max:500'], 'ids.*' => ['integer'], 'de' => ['nullable', 'integer'], 'para' => ['required', 'integer']]);

        return $this->tentar(function () use ($biz, $x) {
            $n = $this->negocios->transferir($biz, isset($x['ids']) ? array_map('intval', $x['ids']) : null, isset($x['de']) ? (int) $x['de'] : null, (int) $x['para'], null, (int) $this->pessoa()->id);

            return $n === 1 ? '1 negócio passou para o novo responsável.' : "{$n} negócios passaram para o novo responsável.";
        }, '');
    }

    public function moverVarios(Request $request): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $x = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'], 'etapa' => ['required', 'string', 'max:40'], 'motivo' => ['nullable', 'string', 'max:40'], 'texto' => ['nullable', 'string', 'max:500']]);
        $r = $this->negocios->moverVarios($biz, $x['ids'], $x['etapa'], $x, $this->donos($biz), (int) $this->pessoa()->id);
        $feito = $r['recusados'] === [] ? "{$r['feitos']} negócio(s) mudaram de etapa." : "{$r['feitos']} mudaram e ".count($r['recusados']).' ficaram: '.implode(' ', array_unique($r['recusados']));
        if ($this->porIntegracao()) {
            return response()->json(['message' => $feito, 'feitos' => $r['feitos'], 'recusados' => (object) $r['recusados']], $r['feitos'] === 0 && $r['recusados'] !== [] ? 422 : 200);
        }

        return $r['recusados'] === [] ? back()->with('success', $feito) : back()->withErrors(['geral' => $feito]);
    }

    /** Conversas do WhatsApp que ainda não viraram negócio. */
    public function conversas(): JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $l = DB::table('whatsapp_conversations as w')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'w.contact_id')->where('c.business_id', $biz))->where('w.business_id', $biz)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('crm_deals as d')->where('d.business_id', $biz)->whereColumn('d.conversa_id', 'w.id')->whereNull('d.deleted_at')->whereNotIn('d.stage', ['ganho', 'perdido']))
            ->orderByDesc('w.last_message_at')->limit(30)->get(['w.id', 'w.customer_phone', 'c.name', 'w.last_message_at']);

        return response()->json(['conversas' => $l->map(fn ($w) => ['id' => (int) $w->id, 'nome' => $w->name ?: $w->customer_phone, 'telefone' => $w->customer_phone, 'quando' => $w->last_message_at ? Carbon::parse($w->last_message_at)->format('d/m/Y H:i') : null])]);
    }

    /** A conversa vira negócio com o contato certo, sem digitar de novo. Clicar duas vezes abre o mesmo. */
    public function daConversa(int $conversa, ContatoRepetido $repetido, ContatoNovo $novo): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'negocio_completo');
        $eu = (int) $this->pessoa()->id;
        [$id, $nasceu] = DB::transaction(function () use ($biz, $conversa, $repetido, $eu) {
            $w = DB::table('whatsapp_conversations')->where('business_id', $biz)->where('id', $conversa)->lockForUpdate()->first();
            abort_if($w === null, 404);
            $ja = DB::table('crm_deals')->where('business_id', $biz)->where('conversa_id', $conversa)->whereNull('deleted_at')->whereNotIn('stage', ['ganho', 'perdido'])->value('id');
            if ($ja !== null) {
                return [(int) $ja, false];
            }
            $contato = $w->contact_id !== null ? DB::table('contacts')->where('business_id', $biz)->where('id', $w->contact_id)->first(['id', 'name']) : $repetido->achar($biz, $w->customer_phone, null);
            if ($contato === null) {
                $c = new \App\Contact;
                $c->forceFill(['business_id' => $biz, 'type' => 'customer', 'name' => 'WhatsApp '.$w->customer_phone, 'mobile' => ContatoRepetido::telefone($w->customer_phone) ?: $w->customer_phone, 'contact_id' => 'WPP'.$conversa, 'created_by' => $eu])->save();
                $contato = $c;
            }
            $d = Deal::query()->create(['business_id' => $biz, 'contact_id' => (int) $contato->id, 'titulo' => mb_substr('WhatsApp: '.$contato->name, 0, 191), 'stage' => Deal::STAGE_LEAD, 'origem' => 'whatsapp', 'valor_estimado' => 0, 'owner_user_id' => (int) ($w->assigned_user_id ?? $eu), 'conversa_id' => $conversa]);

            return [(int) $d->id, true];
        });
        if ($nasceu) {
            $novo->nasceu($biz, $id, false);
        }

        $feito = $nasceu ? 'Conversa virou negócio.' : 'Esta conversa já tem negócio aberto.';

        return $this->porIntegracao() ? response()->json(['message' => $feito, 'id' => $id]) : redirect("/crm/negocios/{$id}")->with('success', $feito);
    }

    public function ia(Request $request, int $id, AjudaDaIa $ia): JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'ajuda_da_ia');
        $d = $this->negocio($biz, $id);
        $x = $request->validate(['pedido' => ['required', Rule::in(['resumo', 'proposta', 'mensagem'])]]);
        try {
            return response()->json(['texto' => $ia->pedir($biz, $d, $x['pedido'], (int) $this->pessoa()->id)]);
        } catch (\DomainException|\App\Exceptions\LimiteDeIaAtingido $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage()], 422);
        }
    }

    /** Planilha do funil com os mesmos filtros e a mesma visão da tela. Texto que começa como fórmula vai como texto. */
    public function exportar(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $biz = $this->empresa('crm.funil.ver', 'negocio_completo');
        $donos = $this->donos($biz);
        $funilId = ctype_digit($this->texto($request, 'funil')) ? (int) $this->texto($request, 'funil') : null;
        $rotulos = array_column($this->funil->etapas($biz, $funilId), 'rotulo', 'id');
        $q = $this->funil->negocios($biz, $funilId, $donos)->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'crm_deals.contact_id')->where('c.business_id', $biz))->leftJoin('users as u', 'u.id', '=', 'crm_deals.owner_user_id')
            ->when($this->texto($request, 'q') !== '', fn ($x) => $this->funil->buscar($x, $this->texto($request, 'q'), 'crm_deals'))
            ->when(ctype_digit($this->texto($request, 'responsavel')), fn ($x) => $x->where('crm_deals.owner_user_id', (int) $this->texto($request, 'responsavel')))
            ->select(['crm_deals.*', 'c.name as contato', 'c.supplier_business_name as empresa', 'u.first_name', 'u.last_name'])->orderBy('crm_deals.id');
        $seguro = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($q, $rotulos, $seguro) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Número', 'Título', 'Cliente', 'Etapa', 'Valor', 'Previsão', 'Responsável', 'Origem', 'Campanha', 'Motivo da perda', 'Criado em', 'Fechado em'], ';', '"', '');
            foreach ($q->cursor() as $d) {
                fputcsv($f, [$d->id, $seguro($d->titulo), $seguro($d->empresa ?: $d->contato), $rotulos[$d->stage] ?? $d->stage, number_format((float) $d->valor_estimado, 2, ',', ''), $d->data_fechamento_prevista ? Carbon::parse($d->data_fechamento_prevista)->format('d/m/Y') : '',
                    $seguro(trim($d->first_name.' '.$d->last_name)), $seguro($d->utm_source ?: $d->origem), $seguro($d->utm_campaign), NegocioService::MOTIVOS[$d->motivo_perda] ?? '', Carbon::parse($d->created_at)->format('d/m/Y'), $d->fechado_em ? Carbon::parse($d->fechado_em)->format('d/m/Y') : ''], ';', '"', '');
            }
            fclose($f);
        }, 'funil-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return list<array<string, mixed>> */
    private function listaDeTarefas(int $biz, int $id): array
    {
        return DB::table('crm_negocio_tarefas as t')->leftJoin('users as u', 'u.id', '=', 't.responsavel_id')->where('t.business_id', $biz)->where('t.deal_id', $id)->orderByRaw('t.feita_em IS NOT NULL, t.vence_em')->limit(200)->get(['t.*', 'u.first_name'])
            ->map(fn ($t) => ['id' => (int) $t->id, 'tipo' => TarefasDoNegocio::TIPOS[$t->tipo] ?? $t->tipo, 'demonstracao' => $t->tipo === 'demonstracao', 'titulo' => $t->titulo, 'link' => $t->link, 'vence_em' => Carbon::parse($t->vence_em)->toIso8601String(), 'atrasada' => $t->feita_em === null && Carbon::parse($t->vence_em)->isPast(), 'feita_em' => $t->feita_em ? Carbon::parse($t->feita_em)->format('d/m/Y H:i') : null,
                'resultado' => $t->resultado, 'responsavel' => $t->first_name])->all();
    }
}
