<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Menu;
use Modules\Juridico\Services\AgendaDaAssociacao;
use Modules\Juridico\Services\Escritorio\AgendaDoEscritorio;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * DataController — Modules/Juridico (ADR 0461 · lote J1).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote desligado por padrão.
 */
class DataController extends Controller
{
    public const PACOTE = JuridicoAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Juridico (caixa de casos autorizados pelo associado, CNIS, procuracao e prazos do advogado da associacao)', 'default' => false],
            ['name' => JuridicoAcesso::PACOTE_ESCRITORIO, 'label' => 'AdvPericia (Juridico para escritorios: casos dos proprios clientes, provas, matriz de quesitos e dossie)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => 'juridico.access', 'label' => 'Juridico: advogado da associacao (ve so os casos que o associado autorizou para ele)', 'default' => false],
            ['value' => 'juridico.autorizar', 'label' => 'Juridico: registrar e revogar a autorizacao que o associado deu ao advogado escolhido', 'default' => false],
            ['value' => 'juridico.gestor', 'label' => 'Juridico: gestor do escritorio (dinheiro, equipe, unidades, barreiras e funcoes)', 'default' => false],
            ['value' => 'juridico.estagiario', 'label' => 'Juridico: estagiario (nao cumpre prazo, nao aprova nem protocola peca, nao encerra caso)', 'default' => false],
        ];
    }

    /**
     * Item "Jurídico" no grupo REDE (ADR 0180 · ADR 0462). O advogado cai na caixa de casos; quem só registra
     * a escolha do associado cai nas autorizações. A mesma regra do middleware ({@see JuridicoAcesso::liberado}).
     */
    public function modifyAdminMenu(): void
    {
        $acesso = app(JuridicoAcesso::class);
        $user = auth()->user();
        $biz = session()->get('user.business_id');
        if (! $acesso->liberado($user, $biz)) {
            return;
        }
        if ($acesso->escritorioLeitura((int) $biz)) {
            $this->menuDoEscritorio();

            return;
        }
        $url = $acesso->ehAdvogado($user) ? '/juridico' : '/juridico/autorizacoes';

        // [W] 2026-12-03 ("pode colocar no menu"): as duas telas viram abas (`ghosts`, ADR 0180 · 0182),
        // cada uma só para quem passa no MESMO portão da rota (JuridicoLiberado ':advogado' / ':autorizar').
        $ghosts = array_values(array_filter([
            $acesso->ehAdvogado($user)
                ? ['key' => 'casos', 'label' => 'Casos', 'href' => '/juridico', 'icon' => 'briefcase'] : null,
            $acesso->podeAutorizar($user)
                ? ['key' => 'autorizacoes', 'label' => 'Autorizações', 'href' => '/juridico/autorizacoes', 'icon' => 'shield-check'] : null,
            // US-JURIDICO-008: o relatório tem o mesmo portão das autorizações (a equipe da associação).
            $acesso->podeAutorizar($user)
                ? ['key' => 'relatorio', 'label' => 'Relatório', 'href' => '/juridico/relatorio', 'icon' => 'chart-column'] : null,
        ]));

        Menu::modify('admin-sidebar-menu', function ($menu) use ($url, $ghosts) {
            $menu->url(url($url), 'Jurídico', [
                'icon' => 'fa fa-gavel',
                'active' => request()->segment(1) === 'juridico',
                'group' => 'rede',
                'ghosts' => $ghosts,
            ]);
        });
    }

    /**
     * Modo escritório (US-JURIDICO-013 · ADR 0468 D3): grupo JURÍDICO próprio, logo após COMERCIAL. Cada onda do
     * lote J2 registra a sua rota; o item só aparece quando a rota existe (Route::has), para o menu nunca levar
     * a 404 enquanto o lote é construído.
     */
    private function menuDoEscritorio(): void
    {
        $itens = [
            'juridico.escritorio.casos.index' => ['Casos', 'fa fa-briefcase'],
            'juridico.escritorio.painel.index' => ['Gestão', 'fa fa-columns'],
            'juridico.escritorio.recebimento.index' => ['Receber histórico', 'fa fa-inbox'],
            'juridico.escritorio.quesitos.index' => ['Quesitos', 'fa fa-list-ol'],
            'juridico.escritorio.prazos.index' => ['Prazos', 'fa fa-clock-o'],
        ];

        // Gestão do escritório (US-JURIDICO-020/021 · protótipo Sidebar, bloco ESCRITÓRIO). Não há grupo ESCRITÓRIO
        // no SidebarGroup: os três vão para SISTEMA, cada um só para quem tem a permissão da própria tela.
        $user = auth()->user();
        $gestao = [
            'juridico.escritorio.gestao.plano' => ['Plano e cobrança', 'fa fa-credit-card', 'superadmin.access_package_subscriptions'],
            'juridico.escritorio.gestao.equipe' => ['Equipe e acessos', 'fa fa-users', 'user.view'],
            // [W] 2026-12-21: nome próprio, para não repetir a "Auditoria" do módulo Auditoria no mesmo grupo.
            'juridico.escritorio.gestao.auditoria' => ['Auditoria do escritório', 'fa fa-shield', 'user.view'],
        ];

        Menu::modify('admin-sidebar-menu', function ($menu) use ($itens, $gestao, $user) {
            foreach ($itens as $rota => [$titulo, $icone]) {
                if (! Route::has($rota)) {
                    continue;
                }
                $menu->url(route($rota), $titulo, [
                    'icon' => $icone,
                    'active' => request()->routeIs($rota.'*'),
                    'group' => 'juridico',
                ]);
            }
            foreach ($gestao as $rota => [$titulo, $icone, $permissao]) {
                if (! Route::has($rota) || ! $user?->can($permissao)) {
                    continue;
                }
                $menu->url(route($rota), $titulo, [
                    'icon' => $icone,
                    'active' => request()->routeIs($rota.'*'),
                    'group' => 'sistema',
                ]);
            }
        });
    }

    /** Aviso de prazo no sino (US-JURIDICO-030). @return array<string, mixed> */
    public function parse_notification($notification): array
    {
        if ($notification->type !== \Modules\Juridico\Notifications\PrazoDoEscritorio::class) {
            return [];
        }

        return ['msg' => \Modules\Juridico\Notifications\PrazoDoEscritorio::texto($notification->data), 'icon_class' => 'fas fa-gavel bg-yellow', 'link' => '/juridico/escritorio/casos/'.(int) ($notification->data['caso_id'] ?? 0).'/gestao?parte=prazos',
            'read_at' => $notification->read_at, 'created_at' => $notification->created_at->diffForHumans()];
    }

    /**
     * Tipo de evento do calendário da empresa (US-JURIDICO-012): prazos e perícias do Jurídico, só data e título
     * genérico ({@see AgendaDaAssociacao}).
     *
     * @return array<string, array{label: string, color: string}>
     */
    public function eventTypes(): array
    {
        return app(AgendaDaAssociacao::class)->tipos() + [AgendaDoEscritorio::TIPO => ['label' => 'Jurídico: prazos, audiências e perícias do escritório', 'color' => AgendaDoEscritorio::COR]];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public function calendarEvents($data): array
    {
        return array_merge(app(AgendaDaAssociacao::class)->eventos((array) $data, auth()->user()), app(AgendaDoEscritorio::class)->eventos((array) $data, auth()->user()));
    }
}
