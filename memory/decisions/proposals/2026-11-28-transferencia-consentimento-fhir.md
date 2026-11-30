---
title: "Transferência do histórico por ordem do paciente (D3) e modelo de dado clínico em HL7 FHIR (D6) — desenho técnico da onda 1 da ADR 0457"
status: proposto
date: "2026-11-28"
owners: [W]
proposed_by: Claude Code (agente de pesquisa), a pedido de [W]
parent_adr: 0457-plataforma-dor-cronica-associacao-associado-integracoes
related:
  - 0093-multi-tenant-isolation-tier-0
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0450-fisio-notificar-componente-clinico-classe-ii-anvisa
  - 0451-associacoes-rede-uniafibro-area-de-membros
pesquisa: memory/sessions/2026-11-28-onda1-consentimento-fhir.md
---

> Canonizado como ADR 0459 (proposto): `memory/decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md`.

# Transferência por consentimento e modelo FHIR

> **Status: `proposto`.** Esta é a ADR técnica que a ADR 0457 (D3, D6 e D10 onda 1) exige
> **antes de qualquer código**. Merge deste PR por [W] = aceitar o desenho. Nenhum código entra
> aqui. Pesquisa com fontes: `memory/sessions/2026-11-28-onda1-consentimento-fhir.md`.

## 1. O problema em uma frase

O paciente quer que o histórico dele (consultas, diário da dor, questionários, exames, laudos) vá
junto com ele de uma clínica para outra, para a associação e para o próprio app — mas cada clínica
e cada associação é uma **empresa separada** (`business_id`), e a ADR 0093 proíbe uma empresa
consultar a outra.

## 2. A regra que resolve (vem da ADR 0457 D3)

**Nunca consulta. Sempre cópia enviada por ordem do titular.**

- A empresa de destino **nunca lê** a tabela da empresa de origem.
- Quem dispara é o **paciente**, dentro do portal da empresa de origem (link + PIN que já existe).
- O que sai é um **pacote FHIR fechado** (um `Bundle`), com só o que o paciente marcou.
- O pacote chega na **caixa de entrada** da empresa de destino como "pendente". Só vira dado dela
  quando alguém de lá aceita (mesmo padrão do envio de exame pelo portal, US-FISIO-063 parte 4).
- Cada passo grava uma linha de auditoria **que não se apaga**, nas duas pontas, e o paciente vê
  quem recebeu o quê e quando (lição da Estônia).

Isso é o padrão que funcionou no mundo: Apple Health Records e Blue Button 2.0 (paciente autoriza
e o dado vai para onde ele mandou), Estônia (paciente tranca e destranca, todo acesso fica no log).
O que falhou — care.data (Inglaterra) e o opt-out da Austrália — falhou por **coleta central sem
pergunta clara**. Aqui não há base central: só envio ponto a ponto pedido pelo titular.

## 3. Decisões

### D1 — Módulo novo `Modules/NucleoPaciente` (nome provisório)

É a peça "Núcleo do paciente" da ADR 0457 D2, com pacote próprio no superadmin. Fisio,
Associações e as próximas peças **usam** o núcleo; o núcleo **não** depende delas (elas
entregam dado por adaptadores, D4).

### D2 — Seis tabelas, todas com `business_id` (ADR 0093 Garantia 1)

| Tabela | Em qual empresa mora | Para quê | Regra dura |
|---|---|---|---|
| `np_consentimentos` | origem | a ordem do paciente: para quem, para quê, quais tipos de dado, de quando a quando, até quando vale | revogar preenche `revoked_at`; trigger recusa DELETE (padrão `assoc_consentimentos`) |
| `np_convites` | destino | código curto que a empresa de destino gera para o paciente levar (QR ou 8 caracteres), assinado com o `business_id` dela dentro | só hash no banco, vence em 7 dias, uso único (padrão `PortalTokenService`) |
| `np_envios` | origem | cada pacote que saiu: consentimento, lista de recursos, `sha256` do pacote, situação | append-only |
| `np_recebimentos` | destino | o pacote que chegou, pendente de aceite | aceitar ou recusar grava quem e quando; o JSON original fica guardado como prova |
| `np_recursos_fhir` | qualquer uma | recurso FHIR materializado (JSON), com `resource_type`, `fhir_id`, `versao`, `paciente_id` local e `origem_envio_id` | sem UPDATE de conteúdo: correção é versão nova (padrão adendo do Fisio) |
| `np_auditoria` | cada ponta grava a sua | evento: convite criado, consentimento dado/revogado, envio, aceite, recusa, leitura pelo paciente | trigger recusa UPDATE e DELETE |

Não há tabela "paciente global". A mesma pessoa existe uma vez **em cada empresa**; quem liga uma
ponta à outra é o **próprio paciente**, ao usar o convite. O sistema nunca casa pessoas por CPF ou
nome entre empresas (isso seria cruzamento sem ordem do titular).

### D3 — O único ponto que escreve em duas empresas

Um serviço só, `TransferenciaPorConsentimento`, rodando em job que recebe
`$businessOrigemId`, `$businessDestinoId` e `$consentimentoId` no construtor (Garantia 3). Ele:

