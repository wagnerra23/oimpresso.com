// forja-data.jsx — Forja: módulo de desenvolvimento de software (Etapa 0+1)
// Mock ancorado em artefatos REAIS do repo (ADRs, ondas, sessões, review queue).
// Fonte da verdade segue o git; aqui é projeção (ver spec: read/sync, nunca banco paralelo).

// ─── Atores (6 papéis · humano vs agente) ───
const FORJA_ACTORS = {
  W:  { role: "W",  name: "Wagner",            kind: "human", color: "oklch(0.57 0.16 25)",  desc: "Decide · aprova screenshot e merge" },
  CC: { role: "CC", name: "Claude Cowork",     kind: "agent", color: "oklch(0.55 0.15 295)", model: "claude-opus-4", desc: "F1 — protótipo visual" },
  CD: { role: "CD", name: "Claude Design",     kind: "agent", color: "oklch(0.60 0.13 60)",  model: "claude-sonnet-4", desc: "F1.5 — critique" },
  CL: { role: "CL", name: "Claude Code",       kind: "agent", color: "oklch(0.52 0.10 195)", model: "claude-opus-4", desc: "F3 — Inertia/React real" },
  CA: { role: "CA", name: "Claude A11y",       kind: "agent", color: "oklch(0.55 0.13 150)", model: "claude-sonnet-4", desc: "F3.5 — WCAG 2.1 AA" },
  AN: { role: "AN", name: "Claude Analista",    kind: "agent", color: "oklch(0.50 0.10 195)", model: "claude-sonnet-4", desc: "F0 — triagem & enriquecimento de ticket" },
  W2: { role: "W2", name: "Wagner aprovador",  kind: "human", color: "oklch(0.52 0.08 250)", desc: "F2 + F4 síncronos" },
};

// ─── 7 fases (PROTOCOL.md §2) — cada fase tem DONO, o que FAZ e o que DESTRAVA a saída ───
const FORJA_PHASES = [
  { id: "F0",   label: "Brief",      hue: 250, owner: "W",  faz: "você escreve o pedido",             sai: "brief aceito → agente assume" },
  { id: "F1",   label: "Design",     hue: 295, owner: "CC", faz: "protótipo visual no Cowork",        sai: "handoff + ✓ lido @main" },
  { id: "F1.5", label: "Critique",   hue: 270, owner: "CD", faz: "avaliação heurística do design",    sai: "score ≥ 80" },
  { id: "F2",   label: "Screenshot", hue: 60,  owner: "W2", faz: "VOCÊ aprova o visual",              sai: "seu aprovo (gate F2)" },
  { id: "F3",   label: "Code",       hue: 195, owner: "CL", faz: "implementação Inertia/React real",  sai: "PR aberto + gates verdes" },
  { id: "F3.5", label: "A11y",       hue: 150, owner: "CA", faz: "acessibilidade WCAG 2.1 AA",        sai: "a11y verde" },
  { id: "F4",   label: "Merge",      hue: 145, owner: "W2", faz: "VOCÊ funde o PR",                   sai: "merge → entra no changelog" },
];

// ─── Status de execução (canon taskTokens.ts @main: dot Stripe, ativos primeiro) ───
// Fase F0→F3.5 só existe pra trabalho do PIPELINE DE TELA; o resto segue este vocabulário.
const FORJA_STATUS = [
  { id:"doing",   label:"Fazendo",   hue:250 },
  { id:"review",  label:"Esperando aprovação",   hue:60  },
  { id:"todo",    label:"A fazer",   hue:250, neutral:true },
  { id:"blocked", label:"Parada", hue:25  },
  { id:"backlog", label:"Para depois",   hue:250, neutral:true },
  { id:"done",    label:"Concluída", hue:150 },
];

