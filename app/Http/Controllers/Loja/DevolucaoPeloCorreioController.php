<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Exceptions\SellReturnExceedsSold;
use App\Http\Controllers\Controller;
use App\Services\Loja\EnvioUnico;
use App\Services\Loja\DevolucaoPeloCorreio;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\LojaException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Devolução pelo correio do que foi comprado no site (`/loja/devolucao-pelo-correio`, chave `devolucao_pelo_correio`). */
class DevolucaoPeloCorreioController extends Controller
{
    use TelaDaLoja;

    private const DIAS_PARA_POSTAR = 10;

    /** Personalizado sai como perda e não volta à prateleira: não é caso de correio. */
    private const MOTIVOS = ['desistencia', 'defeito', 'divergencia'];

    public function __construct(private readonly DevolucaoPeloCorreio $correio) {}

    public function index(Request $request, LojaDoUsuario $lojas): Response
    {
        $biz = $this->exigir($request);

        return Inertia::render('Loja/DevolucaoPeloCorreio/Index', ['lista' => $this->correio->lista($biz, $this->minhasLojas($biz)), 'lojas' => $lojas->lojas($biz),
            'motivos' => array_map(fn (array $m) => $m['rotulo'], array_intersect_key(DevolucaoOcorrenciaItem::MOTIVOS, array_flip(self::MOTIVOS))),
            'prazo' => Carbon::today()->addDays(self::DIAS_PARA_POSTAR)->toDateString()]);
    }

    public function achar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['numero' => ['required', 'string', 'max:60']]);

        return $this->responder(fn () => ['compra' => $this->correio->achar($biz, trim($d['numero']), $this->minhasLojas($biz))]);
    }

    public function autorizar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['venda' => ['required', 'integer'], 'motivo' => ['required', Rule::in(self::MOTIVOS)], 'loja' => ['required', Rule::in($this->minhasLojas($biz))],
            'postar_ate' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']] + $this->pecasValidas(), ['postar_ate.after_or_equal' => 'O prazo para postar tem de ser de hoje em diante.']);

        return app(EnvioUnico::class)->rodar($request, 'correio.autorizar', fn () => $this->responder(function () use ($biz, $d, $request) {
            try {
                return $this->correio->autorizar($biz, (int) $d['venda'], $this->pecas($d), $d['motivo'], (int) $d['loja'], Carbon::parse($d['postar_ate']), $this->minhasLojas($biz), (int) $request->user()?->id);
            } catch (SellReturnExceedsSold $e) {
                throw new LojaException($e->getMessage(), 0, $e);
            }
        }));
    }

    public function mover(Request $request, int $id, string $acao): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['rastreio' => [Rule::requiredIf($acao === 'postada'), 'nullable', 'string', 'max:40'], 'acerto' => [Rule::requiredIf($acao === 'receber'), 'nullable', Rule::in(['vale', 'reembolso'])]]
            + ($acao === 'receber' ? $this->pecasValidas() : []), ['rastreio.required' => 'Escreva o código de rastreio.']);
        $lojas = $this->minhasLojas($biz);

        return $this->responder(function () use ($biz, $id, $acao, $d, $lojas, $request) {
            match ($acao) {
                'postada' => $this->correio->postada($biz, $id, trim((string) $d['rastreio']), $lojas),
                'receber' => $this->correio->receber($biz, $id, $this->pecas($d), (string) $d['acerto'], $lojas, (int) $request->user()?->id),
                'reembolsada' => $this->correio->reembolsada($biz, $id, $lojas),
                default => $this->correio->cancelar($biz, $id, $lojas),
            };

            return ['ok' => true];
        });
    }

    /** @return array<string, list<string>> */
    private function pecasValidas(): array
    {
        return ['pecas' => ['required', 'array', 'min:1'], 'pecas.*.linha' => ['required', 'integer'], 'pecas.*.quantidade' => ['required', 'numeric', 'min:0']];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<int, float>
     */
    private function pecas(array $d): array
    {
        $pecas = [];
        foreach ($d['pecas'] as $p) {
            $pecas[(int) $p['linha']] = (float) $p['quantidade'];
        }

        return $pecas;
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, DevolucaoPeloCorreio::CHAVE, ['access_sell_return', 'access_own_sell_return']);
    }
}
