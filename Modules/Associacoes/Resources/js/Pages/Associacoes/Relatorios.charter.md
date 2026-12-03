---
id: modules-associacoes-pages-associacoes-relatorios-charter
page: /associacoes/relatorios
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Relatorios.tsx
owner: wagner
related_us: [US-ASSOC-036]
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/saude/AssocRelatorios.dc.html"
related_adrs: [93, 358, 451, 470]
alcance:
  rota: /associacoes/relatorios
  rota_nome: associacoes.relatorios
  permission: associacoes.access
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/relatorios (DRAFT · relatórios da associação)

> Canvas aprovado `AssocRelatorios` (painel "O que já foi aplicado" de 03/12/2026). Casos: [`Relatorios.casos.md`](Relatorios.casos.md).

## Mission

Achar num lugar só o relatório que a associação precisa entregar, e saber o que ainda falta antes do relatório do ano.

## Goals — Features (faz)

- Números do ano: associadas ativas, em dia, assembleias e atividades — UC-ASSOCR-00.
- Lista dos relatórios com período, formato, situação e o link para quem já gera (associadas, inadimplência em planilha, atividades em PDF, assembleias e atas, prestação de contas da Captação quando instalada) — UC-ASSOCR-01.
- "Antes do relatório do ano": associadas, documentos, atas e listas de presença, cada um com a tela que resolve — UC-ASSOCR-02.
- Só a empresa da sessão — UC-ASSOCR-03.

## Non-Goals — Features (NÃO faz)

- ❌ Calcular valor: nenhuma soma de mensalidade nem de aporte nesta tela (os valores ficam nas telas donas).
- ❌ Nome de associada ou dado de saúde.
- ❌ "Gerar relatório anual" consolidado e "Histórico de envios" do canvas (ficam para depois).

## UX Targets

- Cabe em 1280px sem scroll horizontal. Só tokens do Design System.

## Refs

- ADR 0470 D0/D6 · US-ASSOC-035 (relatório de atividades).
