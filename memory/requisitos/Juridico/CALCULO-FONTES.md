---
id: requisitos-juridico-calculo-fontes
module: Juridico
type: conhecimento-de-dominio
version: "1.0.0"
last_updated: "2026-12-18"
owners: [W]
status: em-revisao
pii: false
related_adrs:
  - 0489-calculo-previdenciario-proprio-do-juridico-emenda-0461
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
| Índices mensais de correção, 07/1994 a 11/2026 | IPC-r (IBGE; yahii.com.br e boletim IBGE "IPCA-E e IPC-r, out/1994"), INPC (IBGE; idinheiro.com.br/tabelas/tabela-inpc), IGP-DI (FGV; idinheiro.com.br/tabelas/tabela-igp-di), 10/2026 pela Portaria MPS 1.624/2026, 11/2026 pelo IBGE (Indicadores IPCA/INPC, 11/12/2026) | `indices_correcao.php` | Composição IPC-r 07/94–06/95, INPC 07/95–04/96, IGP-DI 05/96–01/04, INPC 02/04 em diante (Cálculo Jurídico, central de ajuda; Informe de Previdência no Serviço Público sobre a Portaria MPS 508/2004). Conferência: o acumulado anual reproduz o INPC oficial de 2019 a 2025 |
| Fator acumulado oficial por DIB | Tabelas de novembro/2026 (Portaria MPS 1.624/2026, 388 competências de 07/1994 a 10/2026) e de dezembro/2026 (Portaria MPS 1.739, de 11/12/2026, 389 competências de 07/1994 a 11/2026) do sítio do MPS (gov.br/previdencia › Legislação › Índice de atualização das contribuições) | `correcao_oficial.php` | Dezembro transcrito em 2026-12-18 direto da planilha `fatores_de_atualizacao_12_2026_art_33.xlsx` (sha256 3c53cbda2c2a2a528386071a556782d74af362d2b794002a2c0d11b7e5b41cb6) e conferido por outro caminho: as 388 competências até 10/2026 são exatamente as de novembro × 1,0041 (INPC 11/2026), arredondadas a 6 casas, diferença máxima 0. Novembro transcrito em 2026-12-04. Conferida: a razão entre meses seguidos reproduz o INPC publicado (02/2004 em diante) e o IGP-DI (1996–2004), e o 07/1994 da DIB 10/2026 sai 12,032931, o valor da Portaria 1.458/2026. DIB anterior usa o encadeamento F(c)/F(DIB) da mesma tabela; DIB posterior, a tabela × INPC publicado |
| Tábuas de mortalidade IBGE, ambos os sexos | 2017: Resolução IBGE 3/2018; 2018: Resolução IBGE 6/2019; 2020: Portaria IBGE 400/2021 (textos do DOU em normasbrasil); 2019, 2022, 2023, 2024 e 2025: "Tábuas completas de mortalidade para o Brasil" (biblioteca.ibge.gov.br, tcmb_AAAA.pdf); 2021: Nota técnica IBGE 01/2022 (liv101981.pdf), confere com a Portaria IBGE 3.746/2022 | `tabuas_mortalidade.php` | Vigência: tábua do ano A vale para DIB de 01/12/(A+1) a 30/11/(A+2). 2017 a 2025 completas, idades 40 a 80; cada linha conferida por E(x) = T(x)/l(x) e continuidade de T(x). Antes de 2017 falha dizendo a tábua que falta |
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

## 4. Divergências conhecidas

1. **Fator de correção 1994–2004 — resolvido em 2026-12-04.** A série derivada dava 11,90 para 07/1994 na DIB
   10/2026, contra 12,032931 da Portaria MPS 1.458/2026 (cerca de 1,1% menos). A tabela oficial de novembro/2026
   foi transcrita em `correcao_oficial.php` e o cálculo usa ela: na DIB 10/2026 o encadeamento dela dá exatamente
   12,032931. A tabela explica a diferença: os meses negativos do IGP-DI de 1998–1999 ficam zerados, 04/1996 usa
   0,70% e 02/2008 usa 0,51%. A série derivada (`indices_correcao.php`) só entra para meses posteriores à tabela
   oficial mais recente (INPC publicado).
2. **Tábuas — resolvido em 2026-12-04.** 2017 a 2025 completas (idades 40 a 80). DIB antes de 12/2018 (tábua 2017)
   falha dizendo a tábua que falta.
3. **Fontes com erro nos casos de referência** (provado por dois caminhos, documentado no próprio caso): CALC-10
   (média dos 80% maiores) e CALC-16 (fator com etapa arredondada). CALC-15 reconstrói os salários a partir das
   RMIs publicadas.

## 4-bis. Rotina de atualização (o que vence e quando)

| Dado | Sai | Vence | Se não atualizar |
|---|---|---|---|
| Tabela de correção do MPS + INPC | ~dia 15 de cada mês | dia 20 do mês sem cobertura | cálculo com DIB no mês **falha** dizendo o que falta |
| Teto e salário mínimo | portaria de janeiro | 20 de janeiro | cálculo **não falha**: usa o valor do ano anterior em silêncio (o mais perigoso) |
| Tábua do IBGE | fim de novembro | 30/11 do 2º ano seguinte | cálculo com DIB nova **falha** dizendo a tábua que falta |

Vigia: `php artisan juridico:calculo-dados [--data=AAAA-MM-DD]` (diário 06:20, só em produção) abre/atualiza a
pendência `HITL-JURIDICO-CALCULO-DADOS` no brief. A transcrição é feita pela tarefa agendada do dia 16, que lê as
fontes no navegador, valida pela razão entre meses consecutivos e pelo runner `scripts/juridico/calculo-casos.php`,
e abre PR.

**O que mais faz o cálculo divergir do INSS** (pesquisa em 2026-12-04; viram `alertas` no resultado, sem mudar valor):
vínculo com indicador de pendência no CNIS (PEXT, PREM-EXT, PREC-MENOR-MIN… o INSS não conta sem acerto); remuneração
abaixo do mínimo depois de 11/2019 (EC 103 art. 29: só conta com complementação, excedente ou agrupamento); vínculo
sem data de fim. Fora do alcance da máquina, e ficam com o advogado: vínculo que não aparece no CNIS, atividades
concomitantes somadas errado, tempo especial e rural não reconhecido.

## 5. Casos de referência

25 casos em `Modules/Juridico/Tests/Unit/Calculo/casos-referencia.php`, cada um com a fonte (link) e o esperado.
Roda sem vendor: `php scripts/juridico/calculo-casos.php` (25 de 25 batem em 2026-12-04, mais o teste de propriedade
com 2.000 sorteios). No CI: `CalculoCasosReferenciaTest` e `CalculoPropriedadesTest` na lane verticais-pest.

Fontes dos casos: goliveira.adv.br (regras de transição), saulmartins.adv.br, migalhas.com.br, jornalcontabil.com.br
(auxílio, invalidez, mulher, coeficiente acima de 100%), ambitojuridico.com.br, hacecuentas.com, ingracio.adv.br
(invalidez, LC 142, piso), previdenciarista.com (descarte, coeficiente acima de 100%), bocchiadvogados.com.br (fator)
e o CNIS fictício do US-JURIDICO-004. Falta um caso com memória completa de carta de concessão do INSS (salários
mês a mês + fatores oficiais) para validar a correção monetária ponta a ponta.
