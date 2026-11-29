---
id: requisitos-nucleopaciente-spec
module: NucleoPaciente
version: "0.1.0"
last_updated: "2026-11-28"
owners: [W]
status: rascunho
status_nota: "US-NP-001 construída (módulo vazio, np_auditoria só de inclusão, contrato de adaptador); 002 a 009 a fazer"
type: spec
scope: transferência do histórico do paciente por consentimento, em HL7 FHIR R4
pii: false
anchor_format: "v1"
us_count: 9
us_list:
  - US-NP-001
  - US-NP-002
  - US-NP-003
  - US-NP-004
  - US-NP-005
  - US-NP-006
  - US-NP-007
  - US-NP-008
  - US-NP-009
related_adrs:
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# Especificação funcional — NucleoPaciente (núcleo do paciente)

> **Decisão:** [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) — aceita por [W] em 2026-11-28.
> **Regra:** nunca consulta entre empresas; sempre cópia enviada por ordem do titular (ADR 0093, ADR 0457 D3).
> **Convenção do ID:** `US-NP-NNN`, uma por PR da D10, cada uma em até 300 linhas.
> **Testes:** Pest no tenant fictício 98, com 99 (e 100 na US-NP-007) nos testes de isolamento ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).

## 1. User stories

### US-NP-001 · Esqueleto do módulo, `np_auditoria` só de inclusão e contrato de adaptador — **P0**

**Implementado em:** `Modules/NucleoPaciente/module.json` · `Modules/NucleoPaciente/Http/Controllers/DataController.php` · `Modules/NucleoPaciente/Database/Migrations/2026_11_28_000001_create_np_auditoria.php` · `Modules/NucleoPaciente/Entities/Auditoria.php` · `Modules/NucleoPaciente/Contracts/AdaptadorFhir.php` · `Modules/NucleoPaciente/Support/ConferenciaRecurso.php` · verificado@1d3396a (2026-11-28) — D10 PR 1; sem rota de uso nem menu até a US-NP-002

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/NpAuditoriaTest.php` · `Modules/NucleoPaciente/Tests/Feature/AdaptadorFhirContratoTest.php`

> owner: — · priority: p0 · status: done · type: story · ADR 0459 D1, D2, D4, D9, D10

**Objetivo:** existir `Modules/NucleoPaciente` com pacote próprio desligado, a auditoria que não se apaga e o contrato que os módulos donos do dado implementam.

**DoD:**
- evento de auditoria da 98 não aparece na 99 e vice-versa, com âncora positiva;
- UPDATE e DELETE em `np_auditoria` recusados pelo model (`LogicException`) e pelo banco (trigger);
- recurso de adaptador com `resourceType` trocado, tipo fora da D4, sem `id` ou com chave interna é recusado;
- pacote `nucleopaciente_module` e permissão `np.access` sem concessão padrão.

### US-NP-002 · Adaptadores do Fisio e “Baixar meu histórico” em JSON — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · blocked_by: US-NP-001 · ADR 0459 D4, D7, D10 PR 2

**Objetivo:** o paciente baixa pelo portal o próprio histórico em `Bundle` FHIR (`Patient`, `Encounter`, `Observation`).

**DoD:**
- JSON igual ao exemplo fixo; o arquivo só tem o paciente do link; outro link = vazio;
- download gravado em `np_auditoria`; se não couber em 300 linhas, `Encounter` vai na US-NP-003 (D10).

### US-NP-003 · Adaptadores `QuestionnaireResponse`, `Condition`, `DocumentReference` + PDF legível — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · blocked_by: US-NP-002 · ADR 0459 D4, D7, D10 PR 3

**Objetivo:** completar os tipos de dado da D5 e entregar a cópia legível em PDF.

**DoD:**
- `Condition` só com fonte registrada por profissional ou informada pelo paciente;
- PDF com os mesmos itens do JSON; limite de tamanho do binário [a conferir].

### US-NP-004 · Convite gerado pelo destino (`np_convites`) — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · blocked_by: US-NP-001 · ADR 0459 D2, D10 PR 4

**Objetivo:** o destino gera um código curto que o paciente leva ao portal da origem.

**DoD:**
- só hash no banco; vence em 7 dias; uso único;
- código adulterado, vencido ou usado = mesmo estado vazio; o destino vem só do código.

### US-NP-005 · Tela de consentimento de envio (`np_consentimentos`) + exportação como `Consent` — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · blocked_by: US-NP-004 · ADR 0459 D2, D5, D10 PR 5

**Objetivo:** o paciente escolhe destino, finalidade, tipos de dado, período e validade.

**DoD:**
- trigger recusa DELETE; revogar preenche `revoked_at` e fica como prova;
- versão do texto mostrado vem da config.

### US-NP-006 · Texto de revogação e de guarda antes de confirmar — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · blocked_by: US-NP-005 · ADR 0459 D6, D10 PR 6

**Objetivo:** a tela diz, antes do envio, que revogar só vale para os próximos envios e qual a guarda do destino.

**DoD:**
- texto aparece antes de confirmar;
- prazo de guarda por tipo de destino conferido com a consultoria LGPD antes do PR [a conferir].

### US-NP-007 · Job `TransferenciaPorConsentimento` + `np_envios` + `np_recebimentos` — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · blocked_by: US-NP-005 · ADR 0459 D3, D9, D10 PR 7

**Objetivo:** único ponto que escreve em duas empresas, com o destino vindo só do convite assinado.

**DoD:**
- teste cross-tenant da D9 inteiro (98 × 99 × 100, cada negativo com âncora positiva);
- revogado antes do job = nada sai, e a auditoria da origem registra.

### US-NP-008 · Caixa de entrada no destino: aceitar, recusar e materializar — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · blocked_by: US-NP-007 · ADR 0459 D2, D10 PR 8

**Objetivo:** o destino aceita ou recusa cada pacote e vincula a um paciente local.

**DoD:**
- recusado não materializa em `np_recursos_fhir`;
- aceito guarda `sha256` igual ao do envio e gera `Provenance`.

### US-NP-009 · “Quem recebeu meus dados” no portal + revogar — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · blocked_by: US-NP-007 · ADR 0459 D6, D10 PR 9

**Objetivo:** o paciente vê quem recebeu o quê e revoga.

**DoD:**
- lista só eventos do próprio paciente;
- revogar cancela os pacotes pendentes ainda não aceitos.

## 2. Fora desta especificação

RNDS, Argus, pesquisa e exportação sem identificação, servidor FHIR externo, casamento automático de pacientes entre empresas e qualquer interpretação de dado (ADR 0459 "Fora desta decisão").

## Histórico

- 2026-11-28 — criação a partir da ADR 0459 D10 (9 US); US-NP-001 construída.
