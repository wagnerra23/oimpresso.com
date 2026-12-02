---
id: requisitos-terapiaocupacional-spec
module: TerapiaOcupacional
version: "0.2.0"
last_updated: "2026-12-01"
owners: [W]
status: ativo
status_nota: "Lote 8 em construção: US-TO-001, 002, 003 e 011 entregues; 004 e 005 planejadas (MVP todo); Premium backlog"
type: spec
scope: "Terapia ocupacional (funcionalidade para o laudo)"
pii: false
us_count: 11
us_list:
  - US-TO-001
  - US-TO-002
  - US-TO-003
  - US-TO-004
  - US-TO-005
  - US-TO-006
  - US-TO-007
  - US-TO-008
  - US-TO-009
  - US-TO-010
  - US-TO-011
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Terapia ocupacional (funcionalidade para o laudo)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-TO-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba TerapiaOcupacional.

**Critério de pronto do MVP:** o WHODAS aplicado em 3 momentos aparece em gráfico e pré-preenche a seção funcional do laudo conjunto com os códigos CIF.

## 1. User stories — MVP (lote 8, fase 2)

### US-TO-001 · Prontuário de TO da Res. COFFITO 415/2012 — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 8 · ADR 0461

**Implementado em:** `Modules/TerapiaOcupacional/Database/Migrations/2026_12_01_000001_create_terapiaocupacional_tables.php` · `Modules/TerapiaOcupacional/Entities/Registro.php` · `Modules/TerapiaOcupacional/Services/TerapiaOcupacionalAcesso.php` · `Modules/TerapiaOcupacional/Http/Controllers/ProntuarioController.php` · `Modules/TerapiaOcupacional/Http/Controllers/DataController.php` · `resources/js/Pages/TerapiaOcupacional/Index.tsx` · `resources/js/Pages/TerapiaOcupacional/ProntuarioTo.tsx`

**Testado em:** `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalEsquemaContratoTest.php` · `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalProntuarioContratoTest.php`

**Objetivo:** registrar perfil ocupacional, diagnóstico e prognóstico terapêutico-ocupacional e evolução assinada.

**DoD:**
- guarda de 5 anos;
- evolução assinada.

**Entregue:** perfil ocupacional, diagnóstico, prognóstico e evolução; cada registro assinado (SHA-256 do conteúdo + CREFITO do autor autenticado) e com `guardar_ate` = data + 5 anos; sem UPDATE/DELETE (model e trigger); só a TO ativa da equipe com CREFITO completo escreve. Assinatura ICP-Brasil: quando o ServicoSocial (que já a tem) estiver no main.

**Casos:** `resources/js/Pages/TerapiaOcupacional/Index.casos.md` (UC-TO-00..01) · `resources/js/Pages/TerapiaOcupacional/ProntuarioTo.casos.md` (UC-TOP-01..04).

### US-TO-002 · WHODAS, Barthel e Lawton com gráfico — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 8 · ADR 0461

**Implementado em:** `Modules/TerapiaOcupacional/Services/Instrumentos/CatalogoFuncional.php` · `Modules/TerapiaOcupacional/Services/Instrumentos/PontuacaoFuncional.php` · `Modules/TerapiaOcupacional/Entities/Aplicacao.php` · `Modules/TerapiaOcupacional/Http/Controllers/ProntuarioController.php` · `Modules/TerapiaOcupacional/Config/config.php` (instrumentos liberados) · `resources/js/Pages/TerapiaOcupacional/ProntuarioTo.tsx`

**Testado em:** `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalPontuacaoContratoTest.php` · `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalInstrumentosContratoTest.php` · `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalEsquemaContratoTest.php`

**Objetivo:** aplicar WHODAS 2.0 (12 e 36 itens), Barthel e Lawton no motor de questionários, com gráfico.

**DoD:**
- registro do WHODAS na OMS feito antes do PR [a conferir] — **pendente [W]:** sem o registro, o WHODAS fica desligado em produção (`terapiaocupacional.instrumentos_liberados` só o liga em local, staging e testes); liberar = PR nessa chave depois do registro;
- domínio público do Barthel e do Lawton confirmado [a conferir] — **pendente:** revisão da responsável técnica; os dois ficam liberados.

**Entregue:** motor próprio do módulo (o do Fisio é interno dele), no mesmo padrão: estrutura publicada, respostas transcritas por código de item, **sem enunciado** (a TO aplica o formulário impresso da versão validada). WHODAS 2.0 com pontuação simples por domínio e total (o percentual é transformação linear da faixa, não o escore IRT da OMS); WHODAS 36 com D5.5 a D5.8 só para quem trabalha; Barthel de 0 a 100; Lawton (Lawton e Brody 1969) de 0 a 8. Todo item obrigatório, sem rateio. Gráfico por data por instrumento. Aplicação sem UPDATE/DELETE.

