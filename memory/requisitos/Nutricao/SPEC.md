---
id: requisitos-nutricao-spec
module: Nutricao
version: "0.2.0"
last_updated: "2026-12-24"
owners: [W]
status: ativo
status_nota: "Lote 4 em construção: US-NUT-001, 002 e 005 entregues; 003, 004 e 006 planejadas (MVP todo); Premium backlog"
type: spec
scope: "Nutrição (prontuário nutricional e diário cruzado com a dor)"
pii: false
us_count: 12
us_list:
  - US-NUT-001
  - US-NUT-002
  - US-NUT-003
  - US-NUT-004
  - US-NUT-005
  - US-NUT-006
  - US-NUT-007
  - US-NUT-008
  - US-NUT-009
  - US-NUT-010
  - US-NUT-011
  - US-NUT-012
  - US-NUT-013
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Nutrição (prontuário nutricional e diário cruzado com a dor)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-NUT-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba Nutricao.

**Critério de pronto do MVP:** o nutricionista monta um plano calculado com a TACO, o paciente registra refeições e sintomas no app, e a equipe vê peso e dor no mesmo painel.

## 1. User stories — MVP (lote 4, fase 1)

### US-NUT-001 · Prontuário nutricional da Res. CFN 594/2017 — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 4 · ADR 0461

**Implementado em:** `Modules/Nutricao/Database/Migrations/2026_12_01_000001_create_nutricao_tables.php` · `Modules/Nutricao/Entities/Registro.php` · `Modules/Nutricao/Http/Controllers/ProntuarioController.php` · `Modules/Nutricao/Http/Controllers/DataController.php` · `resources/js/Pages/Nutricao/Index.tsx` · `resources/js/Pages/Nutricao/Prontuario.tsx`

**Testado em:** `Modules/Nutricao/Tests/Feature/NutricaoEsquemaContratoTest.php` · `Modules/Nutricao/Tests/Feature/NutricaoProntuarioContratoTest.php`

**Objetivo:** registrar anamnese, diagnóstico nutricional, conduta e evolução.

**DoD:**
- registro sem exclusão;
- só CRN escreve.

**Casos:** `resources/js/Pages/Nutricao/Index.casos.md` (UC-NUT-00..01) · `resources/js/Pages/Nutricao/Prontuario.casos.md` (UC-NUTP-01..03).

### US-NUT-002 · Antropometria com gráficos — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 4 · ADR 0461

**Implementado em:** `Modules/Nutricao/Entities/Antropometria.php` · `Modules/Nutricao/Http/Controllers/ProntuarioController.php` · `Modules/Nutricao/Config/config.php` (faixas) · `resources/js/Pages/Nutricao/Prontuario.tsx`

**Testado em:** `Modules/Nutricao/Tests/Feature/NutricaoEsquemaContratoTest.php` · `Modules/Nutricao/Tests/Feature/NutricaoProntuarioContratoTest.php`

**Objetivo:** registrar peso, IMC e cintura com gráfico.

**DoD:**
- evolução em gráfico por data.

**Casos:** `resources/js/Pages/Nutricao/Prontuario.casos.md` (UC-NUTP-05).

### US-NUT-003 · Recordatório 24h e plano calculado com a TACO — **P0**

**Implementado em:** _pendente_ — parcial em 2026-12-08. Feito: recordatório 24h e plano alimentar por refeição, alimento e porção com o CRN carimbado (`Modules/Nutricao/Entities/Recordatorio.php`, `Modules/Nutricao/Entities/PlanoAlimentar.php`, `Modules/Nutricao/Http/Controllers/PlanoAlimentarController.php`, `resources/js/Pages/Nutricao/_components/PlanoAlimentar.tsx`), testado em `Modules/Nutricao/Tests/Feature/NutricaoPlanoAlimentarContratoTest.php` (UC-NUTP-08). Falta: o cálculo pela TACO e o teste contra valores conhecidos da base — **bloqueado** até os termos de reuso comercial serem conferidos (`nutricao.taco_liberada = false` no config do módulo; nenhuma tabela da TACO embutida).

> owner: — · priority: p0 · status: blocked · type: story · fase: MVP · lote: 4 · ADR 0461

**Objetivo:** montar o plano alimentar calculado com a base TACO.

**DoD:**
- termos de reuso comercial da TACO conferidos antes do PR [a conferir] — **pendente:** o lote 4 não embute a TACO até os termos serem conferidos; se não permitirem, o plano sai por texto e porções e o cálculo fica para a base licenciada (US-NUT-007);
- teste de cálculo contra valores conhecidos da base.

