---
date: "2026-11-28"
topic: "Onda 5 da ADR 0457: pesquisa de requisitos e minutas dos pedidos de integração (FCEE/Argus, RNDS, Anvisa, universidade)"
authors: ["C"]
related_adrs:
  - "0457-plataforma-dor-cronica-associacao-associado-integracoes"
  - "0450-fisio-notificar-componente-clinico-classe-ii-anvisa"
outcomes:
  - "Requisitos confirmados (com fonte) do credenciamento RNDS, do compartilhamento com poder público (LGPD arts. 26/27), da consulta à Anvisa e do Meu SUS Digital"
  - "Quatro minutas prontas para assinar, com campos [ENTRE COLCHETES] para o [W] preencher"
  - "Tabela de teste: o que cada pedido do [W] consegue e o que não consegue"
---

# Onda 5 — pedidos de integração

## TL;DR

Quatro pedidos estão redigidos abaixo, prontos para preencher e assinar: (1) ofício da AGFESC à FCEE
pedindo termo aditivo ao ACT 10.542/2026; (2) roteiro e texto para o **estabelecimento de saúde**
pedir o credenciamento na RNDS, com o oimpresso como integrador; (3) consulta de enquadramento à
Anvisa; (4) convite a uma universidade para ser controladora da pesquisa. Não há pedido de Login
gov.br, e a nota no fim diz por quê. Nenhum nome, CNPJ, CPF ou número de processo foi inventado:
o que falta está [ENTRE COLCHETES], e o que não pude confirmar está marcado **[CONFIRMAR]**.

A conclusão mais importante da tabela de teste: **nenhum registro ou homologação dá exclusividade**.
O que dá vantagem é a rede e o selo da D11.

---

## 1. O que a pesquisa confirmou (2026-11-28)

### 1a. Credenciamento na RNDS

