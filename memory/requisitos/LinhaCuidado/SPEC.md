---
id: requisitos-linhacuidado-spec
module: LinhaCuidado
version: "0.4.0"
last_updated: "2026-12-08"
owners: [W]
status: ativo
status_nota: "Lote 1 em construção: US-LC-001 a 007 e 009 entregues; 019 (app do paciente) planejada (MVP todo); Premium backlog. Lote C3 do VivaFibro (US-LC-016, 017 e 018) entregue pela ADR 0472."
type: spec
scope: "Linha de cuidado (núcleo multiprofissional)"
pii: false
us_count: 19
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
  - US-LC-016
  - US-LC-017
  - US-LC-018
  - US-LC-019
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
  - 0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp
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

**Implementado em:** `Modules/LinhaCuidado/Database/Migrations/2026_12_01_000001_create_linhacuidado_tables.php` · `Modules/LinhaCuidado/Entities/Linha.php` · `Modules/LinhaCuidado/Entities/Plano.php` · `Modules/LinhaCuidado/Entities/Membro.php` · `Modules/LinhaCuidado/Entities/Meta.php` · `Modules/LinhaCuidado/Services/LinhasDeCuidado.php` · `Modules/LinhaCuidado/Services/PacientesDaLinha.php` · `Modules/LinhaCuidado/Http/Controllers/PlanosController.php` · `resources/js/Pages/LinhaCuidado/Index.tsx` · `Modules/LinhaCuidado/Services/DossieDoPaciente.php` (dossiê único, camadas completa e da associação — ADR 0471 · ADR 0485 D2) · `Modules/LinhaCuidado/Contracts/SecaoDoDossie.php` · `Modules/LinhaCuidado/Services/Dossie/SecoesDoDossie.php`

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

> owner: — · priority: p0 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** `Modules/LinhaCuidado/Database/Migrations/2026_12_08_000001_create_lc_respostas_table.php` · `Modules/LinhaCuidado/Entities/Resposta.php` · `Modules/LinhaCuidado/Services/Instrumentos/InstrumentosComuns.php` · `Modules/LinhaCuidado/Http/Controllers/RespostasController.php` · `Modules/LinhaCuidado/Config/config.php` (instrumentos e marcos) · `resources/js/Pages/LinhaCuidado/_components/Instrumentos.tsx`

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoInstrumentosContratoTest.php`

**Casos:** `resources/js/Pages/LinhaCuidado/Plano.casos.md` (UC-LCP-07, UC-LCP-08, UC-LCP-09).

**Nota de entrega (2026-12-08):** a equipe registra EVA e PGIC nos marcos; o escore fica gravado com a versão da regra e a tela diz "escore calculado". O plano mostra a data de cada marco e o lembrete do marco vencido sem resposta. **Bloqueios, registrados:** (1) **FIQR** — a conta já é a única da plataforma (`Services/Escalas/Fiqr.php`), mas o instrumento fica atrás de `LC_FIQR_LICENCA` (desligado) até [W] confirmar a licença comercial da Mapi Research Trust; ligar é PR na chave do config; (2) **ACR 2016 e FSQ** — a soma WPI/SSS é do `Modules/DiagnosticoFibro` (ADR 0458 D7 · ADR 0485 D3); não entram aqui até o LinhaCuidado receber o escore pelo adaptador do dispositivo; (3) a resposta pelo **app do paciente** passou para a US-LC-019, porque usa o portal do NucleoPaciente (ADR 0485 D4).

**Objetivo:** aplicar pelo app os instrumentos comuns da linha: triagem ACR 2016 (WPI e SSS), FIQR, FSQ, PGIC e EVA.

**DoD:**
- marcos basal, 4, 8 e 12 semanas com lembrete;
- a tela da triagem diz "escore calculado", nunca "diagnóstico" (RDC 657/2022);
- os questionários comuns saem do Fisio e passam a morar aqui (ver US-FISIO-084);
- licença do FIQR e do FSQ confirmada antes do PR [feito: licenças obtidas, decisão [W] 2026-12-08].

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

> owner: — · priority: p0 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** `Modules/LinhaCuidado/Services/Instrumentos/InstrumentosComuns.php` (`serie()`) · `Modules/LinhaCuidado/Http/Controllers/PlanosController.php` · `resources/js/Pages/LinhaCuidado/_components/GraficoEvolucao.tsx` · `resources/js/Pages/LinhaCuidado/_components/Compartilhar.tsx` (linha do tempo)

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoPainelEvolucaoContratoTest.php`

**Casos:** `resources/js/Pages/LinhaCuidado/Plano.casos.md` (UC-LCP-12).

