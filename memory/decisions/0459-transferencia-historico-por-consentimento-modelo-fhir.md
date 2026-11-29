---
slug: 0459-transferencia-historico-por-consentimento-modelo-fhir
number: 459
title: "Transferência do histórico do paciente por ordem dele, entre empresas, em pacote HL7 FHIR: nunca consulta, sempre cópia enviada, com aceite no destino, revogação e auditoria que não se apaga"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-11-28"
module: null
quarter: 2026-Q4
tags: [fibromialgia, nucleo-paciente, consentimento, lgpd, fhir, rnds, portabilidade, multi-tenant, fisio]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
  - 0093-multi-tenant-isolation-tier-0
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0450-fisio-notificar-componente-clinico-classe-ii-anvisa
  - 0451-associacoes-rede-uniafibro-area-de-membros
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
pii: false
review_triggers:
  - "o oimpresso entrar como integrador de um estabelecimento na RNDS (onda 5 da ADR 0457)"
  - "um sistema de fora da plataforma pedir para enviar ou receber histórico (porta d da ADR 0457 D6)"
  - "a consultoria LGPD definir prazo de guarda ou cifragem diferente do previsto aqui"
  - "o pacote passar a carregar dado que alguém interprete (vira questão da ADR 0450/0458)"
  - "a HL7 tornar Consent normativo ou a RNDS publicar perfil de Consent"
---

# ADR 0459 — Transferência do histórico por ordem do paciente, em HL7 FHIR

> **Status `proposto`.** É a ADR técnica que a ADR 0457 exige antes de qualquer código (D3, D6 e
> onda 1 da D10). Canonizada a partir do rascunho
> `memory/decisions/proposals/2026-11-28-transferencia-consentimento-fhir.md`, revisado e corrigido.
> Merge por [W] = aceitar o desenho. Nenhum código entra com esta ADR.
>
> Marcação usada no texto: **[a conferir]** = fato não confirmado nesta revisão; precisa de checagem
> no PR indicado antes de virar código.

## Contexto

O paciente quer que o histórico dele (consultas, diário da dor, questionários, exames, laudos) vá
junto quando troca de clínica, quando se associa e para o próprio app. Cada clínica e cada associação
é uma **empresa separada** (`business_id`), e a ADR 0093 proíbe uma empresa consultar dado de outra.

A ADR 0457 resolveu o conflito em princípio:

- **D3:** os dados seguem separados por empresa; o que circula é uma **transferência explícita,
  autorizada pelo paciente**, por destinatário e finalidade, revogável e auditada.
- **D4:** a clínica controla o prontuário, a associação o cadastro da associada, o paciente o registro
  pessoal; o oimpresso é só operador.
- **D6:** consultas chegam por quatro portas (paciente por foto, clínicas da plataforma, RNDS, outros
  sistemas por contrato) e o modelo interno de dado clínico segue **HL7 FHIR** desde a primeira tabela
  nova.

A ADR 0458 acrescenta um consumidor: o módulo de apoio ao diagnóstico usa respostas a questionários
para **pré-preencher** o que o médico confirma (D2), e lista o Núcleo do paciente entre as peças que
ficam **fora** do dispositivo regulado (D3). Os registros dele são de inclusão apenas (D8).

O que funcionou no mundo foi envio ponto a ponto autorizado pelo titular, com o titular vendo quem
recebeu (Apple Health Records, Blue Button 2.0, log da Estônia). O que falhou foi **coleta central sem
pergunta clara** (care.data na Inglaterra, opt-out da Austrália). Pesquisa com fontes:
`memory/sessions/2026-11-28-onda1-consentimento-fhir.md`. O código hoje não tem nada de FHIR; tem
consentimento (`assoc_consentimentos`), token (`PortalTokenService`) e link + PIN do portal do Fisio
para reaproveitar.

## Decisão

**Nunca consulta. Sempre cópia enviada por ordem do titular.** A empresa de destino nunca lê tabela
da empresa de origem; quem dispara é o paciente, no portal da origem; sai um pacote FHIR fechado com
só o que ele marcou; o pacote chega pendente e só vira dado do destino quando alguém de lá aceita;
cada passo grava auditoria que não se apaga, nas duas pontas, e o paciente vê quem recebeu o quê.