### US-NUT-004 · Plano e diário alimentar no app cruzados com a dor — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 4 · ADR 0461

**Objetivo:** o paciente vê o plano do dia e registra refeições e sintomas intestinais no app do Fisio, no mesmo registro do check-in de dor.

**DoD:**
- o diário mora no portal do Fisio e é lido pelo Model do dono;
- equipe vê peso e dor no mesmo painel.

### US-NUT-005 · Permissão: só CRN prescreve dieta e suplemento — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 4 · ADR 0461

**Implementado em:** `Modules/Nutricao/Services/NutricaoAcesso.php` · `Modules/Nutricao/Http/Middleware/NutricaoLiberado.php` · `Modules/Nutricao/Http/Controllers/ProntuarioController.php`

**Testado em:** `Modules/Nutricao/Tests/Feature/NutricaoProntuarioContratoTest.php`

**Objetivo:** separar o acesso por categoria: só nutricionista prescreve.

**DoD:**
- teste de acesso por papel.

**Casos:** `resources/js/Pages/Nutricao/Prontuario.casos.md` (UC-NUTP-01, UC-NUTP-04). A prescrição de suplemento (US-NUT-006) usa a mesma regra (`NutricaoAcesso::podePrescrever`).

### US-NUT-006 · Termo de telenutrição e prescrição de suplementos com ICP-Brasil — **P1**

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 4 · ADR 0461

**Implementado em:** `Modules/Nutricao/Database/Migrations/2026_12_08_000002_create_nut_telenutricao_suplementos.php` · `Modules/Nutricao/Entities/TermoTelenutricao.php` · `Modules/Nutricao/Entities/PrescricaoSuplemento.php` · `Modules/Nutricao/Services/PrescricaoAssinavel.php` (alvo `nutricao-suplemento`) · `Modules/Nutricao/Http/Controllers/TelenutricaoController.php` · `Modules/Nutricao/Config/config.php` (`termo_telenutricao`) · `resources/js/Pages/Nutricao/_components/Telenutricao.tsx`

**Testado em:** `Modules/Nutricao/Tests/Feature/NutricaoTelenutricaoContratoTest.php`

**Casos:** `resources/js/Pages/Nutricao/Prontuario.casos.md` (UC-NUTP-09). O aceite fica registrado por versão do texto; travar a teleconsulta da agenda sem termo depende da agenda do Fisio, que é onde a modalidade `teleconsulta` mora.

**Objetivo:** assinar o termo de telenutrição antes do 1º atendimento e prescrever suplementos com ICP-Brasil.

**DoD:**
- termo conforme a Res. 760/2023;
- prescrição conforme a Res. 656/2020.

## 2. User stories — Premium

### US-NUT-007 · TBCA licenciada — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** usar a TBCA dentro do software, com licença.

**DoD:**
- licença paga confirmada antes [feito: licença obtida, decisão [W] 2026-12-08].

### US-NUT-008 · Protocolo low-FODMAP em 3 fases — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** conduzir o low-FODMAP em 3 fases.

**DoD:**
- fases com data e sintomas registrados.

### US-NUT-009 · Modelos anti-inflamatório e mediterrâneo — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** oferecer modelos de plano anti-inflamatório e mediterrâneo.

**DoD:**
- modelo é ponto de partida; o nutricionista ajusta.

### US-NUT-010 · Importação de bioimpedância — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** importar o resultado da bioimpedância.

**DoD:**
- arquivo importado ligado à data da avaliação.

### US-NUT-011 · Painel com FIQR, peso, vitamina D e dor — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** mostrar juntos FIQR, peso, vitamina D e dor.

**DoD:**
- FIQR vem do LinhaCuidado.

### US-NUT-012 · IA sugerindo cardápio validado pelo nutricionista — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** a IA sugere o cardápio e o nutricionista valida.

**DoD:**
- nada chega ao paciente sem validação.

### US-NUT-013 · Plano somado pela tabela de alimentos da própria clínica — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-24 · type: story

**Implementado em:** `Modules/Nutricao/`

**Testado em:** `Modules/Nutricao/Tests/Feature/NutricaoCalculoDoPlanoTest.php`

**Objetivo:** o plano alimentar é somado com a tabela que a clínica tem direito de usar, e o que falta é dito.

**DoD:**
- alimento sem valor aparece como falta, nunca como zero;
- repetir a tabela atualiza e não duplica;
- a 99 não vê a tabela da 98.
