---
id: resources-js-pages-fiscal-nfse-casos
casos: NFS-e Emitidas · /fiscal/nfse
irmaos: Nfse.charter.md (lei) · memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md (§6 CU)
tecnica: Caso de uso = narrativa do operador + critério de aceite (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2027-01-01"
last_run_ci: "revalidado em 2027-01-01: documento com ou sem pontuação (UC-FNFSE-14), páginas, limpar a busca e número dos chips (UC-FNFSE-26..28, testes novos). Anterior: revalidado em 2026-12-24: a tela mudou no #13387 e as lanes do fiscal e da NFS-e passaram inteiras na máquina, com os UC desta página. Anterior: revalidado em 2026-12-18: a única mudança da tela depois de 2026-12-14 é o #12418 (gaveta da NFS-e), o mesmo PR que revalidou o UC-FNFSE-19; o squash pôs o .tsx em 2026-12-15. UC-FNFSE-20 (envio ao tomador) é backend e não toca a tela. Anterior: revalidado em 2026-12-11: a linha abre a gaveta da NFS-e (UC-FNFSE-19, teste vitest próprio, 4 casos verdes local; sem a gaveta os 4 falham). UC-FNFSE-16 segue: XML e PDF continuam na linha, e clicar neles não abre a gaveta. UC-FNFSE-01..15 e 17 não citam a linha clicável. Anterior: revalidado em 2026-12-02: saiu o botão Emitir do topo (emissão só pelas vendas), a busca usa a lupa e a linha ganhou XML e PDF (UC-FNFSE-16/17, testes novos). UC-FNFSE-01..15 não citam o botão nem as ações da linha. Anterior: revalidado em 2026-11-24 ao levar a tela à forma do protótipo: primário 'Emitir' no topo (leva a /nfse/emitir) e a busca numa linha própria, com os chips numa linha só. Nenhum UC cita o arranjo nem o botão; os filtros e a busca seguem os mesmos (UC-FNFSE-13..15). Anterior: 0 UC executado nesta corrida — os 4 UC herdam testes que JÁ existem; veredito pendente das lanes PHP / Pest (NfeBrasil · MySQL) e Pest Fiscal"
related_us: [US-FISCAL-005, US-NFE-069]
---

# Casos de Uso & Aceite — NFS-e Emitidas

> **Revalidação `last_run` 2026-09-01 — Onda 1 Fiscal (saneamento `fx-*` → DS):** a tela mudou
> em **camada de apresentação apenas** — 5 `fx-chip` → `<Button>`, `fx-search` + `<input
> type="search">` → `<Input>`, `fx-filters` → `<Inline>`, e o campo de competência saiu de
> `<input type="month" className="fx-search">` com `style` inline para `<Input type="month">`
> (a primitiva já dá borda, raio e altura). Conferi os 4 UC um a um: **UC-FNFSE-01/02/03 são
> backend** (escopo multi-tenant, gate `fiscal.nfse.view`, competência malformada). O
> **UC-FNFSE-04 é o único que fala do cabeçalho** e foi conferido de perto: os testes dele
> assertam o **shape do `counts`** (6 chaves) e o render Inertia com `filters/counts` — tudo no
> Controller, que este PR não toca. Dos 6 indicadores, 5 vivem nos chips (preservados, com o
> `contrato-de-tela` verde nas 5 copies) e o faturamento vive no `crumb`, intocado.
> **Nenhum teste foi re-executado** (Pest = CT 100); os vereditos seguem como estavam.

> **Revalidação `last_run` 2026-08-28 — o que foi conferido:** este PR muda a tela em **um único ponto**: o atributo `data-contract="fiscal-nfse-filters"` no wrapper, âncora do mapa [`fiscal-nfse.map.json`](../../../../memory/requisitos/Fiscal/fiscal-nfse.map.json). Conferi o diff do `.tsx` contra a lista de UC deste arquivo — **nenhum UC depende de atributo de DOM**, logo nenhum aceite mudou. **Nenhum teste foi re-executado** nesta revalidação (Pest = CT 100); os vereditos seguem como estavam.

> Persona: **Eliana [E] (contadora)** — confere as notas de **serviço** do mês sem abrir o módulo NFSe legado.
>
> **Âncora:** `CU-FISC-04`, `CU-FISC-12` e `CU-FISC-13` do
> [SDD §6](../../../../memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md). Os UC derivam do **CU**, nunca do `.tsx`.
>
> **Status:** ✅ provado por teste verde que cita o UC · 🧪 tem teste, **veredito pendente da lane** · ⬜ não verificado · ❌ quebrou.

## Força do veredito

| Teste | Lane | Bloqueia merge? |
|---|---|---|
| `NfseCockpitMultiTenantTest` | `PHP / Pest (NfeBrasil · MySQL)` | ✅ **sim** — required no [baseline](../../../../governance/required-checks-baseline.json) e na allowlist do workflow |
| `NfseCockpitControllerTest` | `Pest Fiscal` (**pula** em SQLite) + suíte noturna CT 100 | ❌ **não** — advisory |
| `fiscal-densidade.test.tsx` | `Fiscal Densidade Gate` (vitest/jsdom) | ❌ **não** — advisory |
| `SeparacaoNotasDaVendaContratoTest` | `PHP / Pest (NfeBrasil · MySQL)` (allowlist do workflow) | ✅ **sim** — mesma lane required; os casos com banco pulam fora do MySQL |

## Rastreabilidade

| UC | O que defende | Prio | CU (SDD §6) | Teste que o cita | Status |
|---|---|---|---|---|---|
| UC-FNFSE-01 | isolamento da listagem | `[must]` `[T0]` | CU-FISC-12 | `NfseCockpitMultiTenantTest` | 🧪 |
| UC-FNFSE-02 | gate de permissão da tela | `[must]` `[T0]` | CU-FISC-13 | `NfseCockpitControllerTest` | 🧪 |
| UC-FNFSE-03 | competência inválida não derruba | `[must]` | CU-FISC-04 | `NfseCockpitControllerTest` | 🧪 |
| UC-FNFSE-04 | os 6 indicadores da competência | `[should]` | CU-FISC-04 | `NfseCockpitControllerTest` | 🧪 |
| UC-FNFSE-05 | a densidade escolhida acompanha a navegação | `[should]` | **—** (ver nota no caso) | `fiscal-densidade.test.tsx` | 🧪 |
| UC-FNFSE-06 | a venda se separa em mercadoria e serviço; as partes somam o total | `[must]` | **—** (US-NFE-069) | `SeparacaoNotasDaVendaContratoTest` | 🧪 |
| UC-FNFSE-07 | desconto e acréscimos rateados pelo bruto; frete na NF-e | `[must]` | **—** (US-NFE-069) | `SeparacaoNotasDaVendaContratoTest` | 🧪 |
| UC-FNFSE-08 | venda e natureza de outra empresa não entram | `[must]` `[T0]` | **—** (US-NFE-069) | `SeparacaoNotasDaVendaContratoTest` | 🧪 |
| UC-FNFSE-09 | natureza pendente não decide imposto | `[should]` | **—** (US-NFE-069) | `SeparacaoNotasDaVendaContratoTest` | 🧪 |
| UC-FNFSE-20 | NFS-e autorizada vai ao tomador com PDF, XML e os boletos em aberto anexados | `[must]` `[fiscal]` `[T0]` | US-FIN-091 CU-BJ-04 · decisões [W] 2026-12-11 | `NfseEnviadaAoTomadorTest` (7) | 🧪 |

---

## UC-FNFSE-01 — A lista nunca mostra NFS-e de outro business `[must]` `[T0]`

**Dado** notas de serviço do business ativo e de outro business
**Quando** a lista carrega
**Então** só as do business ativo aparecem.

- **Regressão que defende:** vazamento cross-tenant Tier 0 ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)). A contraparte deste teste usa um business **semeado** (não um id fictício), porque esta tabela tem chave estrangeira para o cadastro de empresas — detalhe que já derrubou o teste irmão do certificado.
- **Teste:** `Modules/Fiscal/Tests/Feature/NfseCockpitMultiTenantTest.php` — `it('UC-FNFSE-01 · NfseEmissao HasBusinessScope esconde cross-tenant da listagem do cockpit Nfse')`
- **Status:** 🧪 lane **required**; veredito pendente.

