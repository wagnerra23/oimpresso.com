---
slug: 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
number: 458
title: "Módulo de apoio ao diagnóstico de fibromialgia: dispositivo médico separado, com núcleo regulado mínimo, modos desligado/pesquisa/produção e envelope de mudanças que dispensa nova validação a cada ajuste"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-11-28"
module: null
quarter: 2026-Q4
tags: [fibromialgia, diagnostico, anvisa, samd, rdc-657, rdc-751, iec-62304, iso-14971, cfm-2454, fisio, pesquisa, ia]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0450-fisio-notificar-componente-clinico-classe-ii-anvisa
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "a Anvisa responder a consulta de enquadramento (pergunta 6 do pedido de integração)"
  - "a Anvisa publicar a revisão da RDC 657/2022 com regras para inteligência artificial"
  - "o ACR ou a SBR publicar novo critério diagnóstico de fibromialgia"
  - "o estudo de validação terminar com sensibilidade ou especificidade abaixo do previsto no plano"
  - "[W] decidir mostrar ao médico a sugestão da IA (etapa 2)"
---

# ADR 0458 — Módulo de apoio ao diagnóstico de fibromialgia

> **Status `aceito`.** Pedido de [W] em 2026-11-28, textual: *"Quero use bastante recurso para
> fundamentar e ajustar as decisões a essa. Considero ela minha peça central do projeto. Preste atenção
> nos detalhes fundamente para que o projeto tenha isso e não trave enquanto está validando na Anvisa"* e
> *"Faça de forma que o módulo não precise ser revalidado novamente caso precise de ajuste"*. Fundamentada
> em quatro pesquisas do mesmo dia (Referências) e corrigida após revisão adversarial. Aceita por [W] em
> 2026-11-28, textual: *"aceito a 0458"*. O merge é o ato.

## Contexto

A plataforma da ADR 0457 registra, organiza e transfere dados do paciente sem interpretar nada. [W] quer
uma peça a mais, central: **ajudar o médico a diagnosticar a fibromialgia**, com o médico conferindo e
decidindo no login dele.

O que as pesquisas mediram:

1. **É dispositivo médico.** Software que determina automaticamente um resultado a partir de dados do
   paciente é SaMD (P&R da RDC 657/2022, Q67); motor de regras baseado em diretriz é classe II (Q57). A
   regra de software do Anexo I da RDC 751/2022 põe em classe II o software que dá informação para decisão
   diagnóstica (Regra 11 no texto compilado; a página em inglês da Anvisa numera 12 — conferir no DOU antes
   de citar em petição). Classe II é **notificação** (art. 6º), sem análise prévia de mérito; classe III e IV é registro
   (art. 7º). Uma decisão diagnóstica errada que possa causar deterioração grave sobe para classe III.
2. **A conferência do médico não muda isso.** O CFM (Resolução 2.454/2026) permite IA como apoio e exige
   que a decisão e a comunicação do diagnóstico sejam do médico. A Anvisa regula o produto, não a conduta:
   são duas camadas independentes.
3. **Não pode ser vendido antes da notificação.** A venda de dispositivo médico não regularizado é vedada
   pela Lei 6.360/1976 e é infração sanitária pela Lei 6.437/1977 (a consultoria confirma os artigos); a RDC
   657 art. 18, que veda disponibilizar software com regularização vencida ou cancelada, reforça. A dispensa de uso interno (art. 5º) só vale para o serviço de saúde que desenvolve para os
   próprios pacientes, e proíbe comercializar ou doar — não serve ao oimpresso.
4. **Pode ser usado em pesquisa antes.** Investigação clínica com dispositivo classe I ou II não é
   submetida à Anvisa (RDC 837/2023, art. 2º §1º IV); exige boas práticas clínicas e aprovação do CEP.
