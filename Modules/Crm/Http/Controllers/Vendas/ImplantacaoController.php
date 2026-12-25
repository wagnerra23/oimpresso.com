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
use Modules\Crm\Services\Vendas\AjustesDeVendas;
use Modules\Crm\Services\Vendas\EmpresaOperadora;
use Modules\Crm\Services\Vendas\ImplantacaoService;
use Modules\Crm\Services\Vendas\ModelosDeImplantacao;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\SaudeDoCliente;

/** Quadro e ficha das implantações (US-CRM-109 a US-CRM-111). Função `implantacao`. */
class ImplantacaoController extends VendasController
{
    public function __construct(private readonly ImplantacaoService $implantacao, private readonly ModelosDeImplantacao $modelos, private readonly RecursosDeVendas $recursos) {}

    public function index(): Response
    {
        $biz = $this->empresa('crm.implantacao.ver', 'implantacao');

        return Inertia::render('Crm/Implantacoes/Index', [
            'implantacoes' => Inertia::defer(fn () => $this->implantacao->quadro($biz)),
            'capacidade' => $this->implantacao->capacidade($biz, now()),
            'contatos_do_dia' => Inertia::defer(fn () => $this->agenda($biz)),
            'modelos' => array_map(fn ($m) => ['id' => $m['id'], 'nome' => $m['nome'], 'ramo' => $m['ramo'], 'tarefas' => count($m['tarefas'])], $this->modelos->todos($biz)),
            'ramos' => ModelosDeImplantacao::RAMOS, 'equipe' => $this->equipe($biz), 'pode_editar' => $this->pessoa()->can('crm.implantacao.editar'), 'eu' => (string) $this->pessoa()->id,
        ]);
    }

