---
id: resources-js-pages-comunicacao-visual-index-casos
casos: Hub + Calculadora de m² · /comunicacao-visual
irmaos: Index.charter.md (lei) · Index.tsx (código)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a fórmula do m² e o isolamento por business são o que não pode mudar — a tela vai ganhar OS, materiais e apontamento por cima disso, e nenhum deles pode afrouxar o cálculo nem o escopo.
owner: wagner
last_run: "2027-01-02"
last_run_ci: "2026-12-30 — com as regras de preço ligadas, salvar logo depois de mudar grava (UC-CVREG-23); os outros UCs seguem como estavam; veredito vem do CI do PR. ---- 2026-12-24 — piso do total e dado torto (UC-CVPRC-05, UC-CVHIG-04); veredito vem do CI do PR. ---- 2026-12-24 — conserto dos casos reprovados na avaliação independente; veredito vem do CI do PR. ---- 2026-12-24 — orçamento da fachada (UC-CVFAC-01..11); os outros UCs seguem como estavam. ---- 2026-12-21 — só o caminho do import de linkWhatsApp e numeroWhatsApp mudou (foi para Lib/whatsapp, #12803); nenhum UC mudou. Vitest local dos 12 arquivos tests/js/cv-*, 63 de 65 na 1ª rodada; os outros 2 (UC-CVACE-04 e UC-JUNICA-36) estouraram a espera na máquina lenta e passaram com espera maior; o cv-aceite-link está verde no CI (run 50794541044). ---- 2026-12-18 — o Salvar com rascunho da Jana, quando um colega salvou o orçamento antes (409), reabre o orçamento gravado com o rascunho vencido (UC-JUNICA-37, em Jana/TelaUnica.casos.md); vitest local tests/js/cv-rascunho-jana-prazo.test.tsx 14 passed; o OrcamentoPrazoDaJanaTest roda na lane verticais-pest deste PR. Nenhum UC desta tela mudou. ---- 2026-12-16 — a faixa do rascunho da Jana no orçamento reaberto passou a trazer também as peças mudadas (quantidade, largura, altura) e o total antes → depois (UC-JUNICA-34/36, em Jana/TelaUnica.casos.md); vitest local tests/js/cv-rascunho-jana-prazo.test.tsx 12 passed e cv-rascunho-jana-orcamento 4 passed; o OrcamentoPecasDaJanaTest roda na lane verticais-pest deste PR. Nenhum UC desta tela mudou. ---- 2026-12-16 — a faixa do rascunho da Jana no orçamento reaberto passou a trazer também o desconto e o total antes → depois (UC-JUNICA-34/36, em Jana/TelaUnica.casos.md); vitest local tests/js/cv-rascunho-jana-prazo.test.tsx 9 passed e cv-rascunho-jana-orcamento 4 passed; o OrcamentoDescontoDaJanaTest roda na lane verticais-pest deste PR. Nenhum UC desta tela mudou. ---- 2026-12-14 — onda E parte 1: a tela ganhou as abas do módulo no topo (as mesmas do menu) e o cartão Apontamentos deixou de dizer em breve: leva às OS, onde a ficha registra o início e o fim (Ordem.casos.md UC-CVOSF-04). Nenhum UC desta tela mudou de comportamento; vitest não rodado localmente (sem node_modules). ---- 2026-12-14 — a tela ganhou o cartão do gerente no orçamento reaberto (UC-CVGER-01, onda D do gerente); o caso roda no CartaoQueDecideNoTrabalhoTest (lista sqlite do CI, UC-MOTOR-308) deste PR; nenhum outro UC tocado nem rodado nesta data. ---- 2026-12-11 — a tela ganhou os acabamentos por peça, os campos de instalação e entrega e o botão do PDF (UC-CVACB-01..05, UC-CVPDF-01); vitest local tests/js/cv-acabamentos-orcamento.test.tsx 7 passed e os outros 7 arquivos cv-* 28 passed (35 no total). Os casos de servidor (UC-CVACB-01/04, UC-CVPDF-01/02, UC-CVNUM-01) rodam na lane verticais-pest deste PR, sem MySQL local. Nenhum outro UC rodado nesta data. ---- 2026-12-07 — a tela ganhou o campo de prazo prometido (UC-CVPRZ-01); os casos novos (UC-CVPRZ-01/02, UC-CVFATP-01..03) rodam na lane verticais-pest e no vitest cv-prazo deste PR; os outros UCs não foram rodados nesta data. ---- 2026-12-06 — a tela ganhou o campo de cliente (UC-CVCLI-02/03); vitest local tests/js/cv-cliente-orcamento.test.tsx 4 passed e tests/js/cv-aceite-link.test.tsx 3 passed (o combobox de cliente entra como dublê); UC-CVCLI-01 roda na lane verticais-pest deste PR. Nenhum outro UC tocado. ---- 2026-11-21 — UC-CVINST-15..16 viram ✅: verdict pass no manifesto publicado (scripts/casos-test-results.json). UC-CVINST-17..19 passaram no GH run 44573304458 (verticais-pest, PR #11256) mas ainda não estão no manifesto, então seguem 🧪; nenhum outro UC tocado. ---- 2026-11-11 — revalidação depois do merge do main no PR #10737: este PR não muda o Index.tsx; a tela mudou no main pelo #10685 (UC-CVARQ-07) e pelo #10706 (UC-CVACE-04), revalidados nas entradas abaixo. Os UCs deste PR (UC-CVHIG-01..03) rodam na lane verticais-pest dele. ---- 2026-11-11 — revalidação depois do merge do main no PR #10717: este PR não muda o Index.tsx; a tela mudou no main pelo #10685 (UC-CVARQ-07) e pelo #10706 (UC-CVACE-04), revalidados nas entradas abaixo. Os UCs deste PR (UC-CVEMP-01..04) rodam na lane verticais-pest dele. ---- 2026-11-11 — revalidação depois do merge do main: a tela tem a mudança deste PR (limpa o link ao salvar, UC-CVACE-04) e a do #10685 (formatos aceitos no anexo, UC-CVARQ-07). GH run 42825757558 (verticais-pest, PR #10706, antes do merge) passou UC-CVACE-04 e UC-CVACEP-05/06; o #10685 traz o run 42825793065 da lane inteira; vitest local tests/js/cv-aceite-link.test.tsx 3 passed. Os outros UCs não foram rodados nesta data. ---- 2026-11-10 — a tela só passou a limpar o link ao salvar (UC-CVACE-04); vitest local tests/js/cv-aceite-link.test.tsx 3 passed; nenhum outro UC tocado nem rodado nesta data. ---- 2026-11-10 — GH run 42825793065 (verticais-pest, MySQL, PR #10685, commit 936431ad): a lane inteira 1287 passed / 12 skipped (9584 assertions), incluindo OrcamentoArquivosContratoTest UC-CVARQ-01..07; a mudança do Index.tsx foi só tirar .svg do seletor de arquivo (UC-CVARQ-07). ---- 2026-10-27 — GH run 40495854452 (verticais-pest, MySQL, PR #9994): OsPosCalculoContratoTest 5 passed (UC-CVPOS-01..05); os outros UCs da tela não foram rodados nesta data; a mudança do Index.tsx pelo #9860 (link de aceite, 2026-10-27) não foi revalidada aqui. ---- 2026-10-26 — a tela ganhou o cartão Roteiro da produção (UC-CVOS-11, #9900), depois composto com Stack; vitest local tests/js/cv-roteiro-padrao.test.tsx 2 passed; nenhum outro UC tocado. ---- 2026-10-21 — CT 100 MySQL, cópia isolada do branch a8ada7ef4: OrcamentoSalvarReabrirContratoTest 6 passed (39 assertions) + ViraOs/CustoPrevisto/CustoMaquina 16 passed; sem run id de CI. ---- 2026-10-13 (PR contratos de tela, modulos-faltantes thread 01) — REVALIDACAO ANALITICA, suite NAO executada. A mudanca na tela sao so atributos data-contract (e um div sem classe em volta do PageHeader); nenhum UC afirma ancora, nenhum calculo tocado. ---- REGISTRO ANTERIOR: last_run 2026-09-25. 2026-09-25 — GH run 36124963011 (verticais-pest, workflow_dispatch, MySQL, main 2e3f8adb4): MigrationsTest, Tier0GuardTest e MultiTenantTest PASS (lane vermelha só por Cms). CT 100 MySQL (worktree isolado em origin/main 1743f005a, sem run id): 10 arquivos, 58 passed / 10 failed (200 assertions) — ver §Revalidação 2026-09-25. Nenhum UC no manifesto G-7, logo nenhum ✅."
---

<!-- REVALIDAÇÃO 2027-01-01 (G-6): salvar pergunta quando a medida é fora do comum (UC-CVSAL-13, novo). Cálculo, payload e os outros UCs não mudam; os testes de tela da calculadora foram reexecutados e passam. -->

<!-- REVALIDAÇÃO 2026-12-30 (G-6): com as regras de preço ligadas, a conferência automática passava na frente da
conferência do "Salvar orçamento" e o orçamento não era gravado, sem aviso. Agora ela espera a que está em curso.
Nasce UC-CVREG-23; os demais UCs não mudam. -->

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-CVSAL-09; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Hub + Calculadora de m² (`/comunicacao-visual`)

> **Âncora:** os UC derivam dos CU do
> [SDD §6](../../../../memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md) —
> `CU-CV-02`, `CU-CV-03`, `CU-CV-04`, `CU-CV-06`, `CU-CV-08`, `CU-CV-09` e `CU-CV-10` —
> **nunca do `Index.tsx`**: teste derivado do código é tautológico e trava o desvio em vez de
> pegá-lo ([proibicoes §5](../../../../memory/proibicoes.md) 2026-06-05).
>
> **Por que este arquivo nasce agora:** completa o trio da tela (o charter existe desde
> 2026-05-16, Wave 25; `casos.md` faltava — `node scripts/governance/requisitos-status.mjs ComunicacaoVisual`
> acusava *"Tela `Index` sem `casos.md`"* como a única lacuna nomeada do módulo). É o chip da
> **Onda 4** do [passo 5](../../../../memory/requisitos/_Governanca/programa-ondas/passo-5-sdd-por-modulo.md).
>
> ⚠️ **Módulo EM CONSTRUÇÃO, sem cliente piloto.** 14 das 18 US do
> [SPEC](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md) são **plano** e estão listadas
> no [SDD §6.9](../../../../memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md)
> **sem CU e sem UC** — de propósito: caso sem código vira UC órfão, o `casos-gate` G-2 pune, e
> isso **bloqueia o merge de quem for implementar** ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-16).

## ⚖️ Força do veredito — leia ANTES de confiar em qualquer status daqui

Três portas distintas, medidas separadamente (2026-07-28):

| Pergunta | Porta medida | Resposta |
|---|---|---|
| roda em algum lugar? | [`phpunit.xml`](../../../../phpunit.xml) + [`shards-plan.mjs`](../../../../scripts/tests/shards-plan.mjs) (`--roots tests,Modules`) | ✅ **sim** — full-suite noturna, MySQL real |
| roda no PR? | [`modules-pest.yml`](../../../../.github/workflows/modules-pest.yml) — matrix de 6 módulos, `DB_CONNECTION=sqlite :memory:` **sem migrate** | ⚠️ **parcialmente** — **6 dos 20** arquivos abortam no `beforeEach` com `markTestSkipped('SQLite-incompatível')` |
| **bloqueia merge?** | [`required-checks-baseline.json`](../../../../governance/required-checks-baseline.json) — Pest **required** = Financeiro, NfeBrasil, Unit | ❌ **não** — `Pest ComunicacaoVisual` é **advisory**: reprova visível, não bloqueia merge |

**Consequência honesta:** os UC marcados **⏭ PR-skip** abaixo (incluindo os `[T0]`) **não são
exercitados no PR** — o verde da lane prova que eles foram *pulados*, não que passam. É a família
"verde por não-execução" ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-24). Quem
morde de fato neste PR é o `Casos-coverage · ratchet` (G-1 trio + G-2 UC↔teste), esse sim required.
A decisão de mudar isso é de [W] — mexer no `modules-pest.yml` afeta **6 módulos**, e este chip
não toca lá ([SDD §10](../../../../memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md) item 2).

