---
id: requisitos-fiscal-spec
module: Fiscal
status: ativo
version: "1.10.0"
last_updated: "2026-11-06"
piloto: oimpresso biz=1 (Wagner empresa) — depende de NfeBrasil já produção
last_review: "2026-05-25"
owners: [W]
parent_adr: 0094-constituicao-v2-7-camadas-8-principios
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
  - 0104-processo-mwart-canonico-unico-caminho
  - 0114-prototipo-ui-cowork-loop-formalizado
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
  - 0442-ibscbs-automatico-regime-normal-emenda-0321
implementacao_em_curso: PR Onda ESTABILIZAR — GAP-FISCAL-001 + GAP-FISCAL-002 (audit sênior 2026-05-25)
na_justified:
  D7.a: "Fiscal cockpit é leitura agregada — não emite. PII (CPF/CNPJ destinatário) vem de NfeBrasil via getActivitylogOptions excluindo PII (PII-LGPD-FISCAL.md). Cockpit apenas exibe via Inertia props já redacted no Service NfeBrasil."
---

# Especificação funcional — Fiscal (Cockpit unificado)

> Convenção do ID: `US-FISCAL-NNN` para user stories, `R-FISCAL-NNN` para regras Gherkin.
> Campo `Implementado em` linka com a página React.
>
> **Módulo thin agregador** — NÃO contém lógica fiscal própria (emissão, SEFAZ, cancelamento). Lê `Modules/NfeBrasil` + `Modules/NFSe` via Services. Pareado com [SCOPE.md](SCOPE.md).

## 1. Glossário rápido

