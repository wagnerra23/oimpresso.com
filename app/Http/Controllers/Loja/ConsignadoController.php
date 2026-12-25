<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\EnvioUnico;
use App\Services\Loja\ConsignadoDoFornecedor;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\PacksDaLoja;
use App\Services\Loja\PecasDaEmpresa;
use App\Services\Loja\RegrasDaLoja;
use App\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consignado do fornecedor (chave `consignado_do_fornecedor`): receber sem dívida, acertar o que vendeu, devolver o resto.
 * `purchase.create` recebe e acerta; devolver pede `purchase.update`, como a devolução de compra. Tier 0: empresa da sessão
 * e lojas do usuário.
 */
class ConsignadoController extends Controller
{
    public function __construct(private readonly ConsignadoDoFornecedor $consignado, private readonly LojaDoUsuario $lojas, private readonly RegrasDaLoja $regras) {}

    public function index(Request $request, PacksDaLoja $packs): Response
    {
        $biz = $this->exigir($request);
        $lojas = $this->lojas->lojas($biz);
        $id = (int) ($request->validate(['ver' => ['nullable', 'integer']])['ver'] ?? 0);
        $lista = $this->consignado->lista($biz, array_keys($lojas));
        $aberto = collect($lista)->firstWhere('id', $id);

        return Inertia::render('Loja/Consignado/Index', [
            'consignados' => $lista,
            'aberto' => $aberto === null ? null : $aberto + $this->consignado->detalhe($biz, $id),
            'lojas' => array_map(fn ($id, $nome) => ['id' => (int) $id, 'nome' => $nome], array_keys($lojas), array_values($lojas)),
            'packs' => $packs->paraEscolher($biz),
            'podeDevolver' => (bool) $request->user()->can('purchase.update'),
        ]);
    }

    public function receber(Request $request, PecasDaEmpresa $pecas): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate([
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)->whereIn('type', ['supplier', 'both'])],
            'location_id' => ['required', 'integer', Rule::in(array_keys($this->lojas->lojas($biz)))],
            'acertar_ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ] + PecasDaEmpresa::REGRAS, ['contact_id.*' => 'Escolha o fornecedor.', 'location_id.*' => LojaDoUsuario::MENSAGEM, 'acertar_ate.after_or_equal' => 'A data do acerto não pode ter passado.'] + PecasDaEmpresa::MENSAGENS);
        return app(EnvioUnico::class)->rodar($request, 'consignado.receber', function () use ($biz, $request, $d, $pecas): JsonResponse {
            $entrada = $this->consignado->receber($biz, (int) $request->user()->id, ['contact_id' => (int) $d['contact_id'], 'location_id' => (int) $d['location_id'], 'acertar_ate' => $d['acertar_ate'] ?? null, 'observacao' => $d['observacao'] ?? null],
                $pecas->conferir($biz, array_values($d['pecas'])));

            return response()->json(['id' => (int) $entrada->id, 'ref' => (string) $entrada->ref_no]);
        });
    }

    public function acertar(Request $request, int $entrada): JsonResponse
    {
        $biz = $this->exigir($request);
        $acerto = $this->consignado->acertar($biz, (int) $request->user()->id, $this->entrada($biz, $entrada), $this->quantidades($request));

        return response()->json(['id' => (int) $acerto->id, 'ref' => (string) $acerto->ref_no, 'valor' => (float) $acerto->final_total]);
    }

    public function devolver(Request $request, int $entrada): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless((bool) $request->user()->can('purchase.update'), 403);

        $quantidades = $this->quantidades($request);

        return app(EnvioUnico::class)->rodar($request, 'consignado.devolver', fn () => response()->json(['devolvidas' => $this->consignado->devolver($biz, (int) $request->user()->id, $this->entrada($biz, $entrada), $quantidades)]));
    }

    /** @return array<int, float> */
    private function quantidades(Request $request): array
    {
        $d = $request->validate(['linhas' => ['required', 'array', 'min:1', 'max:2000'], 'linhas.*.id' => ['required', 'integer', 'distinct'], 'linhas.*.quantidade' => ['required', 'numeric', 'between:-999999,999999']]);

        return collect($d['linhas'])->mapWithKeys(fn (array $l) => [(int) $l['id'] => (float) $l['quantidade']])->all();
    }

    private function entrada(int $biz, int $id): Transaction
    {
        return Transaction::query()->where('business_id', $biz)->where('type', 'purchase')->where('sub_type', ConsignadoDoFornecedor::ENTRADA)
            ->whereIn('location_id', array_keys($this->lojas->lojas($biz)))->findOrFail($id);
    }

    private function exigir(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, ConsignadoDoFornecedor::REGRA), 404);
        abort_unless((bool) $request->user()?->can('purchase.create'), 403);

        return $biz;
    }
}
