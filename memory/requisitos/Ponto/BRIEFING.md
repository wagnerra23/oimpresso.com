---
id: requisitos-ponto-briefing
module: Ponto
status: parcial
updated_at: "2026-12-14"
distilled_at: "2026-12-14"
distilled_by: "manual [C] — redestilação PARCIAL (2026-12-14): só a seção nova **Listas no servidor (onda F backend)** foi escrita, contra o PR da branch claude/onda-f-backend-ponto. O resto do corpo NÃO foi re-lido. Antes: redestilação PARCIAL (2026-10-26): só §Capacidades canon (Entregue + Backlog) foi re-lida, contra os PRs do fechamento, app, conformidade, AFD e AEJ. O resto do corpo NÃO foi re-lido. Antes: redestilação PARCIAL (2026-10-19): só a seção nova **App Links** foi escrita, contra o #9583 (o assetlinks.json do Ponto passa a publicar também o app Fisio). O resto do corpo NÃO foi re-lido. Antes: redestilação PARCIAL (2026-10-08): só a linha **Apuracao HE 100%** do §Wip foi re-lida, contra o #9066 (feriado do HRM na apuração). O resto do corpo NÃO foi re-lido. Antes: redestilação PARCIAL (2026-09-28): só a linha de **importação AFD** de §Capacidades foi re-lida, contra os PRs #7992/#8011/#8024/#8036 (saiu de Wip para pronto). O resto do corpo NÃO foi re-lido. Antes: redestilação PARCIAL (2026-09-23): só a linha **Frontend** de §Stack e arquitetura foi re-lida, contra a remoção das 25 Blades mortas (thread 11 do playbook). O resto do corpo segue nos retratos abaixo e NÃO foi re-lido. Antes: redestilação PARCIAL (2026-09-15): UMA seção re-lida contra conhecimento novo — §Capacidades canon/Backlog ganhou o **Fechamento de competência** a partir da US-PONTO-015, com as 3 restrições [W] de 2026-09-14 e o estado medido (domínio inexistente em `origin/main`). O RESTO do corpo NÃO foi re-lido: §Cobertura de teste e §Atributos fantasma seguem no retrato de 2026-09-05 (PR #6802), §Contratos de tela no de 2026-08-21, e as demais no de 2026-07-27 (PR #4865). Gatilho: o `distiller_freshness` do sdd-scorecard acusou a porta 10d atrás dos eventos do módulo — eu adicionei a US e não refleti aqui; re-carimbar sem re-ler seria gaming."
---

# BRIEFING — Modules/Ponto

## Listas no servidor (onda F backend) — estado em 2026-12-14

