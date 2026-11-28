---
date: "2026-11-28"
hour: "18:30 BRT"
topic: "Módulo de apoio ao diagnóstico de fibromialgia (ACR 2016 + IA): enquadramento Anvisa, caminhos legais para usar antes da notificação, alterações sem nova petição, CFM 2.454/2026 e Lei 15.176/2025"
authors: [C]
outcomes:
  - "Calculadora ACR 2016 que conclui 'atende aos critérios' tende a ser SaMD classe II (RDC 751/2022, Anexo I, Regra 11) — regime de notificação; enquadramento final só pela consulta do art. 19 da RDC 657/2022"
  - "IA/LLM que sugere diagnóstico: classe II no mínimo, com risco real de classe III (registro) se a sugestão for aberta a diagnósticos diferenciais graves"
  - "Para classes I e II, investigação clínica NÃO é submetida à Anvisa (RDC 837/2023 art. 2º §1º IV e §2º): exige boas práticas clínicas e aprovação ética (CEP) — é o caminho para usar com pacientes antes da notificação, sem cobrar"
  - "Versão 'sem diagnóstico' (só registro de questionários e diário) é permitida já: registro puro não é SaMD (P&R RDC 657, Q11/Q44/Q69)"
  - "Classes I e II: alterações nunca exigem aprovação prévia — ou são não reportáveis (correção de bug, layout, textos) ou de implementação imediata (RDC 751 art. 16 §2º e §4º); nova função clínica ou nova indicação exige petição (RDC 657 art. 16)"
  - "Não há PCCP formal no Brasil hoje; revisão da RDC 657 com mecanismos para IA está na agenda 2026-2027"
  - "ADR 0457 citada no pedido não existe no repositório (medido: ls memory/decisions/ vai até 0456)"
prs: []
us: []
---

# Módulo de apoio ao diagnóstico de fibromialgia — caminho regulatório

> Pesquisa de 2026-11-28. Cada afirmação traz a URL da fonte. O que não confirmei em fonte oficial está marcado **[NÃO CONFIRMADO]**; o que é leitura minha (não texto da norma) está marcado **[interpretação]**. Isto **não substitui** a consultoria regulatória nem a consulta de enquadramento que a ADR 0450 já exige.

## 0. O que já está decidido no repositório

- **ADR 0450** (proposta, [W] 2026-11-11): notificar à Anvisa um componente clínico **separado** do ERP como SaMD classe II; ordem obrigatória = consultoria + consulta de enquadramento → finalidade de uso → AFE + RT + SGQ (RDC 665) → só então código regulado sob IEC 62304 / ISO 14971 / IEC 62366-1; até a notificação valer, nenhuma função regulada vai ao paciente; protótipo e pesquisa interna permitidos. (`memory/decisions/0450-fisio-notificar-componente-clinico-classe-ii-anvisa.md`)
- **ADR 0437 §5**: tabela do P&R da RDC 657 (registro não é SaMD; motor que recomenda conduta = classe II); texto de marketing "apoio ao profissional; a decisão é do profissional"; proibido "diagnostica"; consulta de enquadramento (art. 19 RDC 657) antes de função regulada. **Não encontrei §13.5 específico** — a §13 da 0437 é "Especificação por etapa"; li a §5.
- **ADR 0457**: **não existe** no repositório (o último número é 0456). [NÃO CONFIRMADO o que ela decidiria.]

O módulo de fibromialgia é **outro componente clínico**, mas a lógica da 0450 (componente separado, base regulatória antes do código regulado) se aplica igual.

---

## 1. Resposta curta

1. **A calculadora ACR 2016 é provavelmente SaMD classe II** (notificação, não registro). A Anvisa diz que índice determinado **automaticamente a partir de informação médica do paciente** é SaMD (P&R RDC 657, Q67), e a Regra 11 da RDC 751 põe software que informa decisão diagnóstica em classe II. Há uma brecha estreita (P&R Q34: calculadora com dados digitados pelo médico, sem função fisiológica, não é SaMD), mas ela é discutível para quem **conclui** "atende aos critérios de fibromialgia" — só a consulta de enquadramento resolve.
2. **A IA/LLM que sugere diagnóstico** é classe II no mínimo e pode virar **classe III (registro, com análise prévia)** se o erro puder causar deterioração grave (ex.: deixar passar diagnóstico diferencial sério). Deve ser **produto separado** da calculadora.
3. **Como gerar valor sem ilegalidade enquanto isso:**
   - **Já:** liberar a versão **sem cálculo de critério** (questionários, diário, resumo para o médico) — registro puro não é SaMD.
   - **Já:** pedir a **consulta de enquadramento** (art. 19 RDC 657).
   - **Em paralelo:** usar a calculadora **em pesquisa** com a universidade, sob **CEP e boas práticas clínicas** — para classe I/II a investigação **não é submetida à Anvisa** (RDC 837/2023). Sem cobrar e sem anunciar como produto.
   - **Depois:** AFE + RT + sistema de qualidade → **notificação classe II** (prazo estimado do serviço gov.br: até 30 dias corridos). Aí comercializa.
4. **Ajustes futuros sem "revalidar":** em classe I/II nada exige aprovação prévia da Anvisa. Correção de bug, layout, textos e imagens são **não reportáveis**; o resto é **implementação imediata** (protocola e já vale). Só **nova função clínica, nova indicação ou mudança relevante de desempenho** exige petição — e passar a sugerir diagnóstico por IA reabre tudo.

---

## 2. Classificação

### 2.1 O texto da regra

