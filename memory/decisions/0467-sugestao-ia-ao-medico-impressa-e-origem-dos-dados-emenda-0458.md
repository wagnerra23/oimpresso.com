---
slug: 0467-sugestao-ia-ao-medico-impressa-e-origem-dos-dados-emenda-0458
number: 467
title: "Origem de cada dado (médico, equipe, paciente, manual) e relatório impresso para o médico avaliar; sugestão da IA só em modo pesquisa até a etapa 2 (emenda à ADR 0458)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: DiagnosticoFibro
quarter: 2026-Q4
tags: [fibromialgia, diagnostico, anvisa, samd, ia, cfm-2454, laudo, autorrelato, relatorio]
supersedes: []
supersedes_partially: []
superseded_by: []
amends:
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
related:
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0466-paciente-comum-no-nucleopaciente-emenda-0461
pii: false
review_triggers:
  - "consulta de enquadramento da IA respondida pela Anvisa"
  - "fim do modo sombra da IA (ADR 0458 D10)"
  - "a Anvisa publicar a revisão da RDC 657/2022 com regras para inteligência artificial"
---

# ADR 0467 — Origem dos dados e relatório para o médico (emenda à ADR 0458)

> **Status `proposto`.** Pedido de [W] em 2026-12-02: lançamentos feitos pelo médico ou pela própria
> paciente, para avaliar o paciente como um todo com apoio da IA, com impressão para o médico avaliar
> a sugestão, e laudos de médico separados dos lançados manualmente. Falta [W] aceitar o item 4.

## Decisão proposta

1. **Origem obrigatória em todo lançamento clínico**, com quatro valores fixos e exibidos como etiqueta:
   `medico_crm` (lançado e assinado no sistema por médico com CRM ativo declarado), `equipe`
   (profissional da equipe com conselho), `paciente_app` (autorrelato no app) e `manual` (documento
   externo digitado ou anexado, não conferido). A origem é gravada na criação e não muda.
2. **Laudo de médico × laudo manual:** só `medico_crm` entra no critério ACR 2016 do núcleo regulado.
   Laudo ou exame `manual` aparece como "não conferido" até um médico conferir item a item; a
   conferência gera um registro `medico_crm` novo e o original fica.
3. **Autorrelato não diagnostica:** `paciente_app` (mapa da dor, FIQR, sono) entra como apoio e é
   impresso ao lado do valor conferido pelo médico, nunca no lugar dele (ADR 0458: autorrelato não
   vale para diagnóstico individual).
4. **Relatório para avaliação médica (A4, 2 páginas)**, conforme o protótipo do canvas: dados por
   origem, critério ACR 2016 com "confere?" por item, evolução, laudos e exames com quem lançou, e
   campo do médico (concordo / discordo / mais exames, motivo, conduta, nome, CRM, assinatura). Em
   **produção** o relatório sai **sem a sugestão da IA**. O bloco "Sugestão do software" só aparece
   no **modo pesquisa** do módulo, com estudo aprovado no CEP, até cumprir a ADR 0458 D10 (consulta de
   enquadramento, modo sombra, documentação de IA) — mostrar a sugestão ao médico é a etapa 2.
5. **Discordância volta:** o "discordo" lançado pelo código do relatório entra no registro de
   discordâncias que o módulo já tem (tecnovigilância).

## Por que assim

Uma sugestão errada que leve a diagnóstico errado pode subir o produto de classe II para III (registro
com análise prévia). Separar origem e manter a IA fora da produção até a etapa 2 deixa o relatório útil
já (organiza o caso para o médico) sem mudar a classe do dispositivo.
