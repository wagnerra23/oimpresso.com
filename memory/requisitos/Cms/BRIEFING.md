---
id: requisitos-cms-briefing
module: Cms
status: parcial
updated_at: "2026-12-23"
---

# BRIEFING — Modules/Cms

> 1-pager executivo. Atualizado por PR (skill `brief-update` Tier B).
> **Última atualização:** 2026-05-17 (Wave 26 polish 71 → ≥85: +14pp · D1 guard schema preservado + D2 Services contract expansão + D6 buildPagePayload helper confirmado).

> **2026-12-23:** o formulário de contato usa o `CmsLeadService`; `CmsPageService`, `CmsPageRepository` e quatro FormRequests saíram, porque nenhum código os chamava. O CRUD de páginas vive no `CmsPageController`.

### Wave 26 polish (2026-05-17) — saturation 71 → ≥85 (+14pp)

- **D1 guard preservado:** test `cms_pages.business_id` AUSENTE permanece canônico (US-CMS-002 schema pendente IRREVOGÁVEL). Detecta drift positivo se alguém adicionar coluna sem migration explícita US-CMS-002 (sinaliza migração concluída).
- **D2 Pest** novo `Tests/Feature/Wave26CmsSaturationTest.php` (~24 cenários):
  - `CmsLeadService::capturar` faz log com PII redactada (D7.a LGPD via `piiRedactor->redactArray` + span `cms.lead.captured`)
  - `SiteContentService::getHomePayload` retorna 4 chaves canon (testimonials/page/faqs/statistics) + ≥4 métodos públicos canon
  - `CmsPage` accessor `feature_image_url` + `feature_image_arquivo` (Sprint 4 Arquivos backbone ADR 0123) + appends slug + HasArquivos trait