// ─── Tipos de issue ───
const FORJA_TYPES = {
  tela:  { label: "Tela",  hue: 295 },
  gate:  { label: "Teste",  hue: 195 },
  adr:   { label: "Decisão",   hue: 270 },
  bug:   { label: "Defeito",   hue: 25  },
  refino:{ label: "Ajuste",hue: 60  },
  infra: { label: "Base", hue: 230 },
  doc:   { label: "Texto",   hue: 150 },
  epico: { label: "Projeto", hue: 320 },
  chamado:{ label: "Chamado", hue: 295 },
  task:  { label: "Tarefa",  hue: 230 },
};

// ─── Ondas / ciclos (vocabulário nativo: W·FA·Q) ───
const FORJA_ONDAS = [
  { id: "FA-1", nome: "Acabamento igual em tudo", estado: "ativa",      janela: "jun 11–16", milestone: "Financeiro 9.5" },
  { id: "FA-2", nome: "Letras do Financeiro",     estado: "planejada",  janela: "jun 16–20", milestone: "Financeiro 9.5", depende: ["FA-1"] },
  { id: "Q1",   nome: "Teste da venda",               estado: "ativa",      janela: "jun 09–18", milestone: "Governança v1" },
  { id: "Q2",   nome: "Testes das outras telas",estado: "planejada",  janela: "jun 18–25", milestone: "Governança v1", depende: ["Q1"] },
  { id: "v1.1", nome: "Venda do balcão",                 estado: "planejada",  janela: "jul",       milestone: "Protocolo" },
];