**Legenda:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC, veredito pendente da lane ·
⬜ não verificado · ❌ quebrou · ⏭ PR-skip = o caso existe mas a lane do PR não o executa.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora (SDD §6) | Teste | Status |
|----|-------------|------|-----------------|-------|--------|
| UC-CV-01 | O total oficial é o do servidor, não o da tela | must `[V0]` | `CU-CV-02` itens 1-4 | `OrcamentoCalculatorTest` | 🧪 |
| UC-CV-02 | Medida inválida vira 422 em PT-BR, nunca total silencioso | must `[V0]` | `CU-CV-02` item 5 | `OrcamentoCalculatorTest` | 🧪 |
| UC-CV-03 | O preço/m² tem origem única e explícita | must `[V0]` | `CU-CV-03` itens 1-3, 5-6 | `OrcamentoCalculatorTest` | 🧪 |
| UC-CV-04 | Material de outro business não precifica nada | must `[T0]` | `CU-CV-03` item 4 · `CU-CV-04` | `OrcamentoCalculatorTest` · `MaterialSeederTest` | 🧪 ⏭ PR-skip |
| UC-CV-05 | Orçamento, OS e apontamento de outro business não aparecem | must `[T0]` | `CU-CV-04` itens 1-5 | `MultiTenantTest` · `Tier0GuardTest` · `OrcamentoControllerTest` | 🧪 ⏭ PR-skip |
| UC-CV-06 | Um operador nunca tem dois spools abertos; drift vem do servidor | must | `CU-CV-06` itens 2-6 | `ApontamentoTrackerTest` · `ApontamentoControllerTest` | 🧪 ⏭ PR-skip |
| UC-CVAPT-01 | A lista de apontamentos mostra do operador só id e nome | must | US-COMVIS-004 | `ApontamentoControllerTest` | 🧪 |
| UC-CVAPT-02 | Sem permissão de apontar não lista, não inicia, não finaliza nem cancela | must | US-COMVIS-004 | `ApontamentoControllerTest` | 🧪 |
| UC-CVAPT-03 | OS de outra empresa é recusada igual a OS que não existe | must `[T0]` | `CU-CV-04` · US-COMVIS-004 | `ApontamentoControllerTest` | 🧪 |
| UC-CVAPT-04 | Peça de orçamento de outra empresa não entra no apontamento | must `[T0]` | `CU-CV-04` · US-COMVIS-004 | `ApontamentoControllerTest` | 🧪 |
| UC-CVAPT-05 | O serviço também recusa OS de outra empresa | must `[T0]` | `CU-CV-04` · US-COMVIS-004 | `ApontamentoControllerTest` | 🧪 |
| UC-CVAPT-06 | Produção muito acima da OS pergunta antes de gravar | must `[E0]` | `CU-CV-06` · US-COMVIS-004 | `ApontamentoControllerTest` · `cv-ficha-da-os.test.tsx` | ⬜ |
| UC-CV-07 | A calculadora recebe o catálogo do business | must | `CU-CV-09` itens 1-3 | `ContratoTelaOrcamentoTest` | 🧪 verde no CT 100 (2026-09-23) ⏭ PR-skip |
| UC-CV-08 | O rastro de auditoria não carrega PII | must `[reg]` | `CU-CV-08` itens 1-5 | `AuditTrailIntegrityTest` · `LgpdComplianceTest` | 🧪 |
| UC-CV-09 | O substrato nasce com os campos fiscais do CNAE 1813 | should | `CU-CV-10` item 1 | `ContratoTelaOrcamentoTest` | 🧪 |
| UC-CV-10 | O hub abre pra quem tem permissão e renderiza a calculadora | must | `CU-CV-01` itens 1-2 | `ContratoTelaOrcamentoTest` | 🧪 ⏭ PR-skip |
| UC-CV-11 | Salvar o orçamento grava os valores do servidor, atomicamente | should | `CU-CV-05` itens 1-4 | `OrcamentoControllerTest` | 🧪 ⏭ PR-skip |
| UC-CV-12 | O catálogo de partida nasce completo, idempotente e isolado | should | `CU-CV-07` itens 1-3 | `MaterialSeederTest` | 🧪 ⏭ PR-skip |
| UC-CVHIG-01 | Sem sessão e sem business_id, criar falha em vez de gravar empresa 0 | must `[T0]` | ADR 0093 · auditoria 2026-11-05 I-14 | `ComvisHigieneContratoTest` | 🧪 |
| UC-CVHIG-02 | A demo não roda em produção | must | ADR 0093 · auditoria 2026-11-05 I-12 | `ComvisHigieneContratoTest` | 🧪 |
| UC-CVHIG-03 | O health-check diário está agendado só em produção | must | ADR 0093 · auditoria 2026-11-05 I-11 | `ComvisHigieneContratoTest` | 🧪 |
| UC-CVHIG-04 | Dado torto vira aviso em toda rota, nunca erro 500 | must | Avaliação independente 2026-12-24 | `DadoTortoContratoTest` | 🧪 |
| UC-CVHIG-05 | Recusa em português e à vista | must | Percurso da gráfica 2026-12-24 | `DadoTortoContratoTest` | 🧪 |
| UC-CVHIG-06 | A demonstração não entra em empresa protegida | must | Avaliação independente 2026-12-24 | `DemoSeedCommandTest` | 🧪 |
| UC-CVPRC-01 | Peça menor que o mínimo do material é cobrada pelo mínimo | must `[V0]` | `CU-CV-02` · DoD US-COMVIS-001 (mínimo) | `OrcamentoMinimoAcabamentoContratoTest` | 🧪 |
| UC-CVPRC-02 | Acabamento do catálogo entra no total pela base do tipo dele | must `[V0]` `[T0]` | `CU-CV-02` · DoD US-COMVIS-001 (acabamentos) · SPEC §12.1 | `OrcamentoMinimoAcabamentoContratoTest` | 🧪 |
| UC-CVPRC-03 | Perda % do material soma na área cobrada | must `[V0]` | Decisão [W] 2026-10-26 · US-COMVIS-001 | `OrcamentoPerdaEmendaContratoTest` | 🧪 |
| UC-CVPRC-04 | Peça maior que a bobina leva emenda cobrada por metro de solda | must `[V0]` `[T0]` | Decisão [W] 2026-10-26 · US-COMVIS-001 | `OrcamentoPerdaEmendaContratoTest` | 🧪 |
| UC-CVPRC-05 | Desconto maior que o pedido é recusado em todo caminho | must `[V0]` | Avaliação independente 2026-12-24 (P33) | `OsDaCalculadoraContratoTest` | 🧪 |
| UC-CVINST-01 | Agenda equipe e veículo na OS e a agenda da janela lista a instalação | must | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAgendaContratoTest` | 🧪 |
| UC-CVINST-02 | Alguém da equipe ocupado na janela bloqueia, dizendo com quem e quando | must | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAgendaContratoTest` | 🧪 |
| UC-CVINST-03 | O mesmo veículo na janela bloqueia, mesmo escrito de outro jeito | must | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAgendaContratoTest` | 🧪 |
| UC-CVINST-04 | Horário encostado e instalação cancelada não bloqueiam | must | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAgendaContratoTest` | 🧪 |
| UC-CVINST-05 | Equipe de outra empresa é recusada; a agenda da outra empresa nunca conflita | must `[T0]` | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAgendaContratoTest` | 🧪 |
| UC-CVINST-06 | OS de outra empresa devolve 404 | must `[T0]` | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAgendaContratoTest` | 🧪 |
| UC-CVINST-07 | Sem permissão não agenda nem lista | must | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAgendaContratoTest` | 🧪 |
| UC-CVINST-08 | Agendar avisa o cliente por WhatsApp com OS, dia e hora | must `[LGPD]` | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAvisoClienteContratoTest` | 🧪 |
| UC-CVINST-09 | Cliente que recusou WhatsApp, sem celular, sem cliente ou sem canal ativo não é avisado | must `[LGPD]` | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAvisoClienteContratoTest` | 🧪 |
| UC-CVINST-10 | Contato e número de outra empresa nunca entram no aviso | must `[T0]` | US-COMVIS-007 · UC-FLX-21 | `InstalacaoAvisoClienteContratoTest` | 🧪 |
| UC-CVINST-11 | Instalação só conclui com foto antes, foto depois e assinatura; antes disso diz o que falta | must | US-COMVIS-007 · UC-PCV-25 | `InstalacaoComprovanteContratoTest` | 🧪 |
| UC-CVINST-12 | Assinatura só com o aceite do cliente (LGPD), com o nome de quem assinou, e uma vez só | must `[LGPD]` | US-COMVIS-007 · UC-PCV-25 | `InstalacaoComprovanteContratoTest` | 🧪 |
| UC-CVINST-13 | Instalação de outra empresa é não encontrada no comprovante, e nada é gravado nela | must `[T0]` | US-COMVIS-007 · UC-PCV-25 | `InstalacaoComprovanteContratoTest` | 🧪 |
| UC-CVINST-14 | Foto refeita vale a mais nova; concluída não recebe mais nada; sem permissão 403 | must | US-COMVIS-007 · UC-PCV-25 | `InstalacaoComprovanteContratoTest` | 🧪 |
| UC-CVINST-15 | O link assinado do protocolo abre o PDF sem login, sem indexar, e expira no prazo | must `[LGPD]` | US-COMVIS-007 · UC-PCV-25 | `InstalacaoProtocoloPublicoContratoTest` | ✅ |
| UC-CVINST-16 | Link do protocolo adulterado 403; instalação aberta ou de outra empresa 404 | must `[T0]` | US-COMVIS-007 · UC-PCV-25 | `InstalacaoProtocoloPublicoContratoTest` | ✅ |
| UC-CVINST-17 | Concluir manda ao cliente a OS, a hora da conclusão e o link assinado do protocolo | must | US-COMVIS-007 · UC-PCV-25 | `InstalacaoProtocoloAvisoContratoTest` | 🧪 |
| UC-CVINST-18 | Cliente que recusou WhatsApp, sem celular ou OS sem cliente: conclui e não manda nada | must `[LGPD]` | US-COMVIS-007 · UC-PCV-25 | `InstalacaoProtocoloAvisoContratoTest` | 🧪 |
| UC-CVINST-19 | Contato de outra empresa no orçamento não recebe o protocolo | must `[T0]` | US-COMVIS-007 · UC-PCV-25 | `InstalacaoProtocoloAvisoContratoTest` | 🧪 |
| UC-CVTIPO-01 | Cria o tipo de instalação com nome, NR-35 e itens; a lista só traz os da empresa | must | US-COMVIS-007 · UC-PCV-25 | `TipoInstalacaoContratoTest` | 🧪 |
| UC-CVTIPO-02 | Nome vazio ou repetido, item em branco ou repetido e mais de 20 itens são recusados | must | US-COMVIS-007 · UC-PCV-25 | `TipoInstalacaoContratoTest` | 🧪 |
| UC-CVTIPO-03 | Edita os itens e desativa; o desativado continua na lista | must | US-COMVIS-007 · UC-PCV-25 | `TipoInstalacaoContratoTest` | 🧪 |
| UC-CVTIPO-04 | Tipo de outra empresa é não encontrado e não muda | must `[T0]` | US-COMVIS-007 · UC-PCV-25 | `TipoInstalacaoContratoTest` | 🧪 |
| UC-CVTIPO-05 | Grava só quem cuida do catálogo; quem vê OS lê a lista; sem permissão 403 | must | US-COMVIS-007 · UC-PCV-25 | `TipoInstalacaoContratoTest` | 🧪 |
| UC-CVOS-01 | Aprovar cria a OS com os itens e as medidas do orçamento | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoViraOsContratoTest` | 🧪 |
| UC-CVOS-02 | A OS vale o total do orçamento e nenhum valor do orçamento muda | must `[V0]` | US-COMVIS-020 · UC-FLX-01 | `OrcamentoViraOsContratoTest` | 🧪 |
| UC-CVOS-03 | Aprovar de novo não duplica OS, itens nem arquivos | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoViraOsContratoTest` | 🧪 |
| UC-CVOS-04 | Os arquivos do orçamento passam para a OS, só os da empresa | must `[T0]` | US-COMVIS-020 · UC-FLX-01 | `OrcamentoViraOsContratoTest` | 🧪 |
| UC-CVOS-05 | Outra empresa não aprova nem gera OS | must `[T0]` | US-COMVIS-020 · UC-FLX-01 | `OrcamentoViraOsContratoTest` | 🧪 |
| UC-CVOS-06 | Orçamento recusado não vira OS | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoViraOsContratoTest` | 🧪 |
| UC-CVOS-07 | Só quem pode criar orçamento aprova | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoViraOsContratoTest` | 🧪 |
| UC-CVOS-08 | O orçamento aprovado reabre com o número da OS | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoViraOsContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVOS-09 | A OS aprovada nasce com o roteiro padrão e aparece no quadro do PCP | must | US-COMVIS-003 · decisão [W] 2026-10-26 | `OsRoteiroPadraoContratoTest` | 🧪 |
| UC-CVOS-10 | O padrão só aceita roteiro ativo da própria empresa | must `[T0]` | US-COMVIS-003 · decisão [W] 2026-10-26 | `OsRoteiroPadraoContratoTest` | 🧪 |
| UC-CVOS-11 | O hub mostra e troca o roteiro padrão para quem cuida do catálogo | should | US-COMVIS-003 · decisão [W] 2026-10-26 | `tests/js/cv-roteiro-padrao.test.tsx` | 🧪 |
| UC-CVFAT-01 | OS concluída vira uma venda final com o total aceito do orçamento | must `[V0]` | US-COMVIS-008 · BRIEFING B1 · decisão [W] 2026-12-06 | `OsViraVendaContratoTest` | 🧪 |
| UC-CVFAT-02 | Peças e adicionais somam na linha de material, a instalação é a linha de serviço | must `[V0]` | US-COMVIS-008 · BRIEFING B1 · decisão [W] 2026-12-06 | `OsViraVendaContratoTest` | 🧪 |
| UC-CVFAT-03 | Concluir de novo e faturar de novo não criam segunda venda | must | US-COMVIS-008 · BRIEFING B1 · decisão [W] 2026-12-06 | `OsViraVendaContratoTest` | 🧪 |
| UC-CVFAT-04 | Flag desligada: concluir a OS não gera venda | must | US-COMVIS-008 · BRIEFING B1 · decisão [W] 2026-12-06 | `OsViraVendaContratoTest` | 🧪 |
| UC-CVFAT-05 | Outra empresa não fatura a OS, e o produto de outra empresa não serve | must `[T0]` | US-COMVIS-008 · BRIEFING B1 · decisão [W] 2026-12-06 | `OsViraVendaContratoTest` | 🧪 |
| UC-CVFAT-06 | OS não concluída, produto ausente ou com estoque: nada é criado | must | US-COMVIS-008 · BRIEFING B1 · decisão [W] 2026-12-06 | `OsViraVendaContratoTest` | 🧪 |
| UC-CVFAT-07 | Soma que não bate com o total aceito recusa, sem recalcular nada | must `[V0]` | US-COMVIS-008 · BRIEFING B1 · decisão [W] 2026-12-06 | `OsViraVendaContratoTest` | 🧪 |
| UC-CVFAT-08 | A mesma OS faturada em três telas juntas vira uma venda só | must `[V0]` | US-COMVIS-008 | `FaturaPorEntregaAoMesmoTempoTest` | 🧪 |
| UC-CVFAT-09 | Entrega e OS inteira faturadas juntas somam o total aceito | must `[V0]` | US-COMVIS-008 | `FaturaPorEntregaAoMesmoTempoTest` | 🧪 |
| UC-CVFAT-10 | O contador muda no meio do faturamento e sai uma venda só | must `[V0]` | US-COMVIS-008 | `FaturaPorEntregaAoMesmoTempoTest` | 🧪 |
| UC-CVFATP-01 | Preparar o faturamento cria os dois produtos sem estoque, sem preço, NCM/CFOP vazios e natureza pendente | must | US-COMVIS-008 · D-NATUREZA [W] 2026-10-06 · BRIEFING "Antes de ligar o faturamento" | `PrepararFaturamentoContratoTest` | 🧪 |
| UC-CVFATP-02 | Rodar de novo não duplica nem altera; a outra empresa não recebe nada | must `[T0]` | US-COMVIS-008 · ADR 0093 | `PrepararFaturamentoContratoTest` | 🧪 |
| UC-CVFATP-03 | Produto existente que controla estoque é apontado e não é mexido; empresa inválida falha | must | US-COMVIS-008 · OsViraVenda (recusa produto com estoque) | `PrepararFaturamentoContratoTest` | 🧪 |
| UC-CVPRZ-01 | O orçamento grava o prazo prometido, reabre com ele, e o total não muda | must `[V0]` | CR-EXT-08 · US-COMVIS-003 | `PrazoPrometidoContratoTest` · `tests/js/cv-prazo.test.tsx` | 🧪 |
| UC-CVPRZ-02 | Aprovar o orçamento passa o prazo prometido para a OS | must | CR-EXT-08 · US-COMVIS-003 · US-COMVIS-020 | `PrazoPrometidoContratoTest` · `CasosReaisExtremeTest` | 🧪 |
| UC-CVPOS-01 | Custo orçado, custo real e as duas margens da OS saem da conta feita à mão | must `[V0]` | US-COMVIS-005 | `OsPosCalculoContratoTest` | 🧪 run 40495854452 |
| UC-CVPOS-02 | Trecho aberto não entra; etapa sem m² conta a hora e não o material | must `[V0]` | US-COMVIS-005 | `OsPosCalculoContratoTest` | 🧪 run 40495854452 |
| UC-CVPOS-03 | Peça sem custo deixa o orçado vazio; nenhuma com custo deixa o real vazio | must | US-COMVIS-005 | `OsPosCalculoContratoTest` | 🧪 run 40495854452 |
| UC-CVPOS-04 | OS, hora e m² de outra empresa nunca entram | must `[T0]` | US-COMVIS-005 | `OsPosCalculoContratoTest` | 🧪 run 40495854452 |
| UC-CVPOS-05 | Flag desligada é 404; sem quem vê custo é 403 | must | US-COMVIS-005 | `OsPosCalculoContratoTest` | 🧪 run 40495854452 |
| UC-CVEMP-01 | Cliente de outra empresa, ou que não é cliente, é recusado ao salvar e ao regravar | must `[T0]` | ADR 0093 · auditoria 2026-11-05 S6/I-08 | `OrcamentoEmpresaContratoTest` | 🧪 |
| UC-CVEMP-02 | Vendedor de outra empresa é recusado | must `[T0]` | ADR 0093 · auditoria 2026-11-05 S6/I-08 | `OrcamentoEmpresaContratoTest` | 🧪 |
| UC-CVEMP-03 | Calcular exige permissão do módulo | must | ADR 0093 · auditoria 2026-11-05 S9 | `OrcamentoEmpresaContratoTest` | 🧪 |
| UC-CVEMP-04 | Aprovar não autoriza quem não está logado | must | ADR 0093 · auditoria 2026-11-05 S11 | `OrcamentoEmpresaContratoTest` | 🧪 |
| UC-CVMRG-01 | Cada peça e o orçamento mostram custo e margem | must `[V0]` | US-COMVIS-022 · UC-FLX-03 | `OrcamentoMargemContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVMRG-02 | Preço, subtotal e total são os mesmos com e sem margem | must `[V0]` | US-COMVIS-022 · UC-FLX-03 | `OrcamentoMargemContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVMRG-03 | Peça sem custo fica sem margem; o orçamento diz quantas têm | must | US-COMVIS-022 · UC-FLX-03 | `OrcamentoMargemContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVMRG-04 | Custo de material de outra empresa nunca entra | must `[T0]` | US-COMVIS-022 · UC-FLX-03 | `OrcamentoMargemContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVMRG-05 | Só quem gerencia materiais vê custo e margem | must | US-COMVIS-022 · UC-FLX-03 | `OrcamentoMargemContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVMRG-06 | O custo mostrado é o que o orçamento grava | must `[V0]` | US-COMVIS-022 · UC-FLX-03 | `OrcamentoMargemContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVMRG-07 | O custo soma a perda do material, com a função ligada | must `[V0]` | US-COMVIS-022 · UC-FLX-03 | `OrcamentoMargemContratoTest` | 🧪 |
| UC-CVACE-04 | Editar fecha o link aberto; o cliente não aceita a versão antiga | must `[V0]` `[T0]` | US-COMVIS-023 · auditoria 2026-11-05 S7 | `OrcamentoAceiteRetratoContratoTest` · `tests/js/cv-aceite-link.test.tsx` | 🧪 |
| UC-CVARQ-01 | Anexar grava o arquivo no orçamento e aprovar o leva para a OS | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoArquivosContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVARQ-02 | Formato que a gráfica não usa é recusado | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoArquivosContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVARQ-03 | Depois de virar OS o orçamento não recebe nem perde arquivo | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoArquivosContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVARQ-04 | Outra empresa não anexa nem remove | must `[T0]` | US-COMVIS-020 · UC-FLX-01 | `OrcamentoArquivosContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVARQ-05 | Sem permissão de criar não anexa nem remove | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoArquivosContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVARQ-06 | Remover tira o arquivo e ele não vai para a OS | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoArquivosContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVARQ-07 | SVG é recusado, porque executa script na origem do sistema | must | US-COMVIS-020 · UC-FLX-01 | `OrcamentoArquivosContratoTest` | 🧪 |
| UC-CVSAL-01 | Salvar grava os valores do servidor, não os da tela | must `[V0]` | US-COMVIS-021 | `OrcamentoSalvarReabrirContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVSAL-02 | Reabrir devolve as peças e os ajustes, e aparece na lista | must | US-COMVIS-021 | `OrcamentoSalvarReabrirContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVSAL-03 | Regravar o reaberto mantém o número e troca as peças | must `[V0]` | US-COMVIS-021 | `OrcamentoSalvarReabrirContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVSAL-04 | Orçamento que virou OS ou foi recusado não regrava | must | US-COMVIS-021 | `OrcamentoSalvarReabrirContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVSAL-05 | Outra empresa não reabre, não lista nem regrava | must `[T0]` | US-COMVIS-021 | `OrcamentoSalvarReabrirContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVSAL-06 | Sem permissão de criar não salva nem regrava | must | US-COMVIS-021 | `OrcamentoSalvarReabrirContratoTest` | 🧪 verde no CT 100 (2026-10-21) |
| UC-CVPAC-01 | Empresa sem o pacote recebe 403 no hub, na agenda e na API, inclusive o admin | must | Camada 1 do pacote · auditoria 2026-11-05 I-04/S8 | `PacoteRotasContratoTest` | 🧪 |
| UC-CVPAC-02 | Empresa com o pacote segue usando e a permissão continua valendo | must | Camada 1 do pacote · auditoria 2026-11-05 I-04/S8 | `PacoteRotasContratoTest` | 🧪 |
| UC-CVPAC-03 | O link público do cliente não depende do pacote; toda rota operacional carrega o gate | must | Camada 1 do pacote · auditoria 2026-11-05 I-04/S8 | `PacoteRotasContratoTest` | 🧪 |
| UC-CVACB-01 | Escolher o acabamento do catálogo em cada peça; vai id e base, o preço vem do servidor | must `[T0]` | BRIEFING I2 · US-COMVIS-001 | `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx` | 🧪 |
| UC-CVACB-02 | Instalação, entrega e outros acréscimos têm campo próprio | must | BRIEFING I2 · US-COMVIS-001 | `tests/js/cv-acabamentos-orcamento.test.tsx` | 🧪 |
| UC-CVACB-03 | Reabrir e salvar de novo mantém acabamentos, instalação e entrega | must `[V0]` | BRIEFING I2 · US-COMVIS-021 | `tests/js/cv-acabamentos-orcamento.test.tsx` | 🧪 |
| UC-CVACB-04 | O cliente vê os acabamentos de cada peça e as linhas fecham o total | must `[V0]` `[T0]` | BRIEFING I2 · US-COMVIS-023 | `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx` | 🧪 |
| UC-CVACB-05 | Depois de conferir, a peça mostra a área cobrada e a emenda do servidor | should | US-COMVIS-001 | `tests/js/cv-acabamentos-orcamento.test.tsx` | 🧪 |
| UC-CVPDF-01 | O orçamento salvo sai em PDF; de outra empresa 404; sem permissão 403 | must `[T0]` | BRIEFING I3 · SDD §5.4.2 | `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx` | 🧪 |
| UC-CVPDF-02 | O cliente baixa o mesmo PDF pelo link, sem login e sem indexar | must | BRIEFING I3 · US-COMVIS-023 | `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx` | 🧪 |
| UC-CVNUM-01 | O número do orçamento sai em sequência, sem colisão entre dois vendedores | must | SDD §5.4.3 · D-2 | `OrcamentoPdfAcabamentosContratoTest` | 🧪 |

> 🧪 **Nenhum status aqui é afirmação de verde.** O PR que criou este arquivo não executou teste algum (CT 100/CI —
> [ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)). "Vermelho
> esperado" é **predição declarada**, derivada de leitura de código com varredura contada; o
> veredito vem da lane ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-15).

## Revalidação 2026-09-25 (G-6 — a tela mudou depois do `last_run` 2026-09-23)

**O que mudou no `Index.tsx`:** #7854 (header canon + R2/R3/R6) e #7868 (R4 — a **prévia**
client-side passou a arredondar área a 3 e subtotal a 2 **por item**, `HALF_UP`, e o total ficou
**sem clamp** em zero, com aviso quando negativo). As duas são só apresentação; nenhuma toca
servidor, rota ou permissão.

**Contrato conferido contra o #7868:** UC-CV-01 continua descrevendo a tela — o total oficial
segue sendo o do servidor e a fórmula escrita aqui (`round` por item, `HALF_UP`, total sem piso)
é exatamente a que a prévia passou a espelhar; antes do #7868 a prévia é que divergia do caso.
UC-CV-02 (422) e UC-CV-03 (origem do preço) vivem no servidor e não foram tocados.

**Execução (MySQL real), resultado por UC — ✅ só com prova no manifesto G-7, que não tem UC-CV:**

| UC | Teste medido | Resultado |
|----|-------------|-----------|
| UC-CV-01 · 02 · 03 · 04 | `OrcamentoCalculatorTest` (CT 100) | 9/9 passed — cenários 1-7b |
| UC-CV-02 · 05 · 11 | `OrcamentoControllerTest` (CT 100) | 3/4 — **1 falha**: `POST /calcular` asserta `toBe(270.0)` e recebe o inteiro `270` (tipo JSON, não valor); código servidor sem mudança desde 2026-08-12 — não medido se já falhava antes; fora deste escopo |
| UC-CV-04 · 12 | `MaterialSeederTest` (CT 100) | 4/4 passed |
| UC-CV-05 | `MultiTenantTest` · `Tier0GuardTest` (CT 100 **e** run 36124963011) | todos passed |
| UC-CV-06 | `ApontamentoTrackerTest` · `ApontamentoControllerTest` (CT 100) | 5/8 · 0/4 — **não é veredito**: o `MultiTenantTest` deixa um apontamento aberto do operador 1 no banco persistente e o número da OS de teste colide em `varchar(20)` (`uq_comvis_os_business_numero`); poluição de ordem, não o contrato |
| UC-CV-07 · 10 | `ContratoTelaOrcamentoTest` (CT 100) | **não medido**: 500 por `ViteManifestNotFoundException` no worktree de teste (sem build do front); vale o verde datado de 2026-09-23 |
| UC-CV-08 | `AuditTrailIntegrityTest` · `LgpdComplianceTest` (CT 100) | 8/8 · 8/8 passed |
| UC-CV-09 | `ContratoTelaOrcamentoTest` (CT 100) | passed |
| UC-CVAUT-08 | A IA lê o pedido do cliente | 🧪 |

Por isso os status seguem 🧪: nenhum UC tem entrada no manifesto `scripts/casos-test-results.json`,
e marcar ✅ sem ela é `status:unverified` (G-7).

---

## UC-CV-01 · O total oficial é o do servidor, não o da tela · `must` `[V0]`

- **Persona:** Larissa-equivalente, no balcão — ela vê um número na tela e promete esse preço ao cliente.
- **Aceite:** Dado um orçamento montado na calculadora · Quando ela clica "Conferir no servidor" ·
  Então o total exibido como oficial é o **recalculado no backend**
  (`area = round(l × a × qtd, 3)` · `subtotal = round(area × preço, 2)` ·
  `total = round(subtotal − desconto + extras + instalação + entrega, 2)`, tudo `HALF_UP`),
  e qualquer `area_m2`/`subtotal`/`total` vindo do cliente é **descartado**.
- **Na tela:** desde 2026-12-25 o botão se chama "Conferir". A regra é a mesma; a palavra no Aceite espera a autorização do [W].
- **Dupla-confirmação `[V0]`:** o cenário canônico (banner 3 m × 1,5 m, 1 peça) fecha em `area = 4,5`
  e o total confere por **dois caminhos independentes** — recomputo à mão da fórmula **e** soma das
  linhas devolvida pelo Service.
- **Teste:** [`OrcamentoCalculatorTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoCalculatorTest.php)
  — cenários 1, 2, 4 e 5 (banner, vinil com qtd, desconto absoluto, múltiplos itens).
