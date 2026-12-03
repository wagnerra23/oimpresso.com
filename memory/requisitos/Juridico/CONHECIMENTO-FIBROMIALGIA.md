---
id: requisitos-juridico-conhecimento-fibromialgia
module: Juridico
type: conhecimento-de-dominio
version: "1.0.0"
last_updated: "2026-12-03"
owners: [W]
status: em-revisao
pii: false
related_adrs:
  - 0468-advpericia-juridico-para-escritorios-emenda-0461
  - 0480-mapa-dos-modulos-da-plataforma-de-saude-emenda-0457
---

> **Fonte única deste conhecimento.** Veio da aba 13 do documento de produto do AdvPerícia em 2026-12-03; daqui em diante muda por PR aqui. Alimenta as análises de IA da US-016 (leitura de documento) e da US-017 (sugestão por IA) e as telas do lote 4 do protótipo (`prototipo-ui/cowork/Wagner/prototipos/advpericia/`). **Em revisão:** as seções 6 a 12 ainda passam pela advogada e por um médico revisor antes de ir a clientes.

# 13. Fibromialgia na previdência — base técnica e casos mais comuns

Pesquisa de 02/12/2026, conferida nas fontes primárias quando havia (lei no Senado, súmulas no CJF, acórdãos nos tribunais). É material de apoio ao produto e ao conteúdo: cada caso concreto segue com o advogado responsável.

**Regra que atravessa tudo:** diagnóstico não é incapacidade, e diagnóstico não é deficiência. O INSS e o juiz não concedem pela fibromialgia; concedem pela limitação que ela causa naquela pessoa, naquele trabalho. O dossiê do AdvPerícia existe para provar essa ponte.

## 1. O que é e como se diagnostica

