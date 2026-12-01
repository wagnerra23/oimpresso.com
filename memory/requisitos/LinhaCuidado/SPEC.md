---
id: requisitos-linhacuidado-spec
module: LinhaCuidado
version: "0.2.0"
last_updated: "2026-12-01"
owners: [W]
status: ativo
status_nota: "Lote 1 em construção: US-LC-001, 002 e 004 entregues; 003, 005, 006, 007 e 009 planejadas (MVP todo); Premium backlog"
type: spec
scope: "Linha de cuidado (núcleo multiprofissional)"
pii: false
us_count: 15
us_list:
  - US-LC-001
  - US-LC-002
  - US-LC-003
  - US-LC-004
  - US-LC-005
  - US-LC-006
  - US-LC-007
  - US-LC-008
  - US-LC-009
  - US-LC-010
  - US-LC-011
  - US-LC-012
  - US-LC-013
  - US-LC-014
  - US-LC-015
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Linha de cuidado (núcleo multiprofissional)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-LC-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba LinhaCuidado.

**Critério de pronto do MVP:** um paciente com fibromialgia tem plano com metas de 3 profissionais, responde o FIQR nos marcos pelo app e a equipe vê a evolução num gráfico único.

## 1. User stories — MVP (lote 1, fase 1)

### US-LC-001 · Modelo da linha de cuidado sobre o NucleoPaciente (CarePlan, CareTeam, Goal) — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** `Modules/LinhaCuidado/Database/Migrations/2026_12_01_000001_create_linhacuidado_tables.php` · `Modules/LinhaCuidado/Entities/Linha.php` · `Modules/LinhaCuidado/Entities/Plano.php` · `Modules/LinhaCuidado/Entities/Membro.php` · `Modules/LinhaCuidado/Entities/Meta.php` · `Modules/LinhaCuidado/Services/LinhasDeCuidado.php` · `Modules/LinhaCuidado/Services/PacientesDaLinha.php` · `Modules/LinhaCuidado/Http/Controllers/PlanosController.php` · `resources/js/Pages/LinhaCuidado/Index.tsx`

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoEsquemaContratoTest.php` · `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoPlanosTelaContratoTest.php`

**Objetivo:** existir LinhaCuidado, PlanoCuidado, EquipeCuidado e Meta no modelo FHIR CarePlan/CareTeam/Goal, apontando para o paciente do NucleoPaciente.

**DoD:**
- fibromialgia cadastrada como a 1ª linha de cuidado;
- paciente e cuidador entram na equipe como participantes;
- nenhuma tabela de prontuário de profissão neste módulo;
- isolamento por empresa provado no tenant de teste (ADR 0093).

**Casos:** `resources/js/Pages/LinhaCuidado/Index.casos.md` (UC-LC-00..03).

### US-LC-002 · Papéis por conselho e coordenador do caso — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** `Modules/LinhaCuidado/Services/LinhaCuidadoAcesso.php` · `Modules/LinhaCuidado/Services/RegistroDeAcesso.php` · `Modules/LinhaCuidado/Entities/Acesso.php` · `Modules/LinhaCuidado/Http/Controllers/EquipeController.php` · `Modules/LinhaCuidado/Config/config.php` (papéis) · `resources/js/Pages/LinhaCuidado/Plano.tsx`

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoEquipeMetasContratoTest.php` · `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoEsquemaContratoTest.php`

**Objetivo:** dar a cada membro da equipe um papel ligado ao conselho (CRM, CREFITO, CRP, CRN, CREF, CRESS) e um coordenador do caso.

**DoD:**
- papel guarda conselho e número de registro;
- acesso por conselho e por papel: cada módulo de profissão decide quem escreve;
- todo acesso ao caso fica em log.

**Casos:** `resources/js/Pages/LinhaCuidado/Plano.casos.md` (UC-LCP-01..03, UC-LCP-06).

**Nota de entrega:** o acesso é por papel na equipe: sem `linhacuidado.carteira`, o profissional só alcança os planos em que está na equipe (fora dela, 404); equipe e coordenador são de quem tem `linhacuidado.editar` ou do coordenador. Os módulos de profissão consultam o papel por `LinhaCuidadoAcesso::membroDoUsuario()` e decidem quem escreve no prontuário deles.

### US-LC-003 · Instrumentos comuns nos marcos basal, 4, 8 e 12 semanas — **P0**

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** aplicar pelo app os instrumentos comuns da linha: triagem ACR 2016 (WPI e SSS), FIQR, FSQ, PGIC e EVA.

**DoD:**
- marcos basal, 4, 8 e 12 semanas com lembrete;
- a tela da triagem diz "escore calculado", nunca "diagnóstico" (RDC 657/2022);
- os questionários comuns saem do Fisio e passam a morar aqui (ver US-FISIO-084);
- licença do FIQR e do FSQ confirmada antes do PR [a conferir].

