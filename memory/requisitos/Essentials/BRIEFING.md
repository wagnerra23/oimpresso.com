---
id: requisitos-essentials-briefing
module: Essentials
status: shared-infra
status_nota: "shared infrastructure backend HRM (em prod, cross-business)"
piloto: "N/A (utilitário interno cross-business — Todo/Leave/Documents usados por todos)"
last_review: 2026-05-16
updated_at: "2026-12-31"
owner: W
parent_adr: 0011
related_adrs: [0011-alinhamento-padrao-jana, 0093-multi-tenant-isolation-tier-0, 0358-doutrina-de-teste-tenant-98-supersede-0101, 0153-module-grade-rubrica-v1, 0155-module-grade-v3-sub-dimensoes-gate-ci, 0156-module-grade-v3-errata-otel-helper-na-justified]
nota_atual_v2: "~50-55/100 (injusto — D5 penaliza utilitário compartilhado)"
nota_esperada_v3: "~70-80/100 pós-PR4 na_justified D5 declarado"
na_justified: [D5]
---

# BRIEFING — Modules/Essentials

> Estado consolidado 1-pager · canon vivo (atualizado a cada PR mergeado que toque o módulo via skill `brief-update`) · Wave Massive 2026-05-16 + Wave 5 re-try `na_justified` D5 · refresh frescor 2026-07-18 (hardening XSS + tenant-gate write + charters + defer-guard)

## O que é

**Modules/Essentials** é o módulo base UltimatePOS herdado, oferecendo capacidades horizontais HRM (Human Resource Management) + Todo + Project legacy + Calendar Reminder + Document Sharing pro núcleo oimpresso. **Uso medido em 2026-12-31 (produção, só leitura):** nenhuma tarefa, mensagem, documento ou lembrete novo em 90 dias, em nenhuma empresa. O módulo continua necessário: feriados, licenças, metas, folha e as tarefas do aplicativo das lojas moram nele.

Origem: módulo opcional UltimatePOS v6 — preservado intencionalmente como **shared infrastructure** entre verticais (Vestuario, ComunicacaoVisual, OficinaAuto). Não é foco de competitividade vs mercado; é fundação que outros módulos vertical-específicos consomem.

## Capacidades (alto nível)

