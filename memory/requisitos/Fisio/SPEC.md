---
id: requisitos-fisio-spec
module: Fisio
version: "1.1"
last_updated: "2026-12-24"
owner: wagner
status: rascunho
status_nota: "ativo desde 2026-10-18 (ADR 0437 aceita); F1 no main, atrás do pacote fisio_module; em 2026-10-19 só US-FISIO-011 (texto dos questionários) e US-FISIO-012 seguem abertas"
type: spec
scope: vertical (fisioterapia, autônomo e consultório pequeno)
related_adrs:
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0093-multi-tenant-isolation-tier-0
  - 0306-strangler-spec-anchored-reconstrucao-sdd
  - 0368-funil-admissao-feature-pesquisa-propoe-w-admite
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
  - 0264-governanca-executavel-trio-dominio-e2e
  - 0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada
---

# SPEC — Fisio (fisioterapia: programa domiciliar, constância e prontuário)

> **Decisão:** [ADR 0437](../../decisions/0437-modulo-fisio-vertical-fisioterapia.md) — aceita por [W] em 2026-10-18.
> **Responsável técnica do conteúdo clínico:** a fisioterapeuta responsável técnica.
> **Como executar:** [`HANDOFF-F1.md`](HANDOFF-F1.md) (ordem, regras duras, modelo de dados) e as especificações por etapa em [`etapas/`](etapas/).
> **Convenção do ID:** `US-FISIO-NNN`. As US abaixo são a F1 "Constância"; F2 a F4 entram depois, cada uma admitida pelo funil da ADR 0368.

## User Stories — F1 Constância

### US-FISIO-001 · Trio SDD da F1 e US no SPEC — **P0**

**Implementado em:** `memory/requisitos/Fisio/features/f1-constancia/requirements.md` · `memory/requisitos/Fisio/features/f1-constancia/plan.md` · `memory/requisitos/Fisio/features/f1-constancia/tasks.md` · verificado@b5fcc98 (2026-12-08) — o trio liga as US-FISIO-001..012 e passa no `feature-lint`; prova em `scripts/governance/fisio-f1-loop.test.mjs` (roda o lint real sobre a pasta, com controle de trio quebrado)

**Testado em:** `scripts/governance/fisio-f1-loop.test.mjs`

> owner: wagner · priority: p0 · estimate: 2h · status: done · type: story
> `npm run sdd:init -- Fisio/f1-constancia --us US-FISIO-001 ...` e `feature-lint --check` verde. Concilia os 4 ajustes do HANDOFF (XP por config, justificativa de contraindicação, busca na F1 condicionada, WhatsApp pelo `ChannelDriverFactory`).

**DoD:** trio `requirements.md` · `plan.md` · `tasks.md` em `features/f1-constancia/` com as US-FISIO-001..012 ligadas, e `npm run feature:lint:check` sem erro.

### US-FISIO-002 · Esqueleto `Modules/Fisio` (ativação por empresa, permissões, menu condicionado) — **P0**

