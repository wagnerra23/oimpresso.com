<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\EnvioUnico;
use App\Services\Loja\PedidoDoSite;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\SeparacaoDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Separação (`/loja/separacao`): a peça vendida ou reservada em outra loja e o pedido do site que sai de uma loja. Ver
 * App\Services\Loja\SeparacaoDaLoja. Aparece com `peca_de_outra_loja` ou `pedido_do_site_na_loja` ligada.
 *
 * Quem vende (`sell.create`) separa e entrega na loja dela. O saldo das outras lojas é só leitura, como na consulta de saldo.
 */
class SeparacaoController extends Controller
{
    use TelaDaLoja;

    private const PERMISSOES = ['sell.create', 'direct_sell.access'];

    public function __construct(private readonly SeparacaoDaLoja $separacao, private readonly RegrasDaLoja $regras) {}

    public function index(Request $request, PedidoDoSite $site): Response
    {
        [$biz, $loja, $doSite] = $this->exigir($request);
        $minhas = $this->minhasLojas($biz);

        return Inertia::render('Loja/Separacao/Index', [
            'fila' => $this->separacao->fila($biz, $minhas),
            'pedidos' => $doSite ? $site->semLoja($biz, $minhas) : null,
            'lojas' => $this->separacao->lojasDaEmpresa($biz), 'minhasLojas' => $minhas, 'reserva' => $loja,
        ]);
    }

    /** Onde a peça está. A tela da venda e a da separação usam a mesma rota. */
    public function lojas(Request $request, int $variacao): JsonResponse
    {
        [$biz] = $this->exigir($request);

        return response()->json(['lojas' => $this->separacao->lojasCom($biz, $variacao, (int) $this->texto($request, 'menos') ?: null)]);
    }

    /** Busca da peça para reservar: cada tamanho e cor com o seu saldo por loja. */
    public function pecas(Request $request): JsonResponse
    {
        [$biz] = $this->exigir($request);
        $termo = $this->texto($request, 'term');
        if (mb_strlen($termo) < 2) {
            return response()->json([]);
        }

        return response()->json(DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereNull('v.deleted_at')
            ->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereIn('p.type', ['single', 'variable'])
            ->where(fn ($q) => $q->where('p.name', 'like', "%{$termo}%")->orWhere('v.sub_sku', 'like', "{$termo}%")->orWhere('v.ean', $termo))->orderBy('p.name')->orderBy('v.id')->limit(20)
            ->get(['v.id', 'p.name', 'p.type', 'v.name as grade', 'v.sub_sku'])
            ->map(fn (object $v) => ['id' => (int) $v->id, 'nome' => trim($v->name.' '.($v->type === 'variable' ? $v->grade : '')), 'sku' => (string) $v->sub_sku])->values());
    }

    public function reservar(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, SeparacaoDaLoja::CHAVE_LOJA, self::PERMISSOES);
        $d = $request->validate([
            'variation_id' => ['required', 'integer'], 'quantidade' => ['required', 'numeric', 'gt:0', 'max:9999'], 'loja_sai' => ['required', 'integer'],
            'loja' => ['required', Rule::in($this->minhasLojas($biz))], 'prazo' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)],
            'modo' => ['required', Rule::in(['retirada', 'entrega'])], 'endereco' => ['nullable', 'required_if:modo,entrega', 'string', 'max:300'],
        ], ['contact_id.required' => 'Escolha a cliente da reserva.', 'endereco.required_if' => 'Diga o endereço da entrega.', 'prazo.after_or_equal' => 'O prazo tem de ser de hoje em diante.']);

        return app(EnvioUnico::class)->rodar($request, 'separacao.reservar', fn () => $this->responder(fn () => ['id' => $this->separacao->reservar($biz, (int) $d['loja_sai'], (int) $d['loja'], (int) $d['contact_id'],
            (int) $d['variation_id'], (float) $d['quantidade'], Carbon::parse($d['prazo']), $d['modo'], $d['endereco'] ?? null, (int) $request->user()?->id)]));
    }

    public function mover(Request $request, int $id, string $acao): JsonResponse
    {
        [$biz] = $this->exigir($request);
        $d = $request->validate(['recebido_por' => [Rule::requiredIf($acao === 'entregar'), 'nullable', 'string', 'max:120'],
            'problema' => [Rule::requiredIf($acao === 'nao-achei'), 'nullable', 'string', 'max:160'], 'loja' => [Rule::requiredIf($acao === 'trocar-loja'), 'nullable', 'integer']],
            ['recebido_por.required' => 'Diga quem recebeu.', 'problema.required' => 'Diga o que houve.', 'loja.required' => 'Escolha a loja.']);
        $minhas = $this->minhasLojas($biz);
        $quem = (int) $request->user()?->id;

        return $this->responder(function () use ($acao, $biz, $id, $minhas, $quem, $d) {
            match ($acao) {
                'pronta' => $this->separacao->pronta($biz, $id, $minhas, $quem),
                'nao-achei' => $this->separacao->naoAchou($biz, $id, $minhas, (string) $d['problema']),
                'entregar' => $this->separacao->entregar($biz, $id, $minhas, (string) $d['recebido_por'], $quem),
                'trocar-loja' => $this->separacao->trocarLoja($biz, $id, (int) $d['loja'], $minhas, $quem),
                default => $this->separacao->cancelar($biz, $id, $minhas),
            };

            return ['ok' => true];
        });
    }

    /** O pedido do site vai para a loja escolhida (a sugerida ou outra). */
    public function pedido(Request $request, PedidoDoSite $site, int $venda): JsonResponse
    {
        $biz = $this->empresaCom($request, SeparacaoDaLoja::CHAVE_SITE, self::PERMISSOES);
        $d = $request->validate(['loja' => ['required', 'integer'], 'modo' => ['required', Rule::in(['retirada', 'entrega'])]]);

        return $this->responder(fn () => ['id' => $site->mandarParaLoja($biz, $venda, (int) $d['loja'], $d['modo'], $this->minhasLojas($biz), (int) $request->user()?->id)]);
    }

    /** @return array{0: int, 1: bool, 2: bool} empresa, peça de outra loja ligada, pedido do site ligado */
    private function exigir(Request $request): array
    {
        abort_unless((bool) $request->user()?->canAny(self::PERMISSOES), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $loja = $this->regras->ligada($biz, SeparacaoDaLoja::CHAVE_LOJA);
        $site = $this->regras->ligada($biz, SeparacaoDaLoja::CHAVE_SITE);
        abort_unless($loja || $site, 404);

        return [$biz, $loja, $site];
    }
}
