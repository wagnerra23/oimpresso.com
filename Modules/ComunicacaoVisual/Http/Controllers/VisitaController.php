<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Scopes\NotasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Entities\Visita;
use Modules\ComunicacaoVisual\Entities\VisitaMedida;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\FotosDeCampo;
use Modules\ComunicacaoVisual\Services\RoteiroDaVisita;
use Modules\ComunicacaoVisual\Services\VisitaTecnica;
use Modules\ComunicacaoVisual\Services\VisitaViraOrcamento;

/**
 * Visita técnica (US-COMVIS-062 e 063), com a função "visitas" ligada; desligada, tudo responde 404.
 *
 *   GET  /comunicacao-visual/visitas?dia=AAAA-MM-DD   lista da semana, feitas sem orçamento e o formulário
 *   GET  /comunicacao-visual/visitas/{id}             a visita no celular: roteiro, medidas e fotos
 *   POST …/api/visitas · …/{id}/remarcar|ausente|cancelar|concluir|taxa-paga|taxa-desfazer|orcamento · PUT …/{id}/respostas · POST …/{id}/medidas · …/medidas/{medida}/retirar
 *
 * Marcar é de quem cria orçamento ou cuida da OS. Quem só tem `comvis.campo` abre e preenche as visitas dele; as outras
 * respondem 404. A ida de um chamado sem OS (tipo manutencao) abre com a função Manutenção. Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class VisitaController extends Controller
{
    use ExigeRecurso;

    private const COORDENA = ['comvis.orcamento.create', 'comvis.os.update_status'];

    public function __construct(private readonly VisitaTecnica $visitas) {}

    public function index(Request $request): Response
    {
        $biz = $this->entrar('visitas', [...self::COORDENA, 'comvis.os.view', 'comvis.campo']);
        $pedido = $request->query('dia');
        $dia = is_string($pedido) && Carbon::canBeCreatedFromFormat($pedido, 'Y-m-d') ? Carbon::parse($pedido) : Carbon::today();
        $de = $dia->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $soDele = $this->soDele();
        $base = fn () => DB::table('comvis_visitas as v')->tap(fn ($q) => NotasDaLoja::limitarOrcamentos($q, 'v.orcamento_id', $biz))->join('users as u', fn ($j) => $j->on('u.id', '=', 'v.tecnico_id')->on('u.business_id', '=', 'v.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'v.contato_id')->on('c.business_id', '=', 'v.business_id'))
            ->leftJoin('comvis_orcamentos as o', fn ($j) => $j->on('o.id', '=', 'v.orcamento_id')->on('o.business_id', '=', 'v.business_id'))
            ->where('v.business_id', $biz)->when($soDele !== null, fn ($q) => $q->where('v.tecnico_id', $soDele))
            ->select(['v.id', 'v.tipo', 'v.inicio', 'v.fim', 'v.endereco', 'v.status', 'v.tecnico_id', 'v.orcamento_id', 'u.first_name', 'u.last_name', 'c.name as cliente', 'o.numero as orcamento']);

        return Inertia::render('ComunicacaoVisual/Visitas', [
            'semana' => $de->toDateString(),
            'tipos' => RoteiroDaVisita::TIPOS,
            'podeMarcar' => $this->pode(self::COORDENA),
            'tecnicos' => $soDele !== null ? [] : DB::table('users')->where('business_id', $biz)->where('user_type', 'user')->whereNull('deleted_at')->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name'])
                ->map(fn ($u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])->all(),
            'clientes' => $soDele !== null ? [] : DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->all(),
            'orcamentos' => $soDele !== null ? [] : DB::table('comvis_orcamentos')->where('business_id', $biz)->whereNull('deleted_at')->whereIn('status', ['rascunho', 'enviado', 'aprovado'])->orderByDesc('id')->limit(200)->get(['id', 'numero'])
                ->map(fn ($o) => ['id' => (int) $o->id, 'numero' => (string) $o->numero])->all(),
            'visitas' => Inertia::defer(fn () => $base()->where('v.inicio', '>=', $de)->where('v.inicio', '<', $de->copy()->addWeek())->orderBy('v.inicio')->orderBy('v.id')->get()->map($this->linha(...))->all()),
            // Visita feita que ninguém transformou em orçamento, e a que espera nova data: o que precisa de alguém.
            'paradas' => Inertia::defer(fn () => $base()->where(fn ($q) => $q->where(fn ($f) => $f->where('v.status', 'feita')->where('v.tipo', '!=', RoteiroDaVisita::MANUTENCAO)->whereNull('v.orcamento_id'))->orWhere('v.status', 'ausente'))
                ->orderBy('v.inicio')->limit(50)->get()->map($this->linha(...))->all()),
        ]);
    }

    public function show(int $id, FotosDeCampo $fotos): Response
    {
        $biz = $this->abrir($id);
        $v = $this->visitas->achar($biz, $id);
        $nomes = DB::table('users')->where('business_id', $biz)->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $orc = $v->orcamento_id === null ? null : DB::table('comvis_orcamentos')->where('business_id', $biz)->where('id', $v->orcamento_id)->first(['id', 'numero', 'status']);

        return Inertia::render('ComunicacaoVisual/Visita', [
            'visita' => ['id' => (int) $v->id, 'tipo' => $v->tipo, 'tipo_nome' => RoteiroDaVisita::nome($v->tipo), 'status' => $v->status, 'inicio' => $v->inicio->toIso8601String(), 'fim' => $v->fim->toIso8601String(),
                'endereco' => \Modules\ComunicacaoVisual\Services\EnderecoDoCliente::semFaixa($v->endereco) ?: null, 'contato' => $v->contato_local, 'telefone' => $v->telefone_local, 'tecnico' => $nomes[$v->tecnico_id] ?? null, 'relatorio' => $v->relatorio,
                'taxa' => $this->pode(self::COORDENA) && (float) $v->taxa > 0 ? ['valor' => (float) $v->taxa, 'paga' => $v->taxa_paga_em !== null, 'abatida' => $v->taxa_abatida_em !== null] : null,
                'cliente' => $v->contato_id === null ? null : DB::table('contacts')->where('business_id', $biz)->where('id', $v->contato_id)->value('name')],
            'formasDaTaxa' => VisitaTecnica::FORMAS_DA_TAXA,
            // A ida de manutenção leva o pedido do cliente para quem vai ao local.
            'chamado' => $v->tipo !== RoteiroDaVisita::MANUTENCAO ? null : (($k = DB::table('comvis_chamados')->where('business_id', $biz)->where('visita_id', $id)->first(['id', 'descricao', 'servico', 'quem', 'telefone', 'prazo_em'])) === null ? null
                : ['id' => (int) $k->id, 'descricao' => (string) $k->descricao, 'servico' => $k->servico, 'quem' => $k->quem, 'prazo_em' => $k->prazo_em === null ? null : Carbon::parse($k->prazo_em)->toIso8601String()]),
            'ia' => app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, 'ia_da_rua'), 'simular' => app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, 'simular_arte'),
            'perguntas' => RoteiroDaVisita::perguntas($v->tipo),
            'respostas' => (object) ($v->respostas_json ?? []),
            'medidas' => VisitaMedida::query()->where('comvis_visita_medidas.business_id', $biz)->where('visita_id', $id)->orderBy('id')->get()->map(fn (VisitaMedida $m) => [
                'id' => (int) $m->id, 'descricao' => $m->descricao, 'largura_m' => (float) $m->largura_m, 'altura_m' => (float) $m->altura_m, 'quantidade' => $m->quantidade, 'observacoes' => $m->observacoes,
                'material_id' => $m->material_id, 'orcamento_item_id' => $m->orcamento_item_id, 'substituida_por' => $m->substituida_por, 'quem' => $nomes[$m->user_id] ?? null, 'quando' => $m->created_at?->toIso8601String(),
                'retirada' => $m->retirada_em === null ? null : ['motivo' => $m->retirada_motivo, 'quem' => $nomes[$m->retirada_por] ?? null, 'em' => $m->retirada_em->toIso8601String()]])->all(),
            'fotos' => $fotos->listar($biz, 'visita', [$id]),
            'historico' => array_map(fn (array $h) => ['o_que' => $h['o_que'], 'motivo' => $h['motivo'], 'em' => $h['em'], 'quem' => $nomes[$h['user_id'] ?? 0] ?? null], $v->historico_json ?? []),
            'materiais' => DB::table('comvis_materiais')->where('business_id', $biz)->where('ativo', 1)->whereNull('deleted_at')->orderBy('nome')->get(['id', 'nome'])->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome])->all(),
            'pecas' => $orc === null ? [] : DB::table('comvis_orcamento_itens')->where('business_id', $biz)->where('orcamento_id', $orc->id)->orderBy('ordem')->orderBy('id')->get(['id', 'descricao', 'largura_m', 'altura_m', 'quantidade'])
                ->map(fn ($i) => ['id' => (int) $i->id, 'descricao' => (string) $i->descricao, 'largura_m' => (float) $i->largura_m, 'altura_m' => (float) $i->altura_m, 'quantidade' => (int) $i->quantidade])->all(),
            'orcamento' => $orc === null || ! $this->pode(['comvis.orcamento.view', 'comvis.orcamento.create']) ? null : ['id' => (int) $orc->id, 'numero' => (string) $orc->numero],
            'podeOrcar' => $this->pode(['comvis.orcamento.create']),
            'podeCoordenar' => $this->pode(self::COORDENA),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $biz = $this->entrar('visitas', self::COORDENA);
        $d = $request->validate(['tipo' => ['required', Rule::in(array_keys(RoteiroDaVisita::TIPOS))], 'tecnico_id' => ['required', 'integer', 'min:1'], 'inicio' => ['required', 'date'], 'fim' => ['required', 'date'],
            'contato_id' => ['nullable', 'integer', 'min:1'], 'orcamento_id' => ['nullable', 'integer', 'min:1'], 'endereco' => ['nullable', 'string', 'max:255'], 'contato_local' => ['nullable', 'string', 'max:120'],
            'telefone_local' => ['nullable', 'string', 'max:30'], 'taxa' => ['nullable', 'numeric', 'min:0', 'max:9999999']],
            ['tipo.required' => 'Escolha o tipo da visita.', 'tecnico_id.required' => 'Escolha quem vai.', 'inicio.required' => 'Escolha o dia e a hora.', 'fim.required' => 'Escolha a hora de terminar.']);

        return $this->tentar(fn () => $this->formato($this->visitas->agendar($biz, $d, Carbon::parse($d['inicio']), Carbon::parse($d['fim']), (int) auth()->id())), 201);
    }

    public function remarcar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar($this->funcao($id), self::COORDENA);
        $d = $request->validate(['inicio' => ['required', 'date'], 'fim' => ['required', 'date'], 'motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Conte o motivo.']);

        return $this->tentar(fn () => $this->formato($this->visitas->remarcar($biz, $id, Carbon::parse($d['inicio']), Carbon::parse($d['fim']), $d['motivo'], (int) auth()->id())));
    }

    public function ausente(Request $request, int $id): JsonResponse
    {
        $biz = $this->abrir($id);

        return $this->tentar(fn () => $this->formato($this->visitas->clienteAusente($biz, $id, $this->motivo($request), (int) auth()->id())));
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar($this->funcao($id), self::COORDENA);

        return $this->tentar(fn () => $this->formato($this->visitas->cancelar($biz, $id, $this->motivo($request), (int) auth()->id())));
    }

    public function responder(Request $request, int $id): JsonResponse
    {
        $biz = $this->abrir($id);
        $r = $request->validate(['respostas' => ['required', 'array']])['respostas'];

        return $this->tentar(fn () => ['respostas' => $this->visitas->responder($biz, $id, $r)->respostas_json]);
    }

    public function medir(Request $request, int $id): JsonResponse
    {
        $biz = $this->abrir($id);
        $d = $request->validate(['descricao' => ['required_without:corrige', 'nullable', 'string', 'max:255'], 'largura_m' => ['required', 'numeric', 'gt:0', 'max:999'], 'altura_m' => ['required', 'numeric', 'gt:0', 'max:999'],
            'quantidade' => ['nullable', 'integer', 'min:1', 'max:9999'], 'material_id' => ['nullable', 'integer', 'min:1'], 'orcamento_item_id' => ['nullable', 'integer', 'min:1'], 'observacoes' => ['nullable', 'string', 'max:500'],
            'corrige' => ['nullable', 'integer', 'min:1']], ['descricao.required_without' => 'Diga qual peça foi medida.', 'largura_m.required' => 'Informe a largura.', 'altura_m.required' => 'Informe a altura.']);
        $corrige = isset($d['corrige']) ? (int) $d['corrige'] : null;

        return $this->tentar(fn () => ['id' => (int) $this->visitas->medir($biz, $id, array_filter($d, fn ($x) => $x !== null), $corrige, (int) auth()->id())->id], 201);
    }

    /** Medida lançada a mais: sai da conta, com o motivo, e fica no histórico. */
    public function retirarMedida(Request $request, int $id, int $medida): JsonResponse
    {
        $biz = $this->abrir($id);
        $motivo = $request->validate(['motivo' => ['required', 'string', 'max:255']], ['motivo.required' => 'Conte por que a medida sai.'])['motivo'];

        return $this->tentar(fn () => ['id' => (int) $this->visitas->retirarMedida($biz, $id, $medida, $motivo, (int) auth()->id())->id]);
    }

    public function concluir(Request $request, int $id): JsonResponse
    {
        $biz = $this->abrir($id);
        $relatorio = $request->validate(['relatorio' => ['nullable', 'string', 'max:5000']])['relatorio'] ?? null;

        return $this->tentar(fn () => $this->formato($this->visitas->concluir($biz, $id, $relatorio)));
    }

    public function taxaPaga(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('visitas', self::COORDENA);
        $forma = $request->validate(['forma' => ['nullable', Rule::in(array_keys(VisitaTecnica::FORMAS_DA_TAXA))]], ['forma.in' => 'Escolha como a taxa foi recebida.'])['forma'] ?? null;

        return $this->tentar(fn () => $this->formato($this->visitas->taxaPaga($biz, $id, $forma, (int) auth()->id())));
    }

    public function taxaNaoPaga(int $id): JsonResponse
    {
        $biz = $this->entrar('visitas', self::COORDENA);

        return $this->tentar(fn () => $this->formato($this->visitas->taxaNaoPaga($biz, $id, (int) auth()->id())));
    }

    public function previa(int $id, VisitaViraOrcamento $orcar): JsonResponse
    {
        $biz = $this->entrar('visitas', ['comvis.orcamento.create']);

        return $this->tentar(fn () => $orcar->previa($biz, $this->visitas->achar($biz, $id)));
    }

    public function orcar(int $id, VisitaViraOrcamento $orcar): JsonResponse
    {
        $biz = $this->entrar('visitas', ['comvis.orcamento.create']);

        return $this->tentar(function () use ($biz, $id, $orcar) {
            $o = $orcar->aplicar($biz, $id);

            return ['orcamento_id' => (int) $o->id, 'numero' => $o->numero, 'total' => (string) $o->total, 'url' => "/comunicacao-visual?orcamento={$o->id}"];
        });
    }

    /** Coordenação abre qualquer visita; quem é só da rua, as dele. */
    private function abrir(int $id): int
    {
        $biz = $this->entrar($this->funcao($id), [...self::COORDENA, 'comvis.os.view', 'comvis.campo']);
        $so = $this->soDele();
        if ($so !== null && ! Visita::query()->where('comvis_visitas.business_id', $biz)->whereKey($id)->where('tecnico_id', $so)->exists()) {
            abort(404, 'Visita não encontrada.');
        }

        return $biz;
    }

    /** A ida de um chamado abre com a função Manutenção, mesmo sem a de visita técnica. */
    private function funcao(int $id): string
    {
        return DB::table('comvis_visitas')->where('business_id', $this->biz())->where('id', $id)->value('tipo') === RoteiroDaVisita::MANUTENCAO ? 'manutencao' : 'visitas';
    }

    private function soDele(): ?int
    {
        return $this->pode([...self::COORDENA, 'comvis.os.view']) ? null : (int) auth()->id();
    }

    private function motivo(Request $request): string
    {
        return (string) $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Conte o motivo.'])['motivo'];
    }

    /** @return array<string, mixed> */
    private function formato(Visita $v): array
    {
        return ['id' => (int) $v->id, 'status' => $v->status, 'inicio' => $v->inicio->toIso8601String(), 'fim' => $v->fim->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function linha(object $v): array
    {
        return ['id' => (int) $v->id, 'tipo' => RoteiroDaVisita::nome((string) $v->tipo), 'inicio' => Carbon::parse($v->inicio)->toIso8601String(), 'fim' => Carbon::parse($v->fim)->toIso8601String(), 'endereco' => $v->endereco,
            'status' => $v->status, 'tecnico' => trim($v->first_name.' '.$v->last_name), 'cliente' => $v->cliente, 'orcamento' => $v->orcamento];
    }
}
