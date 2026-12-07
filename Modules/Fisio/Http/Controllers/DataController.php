<?php

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\Fisio\Services\FisioAcesso;
use Modules\NucleoPaciente\Contracts\AlcanceDosPacientes;

/**
 * DataController — Modules/Fisio (ADR 0437).
 *
 * Convenção UltimatePOS: `superadmin_package` e `user_permissions` são lidos nas
 * telas de Pacotes e de Papéis; `modifyAdminMenu` roda a cada request da sidebar.
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca
 * por if de business no código — Tier 0 pareado com o `business_id` global scope
 * ({@see memory/proibicoes.md}).
 */
class DataController extends Controller
{
    /**
     * Texto do sino para o sinal de alerta do portal (US-FISIO-007b, UC-FPP-13). Só avisa e
     * leva à ficha: não sugere conduta (ADR 0437 §5).
     *
     * @return array<string, mixed>
     */
    public function parse_notification($notification): array
    {
        if ($notification->type !== \Modules\Fisio\Notifications\SinalDeAlertaNotification::class) {
            return [];
        }
        $data = (array) $notification->data;
        $pacienteId = (int) ($data['patient_id'] ?? 0);

        return [
            'msg' => ($data['origem'] ?? null) === \Modules\Fisio\Notifications\SinalDeAlertaNotification::ORIGEM_PRE_ANAMNESE
                ? 'Fisio: paciente marcou sinal de alerta na pré-anamnese.'
                : 'Fisio: paciente marcou sinal de alerta no registro do dia.',
            'icon_class' => 'fas fa-exclamation-triangle bg-yellow',
            'link' => url('/fisio/pacientes/'.$pacienteId),
            'read_at' => $notification->read_at,
            'created_at' => $notification->created_at?->diffForHumans(),
        ];
    }

    /**
     * `default => false`: Fisio é add-on contratado. Empresa que não contratou não vê
     * menu nem rota (ADR 0437 §3.3 e §11).
     */
    public function superadmin_package(): array
    {
        return [
            [
                'name'    => FisioAcesso::PACOTE,
                'label'   => 'Modulo Fisio (fisioterapia)',
                'default' => false,
            ],
            [
                // US-FISIO-025: plano grátis — limite de pacientes ativos e sem lembrete automático.
                'name'    => FisioAcesso::PLANO_GRATIS,
                'label'   => 'Fisio: plano gratis (ate 5 pacientes, sem lembrete automatico)',
                'default' => false,
            ],
        ];
    }

    /**
     * `fisio.access` abre o módulo; `fisio.editar` grava (paciente, prontuário,
     * programa, biblioteca própria); `fisio.pesquisa` é do pesquisador do estudo. Nenhuma nasce concedida.
     */
    public function user_permissions(): array
    {
        return [
            [
                'value'   => FisioAcesso::PERMISSAO,
                'label'   => 'Fisio: acessar o modulo',
                'default' => false,
            ],
            [
                'value'   => 'fisio.editar',
                'label'   => 'Fisio: cadastrar pacientes, prontuario e programas',
                'default' => false,
            ],
            [
                // Etapa 07 P-04: criar estudo, incluir e tirar participante, exportar. Não abre o prontuário.
                'value'   => 'fisio.pesquisa',
                'label'   => 'Fisio: pesquisador do estudo',
                'default' => false,
            ],
            [
                // US-FISIO-062: relatório agregado para a associação (só contagem e média, grupo < 5 sai "<5").
                'value'   => 'fisio.relatorio',
                'label'   => 'Fisio: relatorio agregado da associacao',
                'default' => false,
            ],
            [
                // US-FISIO-085: recepção emite e reimprime a declaração de comparecimento (data e
                // horário das sessões). Não abre ficha, prontuário nem programa — não precisa de fisio.access.
                'value'   => FisioAcesso::PERMISSAO_RECEPCAO,
                'label'   => 'Fisio: recepcao (declaracao de comparecimento)',
                'default' => false,
            ],
        ];
    }