## UC-FNFSE-02 — A tela exige `fiscal.nfse.view` `[must]` `[T0]`

**Dado** um usuário sem `fiscal.nfse.view` e sem `superadmin`
**Quando** abre `/fiscal/nfse`
**Então** recebe 403.

- **Âncora de contrato:** `R-FISCAL-003` do [SPEC.md](../../../../memory/requisitos/Fiscal/SPEC.md) §3.
- **Teste:** `Modules/Fiscal/Tests/Feature/NfseCockpitControllerTest.php` — `it('UC-FNFSE-02 · GET /fiscal/nfse aborta 403 sem permission superadmin nem fiscal.nfse.view')`
- **Status:** 🧪 advisory + noturna.

## UC-FNFSE-03 — Competência malformada não derruba a tela `[must]`

**Dado** que a contadora chega com um mês inválido na URL
**Quando** a tela processa o filtro
**Então** ela ignora o valor inválido e responde normalmente — sem erro de servidor.

- **Regressão que defende:** a competência vem da URL e é interpretada como data; entrada malformada virava 500. Este é o tipo de quebra que só aparece quando alguém compartilha um link editado à mão.
- **Teste:** `NfseCockpitControllerTest` — `it('UC-FNFSE-03 · filtro mes invalido nao crasha (ignora silenciosamente)')`
- **Status:** 🧪 advisory + noturna.

## UC-FNFSE-04 — O cabeçalho traz os 6 indicadores da competência `[should]`

**Dado** a tela carregada com uma competência
**Quando** a contadora lê o topo
**Então** encontra quantas notas de serviço existem no total, quantas foram autorizadas, quantas foram rejeitadas, quantas ainda estão em processamento, quantas foram canceladas e o faturamento de serviço do período.