**Nota de entrega (2026-12-08):** um gráfico SVG só, com FIQR, PGIC e EVA por marco; cada instrumento é reescalado para 0–100% da própria escala (FIQR 0–100, PGIC 1–7, EVA 0–10) e o valor real fica na legenda e no título do ponto. É reescala do número, sem leitura de tendência (D8). A linha do tempo mostra só as evoluções publicadas (US-LC-006). O FIQR só entra no gráfico quando a licença for liberada (US-LC-003).

**Objetivo:** mostrar num gráfico único a evolução dos instrumentos comuns e, na linha do tempo, as evoluções publicadas pelos módulos.

**DoD:**
- gráfico único com FIQR, PGIC e EVA por marco;
- linha do tempo só com o que cada profissional publicou.

**Plano de entrega (depois da US-LC-003):** o gráfico único usa as respostas da `lc_respostas` por marco; a linha do tempo depende da evolução publicada (US-LC-006).

### US-LC-006 · Evolução publicada e consentimento LGPD — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** `Modules/LinhaCuidado/Database/Migrations/2026_12_08_000002_create_lc_evolucoes_consentimentos_tables.php` · `Modules/LinhaCuidado/Entities/Consentimento.php` · `Modules/LinhaCuidado/Entities/Evolucao.php` · `Modules/LinhaCuidado/Services/Evolucao/PublicacaoNaLinha.php` · `Modules/LinhaCuidado/Http/Controllers/EvolucoesController.php` · `resources/js/Pages/LinhaCuidado/_components/Compartilhar.tsx`

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoEvolucaoPublicadaContratoTest.php`

**Casos:** `resources/js/Pages/LinhaCuidado/Plano.casos.md` (UC-LCP-10, UC-LCP-11).

**Nota de entrega (2026-12-08):** os módulos de profissão publicam pela porta `PublicacaoNaLinha::publicar()` com o texto que o profissional escreveu (e os escores que ele decidiu mostrar); o LinhaCuidado não lê prontuário. Sem consentimento vigente do paciente nada é publicado; quem gere a equipe registra o consentimento presencial e o revoga (a linha fica, com `revogado_em`). Publicar, consentir e revogar ficam no log. O consentimento pelo app do paciente entra com a US-LC-019.

**Objetivo:** receber dos módulos de profissão só o resumo que o profissional liberou, com consentimento do paciente e log de acesso.

**DoD:**
- o LinhaCuidado nunca lê o prontuário de outro módulo: recebe o resumo pelo Model do módulo dono;
- consentimento LGPD registrado antes de compartilhar com a equipe;
- log de todo acesso.

### US-LC-007 · Mural de discussão de caso — **P1**

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** `Modules/LinhaCuidado/Database/Migrations/2026_12_08_000003_create_lc_mural_table.php` · `Modules/LinhaCuidado/Entities/MensagemDoMural.php` · `Modules/LinhaCuidado/Http/Controllers/MuralController.php` · `resources/js/Pages/LinhaCuidado/_components/Mural.tsx`

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoMuralContratoTest.php`

**Casos:** `resources/js/Pages/LinhaCuidado/Plano.casos.md` (UC-LCP-13).

**Nota de entrega (2026-12-08):** mensagem ligada ao plano (e por ele ao paciente), escrita por profissional da equipe; quem alcança o plano lê. Só inclusão (não se altera nem se apaga). O log guarda o id, nunca o texto. A tela traz o aviso fixo para não copiar registro sigiloso.

**Objetivo:** dar à equipe um mural para discutir o caso, sem conteúdo sigiloso de profissão.

**DoD:**
- mensagens ligadas ao paciente e ao plano;
- aviso na tela para não copiar registro sigiloso no mural.

### US-LC-009 · Trilha educativa de neurociência da dor — **P1**

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 1 · ADR 0461

