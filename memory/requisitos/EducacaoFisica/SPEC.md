---
id: requisitos-educacaofisica-spec
module: EducacaoFisica
version: "0.2.0"
last_updated: "2026-12-01"
owners: [W]
status: ativo
status_nota: "Lote 7 em construção: US-EF-001, 002 e 003 entregues; 004 e 005 planejadas (MVP todo); Premium backlog"
type: spec
scope: "Educação física (exercício para a vida toda e turmas)"
pii: false
us_count: 10
us_list:
  - US-EF-001
  - US-EF-002
  - US-EF-003
  - US-EF-004
  - US-EF-005
  - US-EF-006
  - US-EF-007
  - US-EF-008
  - US-EF-009
  - US-EF-010
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Educação física (exercício para a vida toda e turmas)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-EF-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba EducacaoFisica.

**Critério de pronto do MVP:** um paciente com alta da fisio entra numa turma, faz check-in por QR Code e tem a dose ajustada pela dor de 24 h.

## 1. User stories — MVP (lote 7, fase 2)

### US-EF-001 · Perfil CREF, plano assinado e termo da Res. CONFEF 542/2024 — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 7 · ADR 0461

**Implementado em:** `Modules/EducacaoFisica/Database/Migrations/2026_12_01_000001_create_educacaofisica_tables.php` · `Modules/EducacaoFisica/Entities/PlanoIndividual.php` · `Modules/EducacaoFisica/Services/EducacaoFisicaAcesso.php` · `Modules/EducacaoFisica/Http/Controllers/AcompanhamentoController.php` · `Modules/EducacaoFisica/Http/Controllers/DataController.php` · `Modules/EducacaoFisica/Config/config.php` (modalidades, termo, 30 dias) · `resources/js/Pages/EducacaoFisica/Index.tsx` · `resources/js/Pages/EducacaoFisica/Acompanhamento.tsx`

**Testado em:** `Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaEsquemaContratoTest.php` · `Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaAcompanhamentoContratoTest.php`

**Objetivo:** o educador físico tem perfil com CREF, plano individual assinado e termo de consentimento eletrônico.

**DoD:**
- prescrição a distância vale até 30 dias;
- o sistema aceita CREF e CREFITO para pilates.

**Casos:** `resources/js/Pages/EducacaoFisica/Index.casos.md` (UC-EF-00..01) · `resources/js/Pages/EducacaoFisica/Acompanhamento.casos.md` (UC-EFA-01, UC-EFA-03, UC-EFA-04). O plano grava o conselho do autor (CREF; CREFITO só no pilates), a versão do termo aceito e o hash do conteúdo assinado; mudar é assinar um plano novo.

### US-EF-002 · Passagem da fisio para o educador físico — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 7 · ADR 0461

**Implementado em:** `Modules/EducacaoFisica/Entities/Passagem.php` · `Modules/EducacaoFisica/Services/DadosDaFisio.php` (lê `Record::secaoDoLaudo` do Fisio) · `Modules/EducacaoFisica/Http/Controllers/AcompanhamentoController.php` · `resources/js/Pages/EducacaoFisica/Acompanhamento.tsx`

**Testado em:** `Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaEsquemaContratoTest.php` · `Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaAcompanhamentoContratoTest.php`

**Objetivo:** receber da fisio o resumo de alta, as restrições e o encaminhamento anexado.

**DoD:**
- sem encaminhamento guardado, não há prescrição;
- resumo lido do Fisio pelo Model do dono.

**Casos:** `resources/js/Pages/EducacaoFisica/Acompanhamento.casos.md` (UC-EFA-02, UC-EFA-03).

### US-EF-003 · Motor de dose por regra explícita — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 7 · ADR 0461

**Implementado em:** `Modules/EducacaoFisica/Services/MotorDose.php` (regra `dose-ef-v1`) · `Modules/EducacaoFisica/Entities/AjusteDose.php` · `Modules/EducacaoFisica/Services/DadosDaFisio.php` (dor do check-in do app) · `Modules/EducacaoFisica/Http/Controllers/AcompanhamentoController.php` · `resources/js/Pages/EducacaoFisica/Acompanhamento.tsx`

**Testado em:** `Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaEsquemaContratoTest.php` · `Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaAcompanhamentoContratoTest.php`

**Objetivo:** ajustar o volume pela dor de 24 h e pelo Borg, sem IA.

