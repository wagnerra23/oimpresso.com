---
id: requisitos-cms-adr-tech-0001-site-unico-sem-escopo-por-empresa
---

# ADR TECH-0001 (Cms) · Site único: páginas e configurações sem separação por empresa

- **Status**: accepted
- **Data**: 2026-12-25
- **Decisores**: Wagner
- **Categoria**: tech
- **Relacionado**: [ADR 0093](../../../../decisions/0093-multi-tenant-isolation-tier-0.md)

## Contexto

`CmsPage` (`cms_pages`), `CmsPageMeta` (`cms_page_metas`) e `CmsSiteDetail` (`cms_site_details`)
guardam o site público do oimpresso. As tabelas não têm `business_id`. Os três Models estavam na lista
`grandfathered` do `MultiTenantScopeArchitectureTest`, e qualquer alteração neles reprovava o gate.

O painel que edita o site fica em rotas com o middleware `superadmin` (`Modules/Cms/Routes/web.php`).
A leitura é pública.

## Decisão

- 2026-12-22: Wagner decidiu que o site é um só, sem separação por empresa (*"Sim, site único"*).
- 2026-12-25: à pergunta se a sessão do Cms podia registrar as páginas e configurações do site como
  globais, sem separação por empresa, Wagner respondeu *"Sim para tudo"* (sessão coordenadora da
  auditoria).

Os três Models entram em `governance/multi-tenant-global-model-contract.json` e saem de
`grandfathered`. A exceção vale só para eles: Model novo do Cms segue a regra da ADR 0093.

## Consequências

- Os Models podem ser alterados sem reprovar o gate. Isso permite que a auditoria do site volte a gravar.
- Essas tabelas não podem receber dado de uma empresa cliente. Se um dia houver site por empresa, esta
  decisão precisa ser substituída, com `business_id` e escopo.
- `CmsSiteUnicoContratoTest` falha se `business_id` aparecer nas tabelas do Cms.
