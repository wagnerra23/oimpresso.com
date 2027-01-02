<?php

/*
|--------------------------------------------------------------------------
| Menu por ramo (ADR 0511)
|--------------------------------------------------------------------------
|
| Uma linha por lugar no menu; as telas do lugar são as abas. Quem monta é App\Services\Menu\MenuPorRamo.
|
| Nada aqui dá acesso. Uma tela só aparece quando o menu de hoje (AdminSidebarMenu + DataController dos
| módulos, já filtrado por pacote e permissão) publica o endereço dela. Para tela que o menu de hoje não
| publica, `junto` diz qual endereço publicado prova o módulo e `pede` repete a permissão da rota.
| O que o menu de hoje publica e não está listado aqui entra sozinho no mesmo lugar, em "Mais".
|
| Tela: ['Nome', '/endereco' ou null, ...]
|   fora   não é aba nem vai em Mais: a porta é dentro da própria tela do lugar. A busca acha, e o lugar fica marcado
|   mais   vai no botão Mais              dentro  segunda linha de abas (endereço null = abre a primeira)
|   antes  outros nomes para a busca (os do menu de hoje entram sozinhos)
|   busca  palavras que a pessoa digita e não estão no nome, da mais própria para a menos
|   abre_filha  o endereço da mãe abre uma das filhas: a segunda linha começa por elas, sem "Todas"
|   propria  nome da própria tela na segunda linha (sem ele, "Todas")
|   tambem  outros começos de endereço que são desta aba: a ficha que a tela abre e que mora em outro caminho
|   abre   onde a tela para depois do redirecionamento, para a barra marcar a aba certa
|   caminho  o mesmo endereço sem a consulta também a prova (as abas de uma tela só)
|   prova  endereço de hoje que a prova   junto   endereço publicado que prova o módulo (lista: qualquer um deles)
|   ou     endereço de hoje com o mesmo papel: vale quando o primeiro não existe na empresa e, quando existe,
|          não ganha outra aba (a busca acha o nome dele aqui). `ou_so`: `junto` e `pede` só dele, se o menu de hoje não o publica
|   pede   permissão a mais, para tela sem `prova` e para a que o menu de hoje mostra a quem a rota barra.
|          Lista em E; `a|b` = uma das duas permissões; `funcao:area.chave` = função ligada na empresa;
|          `chave:nome` = feature flag ligada para a empresa; `contas:todas` = vê todas as contas do Financeiro (US-FIN-102); `administrador` = administrador da empresa
| Grupo com `ramo` só aparece com esse número de telas que são só dele, e fica com as telas que divide com outro.
*/

