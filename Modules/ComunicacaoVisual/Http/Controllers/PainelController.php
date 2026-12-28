<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Contracts\Producao\ParadaDeMaquina;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\Automacao\AvisosDoDia;
use Modules\ComunicacaoVisual\Services\Automacao\MenosTrocas;
use Modules\ComunicacaoVisual\Services\Automacao\RitmoDaMaquina;
use Modules\ComunicacaoVisual\Services\Automacao\TextoDeRetorno;
use Modules\ComunicacaoVisual\Services\CombinadoComCliente;
use Modules\ComunicacaoVisual\Services\EmpenhoDoGoverno;
use Modules\ComunicacaoVisual\Services\FilaDaProducao;
use Modules\ComunicacaoVisual\Services\LucroDaGrafica;
use Modules\ComunicacaoVisual\Services\MaterialParaComprar;
use Modules\ComunicacaoVisual\Services\MetaDaEquipe;
use Modules\ComunicacaoVisual\Services\NumerosDaProducao;
use Modules\ComunicacaoVisual\Services\PedidoPelaInternet;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\RotaDoDia;

/**
 * Painel da gráfica (US-COMVIS-039..043, 047, 050..058): a fila com urgência, a compra, a rota do dia, os números do mês, a
 * manutenção das máquinas e o combinado com cada cliente. Cada bloco só vem com a função ligada; sem nenhuma, 404.
 *
 *   GET  /comunicacao-visual/painel?dia=AAAA-MM-DD&mes=AAAA-MM
 *   GET  …/api/os/{os}/se-for-urgente · PUT …/api/os/{os}/urgente { urgente } · PUT …/api/pecas/{id}/prazo { prazo }
 *   PUT  …/api/recursos/{recurso}/ajustes
 *   POST …/api/paradas · DELETE …/api/paradas/{id}
 *   POST …/api/combinado/{autorizados|padroes} · PUT …/api/combinado/{autorizados|padroes}/{id}
 *   POST …/api/equipes · PUT …/api/equipes/{id} · POST …/api/empenhos · PUT …/api/empenhos/{id} · POST …/api/empenhos/{id}/movimentos · PUT …/api/pedido-internet { materiais }
 *
 * Ver: `comvis.os.view` ou `comvis.os.update_status`. Mudar a fila: `comvis.os.update_status`. Cadastro e ajuste:
 * `comvis.material.manage`. Produção por pessoa: `producao.desempenho.ver`. Tier 0: empresa da sessão, outra = 404.
 */
class PainelController extends Controller
{
    use ExigeRecurso;

    /** Qualquer uma destas abre o painel. */
    public const BLOCOS = ['painel_producao', 'compra_das_os', 'rota_do_dia', 'combinado_cliente', 'manutencao_maquina', 'meta_equipe', 'empenho', 'outra_unidade', 'pedido_internet', 'automacao'];

    private const VER = ['comvis.os.view', 'comvis.os.update_status'];

    private const MUDAR = ['comvis.os.update_status'];

    private const CADASTRO = ['comvis.material.manage'];

    /** Ajuste que cada função aceita. */
    private const AJUSTES = ['painel_producao' => ['m2_por_dia' => ['required', 'numeric', 'gt:0', 'max:999999']], 'aprovacao_dupla' => ['limite' => ['required', 'numeric', 'min:0', 'max:999999999']],
        'liberar_producao' => ['sinal_pct' => ['required', 'numeric', 'min:0', 'max:100']]];

    private const EMPENHO_ERRADO = ['itens.*.m2.gt' => 'A quantidade em m² precisa ser maior que zero.', 'itens.*.preco_m2.gt' => 'O preço por m² precisa ser maior que zero.', 'itens.*.material_id.distinct' => 'O mesmo material aparece duas vezes.'];