**Implementado em:** `Modules/Fisio/module.json` · `Modules/Fisio/Http/Controllers/DataController.php` (pacote `fisio_module`, permissões `fisio.*`) · `Modules/Fisio/Providers/FisioServiceProvider.php` · verificado@7e6237c (2026-10-19, esqueleto do #9536)

> owner: — · priority: p0 · estimate: 4h · status: done · type: story
> blocked_by: US-FISIO-001. DoD: empresa sem o pacote não vê menu nem rota (`FisioModuloVisibilidadeTest`, `FisioModuloContratoTest`). `ModuleUtil` pelo container.

**DoD:** pacote `fisio_module` nasce desligado e permissões `fisio.*` sem concessão padrão; empresa sem o pacote ou usuário sem `fisio.access` não vê o menu nem abre `/fisio`; sem hardcode de business e sem `forceDelete` em dado clínico — `FisioModuloVisibilidadeTest`, `FisioModuloContratoTest`.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioModuloVisibilidadeTest.php` · `Modules/Fisio/Tests/Feature/FisioModuloContratoTest.php` (este estava sem lane até 2026-10-19; entrou na `verticais-pest`)

### US-FISIO-003 · Schema, models e append-only de prontuário e ledger do jogo — **P0**

**Implementado em:** `Modules/Fisio/Database/Migrations/2026_10_18_000001_create_fisio_tables.php` · `Modules/Fisio/Entities/` · verificado@b9a7a58 (2026-10-18, #9537)

> owner: — · priority: p0 · estimate: 6h · status: done · type: story
> blocked_by: US-FISIO-002. DoD: isolamento 98×99 (`FisioMultiTenantTest`); UPDATE/DELETE em registro assinado falha (`FisioProntuarioTest`); nenhum `forceDelete` em dado clínico.

**DoD:** as 11 tabelas `fisio_*` com `business_id` e escopo entre 98 e 99; trigger recusa UPDATE/DELETE em `fisio_records` assinado e em `fisio_game_ledger`; nenhum `forceDelete` em dado clínico — `FisioEsquemaContratoTest`.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioEsquemaContratoTest.php`

### US-FISIO-004 · Biblioteca semeada e revisada pela responsável técnica — **P0**

**Implementado em:** `Modules/Fisio/Http/Controllers/BibliotecaController.php` · rotas `fisio.biblioteca.*` · tela `Modules/Fisio/Resources/js/Pages/Fisio/Biblioteca/Index.tsx` · seed `Modules/Fisio/Database/Seeders/FisioBibliotecaSeeder.php` + `Modules/Fisio/Database/Seeders/biblioteca-l0.php` (38 exercícios, aprovados sem ressalvas pela responsável técnica, Dra. Djenane Detroz, CREFITO 18.341-F, em 2026-10-19), semeado no deploy por `Modules/Fisio/Database/Migrations/2026_10_19_000090_seed_biblioteca_global_fisio.php` — veredito pela lane Verticais (`FisioBibliotecaTest`, `FisioBibliotecaFavoritosTest`, `BibliotecaL0Test`)

> owner: — · priority: p0 · estimate: 4h · status: done · type: story
> blocked_by: US-FISIO-003. 38 exercícios com `times_per_day`, avisos de respiração/apoio e `contraindication_flags`. DoD: revisão da responsável técnica anotada no PR. Detalhe: `etapas/01-biblioteca.md`.

**DoD:** a biblioteca global (`business_id` nulo) aparece para toda clínica com o módulo e o exercício próprio só para a dona; exercício próprio grava com a empresa da sessão e `is_custom`; global responde 403 à edição e próprio de outra empresa 404; filtro por região e busca por texto em nome e sinônimos (busca na F1 aceita por [W] em 2026-10-18, ADR 0437 §14 nº 3) — `FisioBibliotecaTest`; favorito por profissional na empresa (favoritar um global não o altera), filtros de posição e equipamento das listas fechadas de `config('fisio.biblioteca.*')` combinados com região, busca e "só favoritos", e posição/equipamento no exercício próprio (comparativo Physitrack, 2026-10-18) — `FisioBibliotecaFavoritosTest`. Seed dos 38 com as listas fechadas — `BibliotecaL0Test` (UC-FBI-11).

**Mídia do exercício próprio (parcial, comparativo Physitrack):** foto JPG/PNG/WebP ou vídeo MP4 curto no exercício da clínica, guardado pelo backbone `Modules/Arquivos` (ADR 0123/0214) sob a empresa da sessão e servido por rota com checagem de empresa; global recusa (403); tipo, tamanho e declaração "não mostra paciente" no servidor; remoção reversível só da dona — `Modules/Fisio/Http/Controllers/BibliotecaMidiaController.php`, `Modules/Fisio/Services/MidiaExercicio.php`, `FisioBibliotecaMidiaTest` (UC-FBI-05..07). Fica para depois: transcodificação, quadros-chave e PDF do exercício (`etapas/01-biblioteca.md` §3.6–3.7).

**Lint de linguagem Anvisa (etapa 01 B-06):** exercício próprio, protocolo (editar e salvar do programa) e instruções do programa (instrução de parada, versão de crise, observação do exercício) com termo proibido da ADR 0437 §5 voltam 422, com mensagem em PT-BR que diz o termo e o motivo; a lista é `config('fisio.linguagem_anvisa.termos_proibidos')`, cópia literal da ADR — `Modules/Fisio/Services/LinguagemAnvisa.php`, `FisioLinguagemAnvisaTest` (UC-FBI-12).

**Testado em:** `Modules/Fisio/Tests/Feature/FisioBibliotecaTest.php` · `Modules/Fisio/Tests/Feature/FisioBibliotecaFavoritosTest.php` · `Modules/Fisio/Tests/Feature/FisioBibliotecaMidiaTest.php`

### US-FISIO-005 · Pacientes e prontuário conforme Res. COFFITO 414/2012 — **P0**

**Implementado em:** `Modules/Fisio/Http/Controllers/PacientesController.php` · `Modules/Fisio/Http/Controllers/RegistrosController.php` · rotas `fisio.pacientes.*` (`Modules/Fisio/Routes/web.php`) · telas `Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Index.tsx` e `Show.tsx` (+ charters) · exportação em PDF `Modules/Fisio/Http/Controllers/ProntuarioPdfController.php` + `Modules/Fisio/Services/ProntuarioExportacao.php` (UC-FPS-19..20) — veredito pela lane Verticais (`FisioPacienteCrudTest`, `FisioProntuarioTest`, `FisioProntuarioPdfTest`)

> owner: — · priority: p0 · estimate: 8h · status: done · type: story
> blocked_by: US-FISIO-003. Paciente é `contact`; avaliação, evolução e adendo carimbados com nome e CREFITO; marcadores de condição. DoD: `FisioPacienteCrudTest`, `FisioProntuarioTest`.

**DoD:** paciente criado sobre um `contact` da empresa, um por contato, meta 1–7 e marcadores da lista fechada; excluir só bloqueia; avaliação/evolução/adendo carimbados com usuário, CREFITO e hora do servidor; avaliação exige os campos mínimos da Res. 414; registro assinado responde 405 a PUT/DELETE; o prontuário exporta em PDF (registros assinados em ordem cronológica, carimbados) e cada exportação fica no `activity_log` — `FisioPacienteCrudTest`, `FisioProntuarioTest`, `FisioProntuarioPdfTest`. Melhoria do comparativo (cadastro): contato apagado recusado, contato escolhido por busca no servidor e contato criado na hora sem duplicar celular — `FisioPacienteContatoTest` (UC-FPI-05..07).

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPacienteCrudTest.php` · `Modules/Fisio/Tests/Feature/FisioProntuarioTest.php` · `Modules/Fisio/Tests/Feature/FisioProntuarioPdfTest.php` · `Modules/Fisio/Tests/Feature/FisioPacienteContatoTest.php`

**Ampliação 2026-10-18 · fisioterapeuta responsável e transferência (feito).** Cada paciente tem um responsável, usuário da mesma empresa com acesso ao Fisio; quem cadastra é o responsável. A lista mostra e filtra por responsável ("Meus pacientes") e a ficha transfere para outro profissional da empresa. Cada transferência fica no `activity_log` (quem, de quem, para quem, quando) e nada se apaga. Transferir exige `fisio.editar`; destino de outra empresa ou sem acesso ao Fisio responde 422. Pacientes cadastrados antes da coluna ficam sem responsável até alguém transferir. Fora: notificações e comparação entre profissionais. Referência: a Physitrack permite compartilhar e transferir clientes entre profissionais. Casos UC-FPI-20 e UC-FPS-30..32.
Implementado em `Modules/Fisio/Http/Controllers/ResponsavelController.php` · `Modules/Fisio/Services/ResponsavelPaciente.php` · migration `Modules/Fisio/Database/Migrations/2026_10_18_000003_add_responsible_user_to_fisio_patients.php` · componentes `Modules/Fisio/Resources/js/Pages/Fisio/_components/ResponsavelPaciente.tsx` e `FiltroResponsavel.tsx`. Testado em `Modules/Fisio/Tests/Feature/FisioPacienteResponsavelTest.php`.

### US-FISIO-006 · Editor de programa, protocolos-modelo e aviso de contraindicação — **P0**

**Implementado em:** `Modules/Fisio/Http/Controllers/ProgramasController.php` · `Modules/Fisio/Http/Controllers/ProtocolosController.php` · `Modules/Fisio/Services/EditorProgramaPayload.php` · rotas `fisio.pacientes.programas.store`, `fisio.programas.*`, `fisio.protocolos.*` (`Modules/Fisio/Routes/web.php`) · tela `Modules/Fisio/Resources/js/Pages/Fisio/_components/EditorPrograma.tsx` montada na ficha (`Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Show.tsx`) — veredito pela lane Verticais (`FisioProgramaEditorTest`)

> owner: — · priority: p0 · estimate: 8h · status: done · type: story
> blocked_by: US-FISIO-004, US-FISIO-005. Aviso nunca bloqueia; exige justificativa que vai ao prontuário (ADR 0437 §13.2). DoD: `FisioProgramaEditorTest`.

**DoD:** programa nasce ativo, `origin=manual`, `created_by` da sessão, limiar padrão 7, com instrução de parada obrigatória; novo ativo encerra o anterior; item herda a dose padrão e vai para o fim; dose validada sem tocar outro item; reordenar exige a lista exata; remover recompacta sem tocar check-in; exercício de outra clínica recusado; contraindicação responde 409 sem gravar e, confirmada, grava quem/quais/quando e a justificativa no item e um registro novo no prontuário; protocolo-modelo aplicado vira `origin=protocolo`, modelo global só se copia (editar = 403) — `FisioProgramaEditorTest`. Conteúdo clínico (exercícios e protocolos globais) aguarda a responsável técnica: sem seed, o editor funciona com exercícios da clínica e mostra estado vazio.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioProgramaEditorTest.php`

### US-FISIO-007 · Portal do paciente (link + PIN, consentimentos, check-in, telemonitoramento) — **P0**

**Implementado em:** `Modules/Fisio/Services/PortalTokenService.php` · `Modules/Fisio/Services/Consentimentos.php` · `Modules/Fisio/Services/CheckinDoPortal.php` · `Modules/Fisio/Services/AparelhosDoPortal.php` · `Modules/Fisio/Http/Controllers/PortalController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.tsx`

> owner: — · priority: p0 · estimate: 12h · status: done · type: story
> blocked_by: US-FISIO-006. Token HMAC + PIN com lockout (padrão OficinaAuto); consentimentos versionados; check-in idempotente com sinais de alerta; cada check-in vira registro de telemonitoramento (Res. COFFITO 619/2025). DoD: `FisioPortalAcessoTest`, `FisioCheckinTest`, `FisioPortalSegurancaClinicaTest`.

**Corte US-FISIO-007a (feito, 2026-10-18) · link + PIN e consentimentos.** A clínica gera na ficha um link do portal (token assinado com o business dentro, guardado só em hash, 30 dias, gerar outro revoga o anterior) e um PIN de 4 dígitos mostrado uma vez; 5 PINs errados travam por 30 min. As rotas públicas `/fisio/p/{token}` ficam fora do middleware de admin, com sessão própria do paciente amarrada ao link e escopo pelo business do token: paciente bloqueado, de outra clínica ou de clínica sem o pacote cai no mesmo estado vazio. Consentimentos separados e carimbados (versão da config, IP, canal, data): `teleatendimento` obrigatório para ver o programa, `whatsapp` e `camera` opcionais, revogáveis pelo portal. Implementado em `Modules/Fisio/Services/PortalTokenService.php` · `Modules/Fisio/Services/Consentimentos.php` · `Modules/Fisio/Http/Controllers/PortalController.php` · `Modules/Fisio/Http/Controllers/PortalLinkController.php` · tela mínima `Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.tsx` e botão `Modules/Fisio/Resources/js/Pages/Fisio/_components/LinkPortal.tsx` na ficha. Testado em `Modules/Fisio/Tests/Feature/FisioPortalAcessoTest.php` e `Modules/Fisio/Tests/Feature/FisioPortalLinkTest.php`. Falta (US-FISIO-007b): gravar o check-in, o telemonitoramento, sinais de alerta e modo pausa (`FisioCheckinTest`, `FisioPortalSegurancaClinicaTest`) e a tela desenhada.

**Corte US-FISIO-007b (2026-10-19) · telas do paciente e check-in.** "Como foi hoje" grava `fisio_checkins` uma vez por dia (reenvio atualiza; UNIQUE no banco), só com itens do programa ativo, dor 0–10, esforço fechado, observação até 280 caracteres e sinais da lista fechada; o 1º envio do dia gera o `fisio_records` `telemonitoramento` (assíncrono, canal portal, assinado pelo sistema, ligado ao check-in por `checkin_id`) e reenvio com relato diferente gera `adendo` (`Modules/Fisio/Services/CheckinDoPortal.php`). Depois de gravar dispara `CheckinRegistrado` (o JogoService lança só a diferença positiva). Sinal de alerta novo notifica o profissional do programa e o responsável (`Modules/Fisio/Notifications/SinalDeAlertaNotification.php`, sino do sistema) e o painel já o põe na fila de atenção. Dor ≥ limiar do programa ou sinal de alerta: resposta e tela só com a `stop_instruction`. "Lembrar este aparelho por 30 dias" com cookie httpOnly cifrado e `fisio_portal_devices` (só hash, ligado ao token, revogado com o link) em `Modules/Fisio/Services/AparelhosDoPortal.php`. "Hoje estou em crise" só com a versão de crise escrita pelo profissional. Telas Entrada, Hoje e Check-in em `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/`. Testado em `Modules/Fisio/Tests/Feature/FisioCheckinTest.php`, `Modules/Fisio/Tests/Feature/FisioJogoTest.php`, `Modules/Fisio/Tests/Feature/FisioPortalSegurancaClinicaTest.php` e `Modules/Fisio/Tests/Feature/FisioPortalAparelhoTest.php`.

**Corte T-13 parte 1 (2026-10-19) · app instalável** (etapa 02 §3.6). Manifesto por link em `GET /fisio/p/{token}/manifest.webmanifest` (`PortalController::manifest`, público, sem o nome da clínica), ícones `public/img/fisio-portal-*.png`, service worker `public/sw-fisio-portal.js` (escopo `/fisio/p/`) que guarda a tela do dia só quando o servidor manda `X-Fisio-Offline: guardar` — o que só acontece em aparelho lembrado — e apaga a cópia nos outros casos; convite de instalação em `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Instalar.tsx`. Testado em `Modules/Fisio/Tests/Feature/FisioPortalAppTest.php` (UC-FPP-26..28). Falta (parte 2): fila offline do check-in; push para quem instalou fica para decisão (biblioteca nova).

**Corte T-13 parte 2 (2026-10-19) · fila offline do check-in** (etapa 02 §3.6). Sem rede, o check-in fica no aparelho lembrado (`portal.ts`, `localStorage` por link, um item por dia) e é reenviado ao abrir a tela do dia e quando a internet volta. Cada envio leva `chave` (gravada em `fisio_checkins.client_key`, migration `2026_10_19_000095`): a mesma chave de novo responde sucesso sem gravar (`CheckinDoPortal::registrar`). `PortalController::checkin` recusa `dia` diferente de hoje (422 `dia_passou`) e envio `offline` de aparelho não lembrado (403); a tela recebe `guardar_offline`. Testado em `Modules/Fisio/Tests/Feature/FisioPortalFilaOfflineTest.php` (UC-FPP-30..32). Check-in de ontem enviado hoje se perde: aceitá-lo é decisão [W] (mexe na sequência).

**DoD:** link inválido, adulterado, expirado ou revogado é o mesmo estado vazio; PIN com 5 tentativas e trava de 30 min; consentimento de teleatendimento antes de qualquer dado, opcionais separados e carimbados; check-in uma vez por dia (reenvio atualiza), só itens do programa ativo, dor 0–10 e esforço fechado; cada dia vira 1 telemonitoramento e reenvio diferente vira adendo; sinal de alerta notifica o profissional e entra na fila de atenção; dor ≥ limiar ou sinal de alerta mostra só a instrução do profissional; portal sem série de dor; "lembrar este aparelho" cai com outro link, prazo, revogação ou link novo; crise só com versão escrita pelo profissional; nada vaza entre clínicas — `FisioPortalAcessoTest`, `FisioPortalLinkTest`, `FisioCheckinTest`, `FisioJogoTest`, `FisioPortalSegurancaClinicaTest`, `FisioPortalAparelhoTest`. Contrato: `Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.casos.md` (UC-FPP-01..25).

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPortalAcessoTest.php` · `Modules/Fisio/Tests/Feature/FisioPortalLinkTest.php` · `Modules/Fisio/Tests/Feature/FisioCheckinTest.php` · `Modules/Fisio/Tests/Feature/FisioPortalSegurancaClinicaTest.php` · `Modules/Fisio/Tests/Feature/FisioPortalAparelhoTest.php`

### US-FISIO-008 · Jogo de constância (XP, nível, sequência, missões, pausa por dor) — **P1**

**Implementado em:** `Modules/Fisio/Services/JogoService.php` · `Modules/Fisio/Services/XpDoDiaCalculator.php` · `Modules/Fisio/Services/LimiarDorCalculator.php` · `Modules/Fisio/Services/NivelCalculator.php` · `Modules/Fisio/Services/SequenciaCalculator.php` · evento `Modules/Fisio/Events/CheckinRegistrado.php` disparado por `Modules/Fisio/Services/CheckinDoPortal.php` → `Modules/Fisio/Listeners/LancarXpDoCheckin.php` · números em `config('fisio.jogo')` · verificado@7e6237c (2026-10-19, #9564 + #9567). T-08c, parte com fonte: missões do pool prescrito, desafio semanal e 10 das 12 medalhas em `Modules/Fisio/Services/MissoesCalculator.php` · `Modules/Fisio/Services/MedalhasCalculator.php` · `Modules/Fisio/Entities/Desafio.php` · rota `fisio.portal.desafio` · tela `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Constancia.tsx` (UC-FJG-06..09, UC-FPP-33..34). Escudos ficam no backlog do contrato.

> owner: — · priority: p1 · estimate: 8h · status: done · type: story
> blocked_by: US-FISIO-007 (só a ligação com o portal). Regras da ADR 0437 §6 e números de `etapas/02-f1-constancia.md`.

**DoD:** XP só pelo prescrito — `xp.exercicio_concluido` × (vezes feitas ÷ prescritas, cada item até `times_per_day`) e `xp.checkin` sempre, inclusive com dor alta, ambos × `normalizacao_dias_base` ÷ `sessions_per_week`; item fora do programa e vez a mais valem 0; reenvio lança só a diferença positiva e nada é estornado (ledger append-only); teto semanal; dor ≥ limiar ou sinal de alerta pausa o jogo sem quebrar a sequência e põe o paciente na fila de atenção; em `sobre_basal` o limiar é a dor de base da paciente + margem; dia de crise conta para a sequência; nível derivado do ledger, sem coluna e sem ranking; evento de outra clínica ou paciente bloqueado não lança — `FisioJogoServicoTest`, `FisioJogoTest`, `XpDoDiaCalculatorTest`, `LimiarDorCalculatorTest`, `NivelCalculatorTest`, `SequenciaCalculatorTest`. Contrato: `memory/requisitos/Fisio/_telas/jogo-constancia.casos.md` (UC-FJG-01..09).

**Corte da T-08c (2026-10-19):** entra o que a etapa 02 §3.4 escreveu — 3 missões por dia do pool prescrito (registro do dia; fazer o exercício X; todas as séries do exercício Y), +10 cada até 100 de bônus por semana; desafio semanal opcional na segunda (n−1 ou n dos n dias, +40 uma vez; recusar não tira XP, decisão append-only em `fisio_game_desafios`); 10 medalhas derivadas do histórico — `FisioJogoConstanciaTest`, `MissoesCalculatorTest`, `MedalhasCalculatorTest`. Fica de fora, sem fonte, decisão [W]: (1) card "Você sabia?" e (2) missão "Veja a dica do profissional", que esperam texto de dica escrito ou aprovado pela responsável técnica; (3) missão "no horário combinado" e medalha "Horário combinado 10 vezes", que esperam o campo de horário combinado por paciente e a hora do check-in; (4) medalha "Programa concluído" e modo manutenção na alta, que esperam um estado de alta no programa distinto de `encerrado`.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioJogoServicoTest.php` · `Modules/Fisio/Tests/Feature/FisioJogoTest.php` · `Modules/Fisio/Tests/Feature/FisioJogoConstanciaTest.php` · `Modules/Fisio/Tests/Unit/MissoesCalculatorTest.php` · `Modules/Fisio/Tests/Unit/MedalhasCalculatorTest.php` · `Modules/Fisio/Tests/Unit/XpDoDiaCalculatorTest.php` · `Modules/Fisio/Tests/Unit/LimiarDorCalculatorTest.php` · `Modules/Fisio/Tests/Unit/NivelCalculatorTest.php` · `Modules/Fisio/Tests/Unit/SequenciaCalculatorTest.php`
### US-FISIO-009 · Lembrete diário e envio do programa por WhatsApp (canal escolhido pela clínica) — **P0**

**Implementado em:** `Modules/Fisio/Jobs/EnviarProgramaWhatsappJob.php` · `Modules/Fisio/Jobs/EnviarLembreteDiarioJob.php` · `Modules/Fisio/Console/LembretesCommand.php` (`fisio:lembretes`, agendado) · `Modules/Fisio/Http/Controllers/EnvioWhatsappController.php` (rota `fisio.programas.enviar`: fila ou `wa.me` manual sem canal ativo) · `Modules/Fisio/Services/Whatsapp/EnvioWhatsappFisio.php` · `Modules/Fisio/Services/Whatsapp/AgendaDeEnvio.php` · link pelo contrato `Modules/Fisio/Contracts/LinkDoPortal.php` (portal real do US-FISIO-007a) · verificado@7e6237c (2026-10-19, #9566). Envio pelo módulo `Whatsapp` existente, sem canal, driver nem tabela próprios do Fisio (decisão [W] 2026-10-19: "o WhatsApp já está pronto no sistema"); a escolha do canal, o aceite de risco do `whatsmeow` e o alerta de canal caído são do módulo `Whatsapp`.

> owner: — · priority: p0 · estimate: 6h · status: done · type: story
> blocked_by: US-FISIO-007. Pelo módulo `Whatsapp` via `ChannelDriverFactory` (nunca um driver direto), com o canal lido da configuração da clínica: `meta_cloud`, `whatsmeow` (exige aceite de risco registrado) ou envio manual `wa.me`; mitigações de banimento da ADR 0437 §13.1 quando o canal for `whatsmeow`. DoD: `FisioWhatsappJobTest`; canal caído gera alerta ao profissional.

**DoD:** link primeiro e PIN depois, nunca na mesma mensagem; no máximo 1 lembrete e 1 envio de programa por paciente por dia (chave persistida); só com consentimento de WhatsApp; silêncio das 21h às 7h e teto por hora; sem canal ativo, `wa.me` manual; nada sai para outra clínica — `FisioWhatsappJobTest`, `AgendaDeEnvioTest`.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioWhatsappJobTest.php` · `Modules/Fisio/Tests/Unit/AgendaDeEnvioTest.php`

### US-FISIO-010 · Painel, evolução e fila de atenção — **P0**

**Implementado em:** `Modules/Fisio/Http/Controllers/PainelController.php` · `Modules/Fisio/Services/PainelFisio.php` · `Modules/Fisio/Services/AdesaoCalculator.php` · `Modules/Fisio/Services/AtencaoDetector.php` · rota `fisio.painel` · tela `Modules/Fisio/Resources/js/Pages/Fisio/Painel.tsx` · aba Evolução `Modules/Fisio/Resources/js/Pages/Fisio/_components/EvolucaoPaciente.tsx` · verificado@7e6237c (2026-10-19, #9553; o UC-FPN-05 voltou a rodar inteiro com o portal do #9567)

> owner: — · priority: p0 · estimate: 8h · status: done · type: story
> blocked_by: US-FISIO-008. Adesão 7d, dor, nível; fila de abandono separada da fila de alerta clínico. DoD: `FisioPainelTest`, `AdesaoCalculatorTest`, `AtencaoDetectorTest`.

**DoD:** painel com adesão de 7 dias, dor e nível derivados dos check-ins; fila de abandono separada da fila de alerta clínico; paciente bloqueado fora da tabela; nada da outra clínica no painel nem na evolução — `FisioPainelTest`, `FisioEvolucaoTest`, `AdesaoCalculatorTest`, `AtencaoDetectorTest`.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPainelTest.php` · `Modules/Fisio/Tests/Feature/FisioEvolucaoTest.php` · `Modules/Fisio/Tests/Unit/AdesaoCalculatorTest.php` · `Modules/Fisio/Tests/Unit/AtencaoDetectorTest.php`

### US-FISIO-011 · Questionários de uso livre (EVA, RMDQ, PSFS, LEFS, SPADI) — **P1**

**Implementado em:** `Modules/Fisio/Services/Questionarios/PontuacaoQuestionario.php` · `Modules/Fisio/Services/Questionarios/CatalogoQuestionarios.php` · `Modules/Fisio/Services/Questionarios/QuestionariosDaClinica.php` (escolha e texto da versão BR por clínica, confirmados pelo profissional) · `Modules/Fisio/Services/Questionarios/PedidosDeQuestionario.php` · `Modules/Fisio/Http/Controllers/QuestionariosController.php` · `Modules/Fisio/Http/Controllers/PortalQuestionarioController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/_components/Questionarios.tsx` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Questionario.tsx` · `Modules/Fisio/Resources/js/Pages/Fisio/Questionarios/Index.tsx` · migration `2026_12_01_120100_create_fisio_questionnaire_requests.php` · verificado@f61dc8d (2026-12-01, onda 1 lote B)

> owner: — · priority: p1 · estimate: 6h · status: done · type: story
> blocked_by: US-FISIO-005. Texto da versão brasileira validada, referência na tela; pontuação conferida com a publicação. ODI, NDI, KOOS, QuickDASH e WOMAC bloqueados até licença.

**DoD:** resposta gravada com a pontuação calculada no servidor (RMDQ soma de "sim", PSFS média, LEFS soma, SPADI subescalas ÷50/÷80 e total ÷130), `score` do corpo ignorado; bloqueados por licença e respostas incompletas recusados; escrita exige `fisio.editar`, outra empresa 404; histórico na ficha por prop deferida; referência bibliográfica na tela; o sistema não interpreta a pontuação. Onda 1 (lote B, 2026-12-01): pontuação conferida contra a regra publicada de cada instrumento, com a fonte citada no teste; catálogo em `/fisio/questionarios` (protótipo `Questionarios.dc.html`); a clínica pede o questionário ao paciente pelo link e ele responde no portal uma frase por vez, sem ver o número (protótipo `PacienteQuestionario.dc.html`); a aba Avaliação mostra o último resultado de cada questionário e quem preencheu (protótipo `Avaliacao.dc.html`). O profissional escolhe, em `/fisio/questionarios`, quais questionários a clínica usa e cola o texto da versão BR validada, confirmando que é o original (fica quem e quando, e a impressão digital do texto vai com cada resposta). Só vai ao paciente o que está ligado e com o texto completo; sem ele, o profissional segue transcrevendo do formulário impresso pelo número do item.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php` · `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php` · `Modules/Fisio/Tests/Unit/PontuacaoQuestionarioTest.php` · `Modules/Fisio/Tests/Unit/QuestionariosReferenciaTest.php`

### US-FISIO-012 · Fecha o loop da F1 — **P1**

**Implementado em:** `memory/requisitos/Fisio/SPEC.md` (âncoras das US-FISIO-001..011) · `scripts/governance/fisio-f1-loop.test.mjs` · verificado@b5fcc98 (2026-12-08) — as 12 US da F1 com âncora fechada; o teste lê cada âncora do SPEC e reprova se alguma voltar a `_pendente_`. O texto literal das versões BR é conteúdo (config), não bloqueia o código.

**Testado em:** `scripts/governance/fisio-f1-loop.test.mjs`

> owner: wagner · priority: p1 · estimate: 1h · status: done · type: story
> blocked_by: US-FISIO-001. Âncoras `Implementado em:` com `verificado@sha7` (ADR 0273).

**DoD:** as US-FISIO-001..012 da F1 com `**Implementado em:**` fechada no SPEC (nenhuma em `_pendente_`) e ao menos uma com `verificado@sha7`; o teste lê cada âncora e reprova se alguma reabrir.

## User Stories — Lote 5 · entrada (canvas Prescreve Pro, 2026-11-04)

> Dezena 050 reservada ao Lote 5 (combinado entre as sessões dos lotes; Lote 4 usa 020..029).

### US-FISIO-050 · Primeira configuração da clínica (Onboarding, 5 passos) — **P1**

**Implementado em:** `Modules/Fisio/Http/Controllers/OnboardingController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Onboarding.tsx` · `Modules/Fisio/Services/ConfiguracaoClinica.php` (tabela `fisio_settings`) · `Modules/Fisio/Services/Whatsapp/CanalDaClinica.php`

> owner: wagner · priority: p1 · estimate: 4h · status: done · type: story
> Protótipo `prototipo-ui/cowork/Wagner/prototipos/fisio/Onboarding.dc.html`. Perfil (nome que o paciente vê e CREFITO, por profissional), forma de atendimento PF/PJ (só guardada — o uso fiscal é do Lote 4), canal do WhatsApp com a mesma regra de Configurações › WhatsApp (QR exige aceite de risco), protocolos marcados e conclusão. Foto do perfil fica de fora.

**DoD:** cada passo grava só o dele; perfil por usuário; QR sem aceite não grava; protocolo de outra empresa descartado; sem `fisio.editar` 403; 98×99 — `FisioOnboardingTest`.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioOnboardingTest.php`

### US-FISIO-051 · Pré-anamnese no portal antes da primeira consulta — **P1**

**Implementado em:** `Modules/Fisio/Services/PreAnamneseDoPortal.php` · `Modules/Fisio/Http/Controllers/PortalController.php` (rota `fisio.portal.pre-anamnese`) · `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/PreAnamnese.tsx` · tabela `fisio_pre_anamneses`

> owner: wagner · priority: p1 · estimate: 4h · status: done · type: story
> Lote 5 (dezena 050). Protótipo `prototipo-ui/cowork/Wagner/prototipos/fisio/PacientePreAnamnese.dc.html`. Onde dói, há quanto tempo, dor agora, o que piora/melhora e 5 sinais de alerta da lista fechada do check-in, com o mesmo texto. Sinal marcado avisa pelo sino o profissional do programa e o responsável (sem nenhum dos dois, quem cadastrou o contato) — decisão [W] 2026-11-04 "Sim, faça assim". Regiões e faixas de tempo são rascunho do protótipo, pendentes da revisão da responsável técnica.

**DoD:** uma resposta por paciente; fora das listas 422; mesmos portões do portal; sinal avisa, sem sinal não — `FisioPreAnamneseTest`.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPreAnamneseTest.php`

## User Stories — F3 Operação: agenda

> Admitida por pedido direto de [W] em 2026-11-04 (levar sidebar e telas do canvas Prescreve Pro para produção, lote 3), que vale como decisão ([ADR 0382](../../decisions/0382-remove-trava-de-sinal-para-trabalho-dirigido-por-w.md)). Regras e dados: [`etapas/04-f3-operacao.md`](etapas/04-f3-operacao.md) §3.2 (A1–A21). Fonte visual: `prototipo-ui/cowork/Wagner/prototipos/fisio/` (`Agenda`, `ConfigAgendamentoOnline`, `PacienteAgendar`, `PacienteAgendaConfirmar`, `PacienteConsultas`) e a pesquisa `ComparativoAgendamento`. `PacienteSerieConfirmar` não é agenda (é a confirmação de repetições da câmera, F2).
>
> **Reusar × criar (F3-T01, só a parte da agenda), avaliado em 2026-11-04:** o `bookings` do núcleo (`database/migrations/2018_06_13_133705_create_bookings_table.php`, `app/Restaurant/Booking.php`) é reserva de mesa (mesa, garçom, local, três status) e depende do módulo `booking` do restaurante; não tem profissional, tipo de atendimento, duração, confirmação, lista de espera nem faltas. A agenda da Oficina (`oficina_agendamentos`) é por veículo e já registrou a mesma decisão. A agenda de instalação da Comunicação Visual é por equipe e veículo. Decisão: tabelas próprias `fisio_*`, como a etapa F3 previa. Cobrança (sinal por Pix, pacote, recibo) fica para o lote do Financeiro: aqui só o gancho (`deposit_percent` desligado). Lembrete e confirmação saem pelo módulo `Whatsapp`, como na US-FISIO-009.

### US-FISIO-013 · Schema da agenda: tipos, atendimentos, bloqueios, lista de espera e regras da clínica — **P0**

**Implementado em:** `Modules/Fisio/Database/Migrations/2026_11_04_000301_create_fisio_agenda_tables.php` · `Modules/Fisio/Database/Migrations/2026_11_04_000302_create_fisio_agenda_regras_tables.php` · `Modules/Fisio/Entities/AppointmentType.php` · `Modules/Fisio/Entities/Appointment.php` · `Modules/Fisio/Entities/ScheduleBlock.php` · `Modules/Fisio/Entities/WaitlistEntry.php` · `Modules/Fisio/Entities/BookingSettings.php` · verificado@ed8598c (2026-11-23)

> owner: — · priority: p0 · estimate: 4h · status: done · type: story
> Tabelas `fisio_appointment_types`, `fisio_appointments`, `fisio_schedule_blocks`, `fisio_waitlist`, `fisio_booking_settings`, todas com `business_id` indexado + FK. Atendimento não é apagado (sai por status); o recado e a nota do paciente ficam só na clínica.

**DoD:** as 5 tabelas com `business_id`; sob a sessão da 98 cada model enxerga só a 98 e a 99 só a 99; atendimento não é apagado pelo Eloquent; uma linha de regras por empresa — `FisioAgendaEsquemaTest`.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioAgendaEsquemaTest.php` (4 testes, PASS na lane `Pest (Verticais · MySQL)`, run 44962970620 de 2026-11-21)

### US-FISIO-014 · Regras da agenda: conflito, status, falta, cancelamento e lista de espera — **P0**

**Implementado em:** `Modules/Fisio/Services/Agenda/AgendaService.php` · `Modules/Fisio/Services/Agenda/CompatibilidadeEspera.php` · verificado@ed8598c (2026-11-23)

> owner: — · priority: p0 · estimate: 6h · status: done · type: story
> blocked_by: US-FISIO-013. A1 (conflito de profissional), A4 (encaixe com confirmação), A5 (bloqueio), A7 (vaga liberada aponta os compatíveis da lista de espera), A8 (prazo de cancelamento; falta e cancelamento tardio só **sugeridos**, o profissional confirma), A10 (status; "realizado" exige evolução assinada), A21 (bloqueio do app depois de N faltas sem aviso, reversível pelo profissional).

**DoD:** paciente, tipo ou profissional de outra empresa não marcam; mesmo horário do profissional só como encaixe; horário bloqueado recusa até o encaixe; "realizado" exige evolução assinada do mesmo paciente; cancelar a menos de 24 h marca tardio; 2 faltas bloqueiam o app e desbloquear zera a conta; vaga cancelada aponta só quem da lista de espera serve.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioAgendaRegrasTest.php` (7 testes: outra empresa não marca, "realizado" exige evolução assinada, cancelamento tardio em 24 h, 2 faltas bloqueiam o app, bloqueio de horário e encaixe, fim pela duração do tipo, vaga para a lista de espera; PASS no run 44962970620)

### US-FISIO-015 · Tela Agenda da clínica e configuração do agendamento pelo app — **P0**

**Implementado em:** `Modules/Fisio/Http/Controllers/AgendaController.php` · `Modules/Fisio/Http/Controllers/ConfigAgendamentoController.php` · `Modules/Fisio/Services/Agenda/AgendaDaSemana.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Agenda/Index.tsx` · `Modules/Fisio/Resources/js/Pages/Fisio/Configuracoes/Agendamento.tsx` · verificado@ed8598c (2026-11-23)

> owner: — · priority: p0 · estimate: 8h · status: done · type: story
> blocked_by: US-FISIO-014. `/fisio/agenda` (semana por profissional, legenda de status, resumo do dia, vaga liberada e lista de espera, nova sessão em 3 campos, bloquear horário) e `/fisio/agenda/configuracoes` (ligar o app, quem pode marcar, tipos liberados, horários abertos, regras). Item "Agenda" no menu do Fisio.
> Nota de 2026-11-23: a configuração ficou em `/fisio/configuracoes/agendamento` (rota `fisio.configuracoes.agendamento`), não em `/fisio/agenda/configuracoes`.

**DoD:** a sessão marcada aparece na semana do profissional sem o recado do paciente; outra clínica não vê, não marca, não muda nem desmarca; sem `fisio.editar` a agenda só lê; status muda só nas transições do serviço; desmarcar aponta a lista de espera; liberar o app travado por faltas; o agendamento pelo app nasce desligado, salvar libera só os tipos marcados, mudar prazo ou faltas sobe a versão da política e uma clínica não muda a outra — UC-FAG-01..08 e UC-FCA-01..04.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php` (UC-FAG-01..08) · `Modules/Fisio/Tests/Feature/FisioConfigAgendamentoTest.php` (UC-FCA-01..04) — PASS no run 44962970620

### US-FISIO-016 · Agenda no portal do paciente: marcar, minhas consultas, confirmar, cheguei — **P0**

**Implementado em:** `Modules/Fisio/Http/Controllers/PortalAgendaController.php` · `Modules/Fisio/Services/Agenda/AgendaDoPaciente.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Agendar.tsx` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Consultas.tsx` · verificado@ed8598c (2026-11-23)

> owner: — · priority: p0 · estimate: 10h · status: done · type: story
> blocked_by: US-FISIO-015. A9 (horários livres dentro das regras), A7 ("me avise se abrir vaga"), A6 (confirmar / remarcar / não vou poder ir pelo link da mensagem), A19 ("Cheguei" a partir de 1 h antes), A20 (recado ao marcar; nota 1–5 privada), remarcar e cancelar até o prazo da política, bloqueio por faltas. Dependentes (A16) e sinal por Pix (A17) entram depois, com o consentimento do responsável legal e com o Financeiro.

**DoD:** horários livres só dos abertos para o app; marcar grava com o recado e recusa o horário já tomado; app desligado, só pela clínica ou bloqueado por faltas não marca; cancelar e remarcar só antes de 24 h; confirmar e "Cheguei" a partir de 1 h antes; "me avise se abrir vaga" põe na lista de espera; atendimento de outro paciente ou de outra clínica não aparece — UC-FPA-01..07.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPortalAgendaTest.php` (UC-FPA-01..07, casos da agenda do paciente em `_telas/`; PASS no run 44962970620). Sem caso próprio em 2026-11-23: a nota 1–5 do paciente (a rota `agenda/{id}/{acao}` do portal aceita `nota`). O confirmar pela mensagem do WhatsApp (A6) virou a US-FISIO-017.

### US-FISIO-017 · Confirmação da consulta pelo WhatsApp, com resposta de um toque — **P0**

**Implementado em:** `Modules/Fisio/Services/Agenda/ConfirmacaoDaConsulta.php` · `Modules/Fisio/Jobs/EnviarConfirmacaoConsultaJob.php` · `Modules/Fisio/Console/ConfirmacoesCommand.php` · `Modules/Fisio/Http/Controllers/ConfirmacaoConsultaController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/Confirmacao.tsx`

> owner: — · priority: p0 · estimate: 6h · status: done · type: story
> blocked_by: US-FISIO-016. Etapa 04 A6. Pedido de [W] em 2026-11-23 ("Confirmar pelo WhatsApp"), depois do comparativo com Vedius e Ninsaúde. De hora em hora, cada atendimento `agendado` que começa entre 2 h e 24 h à frente recebe uma mensagem pelo número da clínica, com um link assinado de um toque: Confirmo · Não vou poder ir · Preciso remarcar. O link funciona em qualquer canal (oficial, QR, envio manual), não pede PIN, vale só para aquele atendimento e vence no horário da sessão. Fica para depois: escolher o horário novo na própria página, segundo lembrete sem resposta, antecedência por clínica e botões dentro da conversa (exigem modelo de mensagem aprovado pela Meta).

**DoD:** uma mensagem por atendimento (rodar de novo não repete; duas sessões no dia, duas mensagens); não sai fora da janela, para já confirmado nem sem consentimento de WhatsApp; 98 contra 99 no job; abrir o link não muda nada; link sem assinatura ou com o id de outro atendimento dá 403; empresa sem o pacote dá 404; "Confirmo" grava `confirmado` com canal `whatsapp`; "Não vou poder ir" desmarca só dentro do prazo da política — UC-FCF-01..06.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioConfirmacaoConsultaTest.php`

## F3 · Dinheiro — mapa de donos (F3-T01, lote 4 do protótipo Prescreve Pro)

> Origem: [W] 2026-11-04 pediu levar o protótipo `prototipo-ui/cowork/Wagner/prototipos/fisio/` para produção em lotes. Este é o lote 4: `Financeiro.dc.html` (aba "Pacote e cobrança" da ficha), `FiscalFila.dc.html` (documentos fiscais do dia) e `Planos.dc.html`. Regra de [W] para o lote: **nenhum financeiro paralelo**. O Fisio mostra e dispara; título, nota e assinatura ficam nos módulos donos. A F3 ainda não passou pelo funil da ADR 0368 (F3-T00); estas US registram o levantamento F3-T01 e o que o lote 4 constrói sem escrever valor.

### Varredura do núcleo (medida em 2026-11-04 sobre `origin/main` 3583e435c2, repo inteiro com `git grep`)

| pergunta | resposta medida | consequência para o Fisio |
|---|---|---|
| Quem cria `fin_titulos` fora do próprio Financeiro? | 7 chamadas `Titulo::create(` fora de teste e seeder: 5 dentro de `Modules/Financeiro` (Unificado, Impostos, Dda, TituloAuto, listener de cobrança paga), 1 em `Modules/PaymentGateway` (importação Inter), 1 em `app/Http/Controllers/Api/App`. Não há serviço público para outro módulo criar título; cada um repete numeração e campos. | O Fisio **não** chama `Titulo::create`. O único caminho já ligado de ponta a ponta para empresa cliente é a **venda do núcleo**: `transactions` → `TituloAutoService::sincronizarDeVenda` cria o título; `transaction_payments` → `registrarPagamento` dá a baixa. |
| O RecurringBilling grava título no Financeiro? | 0 ocorrências de `fin_titulos` ou `Titulo` em `Modules/RecurringBilling`. A fatura recorrente vive em `rb_invoices`; o valor `recurring` do enum `fin_titulos.origem` só é lido. | Mensalidade de paciente pelo RecurringBilling não aparece no Financeiro hoje. Lacuna do núcleo, não do Fisio. |
| A NFS-e emite o grupo IBS/CBS? | 0 arquivos de `Modules/NFSe` (fora teste) citam IBS ou CBS. Controle: a mesma busca acha 10 em `Modules/NfeBrasil`. A emissão se liga à venda por `nfse_emissoes.transaction_id`. | Destaque de IBS/CBS na NFS-e é obrigatório desde 01/10/2026 (etapa F3 §3.5). Dívida do núcleo NFSe, que bloqueia a emissão real para clínica CNPJ. |
| Existe Receita Saúde no código? | 0 arquivos `.php`, `.ts` ou `.tsx`. | É o único pedaço fiscal que o Fisio guarda (etapa F3 §3.7), e só a marca de emissão. O valor fica no `transaction_payments`. |
| A empresa diz se atende como pessoa física ou jurídica? | Não há campo no núcleo (`nfe_business_configs.regime` não tem PF). O lote 5 cria `fisio_settings` com a chave `atendimento.tipo` (`pf` ou `pj`). | O lote 4 lê essa chave; sem ela, a tela mostra as duas abas e não esconde Pix Automático. |
| CPF de quem paga | `contacts.cpf_cnpj` existe (migração `2026_05_21_140000`). | A fila do Receita Saúde lê o CPF do contato pagador; sem CPF, o recibo fica "falta CPF do pagador". |
| De onde vêm os planos do `Planos.dc.html`? | É o preço do **produto Fisio para o profissional**, não do paciente. A venda de plano do oimpresso é o Superadmin (`packages` com `fisio_module` em `package_details`), cobrada pelo PaymentGateway com `origem_type='subscription_license'`. | Dono é o **Superadmin**, não o RecurringBilling. O Fisio não tem tela de planos. |

### Mapa tela → módulo dono

| tela do protótipo | bloco | dono | o Fisio guarda | o Fisio faz |
|---|---|---|---|---|
| `Financeiro.dc.html` | "Pacote atual · 6 / 10" e "Sessões do pacote" | **Fisio** | `fisio_packages` (sessões, validade, `transaction_id`) e `fisio_package_ledger` append-only, sem valor em dinheiro | mostra o saldo derivado e consome ou estorna sessão |
| `Financeiro.dc.html` | "Cobrança" (títulos pago e a gerar) | **Financeiro** (`fin_titulos` da venda) | `transaction_id` no pacote | lê os títulos pelo model do Financeiro, filtrados por empresa e pela venda do pacote |
| `Financeiro.dc.html` | "Renovar pacote" e meios (Pix Automático só CNPJ) | **Sells** (venda) + **Financeiro** (`LinkDePagamentoDoTitulo`) + **RecurringBilling** (mensalidade e Pix Automático) | nada | abre a venda e o link de pagamento do núcleo |
| `Financeiro.dc.html` | "Fiscal · NFS-e autorizada" | **NFSe** (`nfse_emissoes` por `transaction_id`) | nada | mostra o status |
| `FiscalFila.dc.html` | aba "Clínica (CNPJ)": NFS-e do dia | **NFSe** | nada | lista as emissões do dia das vendas a pacientes, com "Corrigir" levando ao contato |
| `FiscalFila.dc.html` | aba "Autônomo (CPF)": fila do Receita Saúde | **Fisio** (`fisio_health_receipts`, só marca) sobre `transaction_payments` | id do pagamento, número do recibo, quem marcou e quando | monta a fila do dia e marca "enviado" |
| `FiscalFila.dc.html` | "Baixar o lote do dia" | **Fisio** | nada | só depois do layout oficial (US-FISIO-024) |
| `Planos.dc.html` | planos e adicional NFS-e | **Superadmin** (`packages`) + **PaymentGateway** (`subscription_license`) | nada | nada; preço é decisão de [W] |

**Menu (sem tocar em `DataController.php`).** Proposta: não criar item "Financeiro" dentro do Fisio. O pacote é uma aba da ficha do paciente e o dinheiro já tem o item Financeiro do ERP. A fila fiscal, no protótipo, aparece com o item **Fiscal** do ERP ativo. Ela entra como sub-item do Fisio ("Fiscal do dia") só se [W] preferir; menu é decisão dele.

### US-FISIO-020 · Pacote de sessões com saldo derivado de ledger append-only — **P0**

**Implementado em:** `Modules/Fisio/Database/Migrations/2026_11_04_000400_create_fisio_packages.php` · `Modules/Fisio/Entities/Pacote.php` · `Modules/Fisio/Entities/PacoteLancamento.php` · `Modules/Fisio/Services/Pacotes/SaldoDoPacote.php` · verificado@ed8598c (2026-11-23)

> owner: — · priority: p0 · estimate: 4h · status: done · type: story
> blocked_by: nenhum. Etapa F3 §3.4.2 e F3-T08 (parte sem dinheiro). `fisio_packages` (business_id, patient_id, sessões contratadas, validade, `transaction_id` nulo até a venda existir) e `fisio_package_ledger` (crédito na abertura, débito por sessão, estorno por lançamento inverso). Nenhuma coluna de valor em dinheiro.

**DoD:** saldo = soma do ledger, nunca coluna editável; ledger sem UPDATE nem DELETE (trigger, como `fisio_game_ledger`); débito além do saldo recusado; validade vencida bloqueia débito e a extensão fica registrada; pacote de outra empresa não aparece nem aceita débito (98×99).

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPacoteSessoesTest.php` (6 testes, PASS no run 44962970620)

### US-FISIO-021 · Tela "Pacote e cobrança" da ficha do paciente — **P0**

**Implementado em:** `Modules/Fisio/Http/Controllers/PacotesController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Pacote.tsx` · `Modules/Fisio/Http/Controllers/PacoteComprovanteController.php` · `Modules/Fisio/Services/Pacotes/ComprovantePacote.php` · verificado@ed8598c (2026-11-23)

> owner: — · priority: p0 · estimate: 4h · status: done · type: story
> blocked_by: US-FISIO-020. Fonte de design `prototipo-ui/cowork/Wagner/prototipos/fisio/Financeiro.dc.html`. Página própria em `/fisio/pacientes/{id}/pacote` (a barra de abas da ficha é do lote 1). Só leitura de dinheiro: títulos e nota vêm do Financeiro e do NFSe pela venda do pacote.

**DoD:** mostra saldo, sessões do ledger, títulos da venda do pacote e status da NFS-e; empresa sem venda ligada mostra estado vazio sem erro; Pix Automático só aparece para `atendimento.tipo = pj`; paciente de outra empresa 404; nenhum valor gravado pela tela. Comprovante (voucher) do pacote em PDF para entregar ao paciente, só com sessões e sem valor (UC-FPK-10, `Modules/Fisio/Http/Controllers/PacoteComprovanteController.php`, `Modules/Fisio/Services/Pacotes/ComprovantePacote.php`).

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPacoteTelaTest.php` (UC-FPK-01..06 e UC-FPK-10; PASS no run 44962970620)

### US-FISIO-022 · Vender e renovar pacote pela venda do núcleo — **P0**

**Implementado em:** `Modules/Fisio/Services/Pacotes/VendaDoPacote.php` · `Modules/Fisio/Listeners/LigarVendaAoPacote.php` · `Modules/Fisio/Services/Pacotes/SaldoDoPacote.php` · `Modules/Fisio/Http/Controllers/PacotesController.php` · `Modules/Fisio/Observers/VendaDoPacoteObserver.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Pacote.tsx` · `Modules/Fisio/Database/Migrations/2026_12_01_200100_add_product_id_to_fisio_packages.php`. "Vender pacote" (sem venda ligada) e "Renovar pacote" (com venda) abrem a venda do núcleo em `/sells/create?contact_id=&product_id=&qty=1&origem=fisio_pacote:{id}` (porta da US-SELL-080); o pacote guarda o serviço vendido (`fisio_packages.product_id`, escolhido ao abrir). Ao finalizar a venda (`SellCreatedOrModified`), `LigarVendaAoPacote` acha o pacote pela origem gravada na venda, só na empresa da venda e só se o cliente é o paciente: a 1ª venda liga (`transaction_id`); a de renovação credita `sessions_total × unidades do serviço` com `ref = venda:{id}`, uma vez só. Venda de renovação cancelada tira o que creditou, até o saldo; o pacote segue ativo. Ligar à mão a venda já feita continua (`PacotesController::ligarVenda`, UC-FPK-07..09).

> owner: — · priority: p0 · estimate: 6h · status: done · type: story
> blocked_by: nenhum (US-FISIO-020 e US-SELL-080 entregues). Parcelado = parcelas da venda; mensalidade = RecurringBilling; Pix e cartão = `LinkDePagamentoDoTitulo` do Financeiro. A cobrança é o título que o Financeiro cria pela própria venda (`TituloAutoService`); o Fisio não chama `CriaTituloAReceber` (US-FIN-085), porque seria um segundo título da mesma venda.

**DoD:** nenhum `Titulo::create` no Fisio; o título nasce do `TituloAutoService`; o valor do pacote só existe na venda; venda cancelada estorna o crédito de sessões por lançamento inverso; a mesma venda avisada duas vezes não soma duas vezes; venda de outra empresa ou de outro cliente com a origem do pacote não mexe nele.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPacoteRenovarTest.php` (UC-FPK-11..13) · `Modules/Fisio/Tests/Feature/FisioPacoteRenovarRegrasTest.php` (link e origem, sem banco, PASS local) · `Modules/Fisio/Tests/Feature/FisioPacoteVendaTest.php` (UC-FPK-07..09)

### US-FISIO-023 · Fila fiscal do dia: NFS-e (CNPJ) e Receita Saúde (CPF) — **P0**

**Implementado em:** `Modules/Fisio/Http/Controllers/FiscalController.php` · `Modules/Fisio/Services/Fiscal/FilaFiscalDoDia.php` · `Modules/Fisio/Entities/ReciboSaude.php` · `Modules/Fisio/Database/Migrations/2026_11_04_000410_create_fisio_health_receipts.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Fiscal/Index.tsx` · verificado@ed8598c (2026-11-23)

> owner: — · priority: p0 · estimate: 5h · status: done · type: story
> blocked_by: nenhum. Fonte de design `FiscalFila.dc.html`. Vale para qualquer venda do núcleo cujo cliente é paciente do Fisio (pacote ou sessão avulsa), então funciona antes da US-FISIO-022. NFS-e: leitura de `nfse_emissoes` do dia. Receita Saúde: um item por `transaction_payments` do dia de venda a paciente; `fisio_health_receipts` guarda só `payment_id`, status (`pendente`, `enviado`, `retificar`), número do recibo, quem marcou e quando. Valor e data vêm do pagamento.

**DoD:** pagamento sem CPF do pagador aparece "falta CPF do pagador"; marcar enviado é idempotente; pagamento de outra empresa não aparece nem aceita marca (98×99); nenhuma cópia de valor em tabela do Fisio.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioFiscalFilaTest.php` (UC-FFI-01..05; PASS no run 44962970620). A emissão real de NFS-e para clínica com CNPJ segue bloqueada pela lacuna 1 do núcleo abaixo (IBS/CBS).

### US-FISIO-024 · Lote do Receita Saúde no layout oficial — **P1**

**Implementado em:** _pendente_ — parcial em 2026-12-01. Feito: o CSV no leiaute do manual v2.1 (`Modules/Fisio/Services/Fiscal/LoteReceitaSaude.php`), a rota de download (`FiscalController::lote`) e o formulário "Baixar o lote do dia" da Fila fiscal. Falta: a conferência do DoD, importar no e-CAC com 3 recibos de teste.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioLoteReceitaSaudeLayoutTest.php` (leiaute, sem banco, PASS local) · `Modules/Fisio/Tests/Feature/FisioLoteReceitaSaudeTest.php` (rota, MySQL, UC-FFI-08)

> owner: wagner · priority: p1 · estimate: 3h · status: doing · type: story
> blocked_by: importação de conferência no e-CAC com 3 recibos de teste (ato de [W] com o CPF do profissional; o sistema não envia ao e-CAC).

**Fonte oficial:** Receita Federal, "Receita Saúde — Orientações para emissão do Recibo", versão 2.1 (outubro de 2025), pergunta 24 ("É possível emitir vários Recibos simultaneamente?", págs. 22 a 25) e pergunta 25 (desfazer a escrituração) — https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/manuais/orientacao-tributaria/receita-saude-2.1.pdf. Notícia da RFB "Disponibilizada nova funcionalidade para emissão em lote de recibos do Receita Saúde" (novembro de 2025).

**Leiaute aplicado:** CSV com campos separados por ponto e vírgula, até 1000 linhas, pagamentos do mesmo ano; 16 campos na ordem do manual: data do pagamento (DD/MM/AAAA) · código do rendimento R01.001.001 · ocupação (231 fisioterapeuta, 232 terapeuta ocupacional) · valor (vírgula decimal, sem milhar) · dedução vazia · descrição (até 255) · recebido de PF · CPF do pagador · CPF do beneficiário (11 números) · 4 campos vazios (CPF não informado, CNPJ, indicador e valor de IRRF) · indicador de recibo S · CPF do profissional (o do Carnê-Leão) · registro profissional (até 15). Importação no e-CAC › Carnê-Leão › Escrituração › Importar Escrituração › Analisar Arquivo.

**Escolhas onde o manual cala:** sem linha de cabeçalho; só ASCII (descrição e registro sem acento), porque o manual não fixa codificação; linhas em CRLF; pagador e beneficiário com o mesmo CPF (o paciente é o contato da venda); valor com fração de centavo é recusado, nunca arredondado. Entram só pagamentos de paciente do dia com CPF e sem marca; o lote não marca nada.

**DoD:** arquivo aceito na importação oficial com 3 recibos de teste.

### US-FISIO-025 · Planos do produto Fisio no Superadmin — **P1**

**Implementado em:** `Modules/Fisio/Services/FisioAcesso.php` (`PLANO_GRATIS`, `planoGratis()`, `limitePacientes()`) · `Modules/Fisio/Http/Controllers/DataController.php` (permissão de pacote `fisio_plano_gratis`) · `Modules/Fisio/Http/Controllers/PacientesController.php` (trava no `store` + prop `plano_gratis`) · `Modules/Fisio/Console/LembretesCommand.php` (grátis sem lembrete automático) · `Modules/Fisio/Database/Seeders/FisioPlanosSeeder.php` (6 pacotes INATIVOS com os preços do protótipo) · `Modules/Fisio/Tests/Feature/FisioPlanosTest.php`

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPlanosTest.php`

> owner: wagner · priority: p1 · estimate: 2h · status: done · type: story

Entregue em 2026-11-30 com os 6 planos e os preços de lançamento de `Planos.dc.html` (Grátis, Profissional mensal e anual, Profissional + NFS-e, Estudante mensal e anual; valores no seeder). Os pacotes nascem **inativos**: [W] confere preço e texto e liga em Superadmin › Pacotes. O limite (5) fica em `config('fisio.limite_plano_gratis')`.
> blocked_by: decisão de [W] sobre preço, limite de 5 pacientes no plano grátis e desconto de estudante (o protótipo marca "preços de lançamento, a validar no piloto"). Fonte de design `Planos.dc.html`. Os planos são `packages` do Superadmin com `fisio_module`; a cobrança é `subscription_license` do PaymentGateway. O limite de pacientes do plano grátis é regra do Fisio lida do pacote, nunca hardcode por empresa.

**DoD:** empresa no plano grátis não cadastra o 6º paciente; trocar de plano não depende de deploy; o adicional NFS-e liga o módulo NFSe pelo pacote.

### Lacunas do núcleo (viram tarefa do módulo dono, não do Fisio)

1. ~~**NFSe**: grupo IBS/CBS ausente e preset de fisioterapia~~ — **feito em 2026-11-30**: grupo `IBSCBS` do leiaute RTC na DPS (`SnNfseAdapter::ibsCbs`, validado no XSD v1.01; só no regime normal, ADR 0442), `cNBS` em `cServ`, colunas de classificação em `nfse_provider_configs` e `PresetsServico::FISIOTERAPIA` (4.08 · cTribNac 040802 · NBS 123019200 · CST 200 / cClassTrib 200029 · cIndOp 030101), aplicado por um botão na Fila fiscal (`POST /fisio/fiscal/nfse-fisioterapia`).
2. **Financeiro**: falta serviço público para outro módulo criar título a receber; hoje há 7 criadores com a mesma lógica repetida.
3. **RecurringBilling**: fatura recorrente de empresa cliente não vira título no Financeiro.
4. **Sells**: a tela de venda não aceita contato e produto pré-preenchidos, que é o que "Renovar pacote" precisa.

## User Stories — Laudo biopsicossocial (fibromialgia)

> Pedido de [W] em 2026-11-11. Base legal: Lei 15.176/2025, que criou o art. 1º-C na Lei 14.705/2023: a equiparação da pessoa com fibromialgia à pessoa com deficiência depende de avaliação biopsicossocial por equipe multiprofissional (art. 2º da Lei 13.146/2015). Em Santa Catarina o laudo segue o modelo aprovado pela Deliberação 500/CIB/2026 da SES-SC (Nota Técnica Conjunta SES/FCEE nº 001/2026, versão 1.0 de 26/10/2026), usado para a Carteira de Identificação da Pessoa com Fibromialgia (CIPF). O laudo é emitido pela Atenção Primária do município e a carteira segue o fluxo da FCEE; o Fisio gera o laudo no layout oficial com o que a clínica avaliou.

### US-FISIO-060 · Laudo de avaliação biopsicossocial no modelo SES-SC — **P1**

**Implementado em:** _pendente_ — em construção por partes: matriz IFBr-M (`Modules/Fisio/Services/Laudo/MatrizIfbrm.php`), esquema e imutabilidade (`Modules/Fisio/Database/Migrations/2026_11_11_000700_create_fisio_laudos_bps.php`, `Modules/Fisio/Entities/LaudoBiopsicossocial.php`, `Modules/Fisio/Entities/LaudoBiopsicossocialEquipe.php`); escrita por rota (`Modules/Fisio/Http/Controllers/LaudoBiopsicossocialController.php`: criar, preencher, equipe, finalizar e nova versão); apoio da fisioterapia (`Modules/Fisio/Services/Laudo/ApoioFisioterapia.php`) e PDF no layout oficial (`Modules/Fisio/Services/Laudo/LaudoBiopsicossocialDocumento.php`, `Modules/Fisio/Resources/views/pdf/laudo-biopsicossocial.blade.php`); tela na ficha (`Modules/Fisio/Resources/js/Pages/Fisio/_components/LaudoBiopsicossocial.tsx`, props `laudo_bps_dominios` e `laudos_bps` em `Modules/Fisio/Http/Controllers/PacientesController.php`, protótipo `prototipo-ui/cowork/Wagner/prototipos/fisio/LaudoBiopsicossocial.dc.html`). O apoio já mostra os questionários de fibromialgia da etapa 07 (P-03). Falta o smoke em staging.

> owner: — · priority: p1 · estimate: 14h · status: doing · type: story
> blocked_by: nenhum para o formulário, a matriz, a equipe e o apoio de dor e adesão. Os questionários de fibromialgia (FIQR-Br, ACR 2016/FSQ, PGIC, sentar e levantar em 30 s) entram como apoio quando a etapa 07 (P-03) estiver no `main`.

**DoD:** formulário campo a campo do modelo SES-SC: identificação (paciente, nascimento, diagnóstico por laudo ACR 2016 com data, unidade de APS, impedimentos, CID, natureza); matriz IFBr-M com 8 domínios e 30 itens (100/75/50/25) e total igual à soma do menor valor de cada domínio, calculado pelo sistema; fatores ambientais e fatores pessoais e psicológicos; conclusão com três perguntas Sim/Não e observação, marcadas só pela equipe; equipe com no mínimo dois profissionais de áreas distintas, um deles médico, validada antes de finalizar; local e data obrigatórios. Laudo finalizado não muda, correção é laudo novo. O PDF segue o layout oficial e cada geração grava uma linha no `activity_log` só com ids. A tela diz que a emissão da carteira segue o fluxo da FCEE, sem prometer resultado. O paciente baixa pelo portal só o próprio laudo finalizado e vigente (UC-FBP-16, `Modules/Fisio/Http/Controllers/PortalLaudoController.php`). A empresa 99 não vê nada da 98 — `MatrizIfbrmTest`, `FisioLaudoBpsEsquemaTest`, `FisioLaudoBpsEscritaTest`, `FisioLaudoBpsApoioTest`, `FisioLaudoBpsPdfTest`, `FisioLaudoBpsTelaTest`.

**Testado em:** `Modules/Fisio/Tests/Unit/MatrizIfbrmTest.php` · `Modules/Fisio/Tests/Feature/FisioLaudoBpsEsquemaTest.php` · `Modules/Fisio/Tests/Feature/FisioLaudoBpsEscritaTest.php` · `Modules/Fisio/Tests/Feature/FisioLaudoBpsApoioTest.php` · `Modules/Fisio/Tests/Feature/FisioLaudoBpsPdfTest.php` · `Modules/Fisio/Tests/Feature/FisioLaudoBpsTelaTest.php`

## User Stories — Exames e receitas do paciente

> Pedido de [W] em 2026-11-11: anexar exames e receitas e preencher os campos pela foto, com transcrição pela IA conferida pelo profissional, e o envio pelo portal. A IA só transcreve; nada interpreta dado clínico (ADR 0437 §5 e proposta da ADR 0450). Protótipo: `prototipo-ui/cowork/Wagner/prototipos/fisio/ExamesReceitas.dc.html` e `PacienteEnviarExame.dc.html`.

### US-FISIO-063 · Exames e receitas por foto, com transcrição sugerida e conferida — **P1**

**Implementado em:** _pendente_ — em construção por partes. Parte 1 (anexos na ficha): `Modules/Fisio/Database/Migrations/2026_11_11_000830_create_fisio_patient_documents.php`, `Modules/Fisio/Entities/DocumentoPaciente.php`, `Modules/Fisio/Services/DocumentosDoPaciente.php`, `Modules/Fisio/Http/Controllers/DocumentosPacienteController.php`, seção `Modules/Fisio/Resources/js/Pages/Fisio/_components/ExamesReceitas.tsx` na ficha. Parte 2 (medicamentos): `Modules/Fisio/Database/Migrations/2026_11_11_000840_create_fisio_patient_medications.php`, `Modules/Fisio/Entities/MedicamentoPaciente.php`, `Modules/Fisio/Services/MedicamentosDoPaciente.php`, `Modules/Fisio/Http/Controllers/MedicamentosPacienteController.php`, `Modules/Fisio/Resources/js/Pages/Fisio/_components/MedicamentosEmUso.tsx`. Parte 3 (transcrição): `Modules/Fisio/Database/Migrations/2026_11_11_000850_create_fisio_document_transcriptions.php`, `Modules/Fisio/Entities/TranscricaoDocumento.php`, `Modules/Fisio/Ai/Agents/TranscricaoDocumentoAgent.php`, `Modules/Fisio/Services/TranscricaoDocumentos.php`, `Modules/Fisio/Http/Controllers/TranscricaoDocumentoController.php`, `Modules/Fisio/Resources/js/Pages/Fisio/_components/ConferirTranscricao.tsx`. Parte 4 (portal): `Modules/Fisio/Http/Controllers/PortalDocumentosController.php`, aceitar e recusar em `Modules/Fisio/Http/Controllers/DocumentosPacienteController.php`, consentimento `documentos` em `Modules/Fisio/Services/Consentimentos.php`, tela `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/EnviarDocumento.tsx`. Parte 5 (forma do protótipo, 2026-12-01): envios do portal num bloco à parte acima da lista, botão "Recusar" e origem "Receita de dd/mm/aaaa" no medicamento transcrito (`ExamesReceitas.tsx`, `MedicamentosEmUso.tsx`); na mesma aba, o laudo de evolução com destinatário e acompanhamento em casa (`Modules/Fisio/Resources/js/Pages/Fisio/_components/LaudoEvolucaoCard.tsx`, `Modules/Fisio/Services/LaudoEvolucao.php`, UC-FLD-04..05). Falta: o smoke em staging com prints.

> owner: — · priority: p1 · estimate: 16h · status: doing · type: story

**DoD:** (1) na ficha, anexar foto ou PDF com tipo (exame de imagem, laboratorial, laudo médico, receita, atestado médico, outro), data e observação; o arquivo vai para o `Modules/Arquivos` (ADR 0123) e só sai pela rota que confere a empresa; o documento não se apaga, tirar da lista exige motivo e grava quem tirou. (2) Lista de medicamentos estruturada (nome, dose, frequência, desde, até), com o texto "Medicamentos em uso" da avaliação funcionando como hoje. (3) Transcrição pela IA a partir da foto, desligada por empresa até ser ligada: na receita, medicamento, dose, data e médico/CRM; no exame, tipo, data e conclusão transcrita literalmente; cada campo nasce como sugestão e o profissional confirma ou corrige antes de gravar, com quem confirmou registrado; a IA nunca interpreta. (4) Envio pelo portal com consentimento próprio; chega como pendente de conferência e só entra no prontuário quando alguém da clínica aceita. A empresa 99 não vê nada da 98, inclusive no download — `FisioDocumentosPacienteTest`, `FisioMedicamentosPacienteTest`, `FisioTranscricaoDocumentoTest`, `FisioPortalDocumentosTest`.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioDocumentosPacienteTest.php` (UC-FER-01..07) · `Modules/Fisio/Tests/Feature/FisioMedicamentosPacienteTest.php` (UC-FER-08..11) · `Modules/Fisio/Tests/Feature/FisioTranscricaoDocumentoTest.php` (UC-FER-12..16) · `Modules/Fisio/Tests/Feature/FisioPortalDocumentosTest.php` (UC-FER-17..21).

**Contrato:** casos de uso UC-FER-* no arquivo `_telas/exames-e-receitas.casos.md` desta pasta.

## User Stories — Associação de fibromialgia (dados sociais e relatório agregado)

> Contexto: o cliente atende pessoas com fibromialgia por uma associação que busca recursos em editais, emendas parlamentares e convênios com o município, e precisa mostrar quem é atendido, quanto e se melhora. [W] aprovou em 2026-11-11 os dados sociais opcionais no cadastro e o relatório agregado sem identificação.

### US-FISIO-061 · Dados sociais do paciente, todos opcionais — **P1**

**Implementado em:** `Modules/Fisio/Services/Social/DadosSociais.php` (listas fechadas, regras, validação do CNS e gravação) · `Modules/Fisio/Http/Controllers/DadosSociaisController.php` (rota `fisio.pacientes.dados-sociais.update`) · `Modules/Fisio/Entities/PatientSocial.php` · `Modules/Fisio/Database/Migrations/2026_11_11_000800_create_fisio_patient_social.php` · seção na ficha `Modules/Fisio/Resources/js/Pages/Fisio/_components/DadosSociais.tsx` (props `opcoes_sociais` e `dados_sociais` em `Modules/Fisio/Http/Controllers/PacientesController.php`)

> owner: — · priority: p1 · estimate: 6h · status: done · type: story

Como recepção ou fisioterapeuta da associação, quero registrar o perfil social do paciente sem obrigar nenhuma resposta, para a associação mostrar quem atende.

**DoD:** nascimento, município, UF e bairro moram no contato (`contacts.dob`, `city`, `state`, `neighborhood` — o mesmo endereço do cadastro de clientes); sexo, gênero, raça/cor no padrão do IBGE, cartão SUS com dígito verificador, renda familiar em faixas de salário mínimo, NIS/CadÚnico, situação de trabalho (trabalhando, afastado pelo INSS, aposentado, desempregado, outro), escolaridade, diagnóstico informado (CID, quem e quando), tempo de sintomas, comorbidades, como chegou (UBS/CAPS, indicação, procura própria) e situação da carteira de fibromialgia (CIPF) moram em `fisio_patient_social`, 1:1, com "prefiro não informar" onde cabe. Nenhum campo é obrigatório. Seção própria e recolhida na ficha, com a finalidade escrita na tela, editável só com `fisio.editar`. Dado sensível (LGPD art. 11): não vai ao portal nem à exportação da pesquisa; o `activity_log` guarda só os nomes dos campos alterados. A empresa 99 não vê nem grava nada da 98 — `FisioDadosSociaisTest` (UC-FSO-01..05).

**Testado em:** `Modules/Fisio/Tests/Feature/FisioDadosSociaisTest.php`

### US-FISIO-062 · Relatório agregado para a associação — **P1**

**Implementado em:** `Modules/Fisio/Services/Social/RelatorioAssociacao.php` (contagens, médias e a regra do "<5") · `Modules/Fisio/Http/Controllers/RelatorioAssociacaoController.php` (rotas `fisio.relatorio-associacao.index` e `fisio.relatorio-associacao.pdf`, permissão `fisio.relatorio`) · tela `Modules/Fisio/Resources/js/Pages/Fisio/Relatorio/Associacao.tsx` · PDF `Modules/Fisio/Resources/views/pdf/relatorio-associacao.blade.php` · menu e permissão em `Modules/Fisio/Http/Controllers/DataController.php`

> owner: — · priority: p1 · estimate: 8h · status: done · type: story
> blocked_by: US-FISIO-061 (dados sociais)

Como coordenação da associação, quero um relatório por período com quem foi atendido, quanto e se melhorou, para prestar contas em editais, emendas e convênios sem expor ninguém.

**DoD:** tela e PDF por período com pessoas atendidas (cada uma uma vez: agenda com presença, prontuário assinado, check-in ou questionário), atendimentos, taxa de presença, adesão média aos exercícios em casa, perfil (faixa etária, sexo, município, renda, situação de trabalho) e a média da primeira e da última aplicação de FIQR, EVA, PGIC e sentar e levantar em 30 s. Só contagem e média, nunca linha por paciente; grupo com menos de 5 pessoas sai "<5" e sem média; município pequeno soma em "Outros municípios"; período com menos de 5 atendidos mostra só o total. Permissão própria `fisio.relatorio`; cada PDF grava uma linha no `activity_log` sem paciente. A empresa 99 não entra nos números da 98 — `FisioRelatorioAssociacaoTest` (UC-FRA-01..05).

**Testado em:** `Modules/Fisio/Tests/Feature/FisioRelatorioAssociacaoTest.php`

## User Stories — Navegação padronizada (2026-11-30)

### US-FISIO-090 · Documento da clínica assinado com o A1 ICP-Brasil e enviado pelo WhatsApp — **P1**

**Implementado em:** `Modules/Fisio/Services/Documentos/AssinaturaPdf.php` + `Modules/Fisio/Services/Documentos/CmsAdRb.php` (CMS na Política AD-RB) · `Modules/Fisio/Contracts/CertificadoDaEmpresa.php` + `Modules/Fisio/Services/Documentos/CertificadoDoNfeBrasil.php` (A1 pelo `CertificadoService` do NfeBrasil) · `Modules/Fisio/Services/Documentos/PdfDoDocumento.php` · `Modules/Fisio/Jobs/EnviarDocumentoWhatsappJob.php` · `Modules/Fisio/Http/Controllers/DocumentosClinicaController.php` (`enviar`) · `Modules/Fisio/Http/Controllers/PortalDocumentoEmitidoController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.tsx` + `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Progresso.tsx` (lista "Documentos da clínica") · `Modules/Fisio/Http/Controllers/ConferenciaDocumentoController.php` + `Modules/Fisio/Resources/views/conferir.blade.php` (QR e conferência pública) · `Modules/Fisio/Contracts/CertificadoDoProfissional.php` + `Modules/Fisio/Services/Documentos/CertificadosDosProfissionais.php` + `Modules/Fisio/Entities/CertificadoProfissional.php` + `Modules/Fisio/Http/Controllers/MeuCertificadoController.php` (e-CPF do fisioterapeuta)

**Testado em:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php` · `Modules/Fisio/Tests/Unit/AssinaturaPdfTest.php` · `Modules/Fisio/Tests/Unit/ModelosDeDocumentoCamposTest.php`

> owner: wagner · priority: p1 · estimate: 6h · status: done · type: story

Como clínica, quero que o documento saia assinado com o certificado da empresa quando houver, e chegue ao paciente pelo WhatsApp sem expor o conteúdo.

**DoD:**
- Com o A1 ativo e válido no fiscal (o mesmo da NF-e/NFS-e, lido pelo dono, sem `DB::table`), o PDF recebe a assinatura PAdES (`/ETSI.CAdES.detached`, `/ByteRange` sobre o arquivo inteiro menos o `/Contents`) na Política AD-RB da ICP-Brasil (PA_PAdES_AD_RB v1.3, OID 2.16.76.1.7.1.11.1.3): contentType, messageDigest, signingCertificateV2 e sigPolicyId assinados, com o hash da política tirado do próprio arquivo da PA (DOC-ICP-15.03) e o texto diz "Assinado digitalmente com certificado ICP-Brasil de …" (MP 2.200-2/2001, art. 10, § 1º). Sem certificado, o PDF sai e diz "sem assinatura digital" (UC-FDC-11).
- "Enviar pelo WhatsApp": a mensagem não diz qual documento é; leva o link do portal e o PIN em outra mensagem; o PDF fica atrás do PIN e do consentimento de teleatendimento; 1 por documento por dia na fila, `wa.me` sem canal ativo (UC-FDC-09, UC-FDC-10).
- O PDF traz QR e endereço de conferência pública (`/fisio/conferir/{SHA-256}`): clínica, tipo, número, data e quem emitiu, sem o paciente nem o texto (UC-FDC-13).
- O fisioterapeuta pode guardar o próprio e-CPF A1 (.pfx + senha, cifrados, por empresa e usuário); o que ele emite sai assinado por ele, o resto pelo A1 da empresa; o CPF do CN não vai para o papel (UC-FDC-14). Decisão [W] 2026-12-02 ("pode fazer", grade contra o mercado).
- Fora: carimbo do tempo (AD-RT), A3 (token) e certificado em nuvem (BirdID, Vidaas) — exigem contrato e credencial com cada provedor.

### US-FISIO-089 · Folha de acompanhamento anexada ao programa impresso — **P2**

**Implementado em:** `Modules/Fisio/Services/FolhaPrograma.php` (`acompanhamento`) · `Modules/Fisio/Http/Controllers/FolhaProgramaController.php` (`?semanas=0..4`) · `Modules/Fisio/Resources/views/pdf/folha-programa.blade.php`

**Testado em:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`

> owner: wagner · priority: p2 · estimate: 2h · status: done · type: story

Como fisioterapeuta, quero que o programa impresso traga uma folha para o paciente marcar o que fez, dia a dia (padrão Physitrack), para conferir na sessão.

**DoD:** página "Meu acompanhamento" com exercícios × dias a partir da impressão (14 por página, padrão 2 semanas, até 4) e a linha "Dor (0 a 10)" em branco; `?semanas=0` tira; o papel não leva dado clínico além do programa (UC-FPS-38 continua) — UC-FDC-08.

### US-FISIO-088 · Modelos de documento editáveis pela clínica — **P2**

**Implementado em:** `Modules/Fisio/Services/Documentos/ModelosDeDocumento.php` (`campos`, `preencherCampos`) · `Modules/Fisio/Resources/js/Pages/Fisio/_components/CamposDoModelo.tsx` · `Modules/Fisio/Entities/ModeloDocumentoClinica.php` (`fisio_document_templates`) · `Modules/Fisio/Http/Controllers/DocumentosClinicaController.php` (`salvarModelo`) · `Modules/Fisio/Resources/js/Pages/Fisio/_components/DocumentosDaClinica.tsx` ("Modelos da clínica")

**Testado em:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`

> owner: wagner · priority: p2 · estimate: 2h · status: done · type: story

Como clínica, quero ajustar o texto de cada documento com variáveis ({paciente}, {data}, {clinica}, {profissional}, {crefito}, {sessoes}) e campos para preencher na emissão, partindo de modelos-padrão neutros.

**DoD:** salvar vale para a próxima emissão e não muda documento já emitido; "Voltar ao padrão" apaga o ajuste; variável desconhecida fica no texto; modelo por empresa; exige `fisio.editar` — UC-FDC-05. Até 20 modelos com nome por tipo, da clínica ou "só meu", escolhidos na emissão (UC-FDC-16); sugestões de destinos, itens e exames tiradas do que a clínica já emitiu (UC-FDC-17). Campos `{{Rótulo}}`, `{{Rótulo|data}}` e `{{Rótulo|A;B}}` aparecem na ficha e na recepção e são conferidos na emissão (422 por campo) — UC-FDC-12 (benchmark Clínica nas Nuvens). Os modelos-padrão só afirmam fato administrativo e não sugerem conduta (ADR 0437 §5).

### US-FISIO-087 · Atestado, solicitação de exames e encaminhamento — **P1**

**Implementado em:** `Modules/Fisio/Services/Documentos/DocumentosDaClinica.php` · `Modules/Fisio/Http/Controllers/DocumentosClinicaController.php` · `Modules/Fisio/Resources/views/pdf/documento-clinica.blade.php` · `Modules/Fisio/Resources/js/Pages/Fisio/_components/DocumentosDaClinica.tsx`

**Testado em:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`

> owner: wagner · priority: p1 · estimate: 3h · status: done · type: story

Como fisioterapeuta, quero emitir atestado, solicitação de exames complementares e encaminhamento a outro profissional, assinados com o CREFITO e registrados no prontuário.

**DoD:** atestado (texto do modelo + observações + afastamento do ambiente de trabalho opcional, 1 a 90 dias com início — Res. COFFITO 464/2016, art. 1º, "b"), solicitação (lista de exames + indicação) e encaminhamento (para quem + motivo, obrigatórios); atestado com sessão atendida e CID-10 só com a autorização do paciente (LGPD art. 11, I), exame com código TUSS (UC-FDC-15); CREFITO obrigatório; registro append-only no prontuário (Res. COFFITO 414/2012), reimpressão com o mesmo texto e código SHA-256; o prontuário exportado lista os documentos — UC-FDC-04, UC-FDC-06, UC-FDC-07.

### US-FISIO-086 · Receituário fisioterapêutico (com medicamento) — **P1**

**Implementado em:** `Modules/Fisio/Services/Documentos/ModelosDeDocumento.php` (`CATEGORIAS_RECEITUARIO`, `categoriasReceituario`, `VIAS`) · `Modules/Fisio/Http/Controllers/DocumentosClinicaController.php` (`regras`) · `Modules/Fisio/Config/config.php` (`receituario.medicamentos`, ligado; `false` desliga)

**Testado em:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`

> owner: wagner · priority: p1 · estimate: 3h · status: done · type: story

Como fisioterapeuta, quero prescrever órteses, próteses, tecnologia assistiva, recursos terapêuticos, orientações e medicamentos num receituário com a identidade da clínica (Res. COFFITO 565/2022, art. 4º, parágrafo único, "d").

**DoD:** categorias da Res. COFFITO 565/2022 e `medicamento` (Acórdão COFFITO nº 735/2024), ligado por decisão [W] em 2026-12-02; medicamento estruturado — via (lista fechada), dose, frequência e duração obrigatórias, quantidade e orientação opcionais — que sai no PDF como "Via oral · 1 comprimido · de 8 em 8 horas · por 5 dias"; com a chave em `false` a categoria sai da tela e da validação. Risco jurídico registrado: o CFM contesta o acórdão (Lei 12.842/2013) e há o PL 3206/26 — UC-FDC-03.

### US-FISIO-085 · Declaração de comparecimento, também pela recepção — **P1**

**Implementado em:** `Modules/Fisio/Services/Documentos/SessoesRealizadas.php` · `Modules/Fisio/Services/Documentos/DocumentosDaClinica.php` · `Modules/Fisio/Entities/DocumentoEmitido.php` (`fisio_issued_documents`, migration `2026_12_01_300100_create_fisio_documentos_clinicos.php`) · `Modules/Fisio/Http/Controllers/DocumentosClinicaController.php` · `Modules/Fisio/Http/Controllers/RecepcaoController.php` + `Modules/Fisio/Http/Middleware/FisioRecepcaoLiberada.php` · permissão `fisio.recepcao` em `Modules/Fisio/Http/Controllers/DataController.php` · telas `Modules/Fisio/Resources/js/Pages/Fisio/Recepcao/Comparecimento.tsx` e `Modules/Fisio/Resources/js/Pages/Fisio/_components/DocumentosDaClinica.tsx` · `PacientesController::show` (braço `documentos`: `documento_clinica_opcoes`, `documentos_clinica`, `modelos_documento`, `sessoes_realizadas`)

**Testado em:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php` · `Modules/Fisio/Tests/Feature/FisioRecepcaoComparecimentoTest.php`

> owner: wagner · priority: p1 · estimate: 6h · status: done · type: story

Como recepção (ou fisioterapeuta), quero emitir a declaração de comparecimento de uma sessão (data, entrada e saída) ou de um período (lista das sessões), sem acesso ao prontuário.

**DoD:**
- Só sessão que aconteceu (`chegou`, `em_atendimento`, `realizado`); entrada = chegada registrada ou horário marcado, saída = fim do horário; período até um ano e com ao menos uma sessão (UC-FDC-01, UC-FDC-02).
- Documento administrativo, "fornecido pelo setor administrativo de estabelecimento de saúde", sem recomendação de afastamento (Res. CFM 2.381/2024, art. 4º, III) — o PDF diz isso.
- Recepção: permissão `fisio.recepcao` (nasce desligada) ou `fisio.access` (aba Recepção para toda a clínica, decisão [W] 2026-12-02), tela `/fisio/recepcao` com só nome, data e horário; sem `fisio.access` a ficha, o painel e os documentos clínicos ficam fechados; reimprime só a declaração e avisa o paciente pelo WhatsApp com as guardas da ficha (UC-FRC-01..05); a declaração aceita o nome do acompanhante (UC-FDC-15).
- Cada emissão fica no prontuário, append-only (trigger), com uma linha `documento_emitido` no `activity_log` só com ids, tipo e origem (LGPD art. 11).

### US-FISIO-074 · Portal do paciente no padrão premium do protótipo (Hoje, Check-in, Progresso, Jornada, Consultas, Crise) — **P1**

**Implementado em:** telas `Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Hoje.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Checkin.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Progresso.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Jornada.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Constancia.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Consultas.tsx` · `Modules/Fisio/Services/JogoService.php` (`ritmo`) + `Modules/Fisio/Http/Controllers/PortalController.php` (prop `ritmo`)

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPortalRitmoTest.php` · `tests/js/fisio-portal-premium.test.tsx`

> owner: wagner · priority: p1 · estimate: 8h · status: done · type: story

Como paciente, quero que o app do meu programa tenha a cara do protótipo (`PacienteHoje`, `PacienteCheckin`, `PacienteProgresso`, `PacienteJornada`, `PacienteConsultas`, `PacienteCrise`), para ver num relance o que fazer hoje e como estou indo, com o celular numa mão.

**DoD:**
- Hoje: selo do nível com a sequência (leva à Jornada), barra do XP, a semana de segunda a domingo (dia cumprido, hoje, o que vem), o próximo exercício em destaque (dose em mono, recado da fisio, como fazer, marcar feito) e a lista do dia; "Hoje estou em crise" só com a versão de crise escrita pela fisio.
- Progresso: dias cumpridos por semana nas últimas 7 semanas contra a meta de sessões, números do tratamento e conquistas; laudo, histórico e envio de exame seguem ali.
- Jornada: cabeçalho escuro do nível, missões de hoje, desafio da semana, trilha de níveis e medalhas.
- Consultas: a próxima em destaque (com "Cheguei" na janela), as demais com data, estado e ações, lista de espera e "Agendar nova"; carregando e vazio com estado próprio.
- Check-in e Crise: forma do protótipo sem mudar o fluxo de 3 toques nem as regras do dia de pausa.
- O ritmo (`JogoService::ritmo`, prop `ritmo`) conta só dias cumpridos, como `dias_cumpridos`, do paciente do link, sem datas (só estados e contagens); nunca dor nem série clínica (UC-FPP-20, ADR 0437 §5) e não vem no dia de pausa — UC-FPP-68, UC-FPP-69.
- Acessibilidade: alvos de toque ≥ 44 px, foco visível, números em mono tabular, só tokens e raio até `rounded-lg`; barra inferior, `?tela=` e todos os `data-contract` preservados.
- Ficam de fora (sem fonte no servidor ou fora da F1): "Olá, nome" (o portal não recebe o nome do paciente), câmera e vídeo do exercício (F2), "Consulta seg, 08:30" no Hoje, aba Pacote nas Consultas (lote A3) e o aviso "Febre ou sintoma novo? Não faça os exercícios" da Crise (conduta clínica, ADR 0437 §5).

### US-FISIO-073 · Ficha do paciente: abas Evolução e Programa no padrão premium do protótipo — **P1**

**Implementado em:** `Modules/Fisio/Services/ColunaDoPaciente.php` (coluna do paciente) · `Modules/Fisio/Services/PainelFisio.php` (`ate` e `itens_programa` da evolução) · `Modules/Fisio/Http/Controllers/PacientesController.php` (prop deferida `coluna`) · telas `Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Show.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/_components/ColunaPaciente.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/_components/EvolucaoPaciente.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/_components/EditorPrograma.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/_components/EnviarPrograma.tsx` (`layout="cabecalho"`, aditivo)

**Testado em:** `Modules/Fisio/Tests/Feature/FisioFichaPremiumTest.php`

> owner: wagner · priority: p1 · estimate: 8h · status: done · type: story

Como fisioterapeuta, quero que as abas Evolução e Programa da ficha tenham a cara do protótipo (`Evolucao.dc.html`, `Prescricao.dc.html`), para ver o caso, o programa e o paciente lado a lado e enviar o programa sem procurar o botão.

**DoD:**
- Coluna do paciente à direita nas duas abas, calculada no servidor (`ColunaDoPaciente`): último escore de cada questionário (número/máximo, diferença sem juízo — ADR 0437 §5; ACR 2016 fora), dor em casa, pacote ativo (usadas/total e situação, nunca valor), diário (recados do check-in) e histórico. Outra clínica 404 (UC-FPS-46).
- Evolução: quatro números em caixa (dor em casa, último questionário, adesão 7 dias, dias com exercício), gráfico de dor, exercícios por dia e a grade "Sessões em casa" de 30 dias (completo × parcial × sem registro, dia com sinal de alerta marcado); o servidor manda o último dia da janela e o tamanho do programa (UC-FPS-47). Prontuário abre no botão "Registrar evolução"; ação primária do cabeçalho: "Ajustar programa".
- Programa: caso clínico e objetivos/contexto à esquerda (o perfil clínico, editável ali), o programa ao centro (fase, exercício com dose mono e vezes por dia, ajustar dose, ordem, remover; rodapé com instrução de parada, versão de crise e a conta de exercícios) e "Enviar ao paciente" como ação primária do cabeçalho. O aviso de contraindicação segue avisando e pedindo justificativa (UC-FPS-10) (UC-FPS-48).
- Contratos da ficha preservados (US-FISIO-070): `fisio-ficha-aba-*`, `fisio-prontuario`, header do Fisio, contratos do editor. Só tokens, raio até `rounded-lg`, números mono tabular, estados vazio e carregando, sem rolagem horizontal em 390 px.
- Fora: bloco "Medido pela câmera" (o Fisio não registra séries da câmera), fases múltiplas do protocolo (o programa guarda uma fase) e "Responder" no diário (sem canal de resposta pela ficha).

### US-FISIO-072 · Telas da clínica no padrão premium do protótipo (Painel, Agenda, Biblioteca, Protocolos) — **P1**

**Implementado em:** `Modules/Fisio/Services/PainelFisio.php` (variação e tendência dos KPIs) · `Modules/Fisio/Services/ColunasDoPainel.php` (questionário, pacote, próxima sessão, "alta próxima") · `Modules/Fisio/Services/BuscaDoSeuJeito.php` + `Modules/Fisio/Http/Controllers/BibliotecaController.php` (prop `busca`) · telas `Modules/Fisio/Resources/js/Pages/Fisio/Painel.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/Agenda/Index.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/Biblioteca/Index.tsx`, `Modules/Fisio/Resources/js/Pages/Fisio/Protocolos/Index.tsx` · `resources/js/Components/shared/KpiCard.tsx` (props `trend` e `sparkline`, aditivas)

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPremiumVisualTest.php` · `Modules/Fisio/Tests/Unit/BuscaDoSeuJeitoTest.php`

> owner: wagner · priority: p1 · estimate: 8h · status: done · type: story

Como fisioterapeuta, quero que o Painel, a Agenda, a Biblioteca e os Protocolos tenham a mesma cara do protótipo (`Main.dc.html`, `Agenda.dc.html`, `Biblioteca.dc.html`, `BuscaBiblioteca.dc.html`, `Protocolos.dc.html`), para ler o dia rápido e achar exercício do meu jeito.

**DoD:**
- Painel: cada KPI mostra a variação ("+9 pontos em 30 dias", "12 novos em 30 dias", "−1,8 em 30 dias", "+18 vs. semana anterior") e a linha de 5 semanas, calculadas no servidor (`PainelFisio::variacao`, `TENDENCIA_DIAS`); a tela só escreve o texto.
- Painel: tabela com filtros Todos · Em risco · Alta próxima (com contagem) e colunas Questionário · Financeiro · Próxima. "Em risco" = está na fila de atenção; "Alta próxima" = pacote ativo com até 2 sessões restantes (o Fisio não tem estado de alta). Questionário mostra a diferença para a resposta anterior do mesmo instrumento, sem dizer se melhorou (ADR 0437 §5). Financeiro mostra o pacote (usadas/total, esgotado, vencido), nunca valor.
- Painel: fila navegável por teclado — J desce, K sobe, E abre a ação do item —, fora de campos de texto.
- Biblioteca: cartão com capa escura, dose compacta em mono e etiquetas; "Buscar do seu jeito": frase com região, posição ou material vira "Entendi assim" e cada resultado diz "Apareceu porque", ordenado por quantos termos batem e depois nome. Regra pura sobre o vocabulário fechado, sem modelo de linguagem.
- Agenda e Protocolos: forma do protótipo (rótulos em caixa-alta, mono tabular, raio até `rounded-lg`, lista numerada com o protocolo aberto marcado).
- O bloco "Câmera · semana" do protótipo fica de fora: o Fisio ainda não registra séries da câmera.

### US-FISIO-071 · Painel no padrão do protótipo, com "Prescrever" direto — **P1**

**Implementado em:** `Modules/Fisio/Resources/js/Pages/Fisio/Painel.tsx` · `resources/js/Components/shared/KpiCard.tsx` (`size="hero"` e `variant="feature"`, aditivos)

**Testado em:** `Modules/Fisio/Tests/Feature/FisioPainelPrescreverTest.php`

> owner: wagner · priority: p1 · estimate: 4h · status: done · type: story

Como fisioterapeuta, quero prescrever a partir do Painel, sem abrir a lista de pacientes antes, e ver primeiro quem precisa de mim hoje.

**DoD:**
- KPIs com valor mono 30px; o primeiro (adesão) em destaque, como em `Main.dc.html`.
- Uma "Fila de atenção · N" (alerta clínico com barra vermelha, risco de abandono com barra âmbar) ao lado da "Agenda de hoje"; seções com cabeçalho em caixa-alta.
- Botão primário "Prescrever" (atalho P) abre o seletor de paciente e leva a `/fisio/pacientes/{id}/programa`.
- O subtítulo diz a data e quantos pacientes precisam de atenção.
### US-FISIO-070 · Navegação do módulo e da ficha no padrão do oimpresso — **P0**

**Implementado em:** `Modules/Fisio/Http/Controllers/DataController.php` (entrada "Fisio" com `primary` e `ghosts`, ADR 0182) · `Modules/Fisio/Resources/js/Pages/Fisio/_components/FisioSubNav.tsx` · `Modules/Fisio/Resources/js/Pages/Fisio/_components/FisioAreaHeader.tsx` (molde do `PontoAreaHeader`, ADR 0418) · `Modules/Fisio/Resources/js/Pages/Fisio/_components/FisioPacienteHeader.tsx` · `Modules/Fisio/Resources/js/Pages/Fisio/_components/FisioConfigAbas.tsx` · rota `fisio.pacientes.aba` em `Modules/Fisio/Routes/web.php` e prop `aba` em `Modules/Fisio/Http/Controllers/PacientesController.php`

> owner: wagner · priority: p0 · estimate: 8h · status: done · type: story

Como fisioterapeuta, quero ir de uma tela do Fisio a outra e de uma parte da ficha do paciente a outra sem voltar ao menu lateral, para não me perder no sistema.

Contexto (diagnóstico de 2026-11-30): as 22 histórias entregues fecharam cada tela sozinha, e nenhuma fechou a navegação. O menu era um dropdown de 11 itens sem `ghosts`, as telas não tinham abas, a ficha era um scroll de 8 cartões, o Onboarding não tinha header e "Pacote e cobrança" (US-FISIO-021) não tinha nenhum link que levasse até ela. O protótipo (`Main.dc.html`, `Evolucao.dc.html`, `ConfigWhatsApp.dc.html`) já desenhava essa navegação.

**DoD:**
- Toda tela da clínica usa o `FisioAreaHeader`, com as abas do módulo (Painel · Agenda · Pacientes · Biblioteca · Protocolos · Fila fiscal · Configurações, mais Pesquisa e Relatório para quem tem a permissão), ou o `FisioPacienteHeader` dentro da ficha. Nenhuma monta o `PageHeader` direto.
- As abas vêm dos `ghosts` do `DataController`: menu e abas saem da mesma lista.
- A ficha tem 5 abas, cada uma com URL própria: Evolução (`/fisio/pacientes/{id}`), Programa (`/programa`), Avaliação (`/avaliacao`), Pacote e cobrança (`/pacote`) e Documentos (`/documentos`). Aba inexistente devolve 404. O perfil clínico, o responsável e o link do portal ficam visíveis em todas as abas.
- Configurações reúne WhatsApp, Agendamento pelo app e Primeira configuração.
- "Novo paciente" do menu abre o formulário da lista (`/fisio/pacientes?novo=1`).
- Testes em `FisioNavegacaoTest`: o teste estático falha se uma tela nova nascer sem o header do Fisio.

**Também nesta história:** Painel com "Agenda de hoje" (prop `agenda_hoje`) e "Novo paciente"; "Agendar" na ficha abre a nova sessão já com o paciente (`/fisio/agenda?paciente=ID`); cada atendimento da Agenda mostra o saldo do pacote e leva à aba Pacote; o pagador da Fila fiscal leva ao pacote; o portal do paciente tem barra inferior Hoje · Progresso · Jornada · Consultas com a tela na URL (`?tela=`), e Configurações no topo; a ficha manda só as props da aba aberta.

**Testado em:** `Modules/Fisio/Tests/Feature/FisioNavegacaoTest.php` · `Modules/Fisio/Tests/Feature/FisioModuloVisibilidadeTest.php`

## User Stories — linha de cuidado da fibromialgia (ADR 0461, lote 6)

> Planejadas pela [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) em 2026-12-01. O Fisio continua como está e ganha o conteúdo de fibromialgia; o laudo biopsicossocial e os questionários comuns saem para o ServicoSocial e o LinhaCuidado.

### US-FISIO-080 · Kit de avaliação de fibromialgia com gráfico T0, T4 e T12 — **P0**

> owner: wagner · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 6 · ADR 0461

**Implementado em:** `Modules/Fisio/Services/Questionarios/CatalogoQuestionarios.php` (TSK, TC6, TUG e `KIT_FIBROMIALGIA`) · `Modules/Fisio/Services/Questionarios/PontuacaoQuestionario.php` (`tsk`, `tug`, `tc6`) · `Modules/Fisio/Services/Fibromialgia/KitAvaliacao.php` (marcos T0/T4/T12) · `Modules/Fisio/Database/Migrations/2026_12_02_000100_add_fibromialgia_lote6_to_fisio.php` (enum) · `Modules/Fisio/Resources/js/Pages/Fisio/_components/KitFibromialgia.tsx` (gráfico na aba Avaliação, prop deferida `kit_fibromialgia`)

**Testado em:** `Modules/Fisio/Tests/Unit/KitFibromialgiaTest.php` · `Modules/Fisio/Tests/Feature/FisioKitFibromialgiaTest.php`

**Objetivo:** avaliar com TSK, PSFS e END com escore automático, mais TC6, sentar-levantar 30 s e TUG, com gráfico T0, T4 e T12 semanas.

**DoD:**
- FIQR vem do LinhaCuidado (instrumento comum) — o kit não cria um segundo FIQR: lê a resposta do FIQR que o Fisio já guarda até o LinhaCuidado publicar as respostas (US-LC-003); aí o `KitAvaliacao` passa a ler pelo Model do dono;
- TSK-17 (17 itens de 1 a 4, itens 4, 8, 12 e 16 invertidos, 17 a 68), TC6 (metros), TUG (segundos, uma casa), PSFS e END (EVA) com escore do servidor;
- marcos: T0 = primeira resposta; T4 = mais perto de 28 dias (21 a 35); T12 = mais perto de 84 dias (70 a 98); sem resposta na janela, o marco fica vazio;
- só números, sem "melhorou" nem faixa de gravidade (ADR 0437 §5).

**Licença:** a licença da TSK-17 e da versão brasileira (Siqueira et al. 2007) para software comercial **foi obtida** (decisão [W] 2026-12-08); até essa data estava pendente. O motor de pontuação está pronto; o instrumento fica atrás de `fisio.instrumentos_liberados` (ligado só em local, staging e testes) e o texto dos itens não vem no produto — a clínica cola o texto conferido (`texto_pendente`). Liberar em produção = PR na chave, agora destravado pela licença. A licença do FIQR também foi obtida na mesma decisão.

### US-FISIO-081 · Prontuário da Res. COFFITO 414/2012 com diagnóstico cinesiológico e CIF — **P0**

> owner: wagner · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 6 · ADR 0461

**Implementado em:** `Modules/Fisio/Services/Prontuario/CifDorGeneralizada.php` · `Modules/Fisio/Http/Controllers/RegistrosController.php` (`prognostico_cinesiologico` e `cif` na avaliação) · `Modules/Fisio/Entities/Record.php` (`secaoDoLaudo`) · `Modules/Fisio/Services/ProntuarioExportacao.php` · `Modules/Fisio/Resources/js/Pages/Fisio/_components/AvaliacaoEstruturada.tsx` (seção 5 · Qualificadores CIF) · `Modules/Fisio/Resources/js/Pages/Fisio/_components/avaliacao.ts`

**Testado em:** `Modules/Fisio/Tests/Unit/CifDorGeneralizadaTest.php` · `Modules/Fisio/Tests/Feature/FisioProntuarioCifTest.php` · `tests/js/fisio-avaliacao-corpo.test.ts`

**Objetivo:** registrar diagnóstico e prognóstico fisioterapêuticos com qualificadores CIF do Brief ICF Core Set de dor generalizada.

**DoD:**
- os qualificadores CIF alimentam a seção do fisio no laudo conjunto do ServicoSocial — o ServicoSocial lê por `Record::secaoDoLaudo()` (Model do dono): diagnóstico, prognóstico e CIF da última avaliação assinada;
- evolução datada, sem exclusão (o prontuário continua append-only: adendo corrige);
- categoria fora do core set ou qualificador inválido (0–4, 8, 9; facilitador +1 a +4 só em fator ambiental) é 422.

**Pendência (conteúdo clínico):** a lista de categorias em `CifDorGeneralizada::CATEGORIAS` aguarda conferência da responsável técnica contra Cieza et al. 2004 (J Rehabil Med, 44 Suppl:63-8). Mudar a lista muda `VERSAO`, gravada em cada avaliação (`cif_versao`).

### US-FISIO-082 · Progressão por regra de dor, aprovada pelo fisio — **P0**

> owner: wagner · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 6 · ADR 0461

**Implementado em:** `Modules/Fisio/Services/Fibromialgia/RegraProgressao.php` · `Modules/Fisio/Services/Fibromialgia/ProgressaoDoPaciente.php` · `Modules/Fisio/Entities/ProgressionDecision.php` · `Modules/Fisio/Http/Controllers/ProgressaoController.php` (rota `fisio.pacientes.progressao.store`) · `Modules/Fisio/Resources/js/Pages/Fisio/_components/ProgressaoSugerida.tsx` (aba Programa, prop deferida `progressao`)

**Testado em:** `Modules/Fisio/Tests/Unit/RegraProgressaoTest.php` · `Modules/Fisio/Tests/Feature/FisioProgressaoDorTest.php`

**Objetivo:** sugerir o ajuste de carga pela dor ("start low, go slow").

**DoD:**
- dor de 24 h subiu 2 pontos ou mais: a carga cai; estável por 2 semanas: a duração sobe cerca de 10%;
- sempre sugestão que o fisio aprova, com registro da aprovação.

**Regra explícita (v1, `progressao-dor-v1`):** "dor de 24 h" = check-in de hoje ou de ontem; "subiu" = 2 pontos ou mais acima da média dos 7 dias anteriores (mínimo 2 check-ins); "estável" = nos 14 dias até o último check-in, 3 ou mais check-ins em cada semana e amplitude de no máximo 1 ponto. A decisão (aprovada ou recusada) grava regra, evidência recalculada no servidor, quem e quando em `fisio_progression_decisions` (sem UPDATE nem DELETE). A mesma evidência não volta a sugerir; depois de um aumento aprovado, a estabilidade conta de novo. Aprovar não muda a dose sozinho: o fisio ajusta o programa no editor (aplicar a dose automaticamente fica para depois, com a responsável técnica).

### US-FISIO-083 · Trocar as referências à Res. COFFITO 516/2020 pela 619/2025 — **P1**

> owner: wagner · priority: p1 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 6 · ADR 0461

**Implementado em:** `Modules/Fisio/Entities/Record.php` (prontuário cita a Res. 619/2025) · `Modules/Fisio/Tests/Unit/Resolucao619Test.php` (guarda estática) — varredura em 2026-12-01: o código, os textos, os termos e as telas do módulo já citavam só a 619/2025; a guarda impede a volta da 516

**Testado em:** `Modules/Fisio/Tests/Unit/Resolucao619Test.php`

**Objetivo:** atualizar textos, termos e telas que ainda citam a Res. 516/2020, revogada pela 619/2025.

**DoD:**
- nenhuma referência à 516 no módulo (busca no código e nos textos).
### US-FISIO-084 · Laudo biopsicossocial migra para o ServicoSocial — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 6 · ADR 0461

**Objetivo:** tirar do Fisio o laudo biopsicossocial SES-SC e os questionários comuns (FIQR), que passam para o ServicoSocial (laudo conjunto) e o LinhaCuidado.

**DoD:**
- o Fisio passa a fornecer só a sua seção do laudo, lida pelo Model do Fisio;
- laudos já emitidos continuam legíveis;
- depende de US-SS-003 e US-LC-003.

## User Stories — E1 · Encantar e vender (ADR 0478)

### US-FISIO-100 · Laudo que se monta sozinho, agenda em 3 toques e prontuário que vai e volta (PR E1) — **P0**

> owner: wagner · priority: p0 · status: done · type: story · fase: Encantar e vender · ADR 0478

**Implementado em:** `Modules/Fisio/Services/Jornada/EscalasPreConsulta.php` · `Modules/Fisio/Services/Jornada/JornadaDoPaciente.php` · `Modules/Fisio/Services/Agenda/AgendaEmTresToques.php` · `Modules/Fisio/Listeners/AvancarJornadaDaConsulta.php` · `Modules/Fisio/Http/Controllers/EscalasPreConsultaController.php` · `Modules/Fisio/Http/Controllers/PreparoDaConsultaController.php` · `Modules/Fisio/Http/Controllers/PortalAgendaRapidaController.php` · `Modules/Fisio/Http/Controllers/ProntuarioPortatilController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/Escalas.tsx` · `Modules/Fisio/Resources/js/Pages/Fisio/Preparo.tsx` · `Modules/Fisio/Resources/js/Pages/Fisio/Prontuario/Portabilidade.tsx`

**Testado em:** `Modules/Fisio/Tests/Feature/FisioJornadaE1ContratoTest.php` (UC-FESC-01..03, UC-FPRP-01..04, UC-FPP-71, UC-FCF-07..08, UC-FPO-01..05) · `e2e/vivafibro-e1-encantar.spec.ts` (E1-06)

**Objetivo:** o paciente responde dor, cansaço e função no celular antes da consulta; a profissional vê o que mudou; agendar e remarcar levam 3 toques e 1 toque; a consulta realizada entra na linha do tempo e avança a etapa do laudo; o prontuário sai e entra em FHIR e PDF com autoria e assinatura.

**DoD:**
- E1-03 · `Fisio/Public/Escalas` (UC-FESC-01..03), convite na confirmação (UC-FCF-08) e `Fisio/Preparo` (UC-FPRP-01..02) — `FisioJornadaE1ContratoTest`.
- E1-06 · "Mais cedo, com qualquer pessoa da equipe" no app (UC-FPP-71) e remarcar de um toque na confirmação (UC-FCF-07: os até três horários já aparecem abertos, o E2E exige exatamente 1 toque), WhatsApp com driver falso nos testes; E2E com cronômetro.
- E1-07 · `AgendaService::mudarStatus('realizado')` → `ConsultaRealizada` → linha do tempo + `EtapaDoLaudo` (UC-FPRP-03..04).
- E1-09 · `Fisio/Prontuario/Portabilidade` (UC-FPO-01..05).
- Autorização nova `rascunho_ia` (opcional, desligada) em Configurações do app.

### US-FISIO-120 · Gestão da fisioterapia: pacote que se gasta sozinho, troca de profissional e registro cifrado — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-24 · type: story

**Implementado em:** `Modules/Fisio/Http/Controllers/GestaoFisioController.php` · `Modules/Fisio/Services/Pacotes/PacoteDaConsulta.php` · `Modules/Fisio/Services/Agenda/TrocaDeProfissional.php` · `Modules/Fisio/Casts/CorpoClinico.php`

**Testado em:** `Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php`

**Objetivo:** o saldo do pacote acompanha a agenda e ninguém perde a consulta quando o profissional falta.

**DoD:**
- atendimento realizado gasta uma sessão, uma vez só, e o saldo nunca fica negativo;
- com a cifra ligada o registro novo fica ilegível no banco e o antigo continua legível;
- cada função nasce desligada e a empresa liga em Gestão › Funções; desligada, a rota responde 404;
- tudo por `business_id`, provado na empresa 98 contra a 99;
- o sistema prepara o texto e a pessoa envia: nada sai sozinho para paciente, associado ou cliente.

**Casos:** `resources/js/Pages/Gestao/Painel.casos.md`.