// ─── Backlog (issues) — ancorados em STATUS / COWORK_NOTES / review queue ───
const FORJA_ISSUES = [
  // ── ÉPICO (agrupa issues por programa, cross-onda) ──
  { id:"T-160", exec:"doing", frescor:"sync", frescorDias:5, titulo:"Uma cor só para o sistema inteiro", tipo:"epico", prio:"P1", fase:"F1",
    assignee:"CC", onda:null, modulo:"Sistema", origem:"cowork_notes", vinculos:[{k:"adr",v:"0235"}], bloqueado_por:[], children:["T-137","T-138"],
    desc:"Hoje cada módulo tem a sua cor. A ideia é o sistema inteiro usar o mesmo roxo.", subtarefas:[], criados:"CC · 08/06", atualizado:"CC · 08/06", atividade:[] },
  // ── em TRIAGEM (propostos · aguardam analista + aprovação [W]) ──
  { id:"T-152", exec:"backlog", frescor:"inferido", titulo:"Artigos de ajuda dentro da tela", tipo:"tela", prio:"P2", fase:"F0",
    assignee:"CC", onda:null, modulo:"KB", origem:"agente_mcp", vinculos:[{k:"adr",v:"0033"}], bloqueado_por:[],
    desc:"Mostrar o artigo de ajuda certo na própria tela, sem precisar procurar.", subtarefas:[], criados:"agente · agora", atualizado:"agente · agora", atividade:[] },
  { id:"T-151", exec:"backlog", frescor:"inferido", titulo:"Gaveta do Financeiro corta o valor no tema escuro", tipo:"bug", prio:"P1", fase:"F0",
    assignee:"CC", onda:null, modulo:"Financeiro", origem:"cowork_notes", vinculos:[], bloqueado_por:[],
    desc:"No tema escuro o valor do título some na gaveta do Financeiro.", subtarefas:[], criados:"W · agora", atualizado:"W · agora", atividade:[] },
  { id:"T-150", exec:"backlog", frescor:"inferido", titulo:"Trocar o nome Inbox por Atendimento", tipo:"refino", prio:"P3", fase:"F0",
    assignee:"CC", onda:null, modulo:"Atendimento", origem:"cowork_notes", vinculos:[], bloqueado_por:[],
    desc:"Trocar só o nome no menu. Nada muda no funcionamento.", subtarefas:[], criados:"W · agora", atualizado:"W · agora", atividade:[] },
  { id:"T-142", exec:"doing", frescor:"lido", titulo:"Nova venda mais rápida para o balcão", tipo:"tela", prio:"P0", fase:"F1",
    assignee:"CC", onda:"v1.1", modulo:"Vendas", origem:"review_queue",
    vinculos:[{k:"adr",v:"0114"},{k:"sessao",v:"2026-06-03-vendas"}], bloqueado_por:[],
    desc:"Venda do balcão com menos cliques, atalhos de teclado e tudo numa tela só.",
    subtarefas:[{t:"Três colunas na tela",done:true},{t:"Guardar a venda se a página fechar",done:false},{t:"Atalhos de teclado",done:false}],
    criados:"CC · 13/06", atualizado:"CC · 14/06 09:21",
    atividade:[
      {ator:"W", t:"pediu para começar por esta", quando:"03/06"},
      {ator:"CC", t:"conferiu com a versão atual", quando:"03/06"},
    ]},
  { id:"T-141", exec:"doing", frescor:"sync", frescorDias:2, titulo:"Botões e campos com o mesmo acabamento", tipo:"infra", prio:"P0", fase:null,
    assignee:"CL", onda:"FA-1", modulo:"Financeiro", origem:"cowork_notes",
    vinculos:[{k:"pr",v:"#?"},{k:"sessao",v:"2026-06-11-financeiro-diff"}], bloqueado_por:[],
    desc:"Botões, campos e sombras iguais em todas as telas do Financeiro.",
    subtarefas:[{t:"Sombra no tema escuro",done:false},{t:"Mesma animação",done:false},{t:"Fundo da página",done:false}],
    criados:"CC · 11/06", atualizado:"CL · 12/06",
    atividade:[{ator:"CC", t:"comparou o Financeiro com as outras telas", quando:"11/06"}]},
  { id:"T-140", exec:"blocked", frescor:"inferido", titulo:"Tabelas do Financeiro com a mesma altura de linha", tipo:"refino", prio:"P1", fase:"F3",
    assignee:"CL", onda:"FA-2", modulo:"Financeiro", origem:"cowork_notes",
    vinculos:[{k:"adr",v:"0253"}], bloqueado_por:["T-141"],
    desc:"As tabelas do Financeiro têm alturas e letras diferentes entre si.",
    subtarefas:[{t:"Lista de títulos",done:false},{t:"Relatórios",done:false}],
    criados:"CC · 11/06", atualizado:"CC · 11/06", atividade:[]},
  { id:"T-139", exec:"doing", frescor:"lido", titulo:"Testar o caminho da venda até a nota", tipo:"gate", prio:"P1", fase:null,
    assignee:"CL", onda:"Q1", modulo:"Sistema", origem:"cowork_notes",
    vinculos:[{k:"adr",v:"0264"},{k:"pr",v:"#run 27233429304"}], bloqueado_por:[],
    desc:"Um teste automático que faz a venda, recebe e emite a nota.",
    subtarefas:[{t:"Preparar o teste",done:true},{t:"Passar duas vezes seguidas",done:false},{t:"Passar a exigir antes de publicar",done:false}],
    criados:"CL · 09/06", atualizado:"CL · 09/06",
    atividade:[{ator:"CL", t:"teste passou uma vez", quando:"09/06"}]},
    { id:"T-138", exec:"doing", frescor:"sync", frescorDias:8, parent:"T-160", titulo:"Compras na cor do sistema", tipo:"refino", prio:"P2", fase:"F3",
    assignee:"CL", onda:null, modulo:"Compras", origem:"cowork_notes",
    vinculos:[{k:"adr",v:"0235"}], bloqueado_por:[],
    desc:"Compras ainda usa o azul antigo.",
    subtarefas:[{t:"Trocar a cor",done:false}],
    criados:"CC · 08/06", atualizado:"CC · 08/06", atividade:[]},
    { id:"T-137", exec:"review", frescor:"inferido", parent:"T-160", titulo:"Ícone próprio para tarefa interna", tipo:"adr", prio:"P2", fase:null,
    assignee:"W", onda:null, modulo:"Sistema", origem:"agente_mcp",
    vinculos:[{k:"adr",v:"0235"}], bloqueado_por:[],
    desc:"Escolher um ícone para tarefa interna, para não confundir com chamado.",
    subtarefas:[{t:"Proposta pronta",done:true},{t:"Wagner decide",done:false}],
    criados:"CC · 16/06", atualizado:"CC · 16/06",
    atividade:[{ator:"CC", t:"preparou a proposta", quando:"16/06"}]},
  { id:"T-136", exec:"todo", frescor:"sync", frescorDias:7, titulo:"Impostos no Financeiro", tipo:"tela", prio:"P1", fase:"F1",
    assignee:"CC", onda:null, modulo:"Financeiro", origem:"review_queue",
    vinculos:[{k:"sessao",v:"2026-06-09-reavaliacao"}], bloqueado_por:[],
    desc:"Mostrar no Financeiro os impostos de cada nota.",
    subtarefas:[{t:"Levantar o que o Fiscal já tem",done:false}], criados:"CC · 09/06", atualizado:"CC · 09/06", atividade:[]},
  { id:"T-135", exec:"todo", frescor:"inferido", titulo:"Juntar os dois guias visuais num só", tipo:"infra", prio:"P2", fase:null,
    assignee:"CL", onda:null, modulo:"Sistema", origem:"cowork_notes",
    vinculos:[{k:"adr",v:"0244"}], bloqueado_por:[],
    desc:"Há dois guias com regras diferentes. Fica só o mais novo.",
    subtarefas:[], criados:"CC · 04/06", atualizado:"CC · 04/06", atividade:[]},
  { id:"T-134", exec:"backlog", frescor:"inferido", titulo:"Avisar quando a medição passar do prazo", tipo:"infra", prio:"P3", fase:null,
    assignee:"CC", onda:null, modulo:"Sistema", origem:"agente_mcp",
    vinculos:[], bloqueado_por:[],
    desc:"Avisar quando um número da Saúde do sistema estiver velho.",
    subtarefas:[], criados:"CC · 04/06", atualizado:"CC · 04/06", atividade:[]},
  { id:"T-133", exec:"todo", frescor:"sync", frescorDias:4, titulo:"Endereço do cliente chega na venda na hora", tipo:"bug", prio:"P2", fase:"F1",
    assignee:"CC", onda:null, modulo:"Vendas", origem:"cowork_notes",
    vinculos:[{k:"sessao",v:"2026-06-12-vendas"}], bloqueado_por:[],
    desc:"Quando o cadastro muda, a venda aberta continua com o endereço antigo.",
    subtarefas:[], criados:"W · 12/06", atualizado:"W · 12/06", atividade:[]},
];