Busca, filtro e ordem das listas **Espelho, Banco de horas, Importações, Intercorrências e
Colaboradores** passaram a valer para todas as páginas, no servidor (só leitura, ordem por lista
permitida, paginação que mantém os filtros). O aviso "só a página carregada" da onda F (#12356) saiu.
- **Espelho:** coluna *Divergências no mês* e filtro *Só com divergência*, lidos das apurações já
  gravadas em estado divergência — nenhuma apuração é recalculada.
- **Banco de horas:** os totais do topo seguem sendo da empresa toda (a busca não mexe neles).
- **Colaborador (editar):** a prop `escalas` traz `permite_banco_horas`; o switch de banco de horas
  fica travado, com o motivo, quando a escala não permite (quem já usa só pode desligar).
- **Relatórios:** o gerador é síncrono (não há job); a tela baixa o arquivo sem sair dela e mostra
  erro, falta de permissão, indisponível, sem conexão e tempo esgotado (60 s).
- Contrato: `ListasFiltroServidorContratoTest` (lane `ponto-pest.yml`) + `tests/js/ponto-onda-f-backend.test.tsx`.
  Nenhuma regra de marcação, apuração, banco de horas, HE, tolerância ou fechamento mudou.

## App Links — estado em 2026-10-19

O `/.well-known/assetlinks.json` é servido pelo Ponto (`AppLinksController`) e passou a declarar
**dois** apps: o de ponto (pacote e fingerprints pelo env de produção, como antes) e o **oimpresso
Fisio** (`com.oimpresso.fisio`, TWA do portal do paciente), configurado em
`pontowr2.app_links.outros_android`. App sem pacote ou sem fingerprint válido fica fora; nenhum
válido = 404. O Fisio entrou só com a upload key do oimpresso-app — falta a app signing key do
Play Console, que só existe depois do primeiro envio.

## Contratos de tela — estado em 2026-08-21

Os contratos de tela do Ponto (mecanismo v1 — [RUNBOOK-contrato-de-tela](../_DesignSystem/RUNBOOK-contrato-de-tela.md),
decidido na [ADR 0290](../../decisions/0290-fidelity-lock-v0-recusado.md); o princípio da catraca semântica vem da
[ADR 0286 §5](../../decisions/0286-channel-health-corroborado-por-mensagem-real.md), cujo tema principal é outro) desceram em
2026-08-21 por decisão [W] (**opção B**: entram só os contratos cujo alvo existe). `ponto-fechamento`
e `ponto-rep-p` ficaram **retidos** — suas telas (`Fechamento.tsx`, `Conformidade.tsx`, `RepP.tsx`,
`RepP/Validacao.tsx`) não existem e dependem de decisões [W] em aberto.

Os 2 que entraram nasceram **vermelhos por desenho**, com o conserto nomeado: o F3 das duas telas.
Medido com `node scripts/contrato-de-tela.mjs --contract <c>`:

| Contrato | Alvo | Ao descer (21/08) | Natureza do F3 |
|---|---|---|---|
| `ponto-painel` | `Ponto/Dashboard/Index.tsx` | ❌ 12 (4 âncoras + 8 copies) | **renomear copy** — as seções existiam e as props já chegavam; só `painel-nota-fechamento` custou backend (`divergencias_mes`) |
| `ponto-espelho` | `Espelho/Show.tsx` + `Index.tsx` | ❌ 26 (5 âncoras + 21 de 29 copies) | **construir** — as 21 copies estavam ausentes nos dois arquivos |

⚠️ **Consequência operacional que vale saber:** o job `Contratos de tela (fidelidade + intenção)` varre **todos**
os `*.contract.json` do repo sempre que qualquer `.tsx` muda. Enquanto um contrato do Ponto estiver
vermelho, ele aparece em **todo PR de UI do projeto**, não só nos do Ponto. Ele **não** está entre os
required (medido em 2026-08-21 na união `classic_protection.contexts ∪ rulesets.contexts`), logo não
bloqueia merge — mas é ruído que treina o time a ignorar gate.

### RUNBOOKs (F1) — 2026-08-21

O módulo não tinha nenhum RUNBOOK, e o hook `block-mwart-violation` barra `Edit`/`Write` em Page sem
ele (único enforcement de RUNBOOK desde a ADR 0271 onda 2, **sem override**). Criados:

- [`RUNBOOK-dashboard.md`](RUNBOOK-dashboard.md) — cobre `Ponto/Dashboard/Index`
- [`RUNBOOK-espelho.md`](RUNBOOK-espelho.md) — cobre `Ponto/Espelho/Show` e `Index`

O do Espelho carrega o que essa tela tem de diferente das outras do projeto: é **documento legal**
(Portaria MTP 671/2021 Art. 85), a copy é **paridade com o Blade** que já roda (não redação nova),
expõe **CPF e PIS** em tela, e duas strings do contrato usam **MINUS SIGN U+2212** — que o olho não
distingue de hífen e o gate compara exato.


> 1-pager executivo do modulo de ponto eletronico do oimpresso.
> **Audiencia:** Wagner (dono), Eliana (advogada/LGPD-CLT), Felipe/Maiara (suporte+dev), Luiz (dev IA-pair).
> **Atualizar a cada PR que altere capacidades/diferenciais.** Skill `brief-update` Tier B auto-ativa.

## Wave 18 RETRY (2026-05-16) — saturação D1/D5/D8

- **D1 Multi-tenant:** `EscalaTurno` recebeu trait `BelongsToBusinessViaParent` (parent = Escala via `escala_id`). Demais 10 Entities Ponto já tinham `HasBusinessScope` (Waves 11+18). **Marcação preservada APPEND-ONLY** (Portaria 671/2021 — `update()`/`delete()` lançam `RuntimeException`).
- **D5 Cliente:** `CustomerJourneyTest` (Wave 15) cobre jornada completa funcionário: 4 marcações dia + anulação correta (nova marcação com `ORIGEM_ANULACAO`+`marcacao_anulada_id`, original intacta) + cross-tenant biz=1 vs biz=99.
- **D8 Segurança:** novo `StoreEscalaRequest` (FormRequest) valida limites CLT Art. 58/59/7º (jornada ≤12h, semana ≤44h, tipos canônicos). Validação centralizada (SoC) + 8 cenários Pest sem touch DB.

## Em uma frase

Ponto eletronico CLT-compliance (Portaria MTP 671/2021) com **marcacao append-only imutavel + workflow de intercorrencias + banco de horas com saldo auditavel**, multi-tenant Tier 0, integravel com eSocial.

## Mercado e posicionamento

| Concorrente | Stack | Forca | Onde oimpresso ganha |
|---|---|---|---|
| **Tangerino** | SaaS BR maduro | UX simples, integracao Folha | Modular (junto com financeiro/NFe/Jana IA — sem 3 fornecedores) |
| **Pontotel** | SaaS BR | Reconhecimento facial | Multi-tenant Tier 0 IRREVOGAVEL (LGPD por design) + Jana IA classificando intercorrencia |
| **Sentinela** | SaaS BR | Compliance MTE forte | Stack moderna (Laravel 13 + React 19), append-only auditavel via SHA-256 chain |
| **Replicon** | Global enterprise | Multi-pais | Preco BR + dominio CLT/Portaria 671 nativo (nao adaptado) |

## Stack e arquitetura

- **Backend:** `Modules/Ponto/` (nWidart) — Laravel 13.6 + PHP 8.4
- **Entities (10):** Marcacao, Intercorrencia, BancoHorasMovimento, BancoHorasSaldo, ApuracaoDia, Colaborador, Escala, EscalaTurno, Rep, Importacao
- **Controllers (12):** Aprovacao, BancoHoras, Colaborador, Configuracao, Dashboard, Data, Escala, Espelho, Importacao, Install, Intercorrencia, Relatorio
- **Append-only:** `ponto_marcacoes` (trigger MySQL + Eloquent override), `ponto_banco_horas_movimentos` (Eloquent override)
- **Frontend:** React 19 + Inertia v3 — as 21 renders dos controllers são Inertia (`resources/js/Pages/Ponto/`). Única view Blade viva: `reports/espelho-pdf.blade.php`, o PDF do espelho (`ReportService::espelhoPdf`, `PDF::loadView`). As 25 Blades legadas e o nav AdminLTE `layouts/module.blade.php` saíram em 2026-09-23 (thread 11 do playbook; histórico em `git show 1061dbf2e:Modules/Ponto/Resources/views/`).
- **IA:** `IntercorrenciaAIClassifier` sugere tipo de intercorrencia via Jana/laravel-ai

## Capacidades canon

✅ **Em prod (biz=1 WR2 interno):**
- REP-P web (marcacao com 1 clique + geolocalizacao + IP + hash encadeado)
- Workflow intercorrencia RASCUNHO→PENDENTE→APROVADA→APLICADA
- Banco horas com saldo + 5 tipos de movimento append-only
- Apuracao dia (ApuracaoDia entity + service parcial)
- AI classifier de intercorrencia (Jana sugere tipo)
- Intercorrencia e marcacao do celular fora do local esperando o gestor viram cartao da Jana que so avisa, com nome e data; a decisao continua em `/ponto/aprovacoes` (UC-MOTOR-520, 521 e 525)
- Imutabilidade `ponto_marcacoes` via trigger MySQL
- Importacao AFD nos 2 leiautes, detectados pelo formato do registro (estado em 2026-09-28): **671/2021** leiaute "004" (tipos 1/3/7/9 + assinatura, colaborador por CPF) e **1510/2009** (cabecalho, marcacao e trailer nas posicoes do Anexo I, colaborador pelo PIS comparado por digitos). CRC-16 e hash SHA-256 encadeado do REP-P divergentes viram **aviso** no log da importacao, nunca rejeicao (decisao [W] 2026-09-28). Contrato: `AfdLeiaute671ContratoTest` (13 casos; em 2026-09-28 executados na lane `PHP / Pest (Ponto · MySQL)` do #8024). PRs #7992 · #8011 · #8024 · #8036. ⚠️ Premissa nao confirmada: a norma nao diz o separador dos campos do hash do tipo 7 — so um AFD de REP-P real confirma

🟡 **Wip:**
- Apuracao HE 100% (feriados/domingos — Art. 7o XVI CF/88) parcial. **Feriado entregue em 2026-10-08 (#9066, issue #8200, D5 da ADR 0014):** a apuracao le `essentials_holidays` do HRM (empresa sem local ou local do usuario); no feriado nao ha falta, e o trabalhado vai para `he_feriado_minutos` (dobro, Sumula 146 TST), fora da HE de 50% e do banco de horas. Contrato: `FeriadoApuracaoContratoTest` (UC-FER-01..08). **Falta:** domingo/DSR trabalhado e a coluna no Espelho/relatorios

✅ **Entregue entre 2026-09-25 e 2026-10-19 (re-medido em `origin/main` 93d6a5d11c, 2026-10-26):**
- **Fechamento de competencia** — `ponto_competencias` append-only, `FechamentoService`, tela `/ponto/fechamento` e permissao `ponto.fechar` (#7985 · #7996 · #7998 · #7999, US-PONTO-015). O item do backlog abaixo e o retrato de 2026-09-15 e caducou.
- **App do colaborador** — tela `/ponto/mobile` e API `/ponto/api/*`: marcar, hoje, saldo (#8130), `me`, espelho do mes e tipos de intercorrencia (#8481), lembrete por push (#8432 · #8434). Cobre o "espelho self-service" do backlog abaixo.
- **Painel de conformidade CLT** — `/ponto/conformidade`, so leitura (#7994, US-PONTO-016).
- **AFD do REP-P** por colaborador (#8224) e **AEJ** leiaute 002 do empregador (#8242, ADR 0420). Os dois recusam sem a identidade legal configurada e saem **sem** `.p7s`. O AFDT saiu do catalogo (formato da Portaria 1510/2009).

❌ **Backlog (gap auditoria 35/100, conferido em 2026-10-26):**
- ~~Geracao AFDT pra fiscalizacao MTE~~ — substituido pelo AFD 671 + AEJ (acima)
- Comprovante PDF por marcacao (art. 79-80 Portaria 671, US-PONTO-010) — **ainda ausente**; depende do registro no INPI e do e-CNPJ A1 ([LEGAL-REP-P](LEGAL-REP-P-portaria-671.md) §3 item 5)
- Assinatura CAdES `.p7s` do AFD e do AEJ — **ausente**; depende do e-CNPJ A1 e de ADR nova (ADR 0413 D2)
- ~~Espelho ponto colaborador self-service~~ — entregue no app (acima). A **ciencia/assinatura do espelho pelo colaborador** segue ausente
- Integracao eSocial (card "Eventos eSocial" do catalogo de relatorios segue `disponivel: false`)
- Relatorios Horas Extras, Banco de Horas e Atrasos/Faltas — cards no catalogo, `disponivel: false` (exportacao para folha e contabilidade)
- ~~Dashboard RH com cards~~ — `Ponto/Dashboard` existe (contrato `ponto-painel`)
- **Fechamento de competencia** — ENTREGUE, ver acima. Retrato de 2026-09-15, preservado: (US-PONTO-015, 2026-09-15) — tela e dominio **NAO existem**: zero
  tabela/entity/service/rota (medido em `origin/main`). O que existe sao **3 restricoes [W] de
  2026-09-14**, vindas do `ponto-fechamento.jsx` do handoff 19: **D1** sem "Reabrir" na v1 · **D2**
  consolidar registra nome+data **sem assinatura digital** · **D4** o fechamento **nao** gera arquivo
  fiscal (sai por Relatorios). Restricao nao e especificacao: a US nasceu `blocked_by` decisao [W]
  sobre o que "fechar" faz com as marcacoes, granularidade (colaborador x empregador), permissao e
  intercorrencia pos-fechamento.

## Compliance / leis aplicadas

- **CLT** Art. 58 §1o (tolerancia 10min), Art. 59 (HE + banco horas), Art. 66 (interjornada 11h), Art. 71 §1o (intrajornada 1h se >6h), Art. 74 §2o (>20 empregados obrigatorio)
- **Portaria MTP 671/2021** Anexo I (AFDT, hash chain, comprovante QR, fiscalizacao online)
- **LGPD** Art. 7o II (base legal cumprimento obrigacao legal)
- **CF/88** Art. 7o XVI (adicional 50% HE)

## Tier 0 IRREVOGAVEL

- ⛔ **Marcacao append-only** — `Marcacao::update()` lanca exception, trigger MySQL bloqueia DELETE/UPDATE. Pra corrigir, criar `origem=ANULACAO` apontando original via `marcacao_anulada_id` (lei Portaria 671)
- ⛔ **business_id scope obrigatorio** em todas Models de negocio (ADR 0093)
- ⛔ **Jobs assincronos** sempre recebem `$businessId` no constructor — `session()` nao funciona em fila
- ⛔ **PIIs reais** (CPF/CNPJ colaborador) NUNCA em log/PR/commit — usar `PiiRedactor`

## Cobertura de teste

| Test | Cobertura | Status |
|---|---|---|
| `MultiTenantIsolationTest` (legacy class-style + PontoTestCase) | Rotas GET + session scope | ✅ existente |
| `MultiTenantAppendOnlyTest` (Pest functional) | Append-only Marcacao + BancoHorasMov + Intercorrencia scoped | ✅ adicionado Wave Massive 2026-05-16 |
| `CrossTenantMarcacaoTest` (Pest functional) | Anti-vazamento bidirecional biz=1↔biz=99 + JOIN ANULACAO | ✅ adicionado Wave Massive 2026-05-16 |
| `AprovacaoTest` / `BancoHorasTest` / `DashboardTest` / `IntercorrenciaAIClassifierTest` / `ModuleManagerTest` / `SpatiePermissionsTest` / `TelasNavegacaoTest` | Smoke + workflow + permissoes | ✅ existentes |

> ⚠️ **O `✅` desta tabela e PRESENCA, nao EXECUCAO** (medido 2026-08-07, `origin/main`). A lane `PHP / Pest (Ponto · MySQL)` — **required** desde 2026-08-05 (ADR 0369) — seleciona por allowlist inline: **38 arquivos na arvore, 11 nomeados, 27 fora (71%)**. **Todos os 7 testes das 3 primeiras linhas desta tabela estao entre os 27 de fora** — incluindo `MultiTenantIsolationTest`, `MultiTenantAppendOnlyTest` e `CrossTenantMarcacaoTest`, que sao justamente os que defendem o Tier 0 append-only da Portaria 671/2021.
>
> Estar fora da lane de PR **nao** significa "nunca roda": a nightly do CT 100 (`ct100-fullsuite.sh` → `shards-plan --roots tests,Modules`) varre por diretorio. O que se pode afirmar com recibo e que **nenhum gate de merge os executa**. Qual deles hoje passa e **dado a medir**, um a um — nao presumir.
>
> **⟵ O paragrafo acima e o retrato de 2026-08-07 e CADUCOU. Remedido em 2026-09-05:** a arvore tem **41** arquivos `Modules/Ponto/Tests/**Test.php`, **39 na allowlist**, **2 fora** — e os 2 sao `Tests/Unit/ApuracaoServiceTest` e `Tests/Unit/MarcacaoServiceTest`. Os **10** testes nomeados na tabela acima, inclusive os tres guardas Tier 0 (`MultiTenantIsolationTest`, `MultiTenantAppendOnlyTest`, `CrossTenantMarcacaoTest`), estao **todos DENTRO** da lane — os ratchets de 2026-08-23 e 2026-08-24 fecharam o buraco de 71%. O texto anterior segue registrado por ser fato datado, nao apagado.
>
> **Estado da lane, tambem remedido em 2026-09-05:** ultimos 10 runs no `main` = **9 `success` · 1 `failure`**. A afirmacao anterior (*"`failure` nos 5 ultimos runs"*) era verdadeira em 2026-08-07 e e **falsa hoje** — o ultimo flaky conhecido (`SpatiePermissionsTest`, era `Gate::before`) caiu no [#6788](https://github.com/wagnerra23/oimpresso.com/pull/6788). **US-PONTO-014** segue aberta pelo que resta: a lane ainda seleciona por allowlist inline, nao por arvore-menos-quarentena.
>
> ⚠️ Afirmacao de estado de CI em tempo presente apodrece — quem quiser o numero de hoje roda `gh run list --workflow=ponto-pest.yml --branch main`, e quem quiser saber se a lane bloqueia merge le `governance/required-checks-baseline.json`, nunca esta linha ([proibicoes §5](../../proibicoes.md) 2026-07-16).

## Atributos fantasma — US-PONTO-012 FECHADA em 2026-09-05

O modulo tinha **4 instancias** do mesmo defeito: o controller lia um atributo que **nao existe** (nem coluna, nem accessor), o `?? 0` ou o `&&` do JSX escondia a ausencia, e a tela mentia em silencio. Nomeado pelo SDD §9 (D-1/D-8). As quatro leem a coluna real hoje, e cada uma tem UC provando:

| Instancia | Lia | Real | UC | Recibo |
|---|---|---|---|---|
| `EspelhoController` | `tem_divergencia` | `estado === DIVERGENCIA` | `UC-ESPSH-01` | pass · 6 assertions |
| `EscalaController@edit` | `entrada`/`saida`/`almoco_*` | `hora_*` | `UC-ESCF-01` | pass · 6 |
| `ImportacaoController@index` | `linhas_criadas` | `linhas_sucesso` | `UC-IMPIDX-03` | pass · 4 |
| `ImportacaoController@show` | idem | idem | `UC-IMPSH-04` | pass · 6 |
| `ImportacaoController@show` | `erro_mensagem` | `log` | `UC-IMPSH-05` | pass · 12 |

Os 5 no **mesmo** run [33942364334](https://github.com/wagnerra23/oimpresso.com/actions/runs/33942364334) da lane, todos com `assertions > 0` — `0 failed` sozinho nao prova execucao (LC-13).

O pior dos quatro nao era numero errado: era o `erro_mensagem`. Uma importacao AFD que **falhou** nao mostrava o motivo, entao ela **parecia bem-sucedida** — e a importacao e a origem rastreavel da marcacao (Portaria 671/2021 Anexo I). O conserto da leitura ja estava em prod; o que faltava era a prova, e ela nasceu no [#6802](https://github.com/wagnerra23/oimpresso.com/pull/6802).

## Nota auditoria (estado 2026-05-16)

**35/100 (Critico)** — gaps:
- D1 (compliance + capacidades core) 6/30 → AFDT generator + comprovante PDF QR + Espelho self-service
- D3 (cobertura Pest) 0/15 → multi-tenant + append-only adicionados Wave Massive 2026-05-16 (estimativa +8 pts)
- D5 (documentacao SPEC+BRIEFING+ADRs) 3/15 → SPEC + BRIEFING criados Wave Massive 2026-05-16 (estimativa +9 pts)

**Projecao pos-Wave Massive:** ~52/100 (Bom). Pra chegar a 80+ (Estado-da-arte): AFDT generator + eSocial + Espelho self-service + Dashboard RH.

## Cliente piloto

**WR2 Sistemas (biz=1)** — Wagner usa pra time interno. Pre-cliente externo (ainda nao oferecido a ROTA LIVRE biz=4 — vestuario nao precisa).

## Skills relacionadas

`preflight-modulo` (Tier A) · `multi-tenant-patterns` (Tier A) · `module-completeness-audit` (Tier B) · `comparativo-do-modulo` (Tier B)

## Atualizado

- **2026-10-26** — Exportação para a folha (US-PONTO-019): os cards Horas Extras, Banco de Horas e Atrasos e Faltas do catálogo geram CSV por competência, um colaborador por linha, lido da apuração (#9845). O eSocial segue indisponível.
- **2026-10-26** — Ciência do espelho (US-PONTO-020): o colaborador dá ciência do espelho de competência fechada pelo app ou pela aba "Meu espelho"; fica append-only com o SHA-256 do espelho visto (#9849 · #9854). Não é assinatura ICP.
- **2026-10-26** — Férias CLT (US-PONTO-018): `FeriasService` (aquisitivo, concessivo, dias pelo art. 130, vencidas pelo art. 137), tipo de licença do HRM marca "conta como férias" e a Conformidade lista férias vencidas como 7ª verificação (#9823 · #9829 · #9839). Sem 1/3 nem abono em dinheiro (vão com a folha).
- **2026-09-15** — US-PONTO-015 registra as 3 restrições [W] do Fechamento de competência (D1/D2/D4 do handoff 19). Sem código: a US nasce `todo` + `blocked_by` decisão [W]. A 4ª decisão do mesmo ciclo (**D3**, recusar grava anulação `ORIGEM_ANULACAO` sem alterar a marcação) **já estava implementada** — 14 arquivos, e os serviços de apuração excluem os registros de anulação.
- **2026-05-16** — Wave Massive: criado SPEC.md + BRIEFING.md + Pest multi-tenant append-only/cross-tenant (US-PONTO-007 + US-PONTO-008 status `done`)

## Fusões absorvidas (KL-E2)

Este módulo **absorveu** (fusão FUNDIR, KL-E2) a pasta tombstoneada **PontoWr2** — redireciona pra cá. As 12 US-PONT órfãs ficaram `status: historical` in-place com ponteiro pra Ponto. Ver [_TRIAGEM-IDENTIDADE-2026-06.md](../_TRIAGEM-IDENTIDADE-2026-06.md) §"Estado de execução E2/E3" (fusões FUNDIR, redirects #2750/#2757, fechamento #3653).

## Contrato de tela (SDD)

O módulo passou a ter **SDD** em [`SDD-espelho-e-jornada-v1.0.md`](SDD-espelho-e-jornada-v1.0.md) — §5 fluxos + §6 casos de uso — e `casos.md` por tela,
gerados pelo chip `sdd-from-source` ([ADR 0351](../../decisions/0351-sdd-from-source.md), PR #4865).

> **Contagem viva — não copiada aqui** (CU · UC · telas cobertas · onde a cadeia quebra):
> `node scripts/governance/requisitos-status.mjs Ponto`
>
> O painel derivado fica em [`_STATUS-GENERATED.md`](_STATUS-GENERATED.md). Número escrito à mão apodrece —
> este doc aponta para o dono, não restateia (proibições §5, 2026-07-17).
