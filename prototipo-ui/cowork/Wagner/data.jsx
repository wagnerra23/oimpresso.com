// ────────────────────────────────────────────────────────────────────
// MOCK DATA — Empresas, Menu (espelho AppShell), Conversas, Tarefas
// ────────────────────────────────────────────────────────────────────

const COMPANIES = [
  { id: "oi",  name: "Oimpresso Matriz", initials: "OI", grad: "av-2" },
  { id: "wr",  name: "WR Comunicação",    initials: "WR", grad: "av-1" },
  { id: "gv",  name: "Gráfica Vértice",   initials: "GV", grad: "av-3" },
];

// ─── MENU (espelho fiel do AppShell.tsx atual) ───
// Mesma ordem, labels e ícones que o sidebar.blade.php do sistema atual.
// Backend devolve isso via shell.menu (LegacyMenuAdapter).
// ─── MENU completo — 36 módulos do repo wagnerra23/oimpresso.com@main ───
// Auditoria: AUDITORIA_MODULOS.md. Cada item.id casa com a chave em MIGRATION_INFO (app.jsx).
const MENU = [
  // ── Shortcuts de topo (não-grupos) — IA · Visão geral · Atendimento (ordem do vivo) ──
  // "Jana" = tela única (jana-unica-page.jsx): junta a Jana em abas e o Gerente. [W] 2026-12-14
  { id: "jana-unica", icon: "bot", label: "Jana",        shortcut: true },
  { id: "dash-legacy", icon: "chart", label: "Visão geral", shortcut: true },
  { id: "inbox",    icon: "inbox", label: "Atendimento", shortcut: true },

  // ── 8 grupos canon (ADR 0180 / Sidebar.tsx v3) em ordem fixa ──
  { group: "CADASTRO", items: [
    { id: "clientes",      icon: "clients", label: "Clientes" },
    { id: "produtos",      icon: "product", label: "Produtos", ghosts: [
      { id: "prod-lista",     icon: "list",    label: "Todos os produtos" },
      { id: "prod-novo",      icon: "plus",    label: "Novo produto" },
      { id: "prod-historico", icon: "clock",   label: "Histórico de estoque" },
      { id: "prod-precos",    icon: "cash",    label: "Preços por grupo" },
      { id: "prod-massa",     icon: "pencil",  label: "Edição em massa" },
      { id: "prod-analises",  icon: "chart",   label: "Análises do catálogo" },
      { id: "prod-etiquetas", icon: "print",   label: "Imprimir etiquetas" },
      { id: "prod-atualizar-preco", icon: "cash", label: "Atualizar preço" },
      { id: "prod-importar",  icon: "upload",  label: "Importar produtos" },
      { id: "prod-cadastros", icon: "grid",    label: "Cadastros de apoio" },
    ]},
  ]},
  { group: "COMERCIAL", items: [
    { id: "crm",         icon: "clients", label: "CRM", ghosts: [
      { id: "crm-leads",       icon: "clients", label: "Leads" },
      { id: "crm-followups",   icon: "clock",   label: "Acompanhamentos" },
      { id: "crm-campanhas",   icon: "send",    label: "Campanhas" },
      { id: "crm-logins",      icon: "users",   label: "Login de contatos" },
      { id: "crm-comissoes",   icon: "cash",    label: "Comissões" },
      { id: "crm-chamadas",    icon: "phone",   label: "Registro de chamadas" },
      { id: "crm-relatorios",  icon: "chart",   label: "Relatórios do CRM" },
      { id: "crm-modelo",      icon: "quote",   label: "Modelo de proposta" },
      { id: "crm-propostas",   icon: "quote",   label: "Propostas" },
      { id: "crm-marketplace", icon: "plug",    label: "Marketplace B2B" },
      { id: "crm-pedidos",     icon: "orders",  label: "Pedido de ordem" },
      { id: "crm-taxonomias",  icon: "folder",  label: "Fontes e estágios" },
      { id: "crm-config",      icon: "cog",     label: "Configurações do CRM" },
      { id: "crm-portal",      icon: "globe",   label: "Portal do contato" },
      { id: "crm-segmentos",   icon: "users",   label: "Segmentos de clientes" },
      { id: "crm-nps",         icon: "chart",   label: "NPS e captura de lead" },
    ]},
    // [W] 2026-12-21 revisão de usabilidade: a tarefa do balcão (PDV, ~50 por dia na ROTA LIVRE) vem
    // primeiro; "POS" vira "PDV". Os canais de venda (catálogo QR, loja e marketplaces) ficam juntos
    // no fim. "Portal Consulta OS" saiu: é a página pública que o cliente abre pelo link, sem login,
    // e segue em "ver como o cliente vê" na Assistência técnica (PUBLICAS no app.jsx).
    // "Assinaturas" daqui é a fatura recorrente do PDV (recurring_invoice), outro motor que a
    // Cobrança Recorrente; vira "Vendas recorrentes" para não ter dois "Assinaturas".
    { id: "vendas",      icon: "cash",    label: "Vendas", ghosts: [
      { id: "venda-pdv",         icon: "cash",   label: "PDV" },
      { id: "venda-nova",        icon: "plus",   label: "Adicionar venda" },
      { id: "venda-todas",       icon: "list",   label: "Todas as vendas" },
      { id: "venda-cotacoes",    icon: "quote",  label: "Orçamentos" },
      { id: "venda-pedidos",     icon: "orders", label: "Pedido de venda" },
      { id: "venda-pos",         icon: "cash",   label: "Vendas do PDV" },
      { id: "venda-nova-producao", icon: "plus", label: "Nova venda (produção atual)" },
      { id: "venda-nova-cotacao", icon: "plus",  label: "Adicionar cotação" },
      { id: "venda-nova-rascunho", icon: "plus", label: "Adicionar rascunho" },
      { id: "venda-rascunhos",   icon: "quote",  label: "Lista de rascunhos" },
      { id: "venda-devolucoes",  icon: "list",   label: "Devoluções" },
      { id: "venda-devolver",    icon: "list",   label: "Devolver venda" },
      { id: "venda-remessas",    icon: "truck",  label: "Remessas" },
      { id: "venda-descontos",   icon: "cash",   label: "Descontos" },
      { id: "venda-assinaturas", icon: "clock",  label: "Vendas recorrentes" },
      { id: "venda-margem",      icon: "percent", label: "Margem da venda" },
      { id: "venda-pagamento-maquininha", icon: "cash", label: "Pagamento: maquininha e offline" },
      { id: "venda-importar",    icon: "upload", label: "Importação de vendas" },
      { id: "catalogo-qr", icon: "grid",  label: "Catálogo QR" },
      { id: "woocommerce", icon: "plug",  label: "WooCommerce" },
      { id: "marketplaces-pedidos", icon: "orders", label: "Pedidos dos marketplaces" },
    ]},
    // Vestuário (Modules/Vestuario · group 'vender' no vivo, order 35) — entry top-level, ghost Etiquetas
    { id: "vestuario",   icon: "product", label: "Vestuário", ghosts: [
      { id: "vest-etiquetas", icon: "print", label: "Etiquetas" },
      { id: "vest-remarcacao", icon: "percent", label: "Remarcação por coleção" },
    ]},
  ]},
  // SAÚDE logo após COMERCIAL (ADR 0462, [W] 2026-12-01 lote S1; Sidebar.tsx SIDEBAR_GROUPS key 'saude').
  // No vivo o grupo só aparece com item visível: Pacientes, Linha de cuidado, Equipe clínica e as
  // profissões dependem do pacote de cada módulo. Esta empresa de exemplo tem só a Fisio.
  // ASSOCIAÇÃO (key 'rede') e JURÍDICO também existem no vivo, só com os pacotes de associação e
  // de escritório; o protótipo não desenha uma empresa com eles, então não entram aqui.
  { group: "SAÚDE", items: [
    // Fisio (Modules/Fisio · grupo SAÚDE no vivo desde 2026-12-01, ADR 0462; só para a empresa com o módulo no pacote). As telas são
    // as do canvas Prescreve Pro (prototipos/fisio/); a ordem segue a ADR 0437 §3.3. O canvas não desenha
    // a lista de pacientes, por isso ela não entra aqui. As outras telas ficam no seletor da página.
    { id: "fisio",       icon: "users",   label: "Fisio", ghosts: [
      { id: "fisio-prescrever",  icon: "doc",   label: "Prescrever" },
      { id: "fisio-biblioteca",  icon: "book",  label: "Biblioteca" },
      { id: "fisio-agenda",      icon: "clock", label: "Agenda" },
      { id: "fisio-protocolos",  icon: "list",  label: "Protocolos" },
      { id: "fisio-tele",        icon: "phone", label: "Teleconsulta" },
      { id: "fisio-financeiro",  icon: "cash",  label: "Financeiro" },
      // [W] 2026-11-06: telas com rota e permissão que faltavam no menu (vivo: PR #10528).
      { id: "fisio-fiscal",      icon: "receipt", label: "Fila fiscal" },
      { id: "fisio-agendamento", icon: "clock", label: "Agendamento online" },
      { id: "fisio-whatsapp",    icon: "chat",  label: "WhatsApp" },
      { id: "fisio-onboarding",  icon: "check", label: "Primeira configuração" },
      { id: "fisio-p-hoje",      icon: "globe", label: "Portal do paciente" },
    ]},
  ]},
  { group: "FINANÇAS", items: [
    // [W] 2026-12-21: volta a ser só "Caixa" (revê o "Caixa do PDV" de 2026-12-10, ADR 0494):
    // há cliente de retaguarda que também usa o caixa, como a oficina mecânica, e não tem PDV.
    { id: "venda-caixa", icon: "cash", label: "Caixa" },
    // [W] 2026-12-10: Cobrança virou aba do Financeiro; Banco ganhou entrada própria.
    { id: "financeiro", icon: "cash",    label: "Financeiro", ghosts: [
      { id: "cobranca",    icon: "receipt", label: "Cobrança" },
      { id: "fin-conferir", icon: "shield", label: "A conferir" },
      { id: "fin-despesas", icon: "receipt", label: "Despesas" },
      { id: "fin-fluxo",   icon: "chart",  label: "Fluxo de caixa" },
      { id: "fin-dre",     icon: "doc",    label: "DRE" },
      { id: "fin-impostos", icon: "receipt", label: "Impostos e obrigações" },
      // Contas a receber/pagar aqui são as telas do legado (transaction_payment). A tarefa do dia
      // é a lente "A receber"/"A pagar" do próprio Financeiro, a 1 clique: não sobem de lugar.
      { id: "fin-receber",  icon: "cash",    label: "Contas a receber" },
      { id: "fin-pagar",    icon: "cash",    label: "Contas a pagar" },
      { id: "fin-dda",       icon: "receipt", label: "Boletos DDA e pagamento" },
      { id: "fin-cc-orcado", icon: "chart",  label: "Centro de custo e orçado" },
      { id: "fin-contabil",  icon: "book",   label: "Contabilidade" },
      { id: "fin-pcontas", icon: "folder", label: "Plano de contas" },
      { id: "fin-categorias", icon: "folder", label: "Categorias de despesa" },
      { id: "payment-gateways", icon: "shield", label: "Gateways de Pagamento" },
    ]},
    { id: "fin-extrato", icon: "list", label: "Banco", ghosts: [
      { id: "fin-concil",  icon: "doc",     label: "Conciliação" },
      { id: "fin-bancos",  icon: "cash",    label: "Contas bancárias" },
      { id: "fin-extrato-ofx", icon: "upload", label: "Importar extrato (OFX)" },
    ]},
    // Cobrança Recorrente — hub JÁ é a lista de assinaturas; ghosts = só Planos/Faturas/Config.
    { id: "recurring",  icon: "refresh", label: "Cobrança Recorrente", ghosts: [
      { id: "rb-planos",  icon: "folder",  label: "Planos" },
      { id: "rb-faturas", icon: "receipt", label: "Faturas" },
      { id: "rb-reajustes", icon: "chart", label: "Reajustes" },
      { id: "rb-config",  icon: "cog",     label: "Configurações" },
    ]},
  ]},
  { group: "FISCAL", items: [
    // Cockpit unificado (Modules/Fiscal @main): hub /fiscal + 6 sub-páginas
    { id: "fiscal", icon: "receipt", label: "Fiscal", ghosts: [
      { id: "fiscal-nfe",     icon: "receipt", label: "NF-e · NFC-e" },
      { id: "fiscal-nfse",    icon: "doc",     label: "NFS-e" },
      { id: "fiscal-transporte", icon: "truck", label: "MDF-e · CT-e" },
      { id: "fiscal-eventos", icon: "refresh", label: "Eventos" },
      { id: "fiscal-dfe",     icon: "archive", label: "Manifesto DF-e" },
      { id: "fiscal-config",  icon: "shield",  label: "Certificado e configuração" },
      { id: "fiscal-tributacao", icon: "percent", label: "Tributação" },
      { id: "fiscal-sped",    icon: "grid",    label: "SPED e livros" },
      { id: "fiscal-das",     icon: "calc",    label: "Apuração do DAS" },
    ]},
  ]},
  // No vivo também aparecem Reservas, Cozinha e Pedidos (restaurante) aqui, só para a empresa que
  // tem o módulo no pacote. O protótipo desenha uma empresa sem eles. (A Fisio fica em SAÚDE.)
  { group: "PRODUÇÃO", items: [
    // Produção (comunicação visual) — OS como projeto. Entra 1º: é a visão do PCP sobre as OS abaixo.
    // [W] 2026-12-31: um lugar só, com a OS no centro. A porta é o Quadro; o Painel segue na rota `pcv`.
    { id: "pcv-quadro", icon: "layers", label: "Produção", ghosts: [
      { id: "pcv-calendario",  icon: "clock",  label: "Calendário" },
      { id: "pcv-pessoas",     icon: "users",  label: "Pessoas" },
      { id: "pcv-tarefas",     icon: "list",   label: "Tarefas" },
      { id: "pcv",             icon: "layers", label: "Painel" },
      { id: "pcv-linha",       icon: "clock",  label: "Linha do tempo" },
      { id: "pcv-custo",       icon: "calc",   label: "Custo real × orçado" },
      { id: "pcv-instalacao",  icon: "truck",  label: "Instalação" },
      { id: "pcv-apontamento", icon: "phone",  label: "Apontamento" },
      { id: "pcv-roteiros",    icon: "list",   label: "Roteiros" },
      { id: "pcv-postos",      icon: "wrench", label: "Postos e cadastros" },
    ]},
    { id: "os",     icon: "orders", label: "Ordens de Serviço" },
    { id: "entregas", icon: "car",  label: "Entregas e instalação" },
    // [W] 2026-12-21 revisão de usabilidade: tudo que é OS no mesmo grupo. Oficina Auto (OS de
    // veículo) saiu de COMERCIAL; Fabricação (receita/ficha técnica e ordem de produção) saiu de CADASTRO.
    { id: "oficinaauto", icon: "car",     label: "Oficina Auto", ghosts: [
      { id: "ofi-ordens",     icon: "orders", label: "Ordens de serviço" },
      { id: "ofi-aprovacoes", icon: "check",  label: "Aprovações" },
      { id: "ofi-agenda",     icon: "clock",  label: "Agenda" },
      { id: "ofi-veiculos",   icon: "car",    label: "Veículos" },
      { id: "ofi-revisoes",   icon: "wrench", label: "Revisões" },
    ]},
    // Comunicação Visual (Modules/ComunicacaoVisual · group 'producao' no vivo, order 55)
    { id: "cv",     icon: "print",  label: "Comunicação Visual" },
    // [W] 2026-11-06: sidebar e abas do topo mostram a MESMA lista. Rótulos da barra `MP.Tabs` do
    // `repair-page.jsx` ("Áreas da assistência técnica"), que é a lista do vivo (PR #10550).
    { id: "repair", icon: "wrench", label: "Assistência técnica", ghosts: [
      { id: "rep-producao", icon: "grid",    label: "Bancada" },
      { id: "rep-folhas",   icon: "orders",  label: "Folhas de OS" },
      { id: "rep-reparos",  icon: "cash",    label: "Reparos" },
      { id: "rep-status",   icon: "list",    label: "Status" },
      { id: "rep-modelos",  icon: "product", label: "Modelos" },
      { id: "rep-portal",   icon: "globe",   label: "Portal do cliente" },
      { id: "rep-config",   icon: "cog",     label: "Configurações" },
    ]},
    { id: "manufacturing", icon: "factory", label: "Fabricação", ghosts: [
      { id: "mfg-producao",  icon: "orders", label: "Ordens de produção" },
      { id: "mfg-relatorio", icon: "chart",  label: "Relatório de produção" },
      { id: "mfg-config",    icon: "cog",    label: "Configurações" },
    ]},
  ]},
  { group: "ESTOQUE", items: [
    { id: "compras", icon: "archive", label: "Compras", ghosts: [
      { id: "cmp-pedidos",     icon: "orders", label: "Pedidos de compra" },
      { id: "cmp-requisicoes", icon: "doc",    label: "Requisições de compra" },
      { id: "cmp-cotacoes",    icon: "scale",  label: "Cotações" },
      { id: "cmp-devolucoes",  icon: "truck",  label: "Devoluções de compra" },
      { id: "cmp-grade",       icon: "grid",   label: "Grade matrix (tam × cor)" },
      { id: "cmp-reposicao",   icon: "chart",  label: "Reposição e curva ABC" },
      { id: "cmp-entrada-xml", icon: "upload", label: "Entrada por XML" },
      { id: "cmp-nova",        icon: "plus",   label: "Nova compra" },
    ]},
    { id: "estoque", icon: "refresh", label: "Movimentações", ghosts: [
      { id: "est-ajustes",            icon: "list",  label: "Ajustes de estoque" },
      { id: "est-ajuste-novo",        icon: "plus",  label: "Novo ajuste" },
      { id: "est-transferencias",     icon: "truck", label: "Transferências" },
      { id: "est-transferencia-nova", icon: "plus",  label: "Nova transferência" },
      { id: "est-vencimentos",        icon: "clock", label: "Vencimentos" },
      { id: "est-contagem",           icon: "check", label: "Contagem cíclica" },
      { id: "prod-importar-estoque", icon: "archive", label: "Importar estoque inicial" },
    ]},
    { id: "assets",  icon: "archive", label: "Patrimônio", ghosts: [
      { id: "pat-bens",       icon: "grid",    label: "Bens" },
      { id: "pat-alocacoes",  icon: "user",    label: "Alocações" },
      { id: "pat-manutencao", icon: "wrench",  label: "Manutenções" },
      { id: "pat-config",     icon: "cog",     label: "Configurações" },
    ]},
  ]},
  { group: "RH", items: [
    { id: "ponto",   icon: "user",    label: "Ponto" },
    { id: "hrm",     icon: "users",   label: "HRM", ghosts: [
      { id: "hrm-licencas", icon: "doc",     label: "Licenças" },
      { id: "hrm-folha",    icon: "cash",    label: "Folha de pagamento" },
      { id: "hrm-feriados", icon: "clock",   label: "Feriados" },
      { id: "hrm-metas",    icon: "chart",   label: "Metas de venda" },
      { id: "hrm-departamentos", icon: "users", label: "Departamentos" },
      { id: "hrm-cargos",   icon: "users",   label: "Cargos" },
      { id: "hrm-config",   icon: "cog",     label: "Configurações" },
    ]},
    { id: "essenciais", icon: "check", label: "Essenciais", ghosts: [
      { id: "ess-documentos", icon: "folder", label: "Documentos" },
      { id: "ess-memorandos", icon: "doc",    label: "Memorandos" },
      { id: "ess-lembretes",  icon: "clock",  label: "Lembretes" },
      { id: "ess-mensagens",  icon: "chat",   label: "Mensagens" },
      { id: "ess-kb",         icon: "book",   label: "Base de conhecimento" },
      { id: "ess-config",     icon: "cog",    label: "Configurações" },
    ]},
  ]},
  // [W] 2026-12-21 revisão de usabilidade: GESTÃO junta o que se consulta no dia a dia
  // (relatórios, planilhas, base de conhecimento). SISTEMA fica com a administração.
  { group: "GESTÃO", items: [
    { id: "relatorios",  icon: "chart", label: "Relatórios", ghosts: [
      { id: "rel-financeiro", icon: "cash",    label: "Financeiro" },
      { id: "rel-comercial",  icon: "chart",   label: "Comercial" },
      { id: "rel-estoque",    icon: "archive", label: "Estoque" },
      { id: "rel-fiscal",     icon: "receipt", label: "Fiscal" },
      { id: "relatorio-montavel", icon: "chart", label: "Montar relatório" },
    ]},
    { id: "kb",          icon: "book",  label: "Base de Conhecimento" },
    { id: "planilhas",   icon: "grid",  label: "Planilhas", ghosts: [
      { id: "planilha-nova", icon: "plus", label: "Criar planilha" },
    ]},
  ]},
  { group: "SISTEMA", items: [
    { id: "auditoria",   icon: "audit", label: "Auditoria" },
    { id: "fluxos",      icon: "cog",   label: "Fluxos e regras" },
    // Chamados: item da PLATAFORMA (abaixo). Quem só tria os da própria empresa o vê aqui em SISTEMA.
    // Modo Suporte: [W] 2026-12-21 "não quero suporte" — saiu do menu. A rota "suporte" segue no app.jsx.
    { id: "usuarios",    icon: "user",  label: "Usuários", ghosts: [
      { id: "funcoes",       icon: "shield", label: "Funções e permissões" },
      { id: "comissionados", icon: "cash",   label: "Comissionados" },
      { id: "comissoes",     icon: "chart",  label: "Apuração de comissão" },
    ]},
    { id: "prefs",       icon: "cog",   label: "Preferências" },
    // Grupo "Configurações" — os 11 itens do AdminSidebarMenu.php, na mesma ordem (a própria
    // Configuração da empresa é o item pai). Reservas, Cozinha e Pedidos ficam nas abas de Mesas.
    // Canais de atendimento fica aqui até o protótipo ter o grupo Atendimento, onde o vivo o põe.
    { id: "cfg-empresa", icon: "cog", label: "Configurações da empresa", ghosts: [
      { id: "cfg-locais",        icon: "globe",  label: "Locais comerciais" },
      { id: "cfg-fatura",        icon: "receipt", label: "Configurações da fatura" },
      { id: "cfg-barras",        icon: "grid",   label: "Código de barras" },
      { id: "notificacoes",      icon: "bell",   label: "Modelos de notificação" },
      { id: "cfg-impressoras",   icon: "print",  label: "Impressoras de recibos" },
      { id: "cfg-impostos",      icon: "cash",   label: "Taxas de imposto" },
      { id: "cfg-mesas",         icon: "grid",   label: "Mesas" },
      { id: "cfg-modificadores", icon: "wrench", label: "Modificadores" },
      { id: "cfg-servicos",      icon: "check",  label: "Tipos de serviço" },
      { id: "cfg-pacote",        icon: "refresh", label: "Assinatura de pacote" },
      { id: "atendimento-canais", icon: "inbox",  label: "Canais de atendimento" },
    ]},
    // Conectar meu Claude (US-COPI-155, [W] 2026-12-22): só o dono da empresa vê.
    { id: "conectar-claude", icon: "bot", label: "Conectar meu Claude" },
    // Arquivos (Modules/Arquivos · DMS backbone ADR 0123). No vivo o DataController é NO-OP e a
    // UI nasce em Pages/Arquivos dentro do Admin Center (US-ARQ-013) — aqui entra como destino próprio.
    { id: "arquivos",    icon: "archive", label: "Arquivos", ghosts: [
      { id: "arq-retencao", icon: "clock",  label: "Retenção" },
      { id: "arq-cofre",    icon: "shield", label: "Cofre" },
      { id: "arq-trilha",   icon: "audit",  label: "Trilha de acesso" },
    ]},
    { id: "governance", icon: "scale",     label: "Governança", ghosts: [
      { id: "gov-politicas",  icon: "shield", label: "Políticas" },
      // A trilha daqui é a do MCP (mcp_audit_log), não a de cada registro da empresa (item Auditoria).
      { id: "gov-auditoria",  icon: "audit",  label: "Registro do MCP" },
      { id: "gov-drift",      icon: "search", label: "Drift de escopo" },
    ]},
  ]},

  // ── PLATAFORMA ([W] 2026-08: era "MAIS") — fechado por default ──
  { group: "PLATAFORMA", items: [
    // [W] 2026-09-25: só Forja, como no vivo (Sidebar.tsx SIDEBAR_GROUPS.plataforma = ['Forja']).
    // Governança → SISTEMA (o DataController declara group 'sistema'); Tarefas/Equipe saem da
    // nav (no vivo o group 'equipe' cai em __hidden__) mas seguem roteáveis via FORA_DA_NAV.
    // [W] 2026-08: Forja saiu de SISTEMA → PLATAFORMA (uso só p/ programação)
    // Um assunto por item (proposta [W] 2026-12-22): o que os clientes relatam · o trabalho interno · a parte técnica.
    { id: "voz",        icon: "chat",      label: "Chamados" },
    { id: "projects",   icon: "users",     label: "Equipe" },
    { id: "manutencao", icon: "cog",       label: "Manutenção" },
    // [W] 2026-06-16: removidos da nav (Copiloto · MemCofre · Arquivos · Connector · Team MCP · SRS)
    // [W] 2026-08: removidos da nav também — Briefings · Frotas 360 (não serão usados)
  ]},
];

