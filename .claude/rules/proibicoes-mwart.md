---
paths:
  - "resources/js/Pages/**"
  - "Modules/**/Resources/js/**"
  - "resources/views/**"
---

<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md (ADR 0512). -->

## Processo MWART canônico — único caminho ([ADR 0104](../../memory/decisions/0104-processo-mwart-canonico-unico-caminho.md))

- ⛔ **Caminho alternativo de MWART** — Edit/Write em `resources/js/Pages/<Mod>/<Tela>.tsx` SEM `memory/requisitos/<Mod>/RUNBOOK-<tela-kebab>.md` existir. Hook `block-mwart-violation.mjs` (Node cross-plataforma — ex-.ps1) bloqueia em runtime. ⚠️ **Atualização 2026-06-11 (ADR 0271 onda 2):** o CI `mwart-gate.yml` foi **deletado** (era soft `continue-on-error`, só comentava — teatro). A régua viva de cobertura de tela é o `casos-gate` (required, ADR 0264) + `screen-coverage`. O enforcement de RUNBOOK segue só via hook runtime — e ele **não tem override**. ⚠️ **Corrigido 2026-08-12:** esta linha oferecia um *override de runtime* via comentário em PR (forma exata não reproduzida aqui de propósito — é canon always-on, e instrução falsa copiável é o próprio vetor) — **nunca houve handler** (o hook tem zero `process.env` e só sai por `exit 2`) e não poderia haver: `/mwart-override` é registro **humano** no PR, exceção de **processo** que vira ADR per-tela `lifecycle: historical` (ex. [0112](../../memory/decisions/0112-mwart-excecao-whatsapp-settings-fix-bugs-2026-05-09.md), [0177](../../memory/decisions/0177-mwart-excecao-cliente-show-wave-paralela.md)), e nenhum workflow processa `issue_comment`; o hook é **PreToolUse** — dispara antes de existir PR pra comentar. O único caminho é fazer a F1 e criar o RUNBOOK
- ⛔ **F2 BACKEND BASELINE sem Pest 5+ fixtures** do `store()` antes de mexer — gera regressão silenciosa
- ⛔ **F4 QA sem smoke biz=1** — usar biz=4 (cliente) em smoke = grave. Essa metade segue **intacta** e reforçada: a [ADR 0358](../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) põe biz=4 como **proibido sem exceção** em teste, fixture, smoke ou exemplo. ⚠️ Mas **teste automatizado** (Pest/CI/CT 100) **não** roda mais em biz=1 — é o tenant fictício **98** (a 0358 supersede a `0101-tests`, que fixava biz=1 e foi esquecida fisicamente). O biz=1 que a 0358 preserva é o **smoke fiscal manual contra SEFAZ** (§Carve-out); ela **não reexaminou** o smoke de *tela* do F4, então aqui o biz=1 permanece por herança do MWART, não por endosso da 0358 — se isso incomodar, é decisão [W], não conserto silencioso
- ⛔ **F5 CUTOVER sem aviso prévio cliente + canary 7d** — ROTA LIVRE 99% volume, surprise = perda