5. **Ajuste não precisa de nova validação, se o produto for desenhado para isso.** Em classe I e II toda
   alteração reportável segue implementação imediata, sem aprovação prévia (RDC 751 art. 16 §4º; art. 22),
   salvo a que suba a classe (II→III), que vira registro com análise prévia. A Anvisa pode revisar depois e
   suspender (art. 23). Correção de bug, layout, texto e imagens não são
   reportáveis (art. 16 §2º); manutenção e segurança da informação dispensam petição (RDC 657 art. 16,
   parágrafo único) — desde que não afetem indicações, eficácia ou segurança. As não reportáveis ficam
   registradas no sistema de qualidade (RDC 751 art. 16 §3º). Só exigem petição, de implementação imediata (assunto 80271), nova função, nova
   indicação e mudança significativa de desempenho clínico ou de identidade visual. Não há no Brasil plano
   de mudanças pré-aprovado como o PCCP do FDA.
6. **O critério certo é o ACR 2016 na versão do médico.** O artigo original (Wolfe et al. 2016, *Semin
   Arthritis Rheum* 46:319) diz que a versão de autorrelato **não vale para diagnóstico individual**, só
   para pesquisa. Validação independente com 732 pacientes: sensibilidade 78%, especificidade 90,5%
   (Salaffi 2020). Limites conhecidos: no critério modificado de 2011 por autorrelato, 21,1% dos pacientes com
   artrite reumatoide e 36,7% dos com lúpus o preenchem (Wolfe 2011), e não há número equivalente medido
   para o ACR 2016; a concordância com o médico é moderada a fraca, menor na atenção primária. A
   SBR (Heymann 2017) diz que fibromialgia não é diagnóstico de exclusão, mas os diferenciais devem ser
   considerados.
7. **Não encontramos, nas buscas de 2026-11-28, IA de diagnóstico de fibromialgia aprovada por
   regulador.** Só há estudos de prova de conceito. Um diagnóstico sugerido por LLM tende a classe III (P&R Q59), com registro e análise prévia.
8. **O Fisio já calcula o critério.** `Modules/Fisio/Services/Questionarios/PontuacaoQuestionario.php`
   calcula WPI, SSS e o resultado; `Questionarios.tsx` mostra "Critérios ACR 2016: sim/não" como
   "informação, não diagnóstico" (UC-FPS-41). Está **desligado em produção** (`fisio.instrumentos_liberados`
   vazio fora de local, staging e testes). Pelo Q67, mostrar esse resultado já é SaMD.

## Decisão

