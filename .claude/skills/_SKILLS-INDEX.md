# Skills Index — GERADO (não editar à mão)

> ⚙️ **Auto-gerado** por `scripts/governance/skills-index-generate.mjs` a partir do frontmatter de `.claude/skills/*/SKILL.md` (fonte única — US-GOV-052 P31).
> Regenerar: `node scripts/governance/skills-index-generate.mjs --write`. Convenção de tiers: ADR 0095 · recalibração 5 núcleo + auto-trigger: ADR 0225.

## Resumo
- **78** skills · Tier A **5** (5 núcleo + 0 dormente) · Tier B **63** · Tier C **10**
- Auto-trigger explícito: 10 (session_start 2 · path 5 · intent 1 · on_demand 2)
- Destacadas no bloco do CLAUDE.md: 13 (entre marcadores AUTO:SKILLS)

## Resumo das destacadas
- **commit-discipline** _(tier A)_ — 1 PR = 1 intent, ≤300 linhas, conventional commits
- **hostinger-dns-autonomy** _(tier A)_ — não escalar pro Wagner ação automatizável
- **incident-done-checklist** _(tier A)_ — DoD com smoke real ANTES de declarar pronto (R1)
- **memory-first-secret-search** _(tier A)_ — consultar `_INDEX-SECRETS` antes de buscar token
- **multi-tenant-patterns** _(tier A)_ — Tier 0 isolation (`business_id` global scope) — [ADR 0093](../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
- **brief-first** _(session_start)_ — força brief-fetch no início
- **charter-first** _(path)_ — dispara ao editar `.tsx` com `.charter.md`
- **constituicao-ui-aware** _(path)_ — Constituição UI v2 + PT aplicável + PRE-MERGE-UI antes de Edit em Pages/Components/css ([ADR UI-0013](../../memory/requisitos/_DesignSystem/adr/ui/0013-constituicao-ui-v2-camadas.md))
- **mcp-first** _(intent)_ — tools MCP antes de filesystem
- **mwart-comparative** _(path)_ — gate visual F1.5 + protótipo no git (V4, ADR 0438; [`memory/reference/prototipo-ui/PROTOCOL.md`](../../memory/reference/prototipo-ui/PROTOCOL.md)). Orquestra Claude Design plugin (design-critique + design-system + design-handoff + ux-copy + accessibility-review + research-synthesis). 15 dimensões + gate visual via CI ([ADR 0241](../../memory/decisions/0241-loop-design-cowork-code-autonomo-zero-humano.md) emenda 0107; Protocolo v2 [ADR 0282](../../memory/decisions/0282-protocolo-v2-colapso-ratificacao.md)); merge de `.tsx` segue humano ([ADR 0283](../../memory/decisions/0283-handoff-loop-zero-paste.md)) — [ADR 0114](../../memory/decisions/0114-prototipo-ui-cowork-loop-formalizado.md) + [ADR 0107](../../memory/decisions/0107-emendation-0104-visual-comparison-gate-f3.md) + [ADR 0109](../../memory/decisions/0109-claude-design-plugin-integrado-processo-mwart.md)
- **mwart-process** _(path)_ — único caminho Blade→Inertia (5 fases) — [ADR 0104](../../memory/decisions/0104-processo-mwart-canonico-unico-caminho.md)
- **preflight-modulo** _(path)_ — dispara em Edit `Modules/<X>/`
- **session-start-check** _(session_start)_ — whats-active pós-brief — detecta sessão paralela tocando o mesmo path ([ADR 0119](../../memory/decisions/0119-paralelismo-sessoes-whats-active-tier-1.md))

## Todas as skills (78)
| Skill | Tier | auto_trigger | enabled | Descrição (início) |
|---|---|---|---|---|
| alinhar-tela | B | — | sim | "Use quando Wagner pedir 'alinhar a tela X', 'ligar a máquina da tela Y', 'o que já tem pronto e o que falta na tela … |
| aplicar-prototipo | B | — | sim | "ATIVAR quando Wagner pedir para comparar ou aplicar protótipo no produto, inclusive várias telas. A fonte do protóti… |
| audit-constituicao | C | — | sim | "ATIVAR quando user pedir 'audit pós-constituição', '/audit-constituicao', 'consolidação geral', 'revisão geral desde… |
| audit-to-backlog | B | — | sim | "ATIVAR quando user pedir 'transformar audit em tasks', 'levar audit X pro backlog', 'criar tasks do audit', '/audit-… |
| automem-pending | B | — | sim | "BLOQUEADOR — quando user mencionar tópico/módulo OU Edit/Read em path com auto-mem stale pendente migração (ADR 0061… |
| avaliar-modulo | B | — | **false (dormente)** | "APOSENTADA (ADR 0399). NÃO ATIVAR: module:grade não existe mais. Estado de módulo: BRIEFING, module-surface.mjs ou a… |
| brief-first | B | session_start | sim | "BLOQUEADOR. Antes de qualquer outra ação no projeto, chame a tool MCP brief-fetch (estado consolidado, ~3k tokens; o… |
| brief-update | B | — | sim | "Use SEMPRE depois de commit/merge de PR que altere capacidades, diferenciais, score Capterra, UX visível, ou gaps de… |
| charter-first | B | path | sim | "BLOQUEADOR — ANTES de editar qualquer .tsx que tenha .charter.md ao lado (ex Index.tsx + Index.charter.md), chame to… |
| charter-write | B | — | sim | "ATIVAR quando user pedir 'criar charter da tela X', 'escrever charter pra /caminho', 'gerar charter de Index.tsx Y',… |
| cliente-discovery | B | — | sim | "ATIVAR quando Wagner pedir /cliente-discovery, 'entrevistar cliente X', 'fazer discovery do cliente Y', 'criar perso… |
| cockpit-runbook | C | — | sim | "Use para escrever RUNBOOK de tela ou módulo React/Inertia ('runbook da tela X', 'receita', 'documenta a Inbox') ou a… |
| commit-discipline | A | — | sim | "Use ANTES de git commit ou git push em qualquer PR do oimpresso. Garante 1 PR = 1 intent, ≤300 linhas, conventional … |
| comparar-design-prod | B | — | sim | "BLOQUEADOR. Use sempre que comparar design ou protótipo com a tela em produção, ou antes de declarar que estão iguai… |
| comparativo-do-modulo | B | — | sim | "ATIVAR quando user pedir 'comparar módulo X com mercado', 'auditar escopo do módulo Y', 'o que falta no módulo Z vs … |
| constituicao-ui-aware | B | path | sim | "Use antes de Edit/Write em Pages/*.tsx, Components/shared ou cockpit.css/inertia.css, ou ao criar tela: traz a Const… |
| cowork-prototype-replication | B | — | sim | "ATIVAR quando user pedir 'fazer layout estado-da-arte', 'replicar protótipo Cowork', 'espelhar visual-source.html', … |
| criar-modulo | B | — | sim | "Use ao criar novo módulo Laravel modular (nWidart) no oimpresso — qualquer pasta nova em `Modules/<Nome>/`, ou pedid… |
| criar-staging | B | — | sim | "ATIVAR quando user pedir 'criar staging', 'ambiente de homologação/homolog', 'replicar produção pra teste', 'subir/r… |
| curador | B | — | sim | "ATIVAR quando user pedir 'ingerir conhecimento', 'triar D:\\\\Conhecimento', 'organizar arquivos do computador', 'le… |
| design-deep-analysis | B | — | sim | "ATIVAR quando Wagner pedir /design-deep <persona-slug>, 'analisar visualmente tela X pra persona Y', 'design profund… |
| design-memoria-reprocess | B | — | sim | "Use quando mudar doc de design, ADR UI, golden de arquétipo ou token, ou ao pedir 'reprocessar índice de design', 'a… |
| doc-projeto-abas | B | — | sim | "ATIVAR quando o Wagner pedir um documento de projeto no Claude Docs (plano, manual, análise, levantamento, 'o que fa… |
| encerrar-sessao | B | — | sim | "Use quando o usuário encerrar ('fim de sessão', 'vamos parar', 'salvar tudo', 'continua depois', 'tchau', 'valeu') o… |
| feedback-capture | B | — | sim | "ATIVAR quando Wagner colar feedback de cliente real OU disser 'Daniela reclamou X', 'Larissa pediu Y', 'Kamila falou… |
| feedback-dashboard | B | — | sim | "ATIVAR quando Wagner pedir '/feedback-dashboard', 'mostra feedback', 'como está o feedback', 'que feedback tem abert… |
| funcao-scorecard | B | — | sim | "ATIVAR quando [W] pedir 'o que você acha dessas funções', 'concorda com essa função?', 'avalie as funções do <arquiv… |
| gerente-fila | B | — | sim | "ATIVAR quando Wagner pedir 'gerencie o merge', 'gerente da fila', 'cuida da fila de PRs', 'placar dos playbooks', 'q… |
| gerente-usabilidade | B | — | sim | "ATIVAR quando Wagner pedir 'gerente de usabilidade', 'usabilidade do sistema inteiro', 'suba a nota de todas as tela… |
| governance-pr-summary | B | — | sim | "Use APÓS o merge de PR que toca Modules/<X>/ (passo 7, injeção local). Os passos 1 a 6 (Module Grade) estão mortos p… |
| hostinger-dns-autonomy | A | — | sim | "BLOQUEADOR. Use antes de pedir ao Wagner para mexer em DNS, hPanel ou qualquer painel da Hostinger: traz a API de DN… |
| incident-done-checklist | A | — | sim | "BLOQUEADOR. Use antes de declarar incidente fechado, 'está pronto', 'funcionando', 'deployed' ou 'validado': exige s… |
| inertia-defer-default | B | — | sim | "Use antes de editar Controller que chama Inertia::render: props com consulta pesada (paginate, count, agregação, HTT… |
| jana-arch | B | — | sim | "Use ao trabalhar em Modules/Jana/ ou ao tocar memória/IA do projeto. Carrega arquitetura canônica do Copiloto (ADRs … |
| jana-brief-concierge | B | — | sim | "ATIVAR quando user (Wagner) colar/citar um JSON com chaves `version`, `business_id`, `sources` (vendas/inadimplencia… |
| jana-recall-flow | B | — | sim | "Use ao tocar Modules/Jana/Services/Memoria/, ContextSnapshotService, recall hybrid (Meilisearch + HyDE + reranker), … |
| mcp-first | B | intent | sim | "ATIVAR antes de Read/Glob/Grep em memory/, ler ADR/session/spec do projeto, buscar conhecimento canônico do oimpress… |
| memory-first-secret-search | A | — | sim | "BLOQUEADOR. Use ANTES de buscar token, API key, senha, chave SSH ou qualquer segredo: consulte primeiro memory/_INDE… |
| memory-schema-preflight | B | — | sim | "Use ANTES de Write/Edit ou commit em SPEC, RUNBOOK, BRIEFING, decisions, sessions, handoffs, reference ou charter: t… |
| memory-sync | B | — | sim | "ATIVAR após criar/editar arquivo em memory/, atualizar SPEC.md/TEAM.md, salvar ADR/session log, ou usar trigger 'sal… |
| meta-skill-roi-erp-autonomo | C | — | sim | "Use ao criar skill nova, usar skill:scaffold ou perguntar 'isso vira skill?'. Aplica 4 testes de validade e recusa o… |
| migracao-blade-react | B | — | sim | "ATIVAR quando user pedir 'migrar tela X', 'migrar Blade pra React', 'substituir o layout React pelo Claude Design', … |
| migrar-modulo | B | — | sim | "Use ao mover, renomear, ou extrair controller/módulo Laravel modular existente em `Modules/<X>/` — qualquer `git mv … |
| migration-status | B | — | sim | "ATIVAR quando user pedir 'status migração', '% migrado {módulo}', 'tabelas Firebird', 'status da migração por tabela… |
| module-completeness-audit | B | — | sim | "ATIVAR antes de marcar US como `done` (`tasks-update task_id:US-XXX-NNN status:done` ou `tasks-update from:review to… |
| module-grades-gate | C | — | **false (dormente)** | "⚰️ APOSENTADA (ADR 0399, 2026-09-15) — NÃO ATIVAR: o gate, o baseline e o comando `module:grade` foram deletados; ap… |
| multi-tenant-patterns | A | — | sim | "Use ao criar ou alterar Model, Controller, Service, Job, Command ou Migration com dado de negócio (qualquer coisa co… |
| mwart-comparative | B | path | sim | "Use antes de codar Page Inertia em migração Blade→React sem visual-comparison.md ao lado, ou ao pedir 'comparativo v… |
| mwart-process | B | path | sim | "Use SEMPRE que o trabalho envolva migrar tela Blade legacy → Inertia/React no oimpresso (MWART). Carrega o processo … |
| mwart-quality | B | — | sim | "Use ANTES de criar/editar tela MWART (Module Web App React Transition Blade→Inertia/React) no oimpresso. Ativa quand… |
| officeimpresso-financial-snapshot | B | — | sim | "ATIVAR quando user pedir 'analisar receita do cliente X', 'snapshot financeiro de {cliente OfficeImpresso}', 'compar… |
| officeimpresso-source-analysis | B | — | sim | "ATIVAR quando precisar entender comportamento real de uma tela/feature do OfficeImpresso legacy (Delphi WR Comercial… |
| oimpresso-cc-watcher-setup | C | — | sim | "Configura o watcher local do Claude Code que sincroniza ~/.claude/projects/*.jsonl com o MCP server do oimpresso (cc… |
| oimpresso-stack | C | — | sim | Use ao iniciar trabalho no oimpresso ou ao entrar num módulo novo. Carrega o primer da stack canônica (Laravel 13.6, … |
| oimpresso-team-onboarding | C | — | sim | "Configura ou valida acesso ao MCP server da empresa oimpresso (Wagner/Felipe/Maiara/Luiz/Eliana). Ativa quando dev n… |
| pageheader-canon | B | — | sim | "ATIVAR ao aplicar o PageHeader canon (ADR 0180/0182/0189/0190) num módulo — user pede 'aplicar pageheader canon no m… |
| personas-resolve | B | — | sim | "BLOQUEADOR. Use ANTES de Edit/Write em Pages/**/*.tsx ou de criar tela: descobre a persona da tela (charter, mapa po… |
| pr-ui-judge-manual | C | — | sim | "Use quando Wagner pedir 'avaliar PR <número> contra Constituição UI v2', 'rodar judge no PR X', 'review semântico do… |
| pre-adr-introspect | B | — | sim | "Use ANTES de escrever ADR nova, propor schema, padrão arquitetural ou mecanismo novo (medidor, gerador, catraca, scr… |
| pre-decisao-git-first | B | — | sim | "Use ANTES de interromper o Wagner com dúvida ('devo usar X ou Y?', 'onde fica', 'isso já existe?'): resolva primeiro… |
| precisao-literal | B | — | sim | "ATIVAR quando user pedir 'compare com o protótipo', 'avalie precisão', 'que % literal', 'ficou idêntico?', 'compare … |
| preflight-modulo | B | path | sim | "BLOQUEADOR. Use ANTES de Edit/Write em Modules/<X>/: ler SPEC, RUNBOOK, CAPTERRA, charter e ADRs do módulo; seguir a… |
| proxmox-docker-host | C | — | sim | "Use ao mexer com infra Proxmox/CT 100/containers Docker do oimpresso. Carrega receitas: subir novo subdomínio Traefi… |
| publication-policy | B | — | sim | "Use ANTES de qualquer git push, abertura/merge de PR, deploy em produção, mudança em .env de produção, ou postagem e… |
| reguas-do-sistema | B | — | sim | "ATIVAR quando Wagner pedir 'grade de réguas', 'onde sou fraco vs mercado', 'quais ideias estão acima do mercado', 'r… |
| runtime-rules-hostinger-ct100 | B | — | sim | "Use ANTES de SSH no Hostinger, composer install/update em servidor, criar git worktree em servidor, ou qualquer coma… |
| screen-grade | B | — | sim | "ATIVAR quando user pedir 'nota da tela X', 'gradear tela Y', '/screen-grade Sells/Create', 'qual a maturidade da tel… |
| sdd-avaliar | C | — | sim | "Use ANTES de promover qualquer gate SDD a required (calendário ADR 0275), AO FECHAR cada onda do programa SDD (Seman… |
| session-start-check | B | session_start | sim | "Use depois do brief-first em toda sessão: chama whats-active para ver se outra sessão do time mexe nos mesmos arquiv… |
| sidebar-menu-arch | B | — | sim | "Reconhecer, auditar e modificar a arquitetura do sidebar do AppShellV2 — DataController por módulo + agrupamento vis… |
| smoke-prod-evidence | B | — | sim | "ATIVAR antes de declarar 'funcionando', 'smoke OK', 'deploy ok', 'está rodando'. Trigger: user pergunta 'está funcio… |
| tela-smoke-pos-merge | B | — | sim | "ATIVAR após PR mergeado que toca resources/js/Pages/**/*.tsx OU quando Wagner pedir 'smoke a tela X', 'validar tela … |
| ticket-triage | B | — | sim | "ATIVAR quando user pedir 'analise esse ticket', 'triage', 'vale a pena atender X?', 'qual a prioridade', 'esse clien… |
| triagem-tickets-dev | B | on_demand | sim | "ATIVAR quando o usuário colar uma LISTA de tickets/pendências de desenvolvimento (várias telas ou módulos de uma vez… |
| ui-component-creator | B | — | sim | Use ao criar/modificar componentes React (Pages Inertia, sub-componentes em _components/, ou shareds em Components/sh… |
| validador-modulo | B | — | sim | "ATIVAR quando Wagner pedir 'valida o módulo X inteiro', 'confere a estrutura de <Mod> ligada ao protótipo', 'passe a… |
| wagner-protocol-enforce | B | on_demand | sim | "Protocolo do Wagner (R1 a R11): smoke real, cópia literal do design aprovado, 3 fases, multiempresa, PT-BR, empresa … |
| wagner-request-refiner | B | — | sim | "ATIVAR quando Wagner manda múltiplos pedidos curtos não-estruturados num mesmo turno (ex: lista com 3+ items, 'todo:… |
