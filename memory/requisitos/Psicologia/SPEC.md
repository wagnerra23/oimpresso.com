---
id: requisitos-psicologia-spec
module: Psicologia
version: "0.2.0"
last_updated: "2026-12-01"
owners: [W]
status: ativo
status_nota: "Lote 3 em construção: US-PSI-001 a 004 entregues (HADS atrás da chave; licença obtida em 2026-12-08); 005 planejada (MVP todo); Premium backlog"
type: spec
scope: "Psicologia (prontuário psicológico com sigilo em dois níveis)"
pii: false
us_count: 10
us_list:
  - US-PSI-001
  - US-PSI-002
  - US-PSI-003
  - US-PSI-004
  - US-PSI-005
  - US-PSI-006
  - US-PSI-007
  - US-PSI-008
  - US-PSI-009
  - US-PSI-010
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Psicologia (prontuário psicológico com sigilo em dois níveis)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-PSI-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358), na lane verticais-pest (MySQL).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba Psicologia.

**Critério de pronto do MVP:** a equipe vê só a evolução publicada, e um teste de acesso prova que nenhum outro papel lê o registro privado.

## 1. User stories — MVP (lote 3, fase 1)

### US-PSI-001 · Registro privado só do psicólogo — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 3 · ADR 0461

**Implementado em:** `Modules/Psicologia/Entities/Psicologo.php` · `Modules/Psicologia/Entities/Registro.php` · `Modules/Psicologia/Entities/Autorizacao.php` · `Modules/Psicologia/Entities/Acesso.php` · `Modules/Psicologia/Casts/CifradoPorEmpresa.php` · `Modules/Psicologia/Services/CofreDaEmpresa.php` · `Modules/Psicologia/Services/PsicologiaAcesso.php` · `Modules/Psicologia/Services/RegistroDeAcesso.php` · `Modules/Psicologia/Http/Controllers/PainelController.php` · `Modules/Psicologia/Http/Controllers/PacienteController.php` · `Modules/Psicologia/Http/Controllers/AutorizacoesController.php` · `resources/js/Pages/Psicologia/Index.tsx` · `resources/js/Pages/Psicologia/Paciente.tsx`

**Testado em:** `Modules/Psicologia/Tests/Feature/PsicologiaSigiloContratoTest.php` · `Modules/Psicologia/Tests/Feature/PsicologiaProntuarioContratoTest.php`

**Objetivo:** guardar o registro privado que só o autor e os psicólogos que ele autorizar leem, nem o dono da clínica.

**DoD:**
- teste de acesso prova que nenhum outro papel (inclusive administrador) lê o registro;
- log de todo acesso;
- criptografia por tenant.

**Casos:** `resources/js/Pages/Psicologia/Paciente.casos.md` (UC-PSIP-01..03) · `resources/js/Pages/Psicologia/Index.casos.md` (UC-PSI-00..01).

### US-PSI-002 · Evolução para a equipe publicada pelo psicólogo — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 3 · ADR 0461

**Implementado em:** `Modules/Psicologia/Entities/Evolucao.php` · `Modules/Psicologia/Http/Controllers/EvolucoesController.php` · `resources/js/Pages/Psicologia/Paciente.tsx`

**Testado em:** `Modules/Psicologia/Tests/Feature/PsicologiaSigiloContratoTest.php`

**Objetivo:** o psicólogo escreve e publica uma evolução curta para a equipe.

**DoD:**
- o resumo nunca é gerado automaticamente a partir do registro privado;
- o LinhaCuidado recebe só o que foi publicado.

**Casos:** `resources/js/Pages/Psicologia/Paciente.casos.md` (UC-PSIP-04). Mostrar na tela do plano do LinhaCuidado fica com a US-LC-006 (consentimento LGPD); o contrato é `Evolucao::publicadasDoPlano()`.

### US-PSI-003 · Prontuário no formato da Res. CFP 001/2009 — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 3 · ADR 0461

**Implementado em:** `Modules/Psicologia/Database/Migrations/2026_12_01_000010_create_psicologia_tables.php` · `Modules/Psicologia/Entities/Registro.php` · `Modules/Psicologia/Http/Controllers/RegistrosController.php` · `Modules/Psicologia/Http/Controllers/ExportacaoController.php` · `resources/js/Pages/Psicologia/Paciente.tsx`

**Testado em:** `Modules/Psicologia/Tests/Feature/PsicologiaProntuarioContratoTest.php`

**Objetivo:** registrar no formato da Res. 001/2009, sem exclusão e com exportação para o paciente.

**DoD:**
- guarda mínima de 5 anos;
- exportação para o paciente.