1. relê o consentimento **na origem**, vigente e não revogado (se revogado: para e audita);
2. monta o `Bundle` só com os tipos e o período do consentimento;
3. grava `np_envios` na origem e `np_recebimentos` no destino;
4. grava `np_auditoria` nas duas.

É o único lugar com `withoutGlobalScopes()` cruzando duas empresas, com o comentário
`// SUPERADMIN: transferência ordenada pelo titular (ADR 0457 D3)`. O destino é sempre o do
convite assinado — nunca um id vindo do formulário.

### D4 — Recursos FHIR mínimos (R4, perfis da RNDS quando existirem)

| Recurso | De onde vem hoje | Observação |
|---|---|---|
| `Patient` | `fisio_patients` + `contacts` + `fisio_patient_social.cns` | perfil `BRIndividuo` da RNDS; CNS como identificador; CPF só se o paciente informar |
| `Encounter` | `fisio_records` (avaliação, evolução, telemonitoramento) | um por atendimento |
| `Observation` | `fisio_checkins` (dor 0–10, esforço) | dor com LOINC de escala numérica 0–10 (código a conferir no PR 3) |
| `QuestionnaireResponse` | questionários do Fisio (FIQR, PGIC etc.) | o `Questionnaire` vai junto por URL canônica nossa; licença de cada escala segue a ADR 0437 §8 |
| `Condition` | diagnóstico informado (CID, quem e quando) do laudo ou dado social | só o que foi **registrado por profissional ou informado pelo paciente**; nunca inferido |
| `DocumentReference` | exames e receitas (US-FISIO-063), laudo biopsicossocial em PDF (US-FISIO-060) | o binário vai junto no pacote; no destino entra no `Modules/Arquivos` da empresa dela |
| `Consent` | `np_consentimentos` | `provision.type=permit`, `actor` = organização de destino, `purpose`, `class` = tipos de recurso, `dataPeriod`, `period` |
| `Provenance` | gerado no envio | quem enviou, de onde, quando, `sha256` |

Ficam **fora** desta onda: `MedicationStatement` (entra quando a lista de medicamentos do
US-FISIO-063 parte 2 for adaptada), `AllergyIntolerance`, `Immunization`, `DiagnosticReport` e o
resumo IPS completo.

Os adaptadores (`Fisio → FHIR`) ficam **no módulo Fisio**, implementando um contrato do núcleo.
Assim o Fisio continua dono das tabelas dele e o núcleo não lê tabela de outro módulo.

### D5 — O que o paciente pode escolher

Para cada envio: **destino** (via convite), **finalidade** (cuidado / associação-carteira /
cópia pessoal), **tipos de dado** (marcar Encounter, Observation, QuestionnaireResponse,
Condition, DocumentReference), **período dos dados** e **validade** (uma vez ou contínuo até
data). Pesquisa **não** entra aqui: continua pelo consentimento por estudo do Fisio (TCLE do CEP)
até a onda 4.

### D6 — Revogar

Revogar **para os próximos envios** e cancela os pendentes ainda não aceitos. O que já foi aceito
virou registro da empresa de destino (ela passa a ser controladora daquilo, ADR 0457 D4) e segue
as regras dela, inclusive a guarda de 20 anos do prontuário. A tela diz isso **antes** do paciente
confirmar o envio, com palavras simples. Prometer "apagar de todo lugar" seria falso.

### D7 — Cópia para o próprio paciente (portabilidade, LGPD art. 18, V)

"Baixar meu histórico" gera o mesmo `Bundle` (JSON) e um PDF legível, sem destino. É o primeiro
uso a ir para produção porque não envolve outra empresa.

### D8 — Fora desta ADR

- Envio para a RNDS (onda 5; exige estabelecimento com CNES e certificado ICP-Brasil, ADR 0457 D6).
- Dado do Argus (ADR 0457 D5).
- Servidor FHIR externo ou biblioteca nova (HAPI, etc.): exige ADR própria. Nesta onda o FHIR é
  JSON gerado e validado por teste com exemplos fixos.
- Login gov.br (ADR 0457 D2, nota).

## 4. Quebra em PRs (até 300 linhas cada)

| PR | Entrega | Testes que provam |
|---|---|---|
| 1 | Esta ADR | — |
| 2 | Esqueleto `Modules/NucleoPaciente` (8 peças do RUNBOOK-criar-modulo), `np_consentimentos` + `np_auditoria` com triggers, entidades com `HasBusinessScope` | `NucleoIsolamentoTest` (98 × 99), DELETE recusado, UPDATE em auditoria recusado |
| 3 | Contrato de adaptador + adaptadores do Fisio para `Patient`, `Encounter`, `Observation` | JSON igual ao exemplo fixo; sem campo de dado social sensível fora do `Patient` |
| 4 | Adaptadores `QuestionnaireResponse`, `Condition`, `DocumentReference` | idem; `Condition` só com fonte registrada |
| 5 | "Baixar meu histórico" no portal (D7): Bundle + PDF | o arquivo só tem o paciente do link; outro link = vazio; download auditado |
| 6 | `np_convites`: destino gera código; portal da origem aceita o código | código adulterado, vencido ou usado = mesmo estado vazio; destino vem só do código |
| 7 | Tela de consentimento de envio + `np_consentimentos` em formato `Consent` | revogar fica como prova; versão do texto vem da config |
| 8 | Job `TransferenciaPorConsentimento` + `np_envios` + `np_recebimentos` | **teste cross-tenant** abaixo; revogado antes do job = nada sai |
| 9 | Caixa de entrada no destino: aceitar/recusar, materializar em `np_recursos_fhir` + `Provenance` | recusado não materializa; aceito guarda `sha256` igual ao do envio |
| 10 | "Quem recebeu meus dados" no portal + revogar | lista só eventos do próprio paciente; revogar cancela pendentes |

