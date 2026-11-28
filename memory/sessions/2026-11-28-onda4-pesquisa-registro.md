---
date: "2026-11-28"
hour: "18:00 BRT"
duration: "1h"
topic: "Onda 4 da ADR 0457: plano da Pesquisa (etapa 07 generalizada em registro de vários polos), ligada só depois de parecer do CEP"
authors: [C]
outcomes:
  - "Pesquisa de 7 registros de pacientes e do marco legal brasileiro (Lei 14.874/2024, Decreto 12.651/2025, LGPD arts. 5º XVIII, 7º IV, 11 II c, 13)"
  - "Inventário medido: a etapa 07 já está quase toda no código (estudo, momentos, TCLE por estudo, exportação sem identificação, eventos adversos, assistente de IA)"
  - "Plano em 7 PRs para virar registro multicêntrico sem consulta entre empresas, com k-anonimato e painel por polo"
  - "Tabela de aceite contra os 3 pedidos de [W], com o que NÃO é possível"
prs: []
us: []
related_adrs:
  - "0457-plataforma-dor-cronica-associacao-associado-integracoes"
  - "0437-modulo-fisio-vertical-fisioterapia"
  - "0093-multi-tenant-isolation-tier-0"
  - "0450-fisio-notificar-componente-clinico-classe-ii-anvisa"
---

# Session log 2026-11-28 — Onda 4: Pesquisa como registro de polos

## TL;DR

A etapa 07 do Fisio **não é mais proposta**: o estudo de uma clínica já existe no código, com TCLE
por estudo, exportação sem identificação e travamento. O que falta para a Onda 4 é passar de
"um estudo dentro de uma clínica" para "um registro de vários polos cujo dono é uma universidade ou
entidade sem fins lucrativos" (ADR 0457 D4), **sem consulta entre empresas** (ADR 0093). O desenho
proposto: cada polo **envia** um pacote já desidentificado para a empresa da controladora; a
controladora nunca lê o banco do polo. Mais k-anonimato, painel agregado por polo (selo D11) e um
comitê de acesso. Nada disso liga sem número de parecer do CEP. Nada foi codado nesta sessão.

## 1. Pesquisa (o que deu certo lá fora e o que diz a lei aqui)

### 1.1 Registros que funcionam