// ─── Changelog (3 fontes: PR · ADR · sessão · onda) ───
const FORJA_CHANGELOG = [
  { tipo:"pr",     ref:"#2417", resumo:"Oficina fala de reparo, não mais de caçamba", autor:"CL", data:"09/06", modulos:["Oficina"], flags:[] },
  { tipo:"adr",    ref:"ADR 0264", resumo:"Toda tela passa a ter um teste que confere o que ela promete", autor:"CL", data:"09/06", modulos:["Sistema"], flags:["tier-0"] },
  { tipo:"adr",    ref:"ADR 0261", resumo:"As regras de qualidade passam a barrar mudança com defeito", autor:"CL", data:"09/06", modulos:["Sistema"], flags:["tier-0"] },
  { tipo:"sessao", ref:"2026-06-12-produtos", resumo:"Produtos com as cores do sistema e tema escuro corrigido", autor:"CC", data:"12/06", modulos:["Produtos"], flags:[] },
  { tipo:"pr",     ref:"#2212", resumo:"Cobrança recorrente no visual novo", autor:"CL", data:"04/06", modulos:["Cobrança"], flags:[] },
  { tipo:"pr",     ref:"#2216", resumo:"Cor fora do padrão não entra mais no sistema", autor:"CL", data:"04/06", modulos:["Sistema"], flags:["breaking"] },
  { tipo:"pr",     ref:"#2054", resumo:"Cantos e cores conferidos antes de publicar", autor:"CL", data:"31/05", modulos:["Sistema"], flags:[] },
  { tipo:"onda",   ref:"FA (parcial)", resumo:"Financeiro com impostos e a gaveta do título nova", autor:"CL", data:"11/06", modulos:["Financeiro"], flags:[] },
];

