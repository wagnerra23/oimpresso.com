---
date: "2026-11-28"
hour: "18:00 BRT"
duration: "1h"
topic: "Pesquisa e plano da onda 1 da ADR 0457: transferência por consentimento (D3) e modelo FHIR (D6)"
authors: [C]
outcomes:
  - "Rascunho da ADR técnica em memory/decisions/proposals/2026-11-28-transferencia-consentimento-fhir.md (status proposto)"
  - "Pesquisa de 8 referências (mundo e Brasil) com o que funcionou e o que falhou"
  - "Inventário do que já existe no código para reaproveitar"
prs: []
us: []
related_adrs:
  - "0457-plataforma-dor-cronica-associacao-associado-integracoes"
  - "0093-multi-tenant-isolation-tier-0"
  - "0437-modulo-fisio-vertical-fisioterapia"
  - "0451-associacoes-rede-uniafibro-area-de-membros"
---

# Session log 2026-11-28 — Onda 1: consentimento e FHIR

## TL;DR

Quem deu certo no mundo **não junta tudo num banco central**: o paciente autoriza e o dado vai
ponto a ponto para quem ele escolheu, e ele vê quem acessou. O desenho proposto segue isso:
**nunca consulta entre empresas, sempre cópia enviada por ordem do paciente**, em pacote FHIR,
com aceite no destino e auditoria que não se apaga. O código ainda não tem nada de FHIR
(0 arquivos); tem bons pedaços de consentimento, token e PIN para reaproveitar.

## 1. Pesquisa (8 buscas, 2026-11-28)