| Registro | Como recruta | Como consente | Como compartilha | Governança | O que copiamos |
|---|---|---|---|---|---|
| **CF Foundation Patient Registry** (fibrose cística, EUA) | Só nos centros credenciados pela fundação; o time do centro oferece na consulta | Termo assinado no centro, normalmente para a vida toda | Pedido formal de dados, com aprovação de comitê de ética e lista de variáveis; leva de 3 a 6 meses; **exige um diretor de centro credenciado no time do projeto**; indústria tem fluxo separado | Comitê do registro aprova as diretrizes de acesso; relatório anual agregado e "localizador de centros" público | Polo credenciado alimenta o registro (é o selo D11); relatório anual agregado; pedido de dados com variáveis declaradas; pesquisador precisa de um polo no time. [cff.org/researchers/patient-registry-data-requests](https://www.cff.org/researchers/patient-registry-data-requests) · [diretrizes (PDF)](https://www.cff.org/media/25626/download) · [dados por centro](https://www.cff.org/managing-cf/care-center-data) |
| **Italian Fibromyalgia Registry** | Reumatologistas da sociedade italiana com interesse em fibromialgia, na rotina | Na clínica | Plataforma web com dois servidores e criptografia; devolve estatística às clínicas | Sociedade médica; 2.339 pacientes no artigo de 2020, 3.221 em 2022; 19 centros | **FIQR + PDS como dado comum**; devolver números às clínicas. [Clin Exp Rheumatol 2020](https://www.clinexprheumatol.org/abstract.asp?a=15131) · [2022, fatores sociodemográficos](https://www.clinexprheumatol.org/article.asp?a=18473) |
| **German Pain e-Registry / PraxisRegister Schmerz** | Centros de dor, na rotina | Na clínica | Estudos sobre dado **despersonalizado**, registrados no catálogo da EMA | Sociedade alemã de medicina da dor + liga de pacientes; o registro de prática passava de 350 mil casos de tratamento | Registro nascido do atendimento; estudo secundário declarado em catálogo público. [EMA EUPAS44365](https://catalogues.ema.europa.eu/study/44366) · [Ärzteblatt](https://www.aerzteblatt.de/news/mehr-maenner-an-fibromyalgie-erkrankt-als-gedacht-6d121d5f-af6f-45cd-b19e-5c2ed3860812) |
| **IBD Plexus** (Crohn e colite, EUA) | Junta coortes da fundação e centros clínicos | Por coorte | Plataforma única; pesquisadores acadêmicos pedem dado e amostra por edital (RFP contínuo) | Fundação dona; desde 2025 liga registros de vários países (GLIDE) mantendo a soberania de cada um | Uma porta só para vários conjuntos de dados; **edital de acesso** em vez de venda. [UNMC (RFP)](https://blog.unmc.edu/research/?p=1503) · [GLIDE 2025](https://www.news-medical.net/news/20250923/Pioneering-initiative-launched-to-connect-data-from-IBD-registries-around-the-world.aspx) |
| **Fox Insight / Fox DEN** (Parkinson, EUA) | Online, direto ao paciente | Online, com consentimento específico para compartilhar | Fox DEN: dado sem identificação para "pesquisadores qualificados" após cadastro; dado genético exige contato institucional, acordo de uso e questionário de segurança | **Comitê de Dados e Publicações** decide os pedidos sensíveis | Dois níveis de acesso (geral × sensível) e comitê. [Fox DEN](https://michaeljfox.org/news/getting-started-fox-den-parkinsons-data-platform) · [pedido de dado genético](https://foxden.michaeljfox.org/insight/register/genetic) |
| **You + ME / Solve Together** (fadiga crônica e covid longa, EUA) | Online + app de sintomas | O paciente é dono do dado e escolhe compartilhar (opt-in) | Disponível a pesquisadores qualificados; publicações da própria ONG | ONG sem fins lucrativos; protocolo publicado (JMIR 2022) | **App de sintomas que oscilam** + opt-in por compartilhamento. [protocolo](https://pubmed.ncbi.nlm.nih.gov/35816681/) · [Solve Together](https://solvecfs.org/research/solve-together/) |
| **PatientsLikeMe** | Comunidade aberta | Termos da plataforma | Venda de dado anonimizado e estudos para indústria | Empresa privada | **Não copiar** o modelo de receita (já recusado na ADR 0457 D8). Fontes na própria ADR 0457 |

**Padrão comum:** quem dura tem (1) dono sem fins lucrativos ou sociedade médica, (2) polos
credenciados que alimentam pela rotina, (3) pedido de dado com projeto aprovado por comitê de ética
e variáveis declaradas, (4) relatório agregado devolvido aos polos e ao público.

### 1.2 Brasil

- **Lei 14.874/2024** criou o Sistema Nacional de Ética em Pesquisa com Seres Humanos (Sinep), com
  a instância nacional dentro do Ministério da Saúde e os CEPs ligados à instituição que faz a
  pesquisa. [texto (Câmara)](https://www2.camara.leg.br/legin/fed/lei/2024/lei-14874-28-maio-2024-795693-normaatualizada-pl.pdf)
- **Decreto 12.651/2025** regulamentou a lei; a antiga Conep deu lugar à **Inaep**. [planalto](https://www.planalto.gov.br/ccivil_03/_ato2023-2026/2025/decreto/d12651.htm)
- **Plataforma Brasil continua sendo a porta de submissão** na transição: o informe da Inaep de
  março de 2026 diz que, por limitação da plataforma, o protocolo ainda passa primeiro pelo CEP
  credenciado e cita a urgência de uma plataforma nova. Ou seja: hoje se submete pela Plataforma
  Brasil; conferir de novo na hora de submeter. [Informe Inaep 2ª edição](https://www.gov.br/saude/pt-br/composicao/orgaos-colegiados/inaep/informes/informe-inaep-2a-edicao.pdf) · [FAQ provisório Inaep](https://cep.unifei.edu.br/wp-content/uploads/2026/02/Perguntas-Respostas-Versao-1.1-de-19.02.2026.pdf)
- **LGPD:** "órgão de pesquisa" é órgão público ou **pessoa jurídica de direito privado sem fins
  lucrativos** com pesquisa na missão (art. 5º, XVIII). Só ele usa a base de estudo (art. 7º, IV;
  art. 11, II, "c"), sempre que possível com anonimização. O **art. 13** trata de estudos em saúde
  pública: dado tratado dentro do órgão, em **ambiente controlado e seguro**, com anonimização ou
  pseudonimização sempre que possível; resultado publicado nunca revela dado pessoal (§1º); o órgão
  é responsável pela segurança e **não pode transferir o dado a terceiro** (§2º). [comentário arts. 11–13](https://www.aurum.com.br/blog/lgpd-comentada/art-11-a-13-lgpd/) · [art. 13 §2º](https://www.aurum.com.br/blog/?p=32155) · [estudo técnico ANPD (Mattos Filho)](https://www.mattosfilho.com.br/unico/anpd-orgaos-pesquisa/)
- **Consequência para nós:** o oimpresso (com fins lucrativos) não pode ser o órgão de pesquisa nem
  o dono do banco. Pode ser **operador** dentro do ambiente controlado da controladora. Mesmo sem a
  base de estudo, um estudo com TCLE usa o **consentimento** (art. 11, I) como base — que é o que o
  código já faz.

### 1.3 Parceiros em SC (verificado nesta sessão)

| Instituição | O que achei | Situação |
|---|---|---|
| **UNISUL** (Tubarão / Palhoça) | Laboratório de Neurociências Experimental (LaNEx), linha de dor e inflamação; PPG em Ciências da Saúde (CAPES 5); **ensaios clínicos de fibromialgia já aprovados** (fotobiomodulação transcraniana, parecer Conep no ReBEC; neuroestimulação audiovisual) | **Melhor candidato.** Tem grupo, CEP próprio e experiência com fibromialgia. [RBR-7kv6z29](https://ensaiosclinicos.gov.br/rg/RBR-7kv6z29/attachment/18581) · [RBR-67c7n8g](https://ensaiosclinicos.gov.br/rg/RBR-67c7n8g) · [LaNEx (BrCris)](https://brcris.ibict.br/vivo/display/pers_50cd47cd-5c88-4067-b529-f6cd0927667c) |
| **UDESC** (Florianópolis, centro de ciências da saúde e do esporte) | Estudo de acupuntura, dor e qualidade de vida em fibromialgia, registrado no ReBEC | Candidato secundário (fisioterapia / atividade física). [RBR-9p7sw9d](https://ensaiosclinicos.gov.br/rg/RBR-9p7sw9d/attachment/34194) |
| **UFSC** | Dissertação de psicologia sobre fibromialgia e etnografia em antropologia; **não achei grupo clínico de fibromialgia** | A conferir com contato direto |
| **UNESC** (Criciúma) | Busca não confirmou grupo de dor ou fibromialgia | A conferir; vale pela proximidade com a AGFESC |

Caminho concreto: procurar o PPG em Ciências da Saúde da UNISUL pelo LaNEx; pedir uma reunião com
o protocolo 11 e o dicionário de dados atual (já gerado pelo `ExportacaoEstudo`) como material.

## 2. Inventário no código (medido nesta sessão, árvore local)

| Capacidade | Onde | Situação |
|---|---|---|
| Estudo (título, nº do parecer, versão do protocolo, versão do TCLE, datas, travamento) | `Modules/Fisio/Entities/Study.php` (64 ln); migração `2026_11_11_000700_create_fisio_studies_and_research_consent.php`; travamento `2026_11_11_000730_add_lock_to_fisio_studies.php` | **Pronto** (P-04) |
| Participante com código aleatório `P-XXXXXX` que não deriva de nome nem CPF | `Services/Pesquisa/EstudoService.php:247-260` (`novoCodigo`, `random_int`) | **Pronto** |
| Momentos com janela e pendências | `EstudoService.php:154` (`pendencias`), `:214` (`avaliacoesAbertas`); `Entities/StudyMoment.php` | **Pronto** |
| Consentimento de pesquisa **por estudo**, separado de `treino_ia` | `Services/Consentimentos.php:19,31`; `Config/config.php:87-91` (`treino_ia`, `pesquisa` fora da lista genérica) | **Pronto** (P-02); teste `FisioConsentimentoPesquisaTest` (4 casos) |
| Instrumentos de fibromialgia (ACR 2016, FIQR, PGIC, sentar-levantar) com versão gravada | migração `2026_11_11_000720_add_fibromialgia_to_fisio_questionnaires.php:28,31`; `Config/config.php:71-73` | Código pronto; **desligado em produção** até licença (`instrumentos_liberados` vazio fora de local/staging/testing) |
| Exportação sem identificação, formato longo, `NA` nunca zero, respeita travamento | `Services/Pesquisa/ExportacaoEstudo.php` (169 ln): `momentos` `:59`, `diario` `:94`, `participantes` `:124`, `dicionario` `:137` | **Pronto** (P-07); 4 casos em `FisioExportacaoEstudoTest` |
| Exportação registrada no log | `Http/Controllers/PesquisaController.php:187` (`activity('fisio')`) | **Pronto** |
| Permissão própria do pesquisador | `PesquisaController.php:36` (`fisio.pesquisa`), `:334`; `DataController.php:80,142` | **Pronto**; nenhuma nasce concedida |
| Eventos adversos a partir de crise e alerta de dor | `Services/Pesquisa/EventosAdversos.php` (124 ln) | **Pronto** (P-06) |
| Assistente de IA só com dado sem identificação, desligado por padrão | `Services/Pesquisa/AssistentePesquisa.php` (131 ln); `Config/config.php:99-104` | **Pronto** (P-08) |
| Redator de PII (CPF, CNPJ, telefone etc.) | `app/Support/Privacy/PiiRedactor.php` (266 ln): `redact` `:69`, `detect` `:218`, `redactArray` `:240` | Existe; **não é usado pelo Fisio** (0 ocorrências em `Modules/Fisio`). Serve para texto livre, não para desidentificar tabela |
| Exportação do prontuário (para o paciente) | `Services/ProntuarioExportacao.php:62` | Existe; é dado identificado, outro uso |

Total de testes da área de pesquisa no Fisio: **29 casos `it(` em 7 arquivos**
(Estudo 6, Assistente 6, Exportação 4, Consentimento 4, Evento adverso 3, Cobrança 3, Tela 3).

**O que falta (o buraco real da Onda 4):**

1. **Estudo só existe dentro de uma empresa (a clínica).** A ADR 0457 D4 manda a controladora ser a
   universidade ou uma entidade sem fins lucrativos, e o D11 pede vários polos. Hoje não há como
   juntar polos sem consulta entre empresas, que a ADR 0093 proíbe.
2. **O "liga só com CEP" não é trava, é campo.** `cep_opinion_number` é `required|string|max:60`
   (`PesquisaController.php:93`); qualquer texto passa. Não há trava que impeça incluir participante
   sem parecer conferido.
3. **Sem k-anonimato.** A exportação hoje não leva demografia nenhuma — por isso é segura —, mas um
   registro de polos vai precisar de polo, faixa etária e sexo, e aí célula pequena reidentifica.
4. **Sem painel agregado por polo** (exigência do selo D11: "publicar os números agregados do polo").
5. **Sem comitê de acesso** nem registro de pedido de dados.

## 3. Desenho proposto

### 3.1 Quem é dono de quê

| Peça | Empresa (`business_id`) | Controladora LGPD |
|---|---|---|
| Estudo local + participantes + chave código↔paciente | do **polo** (clínica ou associação com atendimento) | o polo |
| Registro central (protocolo, polos credenciados, pacotes recebidos, pedidos de dados) | da **controladora** (universidade ou entidade sem fins lucrativos com pesquisa no estatuto) | a controladora |
| Software | — | oimpresso, operador, com contrato de operador com cada uma |

### 3.2 Como o dado anda (sem consulta entre empresas)

1. A controladora cadastra o **Protocolo** (nº CAAE, versão, TCLE aprovado, variáveis, momentos,
   instrumentos) na empresa dela.
2. Cada polo credenciado **adere** ao protocolo: cria o estudo local espelho (o `Study` que já
   existe), com o mesmo código de protocolo. A adesão é um ato do polo.
3. O polo inclui participantes com o TCLE daquele estudo (fluxo atual).
4. Periodicamente, o usuário do polo com `fisio.pesquisa` gera um **pacote**: os CSVs do
   `ExportacaoEstudo` + código do polo + faixas demográficas, passados pela regra de k-anonimato.
   O pacote é **empurrado** para a empresa da controladora (um registro de entrada com hash do
   arquivo). É o mesmo princípio da ADR 0457 D3: dado sai quando o dono manda, nunca por consulta
   da outra empresa.
5. A controladora junta os pacotes e só ela libera dado a pesquisadores, por pedido aprovado.

### 3.3 Consentimento

- **Cuidado** (prontuário, portal, WhatsApp): consentimentos de sempre, sem relação com pesquisa.
- **Pesquisa**: por estudo, com a versão do TCLE (já existe). Acrescentar no TCLE modelo duas
  caixas separadas: (a) participar do estudo; (b) permitir que o dado sem identificação entre no
  **registro** para estudos futuros aprovados pelo comitê. Recusar (b) não impede (a).
- Revogar pelo portal tira do estudo dali em diante (já existe) e marca o participante para sair
  dos **próximos** pacotes; o que já foi enviado segue o TCLE.

### 3.4 Desidentificação (k mínimo)

- Nunca sai: nome, CPF, telefone, data de nascimento, data do calendário (já é assim), texto livre
  (motivo de saída já fica fora, `ExportacaoEstudo.php:123`).
- Quase-identificadores permitidos: polo, faixa etária de 10 anos, sexo. Regra: **k ≥ 5** — se uma
  combinação polo × faixa × sexo tiver menos de 5 participantes, a faixa vira "outras" e, se ainda
  ficar abaixo, o sexo vira `NA`. Valor de k na config, nunca abaixo de 5.
- A série diária (dor, crise, adesão) é longitudinal e pode identificar por padrão raro; por isso o
  pacote vai para **ambiente controlado** da controladora (art. 13), não para download aberto.
- `PiiRedactor` entra só como rede de segurança sobre qualquer coluna de texto que um dia apareça.

### 3.5 Painel agregado por polo (ligação com o selo D11)

- Por polo: participantes ativos, % com questionário em dia, adesão média, mediana de dor, nº de
  eventos adversos revisados. **Supressão de célula pequena**: número abaixo de 5 aparece como "<5".
- Visível para o polo e para a rede; uma versão pública anual (como o relatório da fibrose cística).
- É **qualidade de coleta**, não ranking de dor entre polos (D8 proíbe ranking de dor).

### 3.6 Comitê de acesso

- Composição sugerida para a controladora decidir: pesquisador da universidade, um representante
  dos polos, um representante dos pacientes (associação), o encarregado de dados da controladora.
- Pedido de dado no sistema: projeto, parecer do CEP do pedinte, lista de variáveis, prazo, termo
  de uso assinado; decisão registrada; liberação só das variáveis aprovadas; publicação dos pedidos
  aprovados (título e instituição).
- Indústria: fluxo separado e público, sempre pela controladora (D8).

### 3.7 Passo a passo para o CEP (o que é da clínica e da universidade, não do software)

1. Escolher a universidade e o pesquisador responsável (sugestão: UNISUL/LaNEx).
2. Decidir a controladora: a própria universidade, ou a Uniafibro se o estatuto disser pesquisa
   (ADR 0457 D4); assinar contrato de operador com o oimpresso.
3. Escrever o protocolo de **registro observacional prospectivo** (objetivo, população, instrumentos
   do Italian Registry como base: FIQR + escala de sintomas; momentos; plano de análise).
4. Escrever o TCLE com as duas caixas (3.3) e o termo de compromisso de uso de dados.
5. Anexar o dicionário de dados (o `dicionario` do `ExportacaoEstudo`) e a descrição de segurança
   (isolamento por empresa, log de exportação, k ≥ 5).
6. Submeter pela **Plataforma Brasil** ao CEP da instituição proponente (fluxo da transição Sinep;
   conferir a nota técnica vigente na data).
7. Cada polo coparticipante entra como centro; o CEP do polo, se houver, aprecia.
8. Com o parecer aprovado, o nº entra no Protocolo e a trava do PR-02 libera a inclusão.
9. Licença do FIQR para uso comercial (Mapi) antes de ligar `instrumentos_liberados` em produção.

### 3.8 PRs (≤300 linhas cada, nesta ordem)

| # | PR | Linhas est. | Depende de |
|---|---|---|---|
| PR-01 | ADR curta: "registro de pesquisa multicêntrico por pacote empurrado" (emenda a ADR 0437 §7 só nesse ponto, citando D3/D4 da 0457) | ~120 | ADR da onda 1 (transferência por consentimento) |
| PR-02 | Trava de CEP: estudo nasce `aguardando_cep`; incluir participante exige parecer conferido (formato CAAE validado + data + quem conferiu); teste que tenta incluir sem parecer e recebe recusa | ~200 | — |
| PR-03 | Regra de k-anonimato como serviço puro (faixa → "outras" → `NA`), k da config com piso 5; testes de fronteira (4, 5, 6 participantes) | ~220 | — |
| PR-04 | Protocolo + adesão do polo: tabela de protocolo na empresa da controladora; `Study` ganha `protocol_code` e `polo_code`; teste de isolamento 98×99 | ~280 | PR-01 |
| PR-05 | Pacote empurrado: polo gera pacote (CSVs + faixas via PR-03 + hash), entrada registrada na empresa da controladora; `activity_log` nos dois lados; teste que prova que a controladora não lê nada do polo | ~300 | PR-03, PR-04 |
| PR-06 | Painel agregado por polo com supressão "<5" | ~250 | PR-04 |
| PR-07 | Pedidos de dados + comitê (pedido, decisão, liberação só das variáveis aprovadas, lista pública) | ~300 | PR-05 |
| (texto) | TCLE modelo com as duas caixas + dicionário de dados atualizado (doc, não código) | — | PR-05 |

Tudo nasce desligado por configuração da empresa; nada liga em produção sem PR-02 satisfeito.

## 4. Teste: atende ao pedido de [W]?

| Pedido de [W] | Como atende | Critério de aceite verificável |
|---|---|---|
| "conseguir fazer as pesquisas" | O estudo local já existe; PR-02 a PR-07 transformam em registro de vários polos com dono legal e CEP | (a) Um estudo com parecer cadastrado inclui participante; sem parecer, recusa (teste PR-02). (b) Exportação de um estudo fictício (tenant 98) sai sem nome/CPF/telefone/data e com `NA` em dia vazio (teste já existe, `FisioExportacaoEstudoTest`). (c) Protocolo submetido na Plataforma Brasil com parecer aprovado — **fora do software, depende da universidade** |
| "integrar tudo" | Cada polo (clínica, associação com atendimento) adere ao mesmo protocolo; dado sobe por pacote empurrado; painel por polo alimenta o selo D11 | (a) Dois polos fictícios (98 e 99) enviam pacotes e a controladora vê os dois juntos, sem nenhuma query com `business_id` de outra empresa (teste PR-05). (b) Painel mostra "<5" quando a contagem é 4 (teste PR-06). (c) Paciente que revoga não aparece no pacote seguinte |
| "dados do Argus" | **Só com termo assinado com a FCEE** (ADR 0457 D5) e autorização dela para pesquisa, mais menção no protocolo aprovado pelo CEP | Critério de aceite hoje: **nenhum dado do Argus entra no registro**. O registro não tem importador do Argus e não terá até existir o termo. Verificável: `grep` por Argus nos serviços de pesquisa = 0 |

### O que [W] **não** poderá fazer

- **O oimpresso não pode ser dono do banco de pesquisa.** Empresa com fins lucrativos não é órgão de
  pesquisa (LGPD art. 5º XVIII); e o art. 13 §2º proíbe o órgão de pesquisa transferir o dado a
  terceiro. O oimpresso opera o sistema, não decide sobre o dado.
- **Não pode usar os dados de pesquisa para treinar IA própria nem vendê-los.** Treino de IA é
  finalidade separada, desligada por padrão (`treino_ia`), e a venda é proibida pela ADR 0457 D8.
- **Não pode juntar dados de clínicas consultando um banco no outro.** Só por pacote que o polo envia.
- **Não pode tirar dado do Argus** com o login da associação, nem usar no estudo sem termo e sem
  autorização da FCEE (D5).
- **Não pode começar a coletar para o estudo antes do parecer do CEP.** O atendimento comum segue;
  a pesquisa não.
- **Não pode ligar o FIQR em produção** antes da licença comercial (Mapi).

### O que é possível

- Ser o **operador** de um registro nacional de fibromialgia cujo dono é uma universidade ou a rede
  sem fins lucrativos — exatamente o modelo da fibrose cística e do registro italiano.
- Oferecer a universidades um dado diário de vida real em português que a literatura diz faltar
  (etapa 07 §8), com custo de coleta zero para o pesquisador.
- Ser contratado (pela controladora) para operar estudos, com a parceria publicada (D8).
- Usar o painel agregado e as publicações como **barreira de entrada** honesta (ADR 0457, Justificativa).

## Aprendizados / pegadinhas

- A etapa 07 está marcada "proposta, nada implementado" no cabeçalho, mas P-02 a P-08 **estão no
  código** (Study*, Pesquisa/*, 29 testes). O cabeçalho do `07-pesquisa-fibromialgia.md` está
  desatualizado; atualizar quando alguém tocar o arquivo (não toquei: fora do escopo desta sessão).
- `cep_opinion_number` livre é o ponto mais fácil de esquecer: sem a trava do PR-02, "ligada só
  depois de um CEP aprovado" é promessa, não comportamento.
- Medido em árvore local, sem git (o ambiente desta sessão não é repositório); números de linha
  podem andar.