// ── Certificado A1 NF-e — espelha shell.nfe_cert_status do vivo (HandleInertiaRequests) ──
// Estados: sem_cert | ok | vencendo | vencido. O badge só aparece nos dois críticos.
// Troque aqui pra ver os 4 estados no protótipo (o vivo recebe isso do backend).
const NFE_CERT = { status: "vencendo", dias_restantes: 12 };

// ── Contadores do sidebar — no vivo são 3 e vêm de shell.sidebar_counts ──
// (HandleInertiaRequests::sidebarCounts). Nada de badge inventado por item.
const SIDEBAR_COUNTS = { chat: 3, atendimento: 6, tarefas: 6 };

// ── Itens de usuário → user dropdown do rodapé (canon repo: fora do corpo) ──
// Vazio desde [W] 2026-11-04: o menu do avatar não carrega item de módulo (vivo: USER_MENU_LABELS
// vazio, #10310). Preferências, Usuários e Funções e permissões ficam só no grupo SISTEMA acima.
const USER_MENU = [];

// ── Cascata "Superadmin" do rodapé (SUPERADMIN_LABELS do Sidebar.tsx vivo):
// admin de plataforma sai do menu principal — Módulos · Backup · CMS · Conector ·
// Office Impresso · Superadmin. Os ghosts de cada um seguem alcançáveis por ⌘K.
const SUPERADMIN_MENU = [
  { id: "superadmin",     icon: "shield",  label: "Superadmin", ghosts: [
    { id: "sa-negocios",    icon: "users",   label: "Negócios" },
    { id: "sa-assinaturas", icon: "refresh", label: "Assinaturas SaaS" },
    { id: "sa-pacotes",     icon: "folder",  label: "Pacotes" },
    { id: "sa-comunicador", icon: "inbox",   label: "Comunicador" },
    { id: "sa-config",      icon: "cog",     label: "Configurações" },
    { id: "sa-conexoes-ia", icon: "bot",     label: "Conexões de IA" },
    { id: "sa-usuarios",    icon: "users",   label: "Usuário 360°" },
  ]},
  { id: "modulos",        icon: "grid",    label: "Módulos" },
  { id: "backup",         icon: "archive", label: "Backup" },
  { id: "site",           icon: "globe",   label: "Site (CMS)", ghosts: [
    { id: "cms-blog",        icon: "doc",   label: "Blog" },
    { id: "cms-depoimentos", icon: "users", label: "Depoimentos" },
    { id: "cms-leads",       icon: "inbox", label: "Leads do site" },
    { id: "cms-detalhes",    icon: "cog",   label: "Detalhes do site" },
    { id: "cms-modulo",      icon: "plug",  label: "Módulo" },
  ]},
  { id: "connector",      icon: "plug",    label: "Conector (API)", ghosts: [
    { id: "conn-webhooks", icon: "plug", label: "Webhooks" },
    { id: "conn-docs",   icon: "book",   label: "Documentação" },
    { id: "conn-saude",  icon: "shield", label: "Saúde" },
    { id: "conn-modulo", icon: "cog",    label: "Módulo" },
  ]},
  { id: "officeimpresso", icon: "plug",    label: "Office Impresso", ghosts: [
    { id: "oi-licencas", icon: "keyboard", label: "Licenças" },
    { id: "oi-clientes", icon: "shield",   label: "Clientes OAuth" },
    { id: "oi-importar", icon: "archive",  label: "Importar do Firebird" },
    { id: "oi-log",      icon: "audit",    label: "Máquinas" },
  ]},
];