| Capacidade | Status | Notas |
|---|---|---|
| Todo (gestão de tarefas) | ✅ em prod | Status + prioridade + atribuídos + comentários + anexos. Criação passa por `TodoService::criar` desde #9962 ([ADR 0440](../../decisions/0440-jana-propoe-acao-usuario-confirma.md)); a Jana propõe a tarefa na conversa e o usuário confirma antes de gravar (#12561). A tarefa pode ser ligada a uma Ordem de Serviço, de qualquer das quatro origens (US-ESS-024) |
| Licenças | ✅ em prod | Pendente → aprovada/rejeitada, saldo conferido no servidor (`LeaveBalanceService`, no pedido e na aprovação). O Ponto lê a licença aprovada de `essentials_leaves` na apuração. Licença pendente vira cartão da Jana que só avisa, sem o motivo; a decisão continua em `/hrm/leave` (UC-MOTOR-522) |
| Tipos de licença | ✅ em prod | Limite por tipo, marca "conta como férias (CLT)" (#9829, US-PONTO-018); criar/editar em painel lateral (#10032) |
| Folha CLT — modelo de verba | 🟡 só backend | Rubrica, vigência, competência e item (US-ESS-015, #10031). A tela de folha segue em Blade e o cálculo está bloqueado até o motor CLT; não há ponte com o Financeiro |
| Departamentos e Cargos | ✅ em prod | Abas no RH (#11637), servidas pela tela core de Taxonomias |
| Painel do RH | ✅ em prod | Licenças aprovadas, feriados e equipe por setor; sem presença e sem folha |
| Documents + Share | ✅ em prod | Upload + share por usuário |
| Reminder | ✅ em prod | CRUD calendário pessoal |
| Attendance (ponto) | ⛔ cedida ao Ponto | Desde 2026-09-24 ([ADR 0014](../../decisions/0014-essentials-pontowr2-integracao.md) emenda, D1 [W]): rotas `/hrm/attendance*` viram 301 pro Ponto, botão de entrada/saída do cabeçalho removido, API `clock-in`/`clock-out` do Connector responde 410, cron `pos:autoClockOutUser` desagendado, 5 chaves de presença das Configurações aposentadas. Dado de `essentials_attendances` ainda não migrado (PR próprio) |
| HRM (allowance/deduction/shift/payroll) | 🟡 legacy | Backlog ADR feature-wish para evolução. **Turnos (`/hrm/shift`) cederam ao Ponto em 2026-09-29** (D4 [W], ADR 0014 emenda 2026-09-29): as rotas viram 301 para `/ponto/escalas`; o dado de `essentials_shifts` fica até o PR de migração. O `ShiftController`, o `AttendanceController`, as views de presença, o `ImportarPresencaJob` e o worker da fila `attendance-import` no Kernel saíram em 2026-12-22 (Essentials lote 8): estavam inalcançáveis atrás dos 301. O total do contracheque é recalculado no SERVIDOR desde 2026-09-05 (`PayrollTotalCalculator`); antes vinha somado do navegador. Uso real da folha: rode `SELECT business_id, COUNT(*) FROM transactions WHERE type='payroll' GROUP BY business_id` — em 2026-09-05 eram 2 registros, ambos em biz=1 e zerados |
| Metas de venda | ✅ em prod | Faixas por colaborador, validadas no servidor; sem DataTables desde a onda F |
| Feriados | ✅ em prod | Por business e por loja; o Ponto e o prazo da Produção leem (`CalendarioDaEmpresaService`, US-PCP-028) |
| KnowledgeBase | 🟡 legacy | Fora do menu por ramo desde 2026-12-29 ([W]): os manuais moram na `/kb`, e o endereço antigo abre a `/kb` para quem a tem no menu (`?classico=1` abre a lista antiga, onde se cria e edita); `content` sanitizado server-side via `App\Util\HtmlSanitizer::clean` (HTMLPurifier) antes do render — #2895. Livro restrito barra também quem chega pelo link (abrir, editar, salvar, apagar e criar item): entram autor, lista de acesso e administrador da empresa |
| Message | 🟡 legacy | Mensagens internas — sobreposição com Modules/Jana ConvSidePanel; stored-XSS do chat corrigido (render como texto) — #2891 |

## Mudanças materiais desde 2026-06-13 (refresh 2026-07-18)

Módulo estável — **zero feature nova**; a leva desde jun foi **hardening de segurança + robustez de tela** (verificado no código, não só no log):

- **Tenant-gate em writes com id cru (Tier 0):** `SalesTargetController::saveSalesTarget` (`SalesTargetController.php:109`) e `ShiftController::postAssignUsers` (`ShiftController.php:298,301`) recebiam `user_id`/`shift_id` do body sem validar business → `create`/`updateOrCreate` cross-tenant (o backstop de scope só cobre SELECT, não INSERT). Fix: `User::where('business_id',$biz)->findOrFail(...)` + `abort_unless(uid ∈ users do business, 403)` antes do write (#4514, follow-up #4474). Zero delta de valor/estoque — só barra id cross-tenant.
- **Hardening XSS (série):** KB sanitiza `content` via `HtmlSanitizer::clean` (HTMLPurifier) antes do `dangerouslySetInnerHTML` (#2895); chat de Messages corrige stored-XSS renderizando como texto (#2891); Todo + endereço removem `dSIH` de campos de dado (#2893); regressão coberta em `KnowledgeXssSanitizationTest` + `SecurityHardeningTest` (#2897).
- **10 telas ganharam charter DRAFT** (antes sem contrato — #4137). Total atual: `git ls-files 'resources/js/Pages/Essentials/**/*.charter.md' 'resources/js/Pages/Essentials/*.charter.md' | wc -l` (não fixado aqui: apodrece).
- **Defer-crash guard (5 telas):** Documents/Holidays/Messages/Knowledge/Todo Index desreferenciavam props `Inertia::defer` no first render → tela branca (TypeError). Fix: props opcionais + `?./?? []` + `<Deferred fallback>` (#3867). Perf D-14: partial reload `only:` em Holidays/Todo (#3898).

## Usabilidade das telas (lote 2026-12-12)

- Formulários de Tarefa e de Base de conhecimento passaram a ter **um** formulário cada (`Pages/Essentials/_components/TodoFormulario.tsx`, `KbFormulario.tsx`), com PageHeader canon em modo foco, seletor de usuários com busca (`SeletorUsuarios.tsx`), aviso ao sair sem salvar e Ctrl+S (`formulario.ts`).
- Configurações (`/hrm/settings`) segue os cartões e rótulos do protótipo `hrm-extras.jsx`, com erro por campo e barra de salvar fixa.
- Tipos de licença ganhou busca e "Cadastrar o primeiro tipo"; Metas mantém o diálogo aberto com o motivo quando o servidor recusa as faixas; Mensagens avisa quando perde a conexão e não apaga o texto de um envio que falhou.
- Status e prioridade de tarefa usam as variantes de estado do DS (sem cor crua).
- Notas por tela: `memory/governance/scorecards/screens/essentials-*.yaml`.

## Usabilidade das telas (onda F, 2026-12-14 — só apresentação)

- Lembretes, Feriados, Documentos, Mensagens, Tarefa (detalhe) e Base de conhecimento (leitura) entraram no PageHeader canon; Documentos e Tarefa (detalhe) usam o `SubNav` do DS nas abas.
- Toda carga deferida do módulo passa pelo portão `_components/EssentialsFalhaDeCarga.tsx` (detector `useFalhaDeferida` do DS) em volta do `<Deferred>`: falhou, aparece o motivo e "Tentar de novo".
- Base de conhecimento (leitura): caminho Livro › Seção › Artigo, Anterior/Próximo, índice em gaveta no celular.
- Lembretes: agenda do mês filtrável, atalhos N e /, dia vazio cria lembrete já naquela data.
- Feriados e Documentos: botões de ícone com nome acessível, vazio que diz o próximo passo, busca em Documentos, cartões no celular em Feriados.

## Backend da onda F (onda F-backend, 2026-12-14)

- Metas (`/hrm/sales-target`): saiu o ramo `ajax()`/DataTables do `SalesTargetController@index` — a Blade que o consumia não existe desde 2026-10-05. A rota só responde a Page; a lista vem pela prop adiada `paginator`. Nenhum número mudou (UC-METAS-07 compara as faixas com o banco).
- Lembretes: `reminders` virou `Inertia::defer` com skeleton e portão de falha (UC-EREM-05).
- Mensagens: o polling de `get-new-messages` não mantém relógio armado com a aba oculta; ao voltar, busca na hora (UC-EMSG-04). Centrifugo **não** entrou: não há canal por business do Essentials nem publicação no envio (o cliente/token do repo é do Whatsapp).
- Documentos: `size_bytes` lido do arquivo em `documents/` no disco, coluna **Tamanho** na aba Arquivos, "—" para arquivo ausente (UC-EDOC-05).
- Base de conhecimento (leitura): Anterior/Próximo com `prefetch="mount"` (UC-EKBS-03).

## Depois da onda F (2026-12-15 a 2026-12-22)

- Quatro rotas da onda F respondiam 500 quando abertas sem parâmetros; corrigido (#12461).
- Tarefa nova pela conversa da Jana: a Jana monta a proposta, o usuário confirma e o `TodoService::criar` grava (#12561).
- Feriado, licença, lembrete e tarefa usam a data de hoje de Brasília também depois das 21h (#12934).

## Tarefas no menu (2026-12-31)

- No menu por ramo, tarefa tem um lugar só: as Tarefas da Jana ([W]). A lista de tarefas, os lembretes, as mensagens e os documentos saíram do RH; a busca acha e o endereço abre (UC-SHELL-38). O menu anterior não mudou.
- Hoje as Tarefas da Jana só chegam ao dono e a quem responde por uma área; ela não mostra as tarefas deste módulo.
- O Calendário abre a tarefa clicada e leva à tela de criar, só para quem pode criar (UC-ETDC-09, UC-ETDS-08).

## Tarefas na Produção (2026-12-31)

- A aba Tarefas da Produção (US-PCP-037) lê e muda as tarefas daqui pelo contrato `TarefasDaProducao` (`TarefasNaProducao`). Quem coordena a produção vê também as tarefas das OS que pode ver. Nada mudou nas telas deste módulo.

## Arquitetura

- Controllers em `Modules/Essentials/Http/Controllers/` (conte com `ls`); `AttendanceController` e `ShiftController` saem no #13117, e as rotas antigas seguem como 301 para o Ponto ([SCOPE](SCOPE.md))
- **18 Entities** em `Modules/Essentials/Entities/` — Models **sem global scope** (legado UltimatePOS); isolamento via `where('business_id', auth user business_id)` no Controller
- **2 arquivos rota** em `Modules/Essentials/Routes/` (web.php, api.php) — ⚠️ ainda usa strings legacy `'ToDoController'` em alguns lugares (technical debt; ver [rules/routes.md](../../../.claude/rules/routes.md))
- **Stack middleware UltimatePOS canônico:** `['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu']`
- **Tables:** `essentials_to_dos`, `essentials_leaves`, `essentials_documents`, `essentials_document_shares`, `essentials_reminders`, `essentials_attendances`, `essentials_messages`, `essentials_user_shifts`, `essentials_holidays`, `essentials_payroll_groups`, `essentials_user_sales_targets`, `essentials_knowledge_bases` etc — todas com `business_id` indexado

## Risco multi-tenant Tier 0

**Models sem global scope canônico** = isolamento depende do Controller filtrar `business_id`. Wave Massive 2026-05-16 adicionou suíte Pest cobrindo 5 cenários (list/show/edit/delete/complete) pra Todo + Leave, garantindo regressão = CI quebra.

**Refino 2026-07-18 (#4514):** parte dos models adotou backstop de scope (cobre **SELECT**), mas `create`/`updateOrCreate` com id vindo do body **não** passam pelo backstop → o buraco de write cross-tenant (SalesTarget/Shift) foi fechado com gate explícito de tenant (`findOrFail` scoped + `abort_unless`). Segue a regra: toda nova rota de write que aceite `*_id` do request precisa do gate — o global-scope não substitui.

**Refs:** [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) (Tier 0 IRREVOGÁVEL) · [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) (testes no tenant fictício 98)

## Cobertura de testes

Os testes moram em `Modules/Essentials/Tests/Feature/` e `tests/Feature/Essentials/`. Para o número atual:
`git ls-files 'Modules/Essentials/Tests/Feature/*.php' 'tests/Feature/Essentials/*.php' | wc -l`. A prova de cada caso de uso
está nos `*.casos.md` das telas (`npm run casos:report`). Retrato antigo: 38 casos em 2026-05-16, 14 arquivos em 2026-07-18.

## Score module-grade (v3 pós-PR4)

| Versão | Score | Observação |
|---|---|---|
| v2 (pré-PR4) | ~50-55/100 | Penalizava D5 (cliente externo) — utilitário shared sem piloto único |
| **v3 (pós-PR4)** | **~70-80/100** (esperado) | `na_justified` D5 declarado no SPEC → rubrica v3 redistribui peso (ADR 0156) + ratio Pest ainda médio |

**`na_justified` declarado no SPEC:**
- **D5 (cliente externo):** utilitário HRM compartilhado backend (Todo/Leave/Documents/Reminder) consumido cross-business sem cliente externo único piloto. biz=4 usa diariamente mas não é "cliente paying Essentials" — paga oimpresso ERP completo.

## Nota CAPTERRA

35/100 em 2026-05-16, antes da Wave Massive. Vencida: nenhuma auditoria Capterra depois disso.

## Próximos passos (sugestões — não tasks ainda)

1. SPEC: US para o código que ainda não tem (folha, vales e descontos, feriados, painel, tipos, licenças, calendário da empresa, tarefa pela Jana). Presença e turno não entram: são do Ponto
2. Charters seguem todos `draft`. Próximo: promover a `live` com `.casos.md` e teste que cite o UC
3. Auditar duplicação Message vs Jana ConvSidePanel — possível candidato a deprecation (Message já teve stored-XSS fechado #2891)
4. Migrar os `Route::resource` restantes (`web.php:28` `'ToDoController'`, `:94` `'EssentialsHolidayController'`) pra FQCN — o grosso já usa `::class` (42 refs), sobram só esses resources (rule [routes.md](../../../.claude/rules/routes.md))

## Cliente piloto

ROTA LIVRE usa Tarefas, Licenças, Lembretes e Documentos no dia a dia. Testes rodam no tenant fictício 98, nunca no do cliente ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).

## Refs

- [SPEC.md](SPEC.md) — User Stories + R-ESSE-NNN
- [ARCHITECTURE.md](ARCHITECTURE.md), [GLOSSARY.md](GLOSSARY.md), [RUNBOOK.md](RUNBOOK.md)
- [audits/](audits/) — auditorias históricas
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) Multi-tenant Tier 0
- [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) Testes no tenant 98
- [ADR 0011](../../decisions/0011-alinhamento-padrao-jana.md) Padrão módulos referência
- [ADR 0155](../../decisions/0155-module-grade-v3-sub-dimensoes-gate-ci.md) Rubrica v3 sub-dimensões / `na_justified`
- [ADR 0156](../../decisions/0156-module-grade-v3-errata-otel-helper-na-justified.md) Errata v3 (OTel helper `na_justified`)

---

**Atualizado:** 2026-12-22 pela auditoria do Essentials (lote 5.1) — entram folha CLT (US-ESS-015, #10031), "conta como férias" (#9829), tipo em painel lateral (#10032), `TodoService::criar` (#9962), Departamentos e Cargos (#11637), tarefa pela Jana (#12561) e os PRs #12461 e #12934; contagens de charter e teste viram comando; testes apontam a ADR 0358.
**Próximo update esperado:** quando o próximo PR do módulo mergear.
