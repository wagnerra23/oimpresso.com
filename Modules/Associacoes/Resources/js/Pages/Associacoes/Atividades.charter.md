---
id: modules-associacoes-pages-associacoes-atividades-charter
page: /associacoes/atividades
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Atividades.tsx
owner: wagner
related_us: [US-ASSOC-035]
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/saude/AssocAtividades.dc.html"
related_adrs: [93, 358, 451, 470]
alcance:
  rota: /associacoes/atividades
  rota_nome: associacoes.atividades
  permission: associacoes.access
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/atividades (DRAFT · atividades da associação)

> Canvas aprovado `AssocAtividades` e `AssocRelatorioAtividades` (painel "O que já foi aplicado" de 03/12/2026). Cada associação é uma empresa (ADR 0470 D0): a tela lista as atividades da empresa, sem escolher associação. Casos: [`Atividades.casos.md`](Atividades.casos.md).

## Mission

Registrar o que a associação fez no ano — oficinas, encontros, palestras, feiras e ações de rua — e sair com o relatório de atividades em PDF para a prestação de contas e o relatório anual.

## Goals — Features (faz)

- Lista do ano com data, atividade, tipo, responsável, projeto ligado, presentes e comprovação; KPIs realizadas / participações / sem lista — UC-ASSOCA-00.
- Registrar e editar a atividade; projeto ligado só da Captação da mesma empresa — UC-ASSOCA-01, UC-ASSOCA-05.
- Lista de presença assinada anexada vira documento `lista_presenca` da associação; trocar tira a anterior com motivo — UC-ASSOCA-02.
- Aviso das atividades sem lista; filtros de período, tipo e projeto; resumo por projeto — UC-ASSOCA-00.
- "Gerar relatório de atividades": PDF A4 do ano (resumo, atividades, por projeto, assinaturas) e "guardar" em Documentos como `relatorio_anual` — UC-ASSOCA-03.
- Só a empresa da sessão; gravar exige `associacoes.editar` — UC-ASSOCA-04, UC-ASSOCA-06.
- Nada de saúde e nenhuma lista nominal de associadas — UC-ASSOCA-07.

## Non-Goals — Features (NÃO faz)

- ❌ Assembleia não é atividade: fica em Assembleias.
- ❌ Lista nominal de presentes e fotos por upload (o registro fotográfico do canvas fica para depois).
- ❌ Qualquer valor em dinheiro: o projeto aparece pelo nome.

## UX Targets

- Cabe em 1280px sem scroll horizontal. Só tokens do Design System.

## Refs

- ADR 0451 D3 (documento não se apaga) · ADR 0470 D0/D6 · gerador do PDF no idioma da ata (AssembleiasDaAssociacao::gerarAta).