// ─── Gates de CI (checks por fase) ───
const FORJA_GATES = [
  { id:"ui:lint",          nome:"Visual das telas",        nota:"cores, letras e espaços do sistema", estado:"green" },
  { id:"conformance-gate", nome:"Igual ao protótipo",      nota:"a tela segue o desenho aprovado",    estado:"green" },
  { id:"foundation-guard", nome:"Base do sistema",         nota:"menu, topo e tamanhos",              estado:"green" },
  { id:"stylelint",        nome:"Folhas de estilo",        nota:"sem regra repetida ou inválida",     estado:"green" },
  { id:"eslint ds/*",      nome:"Botões e campos",         nota:"usam os mesmos componentes",         estado:"green" },
  { id:"a11y (WCAG AA)",   nome:"Leitura e teclado",       nota:"contraste e uso sem mouse",          estado:"amber" },
  { id:"e2e (Playwright)", nome:"Caminho completo da venda", nota:"do balcão até a nota",             estado:"red"   },
];

// ─── Camada MCP (mockada · contrato + tokens + auditoria) ───
const FORJA_MCP_TOOLS = [
  { tool:"backlog.read",     nome:"Ver as tarefas",             perm:"ok",     nota:"livre" },
  { tool:"changelog.read",   nome:"Ver as entregas",            perm:"ok",     nota:"livre" },
  { tool:"handoff-pending",  nome:"Pegar um pedido de tela",    perm:"ok",     nota:"livre" },
  { tool:"issue.transition", nome:"Mudar a situação da tarefa", perm:"propoe", nota:"Wagner aprova" },
  { tool:"changelog.append", nome:"Registrar uma entrega",      perm:"propoe", nota:"entra depois de publicada" },
  { tool:"adr.propose",      nome:"Propor uma decisão",         perm:"propoe", nota:"Wagner aprova" },
  { tool:"handoff-ack",      nome:"Avisar que o pedido ficou pronto", perm:"propoe", nota:"só com os testes certos" },
  { tool:"git.merge",        nome:"Publicar no sistema",        perm:"deny",   nota:"só Wagner" },
  { tool:"constituicao.edit",nome:"Mudar as regras do projeto", perm:"deny",   nota:"só Wagner" },
];
const FORJA_MCP_TOKENS = [
  { id:"frj_cc_live", nome:"Claude, desenho das telas", escopo:"vê e propõe", exp:"vence em 30 dias", uso:"usado há 2 min" },
  { id:"frj_cl_ci",   nome:"Claude, código",            escopo:"vê e propõe", exp:"vence em 90 dias", uso:"usado há 1 h" },
  { id:"frj_cd_rev",  nome:"Claude, revisão",           escopo:"só vê",       exp:"vence em 30 dias", uso:"usado há 3 h" },
];
const FORJA_MCP_AUDIT = [
  { ts:"14:21", quem:"Claude, desenho", fez:"viu as tarefas do Financeiro",         res:"Feito",             deny:false },
  { ts:"14:19", quem:"Claude, desenho", fez:"propôs a cor do selo de tarefa interna", res:"Espera Wagner",   deny:false },
  { ts:"13:50", quem:"Claude, código",  fez:"pediu para avançar a T-141",           res:"Espera Wagner",     deny:false },
  { ts:"12:30", quem:"Claude, desenho", fez:"tentou publicar no sistema",           res:"Negado: só Wagner", deny:true  },
  { ts:"11:05", quem:"Claude, revisão", fez:"viu as entregas da semana",            res:"Feito",             deny:false },
  { ts:"10:02", quem:"Claude, desenho", fez:"tentou mudar uma regra do projeto",    res:"Negado: só Wagner", deny:true  },
];