### Teste cross-tenant obrigatório (PR 2 e PR 8)

```
business 98 (clínica A) com paciente P; business 99 (clínica B).
1. Sem consentimento: usuário de 99 chama qualquer rota do núcleo pedindo dado de P → 404/vazio;
   np_recebimentos de 99 = 0 linhas; np_recursos_fhir de 99 = 0 linhas.
2. Com convite de 99 + consentimento de P em 98 só para Observation: depois do job, 99 tem
   1 recebimento pendente com SÓ Observation; nenhum Encounter nem DocumentReference.
3. Antes do aceite, usuário de 99 não vê o conteúdo em lugar nenhum além da caixa de entrada.
4. Business 100 (terceiro) continua com 0 linhas em todas as tabelas np_*.
5. P revoga; novo dado em 98; o job não envia nada; auditoria de 98 registra a revogação.
```

## 5. Testando se atende o pedido do [W]

| Pedido do [W] | Como esta onda atende | Critério de aceite verificável | Veredito |
|---|---|---|---|
| "cada associação no Brasil deve usar" | Dá à associação um jeito legal de **receber** do paciente laudo, questionários e exames para a carteira, sem consultar a clínica | E2E: paciente de 98 envia `DocumentReference` do laudo para associação 99 via convite; 99 aceita e vê o PDF; 100 não vê nada | **parcial** — a tela da associação (fluxo CIPF) é onda 3; adesão nacional é comercial, não código |
| "todos que têm fibromialgia devem usar e integrar tudo" | O paciente passa a ter uma **cópia própria** e leva entre clínicas | Pest: "Baixar meu histórico" traz todos os tipos D4 do paciente e nada de outro | **parcial** — o app do associado (onda 2) e as outras portas (RNDS, outros sistemas) não estão aqui |
| "consultas médicas e histórico de atendimento integrados" | `Encounter` + `DocumentReference` circulam entre empresas que usam a plataforma | Pest: envio de 98→99 com `Encounter`; aceite gera `Provenance` com o `sha256` do envio | **parcial** — só consultas registradas no oimpresso ou enviadas por foto; prontuário médico próprio e RNDS ficam para depois |
| "dados do Argus" | Nada | — | **não atende**: ADR 0457 D5 exige termo assinado com a FCEE antes |
| "fazer pesquisas" | Deixa o dado já em formato FHIR, pronto para exportação sem identificação | — (sem teste nesta onda) | **não atende** nesta onda: pesquisa segue no consentimento por estudo do Fisio e é a onda 4, com CEP |

## 6. Riscos e como este desenho os trata

| Risco | Tratamento |
|---|---|
| Vazamento entre empresas | Destino só por convite assinado; um serviço único cruza empresas; teste 98 × 99 × 100 |
| Paciente achar que revogar apaga tudo | Texto antes do envio (D6) |
| Receber dado errado (outro paciente) | Aceite manual no destino com nome e data de nascimento conferidos pelo profissional |
| Virar SaMD sem querer | Nada aqui interpreta dado (ADR 0450): só transporta |
| Dado falso no pacote | `sha256` + `Provenance`; destino mostra a origem de cada item |

## 7. Alternativas consideradas

- **Base central do paciente lida por todas as empresas.** É a "consulta entre empresas" que a
  ADR 0093 proíbe, e foi o modelo que gerou a crise do care.data. Recusada.
- **Casar o mesmo paciente entre empresas por CPF automaticamente.** Cruzamento sem ordem do
  titular. Recusada.
- **Servidor FHIR completo (HAPI) desde já.** Tecnologia nova, daemon no CT 100, sem cliente
  pedindo. Recusada para esta onda; reabrir na onda 5 (RNDS).
- **Só PDF, sem FHIR.** Rápido, mas viola a ADR 0457 D6 e não integra com a RNDS depois. Recusada.

## 8. Emendas que esta ADR propõe

Conforme a ADR 0457 D3: na ADR 0451 "Fora desta decisão" e na ADR 0437 §7, acrescentar a exceção
"o dado pode sair de uma empresa **quando o titular manda**, pelo `TransferenciaPorConsentimento`;
nunca por consulta da outra empresa". Emenda por PR próprio com label `adr-body-edit-W`
(ADR 0377), depois do merge desta.
