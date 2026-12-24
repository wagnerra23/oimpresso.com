<?php

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;

/**
 * DataController — Modules/ComunicacaoVisual (vertical CNAE 1813-0/01).
 *
 * Convenção UltimatePOS: middleware `AdminSidebarMenu` chama
 * `Modules\ComunicacaoVisual\Http\Controllers\DataController@modifyAdminMenu`
 * em cada request da sidebar admin.
 * Os hooks `superadmin_package` e `user_permissions` são chamados na tela de Roles/Packages.
 *
 * Sprint 1: scaffold com 6 permissões CV + sidebar com 4 sub-itens.
 * NOTA: hardcoded PT-BR em labels — NÃO usar __('alias::key') em DataController
 * (LegacyMenuAdapter não resolve traduções — RUNBOOK §troubleshooting).
 *
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md
 * @see memory/decisions/0121-oimpresso-modular-especializado-por-vertical.md
 */
class DataController extends Controller
{
    /**
     * Feature flag em Superadmin > Packages.
     */
    public function superadmin_package(): array
    {
        return [
            [
                'name'    => 'comunicacao_visual_module',
                'label'   => 'Módulo Comunicação Visual (CNAE 1813 — gráfica/com.visual)',
                'default' => false,
            ],
        ];
    }

    /**
     * Permissões do módulo na tela de Roles.
     * 6 permissões cobrindo os 4 sub-módulos Sprint 1.
     */
    public function user_permissions(): array
    {
        return [
            [
                'value'   => 'comvis.orcamento.view',
                'label'   => 'Com. Visual: ver orçamentos',
                'default' => false,
            ],
            [
                'value'   => 'comvis.orcamento.create',
                'label'   => 'Com. Visual: criar orçamentos',
                'default' => false,
            ],
            [
                'value'   => 'comvis.material.manage',
                'label'   => 'Com. Visual: gerenciar materiais',
                'default' => false,
            ],
            [
                'value'   => 'comvis.os.view',
                'label'   => 'Com. Visual: ver ordens de serviço',
                'default' => false,
            ],
            [
                'value'   => 'comvis.os.update_status',
                'label'   => 'Com. Visual: atualizar status de OS',
                'default' => false,
            ],
            [
                'value'   => 'comvis.apontamento.create',
                'label'   => 'Com. Visual: registrar apontamentos',
                'default' => false,
            ],
            [
                'value'   => 'comvis.campo',
                'label'   => 'Com. Visual: equipe de rua (vê e registra só o que é dela, sem preço)',
                'default' => false,
            ],
        ];
    }

    /**
     * Injeta item "Comunicação Visual" na sidebar.
     *
     * 2026-05-26 (Wagner reportou módulo quebrado): substituído dropdown
     * 4-sub-items (Orçamentos/OS/Materiais/Apontamentos) que apontava pra
     * URLs /comunicacao-visual/admin/* INEXISTENTES — Sprint 2 nunca
     * entregou as 4 telas Inertia. Cliques no sidebar davam 404.
     *
     * Estado novo: entry single top-level apontando pra /comunicacao-visual
     * (rota em Routes/web.php, que abre a tela ComunicacaoVisual/Index; na época um
     * stub que listava as 4 áreas como "em construção"). Quando Sprint 2 entregar
     * as telas, ghosts podem voltar via attribute 'ghosts' canon ADR 0180.
     *
     * APIs /comunicacao-visual/api/* continuam ativas (Sprint 1 entrega).
     */
    /** O resumo da manhã no sino (US-COMVIS-077). */
    public function parse_notification($notification): array
    {
        if ($notification->type !== \Modules\ComunicacaoVisual\Notifications\AtencaoDoDiaNotification::class) {
            return [];
        }

        return ['msg' => e((string) (((array) $notification->data)['texto'] ?? 'Comunicação visual: veja o que pede atenção hoje.')), 'icon_class' => 'fas fa-truck bg-yellow', 'link' => url('/comunicacao-visual/atencao'),
            'read_at' => $notification->read_at, 'created_at' => $notification->created_at?->diffForHumans()];
    }