**Plano de entrega (próximo PR do lote 1):** tabela `lc_respostas` (plano, instrumento, marco basal/s4/s8/s12, respostas, escore, versão da regra, origem equipe ou paciente), pontuação do FIQR (Bennett 2009; FIQR-Br) e do PGIC e da EVA, lembrete do marco e a resposta pelo portal do Fisio. Antes do código, duas decisões de [W]: (1) licença comercial do FIQR (Mapi Research Trust) — até lá o instrumento fica atrás de config, desligado em produção, como no Fisio; (2) a soma do ACR 2016 (WPI, SSS e o FSQ, que é WPI + SSS) é hoje cálculo regulado que mora só no núcleo do `Modules/DiagnosticoFibro` (ADR 0458 D2/D7 · US-DFIB-014). O LinhaCuidado registra as respostas e mostra "escore calculado" só quando a ADR 0461 D8 for conciliada com a ADR 0458 (ou o escore vier do adaptador do DiagnosticoFibro).

### US-LC-004 · Plano compartilhado com metas e responsáveis — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** `Modules/LinhaCuidado/Http/Controllers/MetasController.php` · `Modules/LinhaCuidado/Entities/Meta.php` · `Modules/LinhaCuidado/Http/Controllers/PlanosController.php` · `resources/js/Pages/LinhaCuidado/Plano.tsx`

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoEquipeMetasContratoTest.php` · `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoPlanosTelaContratoTest.php`

**Objetivo:** montar o plano de cuidado com metas que têm dono e prazo, vistas por toda a equipe.

**DoD:**
- cada meta tem responsável, prazo e situação;
- metas de pelo menos 3 profissionais no mesmo plano.

**Casos:** `resources/js/Pages/LinhaCuidado/Plano.casos.md` (UC-LCP-04, UC-LCP-05) · `resources/js/Pages/LinhaCuidado/Index.casos.md` (UC-LC-02).

### US-LC-005 · Painel de evolução e linha do tempo da equipe — **P0**

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** mostrar num gráfico único a evolução dos instrumentos comuns e, na linha do tempo, as evoluções publicadas pelos módulos.

**DoD:**
- gráfico único com FIQR, PGIC e EVA por marco;
- linha do tempo só com o que cada profissional publicou.

**Plano de entrega (depois da US-LC-003):** o gráfico único usa as respostas da `lc_respostas` por marco; a linha do tempo depende da evolução publicada (US-LC-006).

### US-LC-006 · Evolução publicada e consentimento LGPD — **P0**

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** receber dos módulos de profissão só o resumo que o profissional liberou, com consentimento do paciente e log de acesso.

**DoD:**
- o LinhaCuidado nunca lê o prontuário de outro módulo: recebe o resumo pelo Model do módulo dono;
- consentimento LGPD registrado antes de compartilhar com a equipe;
- log de todo acesso.

### US-LC-007 · Mural de discussão de caso — **P1**

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** dar à equipe um mural para discutir o caso, sem conteúdo sigiloso de profissão.

**DoD:**
- mensagens ligadas ao paciente e ao plano;
- aviso na tela para não copiar registro sigiloso no mural.

### US-LC-009 · Trilha educativa de neurociência da dor — **P1**

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** oferecer no app uma trilha curta de educação em dor para o paciente.

**DoD:**
- conteúdo educativo, sem promessa de tratamento;
- progresso da trilha visível para a equipe.

## 2. User stories — Premium

### US-LC-008 · Painel da carteira com alerta de abandono — **P2**

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** mostrar o FIQR de todos os pacientes da linha e alertar quem parou de responder.

**DoD:**
- lista da carteira com último FIQR e marco;
- alerta de abandono por regra explícita.

### US-LC-010 · Grupos com presença — **P2**

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** registrar grupos terapêuticos com presença por paciente.

**DoD:**
- presença por sessão e por paciente.

### US-LC-011 · Teleconsulta da linha de cuidado — **P2**

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** atender a distância dentro da linha, respeitando a norma de cada conselho.

**DoD:**
- cada módulo aplica a sua norma de teleatendimento.

### US-LC-012 · Painel do gestor para as equipes de reabilitação do SUS — **P2**

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** dar ao gestor indicadores das equipes: melhora no FIQR, adesão e altas.

**DoD:**
- indicadores por equipe e por período;
- sem dado identificável no painel do gestor.

### US-LC-013 · Envio do Registro de Atendimento Clínico à RNDS — **P2**

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** enviar o atendimento à RNDS em FHIR (fase 3).

**DoD:**
- depende do credenciamento como integrador (ADR 0457, onda 5).

### US-LC-014 · Programa ACT próprio de 12 semanas — **P2**

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** oferecer um programa próprio de ACT de 12 semanas.

**DoD:**
- promessa de tratamento exige registro e ensaio clínico: fica para a fase 3 (RDC 657/2022).

### US-LC-015 · Estudo de vida real e pesquisa anônima para associações — **P2**

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** gerar dados anônimos de desfecho para pesquisa e para as associações.

**DoD:**
- só dado anonimizado;
- consentimento específico para pesquisa.

