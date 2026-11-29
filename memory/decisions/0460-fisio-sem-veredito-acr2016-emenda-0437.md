---
slug: 0460-fisio-sem-veredito-acr2016-emenda-0437
number: 460
title: "Fisio sem veredito do ACR 2016: verificar critério diagnóstico a partir de respostas é SaMD classe II e fica só no módulo da ADR 0458 — emenda a 0437 §5"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-11-28"
accepted_at: "2026-11-28"
accepted_via: "Decidido por [W] na ADR 0458 D7 (aceita em 2026-11-28), que pede esta emenda à tabela da 0437 §5 e ao UC-FPS-41 no mesmo PR da migração (US-DFIB-014). Esta ADR só registra a linha nova; não decide nada além da 0458."
module: fisio
quarter: 2026-Q4
supersedes: []
superseded_by: []
amends: [0437]
related:
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
  - 0450-fisio-notificar-componente-clinico-classe-ii-anvisa
pii: false
---

# ADR 0460 · Fisio sem veredito do ACR 2016 (emenda a 0437 §5)

## Contexto

A [ADR 0437](0437-modulo-fisio-vertical-fisioterapia.md) §5 lista o que, no Fisio, é dispositivo médico
(SaMD) e o que não é. Na etapa 07 o Fisio passou a calcular os critérios ACR 2016 (WPI, SSS, regiões,
duração e "critérios atendidos: sim/não", UC-FPS-41), mostrados como informação ao profissional.

A [ADR 0458](0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado.md) D7 enquadrou esse veredito
como SaMD (pergunta 67 do Perguntas & Respostas da RDC 657/2022) e decidiu que ele não liga no Fisio: o
cálculo mora no núcleo do `Modules/DiagnosticoFibro`, e o Fisio fica só com o registro das respostas. A
própria D7 pede a nova linha na tabela da 0437 §5 no mesmo PR da migração.

ADR aceita não se edita sem label de exceção (proibicoes.md, append-only); por isso a linha entra aqui, e a
0437 é lida junto com esta emenda.

## Decisão

A tabela da ADR 0437 §5 passa a ter esta linha:

| função | enquadramento | decisão |
|---|---|---|
| Verificação de critério diagnóstico a partir de respostas (ex.: "critérios ACR 2016 atendidos", com WPI, SSS e limiares) | SaMD classe II (P67) | **só no módulo da ADR 0458**: o Fisio registra as respostas do questionário, sem soma, sem limiar e sem conclusão |

Consequência no código (US-DFIB-014):

- `PontuacaoQuestionario` devolve para o ACR 2016 só as 26 respostas validadas: `escore` nulo e `detalhe`
  vazio;
- a ficha do paciente não mostra "Critérios ACR 2016", WPI nem SSS, e o payload não traz esses campos,
  inclusive para resposta gravada antes desta mudança (só existiu fora de produção);
- a conta só existe no núcleo do `Modules/DiagnosticoFibro`, chamado apenas pelo adaptador dele
  (`DfibConfirmacao`), atrás do modo da empresa (D4); o `DfibFronteiraNucleoTest` reprova qualquer outra
  chamada.

O resto da 0437 §5 continua valendo.

## Consequências

**Positivas:** a fronteira do dispositivo fica num lugar só; mudar o Fisio não é mudar o dispositivo.

**Negativas:** quem usava o resultado dos critérios na ficha (só fora de produção, com
`fisio.instrumentos_liberados`) deixa de vê-lo no Fisio. Levar as respostas do Fisio para a conferência do
médico no módulo de apoio ao diagnóstico é passo à parte, ainda sem US.

## Rollback

Não há rollback no Fisio sem nova decisão: recolocar o veredito no Fisio contradiz a ADR 0458 D7 e exige
ADR que a reabra.