// ─── Pedidos de tela (dados fictícios) ───
const FORJA_HANDOFF_HEARTBEAT = { lastIngest: "há 6 min", saudavel: true };
const FORJA_HANDOFFS = [
  { slug:"compras-reconciliacao",    tela:"Compras",                  estado:"pending", quando:"há 8 min",  nota:"Gaveta da compra e ordenar pela coluna" },
  { slug:"vendas-aplus-drawer",      tela:"Vendas",                   estado:"applied", quando:"há 22 min", nota:"O Claude avisou que ficou pronto, mas o teste de leitura e teclado ainda falha" },
  { slug:"caixa-filtros-2botoes",    tela:"Atendimento",              estado:"applied", quando:"há 1 h",    nota:"Filtros em dois botões, testes rodando" },
  { slug:"fa5-drawer-975",           tela:"Financeiro, gaveta do título", estado:"merged",  quando:"há 3 h", nota:"Todos os testes certos" },
  { slug:"ondas-financeiro-aplicar", tela:"Financeiro, lista",        estado:"blocked", quando:"há 5 h",    nota:"Uma cor fora do padrão, voltou para acerto" },
  { slug:"censo-adocao-ds",          tela:"Guia visual",              estado:"stale",   quando:"há 4 dias", nota:"Ninguém pegou em mais de 3 dias" },
];

// ─── Placar por agente (Hoje) — agregação mockada do que JÁ existe: cc_sessions (custo/sessões),
// handoffs (critique F1.5 + retrabalho=blocked), tokens (quota BRL), heartbeat (lastIngest por papel) ───
const FORJA_AGENT_STATS = [
  { role:"CC", heartbeat:"há 2 min", hbOk:true,  sessoesHoje:4, custoHoje:38.20, quotaDia:120, critique:[82,88,86,91], retrabalho:1, entregas:9 },
  { role:"CD", heartbeat:"há 3 h",   hbOk:true,  sessoesHoje:1, custoHoje:6.10,  quotaDia:40,  critique:[80,84,85,88], retrabalho:0, entregas:5 },
  { role:"CL", heartbeat:"há 1 h",   hbOk:true,  sessoesHoje:2, custoHoje:22.75, quotaDia:100, critique:[90,86,88,92], retrabalho:1, entregas:7 },
  { role:"CA", heartbeat:"há 2 d",   hbOk:false, sessoesHoje:0, custoHoje:0,     quotaDia:30,  critique:[78,81],       retrabalho:0, entregas:2 },
  { role:"AN", heartbeat:"há 8 min", hbOk:true,  sessoesHoje:3, custoHoje:4.90,  quotaDia:20,  critique:[84,86,84],    retrabalho:0, entregas:12 },
];

// ─── Tamanho P/M/G (L-3) — responde "cabe na onda?"; ponto/hora não se aplica com agente na esteira ───
const FORJA_TAM = { "T-160":"GG","T-152":"M","T-151":"P","T-150":"P","T-142":"G","T-141":"M","T-140":"G","T-139":"M","T-138":"P","T-137":"P","T-136":"M","T-135":"P","T-134":"P","T-133":"P" };
FORJA_ISSUES.forEach(i => { i.tam = FORJA_TAM[i.id] || "M"; });

