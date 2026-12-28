---
page: /gestao/horas
component: resources/js/Pages/Gestao/Horas.tsx
owner: wagner
status: draft
parent_module: Gestao
related_us: [US-ESS-016]
related_prototype: n/a (lista pelos componentes de Gestão, TabelaDaGestao; segue o DS)
alcance:
  rota: /gestao/horas
  rota_nome: gestao.horas
  permission: a própria · responsável do setor (a equipe) · user.view (todas)
  menu_hook: app/Http/Middleware/AdminSidebarMenu.php (item Gestão)
  pacote: n/a (função `lucro_cliente` ligada em /gestao/funcoes)
tier: B
charter_version: 1
---

# Page Charter — Gestao/Horas (DRAFT)

> Contrato de teste: [`Horas.casos.md`](Horas.casos.md). Regra de valor e de acesso fica no serviço
> (`app/Services/Gestao/`); a tela só mostra.

## Mission

Dizer quanto tempo cada pessoa gastou em cada cliente.

## Goals — Features (faz)

- Soma as horas lançadas e as do atendimento, por pessoa e cliente, no período
- Cada pessoa lança e apaga as próprias horas
- O responsável do setor vê as da equipe; quem administra as pessoas vê as de todos
- PT-BR em todo rótulo e mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não mostra custo nem salário
- ❌ Não deixa mexer na hora de outra pessoa

## Automation Anti-hooks

- ❌ Nenhum agente pode tirar o `business_id` de uma consulta de `app/Services/Gestao/` (ADR 0093).
- ❌ Nenhum agente pode ligar esta função em empresa cliente: quem liga é quem configura a empresa.

## UX Targets

- Cabe em 1280px sem rolagem horizontal da página; tabela larga rola dentro do bloco.