// Rodapé fixo (fora do shell.menu, como no vivo): Documentação é o único ponto de entrada.
const FOOTER_LINKS = [
  { id: "documentacao", icon: "book", label: "Documentação" },
  // Filho da Documentação, como /documentacao/casos-por-tela no vivo (casos-por-tela-page.jsx).
  { id: "documentacao-casos", icon: "book", label: "Casos de uso por tela", sub: true },
];

// ── Papel simulado: no vivo o item some quando o can() falha. Lista = ids visíveis;
// null = tudo. Afordância de protótipo — não vai pro F3.
const SIDEBAR_PAPEIS = {
  "wagner (admin)": null,
  // [W] 2026-12-21 revisão de usabilidade: cada papel com as tarefas do dia da persona real
  // (memory/clientes/*/personas). Ids só de item da sidebar; os antigos de NF-e/NFS-e viraram Fiscal.
  "larissa (balcão)": ["jana-unica","inbox","dash-legacy","clientes","produtos","crm","vendas","vestuario","venda-caixa","financeiro"],
  "eliana (financeiro)": ["jana-unica","dash-legacy","clientes","venda-caixa","financeiro","fin-extrato","recurring","fiscal","compras","relatorios","auditoria"],
  "daniela (gerente da oficina)": ["jana-unica","dash-legacy","clientes","oficinaauto","os","entregas","venda-caixa","financeiro","fiscal","compras"],
  "técnico (produção)": ["jana-unica","pcv-quadro","os","repair","estoque","assets","ponto","kb"],
};

