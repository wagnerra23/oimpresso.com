<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Acesso\RegrasDaEmpresa;
use App\Utils\ModuleUtil;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Módulo fora do plano da empresa não abre pelo endereço, como já não aparece no menu.
 *
 * Só vale com a regra `conferir_modulos_do_plano`, que a plataforma liga por empresa em
 * Superadmin › Clientes, onde aparece antes o que deixaria de abrir.
 */
final class ModuloDoPlano
{
    /** Pasta do módulo => chave no pacote. Módulo com porta própria (Compras, Vestuário...) fica com a dele. */
    public const MODULOS = [
        'AssetManagement' => 'assetmanagement_module', 'Auditoria' => 'auditoria_module', 'Crm' => 'crm_module', 'Essentials' => 'essentials_module',
        'Financeiro' => 'financeiro_module', 'Fiscal' => 'fiscal_module', 'Jana' => 'jana_module', 'KB' => 'kb_module',
        'Manufacturing' => 'manufacturing_module', 'NFSe' => 'nfse_module', 'OficinaAuto' => 'oficina_auto_module',
        'PaymentGateway' => 'paymentgateway_module', 'Ponto' => 'ponto_module', 'Producao' => 'producao_module', 'ProductCatalogue' => 'productcatalogue_module',
        'RecurringBilling' => 'recurringbilling_module', 'Repair' => 'repair_module', 'Spreadsheet' => 'spreadsheet_module',
        'VozDoCliente' => 'vozdocliente_module', 'Whatsapp' => 'whatsapp_module',
        'Woocommerce' => 'woocommerce_module',
    ];

    public function __construct(private readonly RegrasDaEmpresa $regras, private readonly ModuleUtil $modulos) {}

    public function handle(Request $request, Closure $next): Response
    {
        $pessoa = $request->user();
        $empresa = $request->hasSession() ? (int) $request->session()->get('user.business_id') : 0;
        $chave = $this->chaveDa($request);
        if ($chave === null || $pessoa === null || $empresa < 1 || $this->regras->vale('conferir_modulos_do_plano', $empresa) === false
            || $this->modulos->hasThePermissionInSubscription($empresa, $chave)) {
            return $next($request);
        }

        $aviso = 'Este módulo não faz parte do plano da empresa.';
        if ($request->header('X-Inertia') || ! $request->expectsJson() && $request->isMethod('GET')) {
            return redirect('/home', $request->isMethod('GET') ? 302 : 303)->with('status', ['success' => 0, 'msg' => $aviso]);
        }

        return $request->expectsJson() ? response()->json(['message' => $aviso], 403) : response($aviso, 403);
    }

    private function chaveDa(Request $request): ?string
    {
        $classe = (string) $request->route()?->getControllerClass();

        return preg_match('/^\\\\?Modules\\\\([A-Za-z]+)\\\\/', $classe, $m) === 1 ? (self::MODULOS[$m[1]] ?? null) : null;
    }
}