**Casos:** `resources/js/Pages/Psicologia/Paciente.casos.md` (UC-PSIP-05..06).

### US-PSI-004 · Escalas com gráfico e alerta restrito — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 3 · ADR 0461

**Implementado em:** `Modules/Psicologia/Database/Migrations/2026_12_08_000010_create_psi_escalas_table.php` · `Modules/Psicologia/Entities/Escala.php` · `Modules/Psicologia/Http/Controllers/EscalasController.php` · `Modules/Psicologia/Services/PsicologiaAcesso.php` (`escalasVisiveis`) · `Modules/Psicologia/Config/config.php` (`escalas`) · `resources/js/Pages/Psicologia/_components/Escalas.tsx`

**Testado em:** `Modules/Psicologia/Tests/Feature/PsicologiaEscalasContratoTest.php`

**Casos:** `resources/js/Pages/Psicologia/Paciente.casos.md` (UC-PSIP-07).

**Bloqueio registrado:** o HADS entra no código atrás de `psicologia.escalas.hads.ativa` (desligado). A licença foi obtida (decisão [W] 2026-12-08); ligar é PR na chave. A escala de sono fica fora pelo mesmo motivo. Nenhum texto de item é embutido: o psicólogo aplica o instrumento oficial e o sistema guarda só os pontos.

**Objetivo:** aplicar PHQ-9, GAD-7, catastrofização da dor e HADS no app, com gráfico.

**DoD:**
- item 9 do PHQ-9 positivo avisa só o psicólogo;
- licença do HADS e da escala de sono confirmada antes do PR [feito: licenças obtidas, decisão [W] 2026-12-08];
- nenhum teste restrito do SATEPSI.

**Plano de entrega (próximo PR):** `psi_escalas`/`psi_respostas` com PHQ-9, GAD-7 e PCS (catastrofização da dor), escritas no Psicologia e cifradas como o registro; gráfico por escala no prontuário; item 9 do PHQ-9 > 0 cria alerta visível só ao autor (nem equipe nem administrador), com log; HADS só entra com licença livre confirmada.

### US-PSI-005 · Documentos da Res. CFP 06/2019 com ICP-Brasil — **P1**

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 3 · ADR 0461

**Implementado em:** `Modules/Psicologia/Database/Migrations/2026_12_08_000020_create_psi_documentos_table.php` · `Modules/Psicologia/Entities/Documento.php` · `Modules/Psicologia/Http/Controllers/DocumentosController.php` · `Modules/Psicologia/Services/DocumentoPsicologicoAssinavel.php` (alvo `psicologia-documento`) · `Modules/Psicologia/Config/config.php` (`tipos_documento`, `declaracao_proibe`) · `resources/js/Pages/Psicologia/_components/Documentos.tsx`

**Testado em:** `Modules/Psicologia/Tests/Feature/PsicologiaDocumentosContratoTest.php`

**Casos:** `resources/js/Pages/Psicologia/Paciente.casos.md` (UC-PSIP-08). Laudo e parecer ficam para depois, como o plano previa.

**Objetivo:** emitir declaração, atestado psicológico, relatório, relatório multiprofissional, laudo e parecer.

**DoD:**
- declaração com trava contra citar sintomas;
- o modelo de atestado médico não é reaproveitado.

**Plano de entrega (depois da US-PSI-004):** declaração, atestado psicológico, relatório e relatório multiprofissional da Res. CFP 06/2019, cada um com o seu modelo; a declaração recusa texto com sintomas, CID ou diagnóstico; assinatura ICP-Brasil pelo mesmo caminho dos documentos do Fisio; laudo e parecer depois.

## 2. User stories — Premium

### US-PSI-006 · Grupos de TCC e ACT com registro individual — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** conduzir grupos de 8 a 10 sessões com presença, registro individual e psicoeducação no app.

**DoD:**
- registro individual por participante.

### US-PSI-007 · Diário de humor e sono ao lado da dor — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** o paciente registra humor e sono no app, ao lado do check-in de dor.

**DoD:**
- usa o app do Fisio.

### US-PSI-008 · Bloco psicológico do laudo biopsicossocial — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** preencher a seção do psicólogo no laudo conjunto do ServicoSocial.

**DoD:**
- a seção é travada para os demais e assinada só pelo psicólogo.

### US-PSI-009 · Teleconsulta conforme a Res. CFP 09/2024 — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** atender a distância conforme a Res. 09/2024.

**DoD:**
- registro conforme a resolução.

### US-PSI-010 · Resumo de sessão por IA com consentimento — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** a IA resume a sessão só com consentimento, sem guardar gravação.

**DoD:**
- sem gravação guardada;
- o psicólogo revisa antes de salvar.