- **Contrato:** `CU-CV-02` do SDD · DoD da `US-COMVIS-001` no [SPEC](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md) ·
  anti-padrão nº 11 do SPEC §10 (*"cálculo m² em frontend sem servidor validar"*).
- **Regressão que defende:** a tela espelha a fórmula em JS pra dar feedback instantâneo. Espelho
  desatualiza. Se alguém "otimizar" mandando o total do cliente pro `store`, o preço vira o que o
  navegador disser — e é exatamente a classe do incidente `num_uf` ×100 de 2026-06-05
  ([REGRA MESTRE valor/estoque](../../../../memory/proibicoes.md)).
- **Status: 🧪** — o teste existe e cita o UC; veredito pendente da lane `Pest ComunicacaoVisual` (advisory).

---

## UC-CV-02 · Medida inválida vira 422 em PT-BR, nunca total silencioso · `must` `[V0]`

- **Persona:** Larissa-equivalente — digitar `0` na altura sem querer não pode virar orçamento de graça.
- **Aceite:** Dado um payload com largura ≤ 0, altura ≤ 0, quantidade < 1 ou zero itens · Quando o
  servidor calcula · Então responde **422** com mensagem em português dizendo qual campo e qual peça —
  **nunca** 200 com total zerado ou negativo.
- **Teste:** [`OrcamentoCalculatorTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoCalculatorTest.php)
  — cenários 6, 6b e 7 (throw em largura ≤ 0, altura ≤ 0, e sem preço resolvível) ·
  [`OrcamentoControllerTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoControllerTest.php)
  (a tradução do throw em 422).
- **Contrato:** `CU-CV-02` item 5 do SDD · `validarPayload` (`gt:0`, `min:1`, `itens min:1`).
- **Regressão que defende:** a validação vive em **dois lugares** — a Form validation do Controller
  **e** o Service (que revalida por segurança). Afrouxar um dos dois sem o outro abre o caminho pra
  um total calculado sobre dimensão inválida.
- **Status: 🧪** — veredito pendente da lane.

---

## UC-CV-03 · O preço/m² tem origem única e explícita · `must` `[V0]`

- **Persona:** Larissa-equivalente — ela precisa saber se o preço que apareceu veio da tabela dela
  ou do que ela digitou; "apareceu sozinho" é o pior dos mundos.
- **Aceite:** Dado um item de orçamento · Quando o servidor resolve o preço · Então a ordem é dura e
  única: **(1)** preço digitado pelo operador vence · **(2)** senão, `Material.preco_venda_m2` do
  próprio business · **(3)** senão, **erro**. Preço digitado `≤ 0` ⇒ erro; material com
  `preco_venda_m2 ≤ 0` ⇒ erro nomeando o material. **Nenhum caminho produz preço implícito.**
- **Teste:** [`OrcamentoCalculatorTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoCalculatorTest.php)
  — cenário 3 (resolve do catálogo sem override) e cenário 7 (throw sem `material_id` e sem preço).
- **Contrato:** `CU-CV-03` do SDD · `OrcamentoCalculator::resolverPreco`.
- **Regressão que defende:** um `?? 0` em qualquer ponto dessa cadeia transforma "não sei o preço"
  em "de graça" — o mesmo defeito de `0` ambíguo já catalogado no ecossistema de preço do Produto
  ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-15).
- **Status: 🧪** — veredito pendente da lane.

---

## UC-CV-04 · Material de outro business não precifica nada · `must` `[T0]`

- **Persona:** Wagner / WR2 SC (biz=1) — duas gráficas concorrentes no mesmo servidor não podem
  precificar com a tabela uma da outra. Tabela de preço **é** segredo comercial.
- **Aceite:** Dado um material do business 99 · Quando um item do business 1 informa aquele
  `material_id` sem preço digitado · Então o cálculo **falha** com *"não encontrado ou não pertence
  a este business"* — a mensagem **não confirma** que o material existe. E, como controle positivo,
  o material **do próprio** business resolve o preço normalmente.
- **Teste:** [`OrcamentoCalculatorTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoCalculatorTest.php)
  — cenário 7b (*"throw quando material_id não existe no business"*) ·
  [`MaterialSeederTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/MaterialSeederTest.php)
  (*"`Material::find()` via global scope não retorna rows de outro business"*).
- **Contrato:** `CU-CV-03` item 4 + `CU-CV-04` do SDD ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** o isolamento aqui é **implícito** — vem do global scope do `Material`,
  não de um `where` no Service. Quem ler o `resolverPreco` isolado não vê filtro de business nenhum;
  um `withoutGlobalScopes()` "pra debugar" vaza tabela de preço entre tenants sem erro visível.
- **Status: 🧪 ⏭ PR-skip** — o teste existe e cita o UC, mas o `MaterialSeederTest` pula em SQLite;
  o veredito real vem da full-suite noturna (MySQL).

---

## UC-CV-05 · Orçamento, OS e apontamento de outro business não aparecem · `must` `[T0]`

- **Persona:** Wagner / WR2 SC (biz=1) — vale para **as 10 entidades** do módulo, não só as 3 do fluxo.
- **Aceite:** Dado dados nas empresas de teste 98 e 99 · Quando a sessão é de uma delas · Então:
  (a) `Material`, `Orcamento`, `OrcamentoItem` e `Os` da outra **não** aparecem — e os dela aparecem
  (controle positivo); (b) as 5 entidades do PCP (`Substrato`, `Acabamento`, `InstalacaoCatalogo`,
  `OrdemProducao`, `Instalacao`) idem; (c) `GET /…/api/orcamentos/{id}` de outro business ⇒ **404**,
  não 403 (403 confirmaria a existência); (d) `GET /…/api/apontamentos/em-andamento` de outra
  sessão ⇒ vazio; (e) criar sem informar `business_id` usa o da **sessão**, não vaza pro errado.
- **Teste:** [`MultiTenantTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/MultiTenantTest.php)
  (4 entidades × par negativo/positivo) ·
  [`Tier0GuardTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/Tier0GuardTest.php)
  (as 5 do PCP + o `creating` que auto-popula) ·
  [`OrcamentoControllerTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoControllerTest.php)
  (o 404 cross-tenant) ·
  [`ApontamentoControllerTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/ApontamentoControllerTest.php)
  (o `em-andamento` vazio).
- **Contrato:** `CU-CV-04` do SDD ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) (Tier 0 IRREVOGÁVEL) ·
  [ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) (tenant 98 contra 99, nunca a 4).
- **Regressão que defende:** 10 Entities, 10 global scopes. Entidade nova nascendo sem o scope é
  o vetor mais banal de vazamento cross-tenant, e o módulo tem **5 entidades sem consumidor**
  ([SDD §5.4.5](../../../../memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md))
  — justamente as que ninguém exercita clicando.
- **Status: 🧪 ⏭ PR-skip** — ⚠️ **este é o caso mais importante do módulo e é o que a lane do PR
  menos executa**: `MultiTenantTest`, `Tier0GuardTest` e `OrcamentoControllerTest` pulam **inteiros**
  em SQLite. Registrado como dívida **D-7** no SDD §9.

---

## UC-CV-06 · Um operador nunca tem dois spools abertos; drift vem do servidor · `must`

- **Persona:** operador de plotter, celular na mão ao lado da máquina.
- **Aceite:** Dado um operador com um apontamento em andamento · Quando tenta iniciar outro ·
  Então recebe erro **nomeando o apontamento aberto**. E, ao finalizar: `duracao_segundos` e
  `drift_percent = round(((produzido − orçado) / orçado) × 100, 2)` são calculados **no servidor**;
  com `m2_orcado ≤ 0` o drift é **null**, nunca divisão por zero. Finalizar duas vezes ⇒ erro.
  Cancelar zera `m2_produzido` e prefixa `[CANCELADO]` — **não apaga** o registro.
- **Teste:** [`ApontamentoTrackerTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/ApontamentoTrackerTest.php)
  (8 casos: duração, drift, drift null, cancelar, spool duplicado, dupla finalização) ·
  [`ApontamentoControllerTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/ApontamentoControllerTest.php).
- **Contrato:** `CU-CV-06` do SDD · DoD da `US-COMVIS-004` no SPEC ·
  `retention.php` (apontamento é **append-only**, sem `SoftDeletes`).
- **Regressão que defende:** o drift é o insumo do pós-cálculo (`US-COMVIS-005`) — é ele que vai
  dizer se a OS deu margem. Calcular no cliente, ou deixar um segundo spool aberto, corrompe o
  custo real de todas as OS daquele operador. E o append-only do apontamento é exigência legal de
  registro produtivo: ganhar `SoftDeletes` "por consistência" é regressão de compliance.
- **Status: 🧪 ⏭ PR-skip** (parte HTTP) — o `ApontamentoTrackerTest` roda parcialmente; o Controller pula.

---

## UC-CV-07 · A calculadora recebe o catálogo do business · `must`

- **Persona:** Larissa-equivalente — o valor prometido pela tela é *"escolhe o material, o preço
  preenche sozinho"*. Hoje ela digita o preço/m² de cabeça, em **toda** peça.
- **Aceite:** Dado um business com materiais cadastrados · Quando a operadora abre
  `/comunicacao-visual` · Então o **nome** desses materiais chega à página, ela escolhe um e o
  preço/m² é preenchido a partir do catálogo. Controle Tier 0 no mesmo caso: material de **outro**
  business **nunca** aparece no payload.
- **Teste:** [`ContratoTelaOrcamentoTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/ContratoTelaOrcamentoTest.php)
  — *"a página do hub entrega o catálogo de materiais do business à calculadora"* + o controle-negativo
  cross-tenant. Ambos com **pré-condição anti-vácuo** (`assertOk()` antes de olhar as props: sem 200
  o teste teria medido o gate de permissão, não o contrato).
- **Contrato:** `CU-CV-09` do SDD §6 · DoD da `US-COMVIS-002` (*"alimentar US-COMVIS-001 sem
  hard-code"*) · [`BRIEFING.md`](../../../../memory/requisitos/ComunicacaoVisual/BRIEFING.md)
  (*"seletor de material puxa o catálogo do business"*) · o próprio docblock do `Index.tsx`.
- **Regressão que defende:** três documentos **e** o código do componente prometem o seletor de
  material; a única rota que renderiza a página passa **só `bizName`**
  ([SDD §5.4.1](../../../../memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md),
  varredura contada). O `MaterialSeeder` semeia 5 materiais que a tela nunca vê. Sem este caso, a
  promessa segue escrita em 3 lugares e falsa em produção.
- ⚠️ **Duas correções são válidas** — passar a prop na closure da rota **ou** a tela buscar o
  catálogo por fetch. Por isso o assert é **comportamental** (o nome do material chega ao payload),
  não acoplado ao nome da prop: assert por chave literal reprovaria arbitrariamente uma das duas.
- **Status: 🧪 verde no CT 100 ⏭ PR-skip** — medido em 2026-09-23 no PR que passou o catálogo na
  rota: `3 passed (10 assertions)` num worktree isolado no `oimpresso-staging` (MySQL real), e o
  mutante (rota de volta à versão do `main`) derruba **só** o caso positivo, com a mensagem do
  contrato. Não é ✅: a lane do PR roda SQLite e pula; o veredito que conta é o da full-suite noturna.
  Até 2026-09-23 este caso era **vermelho esperado** (a rota passava só `bizName`).

---

## UC-CV-08 · O rastro de auditoria não carrega PII · `must` `[reg]`

- **Persona:** Eliana [E] (jurídico/LGPD) — o log de atividade é o que sobra depois que o dado
  operacional é anonimizado; se o PII estiver **nele**, o `right_to_be_forgotten` não cumpre nada.
- **Aceite:** Dado que orçamento, OS e apontamento mudam de estado · Quando a mudança é registrada ·
  Então a whitelist `logOnly` **exclui** `contato_id` (referência a PII) e `observacoes` (texto livre)
  no `Orcamento`, e `observacoes`/`operador_id` no `Apontamento`; **inclui** o que é de negócio
  (status, totais, datas); `logOnlyDirty` + `dontSubmitEmptyLogs` estão ativos; e `observacoes` passa
  por `PiiRedactor` **antes** de qualquer span OTel do `OrcamentoCalculator`.
- **Teste:** [`AuditTrailIntegrityTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/AuditTrailIntegrityTest.php)
  (8 casos, reflection-only) ·
  [`LgpdComplianceTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/LgpdComplianceTest.php)
  (retenção, append-only, janela de telemetria).
- **Contrato:** `CU-CV-08` do SDD ·
  [`PII-LGPD.md`](../../../../memory/requisitos/ComunicacaoVisual/PII-LGPD.md) ·
  `Config/retention.php` · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) §PII.
- **Regressão que defende:** `logOnly` é uma lista de strings. Adicionar `observacoes` "pra ficar
  mais fácil de depurar" põe texto livre de vendedor — onde nome e telefone de cliente aparecem —
  numa tabela que nenhuma rotina de anonimização varre.
- **Status: 🧪** — roda no PR (reflection, sem DB); veredito pendente da lane.

---

## UC-CV-09 · O substrato nasce com os campos fiscais do CNAE 1813 · `should`

- **Persona:** dono de gráfica em onboarding — ele não tem contador de plantão pra classificar 80 itens.
- **Aceite:** Dado o schema de substratos · Quando um substrato é cadastrado · Então ele carrega
  `ncm`, `cfop_padrao` e `csosn_padrao`, de modo que a emissão de NFC-e/NFe de impresso publicitário
  não dependa de configuração item a item.
- **Teste:** [`ContratoTelaOrcamentoTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/ContratoTelaOrcamentoTest.php)
  — *"o schema de substratos carrega ncm, cfop_padrao e csosn_padrao"*.
- **Classe do teste — declarada:** **guard estrutural** (lê o fonte da migration, não exercita
  runtime). Aqui o nome da coluna **é** o contrato — `ncm`/`cfop_padrao`/`csosn_padrao` são campos
  definidos por SEFAZ/CONFAZ, não chaves arbitrárias de payload — então isto não é o
  "assert acoplado à chave literal" que a [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md) bane.
- **Contrato:** `CU-CV-10` item 1 do SDD · DoD da `US-COMVIS-006` no SPEC.
- **Regressão que defende:** as 5 tabelas `cv_*` **não têm consumidor** — nenhuma tela, nenhum
  controller. Schema órfão é o que mais some num refactor de migration, porque nada quebra visivelmente.
- **Status: 🧪** — roda no PR (source-scoped); veredito pendente da lane.

---

## UC-CV-10 · O hub abre pra quem tem permissão e renderiza a calculadora · `must`

- **Persona:** Larissa-equivalente — se a rota devolve 403 ou renderiza outro componente, todos os
  outros casos desta tela viram medição de nada.
- **Aceite:** Dado um usuário do business com `comvis.orcamento.view` · Quando pede
  `GET /comunicacao-visual` · Então recebe **200** e o componente Inertia renderizado é
  **`ComunicacaoVisual/Index`** — não uma Blade, não um redirect.
- **Teste:** [`ContratoTelaOrcamentoTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/ContratoTelaOrcamentoTest.php)
  — o `assertOk()` + a checagem de `component` que servem de **pré-condição anti-vácuo** dos
  casos UC-CV-07: sem eles, um 403 faria o teste "passar" sem ter medido contrato nenhum
  ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-24).