1. **D1 — Módulo novo `Modules/NucleoPaciente`** (nome provisório; o nome final é de [W]). É a peça
   "Núcleo do paciente" da ADR 0457 D2, com pacote próprio no superadmin. Fisio, Associações,
   DiagnosticoFibro e as próximas peças **usam** o núcleo; o núcleo **não** depende delas e **não lê**
   tabela de outro módulo — elas entregam dado por adaptador (D4).

2. **D2 — Seis tabelas, todas com `business_id` indexado + FK** (ADR 0093 Garantia 1) e entidade com
   escopo global por empresa (Garantia 2):

   | Tabela | Mora em | Para quê | Regra dura |
   |---|---|---|---|
   | `np_consentimentos` | origem | a ordem do paciente: destino, finalidade, tipos de dado, período dos dados, validade, versão do texto mostrado | revogar preenche `revoked_at`; trigger recusa DELETE (padrão `assoc_consentimentos`) |
   | `np_convites` | destino | código curto (QR ou 8 caracteres) que o destino gera para o paciente levar, com o `business_id` do destino assinado dentro | só hash no banco; vence em 7 dias; uso único (padrão `PortalTokenService`) |
   | `np_envios` | origem | cada pacote que saiu: consentimento, lista de recursos, `sha256`, situação | só inclusão; situação muda por linha nova de evento, não por UPDATE |
   | `np_recebimentos` | destino | o pacote que chegou, pendente de aceite; JSON original guardado como prova | aceite ou recusa grava quem e quando; conteúdo não muda |
   | `np_recursos_fhir` | a empresa dona do dado | recurso FHIR materializado (JSON), com `resource_type`, `fhir_id`, `versao`, paciente local e `origem_envio_id` | trigger recusa UPDATE de conteúdo e DELETE; correção é versão nova (padrão adendo do Fisio) |
   | `np_auditoria` | cada ponta grava a sua | convite criado, consentimento dado/revogado, envio, aceite, recusa, download, leitura pelo paciente | trigger recusa UPDATE e DELETE |

   **Não existe paciente global.** A mesma pessoa existe uma vez em cada empresa. Quem liga uma ponta
   à outra é o próprio paciente, ao entregar o convite. O sistema **nunca** casa pessoas entre empresas
   por CPF, CNS ou nome.

   `np_recursos_fhir` e `np_recebimentos` guardam dado de saúde (LGPD art. 11). **Cifrar o JSON em
   repouso com chave por empresa** é a intenção; o mecanismo (cast `encrypted` do Laravel ou outro) é
   **[a conferir]** no PR 1, porque muda o que dá para indexar.

3. **D3 — Um único ponto escreve em duas empresas.** O job `TransferenciaPorConsentimento` recebe
   `$businessOrigemId`, `$businessDestinoId` e `$consentimentoId` no construtor (Garantia 3) e:
   1. relê o consentimento **na origem**, vigente e não revogado (se revogado: não envia e audita);
   2. monta o `Bundle` só com os tipos e o período do consentimento, pelos adaptadores;
   3. grava `np_envios` na origem e `np_recebimentos` no destino;
   4. grava `np_auditoria` nas duas.

   É o único lugar com `withoutGlobalScopes()` cruzando empresas, com o comentário
   `// SUPERADMIN: transferência ordenada pelo titular (ADR 0457 D3, ADR 0459 D3)`. O destino é
   **sempre** o do convite assinado, nunca um id vindo de formulário ou de requisição. O job só
   **escreve** no destino; não lê nada de lá além de conferir que o convite existe e não foi usado.

