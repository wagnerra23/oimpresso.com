<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\Ia\TendenciasPelasFotos;
use App\Services\Loja\OrcamentoDeCompra;
use App\Services\Loja\PrevisaoDeCompra;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\TendenciasNaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Resposta;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Tendências pelas fotos (`/loja/tendencias`, chave `tendencia_por_foto`, UC-VLOJ-698 a 706). Quem compra: `purchase.create`. */
class TendenciasController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly TendenciasPelasFotos $fotos, private readonly TendenciasNaLoja $loja) {}

    public function index(Request $request, RegrasDaLoja $regras): Response
    {
        $biz = $this->exigir($request);
        $id = (int) ($request->validate(['ver' => ['nullable', 'integer']])['ver'] ?? 0);
        $aberta = $id === 0 ? null : DB::table('loja_tendencias')->where('business_id', $biz)->where('id', $id)->first();
        abort_if($id !== 0 && $aberta === null, 404);
        $u = $request->user();

        return Inertia::render('Loja/Tendencias/Index', [
            'leituras' => DB::table('loja_tendencias as t')->leftJoin('loja_tendencia_fotos as f', 'f.tendencia_id', '=', 't.id')->where('t.business_id', $biz)->groupBy('t.id', 't.nome', 't.created_at')->orderByDesc('t.id')->limit(50)
                ->selectRaw('t.id, t.nome, t.created_at, COUNT(f.id) as fotos, COUNT(f.lida_em) as lidas')->get()->map(fn (object $t) => ['id' => (int) $t->id, 'nome' => (string) $t->nome, 'quando' => (string) $t->created_at, 'fotos' => (int) $t->fotos, 'lidas' => (int) $t->lidas])->all(),
            'aberta' => $aberta === null ? null : ['id' => $id, 'nome' => (string) $aberta->nome, 'apaga_em' => \Illuminate\Support\Carbon::parse($aberta->created_at)->addDays(TendenciasPelasFotos::DIAS)->toDateString(),
                'fotos' => DB::table('loja_tendencia_fotos')->where('business_id', $biz)->where('tendencia_id', $id)->orderBy('id')->get(['id', 'caminho', 'lida_em', 'pecas'])
                    ->map(fn (object $f) => ['id' => (int) $f->id, 'tem' => $f->caminho !== null, 'lida' => $f->lida_em !== null, 'pecas' => count((array) json_decode((string) $f->pecas, true))])->all(),
                'previa' => $this->fotos->previa($biz, $id), 'tendencias' => $this->loja->montar($biz, $id, $this->minhasLojas($biz))],
            'maximo' => TendenciasPelasFotos::FOTOS, 'dias' => TendenciasPelasFotos::DIAS,
            // Os botões só aparecem para quem abre a tela do outro lado.
            'orcamento' => $regras->ligada($biz, OrcamentoDeCompra::REGRA) && (bool) $u?->can('view_purchase_price') && $u?->permitted_locations($biz) === 'all',
            'previsao' => $regras->ligada($biz, PrevisaoDeCompra::REGRA),
        ]);
    }

    public function criar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['nome' => ['required', 'string', 'max:80']], ['nome.*' => 'Dê um nome a esta leitura, como "Desfiles de inverno".']);

        return response()->json(['id' => $this->fotos->criar($biz, trim($d['nome']), (int) $request->user()?->id)]);
    }

    public function enviar(Request $request, int $tendencia): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['foto' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']], ['foto.*' => 'Mande uma foto JPG, PNG ou WebP de até 5 MB.']);

        return $this->responder(fn () => ['id' => $this->fotos->guardar($biz, $tendencia, $d['foto'])]);
    }

    public function ler(Request $request, int $tendencia): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless(DB::table('loja_tendencias')->where('business_id', $biz)->where('id', $tendencia)->exists(), 404);

        return $this->responder(fn () => $this->fotos->lerProxima($biz, $tendencia, (int) $request->user()?->id));
    }

    public function foto(Request $request, int $foto): Resposta
    {
        $conteudo = $this->fotos->conteudo($this->exigir($request), $foto);
        abort_if($conteudo === null, 404);

        return response($conteudo, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function tirar(Request $request, int $foto): JsonResponse
    {
        $this->fotos->tirarFoto($this->exigir($request), $foto);

        return response()->json(['ok' => true]);
    }

    public function excluir(Request $request, int $tendencia): JsonResponse
    {
        $this->fotos->excluir($this->exigir($request), $tendencia);

        return response()->json(['ok' => true]);
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, TendenciasPelasFotos::CHAVE, ['purchase.create']);
    }
}
