---
slug: 0489-calculo-previdenciario-proprio-do-juridico-emenda-0461
number: 489
title: "Cálculo previdenciário próprio no Jurídico: tempo, regras da EC 103 e RMI estimada (emenda 0461)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-04"
module: null
quarter: 2026-Q4
tags: [juridico, previdenciario, calculo, rmi, ec103, lc142, cnis]
supersedes: []
supersedes_partially:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
superseded_by: []
related:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0468-advpericia-juridico-para-escritorios-emenda-0461
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "a tabela oficial de fatores de correção do MPS for transcrita e a série derivada divergir dela"
  - "lei nova mudar a EC 103/2019 (regras de transição ou art. 26) ou substituir a LC 142/2013"
  - "um advogado apontar divergência entre a RMI estimada e a carta de concessão do INSS"
---

# ADR 0489 — Cálculo previdenciário próprio no Jurídico (emenda 0461)

## Contexto

A [ADR 0461](0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) e o SPEC do Jurídico diziam que o módulo
**não calcula** valor de benefício: o advogado exportava o CNIS para uma ferramenta de cálculo de terceiros
(Cálculo Jurídico, Previdenciarista) e a US-JURIDICO-009 previa uma API direta com esse parceiro. Não há API aberta
de parceiro. Em 2026-12-04 o dono decidiu, textual: *"Não quero api, quero calcular. Crie um agente e quero testes
para ver se o cálculo está certo. Ache todos os cálculos e faça até conseguir chegar nos resultados esperados. Deve
ter manual."*

## Decisão

1. O Jurídico passa a calcular **tempo de contribuição, carência, aptidão por regra de aposentadoria do RGPS
   (direito adquirido até 13/11/2019, transições dos arts. 15 a 18 e 20 da EC 103, regra permanente do art. 19,
   LC 142) e a RMI estimada** (salário de benefício com correção mês a mês, média de 100% ou dos 80% maiores,
   fator previdenciário, coeficientes, descarte, piso e teto), além do auxílio por incapacidade temporária, da
   aposentadoria por incapacidade permanente e dos critérios do BPC.
2. O cálculo é um **núcleo PHP puro** em `Modules/Juridico/Services/Calculo/` (sem banco, sem framework), com as
   tabelas oficiais versionadas em `Modules/Juridico/Database/Data/calculo/` — fonte e data no cabeçalho de cada
   arquivo. Dado oficial que falta faz o cálculo **falhar dizendo qual dado falta**; nada é inventado nem
   interpolado. Os requisitos da LC 142 continuam no `SimuladorLc142` do Direitos (reutilizado, não duplicado).
3. **Casos de referência com fonte externa** (exemplos publicados, com link) são o critério de correção. Quando a
   fonte erra, o caso registra a divergência provada por dois caminhos (REGRA MESTRE de valor). O manual das fontes
   é [CALCULO-FONTES](../requisitos/Juridico/CALCULO-FONTES.md).
4. O resultado é **estimativa para o advogado conferir e assinar**: não é parecer, não promete concessão nem valor.
   A rota do caso fica atrás da flag `juridico.calculo.ligado`, que nasceu desligada e foi **ligada por [W] em
   2026-12-04**, junto com a aceitação desta ADR.
5. Continuam **fora**: liquidação de sentença, cálculo de atrasados, revisões, pensão, aposentadoria especial e do
   professor, conversão de tempo especial e a tabela do art. 142 da Lei 8.213.

## Consequências

- A frase "o Jurídico não calcula valor de benefício" da 0461 deixa de valer para tempo, regras e RMI estimada; o
  restante da 0461 segue intacto. O SCOPE do Jurídico tira o cálculo de RMI do `not_contains`.
- A exportação para Cálculo Jurídico/Previdenciarista (US-JURIDICO-004) continua existindo para quem preferir a
  ferramenta do advogado.
- A leitura do CNIS passa a guardar as remunerações mês a mês na leitura do caso (`resumo.remuneracoes`), sem
  coluna nova.
- Risco conhecido na proposta: a correção monetária de 1994 a 2004 era série derivada e diferia da tabela oficial do
  MPS. Resolvido antes da aceitação: a tabela oficial de novembro/2026 está em `correcao_oficial.php` e o cálculo
  usa ela (ver §4 do CALCULO-FONTES).
