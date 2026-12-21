<?php

declare(strict_types=1);

namespace Modules\Producao\Http\Controllers;

use App\Services\FeatureFlagService;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Producao\Services\OrdensDeServico;

/**
 * GET /producao/ordens — lista geral de Ordens de Serviço (protótipo `os-page.jsx`, grupo PRODUÇÃO).
 * Decisão [W] 2026-12-21: "Produção: siga o protótipo, Ordens de Serviço e Entregas".
 *
 * Porta (UC-PCOS-01, UC-PCOS-04):
 *  - flag `useV2ProducaoOrdens` desligada para a empresa → 404 (a tela não existe para ela);
 *  - cada fonte só entra para quem passa no gate dela: OS por item = pacote `producao_module` +
 *    `producao.access`; OS da CV = pacote `comunicacao_visual_module` + `comvis.os.view` ou
 *    `comvis.os.update_status`. Nenhuma das duas → 403.
 *  - valor da OS só para quem vê venda (`sell.view`); sem isso a coluna vem nula.
 * Só lê. A empresa vem da sessão (ADR 0093).
 */
class OrdensController extends Controller
{
    public const FLAG = 'useV2ProducaoOrdens';

    public function __construct(
        private readonly OrdensDeServico $ordens,
        private readonly ModuleUtil $moduleUtil,
        private readonly FeatureFlagService $flags,
    ) {}

    public function index(Request $request): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($biz > 0 && $this->flags->isOn(self::FLAG, ['business_id' => $biz]), 404);
        $pode = self::fontes($request->user(), $biz, $this->moduleUtil);
        abort_unless($pode['pcp'] || $pode['cv'], 403);

        return Inertia::render('Producao/Ordens/Index', [
            'hoje' => now()->toDateString(),
            'passos' => OrdensDeServico::PASSOS,
            'podeVerValor' => $pode['valor'],
            'ordens' => Inertia::defer(fn () => $this->ordens->lista($biz, $pode, now())),
        ]);
    }

    /**
     * Quais fontes esta pessoa vê. O mesmo cálculo serve ao menu (o item só aparece para quem abre a tela).
     *
     * @return array{pcp: bool, cv: bool, valor: bool}
     */
    public static function fontes($user, int $biz, ModuleUtil $moduleUtil): array
    {
        $super = $user !== null && $user->can('superadmin');
        $pacote = fn (string $chave) => $super || (bool) $moduleUtil->hasThePermissionInSubscription($biz, $chave, 'superadmin_package');

        return [
            'pcp' => $user !== null && $pacote('producao_module') && ($super || $user->can('producao.access')),
            'cv' => $user !== null && $pacote('comunicacao_visual_module')
                && ($super || $user->can('comvis.os.view') || $user->can('comvis.os.update_status')),
            'valor' => $user !== null && ($super || $user->can('sell.view')),
        ];
    }
}
