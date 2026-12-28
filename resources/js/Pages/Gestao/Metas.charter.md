---
page: /gestao/metas
component: resources/js/Pages/Gestao/Metas.tsx
owner: wagner
status: draft
parent_module: Gestao
related_us: [US-ESS-016]
related_prototype: n/a (herda PT-04 Dashboard; segue o Padrão de Tela)
alcance:
  rota: /gestao/metas
  rota_nome: gestao.metas
  permission: essentials.access_sales_target (todas) · responsável do setor (a equipe) · a própria
  menu_hook: app/Http/Middleware/AdminSidebarMenu.php (item Gestão)
  pacote: n/a (função `metas` ligada em /gestao/funcoes)
tier: B
charter_version: 1
---

# Page Charter — Gestao/Metas (DRAFT)

> Contrato de teste: [`Metas.casos.md`](Metas.casos.md). Regra de valor e de acesso fica no serviço
> (`app/Services/Gestao/`); a tela só mostra.

## Mission

Dizer quanto falta para a meta e se o ritmo do mês alcança.

## Goals — Features (faz)

- Meta da empresa, loja, setor e pessoa, ligadas em cadeia
- Realizado medido pelo sistema ou informado pelo responsável
- Histórico de metas batidas, gravado quando o mês termina
- PT-BR em todo rótulo e mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não substitui as faixas de meta da folha (Essentials/Metas)
- ❌ Não mostra a meta de um colega para quem não comanda o setor

## Automation Anti-hooks

- ❌ Nenhum agente pode tirar o `business_id` de uma consulta de `app/Services/Gestao/` (ADR 0093).
- ❌ Nenhum agente pode ligar esta função em empresa cliente: quem liga é quem configura a empresa.

## UX Targets

- Cabe em 1280px sem rolagem horizontal da página; tabela larga rola dentro do bloco.