// ─── ATALHOS — padrão "G X" do contrato do vivo. Só os hubs de uso diário levam atalho. ───
const MENU_SHORTCUTS = {
  "jana-unica": "I", inbox: "A", tarefas: "T", "dash-legacy": "D",
  clientes: "C", produtos: "P", crm: "R", vendas: "V",
  "venda-cotacoes": "O", financeiro: "F", "venda-caixa": "X", estoque: "E",
};
const SHORTCUT_TO_ROUTE = Object.keys(MENU_SHORTCUTS).reduce((a, k) => (a[MENU_SHORTCUTS[k]] = k, a), {});

// ─── ROUTE_STATE — auditoria de destino (validada contra o if/else de app.jsx) ───
// Ausente = tela desenhada. "mock" = MockupPage (esqueleto genérico). "stub" = ModuleStub (só ficha de migração).
const ROUTE_STATE = {
  cv: "mock", nfe: "mock", nfse: "mock", auditoria: "mock",
  ads: "mock", brief: "mock",
  governance: "stub",
};
const ROUTE_STATE_LABEL = { mock: "Esqueleto — tela ainda não desenhada", stub: "Sem tela — só ficha de migração" };

// Flatten p/ roteamento: grupos + ghosts + shortcuts topo + user-menu (tudo resolvível)
// Destinos que existem mas não aparecem no sidebar (espelha o __hidden__ do vivo) — seguem no ⌘K.
const FORA_DA_NAV = [
  { id: "chat", icon: "chat", label: "Jana em abas (como está hoje)" },
  { id: "tarefas", icon: "inbox", label: "Tarefas" },
  { id: "equipe",  icon: "users", label: "Equipe · canais de conversa" },
];
function flattenMenu() {
  const out = [];
  MENU.forEach(e => {
    if (e.group) {
      e.items.forEach(it => {
        out.push({ ...it, group: e.group });
        (it.ghosts || []).forEach(g => out.push({ ...g, group: e.group, ghostOf: it.id }));
      });
    } else {
      out.push({ ...e, group: null });
    }
  });
  FORA_DA_NAV.forEach(it => out.push({ ...it, group: "PLATAFORMA" }));
  [...USER_MENU, ...FOOTER_LINKS].forEach(it => out.push({ ...it, group: "__user__" }));
  SUPERADMIN_MENU.forEach(it => {
    out.push({ ...it, group: "__super__" });
    (it.ghosts || []).forEach(g => out.push({ ...g, group: "__super__", ghostOf: it.id }));
  });
  return out;
}
const MENU_FLAT = flattenMenu();


