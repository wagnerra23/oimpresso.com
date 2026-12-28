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
        'AssetManagement' => 'assetmanagement_module', 'Auditoria' => 'auditoria_module', 'Connector' => 'connector_module', 'Crm' => 'crm_module', 'Essentials' => 'essentials_module',
        'Financeiro' => 'financeiro_module', 'Fiscal' => 'fiscal_module', 'Governance' => 'governance_module', 'Jana' => 'jana_module', 'KB' => 'kb_module',
        'Manufacturing' => 'manufacturing_module', 'NFSe' => 'nfse_module', 'OficinaAuto' => 'oficina_auto_module',
        'PaymentGateway' => 'paymentgateway_module', 'Ponto' => 'ponto_module', 'Producao' => 'producao_module', 'ProductCatalogue' => 'productcatalogue_module',
        'RecurringBilling' => 'recurringbilling_module', 'Repair' => 'repair_module', 'Spreadsheet' => 'spreadsheet_module',
        'VozDoCliente' => 'vozdocliente_module', 'Whatsapp' => 'whatsapp_module',
        'Woocommerce' => 'woocommerce_module',
    ];

    /** O que é feito fora da pasta do módulo, no aplicativo e na API: começo do endereço => chave no pacote, além da do módulo que atende. */
    private const ENDERECOS = ['api/app/ponto/' => 'ponto_module', 'api/app/financeiro' => 'financeiro_module', 'api/app/os' => 'oficina_auto_module',
        'api/app/veiculos' => 'oficina_auto_module', 'api/app/chat' => 'jana_module', 'api/app/fiscal' => 'fiscal_module',
        'connector/api/crm/' => 'crm_module'];

    public function __construct(private readonly RegrasDaEmpresa $regras, private readonly ModuleUtil $modulos) {}

    public function handle(Request $request, Closure $next): Response
    {
        $pessoa = $request->user();
        // Na API não há sessão: vale a empresa da credencial. O programa de mesa instalado segue sempre.
        if ($request->routeIs('connector.delphi.*') || in_array((int) $pessoa?->getAuthIdentifier(), array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true)) {
            return $next($request);
        }
        $empresa = (int) ($request->hasSession() ? $request->session()->get('user.business_id') : $pessoa?->business_id);
        $chaves = $this->chavesDe($request);
        if ($chaves === [] || $pessoa === null || $empresa < 1 || $this->regras->vale('conferir_modulos_do_plano', $empresa) === false
            || collect($chaves)->every(fn (string $c) => (bool) $this->modulos->hasThePermissionInSubscription($empresa, $c))) {
            return $next($request);
        }

        $aviso = 'Este módulo não faz parte do plano da empresa.';
        if ($request->hasSession() && ($request->header('X-Inertia') || ! $request->expectsJson() && $request->isMethod('GET'))) {
            return redirect('/home', $request->isMethod('GET') ? 302 : 303)->with('status', ['success' => 0, 'msg' => $aviso]);
        }

        return $request->expectsJson() || ! $request->hasSession() ? response()->json(['message' => $aviso], 403) : response($aviso, 403);
    }

    /** @return list<string> todas precisam estar no pacote */
    private function chavesDe(Request $request): array
    {
        $chaves = array_filter(self::ENDERECOS, fn (string $comeco) => str_starts_with((string) $request->route()?->uri(), $comeco), ARRAY_FILTER_USE_KEY);
        $doModulo = preg_match('/^\\\\?Modules\\\\([A-Za-z]+)\\\\/', (string) $request->route()?->getControllerClass(), $m) === 1 ? (self::MODULOS[$m[1]] ?? null) : null;

        return array_values(array_unique(array_filter([...array_values($chaves), $doModulo])));
    }
}
