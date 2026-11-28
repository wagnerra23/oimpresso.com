---
date: "2026-11-28"
hour: "18:30 BRT"
topic: "Base científica do módulo de apoio ao diagnóstico de fibromialgia — critérios (ACR 1990/2010/2011/2016, AAPT 2019, CID-11), questionários validados no Brasil e licenças, IA na literatura, desenho do estudo de validação e laudo biopsicossocial"
authors: [C]
outcomes:
  - "Tabela comparativa dos 6 critérios com componentes, ponto de corte, finalidade, exame físico e acurácia publicada (com fonte)"
  - "Recomendação: etapa 1 calcula ACR 2016 (já existe no código) e mostra AAPT e FiRST só como apoio; decisão sempre do médico"
  - "Licenças: FIQR e FiRST via Mapi Research Trust (pago para uso comercial); WHODAS 2.0 exige licença da OMS para uso eletrônico; FSQ e ACR 2016 sem licença confirmada"
  - "IA: só estudos proof-of-concept pequenos ou com padrão-ouro fraco; nenhum produto de IA diagnóstica para fibromialgia aprovado por regulador foi achado"
  - "Desenho do estudo de concordância (STARD 2015, padrão-ouro = reumatologista cego, ~200 pacientes consecutivos) e encaixe possível com a onda 4"
prs: []
us: []
---

# Apoio ao diagnóstico de fibromialgia — base científica

> Pesquisa clínico-científica, 27 buscas/leituras web em 2026-11-28 (PubMed/PMC, SciELO, ACR, Advances in Rheumatology, Journal of Pain, OMS, Anvisa, Planalto). Cada afirmação tem URL ou DOI. O que não consegui confirmar está marcado **[NÃO CONFIRMADO]**. Não é parecer clínico nem jurídico.
>
> **Par desta pesquisa:** o lado regulatório e de produto está em [`2026-11-28-diagnostico-referencias-mundo.md`](2026-11-28-diagnostico-referencias-mundo.md). Aqui fica a parte científica.

## Resposta curta