4. **D4 — Recursos FHIR mínimos (R4; perfis da RNDS quando houver).** Adaptadores ficam **no módulo
   dono do dado** (Fisio → FHIR mora no Fisio), implementando um contrato do núcleo.

   | Recurso | De onde vem hoje | Observação |
   |---|---|---|
   | `Patient` | `fisio_patients` + `contacts` + `fisio_patient_social.cns` | perfil `BRIndividuo` da RNDS; CNS como identificador; CPF só se o paciente informar |
   | `Encounter` | `fisio_records` (avaliação, evolução, telemonitoramento) | um por atendimento |
   | `Observation` | `fisio_checkins` (dor 0–10, esforço) | código LOINC da escala 0–10 **[a conferir]** no PR 2 contra a tabela oficial |
   | `QuestionnaireResponse` | questionários do Fisio (FIQR, PGIC e outros) | `Questionnaire` referenciado por URL canônica nossa; licença de cada escala segue a ADR 0437 §8 |
   | `Condition` | diagnóstico (CID, quem, quando) registrado no laudo ou informado pelo paciente | só o que foi **registrado por profissional ou informado pelo paciente**; nunca inferido |
   | `DocumentReference` | exames e receitas (US-FISIO-063), laudo biopsicossocial em PDF (US-FISIO-060) | binário vai no pacote; no destino entra no `Modules/Arquivos` da empresa dele; limite de tamanho **[a conferir]** no PR 3 |
   | `Consent` | `np_consentimentos` | `provision.type=permit`, `actor` = organização de destino, `purpose`, `class` = tipos de recurso, `dataPeriod`, `period` |
   | `Provenance` | gerado no envio | quem enviou, de onde, quando, `sha256` do pacote |

   FHIR aqui é JSON gerado e validado por teste com exemplos fixos; sem servidor FHIR e sem
   biblioteca nova (D8 de "Fora"). `Consent` é recurso em uso experimental na HL7 (Trial Use): quem
   aplica a regra é o nosso código (D3), não o recurso.

5. **D5 — O que o paciente escolhe em cada envio:** destino (via convite), finalidade (cuidado ·
   associação-carteira · cópia pessoal), tipos de dado (Encounter, Observation, QuestionnaireResponse,
   Condition, DocumentReference; `Patient` vai sempre, com o mínimo para o destino conferir a pessoa),
   período dos dados e validade (uma vez, ou contínuo até uma data). **Pesquisa não entra aqui:**
   segue pelo consentimento por estudo do Fisio (TCLE aprovado no CEP) até a onda 4 da ADR 0457.

6. **D6 — Revogar vale para os próximos envios** e cancela os pacotes pendentes ainda não aceitos. O
   que já foi aceito virou registro da empresa de destino, que passa a ser controladora daquilo
   (ADR 0457 D4) e segue as regras dela, inclusive a guarda do prontuário. A tela diz isso **antes**
   do paciente confirmar o envio, em palavras simples. Prometer "apagar de todo lugar" seria falso.
   O prazo de guarda aplicável a cada tipo de destino (20 anos é o do prontuário médico pela
   Lei 13.787/2018; o da fisioterapia e o da associação) é **[a conferir]** com a consultoria LGPD
   antes do PR 6; a tela cita o prazo do destino, não um número fixo.

7. **D7 — Cópia para o próprio paciente primeiro** (portabilidade, LGPD art. 18, V). "Baixar meu
   histórico" gera o mesmo `Bundle` (JSON) e um PDF legível, sem destino, auditado. É a **primeira
   entrega a ir para produção**, porque não envolve outra empresa e exercita adaptadores, auditoria e
   pacote sem nenhum cruzamento.

8. **D8 — Relação com o apoio ao diagnóstico (ADR 0458).** O DiagnosticoFibro lê questionários
   **da própria empresa**, pelo contrato do núcleo (`QuestionnaireResponse`), nunca pela tabela do
   Fisio e nunca de outra empresa. Questionário que veio de outra clínica só entra depois de aceito no
   destino (D2), e aí já é dado da empresa que diagnostica. A transferência não cria consentimento
   novo para diagnóstico: dentro da clínica, o uso do dado para cuidado segue a base legal dela; o
   consentimento desta ADR só cobre **sair** de uma empresa. O pacote só **transporta** — nada aqui
   interpreta dado (ADR 0450), então o núcleo fica fora do dispositivo, como a ADR 0458 D3 já prevê.
   **[a conferir]**: a ADR 0458 não diz textualmente que lê "pelo Núcleo com o mesmo consentimento";
   esta D8 é a leitura proposta e pede confirmação de [W].

