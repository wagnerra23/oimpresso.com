---
id: modules-producao-pages-producao-lucroporos-index-charter
page: /producao/relatorios/lucro-por-os
component: Modules/Producao/Resources/js/Pages/Producao/LucroPorOs/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/relatorios-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Producao
related_adrs: [93, 104, 358, 436]
related_us: [US-REL-003]
tier: A
charter_version: 1
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/relatorios-page.jsx"
  blueprint_screenshot_approval: "pendente [W]"
  derived_screens: [Producao/LucroPorOs]
  divergence_from_blueprint: "coluna Hora de pessoa a mais (D7); sem a coluna m² — ver RUNBOOK §4"
related_runbook: memory/requisitos/Producao/RUNBOOK-lucro-por-os.md
---

# Page Charter — /producao/relatorios/lucro-por-os (DRAFT)

> Grupo Gráfica dos relatórios · US-REL-003 · casos: [`Index.casos.md`](./Index.casos.md).

## Mission

Mostrar, OS por OS, quanto entrou e quanto custou (material, máquina, pessoa, instalação), para achar onde o
orçamento errou o preço.

## Goals

- Uma linha por OS do Produção, 25 por página, venda mais recente primeiro.
- Os números são os da Ficha da OS (`PrevistoRealizadoDaOrdem`) e do custo real (`CustoRealService`).
- Rodapé "Total desta página" de cada coluna de valor.
- Cartões do período no topo: Receita das OS, Custo total, Garantia (com o abatido), Lucro e Margem média,
  somando todas as OS do filtro (chegam depois da tabela, porque somar o período calcula todas as OS).
- Colunas Garantia e Abatido (devolução onda 5, 2026-12-09): o custo das OS de retrabalho em garantia e o
  abatimento da devolução entram na OS original; lucro = receita − custo − garantia − abatido. A OS de
  retrabalho em garantia não vira linha própria (a cobrável continua).
- Filtros: local, cliente, etapa e período da venda.

## Non-Goals

- ❌ Calcular, somar ou arredondar valor na tela: tudo chega pronto do servidor.
- ❌ Mostrar a página para quem não vê custo na Produção (`producao.desempenho.ver`).
- ❌ OS cancelada na lista.

## Regras

- Números, venda e código da OS em IBM Plex Mono (`font-mono`, tabular).
- Linha cujas colunas não somam o custo congelado mostra o aviso "não confere".
