---
page: /gestao/lucro-por-cliente
component: resources/js/Pages/Gestao/LucroCliente.tsx
owner: wagner
status: draft
parent_module: Gestao
related_us: [US-ESS-016]
related_prototype: n/a (herda PT-04 Dashboard; segue o Padrão de Tela)
alcance:
  rota: /gestao/lucro-por-cliente
  rota_nome: gestao.lucro
  permission: profit_loss_report.view
  menu_hook: app/Http/Middleware/AdminSidebarMenu.php (item Gestão)
  pacote: n/a (função `lucro_cliente` ligada em /gestao/funcoes)
tier: B
charter_version: 1
---

# Page Charter — Gestao/LucroCliente (DRAFT)

> Contrato de teste: [`LucroCliente.casos.md`](LucroCliente.casos.md). Regra de valor e de acesso fica no serviço
> (`app/Services/Gestao/`); a tela só mostra.

## Mission

Mostrar quais clientes dão lucro depois das horas e dos custos deles.

## Goals — Features (faz)

- Receita sem devolução e desconto, com a mensalidade
- Tira o custo do vendido, as horas de trabalho e o custo direto
- Destaca prejuízo, os maiores clientes e quem faz 80% do lucro
- Um cliente mês a mês e cada contrato dele, com o reajuste contra a cobrança anterior do mesmo contrato
- Quem vê só algumas lojas recebe só as vendas delas; quem não vê a folha recebe o lucro sem o custo das horas, com o aviso
- PT-BR em todo rótulo e mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não muda o Lucro e prejuízo
- ❌ Não mostra o custo da hora a quem não vê a folha
- ❌ Não estima custo de hora de quem não tem salário: avisa

## Automation Anti-hooks

- ❌ Nenhum agente pode tirar o `business_id` de uma consulta de `app/Services/Gestao/` (ADR 0093).
- ❌ Nenhum agente pode ligar esta função em empresa cliente: quem liga é quem configura a empresa.

## UX Targets

- Cabe em 1280px sem rolagem horizontal da página; tabela larga rola dentro do bloco.
