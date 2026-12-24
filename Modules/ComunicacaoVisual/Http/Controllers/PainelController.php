<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Contracts\Producao\ParadaDeMaquina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\CombinadoComCliente;
use Modules\ComunicacaoVisual\Services\FilaDaProducao;
use Modules\ComunicacaoVisual\Services\MaterialParaComprar;
use Modules\ComunicacaoVisual\Services\NumerosDaProducao;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\RotaDoDia;

/**
 * Painel da gráfica (US-COMVIS-039..043, 047): a fila com urgência, a compra, a rota do dia, os números do mês, a
 * manutenção das máquinas e o combinado com cada cliente. Cada bloco só vem com a função ligada; sem nenhuma, 404.
 *
 *   GET  /comunicacao-visual/painel?dia=AAAA-MM-DD&mes=AAAA-MM
 *   GET  …/api/os/{os}/se-for-urgente · PUT …/api/os/{os}/urgente { urgente } · PUT …/api/pecas/{id}/prazo { prazo }
 *   PUT  …/api/recursos/{recurso}/ajustes
 *   POST …/api/paradas · DELETE …/api/paradas/{id}
 *   POST …/api/combinado/{autorizados|padroes} · PUT …/api/combinado/{autorizados|padroes}/{id}
 *
 * Ver: `comvis.os.view` ou `comvis.os.update_status`. Mudar a fila: `comvis.os.update_status`. Cadastro e ajuste:
 * `comvis.material.manage`. Produção por pessoa: `producao.desempenho.ver`. Tier 0: empresa da sessão, outra = 404.
 */
class PainelController extends Controller
{
    use ExigeRecurso;

    /** Qualquer uma destas abre o painel. */
    public const BLOCOS = ['painel_producao', 'compra_das_os', 'rota_do_dia', 'combinado_cliente', 'manutencao_maquina'];

    private const VER = ['comvis.os.view', 'comvis.os.update_status'];

    private const MUDAR = ['comvis.os.update_status'];

    private const CADASTRO = ['comvis.material.manage'];

    /** Ajuste que cada função aceita. */
    private const AJUSTES = ['painel_producao' => ['m2_por_dia' => ['required', 'numeric', 'gt:0', 'max:999999']], 'aprovacao_dupla' => ['limite' => ['required', 'numeric', 'min:0', 'max:999999999']]];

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

        return Inertia::render('ComunicacaoVisual/Painel', [
            'bizName' => session('business.name', 'oimpresso'),
            'ligado' => $ligado,
            'dia' => $dia->toDateString(),
            'mes' => $mes->format('Y-m'),
            'm2PorDia' => $ritmo,
            'podeMudar' => $pode('comvis.os.update_status'),
            'podeCadastrar' => $pode('comvis.material.manage'),
            'fila' => Inertia::defer(fn () => $ligado['painel_producao'] ? $this->fila->montar($biz, $ritmo) : [], 'fila'),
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
        $m2 = $this->recursos->config($biz, 'painel_producao')['m2_por_dia'] ?? null;

        return $m2 === null ? null : (float) $m2;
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
            'clientes' => DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->orderBy('name')->limit(500)
                ->get(['id', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->all(),
        ];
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
