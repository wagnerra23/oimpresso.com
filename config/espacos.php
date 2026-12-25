<?php

/*
|--------------------------------------------------------------------------
| Espaço por tipo de empresa (ADR 0475 · PR U1)
|--------------------------------------------------------------------------
|
| Um "espaço" é o recorte do sistema que um TIPO de empresa enxerga: o menu, a tela de início e
| as áreas que ficam fora. Quem decide se uma empresa está num espaço é a CONFIGURAÇÃO — o pacote
| que o administrador da plataforma marca no Superadmin (`pacote`) ou o detector do módulo dono
| (`detector`) — nunca um `if` de empresa no código (memory/proibicoes.md).
|
| Empresa fora de todo espaço segue com o menu completo de sempre. Nada aqui apaga dado: área
| fora do espaço só não aparece no menu e, se aberta pelo endereço, volta para o início.
|
| Cada item do `menu` só aparece se o módulo dono já o mostraria (pacote + permissão do próprio
| módulo): o construtor do menu procura no menu do módulo um endereço que comece por um dos
| `prefixos`. Assim menu, rota e tela continuam com a mesma regra de quem pode ver.
*/

// Primeiro trecho do endereço que fica FORA de um espaço: Vendas, Fiscal, Estoque e Produção.
// Aberto pelo endereço, volta para o início do espaço com um aviso. Agrupado só para leitura.
// Os dois espaços (associação e clínica) deixam de fora o mesmo ERP (PR U2: uma lista só).
$foraDoErp = [
    'vendas' => [
        'sells', 'sell-return', 'pos', 'sales-order', 'get-sales-orders', 'edit-sales-orders', 'quote',
        'proposals', 'propostas-preco', 'import-sales', 'revert-sale-import', 'vendas', 'sales-commission-agents',
        'sales-target', 'selling-price-group', 'discount', 'invoice-schemes', 'invoice-layouts', 'contact-sells',
        'reports', 'report', 'cash-register', 'home',
    ],
    'fiscal' => ['fiscal', 'nfe', 'nfebrasil', 'nfe-brasil', 'empresa-fiscal', 'impostos', 'tax-rates', 'group-taxes'],
    'estoque' => [
        'products', 'purchases', 'purchase-order', 'purchase-return', 'purchase-requisition', 'stock-adjustments',
        'stock-transfers', 'opening-stock', 'import-opening-stock', 'import-products', 'labels', 'barcodes',
        'variation-templates', 'units', 'brands', 'warranties', 'estoque',
    ],
    'producao' => ['producao', 'production', 'manufacturing', 'producao-oficina'],
    // PR U2 (refutação r2): as listas e buscas de contatos do ERP devolvem celular inteiro e endereço de
    // todo contato a qualquer usuário logado. No espaço, pessoa se acha pela busca do espaço (fonte do
    // módulo dono, com o portão dele); estas rotas respondem 404, também por XHR/JSON.
    // Seguimento (refutação r3): /check-mobile ("celular já cadastrado?") devolvia nomes por sufixo do
    // número — também fica fora do espaço.
    'contatos' => ['contacts', 'cliente', 'customer-group', 'get-contact-due', 'ledger-discount', 'check-mobile'],
];

