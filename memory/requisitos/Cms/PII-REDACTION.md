---
id: requisitos-cms-pii-redaction
---

# PII Redaction — Modules/Cms

> Documento D7 LGPD — declara onde e como PII é tratada em Cms (site público + admin).

## Implementação canônica

PII de leads/contatos/conteúdo público Cms é redactada via `App\Support\Privacy\PiiRedactor` (serviço compartilhado canon entre módulos).

## Pontos de uso

| Cenário | Tratamento | Arquivo |
|---|---|---|
| Log de captura de lead (`postContactForm`) | `PiiRedactor::redactArray()` antes de `Log::info` | `Modules/Cms/Http/Controllers/CmsController.php` |
| Exception em postContactForm | `PiiRedactor::redact()` em `Log::emergency` | idem |
| Exception em SettingsController (notifiable_email + mail_us) | `PiiRedactor::redact()` em `Log::emergency` | `Modules/Cms/Http/Controllers/SettingsController.php` |
| Exception em CmsPageController (conteúdo texto livre) | `PiiRedactor::redact()` em `Log::emergency` | `Modules/Cms/Http/Controllers/CmsPageController.php` |
| Audit trail (activity_log) | spatie/laravel-activitylog via trait `LogsActivity` em 3 Models | ver tabela abaixo |
| Notificação mail admin (NewLeadGeneratedNotification) | helper `leadForLog()` redacta PII pra log de queue | `Modules/Cms/Notifications/NewLeadGeneratedNotification.php` |

## Padrões redactados (heurística do PiiRedactor)

- CPF (`xxx.xxx.xxx-xx` / `xxxxxxxxxxx`)
- CNPJ (`xx.xxx.xxx/xxxx-xx` / `xxxxxxxxxxxxxx`)
- Telefone BR (`+55xxxxxxxxxxx` / `(xx) xxxxx-xxxx`)
- E-mail (`local@dominio.tld`)
- CEP (`xxxxx-xxx`)

## D7 LGPD compliance

- ✅ **D7.a Pii Redaction** — `PiiRedactor` aplicado em 4 pontos de log Cms (CmsController + SettingsController + CmsPageController + NewLeadGeneratedNotification)
- ✅ **D7.b Audit Trail** — `LogsActivity` ativo em 3 Models críticos (CmsPage + CmsSiteDetail + CmsPageMeta) escrevendo em `activity_log` (spatie append-only)
- **D7.c Retenção** — sem eliminação automática por prazo (ver seção abaixo)

## Trait LogsActivity nos Models

| Model | Tabela | Atributos logados |
|---|---|---|
| `Modules\Cms\Entities\CmsPage` | `cms_pages` | `type`, `layout`, `is_enabled`, `priority` (antes e depois); título, conteúdo e demais só pelo nome do campo |
| `Modules\Cms\Entities\CmsSiteDetail` | `cms_site_details` | `site_key`; o valor só pelo nome do campo |
| `Modules\Cms\Entities\CmsPageMeta` | `cms_page_metas` | `cms_page_id`, `meta_key`; o valor só pelo nome do campo |

Os nomes dos campos alterados vêm do trait `Modules\Cms\Entities\Concerns\RegistraCamposAlterados`
(`properties.campos`). `logFillable()` não serve aqui: os modelos usam `$guarded`, a lista sai vazia e nada
era gravado até 2026-12-24. A linha fica sem `business_id` (o site é um só), então não aparece na tela
Auditoria das empresas.

## Retenção

O Cms não elimina nada por prazo, e nenhum comando deve ser criado para isso: num ERP o controle de
PII é por permissão de acesso (decisão [W], `memory/proibicoes.md` §5 2026-07-27). O
`Config/retention.php` e as chaves `retention_*` do `module.json`, que anunciavam prazos sem
executor, saíram em 2026-12-22. O contato do site sai por e-mail e, com
`CRM_SITE_FORMULARIO_CHAVE` configurada, vira contato e negócio no Crm da empresa do formulário
(US-CRM-096); o Cms em si não grava. O tratamento do dado gravado segue `Crm/PII-REDACTION.md`.

## Cross-ref

- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) (multi-tenant Tier 0) — PII NUNCA cruza tenant
- [ADR 0094](../../decisions/0094-constituicao-v2-7-camadas-8-principios.md) §4 — custo IA tracking
- skill `commit-discipline` (Tier A) — bloqueia PII real em commit
- `app/Support/Privacy/PiiRedactor.php` — implementação canônica
- `memory/requisitos/Crm/PII-REDACTION.md` — pattern espelho (Onda 9)

---
**Última atualização:** 2026-12-24 — a trilha passou a gravar, sem dado pessoal
