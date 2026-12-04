---
id: modules-diagnosticofibro-pages-diagnosticofibro-confirmacao-charter
page: /diagnostico-fibro/avaliacoes/{avaliacao}/confirmacao
component: Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.tsx
related_prototype: n/a (herda PT-02 Form/Drawer; segue o Padrão de Tela)
owner: wagner
status: draft
last_validated: "2026-11-29"
parent_module: DiagnosticoFibro
related_adrs: [93, 358, 458]
related_us: [US-DFIB-005, US-DFIB-009, US-DFIB-010, US-DFIB-011, US-DFIB-012, US-DFIB-013]
related_runbook: memory/requisitos/DiagnosticoFibro/RUNBOOK-confirmacao.md
alcance:
  rota: /diagnostico-fibro/avaliacoes/{avaliacao}/confirmacao
  rota_nome: dfib.confirmacao
  permission: dfib.access
  menu_hook: n/a (abre a partir da avaliação — o id vai na URL)
  pacote: diagnosticofibro_module
tier: A
charter_version: 1
---

# Page Charter — confirmação item a item (DRAFT)

> Casos: [`Confirmacao.casos.md`](Confirmacao.casos.md). Decisão: ADR 0458 D2, D3 e D8.
> Os controles de confirmação, a conta e a conclusão moram no componente regulado
> `Modules/DiagnosticoFibro/Resources/js/Regulado/ConfirmacaoItens.tsx` (registro CR-DFIB-0002); esta
> página é só a moldura (T0). Non-Goals e Anti-hooks além dos abaixo são de [W].

## Mission

Deixar o médico conferir, item a item, as respostas do paciente aos critérios ACR 2016, ver a conta do
núcleo só depois de confirmar todos e registrar a própria conclusão, com os diferenciais considerados.

## Goals — Features (faz)

- Mostrar cada um dos 26 itens com a resposta do paciente e o valor que o médico confirma — UC-DFC-03.
- Calcular só com todos os itens confirmados e dizer qual falta — UC-DFC-04, UC-DFC-05.
- Mostrar a conta inteira com a origem de cada número, e os limites do critério — UC-DFC-17, UC-DFC-18.
- Gravar resposta do paciente e valor confirmado quando o médico corrige — UC-DFC-06.
- Exigir a conclusão de cada diferencial e a decisão do médico — UC-DFC-07, UC-DFC-09.
- Registrar o uso só por inclusão, com versão, commit e modo — UC-DFC-08, UC-DFC-10.
- Faixa "USO INVESTIGACIONAL" no modo pesquisa — UC-DFC-03.
- Assinatura do médico que registrou, só por inclusão; só depois dela o resultado vai ao prontuário, com nome e CRM — UC-DFC-19, UC-DFC-20, UC-DFC-21.

## Non-Goals (não faz)

- Emitir diagnóstico. A tela mostra a verificação do critério; a decisão é do médico (ADR 0458 D2).
- Mostrar o resultado ao paciente (ADR 0458 D6) — UC-DFC-22. Gravar no prontuário antes da assinatura — UC-DFC-19.
- Sugerir diagnóstico por IA (ADR 0458 D10).

## Automation Anti-hooks

- O núcleo nunca recebe item não confirmado; não há "confirmar todos" — UC-DFC-04.
- O registro nunca se altera nem se apaga — UC-DFC-10.

## Alcance — notas

- Permissão: além de dfib.access, só confirma o médico com CRM ativo declarado na empresa (middleware DfibMedico, US-DFIB-005).