return [
    'associacao' => [
        'rotulo' => 'Associação',

        // Flag do pacote no Superadmin (declarada pelo Modules/Associacoes em superadmin_package).
        'pacote' => 'espaco_associacao',

        // Também vale para a empresa de uma associação filiada a uma federação (ADR 0464):
        // pergunta ao módulo dono, que só devolve sim/não.
        'detector' => [\Modules\Associacoes\Services\AssociacoesAcesso::class, 'ehEmpresaDeAssociacao'],

        // Tela de início do espaço: substitui a visão geral de vendas (/home).
        'inicio' => '/associacoes/inicio',

        // Grupo do sidebar (Sidebar.tsx · SIDEBAR_GROUPS key `espaco`).
        'grupo' => 'espaco',

        // Ordem do menu = ordem desta lista. `prefixos`: endereços do menu do módulo dono que
        // provam que o usuário pode ver o item; `sempre` dispensa a prova (tela do próprio espaço,
        // já protegida pelo pacote + permissão do Associacoes).
        // PR U2 (padrão "Navegação e usabilidade para todos"): no máximo 6 itens. Documentos, diretoria e
        // Mensalidades moram em "Associação" (as abas do módulo); o Jurídico entra por "Direitos"
        // quando a pessoa só tem o Jurídico, e sempre pela aba Jurídico da ficha única.
        // `permissao` (opcional): além da prova do módulo, o usuário precisa de UMA dessas permissões.
        'menu' => [
            ['rotulo' => 'Início', 'href' => '/associacoes/inicio', 'icone' => 'Home', 'prefixos' => ['/associacoes'], 'landing' => true],
            ['rotulo' => 'Associados', 'href' => '/associacoes/associadas', 'icone' => 'Users', 'prefixos' => ['/associacoes']],
            ['rotulo' => 'Saúde', 'href' => '/linha-cuidado', 'icone' => 'HeartPulse', 'prefixos' => ['/linha-cuidado']],
            ['rotulo' => 'Direitos', 'href' => null, 'icone' => 'Scale', 'prefixos' => ['/meus-direitos', '/juridico']],
            ['rotulo' => 'Captação', 'href' => '/captacao/projetos', 'icone' => 'HandCoins', 'prefixos' => ['/captacao']],
            ['rotulo' => 'Associação', 'href' => '/associacoes/documentos', 'icone' => 'Building2', 'prefixos' => ['/associacoes']],
        ],

        // Item do módulo que carrega as abas (ghosts) lidas pelo ModuleTabs nas telas da
        // associação. Vai ao shell escondido do sidebar (grupo `oculto`).
        'abas_de' => ['Associação', 'Associações'],

        'fora' => $foraDoErp,
    ],

    /*
     * Clínica do profissional (PR U2 · ADR 0474 · ADR 0475): a empresa que nasceu pelo cadastro
     * "Sou profissional" ou pelo convite do paciente. O módulo dono (Clinica) responde se a empresa
     * é uma clínica — tem a ficha em `clinica_clinicas` —, sem `if` de empresa no código.
     *
     * O menu muda pelo NÍVEL da pessoa (`permissao`): a Recepção vê Agenda, nunca dado clínico;
     * Equipe só o Responsável técnico. "Mensagens" e "Financeiro" do padrão ficam de fora até existirem
     * (nenhum item que leve a tela vazia de ferramenta); o financeiro "em breve" aparece no Hoje, só
     * para quem tem `clinica.financeiro`.
     */
    'clinica' => [
        'rotulo' => 'Clínica',
        'pacote' => '',
        'detector' => [\Modules\Clinica\Services\ClinicaAcesso::class, 'ehClinica'],
        'inicio' => '/clinica',
        'grupo' => 'espaco_clinica',
        'menu' => [
            ['rotulo' => 'Hoje', 'href' => '/clinica', 'icone' => 'Home', 'prefixos' => ['/clinica'], 'landing' => true],
            ['rotulo' => 'Pacientes', 'href' => '/clinica/pacientes', 'icone' => 'Users', 'prefixos' => ['/clinica'], 'permissao' => ['clinica.pacientes.ver']],
            ['rotulo' => 'Agenda', 'href' => '/clinica/consultas', 'icone' => 'CalendarDays', 'prefixos' => ['/clinica'], 'permissao' => ['clinica.agenda']],
            ['rotulo' => 'Equipe', 'href' => '/clinica/equipe', 'icone' => 'UsersRound', 'prefixos' => ['/clinica'], 'permissao' => ['clinica.equipe']],
            ['rotulo' => 'Gestão', 'href' => '/clinica/gestao', 'icone' => 'ChartColumn', 'prefixos' => ['/clinica'], 'permissao' => ['clinica.gestao', 'clinica.equipe']],
            // Só o administrador tem Segurança no menu do sistema; é ele que prova o item aqui.
            ['rotulo' => 'Segurança', 'href' => '/seguranca', 'icone' => 'ShieldCheck', 'prefixos' => ['/seguranca']],
        ],
        'abas_de' => [],
        'fora' => $foraDoErp,
    ],
];