// ─── CONVERSAS (mantido, levemente enxuto) ───
const CONV = {
  oi: [
    { id:"c1", kind:"os", tag:"OS #4821", title:"Banner Loja Acme 3×2m", av:"AC", grad:"av-2",
      preview:"Mateus: Arquivo final aprovado, liberando p/ impressão.",
      time:"14:32", unread:2, pinned:true,
      stage:"Em produção", os:"#4821", client:"Acme Comércio Ltda",
      online:true,
      msgs: [
        { d:"Hoje", who:"Joana Lima", side:"them", grad:"av-1", t:"Bom dia! Acabei de subir a arte revisada do banner 3×2m no drive da OS.", time:"09:14" },
        { d:"Hoje", who:"Joana Lima", side:"them", grad:"av-1", t:"Ajustamos o sangramento e aumentei a logo em 6%, conforme pedido pelo cliente ontem.", time:"09:14", continued:true },
        { d:"Hoje", who:"você", side:"me", t:"Perfeito, recebi. Vou conferir o perfil ICC e te respondo em 10min.", time:"09:21", read:true },
        { d:"Hoje", who:"você", side:"me", t:"Cor calibrada, sangria ok. Liberado.", time:"09:34", read:true },
        { d:"Hoje", who:"Mateus PCP", side:"them", grad:"av-3", t:"Nota interna: Encaixei na próxima carga da Roland 540, sai hoje 16h.", time:"10:02", note:true },
        { d:"Hoje", who:"Joana Lima", side:"them", grad:"av-1", file:{name:"banner-acme-final-v3.pdf", size:"24.7 MB"}, time:"13:55" },
        { d:"Hoje", who:"Mateus PCP", side:"them", grad:"av-3", t:"Arquivo final aprovado, liberando p/ impressão.", time:"14:32" },
      ]},
    { id:"c2", kind:"team", tag:"#equipe", title:"Produção — Turno A", av:"PA", grad:"av-3",
      preview:"você: Pessoal, lembrete da reunião 17h.",
      time:"13:10", unread:0, pinned:true, online:true,
      msgs: [
        { d:"Hoje", who:"Carla Souza", side:"them", grad:"av-5", t:"Bom dia turma! Bobina nova da Avery chegou, já estoquei.", time:"08:02" },
        { d:"Hoje", who:"você", side:"me", t:"Pessoal, lembrete da reunião 17h.", time:"13:10", read:true },
      ]},
    { id:"c3", kind:"client", tag:"cliente", title:"Padaria Estrela — Renato", av:"RE", grad:"av-4",
      preview:"Renato: Posso passar pra retirar amanhã 9h?",
      time:"11:48", unread:1,
      stage:"Aguardando retirada", client:"Padaria Estrela",
      msgs: [
        { d:"Ontem", who:"você", side:"me", t:"Boa tarde Renato! Seu pedido de cardápios está pronto.", time:"16:20", read:true },
        { d:"Hoje", who:"Renato Lopes", side:"them", grad:"av-4", t:"Posso passar pra retirar amanhã 9h?", time:"11:48" },
      ]},
    { id:"c4", kind:"os", tag:"OS #4807", title:"Adesivos Recortados — TechPro", av:"TP", grad:"av-6",
      preview:"Felipe: Recorte testado, aprovado pelo cliente.",
      time:"Ontem", unread:0,
      stage:"Acabamento", os:"#4807", client:"TechPro Equipamentos",
      msgs: [
        { d:"Ontem", who:"Felipe Acab.", side:"them", grad:"av-6", t:"Recorte testado, aprovado pelo cliente.", time:"17:20" },
      ]},
    { id:"c5", kind:"team", tag:"#equipe", title:"Comercial", av:"CM", grad:"av-5",
      preview:"Bruna: Orçamento da Acme renovado.",
      time:"Ontem", unread:0,
      msgs: [
        { d:"Ontem", who:"Bruna Vendas", side:"them", grad:"av-5", t:"Orçamento da Acme renovado.", time:"15:00" },
      ]},
    { id:"c6", kind:"client", tag:"cliente", title:"Clínica Vida — Marcos", av:"MV", grad:"av-2",
      preview:"você: Vou te enviar o mockup hoje.", time:"Seg", unread:0,
      msgs: [{ d:"Seg", who:"você", side:"me", t:"Vou te enviar o mockup hoje.", time:"10:00", read:true }]},
  ],
  wr: [
    { id:"w1", kind:"os", tag:"OS #112", title:"Fachada Mercado União", av:"MU", grad:"av-3",
      preview:"João: Vou medir hoje à tarde.", time:"15:02", unread:1,
      stage:"Medição", os:"#112", client:"Mercado União",
      msgs: [{ d:"Hoje", who:"João Inst.", side:"them", grad:"av-3", t:"Vou medir hoje à tarde.", time:"15:02" }]},
    { id:"w2", kind:"team", tag:"#equipe", title:"Atendimento", av:"AT", grad:"av-2",
      preview:"Lia: Cliente novo na linha 1.", time:"14:10", unread:0,
      msgs: [{ d:"Hoje", who:"Lia", side:"them", grad:"av-2", t:"Cliente novo na linha 1.", time:"14:10" }]},
  ],
  gv: [
    { id:"g1", kind:"team", tag:"#equipe", title:"Produção", av:"PR", grad:"av-3",
      preview:"Sem mensagens novas.", time:"Sex", unread:0,
      msgs: [{ d:"Sex", who:"Pedro", side:"them", grad:"av-3", t:"Tudo certo por aqui.", time:"17:00" }]},
  ],
};