- **Cockpit fiscal** — visão unificada agregando NF-e/NFC-e + NFS-e + DF-e + Eventos + Cert/Cfg + SPED
- **Sub-página** — uma das 7 telas do design KB-9.75 (Cockpit, NF-e, NFS-e, DF-e, Eventos, Cert, SPED)
- **SEFAZ pill** — badge colorido por tom (ok/warn/bad) com código cstat + label + hint
- **Pílula temporal** — chip mostrando prazo restante de ação legal (cancel 24h NFC-e / 168h NF-e, CC-e 30d)
- **Mapa "Jana sugere"** — receita determinística por cstat rejeitado (substitui IA real per R#2 KB-9.75)

Vocabulário completo NFe/NFSe em [NfeBrasil/GLOSSARY.md](../NfeBrasil/GLOSSARY.md).

## User stories

### US-FISCAL-001 · Cockpit NF-e · NFC-e (sub-página 2)

> **Área:** Fiscal/Nfe
> **Rota:** `GET /fiscal/nfe`
> **Controller/ação:** `NfeCockpitController@index`
> **Permissão Spatie:** `fiscal.nfe.view`
> **Status:** PR #1 #1183

**Como** contador (Eliana) ou operador fiscal (Wagner)
**Quero** ver lista consolidada de NF-e + NFC-e emitidas com status SEFAZ legível, janela legal de cancelamento, e drawer detalhado com mapa SEFAZ guiado
**Para** identificar rejeições, agir dentro da janela de 24h (NFC-e) / 168h (NF-e), e resolver bloqueios sem precisar abrir 4 telas separadas

**Implementado em:** [`resources/js/Pages/Fiscal/Nfe.tsx`](../../../resources/js/Pages/Fiscal/Nfe.tsx) · [`Modules/Fiscal/Http/Controllers/NfeCockpitController.php`](../../../Modules/Fiscal/Http/Controllers/NfeCockpitController.php)

**Definition of Done:**
- [x] Lista paginada `NfeEmissao` via `HasBusinessScope` global scope (ADR 0093 multi-tenant Tier 0)
- [x] Sub-tabs NFe(55) / NFCe(65) / Entrada (entrada = empty state com link Compras)
- [x] Filtros chip-row: Todas, Autorizadas, Rejeitadas, Janela 24h, Processando
- [x] Tabela com Número (mono) + Chave truncada + SEFAZ pill (tone ok/warn/bad) + Valor + Emissão
- [x] Pílula temporal "cancelar em Xh" inline na linha
- [x] Atalhos J/K (navega cursor) + Enter (abre drawer) + search box
- [x] `Inertia::defer` em rows (skill `inertia-defer-default`)
- [x] Drawer slide-in com SEFAZ pill expandida + dados destinatário + operação + mapa "Jana sugere" se cstat rejeitado
- [x] Pest test biz=1 vs biz=99 (ADR 0101 — global scope, isCancelavel, sefazCodes mapping)
- [x] Charter `Nfe.charter.md` com Goals + Non-Goals + Anti-hooks
- [x] CSS scoped `.fx-page` (não vaza tokens fiscais pra outras telas)

### US-FISCAL-002 · Cockpit (sub-página 1) — ✅ PR #2 Wave

> **Rota:** `GET /fiscal`
> **Controller:** `CockpitController@index`
> **Permissão:** `fiscal.access`
> **Page:** `resources/js/Pages/Fiscal/Cockpit.tsx`

**Implementado em:** [`resources/js/Pages/Fiscal/Cockpit.tsx`](../../../resources/js/Pages/Fiscal/Cockpit.tsx) · [`Modules/Fiscal/Http/Controllers/CockpitController.php`](../../../Modules/Fiscal/Http/Controllers/CockpitController.php) · verificado@176f9bc (2026-07-01)

**Como** contador (Eliana) ou operador (Wagner)
**Quero** visão consolidada do estado fiscal do mês em <3s (KPIs + sparklines + alertas + quick links)
**Para** identificar pendências sem precisar abrir 6 telas

**Definition of Done:**
- [x] 6 KPIs eager (emitidas/autorizadas/rejeitadas/faturamento/dfe/cert)
- [x] Sparklines SVG inline 14d (4 séries)
- [x] Alertas determinísticos PHP (3 níveis crit/warn/info — sem LLM)
- [x] 6 quick-link cards (4 ativos sub-pages 2/3/5 + 3 disabled)
- [x] HasBusinessScope nos 4 Models (NfeEmissao/NfseEmissao/NfeDfeRecebido/NfeCertificado)
- [x] Permissão `fiscal.access`
- [x] Pest biz=1 (`CockpitMultiTenantTest`)
- [x] Charter + RUNBOOK + visual-comparison

### US-FISCAL-003 · ⌘K palette cross-fiscal — **backlog PR #3**

**Implementado em:** _pendente_ — stub de backlog substituído por US-FISCAL-015 (⌘K palette entregue: `PaletteSearchController` + `CmdKPalette.tsx`). Consolidar/arquivar este stub.

Busca global em notas + DF-e + ações rápidas. Detalhe quando entregar.

### US-FISCAL-004 · Ações de mutação — **backlog PR #4**

**Implementado em:** _pendente_ — stub de backlog dividido/entregue em US-FISCAL-012 (Cancelar + Manifestar DF-e), US-FISCAL-013 (CC-e + Inutilizar) e US-FISCAL-014 (Retransmitir). Consolidar/arquivar este stub.

Cancelar / Retransmitir / CC-e / Inutilizar. Chama Services `Modules/NfeBrasil` existentes via Job. NOT habilitado neste PR #1 (botões disabled no drawer).

### US-FISCAL-005 · NFS-e (sub-página 3) — ✅ PR #2 Wave

> **Rota:** `GET /fiscal/nfse`
> **Controller:** `NfseCockpitController@index`
> **Permissão:** `fiscal.nfse.view`
> **Page:** `resources/js/Pages/Fiscal/Nfse.tsx`

**Implementado em:** [`resources/js/Pages/Fiscal/Nfse.tsx`](../../../resources/js/Pages/Fiscal/Nfse.tsx) · [`Modules/Fiscal/Http/Controllers/NfseCockpitController.php`](../../../Modules/Fiscal/Http/Controllers/NfseCockpitController.php) · verificado@176f9bc (2026-07-01)

**Como** contador
**Quero** lista de NFS-e (modelo 56 nacional NT 2024-001) com filtros status + competência + busca
**Para** conferir emissões do mês sem abrir o módulo NFSe legacy

**Definition of Done:**
- [x] Lista paginada `NfseEmissao` (HasBusinessScope) — modelo 56 nacional
- [x] 5 chips status + month picker + search (núm/cód.verificação/CPF/CNPJ tomador)
- [x] Inertia::defer em rows
- [x] Permissão `fiscal.nfse.view` (nova)
- [x] Pest biz=1 (`NfseCockpitMultiTenantTest`)
- [x] Charter + RUNBOOK + visual-comparison

### US-FISCAL-006 · Manifesto DF-e (sub-página 4) — **backlog PR #6**

**Implementado em:** _pendente_ — stub de backlog substituído por US-FISCAL-008 (sub-página DF-e entregue: `Dfe.tsx` + `DfeController`). Consolidar/arquivar este stub.

Lê `Modules/NfeBrasil/Models/NfeDfeRecebido`.

### US-FISCAL-007 · Eventos (sub-página 5) — ✅ PR #2 Wave

> **Rota:** `GET /fiscal/eventos`
> **Controller:** `EventosController@index`
> **Permissão:** `fiscal.nfe.view` (era `fiscal.access` até o lote 1.3 da auditoria Fiscal, 2026-11-05: os eventos são de `NfeEmissao`, a permissão é a da tela de notas)
> **Page:** `resources/js/Pages/Fiscal/Eventos.tsx`

**Implementado em:** [`resources/js/Pages/Fiscal/Eventos.tsx`](../../../resources/js/Pages/Fiscal/Eventos.tsx) · [`Modules/Fiscal/Http/Controllers/EventosController.php`](../../../Modules/Fiscal/Http/Controllers/EventosController.php) · verificado@176f9bc (2026-07-01)

**Como** contador
**Quero** timeline de eventos SEFAZ aplicados (CC-e + Cancelamento + EPEC + Manifestação)
**Para** auditoria LGPD Art. 37 + revisão fiscal

**Definition of Done:**
- [x] Timeline append-only `NfeEvento` (HasBusinessScope — `UPDATED_AT = null`)
- [x] Filtros por tipo (todos/cce/cancel/epec/manifest) + período 7/30/90d
- [x] Eager `with('emissao')` pra link cross-página
- [x] Inertia::defer em rows
- [x] Permissão `fiscal.nfe.view` na timeline e no CSV (até 2026-11-05 era `fiscal.access`, gate único)
- [x] Pest biz=1 (`EventosCockpitMultiTenantTest`)
- [x] Charter + RUNBOOK + visual-comparison

### US-FISCAL-008 · DF-e manifesto (sub-página 4) — ✅ PR #3 Wave

> **Rota:** `GET /fiscal/dfe` · **Permissão:** `fiscal.dfe.manage`

**Implementado em:** [`resources/js/Pages/Fiscal/Dfe.tsx`](../../../resources/js/Pages/Fiscal/Dfe.tsx) · [`Modules/Fiscal/Http/Controllers/DfeController.php`](../../../Modules/Fiscal/Http/Controllers/DfeController.php) · verificado@176f9bc (2026-07-01)

**Como** contador
**Quero** lista de NF-e emitidas CONTRA o CNPJ com filtros + pílula de prazo 90d
**Para** manifestar dentro do prazo legal (CONFAZ)

**DoD:**
- [x] Lista paginada NfeDfeRecebido (HasBusinessScope)
- [x] 5 chips status + busca chave/CNPJ/nome
- [x] Pílula temporal prazo (crit <7d / warn <30d / ok)
- [x] Pest biz=1 (`DfeControllerTest`) + Charter + RUNBOOK + visual-comparison

### US-FISCAL-009 · Cert/Cfg fiscal (sub-página 6) — ✅ PR #3 Wave

> **Rota:** `GET /fiscal/config` · **Permissão:** `fiscal.config.edit`

**Implementado em:** [`resources/js/Pages/Fiscal/Config.tsx`](../../../resources/js/Pages/Fiscal/Config.tsx) · [`Modules/Fiscal/Http/Controllers/ConfigController.php`](../../../Modules/Fiscal/Http/Controllers/ConfigController.php) · verificado@176f9bc (2026-07-01)

**Como** admin
**Quero** visão consolidada do cert A1 + regime + tributação default
**Para** confirmar status sem abrir múltiplas telas NfeBrasil

**DoD:**
- [x] Status cert A1 (NfeCertificado — `encrypted_password` $hidden)
- [x] Regime + auto_emission + tributacao_default
- [x] Tone urgência cert (bad ≤7d, warn ≤60d)
- [x] Read-only by design (link "Editar" → NfeBrasil canon)
- [x] Pest biz=1 (`ConfigControllerTest`) + Charter + RUNBOOK + visual-comparison

### US-FISCAL-010 · SPED & Livros (sub-página 7) — ✅ PR #3 Wave (placeholder)

> **Rota:** `GET /fiscal/sped` · **Permissão:** `fiscal.sped.export`

**Implementado em:** [`resources/js/Pages/Fiscal/Sped.tsx`](../../../resources/js/Pages/Fiscal/Sped.tsx) · [`Modules/Fiscal/Http/Controllers/SpedController.php`](../../../Modules/Fiscal/Http/Controllers/SpedController.php) · verificado@176f9bc (2026-07-01) — sub-página panorama (export real entregue depois em US-FISCAL-016/017)

**Como** contador
**Quero** panorama dos últimos 5 meses com status apuração + contagem agregada
**Para** ter referência cru enquanto gerador SPED canônico não existe

**DoD:**
- [x] Tabela 5 últimos meses (NfeEmissao autorizadas agregadas)
- [x] Status heurístico (aberto/pronto/entregue) + prazo entrega
- [x] Notice claro "em desenvolvimento"
- [x] Pest biz=1 (`SpedControllerTest` — agregação scoped per business)
- [x] Charter + RUNBOOK + visual-comparison

> **Errata 2026-07-27.** Dois itens deste DoD ficaram stale quando o gerador chegou: "Export buttons
> disabled (anti-hook charter)" e "Pest biz=1 — anti-hook: gerador real NÃO existe". O export **existe**
> desde US-FISCAL-016/017 (rota `fiscal.sped.icms-ipi`), atrás da flag `sped_simples_only_lock`. O guard
> Pest que afirmava a ausência do gerador foi **revogado** — ele ficava verde só porque testava os nomes
> `exportSped`/`gerarEFD` enquanto o método real se chama `gerar`. Substituído por `UC-FSPED-03`
> (`Sped.casos.md`). O charter `Fiscal/Sped` foi reconciliado no mesmo PR (precedência: teste > casos >
> charter > SPEC).

### US-FISCAL-013 · CC-e (Carta de Correção) + Inutilização faixa — ✅ PR #5 Wave

> **Rotas:**
> - `POST /fiscal/acoes/nfe/{emissao}/cce` (perm `fiscal.nfe.acoes`)
> - `POST /fiscal/acoes/nfe/inutilizar` (perm `fiscal.nfe.acoes`)
> **Controller:** `AcoesController@cartaCorrecao`, `AcoesController@inutilizar`
> **Services:** `NfeCartaCorrecaoService` (novo), `NfeInutilizacaoService` (já existia US-SELL-030)

**Implementado em:** [`Modules/Fiscal/Http/Controllers/AcoesController.php`](../../../Modules/Fiscal/Http/Controllers/AcoesController.php) · [`resources/js/Pages/Fiscal/_components/InutilizacaoModal.tsx`](../../../resources/js/Pages/Fiscal/_components/InutilizacaoModal.tsx) · [`resources/js/Pages/Fiscal/_components/NotaDrawer.tsx`](../../../resources/js/Pages/Fiscal/_components/NotaDrawer.tsx) · verificado@176f9bc (2026-07-01) — Services de emissão `NfeCartaCorrecaoService`/`NfeInutilizacaoService` vivem em `Modules/NfeBrasil`

**Como** contador/operador
**Quero** aplicar Carta de Correção em NF-e autorizada (sem alterar valores) e inutilizar faixa numérica de notas rejeitadas direto do cockpit Fiscal
**Para** corrigir erros textuais (endereço/info compl) sem cancelar+reemitir, e fechar buracos no sequencial fiscal sem multa anual

**DoD:**
- [x] `NfeCartaCorrecaoService::aplicar(biz, emissaoId, textoCorrecao, nSeqEvento)` — novo Service espelhado em `NfeInutilizacaoService` (não inflar `NfeService` 900 linhas)
- [x] Validação texto correção 15-1000 chars (CONFAZ SINIEF 07/2005 Art. 14)
- [x] Validação `n_seq_evento` 1-20 (regra SEFAZ — máx 20 CC-e por NFe)
- [x] Janela 720h (30d) da autorização (`emitido_em`)
- [x] Idempotência (emissao_id, n_seq_evento) — re-chamar mesma sequência retorna evento existente
- [x] Cross-tenant guard explícito + global scope (ADR 0093)
- [x] Persistência `NfeEvento(tipo='110110', justificativa=textoCorrecao, payload_json.n_seq_evento)`
- [x] OTel span `nfe.cce` + atributos (biz, emissao_id, n_seq_evento)
- [x] Inutilização delega `NfeInutilizacaoService::inutilizar` (Service já validado US-SELL-030)
- [x] Throttle 30/min anti-DOS (protege webservice SEFAZ)
- [x] UI: NotaDrawer botão CC-e habilitado pra `status='autorizada'` + modal texto correção
- [x] UI: Nfe.tsx header botão "Inutilizar faixa" + modal modelo/série/range/justificativa (componente extraído `_components/InutilizacaoModal.tsx`)
- [x] Pest `AcoesControllerTest` cobre validação CC-e + Inutilização + métodos
- [x] Pest `NfeCartaCorrecaoServiceTest` cobre Service contract (validarEntrada + cross-tenant)

**Non-Goals (futuro PR):**
- ❌ Retransmitir nota rejeitada (exige re-build payload — PR #6 dedicado)
- ❌ CC-e UI listar histórico de sequências aplicadas (next iter — drawer mostra só ação atual)
- ❌ Inutilização batch (faixa única por submit; ranges múltiplos = N submits)

### US-FISCAL-014 · Retransmitir NFe rejeitada/denegada — ✅ PR #6 Wave

> **Rota:** `POST /fiscal/acoes/nfe/{emissao}/retransmitir` (perm `fiscal.nfe.acoes`)
> **Controller:** `AcoesController@retransmitir` · **Service:** `NfeService::retransmitir` (novo método público)

**Implementado em:** [`Modules/Fiscal/Http/Controllers/AcoesController.php`](../../../Modules/Fiscal/Http/Controllers/AcoesController.php) · [`resources/js/Pages/Fiscal/_components/NotaDrawer.tsx`](../../../resources/js/Pages/Fiscal/_components/NotaDrawer.tsx) · verificado@176f9bc (2026-07-01) — a emissão `NfeService::retransmitir` vive em `Modules/NfeBrasil`

**Como** contador/operador
**Quero** retransmitir NFe rejeitada/denegada/erro_envio direto do cockpit
**Para** corrigir erros transientes (rede/timeout/duplicidade) ou pós-correção de cadastro sem refazer venda

**DoD:**
- [x] `NfeService::retransmitir(int $biz, int $emissaoId): NfeEmissao` método público novo
- [x] Whitelist status: `rejeitada` / `denegada` / `erro_envio`
- [x] Estratégia (Tier 0 CONFAZ Art. 14 preservation contract — Wave26/27 saturation): UPDATE antiga `status='inutilizada'` + `transaction_id=null` + metadata.original_transaction_id (libera UNIQUE biz+tx) + `emitirParaTransaction` novo número
- [x] NUNCA usa `->forceDelete()` — documento fiscal imutável CONFAZ Art. 14
- [x] Audit via Spatie LogsActivity D7
- [x] OTel span `nfe.retransmitir`
- [x] NotaDrawer botão Retransmitir habilitado pra rejeitada/denegada/erro_envio + modal confirm explicativo
- [x] Pest contracts + signature + route registered

**Non-Goals:**
- ❌ Inutilização SEFAZ formal do número antigo (cliente roda Inutilizar faixa PR #5)
- ❌ Retransmissão de emissões manuais (transaction_id null)
- ❌ Correção automática de cstat-causa-raiz (usuário corrige cadastro antes)

### US-FISCAL-015 · ⌘K palette cross-fiscal — ✅ PR #7 Wave

> **Rota:** `GET /fiscal/palette/search?q={query}` (perm `fiscal.access`; notas só com `fiscal.nfe.view`, DF-e só com `fiscal.dfe.manage` — lote 1.3, 2026-11-05)
> **Controller:** `PaletteSearchController@search` · **Component:** `CmdKPalette.tsx`

**Implementado em:** [`Modules/Fiscal/Http/Controllers/PaletteSearchController.php`](../../../Modules/Fiscal/Http/Controllers/PaletteSearchController.php) · [`resources/js/Pages/Fiscal/_components/CmdKPalette.tsx`](../../../resources/js/Pages/Fiscal/_components/CmdKPalette.tsx) · verificado@176f9bc (2026-07-01)

**Como** contador/operador
**Quero** buscar instantaneamente qualquer NF-e/NFC-e ou DF-e via Cmd+K (Mac) ou Ctrl+K (Win/Linux)
**Para** chegar em <2s na nota errada sem navegar entre sub-páginas

**DoD:**
- [x] Endpoint JSON validação 2-50 chars + permission gate + throttle 60/min
- [x] Multi-tenant via HasBusinessScope (ADR 0093)
- [x] 2 categorias top 5 (notas + dfe), LIKE em colunas indexáveis
- [x] `CmdKPalette.tsx` listener global Cmd/Ctrl+K + modal debounced 200ms
- [x] Atalhos ⌘K abre/fecha · Esc fecha · ↑↓ navega · Enter abre URL
- [x] FxShell mount global + botão Buscar habilitado
- [x] Pest contracts (validation + class + route)

**Non-Goals:** ações inline no palette, histórico de buscas, busca semântica/fuzzy.

### US-FISCAL-016 · Gerador SPED EFD-ICMS/IPI MVP — ✅ PR #8 Wave

> **Rota:** `GET /fiscal/sped/icms-ipi/{ano}/{mes}` (perm `fiscal.sped.export`)
> **Controller:** `SpedController@gerar` · **Service:** `Modules\Fiscal\Services\SpedIcmsIpiGeneratorService` (novo)

**Implementado em:** [`Modules/Fiscal/Http/Controllers/SpedController.php`](../../../Modules/Fiscal/Http/Controllers/SpedController.php) · [`Modules/Fiscal/Services/SpedIcmsIpiGeneratorService.php`](../../../Modules/Fiscal/Services/SpedIcmsIpiGeneratorService.php) · verificado@176f9bc (2026-07-01)

**Como** contador/Eliana
**Quero** baixar arquivo TXT EFD-ICMS/IPI direto do cockpit pra importar no PVA-EFD CONFAZ
**Para** entregar SPED Fiscal dentro do prazo dia 15

**DoD:**
- [x] Layout CONFAZ Guia Prático v3.1.1 perfil A (COD_VER=018)
- [x] 16 registros canônicos: Bloco 0 + Bloco C + Bloco 9
- [x] HasBusinessScope + cross-tenant guard (ADR 0093)
- [x] OTel span `fiscal.sped.gerar` + throttle 3/min
- [x] Sped.tsx botão Download habilitado quando notasAutorizadas > 0

**Non-Goals:** Bloco E, Bloco H, Bloco D, entradas DF-e, PIS/COFINS.

### US-FISCAL-017 · SPED EFD-ICMS/IPI Bloco E + Bloco H — ✅ PR #9 Wave

> **Service:** `SpedIcmsIpiGeneratorService` (expansão US-FISCAL-016)
> **Rota:** mesma `GET /fiscal/sped/icms-ipi/{ano}/{mes}` — arquivo agora inclui Bloco E + H

**Implementado em:** [`Modules/Fiscal/Services/SpedIcmsIpiGeneratorService.php`](../../../Modules/Fiscal/Services/SpedIcmsIpiGeneratorService.php) · verificado@176f9bc (2026-07-01) — expansão US-FISCAL-016 (registros `registroE110`/`registroH001`)

**Como** contador
**Quero** TXT SPED estruturalmente completo (Bloco E apuração + Bloco H esqueleto)
**Para** importar no PVA-EFD CONFAZ sem erro de "Bloco E ausente"

**DoD:**
- [x] Bloco E: `E001` + `E100` + `E110` (apuração consolidada via `array_sum` C190) + `E116` (condicional débitos > 0) + `E990`
- [x] Bloco H: `H001` (sempre IND_MOV=1 MVP) + `H990`
- [x] Bloco 9900 contadores incluem automaticamente os 7 tipos novos
- [x] Cobertura SPED: 23 registros canônicos

**Non-Goals:** saldo credor anterior real, Bloco H com dados Stock, ajustes E110 detalhados, EFD-Contribuições PIS/COFINS (backlog PR #10).

### US-FISCAL-011 · SPED Fiscal complete + PIS/COFINS — **backlog PR #10**

**Implementado em:** _pendente_ — backlog PR #10 (EFD-Contribuições PIS/COFINS + saldo credor real E110 + Bloco H com inventário real); Fase 2 GAP-7 de US-FISCAL-020. Nenhum código entregue ainda.

EFD-Contribuições (PIS/COFINS arquivo separado) + saldo credor real E110 + Bloco H com dados reais inventário 31/12.

### US-FISCAL-012 · Ações mutação NFe + DF-e — ✅ PR #4 Wave

> **Rotas:**
> - `POST /fiscal/acoes/nfe/{emissao}/cancelar` (perm `fiscal.nfe.acoes`)
> - `POST /fiscal/acoes/dfe/{recebido}/{acao}` (perm `fiscal.dfe.manage`, acao=cienciar|confirmar|desconhecer|nao_realizada)
> **Controller:** `AcoesController`

**Implementado em:** [`Modules/Fiscal/Http/Controllers/AcoesController.php`](../../../Modules/Fiscal/Http/Controllers/AcoesController.php) · [`resources/js/Pages/Fiscal/Dfe.tsx`](../../../resources/js/Pages/Fiscal/Dfe.tsx) · [`resources/js/Pages/Fiscal/_components/NotaDrawer.tsx`](../../../resources/js/Pages/Fiscal/_components/NotaDrawer.tsx) · verificado@176f9bc (2026-07-01) — Services `NfeService::cancelar`/`ManifestacaoService` vivem em `Modules/NfeBrasil`

**Como** contador/operador
**Quero** cancelar NFe autorizada (FSM cascade ADR 0143) e manifestar DF-e (4 ações SEFAZ) direto do cockpit Fiscal
**Para** não precisar abrir Modules/NfeBrasil canon pra ações operacionais

**DoD:**
- [x] AcoesController thin que delega NfeService::cancelar + ManifestacaoService
- [x] Validação motivo/justificativa ≥15 chars (regra CONFAZ SINIEF 07/2005)
- [x] Whitelist acao DF-e (4 valores) + guard 404
- [x] Throttle 30/min anti-DOS (protege SEFAZ webservice)
- [x] NotaDrawer botão Cancelar habilitado + modal motivo
- [x] Dfe.tsx coluna Ações com 4 botões + modal para desconhecer/nao_realizada
- [x] Pest `AcoesControllerTest` (validação + whitelist + métodos existentes)
- [x] back()->with('flash') — usuário fica na tela Fiscal

**Non-Goals (futuro PR):**
- ❌ Retransmitir nota rejeitada (exige re-build payload — Service NfeBrasil)
- ❌ Carta de Correção (CC-e) (exige texto correção 15-1000 + sequência)
- ❌ Inutilização faixa numérica (exige modal faixa início/fim + validação SEFAZ)

## 3. Regras Gherkin

### R-FISCAL-001 · Isolation multi-tenant Tier 0 (ADR 0093)

```
Given um usuário autenticado com business_id=1
And NfeEmissao tem registros pra business_id=1 e business_id=99
When ele acessa GET /fiscal/nfe
Then a lista deve conter SOMENTE notas business_id=1
And counts (rejeitadas, autorizadas) refletem somente business_id=1
```

Test: `Modules/Fiscal/Tests/Feature/NfeCockpitMultiTenantTest::it global scope HasBusinessScope esconde emissões cross-tenant na contagem do cockpit`.

### R-FISCAL-002 · Janela legal cancelamento (CONFAZ SINIEF 07/2005 Art. 14)

```
Given uma NF-e (modelo 55) autorizada emitida há 100h
When o cockpit calcula isCancelavel
Then deve retornar true (porque 100h < 168h prazo NF-e)

Given uma NFC-e (modelo 65) autorizada emitida há 30h
When o cockpit calcula isCancelavel
Then deve retornar false (porque 30h > 24h prazo NFC-e)
```

Test: `NfeCockpitMultiTenantTest::it isCancelavel respeita janela legal 24h NFC-e (modelo 65) vs 168h NF-e (modelo 55)`.

### R-FISCAL-003 · Permission gate por sub-feature

```
Given um usuário com permission fiscal.access mas NÃO fiscal.nfe.view
When ele acessa GET /fiscal/nfe
Then deve receber 403 Forbidden
```

(superadmin bypass via `auth()->user()->can('superadmin')` cobre todos gates fiscal.*).

## 4. Não-goals (PR #1)

- Ações de mutação (Cancelar/Retransmitir/CC-e/Inutilizar) — drawer mostra botões desabilitados com title="PR seguinte"
- Emissão nova (botão Emitir disabled)
- ⌘K palette completa
- JOIN com `transactions`/`contacts` pra dest_name correto (fallback `metadata->dest_name` neste PR)
- NFS-e, DF-e, SPED, Cert/Cfg, Eventos (sub-páginas separadas)

## Backlog ativo (Roadmap PRs)

| PR | Sub-página(s) | Esforço IA-pair | Score impact | Status |
|---|---|---|---|---|
| #1 #1183 | NF-e · NFC-e (cockpit + drawer) | 1 dia | base 0→60/100 | ✅ mergeado `8aef3d0fa` |
| #2 #1185 (Wave) | Cockpit (1) + NFS-e (3) + Eventos (5) | 1 dia | +20pp | ✅ mergeado `cabd29661` |
| #3 #1189 (Wave) | DF-e (4) + Cert/Cfg (6) + SPED (7) | 1 dia | +12pp | ✅ mergeado `e36e1e272` |
| #4 #1190 (Wave) | Cancelar NFe + Manifestar DF-e (4 ações) | 4h | +15pp (core) | ✅ mergeado `d10b117e1` |
| #5 #1249 (Wave) | CC-e (110110) + Inutilização faixa | 4h | +4pp | ✅ mergeado |
| #6 (Wave) | Retransmitir NFe rejeitada/denegada | 3h | +3pp | 🟡 em curso |
| #7 | ⌘K palette cross-fiscal | 6h | +8pp | 🔒 backlog |
| #8 | Gerador SPED real (EFD ICMS-IPI + PIS/COFINS) | 1+ semana | +10pp | 🔒 backlog |

**Meta:** Score Capterra Fiscal cockpit ≥ 88/100 pós-PR #6 (Retransmitir fecha gap workflow Bling). Wagner aprova nova meta.

## Histórico

- **v1.0.0** (2026-05-20) — SPEC.md inicial criado em PR #1183 (Fiscal cockpit NF-e). Módulo novo thin agregador.
- **v1.1.0** (2026-05-20) — PR #2 Wave consolidada: Cockpit + NFS-e + Eventos. 3 sub-páginas adicionadas (US-FISCAL-002, US-FISCAL-005, US-FISCAL-007). Permission `fiscal.nfse.view` nova. Roadmap reorganizado (5 PRs vs 7 originais).
- **v1.2.0** (2026-05-20) — PR #3 Wave final: DF-e + Cert/Cfg + SPED placeholder. **7 sub-páginas do design Cowork concluídas**. US-FISCAL-008/009/010 adicionadas + US-FISCAL-011 backlog (gerador SPED real). FxShell habilita todos 7 chips. Próximo PR foco em ações de mutação (cancelar/CC-e/etc).
- **v1.3.0** (2026-05-20) — PR #4 Wave Ações: AcoesController thin delegate pra NfeService::cancelar (FSM cascade ADR 0143) + ManifestacaoService (4 ações DF-e). NotaDrawer Cancelar habilitado + modal motivo. Dfe.tsx coluna Ações com 4 botões manifesto. US-FISCAL-012 adicionada. Roadmap reorganizado (Retransmitir+CCe+Inut viraram PR #5).
- **v1.4.0** (2026-05-20) — PR #5 Wave CCe + Inutilização: `NfeCartaCorrecaoService` novo (espelhado em `NfeInutilizacaoService` — não inflar NfeService 900 linhas). 2 rotas + 2 métodos no AcoesController. NotaDrawer botão CC-e habilitado + modal texto correção 15-1000. Nfe.tsx header "Inutilizar faixa" + `InutilizacaoModal.tsx` (componente extraído). US-FISCAL-013 adicionada. Retransmitir nota rejeitada permanece backlog PR #6 (re-build payload exige scope dedicado). Meta Capterra Fiscal ≥85/100.
- **v1.5.0** (2026-05-20) — PR #6 Wave Retransmitir: `NfeService::retransmitir` método novo (UPDATE antiga `status=inutilizada` + `transaction_id=null` preservation contract CONFAZ Art. 14 — NUNCA forceDelete + `emitirParaTransaction` novo número). AcoesController método retransmitir + rota POST. NotaDrawer botão Retransmitir habilitado + modal confirm explicativo. US-FISCAL-014 adicionada. Meta Capterra ≥88/100.
- **v1.6.0** (2026-05-20) — PR #7 Wave ⌘K palette: `PaletteSearchController` + `CmdKPalette.tsx` listener global Cmd/Ctrl+K + endpoint JSON 2 categorias (notas + dfe). FxShell mount global + botão Buscar habilitado. US-FISCAL-015 adicionada. Meta Capterra ≥96/100.
- **v1.7.0** (2026-05-20) — PR #8 Wave SPED MVP: `SpedIcmsIpiGeneratorService` novo + SpedController::gerar download TXT EFD-ICMS/IPI v3.1.1 perfil A + Sped.tsx botão habilitado. 16 registros canônicos (Blocos 0+C+9). US-FISCAL-016 adicionada. Meta Capterra **100/100**.
- **v1.8.0** (2026-05-20) — PR #9 Wave Bloco E + H: expande SpedIcmsIpiGeneratorService com 7 registros (E001+E100+E110+E116+E990+H001+H990). Apuração ICMS consolidada via array_sum C190. E116 condicional. Bloco H esqueleto. US-FISCAL-017 adicionada. Cobertura SPED: 23 registros canon (estrutura completa pra validação PVA-EFD CONFAZ).
- **v1.9.0** (2026-05-25) — **Onda ESTABILIZAR** (audit sênior GAP-FISCAL-001 + GAP-FISCAL-002): (a) Consolidação sidebar — `Modules/NfeBrasil/DataController.modifyAdminMenu` removeu 3 entries duplicadas (Notas/Manifestação/Certificado); `Modules/Fiscal/DataController.modifyAdminMenu` virou hub canon com 4 entries no grupo fiscal (Cockpit /fiscal · Notas /fiscal/nfe · Manifestação /fiscal/dfe · Certificado /fiscal/config). Wagner apontou 2026-05-25 "fiscal manifestação certificado tem telas competindo + cockpit não implementado". (b) Comando `fiscal:habilitar-business {biz}` idempotente provisiona 6 perms `fiscal.*` ao role Admin#{biz} (NÃO atribui fiscal.sped.export — GAP-FISCAL-003 hardcodes pendentes). (c) Cache Redis 60s KPIs Cockpit + listener invalidação em NFeAutorizada/NFCeAutorizada + reuse cert/dfeCount entre computeKpis/computeAlerts (2 queries redundantes eliminadas). (d) Palette anti-DOS min:3 chars (era min:2 — leading wildcard `LIKE %q%` pode full-scan tabelas com 50k+ NFe). (e) Feature flag `fiscal.sped_simples_only_lock=true` default produção bloqueia download SPED com 503 explicativo enquanto SpedIcmsIpiGeneratorService tem 6 hardcodes Tier-0 (audit sênior §"Surpresa estratégica" R1 multa fiscal interestadual). US-FISCAL-018 in_progress (provisionamento técnico ✅ · briefing Larissa pending), US-FISCAL-019 done. 19 Pest tests novos verdes (CockpitCacheTest 6 + SidebarConsolidacaoTest 10 + SimplesOnlyGateConfigTest 3 + HabilitarBusinessCommandTest 6 + SimplesOnlyGateTest 5 — alguns skipados em SQLite-only por exigirem MySQL ADR 0101).
- **v1.10.0** (2026-11-06) — Reconciliação com o código (auditoria do Fiscal, lote 4): US-FISCAL-021 e US-FISCAL-025 ganham âncora `_parcial_` (cálculo, grupo UB e schema automático do CRT 3 entregues; faltam a validação das rejeições e a Saúde fiscal); US-FISCAL-024 ganha âncora `_pendente_`; US-FISCAL-020 recebe nota da UF de origem vinda de coluna inexistente (decisão [W] em aberto); `related_adrs` troca o slug inexistente da 0101 pela 0358 e acrescenta a 0442. As notas "Meta Capterra" das versões 1.4–1.7 eram metas do dia, não medição: a ficha mediu 75/100 em 2026-07-03 (`CAPTERRA-FICHA.md`).

## Referências

- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant Tier 0 IRREVOGÁVEL
- [ADR 0094](../../decisions/0094-constituicao-v2-7-camadas-8-principios.md) — Constituição v2
- [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) — doutrina de teste, tenant 98 (supersede a 0101 de testes; o slug `0101-tests-business-id-1-nunca-cliente` citado até a v1.9.0 não existe no repo)
- [ADR 0442](../../decisions/0442-ibscbs-automatico-regime-normal-emenda-0321.md) — IBS/CBS automático no regime normal
- [ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md) — MWART canônico
- [ADR 0114](../../decisions/0114-prototipo-ui-cowork-loop-formalizado.md) — Cowork loop
- [ADR 0143](../../decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md) — FSM cancel cascade
- SCOPE: [`memory/requisitos/Fiscal/SCOPE.md`](SCOPE.md)
- RUNBOOK: [`RUNBOOK-nfe.md`](RUNBOOK-nfe.md)
- Visual comparison: [`nfe-visual-comparison.md`](nfe-visual-comparison.md)

## Onda Audit Sênior 2026-05-25

> Origem: [`AUDIT-SENIOR-2026-05-25.md`](AUDIT-SENIOR-2026-05-25.md). Fiscal 66/100 Bom-baixo → projetado 80+ pós Onda ESTABILIZAR.
> Bypass MCP `tasks-create` (mcp_jira_projects ainda não tem entry "Fiscal") — webhook sincroniza no próximo push.

### US-FISCAL-018 · Habilitar cockpit Fiscal Larissa biz=4 + canary 7d smoke

**Implementado em:** _parcial_ · [`Modules/Fiscal/Console/Commands/HabilitarBusinessCommand.php`](../../../Modules/Fiscal/Console/Commands/HabilitarBusinessCommand.php) · [`config/fiscal.php`](../../../config/fiscal.php) · [`Modules/Fiscal/Http/Controllers/SpedController.php`](../../../Modules/Fiscal/Http/Controllers/SpedController.php) · verificado@176f9bc (2026-07-01) — falta rodar comando em prod + briefing Larissa + canary 7d + smoke (humano-limitado, backlog)

> owner: wagner · priority: p0 · estimate: 8h · type: story
> blocked_by: —

**Sintoma:** Larissa já emite NFe via NfeBrasil; falta apenas permissão Fiscal pra ela validar regras tributárias por NCM (vestuário NCM 61-63 Simples Nacional).

**Pré-req crítico:** Feature flag `fiscal.sped_simples_only_lock=true` provisionada ANTES de habilitar biz=4 — proteção R1 multa fiscal interestadual.

**Acceptance:**
- [x] Feature flag `fiscal.sped_simples_only_lock=true` em [config/fiscal.php](../../../config/fiscal.php) (default true em produção)
- [x] Gate HTTP em `SpedController::gerar` retorna 503 explicativo quando flag true (superadmin bypassa)
- [x] Comando `php artisan fiscal:habilitar-business {biz}` idempotente — provisiona 6 perms `fiscal.*` ao role Admin#{biz} + garante package_details.fiscal_module=1 ([HabilitarBusinessCommand.php](../../../Modules/Fiscal/Console/Commands/HabilitarBusinessCommand.php))
- [x] Comando NUNCA atribui `fiscal.sped.export` (audit sênior GAP-FISCAL-003 ainda pendente)
- [x] Pest `HabilitarBusinessCommandTest` cobre idempotência + cross-tenant scope (5 tests + 1 contract)
- [ ] Wagner roda `php artisan fiscal:habilitar-business 4` em prod via SSH (humano-limitado)
- [ ] Wagner sign-off briefing Larissa (30min humano-limitado)
- [ ] Canary 7d biz=4 com observação ativa Wagner
- [ ] Smoke browser MCP salvo

**Refs:** AUDIT-SENIOR-2026-05-25.md §GAP-FISCAL-001, [TaxRadar NCM Vestuário](https://taxradar.app/blog/ncm/ncm-texteis-vestuario-guia-completo-classificacao)

### US-FISCAL-019 · Cache Redis 60s KPIs + anti-DOS palette LIKE — ✅ Onda ESTABILIZAR

**Implementado em:** [`Modules/Fiscal/Http/Controllers/CockpitController.php`](../../../Modules/Fiscal/Http/Controllers/CockpitController.php) · [`Modules/Fiscal/Listeners/InvalidaCockpitCacheListener.php`](../../../Modules/Fiscal/Listeners/InvalidaCockpitCacheListener.php) · [`Modules/Fiscal/Http/Controllers/PaletteSearchController.php`](../../../Modules/Fiscal/Http/Controllers/PaletteSearchController.php) · verificado@176f9bc (2026-07-01)

> owner: wagner · priority: p1 · estimate: 8h · status: done · type: story
> blocked_by: —

**Sintoma:** KPIs do cockpit Fiscal sem cache (recalcula a cada request). Palette `LIKE %q%` sem índice = anti-DOS vulnerability.

**Acceptance:**
- [x] Cache Redis 60s nos KPIs via `Cache::remember('fiscal:cockpit:kpis:biz:'.$businessId, 60, ...)` em [CockpitController::index](../../../Modules/Fiscal/Http/Controllers/CockpitController.php)
- [x] Invalidação automática em `NFeAutorizada` + `NFCeAutorizada` events via [InvalidaCockpitCacheListener](../../../Modules/Fiscal/Listeners/InvalidaCockpitCacheListener.php) registrado em [FiscalServiceProvider](../../../Modules/Fiscal/Providers/FiscalServiceProvider.php)
- [x] Reuse de `$cert` + `$dfeCount` entre `computeKpis` e `computeAlerts` (2 queries redundantes eliminadas — audit sênior linha 248-249)
- [x] Palette `q` min 3 chars (era 2) — anti-DOS leading wildcard pra biz com 50k+ NFe ([PaletteSearchController](../../../Modules/Fiscal/Http/Controllers/PaletteSearchController.php))
- [x] Pest `CockpitCacheTest` (6 tests — cache key format, TTL, reuse contract, isolation multi-tenant, listener invalidação)
- [x] Pest `PaletteSearchControllerTest` atualizado pra validar min:3 (era min:2)

**Refs:** AUDIT-SENIOR-2026-05-25.md §GAP-FISCAL-002

### US-FISCAL-020 · Integrar MotorTributarioService NfeBrasil — elimina 6 hardcodes Tier-0 SPED — ✅ Onda CONSOLIDAR

**Implementado em:** [`Modules/Fiscal/Services/SpedIcmsIpiGeneratorService.php`](../../../Modules/Fiscal/Services/SpedIcmsIpiGeneratorService.php) · verificado@176f9bc (2026-07-01) — Fase 1 (fallback safe + CFOP interno/interestadual) entregue; Fase 2 Strategy Pattern por regime é escopo separado (GAP-7)

> owner: wagner · priority: p0 · estimate: 24h · status: done (Fase 1 — fallback safe entregue · Fase 2 Strategy Pattern por regime fica GAP-7) · type: story
> blocked_by: —

**Sintoma crítico:** `SpedIcmsIpiGeneratorService` tem **6 hardcodes Tier-0** que funcionam ACIDENTALMENTE pra Larissa porque coincidem com vestuário Simples Nacional:
1. NCM `00000000`
2. CST `102` (CSOSN Simples)
3. CFOP `5102` (operação dentro da UF)
4. ALIQ `0`
5. COD_MUN hardcoded
6. COD_PART hardcoded

**Quebra na primeira venda interestadual contribuinte** (CFOP 6102 com ICMS-ST). Não é refactor de qualidade — é pré-requisito não-óbvio da Onda 6 (Reforma Tributária IBS/CBS).

**Acceptance:**
- [x] Refactor `SpedIcmsIpiGeneratorService` chama `MotorTributarioService` via DI opcional ([SpedIcmsIpiGeneratorService.php](../../../Modules/Fiscal/Services/SpedIcmsIpiGeneratorService.php))
- [x] 6 hardcodes ESPALHADOS eliminados — centralizados em 6 constantes `private const FALLBACK_*` (NCM/CST/CFOP_INTERNO/CFOP_INTERESTADUAL/ALIQ/COD_GEN)
- [x] Fallback safe Simples Nacional quando motor lança `NcmObrigatorioException` ou `TributacaoNaoConfiguradaException` (caso atual Larissa — log INFO + emissão correta)
- [x] Diferenciação CFOP interno (5102) vs interestadual (6102) via UF origem/destino — **elimina R1 audit** (multa fiscal Larissa vendendo SC→RS)
- [x] `resolverTributoItem()` resolve via MotorTributarioService → TributoCalculado real (cst/cfop/aliq/vl_icms) quando configurado
- [x] `keyTotalizadorC190()` chave composta CST|CFOP|ALIQ (era hardcode `return '102'`)
- [x] `extrairNcmDaEmissao()` lê metadata real (era hardcode `'00000000'` SEMPRE)
- [x] Pest `SpedMotorTributarioIntegrationTest` (10 tests) — refactor source contract + DI opcional + fallback Simples interno/interestadual + motor configurado Lucro Presumido CFOP 6102 ALIQ 18% + exception handling
- [x] Tests existentes (`SpedIcmsIpiGeneratorServiceTest`) verde — back-compat 100%

**Fase 2 (futuro GAP-7 audit sênior — Strategy Pattern por regime):**
- [ ] Items reais via JOIN `transactions_sell_lines` (escopo separado — fora desta wave)
- [ ] Strategy `SimplesNacionalStrategy` / `LucroPresumidoStrategy` / `LucroRealStrategy` resolvidos via `NfeBusinessConfig.regime`
- [ ] COD_MUN IBGE municipio-level via lookup `business->city_id` (placeholder UF+0000 mantém esta wave)
- [ ] Pós Strategy entregue, feature flag `fiscal.sped_simples_only_lock` pode ser baixada pra `false` em prod

**Refs:** AUDIT-SENIOR-2026-05-25.md §GAP-FISCAL-003 + §"Surpresa estratégica" R1 multa fiscal interestadual
- [ ] Migration `nfe_fiscal_rules` 5 colunas (NCM/CFOP/UF/regime/aliq) provisionada

**Refs:** AUDIT-SENIOR-2026-05-25.md §GAP-FISCAL-003, ADR 0186

> ⚠️ **Medido em 2026-11-06 (`origin/main` 0eb214f534):** o código entregue existe, mas a UF de origem
> que decide CFOP 5102 × 6102 vem de `$business->state ?? 'SP'`
> (`SpedIcmsIpiGeneratorService.php`, 3 sites: L122, L436, L440), e a tabela `business` não tinha coluna
> `state` no CT 100 em 2026-09-04 (anexo da proposta abaixo; não re-medido aqui) — a comparação roda, com a origem sempre `SP`. A trava `fiscal.sped_simples_only_lock`
> segue `true` por padrão (`config/fiscal.php:158`). Reabrir ou emendar esta US é decisão [W], em
> aberto na [proposta 2026-09-04](../../decisions/proposals/2026-09-04-sped-identificacao-do-emitente-fonte-de-verdade.md)
> §7 item 6. O status acima fica como estava até essa decisão.

## Onda 6 — Reforma + refinamento (CAPTERRA-INVENTARIO 2026-07-03 · Passo 2)

### US-FISCAL-021 · IBS/CBS cálculo no MotorTributarioService (Onda 6 — sair do scaffold)

> owner: wagner · priority: p0 · estimate: 28h · type: story
> blocked_by: —

**Implementado em:** _parcial_ · [`Modules/NfeBrasil/Services/MotorTributarioService.php`](../../../Modules/NfeBrasil/Services/MotorTributarioService.php) · [`Modules/NfeBrasil/Services/Tributacao/TributoCalculado.php`](../../../Modules/NfeBrasil/Services/Tributacao/TributoCalculado.php) · [`Modules/NfeBrasil/Services/NfeService.php`](../../../Modules/NfeBrasil/Services/NfeService.php) · verificado@0eb214f (2026-11-06) — cálculo, campos e grupo UB entregues; falta medir a validação das regras de rejeição da NT 2025.002 e os cenários monofásica, crédito presumido e imune

> **Reconciliado em 2026-11-06** (regra de precedência: teste > casos > charter > SPEC). O campo de status
> (estava "todo", de 2026-07-03) saiu do bloco: a fonte de done-ness é a âncora ([ADR 0302](../../decisions/0302-fonte-unica-doneness-anchor-aposenta-status-spec.md)). Os
> checkboxes abaixo seguem os de 2026-07-03. Medido no `origin/main` 0eb214f534:
> `MotorTributarioService::aplicarRegra`/`aplicarDefaults` devolvem `c_class_trib`, `cst_ibs`,
> `cst_cbs`, alíquotas e valores IBS/CBS; `TributoCalculado` expõe os campos; `NfeService` monta o
> grupo UB (PL_010_V1). Prova: `Modules/NfeBrasil/Tests/Feature/SerializacaoIbsCbsTest.php`
> (Simples × CRT 3, XSD, cross-check motor→XML, item sem CST) e
> `RegraTributariaIbsCbsValidacaoTest.php` (a regra grava os 5 campos). Não medido: validação das
> rejeições 1106/960 e os cenários monofásica, crédito presumido e imune. O teste usa o tenant 98
> ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)), não biz=1.

**Origem:** CAPTERRA-INVENTARIO Fiscal 2026-07-03 (cap #7, GAP-FISCAL-004) — único P0 zerado da ficha (nota 75/100). Programa de Ondas Passo 2.

**Contexto:** schema já pronto (migration `2026_05_26_000001_add_ibs_cbs_to_nfe_fiscal_rules` tem colunas `c_class_trib`/`cst_ibs`/`cst_cbs`/`aliquota_ibs`/`aliquota_cbs`), mas `MotorTributarioService` tem **0 lógica de cálculo** IBS/CBS. Concorrentes ERP (Bling auto-fill, Tiny, Omie datado) e middleware (PlugNotas calculadora) já cobrem.

**Testado em:** [`Modules/NfeBrasil/Tests/Feature/SerializacaoIbsCbsTest.php`](../../../Modules/NfeBrasil/Tests/Feature/SerializacaoIbsCbsTest.php) · [`Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php`](../../../Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php)

**Aceite:** os checkboxes abaixo são de 2026-07-03; o estado medido está na nota acima.

**Acceptance:**
- [ ] `MotorTributarioService::calcular()` retorna `cClassTrib` + CST IBS/CBS + alíquotas IBS/CBS a partir das colunas de `nfe_fiscal_rules` (cascade existente)
- [ ] `TributoCalculado` expõe campos IBS/CBS
- [ ] Preenche grupo UB (IBSUF/IBSMun/CBS) no XML da NF-e/NFC-e
- [ ] Valida NT 2025.002 (regras LA01-30/N12-110; rejeições 1106/960)
- [ ] Fallback safe Simples Nacional (biz=1/biz=4 não destacam até 2027-01)
- [ ] Pest ≥5 cenários (Simples, Regime Normal CRT=3, monofásica, crédito presumido, imune)
- [ ] Tests biz=1 (ADR 0101), NUNCA biz=4

**Dependência técnica:** `nfephp-org/sped-nfe` com IBS/CBS (hoje só `dev-master` + `TraitTagDetIBSCBS`; tag estável v5.1.34 SEM reforma — issue #1274 sem data). Avaliar pin `dev-master` vs aguardar release.

**Prazo regulatório:** homologação obrig. passou 01/07/2026; **produção obrigatória 03/08/2026** (CRT 3 Normal). Risco imediato contido (pilotos Simples) mas crítico se migrar regime.

**2026-10-26 · [ADR 0442](../../decisions/0442-ibscbs-automatico-regime-normal-emenda-0321.md):** o emitente CRT 3 passa a usar o schema PL_010 sem opt-in (`NfeService::schemaReforma`); CRT 1/2 seguem a flag, byte-idêntico. Prova: `SerializacaoIbsCbsTest` UC-FNFE-47/48.

**Refs:** CAPTERRA-FICHA Fiscal §7 · AUDIT-SENIOR-2026-05-25 GAP-FISCAL-004 · ADR ARQ-0004 (schema flexível CBS/IBS) · esta US é o **CÁLCULO** (o scaffold de schema já foi mergeado na migration `add_ibs_cbs_to_nfe_fiscal_rules`).

### US-FISCAL-022 · Health-check certificado A1 (cron alerta vencimento)

> owner: — · priority: p1 · estimate: 4h · status: done · type: story
> blocked_by: —

**Implementado em:** [`Modules/Fiscal/Console/Commands/CertHealthCheckCommand.php`](../../../Modules/Fiscal/Console/Commands/CertHealthCheckCommand.php) · [`app/Console/Kernel.php`](../../../app/Console/Kernel.php) (schedule 06:30 BRT) · [`Modules/Fiscal/Providers/FiscalServiceProvider.php`](../../../Modules/Fiscal/Providers/FiscalServiceProvider.php) (registro)

**Testado em:** [`Modules/Fiscal/Tests/Feature/CertHealthCheckCommandTest.php`](../../../Modules/Fiscal/Tests/Feature/CertHealthCheckCommandTest.php) — 6 casos.

**Contrato:** [`_telas/cert-health-check.casos.md`](_telas/cert-health-check.casos.md) (`UC-FCERT-01..06`). ⚠️ A suíte **skipa** em SQLite e sem `nfe_certificados`/`mcp_alertas_eventos` MySQL: leia *assertions*, não `0 failed`.

**Origem:** CAPTERRA-INVENTARIO Fiscal 2026-07-03 (cap #13, 🟡 PARCIAL) — mercado (todos middlewares + Bling/Omie) alerta vencimento de cert; oimpresso só exibe validade estática.

**DoD:**
- [x] Comando artisan `fiscal:cert-health-check` — registrado no [`FiscalServiceProvider:33`](../../../Modules/Fiscal/Providers/FiscalServiceProvider.php) (padrão nWidart, não no Kernel) e **agendado** em [`app/Console/Kernel.php:236`](../../../app/Console/Kernel.php): `dailyAt('06:30')` · `America/Sao_Paulo` · `withoutOverlapping()` · `environments(['live'])`
- [x] Por business com cert A1: calcula dias-a-vencer
- [x] dias-a-vencer ≤ 30 → cria/atualiza entry em **`mcp_alertas_eventos`** (dedup por `chave_idempotencia = cert_a1_vencimento:{business}:{uuid}`). _A redação original dizia `mcp_alertas`; o próprio Command documenta a distinção — `mcp_alertas` são as **regras/config** (enum fixo, sem "cert"), `mcp_alertas_eventos` são as **instâncias disparadas** (ADR 0055). Corrigido aqui, não no código._
- [x] Multi-tenant scope (ADR 0093) — cada alerta escopado ao business do cert
- [x] Pest: cert vencendo em 15d gera alerta · cert válido 200d não gera · cert vencido gera `critical` · idempotente (2× não duplica) · `--dry-run` não persiste · comando aparece em `artisan list`
- [x] Log estruturado — `Log::info('fiscal:cert-health-check', $stats)`

> ⚠️ **Dívida herdada, fora do escopo desta correção:** o teste ancora em `CERT_HC_BIZ = 1` citando a
> ADR 0101. A [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) supersede
> a 0101 e move o tenant de teste para o fictício **98**. Trocar isso mexe em asserção e é intent
> próprio — registrado aqui para não virar "descoberta" futura.

**Refs:** CAPTERRA-FICHA Fiscal §9 automation_targets `health-check-cert-a1` · ConfigController (fonte da validade).

### US-FISCAL-024 · IBS/CBS — split UF/Município na régua fiscal (coluna de schema)

> owner: — · priority: p2 · estimate: 6h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — `nfe_fiscal_rules` só tem a alíquota IBS combinada e `NfeService` zera o `gIBSMun` (comentário "MODELAGEM v1"); nenhuma coluna de split no código (medido 2026-11-06).

**Origem:** follow-up documentado da US-FISCAL-021 PR-D ([#3778](https://github.com/wagnerra23/oimpresso.com/pull/3778)). A serialização do grupo UB hoje lança o IBS combinado **100% em `gIBSUF`** e zera `gIBSMun`, porque `nfe_fiscal_rules` guarda **uma** alíquota IBS combinada (`aliquota_ibs`). O `vIBS` do item fica correto (=vIBSUF+vIBSMun), XSD-válido PL_010_V1, e é **inerte hoje** (pilotos Simples → 0). Mas um business em modo `full` com alíquotas **UF ≠ Município** legisladas precisa do split real.

**Contexto técnico:**
- Modelagem v1 documentada em `NfeService::adicionarItem` (bloco IBS/CBS — comentário "MODELAGEM v1").
- Régua: `nfe_fiscal_rules` (migration `2026_05_26_000001`) só tem `aliquota_ibs`/`aliquota_cbs` combinadas.
- Motor: `MotorTributarioService::aplicarRegra`/`aplicarDefaults` populam `TributoCalculado.{aliquota_ibs,valor_ibs}`.

**Acceptance:**
- [ ] Migration adiciona colunas nullable de split em `nfe_fiscal_rules` (ex: `aliquota_ibs_uf` + `aliquota_ibs_mun`), `decimal(7,4)` default null — sem breaking (back-compat: null → cai no combinado atual = 100% UF).
- [ ] `TributoCalculado` expõe `valor_ibs_uf`/`valor_ibs_mun` (ou alíquotas UF/Mun); motor popula a partir das colunas de split quando presentes.
- [ ] `NfeService::adicionarItem` usa `gIBSUF`+`gIBSMun` do split quando configurado; **fallback** pro comportamento v1 (100% UF, Mun 0) quando o split é null. `vIBS` do item segue == soma UF+Mun == `valor_ibs` do motor.
- [ ] Pest (CT100/MySQL, allowlist `nfebrasil-pest`): (a) sem split → idêntico ao v1 (byte-idêntico); (b) com split → `gIBSUF` e `gIBSMun` com valores distintos, XSD-válido PL_010_V1, cross-check numérico UF+Mun.
- [ ] REGRA MESTRE: antes→depois provando que quem não configura split não muda; só business com split configurado destaca UF/Mun separado.

**Não bloqueia a ativação inicial** (a ativação `full` funciona com o combinado v1); é refinamento de fidelidade fiscal pra quem precisar de alíquotas municipais diferenciadas.

**Refs:** US-FISCAL-021 · [ADR 0321](../../decisions/0321-pin-sped-nfe-dev-master-ibs-cbs.md) · ADR ARQ-0004 · NT 2025.002 (grupo UB IBSUF/IBSMun).

> **Nota Passo 2:** cap #8/#14 (cache KPIs + índice palette) **NÃO** virou US — já entregue em **US-FISCAL-019** (✅ done, GAP-FISCAL-002 fechado). US-FISCAL-023 gerada por engano foi descartada antes de persistir (dedup falhou pq `tasks-list` default só lista ativas).

## Lacunas do levantamento de 2026-10-25 (frente Fiscal) — registradas em 2026-10-26

> Origem: comparação com concorrentes (8 análises, commit `a8d85ae42d`), re-medida no `main` de 2026-10-26.
> Os itens que viraram código têm US no SPEC do NfeBrasil: US-NFE-072 (ST/DIFAL, PRs #9828/#9841),
> US-NFE-073 (XML ao contador, #9847), US-NFE-064 (rota da devolução, #9851) e R-NFE-040 (#9861).
> EFD-Contribuições já é a US-FISCAL-011; CT-e/MDF-e da entrega da gráfica já é a US-COMVIS-016.

### US-FISCAL-025 · IBS/CBS na NF-e de todo emissor do regime normal — **Legal**

> owner: — · priority: p0 · estimate: 4h · type: story
> blocked_by: — ([W] 2026-10-26: ligar automático para todo CRT 3, por ADR nova que emenda a 0321)

**Implementado em:** _parcial_ · [`Modules/NfeBrasil/Services/NfeService.php`](../../../Modules/NfeBrasil/Services/NfeService.php) · `NfeService::schemaReforma` · verificado@0eb214f (2026-11-06) — CRT 3 usa `PL_010_V1` sem opt-in ([ADR 0442](../../decisions/0442-ibscbs-automatico-regime-normal-emenda-0321.md), prova `SerializacaoIbsCbsTest` UC-FNFE-47/48); falta a Saúde fiscal apontar a regra do regime normal sem CST IBS/CBS (`SaudeFiscalService` não tem checagem de IBS/CBS)

> Texto original desta linha (2026-10-26): *"hoje o grupo UB só sai com `reforma_tributaria_modo` em
> `full`/`hybrid_2026`"*. Deixou de valer com a ADR 0442 no mesmo dia.

Como empresa do regime normal, quero que a NF-e leve o grupo IBS/CBS sem eu ter de ligar nada, porque o preenchimento é obrigatório para fatos geradores desde 03/08/2026 (Ato Conjunto RFB/CGIBS nº 4/2026; a rejeição UB12-10 segue suspensa desde a NT 2025.002 v1.51, sem nova data).

**Testado em:** [`Modules/NfeBrasil/Tests/Feature/SerializacaoIbsCbsTest.php`](../../../Modules/NfeBrasil/Tests/Feature/SerializacaoIbsCbsTest.php) — UC-FNFE-47/48

**Aceite:** CRT 3 usa o schema PL_010 por padrão (o `legacy` deixa de valer para regime normal); o grupo sai quando a regra tem CST IBS/CBS e cClassTrib; a Saúde fiscal aponta a regra do regime normal sem CST IBS/CBS; Simples segue sem grupo até 2027. Em produção não há emissor CRT 3 hoje (medido 26/10).

### US-FISCAL-026 · IBS/CBS na DPS da NFS-e nacional — **Legal**

> owner: — · priority: p1 · estimate: 6h · status: todo · type: story
> blocked_by: o contador informar CST, cClassTrib e o indicador de operação (cIndOp) do serviço

**Implementado em:** _pendente_ — `Modules/NFSe/Adapters/SnNfseAdapter.php::buildDps` não monta o grupo `IBSCBS` (o XSD v1.01 do repo já o tem, `tiposComplexos_v1.01.xsd`, `TCRTCInfoIBSCBS`, `minOccurs=0`).

Como prestador do regime normal, quero que a DPS leve finNFSe, indFinal, cIndOp, indDest e o CST/cClassTrib do IBS/CBS, para a Sefin calcular os tributos novos. Os códigos vêm do contador (lei 4 do módulo: o sistema não inventa).

### US-FISCAL-027 · NFS-e em município fora do padrão nacional — **Legal**

> owner: — · priority: p3 · estimate: 16h · status: todo · type: epic
> blocked_by: backlog — [W] 2026-10-26: "nenhum município por ora"; não construir até haver município com cliente que precise

**Implementado em:** _pendente_ — só o emissor nacional emite; o padrão ABRASF só cancela (`AbrasfV204CancelDriver.php`).

### US-FISCAL-028 · SPED EFD-ICMS/IPI blocos D e K — **P2**

> owner: — · priority: p2 · estimate: 16h · status: todo · type: epic
> blocked_by: —

**Implementado em:** _pendente_ — `Modules/Fiscal/Services/SpedIcmsIpiGeneratorService.php` gera os blocos básicos + E + H esqueleto (US-FISCAL-016/017). O H com inventário real e o saldo credor do E110 estão na US-FISCAL-011. Falta o bloco D (serviços de transporte/comunicação, quando houver CT-e). O bloco K sai com os saldos (K200 e K280, `Modules/Fiscal/Services/Sped/SaldosDoBlocoK.php`, função `sped_saldos`, desligada por empresa); a produção e o consumo (K210 a K275) seguem pendentes e só interessam à indústria de grande faturamento. **Fatia 1 (2026-10-27):** o arquivo passa a ter os 10 blocos obrigatórios na ordem do Guia Prático v3.2.3 (D, G, K, B e 1 sem dados), `COD_VER` por ano pela NT 2025.001 (`Modules/Fiscal/Services/Sped/EfdIcmsIpiLeiaute.php`), `9990` contando o `9999` e `C001`=1 em mês sem nota — `UC-FSPED-11..14` em `resources/js/Pages/Fiscal/Sped.casos.md`. D e K **com dados** seguem pendentes.

**Perguntas abertas ao contador (o sistema não decide):**
1. Registro `1010`: os 13 indicadores saem `N`. `IND_CART` (registro 1601, vendas com instrumento eletrônico de pagamento) depende da UF e do que a empresa vende no cartão/PIX — qual valor por empresa?
2. Bloco B: emitente do **DF** precisa do ISS no bloco B (B020…). Hoje sai sempre sem dados. Algum cliente é do DF?
3. Bloco K: qual empresa é industrial/equiparada (`IND_ATIV`=0) e qual leiaute adota (`K010`: simplificado, completo ou restrito a saldos)? Hoje `IND_ATIV`=1 fixo e K sem dados.
4. Bloco H: o inventário (H005/H010) vai na EFD de fevereiro com a posição de 31/12 — qual critério de valor (custo médio, último custo) o contador aceita?

### US-FISCAL-029 · MDF-e e CT-e no módulo novo — **P2**

> owner: — · priority: p2 · estimate: 24h · status: todo · type: epic
> blocked_by: sinal de cliente que transporte carga própria (ADR 0105 não se aplica a pedido [W]; falta só o recorte)

**Implementado em:** _pendente_ — fatia 1 (rascunho, sem transmitir): tabelas `nfe_mdfes`/`nfe_mdfe_notas`/`nfe_ctes` em `Modules/NfeBrasil/Database/Migrations/2026_12_21_000001_create_nfe_transporte_tables.php` · `Modules/NfeBrasil/Models/NfeMdfe.php` · `Modules/NfeBrasil/Models/NfeCte.php` · `Modules/NfeBrasil/Services/Transporte/TransporteRascunhoService.php` · teste `Modules/NfeBrasil/Tests/Feature/TransporteRascunhoTest.php` (UC-FTX-01..04, tenant 98 × 99). Tela `/fiscal/transporte` (lista e rascunho) em `resources/js/Pages/Fiscal/Transporte.tsx` + `Modules/Fiscal/Http/Controllers/TransporteController.php` + `Modules/Fiscal/Tests/Feature/TransporteControllerTest.php` (UC-FTX-10..15), atrás da flag por empresa `useV2FiscalTransporte` (desligada por padrão); contrato `resources/js/Pages/Fiscal/Transporte.casos.md`. Aba "MDF-e · CT-e" na barra em `resources/js/Pages/Fiscal/_lib/paginas-fiscais.tsx` (só onde o menu do Fiscal traz a rota, ghost em `Modules/Fiscal/Http/Controllers/DataController.php` atrás da mesma flag; teste `Modules/Fiscal/Tests/Feature/MenuPermissaoTest.php`). Falta a emissão (sped-mdfe/sped-cte, ADR 0444). O `app/Http/Controllers/CteController.php` legado não é reaproveitado. Caso de uso conhecido: entrega da gráfica (US-COMVIS-016).

### US-FISCAL-030 · Apuração do DAS e guia GNRE — **P3**

> owner: — · priority: p3 · estimate: 16h · status: todo · type: epic
> blocked_by: —

**Implementado em:** _pendente_ — o cálculo e a tela existem, sem o lançar a pagar: `Modules/NfeBrasil/Services/Tributacao/ApuracaoDasService.php` · `Modules/NfeBrasil/Tests/Feature/ApuracaoDasTest.php` · contrato `memory/requisitos/Fiscal/_telas/apuracao-das.casos.md` (apuração do DAS pelo Anexo) · tela `resources/js/Pages/Fiscal/Das.tsx` + `Modules/Fiscal/Http/Controllers/DasController.php` + `Modules/Fiscal/Tests/Feature/DasControllerTest.php`, atrás da flag por empresa `useV2FiscalDas` (desligada por padrão). Falta o lançar a pagar (o Financeiro segue com a estimativa ≈6%), a segregação de receitas e as respostas do contador listadas no contrato. Fator R em `Modules/NfeBrasil/Services/FatorRService.php`. A GNRE é a guia do DIFAL/ST quando a empresa não tem inscrição na UF de destino (depende da US-NFE-072).

### US-FISCAL-031 · Split payment (LC 214/2025) e EFD-Reinf — **P3**

> owner: — · priority: p3 · estimate: — · status: todo · type: epic
> blocked_by: regulamentação do split payment; EFD-Reinf só para quem tem retenção a declarar

**Implementado em:** _pendente_ — nenhum código.

## Onda E — telas da gráfica no ar (2026-12-14)

Ajustes nas telas que a gráfica usa todo dia (emitir a nota da venda, ver rejeição, notas recebidas,
certificado). Nada transmite à SEFAZ ou à prefeitura por padrão, e nenhum dado fiscal gravado muda.

- [x] A carta de correção pega o número no servidor (maior autorizada + 1, até 20); a tela manda só o texto. Antes a 2ª carta da mesma nota devolvia a 1ª e nada ia à SEFAZ (auditoria 2026-12-11, A1; UC-FNFE-84 — implementado em `Modules/NfeBrasil/Services/NfeCartaCorrecaoService.php` (`proximaSequencia`, `MAX_SEQUENCIA`) · `Modules/Fiscal/Http/Controllers/AcoesController.php` (`cartaCorrecao`) · `resources/js/Pages/Fiscal/_components/AcoesNota.tsx`).
- [x] "Rejeitadas" inclui a nota com erro de envio e "Processando" a que está enviando, nos chips e na lista (UC-FNFE-85 — `Modules/Fiscal/Http/Controllers/NfeCockpitController.php`).
- [x] `/fiscal/nfe?nota={id}` abre a gaveta daquela nota, só se for da empresa; é o destino do cartão "nota rejeitada" do gerente e do aviso de rejeição na emissão pela venda (UC-FNFE-86 — `NfeCockpitController::notaFoco` · `resources/js/Pages/Fiscal/Nfe.tsx` · `resources/js/Pages/Sells/_components/VdNfeEmitModal.tsx`).
- [x] Inutilizar números pede conferência da faixa e um "entendi" antes de enviar (auditoria A3; UC-FNFE-87 — `resources/js/Pages/Fiscal/_components/InutilizacaoModal.tsx`).
- [x] Notas recebidas ordenam pelo prazo mais curto (`?ordem=prazo`) e realçam a nota do cartão (`?nota=`, só da empresa); no dia do prazo a pílula diz "hoje" (UC-FDFE-19 — `Modules/Fiscal/Http/Controllers/DfeController.php` · `resources/js/Pages/Fiscal/Dfe.tsx`).
- [x] "Notas de serviço" (`/fiscal/nfse`) entra no menu Fiscal para quem tem `fiscal.nfse.view` (UC-FNFSE-18 — `Modules/Fiscal/Http/Controllers/DataController.php`).
- [x] A validade do certificado diz "vence hoje" no dia e "EXPIRADO" só depois; o texto do A3 é direto (auditoria M7/M8; UC-FCFG-21 — `resources/js/Pages/Fiscal/_lib/validade-certificado.ts` · `resources/js/Pages/Fiscal/Config.tsx`).
- [x] Emissão pela venda: rejeição mostra o motivo real e o link para a nota; "sem resposta ainda" é separado de "não foi enviada"; saiu a frase "Título lançado no contas a receber", que a emissão não faz (auditoria A8/A15; UC-NFSD-07 para o detalhe da NFS-e — `VdNfeEmitModal.tsx` · `VdNfseEmitModal.tsx` · `resources/js/Pages/Nfse/Show.tsx`).
- Testes: `Modules/Fiscal/Tests/Feature/OndaETelasFiscaisTest.php` (MySQL, empresas 98 e 99) · `tests/js/fiscal-onda-e-telas.test.tsx`.