| Referência | O que fez | O que funcionou | O que falhou / limite | Fonte |
|---|---|---|---|---|
| **Apple Health Records** (EUA, 2018) | Paciente baixa o próprio prontuário no iPhone, direto da instituição, por SMART on FHIR | Dado vai do hospital ao aparelho sem passar pela Apple; envio de volta ao médico só com escolha do paciente, por categoria, cifrado ponta a ponta | Depende da instituição ter endpoint FHIR público e aceitar contrato | [Apple – Health Records FAQ](https://support.apple.com/guide/healthregister/apd261e67474/web) · [Share with Provider FAQ](https://support.apple.com/guide/healthregister/apd531bc6215/web) |
| **Blue Button 2.0** (CMS, EUA, 2018) | API FHIR dos dados do Medicare; o beneficiário autoriza o app por OAuth 2.0 | Padrão aberto (SMART on FHIR, US Core); "o beneficiário sempre controla quem acessa"; portal de desenvolvedor com lista pública de apps aprovados | Ficou só com dado de cobrança (claims), sem dado clínico; ficou atrás das regras novas para os planos | [CMS Blue Button 2.0](https://webharvest.gov/congress115th/20181203182817/https://www.cms.gov/Research-Statistics-Data-and-Systems/CMS-Information-Technology/Blue-Button/index.html) · [lições ONC 2019](https://www2.slideshare.net/ekivemark/onc2019-interopforum-blue-button-20-lessonslearned) · [Flexpa sobre CMS-0042](https://www.flexpa.com/blog/cms-0042) |
| **NHS – care.data** (Inglaterra, 2013–2016) | Extrair prontuários de clínicas gerais para base central, com opt-out | — | Fechado em 2016: comunicação ruim (folheto sem endereço), opt-out confuso, governança fraca e perda de confiança; depois veio um opt-out nacional único por finalidade | [Tech Science](https://techscience.org/a/2015081103/) · [PMC – Caldicott 3](https://pmc.ncbi.nlm.nih.gov/articles/PMC5308089) · [medConfidential](https://medconfidential.org/care-data-2013-2016/) |
| **My Health Record** (Austrália) | Resumo nacional; opt-in em 2012, opt-out a partir de 2019 | 9 em cada 10 australianos têm registro; o paciente controla o acesso | Auditoria (ANAO) apontou riscos de segurança e privacidade mal geridos; acesso de emergência usado como pretendido em só 8,2% dos casos; cerca de 10% saíram no opt-out | [ANAO](https://www.anao.gov.au/work/performance-audit/implementation-the-my-health-record-system) · [The Daily Swig](https://portswigger.net/daily-swig/my-health-record-australian-healthcare-scheme-grades-poorly-on-cybersecurity) · [HSJ](https://www.hsj.co.uk/comment/how-caredatas-failure-helped-transform-australian-healthcare/7026835.article) |
| **Estônia** (X-Road + sistema nacional de saúde) | Registro comum por paciente; portal do paciente | Paciente "tranca e destranca" o próprio dado; **todo acesso fica no log** e o paciente vê; "ninguém olha por curiosidade" | O compartilhamento para cuidado não exige consentimento por lei (é opt-out por pedido) — modelo de Estado, não cabe a uma empresa privada no Brasil | [Conselho da Europa](https://www.coe.int/en/web/bioethics/-/estonia-digital-health-system) · [Comissão Europeia](https://health.ec.europa.eu/system/files/2016-11/laws_estonia_en_0.pdf) |
| **RNDS / Meu SUS Digital** (Brasil) | Plataforma oficial em HL7 FHIR; cidadão vê o próprio histórico no app; profissional vê no SUS Digital Profissional | Padrão nacional único (FHIR), perfis próprios (`BRIndividuo`, `BRResultadoExameLaboratorial`); exames de laboratório privado já entram | Integração exige credenciamento do estabelecimento; Conselho Nacional de Saúde (Rec. 20/2026) insiste em soberania e direitos dos titulares | [Ministério da Saúde – RNDS](https://www.gov.br/saude/pt-br/composicao/seidigi/rnds) · [Guia RNDS – BRIndividuo](https://kyriosdata.github.io/rnds-ig/StructureDefinition-7ba7dc20-9251-417f-bc02-0a08c2986710.html) · [CNS Rec. 20/2026](https://www.gov.br/conselho-nacional-de-saude/pt-br/atos-normativos/recomendacoes/2026/recomendacao-no-20-de-20-de-outubro-de-2026) |
| **FHIR Consent / IHE PCF** | Recurso padrão para "permitir ou negar, a quem, para quê, por quanto tempo" | Estrutura pronta: `provision.type` permit/deny, `actor`, `purpose`, `period`, `dataPeriod`, `class` | Consent é Trial Use (maturidade baixa); o enforcement (quem aplica) fica fora do recurso — tem de ser nosso código | [HL7 FHIR R4 Consent](https://hl7.org/fhir/R4/consent.html) · [IHE PCF](https://profiles.ihe.net/ITI/PCF/StructureDefinition-IHE.PCF.consentBasic.html) |
| **IPS – International Patient Summary** | Resumo mínimo do paciente em FHIR (Bundle + Composition) | Três seções obrigatórias: problemas, medicamentos, alergias; "sem informação" dito explicitamente | Pensado para atendimento não planejado; não cobre diário de sintomas nem questionário | [IPS IG – estrutura](https://hl7.org/fhir/uv/ips/ipsStructure.html) · [IPS – design](https://hl7.org/fhir/uv/ips/design.html) |

**Não achei** nesta rodada: documento oficial da RNDS sobre um recurso de consentimento do
cidadão para compartilhar com terceiro privado. O que achei mostra o cidadão **vendo** o próprio
dado no Meu SUS Digital, não autorizando terceiros. Por isso a proposta não depende disso.

**Lição comum:** (1) o dado vai para onde o paciente manda, ponto a ponto; (2) o paciente vê
quem acessou; (3) padrão aberto (FHIR) desde o início; (4) quem fez base central com opt-out
mal explicado perdeu a confiança (care.data, Austrália).

## 2. Inventário do código (medido nesta árvore, 2026-11-28)

Contagens (arquivos `.php/.ts/.tsx` em `app Modules resources routes config database`):

| Termo | Arquivos |
|---|---|
| `fhir` / `HL7` | **0** / **0** |
| `consentimento` | 97 |
| `Consent\b` | 62 |
| `PortalTokenService` | 19 |
| `LGPD` | 702 |

Tabelas de consentimento: **2** (`fisio_consents`, `assoc_consentimentos`). Em `memory/`, a
palavra FHIR aparece só na ADR 0457.

Peças para reaproveitar:

| O quê | Onde | Uso na onda |
|---|---|---|
| Consentimento separado, versionado, revogável, sem DELETE | `Modules/Fisio/Services/Consentimentos.php:74` (conceder), `:98` (revogar), `:109` (por estudo) · `Modules/Fisio/Entities/Consent.php` · `Modules/Fisio/Database/Migrations/2026_10_18_000001_create_fisio_tables.php:83` | modelo do `np_consentimentos` |
| Trigger que recusa DELETE de consentimento | `Modules/Associacoes/Database/Migrations/2026_11_13_000001_create_assoc_tables.php:119-122` | copiar para `np_consentimentos` e `np_auditoria` |
| Token assinado com o business dentro, só hash no banco, PIN com trava | `Modules/Fisio/Services/PortalTokenService.php:50` (emitir), `:92` (resolver), `:136` (PIN) | modelo do `np_convites` e acesso do paciente |
| Sessão do paciente com PIN aceito | `Modules/Fisio/Services/SessaoDoPortal.php:25` | gate das telas novas do portal |
| Envio pelo portal que chega "pendente de aceite" | `Modules/Fisio/Http/Controllers/PortalDocumentosController.php:35` | modelo do `np_recebimentos` |
| Download pelo portal só do próprio documento | `Modules/Fisio/Http/Controllers/PortalLaudoController.php:36` | modelo do "Baixar meu histórico" |
| Exportação do prontuário | `Modules/Fisio/Services/ProntuarioExportacao.php:62` | base do PDF da cópia pessoal |
| Exportação sem identificação | `Modules/Fisio/Services/Pesquisa/ExportacaoEstudo.php:15-26` | onda 4 (pesquisa), não esta |
| Trait que proíbe apagar dado clínico | `Modules/Fisio/Entities/Concerns/SemExclusaoDeDadoClinico.php:16` | usar nas entidades novas |
| CNS do paciente | `Modules/Fisio/Database/Migrations/2026_11_11_000800_create_fisio_patient_social.php:35` | identificador do `Patient` FHIR |
| Anexo por empresa | `Modules/Arquivos/Services/AnexosDoAppService.php:28` | binário do `DocumentReference` no destino |
| Escopo por empresa | `app/Concerns/HasBusinessScope.php` | todas as entidades novas |

Não existe hoje: identidade do paciente entre empresas, convite de recebimento, caixa de
entrada entre empresas, qualquer serialização FHIR.

## 3. Proposta

Ver o rascunho da ADR. Resumo: módulo `NucleoPaciente` com 6 tabelas, todas com `business_id`;
um serviço único em job que escreve na origem e no destino só com consentimento vigente e destino
vindo de convite assinado; 8 recursos FHIR (Patient, Encounter, Observation,
QuestionnaireResponse, Condition, DocumentReference, Consent, Provenance); 10 PRs de até 300
linhas, começando pela cópia pessoal ("Baixar meu histórico"), que não envolve outra empresa.

## 4. Atende o pedido?

| Pedido | Veredito |
|---|---|
| Cada associação no Brasil usar | parcial (dá o canal legal; a tela da associação é onda 3) |
| Todos com fibromialgia usarem e integrar tudo | parcial (cópia própria e envio entre clínicas; app e RNDS depois) |
| Consultas e histórico integrados | parcial (só o que passa pela plataforma ou por foto) |
| Dados do Argus | não atende (exige termo com a FCEE, ADR 0457 D5) |
| Fazer pesquisas | não atende nesta onda (onda 4, com CEP) |

## 5. Pendências para [W]

- Aceitar ou ajustar o rascunho (merge = aceite).
- Nome definitivo do módulo (`NucleoPaciente` é provisório).
- Conferir no PR 3 o código LOINC da dor 0–10 contra a tabela oficial.