A RDC 751/2022 tem regra própria de software no **Anexo I, Regra 11** (texto compilado): software "destinado a prestar informações utilizadas para a tomada de decisões" diagnósticas ou terapêuticas é **classe II**, salvo se as decisões puderem causar "uma deterioração grave do estado de saúde de uma pessoa ou uma intervenção cirúrgica" (**classe III**) ou "a morte ou uma deterioração irreversível" (**classe IV**); monitoramento fisiológico = classe II (III se parâmetros vitais com perigo imediato); "Qualquer outro Software como Dispositivo Médico (SaMD) é classificado na classe I." Fonte: [RDC 751/2022 compilada](https://antigo.anvisa.gov.br/documents/10181/5672055/%281%29RDC_751_2022_COMP.pdf/4aef938f-dec2-42b2-8f06-5ec94abfbe31). Quando várias regras se aplicam, vale a mais rigorosa (art. 8º §6º); SaMD independente é classificado sozinho (art. 8º §4º) (mesma fonte).

- **Divergência de numeração [NÃO CONFIRMADO qual é a correta]:** a página em inglês da Anvisa diz "Rule 12" ([gov.br/anvisa/en](https://www.gov.br/anvisa/en/regulation-of-products/medical-devices)); o texto compilado que li diz Regra 11. O conteúdo é o mesmo; conferir o número no DOU antes de citar na petição.
- **Atenção ao P&R:** o Perguntas & Respostas da RDC 657 (v1, 01/09/2022) ainda usa a **numeração antiga da RDC 185/2001** (regra 10 = diagnóstico ativo; regra 12 = demais). Ex.: Q57 "classe II pela regra 10". [P&R RDC 657](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file)
- Regimes: classes I e II → **notificação** (art. 6º); III e IV → **registro** (art. 7º) ([RDC 751](https://antigo.anvisa.gov.br/documents/10181/5672055/%281%29RDC_751_2022_COMP.pdf/4aef938f-dec2-42b2-8f06-5ec94abfbe31)).

### 2.2 Precedentes do P&R da RDC 657 que decidem o caso

| P&R | O que diz | Relevância |
|---|---|---|
| Q34 | calculadora com "dados digitados pelo médico" que não envolve funções fisiológicas **não é SaMD**; "calculadora de Bólus é SaMD" | brecha estreita para a calculadora |
| Q67 | índice é SaMD "caso façam a determinação automática do prognóstico com base em informações médicas do paciente"; se o diagnóstico foi definido pelo médico sem ajuda do software, não é | **contra** a brecha: o ACR 2016 conclui a partir de respostas do paciente |
| Q57 | motor de regras baseado em diretriz para condições de atenção primária = **classe II**, notificação | análogo direto |
| Q59 | chatbot de triagem = classe I; "pode ser classificado em classe mais alta caso a avaliação informe diagnóstico (classe II ou III)" | LLM que sugere diagnóstico sobe |
| Q11 | software que **só registra** dor para prontuário não é SaMD; avaliação periódica de dor = classe I | base da versão "sem diagnóstico" |
| Q50 / Q111 | IA exige relatório de técnica, tamanho da base e histórico de treino; IA/ML não é SaMD "por taxatividade", decide a finalidade | requisitos da etapa 2 |
| Q104 | "A determinação precisa do enquadramento do software é feita mediante consulta de enquadramento" | por isso a consulta é passo 1 |

Fonte de toda a tabela: [P&R RDC 657/2022](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file). O P&R não é vinculante, mas é a leitura oficial da área técnica.

### 2.3 Um detalhe clínico que muda o desenho

O artigo do ACR 2016 (Wolfe et al., *Semin Arthritis Rheum* 46:319–329) diz: "The physician-based criteria are valid for individual patient diagnosis. The self-report version of the criteria is not valid for clinical diagnosis in individual patients but is valid for research studies." ([PDF do artigo](https://www.fai2r.org/wp-content/uploads/2018/11/Anx_tuto_fibromyalgie_FAI2R-wolfe2016.pdf)). Critérios: dor generalizada (≥4 de 5 regiões), sintomas ≥3 meses, WPI≥7 e SSS≥5 **ou** WPI 4–6 e SSS≥9, e "A diagnosis of fibromyalgia is valid irrespective of other diagnoses" ([mesma fonte](https://www.fai2r.org/wp-content/uploads/2018/11/Anx_tuto_fibromyalgie_FAI2R-wolfe2016.pdf); [resumo ACR](https://acrabstracts.org/?p=16415)).

**Consequência [interpretação]:** o questionário do paciente só pode ser **pré-preenchimento**; o médico tem que **confirmar item a item** (é isso que torna o resultado a versão "physician-based"). Isso é bom regulatoriamente (decisão do médico, Q34) **e** clinicamente obrigatório.

### 2.4 Tabela de classificação

| Função | Anvisa (RDC 751, Regra 11) | MDR europeu (Anexo VIII, Regra 11) | IMDRF SaMD (N12) |
|---|---|---|---|
| **Só registro** de questionários/diário, sem cálculo de critério | **não é SaMD** (Q11, Q44, Q69) | não é MDSW | fora |
| **(a) Calculadora ACR 2016** determinística, mostra a conta, médico confirma e assina | **SaMD classe II** provável (Q67 + Q57); brecha de não-SaMD (Q34) só se o software não concluir — **consulta de enquadramento** | **classe IIa** (padrão da Regra 11 para "decisions with diagnosis or therapeutic purposes") — [Johner](https://www.johner-institute.com/articles/regulatory-affairs/mdr-rule-11-software/), [MDCG 2019-11 via Sidley](https://www.sidley.com/-/media/publications/software-as-medical-device-new-european-commission-guidance.pdf%3Frev=af33bca628f34874b5a599274eec23de&sc_lang=zh-hans) | "drive clinical management" (ajuda ao diagnóstico) × **não grave → I** / grave → II |
| **(b) IA/LLM sugere diagnóstico** a partir do histórico | **classe II mínimo**; **III** se o erro puder causar deterioração grave (ex.: LLM aberto que sugere ou descarta diferenciais graves) — Q59, Q50 | **IIa**, **IIb** se puder causar deterioração grave | "treat or diagnose" × **não grave → II** / grave → III |

Matriz IMDRF (significância × situação): crítica IV/III/II, grave III/II/I, não grave II/I/I ([FDA — Global approach to SaMD](https://www.fda.gov/MedicalDevices/DigitalHealth/SoftwareasaMedicalDevice/ucm587925.htm)). "Não grave" = diagnóstico ou tratamento correto é importante, mas não crítico para a intervenção ([resumo IMDRF N12, Akin Gump](https://www.akingump.com/a/web/33075/aohVS/imdrf-releases-international-framework-for-regulating-device-sof.pdf)).

**Fibromialgia na matriz [interpretação]:** como condição em si, **não grave** (não ameaça a vida, não há intervenção urgente). Mas o risco do software não é a fibromialgia: é **atribuir à fibromialgia** uma dor que é outra doença (o próprio ACR 2016 lembra que o diagnóstico "does not exclude the presence of other clinically important illnesses"). Para a calculadora, com o médico examinando, **não grave** é defensável. Para o LLM que sugere diagnósticos, a análise de risco deve partir de **grave** — o que empurra para classe III no Brasil e IIb na UE.

---

## 3. Exclusões, dispensas e "calculadoras"

- **As exclusões estão no art. 1º §2º da RDC 657, não no art. 2º** (o art. 2º é de definições). Ficam fora: software de bem-estar; da lista de não regulados; de gestão administrativa e financeira; de dados demográficos/epidemiológicos sem finalidade clínica; embarcado em dispositivo já regulado. ([RDC 657 compilada](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3)). **Nenhuma cobre** uma calculadora de critério diagnóstico.
- **"Uso interno" (in house) é o art. 5º:** SaMD classe I/II desenvolvido **pelo próprio serviço de saúde**, de uso exclusivo dele, não precisa ser regularizado — exige registros de validação mantidos 10 anos (§3º) e "É proibida a comercialização ou doação do SaMD desenvolvido internamente" (§1º) ([RDC 657](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3)). O P&R limita aos "pacientes daquele estabelecimento" e a quem tem "subordinação administrativa e financeira" (Q2, Q43, Q63 — [P&R](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file)). **[interpretação]** Não serve ao oimpresso (empresa de software que fornece a terceiros); serviria a uma clínica que desenvolvesse para si.
- **Posição Anvisa sobre "calculadoras médicas":** não há guia próprio; o que existe é o P&R Q34/Q25/Q66/Q67 acima. Q25: app de cálculo de dose que reproduz bula = classe I ([P&R](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file)).

---

## 4. O que a notificação classe I/II exige

| Requisito | Exigido? | Fonte |
|---|---|---|
| **AFE** do fabricante de software | **Sim** — "A exigência de AFE é para toda empresa que produza dispositivos médicos inclusive SaMD" (Q97); obtida pela **RDC 16/2014** (não 16/2013) (Q89) | [P&R RDC 657](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file) |
| **Responsável técnico** | exigência da AFE (RDC 16/2014) **[NÃO CONFIRMADO no texto da RDC 16 — não abri]** | — |
| **Boas práticas de fabricação (RDC 665/2022)** | **Sim, mesmo classe I e II** (Q89); certificado (CBPF) só é exigido no ato para classe III/IV (Q102) | [P&R](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file) |
| **IEC 62304, IEC 62366-1, ISO 14971** | normas mínimas (art. 13); faltando declaração, justificar com ciclo de vida, usabilidade e gerenciamento de risco (art. 15) | [RDC 657](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3) |
| **ISO 13485** | não é citada como obrigatória na RDC 657; o SGQ exigido é o da RDC 665 **[interpretação]** | — |
| **Formulário + dossiê técnico** | formulário de petição de notificação de software (art. 10); dossiê técnico de notificação fica **com a empresa** (art. 11) | [RDC 657](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3) |
| **Rotulagem / instruções** | art. 7º: procedimentos de atualização, requisitos mínimos de hardware/software, princípio de funcionamento, alertas, interoperabilidade, cibersegurança; art. 8º: pode ficar dentro do software, com identificação de produto **e versão** | [RDC 657](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3) |
| **Requisitos essenciais** | a RDC 657 cita a RDC 546/2021 (art. 17); o manual atual da Anvisa já cita a **RDC 848/2024** como requisitos essenciais vigentes | [Manual GQUIP](https://www.gov.br/anvisa/pt-br/centraisdeconteudo/publicacoes/produtos-para-a-saude/manuais/manual-regularizacao-gquip) |
| **Avaliação clínica** | investigação clínica "só é requerida para SaMD inovadores" (Q125); exige evidência clínica do uso pretendido (Q124) | [P&R](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file) |
| **Tecnovigilância** | RDC 67/2009 (vigente) + RDC 551/2021; ambas "em processo de revisão" (webinar Anvisa 23/03/2026); RDC 657 art. 24 remete a monitoramento pós-mercado | [Webinar Anvisa 2026](https://www.gov.br/anvisa/pt-br/assuntos/educacaoepesquisa/webinar/monitoramento-e-fiscalizacao/arquivos/WebinarTerminologiaIMDRF23032026PerguntasRespostasfinalparaosite.pdf); [RDC 67/2009](https://www.legisweb.com.br/legislacao/?id=111582) |
| **Código de assunto** | 80272 "EQUIPAMENTO – Notificação de Software Médico Classe I ou II" | [Códigos de assunto](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2023/confira-a-documentacao-para-regularizar-dispositivos-medicos/codigos-de-assuntos-peticionamento.pdf) |
| **Taxa (TFVS)** | **Sim, há taxa**; é gerada GRU ao final do peticionamento (valor não informado aqui) | [Alteração de notificação](https://www.gov.br/anvisa/pt-br/setorregulado/regularizacao/produtos-para-saude/notificacao/alteracao-notificacao); [serviço gov.br](https://www.gov.br/pt-br/servicos/regularizar-dispositivo-medico-por-notificacao) |
| **Prazo** | gov.br estima "Até 30 dia(s) corrido(s)"; se depende de publicação no DOU ou análise prévia, a página não diz **[NÃO CONFIRMADO]** | [serviço gov.br](https://www.gov.br/pt-br/servicos/regularizar-dispositivo-medico-por-notificacao) |

**O gargalo real não é a notificação, é o que vem antes**: AFE + RT + SGQ RDC 665 + documentação IEC 62304/ISO 14971 da calculadora. É exatamente a ordem da ADR 0450 §3.

---

## 5. Como não travar — caminhos legais antes da notificação

| Caminho | Permitido? | O que exige | O que NÃO pode |
|---|---|---|---|
| **(d) Versão "sem diagnóstico"** (questionários, diário, linha do tempo para o médico; sem somar WPI/SSS, sem limiar, sem "atende/não atende") | **Sim, já** — registro para prontuário não é SaMD (Q11, Q44, Q69 do [P&R](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file)) | LGPD (dado de saúde) | mostrar escore, gráfico de dor periódico ao paciente (Q11 = classe I), conclusão diagnóstica; anunciar "diagnostica" (ADR 0437 §5) |
| **(e) Consulta de enquadramento** | **Sim** — art. 19 RDC 657 ([RDC 657](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3)); formulário próprio (Q104, Q128) | formulário de enquadramento de software; descrever a finalidade exatamente como será notificada | prazo de resposta **[NÃO CONFIRMADO]**; não é reunião de pré-submissão formal — **não achei rito de "pre-sub" para classe I/II [NÃO CONFIRMADO]** |
| **(a)+(b) Investigação clínica / pesquisa com a universidade** | **Sim** — investigação com dispositivo classe I ou II **não é submetida à Anvisa** (RDC 837/2023 art. 2º §1º IV), mas "devem ser conduzidas de acordo com as boas práticas clínicas" (§2º); DICD só para classe III/IV (art. 4º, art. 7º) | boas práticas clínicas + aprovação ética (CEP/Conep, Res. CNS 466/2012 — [CNS 466](https://conselho.saude.gov.br/resolucoes/2012/Reso466.pdf)) + TCLE; protocolo dizendo que o resultado do software **não** decide conduta fora do estudo | **cobrar** o participante ou vender o uso; uso fora do protocolo; eventos adversos do estudo sem ônus ao participante (art. 45); a vedação expressa de comercialização do art. 75 fala do produto **importado** para investigação — para software nacional a vedação vem da falta de notificação **[interpretação]**. Fonte: [RDC 837/2023](https://ses.sp.bvs.br/wp-content/uploads/2023/12/U_RS-MS-ANVISA-RDC-837_131223.pdf); [notícia Anvisa via Legismap](https://legismap.com.br/conteudos/artigos-e-noticias/noticias-anvisa-em-18-12-2023) |
| **(c) Uso interno em serviço próprio** | Só para **serviço de saúde** que desenvolve para os **seus** pacientes (art. 5º RDC 657) | validação documentada, guarda 10 anos | **comercializar ou doar** (art. 5º §1º); não cabe ao oimpresso como fornecedor **[interpretação]** |
| **(f) Sandbox regulatório da Anvisa** | Existe como modelo transversal ("ao término do período experimental... deverão seguir as vias formais de regularização") ([FAQ sandbox](https://www.gov.br/anvisa/pt-br/assuntos/regulamentacao/sandbox/perguntas-frequentes)); base: LC 182/2021 ([Machado Meyer](https://www.machadomeyer.com.br/pt/inteligencia-juridica/publicacoes-ij/life-sciences-e-saude/sandbox-regulatorio-entenda-tudo-sobre-a-proposta-da-anvisa)) | edital de chamamento específico | **não achei edital aberto para software/dispositivo [NÃO CONFIRMADO]**; a RDC que institui o modelo geral não foi localizada — a única RDC de sandbox achada é a de Cannabis ([voto Anvisa 2026](https://www.gov.br/anvisa/pt-br/composicao/diretoria-colegiada/reunioes-da-diretoria/votos/2026/rop-1.2026/2-6-dire3.pdf)) |
| Programa de dispositivos **inovadores** (Edital 5/2026) | **Não se aplica**: só classes III ou IV, doenças com risco à vida/debilitantes/irreversíveis, TRL≥5; não dá aprovação condicional | — | — ([Edital 5/2026](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2026/anvisa-lanca-novo-edital-para-avaliacao-regulatoria-de-dispositivos-medicos-inovadores/eital_de_chamamento_5_2026DIRE3INTEGRA.pdf/@@display-file/file)) |

**Regra que vale para todos:** "não é permitido comercializar ou disponibilizar software ou atualizações com regularização vencida ou cancelada" (RDC 657 art. 18) — e, por extensão, sem regularização **[interpretação]**. Liberar a calculadora a médicos pagantes antes da notificação **é** colocar dispositivo irregular no mercado.

---

## 6. IA — o que existe no Brasil

- **Não há guia Anvisa específico de IA em vigor.** A RDC 657 não menciona IA, ML ou dados de treino ([RDC 657](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3)). A Anvisa declarou que "A revisão da RDC 657 trará novos mecanismos regulatórios específicos para novas tecnologias de IA" ([apresentação Anvisa na Câmara, ago/2025](https://www2.camara.leg.br/atividade-legislativa/comissoes/comissoes-permanentes/cssf/apresentacoes-em-eventos/eventos-2025/05-08-2025-audiencia-publica-regulacao-da-inteligencia-artificial-no-setor-saude-beneficios-e-riscos-1/apresentacao-anvisa/view)); a revisão está na Agenda Regulatória 2026-2027 ([Emergo by UL](https://www.emergobyul.com/news/brazil-anvisa-announces-priorities-2026-2027-year)). Texto de consulta pública **[NÃO CONFIRMADO — não localizei]**.
- **O que se exige hoje** (P&R): relatório de IA com fontes, volume e histórico de treino (Q50, Q111); IA que **continua aprendendo** é tratada "como uma tecnologia inovadora" e precisa demonstrar código estável e protegido (Q115) ([P&R](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file)).
- **PCCP:** não há equivalente formal. Nos EUA, o PCCP (guia final de 04/12/2024) tem três partes — descrição da modificação, protocolo de modificação e avaliação de impacto — e permite implementar mudanças pré-aprovadas sem nova submissão ([Foley](https://www.foley.com/insights/publications/2025/01/fda-final-guidance-ai-device-software-predetermined-change-control-plan/); [Federal Register](https://www.govinfo.gov/content/pkg/FR-2024-12-04/html/2024-28361.htm)). Na UE, o AI Act art. 43(4) diz que mudanças "pre-determined by the provider at the moment of the initial conformity assessment" não constituem modificação substancial ([AI Act Service Desk](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-43)).
- **"Non-device CDS" do FDA no Brasil:** **não existe** exclusão equivalente na RDC 657 (as exclusões são só as do art. 1º §2º). O FDA exclui CDS que cumpra os quatro critérios do §520(o)(1)(E) do FD&C Act, guia revisado em jan/2026 ([FDA CDS guidance](https://www.fda.gov/regulatory-information/search-fda-guidance-documents/clinical-decision-support-software); [Covington](https://www.cov.com/en/news-and-insights/insights/2026/01/5-key-takeaways-from-fdas-revised-clinical-decision-support-cds-software-guidance)). O análogo brasileiro mais próximo é o **P&R Q34/Q67** (o médico define, o software só calcula/consulta) — leitura administrativa, não exclusão legal.

---

## 7. Resolução CFM 2.454/2026

Publicada no DOU de 27/02/2026; vigência após 180 dias (art. 23) — o CFM confirma início em **26/08/2026** ([texto CFM](https://sistemas.cfm.org.br/normas/arquivos/resolucoes/BR/2026/2454_2026.pdf); [CFM notícia](https://portal.cfm.org.br/noticias/regras-sobre-uso-da-ia-na-medicina-entram-em-vigor-no-dia-26-de-agosto)).

- **Direitos do médico (art. 3º):** usar IA como apoio; **recusar** sistemas "que não apresentem validação científica adequada" ou sem "certificação regulatória pertinente" (III); não seguir recomendação de forma automática (IV); proteção contra responsabilização por falha exclusiva da IA se o uso foi diligente (V); art. 19 = direito de não usar/desligar.
- **Deveres (art. 4º):** IA só como apoio, médico responsável final; usar só sistemas conformes às normas; **registrar no prontuário** o uso de IA como apoio (V).
- **Paciente (arts. 5º, 10, 11):** ser informado quando a IA for apoio relevante; vedado delegar à IA a comunicação de diagnóstico sem mediação humana (art. 5º §2º); pode **recusar** o uso de IA; intervenção experimental exige consentimento específico (art. 10, III).
- **Risco (arts. 12–13, Anexo II):** baixo / médio / alto (o art. 13 cita "inaceitável", sem critério no anexo). Médio = apoia decisão importante sem executá-la, médico pode detectar e corrigir erros. Alto = influencia diretamente decisões críticas ou executa ações automatizadas.
- **Instituições (arts. 12, 14):** avaliação preliminar de risco; governança (Anexo III); **Comissão de IA e Telemedicina** para quem tem sistemas próprios, sob o diretor técnico. Sem critério de porte.
- **Anvisa:** a resolução não cita a Anvisa, só "certificação regulatória pertinente".

Fonte de todos os itens: [Resolução CFM 2.454/2026](https://sistemas.cfm.org.br/normas/arquivos/resolucoes/BR/2026/2454_2026.pdf).

**Como o módulo deve se apresentar [interpretação]:** (1) ficha pública com finalidade, limitações, base de validação e número de notificação Anvisa — é o que permite ao médico não exercer o direito de recusa do art. 3º, III; (2) botão "não usar o apoio neste paciente"; (3) registro automático no prontuário de que houve apoio, qual versão e o que o médico decidiu (art. 4º, V); (4) texto ao paciente + campo de recusa (art. 5º); (5) resultado nunca enviado ao paciente sem o médico (art. 5º §2º); (6) entregar à clínica cliente um modelo de **avaliação preliminar de risco** (provável "médio" para a etapa LLM; a calculadora determinística provavelmente nem é "IA" no sentido da resolução **[NÃO CONFIRMADO — a definição de IA do art. 2º não foi conferida]**).

---

## 8. Lei 15.176/2025 e avaliação biopsicossocial

A lei incluiu o art. 1º-C na Lei 14.705/2023: a equiparação da pessoa com fibromialgia à pessoa com deficiência "fica condicionada à realização de avaliação biopsicossocial por equipe multiprofissional e interdisciplinar" nos termos do art. 2º da Lei 13.146/2015; vigência 180 dias após 24/07/2025 ([Planalto](https://planalto.gov.br/ccivil_03/_ato2023-2026/2025/Lei/L15176.htm); [Lei 14.705 atualizada](https://www2.camara.leg.br/legin/fed/lei/2023/lei-14705-25-outubro-2023-794853-normaatualizada-pl.pdf)). A Agência Câmara registra que essa avaliação "ainda não é regulamentada no Brasil" ([Agência Câmara](https://www.camara.leg.br/noticias/1183213-nova-lei-reconhece-fibromialgia-como-deficiencia-para-efeitos-legais/)).

**Pode apoiar o laudo? [interpretação]** Sim, como **organizador de evidências** (histórico de questionários, funcionalidade, barreiras relatadas) para a equipe multiprofissional. A avaliação de deficiência não é finalidade médica de diagnóstico/tratamento de doença, então essa parte, sozinha, tende a **não** ser SaMD — mas **não muda a classe** da calculadora diagnóstica, e o módulo **não pode** emitir conclusão de "deficiência": a lei exige equipe. Confirmar na consulta de enquadramento.

---

## 9. Alterações sem nova validação (requisito de [W], 18:26)

### 9.1 O que a norma manda

**RDC 751/2022** ([compilada](https://antigo.anvisa.gov.br/documents/10181/5672055/%281%29RDC_751_2022_COMP.pdf/4aef938f-dec2-42b2-8f06-5ec94abfbe31)):
- Art. 16: três tipos — **aprovação requerida**, **implementação imediata**, **não reportável**; definições no art. 4º, V–VII.
- **Art. 16 §2º — não reportáveis:** alterações que não mudam o projeto do dispositivo, **correções de bug de software**, alterações não técnicas (**imagens, layout, texto**) e dados de contato/site. Não precisam de petição.
- **Art. 16 §4º:** para **classes I e II**, toda alteração reportável segue **implementação imediata** — ou seja, **nunca há aprovação prévia** em classe I/II.
- Art. 22 (redação da RDC 777/2023): implementação imediata é publicada sem análise documental prévia; art. 23: a Anvisa pode revisar depois e suspender se inconsistente.
- Art. 17: os assuntos de petição estão na **IN 74/2020** ([citada na RDC 777](https://ses.sp.bvs.br/wp-content/uploads/2023/03/U_RS-MS-ANVISA-RDC-777_010323.pdf)).

**RDC 657/2022 art. 16** ([compilada](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3)): exige petição (I) novas funcionalidades ou indicações clínicas; (II) alterações que afetem **significativamente** funções clínicas, segurança ou desempenho; (III) mudança de identidade visual que impeça reconhecer o software. **Parágrafo único:** dispensa petição para manutenção — correções de erro, revisões de programação, ajustes de segurança da informação — que não afetem indicações, eficácia ou segurança.

**Assunto de petição específico:** 80271 "Alteração de notificação de Software Médico classe I ou II – Implementação imediata – novas indicações e funcionalidades ou alteração da identidade visual do software" ([códigos de assunto](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2023/confira-a-documentacao-para-regularizar-dispositivos-medicos/codigos-de-assuntos-peticionamento.pdf)).

**P&R:** mudança de algoritmo sem mudança visual que acrescente função ou afete desempenho clínico exige petição de alteração (Q115); versões futuras são informadas em petição de alteração no processo existente (Q116) ([P&R](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file)). **[interpretação]** Q116 vale para versão que contenha alteração reportável; o parágrafo único do art. 16 continua dispensando a de manutenção.

| Tipo de mudança | Regime | O que fazer |
|---|---|---|
| Correção de bug, segurança da informação, refatoração, performance (tempo de resposta) sem efeito clínico | **não reportável** (RDC 751 art. 16 §2º; RDC 657 art. 16 p.ú.) | registro interno: controle de mudanças RDC 665 + IEC 62304 (manutenção) + revisão de risco ISO 14971 |
| Layout, textos, imagens, cores, ordem de telas (sem perder a identidade) | **não reportável** | idem + revisão de usabilidade IEC 62366-1 se mexer em fluxo crítico |
| Atualizar instruções de uso (sem mudar indicação) | depende — a Anvisa trata carregamento de instruções na RDC 431/2020 **[NÃO CONFIRMADO o regime exato]** ([webinar 24/01/2022](https://www.gov.br/anvisa/pt-br/assuntos/educacaoepesquisa/webinar/produtos/arquivos/perguntas-e-respostas-24-01-2022.pdf)) | conferir com a consultoria |
| Nova função clínica, nova indicação, mudança significativa de desempenho clínico, nova identidade visual | **implementação imediata** (classe I/II), assunto 80271 + taxa | protocolar; vale a partir do protocolo/publicação |
| Mudança que **sobe a classe** (II→III) | vira **registro** (art. 7º), com aprovação prévia | novo processo |

### 9.2 Existe PCCP ou "mudança significativa" no Brasil?

- **PCCP:** **não** há mecanismo formal na RDC 751 nem na RDC 657 (não mencionam IA) — [RDC 657](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3). A revisão em curso promete mecanismos para IA ([Câmara/Anvisa 2025](https://www2.camara.leg.br/atividade-legislativa/comissoes/comissoes-permanentes/cssf/apresentacoes-em-eventos/eventos-2025/05-08-2025-audiencia-publica-regulacao-da-inteligencia-artificial-no-setor-saude-beneficios-e-riscos-1/apresentacao-anvisa/view)).
- **"Mudança significativa":** o Brasil tem a lógica próxima no **art. 16, II da RDC 657** ("afetem significativamente funções clínicas, segurança ou desempenho"). A UE tem o MDCG 2020-3, com fluxogramas para julgar mudança significativa de projeto/finalidade, inclusive de software ([MDCG 2020-3](https://ec.europa.eu/docsroom/documents/40301/attachments/1/translations/en/renditions/native)).
- **Vantagem brasileira para classe I/II [interpretação]:** como não há aprovação prévia, a pergunta prática não é "preciso revalidar?" e sim "preciso protocolar e pagar taxa?". O custo de errar é fiscalização posterior (art. 23 RDC 751), não bloqueio.

### 9.3 Como redigir a notificação para ajustes não virarem "alteração relevante"

**[interpretação — validar com a consultoria antes de protocolar]**

1. **Uso pretendido estreito e estável**, sem citar tela, texto nem tecnologia: *"Software que calcula, a partir de respostas a questionários e da confirmação item a item pelo médico, os escores WPI e SSS e a verificação dos critérios ACR 2016 para fibromialgia em adultos, exibindo o cálculo completo. Não emite diagnóstico; a decisão diagnóstica é exclusiva do médico."*
2. **Nomeie o algoritmo pelo critério publicado com versão fixa** ("ACR 2016, Wolfe et al. 2016") — implementar o mesmo critério de outro jeito, com o mesmo resultado nos casos de verificação, não muda função clínica.
3. **Defina o envelope de desempenho no dossiê técnico** (que fica com a empresa, art. 11): suíte de casos de verificação com resultado esperado; qualquer versão que passe 100% da suíte e não mude entradas/saídas clínicas é **manutenção** (art. 16 p.ú.). Mudança que altere resultado em caso da suíte = significativa → petição.
4. **Descreva a interface por função, não por forma** ("tela de revisão item a item com assinatura do médico"), e diga nas instruções que **a interface pode ser atualizada sem alterar a função** — fica coberto por "layout, texto, imagens" do art. 16 §2º RDC 751.
5. **Versionamento** (art. 8º RDC 657 exige identificação de produto e versão): `MAJOR` = alteração reportável (petição 80271); `MINOR/PATCH` = não reportável. O procedimento de controle de mudanças da RDC 665 classifica cada release **antes** do deploy e guarda o registro.
6. **Desempenho computacional** (velocidade, infraestrutura, hospedagem) declarado como requisito mínimo genérico (art. 7º, II), não como especificação fixa.
7. **Separar produtos:** calculadora (notificação A) e IA/LLM (notificação B). Mudar a IA nunca toca a calculadora — mesma lógica da ADR 0450 §2 (componente clínico separado do ERP).

### 9.4 O que obrigatoriamente reabre

- Mudar o **uso pretendido** ou a **população** (ex.: crianças) ou acrescentar **outra doença** (lupus, artrite) → nova indicação (RDC 657 art. 16, I).
- Passar a **sugerir diagnóstico por IA/LLM** → nova funcionalidade (art. 16, I) **e** provável mudança de classe (Regra 11; Q59 do P&R) → possivelmente **registro classe III**. Recomendado: produto separado.
- Trocar o critério (ex.: ACR 2010/2011, nova revisão do ACR) ou mudar limiares → altera função clínica (art. 16, II; Q115).
- Passar a mostrar o resultado **ao paciente** ou a decidir sem confirmação do médico → muda a finalidade e o risco (Q11, Q34).
- IA que **aprende em produção** → tratada como tecnologia inovadora (Q115).
- Identidade visual irreconhecível (art. 16, III).

---

## 10. Cronograma recomendado

| Fase | Quando | O quê | Gera valor? |
|---|---|---|---|
| **F0 — linha de base legal** | já | versão **sem diagnóstico** (questionários ACR como formulário, diário, resumo para o médico — sem somas, limiares nem conclusão); consultoria regulatória; **consulta de enquadramento** (art. 19 RDC 657) com o texto de uso pretendido da §9.3 | **sim**: produto comercializável, não-SaMD |
| **F1 — pesquisa** | paralelo a F2 | protocolo com a universidade: calculadora ACR 2016 em uso **de pesquisa**, CEP + BPC (RDC 837 art. 2º §2º); evidência clínica para o dossiê; gratuito ao participante | evidência, publicação, reputação; **não** receita do produto |
| **F2 — base regulatória** | após resposta da consulta | definir CNPJ peticionante; AFE (RDC 16/2014) + RT; SGQ RDC 665 (controle de projeto e mudanças, reclamações, tecnovigilância); documentação IEC 62304 / ISO 14971 / IEC 62366-1 da calculadora | não |
| **F3 — notificação classe II da calculadora** | após F2 | petição 80272 + TFVS; prazo estimado gov.br até 30 dias | **sim**: calculadora comercializável |
| **F4 — IA/LLM** | após revisão da RDC 657 ou com consultoria | pesquisa sob CEP (se classe II, sem submissão à Anvisa; se III, DICD — RDC 837 art. 4º); relatório de IA (Q50/Q111); modelo congelado; **notificação/registro separado**; conformidade CFM 2.454 nas clínicas | sim, depois |

---

## 11. Riscos

1. **Brecha Q34 é tentadora e frágil**: chamar a calculadora de "não-SaMD" sem a consulta de enquadramento expõe a empresa a apreensão/suspensão (RDC 657 art. 23). Não lançar com base nela.
2. **Pesquisa como fachada de venda**: cobrar, oferecer a clientes pagantes ou anunciar a calculadora durante a fase de pesquisa descaracteriza a investigação e vira comercialização irregular.
3. **Autorrelato usado como diagnóstico**: o ACR 2016 diz que a versão autorrelatada não vale para diagnóstico individual — sem confirmação item a item pelo médico, o produto fica clinicamente errado e regulatoriamente pior.
4. **LLM sobe de classe**: sugestão aberta de diagnóstico tende a classe III (registro, análise prévia, CBPF). Planejar como produto distinto.
5. **Mudança regulatória**: revisão da RDC 657 e das normas de tecnovigilância (RDC 67/2009, 551/2021) em curso em 2026 — o desenho precisa ser revisto quando publicadas.
6. **CFM**: médicos podem recusar sistema sem "certificação regulatória pertinente" (art. 3º, III) — antes da notificação, a adoção comercial é baixa de qualquer forma.
7. **LGPD**: dado de saúde é dado sensível (Lei 13.709/2018, art. 11 — [Planalto](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709.htm)); vale para todas as fases, inclusive a versão sem diagnóstico.

---

## 12. Fontes

- RDC 751/2022 compilada — https://antigo.anvisa.gov.br/documents/10181/5672055/%281%29RDC_751_2022_COMP.pdf/4aef938f-dec2-42b2-8f06-5ec94abfbe31
- RDC 657/2022 compilada — https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3
- P&R RDC 657/2022 (v1, 01/09/2022) — https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file
- Anvisa, Medical devices (EN) — https://www.gov.br/anvisa/en/regulation-of-products/medical-devices
- RDC 837/2023 — https://ses.sp.bvs.br/wp-content/uploads/2023/12/U_RS-MS-ANVISA-RDC-837_131223.pdf
- Notícia RDC 837 — https://legismap.com.br/conteudos/artigos-e-noticias/noticias-anvisa-em-18-12-2023
- Códigos de assunto de peticionamento — https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2023/confira-a-documentacao-para-regularizar-dispositivos-medicos/codigos-de-assuntos-peticionamento.pdf
- Alteração de notificação (TFVS/GRU) — https://www.gov.br/anvisa/pt-br/setorregulado/regularizacao/produtos-para-saude/notificacao/alteracao-notificacao
- Serviço gov.br notificação — https://www.gov.br/pt-br/servicos/regularizar-dispositivo-medico-por-notificacao
- RDC 777/2023 (cita IN 74/2020) — https://ses.sp.bvs.br/wp-content/uploads/2023/03/U_RS-MS-ANVISA-RDC-777_010323.pdf
- Manual GQUIP (equipamento e SaMD) — https://www.gov.br/anvisa/pt-br/centraisdeconteudo/publicacoes/produtos-para-a-saude/manuais/manual-regularizacao-gquip
- Webinar tecnovigilância 23/03/2026 — https://www.gov.br/anvisa/pt-br/assuntos/educacaoepesquisa/webinar/monitoramento-e-fiscalizacao/arquivos/WebinarTerminologiaIMDRF23032026PerguntasRespostasfinalparaosite.pdf
- RDC 67/2009 — https://www.legisweb.com.br/legislacao/?id=111582
- Sandbox Anvisa FAQ — https://www.gov.br/anvisa/pt-br/assuntos/regulamentacao/sandbox/perguntas-frequentes
- Edital 5/2026 dispositivos inovadores — https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2026/anvisa-lanca-novo-edital-para-avaliacao-regulatoria-de-dispositivos-medicos-inovadores/eital_de_chamamento_5_2026DIRE3INTEGRA.pdf/@@display-file/file
- Apresentação Anvisa na Câmara (IA, 2025) — https://www2.camara.leg.br/atividade-legislativa/comissoes/comissoes-permanentes/cssf/apresentacoes-em-eventos/eventos-2025/05-08-2025-audiencia-publica-regulacao-da-inteligencia-artificial-no-setor-saude-beneficios-e-riscos-1/apresentacao-anvisa/view
- Agenda 2026-2027 (Emergo) — https://www.emergobyul.com/news/brazil-anvisa-announces-priorities-2026-2027-year
- Resolução CFM 2.454/2026 — https://sistemas.cfm.org.br/normas/arquivos/resolucoes/BR/2026/2454_2026.pdf
- CFM, vigência 26/08 — https://portal.cfm.org.br/noticias/regras-sobre-uso-da-ia-na-medicina-entram-em-vigor-no-dia-26-de-agosto
- Lei 15.176/2025 — https://planalto.gov.br/ccivil_03/_ato2023-2026/2025/Lei/L15176.htm
- Lei 14.705/2023 atualizada — https://www2.camara.leg.br/legin/fed/lei/2023/lei-14705-25-outubro-2023-794853-normaatualizada-pl.pdf
- Agência Câmara sobre Lei 15.176 — https://www.camara.leg.br/noticias/1183213-nova-lei-reconhece-fibromialgia-como-deficiencia-para-efeitos-legais/
- Wolfe et al. 2016 (ACR 2016) — https://www.fai2r.org/wp-content/uploads/2018/11/Anx_tuto_fibromyalgie_FAI2R-wolfe2016.pdf ; https://acrabstracts.org/?p=16415
- IMDRF matriz (FDA) — https://www.fda.gov/MedicalDevices/DigitalHealth/SoftwareasaMedicalDevice/ucm587925.htm
- IMDRF N12 resumo — https://www.akingump.com/a/web/33075/aohVS/imdrf-releases-international-framework-for-regulating-device-sof.pdf
- MDR Regra 11 — https://www.johner-institute.com/articles/regulatory-affairs/mdr-rule-11-software/ ; MDCG 2019-11 (Sidley) — https://www.sidley.com/-/media/publications/software-as-medical-device-new-european-commission-guidance.pdf%3Frev=af33bca628f34874b5a599274eec23de&sc_lang=zh-hans
- MDCG 2020-3 — https://ec.europa.eu/docsroom/documents/40301/attachments/1/translations/en/renditions/native
- FDA PCCP final 2024 — https://www.foley.com/insights/publications/2025/01/fda-final-guidance-ai-device-software-predetermined-change-control-plan/ ; https://www.govinfo.gov/content/pkg/FR-2024-12-04/html/2024-28361.htm
- FDA CDS 2026 — https://www.fda.gov/regulatory-information/search-fda-guidance-documents/clinical-decision-support-software ; https://www.cov.com/en/news-and-insights/insights/2026/01/5-key-takeaways-from-fdas-revised-clinical-decision-support-cds-software-guidance
- AI Act art. 43 — https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-43
- Res. CNS 466/2012 — https://conselho.saude.gov.br/resolucoes/2012/Reso466.pdf
- LGPD — https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709.htm

**Lacunas declaradas:** não abri o texto da RDC 16/2014 (RT), da RDC 665/2022, da IN 74/2020, nem a definição de IA do art. 2º da CFM 2.454; não localizei prazo da consulta de enquadramento, rito de pré-submissão para classe I/II, RDC do sandbox geral, nem se notificação tem prazo de validade. Res. CNS 466/2012 e LGPD citadas pela URL oficial sem nova leitura nesta sessão.