// ─── Mesa de Aprovações — funcionários no Claude Code (via MCP) esperando [W] ───
// pessoa = humano da equipe; a sessão é o Claude Code trabalhando EM NOME dela (selo agente×humano do CcSessions)
const FORJA_AO_VIVO = [
  { pessoa:"Felipe",  nivel:"senior",  status:"aguardando", fazendo:"Plano PJBank pronto — espera seu aval",            custoHoje:"R$ 14,20", ha:"agora" },
  { pessoa:"Maiara",  nivel:"junior",  status:"executando", fazendo:"Corrigindo dark do drawer (3 arquivos)",           custoHoje:"R$ 6,75",  ha:"há 2 min" },
  { pessoa:"Luiz",    nivel:"artista", status:"aguardando", fazendo:"Screenshot da Oficina pronto pro F2",              custoHoje:"R$ 2,10",  ha:"há 9 min" },
  { pessoa:"Eliana",  nivel:"junior",  status:"offline",    fazendo:"—",                                               custoHoje:"R$ 0,00",  ha:"ontem 17:40" },
];
const FORJA_APROVACOES = [
  { id:"AP-306", tipo:"mod", esperaMin:180, pessoa:"Eliana", nivel:"junior", titulo:"NF-e: tratar rejeição 539 (duplicidade) no reenvio", modulo:"Fiscal", espera:"há 3 h", sessao:"cc-8790", vinculo:"T-136",
    resumo:"Reenvio com mesmo nNF gerava 539 em loop. Passa a consultar situação antes e reaproveitar autorização quando a SEFAZ já tem a nota.",
    arquivos:[{ f:"Modules/Fiscal/Services/NfeReenvioService.php", add:6, del:2 }],
    gates:{ "ui:lint":"green", conformance:"green", "e2e":"green" } },
  { id:"AP-309", tipo:"mod", esperaMin:65, pessoa:"Maiara", nivel:"junior", titulo:"Fix: drawer financeiro corta o valor no dark", modulo:"Financeiro", espera:"há 1 h", sessao:"cc-8815", vinculo:"T-151",
    resumo:"O hero do drawer usava cor fixa clara; no dark o valor sumia. Troquei pra token semântico e ajustei o contraste do sub-rótulo.",
    arquivos:[{ f:"resources/css/cockpit.css", add:4, del:1 }, { f:"resources/js/Pages/Financeiro/_components/TituloDrawer.tsx", add:22, del:6 }, { f:"resources/js/Pages/Financeiro/Index.tsx", add:8, del:2 }],
    gates:{ "ui:lint":"green", conformance:"green", "e2e":"amber" } },
  { id:"AP-311", tipo:"plano", esperaMin:25, pessoa:"Felipe", nivel:"senior", titulo:"Plano — migrar boletos pro gateway PJBank", modulo:"Financeiro", espera:"há 25 min", sessao:"cc-8812", risco:"médio", custoEst:"R$ 4–6",
    objetivo:"Tirar a emissão de boleto do banco atual (taxa maior, sem split) e ligar no PJBank mantendo a régua de cobrança intacta. Sem tocar título já emitido.",
    passos:[{ t:"Contrato de serviço BoletoGateway (interface + adapter atual)" }, { t:"Adapter PJBank com sandbox + testes de emissão/baixa" }, { t:"Feature flag por business_id — piloto ROTA LIVRE", tier0:true }, { t:"Migrar webhooks de baixa (idempotente, replay-safe)" }, { t:"Desligar emissão antiga após 2 ciclos verdes" }],
    escopo:["Modules/Financeiro/Services/Boleto/*", "Modules/Financeiro/Http/Webhooks/PjbankController.php", "config/gateways.php", "database/migrations/*_add_gateway_to_boletos.php"] },
  { id:"AP-310", tipo:"design", esperaMin:9, pessoa:"Luiz", nivel:"artista", titulo:"Fila de box da Oficina no visual novo", tela:"Oficina — fila de box", espera:"há 9 min", img:"audit-oficina.png",
    nota:"Re-skin da fila: cards de box com placa Mercosul, semáforo de etapa e drawer lateral. Roxo canon no chrome, sem cor crua. Pronto pro seu aprovo de screenshot." },
];