9. **D9 — Teste cross-tenant obrigatório** (ADR 0093 Garantia 4; tenants fictícios da ADR 0358),
   no PR 1 e no PR 7:
   1. empresa 98 (clínica A) com paciente P; 99 (clínica B); 100 (terceira);
   2. sem consentimento: usuário de 99 pede qualquer dado de P em qualquer rota do núcleo → 404 ou
      vazio; `np_recebimentos` e `np_recursos_fhir` de 99 com 0 linhas;
   3. com convite de 99 e consentimento de P em 98 só para `Observation`: depois do job, 99 tem um
      recebimento pendente com **só** `Observation` (e o `Patient` mínimo);
   4. antes do aceite, 99 não vê o conteúdo em lugar nenhum além da caixa de entrada;
   5. a empresa 100 continua com 0 linhas em todas as tabelas `np_*`;
   6. P revoga; novo dado em 98; o job não envia nada; a auditoria de 98 registra a revogação.
   Cada caso negativo tem uma âncora positiva ao lado (o mesmo pedido, com consentimento, devolve o
   dado), para o 404 não passar por vácuo.

10. **D10 — Quebra em PRs de até 300 linhas, começando por "Baixar meu histórico":**

    | PR | Entrega | O que prova |
    |---|---|---|
    | 1 | Esqueleto `Modules/NucleoPaciente` (8 peças do RUNBOOK-criar-modulo), `np_auditoria` com trigger, contrato de adaptador | isolamento 98 × 99; UPDATE/DELETE na auditoria recusados |
    | 2 | Adaptadores do Fisio: `Patient`, `Encounter`, `Observation` + "Baixar meu histórico" em JSON no portal | JSON igual ao exemplo fixo; o arquivo só tem o paciente do link; outro link = vazio; download auditado |
    | 3 | Adaptadores `QuestionnaireResponse`, `Condition`, `DocumentReference` + PDF legível do histórico | `Condition` só com fonte registrada; PDF com os mesmos itens do JSON |
    | 4 | `np_convites`: destino gera código; portal da origem aceita o código | código adulterado, vencido ou usado = mesmo estado vazio; destino vem só do código |
    | 5 | Tela de consentimento de envio + `np_consentimentos` (trigger) + exportação como `Consent` | revogação fica como prova; versão do texto vem da config |
    | 6 | Texto de revogação e de guarda (D6) na tela, depois da conferência dos prazos | texto aparece antes de confirmar |
    | 7 | Job `TransferenciaPorConsentimento` + `np_envios` + `np_recebimentos` | teste cross-tenant da D9 inteiro; revogado antes do job = nada sai |
    | 8 | Caixa de entrada no destino: aceitar/recusar, vincular a paciente local, materializar em `np_recursos_fhir` + `Provenance` | recusado não materializa; aceito guarda `sha256` igual ao do envio |
    | 9 | "Quem recebeu meus dados" no portal + revogar | lista só eventos do próprio paciente; revogar cancela pendentes |

    O PR 2 é a primeira entrega visível ao paciente. Se não couber em 300 linhas, o JSON de download
    sai com `Patient` + `Observation` e o `Encounter` vai no PR 3.

11. **D11 — Emendas que esta ADR pede.** Na ADR 0451 "Fora desta decisão" e na ADR 0437 §7,
    acrescentar a exceção: *"o dado pode sair de uma empresa quando o titular manda, pelo
    `TransferenciaPorConsentimento` (ADR 0459); nunca por consulta da outra empresa"*. Por PR próprio
    com label `adr-body-edit-W` (ADR 0377), depois de aceita esta.

## Fora desta decisão

- Envio para a RNDS (onda 5 da ADR 0457; exige estabelecimento com CNES e certificado ICP-Brasil).
- Qualquer dado do Argus (ADR 0457 D5).
- Pesquisa e exportação sem identificação (onda 4, com CEP).
- Servidor FHIR externo ou biblioteca nova (HAPI ou outra): exige ADR própria.
- `MedicationStatement`, `AllergyIntolerance`, `Immunization`, `DiagnosticReport` e resumo IPS completo.
- Login gov.br (ADR 0457 D2, nota).
- Casamento automático de pacientes entre empresas.
- Interpretar dado do pacote (sugestão, alerta, escore): é dispositivo (ADR 0450/0458).

## Alternativas consideradas

- **Base central do paciente lida por todas as empresas.** É a consulta entre empresas que a ADR 0093
  proíbe e o modelo que levou ao fim do care.data. Recusada.
- **Casar o mesmo paciente entre empresas por CPF.** Cruzamento sem ordem do titular. Recusada.
- **Servidor FHIR completo (HAPI) desde já.** Tecnologia nova, daemon no CT 100, sem cliente pedindo.
  Recusada nesta onda; reabrir na onda 5 (RNDS).