1. **O critério a usar é o ACR 2016** (Wolfe et al., revisão dos de 2010/2011). Ele é de **diagnóstico**, pode ser preenchido por autorrelato (via FSQ), **não exige exame de pontos dolorosos**, exige dor generalizada (≥4 de 5 regiões) e sintomas há ≥3 meses, e diz que o diagnóstico de fibromialgia **vale independentemente de outros diagnósticos**. — [Wolfe 2016, doi:10.1016/j.semarthrit.2016.08.012](https://doi.org/10.1016/j.semarthrit.2016.08.012)
2. **A SBR** (diretriz de diagnóstico de 2017) recomenda usar os critérios ACR 2010, diz que os de 1990 não são indispensáveis, que dor difusa é essencial e que **fibromialgia não é diagnóstico de exclusão**, mas os diferenciais devem ser considerados. — [Heymann et al. 2017, doi:10.1016/j.rbre.2017.07.002](https://scielo.br/j/rbr/a/kCdwgDXPSXQMSXn5VKMFB3x). A atualização da SBR de 2026 noticiada na imprensa é de **tratamento**; não achei texto dela sobre critério diagnóstico **[NÃO CONFIRMADO]**.
3. **A EULAR não tem recomendação de critério diagnóstico**: o documento de 2017 é de **manejo** (Macfarlane et al., [doi:10.1136/annrheumdis-2016-209724](https://pubmed.ncbi.nlm.nih.gov/27377815/)).
4. **O código já calcula o ACR 2016** — `Modules/Fisio/Services/Questionarios/PontuacaoQuestionario.php:164` (método `acr2016`, limiares em `:197`, resultado `criterios_acr2016_atendidos` em `:210`) com catálogo em `Modules/Fisio/Services/Questionarios/CatalogoQuestionarios.php:213`. O FIQR está em `CatalogoQuestionarios.php:232` / `PontuacaoQuestionario.php:140`. **FiRST, AAPT e WHODAS não existem no código.** Os instrumentos de fibromialgia estão desligados em produção (`Modules/Fisio/Config/config.php:71-73`).
5. **Licença:** FIQR e FiRST passam pela **Mapi Research Trust** (comercial = licença). WHODAS 2.0: uso eletrônico exige licença da OMS. FSQ/ACR 2016: autorização foi pedida pelos tradutores brasileiros, mas não há termo de uso público **[NÃO CONFIRMADO]** — perguntar.
6. **IA:** a literatura tem estudos pequenos (40–80 pacientes) ou que usam o código CID no prontuário como "verdade". Nenhum produto de IA para diagnóstico de fibromialgia aprovado por regulador foi achado. O único "teste diagnóstico" comercial conhecido (FM/a, exame de sangue) é LDT sem aprovação da FDA e foi processado por propaganda enganosa.
7. **Validação:** estudo de acurácia/concordância (STARD 2015), pacientes **consecutivos com dor crônica difusa**, padrão-ouro = **reumatologista cego** ao resultado do sistema. Cerca de **200 pacientes** dá IC95% de ±7 pontos para sensibilidade 85% e especificidade 90% com 50% de prevalência (conta minha pela fórmula de Buderer, abaixo). Cabe no mesmo protocolo da onda 4 **se** houver reumatologista na equipe — o grupo de dor da UNISUL é majoritariamente pré-clínico.

## 1. Tabela de critérios

| Critério | Componentes | Ponto de corte | Finalidade | Exame físico? | Acurácia publicada (com fonte) |
|---|---|---|---|---|---|
| **ACR 1990** | Dor difusa (lados esquerdo e direito, acima e abaixo da cintura, mais esqueleto axial) há ≥3 meses + dor à palpação | ≥11 de 18 pontos dolorosos | **Classificação** (para estudos) | **Sim** (palpação ~4 kg) | Sens. 88,4%, espec. 81,1% vs. diagnóstico de especialista (558 pacientes) — [PubMed 2306288, doi:10.1002/art.1780330203](https://pubmed.ncbi.nlm.nih.gov/2306288/). Crítica: o padrão-ouro era o próprio julgamento dos especialistas que criaram o critério ([JFP 2004](https://www.mdedge.com/jfponline/article/60216/pain/exercise-and-antidepressants-improve-fibromyalgia/page/0/1)) |
| **ACR 2010** | WPI (19 áreas, 0–19) + SS (fadiga, sono não reparador, cognição 0–3 cada + extensão dos sintomas somáticos 0–3, estimada pelo médico); sintomas ≥3 meses; sem outra doença que explique | (WPI ≥7 e SS ≥5) ou (WPI 3–6 e SS ≥9) | **Diagnóstico** (preliminar) | Não (entrevista do médico) | Classifica corretamente 88,1% dos casos definidos pelo ACR 1990 — [Wolfe 2010, PubMed 20461783](https://pubmed.ncbi.nlm.nih.gov/20461783/). ~25% dos pacientes com fibromialgia não preenchiam o ACR 1990 ([ACR](https://rheumatology.org/api/asset/blt99cd4ede4e58e30d)) |
| **ACR 2011 (modificado, autorrelato)** | Igual ao 2010, mas a estimativa médica de sintomas somáticos vira soma de 3 sintomas autorrelatados (cefaleia, dor/cólica abdominal baixa, depressão nos últimos 6 meses); cria a escala FS 0–31 | Mesmo do 2010; alternativa FS ≥13 | Pesquisa clínica e epidemiológica; **"não deve ser usado para autodiagnóstico"** | Não | FS ≥13: 93,0% classificados corretamente, sens. 96,6%, espec. 91,8%. Preenchido por 60% com FM prévio, **21,1% com AR**, 16,8% com OA e **36,7% com LES** — [Wolfe 2011, doi:10.3899/jrheum.100594](https://www.jrheum.org/content/jrheum/38/6/1113.full.pdf) |
| **ACR 2016 (revisão Wolfe)** | WPI + SSS (0–12) idênticos para médico e questionário; **dor generalizada ≥4 de 5 regiões** (mandíbula, tórax e abdome não contam); sintomas em nível semelhante há ≥3 meses; diagnóstico vale **independentemente** de outros diagnósticos | (WPI ≥7 e SSS ≥5) ou (WPI 4–6 e SSS ≥9) | **Diagnóstico** | Não | Na revisão: sensibilidade/especificidade mediana dos 2010/2011 = 86%/90% vs. 1990 e clínica; o critério de dor generalizada eliminou o erro em dor regional — [Wolfe 2016](https://doi.org/10.1016/j.semarthrit.2016.08.012). Validação independente vs. diagnóstico de reumatologista (732 pacientes): **sens. 78,0%, espec. 90,5%**, 83,6% corretos — [Salaffi 2020, doi:10.1093/rheumatology/keaa061](https://mediatum.ub.tum.de/1620407). Em 16.987 pacientes, 4.731 positivos pelo 2011 e 654 deles negativos pelo 2016 — [Ablin & Wolfe 2017, J Rheumatol 44:1271](https://www.jrheum.org/content/44/8/1271) |
| **AAPT 2019 (Arnold)** | Dor em múltiplos locais (MSP) **≥6 de 9 sítios** + problemas de sono **ou** fadiga moderados a graves; ≥3 meses | Ambos os itens | **Diagnóstico** (taxonomia ACTTION-APS; pensado para atenção primária) | Não | Sens. 73,8%, espec. 91,7% — [Salaffi 2020](https://mediatum.ub.tum.de/1620407). Coreia: sens. **56,8%**, espec. 94,4%, AUC 0,852 — [Rheumatol Ther 2021, doi:10.1007/s40744-021-00318-8](https://pmc.ncbi.nlm.nih.gov/articles/PMC8217352). Prevalência 73% maior que com ACR 2016 em população alemã ([The Rheumatologist](https://the-rheumatologist.org/?p=41810)). Referência: [Arnold 2019, J Pain 20(6):611-628, doi:10.1016/j.jpain.2018.10.008](https://aura-test.abdn.ac.uk/handle/2164/11536?show=full); critérios descritos em [ACR abstract 2019](https://acrabstracts.org/?p=26021) |
| **CID-11 MG30.01** | "Dor crônica generalizada" dentro de **dor crônica primária** (MG30.0): dor ≥3 meses, com sofrimento emocional ou incapacidade funcional, não explicada melhor por outra condição; fibromialgia está **incluída** nesse código | Dor difusa em ≥4 de 5 regiões e ≥3 quadrantes + esqueleto axial (definição de CWP usada pela EFIC) | **Codificação** (não é critério diagnóstico com ponto de corte) | Não | Não se aplica — [Nicholas et al. 2019, Pain 160:28-37, doi:10.1097/j.pain.0000000000001390](https://livrepository.liverpool.ac.uk/id/eprint/3030726); [Treede 2019, doi:10.1097/j.pain.0000000000001384](https://eprints.whiterose.ac.uk/140626); [EFIC](https://europeanpainfederation.eu/what-is-chronic-primary-pain/). Um sufixo "MG30.01a Fibromyalgia" aparece em tabela japonesa, mas não confirmei que seja código oficial **[NÃO CONFIRMADO]** ([fonte](https://plaza.umin.ac.jp/~beehappy/analgesia/pain-chronic.html)) |

**Recomendação das sociedades:**
- **SBR (2017, diagnóstico):** usar ACR 2010; 1990 não é indispensável; dor difusa é essencial; pontos dolorosos podem ajudar em conjunto; considerar sono, cognição e fadiga; termografia e polissonografia **não** recomendadas; fibromialgia não é de exclusão; medir transtornos de humor com instrumentos validados — [Heymann 2017](https://scielo.br/j/rbr/a/kCdwgDXPSXQMSXn5VKMFB3x). A diretriz é anterior à revisão de 2016 só no texto das recomendações; a referência a Wolfe 2016 já aparece entre as fontes.
- **SBR (2026):** atualização das recomendações de **tratamento** (farmacológico e não farmacológico) — [Estadão/A Gazeta, 15/05/2026](https://www.agazeta.com.br/se-cuida/fibromialgia-entidade-medica-atualiza-as-diretrizes-para-o-controle-da-dor-0526). Mudança de critério diagnóstico: **[NÃO CONFIRMADO]**.
- **EULAR:** sem critério diagnóstico próprio; recomendações de manejo de 2017 — [Macfarlane 2017](https://pubmed.ncbi.nlm.nih.gov/27377815/).
- **AAFP (2023):** aceita ACR ou AAPT — [AAFP](https://www.aafp.org/pubs/afp/issues/2023/0200/fibromyalgia.html).
- Portugal (DGS, Norma 017/2016) adotou ACR 2016 + FIQR — [Acta Med Port 2026](https://www.actamedicaportuguesa.com/revista/index.php/amp/article/download/24611/15956/137888).

## 2. Recomendação para o módulo

**Usar o ACR 2016 como cálculo principal da etapa 1**, com AAPT e FiRST no máximo como informação lateral, e nunca uma conclusão automática.

Por quê:
- É o mais recente do ACR, junta a versão do médico e a do questionário (itens idênticos), não exige palpação, e é o adotado em validação brasileira (FSQ-Brasil) e na prática portuguesa.
- O AAPT tem sensibilidade menor e aumenta a prevalência (mais falso positivo em população geral) — é pior como critério de diagnóstico, segundo Salaffi 2020 e o estudo coreano.
- O código já implementa o 2016 com os três ramos (limiares, dor generalizada, duração) e testes de fronteira (`Modules/Fisio/Tests/Unit/PontuacaoQuestionarioTest.php:167-210`).

**O ACR 2016 é autorrelato?** Os itens podem ser respondidos pelo paciente (FSQ), mas o diagnóstico continua sendo do médico. A própria versão de 2011 diz que **"não deve ser usada para autodiagnóstico"** ([Wolfe 2011](https://www.jrheum.org/content/38/6/1113)).

**O que o médico precisa fazer, mesmo com o cálculo positivo:**
- Confirmar a **duração ≥3 meses** em nível semelhante (o paciente pode marcar errado).
- Avaliar **diagnósticos diferenciais e comorbidades**. O ACR 2016 diz que o diagnóstico vale com outras doenças, mas não dispensa investigar: a SBR pede que os diferenciais sejam considerados, e o protocolo-modelo 11 do Fisio já lista sinais de alerta (febre, perda de peso, sinovite, déficit focal) — `memory/requisitos/Fisio/protocolos/11-fibromialgia.md`.
- Medir humor com instrumento validado (recomendação 9 da SBR 2017).

**Riscos conhecidos que a tela deve explicitar:**
- **Falso positivo em doença inflamatória:** 21,1% dos pacientes com AR e 36,7% com LES preenchem o critério modificado de 2011 ([Wolfe 2011](https://pubmed.ncbi.nlm.nih.gov/21285161/)). Isso pode ser fibromialgia concomitante real, mas o cálculo sozinho não distingue.
- **Médico × critério concordam pouco:** em clínica universitária, kappa 0,41; médicos não identificaram 49,6% dos que preenchiam o critério e diagnosticaram 43 pessoas que não preenchiam ([The Rheumatologist/MDedge sobre Wolfe 2019, Arthritis Care Res](https://mdedge.com/rheumatologynews/article/194412/pain/criteria-based-fibromyalgia-diagnosis-and-rheumatologists)). Em atenção primária, kappa 0,296; só um terço dos diagnosticados pelo médico preenchia critério ([Srinivasan et al., ACR Open Rheumatol 2019;1:43-51](https://pmc.ncbi.nlm.nih.gov/articles/PMC6857982)).
- **Sobrediagnóstico no encaminhamento:** só 34% dos diagnósticos de fibromialgia dos médicos que encaminharam estavam corretos na avaliação reumatológica ([Fitzcharles & Boulos 2003, PubMed 12595620](https://experts.mcmaster.ca/scholarly-works/575946)).
- **Viés de sexo:** em amostras encaminhadas >90% são mulheres; em amostra sem viés de seleção, ≤60% ([Wolfe 2018, PLoS One, doi:10.1371/journal.pone.0203755](https://pmc.ncbi.nlm.nih.gov/articles/PMC6136749)). Relevante para a IA da etapa 2 (não aprender "mulher = fibromialgia").
- **Depressão:** o item "depressão" entra no SSS, então quem tem depressão soma pontos; a correlação SSS × PHQ-4 depressão foi 0,52 ([Häuser 2012, PLoS One, doi:10.1371/journal.pone.0037504](https://doaj.org/article/3e15d5165b18436a8890db47d2463efa)). O critério não separa fibromialgia de quadro depressivo com dor.

**Texto que a tela já usa e deve manter:** "Informação para o profissional, não diagnóstico" (`CatalogoQuestionarios.php:222`).

## 3. Versões brasileiras validadas e licenças

| Instrumento | Validação BR | Resultado | Licença |
|---|---|---|---|
| **FSQ (ACR 2016 em questionário)** | **FSQ-Brasil** — Daltrozo JB, Paupitz JA, Neves FS. *Adv Rheumatol* 2020;60:37, [doi:10.1186/s42358-020-00139-3](https://link.springer.com/10.1186/s42358-020-00139-3). Dissertação UFSC 2019 ([repositório](https://repositorio.ufsc.br/handle/123456789/219168)). 100 pacientes (Florianópolis) | Padrão = **ACR 1990** com exame de pontos (não o 2016). Sens. 66,7% autoaplicado e 77,8% por telefone; espec. 88,3%; kappa 0,62/0,65 ([SciELO](https://scielo.br/j/adr/a/x3jvVHcS58DtHPRhk7wtC4d)) | Adaptação feita "após autorização do autor principal do FSQ original". **Não há termo de uso público do instrumento** — licença para software **[NÃO CONFIRMADO]**. O artigo é CC BY 4.0, mas isso cobre o artigo, não necessariamente o instrumento |
| **WPI/SSS (ACR 2010)** | Não achei validação brasileira separada do ACR 2010; o caminho validado é o FSQ-Brasil acima **[NÃO CONFIRMADO]** | — | Critério publicado em revista do ACR; uso em software sem termo público **[NÃO CONFIRMADO]** |
| **FiRST** | de Sousa AP, Arruda GT, Pontes-Silva A, Souza MC, Driusso P, Avila MA. *Adv Rheumatol* 2022;62:39, [doi:10.1186/s42358-022-00271-2](https://link.springer.com/10.1186/s42358-022-00271-2). 483 adultos (395 FM), versão online | Padrão = **ACR 2016**. Corte 5: sens. **92,3%**, espec. **61,6%**; AUC 0,82 ([PMC9628418](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC9628418/)). Rastreio, não diagnóstico | Autores obtiveram autorização da **Mapi Research Trust** (ID 109.594). **Uso em software comercial: perguntar à Mapi** (provável licença paga). Original: Perrot S et al., *Pain* 2010;150:250-6 ([citação](https://cardiologie.lequotidiendumedecin.fr/specialites/rhumatologie/pour-une-detection-plus-precoce)); sens. 90,5%/espec. 85,7% no original **[NÃO CONFIRMADO]** |
| **FIQR** | **FIQR-Br** — Lupi JB et al., *Disabil Rehabil* 2017, [doi:10.1080/09638288.2016.1207106](https://informahealthcare.com/doi/abs/10.1080/09638288.2016.1207106) (já no catálogo do código); versão anterior de Paiva et al. 2013 | Impacto (não diagnóstico) | **Confirmado:** grátis para uso acadêmico e clínico; **uso comercial exige licença da Mapi Research Trust** ([Shirley Ryan AbilityLab](https://www.sralab.org/rehabilitation-measures/revised-fibromyalgia-impact-questionnaire); [fiqrinfo](https://fiqrinfo.ipage.com/index.html)) |
| **WHODAS 2.0** | Validações brasileiras em populações específicas (HIV/aids, pós-câncer de mama, baixa visão) — [Barbosa et al. 2020, Ciênc Saúde Coletiva 25(3):837-844](https://www.revistas.ufrj.br/index.php/ribto/article/view/44931); [PMC12439003](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC12439003/). Em fibromialgia no Brasil: **[NÃO CONFIRMADO]** | Funcionalidade | Clínico pode reproduzir em papel para os próprios pacientes; **uso eletrônico exige permissão/licença da OMS** ([OMS](https://www.who.int/standards/classifications/international-classification-of-functioning-disability-and-health/who-disability-assessment-schedule); [APA/OMS](https://www.psychiatry.org/File%20Library/Psychiatrists/Practice/DSM/DSM-5-TR/APA-DSM5TR-WHODAS2SelfAdministered.pdf)) |

**Ação para o código:** a referência do FSQ-Brasil no catálogo está como "autores, volume e páginas a conferir" (`CatalogoQuestionarios.php:229`). Pode ser preenchida com os dados acima. A licença (`:226`) continua "a conferir" — correto.

**Atenção de método:** o FSQ-Brasil foi validado contra o ACR **1990**, não contra o 2016 (a etapa 07 já anotava isso). Portanto **não existe validação brasileira do FSQ contra diagnóstico de reumatologista pelo ACR 2016** — é exatamente a lacuna que o estudo da seção 5 pode fechar.

## 4. IA/ML na literatura

| Estudo | Dados | Padrão-ouro | Resultado | Limitação principal |
|---|---|---|---|---|
| Venerito & Iannone, *RMD Open* 2024;10:e004367, [doi:10.1136/rmdopen-2024-004367](https://ricerca.uniba.it/retrieve/e6a73210-3268-483f-bf90-3781c4a9ffdb/e004367.full.pdf) | Respostas faladas sobre dor e sono, transcritas, analisadas por LLM local (Mistral-7B) | Reumatologista; FM pelo ACR 2016 | Acurácia 0,87, precisão 0,92, recall 0,84 com engenharia de prompt ([HCPLive](https://hcplive.com/view/ai-language-model-distinguishes-fibromyalgia-chronic-pain)) | 40 FM + 40 controles; prova de conceito; sem FM secundária; italiano traduzido para inglês |
| Emir et al., *J Pain Res* 2015;8:277-288, [doi:10.2147/JPR.S82566](https://www.dovepress.com/identification-of-a-potential-fibromyalgia-diagnosis-using-random-fore-peer-reviewed-fulltext-article-JPR) (Pfizer) | Prontuário eletrônico (Humedica), 72 variáveis, random forest | **Código CID-9 729.1** registrado (não avaliação clínica) | Ranking de variáveis preditoras e regras simples; acurácia numérica **[NÃO CONFIRMADO]** | "Verdade" = diagnóstico codificado, que concorda mal com critério (ver seção 2); financiado por fabricante |
| Ressonância funcional + ML ([Biomedicines 2022, doi:10.3390/biomedicines10123002](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC9775534/)); DTI + SVM ([PLoS One 2026, doi:10.1371/journal.pone.0340899](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC12863509/)) | Imagem cerebral | FM vs. **controles sem dor** | Acurácia 0,91 (rs-FC) | Amostra de 26 FM + 30 saudáveis; comparar com sadio infla acurácia; inviável na prática clínica |
| Alexitimia + ML ([Front Med 2020, doi:10.3389/fmed.2019.00319](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC6970411/)) | Questionário psicológico | FM vs. saudáveis | >80% | 38 + 38; controle saudável |
| Revisão sistemática: Atmakuru et al., *IEEE Access* 2025;13:25026-44, [doi:10.1109/ACCESS.2025.3539196](https://iris.polito.it/handle/11583/2997481) | Biossinais, imagem, clínicos | Variado | Potencial, sem uso clínico estabelecido | Revisão de engenharia, heterogênea |

**Padrões de viés que se repetem:** controle sadio em vez de outra dor crônica (infla acurácia); amostras pequenas sem validação externa; "verdade" tirada de código de prontuário; populações encaminhadas com >90% de mulheres (Wolfe 2018, acima).

**Produtos comerciais:**
- **FM/a Test (EpicGenetics):** exame de citocinas, é **LDT** (teste desenvolvido em laboratório, sem avaliação de desempenho pela FDA); falso positivo de 29% em LES e 31% em AR; não mostrou mudar conduta — [AAFP 2021](https://www.aafp.org/pubs/afp/issues/2021/0501/p566.html). Processado em 2023 pela CSPI por anunciar "99% de precisão" — [CSPI](https://www.cspinet.org/case/epicgenetics-laboratory-developed-tests).
- **Software/IA de diagnóstico de fibromialgia aprovado por regulador:** nenhum encontrado nesta pesquisa **[NÃO CONFIRMADO — ausência nas buscas, não prova de inexistência]**. O que existe aprovado é **terapia digital** (Stanza, ensaio fase 3 publicado na Lancet), não diagnóstico — fontes na etapa 07 (`memory/requisitos/Fisio/etapas/07-pesquisa-fibromialgia.md` §9).

**Implicação para a etapa 2:** a IA que "sugere a partir do histórico" deve ser treinada e avaliada contra **reumatologista aplicando ACR 2016**, comparando contra **outras dores crônicas** (não contra sadios), com estratificação por sexo, e nunca usando o CID do prontuário como verdade. Regulação: ver o documento-par e a RDC 657/2022 da Anvisa, que define SaMD como software para diagnóstico ([RDC 657](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3)).

## 5. Desenho do estudo de validação

**Pergunta:** o resultado do módulo (ACR 2016 calculado do autorrelato no app) concorda com o diagnóstico do reumatologista?

| Item | Proposta | Base |
|---|---|---|
| Relato | Checklist **STARD 2015** (30 itens) | [Bossuyt et al., BMJ 2015;351:h5527, doi:10.1136/bmj.h5527](https://pmc.ncbi.nlm.nih.gov/articles/PMC4623764) |
| População | Adultos **consecutivos** com dor crônica difusa encaminhados a ambulatório (não só quem já tem diagnóstico) | STARD alerta que controles só sadios distorcem a acurácia ([BMJ 2015](https://pmc.ncbi.nlm.nih.gov/articles/PMC4623764)) |
| Teste índice | ACR 2016 via questionário no app (FSQ-Brasil, versão gravada) | `CatalogoQuestionarios.php:219` (`acr2016-fsq-brasil-2020`) |
| Padrão-ouro | **Reumatologista** com entrevista, exame e exames complementares que julgar necessários, **cego** ao resultado do app; idealmente 2 reumatologistas com consenso nos discordantes | Salaffi 2020 e Daltrozo 2020 usaram avaliação reumatológica como referência |
| Desfechos | Sensibilidade, especificidade, VPP/VPN com IC95%; kappa; análise separada em quem tem AR/LES/depressão | Wolfe 2011 (falso positivo em AR/LES) |
| Concordância do próprio padrão | Kappa entre os 2 reumatologistas | Concordância médico×critério é só "razoável" (kappa 0,41) |

**Tamanho de amostra (conta minha, fórmula de Buderer 1996, [doi:10.1111/j.1553-2712.1996.tb03538.x](https://cran.r-project.org/web/packages/SampleSizeDiagnostics/refman/SampleSizeDiagnostics.html); tabelas em [Bujang & Adnan 2016, PMC5121784](https://pmc.ncbi.nlm.nih.gov/articles/5121784)):**
- n doentes = 1,96² × Se × (1−Se) / w² ; n não doentes = 1,96² × Sp × (1−Sp) / w².
- Se 0,85, Sp 0,90 (perto do ACR 2016 em Salaffi), meia-largura w = 0,07: **100 com FM e 71 sem FM**. Com prevalência de ~50% numa amostra encaminhada: **~200 pacientes**.
- Com w = 0,10: 49 com FM e 35 sem → **~100 pacientes**.
- Prevalência menor (atenção primária) aumenta o total: com 20%, w = 0,07 → ~500.

**Pode ser o mesmo estudo da onda 4 com a universidade?** Sim, em princípio, como **subestudo** do mesmo protocolo (mesmo CEP, mesmo TCLE com a finalidade descrita), desde que:
1. haja **reumatologista** no papel de padrão-ouro — o grupo de dor da UNISUL (PPGCS, conceito CAPES 5; Laboratório de Neurociências Experimental, LaNEx, linha de dor e inflamação) é forte em pesquisa **pré-clínica** e fisioterapia ([BrCris](https://brcris.ibict.br/vivo/display/pers_50cd47cd-5c88-4067-b529-f6cd0927667c); [Anna Paula Piovezan, UNISUL](https://unisul.br/wp-content/uploads/2024/08/AnnaPaulaPiovezan.pdf)); já houve ensaio clínico em fibromialgia na UNISUL ([ReBEC RBR-67c7n8g](https://ensaiosclinicos.gov.br/rg/RBR-67c7n8g)), mas a presença de reumatologista no grupo **[NÃO CONFIRMADO]**;
2. a amostra inclua **não-fibromiálgicos com dor crônica** — um estudo só com pacientes de associação de fibromialgia não mede especificidade;
3. o protocolo de acurácia seja escrito antes de olhar os dados (STARD itens de métodos).

## 6. Laudo biopsicossocial (Lei 15.176/2025)

- A lei incluiu o art. 1º-C na Lei 14.705/2023: equiparação à pessoa com deficiência depende de **avaliação biopsicossocial por equipe multiprofissional e interdisciplinar**, nos termos do art. 2º da Lei 13.146/2015; vigência 180 dias após 24/07/2025 — [Planalto](https://planalto.gov.br/ccivil_03/_ato2023-2026/2025/Lei/L15176.htm); [Senado](https://legis.senado.leg.br/norma/41155461/publicacao/41156180).
- **Instrumento:** o **IFBr-M** (Índice de Funcionalidade Brasileiro Modificado), aprovado pelo CONADE (Resolução nº 01/2020) como instrumento de avaliação da deficiência e base do grupo de trabalho do Decreto 10.415/2020 — [revisão integrativa, Rev Interinst Bras Ter Ocup 2022](https://revistas.ufrj.br/index.php/ribto/article/view/44931/pdf_1); [gov.br/MDH](https://www.gov.br/mdh/pt-br/navegue-por-temas/pessoa-com-deficiencia/publicacoes/Doc.08anexo___proposta_de_avaliacao_deficiencia.pdf). Em SC o laudo segue o modelo SES-SC (Deliberação 500/CIB/2026), já implementado — `Modules/Fisio/Services/Laudo/MatrizIfbrm.php:30` (`MODELO = 'ses-sc-cipf-1.0'`).
- **WHODAS 2.0:** não é o instrumento oficial; pode complementar, mas uso eletrônico exige licença da OMS (seção 3).

**O módulo pode pré-preencher?**
- **Pode** levar para o laudo dados já medidos: diagnóstico com data e critério (ACR 2016), escores (FIQR quando licenciado), dor e adesão — o `ApoioFisioterapia` já faz isso (`Modules/Fisio/Services/Laudo/ApoioFisioterapia.php:69`).
- **Não deve** pontuar a matriz IFBr-M nem marcar a conclusão: o DoD da US já diz que a conclusão é marcada só pela equipe (`memory/requisitos/Fisio/SPEC.md:368`), e a lei exige avaliação pela equipe. Sugestão de pré-preenchimento de domínio IFBr-M a partir de questionário: sem validação publicada que relacione FIQR/FSQ a itens do IFBr-M **[NÃO CONFIRMADO]** — se feito, apenas como texto de apoio editável.

## Fontes

- ACR 1990 — Wolfe F et al. Arthritis Rheum 1990;33(2):160-72. https://pubmed.ncbi.nlm.nih.gov/2306288/ · doi:10.1002/art.1780330203
- ACR 2010 — Wolfe F et al. Arthritis Care Res 2010;62(5):600-10. https://pubmed.ncbi.nlm.nih.gov/20461783/ · https://rheumatology.org/api/asset/blt99cd4ede4e58e30d
- ACR 2011 — Wolfe F et al. J Rheumatol 2011;38(6):1113-22. https://pubmed.ncbi.nlm.nih.gov/21285161/ · doi:10.3899/jrheum.100594
- ACR 2016 — Wolfe F et al. Semin Arthritis Rheum 2016;46(3):319-29. doi:10.1016/j.semarthrit.2016.08.012
- Ablin & Wolfe. J Rheumatol 2017;44(8):1271. https://www.jrheum.org/content/44/8/1271
- AAPT — Arnold LM et al. J Pain 2019;20(6):611-28. doi:10.1016/j.jpain.2018.10.008
- Salaffi F et al. Rheumatology 2020;59(10):3042-9. doi:10.1093/rheumatology/keaa061 · https://mediatum.ub.tum.de/1620407
- AAPT na Coreia — Rheumatol Ther 2021. doi:10.1007/s40744-021-00318-8 · https://pmc.ncbi.nlm.nih.gov/articles/PMC8217352
- CID-11 — Nicholas M et al. Pain 2019;160:28-37. doi:10.1097/j.pain.0000000000001390 · Treede RD et al. Pain 2019;160:19-27. doi:10.1097/j.pain.0000000000001384 · https://europeanpainfederation.eu/what-is-chronic-primary-pain/
- SBR diagnóstico — Heymann RE et al. Rev Bras Reumatol 2017;57(S2):s467-76. doi:10.1016/j.rbre.2017.07.002 · https://scielo.br/j/rbr/a/kCdwgDXPSXQMSXn5VKMFB3x
- SBR 2026 (tratamento, imprensa) — https://www.agazeta.com.br/se-cuida/fibromialgia-entidade-medica-atualiza-as-diretrizes-para-o-controle-da-dor-0526
- EULAR — Macfarlane GJ et al. Ann Rheum Dis 2017;76(2):318-28. doi:10.1136/annrheumdis-2016-209724
- AAFP 2023 — https://www.aafp.org/pubs/afp/issues/2023/0200/fibromyalgia.html
- FSQ-Brasil — Daltrozo JB, Paupitz JA, Neves FS. Adv Rheumatol 2020;60:37. doi:10.1186/s42358-020-00139-3
- FiRST-Brasil — de Sousa AP et al. Adv Rheumatol 2022;62:39. doi:10.1186/s42358-022-00271-2
- FiRST original — Perrot S et al. Pain 2010;150:250-6.
- FIQR — Bennett RM et al. Arthritis Res Ther 2009;11(4):R120. doi:10.1186/ar2783 · licença: https://www.sralab.org/rehabilitation-measures/revised-fibromyalgia-impact-questionnaire
- FSQ validação — Häuser W et al. PLoS One 2012;7(5):e37504. doi:10.1371/journal.pone.0037504
- Médico × critério — Srinivasan S et al. ACR Open Rheumatol 2019;1:43-51 (https://pmc.ncbi.nlm.nih.gov/articles/PMC6857982) · Wolfe 2019 Arthritis Care Res (via https://mdedge.com/rheumatologynews/article/194412/pain/criteria-based-fibromyalgia-diagnosis-and-rheumatologists)
- Sobrediagnóstico — Fitzcharles MA, Boulos P. Rheumatology 2003 (PubMed 12595620)
- Viés de sexo — Wolfe F et al. PLoS One 2018;13(9):e0203755
- IA — Venerito V, Iannone F. RMD Open 2024;10:e004367 · Emir B et al. J Pain Res 2015;8:277-88 · Atmakuru A et al. IEEE Access 2025;13:25026-44 · doi:10.3390/biomedicines10123002 · doi:10.1371/journal.pone.0340899 · doi:10.3389/fmed.2019.00319
- FM/a — AAFP 2021;103(9):566-7 (https://www.aafp.org/pubs/afp/issues/2021/0501/p566.html) · CSPI 2023
- STARD 2015 — Bossuyt PM et al. BMJ 2015;351:h5527. doi:10.1136/bmj.h5527
- Amostra — Buderer NM. Acad Emerg Med 1996. doi:10.1111/j.1553-2712.1996.tb03538.x · Bujang MA, Adnan TH. JCDR 2016;10(10):YE01-06
- Lei 15.176/2025 — https://planalto.gov.br/ccivil_03/_ato2023-2026/2025/Lei/L15176.htm
- IFBr-M — https://revistas.ufrj.br/index.php/ribto/article/view/44931/pdf_1 · https://www.gov.br/mdh/pt-br/navegue-por-temas/pessoa-com-deficiencia/publicacoes/Doc.08anexo___proposta_de_avaliacao_deficiencia.pdf
- WHODAS 2.0 — https://www.who.int/standards/classifications/international-classification-of-functioning-disability-and-health/who-disability-assessment-schedule
- Anvisa RDC 657/2022 — https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3
- UNISUL — https://brcris.ibict.br/vivo/display/pers_50cd47cd-5c88-4067-b529-f6cd0927667c · https://ensaiosclinicos.gov.br/rg/RBR-67c7n8g