return [
    'geral' => [
        'topo' => ['jana', 'visao_geral', 'atendimento'],
        'grupos' => [
            ['chave' => 'cadastro', 'nome' => 'Cadastro', 'icone' => 'book-open', 'cor' => 202, 'lugares' => ['clientes', 'produtos']],
            ['chave' => 'comercial', 'nome' => 'Comercial', 'icone' => 'shopping-cart', 'cor' => 55, 'lugares' => ['crm', 'vendas', 'pdv', 'orcamento']],
            // Como os outros ramos, logo abaixo do Comercial. Só tem o que sobra dos módulos de saúde (`sobras`).
            ['chave' => 'saude', 'nome' => 'Saúde', 'icone' => 'heart-pulse', 'cor' => 340, 'lugares' => []],
            ['chave' => 'oficina', 'nome' => 'Oficina', 'icone' => 'wrench', 'cor' => 8, 'lugares' => ['patio', 'os_da_oficina', 'agenda_da_oficina', 'veiculos', 'gestao_da_oficina'], 'ramo' => 1],
            ['chave' => 'loja', 'nome' => 'Loja', 'icone' => 'store', 'cor' => 30, 'lugares' => ['balcao', 'trocas', 'promocoes', 'metas_da_loja', 'loja_online', 'rede_de_lojas'], 'ramo' => 3],
            ['chave' => 'juridico', 'nome' => 'Jurídico', 'icone' => 'scale', 'cor' => 115, 'lugares' => ['casos', 'prazos', 'quesitos', 'gestao_do_escritorio'], 'ramo' => 1],
            ['chave' => 'servico', 'nome' => 'Serviço', 'icone' => 'life-buoy', 'cor' => 8, 'lugares' => ['chamados_do_servico', 'equipe'], 'ramo' => 1],
            ['chave' => 'restaurante', 'nome' => 'Restaurante', 'icone' => 'utensils', 'cor' => 30, 'lugares' => []],
            ['chave' => 'producao', 'nome' => 'Produção', 'icone' => 'factory', 'cor' => 8, 'lugares' => ['ordens_de_servico', 'producao', 'instalacao', 'pontos', 'fabricacao', 'assistencia']],
            ['chave' => 'financas', 'nome' => 'Finanças', 'icone' => 'wallet', 'cor' => 145, 'lugares' => ['caixa', 'financeiro', 'banco', 'cobranca_recorrente']],
            ['chave' => 'fiscal', 'nome' => 'Fiscal', 'icone' => 'file-text', 'cor' => 175, 'lugares' => ['fiscal']],
            ['chave' => 'estoque', 'nome' => 'Estoque', 'icone' => 'package', 'cor' => 315, 'lugares' => ['compras', 'colecao', 'movimentacoes', 'controle_do_estoque', 'patrimonio']],
            ['chave' => 'pessoas', 'nome' => 'RH', 'icone' => 'users', 'cor' => 88, 'lugares' => ['ponto', 'bater_ponto', 'pessoas_e_folha']],
            ['chave' => 'gestao', 'nome' => 'Gestão', 'icone' => 'chart-column', 'cor' => 275, 'lugares' => ['resultados', 'relatorios', 'base_de_conhecimento', 'planilhas']],
            ['chave' => 'rede', 'nome' => 'Associação', 'icone' => 'heart-handshake', 'cor' => 115, 'lugares' => []],
            ['chave' => 'sistema', 'nome' => 'Sistema', 'icone' => 'settings', 'cor' => 245, 'lugares' => ['usuarios', 'configuracoes', 'fluxos', 'auditoria', 'arquivos', 'chamados']],
            ['chave' => 'plataforma', 'nome' => 'Plataforma', 'icone' => 'layers', 'cor' => 245, 'lugares' => []],
        ],
        'conta' => [
            ['Assinatura', '/subscription'],
        ],
    ],

    // Espaço da empresa (config/espacos.php).
    'espacos' => [
        'clinica' => [
            'topo' => ['clinica_hoje'],
            'grupos' => [
                ['chave' => 'espaco_clinica', 'nome' => 'Clínica', 'icone' => 'stethoscope', 'cor' => 340, 'lugares' => ['clinica_pacientes', 'clinica_agenda', 'clinica_exercicios', 'clinica_equipe', 'clinica_gestao']],
            ],
            'conta' => [
                ['Dados da empresa', '/business/settings'],
                ['Usuários e permissões', '/users', 'pede' => ['user.view|user.create']],
                ['Segurança', '/seguranca'],
                ['Chamados', '/voz-do-cliente', 'busca' => ['suporte', 'ajuda', 'reclamação']],
            ],
        ],
        'associacao' => [
            'topo' => ['associacao_inicio'],
            'grupos' => [
                ['chave' => 'espaco', 'nome' => 'Associação', 'icone' => 'heart-handshake', 'cor' => 340, 'lugares' => ['associados', 'associacao_saude', 'direitos', 'captacao', 'associacao']],
            ],
            'conta' => [
                ['Dados da empresa', '/business/settings'],
                ['Usuários e permissões', '/users', 'pede' => ['user.view|user.create']],
                ['Segurança', '/seguranca'],
                ['Chamados', '/voz-do-cliente', 'busca' => ['suporte', 'ajuda', 'reclamação']],
            ],
        ],
    ],

    // Item do menu de hoje sem lugar aqui: começo do endereço (um ou dois trechos) => [grupo, ícone]. Dentro do grupo, a ordem é a desta
    // lista. Sem linha, vale o grupo do item, com o ícone dele, no fim; sem grupo, Sistema.
    'sobras' => [
        'clinica' => ['saude', 'stethoscope'], 'pacientes' => ['saude', 'user-round'], 'fisio' => ['saude', 'activity'],
        'linha-cuidado' => ['saude', 'route'], 'medicina' => ['saude', 'stethoscope'], 'psicologia' => ['saude', 'brain'],
        'nutricao' => ['saude', 'apple'], 'educacao-fisica' => ['saude', 'dumbbell'], 'servico-social' => ['saude', 'hand-heart'],
        'terapia-ocupacional' => ['saude', 'hand'], 'nucleo-paciente' => ['saude', 'inbox'], 'diagnostico-fibro' => ['saude', 'clipboard-check'],
        'associacoes' => ['rede', 'building-2'], 'captacao' => ['rede', 'hand-coins'], 'meus-direitos' => ['rede', 'scale'], 'juridico' => ['rede', 'briefcase'],
        'juridico/escritorio' => ['juridico', 'scale'],
        'modules' => ['restaurante', 'utensils'], 'bookings' => ['restaurante', 'calendar-days'],
        'expenses' => ['financas', 'receipt'], 'expense-categories' => ['financas', 'tags'], 'account' => ['financas', 'landmark'],
        'superadmin' => ['plataforma', 'shield-alert'], 'governance' => ['plataforma', 'shield-check'], 'forja' => ['plataforma', 'kanban'],
        'suporte' => ['plataforma', 'life-buoy'], 'connector' => ['plataforma', 'plug'], 'officeimpresso' => ['plataforma', 'monitor'],
        'cms' => ['plataforma', 'panels-top-left'], 'modulos' => ['plataforma', 'blocks'], 'backup' => ['plataforma', 'database-backup'],
    ],
    'grupo_do_modulo' => ['vender' => 'comercial', 'crm' => 'comercial', 'operar' => 'producao', 'office' => 'comercial', 'fin' => 'financas', 'rh' => 'pessoas', 'ia' => 'gestao'],

    // Tela antiga ou repetida => a atual. Só vai para a atual quem já abria a antiga e tem a atual no menu.
    // Fora da lista: as que já redirecionam sozinhas e a abertura de caixa (/cash-register/create), que tem conteúdo próprio.
    // Os manuais do Essenciais moram na /kb desde 2026-12-29 ([W]); criar, editar e ver o que não veio: ?classico=1.
    'antigas' => [
        '/account-types/create' => '/financeiro/contas-bancarias',
        '/account/account' => '/financeiro/contas-bancarias',
        '/account/account/create' => '/financeiro/contas-bancarias',
        '/atendimento' => '/atendimento/caixa-unificada',
        '/brands' => '/units?aba=marcas',
        '/brands/create' => '/units?aba=marcas',
        '/cash-register' => '/vendas/caixa',
        '/contacts' => '/cliente',
        '/contacts/create-page' => '/contacts/create',
        '/crm/contact-login/create' => '/crm/all-contacts-login',
        '/essentials' => '/essentials/todo',
        '/essentials/dashboard' => '/essentials/todo',
        '/essentials/knowledge-base' => '/kb',
        '/group-taxes/create' => '/tax-rates',
        '/nfe-brasil/manifestacao' => '/fiscal/dfe',
        '/payments/v2' => '/financeiro/unificado',
        '/ponto/react' => '/ponto',
        '/purchases' => '/compras',
        '/reports/gst-purchase-report' => '/reports/tax-report',
        '/reports/gst-sales-report' => '/reports/tax-report',
        '/reports/purchase-report' => '/reports/purchase-sell',
        '/reports/sale-report' => '/reports/product-sell-report',
        '/selling-price-group' => '/units?aba=grupos',
        '/selling-price-group/create' => '/units?aba=grupos',
        '/variation-templates' => '/units?aba=variacoes',
        '/variation-templates/create' => '/units?aba=variacoes',
        '/warranties' => '/units?aba=garantias',
        '/warranties/create' => '/units?aba=garantias',
        '/whatsapp/settings' => '/atendimento/canais',
    ],
    // Destino em React que recebe quem vem de dentro de outra tela em React sem recarregar a página: salvar a compra abre a lista.
    'antigas_em_react' => ['/compras'],

    'lugares' => [
        'jana' => ['nome' => 'Jana', 'icone' => 'sparkles', 'telas' => [
            ['Conversa', '/ia/unica', 'pede' => ['jana.access'], 'ou' => '/ia/conversa', 'busca' => ['conversas anteriores', 'assistente', 'ia']],
            // [W] 2026-12-31: com a lista de assuntos, a Conversa fica sozinha e a faixa some. Estas abrem pela busca e pelo endereço.
            ['Alertas', '/ia/alertas', 'pede' => ['jana.access'], 'fora' => true],
            ['Ações', '/ia/acoes', 'pede' => ['jana.access'], 'fora' => true],
            // [W] 2026-12-30: decisão é tarefa, e o resto é configuração. A porta é Tarefas e Ajustes, na Conversa.
            ['Decisões', '/forja/motor', 'fora' => true],
            ['Memória', '/ia/memoria', 'pede' => ['jana.access'], 'fora' => true],
            ['Metas', '/ia/metas', 'abre' => '/ia/unica?lado=metas', 'pede' => ['jana.access'], 'fora' => true],
            ['Conectar meu Claude', '/ia/conectar-claude', 'pede' => ['jana.access'], 'fora' => true],
            ['Jana Pro', '/ia/pro', 'junto' => '/ia/unica', 'pede' => ['jana.access'], 'fora' => true],
        ]],
        'visao_geral' => ['nome' => 'Visão geral', 'icone' => 'home', 'telas' => [
            ['Visão geral', '/home'],
            ['Calendário', '/calendar', 'junto' => '/home'],
            // [W] 2026-12-31: tarefa tem um lugar só no menu, as Tarefas da Jana. As telas do Essenciais saem das abas;
            // a busca acha, o Calendário abre a tarefa e o endereço continua.
            ['Lista de tarefas', '/essentials/todo', 'fora' => true, 'antes' => ['Tarefas', 'Tarefas e recados']],
            ['Lembretes', '/essentials/reminder', 'fora' => true],
            ['Mensagens', '/essentials/messages', 'pede' => ['essentials.view_message|essentials.create_message'], 'fora' => true, 'antes' => ['Recados']],
            ['Documentos', '/essentials/document', 'fora' => true],
        ]],
        'atendimento' => ['nome' => 'Atendimento', 'icone' => 'message-circle', 'telas' => [
            ['Conversas', '/atendimento/caixa-unificada', 'antes' => ['Caixa unificada'], 'busca' => ['mensagens', 'whatsapp', 'caixa de entrada']],
            // Três abas ([W] 2026-12-30): trabalho, análise e configuração não dividem a mesma linha.
            ['Relatórios', null, 'dentro' => [
                ['Painel', '/atendimento/painel', 'pede' => ['whatsapp.settings.manage'], 'busca' => ['fila', 'quem espera', 'equipe']],
                ['Métricas', '/atendimento/metricas'],
                ['Satisfação', '/atendimento/csat', 'antes' => ['CSAT']],
            ]],
            ['Configurar', null, 'dentro' => [
                ['Canais', '/atendimento/canais', 'pede' => ['whatsapp.settings.manage']],
                // As filas são uma gaveta da tela de Conversas: o endereço abre a tela com ela aberta.
                ['Filas', '/atendimento/caixa-unificada?filas=1', 'junto' => '/atendimento/caixa-unificada', 'pede' => ['whatsapp.settings.manage']],
                ['Modelos da Jana', '/atendimento/canais/jana-templates', 'pede' => ['whatsapp.settings.manage'], 'antes' => ['Templates']],
                ['Modelos do WhatsApp', '/whatsapp/templates', 'junto' => '/atendimento/caixa-unificada', 'pede' => ['whatsapp.templates.manage'], 'antes' => ['Templates HSM']],
                ['Macros', '/atendimento/macros', 'pede' => ['whatsapp.settings.manage']],
            ]],
            ['Assistente virtual', '/comunicacao-visual/robo'],
        ], 'acoes' => [
            ['Nova conversa', '/atendimento?new=1'],
        ]],
        'clientes' => ['nome' => 'Clientes', 'icone' => 'users', 'telas' => [
            ['Clientes', '/cliente', 'prova' => '/contacts?type=all', 'pede' => ['customer.view|customer.view_own'], 'tambem' => ['/contacts']],
            ['Grupos', '/customer-group', 'junto' => '/contacts?type=all', 'pede' => ['customer.view']],
            ['Mapa', '/contacts/map', 'junto' => '/contacts?type=all', 'pede' => ['customer.view']],
            ['Importar', '/contacts/import', 'junto' => '/contacts?type=all', 'pede' => ['customer.create'], 'mais' => true],
        ], 'acoes' => [
            ['Novo cliente', '/contacts/create', 'junto' => '/contacts?type=all', 'pede' => ['customer.create'], 'busca' => ['cadastrar cliente']],
        ]],
        'produtos' => ['nome' => 'Produtos', 'icone' => 'package', 'telas' => [
            ['Produtos', '/products', 'busca' => ['estoque'], 'tambem' => ['/opening-stock', '/vendas/saldo-nas-lojas']],
            ['Preços', '/update-product-price', 'busca' => ['tabela de preço', 'reajuste', 'aumentar preço']],
            ['Etiquetas', '/labels/show'],
            ['Etiquetas de roupa', '/vestuario/etiquetas'],
            ['Fotos das peças', '/loja/foto-da-peca'],
            ['Ajuda da IA', '/loja/ia'],
            ['Cadastros de apoio', '/units', 'abre_filha' => true, 'dentro' => [
                ['Variações', '/units?aba=variacoes', 'caminho' => true],
                ['Grupos de preço', '/units?aba=grupos', 'busca' => ['tabela de preço', 'atacado'], 'caminho' => true],
                ['Unidades', '/units?aba=unidades', 'caminho' => true],
                ['Categorias', '/units?aba=categorias', 'caminho' => true],
                ['Marcas', '/units?aba=marcas', 'caminho' => true],
                ['Garantias', '/units?aba=garantias', 'caminho' => true],
            ]],
            ['Importar produtos', '/import-products', 'mais' => true],
            ['Importar estoque inicial', '/import-opening-stock', 'mais' => true],
        ], 'acoes' => [
            ['Novo produto', '/products/create'],
        ]],
        'crm' => ['nome' => 'CRM', 'icone' => 'user-plus', 'telas' => [
            ['Painel', '/crm/dashboard'],
            ['Funil', '/crm/funil', 'tambem' => ['/crm/negocios']],
            ['Leads', '/crm/leads'],
            ['Acompanhamentos', '/crm/follow-ups'],
            ['Propostas', '/crm/proposals'],
            ['Campanhas', '/crm/campaigns'],
            ['Modelo de proposta', '/crm/proposal-template', 'mais' => true],
            ['Registro de chamadas', '/crm/call-log', 'mais' => true],
            ['Relatórios', '/crm/reports', 'mais' => true],
            ['Login de contatos', '/crm/all-contacts-login', 'mais' => true],
            ['Marketplace B2B', '/crm/b2b-marketplace', 'mais' => true],
            ['Pedido de ordem', '/crm/order-request', 'mais' => true],
            ['Fontes e estágios', '/taxonomies?type=source', 'mais' => true],
            ['Estágios de vida', '/taxonomies?type=life_stage', 'junto' => '/taxonomies?type=source', 'pede' => ['crm.access_life_stage'], 'mais' => true],
            ['Categorias de acompanhamento', '/taxonomies?type=followup_category', 'junto' => '/taxonomies?type=source', 'pede' => ['crm.access_life_stage'], 'mais' => true],
            ['Comissões de contatos', '/crm/commissions', 'junto' => '/crm/all-contacts-login', 'pede' => ['crm.access_contact_login'], 'mais' => true],
            ['Configurações', '/crm/settings', 'mais' => true],
        ], 'acoes' => [
            ['Novo lead', '/crm/leads/create'],
        ]],
        'vendas' => ['nome' => 'Vendas', 'icone' => 'shopping-cart', 'telas' => [
            ['Todas as vendas', '/sells', 'busca' => ['recibo', 'histórico de vendas', 'cancelar venda', 'segunda via', 'imprimir venda', 'imprimir', 'receber', 'fiado', 'venda a prazo']],
            ['Vendas do PDV', '/pos'],
            ['Orçamentos', '/sells/quotations'],
            ['Rascunhos', '/sells/drafts'],
            ['Pedidos', '/sales-order'],
            ['Devoluções', '/vendas/devolucoes', 'busca' => ['troca', 'trocar produto', 'devolver', 'estorno'], 'tambem' => ['/sell-return'], 'dentro' => [
                ['Envios ao fabricante', '/vendas/devolucoes/rma', 'junto' => '/vendas/devolucoes', 'pede' => ['access_sell_return']],
                ['Por causa', '/vendas/devolucoes/por-causa', 'junto' => '/vendas/devolucoes', 'pede' => ['access_sell_return']],
                ['Motivos e depósitos', '/vendas/devolucoes/configuracao', 'junto' => '/vendas/devolucoes', 'pede' => ['access_sell_return', 'business_settings.access']],
            ]],
            ['Remessas', '/shipments', 'busca' => ['entrega', 'frete'], 'mais' => true],
            ['Descontos', '/discount', 'busca' => ['promoção'], 'mais' => true],
            ['Consignações', '/vendas/consignacoes', 'busca' => ['consignado'], 'mais' => true],
            ['Condicionais', '/vendas/condicionais', 'mais' => true],
            ['Vendas recorrentes', '/sells/subscriptions', 'mais' => true],
            ['Pedidos dos marketplaces', '/marketplaces/pedidos', 'mais' => true],
            ['Catálogo QR', '/product-catalogue/catalogue-qr', 'mais' => true],
            ['WooCommerce', '/woocommerce', 'mais' => true],
            ['Log do WooCommerce', '/woocommerce/view-sync-log', 'junto' => '/woocommerce', 'mais' => true],
            ['Configuração do WooCommerce', '/woocommerce/api-settings', 'junto' => '/woocommerce', 'pede' => ['woocommerce.access_woocommerce_api_settings'], 'mais' => true],
            ['Importar vendas', '/import-sales', 'mais' => true],
        ], 'acoes' => [
            ['Nova venda', '/sells/create', 'busca' => ['vender', 'lançar venda']],
            ['Nova venda detalhada', '/sells/create-v3'],
            ['Novo orçamento', '/sells/create?status=quotation', 'caminho' => true],
            ['Novo rascunho', '/sells/create?status=draft', 'caminho' => true],
        ]],
        'pdv' => ['nome' => 'PDV', 'icone' => 'monitor', 'telas' => [
            ['Abrir o PDV', '/pos/create', 'busca' => ['vender', 'frente de caixa', 'venda rápida']],
        ]],
        'balcao' => ['nome' => 'Balcão', 'icone' => 'store', 'telas' => [
            ['Lista da vez', '/loja/lista-da-vez'],
            ['Atendimento', '/loja/atendimento'],
            ['Condicionais', '/vendas/condicionais'],
            ['Reservas e pedidos', '/loja/pedidos'],
            ['Ajuste e bainha', '/loja/ajustes'],
            ['Vale-presente', '/loja/vales-presente'],
            ['Compra da funcionária', '/loja/compra-da-funcionaria', 'mais' => true],
            ['Autoatendimento', '/loja/autoatendimento/painel', 'mais' => true],
        ]],
        'trocas' => ['nome' => 'Trocas e devoluções', 'icone' => 'refresh-ccw', 'telas' => [
            ['Devoluções', '/vendas/devolucoes', 'busca' => ['troca', 'trocar produto', 'devolver', 'estorno'], 'tambem' => ['/sell-return'], 'dentro' => [
                ['Envios ao fabricante', '/vendas/devolucoes/rma', 'junto' => '/vendas/devolucoes', 'pede' => ['access_sell_return']],
                ['Por causa', '/vendas/devolucoes/por-causa', 'junto' => '/vendas/devolucoes', 'pede' => ['access_sell_return']],
                ['Motivos e depósitos', '/vendas/devolucoes/configuracao', 'junto' => '/vendas/devolucoes', 'pede' => ['access_sell_return', 'business_settings.access']],
            ]],
            ['Troca de presente', '/vendas/troca-de-presente'],
            ['De outra loja', '/loja/troca-de-outra-loja'],
            ['Pelo correio', '/loja/devolucao-pelo-correio'],
        ]],
        'promocoes' => ['nome' => 'Promoções e fidelidade', 'icone' => 'badge-percent', 'telas' => [
            ['Leve e pague e cupons', '/descontos/loja', 'busca' => ['promoção', 'cupom']],
            ['Descontos', '/discount'],
            ['Remarcação', '/vestuario/remarcacao', 'propria' => 'Remarcar agora', 'busca' => ['liquidação', 'promoção'], 'dentro' => [
                ['Programada', '/loja/remarcacao-programada'],
            ]],
            ['Fidelidade', '/loja/fidelidade'],
            ['Clientes para chamar', '/loja/campanhas'],
            ['Preço por quantidade', '/loja/preco-por-quantidade', 'mais' => true],
        ]],
        'metas_da_loja' => ['nome' => 'Metas da loja', 'icone' => 'goal', 'telas' => [
            ['Resumo', '/loja/resumo'],
            ['Metas do mês', '/loja/metas'],
            ['Mais vendidas', '/loja/mais-vendidas'],
            ['Coleção', '/loja/colecao'],
            ['Entradas e conversão', '/loja/entradas'],
            ['Vendas divididas', '/loja/vendas-divididas', 'mais' => true],
            ['Fora do padrão', '/loja/fora-do-padrao', 'mais' => true],
        ]],
        'loja_online' => ['nome' => 'Loja online', 'icone' => 'globe', 'telas' => [
            ['Separação', '/loja/separacao'],
            ['Estoque na internet', '/loja/canais'],
            ['Pedidos da internet', '/marketplaces/pedidos', 'busca' => ['marketplace']],
            ['Repasses', '/loja/repasses'],
            ['Catálogo QR', '/product-catalogue/catalogue-qr'],
            ['WooCommerce', '/woocommerce'],
            ['Log do WooCommerce', '/woocommerce/view-sync-log', 'junto' => '/woocommerce', 'mais' => true],
            ['Configuração do WooCommerce', '/woocommerce/api-settings', 'junto' => '/woocommerce', 'pede' => ['woocommerce.access_woocommerce_api_settings'], 'mais' => true],
        ]],
        'rede_de_lojas' => ['nome' => 'Rede de lojas', 'icone' => 'network', 'telas' => [
            ['Comparar lojas', '/loja/comparar'],
            ['Acerto entre lojas', '/loja/acerto-entre-lojas'],
            ['Grupos de lojas', '/loja/grupos'],
            ['Franquias', '/loja/franquias'],
        ]],
        'patio' => ['nome' => 'Pátio', 'icone' => 'columns-3', 'telas' => [
            ['Pátio', '/oficina-auto/ordens-servico/board', 'pede' => ['oficinaauto.service_order.view']],
        ]],
        'os_da_oficina' => ['nome' => 'Ordens de serviço', 'icone' => 'clipboard-list', 'telas' => [
            ['Ordens', '/oficina-auto/ordens-servico', 'pede' => ['oficinaauto.service_order.view'], 'busca' => ['ordem de serviço']],
            ['Aprovações', '/oficina-auto/aprovacoes', 'pede' => ['oficinaauto.service_order.view']],
        ], 'acoes' => [
            ['Nova OS', '/oficina-auto/ordens-servico/create', 'pede' => ['oficinaauto.service_order.create'], 'busca' => ['ordem de serviço']],
        ]],
        'agenda_da_oficina' => ['nome' => 'Agenda', 'icone' => 'calendar-days', 'telas' => [
            ['Agenda', '/oficina-auto/agenda', 'pede' => ['oficinaauto.service_order.view']],
        ]],
        'veiculos' => ['nome' => 'Veículos', 'icone' => 'car', 'telas' => [
            ['Veículos', '/oficina-auto/veiculos', 'pede' => ['oficinaauto.vehicle.view'], 'busca' => ['placa', 'carro']],
        ], 'acoes' => [
            ['Novo veículo', '/oficina-auto/veiculos/create', 'junto' => '/oficina-auto/veiculos', 'pede' => ['oficinaauto.vehicle.create']],
        ]],
        'gestao_da_oficina' => ['nome' => 'Gestão da oficina', 'icone' => 'gauge', 'telas' => [
            ['Gestão', '/oficina-auto/gestao', 'antes' => ['Números da oficina', 'Equipe', 'Peças', 'Frota', 'Serviços prontos', 'Automação']],
        ]],
        'casos' => ['nome' => 'Casos', 'icone' => 'briefcase', 'telas' => [
            ['Casos', '/juridico/escritorio', 'busca' => ['processo', 'ação judicial', 'cliente do escritório']],
        ], 'acoes' => [
            ['Novo caso', '/juridico/escritorio?novo=1', 'caminho' => true, 'busca' => ['abrir caso', 'novo processo']],
        ]],
        'prazos' => ['nome' => 'Prazos', 'icone' => 'alarm-clock', 'telas' => [
            ['Prazos', '/juridico/escritorio/prazos'],
        ]],
        'quesitos' => ['nome' => 'Quesitos', 'icone' => 'list-ordered', 'telas' => [
            ['Quesitos', '/juridico/escritorio/quesitos'],
        ]],
        'gestao_do_escritorio' => ['nome' => 'Gestão do escritório', 'icone' => 'gauge', 'telas' => [
            ['Painel', '/juridico/escritorio/gestao'],
            ['Quadro', '/juridico/escritorio/gestao/quadro', 'junto' => '/juridico/escritorio/gestao'],
            ['Publicações', '/juridico/escritorio/gestao/publicacoes', 'junto' => '/juridico/escritorio/gestao'],
            ['Pré-cadastros', '/juridico/escritorio/gestao/pre-cadastros', 'junto' => '/juridico/escritorio/gestao', 'pede' => ['funcao:juridico.pre_cadastro']],
            ['Dinheiro', '/juridico/escritorio/gestao/dinheiro', 'junto' => '/juridico/escritorio/gestao', 'pede' => ['juridico.gestor', 'funcao:juridico.honorarios', 'contas:todas']],
            ['Equipe', '/juridico/escritorio/gestao/equipe', 'junto' => '/juridico/escritorio/gestao', 'pede' => ['juridico.gestor']],
            ['Cadastros', '/juridico/escritorio/gestao/cadastros', 'junto' => '/juridico/escritorio/gestao', 'pede' => ['juridico.gestor'], 'mais' => true],
            ['Equipe e acessos', '/juridico/escritorio/equipe', 'mais' => true],
            ['Plano e cobrança', '/juridico/escritorio/plano', 'mais' => true],
            ['Auditoria', '/juridico/escritorio/auditoria', 'mais' => true],
            ['Funções', '/juridico/escritorio/gestao/funcoes', 'junto' => '/juridico/escritorio/gestao', 'pede' => ['juridico.gestor'], 'mais' => true],
        ]],
        'chamados_do_servico' => ['nome' => 'Chamados', 'icone' => 'life-buoy', 'telas' => [
            ['Chamados', '/voz-do-cliente', 'busca' => ['suporte', 'ajuda', 'reclamação']],
        ]],
        'equipe' => ['nome' => 'Equipe', 'icone' => 'kanban', 'telas' => [
            ['Lista', '/forja/trabalho'],
            ['Quadro', '/forja/trabalho?visao=quadro'],
            ['Planejamento', '/forja/roadmap-gantt'],
            ['Entregas', '/forja/changelog'],
            // A mesa da equipe (ADR 0509): a porta é o botão "Aprovar" no alto das telas da Equipe.
            ['Aprovar', '/forja/aprovacoes', 'junto' => '/forja/trabalho', 'pede' => ['jana.mcp.usage.all'], 'fora' => true, 'antes' => ['Aprovações']],
        ]],
        'orcamento' => ['nome' => 'Orçamento por m²', 'icone' => 'calculator', 'telas' => [
            ['Orçamento por m²', '/comunicacao-visual', 'busca' => ['calcular preço', 'banner', 'adesivo', 'faixa', 'lona', 'placa']],
            ['Materiais e acabamentos', '/comunicacao-visual/materiais'],
        ]],
        'ordens_de_servico' => ['nome' => 'Ordens de serviço', 'icone' => 'clipboard-list', 'telas' => [
            ['Atenção do dia', '/comunicacao-visual/atencao'],
            ['Ordens', '/comunicacao-visual/ordens', 'busca' => ['ordem de serviço']],
            ['Terceirizados', '/comunicacao-visual/terceirizados'],
            ['Painel', '/comunicacao-visual/painel'],
        ]],
        'instalacao' => ['nome' => 'Instalação', 'icone' => 'map-pin', 'telas' => [
            ['Agenda', '/comunicacao-visual/agenda'],
            ['Visitas', '/comunicacao-visual/visitas'],
            ['Dia da equipe', '/comunicacao-visual/dia'],
        ]],
        'pontos' => ['nome' => 'Pontos e manutenção', 'icone' => 'wrench', 'telas' => [
            ['Pontos instalados', '/comunicacao-visual/pontos'],
            ['Manutenção', '/comunicacao-visual/manutencao'],
            ['Rede de lojas', '/comunicacao-visual/rede'],
            ['Frota', '/comunicacao-visual/frota'],
        ]],
        'producao' => ['nome' => 'Produção', 'icone' => 'layout-dashboard', 'telas' => [
            ['Painel', '/producao/painel'],
            ['Quadro', '/producao/quadro'],
            ['Linha do tempo', '/producao/linha'],
            ['Pessoas', '/producao/pessoas'],
            ['Tarefas', '/producao/tarefas'],
            ['Apontamento', '/producao/apontamento'],
            ['Todas as ordens', '/producao/ordens'],
            ['Lucro por OS', '/producao/relatorios/lucro-por-os'],
            ['Roteiros', '/producao/roteiros', 'mais' => true],
            ['Postos e cadastros', '/producao/postos', 'mais' => true],
        ]],
        'fabricacao' => ['nome' => 'Fabricação', 'icone' => 'factory', 'telas' => [
            ['Ordens de produção', '/manufacturing/production'],
            ['Receitas', '/manufacturing/recipe'],
            ['Insumos', '/manufacturing/insumos'],
            ['Controle', '/suprimentos/fabricacao'],
            ['Relatório', '/manufacturing/report'],
            ['Configurações', '/manufacturing/settings'],
        ], 'acoes' => [
            ['Nova ordem de produção', '/manufacturing/production/create'],
        ]],
        'assistencia' => ['nome' => 'Assistência técnica', 'icone' => 'wrench', 'telas' => [
            ['Painel', '/repair/dashboard'],
            ['Bancada', '/repair/producao-oficina'],
            ['Folhas de OS', '/repair/job-sheet', 'busca' => ['ordem de serviço']],
            ['Reparos', '/repair/repair'],
            ['Status', '/repair/status'],
            ['Modelos', '/repair/device-models'],
            ['Configurações', '/repair/repair-settings', 'mais' => true],
        ], 'acoes' => [
            ['Nova OS', '/pos/create?sub_type=repair', 'pede' => ['sell.create|repair.create'], 'busca' => ['ordem de serviço']],
        ]],
        'caixa' => ['nome' => 'Caixa', 'icone' => 'wallet', 'telas' => [
            // O fechamento é do turno; sem o Caixa do turno no menu da pessoa, a marca fica no Caixa do dia, que tem o resto de /cash-register.
            ['Caixa do turno', '/financeiro/caixa', 'busca' => ['fechar o caixa', 'abrir caixa', 'sangria', 'suprimento', 'troco'], 'tambem' => ['/cash-register/register-details', '/cash-register/close-register']],
            ['Caixa do dia', '/vendas/caixa', 'busca' => ['fechar caixa', 'abrir caixa', 'troco', 'dinheiro do dia'], 'junto' => '/sells', 'pede' => ['direct_sell.view|view_own_sell_only|view_commission_agent_sell'], 'tambem' => ['/cash-register']],
            ['Fechamento do dia', '/loja/fechamento'],
        ]],
        'financeiro' => ['nome' => 'Financeiro', 'icone' => 'circle-dollar-sign', 'telas' => [
            ['Lançamentos', '/financeiro/unificado', 'busca' => ['despesa', 'receber', 'pagar', 'contas a pagar', 'contas a receber', 'receita', 'título']],
            ['Cobrança', '/financeiro/cobranca', 'busca' => ['boleto', 'pix', 'inadimplente', 'crediário', 'fiado', 'carnê']],
            ['Despesas', '/expenses', 'junto' => '/financeiro/unificado', 'pede' => ['all_expense.access|view_own_expense', 'chave:useV2FinanceiroDespesas']],
            ['Relatórios', null, 'dentro' => [
                ['Fluxo de caixa', '/financeiro/fluxo'],
                ['DRE', '/financeiro/dre', 'busca' => ['balanço', 'balancete', 'resultado']],
                ['Resumo do período', '/financeiro/relatorios'],
            ]],
            ['Impostos e obrigações', '/financeiro/impostos'],
            ['Contabilidade', '/financeiro/exportacao-contabil'],
            ['Rotinas', '/financeiro/rotinas'],
            ['Plano de contas', '/financeiro/plano-contas', 'mais' => true],
            ['Categorias', '/financeiro/categorias', 'mais' => true],
            ['Categorias de despesa', '/expense-categories', 'junto' => '/financeiro/unificado', 'pede' => ['expense.add|expense.edit', 'chave:useV2FinanceiroDespesas'], 'mais' => true],
            ['Meios de recebimento', '/settings/payment-gateways', 'busca' => ['cartão', 'gateway', 'pix', 'boleto'], 'pede' => ['business_settings.access'], 'mais' => true],
            ['Contador', '/financeiro/configuracoes/contador', 'mais' => true],
            ['Conferir cobranças', '/forja/motor/conferencia', 'mais' => true],
        ], 'acoes' => [
            ['Novo lançamento', '/financeiro/unificado/novo'],
        ]],
        'banco' => ['nome' => 'Banco', 'icone' => 'landmark', 'telas' => [
            ['Extrato', '/financeiro/extrato'],
            ['Conciliação', '/financeiro/conciliacao'],
            ['Contas bancárias', '/financeiro/contas-bancarias', 'busca' => ['conta', 'conta corrente', 'boleto'], 'tambem' => ['/account']],
        ]],
        'cobranca_recorrente' => ['nome' => 'Cobrança recorrente', 'icone' => 'repeat', 'telas' => [
            ['Assinaturas', '/recurring-billing'],
            ['Faturas', '/recurring-billing/faturas', 'pede' => ['recurringbilling.invoices.view'], 'busca' => ['mensalidade', 'boleto']],
            ['Contratos', '/recurring-billing/contratos'],
            ['Planos', '/recurring-billing/planos'],
            ['Configurações', '/recurring-billing/configuracoes', 'pede' => ['recurringbilling.configuracoes.manage']],
        ], 'acoes' => [
            ['Nova assinatura', '/recurring-billing?new=1'],
        ]],
        'fiscal' => ['nome' => 'Fiscal', 'icone' => 'file-text', 'telas' => [
            // Quatro assuntos, e as telas de cada um na segunda linha ([W] 2027-01-01). `busca` no assunto vale quando só uma tela dele está ligada.
            ['Notas emitidas', '/fiscal', 'propria' => 'Todas', 'busca' => ['notas fiscais', 'painel fiscal'], 'dentro' => [
                ['NF-e e NFC-e', '/fiscal/nfe', 'busca' => ['emitir nota', 'nota fiscal', 'cancelar nota', 'carta de correção', 'cupom']],
                ['NFS-e', '/fiscal/nfse', 'busca' => ['nota de serviço', 'emitir nota'], 'tambem' => ['/nfse']],
                ['MDF-e e CT-e', '/fiscal/transporte'],
                ['A transmitir', '/fiscal/rascunhos'],
                ['Eventos', '/fiscal/eventos'],
            ]],
            // A tela tem as duas abas pelo endereço (`?tab=`); sem a consulta ela abre na primeira.
            ['Notas recebidas', '/fiscal/dfe', 'propria' => 'Aguardando ciência', 'busca' => ['xml', 'manifestação'], 'dentro' => [
                ['Histórico', '/fiscal/dfe?tab=historico', 'caminho' => true],
            ]],
            ['Fechamento do mês', null, 'busca' => ['sped', 'livros'], 'dentro' => [
                ['SPED e livros', '/fiscal/sped'],
                ['Apuração do DAS', '/fiscal/das'],
            ]],
            ['Configuração', null, 'busca' => ['tributação', 'certificado'], 'dentro' => [
                ['Tributação', '/nfe-brasil/tributacao', 'busca' => ['ncm', 'cfop', 'cst', 'icms', 'alíquota']],
                ['Certificado e regime', '/fiscal/config', 'busca' => ['certificado digital', 'a1']],
                ['Séries', '/fiscal/config?tab=series', 'caminho' => true],
                ['Ambiente', '/fiscal/config?tab=ambiente', 'caminho' => true, 'busca' => ['homologação', 'produção']],
                ['Opções do SPED', '/fiscal/config?tab=sped', 'caminho' => true],
            ]],
        ], 'acoes' => [
            ['Emitir NFS-e', '/nfse/emitir', 'junto' => '/fiscal/nfse', 'pede' => ['nfse.emit'], 'busca' => ['emitir nota']],
        ]],
        'compras' => ['nome' => 'Compras', 'icone' => 'shopping-bag', 'telas' => [
            // Quem tem a permissão antiga de compras e não a do módulo novo só abre a lista antiga, que o menu de hoje esconde dele.
            ['Compras', '/compras', 'ou' => '/purchases', 'ou_so' => ['junto' => ['/purchases/create', '/purchase-return'], 'pede' => ['purchase.view|view_own_purchase']], 'busca' => ['nota de compra', 'entrada de mercadoria'], 'tambem' => ['/purchases']],
            ['Pedidos', '/purchase-order'],
            ['Requisições', '/purchase-requisition'],
            ['Cotações', '/compras/cotacoes'],
            ['Devoluções', '/purchase-return', 'pede' => ['purchase.view|purchase.create']],
            ['Fornecedores', '/cliente?type=supplier', 'junto' => '/contacts?type=all', 'pede' => ['supplier.view|supplier.view_own'], 'busca' => ['fornecedor'], 'tambem' => ['/contacts']],
            ['Entrada pelo XML', '/loja/entrada-xml'],
            ['Qualidade no recebimento', '/loja/qualidade'],
            ['Controles', '/suprimentos/compras'],
            ['Importar fornecedores', '/contacts/import', 'junto' => '/contacts?type=all', 'pede' => ['supplier.create'], 'mais' => true],
        ], 'acoes' => [
            ['Nova compra', '/purchases/create', 'pede' => ['purchase.create'], 'busca' => ['lançar compra', 'comprar', 'entrada de mercadoria']],
            ['Novo fornecedor', '/contacts/create?type=supplier', 'junto' => '/contacts?type=all', 'pede' => ['supplier.create'], 'busca' => ['cadastrar fornecedor']],
        ]],
        'colecao' => ['nome' => 'Compra da coleção', 'icone' => 'calendar-range', 'telas' => [
            ['Verba da coleção', '/loja/orcamento', 'busca' => ['orçamento de compra']],
            ['Previsão', '/loja/previsao'],
            ['Tendências', '/loja/tendencias'],
            ['Packs', '/loja/packs'],
            ['Dividir a compra', '/loja/distribuir-compra'],
            ['Confecção e facção', '/loja/faccao'],
            ['Consignado do fornecedor', '/loja/consignados', 'mais' => true],
            ['Alçada da compra', '/loja/alcada-da-compra', 'mais' => true],
        ]],
        'movimentacoes' => ['nome' => 'Movimentações', 'icone' => 'arrow-left-right', 'telas' => [
            ['Transferências', '/stock-transfers'],
            ['Receber', '/loja/receber-transferencias'],
            ['Repor o salão', '/loja/salao'],
            ['Notas de transferência', '/loja/notas-de-transferencia', 'mais' => true],
            ['Ajustes', '/stock-adjustments', 'busca' => ['acerto de estoque', 'perda', 'quebra', 'inventário']],
            ['Contagem', '/estoque/contagens', 'busca' => ['inventário', 'balanço de estoque', 'contar estoque']],
            ['Remanejar', '/loja/colecao?aba=remanejar'],
            ['Mínimo e máximo', '/loja/minimo-maximo'],
        ], 'acoes' => [
            ['Nova transferência', '/stock-transfers/create'],
            ['Novo ajuste', '/stock-adjustments/create'],
        ]],
        'controle_do_estoque' => ['nome' => 'Controle do estoque', 'icone' => 'boxes', 'telas' => [
            ['Consultas', '/estoque/consultas', 'busca' => ['estoque', 'saldo em estoque', 'lote']],
            ['Depósito', '/suprimentos/deposito'],
            ['Planejamento', '/suprimentos/planejamento'],
            ['Custos', '/suprimentos/custos'],
        ]],
        'patrimonio' => ['nome' => 'Patrimônio', 'icone' => 'archive', 'telas' => [
            ['Painel', '/asset/dashboard'],
            ['Bens', '/asset/assets', 'pede' => ['asset.view']],
            ['Alocações', '/asset/allocation'],
            ['Manutenções', '/asset/asset-maintenance', 'pede' => ['asset.view_all_maintenance|asset.view_own_maintenance']],
            ['Vida do bem', '/asset/vida'],
            ['Categorias', '/taxonomies?type=asset', 'junto' => '/asset/assets', 'pede' => ['only_admin'], 'mais' => true],
            ['Configurações', '/asset/settings', 'pede' => ['administrador'], 'mais' => true],
            ['Auditoria', '/auditoria?subject_type=Modules%5CAssetManagement%5CEntities%5CAsset', 'mais' => true],
        ]],
        'ponto' => ['nome' => 'Ponto', 'icone' => 'clock', 'telas' => [
            ['Painel', '/ponto'],
            ['Espelho', '/ponto/espelho'],
            ['Aprovações', '/ponto/aprovacoes'],
            ['Intercorrências', '/ponto/intercorrencias'],
            ['Banco de horas', '/ponto/banco-horas'],
            ['Fechamento', '/ponto/fechamento'],
            ['Escalas', '/ponto/escalas'],
            ['Colaboradores', '/ponto/colaboradores', 'mais' => true],
            ['Conformidade', '/ponto/conformidade', 'mais' => true],
            ['Importações', '/ponto/importacoes', 'mais' => true],
            ['Relatórios', '/ponto/relatorios', 'mais' => true],
            ['Configurações', '/ponto/configuracoes', 'mais' => true],
        ]],
        'bater_ponto' => ['nome' => 'Bater ponto', 'icone' => 'timer', 'telas' => [
            ['Bater ponto', '/ponto/mobile'],
        ]],
        'pessoas_e_folha' => ['nome' => 'Pessoas e folha', 'icone' => 'users-round', 'telas' => [
            ['Painel', '/hrm/dashboard'],
            ['Férias e folgas', '/hrm/leave', 'busca' => ['licença', 'atestado', 'folga'], 'pede' => ['essentials.crud_all_leave|essentials.crud_own_leave']],
            ['Folha', '/hrm/payroll', 'busca' => ['salário', 'holerite', 'pagamento de funcionário']],
            ['Metas de venda', '/hrm/sales-target', 'pede' => ['essentials.access_sales_target']],
            ['Feriados', '/hrm/holiday'],
            ['Tipos de folga', '/hrm/leave-type', 'pede' => ['essentials.crud_leave_type'], 'mais' => true],
            ['Departamentos', '/taxonomies?type=hrm_department', 'mais' => true],
            ['Cargos', '/taxonomies?type=hrm_designation', 'mais' => true],
            ['Configurações', '/hrm/settings', 'pede' => ['administrador'], 'mais' => true],
        ]],
        'resultados' => ['nome' => 'Metas e resultados', 'icone' => 'target', 'telas' => [
            ['Painel', '/gestao/painel', 'busca' => ['indicadores']],
            ['Metas', '/gestao/metas'],
            ['Comissão', '/gestao/comissao'],
            ['Pessoas', '/gestao/pessoas'],
            ['Lucro por cliente', '/gestao/lucro-por-cliente'],
            ['Horas por cliente', '/gestao/horas'],
            ['Resumo para o contador', '/gestao/folha'],
        ]],
        'relatorios' => ['nome' => 'Relatórios', 'icone' => 'chart-column', 'telas' => [
            ['Financeiro', null, 'dentro' => [
                ['Lucro e perda', '/reports/profit-loss', 'busca' => ['lucro', 'resultado']],
                ['Lucro bruto', '/reports/get-profit?tela=nova', 'junto' => '/reports/profit-loss', 'pede' => ['profit_loss_report.view']],
                ['Despesas', '/reports/expense-report'],
                ['Registro do caixa', '/reports/register-report'],
                ['Pagamentos de compras', '/reports/purchase-payment-report'],
                ['Pagamentos de vendas', '/reports/sell-payment-report'],
            ]],
            ['Comercial', null, 'dentro' => [
                ['Compras e vendas', '/reports/purchase-sell'],
                ['Clientes e fornecedores', '/reports/customer-supplier'],
                ['Grupos de clientes', '/reports/customer-group'],
                ['Mais vendidos', '/reports/trending-products'],
                ['Itens', '/reports/items-report'],
                ['Compras por produto', '/reports/product-purchase-report'],
                ['Vendas por produto', '/reports/product-sell-report', 'tambem' => ['/reports/product-sell-report-with-purchase', '/reports/product-sell-grouped-report', '/reports/product-sell-grouped-by']],
                ['Vendedores', '/reports/sales-representative-report', 'busca' => ['vendas por vendedor', 'comissão']],
                ['Mesas', '/reports/table-report'],
                ['Atendentes', '/reports/service-staff-report', 'tambem' => ['/reports/service-staff-line-orders']],
            ]],
            ['Estoque', null, 'dentro' => [
                ['Saldo', '/reports/stock-report', 'busca' => ['posição de estoque', 'estoque']],
                ['Validade', '/reports/stock-expiry'],
                ['Lotes', '/reports/lot-report', 'busca' => ['número de série']],
                ['Ajustes', '/reports/stock-adjustment-report'],
            ]],
            ['Fiscal', '/reports/tax-report'],
        ]],
        'base_de_conhecimento' => ['nome' => 'Base de Conhecimento', 'icone' => 'book-open', 'telas' => [
            ['Artigos', '/kb', 'busca' => ['manuais', 'artigos do Essenciais']],
        ]],
        'planilhas' => ['nome' => 'Planilhas', 'icone' => 'table', 'telas' => [
            ['Planilhas', '/spreadsheet/sheets'],
        ]],
        'usuarios' => ['nome' => 'Usuários', 'icone' => 'user-cog', 'telas' => [
            ['Usuários', '/users', 'busca' => ['funcionário', 'vendedor', 'senha', 'permissão'], 'pede' => ['user.view|user.create']],
            ['Funções e permissões', '/roles', 'busca' => ['perfil de acesso', 'cargo']],
            ['Comissionados', '/sales-commission-agents', 'busca' => ['comissão', 'representante']],
            ['Segurança', '/seguranca', 'busca' => ['dois fatores', 'bloqueio de acesso', 'histórico de entradas']],
        ], 'acoes' => [
            ['Novo usuário', '/users/create', 'pede' => ['user.create']],
        ]],
        'configuracoes' => ['nome' => 'Configurações', 'icone' => 'settings', 'telas' => [
            ['Empresa', '/business/settings', 'busca' => ['logo', 'logotipo', 'cnpj', 'dados da empresa', 'lote']],
            ['Lojas', '/business-location', 'busca' => ['filial', 'loja', 'endereço']],
            ['Regras da loja', '/loja/regras'],
            ['Notas e recibos', '/invoice-schemes', 'tambem' => ['/invoice-layouts'], 'busca' => ['modelo de recibo', 'cupom', 'numeração']],
            ['Avisos', '/notification-templates', 'busca' => ['modelo de mensagem', 'email para o cliente']],
            ['Impressoras', '/printers', 'busca' => ['imprimir']],
            ['Código de barras', '/barcodes', 'mais' => true],
            ['Tipos de serviço', '/types-of-service', 'mais' => true],
            ['Funções da gestão', '/gestao/funcoes', 'mais' => true],
        ]],
        'fluxos' => ['nome' => 'Fluxos e regras', 'icone' => 'workflow', 'telas' => [
            ['Fluxos e regras', '/fluxos'],
        ]],
        'auditoria' => ['nome' => 'Auditoria', 'icone' => 'shield-check', 'telas' => [
            ['Auditoria', '/auditoria'],
            ['Registro de atividade', '/reports/activity-log'],
        ]],
        'arquivos' => ['nome' => 'Arquivos', 'icone' => 'folder', 'telas' => [
            ['Arquivos', '/arquivos'],
        ]],
        'chamados' => ['nome' => 'Chamados', 'icone' => 'life-buoy', 'telas' => [
            ['Chamados', '/voz-do-cliente', 'busca' => ['suporte', 'ajuda', 'reclamação']],
        ]],
        'clinica_hoje' => ['nome' => 'Hoje', 'icone' => 'home', 'telas' => [
            ['Hoje', '/clinica'],
        ]],
        'clinica_pacientes' => ['nome' => 'Pacientes', 'icone' => 'users', 'telas' => [
            ['Pacientes', '/clinica/pacientes'],
            ['Fisioterapia', '/fisio/pacientes'],
            ['Linha de cuidado', '/linha-cuidado'],
            ['Históricos recebidos', '/nucleo-paciente/recebimentos'],
        ]],
        'clinica_agenda' => ['nome' => 'Agenda', 'icone' => 'calendar-days', 'telas' => [
            ['Consultas', '/clinica/consultas'],
            ['Fisioterapia', '/fisio/agenda'],
            ['Recepção', '/fisio/recepcao'],
        ]],
        'clinica_exercicios' => ['nome' => 'Exercícios', 'icone' => 'dumbbell', 'telas' => [
            ['Biblioteca', '/fisio/biblioteca'],
            ['Protocolos', '/fisio/protocolos'],
            ['Questionários', '/fisio/questionarios'],
        ]],
        'clinica_equipe' => ['nome' => 'Equipe', 'icone' => 'users-round', 'telas' => [
            ['Equipe', '/clinica/equipe'],
            ['Profissionais convidados', '/linha-cuidado/profissionais'],
        ]],
        'clinica_gestao' => ['nome' => 'Gestão', 'icone' => 'chart-column', 'telas' => [
            ['Números', '/clinica/gestao'],
            ['Dia', '/clinica/gestao/dia', 'junto' => '/clinica', 'pede' => ['clinica.agenda']],
            ['Fila e retorno', '/clinica/gestao/fila', 'junto' => '/clinica', 'pede' => ['clinica.agenda']],
            ['Dinheiro', '/clinica/gestao/dinheiro', 'junto' => '/clinica', 'pede' => ['clinica.financeiro', 'contas:todas']],
            ['Convênios', '/clinica/gestao/convenios', 'junto' => '/clinica', 'pede' => ['clinica.financeiro', 'funcao:clinica.convenios']],
            ['Fisioterapia', null, 'dentro' => [
                ['Painel', '/fisio'],
                ['Pacotes e trocas', '/fisio/gestao', 'junto' => '/fisio', 'pede' => ['fisio.access']],
                ['Documentos do dia', '/fisio/fiscal'],
                ['Pesquisa', '/fisio/pesquisa'],
                ['Relatório da associação', '/fisio/relatorio-associacao'],
            ]],
            ['Material', '/clinica/gestao/materiais', 'junto' => '/clinica', 'pede' => ['clinica.agenda', 'funcao:clinica.materiais'], 'mais' => true],
            ['Lote recolhido', '/clinica/gestao/lotes', 'junto' => '/clinica', 'pede' => ['clinica.lote.bloquear', 'funcao:clinica.lote_recolhido'], 'mais' => true],
            ['Controlados', '/clinica/gestao/controlados', 'junto' => '/clinica', 'pede' => ['clinica.controlados', 'funcao:clinica.controlados'], 'mais' => true],
            ['Vacinas', '/clinica/gestao/vacinas', 'junto' => '/clinica', 'pede' => ['clinica.vacinas', 'funcao:clinica.vacinas'], 'mais' => true],
            ['Cadastros', '/clinica/gestao/cadastros', 'junto' => '/clinica/gestao', 'mais' => true],
            ['Privacidade', '/clinica/gestao/privacidade', 'junto' => '/clinica/gestao', 'mais' => true],
            ['Ajustes da fisioterapia', null, 'mais' => true, 'dentro' => [
                ['WhatsApp', '/fisio/configuracoes/whatsapp'],
                ['Agendamento pelo app', '/fisio/configuracoes/agendamento', 'junto' => '/fisio/configuracoes/whatsapp'],
                ['Primeira configuração', '/fisio/onboarding', 'junto' => '/fisio/configuracoes/whatsapp'],
            ]],
            ['Funções', '/clinica/gestao/funcoes', 'junto' => '/clinica/gestao', 'mais' => true],
        ]],
        'associacao_inicio' => ['nome' => 'Início', 'icone' => 'home', 'telas' => [
            ['Início', '/associacoes/inicio'],
        ]],
        'associados' => ['nome' => 'Associados', 'icone' => 'users', 'telas' => [
            ['Associados', '/associacoes/associadas'],
            ['Mensalidades', '/associacoes/mensalidades'],
            ['Lembretes', '/associacoes/mensalidades/lembretes'],
            ['Para o associado', '/associacoes/para-o-associado'],
            ['Importar', '/associacoes/associados/importar', 'mais' => true],
        ]],
        'associacao_saude' => ['nome' => 'Saúde', 'icone' => 'heart-pulse', 'telas' => [
            ['Linha de cuidado', '/linha-cuidado'],
            ['Profissionais', '/linha-cuidado/profissionais'],
        ]],
        'direitos' => ['nome' => 'Direitos', 'icone' => 'scale', 'telas' => [
            ['Dossiês', '/meus-direitos'],
            ['Simulador', '/meus-direitos/simulador'],
            ['Guia de direitos', '/meus-direitos/guia'],
            ['Casos', '/juridico', 'busca' => ['processo']],
            ['Autorizações', '/juridico/autorizacoes', 'mais' => true],
            ['Relatório', '/juridico/relatorio', 'mais' => true],
        ]],
        'captacao' => ['nome' => 'Captação', 'icone' => 'hand-coins', 'telas' => [
            ['Projetos', '/captacao/projetos'],
            ['Fontes', '/captacao/fontes'],
            ['Emendas', '/captacao/emendas'],
            ['Aportes', '/captacao/aportes'],
            ['Prestação de contas', '/captacao/prestacao'],
            ['Resultados', '/captacao/gestao', 'mais' => true],
            ['Funções', '/captacao/gestao/funcoes', 'junto' => '/captacao/gestao', 'pede' => ['captacao.editar'], 'mais' => true],
        ]],
        'associacao' => ['nome' => 'Associação', 'icone' => 'building-2', 'telas' => [
            ['Painel', '/associacoes'],
            ['Atividades', '/associacoes/atividades'],
            ['Assembleias', '/associacoes/assembleias'],
            ['Documentos e diretoria', '/associacoes/documentos', 'propria' => 'Documentos', 'dentro' => [
                ['Processos', '/associacoes/processos', 'junto' => '/associacoes/documentos'],
            ]],
            ['Relatórios', '/associacoes/relatorios'],
            ['Gestão', '/associacoes/gestao'],
            ['Dossiê', '/associacoes/dossie', 'mais' => true],
            ['Termo de dados', '/associacoes/contrato-operador', 'junto' => '/associacoes/documentos', 'mais' => true],
        ]],
    ],
];