**Implementado em:** `Modules/LinhaCuidado/Config/config.php` (`trilha_dor`) · `Modules/LinhaCuidado/Database/Migrations/2026_12_08_000004_create_lc_trilha_table.php` · `Modules/LinhaCuidado/Entities/LicaoConcluida.php` · `Modules/LinhaCuidado/Http/Controllers/TrilhaController.php` · `resources/js/Pages/LinhaCuidado/_components/Trilha.tsx`

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoTrilhaContratoTest.php`

**Casos:** `resources/js/Pages/LinhaCuidado/Plano.casos.md` (UC-LCP-14).

**Nota de entrega (2026-12-08):** seis lições curtas, de texto próprio, no config (sem promessa de melhora nem indicação de tratamento — o teste barra as palavras). O profissional da equipe marca a lição vista com o paciente e a equipe inteira vê o progresso ("2 de 6"). A lição aberta pelo próprio paciente no app passou para a US-LC-019 (mesma tela pública do app que os instrumentos), com origem `paciente`.

**Objetivo:** oferecer no app uma trilha curta de educação em dor para o paciente.

**DoD:**
- conteúdo educativo, sem promessa de tratamento;
- progresso da trilha visível para a equipe.

### US-LC-019 · App do paciente da linha: instrumentos comuns e trilha de dor — **P1**

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461 · ADR 0485 D4

**Implementado em:** _pendente_

**Objetivo:** o paciente responde no app os instrumentos comuns do marco (origem `paciente` em `lc_respostas`) e lê as lições da trilha de dor (origem `paciente` em `lc_trilha`). Separada das US-LC-003 e 009 em 2026-12-08: é uma tela pública nova, com charter, casos e RUNBOOK próprios.

**DoD:**
- cartão no app do paciente (contrato `CartaoDoPortal` do NucleoPaciente) quando há marco com instrumento pendente;
- a resposta usa os portões do app (link, PIN e consentimento) e grava `origem = paciente`;
- o paciente não vê o escore como diagnóstico;
- lição lida pelo paciente conta no progresso que a equipe vê.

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

## 3. User stories — Lote C3 do VivaFibro (profissionais)

> Fonte: plano VivaFibro, aba "Comercialização", PR C3 "Profissionais" — lista fechada C3-01..C3-07. Decisão: [ADR 0472](../../decisions/0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp.md).

### US-LC-016 · Um login em várias associações — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: C3 · ADR 0472

**Implementado em:** `Modules/LinhaCuidado/Database/Migrations/2026_12_03_000001_create_lc_profissionais_tables.php` · `Modules/LinhaCuidado/Entities/VinculoProfissional.php` · `Modules/LinhaCuidado/Services/Profissional/EmpresasDoProfissional.php` · `Modules/LinhaCuidado/Services/Profissional/VinculosDoProfissional.php` · `Modules/LinhaCuidado/Http/Middleware/VinculoDoProfissionalVigente.php` · `Modules/LinhaCuidado/Http/Controllers/EmpresasDoProfissionalController.php` · `Modules/LinhaCuidado/Http/Controllers/ProfissionaisController.php` · `app/Http/Middleware/HandleInertiaRequests.php` · `resources/js/Components/cockpit/Sidebar.tsx` · `resources/js/Pages/LinhaCuidado/Profissionais.tsx`

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/ProfissionalVariasAssociacoesContratoTest.php` (C3-01, C3-02) · `Modules/LinhaCuidado/Tests/Feature/NotaPrivadaContinuaIlegivelContratoTest.php` (C3-06) · `tests/sidebarTrocaEmpresaProfissional.spec.tsx`

**Objetivo:** o profissional que atende mais de uma associação entra com um login só e escolhe a associação no seletor de empresa; a empresa ativa decide tudo.

**DoD:**
- a associação convida pelo usuário (login) ativo; nasce nela um usuário novo para o profissional (nunca a conta de alguém);
- trocar de associação regenera a sessão e só mostra os pacientes da empresa ativa (Tier 0 intacto);
- vínculo removido ou usuário desligado corta o acesso no request seguinte;
- nota privada de psicologia e de psiquiatria continua ilegível para Admin e superadmin.

**Casos:** `resources/js/Pages/LinhaCuidado/Profissionais.casos.md` (UC-LCPR-00..03) · `resources/js/Components/cockpit/Sidebar.casos.md` (UC-SB-21).

### US-LC-017 · Registro do conselho conferido — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: C3 · ADR 0472

