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
        'menu' => [
            ['rotulo' => 'Início', 'href' => '/associacoes/inicio', 'icone' => 'Home', 'prefixos' => ['/associacoes'], 'landing' => true],
            ['rotulo' => 'Associados', 'href' => '/associacoes/associadas', 'icone' => 'Users', 'prefixos' => ['/associacoes']],
            ['rotulo' => 'Saúde', 'href' => '/linha-cuidado', 'icone' => 'HeartPulse', 'prefixos' => ['/linha-cuidado']],
            ['rotulo' => 'Direitos', 'href' => null, 'icone' => 'Scale', 'prefixos' => ['/meus-direitos']],
            ['rotulo' => 'Jurídico', 'href' => null, 'icone' => 'Gavel', 'prefixos' => ['/juridico']],
            ['rotulo' => 'Captação', 'href' => '/captacao/projetos', 'icone' => 'HandCoins', 'prefixos' => ['/captacao']],
            ['rotulo' => 'Documentos', 'href' => '/associacoes/documentos', 'icone' => 'FolderOpen', 'prefixos' => ['/associacoes']],
            ['rotulo' => 'Financeiro', 'href' => '/associacoes/mensalidades', 'icone' => 'Wallet', 'prefixos' => ['/associacoes']],
        ],

        // Item do módulo que carrega as abas (ghosts) lidas pelo ModuleTabs nas telas da
        // associação. Vai ao shell escondido do sidebar (grupo `oculto`).
        'abas_de' => ['Associação', 'Associações'],

        // Primeiro trecho do endereço que fica FORA do espaço: Vendas, Fiscal, Estoque e Produção.
        // Aberto pelo endereço, volta para o início com um aviso. Agrupado só para leitura.
        'fora' => [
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
        ],
    ],
];