    public function show(int $id): Response
    {
        $biz = $this->empresa('crm.implantacao.ver', 'implantacao');
        $i = $this->implantacao->linha($biz, $id);
        $operadora = EmpresaOperadora::e($biz) && $this->pessoa()->can('superadmin');
        $c = DB::table('contacts')->where('business_id', $biz)->where('id', $i->contact_id)->first(['id', 'name', 'supplier_business_name', 'mobile', 'email']);

        return Inertia::render('Crm/Implantacoes/Ficha', [
            'implantacao' => ['id' => (int) $i->id, 'titulo' => $i->titulo, 'ramo' => ModelosDeImplantacao::RAMOS[$i->ramo] ?? $i->ramo, 'situacao' => $i->situacao, 'inicio' => $i->inicio, 'prazo' => $i->prazo ? Carbon::parse($i->prazo)->format('d/m/Y') : null, 'prometido' => $i->prometido,
                'pausa' => $i->situacao === 'pausada' ? ['desde' => Carbon::parse($i->pausada_desde)->format('d/m/Y'), 'de' => $i->pausa_de, 'motivo' => $i->pausa_motivo] : null, 'dias_pausada_cliente' => (int) $i->dias_pausada_cliente, 'entrou_em_uso' => $i->entrou_em_uso ? Carbon::parse($i->entrou_em_uso)->format('d/m/Y') : null,
                'aceita_por' => $i->aceita_por, 'concluida_em' => $i->concluida_em ? Carbon::parse($i->concluida_em)->format('d/m/Y') : null, 'negocio_id' => $i->deal_id, 'empresa_id' => $operadora ? $i->empresa_id : null, 'primeiros_passos' => $operadora && $i->empresa_id !== null && app(\App\Services\Dashboard\PrimeirosPassosService::class)->ligado((int) $i->empresa_id), 'tem_link' => $i->token_hash !== null,
                'cliente' => ['id' => (int) $c->id, 'nome' => trim((string) ($c->supplier_business_name ?: $c->name)), 'telefone' => $c->mobile !== '0' ? $c->mobile : null, 'email' => $c->email], 'responsavel_id' => (string) $i->responsavel_id],
            'tarefas' => $this->implantacao->tarefas($biz, $id),
            'registros' => $this->registros($biz, $id),
            'horas' => $this->implantacao->contaDeHoras($biz, $id),
            'rede' => DB::table('crm_implantacoes')->where('business_id', $biz)->where(fn ($q) => $q->where('rede_de_id', $id)->when($i->rede_de_id !== null, fn ($w) => $w->orWhere('id', $i->rede_de_id)->orWhere(fn ($z) => $z->where('rede_de_id', $i->rede_de_id)->where('id', '!=', $id))))->orderBy('id')->get(['id', 'titulo', 'situacao', 'rede_de_id'])->all(),
            'trilhas' => app(AjustesDeVendas::class)->ler($biz, 'trilhas')['trilhas'],
            'saude' => $operadora && $this->recursos->ligado($biz, 'primeiros_90_dias') ? Inertia::defer(fn () => $this->saude($biz, $i)) : null,
            'equipe' => $this->equipe($biz), 'pode_editar' => $this->pessoa()->can('crm.implantacao.editar'), 'operadora' => $operadora, 'funcoes' => $this->recursos->daEmpresa($biz),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.implantacao.editar', 'implantacao');
        $x = $request->validate(['contact_id' => ['required', 'integer'], 'titulo' => ['required', 'string', 'max:191'], 'ramo' => ['required', Rule::in(array_keys(ModelosDeImplantacao::RAMOS))], 'modelo_id' => ['nullable', 'integer'], 'inicio' => ['required', 'date'], 'responsavel_id' => ['required', 'integer'],
            'rede_de_id' => ['nullable', 'integer'], 'prometido' => ['nullable', 'string', 'max:5000'], 'acima_da_capacidade' => ['nullable', 'boolean']]);
        $cap = $this->implantacao->capacidade($biz, Carbon::parse($x['inicio']));
        if ($cap['cabem'] === 0 && empty($x['acima_da_capacidade'])) {
            $cheio = "Este mês já tem {$cap['no_mes']} implantações, o limite da equipe. Escolha outro mês ou confirme assim mesmo.";

            return $this->porIntegracao() ? response()->json(['message' => $cheio, 'errors' => ['capacidade' => [$cheio]]], 422) : back()->withErrors(['capacidade' => $cheio])->withInput();
        }

        return $this->tentar(fn () => $this->indoPara('/crm/implantacoes/', $this->implantacao->criar($biz, $x, (int) $this->pessoa()->id), 'Implantação criada.'), 'Implantação criada.');
    }

    public function tarefa(Request $request, int $id, ?int $tarefa = null): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.implantacao.editar', 'implantacao');
        $x = $request->validate(['feita' => ['nullable', 'boolean'], 'titulo' => [$tarefa === null ? 'required' : 'nullable', 'string', 'max:191'], 'fase' => ['nullable', 'string', 'max:60'], 'de_quem' => ['nullable', Rule::in(['equipe', 'cliente'])], 'dias' => ['nullable', 'integer', 'between:1,120'], 'depende_de' => ['nullable', 'string', 'max:40']]);

        return $this->tentar(function () use ($biz, $id, $tarefa, $x) {
            match (true) {
                $tarefa === null => $this->implantacao->acrescentarTarefa($biz, $id, $x, (int) $this->pessoa()->id),
                ! empty($x['feita']) => $this->implantacao->concluirTarefa($biz, $id, $tarefa, (int) $this->pessoa()->id),
                default => $this->implantacao->desfazerTarefa($biz, $id, $tarefa, (int) $this->pessoa()->id),
            };
        }, $tarefa === null ? 'Tarefa acrescentada.' : (! empty($x['feita']) ? 'Tarefa feita.' : 'Tarefa reaberta.'));
    }

    /** Pausar, retomar, mudar o início, começar a usar, aceitar fase, encerrar, cancelar e ligar à empresa do cliente. */
    public function acao(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.implantacao.editar', 'implantacao');
        $x = $request->validate(['acao' => ['required', Rule::in(['pausar', 'retomar', 'inicio', 'em_uso', 'aceitar_fase', 'encerrar', 'cancelar', 'ligar_empresa', 'primeiros_passos'])], 'de' => ['nullable', 'string'], 'motivo' => ['nullable', 'string', 'max:500'], 'data' => ['nullable', 'date'],
            'fase' => ['nullable', 'string', 'max:60'], 'quem' => ['nullable', 'string', 'max:120'], 'empresa_id' => ['nullable', 'integer'], 'mostrar' => ['required_if:acao,primeiros_passos', 'boolean']]);
        $eu = (int) $this->pessoa()->id;

        return $this->tentar(function () use ($biz, $id, $x, $eu) {
            $s = $this->implantacao;
            $dia = ! empty($x['data']) ? Carbon::parse($x['data']) : today();
            if ($x['acao'] === 'em_uso') {
                $this->recursos->exigir($biz, 'primeiros_90_dias');
            }
            match ($x['acao']) {
                'pausar' => $s->pausar($biz, $id, (string) ($x['de'] ?? ''), (string) ($x['motivo'] ?? ''), $eu),
                'retomar' => $s->retomar($biz, $id, $eu),
                'inicio' => $s->mudarInicio($biz, $id, $dia, $eu),
                'em_uso' => $s->comecouAUsar($biz, $id, $dia, $eu),
                'aceitar_fase' => $s->aceitarFase($biz, $id, (string) ($x['fase'] ?? ''), (string) ($x['quem'] ?? ''), $eu),
                'encerrar' => $s->encerrar($biz, $id, (string) ($x['quem'] ?? ''), $eu),
                'cancelar' => $s->cancelar($biz, $id, (string) ($x['motivo'] ?? ''), $eu),
                'ligar_empresa' => $s->ligarEmpresa($biz, $id, $x['empresa_id'] ?? null, $this->pessoa()),
                'primeiros_passos' => $s->primeirosPassos($biz, $id, (bool) $x['mostrar'], $this->pessoa()),
                default => throw new \DomainException('Ação desconhecida.'),
            };
        }, 'Implantação atualizada.');
    }

    public function registro(Request $request, int $id, ?int $registro = null): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.implantacao.editar', 'implantacao');
        $x = $request->validate(['tipo' => [$registro === null ? 'required' : 'nullable', Rule::in(array_diff(ImplantacaoService::TIPOS, ['aceite']))], 'titulo' => [$registro === null ? 'required' : 'nullable', 'string', 'max:191'], 'texto' => ['nullable', 'string', 'max:5000'], 'data' => ['nullable', 'date'], 'minutos' => ['nullable', 'integer'],
            'nota' => ['nullable', 'integer'], 'responsavel_id' => ['nullable', 'integer'], 'feito' => ['nullable', 'boolean'], 'dados' => ['nullable', 'array', 'max:20'], 'dados.participantes' => ['nullable', 'array', 'max:100'], 'dados.participantes.*' => ['string', 'max:120'], 'dados.funcao' => ['nullable', 'string', 'max:60'], 'dados.decisao' => ['nullable', 'string', 'max:300']]);

        return $this->tentar(function () use ($biz, $id, $registro, $x) {
            $registro === null
                ? $this->implantacao->registrar($biz, $id, $x['tipo'], $x['titulo'], $x, (int) $this->pessoa()->id)
                : $this->implantacao->feito($biz, $id, $registro, $x['texto'] ?? null, (array) ($x['dados'] ?? []), (int) $this->pessoa()->id);
        }, $registro === null ? 'Registrado.' : 'Marcado como feito.');
    }