- **Regressão que defende:** sumir com um indicador no refactor e a conferência do mês virar contagem manual.
- **Teste:** `NfseCockpitControllerTest` — `it('UC-FNFSE-04 · counts shape canon — 6 chaves obrigatorias')` e `it('UC-FNFSE-04 · GET /fiscal/nfse renderiza Inertia Fiscal/Nfse com filters/counts canon')` · contrato de estados em `NfseCockpitMultiTenantTest` — `it('UC-FNFSE-04 · STATUS constants estão definidas no Model — Controller depende delas')`
- **Status:** 🧪 advisory + **required** (o terceiro está na lane que bloqueia).

---

## UC-FNFSE-05 — A densidade escolhida acompanha a navegação `[should]`

**Dado** a contadora conferindo a competência na lista de NFS-e
**Quando** ela escolhe **Compacto** para ver mais linhas por tela, e depois abre o Cockpit ou a lista de NF-e
**Então** a tabela de lá já abre compacta — a preferência é do operador, não da tela.

- **Âncora:** na fonte de design as três telas de notas são a **mesma função** (`FxNotasPage`,
  chamada com `preset` diferente — [`fiscal-page.jsx:346,541-543`](../../../../prototipo-ui/cowork/Wagner/fiscal-page.jsx)),
  e a escolha persiste em `fxLS("oimpresso.fiscal.densidade")` (`:358,363`). O compartilhamento
  é grátis lá porque há um dono só; aqui a produção separou em três arquivos.
- **Estado que corrige (medido em `origin/main` d23bc3df34):** esta tela não tinha o controle
  (`fx-density` = 0), e o Cockpit — o único que tinha — guardava a escolha em `useState`, que
  morre ao trocar de tela.
- **Regressão que defende:** alguém reintroduzir estado local de densidade numa das telas. A
  preferência volta a morrer na navegação, e o sintoma é silencioso — cada tela "funciona".
- **Teste:** `tests/js/fiscal-densidade.test.tsx` —
  `it('UC-FNFSE-05 · escolher Relaxado na NFS-e faz a NF-e abrir relaxada (o caminho de volta)')`,
  `it('UC-FNFSE-05 · storage indisponível não derruba a tela (janela privada)')` e
  `it('UC-FNFSE-05 · todo valor de densidade tem classe correspondente no CSS')`.
- **Mordida provada (contrafactual 2026-09-04):** devolver `useState('comfort')` a esta tela — o
  defeito exato que o Cockpit tinha — derruba **2** casos, com a mensagem nomeando o sintoma
  (*"a NF-e ignorou a escolha feita na NFS-e"*); divergir a chave da fonte de design derruba **1**.
  Restaurado, 6/6 verde.
- **Por que `—` na coluna CU:** os CU do SDD §6 tratam do que a pessoa fiscal **faz** (isolar
  tenant, conferir competência, ler indicadores); nenhum trata de preferência de exibição.
  Ancorar num CU plausível fecharia a lacuna do painel derivado sem lastro (LC-11).
- **O que NÃO cobre:** a navegação HTTP real entre as rotas — o jsdom não a faz. A troca de
  página com o Inertia no meio é olho humano no smoke (R1).
- **Status:** 🧪 advisory (vitest/jsdom — não toca banco, logo não vira `skipped`).

---

## Separação da venda em NF-e + NFS-e (US-NFE-069 · UC-FLX-27 / UC-FLX-31)