// ─── ROTINAS (atalhos pinados estilo "Routines" do print) ───
const ROUTINES = [
  { id:"r1", title:"Banner Acme — aprovação diária", freq:"Diário" },
  { id:"r2", title:"Cobrança Padaria Estrela",       freq:"Uma vez" },
  { id:"r3", title:"Reunião PCP — 8h30",             freq:"Diário" },
  { id:"r4", title:"Fechamento Caixa",                freq:"Diário" },
];

// ─── TASKS (inbox unificada — todas as tarefas atribuídas ao usuário) ───
// Cada task tem: origem (módulo), tipo de viewer, dados específicos.
// Em produção: TaskRegistry agrega de cada módulo via TaskProvider interface.
const TASKS = [
  // ── HOJE
  {
    id:"t1", origin:"OS",  color:"amber",  viewer:"os_aprovar_arte",
    title:"Aprovar arte final — Banner Acme 3×2m",
    subtitle:"OS #4821 · Acme Comércio",
    when:"hoje 14:00", group:"hoje", urgent:true, unread:true,
    assigned:"você", from:"Joana Lima",
    data: {
      os:"#4821", client:"Acme Comércio Ltda", contact:"Camila Diniz",
      product:"Banner Lona 440g — 3×2m", quantity:1,
      stage:"Aprovar arte final", deadline:"Hoje, 14:00",
      art:{ filename:"banner-acme-final-v3.pdf", size:"24.7 MB", version:3 },
      history:[
        {who:"Joana Lima",  when:"13:55", what:"subiu versão v3"},
        {who:"Mateus PCP",  when:"10:02", what:"alocou na Roland 540 (16h)"},
        {who:"Camila (cli)",when:"ontem 17:30", what:"pediu logo +6%"},
      ],
      thread:"c1",
    },
  },
  {
    id:"t2", origin:"CRM", color:"blue", viewer:"crm_ligar",
    title:"Ligar para Renato — Padaria Estrela",
    subtitle:"Retirada agendada 9h amanhã",
    when:"hoje 16:30", group:"hoje", urgent:false, unread:false,
    assigned:"você", from:"workflow",
    data: {
      lead:"Renato Lopes", company:"Padaria Estrela",
      phone:"+55 11 98712-3344", whatsapp:"+55 11 98712-3344",
      lastTouch:"hoje 11:48 — perguntou se pode retirar 9h amanhã",
      notes:[
        "Cliente recorrente — 4ª compra.",
        "Pedido pronto desde ontem 16:20.",
      ],
      thread:"c3",
    },
  },
  {
    id:"t3", origin:"FIN", color:"emerald", viewer:"fin_aprovar_boleto",
    title:"Aprovar boleto NF 1240 — Fornecedor Avery",
    subtitle:"R$ 12.480,00 · vence amanhã",
    when:"hoje", group:"hoje", urgent:false, unread:true,
    assigned:"você", from:"workflow",
    data: {
      nf:"1240", supplier:"Avery Brasil", amount:"R$ 12.480,00",
      due:"amanhã, 24/04", category:"Insumos · Bobina vinil",
      ref:"Reposição estoque turno A — solicitado por Carla S.",
      account:"Banco Itaú · CC 12345-6",
      attached:"NF-1240.pdf · 312 KB",
    },
  },
  {
    id:"t4", origin:"PNT", color:"violet", viewer:"pnt_justificar",
    title:"Justificar marcação faltante — 22/04",
    subtitle:"Saída do almoço não registrada",
    when:"hoje", group:"hoje", urgent:false, unread:false,
    assigned:"você", from:"sistema",
    data: {
      date:"22/04/2025 (terça)",
      missing:"Saída — almoço",
      recorded:[
        {label:"Entrada",        time:"08:02"},
        {label:"Saída almoço",   time:"—",     missing:true},
        {label:"Retorno almoço", time:"13:05"},
        {label:"Saída",          time:"18:00"},
      ],
      suggestions:["Esqueci de bater","Almoço fora do escritório","Reunião externa"],
    },
  },

  // ── ATRASADAS
  {
    id:"t5", origin:"OS", color:"amber", viewer:"os_aprovar_arte",
    title:"Revisar prova — Adesivos TechPro",
    subtitle:"OS #4807 · prova enviada há 2 dias",
    when:"atrasada 2d", group:"atrasadas", urgent:true, unread:true,
    assigned:"você", from:"Felipe Acab.",
    data: {
      os:"#4807", client:"TechPro Equipamentos", contact:"Diego Vasconcellos",
      product:"Adesivos recortados — 200un · 8×8cm",
      stage:"Revisar prova de recorte", deadline:"21/04 (atrasada 2d)",
      art:{ filename:"techpro-adesivo-prova.pdf", size:"4.1 MB", version:1 },
      history:[
        {who:"Felipe Acab.", when:"21/04 17:20", what:"recorte testado, aguarda aprovação"},
      ],
      thread:"c4",
    },
  },
  {
    id:"t6", origin:"FIN", color:"emerald", viewer:"fin_aprovar_boleto",
    title:"Aprovar boleto luz — abril",
    subtitle:"R$ 3.245,00 · venceu ontem",
    when:"atrasada 1d", group:"atrasadas", urgent:true, unread:true,
    assigned:"você", from:"workflow",
    data: {
      nf:"—", supplier:"CPFL Energia", amount:"R$ 3.245,00",
      due:"22/04 (atrasada 1d)", category:"Despesa fixa · Energia",
      ref:"Conta de luz matriz — abril/25",
      account:"Banco Itaú · CC 12345-6",
      attached:"conta-luz-abril.pdf · 89 KB",
    },
  },

  // ── ESTA SEMANA
  {
    id:"t7", origin:"CRM", color:"blue", viewer:"crm_ligar",
    title:"Follow-up Mercado União — orçamento",
    subtitle:"Orçamento enviado segunda",
    when:"sex 10:00", group:"semana", urgent:false, unread:false,
    assigned:"você", from:"workflow",
    data: {
      lead:"João Inst.", company:"Mercado União",
      phone:"+55 11 99812-7700", whatsapp:"+55 11 99812-7700",
      lastTouch:"seg 14:00 — orçamento enviado por e-mail",
      notes:["Aguardando aprovação da diretoria."],
      thread:"w1",
    },
  },
  {
    id:"t8", origin:"OS", color:"amber", viewer:"os_aprovar_arte",
    title:"Aprovar arte — Lona Posto BR",
    subtitle:"OS #4790 · revisão final",
    when:"qui 11:00", group:"semana", urgent:false, unread:false,
    assigned:"você", from:"Joana Lima",
    data: {
      os:"#4790", client:"Posto BR Centro", contact:"Marcos Vinícius",
      product:"Lona Front-Light — 5×3m", quantity:1,
      stage:"Aprovar arte final", deadline:"Quinta, 11:00",
      art:{ filename:"posto-br-lona-v2.pdf", size:"31.2 MB", version:2 },
      history:[],
    },
  },
];