- **D6 defer:** `CmsPageController::showPage` confirma helper `buildPagePayload` private + pre-check 404 ANTES de defer (não vaza shell — rollback Wave L/W7 PR #963 preservado) + `OtelHelper::spanBiz('cms.page.render')` + `Inertia::render('Site/Page')` canon + `showPageLegacy` /old Blade rollback path
- **D3 CHANGELOG + BRIEFING (este entry)** Wave 26
- **D7 baseline preservado:** LogsActivity `logOnlyDirty + dontSubmitEmptyLogs` (o Config/retention.php saiu em 2026-12-22: o Cms não elimina dado por prazo)



## O que é

CMS embarcado do oimpresso que serve **2 papéis distintos**:

1. **Landing oimpresso.com** — home pública, pricing, blog, páginas estáticas (Termos, Política, Sobre). Anônimo, SEO-friendly.
2. **(Futuro)** Site público por tenant — cada business com landing/blog próprio (subdomain ou path), pra vender CMS como add-on ao núcleo.

Stack: Laravel + Inertia/React (migração MWART em curso); tabelas `cms_pages`, `cms_site_details`, `cms_page_metas`. Importer WordPress + autenticação social Socialite.

## Estado atual (2026-05-16 · nota reconciliada 2026-07-17)

- **Module grade:** **76/100 (Bom) em 2026-07-17** — dono do número: `governance/module-grades-baseline.json` (APOSENTADO 2026-09-15 — [ADR 0399](../../decisions/0399-aposentar-rubrica-module-grade-gate-e-baseline.md)); **não recomputável** — o comando `module:grade` foi deletado na Onda 3 da 0399, e o 76/100 fica como último valor conhecido, datado, sem sucessor. Era **30/100 (Crítico)** em 2026-05-16: a rubrica evoluiu pra v3 ([ADR 0155](../../decisions/0155-module-grade-v3-sub-dimensoes-gate-ci.md)) e o módulo recebeu PRs desde então — os gaps abaixo são daquela medição e podem estar fechados.
- **Gap principal:** D1 (escopo features básicas) 5/30 · D3 (multi-tenant Tier 0) **0/15**
- **Bloqueador Tier 0:** tabelas SEM `business_id` — funcionam como globais, impedem evolução pra CMS multi-tenant produto vendável

## Capacidades vivas

| Capacidade | Status | Evidência |
|---|---|---|
| Home pública `/` Inertia | ✅ | `SiteHomeTest.php` (6 cases) · `InicioContatoPublicadoTest.php`. Texto despublicado no painel não sai; a tela usa o texto padrão. |
| Pricing público `/pricing` | ✅ | `SitePricingDinamicoTest.php` e `tests/js/cms-site-publico.test.tsx`. Valor ausente ou zero aparece sob consulta. |
| Contato público `/c/contact-us` | Blade | `ContatoPublicoTest.php`. Formulário AJAX com CSRF, sem menu ou carrossel do tema antigo. Texto despublicado não sai (`InicioContatoPublicadoTest.php`). |
| Páginas dinâmicas `/c/page/{slug}` | 🟡 (sem isolamento) | `SitePageTest.php` |
| Páginas por ramo com o texto de venda (`/c/page/Sistema-para-loja-de-roupa`, `…comunicação-visual`) | ✅ (2026-12-11, migration idempotente, só bloco Micro com promessa provada) | `CmsPaginasRamoMigrationTest.php` · fonte `TEXTOS-DE-VENDA.md` |
| Site home dinâmico per-config | 🟡 | `SiteHomeDinamicoTest.php` |
| Pricing dinâmico | 🟡 | `SitePricingDinamicoTest.php` |
| Login social (Google/Microsoft) | 🟡 não funciona: o pacote `laravel/socialite` não está instalado; a pessoa volta ao login com aviso | `tests/Feature/Auth/AuthSocialTest.php` |
| Envio do formulário de contato (`/c/submit-contact-form`) | ✅ 5 por minuto por IP, sem captcha; responde com e sem JavaScript. Só diz que recebeu se chegou ao e-mail ou ao funil do CRM (o funil é desligado até haver `CRM_SITE_FORMULARIO_CHAVE`) | `ContatoPublicoTest.php` · `ContatoFalhaDeEnvioTest.php` · `ContatoNoFunilTest.php` |
| Rastreio (Analytics, Pixel, JavaScript livre) no site público | ✅ só com aceite de cookies, por categoria; nunca no ERP | `RastreioComAceiteTest.php` |
| Importer WordPress | 🟡 | `ImporterWpTest.php` |
| Site único, sem separação por empresa | ✅ decisão [W] 2026-12-22 | `CmsSiteUnicoContratoTest.php` falha se `business_id` aparecer nas tabelas do Cms |
| Trilha de auditoria de páginas e configurações (`activity_log`) | ✅ quem criou, editou ou excluiu e quais campos mudaram, sem o texto nem e-mail/telefone. Ainda não aparece na tela Auditoria, que lista por empresa | `CmsSiteUnicoContratoTest.php` · UC-CMS-10 |
| CRUD admin React (MWART) | 🟡 | Lista e drawer de criar/editar em React, sem Blade desde 2026-12-22; falta parte das Configurações do site (`?legado=1`) — US-CMS-004 |
| Page builder drag-drop | ❌ | US-CMS-010 backlog |

## Diferenciais vs concorrentes

- **Bling/Tiny:** sem CMS embarcado → oimpresso ganha
- **WordPress Multisite:** maduro mas operacionalmente complexo → oimpresso pode ganhar com simplicidade
- **Webflow/Squarespace:** standalone, sem ERP integration → oimpresso ganha em integração nativa (vendas, clientes, NFe)

## Risco principal (Tier 0)

Vale só se a decisão de site único (2026-12-22) mudar: `cms_pages` e `cms_site_details` não têm `business_id`. Se evoluirmos pra multi-tenant sem fix, slug biz=1 vaza em queries biz=99 → **violação ADR 0093 IRREVOGÁVEL**. Bloqueia entrada de qualquer business novo no CMS.

## Próximos passos sugeridos

1. **Sprint 1 (~10h):** US-CMS-002 + US-CMS-003 (adicionar `business_id` + global scope + backfill biz=1)
2. **Sprint 2 (~12h):** US-CMS-004 (CRUD admin MWART Blade→Inertia)
3. **Sprint 3 (~14h):** US-CMS-006 + US-CMS-007 (site home + pricing dinâmico per-tenant)

Detalhes em [SPEC.md](SPEC.md).

## Cliente piloto

Hoje: **oimpresso.com landing** (single tenant, business_id=1 implícito).
Futuro: módulos verticais com CMS próprio (ComVis serigrafia precisa portfolio público, Vestuario precisa lookbook).

## Tests existentes (NÃO mexer)

`SiteHomeTest.php`, `SitePageTest.php`, `SiteHomeDinamicoTest.php`, `SitePricingDinamicoTest.php`, `AuthSocialTest.php`, `ImporterWpTest.php` (6 arquivos).

## Testes que saíram (2026-12-23)

Os testes estruturais das Waves 16 a 28 (procuravam nome de classe, método ou span no código) e os dois de isolamento por empresa, sempre pulados. O comportamento que guardavam está em `CmsSiteUnicoContratoTest.php`, na lane Verticais. As menções a eles nas seções de Wave são históricas.

## Wave 18 FULL SATURATION (2026-05-16)

**D4 arquitetura** — extração SoC brutal (ADR 0094 §5):
- `CmsLeadService` (captura+notify leads) ← extraído de `CmsController@postContactForm`
- `SiteContentService` (preservado Wave 17 — home/blog/pricing público)

Ratio Services/Controllers: 4/5 = 0.80 (era 1/5 = 0.20). D4.a satura 6/6.

**D2 Pest** — +22 tests novos em 3 arquivos:
- `ServiceArchitectureTest.php` (10) — Services/Repository existem + OTel + LogsActivity
- `FormRequestValidationTest.php` (12) — rules() StoreCmsPage/UpdateCmsPage/SubmitContactForm
- `RepositoryContractTest.php` (10) — DI resolution + assinatura pública + multi-tenant compliance

**Governance** — `module.json` ganhou `governance.fsm_n_a: true` (CMS é conteúdo estático/leads sem state machine; audit trail via spatie/activitylog cobre histórico).

## Referências

[SPEC.md](SPEC.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) · [ADR 0121](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md) · Pattern `Modules/ComunicacaoVisual`

## Fusões absorvidas (KL-E2)

Este módulo **absorveu** (fusão FUNDIR, KL-E2) a pasta tombstoneada **Site** — redireciona pra cá (sem US órfãs). Ver [_TRIAGEM-IDENTIDADE-2026-06.md](../_TRIAGEM-IDENTIDADE-2026-06.md) §"Estado de execução E2/E3" (fusões FUNDIR, redirects #2750/#2757, fechamento #3653).
