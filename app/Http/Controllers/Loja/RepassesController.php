<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\RepasseDoMarketplace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Conferir o repasse do marketplace pelo extrato (`/loja/repasses`, chave `repasse_do_marketplace`). Não lança dinheiro. */
class RepassesController extends Controller
{
    use TelaDaLoja;

    private const ARQUIVO = ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx,xls'];

    public function __construct(private readonly RepasseDoMarketplace $repasse) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $canais = $this->repasse->canais();
        $f = $request->validate(['canal' => ['nullable', 'string', 'max:50'], 'de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d'],
            'situacao' => ['nullable', Rule::in(array_keys(RepasseDoMarketplace::SITUACOES))]]);
        $canal = isset($canais[$f['canal'] ?? '']) ? (string) $f['canal'] : (string) (array_key_first($canais) ?? '');
        $de = $f['de'] ?? now()->subMonth()->startOfMonth()->toDateString();
        $ate = $f['ate'] ?? now()->toDateString();

        return Inertia::render('Loja/Repasses/Index', ['canal' => $canal, 'canais' => $canais, 'de' => $de, 'ate' => $ate, 'situacao' => $f['situacao'] ?? null,
            'situacoes' => RepasseDoMarketplace::SITUACOES, 'campos' => array_map(fn (array $c) => $c[0], RepasseDoMarketplace::CAMPOS), 'obrigatorios' => RepasseDoMarketplace::OBRIGATORIOS,
            'modelo' => array_diff_key($this->repasse->modelo($biz, $canal), ['colunas' => 1]), 'importacoes' => $this->repasse->importacoes($biz, $canal)]
            + $this->repasse->conferir($biz, $canal, $de, $ate, $this->minhasLojas($biz), $f['situacao'] ?? null));
    }

    /** Passo 1: mostra as colunas do arquivo. Nada é gravado. */
    public function ler(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['canal' => $this->canal(), 'arquivo' => self::ARQUIVO, 'linha' => ['nullable', 'integer', 'min:1', 'max:200']]);

        return $this->responder(fn () => $this->repasse->ler($biz, $d['canal'], $d['arquivo'], isset($d['linha']) ? (int) $d['linha'] : null));
    }

    /** Passo 2: grava com as colunas que a pessoa apontou, e guarda a escolha. */
    public function importar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['canal' => $this->canal(), 'arquivo' => self::ARQUIVO, 'linha' => ['required', 'integer', 'min:1', 'max:200'], 'colunas' => ['required', 'array'], 'colunas.*' => ['nullable', 'string', 'max:110']]);
        $colunas = array_intersect_key($d['colunas'], RepasseDoMarketplace::CAMPOS);

        return $this->responder(fn () => $this->repasse->importar($biz, $d['canal'], $d['arquivo'], (int) $d['linha'], $colunas, (int) $request->user()?->id));
    }

    public function combinar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['canal' => $this->canal(), 'comissao_pct' => ['nullable', 'numeric', 'min:0', 'max:100'], 'comissao_fixa' => ['required', 'numeric', 'min:0', 'max:9999'], 'prazo_dias' => ['required', 'integer', 'min:1', 'max:365']]);

        return $this->responder(function () use ($biz, $d) {
            $this->repasse->combinar($biz, $d['canal'], ['comissao_pct' => isset($d['comissao_pct']) ? round((float) $d['comissao_pct'], 2) : null, 'comissao_fixa' => round((float) $d['comissao_fixa'], 2), 'prazo_dias' => (int) $d['prazo_dias']]);

            return ['ok' => true];
        });
    }

    public function desfazer(Request $request, int $importacao): JsonResponse
    {
        $this->repasse->desfazer($this->exigir($request), $importacao);

        return response()->json(['ok' => true]);
    }

    /** @return list<mixed> */
    private function canal(): array
    {
        return ['required', Rule::in(array_keys($this->repasse->canais()))];
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, RepasseDoMarketplace::CHAVE, ['purchase_n_sell_report.view', 'business_settings.access']);
    }
}