// Cores dos badges de origem (que módulo gerou a tarefa)
const ORIGIN_COLORS = {
  OS:  { bg:"oklch(0.93 0.07 70)",  fg:"oklch(0.40 0.10 60)",  bgD:"oklch(0.30 0.07 60)",  fgD:"oklch(0.85 0.07 60)" },
  CRM: { bg:"oklch(0.92 0.06 220)", fg:"oklch(0.40 0.10 220)", bgD:"oklch(0.30 0.07 220)", fgD:"oklch(0.85 0.07 220)" },
  FIN: { bg:"oklch(0.93 0.07 145)", fg:"oklch(0.36 0.10 145)", bgD:"oklch(0.30 0.07 145)", fgD:"oklch(0.85 0.07 145)" },
  PNT: { bg:"oklch(0.93 0.06 295)", fg:"oklch(0.40 0.10 295)", bgD:"oklch(0.30 0.07 295)", fgD:"oklch(0.85 0.07 295)" },
  MFG: { bg:"oklch(0.93 0.05 30)",  fg:"oklch(0.40 0.10 30)",  bgD:"oklch(0.30 0.07 30)",  fgD:"oklch(0.85 0.07 30)" },
};

// ─── FIN_SUBNAV — abas do Financeiro por ASSUNTO ([W] 2026-12-10, supersede a barra única da
// ADR 0313). Fonte: resources/js/Pages/Financeiro/_shared/financeiroMenu.ts (ABAS_FINANCEIRO,
// ABAS_BANCO, CONFIGURAR_FINANCEIRO). A sidebar diz o assunto (Caixa · Financeiro · Banco); a
// barra mostra as abas do assunto da tela; a configuração fica no "Configurar". Caixa sem barra.
// ADR 0494 ([W] 2026-12-10): Fluxo de caixa, DRE e Resumo do período viram a aba "Relatórios";
// numa tela do grupo, uma segunda linha (FIN_SUBNAV_RELATORIOS) leva às outras.
const FIN_SUBNAV_RELATORIOS = [
  { id: "fin-fluxo",   label: "Fluxo de caixa" },
  { id: "fin-dre",     label: "DRE" },
  { id: "relatorios",  label: "Resumo do período" },
];
const FIN_SUBNAV = [
  { id: "financeiro",  icon: "cash",    label: "Lançamentos" },
  { id: "cobranca",    icon: "receipt", label: "Cobrança" },
  { id: "fin-conferir",icon: "shield",  label: "A conferir", n: 1680 },
  { id: "fin-despesas",icon: "receipt", label: "Despesas" },
  { id: "fin-fluxo",   icon: "chart",   label: "Relatórios", grupo: FIN_SUBNAV_RELATORIOS.map((t) => t.id) },
  { id: "fin-impostos",icon: "receipt", label: "Impostos e obrigações" },
  { id: "fin-contabil",icon: "book",    label: "Contabilidade" },
];
const FIN_SUBNAV_BANCO = [
  { id: "fin-extrato", icon: "list",    label: "Extrato" },
  { id: "fin-concil",  icon: "doc",     label: "Conciliação" },
  { id: "fin-bancos",  icon: "cash",    label: "Contas bancárias" },
];
// Botão "Configurar" do Financeiro. `route` só onde o Cowork tem tela.
const FIN_SUBNAV_OVERFLOW = [
  { label: "Plano de contas",      path: "/financeiro/plano-contas", route: "fin-pcontas" },
  // As financeiras e as de despesa num item só; dentro, a segunda linha alterna (ADR 0494).
  { label: "Categorias",           path: "/financeiro/categorias · /expense-categories", route: "fin-categorias" },
  { label: "Gateway de pagamento", path: "/settings/payment-gateways", route: "payment-gateways" },
  { label: "Contador",             path: "/financeiro/configuracoes/contador" },
];

// ─── GROUP_META: ícone/label/descrição/cor de cada grupo ───
// hue = SIDEBAR_GROUP_HUE do vivo (resources/js/Components/cockpit/shared.ts):
// escala canon espaçada ≥25° no círculo cromático. PLATAFORMA é neutro (sem hue).
const GROUP_META = {
  "CADASTRO":  { icon:"book",    label:"Cadastro",  hue: 202,  key:"cadastro",  desc:"Clientes e produtos" },
  "COMERCIAL": { icon:"cash",    label:"Comercial", hue: 55,   key:"comercial", desc:"CRM, vendas, vestuário" },
  "SAÚDE":     { icon:"heartPulse", label:"Saúde", hue: 340, key:"saude",     desc:"Fisioterapia, pacientes, linha de cuidado" },
  "FINANÇAS":  { icon:"cash",    label:"Finanças",  hue: 145,  key:"financas",  desc:"Caixa, cobrança, financeiro, recorrente" },
  "FISCAL":    { icon:"receipt", label:"Fiscal",    hue: 175,  key:"fiscal",    desc:"NF-e, NFS-e, certificado" },
  "PRODUÇÃO":  { icon:"factory", label:"Produção",  hue: 8,    key:"producao",  desc:"Painel de produção, OS, entregas, oficina, assistência técnica, fabricação" },
  "ESTOQUE":   { icon:"archive", label:"Estoque",   hue: 315,  key:"estoque",   desc:"Compras, transferências, patrimônio" },
  "RH":        { icon:"users",   label:"RH",        hue: 88,   key:"pessoas",   desc:"Ponto, colaboradores" },
  // GESTÃO: hue 275 (o do grupo Equipe, que não aparece na sidebar). No vivo é token novo: decisão [W].
  "GESTÃO":    { icon:"chart",   label:"Gestão",    hue: 275,  key:"gestao",    desc:"Relatórios, planilhas, base de conhecimento" },
  "SISTEMA":   { icon:"cog",     label:"Sistema",   hue: 245,  key:"sistema",   desc:"Usuários, configurações, fluxos, auditoria" },
  "PLATAFORMA":{ icon:"folder",  label:"Plataforma", hue: null, key:"plataforma", desc:"Chamados, equipe e manutenção" },
};

