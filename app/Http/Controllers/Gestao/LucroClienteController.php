<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gestao;

use App\Services\Gestao\CustoDaPessoa;
use App\Services\Gestao\Equipe;
use App\Services\Gestao\LucroPorCliente;
use App\Services\Gestao\PainelDoDono;
use App\Services\Gestao\Planilha;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lucro por cliente. Ver e lançar custo: `profit_loss_report.view`. Horas: cada um lança as próprias em
 * `/gestao/horas`, que mostra as da equipe a quem comanda e as de todos a quem administra as pessoas.
 */
class LucroClienteController extends GestaoController
{
    public function __construct(private readonly LucroPorCliente $lucro)
    {
    }

    public function index(Request $request): Response
    {
        $this->exigir($request);
        [$de, $ate] = $this->periodo($request);
        $cliente = $request->integer('cliente') ?: null;
        $lojas = PainelDoDono::lojasDe($request->user());
        $horas = $request->user()->can('essentials.view_all_payroll');

        return Inertia::render('Gestao/LucroCliente', [
            'de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'cliente' => $cliente,
            'resultado' => $this->lucro->noPeriodo($this->biz(), $de, $ate, null, $lojas, $horas),
            'vendedores' => $this->lucro->porVendedor($this->biz(), $de, $ate, $lojas),
            'serie' => $cliente ? $this->lucro->noTempo($this->biz(), $cliente, $ate, 12, $lojas, $horas) : null,
            'contratos' => $cliente && $lojas === null ? $this->lucro->contratosNoTempo($this->biz(), $cliente, $ate, 12, $horas) : [],
            'custos' => $cliente && $lojas === null ? DB::table('gestao_custos_cliente')->where('business_id', $this->biz())->where('contact_id', $cliente)->orderByDesc('data')->limit(100)->get(['id', 'data', 'descricao', 'valor', 'repete', 'repete_ate']) : [],
        ]);
    }

    public function planilha(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $this->exigir($request);
        [$de, $ate] = $this->periodo($request);
        $comHoras = $request->user()->can('essentials.view_all_payroll');
        $r = $this->lucro->noPeriodo($this->biz(), $de, $ate, null, PainelDoDono::lojasDe($request->user()), $comHoras);

        return $this->csv(Planilha::csv(['Cliente', 'Receita', 'Mensalidade', 'Custo do vendido', 'Horas (min)', 'Custo das horas', 'Custos diretos', 'Lucro', 'Margem %'],
            array_map(fn ($c) => [$c['nome'], $c['receita'], $c['mensalidade'], $c['custo_vendido'], $c['minutos'], $comHoras ? (float) $c['custo_horas'] : null, $c['custos_diretos'], $c['lucro'], $c['margem_pct']], $r['clientes'])),
            "lucro-por-cliente-{$de->toDateString()}-{$ate->toDateString()}.csv");
    }

    public function custo(Request $request): RedirectResponse
    {
        $this->exigir($request);
        $this->semListas($request, 'data', 'repete_ate');
        $d = $request->validate([
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('business_id', $this->biz())], 'data' => ['required', 'date'], 'descricao' => ['required', 'string', 'max:191'],
            'valor' => ['required', 'numeric', 'gt:0', 'max:99999999'], 'repete' => ['boolean'], 'repete_ate' => ['nullable', 'date', 'after_or_equal:data'],
        ]);
        DB::table('gestao_custos_cliente')->insert($d + ['business_id' => $this->biz(), 'criado_por' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Custo lançado.');
    }

    public function apagarCusto(Request $request, int $id): RedirectResponse
    {
        $this->exigir($request);
        DB::table('gestao_custos_cliente')->where('business_id', $this->biz())->where('id', $id)->delete();

        return back()->with('success', 'Custo apagado.');
    }

    /** Horas por pessoa e cliente: cada um vê as próprias, quem comanda vê as da equipe. */
    public function verHoras(Request $request, Equipe $equipe): Response
    {
        [$de, $ate] = $this->periodo($request);
        $u = $request->user();

        return Inertia::render('Gestao/Horas', [
            'de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'eu' => (int) $u->id,
            'linhas' => $this->lucro->minutosPorPessoa($this->biz(), $de, $ate, $equipe->visiveis($u)),
            'minhas' => DB::table('gestao_horas as h')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'h.contact_id')->where('c.business_id', $this->biz()))->where('h.business_id', $this->biz())->where('h.user_id', $u->id)
                ->whereBetween('h.data', [$de->toDateString(), $ate->toDateString()])->orderByDesc('h.data')->orderByDesc('h.id')->limit(200)
                ->get(['h.id', 'h.data', 'h.minutos', 'h.descricao', DB::raw("COALESCE(NULLIF(c.supplier_business_name, ''), c.name) as cliente")]),
        ]);
    }

    /** Apaga um lançamento de horas da própria pessoa. */
    public function apagarHoras(Request $request, int $id): RedirectResponse
    {
        DB::table('gestao_horas')->where('business_id', $this->biz())->where('user_id', $request->user()->id)->where('id', $id)->delete();

        return back()->with('success', 'Lançamento apagado.');
    }

    /** Horas de trabalho no cliente: cada pessoa lança as próprias. */
    public function horas(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('business_id', $this->biz())], 'data' => ['required', 'date', 'before_or_equal:today'],
            'minutos' => ['required', 'integer', 'between:1,1440'], 'descricao' => ['nullable', 'string', 'max:191'],
        ]);
        $u = (int) $request->user()->id;

        return $this->tentar(function () use ($d, $u) {
            if ((int) DB::table('gestao_horas')->where('business_id', $this->biz())->where('user_id', $u)->where('data', $d['data'])->sum('minutos') + $d['minutos'] > 1440) {
                throw new \DomainException('O dia passaria de 24 horas.');
            }
            DB::table('gestao_horas')->insert($d + ['business_id' => $this->biz(), 'user_id' => $u, 'criado_por' => $u, 'created_at' => now(), 'updated_at' => now()]);

            return 'Horas lançadas.';
        });
    }

    public function encargos(Request $request, CustoDaPessoa $custo): RedirectResponse
    {
        abort_unless($request->user()->can('essentials.view_all_payroll'), 403);
        $d = $request->validate(['encargos_pct' => ['required', 'numeric', 'between:0,200'], 'provisao' => ['required', 'boolean'], 'horas_mes' => ['required', 'numeric', 'between:1,744']]);
        $custo->salvarConfig($this->biz(), ['encargos_pct' => (float) $d['encargos_pct'], 'provisao' => (bool) $d['provisao'], 'horas_mes' => (float) $d['horas_mes']]);

        return back()->with('success', 'Custo da hora atualizado.');
    }

    /** @return array{0:CarbonImmutable, 1:CarbonImmutable} */
    private function periodo(Request $request): array
    {
        $this->semListas($request, 'de', 'ate');
        $d = $request->validate(['de' => ['nullable', 'date'], 'ate' => ['nullable', 'date', 'after_or_equal:de']]);
        $de = isset($d['de']) ? CarbonImmutable::parse($d['de']) : CarbonImmutable::now()->startOfMonth();

        return [$de, isset($d['ate']) ? CarbonImmutable::parse($d['ate']) : $de->endOfMonth()->startOfDay()];
    }

    private function exigir(Request $request): void
    {
        abort_unless($request->user()->can('profit_loss_report.view'), 403);
    }
}
