---
id: requisitos-juridico-calculo-fontes
module: Juridico
type: conhecimento-de-dominio
version: "1.0.0"
last_updated: "2026-12-04"
owners: [W]
status: em-revisao
pii: false
related_adrs:
  - 0487-calculo-previdenciario-proprio-do-juridico-emenda-0461
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Cálculo previdenciário próprio — fontes (US-JURIDICO-009)

> **O manual do cálculo.** Cada número do cálculo vem de uma das fontes abaixo, transcrita para
> `Modules/Juridico/Database/Data/calculo/` com a fonte e a data no cabeçalho de cada arquivo. Dado que falta
> faz o cálculo falhar dizendo qual falta (`DadoOficialAusente`): nada é inventado nem interpolado.
> Valores em reais ficam só nos arquivos de dados e nos testes (regra Tier 0 de valores em `memory/`).
> Pesquisa de 2026-12-04. O shell da sessão não acessa a internet; as fontes foram lidas pela busca web e
> transcritas. Fonte secundária está marcada como tal.

## 1. Normas (o que se calcula e como)

| Norma | Link | O que se tirou |
|---|---|---|
| EC 103/2019, arts. 15 a 26 | https://www.planalto.gov.br/ccivil_03/constituicao/emendas/emc/emc103.htm | Requisitos das transições (pontos, idade progressiva, pedágios de 50% e de 100%, idade da mulher), regra permanente, média de 100% desde 07/1994 (art. 26), coeficiente 60% + 2 pontos por ano acima de 20 (H) / 15 (M) (§2º e §5º), 100% no art. 20 e na incapacidade acidentária (§3º), descarte (§6º), direito adquirido (art. 3º) |
| Lei 8.213/91, arts. 29, 29-B, 29-C, 33, 48, 50, 53 e 61 | https://www.planalto.gov.br/ccivil_03/leis/l8213cons.htm | Fator previdenciário (art. 29 §§7º–9º, bônus de 5 anos da mulher), SB entre o mínimo e o teto (§2º), correção pelo INPC (art. 29-B), regra 85/95 progressiva → 86/96 (art. 29-C), RMI entre piso e teto (art. 33), idade antiga 70% + 1% por grupo de 12 (art. 50), incapacidade temporária 91% (art. 61) limitada à média dos 12 últimos (art. 29 §10) |
| Lei 9.876/99, arts. 3º e 7º | https://www.planalto.gov.br/ccivil_03/leis/l9876.htm | Média dos 80% maiores desde 07/1994, divisor mínimo de 60% do período (§2º), fator só se maior que 1 na idade (art. 7º) |
| Decreto 3.048/99 (com o Decreto 10.410/2020), arts. 32 e 33 | https://www.planalto.gov.br/ccivil_03/decreto/d3048.htm | Correção mês a mês até o mês anterior à DIB (art. 33); Es pela tábua do IBGE ambos os sexos (art. 32) |
| LC 142/2013, arts. 3º, 8º e 9º | https://legis.senado.leg.br/norma/572897/publicacao/15621148 | Requisitos (pelo `SimuladorLc142` do Direitos, reutilizado) e valor: 100% por tempo; 70% + 1% por grupo de 12 contribuições por idade; fator só se favorável |
| Lei 8.742/93 (LOAS), art. 20 | https://www.planalto.gov.br/ccivil_03/leis/l8742.htm | BPC: 65 anos ou deficiência, renda per capita até 1/4 do mínimo (§3º; flexibilização do §11-A fica com o advogado), valor de 1 salário mínimo |
| IN PRES/INSS 128/2022 e Portarias DIRBEN | https://www.in.gov.br/en/web/dou/-/instrucao-normativa-pres/inss-n-128-de-28-de-marco-de-2022-389275446 | Referência de procedimento (contagem de tempo, descarte, divisor). **Não transcrita nesta entrega** — conferir antes de ligar |
| Manual de Cálculos da Justiça Federal (CJF) | https://www.cjf.jus.br/cjf/corregedoria-da-justica-federal/centro-de-estudos-judiciarios-1/publicacoes-1/manual-de-calculos | Trata de atualização de atrasados e liquidação (fora desta entrega); não traz exemplo de RMI usado aqui |

## 2. Séries e tabelas (os números)