    /**
     * Seção "Fisio" na sidebar (ADR 0437 §3.3, aprovada por [W] em 2026-10-18), só para
     * empresa com o pacote ativo e usuário com `fisio.access` — a MESMA regra do
     * middleware das rotas (FisioAcesso), para menu e rota nunca discordarem.
     * Os subitens (Painel, Pacientes, Prescrever, Biblioteca, Agenda) entram com as telas.
     */
    public function modifyAdminMenu(): void
    {
        $acesso = app(FisioAcesso::class);
        $liberado = $acesso->liberado(auth()->user(), session()->get('user.business_id'));

        if (! $liberado) {
            // US-FISIO-085: quem é só da recepção vê o Fisio com uma aba só — Recepção.
            if ($acesso->recepcaoLiberada(auth()->user(), session()->get('user.business_id'))) {
                $ativo = request()->segment(1) === 'fisio';
                Menu::modify('admin-sidebar-menu', function ($menu) use ($ativo) {
                    // Mesmo rótulo do acesso completo: 'Fisioterapia' (ordem e Equipe clínica casam pelo rótulo).
                    $menu->url(url('/fisio/recepcao'), 'Fisioterapia', [
                        'icon' => 'fa fa-heartbeat',
                        'active' => $ativo,
                        // Mesmo grupo do Fisio da clínica (lote S1 · ADR 0462): SAÚDE, não COMERCIAL.
                        'group' => 'saude',
                        'ghosts' => [['key' => 'recepcao', 'label' => 'Recepção', 'href' => '/fisio/recepcao', 'icon' => 'clipboard-check']],
                    ]);
                });
            }

            return;
        }

        $segmento_ativo = request()->segment(1) === 'fisio';
        $em_pacientes = ($segmento_ativo && request()->segment(2) === 'pacientes') || request()->segment(1) === 'pacientes';

        // Lote N2 (ADR 0466 item 5 · US-NP-017): com a Linha de cuidado ligada, "Pacientes" abre a lista
        // única do NucleoPaciente (todas as profissões, cada linha abre o Dossiê). Sem ela, a lista do Fisio.
        $alcance = app()->bound(AlcanceDosPacientes::class) ? app(AlcanceDosPacientes::class) : null;
        $lista_unica = $alcance !== null && $alcance->liberado(auth()->user(), (int) session()->get('user.business_id'));
        $href_pacientes = $lista_unica ? '/pacientes' : '/fisio/pacientes';

        Menu::modify('admin-sidebar-menu', function ($menu) use ($segmento_ativo, $em_pacientes, $href_pacientes) {
            // Navegação padronizada (ADR 0182 · ADR 0418, mesmo molde do Ponto): o Fisio é UM
            // link para o Painel + `ghosts`. As abas de toda tela da clínica (`FisioSubNav`,
            // dentro do `FisioAreaHeader`) são montadas a partir desta lista — menu e abas
            // saem da mesma fonte e não discordam.
            //
            // Até 2026-11-30 era `$menu->dropdown('Fisio', ...)` com 11 filhos soltos e sem
            // `ghosts`: as telas não tinham abas para ir de uma à outra.
            //
            // Ordem e rótulos: protótipo `prototipo-ui/cowork/Wagner/prototipos/fisio/Main.dc.html`
            // (`const G`: Agenda · Pacientes · Prescrever · Biblioteca · Protocolos · … ·
            // Configurações). Prescrever não é aba: o editor mora na ficha do paciente (aba
            // Programa). Questionários e Câmera ainda não têm tela própria.
            // Configurações reúne WhatsApp, Agendamento pelo app e Primeira configuração
            // (`FisioConfigAbas`), como em `ConfigWhatsApp.dc.html`.
            // Pesquisa e Relatório só aparecem para quem tem a permissão que o controller exige.
            $usuario = auth()->user();
            $abas = [
                ['key' => 'painel',        'label' => 'Painel',        'href' => '/fisio',                         'icon' => 'layout-dashboard'],
                ['key' => 'agenda',        'label' => 'Agenda',        'href' => '/fisio/agenda',                  'icon' => 'calendar'],
                ['key' => 'biblioteca',    'label' => 'Biblioteca',    'href' => '/fisio/biblioteca',              'icon' => 'book-open'],
                ['key' => 'protocolos',    'label' => 'Protocolos',    'href' => '/fisio/protocolos',              'icon' => 'list-ordered'],
                // [W] 2026-12-03 ("pode colocar no menu"): Questionários não tinha aba.
                ['key' => 'questionarios', 'label' => 'Questionários', 'href' => '/fisio/questionarios',           'icon' => 'clipboard-list'],
                ['key' => 'fiscal',        'label' => 'Fila fiscal',   'href' => '/fisio/fiscal',                  'icon' => 'receipt'],
                ['key' => 'pesquisa',      'label' => 'Pesquisa',      'href' => '/fisio/pesquisa',                'icon' => 'flask-conical', 'perm' => 'fisio.pesquisa'],
                ['key' => 'relatorio',     'label' => 'Relatório da associação', 'href' => '/fisio/relatorio-associacao', 'icon' => 'chart-column', 'perm' => 'fisio.relatorio'],
                // Recepção: quem tem fisio.access também abre (US-FISIO-085, decisão [W] 2026-12-02 "tudo ligado").
                ['key' => 'recepcao',      'label' => 'Recepção',      'href' => '/fisio/recepcao',                'icon' => 'clipboard-check'],
                ['key' => 'configuracoes', 'label' => 'Configurações', 'href' => '/fisio/configuracoes/whatsapp',  'icon' => 'settings'],
            ];
            $ghosts = array_values(array_map(
                fn (array $a) => array_diff_key($a, ['perm' => true]),
                array_filter($abas, fn (array $a) => ! isset($a['perm']) || (bool) $usuario?->can($a['perm']))
            ));

            // Lote N1 (ADR 0462 · [W] 2026-12-02): Pacientes é o cadastro da SAÚDE, não uma aba do Fisio.
            // Até o lote N2 abria sempre a lista do Fisio; agora segue $href_pacientes (acima).
            $menu->url(url($href_pacientes), 'Pacientes', [
                'icon' => 'fa fa-id-card',
                'active' => $em_pacientes,
                'group' => 'saude',
            ]);

            // [W] 2026-12-02: rótulo 'Fisioterapia' na tela, na Equipe clínica, na ordem da linha de cuidado.
            $menu->url(url('/fisio'), 'Fisioterapia', [
                'icon' => 'fa fa-heartbeat',
                'active' => $segmento_ativo && ! $em_pacientes,
                // [W] 2026-12-01 (lote S1 · ADR 0462): Fisio sai de COMERCIAL e vai para o grupo
                // SAÚDE, ao lado da Linha de cuidado. Antes ([W] 2026-10-19) era 'comercial'.
                'group' => 'saude',
                'primary' => [
                    // Botão "Novo paciente" do protótipo: abre o formulário da lista (?novo=1).
                    'label' => 'Novo paciente',
                    'href' => '/fisio/pacientes?novo=1',
                    'shortcut' => 'N',
                    'acao' => 'criar',
                ],
                'ghosts' => $ghosts,
            ]);
        });
    }
}