1. **D1 — Módulo próprio, peça central da plataforma.** Nasce o módulo **Apoio ao diagnóstico de
   fibromialgia** (nome técnico `DiagnosticoFibro`), com pacote de superadmin próprio. É um SaMD com
   **notificação própria**, separada do componente clínico do Fisio (ADR 0450) e da IA da etapa 2 (D10).
   Isso emenda a ADR 0450 D2 ("uma notificação só") e a ADR 0457 D7 ("entra no componente clínico notificado
   tudo o que interpretar dado clínico"): passa a haver uma notificação para o componente clínico do Fisio e
   outra para este módulo, com o mesmo sistema de qualidade. O
   resto da plataforma da ADR 0457 continua fora do escopo regulado.

2. **D2 — Uso pretendido fixo**, que é a frase que vai à Anvisa e não muda com ajustes:
   > *Software que, a partir de respostas a questionários e da confirmação item a item pelo médico, calcula
   > o índice de dor generalizada (WPI), a escala de gravidade dos sintomas (SSS) e a verificação dos
   > critérios do American College of Rheumatology 2016 (Wolfe et al., 2016) para fibromialgia em adultos,
   > exibindo o cálculo completo. Não emite diagnóstico; a decisão diagnóstica é exclusiva do médico.*

   Regras que decorrem dela:
   - o questionário do paciente só **pré-preenche**; o médico confirma ou corrige cada item;
   - o médico registra se considerou os diagnósticos diferenciais (artrite reumatoide, lúpus,
     hipotireoidismo e outros) antes de assinar;
   - nada vai ao prontuário nem ao paciente sem a assinatura do médico;
   - a tela mostra os limites do critério (D9) e a versão do cálculo;
   - texto do produto e do marketing: "apoio à verificação dos critérios do ACR 2016; a decisão é do
     médico". Proibido "diagnostica", "detecta fibromialgia" ou equivalente.

3. **D3 — Núcleo regulado mínimo.** O dispositivo é só o que precisa ser:
   - `Modules/DiagnosticoFibro/Core/`: PHP puro, sem acesso a banco nem a sessão, com contrato de entrada e
     saída versionado (respostas confirmadas → WPI, SSS, regiões, duração, critério atendido);
   - um componente de exibição único (`Resources/js/Regulado/`), que mostra a conta inteira;
   - um teste de arquitetura impede que qualquer outro código chame o núcleo fora do adaptador do módulo;
   - o componente regulado congela suas dependências visuais (tokens e componentes do design system que
     importa, em versão fixa); mudança nessas dependências passa pelo gate do D5 como se fosse do núcleo.

   Ficam fora, e mudam livremente: telas de navegação, integrações, relatórios, Fisio, Núcleo do paciente,
   ERP. Isso materializa a lógica da ADR 0450 §2 (mudança fora do componente não dispara petição).

4. **D4 — Três modos por empresa, para não travar.** Guardados com a versão do algoritmo; o sistema recusa
   se faltar condição.

   | Modo | Quando | Exige | Proibido |
   | --- | --- | --- | --- |
   | Desligado | padrão | — | — |
   | Pesquisa | antes da notificação | estudo com número do parecer do CEP, protocolo, faixa "USO INVESTIGACIONAL" em toda tela e no PDF | cobrar, anunciar, usar fora do protocolo |
   | Produção | depois da notificação | versão liberada no sistema de qualidade e número da notificação na Anvisa | versão não liberada |

   Em modo pesquisa o módulo não entra em nenhum plano cobrado; o uso é por contrato de centro de pesquisa.

   Enquanto a Anvisa analisa, o projeto gera valor por três frentes: a plataforma da ADR 0457 sem
   diagnóstico (vendável já); o módulo em modo pesquisa, que produz a evidência clínica; e a documentação do
   sistema de qualidade, que avança junto com o código.

5. **D5 — Envelope de mudanças: ajuste sem nova validação.** Toda mudança no módulo é classificada antes do
   deploy:

   | Tipo | Exemplos | Regime | O que exige |
   | --- | --- | --- | --- |
   | T0 — fora do núcleo | tela de navegação, relatório, integração | não é o dispositivo | CI normal |
   | T1 — manutenção do núcleo | correção de defeito, segurança, desempenho computacional, refatoração | não reportável (RDC 751 art. 16 §2º; RDC 657 art. 16 p.ú.) | suíte de casos de referência com saída idêntica + registro de mudança |
   | T2 — forma da exibição | layout, textos, cores, ordem, sem perder identidade | não reportável | o anterior; se tocar o fluxo de confirmação, nova validação de usabilidade (IEC 62366-1, somativa) |
   | T3 — mudança clínica | novo item, outro critério, novo limiar, nova saída; mudança da alegação de desempenho nas instruções de uso | reportável: petição 80271 de implementação imediata (a consultoria classifica a mudança de alegação) | nova versão MAJOR, verificação e validação, petição antes de liberar |
   | T4 — mudança de finalidade | ver D6 | nova notificação ou registro | nova avaliação completa |

   Mecânica:
   - **Suíte de casos de referência congelada** (`DfibCasosReferenciaTest`): casos com resultado esperado,
     tirados do artigo do ACR 2016 e do estudo de validação. Saída idêntica em todos indica ausência de
     mudança clínica. Saída diferente em algum caso abre análise: é T1 se restaura o comportamento
     especificado (defeito, com o caso corrigido e justificado no registro de mudança); é T3 se muda
     critério, limiar ou saída especificada. A suíte só prova ausência de mudança nos casos que exercita: a
     cobertura dela faz parte do envelope e é revista a cada versão.
   - **Versão semântica do núcleo:** MAJOR = reportável; MINOR e PATCH = não reportáveis.
   - **Registro de mudança** em `memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-NNNN.md`, com
     tipo, justificativa, resultado da suíte e revisão de risco.
   - **Gate de CI** (`dfib-dispositivo-gate`) classifica todo PR: tocou o núcleo, exige suíte verde e
     registro de mudança. Nasce advisory e vira required por decisão de [W] depois de morder.
   - **Notificação redigida por função, não por forma:** descreve "tela de revisão item a item com
     assinatura do médico", não a tela; declara que a interface pode mudar sem alterar a função;
     infraestrutura como requisito mínimo genérico.

   Ressalva: sem PCCP no Brasil, este envelope é controle interno do sistema de qualidade. A consultoria
   regulatória revisa a classificação antes da notificação, sabendo que a Anvisa não confirma nada antes:
   ela pode revisar a qualquer tempo e suspender (RDC 751 art. 23).

6. **D6 — O que sempre reabre.** Mudar o uso pretendido ou a população (por exemplo, crianças); acrescentar
   outra doença; trocar o critério (outra versão do ACR, AAPT) ou os limiares; mostrar o resultado ao
   paciente; decidir sem a confirmação do médico; usar IA para sugerir diagnóstico (D10); IA que aprende em
   produção.

7. **D7 — O cálculo do Fisio migra para o módulo.** O veredito "Critérios ACR 2016: sim/não" do Fisio
   (UC-FPS-41) é SaMD pelo Q67. Ele **não liga em produção** no Fisio. O cálculo passa a morar no núcleo do
   módulo; o Fisio fica, em produção, só com o registro das respostas, sem soma, sem limiar e sem
   conclusão. Isto emenda a tabela da ADR 0437 §5 (nova linha: "verificação de critério diagnóstico a
   partir de respostas → SaMD classe II → só no módulo da ADR 0458") e o UC-FPS-41, no mesmo PR que fizer a
   migração.

8. **D8 — Registro auditável.** Tabelas que só aceitam inclusão guardam, a cada uso: hash da entrada,
   saída, versão do núcleo, commit do git, decisão do médico e, quando ele discordar, o motivo obrigatório.
   As discordâncias alimentam a vigilância pós-mercado (tecnovigilância, RDC 67/2009). Multi-tenant
   conforme a ADR 0093.

   Dados: para a tecnovigilância, o oimpresso usa o dado como fabricante, com a base legal que a
   consultoria definir. Usar dado do estudo no produto (por exemplo, para validar a IA) exige termo de
   consentimento que preveja esse uso, acordo com a controladora (ADR 0457 D4) e dado sem identificação.
   Usar no próximo estudo exige novo parecer do CEP.

9. **D9 — Validação clínica.** Estudo de acurácia diagnóstica pelo STARD 2015: cerca de 200 pacientes
   consecutivos com dor crônica difusa, com e sem fibromialgia, comparados com reumatologista que não vê o
   resultado do sistema. Controladora dos dados: a universidade parceira (ADR 0457 D4), no mesmo programa de
   pesquisa da onda 4. O oimpresso, como fabricante, responde pelo dispositivo em investigação (brochura do
   investigador, análise de risco, controle de versão), conforme as boas práticas clínicas (ISO 14155). Ter reumatologista na equipe é condição; se a parceira não tiver, entra um segundo parceiro
   clínico. A tela e as instruções de uso mostram os limites medidos (D2), atualizados pelo estudo.

10. **D10 — IA na etapa 2, separada.** Produto com notificação ou registro próprio, que não toca o núcleo
    da etapa 1. Ordem: consulta de enquadramento da IA; depois **modo sombra** (roda, registra, não aparece ao
    médico) sobre os casos do estudo, com conjunto de validação congelado e modelo sem aprendizado em
    produção. Se a IA for classe III, o estudo em sombra segue a RDC 837/2023 com dossiê de investigação
    (DICD) na Anvisa, além do CEP; a dispensa do art. 2º §1º IV vale só para classe I e II. Mostrar a sugestão ao
    médico é decisão de [W] e reabre a avaliação (D6), com a documentação de IA que a Anvisa pede (técnica,
    base de dados, histórico de treino — P&R Q50 e Q111) e as regras da CFM 2.454.

11. **D11 — Base regulatória compartilhada com a ADR 0450, em ordem que não trava.** Uma empresa
    peticionante, com AFE (RDC 16/2014), responsável técnico e sistema de qualidade da RDC 665/2022, serve
    às duas notificações. A ordem da ADR 0450 §3 fica assim para este módulo:
    1. consultoria regulatória e consulta de enquadramento (pergunta 6 do pedido à Anvisa);
    2. finalidade de uso (D2) e, já no repositório, plano de desenvolvimento IEC 62304 e plano e análise de
       risco ISO 14971 em `memory/requisitos/DiagnosticoFibro/qms/`;
    3. código do núcleo sob esse plano; o cálculo que vem do Fisio é software legado e recebe
       documentação e análise de risco depois, com justificativa, como a ADR 0450 §5 já prevê;
    4. **antes do modo pesquisa:** plano IEC 62304, análise de risco ISO 14971, brochura do investigador e
       controle de versão do núcleo;
    5. **antes do modo produção:** AFE, responsável técnico e sistema de qualidade da RDC 665 completos.

    Classe de segurança de software IEC 62304: B, com A defensável porque o médico revisa toda saída; a
    consultoria decide.

12. **D12 — CFM 2.454/2026.** Se a definição de IA do art. 2º alcança uma calculadora determinística está
    a confirmar; por precaução, o módulo entrega à clínica uma ficha técnica (finalidade, versão, limites,
    dados usados) para o comitê de IA e a avaliação de risco que a resolução pede à instituição; avisa o
    paciente de que houve apoio de software; e respeita o direito do médico de não usar.

13. **D13 — Laudo biopsicossocial (Lei 15.176/2025).** O módulo pode pré-preencher no laudo o critério, a
    data e os escores. Não pontua a matriz IFBr-M nem marca a conclusão, que é da equipe multiprofissional.

14. **D14 — Primeiras entregas (até 300 linhas cada).** Podem começar já, sem esperar a Anvisa:
    1. esqueleto do sistema de qualidade em `qms/` (finalidade, plano de desenvolvimento, plano de risco,
       lista de SOUP);
    2. gate `dfib-dispositivo-gate` em modo advisory;
    3. módulo vazio com os três modos e a recusa automática (D4);
    4. núcleo com o cálculo migrado do Fisio e a suíte de casos de referência;
    5. tela de confirmação item a item e registro auditável (D8).

    Dependem de terceiros: consulta de enquadramento, parecer do CEP, AFE e notificação.

## Fora desta decisão

- Vender ou anunciar o módulo antes da notificação.
- Tratar a calculadora como não-dispositivo pela brecha do Q34 (dados digitados pelo médico) sem a
  resposta da consulta de enquadramento.
- Mostrar a sugestão da IA ao médico (decisão futura de [W], D10).
- Outras doenças (lúpus, artrite) e crianças.
- Preço do módulo.

## Alternativas consideradas

- **Tratar a calculadora como não-dispositivo (P&R Q34).** O Q67 diz o contrário quando o software conclui
  a partir de dados do paciente; errar expõe a empresa a suspensão e apreensão. Recusada até a consulta.
- **Pôr o módulo dentro do componente clínico do Fisio (ADR 0450).** Uma única notificação faria qualquer
  mudança em um reabrir o outro. Recusada.
- **Uma notificação para calculadora e IA juntas.** A IA tende a classe III e arrastaria a calculadora para
  registro com análise prévia. Recusada.
- **Esperar a notificação para escrever código.** Trava o projeto e joga fora o modo pesquisa, que é
  permitido e produz a evidência. Recusada.
- **Dispensa de uso interno (RDC 657 art. 5º).** Só vale para serviço de saúde que desenvolve para si e
  proíbe comercializar. Inaplicável.
- **Critério AAPT 2019.** Sensibilidade menor (56,8–73,8%) e sem recomendação de sociedade brasileira.
  Recusado.

## Justificativa

O caminho que deu certo em outros países para ferramentas parecidas foi o mesmo: calculadora com o
raciocínio visível e decisão do médico, núcleo pequeno e congelado, e a IA como produto separado e
explicável, com estudo próprio (Viz.ai, que trabalha em paralelo ao médico, chegou ao mercado com estudo
retrospectivo; a Ada declara ter classe II na Anvisa, informação não confirmada na base da Anvisa). No
Brasil, a classe II tem a vantagem de não exigir análise prévia, nem para notificar nem para alterar:
o risco não é ficar parado esperando, é errar o enquadramento. Por isso a consulta vem primeiro, o
núcleo é pequeno e cada mudança é classificada antes do deploy. Isso entrega o que [W] pediu: o módulo
anda enquanto a Anvisa analisa, e um ajuste comum não exige nova validação.

## Consequências

- **Positivas:** a peça central tem caminho legal desde já (pesquisa); o resto da plataforma não vira
  dispositivo; ajustes do dia a dia saem sem petição; o estudo de validação vira publicação com a
  universidade.
- **O que não trava e o que depende de prazo:** o código, a documentação e a evidência andam desde já. A
  receita do módulo só começa depois da AFE, do sistema de qualidade e da notificação, e o modo pesquisa
  depende de CEP, de reumatologista e da parceira; esses prazos não foram estimados.
- **Custos:** consultoria regulatória, AFE e sistema de qualidade antes da produção; estudo com cerca de 200
  pacientes e reumatologista; disciplina de registro de mudança em todo PR que tocar o núcleo.
- **Riscos:**
  - a consulta pode enquadrar diferente do previsto;
  - a revisão da RDC 657 para IA pode mudar regras de alteração;
  - usar o modo pesquisa como venda disfarçada descaracteriza a pesquisa e é irregular;
  - licenças: os itens do ACR 2016 para uso em software estão a conferir; o FIQR exige licença comercial
    da Mapi Research Trust; o FSQ-Brasil não tem termo público de uso.
- **Emendas que esta ADR pede:** ADR 0450 D2 e ADR 0457 D7 (duas notificações, D1); ADR 0437 §5 (nova
  linha, D7); UC-FPS-41 do Fisio (D7); ordem da ADR 0450 §3 para este módulo (D11).

## Referências

- Pesquisas de 2026-11-28 em `memory/sessions/`: `2026-11-28-diagnostico-anvisa-caminho.md`,
  `2026-11-28-diagnostico-base-cientifica.md`, `2026-11-28-diagnostico-referencias-mundo.md`,
  `2026-11-28-diagnostico-arquitetura-qms.md` (todas com URL por afirmação).
- [RDC 751/2022, texto compilado](https://antigo.anvisa.gov.br/documents/10181/5672055/%281%29RDC_751_2022_COMP.pdf/4aef938f-dec2-42b2-8f06-5ec94abfbe31)
- [RDC 657/2022, texto compilado](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3)
- [Perguntas e Respostas da RDC 657/2022](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file)
- [RDC 837/2023 (investigação clínica de dispositivos)](https://ses.sp.bvs.br/wp-content/uploads/2023/12/U_RS-MS-ANVISA-RDC-837_131223.pdf)
- [Resolução CFM 2.454/2026](https://sistemas.cfm.org.br/normas/arquivos/resolucoes/BR/2026/2454_2026.pdf)
- [Códigos de assunto de peticionamento da Anvisa](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2023/confira-a-documentacao-para-regularizar-dispositivos-medicos/codigos-de-assuntos-peticionamento.pdf)
- Wolfe F. et al. 2016 Revisions to the 2010/2011 fibromyalgia diagnostic criteria. *Semin Arthritis
  Rheum* 46:319–329. doi:10.1016/j.semarthrit.2016.08.012
- Heymann R.E. et al. Novas diretrizes para o diagnóstico da fibromialgia. *Rev Bras Reumatol* 2017.
  doi:10.1016/j.rbre.2017.07.002
