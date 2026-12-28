<?php

declare(strict_types=1);

namespace Modules\AssetManagement\Http\Controllers;

use App\BusinessLocation;
use App\Http\Controllers\Controller;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Support\FiliaisDoUsuario;
use App\Utils\ModuleUtil;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Milon\Barcode\Facades\DNS1DFacade as DNS1D;
use Modules\AssetManagement\Entities\Asset;
use Modules\AssetManagement\Services\PainelDaVidaDoBem;
use Modules\AssetManagement\Services\VidaDoBem;

/**
 * Vida do bem (US-ASSET-010 e 012), só na empresa que ligou `vida_do_bem`. `asset.view` vê e confere; `asset.update`
 * baixa, transfere, planeja e lança custo; valor só para quem vê preço de compra. Cada ação devolve o bem atualizado.
 */
class VidaDoBemController extends Controller
{
    public function __construct(
        private readonly VidaDoBem $vida,
        private readonly PainelDaVidaDoBem $painel,
        private readonly RegrasDeSuprimentos $regras,
        private readonly ModuleUtil $moduleUtil,
    ) {}

    public function index(Request $request): Response
    {
        $empresa = $this->empresa('asset.view');
        $f = $request->validate(['bem' => 'nullable|integer', 'desde' => 'nullable|date_format:Y-m-d', 'etiquetas' => 'nullable|boolean']);
        $desde = $f['desde'] ?? now()->subDays(30)->toDateString();
        $bens = collect($this->painel->lista($empresa, FiliaisDoUsuario::lista($empresa), $desde, $this->verValor()));

        return Inertia::render('Patrimonio/Vida', [
            'bens' => $bens, 'desde' => $desde, 'bem' => isset($f['bem']) ? $this->detalhe($empresa, (int) $f['bem']) : null,
            'filiais' => collect(BusinessLocation::forDropdown($empresa))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'motivos' => VidaDoBem::MOTIVOS, 'pode_mudar' => auth()->user()->can('asset.update'), 'ver_valor' => $this->verValor(),
            'etiquetas' => empty($f['etiquetas']) ? null : $bens->where('quantidade', '>', 0)->map(fn ($b) => [
                'codigo' => $b['codigo'], 'nome' => $b['nome'], 'barras' => 'data:image/svg+xml;base64,'.base64_encode((string) DNS1D::getBarcodeSVG($b['codigo'], 'C128', 1.5, 40, 'black', false)),
            ])->values(),
        ]);
    }

    public function baixar(Request $request, int $bem): JsonResponse
    {
        $d = $request->validate(['quantidade' => 'required|numeric|gt:0', 'motivo' => 'required|in:'.implode(',', array_keys(VidaDoBem::MOTIVOS)), 'valor' => 'nullable|numeric|min:0', 'detalhe' => 'nullable|string|max:500']);

        return $this->fazer($bem, fn (int $e) => $this->vida->baixar($e, $bem, (float) $d['quantidade'], $d['motivo'], isset($d['valor']) ? (float) $d['valor'] : null, $d['detalhe'] ?? null));
    }

    public function desfazer(int $bem, int $evento): JsonResponse
    {
        return $this->fazer($bem, fn (int $e) => $this->vida->desfazerBaixa($e, $bem, $evento));
    }

    public function transferir(Request $request, int $bem): JsonResponse
    {
        $d = $request->validate(['local' => 'required|integer', 'detalhe' => 'nullable|string|max:500']);

        return $this->fazer($bem, function (int $e) use ($bem, $d): void {
            $this->filial($e, (int) $d['local']);
            $this->vida->transferir($e, $bem, (int) $d['local'], $d['detalhe'] ?? null);
        });
    }

    public function manutencao(Request $request, int $bem): JsonResponse
    {
        $d = $request->validate(['valor' => 'required|numeric|min:0', 'detalhe' => 'required|string|max:500', 'plano' => 'nullable|integer', 'uso' => 'nullable|numeric|min:0'], ['detalhe.required' => 'Diga o que foi feito.']);

        return $this->fazer($bem, fn (int $e) => $this->vida->manutencao($e, $bem, (float) $d['valor'], $d['detalhe'], isset($d['plano']) ? (int) $d['plano'] : null, isset($d['uso']) ? (float) $d['uso'] : null));
    }

    public function plano(Request $request, int $bem): JsonResponse
    {
        $d = $request->validate(['nome' => 'required|string|max:100', 'cada' => 'required|integer|min:1|max:1000000', 'medida' => 'required|in:'.implode(',', VidaDoBem::MEDIDAS), 'uso' => 'nullable|numeric|min:0']);

        return $this->fazer($bem, fn (int $e) => $this->vida->criarPlano($e, $bem, $d['nome'], (int) $d['cada'], $d['medida'], isset($d['uso']) ? (float) $d['uso'] : null));
    }

    public function uso(Request $request, int $bem, int $plano): JsonResponse
    {
        $d = $request->validate(['uso' => 'required|numeric|min:0']);

        return $this->fazer($bem, fn (int $e) => $this->vida->informarUso($e, $bem, $plano, (float) $d['uso']));
    }

    public function encerrarPlano(int $bem, int $plano): JsonResponse
    {
        return $this->fazer($bem, fn (int $e) => $this->vida->encerrarPlano($e, $bem, $plano));
    }

    public function conferir(Request $request): JsonResponse
    {
        $empresa = $this->empresa('asset.view');
        $d = $request->validate(['codigo' => 'required|string|max:191', 'local' => 'required|integer'], ['local.required' => 'Escolha a filial em que você está.']);
        $this->filial($empresa, (int) $d['local']);
        try {
            $bem = $this->vida->conferir($empresa, trim($d['codigo']), (int) $d['local']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['id' => (int) $bem->getKey(), 'nome' => (string) $bem->getAttribute('name'), 'no_lugar' => (int) $bem->getAttribute('location_id') === (int) $d['local']]);
    }

    private function empresa(string $permissao): int
    {
        $empresa = (int) session('user.business_id');
        $user = auth()->user();
        abort_unless($user->can($permissao), 403);
        abort_unless($user->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($empresa, 'assetmanagement_module'), 403);
        abort_unless($this->regras->ligada($empresa, 'vida_do_bem'), 404);

        return $empresa;
    }

    private function verValor(): bool
    {
        return (bool) auth()->user()->can('view_purchase_price');
    }

    private function filial(int $empresa, int $local): void
    {
        $filiais = FiliaisDoUsuario::lista($empresa) ?? BusinessLocation::where('business_id', $empresa)->pluck('id')->map(fn ($id) => (int) $id)->all();
        abort_unless(in_array($local, $filiais, true), 404);
    }

    /** @return array<string, mixed> */
    private function detalhe(int $empresa, int $bem): array
    {
        $local = Asset::where('business_id', $empresa)->findOrFail($bem)->getAttribute('location_id');
        if ($local !== null) {
            $this->filial($empresa, (int) $local);
        }

        return (array) $this->painel->detalhe($empresa, $bem, $this->verValor());
    }

    /** @param  Closure(int): void  $acao */
    private function fazer(int $bem, Closure $acao): JsonResponse
    {
        $empresa = $this->empresa('asset.update');
        $this->detalhe($empresa, $bem);
        try {
            $acao($empresa);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['bem' => $this->painel->detalhe($empresa, $bem, $this->verValor())]);
    }
}