> **Por que aqui:** a separação produz a parte que esta tela vai listar (a NFS-e da venda). A
> parte NF-e já existe; a novidade é o lado serviço. `Sells/Show.casos.md` e `Fiscal/Nfe.casos.md`
> estão em PRs abertos (#9637, #9629, #9632) — este bloco evita os três.
>
> **Escopo do PR-1:** só o serviço que separa (`Modules/NfeBrasil/Services/SeparacaoNotasDaVenda.php`).
> Nada emite: `NfeService::recusarItensDeServico` segue recusando NF-e com item de serviço e
> `NfseController::emitirParaTransaction` não foi tocado. Disparo no Faturado e emissão ficam em aberto.
>
> **Por que `—` na coluna CU:** os CU do SDD §6 tratam da listagem; a âncora destes casos é o aceite
> "separar as linhas" da US-NFE-069 no [SPEC do NfeBrasil](../../../../memory/requisitos/NfeBrasil/SPEC.md).

## UC-FNFSE-06 — A venda se separa em mercadoria e serviço, e as partes somam o total `[must]`

**Dado** uma venda com linhas de produto que o contador decidiu como `mercadoria` e como `servico`
**Quando** a separação roda
**Então** as linhas de mercadoria ficam na parte NF-e, as de serviço na parte NFS-e (com o
`codigo_servico` gravado na natureza), e a soma das duas partes é o `final_total`, centavo a centavo.

- **Regressão que defende:** nota que soma diferente da venda (REGRA MESTRE de valor).
- **Prova dupla:** cada exemplo tem o esperado escrito à mão e é refeito por um segundo caminho
  em reais, sem banco (`separacaoEsperada`).
- **Teste:** `Modules/NfeBrasil/Tests/Feature/SeparacaoNotasDaVendaContratoTest.php` —
  `it('UC-FNFSE-06 · a venda se separa em mercadoria e serviço e as duas partes somam o final_total, centavo a centavo')`
  (3 vendas: só mercadoria, só serviço, mista) e
  `it('UC-FNFSE-06 · lê a natureza e o código de serviço que o contador gravou')` (com banco).
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-07 — Desconto e acréscimos rateados pelo bruto; frete inteiro na NF-e `[must]`

**Dado** uma venda mista com desconto, frete ou acréscimo
**Quando** a separação roda
**Então** o frete vai inteiro para a parte NF-e (é o `vFrete` que a NF-e já monta); o resto
(`final_total − Σ bruto − frete`) é rateado proporcional ao bruto de cada parte, a parte serviço
arredondada a 1 centavo e a parte mercadoria absorvendo a sobra. Sem mercadoria, o frete vai para a
NFS-e e a separação avisa (`frete_sem_mercadoria`).

- **Regra decidida por [W] em 2026-10-21** (regra A, contra desconto todo na mercadoria ou todo no serviço): `SeparacaoNotasDaVenda::REGRA_RATEIO`.
- **Teste:** `it('UC-FNFSE-07 · o desconto é rateado pelo bruto e o frete vai inteiro para a NF-e')`,
  `it('UC-FNFSE-07 · o centavo que não divide fica na mercadoria, nunca some')` e
  `it('UC-FNFSE-07 · venda só de serviço com frete leva o frete para a NFS-e e avisa')`.
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-08 — Venda e natureza de outra empresa não entram `[must]` `[T0]`

**Dado** uma venda do tenant 99 e uma natureza gravada pelo 99 para um produto do 98
**Quando** o 98 pede a separação
**Então** a venda do 99 é recusada (não encontrada) e a natureza do 99 não classifica a linha do 98.

- **Regressão que defende:** vazamento cross-tenant ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
  O caso positivo (o 99 separa a própria venda) prova que a recusa vem do tenant, não do dado.
- **Teste:** `it('UC-FNFSE-08 · venda de outra empresa é recusada')` e
  `it('UC-FNFSE-08 · natureza gravada por outra empresa não classifica a linha')`.
- **Status:** 🧪 veredito pendente da lane (pula fora do MySQL — leia assertions).

## UC-FNFSE-09 — Natureza pendente não decide imposto `[should]`

**Dado** um produto com natureza `pendente`
**Quando** a separação roda
**Então** a linha fica na parte mercadoria (como a emissão faz hoje) e o produto volta listado em
`pendentes` — a separação não escolhe ICMS nem ISS (D-NATUREZA).

- **Bloqueio:** o aceite da US-NFE-069 pede que pendente **bloqueie** o faturamento — a separação
  só lista; quem bloqueia é a emissão das duas notas (UC-FNFSE-12).
- **Teste:** `it('UC-FNFSE-09 · natureza pendente fica na mercadoria e volta listada, sem decidir imposto')`.
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-10 — A NF-e da venda separada leva só a parte mercadoria `[must]`

**Dado** a venda mista do UC-FNFSE-07 (3 × 33,33 + instalação 150,00, desconto 17,50, frete 20,00, total 252,49)
**Quando** a NF-e é emitida com a venda separada (botão "Emitir NF-e + NFS-e")
**Então** a nota tem só a linha de mercadoria, vNF = pagamento = **112,99**, e guarda na metadata a regra
e o total da parte serviço (**139,50**); NF-e + NFS-e somam o `final_total`, centavo a centavo.
Sem a separação, a NF-e da mesma venda segue recusada por ter serviço (R-NFE-034).

- **Teste:** `it('UC-FNFSE-10 · a NF-e da venda separada leva só a parte mercadoria, com o total e o frete dela')`
  e `it('UC-FNFSE-10 · sem a separação a NF-e continua recusando o item de serviço (controle)')` em
  `Modules/NfeBrasil/Tests/Feature/EmissaoSeparadaContratoTest.php`.
- **Decomposição no XML:** a parte de 112,99 sai com vFrete 20,00 e vDesc 7,00 (R-NFE-025, #9738). Até
  2026-10-21 o `montarItensNfe` compensava desconto com frete e ela saía com vFrete 13,00 e vDesc 0.
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-11 — A NFS-e da venda separada leva só a parte serviço `[must]`

**Dado** a mesma venda
**Quando** a NFS-e é pedida com `separada`
**Então** o valor dos serviços é **139,50** e o código LC 116 é o que o contador gravou na natureza do
produto (`24.01`); o valor mandado no corpo é ignorado. Sem `separada` sai igual, porque mercadoria não entra em NFS-e (UC-NFSEM-20);
a venda só de serviço leva o `final_total`. Serviços com códigos diferentes saem em uma nota por código (UC-NFSEM-17); NFS-e já em curso para a venda recusa (409).

- **Teste:** `it('UC-FNFSE-11 · a NFS-e da venda separada leva o total da parte serviço e o código do contador, ignorando o valor do corpo')`
  e `it('UC-FNFSE-11 · sem a separação, a venda mista leva só o serviço e a venda só de serviço leva o final_total')`.
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-12 — Natureza pendente bloqueia; a prévia exige permissão e respeita o tenant `[must]` `[T0]`

**Dado** uma venda com produto de natureza `pendente`
**Quando** pede as duas notas
**Então** a NFS-e volta 422 `natureza_pendente` sem montar payload e a NF-e separada recusa.
A prévia das duas partes (`GET /nfe-brasil/api/transactions/{tx}/separacao`) volta 403 sem `nfse.emit`
e 404 para venda de outra empresa (a dona enxerga a própria).

- **Teste:** `it('UC-FNFSE-12 · natureza pendente bloqueia as duas notas da venda separada')` e
  `it('UC-FNFSE-12 · a prévia das duas partes exige permissão de NFS-e e não lê venda de outra empresa')`.
- **Status:** 🧪 veredito pendente da lane (pula fora do MySQL — leia assertions).

## UC-FNFSE-13 — Os chips filtram pela situação da nota de serviço `[must]` `[T0]`

**Dado** notas de serviço da empresa emitida, com erro, em rascunho, processando e cancelada, e uma da vizinha
**Quando** o operador escolhe um chip
**Então** "autorizadas" traz a emitida, "rejeitadas" a com erro, "em processamento" o rascunho e a que está
processando, e "canceladas" a cancelada; sem chip vêm as cinco, da mais nova para a mais antiga, e nunca a da vizinha.

- **Teste:** `it('UC-FNFSE-13 · os chips filtram pela situação da nota de serviço, só da empresa')`.
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-14 — A busca acha por número, código de verificação, nome e documento do tomador `[must]` `[T0]`

**Dado** as mesmas notas, e a vizinha com um tomador de mesmo nome
**Quando** o operador busca
**Então** acha pela parte do número, do código de verificação, do nome, do CNPJ e do CPF do tomador, e a nota da vizinha não entra.
**E** o CNPJ e o CPF acham a nota com ou sem pontuação, qualquer que seja a forma gravada.

- **Teste:** `it('UC-FNFSE-14 · a busca acha por número, código de verificação, nome e documento do tomador')` e `it('UC-FNFSE-14 · o documento acha a nota com ou sem pontuação, dos dois lados')`.
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-15 — A competência restringe as linhas ao mês `[must]`

**Dado** notas de setembro e de outubro
**Quando** o operador escolhe a competência
**Então** só aparecem as notas criadas naquele mês.

- **Teste:** `it('UC-FNFSE-15 · a competência escolhida restringe as linhas ao mês')`. O mês inválido segue no `UC-FNFSE-03`.
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-16 — A linha oferece XML e PDF só quando a nota os tem `[must]`

**Dado** uma nota com o XML da nota e PDF, outra cujo retorno guardado é o corpo JSON da resposta (não o XML da nota) e sem PDF, e uma da vizinha
**Quando** a lista é montada para quem tem `nfse.view`
**Então** a primeira traz os links de XML e PDF, a segunda não traz nenhum, a da vizinha não aparece; e sem `nfse.view` nenhuma linha traz os links.

- **Teste:** `it('UC-FNFSE-16 · a linha oferece XML e PDF só quando a nota os tem e a pessoa pode abrir')` e `it('UC-FNFSE-16 · sem nfse.view a linha não oferece XML nem PDF')`.
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-17 — O XML baixa só a nota da empresa, e só quando é o XML da nota `[must]` `[T0]`

**Dado** as mesmas notas
**Quando** se pede `/nfse/{id}/xml`
**Então** a nota da empresa com XML baixa como anexo `nfse-<número>.xml`; a de retorno JSON responde 404; a da vizinha responde 404.

- **Teste:** `it('UC-FNFSE-17 · o XML baixa só a nota da empresa, e só quando é o XML da nota')`.
- **Status:** 🧪 veredito pendente da lane.

## UC-FNFSE-19 — Clicar na linha abre a gaveta da NFS-e, na forma do protótipo `[must]`

**Dado** a lista de NFS-e com uma nota autorizada com XML e PDF e uma rejeitada sem arquivos
**Quando** a pessoa clica na linha, ou dá Enter na linha focada
**Então** abre a gaveta daquela nota, na forma do `FxNotaDrawer` do protótipo (`fiscal-page.jsx`): título "NFS-e {número}", situação, motivo da rejeição quando houver, seção "Tomador e serviço" (tomador, documento, município, código de serviço LC 116, ISS, valor total) e rodapé Baixar XML · Baixar PDF com os mesmos links da linha (UC-FNFSE-16), desabilitados quando a nota não os tem. Clicar em XML ou PDF na linha não abre a gaveta.

- **Por que existe:** até 2026-12-11 a aba não tinha gaveta (Non-Goal de 2026-12-02, revogado no charter); a gaveta da NFS-e na aba Notas fiscais tinha "Reconsultar prefeitura" e "Cancelar" desabilitados, que o protótipo da NFS-e não tem.
- **Teste:** `tests/js/fiscal-nfse-drawer.test.tsx` — `UC-FNFSE-19 · …` (4 casos). Mordida: sem a gaveta na página, os 4 falham.
- **Status:** 🧪 verde local (vitest); veredito da lane vitest do Fiscal pendente do CI deste PR.

---

## UC-FNFSE-22 — A nota recusada diz o que fazer e onde emitir de novo `[must]`

**Dado** uma NFS-e recusada **Quando** abro a linha, na aba NFS-e ou em Notas fiscais **Então** a gaveta diz o motivo em português, traz o botão que resolve (certificado, configuração da NFS-e, lojas ou cadastro do cliente) e, se a nota veio de uma venda, "Emitir de novo pela venda", que abre a venda na aba Fiscal. Erro que ninguém previu vira chamado com um toque. Vale também para as notas recusadas antes deste conserto.

- **Por que existe:** em 31/12/2026 a gaveta mandava ir a "Configurações → NFSe", que não existe, e não tinha botão nenhum; em Notas fiscais, a recusada aparecia como "Autorizada" na gaveta.
- **Teste:** `NfseSemAjudaTest` e `tests/js/fiscal-nfse-drawer.test.tsx` e `tests/js/fiscal-notas-nfse-recusada.test.tsx` — `UC-FNFSE-22 · …`.
- **Status:** 🧪 local, 2026-12-31.

## UC-FNFSE-23 — O ISS aparece em percentual `[must]`

**Dado** uma NFS-e com ISS de 3% **Quando** olho a lista, a gaveta ou Notas fiscais **Então** leio "3%", e 2,79% com vírgula. O valor do ISS em reais não muda.

- **Por que existe:** o banco guarda 0,03 e a tela escrevia "0.03%".
- **Teste:** `NfseSemAjudaTest` e `tests/js/fiscal-nfse-drawer.test.tsx` — `UC-FNFSE-23 · …`.
- **Status:** 🧪 local, 2026-12-31.

## UC-FNFSE-20 — NFS-e autorizada vai ao tomador com PDF, XML e boletos anexados `[must]` `[T0]`

[W] 2026-12-11 (US-FIN-091): *"sempre que envia a nota e for boleto vai junto"* · anexo · nada que expire · o e-mail
da nota vai sempre (D5).
**Dado** uma NFS-e que passa a `emitida` (venda, fatura da Recorrência ou emissão manual), com a chave
`nfse.email_ao_tomador` ligada **Quando** o envio roda (`EnviarNfseAoTomadorJob`, fila `nfse`) **Então** o tomador
recebe **um** e-mail com o PDF da nota (`pdf_url` do provedor; indisponível ⇒ vai o XML e o aviso no corpo), o XML
autorizado e o PDF de cada boleto **em aberto** (pago/cancelado não vão; sem PDF ⇒ linha digitável no corpo).
Destino: contato da venda (`transaction_id`) ou da fatura cuja `metadata.nfse_idempotency` é a
`idempotency_key` da nota; e-mail de NF-e do cadastro (`contacts.email_nfe`), senão `contacts.email`; sem nenhum dos dois
não vai e fica registrado (`nao_enviada`). Emissão manual (sem venda nem fatura) usa o `tomador_email` digitado. Vai a quem recusou avisos. Falha de envio não muda a nota e fica no
`activity_log` (`log_name = nfse.envio`). Dispara uma vez, na transição para `emitida`.
**[T0]** boleto e contato da empresa 99 não entram no e-mail da 98; job da 98 não lê nota da 99.

- **Teste:** `Modules/NFSe/Tests/Feature/NfseEnviadaAoTomadorTest.php` — `UC-FNFSE-20 · …` (7 casos). Mordida:
  sem o filtro de empresa na leitura do contato, o caso `[T0]` reprova (medido no CT 100 em 2026-12-18).
- **Status:** 🧪 7 passed (18 assertions) no CT 100 em 2026-12-18; a chave nasce desligada (ligar é decisão [W]).

---

## Backlog de casos (sem id — viram UC quando ganharem contrato + teste)

- [~~BACKLOG~~ · feito em 2026-11-23 → UC-FNFSE-13] ~~Os chips filtram por estado da nota de serviço~~ — autorizadas, rejeitadas, em processamento (rascunho + processando), canceladas. _Existe no Controller; sem teste do resultado filtrado._
- [~~BACKLOG~~ · feito em 2026-11-23 → UC-FNFSE-14] ~~A busca aceita número, código de verificação, nome e documento do tomador~~ — sem teste do resultado.
- [~~BACKLOG~~ · feito em 2026-11-23 → UC-FNFSE-15] ~~O filtro de competência restringe as linhas ao mês escolhido~~ — só o caminho de mês **inválido** tem teste; o caminho feliz não.
- **[BACKLOG · ⬜ sem teste · débito de schema] O município da prestação aparece na linha** — a coluna **não existe** no schema em produção (duelo de duas migrations para a mesma tabela, resolvido revertendo o Controller para o schema antigo e traduzindo os estados). Hoje o campo volta vazio por desenho. Ver SDD §5.2.
- **[BACKLOG · ⬜ sem teste] Venda lançada com produto, mas o cliente pede nota de serviço** — pedido
  da Fixar, 2026-10-28. Dado uma venda de placas sob encomenda lançada com itens de natureza mercadoria,
  Quando o cliente fecha e pede a nota de serviço, Então a venda mostra que esses itens saem em NF-e e por quê;
  se a operação é mesmo serviço sob encomenda, o contador corrige a natureza do produto e a venda sai em NFS-e
  sem ser refeita; se é venda de mercadoria, a nota segue NF-e. Hoje a natureza é só do produto, decidida pelo
  contador (D-NATUREZA, US-NFE-068), e a venda não mostra nem troca a natureza dos itens. **Decidido em
  2026-11-19 (lote 2 dos débitos do Fiscal): quem fatura NÃO troca a natureza no item da venda.** A natureza
  continua sendo do produto e de quem a define (o contador, D-NATUREZA); a venda só avisa e leva ao atalho de
  correção. Trocar por item mudaria imposto fora do cadastro que o contador confere (Regra Mestre).
  - Pedido: P-114
  - Âncora: US-NFE-068 (natureza por produto) · US-NFE-069 (a natureza do item escolhe a nota) · UC-FLX-27 e UC-FLX-31 · D-NATUREZA · `Fiscal/Nfse.casos.md`
  - Fazer: Avisar a natureza fiscal dos itens já na venda e de novo ao faturar. Dar o atalho para o contador corrigir a natureza do produto, com fonte. A emissão lê a natureza na hora de faturar, então a venda aberta não precisa ser refeita.
  - Hoje: part | Em parte | A natureza por produto existe e a NF-e recusa item de serviço. Não há aviso na venda nem troca por item; a NFS-e a partir da venda ainda depende da US-NFE-060
  - Comunicação visual: ok | Sim | placa, adesivo e banner sob encomenda
  - Clientes: Fixar
  - Etiquetas: valor, part, cv, decisao

## Decisões pendentes [W]

Perguntas do documento "Casos de uso por tela" que só o [W] responde. Cada uma diz quais pedidos ela destrava.

- **[DECISÃO] D-21 · Quem fatura pode trocar a natureza fiscal só no item da venda?**
  - Estado: Em aberto
  - Texto: Hoje a natureza é do produto, e quem decide é o contador (D-NATUREZA, US-NFE-068). No caso 114, a venda de placas sob encomenda foi lançada como mercadoria e o cliente pede nota de serviço.
  - Opção: Só o contador, no produto — A venda avisa a natureza e dá o atalho para o contador corrigir o produto; a venda não precisa ser refeita. É a proposta.
  - Opção: Troca no item, com justificativa — Quem fatura troca a natureza só naquele item, com o motivo registrado. Resolve na hora, mas o produto continua errado para a próxima venda.
  - Destrava: P-114

## UC-FNFSE-18 — A tela de notas de serviço aparece no menu Fiscal `[must]`

- **Por quê:** `/fiscal/nfse` existia e tinha permissão, mas não tinha entrada no menu: a gráfica que emite
  NFS-e só chegava lá pela URL.
- **Aceite:** quem tem `fiscal.nfse.view` vê a aba "NFS-e" na entrada Fiscal da sidebar, levando a `/fiscal/nfse`;
  quem não tem, não vê. (Até 2026-12-21 era o item solto "Notas de serviço"; [W] juntou o Fiscal numa
  entrada só, com as sub-telas como abas.)
- **Teste:** `MenuPermissaoTest` — dataset `'NFS-e' => ['fiscal.nfse.view', ['/fiscal/nfse']]` (UC-FNFSE-18).
- **Status:** 🧪

## UC-FNFSE-21 · A mão de obra da OS vai para a NFS-e `[V0]` `[must]`

A venda da OS guarda mão de obra e serviço de terceiro como valor à parte, sem produto. **Quando** a venda é emitida em NF-e + NFS-e,
**então** esse valor sai na NFS-e e a peça sem cadastro fica na mercadoria, com desconto rateado e a soma igual ao total da venda.
Numa OS de 480,00 com 180,00 de mão de obra: antes 480,00 em mercadoria e 0 em serviço; agora 300,00 e 180,00. Emitir só a NF-e avisa antes.

- **Teste:** `EmissaoSeparadaContratoTest` — `UC-FNFSE-21 · …` (2).
- **Status:** 🧪

## UC-FNFSE-24 · Na virada do mês, a recusada do mês anterior continua avisada `[must]`

**Dado** notas de serviço recusadas em meses anteriores ao da tela, ainda sem outra no lugar **Quando** abro a aba NFS-e **Então** leio quantas são e um botão por mês leva a elas, já no filtro Rejeitadas. **E** o mês vazio diz "nenhuma nota no mês", e não "tudo autorizado".

- **Por quê:** em 01/01 a aba abria janeiro com "tudo autorizado" e três recusadas de dezembro sumiam.
- **Teste:** `NfseRecusadaEmAbertoTest` e `tests/js/fiscal-nfse-recusada-em-aberto.test.tsx` — `UC-FNFSE-24 · …`.
- **Status:** 🧪 local, 2027-01-01

## UC-FNFSE-25 · A lista de Notas fiscais diz o mesmo motivo da gaveta `[must]`

**Dado** uma NFS-e recusada com a frase antiga gravada ("Configurações → NFSe", tela que não existe mais) **Quando** olho a linha em Notas fiscais **Então** leio o motivo de hoje, o mesmo da gaveta.

- **Teste:** `NfseRecusadaEmAbertoTest` — `UC-FNFSE-25 · …`.
- **Status:** 🧪 local, 2027-01-01

## UC-FNFSE-26 · A lista tem páginas, e nenhuma nota fica de fora `[must]`

**Dado** mais de 50 notas de serviço no mês **Quando** chego ao fim da lista **Então** leio "1–50 de 55" e vou à próxima página com os mesmos filtros; nenhuma nota repete nem some entre as páginas. **E** trocar um filtro volta para a primeira.

- **Por quê:** a tela recebia 50 notas e não tinha como chegar à 51ª.
- **Teste:** `NfseCockpitControllerTest` e `tests/js/fiscal-nfse-filtros.test.tsx` — `UC-FNFSE-26 · …`.
- **Status:** 🧪

## UC-FNFSE-27 · Limpar a busca refaz a lista `[must]`

**Dado** uma busca aplicada **Quando** apago o texto ou uso o "x" do campo **Então** a lista volta inteira na hora, com a situação e o mês mantidos. Digitar um termo novo continua esperando o Enter.

- **Por quê:** o campo ficava vazio e a lista seguia filtrada.
- **Teste:** `tests/js/fiscal-nfse-filtros.test.tsx` — `UC-FNFSE-27 · …`.
- **Status:** 🧪

## UC-FNFSE-28 · O número do chip conta o que a busca acha `[must]` `[T0]`

**Dado** uma busca aplicada **Quando** olho os chips **Então** cada um mostra quantas das notas achadas estão naquela situação, só da empresa. **E** o cabeçalho segue com o total e o valor do mês inteiro.

- **Por quê:** com 1 nota achada, "Todas" continuava mostrando 55.
- **Teste:** `NfseCockpitControllerTest` e `tests/js/fiscal-nfse-filtros.test.tsx` — `UC-FNFSE-28 · …`.
- **Status:** 🧪

## Como rodar a suíte

1. **Lane required:** `PHP / Pest (NfeBrasil · MySQL)` roda `NfseCockpitMultiTenantTest`.
2. **Advisory + noturna:** `Pest Fiscal` (SQLite, pula) e a suíte noturna CT 100 (MySQL, roda) para `NfseCockpitControllerTest`.
3. ⛔ **Nunca local** ([ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

## Trilha do tempo
- 2027-01-01 · [W+C] `UC-FNFSE-26..28` — páginas, limpar a busca e número dos chips; o `UC-FNFSE-14` passa a aceitar documento com ou sem pontuação.
- 2026-12-21 · [W+C] `UC-FNFSE-18` — o item solto "Notas de serviço" vira a aba "NFS-e" da entrada Fiscal ([W]: "Fiscal vira uma entrada só com abas"). Aceite e teste reescritos; os outros UC não mudam.
- 2026-12-18 · [W+C] `UC-FNFSE-20` — a NFS-e autorizada vai ao tomador por e-mail com PDF, XML e boletos anexados (US-FIN-091 CU-BJ-04). Os UC-FNFSE-01..19 não mudam.
- 2026-12-14 · [F+C] `UC-FNFSE-19` — a linha abre a gaveta da NFS-e, na forma do protótipo. Nasceu como 18 no branch e foi renumerado: o 18 foi usado no mesmo dia pela entrada de menu.
- 2026-12-14 · [C] Onda E: `UC-FNFSE-18` — entrada "Notas de serviço" no menu Fiscal. Os UC-FNFSE-01..17 não mudam.
- 2026-10-30 · [W+C] Decisão pendente D-21 do documento "Casos de uso por tela", para casos marcados como decisão do [W] que não tinham pergunta.
- 2026-09-04 · [C] `UC-FNFSE-05` — a tela ganha o controle de densidade, que nasce
  compartilhado com Cockpit e NF-e (`_components/DensidadeToggle.tsx`). Os 4 UC anteriores
  seguem intactos: conferi um a um — todos assertam backend e nenhum toca a tabela.

- 2026-07-03 · [CC] stub criado no Passo 3 do programa de ondas — **0 UC**.
- 2026-07-27 · [CC] `sdd-from-source` (Onda 1 / S2): **4 UC** derivados do §6 do SDD; todos herdam testes existentes. Registrado que o cabeçalho do `NfseCockpitControllerTest` ainda descreve a rota como quebrada em produção — texto **desatualizado** (a correção pelo schema antigo foi aplicada); não editado aqui para não misturar escopo, reportado no session log.
- 2026-10-20 · [C] `UC-FNFSE-06..09` — separação da venda em NF-e + NFS-e (US-NFE-069 PR-1, só o serviço que separa; rateio proposto, pendente [W]).
- 2026-10-21 · [C] `UC-FNFSE-10..12` — emissão das duas notas pelo botão "Emitir NF-e + NFS-e" do drawer (US-NFE-069 PR-2); rateio decidido por [W] (regra A).
- 2026-10-28 · [F+C] backlog "Venda lançada com produto, mas o cliente pede nota de serviço" (Fixar), sem id e
  sem teste; a troca da natureza no item da venda fica como decisão [W] (D-NATUREZA). Nenhum UC muda.
- 2026-10-29 · [F+C] Caso 114 ligado ao documento "Casos de uso por tela" (Pedido P-114), com os subitens do #10141. Nenhum caso nem teste mudou.
