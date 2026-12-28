---
id: modules-fisio-pages-fisio-pesquisa-index-charter
page: /fisio/pesquisa
component: Modules/Fisio/Resources/js/Pages/Fisio/Pesquisa/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/prototipos/fisio/Pesquisa.dc.html
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Fisio
related_adrs: [93, 358, 437]
alcance:
  rota: /fisio/pesquisa
  rota_nome: fisio.pesquisa.index
  permission: fisio.pesquisa
  menu_hook: Modules/Fisio/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: fisio_module
tier: B
charter_version: 1
---

# Page Charter — /fisio/pesquisa (DRAFT · área do estudo)

> Nasce na etapa 07 P-04 (pesquisa clínica em fibromialgia, `memory/requisitos/Fisio/etapas/07-pesquisa-fibromialgia.md` §4.2). Casos: [`Index.casos.md`](Index.casos.md).
> Non-Goals e Anti-hooks além dos abaixo são de [W] — não se inferem aqui.

## Mission

Dar ao pesquisador do estudo um lugar para cadastrar o estudo, incluir e acompanhar os participantes e ver os questionários que vencem em cada momento de avaliação.

## Goals — Features (faz)

- Criar estudo com parecer do CEP, versão do protocolo, versão do TCLE e momentos de avaliação — UC-FES-01.
- Incluir participante com o aceite do TCLE na versão do estudo e código que não vem do nome nem do CPF — UC-FES-02.
- Registrar a saída (perda de seguimento, conclusão, outro) com motivo, sem apagar — UC-FES-03.
- Ver as pendências por participante e momento — UC-FES-04.
- Ver e revisar os eventos adversos (crise por mais de 48 h, alerta de dor) — UC-FES-09..11.
- Exportar para a universidade sem identificação e travar os dados — UC-FES-12..15.
- Assistente de IA da pesquisadora: sugestões que ela aceita ou descarta, desligado por padrão — UC-FES-16..19.
- Participantes, pendências e eventos em tabela com colunas nomeadas; a coluna Nome só existe para quem pode ver nome — UC-FES-23.

## Non-Goals (não faz)

- Decidir conduta ou classificar o participante. O software organiza o estudo (ADR 0437 §5).
- Classificar a gravidade do evento adverso. Quem avalia é a pesquisadora — UC-FES-11.
- Juntar dado de clínicas diferentes (ADR 0437 §7).
- Levar sugestão do assistente ao paciente, ao prontuário ou à tela clínica do fisioterapeuta ([W] 2026-11-11; RDC 657/2022) — UC-FES-19.

## Automation Anti-hooks

- Quem não tem `fisio.editar` vê só o código do participante, nunca o nome — UC-FES-07.
- A exportação nunca leva nome, CPF, telefone, data de nascimento nem data do calendário — UC-FES-12.
