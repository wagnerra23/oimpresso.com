<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\EntradasNaLoja;
use App\Services\Loja\LojaDoUsuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Entradas por hora e conversão (`/loja/entradas`, chave `entradas_na_loja`). */
class EntradasController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly EntradasNaLoja $entradas, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $lojas = $this->lojas->lojas($biz);
        $f = $request->validate(['loja' => ['nullable', 'integer'], 'de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d'], 'dia' => ['nullable', 'date_format:Y-m-d']]);
        $loja = isset($lojas[(int) ($f['loja'] ?? 0)]) ? (int) $f['loja'] : null;
        $de = $f['de'] ?? now()->subDays(6)->toDateString();
        $ate = $f['ate'] ?? now()->toDateString();
        $digitar = $loja ?? (int) (array_key_first($lojas) ?? 0);
        $dia = $f['dia'] ?? now()->toDateString();

        return Inertia::render('Loja/Entradas/Index', ['loja' => $loja, 'lojas' => $lojas, 'de' => $de, 'ate' => $ate, 'dia' => $dia, 'digitar' => ['loja' => $digitar, 'horas' => (object) $this->entradas->doDia($biz, $digitar, $dia)]]
            + ['painel' => $this->entradas->painel($biz, $loja === null ? $lojas : [$loja => $lojas[$loja]], $de, $ate)]);
    }

    public function gravar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['loja' => ['required', Rule::in($this->minhasLojas($biz))], 'dia' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'horas' => ['required', 'array', 'max:24'], 'horas.*.hora' => ['required', 'integer', 'between:0,23'], 'horas.*.entradas' => ['nullable', 'integer', 'min:0', 'max:100000']]);
        $horas = [];
        foreach ($d['horas'] as $h) {
            $horas[$d['dia'].' '.sprintf('%02d', (int) $h['hora'])] = isset($h['entradas']) ? (int) $h['entradas'] : null;
        }

        return $this->responder(fn () => ['gravadas' => $this->entradas->gravar($biz, (int) $d['loja'], $horas, 'mao', (int) $request->user()?->id)]);
    }

    public function importar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['loja' => ['required', Rule::in($this->minhasLojas($biz))], 'arquivo' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx,xls']]);

        return $this->responder(fn () => $this->entradas->importar($biz, (int) $d['loja'], $d['arquivo'], (int) $request->user()?->id));
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, EntradasNaLoja::CHAVE, ['sell.create', 'purchase_n_sell_report.view']);
    }
}
