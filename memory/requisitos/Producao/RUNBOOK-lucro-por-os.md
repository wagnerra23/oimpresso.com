---
slug: relatorios-runbook-lucro-por-os
title: "Relatórios — Runbook do relatório Lucro por OS (grupo Gráfica)"
type: runbook
module: Producao
tela: Producao/LucroPorOs/Index
owner: W
status: ativo
last_validated: "2026-12-03"
related_adrs:
  - '0093-multi-tenant-isolation-tier-0'
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0436-os-por-item-producao-dona-da-os-do-pedido'
---

# RUNBOOK — Relatório Lucro por OS

> US-REL-003 · levantamento e decisões em [SDD-relatorios-grafica-v1.0.md](../Relatorios/SDD-relatorios-grafica-v1.0.md) ·
> design `prototipo-ui/cowork/Wagner/relatorios-data.jsx` (`cv_lucro_os`). Relatório **novo**: não existe Blade.

## 1. Objetivo

`GET /producao/relatorios/lucro-por-os` responde Inertia `Producao/LucroPorOs/Index`: uma linha por OS do
Produção (OS por item, ADR 0436), com receita, material, hora de máquina, hora de pessoa, instalação, custo,
lucro e margem; 25 por página e o total **da página**, como os outros relatórios.

## 2. Pré-condições

Módulo Produção no pacote e `producao.desempenho.ver` (D6). Nada de schema: lê `pcp_*`, `transactions`,
`transaction_sell_lines`, `contacts` e `sale_process_stages`.

## 3. Passo-a-passo

1. **F1** — este RUNBOOK, charter e casos ao lado da Page; decisões D4, D6 e D7 aprovadas por [W] em 2026-12-03.
2. **F2** — `Modules/Producao/Tests/Feature/ProducaoRelatorioLucroPorOsContratoTest.php`: cada número feito à mão
   e recalculado das linhas cruas do banco (dois caminhos), OS cancelada fora, isolamento 98 × 99, sem permissão = 403.
3. **F3** — `LucroPorOs` (serviço de leitura) reusa `PrevistoRealizadoDaOrdem` e `CustoRealService`. A instalação
   é a parte das horas em posto do setor "Instalação" (`CustoRealService::instalacaoDaOs`), tirada de máquina e de pessoa.
4. **F4** — smoke em produção com usuário que vê custo, medido contra o protótipo.

## 4. Divergências declaradas

- **Coluna "Hora de pessoa"** a mais que o protótipo (D7): sem ela o lucro não fecha.
- **KPIs do topo** (receita das OS, custo total, lucro, margem média do período) como no protótipo, desde
  2026-12-07: somam todas as OS do filtro e chegam por `Inertia::defer`, porque calculam OS por OS. O rodapé da
  tabela segue somando só a página.
- **Período** pela data da venda; a coluna "Pronta em" mostra quando a OS ficou pronta (o protótipo chama de "Entrega").
- OS concluída mostra o custo **congelado**; as colunas são recalculadas hoje. Se a soma das colunas não bater
  com o congelado, a linha avisa ("não confere") em vez de esconder.
- **Sem a coluna m²**: o m² impresso é opcional no apontamento e entra com o relatório de m² (US-REL-006).

## 5. Falta

Smoke F4 e o item no índice de relatórios do protótipo.
