---
paths:
  - "Modules/**/*.php"
  - "app/**/*.php"
  - "database/migrations/**"
---

<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md (ADR 0512). -->

## Código

- ⛔ **Não modificar tabelas core UltimatePOS** (`users`, `business`, `employees`) sem bridge table
- ⛔ **Não fazer UPDATE/DELETE em `ponto_marcacoes`** — append-only por força de lei (Portaria 671/2021). Use `Marcacao::anular()`
- ⛔ **Não remover triggers MySQL de imutabilidade** sem abrir ADR justificando
- ⛔ **Não criar nova tecnologia/dependência** sem registrar ADR
- ⛔ **Não responder em inglês** — Wagner+Eliana são brasileiros, preferem PT-BR
- ⛔ **Não assumir completude** — Wagner valoriza economia de crédito; confirme escopo com perguntas curtas antes de implementar massivamente
- ⛔ **Não remover shim `App\View\Helpers\Form`** sem antes migrar ~6.4k chamadas Blade `Form::`
- ⛔ **Identificadores MySQL >64 chars** — sempre passar nome explícito em índices compostos
- ⛔ **NUNCA buscar secret (token/API key/password/SSH key/credential) sem consultar `memory/_INDEX-SECRETS.md` PRIMEIRO**. Falha 2026-05-28: agente declarou Tier 0 gap "token Hostinger inacessível" sem ter pesquisado memory canon. O token estava catalogado no canon, mas o agente não consultou. Wagner cobrou: *"tem api da hostinger na memoria"* + *"arrume essa memoria, não esta indexada?"*. (Fonte canônica hoje: CT100 `/root/.hostinger-api-token` + Vault — o legado `memory/claude/` foi purgado na auditoria 2026-06-07.) Skill canon `memory-first-secret-search` Tier A bloqueia. Ordem fixa: (1) Read `_INDEX-SECRETS.md` → (2) follow ponteiro → (3) se 🔴 EXPIRED registra rotação. Pular = violação Tier A.
- ⛔ **NUNCA escalar pro Wagner ação automatizável (hPanel, painéis web, copy-paste secret no chat)** se existe API/CLI documentada. Falha 2026-05-28: agente pediu Wagner criar A record no hPanel quando ADR 0045 já dava receita exata via Hostinger DNS API. Wagner alertou 3× nesta sessão "não pede o que pode fazer". Skill canon `hostinger-dns-autonomy` Tier A lista 6 paths pra buscar token Hostinger antes de "desistir" — se TODOS falharem, registra Tier 0 gap, NÃO escala. Princípio: Wagner NÃO é helpdesk do agente. Ref [PROTOCOLO-WAGNER-SEMPRE](../../memory/reference/PROTOCOLO-WAGNER-SEMPRE.md) regra 1, skill `publication-policy`, skill `hostinger-dns-autonomy`
