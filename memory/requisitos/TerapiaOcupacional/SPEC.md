---
id: requisitos-terapiaocupacional-spec
module: TerapiaOcupacional
version: "0.3.0"
last_updated: "2026-12-01"
owners: [W]
status: ativo
status_nota: "MVP do lote 8 entregue: US-TO-001 a 005 e 011; instrumentos só em produção após licença (LICENCAS.md); revisão da RT em REVISAO-RT.md; Premium backlog"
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
- registro do WHODAS na OMS feito antes do PR [a conferir] — **conferido em 2026-12-02:** a OMS pede licença para incluir o WHODAS em prontuário eletrônico; pedido pronto para o [W] enviar em `LICENCAS.md`;
- domínio público do Barthel e do Lawton confirmado [a conferir] — **conferido em 2026-12-02: não são de domínio público** para software comercial (Barthel pela Mapi Research Trust; Lawton com copyright da Gerontological Society of America). Os três ficam **desligados em produção** até cada licença ser registrada em `LICENCAS.md`; mapa CIF e pontuação na revisão da RT (`REVISAO-RT.md`).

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

> owner: — · priority: p1 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: 8 · ADR 0461

**Implementado em:** `Modules/TerapiaOcupacional/Services/Pacing/DiarioDePacing.php` · `Modules/TerapiaOcupacional/Services/Pacing/DetectorPicoQueda.php` · `Modules/TerapiaOcupacional/Services/Pacing/PainelDePacing.php` · `Modules/TerapiaOcupacional/Services/Portal/PortalDaTo.php` · `Modules/TerapiaOcupacional/Services/Portal/CartaoDiarioDePacing.php` · `Modules/TerapiaOcupacional/Http/Controllers/PortalPacienteController.php` · `Modules/TerapiaOcupacional/Http/Controllers/TelessaudePacingController.php` · `Modules/NucleoPaciente/Contracts/CartaoDoPortal.php` · `Modules/Fisio/Services/ExtensoesDoPortal.php` · `resources/js/Pages/TerapiaOcupacional/Public/Diario.tsx` · `resources/js/Pages/TerapiaOcupacional/_components/TelessaudePacing.tsx`

**Testado em:** `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalAppPacienteContratoTest.php` · `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalPacingDetectorContratoTest.php`

**Objetivo:** o paciente registra energia e dor de 0 a 10 por período do dia, com cotas.

**DoD:**
- alerta pelo WhatsApp quando um pico de atividade vira queda;
- usa o app do Fisio.

**Entregue:** o portal do Fisio ganhou um contrato (`CartaoDoPortal`) para outro módulo pôr um cartão no app; a TO registra o cartão Diário de energia e dor, que abre `/terapia-ocupacional/p/{token}` com os mesmos portões do portal (token, PIN, consentimento) e só com plano ativo com TO. O paciente lança energia e dor (0 a 10) e blocos de 30 min por período (manhã, tarde, noite), hoje ou ontem; a TO combina a cota diária. Pico (blocos acima da cota × 1,5) seguido de queda (energia −3 ou dor +3 no dia seguinte) vira alerta no prontuário e aviso pelo WhatsApp pelas regras do Fisio (canal, autorização, silêncio); sem canal ou autorização, o alerta diz por quê. Sinal para conversar, não diagnóstico.

**Casos:** `resources/js/Pages/TerapiaOcupacional/Public/Diario.casos.md` (UC-TOD-01, 02, 04, 05).

### US-TO-005 · Termo de telessaúde da Res. COFFITO 619/2025 — **P1**

> owner: — · priority: p1 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: 8 · ADR 0461

**Implementado em:** `Modules/TerapiaOcupacional/Database/Migrations/2026_12_02_000001_create_terapiaocupacional_telessaude_pacing.php` · `Modules/TerapiaOcupacional/Entities/Termo.php` · `Modules/TerapiaOcupacional/Entities/TermoEvento.php` · `Modules/TerapiaOcupacional/Services/Telessaude/TermosDeTelessaude.php` · `Modules/TerapiaOcupacional/Entities/Registro.php` (modalidade) · `Modules/TerapiaOcupacional/Http/Controllers/ProntuarioController.php` · `Modules/TerapiaOcupacional/Config/config.php` (texto-modelo)

**Testado em:** `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalAppPacienteContratoTest.php`

**Objetivo:** assinar digitalmente o termo de telessaúde.

**DoD:**
- referência à Res. 619/2025, nunca à 516/2020.

**Entregue:** a TO emite o termo do plano (modalidades síncrona e/ou assíncrona; texto e hash da versão da config); o paciente ou o representante legal aceita ou revoga no app, com nome, papel, IP, navegador e hash (assinatura eletrônica simples). Evolução por telessaúde só grava com o termo aceito cobrindo a modalidade, e a assinatura do registro inclui a modalidade e o termo; o diário de pacing exige a modalidade assíncrona. O texto-modelo cita a Res. COFFITO nº 619/2025 e a LGPD e está na revisão da RT e do jurídico (`REVISAO-RT.md`). Assinatura ICP-Brasil do paciente não entra (o paciente não tem certificado).

**Casos:** `resources/js/Pages/TerapiaOcupacional/Public/Diario.casos.md` (UC-TOD-03).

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

