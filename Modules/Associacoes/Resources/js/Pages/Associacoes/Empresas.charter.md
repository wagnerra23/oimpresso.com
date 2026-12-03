---
id: modules-associacoes-pages-associacoes-empresas-charter
page: /associacoes/empresas
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.tsx
owner: wagner
status: draft
last_validated: "2026-12-02"
parent_module: Associacoes
related_us: [US-ASSOC-026]
related_prototype: "n/a (herda PT-02 Form/Drawer; não há canvas Cowork — gerada ancorada no Design System)"
related_adrs: [93, 451, 463, 464, 469]
alcance:
  rota: /associacoes/empresas
  rota_nome: associacoes.empresas.index
  permission: associacoes.access      # + superadmin fora da empresa de uma associação (ADR 0469)
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/empresas (DRAFT · empresa de cada associação)

> Nasce no lote T1 da plataforma VivaFibro (US-ASSOC-006 · [ADR 0464](../../../../../../memory/decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md)),
> carimbada do PT-02 por `criar-tela.mjs`. Casos: [`Empresas.casos.md`](Empresas.casos.md).
> Non-Goals e Anti-hooks além dos abaixo são de [W] — não se inferem aqui.

## Mission

Ligar cada associação à empresa dela no sistema, pela mão da plataforma (superadmin), para que associados,
planos e prontuários fiquem só com a associação. Desde a [ADR 0469](../../../../../../memory/decisions/0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464.md)
não existe rede nem adesão por código.

## Goals — Features (faz)

- Só o superadmin, na empresa da plataforma, abre a tela (os demais: 403)
- Lista as associações com a situação do vínculo (empresa própria, desde quando · sem empresa)
- Vincula direto pelo número da empresa (suporte); desfaz o vínculo sem apagar nada (as associadas continuam
  na empresa da associação)
- Para criar a empresa, o link leva ao dossiê da associação, onde está o único caminho de criação
  (`EmpresaDaAssociacao`, do #11766) — a tela não cria empresa
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar qualquer dado de associada ou dado clínico — isso é do Painel da plataforma, e só agregado (ADR 0464 D4 · ADR 0469 D2)
- ❌ Listar as empresas do sistema para escolher (seria ver outras empresas): o vínculo é pelo número que o superadmin já conhece
- ❌ Adesão por código ou qualquer papel de "rede" — saiu na ADR 0469 ([W] 2026-12-02)
- ❌ Seletor de empresa para profissional que atende duas associações — fica para depois (ADR 0464, trade-off)

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Empresas.casos.md](Empresas.casos.md) · Teste: `Modules/Associacoes/Tests/Feature/AssociacoesEmpresasContratoTest.php`
- ADR 0464 (D1, D2, D6) · ADR 0469 · ADR 0463 D1/D2 · SPEC US-ASSOC-006 · US-ASSOC-026
- Padrão de Tela: PT-02 Form/Drawer · Constituição UI v2: UI-0013