**DoD:**
- dor de 24 h até 2 pontos acima da base e Borg no alvo: volume sobe 10%; piorou: volta um nível;
- é sugestão que o educador físico aprova, com registro.

**Casos:** `resources/js/Pages/EducacaoFisica/Acompanhamento.casos.md` (UC-EFA-05, UC-EFA-06). "Piorou" = dor de 24 h acima de base + 2; voltar um nível tira os 10% (volume ÷ 1,10). Borg fora do alvo com dor aceitável: manter.

### US-EF-004 · Bateria de testes com reavaliação — **P1**

**Implementado em:** _pendente_ — parcial em 2026-12-08. Feito: bateria com TC6, sentar-levantar 30 s, TUG, Borg e dor antes e depois; dor de 24 h lida do check-in do app pelo Model do Fisio; gráfico por teste e aviso de reavaliação em 6 e 12 semanas (`Modules/EducacaoFisica/Entities/Bateria.php`, `Modules/EducacaoFisica/Http/Controllers/BateriasController.php`, `Modules/EducacaoFisica/Services/DadosDaFisio.php` (`dorNoDia`), `resources/js/Pages/EducacaoFisica/_components/Bateria.tsx`), testado em `Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaBateriaContratoTest.php` (UC-EFA-07). Falta: o FIQR lido do LinhaCuidado — **depende** da US-LC-003 (instrumentos comuns nos marcos), em PR de outra sessão; quando ela entrar, a tela lê o FIQR pelo Model do dono.

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 7 · ADR 0461

**Objetivo:** aplicar TC6, sentar-levantar 30 s, TUG, Borg e dor antes, depois e em 24 h, com gráfico.

**DoD:**
- aviso de reavaliação a cada 6 a 12 semanas;
- FIQR vem do LinhaCuidado.

**Próximo PR (lote 7, parte 2):** tabela `ef_testes` com TC6, sentar-levantar 30 s, TUG, Borg e dor antes/depois/24 h; gráfico na tela de acompanhamento; aviso quando a última bateria passar de 6 semanas (alerta) e 12 (vencida); FIQR lido do LinhaCuidado pelo Model do dono.

### US-EF-005 · Turmas com check-in por QR Code e lista de espera — **P1**

**Implementado em:** _pendente_ — parcial: `Modules/EducacaoFisica/Http/Controllers/TurmasController.php` · `Modules/EducacaoFisica/Services/Turmas.php` · `Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaTurmasContratoTest.php` (UC-EFA-08). Falta a leitura do QR pela câmera no app do Fisio e o envio da retomada pelo módulo Whatsapp.

> owner: — · priority: p1 · status: doing · type: story · fase: MVP · lote: 7 · ADR 0461

**Objetivo:** gerir grade, vagas, check-in por QR Code e lista de espera, com retomada pelo WhatsApp depois de faltas.

**DoD:**
- treino e check-in de sintomas no app do Fisio.

**Entregue (2026-12-08):** `ef_turmas`, `ef_matriculas` com espera em ordem de chegada e promoção automática, `ef_presencas` só-insert, QR assinado por aula só na janela (15 min antes até o fim), check-in pelo token + PIN do portal do Fisio, faltas seguidas com marca de retomar na tela.

**Dependências registradas:** (1) tela de leitura do QR no portal do Fisio (módulo Fisio); (2) envio da retomada pelo WhatsApp (módulo Whatsapp) — hoje só a marca `retomar` aparece para o educador.

## 2. User stories — Premium

### US-EF-006 · Wearables — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** importar frequência cardíaca, passos e sono.

**DoD:**
- consentimento específico.

### US-EF-007 · Painel de adesão por turma e alerta de abandono — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** mostrar a adesão por turma e alertar abandono.

**DoD:**
- regra explícita.

### US-EF-008 · Aula ao vivo — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** dar aula ao vivo para a turma.

**DoD:**
- conforme a Res. CONFEF 542/2024.

### US-EF-009 · Câmera com IA só para contar repetições — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** contar repetições e medir amplitude pela câmera.

**DoD:**
- processado no aparelho, sem guardar vídeo;
- sem prometer correção (evita virar dispositivo médico).

### US-EF-010 · Modo rede de estúdios com Wellhub e TotalPass — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** operar em rede de estúdios com Wellhub e TotalPass.

**DoD:**
- sem virar gestão de academia.

