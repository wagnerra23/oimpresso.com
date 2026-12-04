<?php

namespace Modules\Direitos\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\Direitos\Services\DireitosAcesso;

/**
 * DataController — Modules/Direitos (ADR 0461 · lote D1).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote premium desligado por padrão.
 */
class DataController extends Controller
{
    public const PACOTE = DireitosAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Direitos premium (dossie, gerador de documentos, simulador LC 142 e prazos)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => DireitosAcesso::PERMISSAO, 'label' => 'Direitos: dossie, documentos, simulador e pedidos dos pacientes do seu alcance na linha de cuidado', 'default' => false],
        ];
    }

    /**
     * Item "Direitos" no grupo REDE (ADR 0180 · ADR 0462). Com o premium liberado leva ao dossiê; numa empresa
     * da rede da fibromialgia sem o premium leva ao guia gratuito. Nas demais empresas, nada.
     */
    public function modifyAdminMenu(): void
    {
        $acesso = app(DireitosAcesso::class);
        $biz = session()->get('user.business_id');
        // [W] 2026-12-03 ("pode colocar no menu"): as telas do Direitos viram abas (`ghosts`, ADR 0180 ·
        // 0182). O guia gratuito vale para os dois casos; dossiês e simulador só com o premium.
        $guia = ['key' => 'guia', 'label' => 'Guia de direitos', 'href' => '/meus-direitos/guia', 'icon' => 'book-open'];
        if ($acesso->liberado(auth()->user(), $biz)) {
            $url = '/meus-direitos';
            $ghosts = [
                ['key' => 'dossies',   'label' => 'Dossiês',   'href' => '/meus-direitos',           'icon' => 'folder-open'],
                ['key' => 'simulador', 'label' => 'Simulador', 'href' => '/meus-direitos/simulador', 'icon' => 'calculator'],
                $guia,
            ];
        } elseif ($acesso->daRede($biz)) {
            $url = '/meus-direitos/guia';
            $ghosts = [$guia];
        } else {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) use ($url, $ghosts) {
            $menu->url(url($url), 'Direitos', [
                'icon' => 'fa fa-balance-scale',
                'active' => request()->segment(1) === 'meus-direitos',
                'group' => 'rede',
                'ghosts' => $ghosts,
            ]);
        });
    }
}