- **Contrato:** `CU-CV-01` itens 1-2 do SDD · o gate de permissão do `Routes/web.php`
  (`superadmin ∥ comvis.orcamento.view ∥ comvis.os.view`).
- **Regressão que defende:** o gate está numa **closure de rota**, não num FormRequest nem numa
  policy — é o tipo de código que ninguém revisa e que some num refactor de rotas. E o módulo já
  teve o incidente inverso: em 2026-05-26 o dropdown legado do `DataController` apontava pra URLs
  `/comunicacao-visual/admin/*` inexistentes (404), removido justamente por isso.
- **Status: 🧪 ⏭ PR-skip** — o caso vive no arquivo que pula em SQLite; veredito da full-suite noturna.

---

## UC-CV-11 · Salvar o orçamento grava os valores do servidor, atomicamente · `should`

- **Persona:** Larissa-equivalente (quando a Sprint 2 ligar o botão) — o orçamento salvo tem que
  ser exatamente o que ela mostrou ao cliente.
- **Aceite:** Dado um orçamento válido · Quando `POST /…/api/orcamentos` é chamado · Então responde
  **201** com cabeçalho **e** itens; `area_m2`, `preco_unitario_m2` e `subtotal` gravados são a
  **saída do Service**, nunca números vindos do cliente; cabeçalho e itens são gravados na mesma
  transação (não existe orçamento sem linha); e o `numero` segue `ORC-{ano}-{5 dígitos}`, sequencial
  **por business e por ano-civil**.
- **Teste:** [`OrcamentoControllerTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoControllerTest.php)
  — *"POST /orcamentos persiste no DB e retorna 201 com Orcamento + itens"* e
  *"GET /orcamentos/{id} retorna Orcamento com itens"*.
- **Contrato:** `CU-CV-05` itens 1-4 do SDD · `OrcamentoController@store`/`@gerarNumero`.
- **Regressão que defende:** o `store` **não tem consumidor de UI** hoje (SDD §5.4.2) — código sem
  usuário é código que apodrece sem ninguém perceber. Quando a Sprint 2 ligar o botão "salvar",
  este caso é a única coisa entre a tela e um orçamento gravado com o total do navegador.
- ⚠️ A corrida de numeração concorrente (`CU-CV-05` item 5) **não** está coberta — é `[BACKLOG]`, SDD §9 D-2.
- **Status: 🧪 ⏭ PR-skip** — arquivo pula em SQLite; veredito da full-suite noturna.

---

## UC-CV-12 · O catálogo de partida nasce completo, idempotente e isolado · `should`

- **Persona:** dono de gráfica no primeiro dia — ele não vai cadastrar lona, vinil e ACM na mão
  antes de fazer o primeiro orçamento.
- **Aceite:** Dado um business novo do vertical · Quando o `MaterialSeeder` roda · Então existem
  **5** materiais com preço/m²; rodar de novo continua em **5** (idempotente); e `run(98)` e `run(99)`
  produzem catálogos que não se enxergam.
- **Teste:** [`MaterialSeederTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/MaterialSeederTest.php)
  — os 4 casos (contagem, idempotência, isolamento por business, global scope no `find`).
- **Contrato:** `CU-CV-07` itens 1-3 do SDD · DoD da `US-COMVIS-002` no SPEC.
- **Regressão que defende:** seeder não-idempotente é o vetor clássico de duplicar catálogo a cada
  deploy — e catálogo duplicado com preços diferentes é ambiguidade de **valor** entrando pela porta
  dos fundos. O isolamento por business no seeder é o mesmo Tier 0 do UC-CV-04, na hora do onboarding.
- ⚠️ Este caso prova que o catálogo **existe no banco**, não que a operadora o vê — quem prova a
  tela é o UC-CV-07 (até 2026-09-23 a rota não entregava o catálogo; SDD §5.4.1).
- **Status: 🧪 ⏭ PR-skip** — arquivo pula em SQLite; veredito da full-suite noturna.

---

## UC-CVHIG-01 · Criar sem empresa falha · `must` `[T0]`

**Dado** um processo sem sessão (fila, comando, app por token) **Quando** cria orçamento, material ou outra
entidade do módulo sem `business_id` **Então** a criação falha com erro, e nenhuma linha com empresa 0 é
gravada. Com o `business_id` explícito, grava na empresa certa.

Status: 🧪

## UC-CVHIG-02 · A demo não roda em produção · `must`

**Dado** o ambiente de produção **Quando** alguém roda `comvis:demo-seed` **Então** o comando para com
erro e não grava nada: em produção toda empresa é real.

Status: 🧪

## UC-CVHIG-03 · O health-check diário está agendado · `should`

**Dado** o agendador **Então** `comvis:health --notify` roda todo dia às 06:40, só em produção, sem sobrepor
uma execução à outra.

Status: 🧪

## UC-CVHIG-04 · Dado torto vira aviso em toda rota, nunca erro 500 · `must`

**Quando** uma lista chega no lugar de uma data ou de um texto **Então** a API da gráfica responde com aviso. O teste percorre as rotas registradas, então rota nova entra sozinha.
Teste: `DadoTortoContratoTest`.

Status: 🧪

## UC-CVHIG-05 · Recusa em português e à vista · `must`

**Dado** o sistema sendo publicado **Quando** gravo qualquer coisa **Então** leio "O sistema está sendo atualizado. Espere um minuto e tente de novo", e o digitado continua na tela. Toda recusa acompanha a rolagem: quem clicou no fim de uma tela comprida vê o motivo sem subir.
Teste: `DadoTortoContratoTest` · `tests/js/cv-instalacao.test.tsx`.

Status: 🧪

## UC-CVHIG-06 · A demonstração não entra em empresa protegida · `must`

**Dado** uma empresa protegida **Quando** rodo `comvis:demo-seed` nela, para criar ou para limpar **Então** é recusado e nada muda.
Teste: `RevisaoDeVendasTest` e `DemoSeedCommandTest`.

Status: 🧪

## UC-CVPRC-01 · Peça menor que o mínimo do material é cobrada pelo mínimo · `must` `[V0]`

- **Persona:** vendedor de gráfica orçando plaquinha de 30 × 40 cm — a gráfica não corta, imprime e
  acaba uma peça por menos que o mínimo dela.
- **Aceite:** Dado um material com mínimo de 0,5 m² por peça · Quando o item tem peças menores · Então
  cada peça é cobrada como 0,5 m² (`area_cobrada_m2`), a área física (`area_m2`, base do custo) não
  muda, e peça maior que o mínimo segue pela própria área. Material sem mínimo, ou de outra empresa,
  não aplica mínimo nenhum: o orçamento sai com os mesmos números de antes.
- **Teste:** [`OrcamentoMinimoAcabamentoContratoTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoMinimoAcabamentoContratoTest.php)
  — cada valor é conta à mão, refeita por um segundo caminho sem banco.
- **Contrato:** DoD da `US-COMVIS-001` no SPEC (*"mínimo cobrado configurável (`material.minimo_m2`)"*)
  · `CU-CV-02` do SDD (o servidor é a fonte do valor) · SDD §5.4.6 / D-8.
- **Status: 🧪** — verde no CT 100 em 2026-10-26 (cópia isolada do branch); veredito da lane pendente.

---

## UC-CVPRC-02 · Acabamento do catálogo entra no total pela base do tipo dele · `must` `[V0]` `[T0]`

- **Persona:** vendedor que soma bainha, ilhós, laminação e arte num banner sem abrir planilha.
- **Aceite:** Dado acabamentos cadastrados da empresa · Quando o item os escolhe · Então cada um vale
  base × preço, com a base pelo tipo (SPEC §12.1): `m_linear` = metros informados ou o perímetro da
  peça × quantidade; `m2` = área física; `unitario` = quantidade informada ou nº de peças; `fixo` = 1.
  A soma vai para `acabamentos` e entra no total; o subtotal do material não muda. Acabamento de outra
  empresa, inativo ou sem empresa conhecida é recusado. Gravar guarda o acabamento e o preço do dia.
- **Teste:** [`OrcamentoMinimoAcabamentoContratoTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoMinimoAcabamentoContratoTest.php)
- **Contrato:** DoD da `US-COMVIS-001` (*"acabamentos[]"*, *"extras = sum(acabamentos.preco)"*) ·
  SPEC §12.1 (`cv_acabamentos.tipo`) · `CU-CV-02` do SDD.
- **Status: 🧪** — verde no CT 100 em 2026-10-26 (cópia isolada do branch); veredito da lane pendente.

---

## UC-CVPRC-03 · Perda % do material soma na área cobrada · `must` `[V0]`

- **Persona:** vendedor de gráfica orçando lona, que perde material no corte e na margem de refile.
- **Aceite:** Dado um material com perda de 10% · Quando o item é calculado · Então a área cobrada é
  `max(L × A, mínimo) × 1,10 × quantidade` (3 × 1,5 → 4,95 m²) e a área física não muda. Com mínimo, a
  perda incide sobre o mínimo.
