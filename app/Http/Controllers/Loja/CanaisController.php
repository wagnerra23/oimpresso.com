<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LojaException;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\SaldoDoCanal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Marketplaces\Entities\Anuncio;
use Modules\Marketplaces\Jobs\EnviarSaldoMercadoLivreJob;
use Modules\Marketplaces\Services\MercadoLivre\SaldoNoAnuncio;

/**
 * Estoque na internet (`/loja/canais`): quantas peças guardar de cada canal (`estoque_de_seguranca`) e quais anúncios do
 * Mercado Livre recebem o saldo (`saldo_no_mercado_livre`). De quem configura a empresa.
 */
class CanaisController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly SaldoDoCanal $saldo, private readonly RegrasDaLoja $regras) {}

    public function index(Request $request, SaldoNoAnuncio $noAnuncio): Response
    {
        [$biz, $guarda, $ml] = $this->exigir($request);
        $woo = json_decode((string) DB::table('business')->where('id', $biz)->value('woocommerce_api_settings'), true);
        $contas = $this->contas($biz);
        $nomes = DB::table('business_locations')->where('business_id', $biz)->pluck('name', 'id');
        $local = fn (?int $id): ?string => $id === null ? null : (isset($nomes[$id]) ? (string) $nomes[$id] : null);
        $canais = [];
        foreach ($guarda ? SaldoDoCanal::CANAIS : [] as $canal => $nome) {
            $canais[] = ['canal' => $canal, 'nome' => $nome, 'local' => $canal === 'woocommerce' ? $local(empty($woo['location_id']) ? null : (int) $woo['location_id'])
                : ($contas->isEmpty() ? null : $local($contas->first()->location_id === null ? null : (int) $contas->first()->location_id))] + $this->saldo->config($biz, $canal);
        }
        $porId = $contas->keyBy('id');
        $anuncios = ! $ml ? null : Anuncio::query()->where('business_id', $biz)->whereIn('account_id', $contas->pluck('id'))->orderByDesc('id')->limit(200)->get()
            ->map(function (Anuncio $a) use ($noAnuncio, $porId, $biz) {
                $loja = $porId[$a->account_id]->location_id ?? null;

                return ['id' => (int) $a->id, 'item' => $a->item_id_external, 'produto' => (string) DB::table('products')->where('business_id', $biz)->where('id', $a->product_id)->value('name'),
                    'ligado' => $a->status === 'active', 'tamanhos' => $loja === null ? [] : collect($noAnuncio->quantidades($a, (int) $loja))->map(fn (int $q, string $sku) => ['sku' => $sku, 'vai' => $q])->values()->all(),
                    'enviado' => $a->stock_marketplace, 'quando' => $a->last_sync_at?->format('Y-m-d H:i'), 'erro' => $a->sync_error];
            })->values()->all();

        return Inertia::render('Loja/Canais/Index', ['canais' => $canais, 'anuncios' => $anuncios,
            'contas' => $contas->map(fn (object $c) => ['id' => (int) $c->id, 'nome' => (string) ($c->seller_nickname ?: $c->seller_id_external), 'local' => $local($c->location_id === null ? null : (int) $c->location_id),
                'local_id' => $c->location_id === null ? null : (int) $c->location_id, 'ativa' => $c->status === 'active'])->values()->all()]);
    }

    public function salvar(Request $request, string $canal): JsonResponse
    {
        $biz = $this->empresaCom($request, SaldoDoCanal::CHAVE, ['business_settings.access']);
        $d = $request->validate(['guardar' => ['required', 'integer', 'min:0', 'max:999'], 'todas_as_lojas' => ['required', 'boolean']]);

        return $this->responder(function () use ($biz, $canal, $d, $request) {
            $this->saldo->salvar($biz, $canal, (int) $d['guardar'], (bool) $d['todas_as_lojas'], (int) $request->user()?->id);
            // O novo limite vale já, e não só quando a peça vender.
            $produtos = $canal === 'woocommerce'
                ? DB::table('products')->where('business_id', $biz)->whereNotNull('woocommerce_product_id')->where('woocommerce_disable_sync', 0)->pluck('id')
                : DB::table('mkt_listings')->where('business_id', $biz)->where('status', 'active')->distinct()->pluck('product_id');
            $this->saldo->reservaMudou($biz, $produtos->map(fn ($p) => (int) $p)->all());

            return ['produtos' => $produtos->count()];
        });
    }

    /** Liga um anúncio que já existe no Mercado Livre a um produto daqui. Não chama o canal. */
    public function ligarAnuncio(Request $request): JsonResponse
    {
        $biz = $this->exigirMl($request);
        $d = $request->validate([
            'conta' => ['required', Rule::in($this->contas($biz)->pluck('id')->all())], 'item' => ['required', 'string', 'regex:/^MLB-?\d{6,15}$/i'],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('business_id', $biz)->where('enable_stock', 1)], 'variation_id' => ['nullable', 'integer'],
        ], ['item.regex' => 'O número do anúncio é como MLB1234567890.', 'product_id.exists' => 'Escolha um produto que controla estoque.']);

        return $this->responder(function () use ($biz, $d) {
            if (! empty($d['variation_id']) && ! DB::table('variations')->where('id', $d['variation_id'])->where('product_id', $d['product_id'])->whereNull('deleted_at')->exists()) {
                throw new LojaException('Este tamanho não é deste produto.');
            }
            $item = strtoupper(str_replace('-', '', $d['item']));
            $conta = $this->contas($biz)->firstWhere('id', (int) $d['conta']);
            $anuncio = Anuncio::query()->where('business_id', $biz)->where('marketplace_id', $conta->marketplace_id)->where('item_id_external', $item)->first();
            if ($anuncio !== null && $anuncio->status === 'active') {
                throw new LojaException('Este anúncio já está ligado a um produto. Desligue antes de trocar.');
            }
            $anuncio ??= new Anuncio(['business_id' => $biz, 'marketplace_id' => (int) $conta->marketplace_id, 'item_id_external' => $item]);
            $anuncio->fill(['account_id' => (int) $conta->id, 'product_id' => (int) $d['product_id'], 'variation_id' => empty($d['variation_id']) ? null : (int) $d['variation_id'],
                'status' => 'active', 'sync_error' => null, 'last_sync_at' => null, 'stock_marketplace' => null])->save();

            return ['id' => (int) $anuncio->id];
        });
    }

    public function enviar(Request $request, int $id): JsonResponse
    {
        $biz = $this->exigirMl($request);
        $anuncio = Anuncio::query()->where('business_id', $biz)->where('status', 'active')->findOrFail($id);
        EnviarSaldoMercadoLivreJob::dispatch($biz, (int) $anuncio->product_id);

        return response()->json(['ok' => true]);
    }

    /** O anúncio segue no Mercado Livre com a última quantidade; daqui não vai mais nada. */
    public function desligarAnuncio(Request $request, int $id): JsonResponse
    {
        $biz = $this->exigirMl($request);
        Anuncio::query()->where('business_id', $biz)->findOrFail($id)->forceFill(['status' => 'desligado'])->save();

        return response()->json(['ok' => true]);
    }

    private function contas(int $biz): \Illuminate\Support\Collection
    {
        return DB::table('mkt_account_credentials as c')->join('mkt_marketplaces as m', 'm.id', '=', 'c.marketplace_id')->where('c.business_id', $biz)->where('m.slug', 'mercado_livre')
            ->orderBy('c.id')->get(['c.id', 'c.marketplace_id', 'c.seller_nickname', 'c.seller_id_external', 'c.location_id', 'c.status']);
    }

    private function exigirMl(Request $request): int
    {
        return $this->empresaCom($request, SaldoDoCanal::CHAVE_ML, ['business_settings.access']);
    }

    /** @return array{0: int, 1: bool, 2: bool} */
    private function exigir(Request $request): array
    {
        abort_unless((bool) $request->user()?->can('business_settings.access'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $guarda = $this->regras->ligada($biz, SaldoDoCanal::CHAVE);
        $ml = $this->regras->ligada($biz, SaldoDoCanal::CHAVE_ML);
        abort_unless($guarda || $ml, 404);

        return [$biz, $guarda, $ml];
    }
}
