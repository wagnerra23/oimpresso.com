---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Jana · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 101 |
| CU no SDD | 0 |
| Telas (.tsx) | 10 |
| Telas com `casos.md` | 10 |
| UC declarados | 225 |
| UC com teste que os cita | 223 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-COPI-076` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — ADRs formais split modular + Permission Registry + atualizar |
| `US-COPI-078` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Schema tipado KB — migration + validação webhook |
| `US-COPI-081` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Sprint 7 RAGAS — gate de medição Cycle 01 |
| `US-COPI-082` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Sprint 9 retrieval — diagnóstico nomic + fixes (recovery 0.1 |
| `US-COPI-083` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Sprint 9b — qwen3-embedding:0.6b + stopwords PT-BR (em par c |
| `US-COPI-084` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Slash command /ultrareview — code review adversarial automát |
| `US-COPI-085` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Hook block-destructive — guardrails Bash em produção |
| `US-COPI-086` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Hook pii-redactor — bloquear commit com PII (LGPD) |
| `US-COPI-088` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — BRIEF-A1 — Fix aggregator (in_flight + ADR DATE bug + activi |
| `US-COPI-089` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — BRIEF-A2 — Validar brief-fetch exposto + remover do Hostinge |
| `US-COPI-092` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — GUARD-01 — Schema snapshot Pest test + procedure_drift healt |
| `US-COPI-093` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — GUARD-02 — Pest audit ModuleScaffolding |
| `US-COPI-094` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — BRIEF-A2 follow-up — Remover brief-fetch do Hostinger MCP se |
| `US-COPI-096` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Setup Horizon — provider + auth gate superadmin + flag CT-on |
| `US-COPI-097` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — HealthSnapshotService — agregador 4 fontes em 1 JSON estável |
| `US-COPI-098` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — /governance Dashboard ganha "Saúde do Ecossistema" (pivot) |
| `US-COPI-099` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — HealthNarratorService — Brain A horário do Cockpit Saúde |
| `US-COPI-100` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — NarrarSaudeEcosistemaJob — Job hourly + schedule + escalatio |
| `US-COPI-107` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Onda 4 R1 — Reranker BGE-v2-m3 self-host CT 100 |
| `US-COPI-108` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Onda 4 L1 — Langfuse v3 self-host CT 100 (MULTIPLICADOR) |
| `US-COPI-109` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Onda 4 C1 — Charters S4 ativos (charter-fetch tool + Tier A) |
| `US-COPI-110` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Onda 5 K1 — Time-decay weighting recall (boost recente + dec |
| `US-COPI-111` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Onda 5 V1 — Roadmap timeline UI (SVAR Gantt MIT + sub-issues |
| `US-COPI-112` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Onda 5 H1 — Auto-skeleton handoff-draft (tool MCP) |
| `US-COPI-113` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Onda 5 S1 — Schema rígido CI validation (SPEC/RUNBOOK/Sessio |
| `US-COPI-115` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — LGPD jana:retention-purge artisan + DSR Art. 18 §VI + tool M |
| `US-COPI-116` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — RAGAS canary CI daily 06:00 UTC + 30 golden questions gate |
| `US-COPI-123` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Remover startMockStream da rota live /ia/dashboard (Cockpit  |
| `US-COPI-136` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Piso de context_recall no baseline (recall 0,3839 pode cair  |
| `US-COPI-137` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Eval online em 5% dos traces reais (hoje: zero avaliação no  |
| `US-COPI-138` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Heartbeat langfuse_trace_uptime_24h no HealthCheckCommand |
| `US-COPI-140` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Os 2 evals de staging da Jana nunca rodam sozinhos (schedule |
| `US-COPI-141` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Chat declara tools READ-ONLY (a capacidade — atrás de flag) |
| `US-COPI-142` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Flip da flag chat_tools + medição antes/depois (decisão [W]) |
| `US-COPI-144` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Modelo forte no chat (JANA_CHAT_MODEL cirúrgico) — mecanismo |
| `US-COPI-149` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — `tasks-create` afirma sucesso e o dado morre no próximo depl |
| `US-COPI-150` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Meta criada pelo caminho MANUAL nasce órfã — sem alvo, e por |
| `US-COPI-152` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Dono da empresa usa o próprio Claude como chefe de gabinete  |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-COPI-001 | `desconhecido` | Iniciar conversa com a Jana |
| US-COPI-002 | `desconhecido` | Enviar mensagem à Jana |
| US-COPI-003 | `desconhecido` | Receber propostas estruturadas |
| US-COPI-004 | `desconhecido` | Escolher proposta |
| US-COPI-005 | `desconhecido` | Arquivar conversa |
| US-COPI-010 | `desconhecido` | Listar metas ativas |
| US-COPI-011 | `desconhecido` | Ver detalhe de meta + série temporal |
| US-COPI-012 | `desconhecido` | Criar meta manualmente (sem chat) |
| US-COPI-013 | `desconhecido` | Editar meta |
| US-COPI-014 | `desconhecido` | Arquivar meta (soft delete) |
| US-COPI-020 | `desconhecido` | Adicionar período a uma meta |
| US-COPI-021 | `desconhecido` | Editar alvo de período |
| US-COPI-030 | `desconhecido` | Apuração automática por job |
| US-COPI-031 | `desconhecido` | Forçar reapuração manual |
| US-COPI-040 | `desconhecido` | Ver/editar fonte da meta |
| US-COPI-050 | `desconhecido` | Dashboard consolidado |
| US-COPI-060 | `desconhecido` | Listar alertas pendentes |
| US-COPI-061 | `desconhecido` | Configurar thresholds |
| US-COPI-070 | `desconhecido` | Dashboard de custo IA |
| US-COPI-071 | `desconhecido` | Definir orçamento mensal de IA |
| US-COPI-072 | `desconhecido` | Bloquear chamada IA quando orçamento estourar |
| US-COPI-073 | `desconhecido` | Listar conversas do business (admin) |
| US-COPI-074 | `desconhecido` | Visualizar conversa em modo read-only (admin) |
| US-COPI-075 | `desconhecido` | Card "Status do orçamento" no chat |
| US-COPI-077 | `superseded` | ContextForTaskService consumir tasks-current MCP em vez de ler CURRENT.md |
| US-COPI-079 | `todo` | Demo Maiara real — Claude Code + /team-mcp + tela 360° |
| US-COPI-080 | `todo` | Buffer fix — corrigir o que demo Maiara encontrar |
| US-COPI-087 | `desconhecido` | Sprint 9c — Cross-encoder reranker (qwen3-reranker ou bge-reranker-v2-m3) |
| US-COPI-090 | `todo` | BRIEF-A3 — ADR 0096 superseding parcial 0091 (model real gpt-4o-mini) |
| US-COPI-091 | `todo` | BRIEF-A4 — Investigar baixa adoção brief-first (2 triggers em 7d) |
| US-COPI-095 | `desconhecido` | EPIC — Cockpit Saúde do Ecossistema |
| US-COPI-101 | `todo` | Pages/Jana/Admin/Permissions — UI dedicada CRUD roles+scopes |
| US-COPI-102 | `todo` | Business switcher na sidebar do Chat (UI mid-conversa) |
| US-COPI-103 | `todo` | Pest cross-tenant biz=99 hardcoded em HitTrackerServiceTest |
| US-COPI-104 | `todo` | Smoke Browser MCP fresh (screenshot+console) para Chat Jana |
| US-COPI-105 | `todo` | Jana Chat V2 — block renderer (4 kinds) + streaming + citations + atalhos |
| US-COPI-106 | `desconhecido` | Jana V2 demo — tela navegável apresentável a 1 cliente piloto |
| US-COPI-117 | `desconhecido` | Deploy Langfuse self-host CT 100 (ADR 0132) |
| US-COPI-132 | `todo` | Langfuse traces sem tag business_id (isolamento multi-tenant observability) |
| US-COPI-118 | `todo` | Tokenizar cores cruas do card-de-prova Pro.tsx (fix ui:lint R1 pré-existente) |
| US-COPI-119 | `todo` | design:review Fase 2 — juiz LLM (R5/R8/R10 + nota holística + best_of_class) |
| US-COPI-124 | `todo` | Escopar delete do ContentReconciler por business_id (healable=false, Tier-0) |
| US-COPI-125 | `todo` | Adicionar kb_node_visibility + filtro ACL pre-retrieval no KbRagService (LGPD) |
| US-COPI-126 | `todo` | Propagar renames Copiloto→Jana / MemCofre→SRS nos ~112 PHP em Modules/ |
| US-COPI-127 | `todo` | Criar view cliente /copiloto/decisoes/{id}/revisao (LGPD Art.20) |
| US-COPI-128 | `todo` | Health-check multi_tenant_isolation cego a C3 — ler information_schema + probe c |
| US-COPI-129 | `todo` | Consertar jana:recall-eval (mock) — golden set estrutura_ok:false, 10 violações |
| US-COPI-130 | `todo` | Reranker BGE + Contextual Retrieval no docs_pipeline (context_recall 0.42 → ânco |
| US-COPI-131 | `todo` | Elevar tela Regras/Index a ≥70 (listar policies read-only + token roxo) |
| US-COPI-133 | `todo` | Descongelar Jana-BI — context_recall 0,38→0,60 (régua jana:ragas-real-eval CT100 |
| US-COPI-134 | `todo` | Régua ADR 0318 órfã — schedules staging (ragas-real-eval + recall-eval) sem runn |
| US-COPI-135 | `todo` | Desbloquear modelo frontier + fallback na Jana (gpt-4o-mini é o mais fraco do me |
| US-COPI-139 | `todo` | Badalo do ratio negócio÷governança no brief-fetch (o alarme existe e nunca dispa |
| US-COPI-143 | `todo` | Deprecar o `jana:drift-sentinel` tautológico (o "alarme de drift" mede gt-vs-gt, |
| US-COPI-145 | `todo` | Desbloquear modelo frontier no chat da Jana: ANTHROPIC_API_KEY em prod OU acesso |
| US-COPI-146 | `todo` | Migrar Jana/Dashboard pro padrão PT-04 (sair do bundle CSS paralelo .sells-cowor |
| US-COPI-147 | `todo` | Higiene de schema da camada de IA — 2 resíduos reais, 4 falsos positivos e 1 pro |
| US-COPI-148 | `todo` | Fundir as telas da Jana numa tela única `/ia` com abas Painel | Conversa | Memór |
| US-COPI-151 | `todo` | Jana propõe ação, usuário confirma no cartão, só então grava |
| US-COPI-154 | `desconhecido` | A chave do Claude de um cliente só enxerga a empresa dele |
| US-COPI-155 | `desconhecido` | Conectar meu Claude: o dono liga e desliga sozinho |
| US-COPI-156 | `desconhecido` | Conexões de IA: quem ligou o Claude, uso e corte |
| US-COPI-153 | `todo` | Cartão da Jana: compras do Delphi ligadas ao produto errado — **P2** |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-01 | Chat | 🧪 aguarda veredito da lane |
| UC-02 | Chat | 🧪 aguarda veredito da lane |
| UC-03 | Chat | 🧪 aguarda veredito da lane |
| UC-04 | Chat | 🧪 aguarda veredito da lane |
| UC-05 | Chat | 🧪 aguarda veredito da lane |
| UC-06 | Chat | 🧪 aguarda veredito da lane |
| UC-07 | Chat | 🧪 aguarda veredito da lane |
| UC-08 | Chat | 🧪 aguarda veredito da lane |
| UC-09 | Chat | 🧪 aguarda veredito da lane |
| UC-10 | Chat | 🧪 aguarda veredito da lane |
| UC-11 | Chat | 🧪 aguarda veredito da lane |
| UC-12 | Chat | 🧪 aguarda veredito da lane |
| UC-16 | Index | 📝 sem_teste |
| UC-29 | Index | 📝 sem_teste |
| UC-ACAO-00 | Acoes | 🧪 aguarda veredito da lane |
| UC-ACAO-01 | Acoes | 🧪 aguarda veredito da lane |
| UC-ACAO-02 | Acoes | 🧪 aguarda veredito da lane |
| UC-ACAO-03 | Acoes | 🧪 aguarda veredito da lane |
| UC-ALERTA-00 | Alertas | 🧪 aguarda veredito da lane |
| UC-ALERTA-01 | Alertas | 🧪 aguarda veredito da lane |
| UC-ALERTA-02 | Alertas | 🧪 aguarda veredito da lane |
| UC-ALERTA-03 | Alertas | 🧪 aguarda veredito da lane |
| UC-ALERTA-04 | Alertas | 🧪 aguarda veredito da lane |
| UC-CLAUDE-01 | ConectarClaude | 🧪 aguarda veredito da lane |
| UC-CLAUDE-02 | ConectarClaude | 🧪 aguarda veredito da lane |
| UC-CLAUDE-03 | ConectarClaude | 🧪 aguarda veredito da lane |
| UC-CLAUDE-04 | ConectarClaude | 🧪 aguarda veredito da lane |
| UC-CLAUDE-05 | ConectarClaude | 🧪 aguarda veredito da lane |
| UC-CONIA-01 | ConexoesIa | 🧪 aguarda veredito da lane |
| UC-CONIA-02 | ConexoesIa | 🧪 aguarda veredito da lane |
| UC-CONIA-03 | ConexoesIa | 🧪 aguarda veredito da lane |
| UC-CONIA-04 | ConexoesIa | 🧪 aguarda veredito da lane |
| UC-CONIA-05 | ConexoesIa | 🧪 aguarda veredito da lane |
| UC-CVOSF-09 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-FLX-08 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-01 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-02 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-03 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-04 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-05 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-06 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-09 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-10 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-11 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-IALIM-12 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JCHAT-01 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-02 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-03 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-04 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-05 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-06 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-07 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-08 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-09 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-10 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-11 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-12 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-13 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-14 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-15 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-16 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-17 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-18 | Chat | 🧪 aguarda veredito da lane |
| UC-JCHAT-19 | Chat | 🧪 aguarda veredito da lane |
| UC-JMETA-01 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JMETA-02 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JPAIN-01 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-02 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-03 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-04 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-05 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-06 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-07 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-08 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-09 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-10 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-11 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-12 | Acoes | 🧪 aguarda veredito da lane |
| UC-JPAIN-13 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-14 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-16 | Chat | 🧪 aguarda veredito da lane |
| UC-JPAIN-17 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-18 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-19 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-20 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-21 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-22 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-23 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-24 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-25 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-26 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-27 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-28 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-29 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-30 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-31 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-32 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-33 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-34 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-35 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-36 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-37 | Index | 🧪 aguarda veredito da lane |
| UC-JPAIN-38 | Index | 🧪 aguarda veredito da lane |
| UC-JPERM-07 | Memoria | 🧪 aguarda veredito da lane |
| UC-JPERM-08 | Pro | 🧪 aguarda veredito da lane |
| UC-JUNICA-01 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-02 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-03 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-04 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-05 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-06 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-07 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-08 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-09 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-10 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-11 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-12 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-13 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-14 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-15 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-16 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-17 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-18 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-19 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-20 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-21 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-22 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-23 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-24 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-25 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-26 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-27 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-28 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-29 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-30 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-31 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-32 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-33 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-34 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-35 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-36 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-37 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-38 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-39 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-40 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-41 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-42 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-43 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-44 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-45 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-46 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-47 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-48 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-49 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-50 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-51 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-52 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-53 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-54 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-55 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-56 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-57 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-58 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-59 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-60 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-61 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-62 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-63 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-64 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-65 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-66 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-67 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-68 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-69 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-70 | Chat | 🧪 aguarda veredito da lane |
| UC-JUNICA-71 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-72 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-73 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-74 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-75 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-78 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-79 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-80 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-81 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-82 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-83 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-84 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-85 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-JUNICA-86 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-MEM-01 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-02 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-03 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-04 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-05 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-06 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-07 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-08 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-09 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-10 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-11 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-12 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-13 | Memoria | 🧪 aguarda veredito da lane |
| UC-MEM-14 | Memoria | 🧪 aguarda veredito da lane |
| UC-MOTOR-378 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-MOTOR-463 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-MOTOR-464 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-MOTOR-470 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-PCAPA-08 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-PLAT-00 | Plataforma | 🧪 aguarda veredito da lane |
| UC-PLAT-01 | Plataforma | 🧪 aguarda veredito da lane |
| UC-PLAT-02 | Plataforma | 🧪 aguarda veredito da lane |
| UC-PLAT-03 | Plataforma | 🧪 aguarda veredito da lane |
| UC-PLAT-04 | Plataforma | 🧪 aguarda veredito da lane |
| UC-PRO-01 | Pro | 🧪 aguarda veredito da lane |
| UC-PRO-02 | Pro | 🧪 aguarda veredito da lane |
| UC-PRO-03 | Pro | 🧪 aguarda veredito da lane |
| UC-PRO-04 | Pro | 🧪 aguarda veredito da lane |
| UC-PRO-05 | Pro | 🧪 aguarda veredito da lane |
| UC-PRO-06 | Pro | 🧪 aguarda veredito da lane |
| UC-PRO-07 | Pro | 🧪 aguarda veredito da lane |
| UC-PRO-08 | Pro | 🧪 aguarda veredito da lane |
| UC-PURCRE-22 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-SB-24 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-SHELL-09 | TelaUnica | 🧪 aguarda veredito da lane |
| UC-VOZ-39 | TelaUnica | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
