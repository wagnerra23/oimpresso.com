---
id: resources-js-pages-fiscal-config-casos
casos: Configuração Fiscal · /fiscal/config
irmaos: Config.charter.md (lei) · memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md (§6 CU)
tecnica: Caso de uso = narrativa do operador + critério de aceite (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2027-01-01"
last_run_ci: "2027-01-01: perfil do SPED por empresa (UC-FCFG-41) e alíquotas da DAS por competência (UC-FCFG-42); os outros casos não mudam. Anterior: 2026-12-31: serviço e ISS pelo nome (UC-FCFG-38) e lojas que emitem pela tela (UC-FCFG-39) e o ISS de cada serviço (UC-FCFG-40); os outros casos não mudam. Anterior: 2026-12-28: confirmação da alíquota do Simples no card NFS-e (UC-FCFG-36); anexo e receita de 12 meses do Simples ficam sempre à vista (UC-FCFG-37); os outros casos não mudam. 2026-12-25: quadro Dados da empresa na nota (UC-FCFG-30 a 35); os outros casos não mudam. 2026-12-24: card Funções da nota (UC-FCFG-24) e Notas de teste na SEFAZ (UC-FCFG-25 a 28). Anterior: revalidado em 2026-12-21: a tela ganhou a alíquota do Simples da NFS-e (UC-FCFG-22, #12848), a série RPS que abre com 1 e o aviso de erro no topo do card (UC-FCFG-23, #12870); os outros UC não mudaram. UC-FCFG-01 a 20, 22 e 23 passaram no Pest do #12870 (runs 50825455359 e 50825455834); UC-FCFG-21 e a parte de vitest do 23, em vitest local. Anterior: revalidado em 2026-12-06 (UX Fiscal): upload do certificado ganhou aria-invalid/aria-describedby e role=alert no erro; texto da ajuda da senha em português; nenhum UC cita esses atributos. Anterior: 2026-12-01: a aba Ambiente ganhou o card da classificação RTC da NFS-e (cTribNac, NBS, CST, cClassTrib, cIndOp); UC-FCFG-20 nasce com NfseClassificacaoRtcTest, veredito da lane NFSe MySQL pendente do CI. UC-FCFG-13/14 relidos: o formulário de ambiente e prestador não mudou. Anterior: revalidado em 2026-11-24: título 'Certificado e configuração fiscal', como no protótipo (era 'Certificado & configuração'). O botão 'Substituir certificado' do formulário de upload ficou: o protótipo não tem esse formulário, logo é o protótipo que está atrás (PROTÓTIPO ATRASADO). Anterior: 2026-11-23: a tela ganhou a conferência do arquivo ao escolher (extensão + 100 KB), o aviso com o motivo real do erro e o status/selo 'expirado'; UC-FCFG-19 nasce com UploadCertificadoRequestTest, veredito da lane NfeBrasil pendente do CI. UC-FCFG-01..18 relidos: UC-FCFG-17 trata o tom da validade, não o texto do status; nenhum cita o campo de arquivo nem o aviso. 2026-11-19: UC-FCFG-17/18 (validade do certificado e painel) entraram pelo #11249 e não citam o card de envio. o card Envio de documentos passa a ter escolha por empresa (UC-FCFG-16, ConfigControllerTest, veredito da lane NfeBrasil MySQL pendente do CI); UC-FCFG-05 segue valendo para a empresa sem escolha. A aba Séries (UC-FCFG-15, #11187) veio do main. UC-FCFG-01..04 e 06..14 relidos: nenhum cita o card de envio nem a aba Séries. 2026-11-18: a tela ganhou o bloco NFS-e (ambiente + prestador) da aba Ambiente; UC-FCFG-13/14 nascem com NfseConfiguracaoContratoTest, veredito da lane NFSe PENDENTE. UC-FCFG-01..12 não foram re-executados (backend deles não mudou). 2026-10-21: UC-FCFG-10 nasceu com ContingenciaModoTest, 12 passed no CT 100"
related_us: [US-FISCAL-009]
---

<!-- REVALIDAÇÃO 2026-12-24 (G-6), por leitura do diff do .tsx: o layout virou persistente (#13277) e o menu fica montado entre telas; o conteúdo da tela é o mesmo. Nenhum UC desta tela muda
de texto ou de status. Os casos novos do QA são do servidor e nascem com teste próprio. -->

> **Revalidação `last_run` 2026-12-02 — botões "Cadastrar contador" e "Salvar envio" no tamanho do protótipo:**
> trocaram `size="sm"` (14px) pela variante `cowork-primary` (12,5px, a mesma dos outros botões da tela).
> Nenhum UC cita tamanho ou variante de botão; os formulários, rótulos e o estado desabilitado não mudaram.

# Casos de Uso & Aceite — Configuração Fiscal

> **Revalidação `last_run` 2026-09-01 — Onda 1 Fiscal (saneamento `fx-*` → DS):** mudança de
> **apresentação apenas** — 5 `fx-btn` → `<Button>` (dois deles `asChild` sobre `<a>`,
> preservando o href) e 2 `<input>` hand-rolled → `<Input>`, o que apagou o `style` inline de
> `padding`/`border`/`radius` que ambos carregavam (a primitiva já dá).
> Conferi os 3 UC: **todos são Tier 0 de backend** — a senha do A1 nunca chega à tela, o
> certificado de outro business não aparece, e o gate `fiscal.config.edit`. **Nenhum toca o
> `.tsx`.** O campo de senha preservou `type="password"`, `autoComplete="off"` e `maxLength`.
>
> **O que NÃO foi migrado, e por quê (declarado, não esquecido):**
> · `fx-cert-*` (grid, card, head, ic, validade, bar, actions) — o CSS estiliza por **seletor
>   descendente** (`.fx-cert-card h3`, `.fx-cert-card .lead`), então trocar o container por
>   `<Card>` perderia esses estilos. É chrome bespoke, sem gêmeo 1:1 no DS.
> · os 3 `fx-callout` — dois carregam **cor condicional de status** (`--ok-soft`/`--bad-soft`)
>   e o `<Alert>` só tem `default`/`destructive`; mapear exigiria decidir tom por token novo.
>   Fica para leva própria, com o antes→depois visível.
> **Nenhum teste re-executado** (Pest = CT 100).

> **Revalidação `last_run` 2026-08-28 — o que foi conferido:** este PR muda a tela em **um único ponto**: o atributo `data-contract="fiscal-config-cert-regime"` no wrapper, âncora do mapa [`fiscal-config.map.json`](../../../../memory/requisitos/Fiscal/fiscal-config.map.json). Conferi o diff do `.tsx` contra a lista de UC deste arquivo — **nenhum UC depende de atributo de DOM**, logo nenhum aceite mudou. **Nenhum teste foi re-executado** nesta revalidação (Pest = CT 100); os vereditos seguem como estavam.

> Persona: **Wagner [W]** (admin) — confere certificado, regime, série e ambiente sem abrir o módulo NfeBrasil.
>
> **Âncora:** `CU-FISC-06`, `CU-FISC-12`, `CU-FISC-13` e `CU-FISC-14` do
> [SDD §6](../../../../memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md). Os UC derivam do **CU**, nunca do `.tsx`.
>
> **Status:** ✅ provado por teste verde que cita o UC · 🧪 tem teste, **veredito pendente da lane** · ⬜ não verificado · ❌ quebrou.

> ✅ **Divergência FECHADA em 2026-09-02 — o aviso abaixo é registro do que era verdade até lá.**
> O charter foi reconciliado naquela data: saiu o Non-Goal *"edição inline"* na parte de upload de
> certificado e saiu o anti-hook *"esta tela é read-only por design"*, ambos porque o `main` os
> refutava (a tela posta desde 2026-05-27). Com a intenção resolvida, o caminho de mutação deixou
> de ser "contrato em disputa" e ganhou contrato: **`UC-FCFG-06`** (o gate das duas ações de risco).
> O parágrafo original fica preservado porque a data importa — ele explica por que os UC de mutação
> demoraram a existir.
>
> ⚠️ **Divergência aberta entre charter e código — decisão [W] (SDD §5.4.3).** _(registro de 2026-07-27, superado acima)_ O charter declara
> `❌ Edição inline (upload novo cert, mudar regime, editar tributação)` e o anti-hook
> `🚫 esta tela é read-only por design`. Medido em `Config.tsx`: existem **dois formulários de
> mutação** — envio de certificado e troca de ambiente SEFAZ. A **letra** do anti-hook está honrada
> (nenhum controlador de escrita nasceu no Fiscal; os formulários postam para os endpoints do
> NfeBrasil), mas o Non-Goal, não. **Non-Goal é intenção e só [W] altera** — o agente não tocou no
> charter. Nenhum UC abaixo cobre o caminho de mutação, justamente porque o contrato dele está em disputa.

## Força do veredito

| Teste | Lane | Bloqueia merge? |
|---|---|---|
| `ConfigControllerTest` · `GatesPermissaoFiscalTest` | `Pest Fiscal` (**pulam** em SQLite) + suíte noturna CT 100 | ❌ **não** — advisory |

> Nenhum teste desta tela está na lane **required**. O ratchet-up é proposta ao [W] (SDD §8.3).

## Rastreabilidade

| UC | O que defende | Prio | CU (SDD §6) | Teste que o cita | Status |
|---|---|---|---|---|---|
| UC-FCFG-01 | segredo do certificado não viaja | `[must]` `[T0]` | CU-FISC-14 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-02 | certificado de outro business não aparece | `[must]` `[T0]` | CU-FISC-12 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-03 | gate de permissão da tela | `[must]` `[T0]` | CU-FISC-13 | `GatesPermissaoFiscalTest` | 🧪 |
| UC-FCFG-04 | estado da contingência e sua DURAÇÃO chegam do servidor | `[must]` | US-NFE-006 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-05 | o card de envio de documentos LÊ o deploy, não demonstra | `[should]` | CU-FISC-16 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-06 | trocar ambiente / trocar certificado exige gate PRÓPRIO, no servidor | `[must]` `[T0]` | CU-FISC-13 | `GatesPermissaoFiscalTest` | 🧪 |
| UC-FCFG-07 | a troca de ambiente exige destino digitado + motivo, e vira evento | `[must]` | CU-FISC-13 | `TrocaAmbienteCerimoniaTest` | 🧪 |
| UC-FCFG-08 | o contador é cadastrado por empresa, com o gate da tela | `[must]` `[T0]` | D-CONTADOR · US-NFE-009 | `ContadorCadastroTest` | 🧪 |
| UC-FCFG-09 | o papel "Contador" tem só tributação, aceite, cockpit fiscal e SPED | `[must]` `[T0]` | D-CONTADOR (caminho 2) | `ContadorCadastroTest` | 🧪 |
| UC-FCFG-10 | a contingência é ativada com o modo escolhido (SVC-AN · SVC-RS · EPEC), e a SVC errada para a UF é recusada | `[must]` `[fiscal]` | US-NFE-071 | `ContingenciaModoTest` (3) | 🧪 |
| UC-FCFG-11 | certificado sem CNPJ titular mostra o CNPJ da empresa | `[should]` | CU-FISC-14 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-12 | a configuração fiscal mostrada é a da própria empresa | `[must]` `[T0]` | CU-FISC-12 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-17 | a validade do certificado tem três tons | `[should]` | CU-FISC-12 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-18 | o painel mostra série, próximo número e tributação padrão | `[should]` | CU-FISC-12 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-13 | ambiente e prestador da NFS-e gravam na empresa da sessão | `[must]` `[T0]` | CU-FISC-12 | `NfseConfiguracaoContratoTest` | 🧪 |
| UC-FCFG-14 | trocar o ambiente da NFS-e tem a trava da NF-e | `[must]` `[T0]` | CU-FISC-13 | `NfseConfiguracaoContratoTest` | 🧪 |
| UC-FCFG-15 | a aba Séries mostra as séries reais da empresa | `[must]` `[T0]` | CU-FISC-16 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-16 | o envio automático do DANFE é escolhido por empresa | `[must]` `[T0]` | CU-FISC-12 | `ConfigControllerTest` | 🧪 |
| UC-FCFG-20 | a classificação RTC da NFS-e é editada na tela, com validação de dígitos | `[must]` `[T0]` | CU-FISC-12 · US-NFSE-024 | `NfseClassificacaoRtcTest` | 🧪 |
| UC-FCFG-21 | a validade do certificado diz "vence hoje" no dia e "EXPIRADO" só depois; o texto do A3 é direto | `[must]` | auditoria 2026-12-11 M7/M8 | `fiscal-onda-e-telas.test.tsx` | 🧪 |
| UC-FCFG-22 | a alíquota efetiva do Simples da NFS-e (ME/EPP) grava na empresa da sessão e chega à emissão | `[must]` `[T0]` | decisão [W] 2026-12-21 | `NfseConfiguracaoContratoTest` | 🧪 |
| UC-FCFG-23 | a configuração NFS-e antiga com série "RPS" abre com "1" e salva; erro de validação aparece no topo do card | `[must]` `[T0]` | nota de teste WR2 Cobrança 2026-12-21 | `NfseConfiguracaoContratoTest` · `fiscal-config-nfse-serie.test.ts` | 🧪 |
| UC-FCFG-24 | as funções da nota ligam e desligam só na empresa da sessão, e nascem desligadas | `[must]` `[T0]` | CU-FISC-12 | `FuncoesDaNotaTest` | 🧪 |
| UC-FCFG-25 | o roteiro de notas de teste vai inteiro para a homologação, com a empresa em produção, sem mexer em numeração, estoque ou cliente | `[must]` `[T0]` | US-NFE-054 | `NotasDeTesteTest` | 🧪 |
| UC-FCFG-26 | a trava recusa, antes de enviar, conexão ou XML de produção, nota de venda e série em uso | `[must]` `[T0]` | US-NFE-054 | `NotasDeTesteTest` | 🧪 |
| UC-FCFG-27 | nota de teste não aparece em lista, total, SPED nem numeração | `[must]` | US-NFE-054 | `NotasDeTesteTest` | 🧪 |
| UC-FCFG-28 | o card só existe com a função ligada e a permissão do ambiente; o passo mostra a resposta da SEFAZ | `[must]` `[T0]` | US-NFE-054 | `NotasDeTesteTest` · `fiscal-notas-de-teste.test.tsx` | 🧪 |
| UC-FCFG-29 | Outro sistema é avisado quando a nota muda, sem nome nem valor, e uma vez só | `[must]` `[T0]` | função `aviso_nota` · LGPD, art. 6º | `OutroSistemaTest` | 🧪 |
| UC-FCFG-36 | a alíquota provisória do Simples não vai para produção; só a conferida no extrato do DAS | `[must]` `[T0]` | decisão [W] 2026-12-28 | `NfseConfiguracaoContratoTest` · `fiscal-aliquota-do-simples` | 🧪 |
| UC-FCFG-38 | o serviço e o ISS da NFS-e se escolhem pelo nome | `[must]` `[fiscal]` | [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né." | `NfseSemAjudaTest` | 🧪 |
| UC-FCFG-39 | a loja que emite com o próprio CNPJ se cadastra na tela, nasce em teste e recebe o certificado dela | `[must]` `[T0]` `[fiscal]` | [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né." | `NfeCertificadoDaLojaTest` · `fiscal-lojas-que-emitem` | 🧪 |
| UC-FCFG-40 | a tela pede o ISS de cada serviço que a empresa vende além do padrão | `[must]` `[fiscal]` | [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né." | `NfseSemAjudaTest` · `nfse-so-o-servico` | 🧪 |
| UC-FCFG-41 | o perfil do SPED (A ou B) é escolhido por empresa e vai no arquivo; sem escolha, A | `[must]` `[T0]` `[fiscal]` | pedido de 2026-10-23 · NT EFD 2026.001, 2.6.1 | `SpedDasNotasTest` · `SpedEstruturaLeiauteTest` · `fiscal-config-simples` | 🧪 |
| UC-FCFG-42 | as alíquotas do Simples da DAS ficam guardadas por empresa e competência, mercadoria e serviço | `[must]` `[T0]` `[fiscal]` | pedido de 2026-10-27 · US-PROD-032 item 1 | `AliquotaDaDasTest` · `fiscal-aliquota-das` | 🧪 |

---

## UC-FCFG-01 — A senha do certificado A1 nunca chega à tela `[must]` `[T0]`

**Dado** um certificado A1 cadastrado, cuja senha fica cifrada no banco
**Quando** a tela serializa o certificado para o navegador
**Então** **nenhum valor de senha do certificado viaja no payload** — nem cifrado.

- **Regressão que defende:** vazamento de segredo por serialização automática do modelo. É o caso clássico em que "adicionar um campo ao payload" abre um buraco sem nenhum erro aparecer.
- **Contrato, não chave:** o que se defende é *"nenhum valor de senha aparece"* — não *"a chave se chama X"*. Renomear o campo não pode fazer o vazamento passar.
- **Teste:** `Modules/Fiscal/Tests/Feature/ConfigControllerTest.php` — `it('UC-FCFG-01 · NfeCertificado encrypted_password é hidden — não vaza no payload Inertia')`
- **Status:** 🧪 advisory + noturna.

## UC-FCFG-02 — O certificado de outro business não aparece `[must]` `[T0]`

**Dado** certificados ativos de mais de um business
**Quando** a tela busca o certificado vigente
**Então** só o do business ativo é encontrado.

- **Regressão que defende:** vazamento cross-tenant Tier 0 ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)) — aqui expondo o CNPJ titular e a validade do certificado de outro cliente.
- **Teste:** `ConfigControllerTest` — `it('UC-FCFG-02 · NfeCertificado HasBusinessScope esconde certs de outros tenants')` — um certificado em cada empresa (98 e 99), usuário da 98: o da 99 some e o da 98 aparece. Até 2026-11-06 o teste contava sem usuário autenticado e sem dado, e passava com a tabela vazia.
- **Status:** 🧪 advisory + noturna.

## UC-FCFG-03 — A tela exige `fiscal.config.edit` `[must]` `[T0]`

**Dado** um usuário sem `fiscal.config.edit` e sem `superadmin`
**Quando** abre `/fiscal/config`
**Então** recebe 403.

- **Âncora de contrato:** `R-FISCAL-003` do [SPEC.md](../../../../memory/requisitos/Fiscal/SPEC.md) §3 + guard em `ConfigController@index`.
- **Regressão que defende:** esta tela mostra CNPJ titular, regime, numeração fiscal e o ambiente SEFAZ em uso — e, hoje, **oferece dois formulários de mutação** (ver aviso acima). O gate é a única barreira.
- **Teste:** `Modules/Fiscal/Tests/Feature/GatesPermissaoFiscalTest.php` — `it('UC-FCFG-03 · GET /fiscal/config aborta 403 sem fiscal.config.edit nem superadmin')`
- **Status:** 🧪 teste nasce nesta corrida; veredito pendente.

---

## UC-FCFG-04 — O estado da contingência e sua DURAÇÃO chegam do servidor `[must]`

**Dado** um business com a contingência SEFAZ ativa há 3 dias, com motivo declarado
**Quando** a tela `/fiscal/config` é montada
**Então** o payload traz `ativa=true`, `diasAtiva=3`, o motivo e o instante de ativação;
**E** com a contingência desligada, `diasAtiva` é `null` — **nunca `0`**.

- **Âncora de contrato:** `US-NFE-006` + `ADR TECH-0002 (NfeBrasil)` §"Consequências → risco
  operacional", que mitiga *"tenant esquecer de desativar contingência"* com um aviso de **duração**
  (*"Contingência ATIVA há 2 dias — desativar?"*).
- **Regressão que defende:** duas, e a segunda é sutil.
  1. Calcular a duração **no browser** faria o aviso depender do relógio da máquina do operador —
     e é justamente esse número que sustenta a mitigação da ADR.
  2. Exibir `0` quando está **desligada** confundiria "ligada hoje" com "não ligada". São estados
     diferentes; o controle negativo do teste trava isso.
- **Teste:** `Modules/Fiscal/Tests/Feature/ConfigControllerTest.php` — `it('UC-FCFG-04 · o payload da tela carrega o estado da contingência com a duração vinda do SERVIDOR')`
- **Status:** 🧪 teste nasce nesta corrida; veredito pendente.

---

## UC-FCFG-05 — O card de envio de documentos LÊ o deploy, não demonstra `[should]`

**Dado** as duas chaves que governam o envio automático do DANFE — `email_danfe_on_autorizada`
(NF-e 55) e `email_danfe_nfce_on_autorizada` (NFC-e 65), em `Modules/NfeBrasil/Config/config.php`
**Quando** a contadora abre a aba *Certificado e regime*
**Então** o card **Envio de documentos** mostra o estado **real** de cada uma;
**E** invertidas as chaves, o card inverte junto.

- **Regressão que defende:** card de configuração que serve valor fixo. O protótipo desenha este
  card com `contador@example.com.br` de mock (`fiscal-data.jsx:150`); um port literal traria o
  mock pra tela viva e a contadora leria demonstração como configuração. O controle negativo do
  teste (inverter as chaves e reconferir) é o que separa *ler* de *afirmar* — sem ele, o teste
  passaria com o payload hardcoded.
- **Ausência declarada, não preenchida (até 2026-10-07):** a linha **Contador** do protótipo não
  tinha campo no schema, e a tela dizia *"não cadastrado — ainda não existe campo"* em vez de
  inventar endereço. Desde a thread 15c a linha é o cadastro real — contrato em `UC-FCFG-08`.
- **Escopo dito em texto (até 2026-11-19):** as duas chaves valiam só por **deploy**, e o card dizia
  isso. Desde o UC-FCFG-16 cada empresa escolhe; este caso segue valendo para a empresa sem escolha
  ("Padrão do servidor"), que é a situação do teste.
- **Teste:** `Modules/Fiscal/Tests/Feature/ConfigControllerTest.php` — `it('UC-FCFG-05 · o card de envio de documentos espelha as flags REAIS do deploy')`
- **Status:** 🧪 teste nasce nesta corrida; veredito pendente da lane.

---

## UC-FCFG-06 — Trocar ambiente e substituir certificado exigem gate próprio, recusado no SERVIDOR `[must]` `[T0]`

**Dado** um usuário com `fiscal.config.edit` — ou seja, alguém que legitimamente abre e edita esta
tela — mas **sem** `fiscal.config.ambiente`
**Quando** ele pede a troca do ambiente SEFAZ, ou o envio de um certificado novo
**Então** o **servidor** recusa com 403;
**E** a tela mostra o estado da permissão em texto, com os campos travados e o motivo dito —
nunca um botão cinza sem explicação.

- **Regressão que defende, e ela era real:** até 2026-09-04 o `updateAmbiente` do
  `CertificadoController` **não tinha gate nenhum** — a rota carrega só
  `web/auth/SetSessionData/language/timezone/AdminSidebarMenu`, e o método recebia `Request` puro,
  sem FormRequest. Qualquer usuário autenticado com business em sessão conseguia inverter
  produção↔homologação. Uma empresa emitindo em homologação sem saber passa dias produzindo nota
  **sem valor fiscal**.
- **Por que separado de `fiscal.config.edit`:** editar o e-mail do contador e trocar o ambiente de
  emissão não são o mesmo risco — a segunda muda o valor fiscal de **toda** nota emitida depois
  dela. É por isso que o teste usa um usuário **com** `config.edit` e **sem** `config.ambiente`:
  um caso com "usuário sem permissão nenhuma" não distinguiria os dois gates.
- **A tela não é a barreira:** o `podeTrocarAmbiente` do payload é espelho, pra dizer o motivo.
  Quem recusa é `CertificadoController::garantirGateAmbiente`. O teste ataca o **POST direto**,
  não a tela.
- **Fail-secure:** sem a permissão concedida, 403. Superadmin passa sempre.
- **Teste:** `Modules/Fiscal/Tests/Feature/GatesPermissaoFiscalTest.php` — `it('UC-FCFG-06 · POST ambiente aborta 403 com fiscal.config.edit mas sem fiscal.config.ambiente')`, `it('UC-FCFG-06 · POST upload de certificado aborta 403 sem fiscal.config.ambiente')` e o controle positivo **sem mutação** (posta o ambiente que já está gravado; o controller sai cedo).
- **Status:** 🧪 testes nascem nesta corrida; veredito pendente da lane.

---

## UC-FCFG-07 — A troca de ambiente exige destino digitado à mão e motivo, e deixa evento `[must]`

**Dado** [W] com o gate concedido e a empresa emitindo em PRODUÇÃO
**Quando** ele pede a troca para HOMOLOGAÇÃO
**Então** só confirma se digitar o **nome do destino** à mão **e** escrever um motivo de **15+
caracteres**;
**E** confirmação que não bate deixa o ambiente **inalterado** e diz isso;
**E** a troca aceita grava evento de auditoria com autor, horário, `antes → depois` **e o motivo**.

- **Regressão que defende:** troca por reflexo. Antes disto a troca era um radio + "Salvar
  ambiente" — dois cliques. Empresa que passa a emitir em homologação sem perceber produz dias de
  nota **sem valor fiscal**, e depois ninguém sabe dizer por quê.
- **Por que DUAS provas, e não uma confirmação:** *"sim"* / *"ok"* não seguram uma ação que muda o
  valor fiscal de toda nota seguinte. O nome do destino escrito à mão obriga a ler **para onde** se
  está indo; o motivo obriga a ter um.
- **Por que o motivo entra no EVENTO:** sem ele a trilha responde *quem* e *quando*, mas não
  *por quê* — e é o *por quê* que alguém precisa quando for explicar a nota de terça.
- **Tolerância deliberada:** a confirmação é insensível a caixa e acento. A fricção que importa é
  ter de **escrever a palavra**, não acertar o cedilha — exigir o acento puniria teclado, não
  desatenção. O servidor normaliza com mapa explícito (nunca `iconv`, que depende de locale).
- **Sem troca, sem cerimônia:** postar o ambiente que já está gravado sai cedo, sem exigir motivo.
  Não há o que confirmar quando nada muda.
- **Teste:** `Modules/Fiscal/Tests/Feature/TrocaAmbienteCerimoniaTest.php` — 3 casos negativos
  (sem cerimônia · confirmação `"sim"` · motivo curto), **cada um reconferindo o valor no banco**,
  mais o **controle positivo** que prova a troca real com `antes → depois` e o evento. Sem esse
  positivo, os três negativos passariam num endpoint quebrado que nunca troca nada.
- **Status:** 🧪 testes nascem nesta corrida; veredito pendente da lane.

---

## UC-FCFG-08 — O contador é cadastrado por empresa, com o gate da tela `[must]` `[T0]`

**Dado** a empresa na aba *Certificado e regime*, card **Envio de documentos**
**Quando** quem tem `fiscal.config.edit` salva nome, e-mail e CRC (opcional) do contador
**Então** o cadastro fica na empresa da sessão (`nfe_contadores`, um por business) e a tela passa a mostrá-lo;
**E** sem `fiscal.config.edit` → 403; e-mail inválido → erro no campo; nada gravado nos dois casos;
**E** salvar de novo edita a mesma linha; CRC em branco vira "sem CRC";
**E** a empresa vizinha não vê esse contador, e o cadastro dela não toca o desta.

- **Regressão que defende:** contador de uma empresa aparecendo (ou sendo sobrescrito) em outra.
- **Contrato:** D-CONTADOR (playbook Fiscal thread 15: *"a empresa cadastra o contador — nome, e-mail,
  CRC — em `/fiscal/config` › Envio de documentos"*) · US-NFE-009.
- **Fora daqui:** o envio automático de documentos ao contador (cópia de toda nota ou digest) segue
  sem decisão; o cadastro só guarda quem ele é. O drawer "Enviar p/ contabilidade" do cockpit era
  mockado (thread 28) até 2026-12-18; desde então usa este contador para o e-mail do pacote do mês
  (UC-FNFE-94, em `Nfe.casos.md`).
- **Teste:** `Modules/Fiscal/Tests/Feature/ContadorCadastroTest.php` — `UC-FCFG-08 · cadastro do contador por empresa, com o gate da tela`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

---

## UC-FCFG-09 — O papel "Contador" tem só tributação, aceite, cockpit fiscal e SPED `[must]` `[T0]`

**Dado** o contador cadastrado
**Então** existe o papel `Contador#{business}` com **exatamente** `nfe.tributacao.manage`,
`nfe.tributacao.aceitar`, `fiscal.access` e `fiscal.sped.export`, e só na empresa que cadastrou;
**E** um usuário com esse papel aceita revisão e abre a lista de revisões, mas não vende, não vê
cliente, não abre configurações da empresa nem `/fiscal/config` (403);
**E** se o administrador já ajustou o papel, salvar o cadastro de novo **não** desfaz o ajuste.

- **Regressão que defende:** papel de contador que carrega venda/financeiro, ou que reescreve o que
  o administrador decidiu.
- **Contrato:** D-CONTADOR caminho 2 (*"papel com `nfe.tributacao.manage` + `nfe.tributacao.aceitar`
  + leitura do cockpit fiscal e do SPED. Sem vendas, financeiro, cadastro de cliente ou configuração
  da empresa"*).
- **Teste:** `Modules/Fiscal/Tests/Feature/ContadorCadastroTest.php` — `UC-FCFG-09 · papel Contador sem venda, financeiro, cliente ou configuração`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FCFG-10 — A contingência é ativada com o modo escolhido `[must]` `[fiscal]`

**Dado** a seção Contingência SEFAZ desligada
**Quando** o operador escolhe o modo (SVC-AN, SVC-RS ou EPEC), escreve o motivo e ativa
**Então** o modo fica gravado em `nfe_business_configs.contingencia_modo` e desativar o limpa;
**E** a SEFAZ Virtual que não atende a UF do emitente é recusada (a contingência segue desligada);
**E** modo desconhecido é recusado. A tela abre marcada na SVC da UF; sem UF conhecida, em EPEC.

- **Regressão que defende:** ligar SVC para uma UF que ela não atende — as notas seriam recusadas só
  na primeira emissão, com a SEFAZ da UF já fora do ar.
- **Contrato:** US-NFE-071 (*"NF-e modelo 55 pode usar SVC-AN (`tpEmis=6`) ou SVC-RS (`tpEmis=7`)
  conforme a UF do emitente"*). O que cada modo faz na emissão está em `Nfe.casos.md` UC-FNFE-19/20.
- **Teste:** `Modules/NfeBrasil/Tests/Feature/ContingenciaModoTest.php` — os três casos `UC-FCFG-10 · …`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FCFG-11 — Certificado sem CNPJ titular mostra o CNPJ da empresa `[should]`

**Dado** um certificado A1 ativo cujo CNPJ titular ficou vazio (cadastro antigo)
**Quando** a tela de configuração monta o card do certificado
**Então** o card mostra o CNPJ da empresa, marcado como "(business)";
**E** um certificado com CNPJ titular não ganha fallback.

- **Regressão que defende:** o fallback lia uma chave do painel que não existe (`cnpj_business` em vez de `cnpjBusiness`) — o CNPJ nunca aparecia e o acesso à chave inexistente lançava erro. Achado D12 da auditoria do Fiscal de 2026-11-05.
- **Teste:** `Modules/Fiscal/Tests/Feature/ConfigControllerTest.php` — `it('UC-FCFG-11 · cert sem CNPJ titular mostra o CNPJ da empresa como fallback')`
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

---

## UC-FCFG-12 — A configuração fiscal mostrada é a da própria empresa `[must]` `[T0]`

**Dado** duas empresas, cada uma com o seu regime e CFOP padrão em `nfe_business_configs`
**Quando** cada uma abre a tela de configuração
**Então** cada uma vê o seu regime e o seu CFOP; nenhuma vê a da outra.

- **Regressão que defende:** a tela lê a configuração com `NfeBusinessConfig::query()->first()`, filtrado só pelo escopo global; sem ele as duas empresas receberiam a mesma linha. Achado da auditoria do Fiscal de 2026-11-05 (lote 2.1).
- **Teste:** `Modules/Fiscal/Tests/Feature/ConfigControllerTest.php` — `it('UC-FCFG-12 · a tela mostra a configuração fiscal da própria empresa, nunca a da vizinha')`
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.


## UC-FCFG-17 — A validade do certificado tem três tons `[should]`

**Dado** o número de dias até o certificado vencer
**Quando** a tela classifica a validade
**Então** antes de hoje é "vencido"; de hoje até 30 dias é "perto de vencer"; acima de 30 é "tranquilo"; sem data, sem tom.

- **Fonte:** `ConfigController::alertaValidade` (o cálculo saiu de dentro do `index` em 2026-11-19 para ter teste; o comportamento é o mesmo).
- **Teste:** `ConfigControllerTest` — `it('UC-FCFG-17 · a validade do certificado tem três tons, com os limiares de 0 e 30 dias')`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FCFG-18 — O painel mostra série, próximo número e tributação padrão `[should]`

**Dado** a empresa com série 7, último número 1233, regime Simples, CFOP 5102 e CSOSN 102
**Quando** abre a tela
**Então** o painel mostra série 7, último 1233, próximo 1234, regime, CFOP e CSOSN da empresa.

- **Isolamento:** a leitura é por consulta direta, com a empresa da sessão aplicada à mão (SDD §5.2); o isolamento já é o UC-FCFG-12.
- **Teste:** `ConfigControllerTest` — `it('UC-FCFG-18 · o painel mostra a série e o próximo número da empresa, e a tributação padrão')`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FCFG-19 — O certificado A1 é aceito pelo nome .pfx/.p12, e a senha chega exata `[must]`

**Dado** um certificado A1 válido em `.pfx` (ou `.P12`) e a senha dele
**Quando** o operador escolhe o arquivo e envia
**Então** o arquivo não é recusado por tipo (o PKCS#12 é lido como `application/octet-stream`, e a regra antiga `mimes` recusava todo .pfx); arquivo de outra extensão ou acima de 100 KB volta com o motivo em português; e a senha chega ao servidor sem corte de espaços — se a exata não abrir o arquivo, o servidor tenta a mesma sem os espaços das pontas (senha colada).

- **Fonte:** `UploadCertificadoRequest` (`extensions:pfx,p12`), `TrimStrings::$except` (`senha`), `CertificadoController::upload`.
- **Teste:** `Modules/NfeBrasil/Tests/Feature/UploadCertificadoRequestTest.php` — `it('UC-FCFG-19 · aceita um .pfx real (o conteúdo é lido como octet-stream)')` e irmãos.
- **Status:** 🧪 veredito da lane `nfebrasil-pest`.

## UC-FCFG-13 — Ambiente e prestador da NFS-e gravam na empresa da sessão `[must]` `[T0]`

**Dado** duas empresas e um usuário com `fiscal.config.edit` na primeira
**Quando** ele salva município, CNPJ, inscrição municipal, série e CNAE da NFS-e, mesmo mandando no corpo o `business_id` da outra
**Então** a configuração (`nfse_provider_configs`) grava na empresa da sessão e a outra fica intacta; sem `fiscal.config.edit` é 403 e nada grava.

- **Por que existe:** achado B4 da auditoria NFSe (2026-11-18) — esses campos só mudavam no banco. Só entram os que a emissão lê (`NfseEmissaoService`): ambiente, município IBGE, CNPJ, IM, série da DPS e CNAE. Alíquota e código LC 116 padrão ficam fora (são padrão de valor de imposto).
- **Certificado:** a configuração criada aqui aponta para o A1 ativo da empresa (o mesmo da NF-e) quando ainda não tem; não há upload próprio de certificado para a NFS-e.
- **Teste:** `Modules/NFSe/Tests/Feature/NfseConfiguracaoContratoTest.php` — `it('UC-FCFG-13 · grava na empresa da sessão e ignora business_id do request')`
- **Status:** 🧪 veredito da lane `PHP / Pest (NFSe · MySQL)`.

## UC-FCFG-14 — Trocar o ambiente da NFS-e tem a trava da NF-e `[must]` `[T0]`

**Dado** a NFS-e da empresa em homologação
**Quando** alguém pede produção (ou o caminho inverso)
**Então** exige `fiscal.config.ambiente` (só `fiscal.config.edit` dá 403), o nome do destino digitado e um motivo de 15+ caracteres; sem isso o ambiente não muda, e a troca feita vira evento `nfse.ambiente_alterado` com o motivo.

- **Separado da NF-e:** a NFS-e lê `nfse_provider_configs.ambiente`, não `business.ambiente`. Os dois ficam lado a lado na aba, cada um com a sua cerimônia (UC-FCFG-07 é o da NF-e).
- **Teste:** `NfseConfiguracaoContratoTest` — `it('UC-FCFG-14 · produção exige fiscal.config.ambiente, destino digitado e motivo')`
- **Status:** 🧪 veredito da lane `PHP / Pest (NFSe · MySQL)`.

## UC-FCFG-15 — A aba Séries mostra as séries reais da empresa `[must]` `[T0]`

**Dado** uma empresa com notas emitidas em duas séries e uma vizinha com notas em outra
**Quando** ela abre a aba Séries
**Então** vê cada série com o próximo número que o emissor daria (maior número emitido + 1, contando notas excluídas, e na série padrão também o contador do modelo: `business.ultimo_numero_nfe`; na NFC-e, `ultimo_numero_nfce` quando `NFEBRASIL_NFCE_CONTADOR_PROPRIO` está ligada), quantas notas já saíram nela e onde ela vale (empresa ou local emissor); as séries da vizinha não aparecem, e o dado de demonstração (filial inventada, série 9 com 9013) não existe mais.

- **Por que existe:** decisão [W] de 2026-08-24 (registrada em `cowork-inbox/fiscal/Config.divergencia.md`: "Séries → leitura real, filial inventada removida"), feita em 2026-11-19.
- **Fonte:** `ConfigController::seriesFiscais`, que espelha `NfeService::proximoNumeroLocked` sem o lock e as séries de `nfe_locais_emissores`.
- **Teste:** `Modules/Fiscal/Tests/Feature/ConfigControllerTest.php` — `it('UC-FCFG-15 · a aba Séries mostra as séries reais da empresa, com o próximo número do emissor')`
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

---

## UC-FCFG-16 — O envio automático do DANFE é escolhido por empresa `[must]` `[T0]`

**Dado** duas empresas com configuração fiscal e a instalação com a NF-e desligada e a NFC-e ligada
**Quando** um usuário com `fiscal.config.edit` liga a NF-e e desliga a NFC-e na sua empresa (mesmo mandando o `business_id` da outra no corpo)
**Então** a escolha grava na empresa da sessão e vence a chave do servidor nos listeners do DANFE; a outra empresa continua seguindo o servidor; "Padrão do servidor" devolve à chave da instalação; sem `fiscal.config.edit` é 403 e nada grava.

- **Por que existe:** decisão do lote 2 dos débitos do Fiscal (2026-11-19). Antes as duas chaves eram só de deploy. Colunas `email_danfe_nfe` / `email_danfe_nfce` em `nfe_business_configs`, nulas = segue o servidor, então nenhuma empresa existente muda de comportamento.
- **Sem configuração fiscal:** a escolha não grava (não se cria configuração com regime padrão só para isso, porque isso mudaria a emissão).
- **Fonte:** `NfeBusinessConfig::envioDanfeAtivo`, lido por `EnviarDanfePorEmail` e `EnviarDanfeNFCePorEmail` com o `business_id` da própria nota (a fila não tem sessão).
- **Teste:** `Modules/Fiscal/Tests/Feature/ConfigControllerTest.php` — `it('UC-FCFG-16 · o envio automático do DANFE é escolhido por empresa e grava só na empresa da sessão')`
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FCFG-20 — A classificação RTC da NFS-e é editada na tela, com validação de dígitos `[must]` `[T0]`

**Dado** a NFS-e da empresa configurada (ambiente e prestador salvos)
**Quando** quem tem `fiscal.config.edit` grava cTribNac, NBS, CST, cClassTrib e cIndOp no card "NFS-e — classificação do serviço" (com ou sem máscara, mesmo mandando o `business_id` da outra empresa)
**Então** grava só os dígitos na configuração da empresa da sessão; recusa cTribNac fora de 6 dígitos ou de outro item e subitem da LC 116 do serviço padrão, NBS fora de 9, CST fora de 3, cClassTrib fora de 6 ou que não comece pelo CST, cIndOp fora de 6, e o grupo CST/cClassTrib/cIndOp pela metade; limpar tudo é válido. Sem a NFS-e configurada, nada grava. Sem `fiscal.config.edit`, 403.

- **Fonte:** tamanhos do XSD oficial v1.01 da NFS-e Nacional (`TSCodTribNac`, `TSCodNBS`, `TCRTCInfoIBSCBS`, `TSRTCCodIndOp`, versionados em `Modules/NfeBrasil/Resources/schemas/nfse/v1.01/`); cIndOp no Anexo VII (AnexoVII-IndOp_IBSCBS) da documentação RTC em gov.br/nfse.
- **Por que existe:** até aqui estes códigos só mudavam pelo botão "Deixar pronta" do Fisio (preset de fisioterapia) ou no banco.
- **Teste:** `Modules/NFSe/Tests/Feature/NfseClassificacaoRtcTest.php` — `it('UC-FCFG-20 · ...')` (3 casos)
- **Status:** 🧪 veredito da lane `PHP / Pest (NFSe · MySQL)`.

---

## UC-FCFG-29 — Outro sistema é avisado quando a nota muda, sem nome nem valor, e uma vez só `[must]` `[T0]`

**Dado** o endereço da empresa e a função ligada **Quando** a nota é autorizada, recusada ou cancelada **Então** o aviso sai assinado, sem dado do cliente, e não repete.

- **Contrato:** função `aviso_nota` · LGPD, art. 6º
- **Teste:** `OutroSistemaTest` — `UC-FCFG-29 · …`.
- **Status:** 🧪

## Backlog de casos (sem id — viram UC quando ganharem contrato + teste)

- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FCFG-17] ~~A validade do certificado aparece com três tons de urgência~~ — vencido, perto de vencer (até 30 dias) e tranquilo. _O cálculo existe no Controller; sem teste dos limiares._
- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FCFG-18] ~~O painel mostra regime, série, próximo número e tributação padrão~~ — leitura consolidada do que o NfeBrasil guarda. _Sem teste; note que esses dados são lidos por consulta direta à tabela, **fora** do escopo automático de business — o escopo é aplicado à mão a partir da sessão (SDD §5.2)._
- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FCFG-15] ~~A aba de séries mostra séries reais~~ — hoje ela é servida por **dado de demonstração** com uma filial inventada (`CU-FISC-16` do SDD §6.5 · §5.4.1). **Precisa de decisão [W].**
- ~~**[BACKLOG · ⬜ sem contrato · decisão [W]] Trocar o ambiente SEFAZ e enviar certificado a partir desta tela**~~ → **ganhou contrato em 2026-09-04**: o charter foi reconciliado em 09-02 (a tela é editável) e o **gate** das duas ações virou `UC-FCFG-06`. A **cerimônia** da troca — destino digitado à mão + motivo de 15+ caracteres + evento de auditoria com o motivo — é a PR 3/3 do item A5, e ganha id próprio lá.
- ~~**[BACKLOG · ⬜ sem campo · decisão [W]] Cadastrar o e-mail do contador**~~ → **ganhou contrato em 2026-10-07** (`UC-FCFG-08`): [W] decidiu na D-CONTADOR (2026-10-06) e a thread 15c criou a tabela `nfe_contadores` (tabela própria, não coluna). Segue aberto só o envio automático ao contador (cópia ou digest). Texto original: a linha existe no card
  (`UC-FCFG-05`) declarando a ausência. Dar valor a ela exige **coluna nova** em
  `nfe_business_configs` (migration em PR próprio, nunca junto de UI) e a decisão de se o envio ao
  contador é cópia automática de toda nota ou digest. _Sem contrato até [W] decidir._
- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FCFG-16] ~~Ligar/desligar o envio automático POR EMPRESA~~ — hoje as
  duas chaves são de deploy (`Modules/NfeBrasil/Config/config.php`), e o card diz isso. Tornar
  por-tenant é coluna nova + tela editável, não ajuste de leitura.
- [~~BACKLOG~~ · tirado da lista em 2026-11-23: é apontador, não dívida] ~~O bloqueio do download de SPED por feature flag~~ tem contrato em [`Sped.casos.md`](Sped.casos.md) (`UC-FSPED-09` e `UC-FSPED-10`, a trava do Simples; o ponteiro antigo dizia `UC-FSPED-05`, que é o motor tributário) — a aba "sped" desta tela apenas aponta para lá.
- [~~BACKLOG~~ · feito em 2027-01-01 → UC-FCFG-41] ~~O perfil do SPED é escolhido por empresa~~ (pedido de 2026-10-23).
- [~~BACKLOG~~ · feito em 2027-01-01 → UC-FCFG-42] ~~Alíquota do Simples do mês, para produto e para serviço~~ (pedido de
  2026-10-27) — a empresa informa e guarda as alíquotas da DAS por competência, e a tela avisa quando falta o mês. O uso
  delas no preço depende da formação de preço, que não existe: fica na US-PROD-032 (P-107 e P-108 em `SellingPrices.casos.md`).
  Vale a DAS digitada; a conta pelo Anexo (US-FISCAL-030) só confere.

## Como rodar a suíte

1. **Advisory:** `Pest Fiscal` (matrix `modules-pest.yml`) roda `Modules/Fiscal/Tests` em SQLite — estes testes **pulam** lá.
2. **Noturna CT 100:** `phpunit.xml` inclui `./Modules/Fiscal/Tests/Feature`; é onde eles correm contra MySQL real.
3. ⛔ **Nunca local** ([ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

## Pedidos de clientes

> Pedidos de clientes registrados com `node scripts/casos-backlog/novo.mjs`. Cada um aparece na
> página "Casos de uso por tela"; quando ganhar teste, vira caso de uso com id e a linha `Pedido de origem`.

- `[BACKLOG]` **Dois CNPJs com regimes diferentes na mesma conta** — Dado uma conta com um CNPJ no Regime
  Normal e outro no Simples Nacional, Quando emito uma venda por cada um, Então a nota sai com o CNPJ, a série
  e o regime certos: CST na empresa normal, CSOSN na do Simples. O Sabor Brasil emite pelos dois desde 2024
  (372 vendas pela empresa do regime normal, 174 pela do Simples). Pedido de Sabor Brasil. Decisão [W]
  2026-10-29: **uma empresa com dois locais emissores**, não duas empresas.
  - Pedido: P-155
  - Âncora: Playbook Fiscal thread 26 · nfe_locais_emissores
  - Fazer: Regime próprio no local emissor (`nfe_locais_emissores`); local sem regime segue o da empresa. A nota, o motor tributário e a sugestão de tributação passam a ler o regime do local que emite.
  - Hoje: part | Em parte | O local emissor já tem CNPJ, IE e série próprios; o regime é um só por empresa (`nfe_business_configs.regime`, lido em 7 arquivos do NfeBrasil, medido em 2026-10-29)
  - Clientes: Sabor Brasil
  - Etiquetas: part

## UC-FCFG-21 — A validade do certificado diz a verdade no dia do vencimento `[must]`

- **Por quê:** auditoria 2026-12-11, M7/M8 — no dia do vencimento a tela já dizia "EXPIRADO" (o certificado
  ainda vale até o fim do dia), e o texto sobre o A3 falava em termos técnicos.
- **Aceite:** `situacaoValidade(dias)` (`_lib/validade-certificado.ts`): mais de zero → "Nd"; zero → "vence
  hoje", sem o selo de expirado; negativo → "EXPIRADO"; sem data lida → "validade não lida". O aviso do tipo
  diz "Só A1 ... O A3 (token ou cartão) não funciona aqui; peça um A1 à sua certificadora."
- **Teste:** `fiscal-onda-e-telas.test.tsx` — `UC-FCFG-21 · …`.
- **Status:** 🧪

## UC-FCFG-22 — A alíquota efetiva do Simples da NFS-e grava na empresa da sessão `[must]` `[T0]`

**Dado** uma empresa ME/EPP do Simples com a NFS-e configurada
**Quando** quem tem `fiscal.config.edit` grava a "Alíquota efetiva do Simples (%)" no card da NFS-e (mesmo mandando o `business_id` de outra empresa)
**Então** o percentual grava em `nfse_provider_configs.aliquota_simples_nacional` da empresa da sessão, com no máximo 2 casas e abaixo de 100 (fora disso é erro no campo e nada grava), e a emissão passa a mandá-lo na DPS como `totTrib/pTotTribSN`. Campo vazio = não informada: a nota do ME/EPP recusa antes de ir à Sefin, apontando o campo.

- **Por que existe:** a Sefin recusa a DPS do ME/EPP com `indTotTrib` ("Para ME/EPP o indicador de informação de valor total de tributos não pode ser informado", nota de teste da WR2 Cobrança, 2026-12-21). [W] aprovou a opção (a): campo por empresa, informado pelo contador. MEI e não optante seguem com `indTotTrib = 0` e não precisam do campo.
- **Exceção ao UC-FCFG-13:** aquele deixou fora do card os padrões de valor de imposto. Este campo não muda cálculo nenhum (base, ISS e retenções seguem iguais); é o percentual que a empresa declara na nota.
- **Não confundir** com o backlog "alíquota do Simples do mês, para produto e para serviço" (US-PROD-032, Art Laser): aquele calcula imposto mês a mês; este é o percentual informado na NFS-e.
- **Teste:** `Modules/NFSe/Tests/Feature/NfseConfiguracaoContratoTest.php` — `it('UC-FCFG-22 · alíquota do Simples grava na empresa da sessão, valida o formato e chega ao payload da emissão')`. A DPS (pTotTribSN × indTotTrib e a recusa sem o campo) é coberta no `NfseDpsXmlTest` (R-NFSE-005).
- **Status:** 🧪 veredito da lane `PHP / Pest (NFSe · MySQL)`.

## UC-FCFG-23 — A configuração NFS-e com a série antiga "RPS" salva `[must]` `[T0]`

**Dado** uma empresa cuja configuração da NFS-e foi criada com a série "RPS" (o padrão da coluna `serie_default`)
**Quando** abre o card NFS-e de Fiscal › Configuração e salva
**Então** o card abre com a Série da DPS "1" e o salvar passa. Se o salvar voltar com erro de validação, o topo do card diz que nada foi salvo e qual campo travou.

- **Por que existe:** o `POST /nfse/configuracao` só aceita série numérica de até 5 dígitos. Com "RPS" gravado, nenhum campo do card salvava, e o único sinal era o erro pequeno embaixo da Série (achado ao gravar a alíquota do Simples da WR2 Cobrança, 2026-12-21). A emissão já usa "1" no lugar de série não numérica (`NfseEmissaoService`), então a nota não muda.
- **Sem escrita em banco:** nada converte as linhas antigas. Abrir a tela não grava nada; a série vira "1" só quando a empresa salva o card.
- **Teste:** `Modules/NFSe/Tests/Feature/NfseConfiguracaoContratoTest.php` — `it('UC-FCFG-23 · config com a série antiga "RPS" abre com "1" e salvar o card passa')` · `tests/js/fiscal-config-nfse-serie.test.ts`.
- **Status:** 🧪 veredito das lanes `PHP / Pest (NFSe · MySQL)` e vitest.

## UC-FCFG-24 — As funções da nota ligam por empresa `[must]` `[T0]`

**Dado** a aba *Certificado e regime*, card **Funções da nota** **Quando** quem tem `fiscal.config.edit` liga uma função
**Então** ela vale só na empresa da sessão; sem a permissão, 403; função que não existe e documento de tamanho errado são
recusados. Tudo nasce desligado. O comando `fiscal:funcoes {empresa}` mostra, liga e desliga o mesmo.

- **2026-12-28:** a lista ganhou "peças do kit" (`kit_em_pecas`, R-NFE-052); o kit pode ter a própria escolha no cadastro (UC-PEDIT-44).
- **Teste:** `Modules/NfeBrasil/Tests/Feature/FuncoesDaNotaTest.php` — `UC-FCFG-24 · …` e `UC-FNFE-105 · com tudo desligado …`.
- **Status: 🧪**

## UC-FCFG-25 — O roteiro de notas de teste só vai à homologação `[must]` `[T0]`

**Dado** uma empresa em **produção** com a função `notas_de_teste` ligada **Quando** os 16 passos do roteiro rodam (serviço,
NF-e no estado, fora do estado e a prazo, carta de correção, devolução, cancelamento, inutilização, NFC-e com e sem CPF,
cancelamento, NFC-e emitida sem internet, NF-e e NFC-e com CBS e IBS em destaque, NFS-e na produção restrita nacional e o cancelamento dela) **Então** toda conexão e todo XML saem com ambiente 2, na série 889, válidos no
esquema oficial; o último número da empresa, o estoque e os avisos ao cliente não mudam. A NFS-e de teste não é gravada como nota.

- **Uso:** `php artisan fiscal:notas-de-teste {empresa}` ou o card da aba *Certificado e regime*.
- **Teste:** `Modules/Fiscal/Tests/Feature/NotasDeTesteTest.php` — `UC-FCFG-25 · …`, com SEFAZ simulada.
- **Status: 🧪**

## UC-FCFG-26 — A trava segura a nota de verdade `[must]` `[T0]`

**Dado** uma nota de teste **Quando** a conexão ou o XML assinado não forem de homologação, ou o endereço da NFS-e de teste for o de produção, **Então** nada é enviado. Quem
chama não escolhe ambiente, série nem número; nota de teste não sai de venda; empresa que usa a série 889 nas notas dela é recusada.

- **Teste:** `Modules/Fiscal/Tests/Feature/NotasDeTesteTest.php` — `UC-FCFG-26 · …`.
- **Status: 🧪**

## UC-FCFG-27 — Nota de teste não se mistura com as de verdade `[must]`

**Dado** notas de teste autorizadas **Então** elas, os eventos e a faixa inutilizada delas não aparecem em lista, total do mês,
SPED, resumo do dia nem na sequência de números.

- **Teste:** `Modules/Fiscal/Tests/Feature/NotasDeTesteTest.php` — `UC-FCFG-27 · …`.
- **Status: 🧪**

## UC-FCFG-28 — Quem pode rodar, e o que a tela mostra `[must]` `[T0]`

**Dado** a função desligada **Então** o card não aparece e a rota responde 404; sem `fiscal.config.ambiente`, 403. **Quando** o
roteiro roda, cada passo mostra a resposta da SEFAZ; se ela não responder, os outros não são tentados.

- **Teste:** `Modules/Fiscal/Tests/Feature/NotasDeTesteTest.php` — `UC-FCFG-28 · …` · `tests/js/fiscal-notas-de-teste.test.tsx`.
- **Status: 🧪**

## UC-FCFG-30 — Sem os dados da empresa, a nota não sai e a recusa diz o que falta `[must]`

**Dado** uma empresa criada só no online, com certificado, regime e NCM **Quando** ela emite NF-e ou NFC-e sem CNPJ e endereço
próprios **Então** nada é enviado, e a mensagem manda preencher *Dados da empresa na nota*.

- **Teste:** `Modules/Fiscal/Tests/Feature/EmitenteDaEmpresaTest.php` — `UC-FCFG-30 · …`, com SEFAZ simulada.
- **Status: 🧪**

## UC-FCFG-31 — A empresa preenche os próprios dados, e a nota sai com eles `[must]` `[T0]`

**Dado** a função `cadastro_emitente` ligada **Quando** quem tem `fiscal.config.edit` digita o CNPJ, busca o resto e salva
**Então** a NF-e e a NFC-e saem com CNPJ, razão social, inscrição, endereço e cidade dela. Buscar só preenche; quem grava é o salvar.
A cidade sai do CEP, com o código do IBGE.

- **Teste:** `EmitenteDaEmpresaTest.php` — `UC-FCFG-31 · …` · `tests/js/fiscal-dados-da-empresa.test.tsx`.
- **Status: 🧪**

## UC-FCFG-32 — Quem usa o programa instalado só vê `[must]` `[T0]`

**Dado** uma empresa que recebe o cadastro do programa instalado **Quando** ela abre o quadro ou alguém tenta gravar **Então** os
dados aparecem sem edição, a gravação é recusada e nada muda.

- **Teste:** `EmitenteDaEmpresaTest.php` — `UC-FCFG-32 · …` · `tests/js/fiscal-dados-da-empresa.test.tsx`.
- **Status: 🧪**

## UC-FCFG-33 — Desligado por empresa e só na própria empresa `[must]` `[T0]`

**Dado** a função desligada **Quando** alguém abre ou grava **Então** o quadro não aparece e a gravação responde 404; sem a permissão,
403; a empresa é sempre a da sessão.

- **Teste:** `EmitenteDaEmpresaTest.php` — `UC-FCFG-33 · …`.
- **Status: 🧪**

## UC-FCFG-34 — Dado que a SEFAZ recusaria não é gravado `[must]`

**Dado** o quadro **Quando** o CNPJ é inválido, tem letras ou é diferente do certificado, falta a inscrição, o CEP não existe ou é de
outro estado, ou a empresa que já emitiu troca de CNPJ **Então** nada é gravado e o campo diz por quê. "Já emitiu" vale para toda
NF-e, NFC-e e NFS-e que não foi recusada, inclusive em contingência ou no meio do envio. Estado da loja por extenso vira a sigla; o que
não dá para reconhecer é recusado, nunca trocado. CNPJ que está em outra empresa do sistema gera aviso, sem dizer qual.

- **Teste:** `EmitenteDaEmpresaTest.php` — `UC-FCFG-34 · …`.
- **Status: 🧪**

## UC-FCFG-35 — O regime da nota acompanha o da Tributação `[must]`

**Dado** a função ligada **Quando** a empresa escolhe Lucro Presumido ou Real na Tributação **Então** a nota sai como regime normal.
O Simples acima do limite do estado é mantido, e com a função desligada nada muda. Salvar só o endereço, ou gravar a Tributação pela
primeira vez com "Simples", não rebaixa quem já está no regime normal: isso só acontece quando a pessoa troca o regime.

- **Teste:** `EmitenteDaEmpresaTest.php` — `UC-FCFG-35 · …`.
- **Status: 🧪**

## Trilha do tempo

- 2026-12-21 · [W+C] `UC-FCFG-23` — série "RPS" da configuração NFS-e antiga abre como "1"; aviso de erro no topo do card. UC-FCFG-13/22 relidos: a regra de validação do POST não mudou.

- 2026-12-21 · [W+C] `UC-FCFG-22` — alíquota efetiva do Simples no card da NFS-e (pTotTribSN do ME/EPP), decisão [W] "Aprovo a opção (a)". UC-FCFG-13/14/20 relidos: o card ganhou um campo, as regras deles não mudam.

- 2026-12-14 · [C] Onda E: `UC-FCFG-21` — validade no dia do vencimento e texto do A3. Os UC-FCFG-01..20 não mudam.

- 2026-11-05 · [C] `UC-FCFG-11` — fallback do CNPJ titular lia a chave errada do painel (D12 da auditoria). Corrigido no `ConfigController`; teste novo no `ConfigControllerTest`.
- 2026-10-27 · [F+C] Backlog: alíquota do Simples do mês, para produto e para serviço, pedido da Art Laser (US-PROD-032). Sem id.
- 2026-10-21 · [C] `UC-FCFG-10` — a seção Contingência SEFAZ ganha a escolha de modo (SVC-AN · SVC-RS ·
  EPEC, US-NFE-071). Revalidei os UC-FCFG-01..09: a mudança na tela fica só dentro da seção de
  contingência e nenhum deles a cobre além do UC-FCFG-04 (estado e duração), que segue valendo —
  o payload ganhou `modo`, `svcDaUf` e `uf`, sem tirar chave.
- 2026-07-15 · [CC] stub criado no Passo 3 do programa de ondas — **0 UC**.
- 2026-09-04 · [C] Item A5 (PR 3/3 — cerimônia da troca). A troca de ambiente deixa de ser radio
  + botão e passa a exigir o destino digitado à mão + motivo de 15+, validados NO SERVIDOR; o
  evento de auditoria passa a carregar o motivo. `UC-FCFG-07`. **Nenhum teste re-executado.**
- 2026-09-04 · [C] Item A5 (PR 2/3 — gate `fiscal.config.ambiente`). Nasce a permissão, DECLARADA
  em `DataController::user_permissions` (Camada 3) e provisionada — mas **nunca atribuída** por
  comando: conceder é ato de [W]. O enforcement é de SERVIDOR, em
  `CertificadoController::garantirGateAmbiente`, e cobre as duas ações de risco. Fecha um buraco
  real: o `updateAmbiente` não tinha gate nenhum. `UC-FCFG-06`. **Nenhum teste re-executado.**
- 2026-09-04 · [C] Item A5 (PR 1/3 — abas + cards). As 4 abas recebem os rótulos do protótipo
  (`Certificado e regime` · `Séries` · `Ambiente e certificado` · `SPED`) **sem** trocar as chaves
  de URL; a aba `cert` vira **uma** região ancorada `data-contract="fiscal-config-cert-regime"`,
  trazendo pra dentro dela o card de regime/tributação que vivia fora (era o `gap-parcial` do
  [`fiscal-config.map.json`](../../../../memory/requisitos/Fiscal/fiscal-config.map.json)); e nasce
  o 4º card, **Envio de documentos**, com `UC-FCFG-05`. **Nenhum teste re-executado** (Pest = CT 100).
- 2026-07-27 · [CC] `sdd-from-source` (Onda 1 / S2): **3 UC** derivados do §6 do SDD; 2 herdam testes existentes, 1 nasce com teste novo. Os 5 itens de backlog que citavam a feature flag do SPED foram **movidos** para a tela dona (`Sped`) em vez de duplicados. Divergência charter × código registrada, **não** resolvida (intenção é de [W]).
- 2026-10-29 · [W+C] Pedido P-155 "Dois CNPJs com regimes diferentes na mesma conta" (Sabor Brasil), registrado com casos-backlog/novo.mjs. Sem id de UC.

## UC-FCFG-36 — A alíquota provisória do Simples não vai para produção `[must]` `[T0]`

**Dado** uma empresa ME/EPP do Simples com a alíquota efetiva gravada sem a confirmação de quem conferiu o extrato do DAS
**Quando** alguém troca a NFS-e para produção, ou muda o número com a empresa já em produção
**Então** o servidor recusa, diz que a alíquota é provisória e nada grava. Com "Conferi no extrato do DAS" marcada, grava com a data, e quem confirmou fica no registro de atividades. Mudar o número desmarca a confirmação. Homologação aceita a provisória.

- **Por que existe:** a alíquota de teste gravada em homologação seguiria para a nota real na troca de ambiente. [W] 2026-12-28: "Fazer a trava". O que já estava gravado nasce sem confirmação.
- **Última trava:** a emissão em produção também recusa a provisória antes de chamar a Sefin (empresa que entrou no Simples depois de já estar em produção). MEI e não optante não usam o campo e não são afetados.
- **Teste:** `Modules/NFSe/Tests/Feature/NfseConfiguracaoContratoTest.php` — `UC-FCFG-36 · …` (2 casos) · `tests/js/fiscal-aliquota-do-simples.test.tsx`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NFSe · MySQL)`.

## UC-FCFG-37 — Anexo e receita de 12 meses do Simples sempre à vista `[must]`

- **Dado** a empresa com a função "Simples 2027" desligada
- **Quando** abro Funções da nota
- **Então** vejo o anexo e a receita dos últimos 12 meses, e salvar os dois não liga função nenhuma
- **Por quê:** o DAS do Financeiro usa esses dados (UC-IMP-12), e ligar a função muda a nota emitida.
- **Teste:** `tests/js/fiscal-config-simples.test.tsx`
- **Status:** 🧪

## UC-FCFG-38 · O serviço e o ISS da NFS-e se escolhem pelo nome `[must]` `[fiscal]`

- **Dado** a configuração da NFS-e
- **Quando** escrevo o que a empresa faz ("banner") e o ISS da cidade
- **Então** escolho o serviço numa lista com o código já certo, a cidade pelo nome, e a nota sai com eles. O CNPJ da empresa vem sugerido
- **Por quê:** [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né."
- **Teste:** `NfseSemAjudaTest`
- **Status:** 🧪 local, 2026-12-31

## UC-FCFG-39 · A loja que emite com o próprio CNPJ se cadastra na tela `[must]` `[T0]` `[fiscal]`

- **Dado** uma empresa com mais de uma loja
- **Quando** cadastro série, regime e endereço de uma loja e envio o certificado dela
- **Então** a loja nasce em teste, com série sugerida que ninguém usa; ir para produção pede PRODUÇÃO escrito e o motivo. A série da empresa, a loja de outra empresa e o certificado de outro CNPJ são recusados, e nada fica gravado. A tela diz o que falta em cada loja. Quem tem uma loja só não vê o quadro
- **Por quê:** antes, só por comando no servidor (`nfe:loja-emissora`), que agora usa a mesma gravação. [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né."
- **Teste:** `NfeCertificadoDaLojaTest` · `tests/js/fiscal-lojas-que-emitem.test.tsx`
- **Status:** 🧪 local, 2026-12-31

## UC-FCFG-40 · A tela pede o ISS de cada serviço que a empresa vende `[must]` `[fiscal]`

- **Dado** uma empresa em que o ISS segue a tabela da cidade e que tem produto com outro código de serviço
- **Quando** abro a configuração da NFS-e
- **Então** vejo um campo de ISS por serviço, com o nome dele; acima de 5% não grava. Quem é do Simples ou do MEI não vê o quadro, e o que está gravado não se perde
- **Por quê:** [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né."
- **Teste:** `NfseSemAjudaTest` · `tests/js/nfse-so-o-servico.test.tsx`
- **Status:** 🧪 local, 2026-12-31

## UC-FCFG-41 · O perfil do SPED é escolhido por empresa `[must]` `[T0]` `[fiscal]`

- **Dado** uma empresa que o estado enquadrou no perfil B
- **Quando** quem tem `fiscal.config.edit` escolhe "Perfil B" em Funções da nota e salva
- **Então** o SPED dela sai com `IND_PERFIL` B, nos dois geradores; empresa sem escolha segue no A. A escolha de uma empresa não vale em outra, e salvar sem o campo não apaga o que está gravado
- **Registros:** os mesmos nos dois perfis. Na tabela 2.6.1.2 da NT EFD ICMS IPI 2026.001 v1.0, C100, C101, C170 e C190 dos modelos 55 e 65 têm a mesma obrigatoriedade em A e B. O perfil B muda o talão modelo 02 (C300 no lugar do C350), o cupom de ECF (C460 e C470 saem) e as contas de consumo, que o sistema não escreve
- **Sem enquadramento:** vale o A (mesma NT, 2.6.1, nota j)
- **Teste:** `SpedDasNotasTest` · `SpedEstruturaLeiauteTest` · `tests/js/fiscal-config-simples.test.tsx`
- **Status:** 🧪

## UC-FCFG-42 · As alíquotas do Simples da DAS ficam guardadas por competência `[must]` `[T0]` `[fiscal]`

- **Dado** uma empresa do Simples com a DAS do mês na mão
- **Quando** quem tem `fiscal.config.edit` informa a competência e a alíquota de mercadoria (NF-e), a de serviço (NFS-e) ou as duas
- **Então** fica uma linha por competência, com quem informou, e a tela mostra da mais nova para a mais antiga. Falta a DAS do mês passado: a tela diz de quando é a última e qual informar
- **Repetir o mês:** o mesmo número não grava de novo; número diferente só entra por "Corrigir", e o registro de atividade guarda antes e depois
- **Recusa:** mês que não chegou, linha sem nenhuma alíquota, zero e acima de 33% (a maior nominal dos Anexos)
- **Empresa:** uma não vê nem muda a da outra. Fora do Simples o quadro não aparece, a não ser que já tenha histórico
- **Não faz:** não muda nota, DAS do Financeiro nem preço. A conta pelo Anexo aparece só para conferir a de mercadoria; vale a DAS
- **Teste:** `AliquotaDaDasTest` · `tests/js/fiscal-aliquota-das.test.tsx`
- **Status:** 🧪