| Série | Fonte | Arquivo | Observação |
|---|---|---|---|
| Teto do RGPS por vigência, 03/1994 a 01/2026 | IEPREV, "Tabela dos Tetos Previdenciários do INSS" (https://ieprev.com.br/ferramentas/tabela-dos-tetos-previdenciarios-do-inss); conferida com a tabela do Previdenciarista e com a Portaria Interministerial MPS/MF 13/2026 | `teto_e_minimo.php` | Reajustes intra-ano que a fonte não lista ficam de fora até virem de fonte oficial |
| Salário mínimo por vigência, 07/1994 a 01/2026 | ingracio.adv.br, "Tabela do salário mínimo de 1994 a 2026"; conferida com Koetz Advocacia e com a PI MPS/MF 13/2026 | `teto_e_minimo.php` | Secundária, conferida por dois sites e pela portaria do ano corrente |
| Índices mensais de correção, 07/1994 a 10/2026 | IPC-r (IBGE; yahii.com.br e boletim IBGE "IPCA-E e IPC-r, out/1994"), INPC (IBGE; idinheiro.com.br/tabelas/tabela-inpc), IGP-DI (FGV; idinheiro.com.br/tabelas/tabela-igp-di), 10/2026 pela Portaria MPS 1.624/2026 | `indices_correcao.php` | Composição IPC-r 07/94–06/95, INPC 07/95–04/96, IGP-DI 05/96–01/04, INPC 02/04 em diante (Cálculo Jurídico, central de ajuda; Informe de Previdência no Serviço Público sobre a Portaria MPS 508/2004). Conferência: o acumulado anual reproduz o INPC oficial de 2019 a 2025 |
| Fator acumulado oficial por DIB | Tabela mensal do sítio do MPS (art. 5º das portarias mensais) | `correcao_oficial.php` | **Vazio.** A tabela do MPS não foi alcançada nesta sessão. Ver §4 |
| Tábuas de mortalidade IBGE, ambos os sexos | 2017: Resolução IBGE 3/2018 (normasbrasil); 2018: Agência IBGE 29/11/2019 (5 idades); 2022: PDF da Agência IBGE (60 a 65); 2024: "Tábuas completas de mortalidade para o Brasil – 2024" (biblioteca.ibge.gov.br, tcmb_2024.pdf) | `tabuas_mortalidade.php` | Vigência: tábua do ano A vale para DIB de 01/12/(A+1) a 30/11/(A+2). **Faltam 2019, 2020, 2021, 2023 e 2025** e idades de 2018 e 2022 |
| Progressões de pontos e de idade | Texto da EC 103/2019 | `regras_ec103.php` | Pontos 96/86 em 2019 + 1 por ano até 105/100; idade 61/56 + 6 meses por ano até 65/62; idade da mulher no art. 18: 60 + 6 meses por ano até 62 |

## 3. Metodologia adotada (e por quê)

- **Tempo:** dias corridos da união dos períodos do CNIS, sem contar concomitância duas vezes, benefício fora — a
  mesma convenção do `LeitorCnis` (US-JURIDICO-004). 365 dias = 1 ano, 30 = 1 mês. Pontos = idade decimal + tempo
  decimal. Diferença possível de poucos dias para a contagem a/m/d do INSS: o advogado confere.
- **Correção:** fator = produto de (1 + índice) da competência até o mês anterior à DIB; abaixo de 1 fica 1 (art. 4º
  das portarias mensais); 6 casas. Cada salário limitado ao teto da sua competência antes de corrigir.
- **Médias:** 100% (EC 103) ou 80% maiores (Lei 9.876; quantidade = 80% das competências, fração desprezada;
  divisor mínimo de 60% nas aposentadorias por idade e por tempo).
- **Fator previdenciário:** fórmula da Lei 9.876, a = 0,31, Es pela idade inteira, idade e tempo em anos decimais,
  4 casas sem arredondar etapas.
- **Descarte (art. 26 §6º):** testa tirar os k menores salários corrigidos mantendo o tempo mínimo da regra; cada
  competência descartada tira 30 dias de tempo; fica a maior RMI.
- **Coeficiente acima de 100%:** a EC 103 não limita o coeficiente (CALC-25); o teto limita a RMI.
- **Direito adquirido:** calculado na data de 13/11/2019 (PBC até 10/2019, tábua vigente então); os reajustes até a
  DER ficam para o advogado.
- **Fora desta entrega:** professor, especial, rural, conversão de tempo especial, tabela do art. 142, pensão,
  revisões, atrasados e liquidação de sentença.

## 4. Divergências conhecidas (conferir antes de ligar a flag)

1. **Fator de correção 1994–2004.** Fonte secundária (sijur.com.br, calculadora de RMI) informa que na Portaria MPS
   1.458/2026 (DIB 10/2026) o salário de 07/1994 é multiplicado por 12,032931. A série derivada dá 11,90 (cerca de
   1,1% menos). Testadas 200 variações de alinhamento e tratamento de meses negativos do IGP-DI: nenhuma reproduz o
   número exato. A diferença fica nas competências de 1994 a 2004; de 02/2004 em diante a série é o INPC publicado.
   **Correção definitiva:** transcrever a tabela oficial da DIB em `correcao_oficial.php` (o cálculo passa a usá-la
   sozinho). A mesma fonte diz que a tabela oficial usa 0,51% em 02/2008 (o INPC publicado é 0,48%); aqui ficou o
   INPC publicado.
2. **Tábuas faltantes** (2019–2021, 2023, 2025): fator previdenciário com DIB nesses períodos falha dizendo a tábua
   que falta.
3. **Fontes com erro nos casos de referência** (provado por dois caminhos, documentado no próprio caso): CALC-10
   (média dos 80% maiores) e CALC-16 (fator com etapa arredondada). CALC-15 reconstrói os salários a partir das
   RMIs publicadas.

## 5. Casos de referência

25 casos em `Modules/Juridico/Tests/Unit/Calculo/casos-referencia.php`, cada um com a fonte (link) e o esperado.
Roda sem vendor: `php scripts/juridico/calculo-casos.php` (25 de 25 batem em 2026-12-04, mais o teste de propriedade
com 2.000 sorteios). No CI: `CalculoCasosReferenciaTest` e `CalculoPropriedadesTest` na lane verticais-pest.

Fontes dos casos: goliveira.adv.br (regras de transição), saulmartins.adv.br, migalhas.com.br, jornalcontabil.com.br
(auxílio, invalidez, mulher, coeficiente acima de 100%), ambitojuridico.com.br, hacecuentas.com, ingracio.adv.br
(invalidez, LC 142, piso), previdenciarista.com (descarte, coeficiente acima de 100%), bocchiadvogados.com.br (fator)
e o CNIS fictício do US-JURIDICO-004. Falta um caso com memória completa de carta de concessão do INSS (salários
mês a mês + fatores oficiais) para validar a correção monetária ponta a ponta.