// Chamados separados por assunto (proposta [W] 2026-12-22): Chamados só com chamados, Equipe com o trabalho
// interno e Manutenção com a parte técnica. Esta é a lista única: a tela Chamados e a Equipe leem daqui, por
// isso o chamado aceito aparece na Equipe com o mesmo número, sem cadastro repetido.
// quem = está resolvendo · espera = parado na decisão do dono, no canal Chamados da Jana · resposta = como terminou.
window.CHAMADOS = (() => {
  const AGORA = new Date(2026, 7, 24, 10, 40);
  const atras = (h) => new Date(AGORA.getTime() - h * 36e5);
  // Quem relatou lê a resposta em "Meus chamados" (chamado-relatar.jsx). Toda troca de `lista` avisa as telas abertas.
  let lista = [
    { id: 94, tela: "Compras", rota: "compras", sugestao: "Avisar quando a mesma nota de compra entrar duas vezes", modulo: "Compras", at: atras(0.7), empresa: "Papelaria Exemplo", autor: "Otávio Ramos", texto: "Lancei a mesma nota do fornecedor duas vezes e o sistema não avisou.", vista: "/purchases/create", sev: "média", status: "pending" },
    { id: 93, tela: "NF-e", rota: "fiscal-nfe", modulo: "Fiscal", at: atras(1.5), empresa: "Gráfica Exemplo", autor: "Sílvia Souza", texto: "A nota recusada não diz qual campo do cadastro está faltando.", vista: "/fiscal/nfe", sev: "alta", status: "triaged", us: "CHAM-93", quem: "Claude", titulo: "Mostrar o campo que falta na nota recusada", hist: [{ t: "Claude começou", q: "Claude", at: atras(1) }, { t: "Aceito", q: "Paula", at: atras(1.2) }] },
    { id: 92, tela: "Contagem cíclica", rota: "est-contagem", modulo: "Estoque", at: atras(4), empresa: "Vestuário Exemplo", autor: "Marcos Vinícius", texto: "A contagem de inventário perde o que digitei quando a internet cai.", vista: "/estoque/contagem", sev: "alta", status: "triaged", us: "CHAM-92", quem: "Ana", titulo: "Guardar a contagem quando a internet cai", hist: [{ t: "Ana pegou", q: "Ana", at: atras(2) }, { t: "Passou para a equipe", q: "Claude", at: atras(3) }, { t: "Aceito", q: "Paula", at: atras(3.6) }] },
    { id: 91, tela: "Adicionar venda", rota: "venda-nova", sugestao: "Manter o total da venda ao trocar o cliente", modulo: "Vendas", at: atras(2), empresa: "Loja Exemplo", autor: "Renata Prado", texto: "O total da venda mudou depois que troquei o cliente. Precisei refazer a linha do banner.", vista: "/sells/create", sev: "alta", status: "pending" },
    { id: 90, tela: "Financeiro", rota: "financeiro", modulo: "Financeiro", at: atras(5), empresa: "Gráfica Exemplo", autor: "Sílvia Souza", texto: "Baixa de boleto pago não aparece no extrato no mesmo dia. Fico sem saber se entrou.", vista: "/financeiro/receber", sev: "alta", status: "triaged", us: "CHAM-90", quem: "Claude", espera: true, titulo: "Mostrar o boleto pago no extrato do mesmo dia", hist: [{ t: "Correção pronta, esperando a aprovação na Jana", q: "Claude", at: atras(1) }, { t: "Aceito", q: "Paula", at: atras(4) }] },
    { id: 89, tela: "Clientes", rota: "clientes", modulo: "Clientes", at: atras(9), empresa: "Vestuário Exemplo", autor: "Renata Prado", texto: "Na busca de cliente, digitar CNPJ com ponto não acha ninguém.", vista: "/cliente", sev: "média", status: "triaged", us: "CHAM-89", quem: "Claude", espera: true, titulo: "Achar cliente pelo CNPJ com ponto", hist: [{ t: "Correção pronta, esperando a aprovação na Jana", q: "Claude", at: atras(3) }, { t: "Aceito", q: "Paula", at: atras(8) }] },
    { id: 88, tela: "Oficina", rota: "oficinaauto", modulo: "Oficina", at: atras(26), empresa: "Oficina Exemplo", autor: "Marcos Vinícius", texto: "No tablet da oficina o botão de iniciar execução fica atrás do teclado.", vista: "/oficina-auto/os/8815", sev: "média", status: "triaged", us: "CHAM-88", quem: "Claude", espera: true, titulo: "Botão de iniciar escondido pelo teclado no tablet", hist: [{ t: "Não consegui repetir no tablet; perguntei na Jana se passa para a equipe", q: "Claude", at: atras(6) }, { t: "Aceito", q: "Paula", at: atras(24) }] },
    { id: 87, tela: "Etiquetas", rota: "vest-etiquetas", sugestao: "Imprimir o preço inteiro na etiqueta", modulo: "Vestuário", at: atras(31), empresa: "Loja Exemplo", autor: null, texto: "Etiqueta saiu com o preço cortado na direita.", vista: "/vestuario/etiquetas", sev: "baixa", status: "pending" },
    { id: 86, tela: "Relatórios de estoque", rota: "rel-estoque", modulo: "Relatórios", at: atras(52), empresa: "Papelaria Exemplo", autor: "Otávio Ramos", texto: "Relatório de estoque demora uns 20 segundos com filtro de local vazio.", vista: "/reports/stock-report", sev: "baixa", status: "closed", us: "CHAM-86", quem: "Claude", fim: "Resolvido", resposta: "O relatório agora abre em 2 segundos, com ou sem filtro de local.", hist: [{ t: "Aprovado na Jana e publicado", q: "Wagner", at: atras(40) }, { t: "Aceito", q: "Paula", at: atras(50) }] },
    { id: 85, tela: "Ordens de Serviço", rota: "os", modulo: "Produção", at: atras(74), empresa: "Loja Exemplo", autor: "Renata Prado", texto: "Não consigo imprimir a OS sem passar pelo orçamento antes.", vista: "/os/1187", sev: "média", status: "closed", fim: "Não vamos fazer", resposta: "A OS nasce do orçamento aprovado. Para um serviço rápido, use Venda no balcão e imprima dali.", hist: [{ t: "Fechado: não vamos fazer", q: "Paula", at: atras(60) }] },
    { id: 84, tela: "Conciliação", rota: "fin-concil", modulo: "Financeiro", at: atras(96), empresa: "Gráfica Exemplo", autor: "Sílvia Souza", texto: "A conciliação some do menu quando entro pela empresa da matriz.", vista: "/financeiro/conciliacao", sev: "alta", status: "closed", us: "CHAM-84", quem: "Ana", fim: "Resolvido", resposta: "A conciliação aparece no menu da matriz e das filiais.", hist: [{ t: "Aprovado na Jana e publicado", q: "Wagner", at: atras(80) }, { t: "Aceito", q: "Paula", at: atras(94) }] },
    { id: 83, tela: "Clientes", rota: "clientes", modulo: "Clientes", at: atras(120), empresa: "Oimpresso Matriz", autor: "Wagner Rocha", texto: "A lista de clientes volta para o começo quando eu fecho um cadastro.", vista: "/cliente", sev: "média", status: "closed", us: "CHAM-83", quem: "Claude", fim: "Resolvido", resposta: "A lista agora fica no mesmo lugar quando você fecha o cadastro.", hist: [{ t: "Aprovado na Jana e publicado", q: "Paula", at: atras(20) }, { t: "Aceito", q: "Paula", at: atras(118) }] },
  ];
  return { AGORA, EU: "Wagner Rocha", get lista() { return lista; }, set lista(v) {
    // chamado repetido recebe a mesma resposta quando o original termina, venha ela de Chamados ou da Jana
    lista = v.map((x) => { const o = x.igual && !x.juntou && v.find((y) => y.id === x.igual); return o && o.status === "closed" ? { ...x, juntou: true, fim: o.fim, resposta: o.resposta, lida: false } : x; });
    window.dispatchEvent(new Event("oi:chamados")); } };
})();
window.MOCK = { COMPANIES, NFE_CERT, MENU, MENU_FLAT, USER_MENU, MENU_SHORTCUTS, SHORTCUT_TO_ROUTE, SUPERADMIN_MENU, FOOTER_LINKS, SIDEBAR_COUNTS, SIDEBAR_PAPEIS, ROUTE_STATE, ROUTE_STATE_LABEL, CONV, ROUTINES, TASKS, ORIGIN_COLORS, GROUP_META, FIN_SUBNAV, FIN_SUBNAV_BANCO, FIN_SUBNAV_OVERFLOW, FIN_SUBNAV_RELATORIOS };