| Requisito | Situação | Fonte |
|---|---|---|
| Canal: Portal de Serviços do DATASUS (`servicos-datasus.saude.gov.br`) | Confirmado | [infográfico DATASUS](https://docs.bvsalud.org/multimedia/2021/11/9493/infogrficoacessoarndsviaportaldeservios.pdf) · [treinamento COSEMS-SC 2024](https://cosemssc.org.br/wp-content/uploads/2024/08/Treinamento-Portal-de-Servicos-Solicitacoes-de-Credenciais-de-acesso-2024-SUS_Digi.pdf) |
| Conta gov.br de quem faz o pedido (responsável do estabelecimento) | Confirmado | mesmas fontes |
| Certificado digital ICP-Brasil, enviado em `.pfx` ou `.cer`; o material cita "A1 ou certificado de chave pública ICP-Brasil" | Confirmado o A1. **A3 não confirmado** — o certificado é usado pelo sistema para autenticar na API, o que na prática pede A1 (arquivo instalável no servidor). [CONFIRMAR A3] | mesmas fontes |
| Informar o CNES do estabelecimento, o gestor responsável e os serviços que vai usar | Confirmado | infográfico DATASUS |
| Duas fases: homologação (testes, com evidências em PDF/PNG até 10 MB) e depois pedido de credencial de produção | Confirmado | treinamento COSEMS-SC 2024 |
| "Identificador do solicitante" gerado no Portal, usado na integração | Confirmado que existe (o guia mostra onde o gestor o localiza) | [material UFG sobre RNDS](https://repositorio.bc.ufg.br//bitstreams/4ca0c466-571d-40da-8041-e6bd03edd515/download) |
| Token de acesso obtido por serviço de autenticação com o certificado; cada requisição informa o profissional responsável | Confirmado o token. **O cabeçalho exato com o CNS/CPF do profissional não foi conferido no guia vigente** [CONFIRMAR no Guia de Integração] | material UFG · [Guia de Integração RNDS](https://rnds-guia.prod.saude.gov.br/) |
| Perfis FHIR nacionais publicados no Simplifier (`redenacionaldedadosemsaude`), derivados do BR-Core | Confirmado | [perfil RNDSProfissional no Simplifier](https://simplifier.net/redenacionaldedadosemsaude/rndsprofissional/$downloadsnapshot?format=xml) |
| O paciente é identificado pelo CNS; o integrador usa o serviço de consulta de paciente para obter o CNS a partir do CPF | Confirmado | [Modelos de Informação na RNDS, COSEMS-SC](https://www.cosemssc.org.br/wp-content/uploads/2022/09/Modelos-de-Informacao-na-RNDS.pdf) |
| Estabelecimentos privados podem enviar dados à RNDS, seguindo os modelos padronizados | Confirmado | [Decreto 12.560/2025](https://legis.senado.leg.br/norma/41155564/publicacao/41160178) · [Migalhas sobre o decreto](https://www.migalhas.com.br/depeso/437099/dados-em-saude-publica-e-a-oportunidade-do-decreto-12-560-25) |

**Limite que muda a expectativa.** A RNDS só aceita os **modelos de informação já publicados**
(vacina, exame laboratorial, sumário de alta, atendimento clínico, regulação, entre outros). Diário
de sintomas e questionários de dor **não têm modelo publicado** que eu tenha encontrado
[CONFIRMAR na lista de modelos do Guia]. E a **leitura** do histórico por um estabelecimento privado
por API não ficou confirmada: o acesso documentado do profissional ao histórico é pela plataforma
SUS Digital Profissional. [CONFIRMAR quais serviços de consulta estão abertos a privado].

### 1b. Termo com a FCEE (compartilhamento com fundação estadual)

| Ponto | Situação | Fonte |
|---|---|---|
| LGPD art. 26: uso compartilhado pelo poder público só para finalidade específica de política pública ou atribuição legal; §1º veda transferir dado a entidade privada, salvo exceções; §2º manda **comunicar à ANPD** os contratos e convênios | Confirmado | [Confidata, LGPD comentada arts. 26-28](https://confidata.com.br/blog/lgpd-comentada-16-compartilhamento-poder-publico) · [Migalhas](https://www.migalhas.com.br/coluna/migalhas-de-protecao-de-dados/416607/algumas-reflexoes-sobre-o-conceito-de-uso-compartilhado-de-dados) |
| LGPD art. 27: comunicação/uso compartilhado do poder público para privado exige consentimento, salvo as dispensas da lei, com comunicação à ANPD | Confirmado no sentido geral; a leitura exata de qual dispensa se aplica é jurídica [CONFIRMAR com a assessoria jurídica da FCEE] | mesma fonte |
| LGPD art. 11 §4º: veda uso compartilhado de dado de saúde para **vantagem econômica** | Confirmado — reforça a cláusula "sem repasse financeiro" | [Agenda Regulatória ANPD](https://www.gov.br/anpd/pt-br/assuntos/regulacao/agenda-regulatoria-1) |
| Guia orientativo da ANPD sobre tratamento pelo poder público (v2.0, jun/2023): formalização, objeto e finalidade, base legal, duração, transparência, segurança | Confirmado | [guia ANPD v2.0](https://privacidade.unicamp.br/arquivo/uploads/guia-poder-publico-anpd-versao-final/) |
| Regulamento da ANPD sobre uso compartilhado pelo poder público (arts. 26/27): consulta pública aberta em 28/10/2025, encerrada | Confirmado a consulta. **Publicação da resolução final não confirmada** [CONFIRMAR antes de assinar] | [Participa Mais Brasil](https://www.gov.br/participamaisbrasil/regulamento-sobre-o-uso-compartilhado-de-dados-pessoais-pelo-poder-publico) · [Teletime](https://teletime.com.br/28/10/2025/anpd-abre-consulta-sobre-compartilhamento-de-dados-por-orgaos-publicos/) |
| Decreto estadual de SC específico para compartilhamento com entidade privada | **Não encontrado.** O Decreto 282/2019 trata de compartilhamento **entre órgãos** do Estado, não com privado | [Decreto 282/2019](https://scti.sc.gov.br/wp-content/uploads/2024/12/Decreto282CompartilhamentoDados.pdf) |
| Base da CIPF: Lei estadual 18.928/2024, que alterou a Lei 17.292/2017; carteira emitida pela FCEE pelo app "FCEE Digital" desde dez/2024 | Confirmado | [NSC Total](https://www.nsctotal.com.br/?p=7369962) · [NSC Total, fevereiro roxo](https://www.nsctotal.com.br/?p=7430648) |
| O TJSC manteve a lei, mas o diagnóstico sozinho **não** garante enquadramento automático como pessoa com deficiência | Confirmado — o ofício não deve prometer "reconhecimento automático" | [TJSC](https://www.tjsc.jus.br/web/imprensa/-/tj-valida-lei-sobre-fibromialgia-e-autoriza-criacao-de-carteira-de-identificacao-em-sc) |

### 1c. Consulta à Anvisa

| Ponto | Situação | Fonte |
|---|---|---|
| Código de assunto **80272** — EQUIPAMENTO, Notificação de Software Médico Classe I e II; 80273 registro de família; 80274 registro | Confirmado | [tabela de códigos Anvisa](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2023/confira-a-documentacao-para-regularizar-dispositivos-medicos/codigos-de-assuntos-peticionamento.pdf) · [Legismap](https://legismap.com.br/conteudos/artigos-e-noticias/noticias-anvisa-em-22-09-2023) |
| A classe de risco do SaMD sai da **Regra 12 da RDC 751/2022**; a RDC 657/2022 trata da regularização do SaMD | Confirmado | [Anvisa, medical devices](https://www.gov.br/anvisa/en/regulation-of-products/medical-devices) · [RDC 657 perguntas e respostas](https://www.gov.br/anvisa/pt-br/assuntos/noticias-anvisa/2022/software-como-dispositivo-medico-perguntas-e-respostas/perguntas-respostas-rdc-657-de-2022-v1-01-09-2022.pdf/@@download/file) |
| Dúvidas de enquadramento são atendidas pelos canais de atendimento: Central **0800 642 9782**, formulário Fale Conosco (novo em 2025) e webchat | Confirmado | [newsletter Ouvidoria 2025](https://www.gov.br/anvisa/pt-br/canais_atendimento/ouvidoria/newletters-1/arquivos-newsletters-2025/newsletter-1-v4.pdf) · [Fale Conosco](https://www.gov.br/anvisa/pt-br/canais_atendimento/fale_conosco) |
| O COMEP (Comitê de Enquadramento) trata de **produto fronteira** (entre categorias, ex. medicamento × dispositivo); não é o canal para "meu software é ou não dispositivo" | Confirmado o escopo do COMEP; o canal para o nosso caso é o Fale Conosco | [webinar produtos fronteira](https://www.gov.br/anvisa/pt-br/assuntos/educacaoepesquisa/webinar/temas-transversais/arquivos/3053json-file-1) |
| A resposta do Fale Conosco é **orientação**, não ato vinculante | Inferência, coerente com o caráter do canal. [CONFIRMAR se há rito formal de consulta vinculante para SaMD] | — |

### 1d. Conecte SUS / Meu SUS Digital para privado

**Não confirmado.** O Meu SUS Digital é a interface do cidadão para os dados da RNDS e é regulado
pelo Decreto 12.560/2025; não encontrei API pública para aplicativo privado ler os dados do
cidadão, nem fluxo de "autorizar app terceiro". Fontes: [RNDS no gov.br](https://www.gov.br/saude/pt-br/composicao/seidigi/rnds) ·
[Agência Gov](https://agenciagov.ebc.com.br/noticias/202507/ministerio-da-saude-institui-rede-nacional-de-dados-em-saude-como-plataforma-oficial-de-integracao-de-dados-do-sus).
O caminho que funciona hoje é a porta (a) da D6: o próprio paciente traz o documento (PDF ou foto do
app) e a transcrição é conferida.

---

## 2. Os pedidos

> Convenção: tudo entre [COLCHETES] o [W] preenche. Nada aqui é número real.

### Pedido 1 — Ofício da AGFESC à Presidência da FCEE (termo aditivo ao ACT 10.542/2026)

```
[CIDADE], [DATA].

Ofício nº [NÚMERO]/[ANO] — AGFESC

À Senhora/Ao Senhor
[NOME DO(A) PRESIDENTE]
Presidente da Fundação Catarinense de Educação Especial — FCEE
Rua Paulino Pedro Hermes, 2785, Nossa Senhora do Rosário
São José/SC

Assunto: Proposta de termo aditivo ao Acordo de Cooperação Técnica nº 10.542/2026 —
troca de dados da Carteira de Identificação da Pessoa com Fibromialgia (CIPF).

Senhor(a) Presidente,

1. A Associação [NOME COMPLETO DA AGFESC], inscrita no CNPJ sob o nº [CNPJ], com sede em
Criciúma/SC, parceira desta Fundação no Acordo de Cooperação Técnica nº 10.542/2026, vem
respeitosamente propor a celebração de termo aditivo ao referido Acordo, com o objeto descrito
abaixo.

2. Objeto. Permitir a troca segura de dados, entre o sistema informatizado usado pela
Associação e o sistema da FCEE, restrita aos pedidos da CIPF que a própria Associação apoia
no âmbito do Acordo.

3. Finalidade. Reduzir retrabalho e erro de digitação no apoio à emissão da CIPF, permitir que
a Associação acompanhe a situação dos pedidos que ela mesma encaminhou e informar ao
associado o andamento do seu pedido. A troca não tem outra finalidade.

4. Dados mínimos (princípio da necessidade, art. 6º, III, da Lei 13.709/2018):
   a) da Associação para a FCEE: os dados e documentos do pedido de CIPF já exigidos pela
      FCEE, enviados com o consentimento do requerente;
   b) da FCEE para a Associação: apenas o número de protocolo, a situação do pedido
      (recebido, em análise, pendência, deferido, indeferido), a descrição da pendência e a
      data de validade da carteira, somente para os pedidos encaminhados pela Associação.
   Não se pede acesso a laudo, diagnóstico, CID ou qualquer outro dado do sistema da FCEE
   além dos listados.

5. Base legal. Execução de política pública prevista na Lei estadual nº 18.928/2024, que
alterou a Lei nº 17.292/2017, nos termos dos arts. 7º, III, 11, II, "b", 23, 26 e 27 da Lei
13.709/2018 (LGPD), e consentimento específico do titular colhido pela Associação no momento
do pedido. A Associação reconhece que a definição da base legal e das dispensas aplicáveis
cabe à análise jurídica da FCEE, e se coloca à disposição para ajustar o texto. Fica ciente
de que o termo deverá ser comunicado à Autoridade Nacional de Proteção de Dados, nos termos
do art. 26, § 2º, da LGPD.

6. Segurança. A Associação se compromete a:
   a) usar troca de dados por canal cifrado e autenticado, definido pela área de tecnologia
      da FCEE;
   b) nunca usar o login de acesso da Associação ao sistema da FCEE para extração automática
      ou cópia em massa;
   c) manter registro de quem acessou e quando, por pelo menos [PRAZO] anos;
   d) comunicar à FCEE, em até [PRAZO] horas, qualquer incidente de segurança;
   e) apagar os dados recebidos ao fim da finalidade ou do Acordo, salvo obrigação legal;
   f) indicar encarregado pelo tratamento de dados: [NOME E CONTATO DO ENCARREGADO].
   O sistema da Associação é fornecido por [RAZÃO SOCIAL DO FORNECEDOR], que atua como
   operador, sob contrato com cláusulas de proteção de dados.

7. Sem repasse financeiro. O aditivo não envolve transferência de recursos entre as partes,
nem qualquer uso dos dados para vantagem econômica (art. 11, § 4º, da LGPD). Os custos de
adequação técnica do lado da Associação ficam com a Associação.

8. Prazo. Vigência vinculada à do Acordo de Cooperação Técnica nº 10.542/2026.

9. A Associação propõe uma reunião técnica com as áreas jurídica e de tecnologia da FCEE para
detalhar o formato da troca e, se a Fundação preferir, apresenta minuta do aditivo.

Atenciosamente,

[NOME DO(A) PRESIDENTE DA AGFESC]
Presidente — [NOME COMPLETO DA AGFESC]
[TELEFONE] · [E-MAIL]
```

Observação para o [W]: enquanto o aditivo não sair, vale a D5 — o módulo Associação apoia por
dentro (conferência, checklist, rascunho) e a pessoa da associação lança no sistema da FCEE.

### Pedido 2 — Credenciamento na RNDS pelo estabelecimento de saúde parceiro

**Quem pede:** o estabelecimento de saúde (polo ou clínica) com CNES ativo. **Não** o oimpresso e
**não** a associação, salvo se a associação tiver CNES próprio de estabelecimento de saúde.

**Roteiro (o estabelecimento executa; o oimpresso apoia):**

1. Conferir o CNES ativo e atualizado do estabelecimento, com o responsável técnico cadastrado.
2. O responsável legal (ou gestor designado) cria ou usa a conta gov.br.
3. Obter certificado digital ICP-Brasil do estabelecimento (e-CNPJ A1, arquivo `.pfx`).
   [CONFIRMAR se A3 é aceito no fluxo atual].
4. No Portal de Serviços do DATASUS, abrir "Solicitar acesso" à RNDS, informando CNES, gestor
   responsável e os serviços pretendidos; anexar o certificado.
5. Guardar o **identificador do solicitante** gerado.
6. Homologação: o oimpresso, como software do estabelecimento, implementa os perfis FHIR do
   modelo escolhido (Simplifier `redenacionaldedadosemsaude`), roda os testes e gera as
   evidências (PDF/PNG, até 10 MB cada).
7. O estabelecimento anexa as evidências e pede a credencial de produção.
8. Em produção, cada envio identifica o profissional responsável (CNS/CPF)
   [CONFIRMAR o formato no Guia de Integração vigente].
9. Contrato entre o estabelecimento e o oimpresso como **operador** (LGPD art. 39), com
   instrução de tratamento, segurança e devolução dos dados.

**Antes de pedir, o estabelecimento precisa responder: que modelo de informação vai enviar ou
consultar?** Se não houver modelo publicado para o que se quer (diário de sintomas,
questionários), a RNDS não recebe. Ver 1a.

**Texto da solicitação (campo de justificativa do Portal, ou ofício de apoio):**

```
[RAZÃO SOCIAL DO ESTABELECIMENTO], CNES nº [CNES], CNPJ nº [CNPJ], solicita credencial de
acesso à Rede Nacional de Dados em Saúde, nos termos do Decreto nº 12.560/2025, para
[ENVIAR / CONSULTAR] registros do(s) modelo(s) de informação [NOME DO MODELO PUBLICADO],
relativos aos atendimentos de pessoas com dor crônica realizados neste estabelecimento.

O sistema próprio usado pelo estabelecimento é desenvolvido e mantido por
[RAZÃO SOCIAL DO FORNECEDOR], CNPJ nº [CNPJ DO FORNECEDOR], que atua como integrador e
operador de dados deste estabelecimento, sob contrato com cláusulas de proteção de dados.
O certificado digital ICP-Brasil informado é de titularidade do estabelecimento.

Responsável pela solicitação: [NOME], CPF [CPF], [CARGO], [E-MAIL], [TELEFONE].
Responsável técnico: [NOME], [CONSELHO E NÚMERO DE REGISTRO].
```

### Pedido 3 — Consulta à Anvisa sobre enquadramento do software

**Canal:** formulário Fale Conosco da Anvisa (ou 0800 642 9782 para abrir o protocolo). Assunto:
produtos para a saúde / software como dispositivo médico.

```
Assunto: Enquadramento sanitário de software — é dispositivo médico (SaMD)? Em que classe?

Empresa: [RAZÃO SOCIAL], CNPJ [CNPJ]. Contato: [NOME], [E-MAIL], [TELEFONE].

Solicitamos orientação sobre o enquadramento, à luz da RDC nº 751/2022 (Regra 12) e da RDC
nº 657/2022, do software descrito abaixo, que pretendemos oferecer a associações de pacientes,
a pacientes e a clínicas.

1. Uso pretendido
   a) Diário de sintomas preenchido pelo próprio paciente (intensidade da dor, sono, cansaço,
      humor, atividades), sem interpretação automática.
   b) Aplicação de questionários validados e de domínio público ou licenciados
      (ex.: [NOMES DOS QUESTIONÁRIOS]), com cálculo do escore total conforme o manual do
      instrumento, sem gerar diagnóstico, classificação de gravidade clínica ou alerta.
   c) Relatório para o profissional de saúde, com gráficos dos registros e escores no tempo,
      gerado somente quando o paciente autoriza.
   d) O software NÃO faz diagnóstico, NÃO sugere tratamento, NÃO ajusta dose, NÃO prioriza
      atendimento e NÃO usa inteligência artificial para decisão clínica. Toda conduta é do
      profissional.
2. Usuários: paciente (leigo), profissional de saúde e equipe administrativa da associação.
3. Ambiente: aplicação web, sem hardware dedicado.

Perguntas:
   Q1. Com o uso pretendido acima, o software é dispositivo médico? Se não, qual dispositivo
       da RDC nº 657/2022 fundamenta a dispensa?
   Q2. O cálculo do escore de questionário validado, sem interpretação, muda o enquadramento?
   Q3. O relatório para o profissional, só com gráficos dos dados informados pelo paciente,
       muda o enquadramento?
   Q4. Se for dispositivo médico, confirmam a classe (I ou II) e o código de assunto 80272
       (Notificação de Software Médico Classe I e II)?
   Q5. Se no futuro o software passar a exibir alertas (ex.: piora acima de um limite
       definido pelo profissional), em que classe passaria?

Ficamos à disposição para enviar descrição técnica e telas.
```

Observação: a resposta tende a ser orientação, não decisão vinculante [CONFIRMAR]. Guardar o
protocolo e a resposta no processo da ADR 0450.

### Pedido 4 — Ofício-convite a universidade parceira (controladora da pesquisa)

```
[CIDADE], [DATA].

À/Ao [PRÓ-REITORIA DE PESQUISA / COORDENAÇÃO DO PROGRAMA]
[NOME DA UNIVERSIDADE]
[ENDEREÇO]

Assunto: Convite para parceria de pesquisa sobre dor crônica — universidade como controladora
dos dados e proponente perante o CEP.

Prezados(as),

1. A [NOME DA ASSOCIAÇÃO OU REDE], inscrita no CNPJ [CNPJ], que reúne pessoas com fibromialgia
e outras condições de dor crônica em [ABRANGÊNCIA], convida esta universidade a coordenar
pesquisa sobre [TEMA — ex.: evolução da dor e da qualidade de vida em pessoas atendidas por
associações de pacientes].

2. Papel proposto para a universidade:
   a) ser a controladora dos dados da pesquisa (LGPD, art. 5º, VI e art. 7º, IV / art. 11, II, "c");
   b) ter pesquisador(a) responsável vinculado(a): [A DEFINIR PELA UNIVERSIDADE];
   c) submeter o protocolo ao Comitê de Ética em Pesquisa, nos termos da Lei nº 14.874/2024,
      e só iniciar a coleta após parecer favorável;
   d) definir o termo de consentimento e o plano de anonimização.

3. Papel da associação: divulgar o estudo aos associados, sem pressão para participar e sem
condicionar nenhum serviço à participação; apoiar o recrutamento conforme o protocolo aprovado.

4. Papel do fornecedor do sistema ([RAZÃO SOCIAL DO FORNECEDOR], CNPJ [CNPJ]): operador de
dados, sob instrução escrita da universidade, sem acesso a dado identificado além do
necessário para operar o sistema e sem uso próprio dos dados.

5. Regras propostas: participação voluntária; consentimento específico para a pesquisa,
separado do uso da plataforma; dados entregues à equipe de pesquisa sem identificação;
publicação dos resultados em acesso aberto e devolução aos participantes em linguagem simples;
nenhuma venda de dados; parceria e eventuais financiamentos publicados.

6. Conflito de interesse declarado: [DESCREVER O VÍNCULO ENTRE A ASSOCIAÇÃO/REDE E O
FORNECEDOR DO SISTEMA, conforme a D9 da ADR 0457].

7. Propomos reunião para apresentar a plataforma e discutir o desenho do estudo.

Atenciosamente,

[NOME], [CARGO]
[ASSOCIAÇÃO OU REDE] · [E-MAIL] · [TELEFONE]
```

### Nota — por que não há pedido de Login gov.br

A integração com a identidade gov.br é exclusiva de órgão público, pedida por gestor público e com
o sistema em domínio gov.br; sistema de mercado não recebe (FAQ do Ecossistema da Identidade
Digital gov.br, já citado na ADR 0457). Pedir seria trabalho perdido.

**Alternativa:** login próprio (link + PIN, como no portal do Fisio). Quando um órgão público for
parceiro e já tiver o gov.br no sistema dele, o paciente entra pelo sistema do órgão e o dado
chega ao nosso por troca autorizada pelo paciente (D3), não por login gov.br no oimpresso.
Observação de passagem: a conta gov.br **é** usada no credenciamento RNDS, mas pela pessoa
responsável do estabelecimento ao entrar no Portal do DATASUS, não como login dos nossos usuários.

---

## 3. Teste: os pedidos do [W] são atendidos?

| Pedido do [W] | Integração que responde | Atende? | Depende de quem / prazo típico |
|---|---|---|---|
| "Dados do Argus" | Pedido 1 (aditivo ao ACT 10.542/2026) | **Em parte.** Atende troca de situação dos pedidos de CIPF que a própria associação encaminhou. **Não** atende acesso amplo ao Argus nem uso em pesquisa sem autorização da FCEE + CEP (D5) | FCEE (jurídico, TI e Presidência) e comunicação à ANPD. Prazo: não encontrei referência [CONFIRMAR]; termo entre órgão público e associação costuma levar meses |
| "Consultas e histórico integrados" | D6: (a) paciente traz, (b) clínicas da plataforma, (c) RNDS via estabelecimento, (d) contrato | **Em parte.** (a) e (b) atendem já. (c) depende de modelo publicado e de serviço de consulta aberto a privado [CONFIRMAR]; diário e questionários não têm modelo RNDS conhecido. Meu SUS Digital não tem API para app privado (não confirmado) | Estabelecimento com CNES + certificado ICP-Brasil + DATASUS. Prazo: homologação depende do nosso desenvolvimento; aprovação de produção pelo DATASUS sem prazo publicado [CONFIRMAR] |
| "Registrar na Anvisa" | Pedido 3 (consulta) e depois notificação 80272 (ADR 0450) | **Sim, para o componente clínico, se for dispositivo.** Associação, diário sem interpretação e carteira podem nem ser dispositivo (D7). A notificação exige empresa com responsável técnico e sistema de qualidade — não é só preencher formulário | Anvisa. Resposta do Fale Conosco sem prazo vinculante; notificação classe I/II depende de AFE/boas práticas aplicáveis [CONFIRMAR exigências da empresa fabricante de software] |
| "Só meu sistema homologado" | Nenhuma | **Não.** Homologação na RNDS e notificação na Anvisa **não dão exclusividade**: qualquer software que cumpra os requisitos pode ter o mesmo. A FCEE também não pode, por regra de administração pública, dar exclusividade a um fornecedor privado num termo com associação | — O que dá vantagem real: a **rede** (associações usando a mesma plataforma, dados comparáveis) e o **selo da D11**, dado pela rede, que exige o registro com os questionários comuns. O selo é da rede, não do oimpresso, e o conflito de interesse precisa estar declarado (D9) |

---

## 4. Pendências [CONFIRMAR]

1. Se o certificado A3 é aceito no Portal de Serviços do DATASUS.
2. Formato exato do cabeçalho de profissional nas requisições RNDS (Guia de Integração vigente).
3. Lista de modelos de informação publicados e se há serviço de **consulta** aberto a estabelecimento privado.
4. Se a resolução da ANPD sobre uso compartilhado pelo poder público (arts. 26/27) já foi publicada.
5. Qual dispensa do art. 27 a FCEE vai adotar (ou se prefere consentimento).
6. Se a Anvisa tem rito de consulta vinculante para enquadramento de SaMD.
7. Exigências de empresa (AFE, boas práticas) para notificar software classe I/II.
8. Prazos típicos (FCEE, DATASUS, Anvisa) — nenhum encontrado publicado.
