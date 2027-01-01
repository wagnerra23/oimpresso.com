---
page: /nfe-brasil/tributacao
component: resources/js/Pages/NfeBrasil/Tributacao/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/fiscal-tributacao.jsx
# D-ANCORA [W] 2026-10-06 (soberania · UI-0029): alvo de forma = rota `fiscal-tributacao` do protótipo do Cowork; o desenho do PR #7145 (memory/reference/prototipo-ui/sources/Wagner/nfe-tributacao.md) vira material de comparação. Decisão: prototipo-ui/cowork/Wagner/cowork-inbox/fiscal/playbook/_DECISOES-W-2026-10-06.md
owner: wagner
status: draft
last_validated: "2026-07-27"
parent_module: NfeBrasil
related_adrs: [29, 93, 94]
related_us: [US-NFE-010, US-NFE-061]
tier: A
charter_version: 2
---

# Page Charter — /nfe-brasil/tributacao

> **Status:** live em 2026-05-10. Charter criado por skill `charter-write` disparado pela auditoria de completude (US-NFE-061 P0). Non-Goals + Anti-hooks aprovados por Wagner em 2026-05-10.
>
> **Contrato executável:** [`Index.casos.md`](Index.casos.md) — UC-NFTR-01..06, defendidos por [`TributacaoIndexContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php) (lane MySQL) e [`TributacaoControllerTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoControllerTest.php) (ordenação).
>
> **v2 (2026-07-27) — errata:** dois pontos ficaram para trás do código (AuditLog das mutações de regra; §Pest GUARD prometendo arquivo inexistente). Corrigidos abaixo (⚠️). Precedência: *teste verde > casos > charter > SPEC*.

---

## Mission

Configurar **tributação default + regras NCM específicas** do business — única tela onde o usuário aplica template setor (1-clique MEI / Simples / Lucro Presumido / Lucro Real), edita config default (regime, CFOP, CSOSN, CST, alíquotas), gerencia regras NCM específicas, e habilita/desabilita o gate per-business de **emissão automática NFC-e**.

---

## Goals — Features (faz)

