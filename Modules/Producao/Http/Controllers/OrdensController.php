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
 * GET /producao/ordens — lista geral de Ordens de Serviço (protótipo `os-page.jsx`, grupo PRODUÇÃO), para
 * qualquer ramo. Decisão [W] 2026-12-21: uma lista só lendo TODAS as fontes de OS; a etapa vem do processo
 * de cada documento, nunca fixa na tela (ver `OrdensDeServico`).
 *
 * Porta (UC-PCOS-01, UC-PCOS-04):
 *  - flag `useV2OrdensServico` desligada para a empresa → 404 (a tela não existe para ela);
 *  - cada fonte só entra para quem passa no gate dela (pacote + permissão, as mesmas do menu do módulo dono):
 *      oficina     `oficina_auto_module` + `oficinaauto.service_order.view`
 *      assistencia `repair_module` + `job_sheet.view_all` (todas) ou `job_sheet.view_assigned` (só as minhas)
 *      cv          `comunicacao_visual_module` + `comvis.os.view` ou `comvis.os.update_status`
 *      producao    `producao_module` + `producao.access`
 *    Nenhuma → 403.
 *  - valor da OS só para quem vê venda (`sell.view`); sem isso a coluna vem nula.
 * Só lê. A empresa vem da sessão (ADR 0093).
 */
class OrdensController extends Controller
{
    public const FLAG = 'useV2OrdensServico';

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
        $tipos = array_keys(array_filter(array_intersect_key($pode, OrdensDeServico::TIPOS)));
        abort_if($tipos === [], 403);
        $userId = (int) $request->user()->id;

        return Inertia::render('Producao/Ordens/Index', [
            'hoje' => now()->toDateString(),
            // O filtro de tipo só aparece quando a pessoa vê mais de uma fonte.
            'tipos' => array_map(fn ($t) => ['chave' => $t, 'rotulo' => OrdensDeServico::TIPOS[$t]], $tipos),
            'podeVerValor' => $pode['valor'],
            'ordens' => Inertia::defer(fn () => $this->ordens->lista($biz, $pode, $userId, now())),
        ]);
    }

    /**
     * Quais fontes esta pessoa vê. O mesmo cálculo serve ao menu (o item só aparece para quem abre a tela).
     *
     * @return array{oficina: bool, assistencia: bool, assistencia_so_minhas: bool, cv: bool, producao: bool, valor: bool}
     */
    public static function fontes($user, int $biz, ModuleUtil $moduleUtil): array
    {
        if ($user === null) {
            return array_fill_keys(['oficina', 'assistencia', 'assistencia_so_minhas', 'cv', 'producao', 'valor'], false);
        }
        $super = $user->can('superadmin');
        $pacote = fn (string $chave) => $super || (bool) $moduleUtil->hasThePermissionInSubscription($biz, $chave, 'superadmin_package');
        $pode = fn (string ...$p) => $super || collect($p)->contains(fn ($x) => $user->can($x));
        $todasRepair = $pode('job_sheet.view_all');

        return [
            'oficina' => $pacote('oficina_auto_module') && $pode('oficinaauto.service_order.view'),
            'assistencia' => $pacote('repair_module') && ($todasRepair || $pode('job_sheet.view_assigned')),
            'assistencia_so_minhas' => ! $todasRepair,
            'cv' => $pacote('comunicacao_visual_module') && $pode('comvis.os.view', 'comvis.os.update_status'),
            'producao' => $pacote('producao_module') && $pode('producao.access'),
            'valor' => $pode('sell.view'),
        ];
    }
}