// ─── Tasks cross-frente (mock mcp_tasks; fonte única após a fusão PR-6) ───
const FORJA_TK = [
  { id: "T-1042", title: "Sombras e animações iguais em todas as telas", module: "Sistema", owner: "claude-code", sprint: "FA-2", priority: "P0", estimate_h: 6, blocked_by: [], status: "doing" },
  { id: "T-1055", title: "Planejamento abre vazio no sistema", module: "Equipe", owner: "felipe", sprint: "Q1", priority: "P0", estimate_h: 4, blocked_by: [], status: "review" },
  { id: "T-1039", title: "Tamanhos de letra iguais nas telas do Financeiro", module: "Financeiro", owner: "claude-code", sprint: "FA-2", priority: "P1", estimate_h: 8, blocked_by: ["T-1042"], status: "blocked" },
  { id: "T-1047", title: "Testar as telas principais a cada mudança", module: "Sistema", owner: "felipe", sprint: "Q1", priority: "P1", estimate_h: 5, blocked_by: [], status: "doing" },
  { id: "T-1050", title: "Conferir a nota na Receita antes de reenviar", module: "Fiscal", owner: "eliana", sprint: null, priority: "P1", estimate_h: 3, blocked_by: [], status: "review" },
  { id: "T-1051", title: "Valor cortado na gaveta do título, no tema escuro", module: "Financeiro", owner: "maiara", sprint: null, priority: "P1", estimate_h: 2, blocked_by: [], status: "doing" },
  { id: "T-1052", title: "Fila de box da Oficina no visual novo", module: "Oficina", owner: "luiz", sprint: "FA-2", priority: "P2", estimate_h: 6, blocked_by: [], status: "review" },
  { id: "T-1031", title: "Atalhos de teclado na conversa da Jana", module: "Jana", owner: "claude-code", sprint: null, priority: "P2", estimate_h: 4, blocked_by: [], status: "done" },
  { id: "T-1044", title: "Escolher a cor do selo de tarefa interna", module: "Sistema", owner: "wagner", sprint: null, priority: "P2", estimate_h: 1, blocked_by: [], status: "todo" },
  { id: "T-1048", title: "Trocar o nome antigo do guia visual", module: "Sistema", owner: "claude-code", sprint: null, priority: "P2", estimate_h: 1, blocked_by: [], status: "todo" },
  { id: "T-1036", title: "Busca por assunto na base de conhecimento", module: "KB", owner: null, sprint: null, priority: "P2", estimate_h: 12, blocked_by: [], status: "backlog" },
  { id: "T-1053", title: "Levantar o que o Fiscal já faz", module: "Fiscal", owner: "claude-cc", sprint: null, priority: "P1", estimate_h: 3, blocked_by: [], status: "todo" },
  { id: "T-1029", title: "Cobrança recorrente no visual novo", module: "Cobrança", owner: "claude-code", sprint: null, priority: "P2", estimate_h: 6, blocked_by: [], status: "done" },
  { id: "T-1054", title: "Data da última medição no painel de saúde", module: "Sistema", owner: null, sprint: null, priority: "P3", estimate_h: 2, blocked_by: [], status: "backlog" },
];

window.FORJA = {
  ACTORS: FORJA_ACTORS, PHASES: FORJA_PHASES, TYPES: FORJA_TYPES,
  ONDAS: FORJA_ONDAS, ISSUES: FORJA_ISSUES, CHANGELOG: FORJA_CHANGELOG, GATES: FORJA_GATES, STATUS: FORJA_STATUS,
  MCP_TOOLS: FORJA_MCP_TOOLS, MCP_TOKENS: FORJA_MCP_TOKENS, MCP_AUDIT: FORJA_MCP_AUDIT,
  HANDOFFS: FORJA_HANDOFFS, HANDOFF_HEARTBEAT: FORJA_HANDOFF_HEARTBEAT, AGENT_STATS: FORJA_AGENT_STATS,
  AO_VIVO: FORJA_AO_VIVO, APROVACOES: FORJA_APROVACOES, TK: FORJA_TK,
};