    public function link(int $id): JsonResponse
    {
        $biz = $this->empresa('crm.implantacao.editar', 'link_da_implantacao');
        try {
            return response()->json(['url' => $this->implantacao->link($biz, $id, (int) $this->pessoa()->id)]);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage()], 422);
        }
    }

    /** @return array<string, mixed> com o tempo da venda ao primeiro uso */
    private function saude(int $biz, object $i): array
    {
        $s = app(SaudeDoCliente::class)->de($biz, $i->empresa_id !== null ? (int) $i->empresa_id : null);
        $vendeu = $i->fechamento_id !== null ? DB::table('crm_fechamentos')->where('business_id', $biz)->where('id', $i->fechamento_id)->value('created_at') : $i->created_at;

        return $s + ['dias_ate_usar' => $s['primeiro_uso'] !== null ? max(0, (int) Carbon::parse($vendeu)->startOfDay()->diffInDays(Carbon::parse($s['primeiro_uso']), false)) : null];
    }

    /** @return list<array<string, mixed>> contatos, reuniões e riscos até hoje, de todas as implantações */
    private function agenda(int $biz): array
    {
        return DB::table('crm_implantacao_registros as r')->join('crm_implantacoes as i', 'i.id', '=', 'r.implantacao_id')->leftJoin('users as u', 'u.id', '=', 'r.responsavel_id')->where('r.business_id', $biz)->where('i.situacao', '!=', 'cancelada')
            ->whereNull('r.feito_em')->whereIn('r.tipo', ['contato', 'reuniao', 'risco', 'treino'])->whereDate('r.data', '<=', today()->addDays(7))->orderBy('r.data')->limit(100)->get(['r.id', 'r.tipo', 'r.titulo', 'r.texto', 'r.data', 'i.id as implantacao_id', 'i.titulo as implantacao', 'u.first_name'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'tipo' => $r->tipo, 'titulo' => $r->titulo, 'texto' => $r->texto, 'data' => Carbon::parse($r->data)->format('d/m/Y'), 'atrasado' => Carbon::parse($r->data)->lt(today()), 'implantacao_id' => (int) $r->implantacao_id, 'implantacao' => $r->implantacao, 'responsavel' => $r->first_name])->all();
    }

    /** @return list<array<string, mixed>> */
    private function registros(int $biz, int $id): array
    {
        return DB::table('crm_implantacao_registros as r')->leftJoin('users as u', 'u.id', '=', 'r.responsavel_id')->leftJoin('users as a', 'a.id', '=', 'r.user_id')->where('r.business_id', $biz)->where('r.implantacao_id', $id)->orderByRaw('r.feito_em IS NULL DESC, CASE WHEN r.feito_em IS NULL THEN r.data END, r.data DESC, r.id DESC')->limit(500)
            ->get(['r.*', 'u.first_name as dono', 'a.first_name as autor'])->map(fn ($r) => ['id' => (int) $r->id, 'tipo' => $r->tipo, 'titulo' => $r->titulo, 'texto' => $r->texto, 'data' => $r->data ? Carbon::parse($r->data)->format('d/m/Y') : null, 'minutos' => $r->minutos, 'nota' => $r->nota, 'dados' => json_decode((string) $r->dados, true) ?: (object) [],
                'responsavel' => $r->dono, 'autor' => $r->autor, 'feito' => $r->feito_em !== null, 'atrasado' => $r->feito_em === null && $r->data !== null && Carbon::parse($r->data)->lt(today())])->all();
    }
}
