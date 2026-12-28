<?php

declare(strict_types=1);

namespace Modules\Superadmin\Http\Controllers;

use App\Services\Acesso\RegrasDaEmpresa;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Services\TrocaDePlano;

/** A empresa vê a conta da troca de plano e só depois pede. Sempre sobre a empresa da sessão. */
class TrocaDePlanoController extends BaseController
{
    public function __construct(private readonly TrocaDePlano $troca, private readonly ModuleUtil $modulos) {}

    public function simular(Request $request, int $pacote): JsonResponse
    {
        $conta = $this->troca->simular($this->empresa($request), $this->pacote($pacote), $this->rotulos());
        $moeda = fn (float $v): string => app(SubscriptionController::class)->moedaComoBlade($v);

        return response()->json(['credito' => $moeda($conta['credito']), 'preco' => $moeda($conta['preco']), 'pagar' => $moeda($conta['pagar'])] + $conta);
    }

    public function pedir(Request $request, int $pacote): JsonResponse
    {
        $this->troca->pedir($this->empresa($request), $this->pacote($pacote), (int) auth()->id());

        return response()->json(['msg' => 'Pedido registrado. O plano novo começa quando o pagamento for confirmado; até lá, o atual segue valendo.']);
    }

    private function empresa(Request $request): int
    {
        abort_unless((bool) auth()->user()?->can('superadmin.access_package_subscriptions'), 403, 'Seu usuário não tem permissão para esta ação.');

        $empresa = (int) $request->session()->get('user.business_id');
        abort_unless(app(RegrasDaEmpresa::class)->vale('troca_de_plano', $empresa), 404);

        return $empresa;
    }

    private function pacote(int $id): Package
    {
        $p = Package::active()->findOrFail($id);
        abort_if($p->is_private == 1 && ! auth()->user()?->can('superadmin'), 404);

        return $p;
    }

    /** @return array<string, string> */
    private function rotulos(): array
    {
        $saida = [];
        foreach ($this->modulos->getModuleData('superadmin_package') as $lista) {
            foreach ($lista as $p) {
                $saida[(string) $p['name']] = (string) $p['label'];
            }
        }

        return $saida;
    }
}
