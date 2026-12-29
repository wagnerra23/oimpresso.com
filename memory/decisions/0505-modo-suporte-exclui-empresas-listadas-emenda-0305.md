---
slug: 0505-modo-suporte-exclui-empresas-listadas-emenda-0305
number: 505
title: "Modo Suporte: além da operadora, exclui as empresas listadas em config — emenda à 0305"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-21"
module: core
tags: [multi-tenant, suporte, cross-tenant, tier-0, acesso, officeimpresso]
supersedes: []
related: ["0305-modo-suporte-cross-tenant-exceto-operador", "0309-modo-suporte-operadora-e-o-time-de-suporte", "0093-multi-tenant-isolation-tier-0"]
pii: false
---

# ADR 0505 — Modo Suporte exclui as empresas listadas em config (emenda à 0305)

## Contexto

A 0305 fixou `suporte ⊂ (todas as empresas \ operador)`, e a 0309 fez de todo usuário da operadora
um agente de suporte. Medido no código em 2026-12-21: não havia como proteger outra empresa além da
operadora. A empresa 247 guarda mensalidades e dados que o time da operadora não deve ver, e ficava
ao alcance da lista do suporte, da visão read-only e do "Acessar como". A ficha da empresa do Office
Impresso (decisão D1 de 2026-10-12) também a abria pela URL.

[W] 2026-12-21: as outras empresas o time é obrigado a acessar; só esta não.

## Decisão

1. `config('constants.support_excluded_business_ids')` (env `SUPPORT_EXCLUDED_BUSINESS_IDS`, padrão
   `247`, lista separada por vírgula) soma-se à operadora em `SupportAccessService::excludedBusinessIds()`.
2. `accessibleBusinessIds()` e `canAccessBusiness()` leem dessa fonte única. Todas as portas do Modo
   Suporte (lista, visão, log, "Acessar como", middleware `EnsureSupportAccess`) já passam por elas.
3. A ficha do Office Impresso (`viewLicencas`) responde 404 para empresa da lista, exceto ao superadmin.
   A operadora segue abrindo a própria ficha.

Regra nova: `suporte ⊂ (todas as empresas \ (operador ∪ lista))`.

## Consequências

- O superadmin continua com acesso: ele não passa pelo Modo Suporte.
- Acesso fora do app (banco, SSH, phpMyAdmin) não é coberto por esta decisão.
- Quem da operadora precisar ver a 247 precisa de um usuário dentro da própria 247.
- Testes: `tests/Feature/Support/SupportAccessServiceTest.php` e UC-EMP-27 em
  `Modules/Officeimpresso/Tests/Feature/ComputadoresEmpresaShowContratoTest.php`.
