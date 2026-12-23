---
id: resources-js-pages-jana-conectar-claude-casos
casos: Conectar meu Claude · criar, listar e desligar conexão · só o dono · /ia/conectar-claude
irmaos: ConectarClaude.charter.md (lei) · memory/requisitos/Jana/RUNBOOK-conectar-claude.md (runbook) · governance/design/contracts/jana-conectar-claude.contract.json (contrato visual)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-23"
---

# Casos de uso — /ia/conectar-claude

> ℹ️ **`last_run` 2026-12-22 → 2026-12-23 (G-6).** A tela mudou na main com o [#13233](https://github.com/wagnerra23/oimpresso.com/pull/13233): as funções de data e de pedido foram para `_shared/conexaoClaude.ts`, com o mesmo resultado. Conferido em 2026-12-23: 321 testes de tela em `tests/` que citam a Jana verdes. Pest não rodou local: o veredito é o das lanes do PR. Nenhum `Status` de UC mudou.

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.
> Origem: conversa com [W] em 2026-12-22 e US-COPI-155.

## UC-CLAUDE-01 — O dono conecta um computador
Status: 🧪 (`ConectarClaudeTest` · `jana-conectar-claude.test.tsx`)

**Aceite:** Dado o dono na tela · Quando dá um nome e baixa a conexão · Então recebe um arquivo `.dxt`, a conexão é do usuário dele e aparece na lista. Sem nome, a tela pede um e nada é criado.

## UC-CLAUDE-02 — A lista mostra só o que é dele e está ligado
Status: 🧪 (`ConectarClaudeTest`)

**Aceite:** Dado conexões de outra pessoa, desligadas e vencidas · Quando abre a tela · Então nenhuma aparece, e nem a chave nem o hash vão nas props.

## UC-CLAUDE-03 — Perdeu o notebook: desliga aquela conexão
Status: 🧪 (`ConectarClaudeTest` · `jana-conectar-claude.test.tsx`)

**Aceite:** Dado duas conexões · Quando confirma Desligar em uma · Então só ela é desligada. A de outra pessoa, da mesma empresa ou de outra, é "não encontrada".

## UC-CLAUDE-04 — Quem não é dono não vê nem abre
Status: 🧪 (`ConectarClaudeTest`)

**Aceite:** Dado um funcionário com acesso à Jana, ou um dono sem a Jana no pacote, ou a sessão em outra empresa · Quando abre a tela, cria ou desliga · Então recebe 403 e nada é gravado.

## UC-CLAUDE-05 — Até 5 conexões ligadas
Status: 🧪 (`ConectarClaudeTest`)

**Aceite:** Dado 5 conexões ligadas · Quando tenta criar outra · Então a tela pede para desligar uma antes, e nada é criado.