**Implementado em:** `Modules/LinhaCuidado/Entities/RegistroConselho.php` · `Modules/LinhaCuidado/Services/Profissional/ConferenciaDoConselho.php` · `Modules/LinhaCuidado/Contracts/ConsultaDoConselho.php` · `Modules/LinhaCuidado/Services/Profissional/Conselho/ConsultaManual.php` · `Modules/LinhaCuidado/Services/Profissional/Conselho/ConsultaDeTeste.php` · portas de escrita de Medicina, Psicologia, Nutricao, ServicoSocial, EducacaoFisica, TerapiaOcupacional e Fisio

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/ConselhoConferidoContratoTest.php` (C3-03, C3-04)

**Objetivo:** só escreve no prontuário de uma profissão quem tem o registro DAQUELE conselho (CRM, CRP, CRN, CREFITO, CREF, CRESS) ativo e conferido na consulta pública.

**DoD:**
- registro com UF, situação, data, fonte e quem conferiu; ninguém confere o próprio; fonte obrigatória;
- em Medicina, Nutricao, TerapiaOcupacional e EducacaoFisica o número e a UF carimbados no prontuário (perfil ou papel na equipe) têm de ser os do registro conferido; em Psicologia, ServicoSocial e Fisio ainda não se compara o número do perfil (próximo lote);
- sem conferência, suspenso, cancelado, não encontrado ou vencido (365 dias): lê o que a permissão deixa e não escreve;
- um serviço só para as 7 profissões; consulta atrás de contrato com driver falso nos testes (sem raspar site);
- vale onde a empresa tem a linha de cuidado; clínica de fisioterapia sem ela não muda;
- no Fisio, a porta cobre o prontuário (registros); laudo BPS, programas e medicamentos seguem o CREFITO do perfil até o próximo lote; no EducacaoFisica, o fisioterapeuta do pilates precisa do CREFITO conferido.

**Casos:** `resources/js/Pages/LinhaCuidado/Profissionais.casos.md` (UC-LCPR-04, 05) · `resources/js/Pages/Nutricao/Prontuario.casos.md` (UC-NUTP-07).

### US-LC-018 · Assinatura ICP-Brasil do prontuário e do laudo conjunto — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: C3 · ADR 0472

**Implementado em:** `Modules/LinhaCuidado/Contracts/AssinadorIcpBrasil.php` · `Modules/LinhaCuidado/Contracts/DocumentoAssinavel.php` · `Modules/LinhaCuidado/Services/Assinatura/AssinaturaDeDocumento.php` · `Modules/LinhaCuidado/Services/Assinatura/AlvosAssinaveis.php` · `Modules/LinhaCuidado/Services/Assinatura/Drivers/CmsDestacadoIcpBrasil.php` · `Modules/LinhaCuidado/Services/Assinatura/Drivers/NuvemSemFornecedor.php` · `Modules/LinhaCuidado/Services/Assinatura/Drivers/AssinadorDeTeste.php` · `Modules/LinhaCuidado/Entities/AssinaturaDocumento.php` · `Modules/LinhaCuidado/Http/Controllers/AssinaturasController.php` · `Modules/Nutricao/Services/RegistroAssinavel.php` · `Modules/Medicina/Services/RegistroAssinavel.php` · `Modules/ServicoSocial/Services/LaudoAssinavel.php` · `resources/js/Pages/Nutricao/Prontuario.tsx`

**Testado em:** `Modules/LinhaCuidado/Tests/Feature/AssinaturaIcpBrasilContratoTest.php` (C3-05) · `Modules/LinhaCuidado/Tests/Feature/ProfissionalFluxoCompletoContratoTest.php` (C3-07)

**Objetivo:** assinar com certificado ICP-Brasil (A1/A3 ou nuvem, por fornecedor credenciado) o prontuário e o laudo conjunto, como a Res. CFM 1.821/2007 exige para dispensar o papel.

**DoD:**
- o módulo dono monta o documento exato, confere pacote e permissão dele e decide quem assina; o servidor guarda o hash, a versão, o CMS devolvido pelo fornecedor e os dados do certificado — nunca o texto clínico;
- o laudo conjunto só recebe a assinatura final depois de concluído, por um membro da equipe (a assinatura de cada profissão continua nas seções e na conclusão, US-SS-003);
- o fornecedor `a1a3` exige a cadeia da AC Raiz ICP-Brasil configurada (`LC_ICP_CADEIA`) e grava `cadeia_verificada`; sem a cadeia, recusa;
- alterar depois invalida a assinatura e exige nova versão; a anterior fica na trilha; nada se apaga;
- fornecedor por contrato e config (`a1a3`, `nuvem`, `teste` fora de produção); a conferência do .p7s que nasceu no Serviço Social passou para o LinhaCuidado (`CmsDestacadoIcpBrasil`). Pela linha de cuidado a cadeia é obrigatória; as assinaturas próprias do Serviço Social (seção, conclusão, documento social) seguem a regra delas: cadeia opcional, registrada em `cadeia_verificada`.

**Casos:** `resources/js/Pages/Nutricao/Prontuario.casos.md` (UC-NUTP-06).

**Nota de entrega:** a tela com botão de assinar é a do prontuário nutricional; Medicina e o laudo conjunto já assinam pelo serviço e ganham o botão no próximo lote. Psicologia, Educação Física, Terapia Ocupacional e o prontuário do Fisio ainda não têm documento assinável aqui (o Fisio segue assinando o PDF com o A1, US-FISIO-090).