    /**
     * Abas que o usuário pode abrir, na ordem do trabalho da gráfica. Só entra a aba cuja tela o
     * usuário passa no gate (a mesma permissão que o controller confere).
     *
     * @return list<array{key: string, label: string, href: string, icon: string}>
     */
    public static function abas(): array
    {
        $user = auth()->user();
        $pode = fn (string ...$perms) => $user !== null && ($user->can('superadmin')
            || collect($perms)->contains(fn ($p) => $user->can($p)));

        $abas = [];
        if ($pode('comvis.orcamento.view', 'comvis.os.view')) {
            $abas[] = ['key' => 'orcamento', 'label' => 'Orçamento', 'href' => '/comunicacao-visual', 'icon' => 'calculator'];
        }
        if ($pode('comvis.os.view', 'comvis.os.update_status')) {
            $abas[] = ['key' => 'ordens', 'label' => 'Ordens de serviço', 'href' => '/comunicacao-visual/ordens', 'icon' => 'clipboard-list'];
            $abas[] = ['key' => 'agenda', 'label' => 'Agenda de instalação', 'href' => '/comunicacao-visual/agenda', 'icon' => 'calendar-days'];
        }
        $ligado = $user === null ? [] : app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->daEmpresa((int) (session('user.business_id') ?? session('business.id')));
        if (($ligado['atencao_do_dia'] ?? false) && $pode('comvis.os.view', 'comvis.os.update_status')) {
            array_unshift($abas, ['key' => 'atencao', 'label' => 'Atenção do dia', 'href' => '/comunicacao-visual/atencao', 'icon' => 'bell-ring']);
        }
        if (($ligado['visitas'] ?? false) && $pode('comvis.os.view', 'comvis.os.update_status', 'comvis.orcamento.create', 'comvis.campo')) {
            $abas[] = ['key' => 'visitas', 'label' => 'Visitas', 'href' => '/comunicacao-visual/visitas', 'icon' => 'ruler'];
        }
        if (($ligado['equipe_de_rua'] ?? false) && $pode('comvis.os.view', 'comvis.os.update_status', 'comvis.campo')) {
            $abas[] = ['key' => 'meu-dia', 'label' => 'Dia da equipe', 'href' => '/comunicacao-visual/dia', 'icon' => 'map-pin'];
        }
        if ($pode('comvis.os.view', 'comvis.os.update_status')) {
            foreach (['manutencao' => ['Manutenção', 'manutencao', 'wrench'], 'rede_de_lojas' => ['Rede de lojas', 'rede', 'store'], 'pontos_instalados' => ['Pontos instalados', 'pontos', 'map-pinned'], 'envelopamento' => ['Frota', 'frota', 'truck']] as $chave => [$rotulo, $rota, $icone]) {
                if ($ligado[$chave] ?? false) {
                    $abas[] = ['key' => $rota, 'label' => $rotulo, 'href' => "/comunicacao-visual/{$rota}", 'icon' => $icone];
                }
            }
        }
        if (($ligado['terceirizados'] ?? false) && $pode('comvis.os.update_status')) {
            $abas[] = ['key' => 'terceirizados', 'label' => 'Terceirizados', 'href' => '/comunicacao-visual/terceirizados', 'icon' => 'handshake'];
        }
        if ($pode('comvis.os.view', 'comvis.os.update_status') && self::temPainel()) {
            $abas[] = ['key' => 'painel', 'label' => 'Painel', 'href' => '/comunicacao-visual/painel', 'icon' => 'gauge'];
        }
        if ($pode('comvis.material.manage')) {
            $abas[] = ['key' => 'materiais', 'label' => 'Materiais e acabamentos', 'href' => '/comunicacao-visual/materiais', 'icon' => 'layers'];
        }

        return $abas;
    }

    /** O aviso do dia no sino (US-COMVIS-057). @return array<string, mixed> */
    public function parse_notification($notification): array
    {
        if ($notification->type !== \Modules\ComunicacaoVisual\Notifications\AvisoDoDiaNotification::class) {
            return [];
        }

        return ['msg' => (string) ($notification->data['texto'] ?? ''), 'icon_class' => 'fas fa-print bg-yellow', 'link' => url('/comunicacao-visual/painel'),
            'read_at' => $notification->read_at, 'created_at' => $notification->created_at?->diffForHumans()];
    }

    /** A aba do painel só aparece na empresa que ligou algum bloco dele (US-COMVIS-039). */
    private static function temPainel(): bool
    {
        $biz = (int) (session('user.business_id') ?? session('business.id'));

        return $biz > 0 && in_array(true, array_intersect_key(app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->daEmpresa($biz), array_flip(PainelController::BLOCOS)), true);
    }

    public function modifyAdminMenu(): void
    {
        $module_util = new ModuleUtil();

        if (auth()->user()->can('superadmin')) {
            $is_enabled = $module_util->isModuleInstalled('ComunicacaoVisual');
        } else {
            $business_id = session()->get('user.business_id');
            $is_enabled  = (bool) $module_util->hasThePermissionInSubscription(
                $business_id,
                'comunicacao_visual_module',
                'superadmin_package'
            );
        }

        if (! $is_enabled) {
            return;
        }

        // UC-CVMENU-02: o item aparece para quem abre ao menos uma aba, e leva à primeira delas. Até 2026-12-14
        // só entrava quem via orçamento ou OS: quem só cuidava do catálogo (comvis.material.manage) ou só
        // mudava a etapa (comvis.os.update_status) ficava sem caminho no menu para a tela que podia abrir.
        $abas = self::abas();
        if ($abas === []) {
            return;
        }
        $destino = $abas[0]['href'];

        $segmento_ativo = request()->segment(1) === 'comunicacao-visual';

        Menu::modify(
            'admin-sidebar-menu',
            function ($menu) use ($segmento_ativo, $abas, $destino) {
                $menu->url(
                    url($destino),
                    'Comunicação Visual',
                    [
                        'icon'   => 'fa fas fa-print',
                        'active' => $segmento_ativo,
                        // group: legacy default → LEGACY_GROUP_MAP frontend
                        // mapeia pra 'producao' (vertical gráfica = produção).
                        'group'  => 'producao',
                        // Abas do módulo (ADR 0180 · 0182): o sidebar e o ModuleTabs leem esta lista.
                        // Até 2026-12-06 a Agenda não tinha caminho no menu (auditoria de uso, I1).
                        'ghosts' => $abas,
                    ]
                )->order(55);
            }
        );
    }
}