- Síndrome de dor crônica generalizada, com fadiga, sono que não descansa e dificuldade de memória e concentração. É o exemplo típico de dor nociplástica: o sistema nervoso amplifica a dor, sem lesão visível que a explique ([MSD](https://www.msdmanuals.com/pt-br/profissional/dist%C3%BArbios-neurol%C3%B3gicos/dor/dor-cr%C3%B4nica)).
- Critério usado hoje: **ACR 2016**. Dor generalizada obrigatória, sintomas há pelo menos 3 meses, e o diagnóstico vale mesmo com outras doenças junto. A contagem de pontos dolorosos (critério de 1990) não é mais usada ([TelessaúdeRS/UFRGS](https://www.ufrgs.br/telessauders/perguntas/quando-suspeitar-e-como-realizar-a-investigacao-de-fibromialgia/)).
- Números do critério: índice de dor generalizada (IDG/WPI) ≥ 7 com escala de gravidade dos sintomas (SSS) ≥ 5, ou IDG 4 a 6 com SSS ≥ 9 ([Estratégia MED](https://med.estrategia.com/portal/conteudos-gratis/exames/resumo-dos-criterios-diagnosticos-de-fibromialgia/)).
- Código: **CID-10 M79.7**; na CID-11, **MG30.01** (dor crônica primária generalizada) ([IntraMed](https://www.intramed.net/content/explorando-importancia-da-classificacao-internacional-de-doencas)).
- Atinge cerca de 3% da população, segundo a Sociedade Brasileira de Reumatologia ([CNN Brasil](https://www.cnnbrasil.com.br/saude/fibromialgia-passa-a-ser-reconhecida-por-lei-como-deficiencia-entenda/)).
- Por que trava na perícia: exames de imagem e de laboratório costumam vir normais, e os sintomas oscilam — a pessoa pode estar melhor no dia da perícia ([Âmbito Jurídico](https://ambitojuridico.com.br/?p=9066918)).

## 2. O que mudou na lei

- **Lei 15.176, de 23/07/2025** — altera a Lei 14.705/2023 e cria programa nacional para fibromialgia, fadiga crônica, síndrome complexa de dor regional e doenças correlatas ([texto no Senado](https://legis.senado.leg.br/norma/41155461/publicacao/41156180)).
- **A equiparação à pessoa com deficiência não é automática:** depende de avaliação biopsicossocial por equipe multiprofissional e interdisciplinar, nos critérios do Estatuto da Pessoa com Deficiência (Lei 13.146/2015) ([Senado](https://legis.senado.leg.br/norma/41155461/publicacao/41156180); [Agência Câmara](https://www.camara.leg.br/noticias/1183213-nova-lei-reconhece-fibromialgia-como-deficiencia-para-efeitos-legais/)).
- Publicada em 24/07/2025, vale 180 dias depois — a partir de janeiro de 2026 ([Jornal Opção](https://www.jornalopcao.com.br/cidades/quem-tem-fibromialgia-passa-a-ser-considerado-pessoa-com-deficiencia-pcd-entenda-728334/)).
- Leitura dos tribunais: a lei não transforma o diagnóstico em benefício; para o BPC continua sendo preciso provar o impedimento de longo prazo no caso concreto ([Previdenciarista](https://previdenciarista.com/blog/fibromialgia-da-direito-ao-bpc-justica-concede-beneficio-a-dona-de-casa/); [Âmbito Jurídico](https://ambitojuridico.com.br/fibromialgia-e-pericia-o-maior-desafio/)).
- Abre caminho, com prova, para a **aposentadoria da pessoa com deficiência (LC 142)**: o que importa ali é o grau e desde quando a deficiência existe em cada período de trabalho.

## 3. Os casos mais comuns

| Situação | Benefício pedido | Onde costuma travar | O que a prova precisa mostrar | Quesitos-guia |
| --- | --- | --- | --- | --- |
| Pedido negado com “sem incapacidade” | Auxílio por incapacidade temporária | Laudo que só diz “fibromialgia”, exames normais | Limitações concretas no trabalho, tratamentos tentados e resposta, crises e afastamentos | I02, I03, I04, I09, I12 |
| Benefício cessado na alta | Restabelecimento do auxílio | Perito diz que melhorou | Que a incapacidade seguia entre a cessação e a perícia | I06, I07 |
| Incapacidade parcial, trabalho pesado | Aposentadoria por incapacidade permanente | Perícia reconhece só limitação parcial | Idade, escolaridade, profissão e chance real de reabilitação (Súmula 47 da TNU) | I05, I08 |
| Fibromialgia + outras doenças | Auxílio ou aposentadoria | Cada doença, sozinha, parece leve | A soma: depressão, coluna, tendinites e a profissão juntas | I01, I04, I11 |
| Perícia feita por não especialista | Nova perícia | Juiz entende o laudo suficiente | Contradições do laudo e documentos do reumatologista | I12 |
| Dona de casa ou sem renda | BPC/LOAS da pessoa com deficiência | “Consegue fazer o serviço de casa” | Impedimento de 2 anos ou mais e barreiras (avaliação biopsicossocial) | D04–D10, B01, B02 |
| Trabalhou anos com a doença | Aposentadoria PcD (LC 142) | Grau e data de início da deficiência | Desde quando e em que grau, período a período | D01, D02, D03 |

Decisões que ilustram os padrões:

- **Condições pessoais somam.** O TRF4 restabeleceu o auxílio de um agricultor de 44 anos com dor lombar e fibromialgia: mesmo com perícia sem incapacidade atual, a soma das doenças com a idade e a exigência física do trabalho rural pesou ([IEPREV](https://www.ieprev.com.br/noticias/justica-restabelece-auxilio-por-incapacidade-temporaria-a-agricultor-com-dor-lombar-e-fibromialgia)). Em outro caso, depressão, fibromialgia e tendinites de uma auxiliar de produção de 47 anos, juntas, deram auxílio temporário ([TRF4 via LegJur](https://www.legjur.com/jurisprudencia/eme/195.8693.0207.4617)).
- **Incapacidade parcial pode virar aposentadoria.** Pela Súmula 47 da TNU, reconhecida a incapacidade parcial, o juiz deve olhar as condições pessoais e sociais do segurado ([CJF](https://cjf.jus.br/phpdoc/virtus/sumula.php?nsul=47)).
- **BPC com olhar biopsicossocial.** O TRF3 concedeu BPC a uma dona de casa de 52 anos com fibromialgia, dor crônica, diabetes e hipertensão: a deficiência não se mede só por critério médico, e o trabalho doméstico não serve para negar a proteção ([TRF3](https://web.trf3.jus.br/noticias/Noticiar/ExibirNoticia/446138-trf3-determina-concessao-de-bpc-a-mulher-com-fibromialgia); [OAB/RS](https://www2.oabrs.org.br/jornalDaOrdem/trf3-determina-concessao-de-bpc-a-mulher-com-fibromialgia-e-vulnerabilidade-social/52766)). Outra turma do TRF3 afirmou que deficiência para o BPC não se confunde com incapacidade laboral absoluta ([IEPREV](https://www.ieprev.com.br/noticias/trf3-reconhece-direito-a-bpc-para-segurada-com-fibromialgia-e-dor-cronica-incapacitante)).
- **Prazo do BPC.** A Súmula 48 da TNU exige impedimento de longo prazo de pelo menos 2 anos, medido no caso concreto, e diz que deficiência não é necessariamente incapacidade para o trabalho ([LegJur](https://www.legjur.com/sumula/tnu/48)).
- **Perito especialista divide os tribunais.** Uma turma do TRF3 negou a nulidade por o perito não ser reumatologista ([TRF3](https://web.trf3.jus.br/acordaos/Acordao/BuscarDocumentoPje/362984520)); outra turma recursal anulou a sentença, mandou fazer nova perícia com reumatologista e o novo laudo reconheceu a incapacidade ([TRF3](https://web.trf3.jus.br/acordaos/Acordao/BuscarDocumentoPje/392640290)).

## 4. O que pesa contra — preparar antes

- **Súmula 77 da TNU:** se a perícia não reconhece incapacidade para a atividade habitual, o juiz pode dispensar a análise das condições pessoais ([TRF4 via Vade Mecum Previdenciário](https://www.vademecumprevidenciario.com.br/jurisprudencia/eme/635.2233.0297.7160)). Por isso a prova funcional tem de chegar à perícia, não só ao recurso.
- **O laudo judicial prevalece** sobre documentos particulares, salvo prova sólida em contrário ([mesma fonte](https://www.vademecumprevidenciario.com.br/jurisprudencia/eme/635.2233.0297.7160)).
- **Peritos que veem a fibromialgia como condição “sem substrato”:** há acórdão do TRF4 que manteve laudo nesse sentido, com exames de imagem leves ([LegJur](https://www.legjur.com/jurisprudencia/eme/622.1485.6161.4759)).
- **Laudo genérico perde.** O documento que só traz o CID não mostra a limitação; o que convence é o relatório com sintomas, limitações, tratamento e impacto no trabalho ([Âmbito Jurídico](https://ambitojuridico.com.br/?p=9066918)).
- **Doença anterior à filiação** só dá benefício se a incapacidade veio de agravamento posterior (Lei 8.213/91, art. 59, § 1º) ([TRF3](https://web.trf3.jus.br/acordaos/Acordao/BuscarDocumentoPje/376413235)).

## 5. Como o AdvPerícia usa isso

- **Checklist de provas do caso de fibromialgia:** relatório do reumatologista com os critérios ACR 2016 e as limitações; diário de dor e função do app; escalas (FIQR e outras); histórico de tratamentos e da resposta a cada um; atestados e afastamentos; profissão e exigências do trabalho (CNIS e descrição da função); laudos das doenças associadas.
- **Matriz:** os quesitos-guia já cobrem as perguntas que travam esses casos (incapacidade I01–I12; PcD D01–D10; BPC B01–B02). A lacuna que mais aparece é I06/I07 — desde quando e se continuou depois da cessação — e é onde o diário de dor contínuo do app faz diferença.
- **Próximo passo de produto:** um modelo complementar de quesitos específico de fibromialgia (critérios ACR aplicados, variação dos sintomas, condições pessoais, perícia por especialista), marcado como complementar e conferido pelo advogado antes de entrar no catálogo.

## 6. Casos reais que deram certo — o que fez a diferença

| Quem | Benefício conseguido | O que venceu |
| --- | --- | --- |
| Costureira, baixa escolaridade, mais de 14 anos com benefícios (TRF4, AC 5006620-32.2021.4.04.9999/PR) | Aposentadoria por invalidez restabelecida desde a cessação, **mesmo com laudo judicial sem incapacidade** | Documentos mostrando agravamento e persistência das limitações; histórico longo de afastamentos; sem condição real de reabilitação ([IEPREV](https://www.ieprev.com.br/noticias/trf4-relativiza-laudo-pericial-e-reconhece-incapacidade-de-segurada-com-fibromialgia)) |
| Agricultor, 44 anos, dor lombar e fibromialgia (TRF4, 9ª Turma) | Auxílio restabelecido, com laudo sem incapacidade atual | Soma das doenças + idade + exigência física do trabalho rural ([IEPREV](https://www.ieprev.com.br/noticias/justica-restabelece-auxilio-por-incapacidade-temporaria-a-agricultor-com-dor-lombar-e-fibromialgia)) |
| Confeiteira com fibromialgia, depressão, túnel do carpo e poliartrose (TRF4) | Auxílio convertido em aposentadoria por incapacidade permanente | Conjunto de provas e condições pessoais permitiram relativizar o laudo ([Jusbrasil](https://www.jusbrasil.com.br/jurisprudencia/busca?q=s%C3%ADndrome+de+fibromialgia)) |
| Auxiliar de produção, 47 anos, com depressão, fibromialgia e tendinites (TRF4) | Auxílio por incapacidade temporária | A soma das patologias com a profissão e a idade ([TRF4 via LegJur](https://www.legjur.com/jurisprudencia/eme/195.8693.0207.4617)) |
| Dona de casa, 52 anos, com fibromialgia, diabetes e hipertensão (TRF3, 7ª Turma) | BPC/LOAS | Avaliação biopsicossocial; o trabalho doméstico não serve para negar a proteção ([TRF3](https://web.trf3.jus.br/noticias/Noticiar/ExibirNoticia/446138-trf3-determina-concessao-de-bpc-a-mulher-com-fibromialgia)) |
| Segurada com perícia por não especialista (Turma Recursal, TRF3) | Benefício após nova perícia | Pediu reumatologista; a sentença foi anulada e o novo laudo reconheceu a incapacidade ([TRF3](https://web.trf3.jus.br/acordaos/Acordao/BuscarDocumentoPje/392640290)) |

**Os padrões que se repetem nas vitórias:**

- **Prova contínua no tempo vence prova forte isolada.** O que convenceu foi mostrar agravamento e persistência — receitas antigas e atuais, afastamentos, trocas de remédio — e não um único laudo. É exatamente o que o diário de dor do app registra.
- **O juiz não está preso ao laudo** (CPC, art. 479), mas só se afasta dele com um conjunto de provas robusto. Atestados em quantidade, sem esse contexto, não bastam ([TRF4](https://www.jusbrasil.com.br/jurisprudencia/trf-4/859498129/inteiro-teor-859498181)).
- **Soma de doenças + profissão pesada + idade e escolaridade** é a combinação que mais aparece nas concessões.
- **Pedir perícia com reumatologista desde o início**, e não só depois de perder, quando o laudo for raso.
- **Pedidos em escada:** auxílio e, subsidiariamente, aposentadoria; e, quando o cliente trabalhou anos com a doença, avaliar a via da deficiência (LC 142), que pode ser mais vantajosa que provar incapacidade total ([Jusbrasil](https://www.jusbrasil.com.br/artigos/fibromialgia-deficiencia-e-beneficios-do-inss-bpc-o-que-mudou-e-como-isso-impacta-sua-vida/5031080318)).

## 7. As perguntas certas

### Ao cliente, na primeira conversa (define a tese)

- Qual é o seu trabalho e o que ele exige: peso, repetição, ficar em pé ou sentado muito tempo, ritmo, atenção?
- Desde quando sente a dor? Quando parou ou reduziu o trabalho? Já recebeu benefício, de quando a quando?
- Que médicos acompanham? Que remédios e terapias já tentou, e o que aconteceu com cada um?
- O que deixou de fazer — em casa, no trabalho, com a família? Dê exemplos concretos.
- Com que frequência vêm as crises e quanto tempo duram?
- Tem outras doenças junto (depressão, ansiedade, coluna, tendinite, artrose)?
- Idade, escolaridade, cursos: em que outro trabalho você conseguiria render hoje?
- Quantas pessoas moram na casa e qual a renda de cada uma? (BPC)
- Trabalhou com carteira ou contribuiu por quanto tempo, e durante quantos anos já tinha a doença? (CNIS, carência e LC 142)

### Ao médico assistente (o relatório que funciona)

- CID M79.7 e os critérios ACR 2016 usados, com o índice de dor e a escala de gravidade.
- Desde quando os sintomas e desde quando a limitação.
- Remédios, doses, trocas e a resposta a cada tratamento.
- Limitações concretas ligadas às tarefas da profissão do cliente — não só “dor generalizada”.
- Doenças associadas, prognóstico e por quanto tempo a limitação deve durar.
- Recomendação de afastamento ou de adaptação do trabalho.

### Ao perito (quesitos complementares de fibromialgia)

- Os critérios ACR 2016 foram aplicados? Qual o índice de dor generalizada e a escala de gravidade encontrados?
- A avaliação considerou a variação dos sintomas e as crises, além do estado no dia do exame?
- Como a fadiga, o sono e as alterações de memória e concentração afetam as tarefas da profissão descrita?
- O histórico de tratamentos e de afastamentos juntado foi examinado? O que ele indica?
- A profissão exige esforço repetitivo, carga ou postura prolongada? É compatível com o quadro?
- Considerando idade, escolaridade e experiência, a reabilitação para outra atividade é viável?
- Se não há incapacidade hoje, havia entre a cessação do benefício e a perícia? Desde quando?
- Se a conclusão diverge dos relatórios do médico assistente, qual o fundamento técnico?
- (BPC ou LC 142) Há impedimento de longo prazo e barreiras? Desde quando e em que grau?

As perguntas ao perito ficam como sugestão do produto: o advogado responsável confere e adapta antes de usar em cada processo.

## 8. Do conhecimento às análises de IA

**As telas das seções 8 a 12 ficam no protótipo**, não aqui: [Caminhos](../../../prototipo-ui/cowork/Wagner/prototipos/advpericia/Caminhos.dc.html) (entrevista, doenças associadas e tese), [Pedido ao médico](../../../prototipo-ui/cowork/Wagner/prototipos/advpericia/PedidoMedico.dc.html), [Leitura do laudo pericial](../../../prototipo-ui/cowork/Wagner/prototipos/advpericia/LaudoPericial.dc.html), a conferência na [Prova aberta](../../../prototipo-ui/cowork/Wagner/prototipos/advpericia/ProvaAberta.dc.html) e o modelo de quesitos de fibromialgia em [Quesitos](../../../prototipo-ui/cowork/Wagner/prototipos/advpericia/Quesitos.dc.html). Este arquivo guarda o conhecimento e as fontes que alimentam essas telas.

Conhecimento sozinho não torna o sistema especialista: o mesmo texto está em qualquer blog. O que torna é aplicar esse conhecimento aos dados do caso, mostrar de onde veio cada conclusão e aprender com o resultado dos processos. Cada análise abaixo lê o caso, entrega um rascunho com a fonte citada e só vale depois que o advogado aceita.

| Análise | Lê do caso | Entrega ao advogado | Base usada (seções deste arquivo) |
| --- | --- | --- | --- |
| **1. Tese do caso** | Entrevista inicial, CNIS, idade, escolaridade, profissão, renda da casa | Qual via seguir — incapacidade, LC 142 ou BPC — e o pedido subsidiário, com o motivo | 2, 3 e 6 |
| **2. Força do conjunto de provas** | Matriz prova × quesito e linha do tempo | O que falta para chegar ao padrão das vitórias: continuidade no tempo, soma de doenças, ligação com a profissão | 4 e 6 |
| **3. Conferência do relatório médico** | O relatório enviado pelo cliente | O que falta nele (critérios ACR 2016, datas, tratamentos, limitações ligadas à profissão) e o pedido pronto ao médico | 1 e 7 |
| **4. Quesitos complementares** | Tese, profissão e lacunas da matriz | Lista de quesitos escolhidos do catálogo para este caso | 7 |
| **5. Leitura do laudo pericial** | O laudo do perito | Pontos frágeis: critério não aplicado, histórico ignorado, profissão não considerada, perito não especialista, divergência sem fundamento — e a base para impugnar ou pedir nova perícia | 4, 5 e 6 |

**Regras para todas:**

- A IA nunca decide nem fala com o cliente. Ela sugere; o advogado aceita, edita ou descarta, e o sistema registra quem decidiu.
- Toda conclusão aponta o trecho do caso e a fonte que a sustentam. Sem fonte, a análise diz que não sabe.
- O laudo e os relatórios são dados de saúde: ficam no escritório do cliente, sem uso para treinar modelos de terceiros.
- Nenhuma peça sai pronta para protocolo: a IA monta a base, o advogado escreve e assina.

**O que torna o sistema especialista de fato (e o concorrente não copia):** registrar, em cada caso encerrado, a tese, as provas usadas, os quesitos e o resultado. Com algumas centenas de casos, a análise 2 deixa de dizer “os tribunais costumam” e passa a dizer “nos casos parecidos deste sistema, o que mudou o resultado foi”. Isso só existe com uso real — por isso o registro do resultado precisa estar no produto desde o primeiro cliente.

**Ordem recomendada:** primeiro a 3 e a 4 (simples, úteis desde o primeiro dia e de baixo risco), depois a 1 e a 2, por último a 5 (a que mais vale, e a que exige mais revisão).

## 9. Foto do documento, para que serve e o que falta

O cliente fotografa o documento no app. O sistema lê a foto e devolve, como rascunho para o advogado conferir:

- **O que é:** receita, atestado, relatório, exame, CNIS, carteira de trabalho, comprovante de renda.
- **Os dados:** data, médico e CRM, especialidade, CID, assinatura e carimbo.
- **Para que serve no caso:** qual requisito ou quesito ele ajuda a provar.
- **O que falta nele:** ilegível, sem data, sem assinatura, antigo demais, sem a limitação descrita.
- **O que falta no caso:** o próximo documento a pedir.

| Documento | Prova o quê | Defeito mais comum |
| --- | --- | --- |
| Receitas, antigas e atuais | Tratamento contínuo e trocas de remédio ao longo do tempo | Só a receita do mês |
| Atestados de afastamento | Histórico e desde quando a limitação existe | Datas soltas, sem sequência |
| Relatório do especialista | Diagnóstico, limitação e prognóstico | Só o CID e "dor generalizada" |
| Exames que excluem outras doenças | Que o diagnóstico foi bem feito | Não juntados porque deram normais |
| CNIS | Qualidade de segurado, carência, tempo de contribuição | Vínculos sem data de saída |
| Carteira, descrição do cargo | O que a profissão exige do corpo | Ausente: é a prova mais esquecida |
| Renda da casa, CadÚnico | Requisito do BPC | Renda de um morador faltando |

Isso é a leitura de documentos (OCR) já prevista na US-016: corre em segundo plano e fica como rascunho até o advogado aceitar.

## 10. O relatório médico certo para cada objetivo

**A linha que não se cruza:** o sistema diz ao médico **o que a perícia precisa saber**, nunca **o que concluir**. O médico só atesta o que constatou — atestado tendencioso ou que não corresponda à verdade é proibido pelo Código de Ética Médica (art. 80) e é crime (Código Penal, art. 302). Um relatório completo e verdadeiro já é o que mais falta hoje; não é preciso, nem se admite, direcionar a conclusão.

| Objetivo do paciente | O que o relatório precisa conter |
| --- | --- |
| **Auxílio ou aposentadoria por incapacidade** | Diagnóstico pelos critérios ACR 2016 com índice de dor e escala de gravidade; desde quando; tratamentos e resposta a cada um; limitações ligadas às tarefas da profissão; doenças associadas; prognóstico e tempo provável da limitação |
| **Aposentadoria da pessoa com deficiência (LC 142) ou BPC** | Além do acima: como a doença limita atividades do dia a dia e a participação social (trabalho, casa, deslocamento), quais barreiras a pessoa enfrenta, e que o impedimento dura há 2 anos ou mais. A avaliação é biopsicossocial: funcionalidade pesa mais que o nome da doença |
| **Carteira da Pessoa com Fibromialgia (SC)** | Laudo com o CID e o diagnóstico. A carteira é estadual (Lei 18.928/2024), emitida pelo app do governo de SC; ela identifica, mas não garante benefício do INSS |

**Na consulta:** o médico ou fisioterapeuta parceiro (VivaFibro e o módulo Fisio) recebe o roteiro do objetivo escolhido como lista de verificação, e as escalas aplicadas na consulta (FIQR, critérios ACR 2016 já guardados pelo módulo Fisio) entram no relatório como dado medido, não como opinião. No AdvPerícia, o advogado gera o mesmo roteiro como **pedido ao médico**, que o cliente leva à consulta.

Os roteiros são sugestão do produto e passam pela revisão do médico revisor técnico e do advogado responsável antes de ir a clientes.

## 11. Doenças que andam junto com a fibromialgia (estudo de 2,5 milhões de pessoas)

**O estudo:** maior estudo genético da fibromialgia já feito — 54.629 pessoas com fibromialgia e 2,5 milhões de controles, em 11 grupos de vários países, publicado na Nature Medicine em julho de 2026. Achou 26 variantes genéticas ligadas ao diagnóstico, com sinal concentrado no cérebro, e forte sobreposição genética com outras doenças. ([Nature Medicine](https://www.nature.com/articles/s41591-026-04492-6))

**Como usar — e como não usar:**

- **Não serve para treinar a IA nem para prever ou diagnosticar.** São estatísticas genéticas agregadas, sem dado individual e sem resultado de processo. O próprio escore genético acertou pouco acima do acaso, e o caso foi contado por um único código M79.7, sem critérios clínicos. A genética explica menos de 10% do risco. ([crítica do estudo](https://braintrials.substack.com/p/no-scientists-did-not-prove-fibromyalgia))
- **O produto nunca coleta dado genético.** Não é preciso, e é dado sensível pela LGPD.
- **Serve como lista de verificação:** quais outras doenças perguntar e documentar. Isso é o que vence processo — a soma de doenças aparece em quase todas as concessões da seção 6.

| Grupo de doenças ligadas | Pergunta ao cliente | Documento a buscar | Por que importa no processo |
| --- | --- | --- | --- |
| **Dor na coluna e nas articulações:** lombar, cervical, artrose da coluna, estenose, dor nos membros e nas juntas | Tem dor ou problema na coluna, no pescoço ou nas juntas? Já fez exame de imagem? | Ressonância ou raio-X, relatório do ortopedista | Dá substrato visível que o perito aceita; soma com a fibromialgia |
| **Sono:** apneia do sono, insônia, sono que não descansa | Acorda cansado? Ronca ou para de respirar dormindo? Cochila sem querer? | Polissonografia, relatório do médico do sono | Sonolência e fadiga pesam muito em motorista, operador de máquina e trabalho em altura |
| **Saúde mental:** depressão, ansiedade, estresse pós-traumático | Faz tratamento para depressão, ansiedade ou trauma? Desde quando? | Relatório do psiquiatra ou psicólogo, receitas | Doença mental somada é das combinações mais aceitas nos acórdãos |
| **Intestino irritável** | Tem crise de intestino, dor ou diarreia frequente? | Relatório do gastroenterologista | Explica faltas e idas ao banheiro no trabalho |
| **Metabólicas e do coração:** diabetes tipo 2, obesidade, pressão alta, doença coronária, gota, colesterol alto, pedra na vesícula | Tem diabetes, pressão alta, problema de coração, gota? | Exames de sangue, receitas, relatório do clínico ou cardiologista | Reforça o quadro geral e limita esforço físico |

(Ligações genéticas acima de 0,7 — numa escala em que 1 é idêntico — com dor lombar, estresse pós-traumático, problemas de sono e intestino irritável; os grupos metabólicos e de dor vêm da lista de doenças correlacionadas do estudo.)

**No produto:** a entrevista inicial pergunta por cada grupo; cada resposta "sim" cria a lacuna "documento a buscar" na matriz; e o roteiro ao médico (seção 10) pede que o relatório cite as doenças associadas que ele acompanha.

## 12. A pergunta certa em cada momento

| Momento | A pergunta certa |
| --- | --- |
| **Primeira conversa com o cliente** | "O que no seu trabalho você não consegue mais fazer, desde quando, e que outros problemas de saúde você tem junto?" — ela abre a tese, a data e a soma de doenças de uma vez |
| **Antes de pedir o relatório ao médico** | "Qual benefício estamos buscando?" — define qual roteiro da seção 10 o médico recebe |
| **Antes da perícia** | "Que prova cobre cada quesito, e onde está o buraco?" — é a matriz |
| **Laudo contrário recebido** | "O perito aplicou os critérios, olhou o histórico e considerou a profissão?" — se não, é impugnação ou nova perícia |
| **Caso encerrado** | "O que decidiu o resultado?" — registrar é o que torna o sistema especialista (seção 8) |