- **Teste:** [`OrcamentoPerdaEmendaContratoTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoPerdaEmendaContratoTest.php)
- **Contrato:** decisão [W] 2026-10-26 no DoD da US-COMVIS-001.
- **Status: 🧪** — verde no CT 100 em 2026-10-26 (cópia isolada do branch); veredito da lane pendente.

---

## UC-CVPRC-04 · Peça maior que a bobina leva emenda cobrada por metro de solda · `must` `[V0]` `[T0]`

- **Persona:** vendedor orçando fachada de 5 × 3 m numa lona de bobina 1,60 m.
- **Aceite:** Dado um material com largura de bobina e preço do metro de solda · Quando os DOIS lados da
  peça passam da bobina · Então entra a linha "Emenda (solda)" = (N − 1) × maior lado × preço × quantidade,
  com N = tiras do menor lado (5 × 3 → 1 emenda de 5 m). Peça que cabe girada, material sem preço de
  solda, ou de outra empresa, não leva emenda. Reabrir o orçamento não devolve a emenda como acabamento
  escolhido (ela é recalculada).
- **Teste:** [`OrcamentoPerdaEmendaContratoTest`](../../../../Modules/ComunicacaoVisual/Tests/Feature/OrcamentoPerdaEmendaContratoTest.php)
- **Contrato:** decisão [W] 2026-10-26 no DoD da US-COMVIS-001.
- **Status: 🧪** — verde no CT 100 em 2026-10-26 (cópia isolada do branch); veredito da lane pendente.

## UC-CVPRC-05 · Desconto maior que o pedido é recusado em todo caminho · `must` `[V0]`

**Dado** um pedido de 400 **Quando** calculo ou salvo com desconto de 400,01, ou com ajuste negativo maior **Então** é recusado com o quanto passou; 400 redondo ainda vale. Orçamento antigo que já ficou negativo não vira OS.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

---

## Agenda da instalação (US-COMVIS-007 · UC-FLX-21)

> **Âncora:** UC-FLX-21 do catálogo de fluxos (*"Agenda equipe e veículo; bloqueia se não houver
> janela"*) e o aceite de equipe + veículo + bloqueio da
> [US-COMVIS-007](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md). Nesta entrega são os
> endpoints `POST /comunicacao-visual/api/os/{os}/instalacao` e
> `GET /comunicacao-visual/api/instalacoes?de=&ate=` (janela de até 92 dias); não há tela de
> instalação nem de OS, por isso os casos moram no hub (a agenda visual é follow-up). Veículo é
> texto (placa/apelido): a empresa não tem cadastro de frota. Sobreposição é
> `início < fim da outra E fim > início da outra`, só contra instalações `agendada`/`em_execucao`
> da mesma empresa. Prova: `InstalacaoAgendaContratoTest` (tenant 98 contra 99,
> [ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).
> Sem impacto em valor ou estoque.

## UC-CVINST-01 · Agenda equipe e veículo na OS e a agenda da janela lista a instalação · `must`

**Dado** uma OS da empresa na etapa instalação **Quando** o coordenador agenda 21/10 09:00–11:00 com dois
instaladores e o veículo "Fiorino ABC1D23" **Então** responde 201 e a instalação fica `agendada`, presa à OS,
com início, fim, equipe e veículo; a agenda do dia lista a instalação com o número da OS e o nome de quem vai,
e não mostra a instalação de outra empresa no mesmo dia. Janela pedida maior que 92 dias → 422.

Status: 🧪

## UC-CVINST-02 · Alguém da equipe ocupado na janela bloqueia, dizendo com quem e quando · `must`

**Dado** o instalador A agendado 09:00–11:00 **Quando** outra OS pede 10:00–12:00 com A (veículo diferente)
**Então** responde 422 com o nome de A e o horário da instalação que conflita, e nada é gravado.

Status: 🧪

## UC-CVINST-03 · O mesmo veículo na janela bloqueia, mesmo escrito de outro jeito · `must`

**Dado** "Fiorino ABC1D23" agendado 09:00–11:00 **Quando** outra OS pede 10:30–12:00 com outra pessoa e o
veículo " fiorino abc-1d23 " **Então** responde 422 citando o veículo, e nada é gravado.

Status: 🧪

## UC-CVINST-04 · Horário encostado e instalação cancelada não bloqueiam · `must`

**Dado** A e o veículo agendados 09:00–11:00 **Quando** outra OS pede 11:00–13:00 ou 07:00–09:00 com os
mesmos A e veículo **Então** agenda (201); e depois de a instalação das 09:00 ser cancelada, 09:30–10:30
também agenda.

Status: 🧪

## UC-CVINST-05 · Equipe de outra empresa é recusada; a agenda da outra empresa nunca conflita · `must` `[T0]`

**Quando** a equipe inclui um usuário da empresa 99 **Então** responde 422 e nada é gravado. **Dado** a 99 com
o mesmo veículo e o mesmo id de pessoa na mesma janela **Quando** a 98 agenda **Então** agenda (201).

Status: 🧪

## UC-CVINST-06 · OS de outra empresa devolve 404 · `must` `[T0]`

**Quando** a 98 tenta agendar instalação na OS da 99 **Então** a OS não é encontrada (404) e nenhuma
instalação nasce nela.

Status: 🧪

## UC-CVINST-07 · Sem permissão não agenda nem lista · `must`

**Quando** quem só tem `comvis.os.view` agenda **Então** 403 e nada é gravado; sem permissão nenhuma, listar
dá 403; com `comvis.os.view` a agenda lista (200); com `comvis.os.update_status` agenda (201).

Status: 🧪

## UC-CVINST-08 · Agendar avisa o cliente por WhatsApp com OS, dia e hora · `must` `[LGPD]`

**Dado** a OS cujo orçamento tem cliente com celular, e a empresa com número de saída do WhatsApp **Quando**
o coordenador agenda 21/10 09:00 **Então** sai na fila uma mensagem para o celular do cliente, pelo número da
empresa, com o número da OS e "21/10/2026 às 09:00", sem o nome de quem instala nem o veículo. Agenda recusada
por falta de janela não avisa.

Status: 🧪

## UC-CVINST-09 · Cliente que recusou WhatsApp, sem celular, sem cliente ou sem canal ativo não é avisado · `must` `[LGPD]`

**Quando** o cliente marcou que não aceita WhatsApp (`whatsapp_consent = false`), não tem celular, o orçamento é
balcão (sem cliente) ou o número da empresa está caído **Então** a instalação é agendada e nenhuma mensagem
sai. Controle: com o canal de volta, o mesmo cliente recebe.

Status: 🧪

## UC-CVINST-10 · Contato e número de outra empresa nunca entram no aviso · `must` `[T0]`

**Dado** um orçamento da 98 que aponta para um contato da 99 **Então** ninguém é avisado. **Dado** a 98 sem
número de saída e a 99 com número **Então** o número da 99 não é usado.

Status: 🧪

## UC-CVINST-11 · Instalação só conclui com foto antes, foto depois e assinatura · `must`

**Dado** uma instalação agendada **Quando** o instalador conclui sem os comprovantes **Então** 422 dizendo o que falta
("Para concluir falta: foto antes, foto depois, assinatura do cliente.") e o status não muda · **Quando** manda as duas
fotos e a assinatura **Então** conclui: status `concluida` e `data_realizada` com a hora. API (1a do UC-PCV-25; a tela
do instalador e o protocolo em PDF vêm depois): `POST /comunicacao-visual/api/instalacoes/{id}/fotos|assinatura|concluir`
e `GET …/comprovante`.

Status: 🧪

## UC-CVINST-12 · Assinatura só com o aceite do cliente, e uma vez só · `must` `[LGPD]`

**Dado** a assinatura sem o aceite do cliente para guardá-la **Então** 422 e nada é gravado (anti-hook #7 do charter) ·
**Dado** o aceite **Então** grava o nome de quem assinou e a hora do aceite, e o PNG vai para o módulo Arquivos (cofre
privado, não pasta pública), anexado ao comprovante · **Quando** tenta assinar de novo **Então** 422 e a primeira fica.

Status: 🧪

## UC-CVINST-13 · Instalação de outra empresa é não encontrada no comprovante · `must` `[T0]`

**Dado** a instalação da empresa 99 **Quando** alguém da 98 consulta, manda foto, assina ou conclui **Então** 404 em todos,
nada é gravado nela e ela continua agendada.

Status: 🧪

## UC-CVINST-14 · Foto refeita vale a mais nova; concluída não recebe mais nada · `must`

**Dado** a instalação aberta **Quando** a foto antes é mandada duas vezes **Então** as duas ficam guardadas e o comprovante
conta uma · **Dado** a instalação concluída **Quando** chega outra foto **Então** 422 ("A instalação está concluída e não
recebe mais comprovante.") · sem `comvis.os.update_status` **Então** 403.

Status: 🧪

## UC-CVINST-15 · O link assinado do protocolo abre o PDF sem login, sem indexar, e expira no prazo · `must` `[LGPD]`

**Dado** uma instalação concluída **Quando** o cliente abre o link de `ProtocoloInstalacao::linkPublico()`
(`/instalacao-cv/{empresa}/{instalação}/protocolo?expires=…&signature=…`), sem login **Então** recebe o PDF do
protocolo, com `X-Robots-Tag: noindex, nofollow` e `Referrer-Policy: no-referrer`. A validade é de
`comunicacao-visual.protocolo_link_dias` (7 dias por padrão): no 6º dia ainda abre, no 8º dá 403.

Status: ✅ — verde no manifesto publicado (`scripts/casos-test-results.json`, verdict pass).

## UC-CVINST-16 · Link do protocolo adulterado 403; instalação aberta ou de outra empresa 404 · `must` `[T0]`

**Quando** alguém troca a instalação ou a empresa na URL **Então** a assinatura não confere e dá 403. **Dado** um link
assinado para a empresa 98 com a instalação da 99, ou para uma instalação ainda não concluída **Então** 404, sem
dizer qual dos dois.

Status: ✅ — verde no manifesto publicado (`scripts/casos-test-results.json`, verdict pass).

## UC-CVINST-17 · Concluir manda ao cliente a OS, a hora da conclusão e o link assinado do protocolo · `must`

**Dado** uma instalação de uma OS cujo orçamento é de "Maria Cliente", que aceita WhatsApp e tem celular **Quando** o
instalador conclui às 11:10 de 19/11/2026 **Então** a cliente recebe, pelo número de saída da empresa, "Olá, Maria! a
instalação da OS … foi concluída em 19/11/2026 às 11:10. O protocolo com as fotos e a sua assinatura fica disponível
por 7 dias no link abaixo." com o link assinado de UC-CVINST-15. A mensagem não leva quem instalou nem o veículo.

Status: 🧪

## UC-CVINST-18 · Cliente que recusou WhatsApp, sem celular ou OS sem cliente: conclui e não manda nada · `must` `[LGPD]`

**Dado** o cliente que recusou WhatsApp, o cliente sem celular, ou a OS de orçamento balcão **Quando** o instalador
conclui **Então** a instalação fica concluída e nada é mandado. Controle: um cliente que aceita, com celular, recebe.

Status: 🧪

## UC-CVINST-19 · Contato de outra empresa no orçamento não recebe o protocolo · `must` `[T0]`

**Dado** um orçamento da 98 que aponta para um contato da 99 **Quando** a instalação é concluída **Então** ela fica
concluída e ninguém recebe nada.

Status: 🧪

## Tipos de instalação e itens de verificação (US-COMVIS-007 · UC-PCV-25)

> **Âncora:** o DoD da [US-COMVIS-007](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md) ("Checklist
> ferramentas + EPI (NR-35 trabalho em altura)") e o checklist por instalação do protótipo da Produção
> (`prototipo-ui/cowork/Wagner/producao-cv-data.jsx`: "Andaime e EPI", "Nível e prumo", "Teste de vedação"…).
> A lista vem do tipo de instalação (`cv_instalacoes_catalogo`, coluna `itens_verificacao_json`). Nesta
> entrega é só a API `/comunicacao-visual/api/tipos-instalacao`: ainda não há tela de cadastro, o agendamento
> ainda não escolhe o tipo e o instalador ainda não marca os itens.

## UC-CVTIPO-01 · Cria o tipo de instalação com nome, NR-35 e itens; a lista só traz os da empresa · `must`

**Quando** quem cuida do catálogo cria "Fachada em altura", com NR-35 e os itens "Andaime e EPI", "Nível e
prumo" e "Teste de vedação" **Então** responde 201 com o tipo ativo, nome e itens sem espaços nas pontas, gravado
na empresa da sessão. **E** a lista da 98 traz esse tipo e não traz o tipo da 99.

Status: 🧪

## UC-CVTIPO-02 · Nome vazio ou repetido, item em branco ou repetido e mais de 20 itens são recusados · `must`

**Quando** o nome vem vazio, ou repete o de outro tipo da empresa sem diferença de maiúsculas ("Já existe um
tipo de instalação com esse nome."), ou um item vem em branco, ou o mesmo item aparece duas vezes, ou vêm mais de
20 itens **Então** 422 e nenhum tipo é gravado.

Status: 🧪

## UC-CVTIPO-03 · Edita os itens e desativa; o desativado continua na lista · `must`

**Quando** o tipo ganha um item e é desativado **Então** responde com os itens novos e `ativo: false`, e a
lista continua trazendo o tipo, desativado. Não há exclusão: as instalações que já usam o tipo ficam como estão.
Salvar com o próprio nome não conta como repetido.

Status: 🧪

## UC-CVTIPO-04 · Tipo de outra empresa é não encontrado e não muda · `must` `[T0]`

**Quando** a 98 tenta renomear ou desativar um tipo da 99 **Então** 404, e o tipo da 99 continua com o nome e
ativo.

Status: 🧪

## UC-CVTIPO-05 · Grava só quem cuida do catálogo; quem vê OS lê a lista; sem permissão 403 · `must`

**Dado** um usuário só com `comvis.os.view` **Então** lê a lista (o agendamento vai escolher o tipo) e criar dá
403. **Dado** um usuário sem nenhuma das permissões **Então** ler e criar dão 403. Nada é gravado.

Status: 🧪

## Orçamento aprovado vira OS (US-COMVIS-003 · UC-FLX-01)

> **Âncora:** UC-FLX-01 do catálogo de fluxos (*"Aprovado: cria a OS com itens, medidas e arquivos
> do orçamento"*) e o aceite da [US-COMVIS-020](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md)
> (entrada da OS da US-COMVIS-003). Nesta entrega é o endpoint
> `POST /comunicacao-visual/api/orcamentos/{id}/aprovar`; a tela ainda não tem o botão (nenhuma tela
> salva nem lista orçamentos — ver Backlog). Não há tela de OS ainda, por isso os casos moram no hub.
> Prova: `OrcamentoViraOsContratoTest` (tenant 98 contra 99, [ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).
> VALOR: regra mestre — a aprovação não recalcula preço.

## UC-CVOS-01 · Aprovar cria a OS com os itens e as medidas do orçamento · `must`

**Dado** o orçamento enviado com Banner 3,000 × 1,500 × 1 (4,500 m²) e Adesivo 2,000 × 1,000 × 3 (6,000 m²)
**Quando** ele é aprovado **Então** o orçamento fica `aprovado` e nasce uma OS da empresa, na etapa `arte`,
número `OS-AAAA-NNNNN`, com dois itens que repetem descrição, largura, altura, quantidade, área e observação.

Status: 🧪

## UC-CVOS-02 · A OS vale o total do orçamento e nenhum valor do orçamento muda · `must` `[V0]`

**Dado** subtotal 510,00 (270,00 + 240,00) e instalação 200,00 **Quando** o orçamento é aprovado **Então** a
OS vale 710,00 (conta à mão e pelo calculator), e subtotal, total, desconto, extras, instalação e o subtotal
de cada item do orçamento ficam iguais aos de antes.

Status: 🧪

## UC-CVOS-03 · Aprovar de novo não duplica OS, itens nem arquivos · `must`

**Dado** o orçamento já aprovado **Quando** a aprovação chega de novo **Então** volta a mesma OS (200, não
201), com os mesmos dois itens e o mesmo arquivo.

Status: 🧪

## UC-CVOS-04 · Os arquivos do orçamento passam para a OS, só os da empresa · `must` `[T0]`

**Dado** dois arquivos anexados ao orçamento e um anexo de outra empresa com o mesmo id de orçamento
**Quando** ele é aprovado **Então** a OS aponta para os dois arquivos da empresa (mesmo arquivo em disco) e
nunca para o da outra.

Status: 🧪

## UC-CVOS-05 · Outra empresa não aprova nem gera OS · `must` `[T0]`

**Quando** a empresa 99 tenta aprovar o orçamento da 98 **Então** o orçamento não é encontrado (404 na rota),
nenhuma OS nasce e o orçamento continua `enviado`.

Status: 🧪

## UC-CVOS-06 · Orçamento recusado não vira OS · `must`

**Dado** o orçamento recusado **Quando** a aprovação chega **Então** é recusada (422), nenhuma OS nasce e o
status continua `recusado`.

Status: 🧪

## UC-CVOS-07 · Só quem pode criar orçamento aprova · `must`

**Quando** um usuário sem `comvis.orcamento.create` aprova **Então** recebe 403 e nada é criado; com a
permissão, a OS nasce (201).

Status: 🧪

## UC-CVOS-08 · O orçamento aprovado reabre com o número da OS · `must`

**Dado** o orçamento enviado, ainda sem OS (o reaberto vem com `os` nulo) **Quando** ele é aprovado
**Então** reaberto ele vem `aprovado` com o id e o número da OS que gerou, a lista dos salvos mostra o
mesmo número, e a outra empresa não reabre o orçamento.

Na tela: o rodapé troca "Salvar" por "Aprovar e criar OS" quando o orçamento está gravado igual à
tela; a confirmação é um segundo clique na mesma linha. Mudança não salva não aprova.

Status: 🧪

## UC-CVOS-09 · A OS aprovada nasce com o roteiro padrão e aparece no quadro do PCP · `must`

**Dado** que a empresa escolheu um roteiro padrão **Quando** um orçamento vira OS (pela tela ou pelo
cliente no link) **Então** a OS ganha uma etapa do PCP por etapa não opcional do roteiro, em ordem, e
aparece em `/producao/quadro`. As etapas ficam no nome de quem aprovou; sem usuário (aceite pelo link),
no do dono da empresa. Sem padrão, a OS nasce como antes, sem etapas.

Status: 🧪

## UC-CVOS-10 · O padrão só aceita roteiro ativo da própria empresa · `must` `[T0]`

**Dado** quem cuida do catálogo **Quando** escolhe o roteiro padrão **Então** roteiro de outra empresa ou
inativo dá 422 e nada muda; um roteiro ativo da empresa vira o padrão; vazio tira o padrão. Um roteiro
de outra empresa gravado à mão no ajuste não gera etapa nenhuma.

Status: 🧪

## UC-CVOS-11 · O hub mostra e troca o roteiro padrão para quem cuida do catálogo · `should`

**Dado** quem cuida do catálogo (`comvis.material.manage`) **Quando** abre o hub **Então** o cartão
"Roteiro da produção" mostra o roteiro padrão atual e os roteiros ativos; "Salvar roteiro" só libera
quando a escolha muda; sem roteiro ativo, diz para cadastrar na tela de Roteiros da produção.

Teste: `tests/js/cv-roteiro-padrao.test.tsx`

Status: 🧪

## Pós-cálculo da OS (US-COMVIS-005)

> Âncora: SPEC US-COMVIS-005 (custo orçado × real ao fechar a OS). `GET …/api/os/{os}/pos-calculo`
> (`OsPosCalculoController` → `PosCalculoDaOs`), atrás de `COMVIS_POS_CALCULO_ENABLED` (desligada),
> só para quem vê custo (superadmin ou `comvis.material.manage`). Só lê: nenhum valor gravado muda.
> As horas e o m² impresso vêm do Producao pelo contrato `App\Contracts\Producao\CustoRealDaOs`
> (a conta das horas é a do `CustoRealService`). Sem tela neste PR; terceiros entram na fatia seguinte.

Conta do arranjo (preço da OS 300,00; peças A 6,000 m² e B 1,440 m², ambas a 8,50/m²; A com 18,00 de máquina prevista):

| | Material | Máquina | Pessoa | Total | Margem |
|---|---|---|---|---|---|
| Orçado | 63,24 | 18,00 | — | 81,24 | 218,76 (72,9%) |
| Real | 8,190 m² × 63,24 ÷ 7,440 = 69,615 → 69,62 | 2h30 × 9,00 = 22,50 | 1h × 15,00 = 15,00 | 107,12 | 192,88 (64,3%) |

2º caminho do material: as duas peças custam 8,50/m², 8,190 × 8,50 = 69,615 → 69,62. Arredonda uma vez, meio para cima.

## UC-CVFAT-01 · OS concluída vira uma venda final com o total aceito do orçamento · `must` `[V0]`

**Dado** a faturação ligada, os produtos de material e de serviço cadastrados e uma OS vinda de um
orçamento aprovado **Quando** a OS chega a `concluida` **Então** nasce uma venda `final` da empresa,
origem `comunicacao_visual`, a receber, e o `final_total` dela é o `total` do orçamento. A soma das
linhas mais o frete menos o desconto dá o mesmo número, centavo a centavo.

Status: 🧪

## UC-CVFAT-02 · Peças e adicionais somam na linha de material, a instalação é a linha de serviço · `must` `[V0]`

**Dado** um orçamento com peças, adicionais (`extras`), instalação, entrega e desconto **Quando** a OS
vira venda **Então** a venda tem uma linha por produto (o núcleo recusa dois itens do mesmo produto,
`uk_tsl_dup_prevent`): a linha de material (NF-e), quantidade 1, vale a soma das peças (cada uma com
os seus acabamentos) e dos adicionais, e a nota dela lista cada parcela com o seu valor; a instalação é
a linha de serviço (NFS-e); a entrega vira o frete e o desconto vira o desconto da venda. Quem separa
a nota é o NfeBrasil; a natureza fiscal dos dois produtos e o imposto são do contador (TODO US-COMVIS-006).

Status: 🧪

## UC-CVFAT-03 · Concluir de novo e faturar de novo não criam segunda venda · `must`

**Dado** uma OS já faturada **Quando** ela volta de etapa e é concluída de novo, ou o faturamento é
chamado outra vez **Então** devolve a mesma venda e não existe segunda venda daquela OS.

Status: 🧪

## UC-CVFAT-04 · Flag desligada: concluir a OS não gera venda · `must`

**Dado** `comunicacao-visual.faturamento.ligado` falso (o padrão) **Quando** a OS é concluída
**Então** ela fica concluída e sem venda, e chamar o faturamento recusa.

Status: 🧪

## UC-CVFAT-05 · Outra empresa não fatura a OS, e o produto de outra empresa não serve · `must` `[T0]`

**Dado** a OS da empresa A **Quando** a empresa B tenta faturá-la, ou o SKU configurado só existe na
empresa B **Então** nada é faturado: a OS não é achada fora da sua empresa e o produto de outra empresa
não entra na venda.

Status: 🧪

## UC-CVFAT-06 · OS não concluída, produto ausente ou com estoque: nada é criado · `must`

**Dado** uma OS que não está concluída, ou um produto da CV que não existe ou controla estoque
**Quando** o faturamento é chamado **Então** recusa com o motivo e nenhuma venda é criada. A venda da
CV não baixa estoque.

Status: 🧪

## UC-CVFAT-07 · Soma que não bate com o total aceito recusa, sem recalcular nada · `must` `[V0]`

**Dado** as linhas montadas a partir dos valores gravados no orçamento **Quando** linhas + frete −
desconto diferem do total aceito em qualquer centavo **Então** a venda não nasce; e faturar não muda
nenhum valor do orçamento.

Status: 🧪

## UC-CVFAT-08 · A mesma OS faturada em três telas juntas vira uma venda só · `must` `[V0]`

**Dado** uma OS concluída de 710,00 **Quando** três pessoas faturam no mesmo instante **Então** existe uma venda de 710,00 e as três recebem a mesma.
Teste: `FaturaPorEntregaAoMesmoTempoTest`.

Status: 🧪

## UC-CVFAT-09 · Entrega e OS inteira faturadas juntas somam o total aceito · `must` `[V0]`

**Dado** uma OS de 710,00 com entrega registrada **Quando** uma pessoa fatura a entrega e outra a OS no mesmo instante **Então** a soma cobrada é 710,00, em qualquer ordem.
Teste: `FaturaPorEntregaAoMesmoTempoTest`.

Status: 🧪

## UC-CVFAT-10 · O contador muda no meio do faturamento e sai uma venda só · `must` `[V0]`

**Dado** o MariaDB da produção, que recusa a linha mudada depois da leitura (erro 1020) **Quando** outra tela mexe no contador de vendas no meio do faturamento **Então** o sistema tenta de novo e nasce uma venda, com o total aceito.
Teste: `FaturaPorEntregaAoMesmoTempoTest`.

Status: 🧪

## Preparar a empresa para o faturamento (US-COMVIS-008 · `comunicacao-visual:preparar-faturamento`)

> **Âncora:** o `OsViraVenda` procura dois produtos do core pelo SKU da config e recusa produto que controla
> estoque; o desenho aprovado pelo [W] em 2026-12-06 põe material em NF-e e instalação em NFS-e; e a
> D-NATUREZA ([W] 2026-10-06) diz que a natureza fiscal é do contador, por produto. O comando só cadastra:
> não liga a flag, não emite nota e não grava valor.

## UC-CVFATP-01 · Preparar o faturamento cria os dois produtos sem estoque, sem preço, NCM/CFOP vazios e natureza pendente · `must`

**Dado** uma gráfica sem os produtos de SKU `CV-MATERIAL` e `CV-SERVICO` **Quando** roda
`php artisan comunicacao-visual:preparar-faturamento {empresa}` **Então** os dois existem na empresa, sem
controle de estoque, com os cinco preços da variação em zero, com NCM, CFOP interno e CFOP externo vazios, e
os dois ficam na fila do contador com natureza `pendente` e sem item da LC 116.

Status: 🧪

## UC-CVFATP-02 · Rodar de novo não duplica nem altera; a outra empresa não recebe nada · `must` `[T0]`

**Quando** o comando roda de novo depois de a gráfica mexer no cadastro **Então** continua havendo um produto
de cada SKU, o que a gráfica mudou fica como está, e a empresa 99 não ganha produto nenhum.

Status: 🧪

## UC-CVFATP-03 · Produto existente que controla estoque é apontado e não é mexido; empresa inválida falha · `must`

**Dado** que o produto de serviço já existe e controla estoque **Quando** o comando roda **Então** sai com
erro dizendo para desligar o controle no cadastro, e o produto continua controlando. Empresa 0 ou inexistente
sai com erro e não cria nada.

Status: 🧪

## Prazo de entrega prometido (CR-EXT-08 · US-COMVIS-003)

> **Âncora:** [CASOS-REAIS-EXTREME](../../../../memory/requisitos/ComunicacaoVisual/CASOS-REAIS-EXTREME.md)
> CR-EXT-08 ("Preciso para dia 14") e o perfil da Extreme, que promete prazo em 91% das vendas. A lista e a
> agenda que usam o prazo estão em [`Ordens.casos.md`](Ordens.casos.md) UC-CVPRZ-03/04 e
> [`Agenda.casos.md`](Agenda.casos.md) UC-CVPRZ-05.

## UC-CVPRZ-01 · O orçamento grava o prazo prometido, reabre com ele, e o total não muda · `must` `[V0]`

**Quando** a operadora escolhe "Prazo de entrega prometido" e salva **Então** o orçamento grava a data e
reabre com ela; o total é o mesmo de um orçamento igual sem prazo (2,00 m² × 100,00 = 200,00 nos dois).
Prazo antes da data do orçamento é recusado em PT-BR e nada é gravado.

Status: 🧪

## UC-CVPRZ-02 · Aprovar o orçamento passa o prazo prometido para a OS · `must`

**Quando** o orçamento com prazo é aprovado (botão ou aceite do cliente pelo link) **Então** a OS nasce com
esse prazo e com o mesmo valor; orçamento sem prazo gera OS sem prazo.

Status: 🧪

## UC-CVPOS-01 · Custo orçado, custo real e as duas margens da OS saem da conta feita à mão · `must` `[V0]`
- **Persona:** dono da gráfica (quem cuida do catálogo, `comvis.material.manage`) conferindo se a OS deu a margem que o orçamento prometeu.
- **Aceite:** Dado o arranjo acima (preço 300,00; peças A e B a 8,50/m²; 8,190 m² impressos; 2h30 de máquina a 9,00 e 1h de pessoa a 15,00) · Quando pede o pós-cálculo · Então vêm orçado 63,24 + 18,00 = 81,24 e real 69,62 + 22,50 + 15,00 = 107,12, margem orçada 218,76 (72,9%) e real 192,88 (64,3%). O material real é o m² impresso nas etapas × o custo médio do m² das peças no dia do orçamento.
- **Teste:** `Modules/ComunicacaoVisual/Tests/Feature/OsPosCalculoContratoTest.php` — `UC-CVPOS-01 · custo orçado, custo real e as duas margens saem da conta feita à mão [V0]`.
- **Regressão que defende:** SPEC US-COMVIS-005 (custo orçado × real ao fechar a OS) e a regra mestre de valor: conta em inteiros, arredonda uma vez, meio para cima; 2º caminho à mão (8,190 × 8,50 = 69,615 → 69,62).
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 40495854452, 2026-10-27 (5 de 5 UC-CVPOS verdes); ✅ quando `casos:results` regravar o manifesto.

## UC-CVPOS-02 · Trecho aberto não entra; etapa sem m² conta a hora e não o material · `must` `[V0]`
- **Persona:** o mesmo dono olhando uma OS ainda em produção.
- **Aceite:** Dado um trecho de máquina fechado com 7,440 m², um de pessoa sem m² e um de máquina ainda aberto · Quando pede o pós-cálculo · Então o real é 63,24 + 9,00 + 15,00 = 87,24: o trecho aberto não conta.
- **Teste:** `Modules/ComunicacaoVisual/Tests/Feature/OsPosCalculoContratoTest.php` — `UC-CVPOS-02 · trecho aberto não entra; etapa concluída sem m² conta a hora e não o material [V0]`.
- **Regressão que defende:** a regra do `CustoRealService` (só apontamentos FECHADOS) aplicada à OS da CV; hora em andamento contada viraria custo inventado.
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 40495854452, 2026-10-27 (5 de 5 UC-CVPOS verdes); ✅ quando `casos:results` regravar o manifesto.

## UC-CVPOS-03 · Peça sem custo deixa o orçado vazio; nenhuma com custo deixa o real vazio · `must`
- **Persona:** o mesmo dono, numa OS cujo orçamento tem peça sem material cadastrado.
- **Aceite:** Dado a peça A sem custo previsto · Quando pede o pós-cálculo · Então orçado e margem orçada vêm vazios ("1 de 2" peças com custo) e o material usa o custo médio só da peça B (2,880 × 12,24 ÷ 1,440 = 24,48). Sem nenhuma peça com custo, material, total e margem real vêm vazios.
- **Teste:** `Modules/ComunicacaoVisual/Tests/Feature/OsPosCalculoContratoTest.php` — `UC-CVPOS-03 · peça sem custo deixa o orçado vazio; nenhuma com custo deixa o real vazio`.
- **Regressão que defende:** a mesma regra da margem do orçamento (US-COMVIS-022, UC-CVMRG-03): margem calculada com buraco engana.
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 40495854452, 2026-10-27 (5 de 5 UC-CVPOS verdes); ✅ quando `casos:results` regravar o manifesto.

## UC-CVPOS-04 · OS, hora e m² de outra empresa nunca entram · `must` `[T0]`
- **Persona:** dono da empresa 98, com a empresa 99 apontando no mesmo id de OS.
- **Aceite:** Dado a empresa 99 apontando hora e 50 m² no mesmo id da OS da 98 · Quando a 98 pede o pós-cálculo · Então máquina fica 0,00 e m² impresso 0,000; a OS da 99 pedida pela 98 devolve 404.
- **Teste:** `Modules/ComunicacaoVisual/Tests/Feature/OsPosCalculoContratoTest.php` — `UC-CVPOS-04 · OS, apontamento e hora de outra empresa nunca entram [T0]`.
- **Regressão que defende:** **Tier 0** (ADR 0093): o contrato `CustoRealDaOs` e as leituras da CV filtram pelo `business_id` recebido.
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 40495854452, 2026-10-27 (5 de 5 UC-CVPOS verdes); ✅ quando `casos:results` regravar o manifesto.

## UC-CVPOS-05 · Flag desligada é 404; sem quem vê custo é 403 · `must`
- **Persona:** qualquer usuário logado, com a flag `COMVIS_POS_CALCULO_ENABLED` desligada ou ligada.
- **Aceite:** Dado a flag desligada · Quando alguém pede · Então 404. Ligada, quem só vê orçamento recebe 403 e quem cuida do catálogo recebe 200.
- **Teste:** `Modules/ComunicacaoVisual/Tests/Feature/OsPosCalculoContratoTest.php` — `UC-CVPOS-05 · com a flag desligada é 404; sem quem vê custo é 403`.
- **Regressão que defende:** feature nova nasce desligada; custo e margem só para quem vê custo, a mesma regra da calculadora (UC-FLX-03).
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 40495854452, 2026-10-27 (5 de 5 UC-CVPOS verdes); ✅ quando `casos:results` regravar o manifesto.

## Custo e margem por peça (US-COMVIS-022 · UC-FLX-03)

> Âncora: UC-FLX-03 (margem por item no orçamento) e SPEC US-COMVIS-022. `POST …/api/calcular`
> passa a devolver, só para quem tem `comvis.material.manage` (ou superadmin), `custo`, `margem` e
> `margem_pct` por item e um bloco `margem` do orçamento (`MargemDoOrcamento`). O custo vem de
> `OrcamentoGravador::custosPrevistos`, a regra que o orçamento grava (US-COMVIS-019). Preço,
> subtotal e total não mudam. Execução: CT 100 MySQL, branch `65bccea49` — 6 passed, e os irmãos
> de custo previsto seguem verdes (44 passed, 227 assertions); mutação que tira o desconto da
> receita derruba UC-CVMRG-01 e 05.

Conta do arranjo (Lona custo 8,50/m², venda 30,00/m²):

| Peça | Área | Preço | Custo | Margem |
|---|---|---|---|---|
| A 2,000 × 1,500 × 2 | 6,000 m² | 180,00 | 51,00 | 129,00 (71,7%) |
| B 0,800 × 0,600 × 3 | 1,440 m² | 43,20 | 12,24 | 30,96 (71,7%) |
| Orçamento | — | 223,20 − 20,00 de desconto = 203,20 | 63,24 | 139,96 (68,9%) |

Extras (50,00) somam no total (253,20) e ficam fora da margem: não têm custo cadastrado.

## UC-CVMRG-01 · Cada peça e o orçamento mostram custo e margem · `must` `[V0]`

**Dado** o arranjo acima **Quando** o orçamento é conferido por quem vê custo **Então** cada peça traz
o custo, a margem em R$ e em % da tabela, e o orçamento traz custo 63,24, receita 203,20 e margem
139,96 (68,9%) — conferidos à mão e pela fórmula sem banco.

Status: 🧪

## UC-CVMRG-02 · Preço, subtotal e total são os mesmos com e sem margem · `must` `[V0]`

**Dado** o mesmo orçamento **Quando** calculado com e sem a margem **Então** total (253,20),
subtotal e o preço e o subtotal de cada peça são idênticos.

Status: 🧪

## UC-CVMRG-03 · Peça sem custo fica sem margem; o orçamento diz quantas têm · `must`

**Dado** mais uma peça de material com custo zero e uma sem material **Quando** conferido **Então**
essas duas vêm sem custo e sem margem, e o orçamento diz "2 de 4" sem margem total — margem com
peça sem custo enganaria.

Status: 🧪

## UC-CVMRG-04 · Custo de material de outra empresa nunca entra · `must` `[T0]`

**Dado** uma peça com material da empresa 99 (custo 3,00) **Quando** a 98 confere **Então** a peça
vem sem custo; a mesma peça lida pela 99 tem custo 3,00.

Status: 🧪

## UC-CVMRG-05 · Só quem gerencia materiais vê custo e margem · `must`

**Dado** um usuário de balcão (`comvis.orcamento.create`) e um que também tem
`comvis.material.manage` **Quando** os dois conferem **Então** só o segundo recebe custo e margem, e o
total é o mesmo para os dois.

Status: 🧪

## UC-CVMRG-06 · O custo mostrado é o que o orçamento grava · `must` `[V0]`

**Dado** o mesmo cálculo **Quando** ele é mostrado e gravado **Então** o `custo_previsto` de cada
item gravado é o custo mostrado na tela.

Status: 🧪

## UC-CVMRG-07 · O custo soma a perda do material, com a função ligada · `must` `[V0]`

**Dado** a função "Custo com a perda do material" ligada e 5% de perda no cadastro **Quando** calculo 2 faixas de 3 × 1 m a 12,00 de custo **Então** o custo previsto é 6,3 m² × 12,00 = 75,60, e não 72,00; o preço e o total não mudam. Desligada, a conta é a de antes. Chapa inteira já traz a sobra, e material do cliente não gasta nada.
Teste: `OrcamentoMargemContratoTest`.

Status: 🧪

## Apontamentos de produção (US-COMVIS-004)

> Âncora: SPEC US-COMVIS-004 e SDD §6 `CU-CV-04`. A API `/comunicacao-visual/api/apontamentos` não
> tem tela nem app consumindo em 2026-11-09. A permissão é a única que o `DataController` declara
> para o tema, `comvis.apontamento.create`.

## UC-CVAPT-01 · A lista de apontamentos mostra do operador só id e nome · `must`

**Dado** um apontamento aberto **Quando** a lista é consultada **Então** `operador` traz só `id` e
`nome`, e o e-mail e o usuário de login não aparecem em nenhum ponto da resposta.

Status: 🧪

## UC-CVAPT-02 · Sem permissão de apontar não lista, não inicia, não finaliza nem cancela · `must`

**Dado** um usuário sem `comvis.apontamento.create` **Quando** ele lista, inicia, finaliza ou cancela
**Então** as quatro respostas são 403 e o apontamento aberto continua igual.

Status: 🧪

## UC-CVAPT-03 · OS de outra empresa é recusada igual a OS que não existe · `must` `[T0]`

**Dado** uma OS da 99 **Quando** o operador da 98 inicia nela **Então** a validação recusa `os_id` com
a mesma mensagem de uma OS inexistente, e nada é gravado.

Status: 🧪

## UC-CVAPT-04 · Peça de orçamento de outra empresa não entra no apontamento · `must` `[T0]`

**Dado** uma peça da 99 **Quando** o operador da 98 inicia com ela **Então** a validação recusa
`orcamento_item_id` e nada é gravado. **Com** uma peça da 98, o apontamento nasce com o m² dela.

Status: 🧪

## UC-CVAPT-05 · O serviço também recusa OS de outra empresa · `must` `[T0]`

**Dado** uma OS da 99 e uma sessão da 98 **Quando** o `ApontamentoTracker` é chamado direto
**Então** ele lança erro, sem depender da validação do controller.

Status: 🧪

## UC-CVAPT-06 · Produção muito acima da OS pergunta antes de gravar · `must` `[E0]`

**Dado** uma OS de 3 m² **Quando** termino a produção com 300 m², ou com a soma passando do dobro da área
**Então** a tela pergunta, com os dois números, e só grava se eu confirmar. Reimprimir a peça uma vez não pergunta nada,
e OS sem medida não tem com o que comparar.

Regressão que defende: o material saía do estoque pelo número digitado (77 m² de lona viravam -223), sem aviso.

Status: ⬜

## Arquivos do orçamento (US-COMVIS-020 · UC-FLX-01)

> Âncora: SPEC US-COMVIS-020 — os arquivos anexados ao orçamento passam para a OS. Até 2026-10-21
> nada gravava `media` no orçamento: a cópia existia sem nada para copiar. Agora
> `POST …/api/orcamentos/{id}/arquivos` (multipart `arquivos[]`) e `DELETE …/arquivos/{media}`,
> só antes da OS existir. Execução: CT 100 MySQL, branch `7fc1d0862`, disco falso — 6 passed;
> mutação que tira a trava "já virou OS" derruba o UC-CVARQ-03.

## UC-CVARQ-01 · Anexar grava o arquivo no orçamento e aprovar o leva para a OS · `must`

**Dado** o orçamento enviado **Quando** são anexados `arte-fachada.pdf` e `foto-local.jpg` **Então**
há dois registros `media` da empresa no orçamento, o reaberto os lista pelo nome, e ao aprovar a OS
recebe os mesmos dois arquivos.

Status: 🧪

## UC-CVARQ-02 · Formato que a gráfica não usa é recusado · `must`

**Dado** um `.exe` **Quando** ele é anexado **Então** a validação recusa (formatos aceitos: pdf, jpg,
jpeg, png, ai, eps, cdr, tif, tiff, psd) e nada é gravado.

Status: 🧪

## UC-CVARQ-07 · SVG é recusado, porque executa script na origem do sistema · `must`

**Dado** um `.svg` com `<script>`, com a extensão em minúscula ou maiúscula **Quando** ele é anexado
**Então** a validação recusa no campo do arquivo, nada é gravado em `media` e nada vai para o disco.
O anexo fica em `public/uploads/media`, na mesma origem do sistema e sem login: aberto pela URL
direta, o script rodaria com a sessão de quem abriu. Arte vetorial segue por pdf, ai, eps ou cdr.
SVGs enviados antes de 2026-11-09 continuam em disco.

Status: 🧪

## UC-CVARQ-03 · Depois de virar OS o orçamento não recebe nem perde arquivo · `must`

**Dado** o orçamento aprovado, com OS **Quando** se tenta anexar ou remover **Então** as duas
respostas são 422 e o arquivo do orçamento continua lá — o da OS é outra linha.

Status: 🧪

## UC-CVARQ-04 · Outra empresa não anexa nem remove · `must` `[T0]`

**Dado** o orçamento da 98 com um arquivo **Quando** a 99 tenta anexar ou remover **Então** as duas
dão 404 e o arquivo continua.

Status: 🧪

## UC-CVARQ-05 · Sem permissão de criar não anexa nem remove · `must`

**Dado** um usuário só com `comvis.orcamento.view` **Quando** ele anexa ou remove **Então** 403, e nada muda.

Status: 🧪

## UC-CVARQ-06 · Remover tira o arquivo e ele não vai para a OS · `must`

**Dado** dois arquivos anexados **Quando** um é removido e o orçamento é aprovado **Então** a lista
fica só com o outro e a OS recebe um arquivo.

Status: 🧪

## Salvar e reabrir o orçamento (US-COMVIS-021)

> Âncora: SPEC US-COMVIS-021 e o UC-FLX-01 — aprovar precisa de um orçamento salvo. A tela grava com
> `POST /comunicacao-visual/api/orcamentos`, lista os salvos com `GET …/api/orcamentos` (e, na rota do
> hub, a prop deferida `recentes`), reabre por `/comunicacao-visual?orcamento={id}` e regrava o
> reaberto com `PUT …/api/orcamentos/{id}`. O servidor recalcula tudo nas duas gravações.
>
> Execução: CT 100, MySQL, cópia isolada do branch `a8ada7ef4` (2026-10-21) — 6 passed (39 assertions)
> junto com os irmãos ViraOs/CustoPrevisto (22 passed, 139 assertions). Mutação: tirar o
> `business_id` explícito do `paraTela` derruba o UC-CVSAL-05. Sem entrada no manifesto G-7, logo 🧪.

## UC-CVSAL-13 · Medida fora do comum é perguntada ao salvar o orçamento `[must]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado uma peça com 50 metros ou mais num lado, ou 10 por 10 (o limite que o aviso da peça já usa) · Quando salvo · Então a tela mostra a medida e pergunta uma vez · E, confirmada, confere e grava como sempre; medida comum não pergunta.
- **Teste:** `tests/js/data-distante.test.tsx` — `UC-CVSAL-13`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-CVSAL-01 · Salvar grava os valores do servidor, não os da tela · `must` `[V0]`

**Dado** Banner 3,000 × 1,500 × 1 a 60,00/m² e Adesivo 2,000 × 1,000 × 3 a 40,00/m², instalação 200,00,
e um `total`/`subtotal` qualquer vindo do cliente **Quando** o orçamento é salvo **Então** ele nasce
`rascunho`, número `ORC-AAAA-NNNNN`, na empresa da sessão, com total 710,00 e subtotal 510,00 —
conferidos à mão e pelo `OrcamentoCalculator` — e os dois itens.

Status: 🧪

## UC-CVSAL-02 · Reabrir devolve as peças e os ajustes, e aparece na lista · `must`

**Dado** o orçamento salvo **Quando** ele é reaberto **Então** volta com as mesmas peças (descrição,
largura, altura, quantidade, preço por m²), com a instalação de 200,00 (que não tem campo na tela e não
pode sumir ao regravar) e com o total 710,00; e está na lista dos salvos da empresa.

Status: 🧪

## UC-CVSAL-03 · Regravar o reaberto mantém o número e troca as peças · `must` `[V0]`

**Dado** o orçamento salvo **Quando** ele é regravado com uma Placa 2,000 × 1,000 × 1 a 50,00/m² e a
mesma instalação **Então** o número é o mesmo (um orçamento só com ele), o total passa a 300,00 —
conferido à mão e pelo calculator — e o único item é a Placa.

Status: 🧪

## UC-CVSAL-04 · Orçamento que virou OS ou foi recusado não regrava · `must`

**Dado** um orçamento aprovado (com OS) e um recusado **Quando** se tenta regravar qualquer um
**Então** a resposta é 422 e total e itens ficam como estavam.

Status: 🧪

## UC-CVSAL-05 · Outra empresa não reabre, não lista nem regrava · `must` `[T0]`

**Dado** o orçamento da empresa 98 **Quando** a 99 tenta reabrir, listar ou regravar **Então** reabrir
devolve nada, a lista da 99 não o traz, regravar dá 404 e o total da 98 não muda.

Status: 🧪

## UC-CVSAL-06 · Sem permissão de criar não salva nem regrava · `must`

**Dado** um usuário só com `comvis.orcamento.view` **Quando** ele tenta salvar ou regravar **Então** a
resposta é 403 e nenhum orçamento é criado; listar continua permitido.

Status: 🧪

## UC-CVSAL-07 · "Salvar orçamento" confere no servidor no mesmo clique · `should` `[V0]`

**Dado** um orçamento montado e ainda não conferido **Quando** a pessoa clica "Salvar orçamento"
**Então** o botão já está ligado, a tela confere em `/calcular` e grava em `/orcamentos` com o
**mesmo** payload, mostrando o total oficial · **E** se a conferência falha, nada é gravado e o erro
aparece · **E** já conferido, salvar não confere de novo.

Valor: não muda. `calcular`, `store` e `update` passam pelo mesmo `validarPayload` e pelo mesmo
`OrcamentoCalculator` (`OrcamentoController`); o teste prova que o corpo gravado é idêntico ao
conferido. Âncora: atrito T4 da medição por tarefa (`USABILIDADE-POR-TAREFA.md` §10, 2026-12-14:
"Salvar orçamento está desabilitado antes de Conferir no servidor — clique a mais obrigatório"),
pedido [W] 2026-12-14. Teste: `tests/js/cv-salvar-confere.test.tsx` — `UC-CVSAL-07 …` (job
Frontend, passo Comunicação Visual · JUnit). Com o código anterior, 2 dos 3 casos ficam vermelhos.

Status: ⬜ — contrato nasce neste PR; local 2026-12-14: 3/3 verdes.

---

## Aceite do orçamento pelo link (US-COMVIS-023)

> Contrato: a US-COMVIS-023 do SPEC. Prova: `OrcamentoAceiteLinkContratoTest` (lane `verticais-pest`).
> A página pública ainda não existe; estes casos cobrem o serviço e a rota que gera o link.

## UC-CVACE-01 · Gerar o link guarda só o hash e vale para a empresa do orçamento · `must` `[T0]`

**Dado** um orçamento salvo em rascunho **Quando** o operador gera o link **Então** sai um token de
48 caracteres, o banco guarda só o sha256 dele, o orçamento passa a `enviado` e a leitura pelo token
mostra itens e total, sem custo. Gerar de novo fecha o link anterior. Orçamento de outra empresa não
gera link (404), nem pelo serviço nem pelo controller.

Status: 🧪

## UC-CVEMP-01 · Cliente de outra empresa é recusado · `must` `[T0]`

**Dado** um `contato_id` de outra empresa, ou um contato da empresa que não é cliente **Quando** o vendedor
salva ou regrava o orçamento **Então** a resposta é 422 em `contato_id` e nada é gravado. Com um cliente da
empresa, grava.

Status: 🧪

## UC-CVEMP-02 · Vendedor de outra empresa é recusado · `must` `[T0]`

**Dado** um `vendedor_id` de usuário de outra empresa **Quando** o orçamento é salvo **Então** a resposta é
422 em `vendedor_id`. Com um usuário da empresa, grava.

Status: 🧪

## UC-CVEMP-03 · Calcular exige permissão do módulo · `must`

**Dado** um usuário logado sem nenhuma permissão do módulo **Quando** chama `POST .../api/calcular`
**Então** a resposta é 403. Quem tem `orcamento.view`, `orcamento.create` ou `os.view` calcula: são os que
abrem a calculadora.

Status: 🧪

## UC-CVEMP-04 · Aprovar não autoriza quem não está logado · `must`

**Dado** uma requisição sem login, mesmo com `token` na rota **Quando** o `AprovarOrcamentoRequest` autoriza
**Então** nega. O aceite do cliente é a rota pública própria.

Status: 🧪

## UC-CVACE-02 · O cliente decide uma vez: aceitar vira OS com o total gravado, ajuste volta a rascunho · `must` `[V0]`

**Dado** um link aberto **Quando** o cliente aceita **Então** o orçamento vira OS pelo mesmo caminho da
tela, com `valor_total` igual ao `total` gravado, e o link não decide de novo. **Quando** pede ajuste
com um comentário **Então** o orçamento volta a rascunho, sem OS; sem comentário, recusa. Link vencido,
validade passada ou orçamento já aprovado não decidem.

Status: 🧪

## UC-CVACE-04 · Editar fecha o link aberto · `must` `[V0]` `[T0]`

**Dado** um orçamento com link aberto **Quando** o vendedor salva uma alteração **Então** o link fecha na
mesma transação, a tela deixa de mostrá-lo e o cliente vê o link como vencido. Um link novo aceita o valor
novo. Fechar os links de um orçamento nunca toca os de outra empresa.

Status: 🧪

## UC-CVACE-03 · A calculadora gera o link e entrega pronto para o WhatsApp · `should`

**Dado** um orçamento gravado, igual à tela e ainda não aprovado **Quando** o vendedor clica "Enviar no
WhatsApp" **Então** a tela chama `POST /comunicacao-visual/api/orcamentos/{id}/link`, mostra o link e
oferece "Copiar link" e "Abrir no WhatsApp" (`wa.me` com o número do orçamento e o link na mensagem).
Orçamento já aprovado não oferece o link (o serviço recusaria).

Teste: `tests/js/cv-aceite-link.test.tsx`

Status: 🧪

## UC-CVPAC-01 · Empresa sem o pacote recebe 403 · `must`

**Dado** uma empresa cujo pacote não inclui `comunicacao_visual_module` **Quando** um usuário dela, mesmo
o admin (que passa em todo `can()`), abre o hub, a agenda ou qualquer rota de `/comunicacao-visual/api/*`
**Então** a resposta é 403, a mesma regra do menu e do app das lojas.

Status: 🧪

## UC-CVPAC-02 · Empresa com o pacote segue usando · `must`

**Dado** uma empresa com o pacote **Quando** um usuário com permissão abre o hub ou a API **Então** a
tela abre e a API responde normalmente. Sem a permissão da ação, a resposta segue 403.

Status: 🧪

## UC-CVPAC-03 · O link público não depende do pacote · `must`

**Dado** uma empresa sem o pacote **Quando** o cliente abre `/orcamento-cv/{token}` **Então** o gate não
interfere (o cliente não tem login). Toda rota `comunicacao-visual.*` e `comvis.api.*` carrega o gate;
as rotas `comvis.aceite.*` e as de instalação, não.

Status: 🧪

---

## UC-CVCLI-01 · O orçamento reaberto traz o cliente da empresa, com o celular · `must` `[T0]`

> Âncora: auditoria de uso 2026-12-06 ([BRIEFING](../../../../memory/requisitos/ComunicacaoVisual/BRIEFING.md),
> lacuna B3): *"a API aceita `contato_id` … e `Index.tsx` nunca o envia. Todo orçamento feito na web fica sem cliente."*

**Dado** um orçamento com cliente **Quando** a calculadora o reabre (`?orcamento={id}`) **Então** vem
`cliente: {id, nome, celular}`. Se a linha aponta um contato de outra empresa (dado corrompido), vem `null`:
nem nome nem número alheio.

Teste: `OrdensCvContratoTest`

Status: 🧪

## UC-CVCLI-02 · Escolher o cliente na calculadora grava o `contato_id` · `must`

**Dado** a calculadora **Quando** o vendedor busca e escolhe o cliente (o mesmo combobox da venda) e confere
e salva **Então** `contato_id` vai em `/calcular` e em `/orcamentos`. A API recusa cliente de outra empresa
(UC-CVEMP-01). A escolha do cliente não muda preço nem total.

Teste: `tests/js/cv-cliente-orcamento.test.tsx`

Status: 🧪

## UC-CVCLI-03 · "Abrir no WhatsApp" abre a conversa do cliente · `should`

**Dado** um orçamento com cliente de celular válido **Quando** o vendedor gera o link e clica "Abrir no
WhatsApp" **Então** abre `wa.me/55<DDD><número>` com a mensagem. Sem cliente, ou sem celular, abre sem número
(como antes) e a tela avisa que o cliente não tem celular.

Teste: `tests/js/cv-cliente-orcamento.test.tsx`

Status: 🧪

---

## Orçamento pronto para o primeiro cliente (BRIEFING I2 · I3 · D-2)

> Âncora: auditoria de uso 2026-12-06 ([BRIEFING](../../../../memory/requisitos/ComunicacaoVisual/BRIEFING.md)),
> lacunas **I2** (*"acabamento/instalação/entrega como linhas do orçamento; hoje um campo manual"*) e **I3**
> (*"PDF do orçamento"*), e o D-2 do [SDD](../../../../memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md)
> (número sem trava). O cálculo dos acabamentos já existia no servidor (UC-CVPRC-02); faltava a tela.

## UC-CVACB-01 · Escolher o acabamento do catálogo em cada peça · `must` `[T0]`

**Dado** a empresa com acabamentos ativos (ilhós, bainha, solda) **Quando** o vendedor escolhe um na peça e,
se quiser, digita os metros (m linear) ou a quantidade (unitário) **Então** a prévia soma o acabamento pela
mesma base do servidor (m linear = metros ou 2 × (L + A) × qtd; m² = área; unitário = quantidade ou qtd de
peças; fixo = 1) e `/calcular` e `/orcamentos` recebem só `acabamento_id` e a base digitada; o preço vem do
catálogo no servidor. O hub entrega só os acabamentos ATIVOS da própria empresa: nunca o inativo, nunca o de
outra empresa.

Teste: `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx`

Status: 🧪

## UC-CVACB-02 · Instalação, entrega e outros acréscimos têm campo próprio · `must`

**Dado** a calculadora **Quando** o vendedor preenche Instalação, Entrega e Outros acréscimos **Então** cada um
vai no seu campo (`custo_instalacao`, `custo_entrega`, `extras`) e o total mostra cada linha. O antigo campo
único "Acabamento / instalação / entrega" virou "Outros acréscimos" (mesmo `id="extras"`).

Teste: `tests/js/cv-acabamentos-orcamento.test.tsx`

Status: 🧪

## UC-CVACB-03 · Reabrir e salvar de novo mantém acabamentos, instalação e entrega · `must` `[V0]`

**Dado** um orçamento gravado com acabamentos, instalação e entrega **Quando** o vendedor o reabre, muda a
descrição e salva **Então** o PUT leva os mesmos acabamentos (com metros e quantidade) e os mesmos valores de
instalação e entrega. Antes, a tela não lia os acabamentos e o PUT os apagava em silêncio.

Teste: `tests/js/cv-acabamentos-orcamento.test.tsx`

Status: 🧪

## UC-CVACB-04 · O cliente vê os acabamentos de cada peça e as linhas fecham o total · `must` `[V0]` `[T0]`

**Dado** um orçamento com acabamentos **Quando** o cliente abre o link (ou o PDF) **Então** cada peça mostra os
acabamentos com o valor e o valor da peça já com eles, e Peças com acabamento + Instalação + Entrega + Outros − Desconto = Total
gravado. Antes, a página do cliente não tinha a linha de acabamentos e a conta não fechava. Nada de custo,
margem ou observação interna; orçamento de outra empresa não monta.

Teste: `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx`

Status: 🧪

## UC-CVACB-05 · Depois de conferir, a peça mostra a área cobrada e a emenda do servidor · `should`

**Dado** uma peça abaixo do mínimo, com perda, ou maior que a bobina **Quando** o vendedor confere no servidor
**Então** a peça mostra a área cobrada e os acabamentos que o servidor acrescentou (a emenda), para o vendedor
saber explicar o valor.

Teste: `tests/js/cv-acabamentos-orcamento.test.tsx`

Status: 🧪

## UC-CVPDF-01 · O orçamento salvo sai em PDF · `must` `[T0]`

**Dado** um orçamento salvo e sem mudança pendente **Quando** o vendedor clica "Baixar PDF" **Então**
`GET /comunicacao-visual/orcamentos/{id}/pdf` devolve o PDF com empresa, cliente, datas, peças, acabamentos e o
total gravado. Orçamento de outra empresa: 404. Sem `comvis.orcamento.view` nem `.create`: 403. Com mudança não
salva, o botão some (o PDF sai do que está gravado).

Teste: `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx`

Status: 🧪

## UC-CVPDF-02 · O cliente baixa o mesmo PDF pelo link · `must`

**Dado** o link de aceite **Quando** o cliente clica "Baixar em PDF" **Então** `GET /orcamento-cv/{token}/pdf`
devolve o mesmo PDF, sem login, com `noindex` e `no-referrer`. Token desconhecido: 404.

Teste: `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx`

Status: 🧪

## UC-CVNUM-01 · O número do orçamento sai em sequência, sem colisão · `must`

**Dado** dois vendedores salvando ao mesmo tempo **Quando** o servidor grava **Então** a linha da empresa fica
travada na transação antes de ler o último número: um espera o outro e os números saem consecutivos, em vez de
um deles levar erro 500 no `UNIQUE (business_id, numero)`.

Teste: `OrcamentoPdfAcabamentosContratoTest`

Status: 🧪

## UC-CVGER-01 · O dono decide o cartão do gerente no orçamento reaberto · `should` `[T0]`

**Dado** um orçamento da gráfica enviado e parado, com o cartão "Lembrar o cliente do orçamento" no gerente (motor da
Forja), e uma OS dele atrasada com o cartão "Avisar o cliente do atraso" **Quando** o dono reabre o orçamento (`?orcamento={id}`)
**Então** vê o bloco "O gerente propõe" com os cartões inteiros (mensagem exata, destinatário mascarado, estado) e aprova
com o texto que viu, edita e aprova, parqueia ou recusa com motivo ali mesmo, pelo mesmo `POST /forja/motor/{id}/decidir`
da tela do motor (o mesmo recibo) · a venda de mesmo número e a OS do PCP de mesmo número não entram · **Dado** quem não é
o dono **Então** o bloco não aparece · orçamento de outra empresa ou apagado **Então** 404 · sem `comvis.orcamento.view`
nem `.create` **Então** 403 · o grupo de controle nunca aparece. A lista vem de
`GET /comunicacao-visual/orcamentos/{id}/cartoes-do-gerente` (contrato do núcleo `CartoesDoTrabalho`; a Comunicação Visual não
conhece o motor). A OS da gráfica não tem tela própria: o cartão dela aparece aqui, no orçamento de onde veio. Onda D do
gerente (UC-MOTOR-300..310).

Teste: `Modules/Forja/Tests/Feature/Motor/CartaoQueDecideNoTrabalhoTest.php` (UC-MOTOR-308)

Status: 🧪

---

## UC-CVSAL-08 · O orçamento reaberto ao lado da conversa · `should`

**Dado** um orçamento salvo da empresa **Quando** a Jana (ou a
pessoa) abre o link da ficha do orçamento, `/comunicacao-visual?orcamento={id}`, com `lado=1`, no quadro de cerca
de 576px ao lado da conversa **Então** a calculadora reabre o orçamento com o item dele, sem o menu do sistema; a
página não rola de lado e nada passa da largura (contêiner que rola por dentro não conta); sem erro de JavaScript
nem violação de acessibilidade.

Âncora: `Modules/ComunicacaoVisual/Services/Jana/OrcamentoAoLado.php` (`href`) · `app/Support/Shell/MolduraAoLado.php`
· RUNBOOK-tela-unica §8. Teste: `tests/Browser/ComunicacaoVisual/ComunicacaoVisualTelasBrowserTest.php` —
`UC-CVSAL-08 …` (step advisory "E2E de comportamento · ComunicacaoVisual" do `visual-regression.yml`).
Status: ⬜ — medição na primeira rodada do CI.

## UC-CVSAL-09 · Depois das 21h, o orçamento sai com a data de hoje `[must]`
- **Persona:** quem fecha orçamento à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando salvo o orçamento · Então a conferência e a gravação levam a data de emissão 20/12.
- **Teste:** `tests/js/cv-hoje-no-fuso-do-brasil.test.tsx` — `UC-CVSAL-09` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-CVSAL-10 · O reaberto mostra o que está gravado · `must` `[V0]`

**Dado** um orçamento de 591,00 com pedido mínimo de 1.000,00 já salvo **Quando** reabro sem mexer **Então** a tela mostra 1.000,00, o mesmo do PDF, da lista e da OS, e não a prévia sem as regras. Aprovado ou perdido não oferece "Conferir", e o perdido mostra o motivo na lista.
Teste: `tests/js/cv-salvar-confere.test.tsx` · `RegrasDePrecoContratoTest` (UC-CVREG-16) · `VersoesDoOrcamentoContratoTest`.

Status: 🧪

## Orçamento que nasce de outro (US-COMVIS-030, 2026-12-24)

### UC-CVVER-01 · Repetir com o preço de hoje · `must` `[V0]`

**Dado** um orçamento de 383,00 e a tabela que mudou **Quando** repito **Então** nasce um rascunho com as mesmas medidas, acabamentos e cliente, no preço de hoje (432,00), sem o desconto antigo, e a tela mostra o antes e o depois. O antigo não muda.
Teste: `VersoesDoOrcamentoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

### UC-CVVER-02 · Mudar um pedido já aceito · `must` `[V0]`

**Dado** um pedido que já virou OS **Quando** peço para mudar **Então** abre a versão 2, igual centavo a centavo; edito e mando ao cliente; a MESMA OS só muda quando ele aceita, com peças, valor e prazo novos, e a versão antiga fica marcada como trocada.
Teste: `VersoesDoOrcamentoContratoTest`.

Status: 🧪

### UC-CVVER-03 · A versão nova não desfaz o que já foi feito · `must`

**Dado** 6 m² já impressos **Quando** a versão nova tem só 1 m² **Então** a aprovação é recusada e nada muda. Peça entregue também não pode sair.
Teste: `VersoesDoOrcamentoContratoTest`.

Status: 🧪

### UC-CVVER-04 · OS encerrada não abre versão nova · `must`

**Dado** uma OS entregue ou cancelada **Quando** peço para mudar **Então** é recusado.
Teste: `VersoesDoOrcamentoContratoTest`.

Status: 🧪

### UC-CVVER-05 · Orçamento perdido, com motivo · `should`

**Dado** um orçamento em aberto **Quando** marco como perdido e escolho o motivo **Então** ele encerra e o link do cliente para de funcionar. Orçamento já encerrado não muda.
Teste: `VersoesDoOrcamentoContratoTest`.

Status: 🧪

## Regras de preço da gráfica (US-COMVIS-032 e 033, 2026-12-24)

> Origem: lista de casos da gráfica pequena pedida pelo [W]. Nasce desligado por empresa. Conta à mão × soma do banco em cada caso `[V0]`.

### UC-CVREG-01 · Desligada, nada muda · `must` `[V0]`

**Dado** a função desligada e regras já cadastradas **Quando** calculo um orçamento **Então** a conta e os campos são os de sempre, e o cadastro de regras responde 404.
Teste: `RegrasDePrecoContratoTest` · `tests/js/cv-regras-de-preco.test.tsx`.

Status: 🧪

### UC-CVREG-02 · Faixa de m² · `must` `[V0]`

**Dado** faixas a partir de 20 e de 50 m² **Quando** a peça alcança mais de uma **Então** vale a maior; o preço digitado na mão ganha da faixa.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-03 · Contrato do cliente · `must` `[V0]`

**Dado** preço combinado com um cliente, com validade **Quando** o orçamento é dele **Então** vale o contrato, na frente da faixa; vencido, volta a tabela.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-04 · Preço por quantidade de peças · `must` `[V0]`

**Dado** etiqueta a 2,00 e, a partir de 100, a 1,20 **Quando** peço 99 e 100 **Então** saem 198,00 e 120,00.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-05 · Preparo, dificuldade, impressão, urgência e pedido mínimo · `must` `[V0]`

**Dado** as regras cadastradas **Quando** escolho corte difícil e urgência numa peça pequena **Então** cada uma soma como linha da peça, o pedido mínimo completa, e a OS nasce com o mesmo total.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-06 · Margem mínima · `must` `[LGPD]`

**Dado** margem mínima de 45% **Quando** quem não cuida do custo salva abaixo dela **Então** é recusado, sem mostrar custo nem margem; quem cuida do custo salva.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-07 · Cliente traz o material · `must` `[V0]`

**Dado** o preço só de aplicação no cadastro **Quando** marco que o cliente traz o material **Então** cobra a área da peça por esse preço, com custo de material zero; sem o preço cadastrado, diz o que falta.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-08 · Chapa inteira e sobra · `must` `[V0]`

**Dado** material vendido em chapa **Quando** as peças não fecham a chapa **Então** cobra as chapas inteiras, girando a peça se couber melhor, e mostra a sobra.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-09 · Instalação por componente · `must` `[V0]`

**Dado** valor do km, da hora, da altura e do andaime **Quando** preencho a visita **Então** o servidor soma cada parte e o total vira a instalação do orçamento.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-10 · Medida que parece centímetro · `should`

**Dado** uma peça de 120 × 80 m **Quando** calculo **Então** aparece o aviso, e o orçamento segue.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-11 · Modelo de produto · `must` `[V0]`

**Dado** um modelo de fachada com lona, estrutura e elétrica **Quando** informo a medida do trabalho **Então** as peças entram prontas na calculadora, com o preço do dia.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-12 · Nada de outra empresa · `must` `[T0]`

**Dado** regra, material, cliente e modelo da empresa 99 **Quando** a 98 tenta usar **Então** é 404 ou recusado, e a conta não muda.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-13 · Regra que não fecha é recusada · `should`

**Dado** uma regra sem material, com forma de cobrar errada ou validade invertida **Quando** gravo **Então** a mensagem diz o campo.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-16 · Quem produz não vê a linha que é só preço · `must` `[V0]`

**Dado** uma peça de 50,00 com impressão de 20,00 e pedido mínimo de 400,00 **Quando** salvo e reabro **Então** o total volta 400,00 com 50,00 de peças e 350,00 de acabamentos e regras; na OS, "O que produzir" lista a impressão, e não o mínimo, a urgência nem o preparo.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-15 · Serviço próprio no orçamento · `should` `[V0]`

**Dado** retirada de adesivo por m² e descarte fixo no cadastro de acabamentos **Quando** escolho os dois na peça **Então** entram no total e na OS, sem função nenhuma ligada.
Teste: `RegrasDePrecoContratoTest`.

Status: 🧪

### UC-CVREG-14 · A tela mostra a conta do servidor · `must` `[V0]`

**Dado** a função ligada **Quando** mudo uma medida ou escolha **Então** a tela confere sozinha e o total é o do servidor; digitar o preço desliga a regra na peça.
Teste: `tests/js/cv-regras-de-preco.test.tsx`.

Status: 🧪

## Backlog — prosa honesta, sem id (ainda não é UC)

> Cada item aqui tem contrato em **uma fonte só**, ou não tem código. Vira UC quando ganhar
> implementação **e** teste que o cite — nunca antes (G-2 / [proibicoes §5](../../../../memory/proibicoes.md) 2026-07-16).

- `[BACKLOG]` **Anexar o PDF direto na conversa do WhatsApp.** O PDF existe desde 2026-12-11
  (UC-CVPDF-01/02) e a página do link tem o botão; o WhatsApp recebe o link, não o arquivo. SDD §5.4.2.
- `[BACKLOG]` **Seed da tributária CNAE 1813 + wizard de onboarding.** Os NCM/CFOP do ramo (4911.10,
  4911.99, 3919, 7610, 9405 · 5101/5102/5933/5949) não são populados por nada. SDD §6 CU-CV-10 itens 2-3.
- `[BACKLOG]` **Migrar o `<select>` nativo da linha de item pro `<Select>` do DS.** Resíduo declarado
  no próprio `.tsx` com `eslint-disable` justificado. ⚠️ ao fazer, usar
  [`<SafeSelectItem>`](../../../../memory/requisitos/_DesignSystem/SAFE-SELECT-ITEM.md) — `value=""`
  derruba o render inteiro ([proibicoes §5](../../../../memory/proibicoes.md) 2026-06-29).
- `[BACKLOG]` **`RUNBOOK-comunicacao-visual-index.md`.** Não existe; o hook MWART bloqueia Edit no
  `.tsx` até criar. SDD §9 D-5.
- `[BACKLOG]` **Dicionário de domínio do vertical.** Sem `memory/dominio/comunicacao-visual.md` o
  módulo fica fora do `dominio-gate` (G-4, required) — os enums do schema não têm fonte única. SDD §9 D-6.

## Orçamento da fachada, letra caixa e luminoso (US-COMVIS-066 e 067)

### UC-CVFAC-01 · Letra caixa por letra · `must` `[V0]`

**Dado** preços a partir de 10, 40 e 80 cm **Quando** orço 8 letras de 45 cm **Então** vale a faixa de 40 e a proposta não mostra m².
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-02 · Painel e estrutura juntos · `must` `[V0]`

**Quando** a peça leva estrutura por metro **Então** o painel cobra por m² e a estrutura por metro, no mesmo orçamento.
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-03 · Barras inteiras · `must` `[V0]`

**Dado** barra de 6 m **Quando** a estrutura pede 13 m **Então** cobra 3 barras e diz a sobra.
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-04 · Luminoso com módulos e fonte · `must` `[V0]`

**Quando** informo a área **Então** calcula os módulos e escolhe a fonte mais barata que aguenta com folga.
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-05 · Envelopamento por veículo e parte · `must` `[V0]`

**Quando** escolho o tipo do veículo e a parte **Então** o preço vem do cadastro.
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-06 · Munck, noite e outra cidade · `must` `[V0]`

**Quando** informo dias de equipamento, horário, diárias e noites **Então** cada um entra na instalação, com o adicional só sobre a mão de obra.
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-07 · O que fica por conta do cliente · `must`

**Quando** escrevo ponto de energia ou licença **Então** aparece na página do cliente e no PDF.
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-08 · Três opções no mesmo link · `must`

**Dado** três opções **Quando** o cliente aceita uma **Então** as outras se encerram e só uma vira OS.
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-09 · Desligada, a conta não muda · `must` `[V0]`

**Dado** as funções desligadas **Quando** calculo **Então** o resultado é o de antes.
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-10 · A peça oferece letra, veículo e estrutura · `should`

**Dado** regras cadastradas **Quando** abro a peça **Então** escolho como ela é cobrada, uma linha por família de letra.
Teste: `tests/js/cv-fachada-e-veiculo.test.tsx`.

Status: 🧪

### UC-CVFAC-11 · Noite e diária só com regra · `should`

**Dado** a empresa sem regra de viagem **Então** os campos não aparecem.
Teste: `tests/js/cv-fachada-e-veiculo.test.tsx`.

Status: 🧪

## UC-CVAUT-08 · A IA lê o pedido do cliente · `should` `[T0]`

**Dado** a mensagem, a foto ou o PDF do cliente **Quando** peço para ler **Então** as peças entram na calculadora para conferir; medida que não estava escrita fica em branco, material só da minha empresa, e nada é gravado.
Teste: `AutomacaoDaGraficaContratoTest` · `tests/js/cv-automacao.test.tsx`.

Status: 🧪

## Envelopamento no roteiro padrão (24/12)

### UC-CVENV-09 · As etapas do veículo · `must`

**Dado** o roteiro de envelopamento definido **Quando** o veículo chega **Então** a OS passa a ter limpar, desmontar, aplicar, montar e conferir.
Teste: `OsRoteiroPadraoContratoTest`.

Status: 🧪

### UC-CVENV-10 · Criar o roteiro num toque · `must`

**Dado** o envelopamento ligado **Quando** toco em criar **Então** o roteiro do veículo nasce e já fica escolhido; desligado, nada aparece.
Teste: `tests/js/cv-roteiro-padrao.test.tsx`.

Status: 🧪

## Letra caixa na calculadora (24/12)

### UC-CVFAC-13 · Letra caixa sem preço por m² · `must` `[V0]`

**Dado** uma peça cobrada por letra, sem preço por m² **Quando** informo altura e quantidade **Então** a tela soma pela faixa da altura, mostra "por peça" no lugar da área e deixa conferir e salvar. Antes o botão ficava preso, e o valor aparecia em cima da área.
Teste: `tests/js/cv-regras-de-preco.test.tsx`.

Status: 🧪

### UC-CVFAC-14 · A prévia cobra o que o servidor cobra · `must` `[V0]`

**Dado** uma lona de 5 × 3 m maior que a bobina e 50 adesivos abaixo do mínimo por peça **Quando** monto o orçamento **Então** a tela já soma a emenda, o mínimo e a perda do material enquanto digito, e conferir não muda o total. Conferido, todas as linhas mostram a conta do servidor. Antes a tela dizia um total e o servidor outro, quase o dobro, na frente do cliente.
Teste: `tests/js/cv-acabamentos-orcamento.test.tsx` · `ContratoTelaOrcamentoTest`.

Status: 🧪

## Percurso da gráfica: orçamento (2026-12-25)

### UC-CVACB-06 · O acabamento acompanha a peça · `must` `[V0]`

**Dado** duas faixas de 3 × 1 m com 16 m de bainha (a volta) e 16 ilhós digitados **Quando** passo para três faixas, também num orçamento reaberto ou na versão 2 **Então** a bainha vai sozinha para 24 m; o ilhós, que alguém digitou, fica em 16 com o aviso de que não bate mais e os botões "Usar 24" e "Manter 16". Nada gravado muda sem a pessoa mexer na peça. Antes os dois ficavam na conta antiga, sem aviso, e o orçamento saía mais barato.
Teste: `tests/js/cv-acabamentos-orcamento.test.tsx`.

Status: 🧪

### UC-CVACB-07 · Ilhós sem número · `must` `[V0]`

**Dada** a função "Ilhós a cada 50 cm" ligada e o ilhós escolhido sem digitar a quantidade **Então** a tela põe 1 a cada 50 cm na volta da peça, diz isso ao lado e manda esse número ao servidor. **Dada** a função desligada **Então** segue um ilhós por peça. Desde 2026-12-30 a função nasce ligada em quem tem o pacote e nunca escolheu (US-COMVIS-089).
Teste: `tests/js/cv-acabamentos-orcamento.test.tsx` · `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVACB-08 · A medida da visita leva o acabamento junto · `must` `[V0]`

**Dado** uma peça com bainha na volta, ilhós a cada 50 cm (na empresa que ligou) e cantoneira digitada **Quando** a visita traz outra medida **Então** a bainha e o ilhós vão para a medida nova e a cantoneira fica; a prévia mostra o antes e o depois.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVNUM-02 · Número em português em qualquer navegador · `must` `[V0]`

**Dado** o navegador em inglês **Quando** digito "1,5", "1.5" ou "1.200,50" em medida, quantidade ou dinheiro **Então** vale um e meio, um e meio e mil e duzentos e cinquenta centavos; ao sair, o campo mostra o que valeu. "1.200" é mil e duzentos, e uma medida assim pede para conferir. Passar pelo campo sem mudar não conta como mudança. Antes "1,5" virava 15.
Teste: `tests/js/cv-acabamentos-orcamento.test.tsx` · `tests/numberPtBR.test.ts`.

Status: 🧪

### UC-CVFAC-15 · Mais uma opção leva a visita já paga · `must` `[V0]`

**Dado** um orçamento de 400,00 com 80,00 da visita paga e mais 20,00 dados pelo vendedor **Quando** crio mais uma opção, da primeira ou da segunda **Então** ela nasce com o desconto de 80,00, e só ele; "Repetir", que é pedido novo, não leva desconto. Quem tirou a taxa do desconto à mão não a vê voltar. Antes o cliente pagaria a visita duas vezes se escolhesse a outra opção.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVREG-17 · Trocar o cliente refaz a conta · `must` `[V0]`

**Dado** as regras de preço ligadas e a conta já conferida **Quando** escolho outro cliente **Então** a tela confere de novo, porque ele pode ter preço de contrato.
Teste: `tests/js/cv-cliente-orcamento.test.tsx`.

Status: 🧪

### UC-CVREG-23 · Salvar logo depois de mudar grava · `must`

**Dado** as regras de preço ligadas **Quando** mudo um campo e clico "Salvar orçamento" antes de a tela conferir sozinha **Então** o orçamento é gravado com a conta que o servidor devolveu ao Salvar, numa conferência só. A conferência automática espera a que está em curso e não confere de novo o que já foi gravado.
Antes a automática passava na frente, a resposta do Salvar era descartada e nada era gravado, sem aviso: a tarefa T4 da medição por tarefa travou assim em 2026-12-30, com a função ligada por padrão.
Teste: `tests/js/cv-regras-de-preco.test.tsx` · `e2e/usabilidade-tarefas/tarefas.spec.ts` (T4).

Status: 🧪

### UC-CVOS-12 · Aprovar travado diz o que falta · `must`

**Dado** um orçamento sem cliente, ou que ainda espera a aprovação do comercial ou do financeiro **Quando** abro **Então** "Aprovar e criar OS" fica travado e a tela diz o motivo e quem já aprovou, antes do clique. Quando a outra pessoa aprova, o botão libera sem recarregar a página. Sem cliente o link ainda pode ser gerado; faltando aprovação, não.
Teste: `tests/js/cv-aprovar-e-lista.test.tsx` · `CombinadoMediaEGrandeContratoTest`.

Status: 🧪

### UC-CVOS-13 · A OS criada abre daqui, e a versão nova diz que muda a OS · `must`

**Dado** um orçamento aprovado **Quando** a OS nasce **Então** aparece "Abrir a OS" com o número, e a lista ao lado muda para aprovado. **Dado** a versão 2 de um pedido que já tem OS **Então** o botão é "Aprovar e mudar a OS" e o aviso diz "atualizada com a versão 2", não "criada".
Teste: `tests/js/cv-aprovar-e-lista.test.tsx`.

Status: 🧪

### UC-CVVER-06 · A versão nova já nasce com os arquivos da OS · `must`

**Dado** uma OS com arte anexada **Quando** abro uma versão nova **Então** a arte já está nela, inclusive a que foi anexada direto na OS. Aprovar não repete o arquivo na OS, e tirar da versão não apaga o arquivo que a OS usa.
Teste: `VersoesDoOrcamentoContratoTest`.

Status: 🧪

### UC-CVFAC-16 · O cliente não vê a receita da estrutura · `must`

**Dado** uma fachada com quantas barras comprar e a sobra **Quando** o cliente abre o link ou o PDF **Então** ele vê o nome da estrutura e o valor, sem barras nem sobra; a gráfica continua vendo tudo.
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVFAC-17 · A letra caixa tem custo e a margem aparece · `must` `[V0]`

**Dada** a regra de letra caixa, ou de parte de veículo, com o custo de cada uma **Quando** monto o orçamento **Então** o custo é a quantidade vezes o custo da faixa que vale, a margem do orçamento aparece, a margem mínima confere, e o lucro da OS conta a letra pelo custo previsto. Sem o custo, a margem segue escondida e a tela diz onde informar. Quem não cuida do custo não o recebe.
Teste: `OrcamentoDaFachadaContratoTest` · `tests/js/cv-regras-de-preco.test.tsx`.

Status: 🧪

### UC-CVSAL-11 · A lista mostra o cliente e acha qualquer orçamento · `must`

**Dado** muitos orçamentos salvos **Quando** abro a lista **Então** cada cartão mostra cliente, número, opção, versão, situação, valor e o link da OS, e cabe em tela estreita. **Quando** busco por cliente ou número **Então** o servidor procura em todos os da empresa, não só nos últimos, e nunca nos de outra. O perdido diz o motivo em português.
Teste: `OrcamentoSalvarReabrirContratoTest` · `tests/js/cv-aprovar-e-lista.test.tsx`.

Status: 🧪

### UC-CVARQ-08 · Arte grande entra até 50 MB · `must`

**Dado** uma arte de 49 MB **Quando** anexo **Então** ela entra; acima de 50 MB a tela e o servidor recusam dizendo o limite. Vários arquivos vão um por vez, para um grande não derrubar os outros.
Teste: `OrcamentoArquivosContratoTest` · `tests/js/cv-aprovar-e-lista.test.tsx`.

Status: 🧪

### UC-CVSAL-12 · O orçamento reaberto diz por que cobra mais que a área · `should`

**Dado** um orçamento salvo com perda ou mínimo por peça **Quando** reabro **Então** a peça diz a área cobrada e o motivo ("Cobrado por 4,62 m² (10% de perda do material)"), sem precisar conferir. Se o cadastro mudou e a conta de hoje não dá o valor gravado, a frase não aparece.
Teste: `tests/js/cv-aprovar-e-lista.test.tsx`.

Status: 🧪

### UC-CVFAC-18 · Serviço sem medida fica por unidade · `should` `[V0]`

**Dado** um serviço vindo do contrato, sem material e sem medida **Então** o orçamento diz "por unidade", e não 1 m²; o valor é o mesmo.
Teste: `tests/js/cv-aprovar-e-lista.test.tsx`.

Status: 🧪

### UC-CVFAC-19 · O serviço por unidade não fala em m² · `should`

**Dado** o serviço sem medida (UC-CVFAC-18) **Então** a coluna do valor se chama "Preço" e "Como cobra" diz "Cobra por unidade". Com medida, volta a R$/m².
Teste: `tests/js/cv-aprovar-e-lista.test.tsx`.

Status: 🧪

<!-- REVALIDAÇÃO 2027-01-02 (G-6), por leitura do diff: em `Index.tsx` só mudou o cabeçalho do cartão, que quebra de linha no celular. Nenhum UC foi reexecutado. -->
