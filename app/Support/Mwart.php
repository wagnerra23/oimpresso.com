<?php

namespace App\Support;

use App\Services\FeatureFlagService;

/**
 * Chave de cutover MWART (Blade → React) por empresa — fonte única da regra.
 *
 * Cada tela tem uma entrada em `config/mwart.php` com `enabled` + `business_ids`
 * (lista vazia = todas as empresas). A regra é a mesma que os controllers do Repair
 * repetem em `mwartEnabled()`; aqui ela mora num lugar só para as telas novas.
 *
 * Multi-tenant (ADR 0093): a lista de empresas vem SÓ da env (`MWART_<TELA>_BIZ`) ou da
 * regra por empresa no GrowthBook. Nenhum business_id é escrito em código.
 *
 * Duas portas, qualquer uma liga (OU), como no `TelaReactPorEmpresa` do Repair: a env
 * antiga, intacta, e uma flag GrowthBook por empresa. Editar o `.env` de produção não é o
 * caminho ("mexeu, registra"); a flag liga uma empresa com `flag:set`, que grava auditoria.
 */
final class Mwart
{
    /**
     * Chave de config/mwart.php → flag GrowthBook por empresa. Sem regra no GrowthBook a
     * flag cai no fallback do FeatureFlagService (false): nada muda até alguém ligar.
     *
     * @var array<string, string>
     */
    private const FLAG_POR_TELA = [
        'vendas_sales_order_index' => 'useV2VendasPedidoVenda',
        // Lista do balcão (/pos) e Remessas (/shipments): sem regra na flag, segue o C2 de config/mwart.php.
        'vendas_pos_index' => 'useV2VendasListaPos',
        'vendas_shipments_index' => 'useV2VendasRemessas',
    ];

    /** A flag da tela está ligada para esta empresa? */
    public static function ativo(string $key, int $businessId): bool
    {
        if (config("mwart.{$key}.enabled")) {
            $empresas = (array) config("mwart.{$key}.business_ids", []);

            if (empty($empresas) || in_array($businessId, $empresas, true)) {
                return true;
            }
        }

        $flag = self::FLAG_POR_TELA[$key] ?? null;

        if ($flag === null || $businessId <= 0) {
            return false;
        }

        return app(FeatureFlagService::class)->isOn($flag, ['business_id' => $businessId]);
    }

    /** Nome da flag GrowthBook de uma tela (null se a tela só tem a porta da env). */
    public static function flagDaTela(string $key): ?string
    {
        return self::FLAG_POR_TELA[$key] ?? null;
    }

    /**
     * Esta requisição deve receber a tela React?
     *
     * - `X-Inertia` presente → sim (comportamento de hoje, sem flag).
     * - chamada AJAX sem `X-Inertia` → não: é o DataTable do Blade ou um `fetch` da
     *   própria tela pedindo JSON no MESMO endereço; trocar por página quebraria os dois.
     * - GET comum com `?classico=1`, nas telas da porta GrowthBook → não: o Blade fica
     *   acessível enquanto a tela está em canary ([W] 2026-12-17, "pode ligar as telas do
     *   React"; sai no F5), também na empresa ligada pela env. As outras seguem como estão.
     * - GET comum (URL direta, menu) → só se a flag da tela estiver ligada para a empresa.
     */
    public static function telaReact(string $key, ?int $businessId = null): bool
    {
        $request = request();

        if ($request->header('X-Inertia')) {
            return true;
        }

        if ($request->ajax()) {
            return false;
        }

        if ($request->boolean('classico') && isset(self::FLAG_POR_TELA[$key])) {
            return false;
        }

        $businessId ??= (int) $request->session()->get('user.business_id');

        return self::ativo($key, $businessId);
    }
}