**Casos:** `resources/js/Pages/TerapiaOcupacional/ProntuarioTo.casos.md` (UC-TOP-05..06).

### US-TO-003 · Mapa CIF que pré-preenche a seção funcional do laudo — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 8 · ADR 0461

**Implementado em:** `Modules/TerapiaOcupacional/Services/MapaCif.php` · `Modules/TerapiaOcupacional/Services/SecaoFuncionalDoLaudo.php` · `Modules/TerapiaOcupacional/Services/Instrumentos/CatalogoFuncional.php` (código CIF por item) · `resources/js/Pages/TerapiaOcupacional/ProntuarioTo.tsx`

**Testado em:** `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalPontuacaoContratoTest.php` · `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalInstrumentosContratoTest.php`

**Objetivo:** ligar cada item ao código CIF e pré-preencher a seção funcional do laudo conjunto com a série histórica.

**DoD:**
- autocuidado: Barthel e WHODAS D3; trabalho: WHODAS D5, Lawton e ergonomia; locomoção: WHODAS D2;
- a TO fornece evidência; não calcula a deficiência.

**Entregue:** cada item do WHODAS, do Barthel e do Lawton tem código CIF (mapa a conferir pela responsável técnica). `SecaoFuncionalDoLaudo::resumo(businessId, pacienteId)` devolve a seção no formato do contrato `FonteDaSecao` do ServicoSocial (título, referência, itens rótulo/valor) mais os domínios com a série histórica e os códigos CIF; nenhum qualificador, grau ou IFBr-M. A prévia aparece no prontuário da TO. A ligação ao laudo conjunto do ServicoSocial é a US-TO-011.

**Casos:** `resources/js/Pages/TerapiaOcupacional/ProntuarioTo.casos.md` (UC-TOP-07).

### US-TO-004 · Diário de pacing no app — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 8 · ADR 0461

**Objetivo:** o paciente registra energia e dor de 0 a 10 por período do dia, com cotas.

**DoD:**
- alerta pelo WhatsApp quando um pico de atividade vira queda;
- usa o app do Fisio.

### US-TO-005 · Termo de telessaúde da Res. COFFITO 619/2025 — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 8 · ADR 0461

**Objetivo:** assinar digitalmente o termo de telessaúde.

**DoD:**
- referência à Res. 619/2025, nunca à 516/2020.

### US-TO-011 · Ligar a seção funcional ao laudo conjunto do ServicoSocial — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 8 · ADR 0461

**Implementado em:** `Modules/ServicoSocial/Services/Fontes/FonteTerapiaOcupacional.php` · `Modules/ServicoSocial/Config/config.php` (`secoes.terapeuta_ocupacional.fonte`) · `Modules/TerapiaOcupacional/Services/SecaoFuncionalDoLaudo.php`

**Testado em:** `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalLaudoConjuntoContratoTest.php`

**Objetivo:** a seção `terapeuta_ocupacional` do laudo conjunto (US-SS-003) vem pré-preenchida pela TO.

**DoD:**
- depois do #11725 no main: `FonteTerapiaOcupacional` no ServicoSocial implementa `FonteDaSecao` chamando `Modules\TerapiaOcupacional\Services\SecaoFuncionalDoLaudo::resumo`, e `servicosocial.secoes.terapeuta_ocupacional.fonte` aponta para ela;
- teste: seção do laudo com a série e os códigos CIF; sem o pacote da TO, texto livre.

**Entregue:** o #11725 entrou no main durante o lote; a fonte da seção `terapeuta_ocupacional` do laudo conjunto agora é `FonteTerapiaOcupacional` (do ServicoSocial), que lê pelo serviço deste módulo e devolve a série dos instrumentos, os códigos CIF e o aviso de que não calcula a deficiência. Sem o pacote da TO na empresa, a seção fica em texto livre.

**Casos:** `resources/js/Pages/TerapiaOcupacional/ProntuarioTo.casos.md` (UC-TOP-08).

## 2. User stories — Premium

### US-TO-006 · COPM por parceria — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** aplicar a COPM oficial por parceria com a COPM Inc.

**DoD:**
- sem cópia do instrumento.

### US-TO-007 · Ergonomia do posto com fotos e carta ao empregador — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** avaliar o posto de trabalho com fotos e gerar carta ao empregador.

**DoD:**
- fotos com consentimento.

### US-TO-008 · Catálogo de tecnologia assistiva — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** registrar indicação e entrega de tecnologia assistiva.

**DoD:**
- registro de entrega.

### US-TO-009 · Rotina semanal com cotas sugeridas pela IA — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** a IA sugere cotas semanais e a TO aprova.

**DoD:**
- sempre sugestão aprovada pela TO.

### US-TO-010 · Painel TO, fisio e psicologia sobre os domínios CIF — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** mostrar os mesmos domínios CIF vistos por TO, fisio e psicologia.

**DoD:**
- dados lidos pelo Model de cada módulo dono.