- **Só PDF, sem FHIR.** Rápido, mas contraria a ADR 0457 D6 e não integra com a RNDS depois. Recusada
  como formato único; o PDF existe como cópia legível (D7).
- **Destino escolhido numa lista de empresas da plataforma.** Exporia quem usa a plataforma e abriria
  envio para empresa errada; o convite gerado pelo destino prova que ele existe e quer receber.
  Recusada.

## Justificativa

O desenho respeita as três regras duras ao mesmo tempo: ADR 0093 (nenhuma leitura entre empresas;
um único ponto de escrita cruzada, nomeado e testado), ADR 0457 D3/D4 (o titular decide, por
destinatário e finalidade, e quem recebe vira controlador do que aceitou) e ADR 0457 D6 (FHIR desde a
primeira tabela). Começar pelo download pessoal entrega valor ao paciente sem risco de vazamento e
valida adaptadores e auditoria antes do cruzamento. Reabrir quando a RNDS entrar (o modelo de
consentimento pode ter de seguir o dela) ou quando um sistema de fora pedir troca direta.

## Consequências

**Positivas:** o paciente ganha cópia própria e leva o histórico entre clínicas e para a associação;
a associação recebe laudo e questionários para a carteira sem consultar a clínica; o dado já nasce em
FHIR para a RNDS; o apoio ao diagnóstico consome questionários por contrato estável, fora do núcleo
regulado.

**Negativas / Trade-offs:** o destino precisa aceitar cada pacote à mão (atrito proposital); dado
duplicado entre empresas depois do aceite; revogação não alcança o que já foi aceito; consultas
registradas fora da plataforma só entram por foto ou, depois, pela RNDS.

**Riscos mitigados:**

| Risco | Tratamento |
|---|---|
| Vazamento entre empresas | destino só por convite assinado; um único job cruza empresas; teste 98 × 99 × 100 |
| Paciente achar que revogar apaga tudo | texto antes do envio (D6) |
| Dado de outro paciente no destino | aceite manual com nome e data de nascimento conferidos pelo profissional |
| Virar dispositivo médico sem querer | o núcleo só transporta; nada interpreta (D8) |
| Dado adulterado no pacote | `sha256` + `Provenance`; o destino mostra a origem de cada item |
| Dado de saúde legível no banco | cifragem em repouso (D2, a conferir) |

**Verificação contra o pedido de [W]:** associação recebe laudo e questionários — **parcial** (a tela
da carteira CIPF é a onda 3); paciente com histórico próprio — **parcial** (o app é a onda 2);
consultas integradas — **parcial** (só as registradas na plataforma ou enviadas por foto); dados do
Argus — **não atende** (depende do termo com a FCEE); pesquisa — **não atende** nesta onda (onda 4).

## Referências

- ADR 0457 — Plataforma de fibromialgia e dor crônica (D2, D3, D4, D6, D10).
- ADR 0458 — Módulo de apoio ao diagnóstico de fibromialgia (D2, D3, D8).
- ADR 0093 — Multi-tenant isolation Tier 0 (Garantias 1 a 4).
- ADR 0358 — Doutrina de teste, tenants fictícios.
- ADR 0437 — Módulo Fisio (§7 e §8); ADR 0450 — componente clínico Classe II; ADR 0451 — Associações.
- Rascunho de origem: `memory/decisions/proposals/2026-11-28-transferencia-consentimento-fhir.md`.
- Pesquisa com fontes: `memory/sessions/2026-11-28-onda1-consentimento-fhir.md`.
- [HL7 FHIR R4 — Consent](https://hl7.org/fhir/R4/consent.html) · [IHE PCF](https://profiles.ihe.net/ITI/PCF/StructureDefinition-IHE.PCF.consentBasic.html)
- [Ministério da Saúde — RNDS](https://www.gov.br/saude/pt-br/composicao/seidigi/rnds) · [Guia RNDS — BRIndividuo](https://kyriosdata.github.io/rnds-ig/StructureDefinition-7ba7dc20-9251-417f-bc02-0a08c2986710.html)
- LGPD (Lei 13.709/2018), arts. 11 e 18, V; Lei 13.787/2018 (prontuário).