- AppShellV2 + Head `Tributação · NF-e Brasil`
- Templates L1 (US-NFE-TPL-001): cards setoriais com `{titulo, descricao, regime, UF, modelo NFe}` e botão "Aplicar template"
- Confirmação destrutiva ao aplicar template se já existe config (diálogo `ConfirmarAcao` do DS avisando que substitui a configuração atual; até 2026-12-06 era `window.confirm`)
- Listagem regras NCM ordenadas por NCM → uf_origem → uf_destino (NULL last via `IS NULL DESC`)
- Cada regra mostra: NCM formatado (XXXX.XX.XX), UF origem→destino (ou "todas"), CFOP, CSOSN/CST, alíquotas (ICMS/PIS/COFINS/IPI) em `pct()` PT-BR
- Switch "Emissão automática NFC-e" — gate per-business (ADR 0093 Tier 0); requer config existir antes de toggle
- Botões linkados: Editar regra, Remover regra (com confirm), Nova regra, Importar CSV
- Toast feedback em todas mutações (sonner)
- Multi-tenant Tier 0: query usa `business_id` em todas operações + HasBusinessScope no `NfeFiscalRule` e `NfeBusinessConfig`
- AuditLog em mutações sensíveis: `activity('nfe.tributacao')->log(...)` em `toggleAutoEmission` (`auto_emission.toggled`), `store` (`regra.created`), `update` (`regra.updated`) e `destroy` (`regra.deleted`) — ⚠️ v1 citava `linha 105-112 do Controller`; referência de linha apodrece no primeiro refactor (hoje já são 123-130), então a âncora passa a ser o **símbolo** + o log-name
- Cascade defaults NCM→produto (ADR satélite arq/0006)
- **Impostos pela IA** (Jana Pro): a IA classifica os NCMs e o sistema monta a proposta; só o aceite do contador grava regra. A tela não tem botão de aprovar e não calcula percentual (UC-NFTR-111 a 116)
- Seção **Naturezas de operação** atrás da flag `useV2NfeNaturezas` (por empresa, desligada por padrão): lista com filtros e editor em 7 passos (natureza, CFOP, ICMS, IPI, PIS e COFINS, IBS e CBS, revisão); a conferência é do servidor; natureza que o cálculo usa abre só para leitura; a natureza nova pode ser preenchida pelo XML de uma nota já emitida, lido no navegador (RUNBOOK-tributacao §Naturezas · UC-NFTR-44..52 · UC-NFTR-73..77) — ⚠️ até 2026-11-23 esta linha dizia "editor em 4 passos", que era o editor da onda 3 (#10896)

---

## Non-Goals — Features (NÃO faz)

> Anti-alucinação. Cada item vira Pest GUARD test.

- ❌ Calculadora interativa de tributo com cálculo próprio — **exceção D-SIM ([W] 2026-10-06):** um simulador **read-only** que chama a mesma montagem de item da emissão (`NfeService::montarItensNfe`), mostra o nível N1–N4 e traz o aviso literal de que é prévia, não garantia. Zero cálculo no front, zero escrita (UC-NFTR-08/09).
- ❌ Importar regras de outro business (multi-tenant Tier 0)
- ❌ Templates customizados pelo usuário final (curadoria centralizada via `TributacaoTemplateService`)
- ❌ Histórico de mudanças inline na UI (audit log via `activity_log`, consulta separada)
- ❌ Validar regra contra SEFAZ no save (validação local; teste real é só na emissão)
- ❌ Bulk-edit alíquotas (uma regra por vez via Edit; bulk só via Import CSV)
- ❌ Sincronização automática com tabela TBT (Tributação por NCM oficial) — config humana

---

## UX Targets

- p95 first-paint < 1500ms (regras + config + templates carregados em 1 query Eloquent + 1 service)
- Toggle auto-emission < 500ms (preserveScroll Inertia)
- 0 erros JS console
- Cabe em monitor 1280px sem scroll horizontal
- Tipografia canon ADR 0110: header 24px, card title 14px, badge 10px (`text-[10px]`)
- Cores semânticas: emerald (success flash), red (error/destrutivo), primary (template aplicar)
- Layout responsive: templates em `grid md:grid-cols-3`; regras em tabela densa
- Confirm dialogs nativos do browser pra ações destrutivas (NCM remove + template substituir)
- Toast só pra ações concluídas; error pega 4xx/5xx

---

## UX Anti-patterns

- ❌ Modal pra editar regra (canon = navegar pra `/regras/{id}/edit` ou `_components/RegraForm`)
- ❌ Apply template sem confirm quando já há config (canon = confirmação explícita; desde 2026-12-06 pelo diálogo do DS em vez do `window.confirm`)
- ❌ Mostrar alíquota com mais de 2 casas decimais (canon = `(decimal * 100).toFixed(2)` PT-BR com vírgula)
- ❌ Cor crua `bg-(green|red)-N` (canon = `bg-emerald-50` / `bg-destructive/10` ADR 0110)
- ❌ Auto-aplicar template sem clique (canon = botão explícito "Aplicar template")
- ❌ Toggle auto-emission antes de existir config (canon = mostra erro flash + redireciona)
- ❌ Reload full após mutação (canon = `preserveScroll: true`)
- ❌ Mostrar regras de outro tenant (multi-tenant Tier 0 — `business_id` global scope)

---

## Automation Hooks

- `GET /nfe-brasil/tributacao` → `TributacaoController::index` (Inertia render com regras + config + templates)
- `POST /nfe-brasil/tributacao/auto-emission/toggle` → toggleAutoEmission (gate per-business; valida config existe; loga via Spatie activity)
- `POST /nfe-brasil/tributacao/templates/{slug}/aplicar` → aplicarTemplate (cria/substitui config default; regras NCM permanecem)
- `GET /nfe-brasil/tributacao/regras/create` → form criar regra
- `POST /nfe-brasil/tributacao/regras` → store regra (FormRequest `UpsertRegraTributariaRequest`)
- `PUT /nfe-brasil/tributacao/regras/{id}` → update regra
- `DELETE /nfe-brasil/tributacao/regras/{id}` → destroy regra
- `POST /nfe-brasil/tributacao/import/preview` → preview CSV
- `POST /nfe-brasil/tributacao/import/aplicar` → aplicar CSV em batch
- Cascade NCM→produto: ao salvar config default, listeners propagam pra cálculos posteriores (ADR satélite arq/0006)
- `GET/POST /nfe-brasil/tributacao/naturezas`, `POST …/naturezas/conferir`, `PUT …/naturezas/{id}` → `NaturezaOperacaoController` (404 com a flag desligada)
- Multi-tenant: HasBusinessScope no `NfeFiscalRule` + `NfeBusinessConfig`
- Audit: ⚠️ **v1 desatualizada** — dizia que só o `toggleAutoEmission` logava e que store/update/destroy viriam pela US-NFE-062 P1. Verificado 2026-07-27: `store`/`update`/`destroy` **já logam** (`regra.created`/`regra.updated`/`regra.deleted`). O único caminho de mutação **sem** `activity()` é o **`aplicarTemplate`** — que é a ação mais destrutiva da tela (substitui regime + tributação default inteira) e segue no escopo da US-NFE-062

---

## Automation Anti-hooks

> O que essa tela NUNCA dispara. Vira Pest GUARD.

- ❌ Não dispara emissão de NFe (essa tela é configuração)
- ❌ Não chama SEFAZ no render (só no smoke da tela /certificado)
- ❌ Não escreve no banco no render inicial (só nos POSTs)
- ❌ Não acessa regras de outro `business_id` (multi-tenant Tier 0)
- ❌ Não dispara Job de emissão quando toggleAutoEmission=true (Job é disparado por listener de venda finalizada)
- ❌ Não muda alíquotas históricas de NFes já emitidas (config nova só afeta emissões futuras)
- ❌ Não permite NCM inválido sem validação local (FormRequest valida formato 8 dígitos)

---

## Métricas vivas (Pest GUARD)

⚠️ **v2 — errata:** a v1 listava 11 `it(...)` num arquivo `Modules/NfeBrasil/Tests/Charters/TributacaoCharterTest.php` que **nunca existiu** (nem o diretório `Tests/Charters/` existe — só `Feature/` e `Unit/`). Charter que promete teste inexistente deve ser revogado, não mantido como decoração (`how-trabalhar.md`: *"§Pest GUARD que promete teste inexistente = revogar (grep antes de confiar)"*).

**Escritos** — rastreados por UC em [`Index.casos.md`](Index.casos.md):

| Promessa da v1 | Onde vive agora |
|---|---|
| `isolates regras and config by business_id (cross-tenant 404)` | `UC-NFTR-04` (update/destroy) · `UC-NFTR-05` (listagem) |
| `blocks toggle auto-emission when config does not exist (flash error)` | `UC-NFTR-02` |
| — (não estava na v1) | `UC-NFTR-01` gate per-business · `UC-NFTR-03` template preserva regras NCM · `UC-NFTR-06` ordenação |

**Não escritos, e honestamente em aberto** (sem teste ⇒ sem afirmação): p95 de render, ausência de e-mail/SEFAZ, "não escreve no render", 1280px sem scroll, formatação de alíquota (`pct()`) e de NCM, `confirm` destrutivo do template, e o log de `activity` no toggle. Os três de comportamento de cliente (formatação + confirm) precisariam de e2e Playwright — a tela não tem spec e2e hoje. Viram UC quando ganharem teste que os cite (G-2).

---

## Refs

- [US-NFE-010](../../../../../memory/requisitos/NfeBrasil/SPEC.md) — fase 2 UI tributação
- [US-NFE-TPL-001](../../../../../memory/requisitos/NfeBrasil/SPEC.md) — Templates L1
- [ADR satélite NfeBrasil/arq/0006](../../../../../memory/requisitos/NfeBrasil/adr/arq/0006-cascade-defaults-ncm-produto.md) — cascade NCM→produto
- [ADR 0029](../../../../../memory/decisions/0029-padrao-inertia-react-ultimatepos.md) — Inertia + UltimatePOS
- [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant Tier 0 (gate per-business auto-emission)
- [ADR 0094](../../../../../memory/decisions/0094-constituicao-v2-7-camadas-8-principios.md) — Constituição v2

---

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-05-10 | [CC] charter-write skill + [W] | Draft criado por US-NFE-061 (auditoria de completude module-completeness-audit). Wagner aprovou Non-Goals + Anti-hooks no mesmo dia → status:live. |
| 2026-07-27 | [CC] | **v2 — trio fechado + errata.** Nasce `Index.casos.md` (UC-NFTR-01..06) + `TributacaoIndexContratoTest`. Corrigido o AuditLog (store/update/destroy já logam; o único sem `activity()` é o `aplicarTemplate`) e a referência de linha do Controller (trocada por símbolo — linha apodrece). §Pest GUARD revogado (arquivo prometido nunca existiu) e substituído pelo mapa promessa→UC. |
