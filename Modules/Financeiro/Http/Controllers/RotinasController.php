<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Services\Rotinas\Rotina;
use Modules\Financeiro\Services\Rotinas\RotinasDoFinanceiro;

/** Rotinas do Financeiro (US-FIN-100): preencher, ver a prévia e confirmar. Rotina desligada ou sem permissão: 404. */
final class RotinasController extends Controller
{
    public function __construct(private readonly RotinasDoFinanceiro $rotinas)
    {
    }

    public function index(Request $request): Response
    {
        $biz = (int) session('user.business_id');
        $todas = $this->rotinas->para($biz, $request->user());
        abort_if($todas === [], 404);
        $aberta = (string) $request->query('r', '');

        return Inertia::render('Financeiro/Rotinas/Index', [
            'rotinas' => collect($todas)->map(fn (Rotina $r, string $nome) => ['nome' => $nome, 'titulo' => $r->nome(), 'descricao' => $r->descricao(), 'consulta' => $r->soConsulta()])->values(),
            'segredo' => session('segredo'), // chave ou convite recém-criado: uma vez, só para quem criou
            'aberta' => isset($todas[$aberta]) ? ['nome' => $aberta, 'titulo' => $todas[$aberta]->nome(), 'descricao' => $todas[$aberta]->descricao(), 'consulta' => $todas[$aberta]->soConsulta(),
                'campos' => $todas[$aberta]->campos($biz), 'historico' => $this->rotinas->historico($biz, $aberta, $request->user()), 'arquivos' => $todas[$aberta]->arquivos($biz)] : null,
        ]);
    }

    public function previa(Request $request, string $rotina): JsonResponse
    {
        $biz = (int) session('user.business_id');
        try {
            $r = $this->achar($request, $rotina);
            $previa = $r->previa($biz, $this->dados($request, $r), $request->user());
        } catch (\DomainException|\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($previa + ['marca' => RotinasDoFinanceiro::marca($previa)]);
    }

    public function store(Request $request, string $rotina): RedirectResponse
    {
        $biz = (int) session('user.business_id');
        $r = $this->achar($request, $rotina);
        abort_if($r->soConsulta(), 404);
        $request->validate(['marca' => 'required|string|size:64', 'idempotency_key' => 'required|uuid']);
        try {
            $feito = $this->rotinas->fazer($biz, $rotina, $r, $this->dados($request, $r), (string) $request->input('marca'), (string) $request->input('idempotency_key'), $request->user());
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withErrors(['rotina' => $e->getMessage()]);
        }

        return back()->with('success', $feito);
    }

    /** Baixa um arquivo montado em segundo plano: só o da empresa, e só com a função ligada. */
    public function arquivo(Request $request, int $id): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->achar($request, 'exportar-contas');
        $biz = (int) session('user.business_id');
        $a = \Illuminate\Support\Facades\DB::table('fin_arquivos')->where('business_id', $biz)->where('id', $id)->where('situacao', 'pronto')->first() ?? abort(404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download(\Modules\Financeiro\Jobs\ExportarContasJob::caminho($biz, $id), $a->nome);
    }

    private function achar(Request $request, string $nome): Rotina
    {
        return $this->rotinas->para((int) session('user.business_id'), $request->user())[$nome] ?? abort(404);
    }

    /** @return array<string, mixed> */
    private function dados(Request $request, Rotina $rotina): array
    {
        $request->validate(['dados' => 'present|array|max:30', 'dados.*' => 'nullable']);

        $dados = (array) $request->input('dados');
        // Só o campo de várias escolhas recebe lista, e de valores simples: o resto é pedido adulterado.
        $varios = array_column(array_filter($rotina->campos((int) session('user.business_id')), fn (array $c) => in_array($c['tipo'], ['varios', 'pares'], true)), 'nome');
        foreach ($dados as $campo => $v) {
            if (is_array($v) && (! in_array($campo, $varios, true) || array_filter($v, 'is_array') !== [])) {
                throw new \DomainException('Um dos campos veio num formato que não serve. Abra a rotina de novo.');
            }
        }

        return $dados;
    }
}