    private const EMPENHO_NOMES = ['contato_id' => 'órgão', 'numero' => 'número do empenho', 'vale_ate' => 'validade', 'itens.*.material_id' => 'material', 'itens.*.m2' => 'm² empenhados', 'itens.*.preco_m2' => 'preço por m²'];

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly FilaDaProducao $fila) {}

    public function index(Request $request): Response
    {
        $this->exigirPermissao(self::VER);
        $biz = $this->biz();
        $ligado = array_intersect_key($this->recursos->daEmpresa($biz), array_flip(self::BLOCOS));
        in_array(true, $ligado, true) || abort(404, 'Função desligada nesta empresa.');
        $dia = self::data($request->query('dia'), '/^\d{4}-\d{2}-\d{2}$/');
        $mes = self::data($request->query('mes'), '/^\d{4}-\d{2}$/')->startOfMonth();
        $pode = fn (string $p) => auth()->user()->can('superadmin') || auth()->user()->can($p);
        $ritmo = $this->ritmo($biz);
        $unidades = $ligado['outra_unidade'] ? DB::table('business_locations')->where('business_id', $biz)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])->all() : [];
        $unidade = collect($unidades)->firstWhere('id', (int) $request->query('unidade', '0'))['id'] ?? null;

        return Inertia::render('ComunicacaoVisual/Painel', [
            'bizName' => session('business.name', 'oimpresso'),
            'ligado' => $ligado,
            'dia' => $dia->toDateString(),
            'mes' => $mes->format('Y-m'),
            'm2PorDia' => $ritmo,
            'podeMudar' => $pode('comvis.os.update_status'),
            'podeCadastrar' => $pode('comvis.material.manage'),
            'fila' => Inertia::defer(fn () => $ligado['painel_producao'] ? $this->fila->montar($biz, $ritmo, null, $unidade) : [], 'fila'),
            'semFeriado' => $ligado['painel_producao'] && $ritmo !== null && $this->fila->semFeriado($biz, $unidade),
            'abreFeriados' => self::abreFeriados($biz),
            // US-COMVIS-056..059: avisos, ritmo aprendido, juntar material e texto de retorno.
            'automacao' => Inertia::defer(fn () => ! $ligado['automacao'] ? null : ['avisos' => app(AvisosDoDia::class)->listar($biz), 'aprendido' => app(RitmoDaMaquina::class)->aprender($biz),
                'juntar' => app(MenosTrocas::class)->sugerir($this->fila->montar($biz, $ritmo), $ritmo), 'retornos' => $pode('comvis.orcamento.create') ? app(TextoDeRetorno::class)->listar($biz) : []], 'fila'),
            'unidades' => $unidades,
            'unidade' => $unidade,
            'lucro' => Inertia::defer(fn () => $ligado['painel_producao'] && OrcamentoController::podeVerCusto() ? app(LucroDaGrafica::class)->doMes($biz, $mes) : null, 'numeros'),
            'equipes' => $ligado['meta_equipe'] && $pode('comvis.material.manage') ? ['lista' => app(MetaDaEquipe::class)->doMes($biz, $mes), 'pessoas' => $this->pessoas($biz)] : null,
            'empenhos' => $ligado['empenho'] && $pode('comvis.material.manage') ? ['lista' => app(EmpenhoDoGoverno::class)->listar($biz), 'clientes' => $this->clientes($biz), 'materiais' => $this->materiais($biz)] : null,
            'internet' => $ligado['pedido_internet'] && $pode('comvis.material.manage') ? $this->internet($biz) : null,
            'numeros' => Inertia::defer(fn () => $ligado['painel_producao'] ? app(NumerosDaProducao::class)->doMes($biz, $mes, $pode('producao.desempenho.ver')) : null, 'numeros'),
            'compra' => Inertia::defer(fn () => $ligado['compra_das_os'] ? app(MaterialParaComprar::class)->listar($biz) : [], 'fila'),
            'rota' => Inertia::defer(fn () => $ligado['rota_do_dia'] ? app(RotaDoDia::class)->montar($biz, $dia) : null, 'rota'),
            'combinado' => $ligado['combinado_cliente'] && $pode('comvis.material.manage') ? $this->combinado($biz) : null,
            'manutencao' => $ligado['manutencao_maquina'] && app()->bound(ParadaDeMaquina::class)
                ? ['maquinas' => app(ParadaDeMaquina::class)->maquinas($biz), 'paradas' => app(ParadaDeMaquina::class)->proximas($biz)] : null,
        ]);
    }

    public function seForUrgente(int $os): JsonResponse
    {
        $biz = $this->entrar('painel_producao', self::VER);

        return $this->tentar(fn () => ['atrasam' => $this->fila->seForUrgente($biz, $os, $this->ritmo($biz))]);
    }

    public function urgente(Request $request, int $os): JsonResponse
    {
        $biz = $this->entrar('painel_producao', self::MUDAR);
        $urgente = (bool) $request->validate(['urgente' => ['required', 'boolean']])['urgente'];

        return $this->tentar(function () use ($biz, $os, $urgente) {
            $this->fila->urgente($biz, $os, $urgente);

            return ['urgente' => $urgente];
        });
    }

    public function prazoDaPeca(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('painel_producao', self::MUDAR);
        $prazo = $request->validate(['prazo' => ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today']], ['prazo.after_or_equal' => 'O prazo da peça não pode ser no passado.'])['prazo'];

        return $this->tentar(function () use ($biz, $id, $prazo) {
            $this->fila->prazoDaPeca($biz, $id, $prazo);

            return ['prazo' => $prazo];
        });
    }

    public function ajustar(Request $request, string $recurso): JsonResponse
    {
        isset(self::AJUSTES[$recurso]) || abort(404, 'Esta função não tem ajuste.');
        $biz = $this->entrar($recurso, self::CADASTRO);
        $config = array_map('floatval', $request->validate(self::AJUSTES[$recurso]));

        return $this->tentar(function () use ($biz, $recurso, $config) {
            $this->recursos->ajustar($biz, $recurso, $config);

            return $config;
        });
    }

    public function marcarParada(Request $request): JsonResponse
    {
        $biz = $this->entrar('manutencao_maquina', self::CADASTRO);
        app()->bound(ParadaDeMaquina::class) || abort(404, 'Produção desligada nesta empresa.');
        $d = $request->validate(['posto_id' => ['required', 'integer', 'min:1'], 'inicio' => ['required', 'date'], 'fim' => ['required', 'date'], 'motivo' => ['required', 'string', 'max:150']],
            ['motivo.required' => 'Diga o motivo da parada.']);

        return $this->tentar(fn () => ['id' => app(ParadaDeMaquina::class)->marcar($biz, (int) $d['posto_id'], Carbon::parse($d['inicio']), Carbon::parse($d['fim']), $d['motivo'], (int) auth()->id())], 201);
    }

    public function desmarcarParada(int $id): JsonResponse
    {
        $biz = $this->entrar('manutencao_maquina', self::CADASTRO);
        app()->bound(ParadaDeMaquina::class) || abort(404, 'Produção desligada nesta empresa.');

        return $this->tentar(function () use ($biz, $id) {
            app(ParadaDeMaquina::class)->desmarcar($biz, $id);

            return ['id' => $id];
        });
    }

    public function guardarCombinado(Request $request, CombinadoComCliente $combinado, string $qual, ?int $id = null): JsonResponse
    {
        $biz = $this->entrar('combinado_cliente', self::CADASTRO);
        $regras = ['contato_id' => ['required', 'integer', 'min:1'], 'nome' => ['required', 'string', 'max:120'], 'ativo' => ['sometimes', 'boolean']];
        if ($qual === 'padroes') {
            $regras += ['referencia' => ['required', 'string', 'max:120'], 'prova_aprovada_por' => ['nullable', 'string', 'max:120', 'required_with:prova_aprovada_em'],
                'prova_aprovada_em' => ['nullable', 'date', 'before_or_equal:today'], 'vale_ate' => ['nullable', 'date']];
        }
        $d = $request->validate($regras, ['contato_id.required' => 'Escolha o cliente.', 'nome.required' => 'Escreva o nome.', 'referencia.required' => 'Diga a referência da cor.']);

        return $this->tentar(fn () => ['id' => $combinado->guardar($biz, $qual, $id, $d)], $id === null ? 201 : 200);
    }

    private function ritmo(int $biz): ?float
    {
        return app(AvisosDoDia::class)->m2PorDia($biz);
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function combinado(int $biz): array
    {
        $ler = fn (string $t, array $campos) => DB::table($t.' as t')->join('contacts as c', fn ($j) => $j->on('c.id', '=', 't.contato_id')->on('c.business_id', '=', 't.business_id'))
            ->where('t.business_id', $biz)->where('t.ativo', true)->orderBy('c.name')->orderBy('t.nome')->limit(500)
            ->get(['t.id', 't.contato_id', 'c.name as cliente', 't.nome', ...$campos])->map(fn ($l) => (array) $l)->all();

        return [
            'autorizados' => $ler('comvis_autorizados', []),
            'padroes' => $ler('comvis_padroes_cor', ['t.referencia', 't.prova_aprovada_por', 't.prova_aprovada_em', 't.vale_ate']),
            'clientes' => $this->clientes($biz),
        ];
    }

    /** @return list<array{id: int, nome: string}> */
    private function clientes(int $biz): array
    {
        return DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->orderBy('name')->limit(500)
            ->get(['id', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->values()->all();
    }

    /** @return list<array{id: int, nome: string}> */
    private function pessoas(int $biz): array
    {
        return DB::table('users')->where('business_id', $biz)->where('user_type', 'user')->whereNull('deleted_at')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name'])->map(fn ($u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])->values()->all();
    }

    /** @return list<array{id: int, nome: string}> */
    private function materiais(int $biz): array
    {
        return DB::table('comvis_materiais')->where('business_id', $biz)->where('ativo', true)->whereNull('deleted_at')->where('preco_venda_m2', '>', 0)->orderBy('nome')
            ->get(['id', 'nome'])->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome])->values()->all();
    }

    /** @return array{url: string|null, escolhidos: list<int>, materiais: list<array{id: int, nome: string}>} */
    private function internet(int $biz): array
    {
        $c = $this->recursos->config($biz, 'pedido_internet');

        return ['url' => isset($c['codigo']) ? url('/pedido-cv/'.$c['codigo']) : null, 'escolhidos' => $c['materiais'] ?? [], 'materiais' => $this->materiais($biz)];
    }

    public function guardarEquipe(Request $request, MetaDaEquipe $equipes, ?int $id = null): JsonResponse
    {
        $biz = $this->entrar('meta_equipe', self::CADASTRO);
        $d = $request->validate(['nome' => ['required', 'string', 'max:80'], 'supervisor_id' => ['required', 'integer', 'min:1'], 'vendedores' => ['required', 'array', 'min:1', 'max:100'], 'vendedores.*' => ['integer', 'min:1'],
            'meta_mes' => ['required', 'numeric', 'min:0', 'max:999999999'], 'pct_supervisor' => ['required', 'numeric', 'min:0', 'max:100'], 'pct_com_meta' => ['nullable', 'numeric', 'min:0', 'max:100'], 'ativo' => ['sometimes', 'boolean']],
            ['vendedores.required' => 'Escolha quem é da equipe.', 'supervisor_id.required' => 'Escolha o supervisor.']);

        return $this->tentar(fn () => ['id' => $equipes->guardar($biz, $id, $d)], $id === null ? 201 : 200);
    }

    /** Cadastra (`$id` nulo) ou corrige; a correção diz o motivo e pode ter data que já passou. */
    public function guardarEmpenho(Request $request, EmpenhoDoGoverno $empenhos, ?int $id = null): JsonResponse
    {
        $biz = $this->entrar('empenho', self::CADASTRO);
        $d = $request->validate(($id === null ? [] : ['motivo' => ['required', 'string', 'max:200']]) + ['contato_id' => ['required', 'integer', 'min:1'], 'numero' => ['required', 'string', 'max:60'], 'vale_ate' => ['required', 'date', ...($id === null ? ['after_or_equal:today'] : [])], 'itens' => ['required', 'array', 'min:1', 'max:50'],
            'itens.*.material_id' => ['required', 'integer', 'min:1'], 'itens.*.m2' => ['required', 'numeric', 'gt:0', 'max:9999999'], 'itens.*.preco_m2' => ['required', 'numeric', 'gt:0', 'max:9999999']], ['contato_id.required' => 'Escolha o órgão.', 'motivo.required' => 'Diga o motivo da correção.'] + self::EMPENHO_ERRADO, self::EMPENHO_NOMES);

        return $this->tentar(fn () => ['id' => $id === null ? $empenhos->guardar($biz, $d, (int) auth()->id()) : $empenhos->corrigir($biz, $id, $d, (int) auth()->id())], $id === null ? 201 : 200);
    }

    public function movimentarEmpenho(Request $request, EmpenhoDoGoverno $empenhos, int $id): JsonResponse
    {
        $biz = $this->entrar('empenho', self::CADASTRO);
        $d = $request->validate(['tipo' => ['required', 'in:reforco,anulacao'], 'motivo' => ['required', 'string', 'max:200'], 'itens' => ['required', 'array', 'min:1', 'max:50'],
            'itens.*.material_id' => ['required', 'integer', 'min:1', 'distinct'], 'itens.*.m2' => ['required', 'numeric', 'gt:0', 'max:9999999']],
            ['motivo.required' => 'Diga o número do documento ou o motivo.', 'itens.required' => 'Diga quantos m² de pelo menos um material.'] + self::EMPENHO_ERRADO, self::EMPENHO_NOMES);

        return $this->tentar(fn () => ['id' => $empenhos->movimentar($biz, $id, $d['tipo'], $d['itens'], $d['motivo'], (int) auth()->id())]);
    }

    public function ajustarInternet(Request $request, PedidoPelaInternet $pedidos): JsonResponse
    {
        $biz = $this->entrar('pedido_internet', self::CADASTRO);
        $ids = $request->validate(['materiais' => ['required', 'array', 'min:1', 'max:100'], 'materiais.*' => ['integer', 'min:1']], ['materiais.required' => 'Escolha ao menos um material.'])['materiais'];

        return $this->tentar(fn () => ['url' => url('/pedido-cv/'.$pedidos->ajustar($biz, array_map('intval', $ids))['codigo'])]);
    }

    /** A mesma regra da tela de feriados do RH (`EssentialsHolidayController`): o pacote tem o RH e a pessoa administra a empresa. */
    private static function abreFeriados(int $biz): bool
    {
        $u = auth()->user();

        return Route::has('holiday.index') && $u->hasRole('Admin#'.$biz) && ($u->can('superadmin') || app(ModuleUtil::class)->hasThePermissionInSubscription($biz, 'essentials_module'));
    }

    private static function data(mixed $texto, string $formato): Carbon
    {
        try {
            return is_string($texto) && preg_match($formato, $texto) ? Carbon::parse(strlen($texto) === 7 ? $texto.'-01' : $texto)->startOfDay() : Carbon::today();
        } catch (\Throwable) {
            return Carbon::today();
        }
    }
}
