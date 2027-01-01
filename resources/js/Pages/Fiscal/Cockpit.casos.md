---
id: resources-js-pages-fiscal-cockpit-casos
casos: Cockpit Fiscal · /fiscal
irmaos: Cockpit.charter.md (lei) · memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md (§6 CU)
tecnica: Caso de uso = narrativa do operador + critério de aceite (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2027-01-01"
last_run_ci: "2026-12-31: a gaveta da nota mostra a recusa explicada (UC-FNFE-148) e o contador de resolver usa a situação da nota, não uma lista de códigos; UC-FCKP-07 verde no NotasUnifiedServiceTest, local; os outros casos não mudam. Anterior: 2026-12-24: o selo da SEFAZ passa a mostrar a situação medida do estado (UC-FCKP-28); mudou também o rótulo Dá para cancelar. Anterior: revalidado em 2026-12-18: a gaveta Enviar p/ contabilidade do topo passou a buscar o pacote real ao abrir (UC-FNFE-94, em Nfe.casos.md); o controller deixou de mandar contabilData e o selo de contabil diz leitura real"
related_us: [US-FISCAL-002, US-FISCAL-019]
---

# Casos de Uso & Aceite — Cockpit Fiscal

> **Revalidação `last_run` 2026-12-18 — "Enviar p/ contabilidade" com o pacote real (UC-FNFE-94):** a
> gaveta do topo deixou de receber `contabilData` fixo do controller e busca o pacote do mês ao abrir, a
> mesma da lista de NF-e. O selo de procedência de `contabil` passa a "leitura real" (UC-FCKP-13 segue
> verde: o `mockContabilData` saiu junto da declaração). Os demais UC não tocam nessa gaveta.

> **Revalidação `last_run` 2026-09-01 — Onda 1 Fiscal (saneamento `fx-*` → DS):** mudança de
> **apresentação apenas** — 3 `fx-chip-action` e 4 `fx-btn` → `<Button>`, `fx-search` +
> `<input type="search">` → `<Input>`, e o `fx-ribbon-cta` ("Fechar mês") → `<Button>`.
> Conferi os 6 UC um a um: **todos assertam backend** — gate `fiscal.access` (T0), as três
> leituras numa resposta só, as 7 medidas do ribbon, alertas determinísticos (sem IA na tela),
> soma cross-tenant (T0) e o cache por business com invalidação pela mesma chave (T0).
>
> **O `UC-FCKP-03` fala do RIBBON e por isso foi conferido de perto — o `fx-ribbon` FOI
> MANTIDO**, e é decisão declarada: ele é faixa horizontal rolável com bordas topo/base e
> divisores verticais entre itens (`border-right` por item, com `:first-child`/`:last-child`
> especializados). O par DS mais próximo — `KpiGrid` + `KpiCard` — produz **grade de cards**
> (`grid gap-3 grid-cols-*`). Trocar seria **redesenho**, não troca de primitiva, e esta onda é
> cirúrgica por decisão [W]. A âncora `data-contract="fiscal-cockpit-kpis"` e as 6 copies do
> contrato seguem no lugar. **Nenhum teste re-executado** (Pest = CT 100).

> **Revalidação `last_run` 2026-08-28 — o que foi conferido:** este PR muda a tela em **um único ponto**: o atributo `data-contract="fiscal-cockpit-kpis"` no wrapper, âncora do mapa [`fiscal-cockpit.map.json`](../../../../memory/requisitos/Fiscal/fiscal-cockpit.map.json). Conferi o diff do `.tsx` contra a lista de UC deste arquivo — **nenhum UC depende de atributo de DOM**, logo nenhum aceite mudou. **Nenhum teste foi re-executado** nesta revalidação (Pest = CT 100); os vereditos seguem como estavam.

> Persona: **Eliana [E] (contadora)** — leitura consolidada do estado fiscal do mês.
>
> **Âncora:** `CU-FISC-01`, `CU-FISC-12` e `CU-FISC-13` do
> [SDD §6](../../../../memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md). Os UC derivam do **CU**, nunca do `.tsx`.
>
> **Status:** ✅ provado por teste verde que cita o UC · 🧪 tem teste, **veredito pendente da lane** · ⬜ não verificado · ❌ quebrou.

## Força do veredito — qual lane, e se ela **bloqueia merge**

| Teste | Lane | Bloqueia merge? |
|---|---|---|
| `CockpitMultiTenantTest` | `PHP / Pest (NfeBrasil · MySQL)` | ✅ **sim** — required no [baseline](../../../../governance/required-checks-baseline.json) e na allowlist do workflow |
| `CockpitControllerTest` · `CockpitCacheTest` | `Pest Fiscal` (SQLite — **pulam** por exigirem schema MySQL) + suíte noturna CT 100 | ❌ **não** — advisory |

## Rastreabilidade

| UC | O que defende | Prio | CU (SDD §6) | Teste que o cita | Status |
|---|---|---|---|---|---|
| UC-FCKP-01 | gate de acesso ao cockpit | `[must]` `[T0]` | CU-FISC-13 | `CockpitControllerTest` | 🧪 |
| UC-FCKP-02 | a tela entrega as 3 leituras | `[must]` | CU-FISC-01 | `CockpitControllerTest` | 🧪 |
| UC-FCKP-03 | as 7 medidas do ribbon | `[must]` | CU-FISC-01 | `CockpitControllerTest` | 🧪 |
| UC-FCKP-04 | alerta determinístico, sem IA | `[must]` | CU-FISC-01 | `CockpitControllerTest` · `CockpitMultiTenantTest` | 🧪 |
| UC-FCKP-05 | KPI não conta outro business | `[must]` `[T0]` | CU-FISC-12 | `CockpitMultiTenantTest` | 🧪 |
| UC-FCKP-06 | cache separado por business | `[must]` `[T0]` | CU-FISC-12 | `CockpitCacheTest` | 🧪 |
| UC-FCKP-08 | o alerta é desenhado e leva a algum lugar | `[must]` | CU-FISC-01 | `CockpitControllerTest` | 🧪 |
| UC-FCKP-09 | a tela serve uma PÁGINA, e filtrar volta à 1ª | `[must]` | CU-FISC-01 | `fiscal-cockpit-paginacao.test.tsx` | 🧪 |
| UC-FCKP-10 | cert A1 VENCIDO entra na fila de alertas | `[must]` | CU-FISC-01 | `CockpitControllerTest` | 🧪 |
| UC-FCKP-11 | a lista é operável só pelo teclado (linha focável, não botão) | `[must]` | **—** (ver nota no UC) | `fiscal-cockpit-teclado.test.tsx` | 🧪 |
| UC-FCKP-12 | as séries de 14 dias do ribbon são desenhadas | `[must]` | CU-FISC-01 | `fiscal-cockpit-sparklines.test.tsx` | 🧪 |
| UC-FCKP-15 | cancelar ou inutilizar uma nota derruba o cache da empresa, e só dela | `[must]` `[T0]` | CU-FISC-12 | `CockpitCacheTest` | 🧪 |
| UC-FCKP-16 | sem empresa na sessão o cockpit recusa; os totais da empresa batem com o SQL cru | `[must]` `[T0]` | CU-FISC-12 | `CockpitMultiTenantTest` | 🧪 |
| UC-FCKP-18 | o faturamento aparece em moeda brasileira | `[should]` | CU-FISC-01 | `fiscal-cockpit-filtros.test.tsx` | 🧪 |
| UC-FCKP-19 | visões salvas e busca filtram a lista | `[must]` | CU-FISC-01 | `fiscal-cockpit-filtros.test.tsx` | 🧪 |
| UC-FCKP-20 | seleção em lote conta e limpa ao filtrar | `[should]` | CU-FISC-01 | `fiscal-cockpit-filtros.test.tsx` | 🧪 |
| UC-FCKP-21 | a série de 14 dias sai de uma consulta só, por empresa | `[must]` `[T0]` | CU-FISC-12 | `CockpitControllerTest` | 🧪 |
| UC-FCKP-22 | o ZIP de XMLs leva só as notas autorizadas da empresa | `[must]` `[T0]` | CU-FISC-12 | `NfeLoteControllerTest` | 🧪 |
| UC-FCKP-23 | as DANFEs do lote saem num PDF só, sem nota alheia | `[must]` `[T0]` | CU-FISC-12 | `NfeLoteControllerTest` | 🧪 |
| UC-FCKP-24 | o reenvio por e-mail em lote não toca nota de outra empresa | `[must]` `[T0]` | CU-FISC-12 | `NfeLoteControllerTest` | 🧪 |
| UC-FCKP-26 | XML, PDF e ↻ da linha só aparecem quando o arquivo existe e a pessoa pode | `[must]` `[T0]` | CU-FISC-12 | `CockpitAcoesDaLinhaTest` | 🧪 |
| UC-FCKP-28 | o selo da SEFAZ mostra a situação medida do estado da empresa | `[must]` `[T0]` | CU-FISC-12 | `SituacaoDaSefazTest` | 🧪 |
| UC-FCKP-29 | a gaveta de eventos do topo mostra os eventos reais da semana, só da empresa | `[must]` `[T0]` | CU-FISC-16 | `SituacaoDaSefazTest` | 🧪 |
| UC-FCKP-30 | A mudança de regra oficial aparece nos avisos do Fiscal só com a função ligada | `[must]` | função `mudancas_de_regra` | `MudancasDeRegraTest` | 🧪 |
| UC-FCKP-31 | Filtro repetido na URL é ignorado, e a tela abre em vez de dar erro 500 | `[must]` | `FiltroDeUmValorSo` | `FiltroRepetidoTest` | 🧪 |
| UC-FCKP-34 | O Painel mostra o cliente da venda e a busca acha por nome, CPF ou CNPJ | `[must]` `[T0]` | `ClienteDaNota` | `NfeBuscaClienteTest` · `fiscal-filtros-e-tabela` | 🧪 |
| UC-FCKP-35 | "Requerem ação" bate com o chip "Pra resolver hoje" | `[must]` `[T0]` | `nfeEmAberto` | `NfseRecusadaEmAbertoTest` · `fiscal-filtros-e-tabela` | 🧪 |

---

## UC-FCKP-01 — Sem `fiscal.access`, o cockpit não abre `[must]` `[T0]`

**Dado** um usuário autenticado sem `fiscal.access` e sem `superadmin`
**Quando** ele abre `/fiscal`
**Então** recebe 403.

- **Âncora de contrato:** `R-FISCAL-003` do [SPEC.md](../../../../memory/requisitos/Fiscal/SPEC.md) §3.
- **Regressão que defende:** cockpit aberto por herança de sessão a quem não tem o módulo habilitado.
- **Teste:** `Modules/Fiscal/Tests/Feature/CockpitControllerTest.php` — `it('UC-FCKP-01 · GET /fiscal aborta 403 sem permission superadmin nem fiscal.access')`
- **Status:** 🧪 advisory + noturna; veredito da lane.

## UC-FCKP-02 — O cockpit entrega as três leituras do mês numa resposta só `[must]`

**Dado** uma contadora com permissão
**Quando** abre `/fiscal`
**Então** recebe a tela do cockpit já com as três leituras que a decisão dela exige: os indicadores do mês, a série dos últimos 14 dias e a fila de alertas.

- **Regressão que defende:** a promessa do charter (*"estado fiscal do mês em até 3 segundos"*) morre se alguma das três virar carregamento tardio. O charter proíbe explicitamente adiar os indicadores.
- **Teste:** `CockpitControllerTest` — `it('UC-FCKP-02 · GET /fiscal renderiza Inertia component Fiscal/Cockpit com props canon')`
- **Status:** 🧪 advisory + noturna.

## UC-FCKP-03 — O ribbon carrega as 7 medidas que a contadora usa para decidir `[must]`

**Dado** o cockpit carregado
**Quando** a contadora lê o topo da tela
**Então** encontra: quantas notas foram emitidas no mês, quantas foram autorizadas, o percentual de sucesso, quantas foram rejeitadas, o faturamento fiscal, quantos DF-e aguardam manifestação e quantos dias restam do certificado.

- **Regressão que defende:** sumir com uma medida no refactor e a contadora precisar abrir outra tela para saber o mesmo.
- **Teste:** `CockpitControllerTest` — `it('UC-FCKP-03 · props.kpis tem shape canon (6 chaves obrigatorias)')`
- **Status:** 🧪 advisory + noturna.
- ⚠️ **Nota honesta:** o nome do teste diz "6 chaves" e a lista assertada tem **7** — divergência de rótulo, não de comportamento. Não corrigida aqui para não misturar escopo; registrada no session log.

## UC-FCKP-04 — Os alertas são determinísticos: nenhum raciocínio de IA viaja para a tela `[must]`

**Dado** rejeições recentes, certificado vencendo ou DF-e pendente
**Quando** o cockpit monta a fila de alertas
**Então** cada alerta traz nível, título, subtítulo e a ação a tomar — e **nenhum campo de raciocínio de modelo de linguagem** chega à tela. Os níveis são exatamente crítico, atenção e informativo.

- **Regressão que defende:** anti-hook do charter (*"não usar LLM para gerar alertas — receita determinística por estado"*). Alerta fiscal precisa ser reproduzível e auditável; texto gerado por modelo não é.
- **Teste:** `CockpitControllerTest` — `it('UC-FCKP-04 · props.alerts é array de items deterministicos (sem campos LLM tipo thought/reasoning)')` · `CockpitMultiTenantTest` — `it('UC-FCKP-04 · computeAlerts não usa LLM — receitas determinísticas por estado')`
- **Status:** 🧪 advisory + **required** (o segundo está na lane que bloqueia).

## UC-FCKP-05 — Os indicadores nunca somam notas de outro business `[must]` `[T0]`

**Dado** notas do business ativo e de outro business
**Quando** os indicadores do mês são calculados
**Então** apenas as notas do business ativo entram na conta.

- **Regressão que defende:** vazamento cross-tenant Tier 0 ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)) — aqui na forma mais silenciosa, um número inflado que ninguém questiona.
- **Teste:** `Modules/Fiscal/Tests/Feature/CockpitMultiTenantTest.php` — `it('UC-FCKP-05 · computeKpis scope per business: biz=99 não aparece em counts de biz=98')`
- **Status:** 🧪 lane **required**; veredito pendente.

## UC-FCKP-06 — O cache de indicadores é separado por business e é invalidado pela mesma chave `[must]` `[T0]`

**Dado** dois businesses com cockpit em cache
**Quando** um deles tem o cache invalidado por uma nota autorizada
**Então** o outro sobrevive intacto; e a chave que o invalidador apaga é exatamente a que a tela lê.

- **Regressão que defende:** duas de uma vez — (a) cache agregado sem `business_id` serviria o número de um cliente para outro (o charter **já mandou o oposto uma vez** e foi corrigido em 2026-07-06 justamente por isso); (b) chave que não casa com o invalidador deixa número velho na tela por 60 s sem que ninguém perceba.
- **Teste:** `Modules/Fiscal/Tests/Feature/CockpitCacheTest.php` — `it('UC-FCKP-06 · cache keys de businesses diferentes são INDEPENDENTES (multi-tenant ADR 0093)')`, `it('UC-FCKP-06 · cache key prefix bate com InvalidaCockpitCacheListener (consistency contract)')`, `it('UC-FCKP-06 · Listener invalida a key correta dado um event com business_id')`
- **Status:** 🧪 advisory + noturna.

---

## UC-FCKP-07 — A lista de notas e os contadores das visões salvas vêm de dado real `[must]`

**Dado** um business cujo cockpit é aberto
**Quando** a lista unificada e os contadores das visões salvas são montados
**Então** ambos derivam de `NfeEmissao` + `NfseEmissao` — a mesma fonte —, e sem emissão real a lista vem vazia, nunca preenchida com demonstração.

- **Regressão que defende:** a tela exibia **três números para a mesma coisa** — header "0 notas" (KPI real), lista com 10 linhas (mock) e chip "Todas 18" (outro mock). Medido na produção viva em 2026-09-02, com o certificado A1 vencido há 26 dias no mesmo cockpit: a leitura natural de quem abre é "está tudo funcionando", e não está. Derivar os contadores da MESMA lista faz chip e tabela concordarem por construção.
- **Também defende (LC-30):** as chaves dos contadores são os `id` das SAVED_VIEWS **verbatim**. O frontend lê `savedViewCounts[v.id] ?? 0` — chave divergente não dá erro, o chip mostra 0 em silêncio. Um teste que apenas contasse "6 contadores" passaria com as 6 chaves erradas.
- **Teste:** `Modules/Fiscal/Tests/Feature/NotasUnifiedServiceTest.php` — `it('UC-FCKP-07 · CU-FISC-16 · sem emissão real, a lista vem VAZIA — nunca preenchida com demonstração')`, `it('UC-FCKP-07 · CU-FISC-16 · os contadores usam os ids LITERAIS das visões salvas do Cockpit.tsx')`, `it('UC-FCKP-07 · CU-FISC-16 · os contadores derivam da MESMA lista — chip e tabela não podem divergir')`, `it('UC-FCKP-07 · CU-FISC-16 · o serviço é READ-ONLY — não escreve em nfe_emissoes nem nfse_emissoes')`
- **Âncora:** `CU-FISC-16` do SDD §6.5 + decisão [W] de 2026-09-02 (*"as notas mock remova"*).
- **Status:** 🧪 pendente do veredito das lanes — o CT 100 estava em `502` na sessão que escreveu o caso.

## UC-FCKP-08 — A fila de alertas é desenhada, e cada item leva a algum lugar `[must]`

**Dado** um business com rejeição recente, certificado vencendo ou DF-e por manifestar
**Quando** a contadora abre o cockpit
**Então** ela vê **quais** são os alertas — nível, título, motivo e a ação — e o botão de cada um a leva para a sub-página que resolve aquilo.

- **Regressão que defende:** a prop `alerts` viajava do controller até a tela desde o primeiro PR e era consumida **só na contagem** do miolo do cabeçalho (`totalRej`, `Cockpit.tsx:319`). O cockpit anunciava *"N requerem ação"* e não dizia quais — enquanto o `computeAlerts()` já sabia. Medido em `origin/main` (árvore `8ce4de79`) em 2026-09-03: `alerts` desestruturado na linha 230, nenhum outro uso.
- **Também defende (LC-30 — passa no CI e é inerte no runtime):** os dois contratos deste caso são **cross-language e silenciosos**. `goto` não é um caminho: é o `id` de uma sub-página (`nfe` · `fiscal_config` · `dfe`), o mesmo vocabulário do `_lib/paginas-fiscais.tsx`. `icon` é o vocabulário do protótipo (`audit`/`shield`/`receipt`), não o do Lucide. Nos dois casos, um valor fora do mapa **não levanta erro** — o botão ou o ícone simplesmente não são desenhados, e a tela fica plausível. Nenhum typecheck alcança isso: são strings atravessando PHP → JSON → TSX.
- **Por que o caso assere o vocabulário, e não `props.alerts`:** um teste que percorresse os alertas de um tenant passaria **por vacuidade** num business sem rejeição, sem certificado vencendo e sem DF-e — o `foreach` não roda e a suíte fica verde sem ter medido nada (`0 failed` ≠ executou). Asserindo o que o `computeAlerts()` **emite** contra o que a tela **sabe resolver**, o caso morde sempre.
- **Teste:** `CockpitControllerTest` — `it('UC-FCKP-08 · todo `goto` de alerta é um id de navegação que a tela sabe resolver')`, `it('UC-FCKP-08 · a url de cada destino de alerta é uma rota registrada do Fiscal')` (o runtime é o oráculo — `app('router')->getRoutes()`, não a leitura do `Routes/web.php`), `it('UC-FCKP-08 · todo `icon` de alerta tem glifo no mapa da tela')`.
- **Bite-test (2026-09-03, CT 100):** com os valores reais, os 3 `goto` resolvem (`nfe`→`/fiscal/nfe`, `fiscal_config`→`/fiscal/config`, `dfe`→`/fiscal/dfe`) e os 3 `icon` mapeiam. Mutando um `goto` para `rota_que_nao_existe` e um `icon` para `glifo_inventado`, os dois eixos acusam `AUSENTE (FALHA)` — o caso reprova quando deve.
- **Âncora:** `CU-FISC-01` do SDD §6 (o cockpit entrega a leitura consolidada do mês) + o alvo `prototipo-ui/cowork/Wagner/fiscal-page.jsx:125-137` (`FxAlerts`).
- **Status:** 🧪 veredito da lane pendente — o `CockpitControllerTest` pula em SQLite (schema MySQL) e o checkout do CT 100 está em 2026-07-23, sem os arquivos deste PR; o veredito real vem do CI, que faz checkout do PR.

## UC-FCKP-09 — O cockpit serve uma PÁGINA da lista, e filtrar devolve à primeira `[must]`

**Dado** um cockpit com mais notas carregadas do que cabem numa página
**Quando** a contadora navega pelo rodapé ou troca um filtro
**Então** a tabela renderiza apenas a página corrente, `Anterior`/`Próxima` trocam de fato as linhas e ficam desabilitados nos extremos, e trocar o filtro devolve à página 1.

- **Regressão que defende:** sem o reset, o operador que estava na página 3 e filtra fica preso num índice que não existe mais — a tabela vem **vazia** enquanto o filtro diz ter encontrado algo, e a seleção em lote guarda linhas que ele não vê. É o `useEffect` que o protótipo já resolvia e que a primeira leitura do pedido não previa.
- **Limite honesto, medido e declarado:** o `de N` do rodapé fala da lista **carregada**, nunca do total do negócio. `NotasUnifiedService::LIMITE` corta a fonte em **50** antes de ela chegar ao componente (o docblock de lá declara *"é resumo; a lista completa vive em /fiscal/nfe"*), e **não existe contagem total escopada por business**: `contadores()['todas']` conta a MESMA lista truncada. Por isso a copy é `N carregadas` — e por isso a paginação é client-side, que é o que o protótipo especifica.
- **O que este caso NÃO cobre, de propósito:** os atalhos `J/K`. Eles não existem nesta tela — a Onda 2 ([#6707](https://github.com/wagnerra23/oimpresso.com/pull/6707)) os entregou no `Nfe.tsx` —, e por isso o hint do protótipo foi **omitido** do rodapé em vez de copiado: anunciar atalho que a tela não tem é copy mentindo (LC-15).
- **Teste:** `tests/js/fiscal-cockpit-paginacao.test.tsx` — os 4 casos do `describe('UC-FCKP-09 · o cockpit serve uma PÁGINA da lista, não a lista inteira')`. Lane: `fiscal-cockpit-paginacao-gate.yml` (advisory, nasce neste PR).
- **Bite-test (2026-09-03, local):** 4/4 verde com o código real. Mutação 1 — remover o `setPagina(1)` do `useEffect`: **1 failed**, e é exatamente o caso do reset. Mutação 2 — trocar `filtrados.slice(...)` por `filtrados`: **3 failed** (página, Próxima e extremos). Restaurado do backup, 4/4 verde de novo.
- **Âncora:** `fiscal-page.jsx` §`FxNotasPage` do protótipo Cowork, baixado do **vivo** por `DesignSync` em 2026-09-03 (`truncated: false`) — não do espelho `prototipo-ui/cowork/Wagner/`, que mediu **1 de 258** arquivos e cuja própria máquina declara que qualquer comparação contra ele é INCONCLUSIVA. De lá vêm o default **8**, as opções 8/25/50, a copy e o contador `{pagina} / {paginas}`.
- **Status:** 🧪 veredito da lane pendente — a lane nasce neste PR e o run real vem do CI; o que existe hoje é o run local acima.

## UC-FCKP-10 — O certificado A1 já VENCIDO entra na fila de alertas `[must]`

**Dado** um business cujo certificado A1 já venceu — por exemplo, há 28 dias
**Quando** a contadora abre o cockpit
**Então** a fila mostra um alerta `crit` *"Certificado A1 vencido há 28 dias"* que a leva à configuração fiscal, e o contador do cabeçalho passa a contá-lo.

- **Regressão que defende:** `computeAlerts()` guardava o bloco do certificado com `$dias <= 60 && $dias > 0` (`CockpitController.php:324`, até 2026-09-04). Como `diasAteVencimento()` devolve número **negativo** quando o cert venceu, o `> 0` descartava justamente o pior estado: **cert vencido não gerava alerta nenhum**. É a forma mais cara de falhar — o aviso some exatamente quando o problema existe, e o silêncio é indistinguível de "está tudo bem".
- **Medido em produção (biz=1, 2026-09-03):** com o certificado vencido há ~28 dias, a **mesma tela** se contradizia — a sidebar acusava *"Certificado vencido há 28 dias"* (badge da `US-NFE-001`, correto) enquanto o miolo do cabeçalho dizia *"0 requerem ação"*. O contador não é independente: `totalRej` soma `kpis.rejeitadas` + os alertas de nível `crit` (`Cockpit.tsx:332`) — logo o alerta ausente **zerava** a única leitura consolidada da tela.
- **O contrato não é novo, e o cockpit era o único fora dele:** os outros **5** consumidores de `diasAteVencimento()` classificam por `$dias < 0` — `CertHealthCheckCommand:187`, `ConfigController:61`, `NfeHealthCommand:213`, `HandleInertiaRequests:384` e `PaymentGatewaysController:96`. O caso não inventa regra: alinha a sexta ponta à cadeia que a `US-NFE-001` já defende com 4 GUARDs em `CertificadoServiceTest:303+`.
- **O `dias === 0` era um segundo vão, e caiu junto:** o `> 0` também excluía o dia do vencimento. Os 5 consumidores põem o `0` na banda de aviso, nunca num vão — `PaymentGatewaysController:97` escreve isso literalmente (`$dias >= 0 && $dias <= 30`). Um cert vencendo **hoje** ficava mudo pelo mesmo motivo; agora emite `crit` *"Certificado A1 vence hoje"*.
- **Teste:** `CockpitControllerTest` — os 4 casos `it('UC-FCKP-10 · …')`. Eles **injetam** o certificado no `$contexto` via reflection em vez de semeá-lo: sem isso o teste passaria **por vacuidade** num tenant sem certificado (a mesma armadilha que o `UC-FCKP-08` descreve acima), e o modelo não é persistido, então nenhum fixture é fabricado num tenant tratado como real.
- **Bite-test (2026-09-04, CT 100 · MySQL `oimpresso_staging`):** com o fix, **4 passed (12 assertions)** — assertions > 0, logo executou, não pulou. Com o controller **pré-fix** (`$dias > 0`, extraído de `origin/main`) e o mesmo arquivo de teste: **2 failed, 2 passed (7 assertions)**, e as duas falhas são `actual size 0 matches expected size 1` — a fila volta **vazia** nos casos "vencido há 28d" e "vence hoje". Os casos "vencendo em 47d" (`warn`) e "válido por 90d" (vazio) passam nas duas versões: são guardas de regressão da banda antiga.
- **Limite honesto, declarado:** o KPI *"Certif. A1"* do ribbon foi corrigido no mesmo PR — renderizava o literal `-28d` com o rótulo `renovar`, e agora diz `vencido` / `há 28d` (`Cockpit.tsx:336-345`) — mas **esse pedaço não tem teste automatizado**. Ele é frontend puro e não há lane de componente para esta tela; o que existe é o `tsc --noEmit` (0 erro no arquivo, com controle positivo provando que o arquivo é de fato checado). Fica declarado em vez de subentendido.
- **Âncora:** `CU-FISC-01` do SDD §6 (o cockpit entrega a leitura consolidada do mês) + o GUARD `US-NFE-001` (`CertificadoServiceTest.php:303+`), cujo docblock nomeia este exato modo de falha: *"o aviso desaparece justamente quando o problema existe"*.
- **Status:** 🧪 veredito da lane pendente — `CockpitControllerTest` é advisory (pula em SQLite por exigir schema MySQL) e o veredito de merge vem do CI. O que existe hoje é o run do CT 100 acima, com bite-test nos dois sentidos.
## UC-FCKP-11 — A lista unificada é operável só pelo teclado: a linha é focável, e não virou botão `[must]`

**Dado** a lista unificada de notas do cockpit
**Quando** o operador percorre as linhas com **Tab** e pressiona **Enter** ou **Space**
**Então** a linha focada abre o drawer **daquela** nota (não a primeira da lista), o Space **não rola a página**, e a `<tr>` permanece com o papel implícito `row` — o alvo é linha **focável**, nunca `role="button"`, que destruiria a semântica de tabela para leitor de tela.

- **Regressão que defende:** até 2026-09-04 esta tela tinha `tabIndex`=0 e `onKeyDown`=0 no arquivo inteiro — a lista abria **só com mouse**. Quem opera por teclado (e todo leitor de tela) não alcançava nenhuma das notas, apesar de o rodapé do shell anunciar atalhos.
- **Por que `—` na coluna CU:** vale aqui a mesma nota que o `UC-FNFE-10` registra na tela irmã — os 16 CU do SDD §6 cobrem *o que a pessoa fiscal faz* (conferir status, cancelar, manifestar, inutilizar, isolar tenant), e **nenhum** trata de acessibilidade ou de operação por teclado. Ancorar num CU plausível fecharia a lacuna do painel derivado sem lastro (LC-11). Abrir um CU de acessibilidade no SDD é decisão do dono daquele documento, não desta onda.
- **Âncora:** `Cockpit.charter.md` §*Contrato de teclado na lista* (nasce neste PR) + o `.fx-table tbody tr:focus-visible` de [`fiscal-cockpit.css:323`](../../../css/fiscal-cockpit.css), que já existia — o anel de foco veio da Onda 2 no CSS **compartilhado** pelas duas telas, então esta onda não escreve uma linha de CSS.
- **Por que o id é 11 e não 10:** o `UC-FCKP-10` está reservado a uma sessão paralela em voo (certificado A1 vencido — ela já o cita por escrito no `Cockpit.tsx` dela). Um buraco de numeração é inofensivo; id duplicado quebra a rastreabilidade que o G-7 lê.
- **O que este caso NÃO cobre, e é diferente da tela irmã:** o cursor `J/K`. Ele **não existe** nesta tela, e o charter declara a omissão por escrito. Logo o caso *"um anel, não dois"* do `UC-FNFE-10` não tem sujeito aqui: existe **um** anel, o `:focus-visible`, e a classe `.fx-row-focus` desta tela significa outra coisa — a nota **aberta** no drawer (`openedId === n.id`), não um cursor. O 5º caso trava esse contraste para que a próxima onda não funda os dois papéis.
- **Teste:** `tests/js/fiscal-cockpit-teclado.test.tsx` — os 7 casos do `describe('UC-FCKP-11 · a lista unificada é operável só pelo teclado')`. Lane: `fiscal-teclado-gate.yml` (advisory; `Cockpit.tsx` entra no `paths:` neste PR).
- **Bite-test (2026-09-04, local — restore byte-idêntico ao backup, sha `0189ec376588`, 7/7 de novo):**

| Mutação no `Cockpit.tsx` | Efeito |
|---|---|
| remover `tabIndex={0}` | o foco cai no `<body>` → *"linha 0 não recebeu foco"*, **1 failed** |
| remover `e.preventDefault()` | *"Space NÃO teve o default cancelado — a página rolaria"*, **1 failed** |
| remover o `onKeyDown` inteiro | **3 failed** — Enter (*"Unable to find an accessible element with the role dialog"*), Space e a marcação da nota aberta |
| remover o `aria-label` | **1 failed** — a linha deixa de se anunciar |

- **Limite honesto (e ele é MAIS forte que o da tela irmã):** no `Nfe.tsx`, remover o `onKeyDown` derruba só o Space, porque lá o handler global de `window` (o J/K) serve o Enter por um segundo caminho. Aqui **não há** esse segundo caminho — medido em 2026-09-04: o listener de `window` do `FxShell` só reage aos dígitos `1-7` de `FX_PAGES.short`, e o do `CmdKPalette`, a ⌘K e Escape. Por isso a mutação 3 derruba **3** casos e não 1: nesta tela o handler da linha é o único dono do Enter. O que segue fora do alcance deste arquivo é o jsdom não implementar a travessia por Tab do browser — *"Tab alcança todas"* é medido como *"toda linha é de fato focável, na ordem do DOM"*, a condição que a torna possível. A travessia física, o anel pintado e o leitor de tela são olho humano no smoke (R1).
- **Status:** 🧪 veredito da lane pendente — o `Cockpit.tsx` entra no gatilho neste PR e o run real vem do CI; o que existe hoje é o run local acima.

## UC-FCKP-13 — A tela diz, por superfície, o que é leitura real e o que é demonstração `[must]`

**Dado** um cockpit que serve, lado a lado, superfícies alimentadas por consulta real e superfícies alimentadas por dado fixo no código
**Quando** a contadora liga a procedência no cabeçalho
**Então** cada superfície ganha um selo dizendo `leitura real` ou `demonstração`, com uma frase explicando de onde vem o dado — e o número que o selo descreve continua visível, do mesmo jeito.

- **Regressão que defende:** a persona-alvo é a **contadora**, e para ela `SEFAZ-SP operacional` e `184 NF-e autorizadas no período` são indistinguíveis de leitura real. O SDD §5.4.1 mediu isto e foi explícito: *"o código é honesto sobre si (`TODO[CL]` em todos), mas a tela não é"*. É a família da lápide [proibicoes §5](../../../../memory/proibicoes.md) 2026-07-17 na forma mais aguda — o número **não vem de sistema nenhum**.
- **Decisão [W] que o destravou:** em 2026-09-04, [W] autorizou **construir** a saída (a) do CU-FISC-16 (marcar a procedência) e descartou a **(c)** declarar Non-Goal. A **(b)** (esconder atrás de flag) foi recusada **pelo agente**, não por [W]: esconder remove a informação em vez de qualificá-la, e o CU pede que a contadora *consiga dizer* o que é o quê. Registrar essa recusa como decisão de [W] seria inventar canon — a autoria fica declarada aqui e no charter. Foi o contrato que faltava para o `[BACKLOG]` virar UC — ele estava sem id de propósito justamente porque UC órfão bloqueia o merge de quem for atendê-lo.
- **Também defende (LC-30 — a declaração que envelhece em silêncio):** o vetor real não é de runtime, é de manutenção. Quando o [#6541](https://github.com/wagnerra23/oimpresso.com/pull/6541) trocou a lista mockada pelo `NotasUnifiedService`, o protótipo e o SDD §5.4.1 **continuaram dizendo "demonstração"** para `notas` e `savedViewCounts` — dois documentos descrevendo um código que já tinha mudado. Um selo com essa doença não é neutro: ele **mente com autoridade**. Daí o caso assertar as três pontas (método que produz · linha que declara · chave que a tela sela), e não a aparência do selo.
- **Por que a chave é o eixo, e não `props.procedencia`:** `chave="viewCounts"` é uma string atravessando PHP → JSON → TSX. Chave divergente **não levanta erro**: o selo simplesmente não aparece, e a superfície volta a parecer leitura real. Nenhum typecheck alcança isso — é o mesmo silêncio cross-language que o `UC-FCKP-08` cobre nos `goto`/`icon` dos alertas.
- **Teste:** `Modules/Fiscal/Tests/Feature/ProcedenciaCockpitTest.php` — `it('UC-FCKP-13 · CU-FISC-16 · todo método mock* do controller tem superfície declarada como demonstração')`, `it('UC-FCKP-13 · CU-FISC-16 · nenhuma superfície declarada demonstração sobrevive ao método mock* sumir')`, `it('UC-FCKP-13 · CU-FISC-16 · toda chave que a tela sela existe na declaração do controller')`, `it('UC-FCKP-13 · CU-FISC-16 · toda superfície declara origem do vocabulário fechado e uma explicação')`. **Estático de propósito** (sem DB, sem HTTP): assim ele roda também na lane advisory em SQLite, onde `CockpitControllerTest` e `CockpitCacheTest` pulam — e teste que pula sai com `0 failed` sem ter medido nada (LC-13).
- **Bite-test (2026-09-04, local, PHP 8.4 — a lógica dos 4 asserts fora do Pest, que é CT 100):** com o código real, verde — 8 superfícies declaradas, 4 `demonstracao`, 4 métodos `mock*`, 8 chaves seladas na tela. Quatro mutações, cada uma mordida pelo assert certo: marcar `sefaz` como `real` → falha o 1º; renomear `mockEventos()` para `buscaEventosReais()` mantendo a declaração → falha o 2º (**é literalmente a regressão do #6541**); trocar `chave="viewCounts"` por `"viewCount"` no `.tsx` → falha o 3º; esvaziar uma `explica` → falha o 4º. Restaurado, verde de novo.
- **Bite-test de RUNTIME (2026-09-04, vitest local — LC-30):** o teste acima é estático, e passar no CI sem o selo aparecer na tela seria a definição da classe. Rodei 5 casos de render contra o `Cockpit` real: desligado, o botão existe com `aria-pressed="false"` e há **zero** selos no DOM; ligado, cada superfície declarada ganha o seu (`kpis=real`, `sefaz=demonstracao`, `writeoff=demonstracao`), o ribbon passa a ler `Emitidas` · `leitura real` · `7` — o número **continua lá** — e o card de baixas segue exibindo 2.470; a preferência grava `"1"`/`"0"` na chave do protótipo; e sem mapa declarado o botão não é desenhado. 5/5 verde. Três mutações, todas mordidas: o selo ignorar o toggle → 2 falhas; a preferência parar de persistir → 1; o botão aparecer sem mapa → 1. **Achado do próprio bite-test:** o store é module-level de propósito (a preferência sobrevive à navegação SPA entre as telas do Fiscal), e por isso vaza entre casos de teste — quem escrever a versão commitada precisa desligá-lo no `beforeEach`, senão o 3º caso lê o estado deixado pelo 2º e falha por engano, como o meu falhou na primeira rodada.
- **Achado de acessibilidade, corrigido no mesmo PR:** o `Badge` do DS é um `<span>`, e `<span>` não recebe foco. Com o `TooltipTrigger` sobre ele, o Radix só abriria a explicação no **hover** — inalcançável por teclado e por leitor de tela. Um selo que diz `demonstração` sem dizer **por quê** é meia informação, e a explicação é metade deste contrato. `tabIndex={0}` resolve; provado por bite-test (o foco abre o tooltip e o texto aparece) e por mutação (sem o `tabIndex`, `expected null to be '0'`). Os selos só entram no tab-order quando o operador liga a procedência — ação deliberada.
- **Por que o teste de runtime NÃO entra neste PR:** o limite de 8 arquivos já está no teto (lei do `commit-discipline`). Ele entra no PR das telas restantes, junto com a lane própria — que é quando passa a haver mais de uma tela para ele cobrir.
- **Veredito visual DECODIFICADO (2026-09-04, run `33870086835`):** o `visual-regression` acusou `Fiscal/Cockpit` na zona cinza. Decodifiquei os dois lados com `scripts/tests/snap-diff.mjs` em vez de explicar por dedução (§5 2026-08-29): **10.773 px** alterados, `Δmax=234` (assinatura de CONTEÚDO, não de rasterização). Decomposto por faixa e conferido a olho nos recortes pareados:
  - **cabeçalho `y0–90` — 8.175 px (75,9%), `Δmax=234`:** o botão `Procedência` entra entre `Buscar` e `Eventos` e empurra o `fx-env` para a esquerda. **É este PR, e é intencional.**
  - **ribbon `y150–240` — 2.486 px (23,1%), `Δmax=227`:** o sub-rótulo do KPI `Certif. A1` mudou de `vigente` para `sem certificado`. **NÃO é este PR** — é o [#6722](https://github.com/wagnerra23/oimpresso.com/pull/6722), provado por `git log -S "sem certificado"` (um único commit, `f089dc5a93`) e por `git diff origin/main...HEAD` do `.tsx`, que não tem nenhuma das duas strings.
  - **sub-nav e resto — 112 px (1,0%), `Δmax=1`:** rasterização, ruído.
- **Por que ESTE PR disparou e os cinco anteriores não — medido na métrica do próprio gate:** os limiares são `τ_baixo=0,1%` (auto-aprova) e `τ_alto=2%` (auto-falha). Reproduzi a métrica do gate por bisseção da tolerância por-pixel (tol≈108 → **0,1163%**, contra os 0,1200% que ele reportou) e decompus nela: o botão deste PR vale **0,0762%** e a dívida do #6722 vale **0,0400%** — **cada um sozinho fica ABAIXO do piso e não dispararia nada**. Juntos somam 0,1163% e cruzam. O predicado do gate é **absoluto** (diff contra baseline), não delta do PR, então a dívida acumula invisível enquanto cada parcela couber sob o piso, e quem passa por último paga a conta inteira. É a família de [proibicoes §5](../../../../memory/proibicoes.md) 2026-08-24 (*gate visual bloqueando por tela fora do raio do PR*) e 2026-08-10 (*catraca cujo universo vem do lado mutável*).
- **Dívida de baseline, herdada e declarada:** a baseline do Cockpit é de 2026-09-02 ([#6579](https://github.com/wagnerra23/oimpresso.com/pull/6579)) e **seis** PRs tocaram a tela desde então (#6705, #6707, #6711, #6712, #6713, #6722) sem regravá-la — nenhum deles carrega o label de aprovação da zona cinza. Logo 23% do vermelho que este PR recebe é dívida de terceiros, e ela **reaparece** no próximo PR que tocar a tela. Regravar a baseline aqui absorveria em silêncio a mudança do #6722, que nunca teve aprovação visual — por isso não foi feito: é decisão [W] (gate F1.5), não conserto de quem passou por último.
- **Limite honesto:** o teste prova que a declaração **concorda com os métodos `mock*` do controller**. Ele não prova que `computeKpis()` de fato consulta o banco — para isso a régua é o `UC-FCKP-03` e o `CockpitMultiTenantTest`. Uma superfície nova, real e sem chave declarada, também passa: o assert cobre o sentido que apodrece (mock → real), porque é o que já aconteceu uma vez.
- **O que este caso NÃO cobre, de propósito:** as outras 3 telas do módulo. `Dfe` (`historicoMock`) e `Config` (`seriesMock`) têm superfícies de demonstração próprias e ganham selo em PR seguinte; `Eventos` foi medida em 2026-09-04 e **não tem nenhuma** — serve `NfeEvento` real de ponta a ponta.
- **Âncora:** `CU-FISC-16` do [SDD §6.5](../../../../memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md) + decisão [W] de 2026-09-04 + o alvo `prototipo-ui/cowork/Wagner/fiscal-page.jsx:60` (botão) e `fiscal-actions.jsx:93-99` (selo).
- **Status:** 🧪 veredito da lane pendente — Pest roda no CT 100 (ADR 0062) e o checkout de lá está em 2026-07-23, sem os arquivos deste PR; o veredito real vem do CI, que faz checkout do PR. O que existe hoje é o bite-test acima.

---

## UC-FCKP-12 — As séries de 14 dias do ribbon são desenhadas `[must]`

**Dado** um business com emissões nas últimas duas semanas
**Quando** a contadora abre o cockpit
**Então** os KPIs de emitidas, autorizadas e rejeitadas mostram, ao lado do número, a curva dos 14 dias — e ela acompanha a tinta do próprio KPI, sem pedir nada ao leitor de tela.

- **Regressão que defende:** a prop `sparklines` viajava do controller até a tela desde o primeiro PR — tinha `interface` própria (`Cockpit.tsx:47`), era serializada em `CockpitController.php:65` e já era assertada em `CockpitControllerTest` (`->has('sparklines')`) — e **nunca foi desestruturada**. Medido em `origin/main` (tip `d23bc3df34`) em 2026-09-04: `sparklines` aparecia em 2 linhas do `.tsx`, ambas declaração de tipo, e `grep -c polyline` dava **0**. O `computeSparklines()` rodava uma query por request para alimentar um valor que ninguém lia.
- **Também defende (LC-30 — passa no CI e é inerte no runtime):** este é o caso puro dessa classe, e é por isso que nenhum gate o pegou em meses. Todos os que existiam mediam o **payload** (o controller emite a prop?) e não o **render** (a tela desenha?). Um teste de Feature, um typecheck e um assert `->has('sparklines')` ficam os três **verdes** com a tela exatamente como estava — a prop existe, tipa e chega; ela só morre na porta. O único contrato que morde é contar `<polyline>` de fato renderizada.
- **Por que exatamente 3, e não 4:** o Goal #2 do charter dizia *"mini-sparklines SVG nos **4** KPIs principais"*, e o protótipo marca **3** (`fiscal-page.jsx:114-116` — emitidas, autorizadas, rejeitadas; DF-e, Certificado A1 e Faturado fiscal não têm `FxSpark`). É discordância no eixo **FORMA**, onde a cadeia é `protótipo > teste > casos > charter` ([ADR UI-0029](../../../../memory/requisitos/_DesignSystem/adr/ui/0029-prototipo-soberano-sobre-adr-ui.md)): o perdedor é o charter, corrigido no MESMO PR. A série `faturamento` continua sendo computada e serializada — desenhá-la é que divergiria da fonte.
- **O que este caso NÃO prova, de propósito:** (a) que a série tenha 14 pontos — isso é garantido por **construção** no backend (`computeSparklines()` tem `for ($i = 0; $i < 14; $i++)` e um único `return`, sem saída antecipada), e re-assertar aqui mediria o meu próprio mock; (b) que a **cor** de cada série esteja certa — `currentColor` resolve na cascata, e jsdom não faz cascata, então afirmar cor aqui seria medir o que eu mandei e não o que o browser resolveu (§5 2026-07-16). O contrato testável é que a cor **não está fixada** no SVG; a tinta real é do smoke em produção.
- **Teste:** `tests/js/fiscal-cockpit-sparklines.test.tsx` — os 6 casos do `describe('UC-FCKP-12 · o ribbon desenha as séries que o controller já mandava')`. Lane: `fiscal-cockpit-sparklines-gate.yml` (advisory, nasce neste PR).
- **Bite-test (2026-09-04, local — 5 mutações, com restore e controle 6/6 verde nas duas pontas):** remover os 3 `<RibbonSpark>` → **5 failed**; dar série a um 4º KPI → **2 failed**; remover o guarda de `< 2` pontos → **1 failed** (volta o `points="NaN,NaN"`); trocar `currentColor` por literal → **1 failed**; remover `aria-hidden` → **1 failed**.
- **Mutação EQUIVALENTE declarada, porque a medição me corrigiu:** trocar a escala `v / max` pela do `Sparkline` vizinho (`(v - min) / range`) deixa os 6 casos **verdes**. Não é teste fraco: o `min` de lá é `Math.min(...data, 0)` — piso zero —, e contagem de nota fiscal nunca é negativa, então `min` é sempre 0, `range` vira `max`, e as duas fórmulas produzem o **mesmo ponto** (verificado numericamente; divergem só com dado negativo, que este domínio não tem). Isso **refutou um dos quatro** argumentos que eu havia escrito contra reusar o componente vizinho; sobraram três, e são os que estão no docblock do `RibbonSpark`.
- **Âncora:** `CU-FISC-01` do SDD §6 (o cockpit entrega a leitura consolidada do mês) + o alvo `FxSpark` de `prototipo-ui/cowork/Wagner/fiscal-page.jsx:80-84`, lido nos **dois** donos do inventário de design em 2026-09-04 — do vivo por `DesignSync` (`truncated: false`) e do espelho `prototipo-ui/cowork/Wagner/` —, que **concordam neste trecho**. De lá vêm o viewBox 56×15, a base em y=14, a amplitude 12, `strokeWidth` 1.2, `currentColor` e `aria-hidden`.
- **Status:** 🧪 veredito da lane pendente — a lane nasce neste PR e o run real vem do CI; o que existe hoje é o run local acima.

---

## UC-FCKP-14 — Falha da busca das notas recebidas aparece em vermelho no cockpit `[must]` `[T0]`

**Dado** um alerta `dfe_busca_falhou` aberto da empresa nos últimos 3 dias (gravado pelo job, `UC-FDFE-13`)
**Quando** alguém abre o cockpit Fiscal
**Então** a fila de alertas mostra, em `crit`, "A busca das notas recebidas na SEFAZ falhou" com o erro e o atalho para a configuração; a empresa vizinha não vê o alerta da outra; arquivado, some.

- **Âncora:** R-NFE-042 do SPEC do NfeBrasil. Origem: o job falhava todo dia desde 2026-07-03 e só o `failed_jobs` sabia (#9833).
- **Teste:** `DfeCnpjEAlarmeTest` — `UC-FCKP-14 · …` (invoca `CockpitController::ultimaFalhaBuscaDfe`). O render do alerta é o mesmo de todo item da fila (`UC-FCKP-08`, `goto`/`icon` já cobertos).
- **Status:** 🧪 verde no CT 100 (MySQL) em 2026-10-26, tenant 98 × 99. Screenshot de produção só depois do deploy.

---

## UC-FCKP-15 — Cancelar ou inutilizar uma nota derruba o cache da empresa, e só dela `[must]` `[T0]`

**Dado** os indicadores do cockpit em cache para duas empresas
**Quando** uma nota da primeira é cancelada, inutilizada sozinha, ou entra numa faixa inutilizada
**Então** o cache da primeira empresa cai na hora; o da outra continua.

- **Regressão que defende:** até 2026-11-05 só a autorização de NF-e/NFC-e invalidava o cache; cancelamento e inutilização deixavam o número velho na tela por até 60 s (D14 da auditoria do Fiscal). Esses fluxos não disparam evento de domínio — o listener escuta o `eloquent.saved`/`eloquent.deleted` de `NfeEmissao`, `NfeInutilizacao`, `NfeDfeRecebido` e `NfeCertificado`, os quatro dados que o cache conta. NFS-e não entra: os indicadores cacheados não contam `nfse_emissoes`.
- **Teste:** `Modules/Fiscal/Tests/Feature/CockpitCacheTest.php` — `it('UC-FCKP-15 · o provider registra o listener nos eventos de autorização e de gravação')` e `it('UC-FCKP-15 · cancelar e inutilizar uma nota derrubam o cache da empresa, e só dela')` (tenant 98 × 99, MySQL).
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

---

## UC-FCKP-16 — Sem empresa na sessão o cockpit recusa, e os totais da empresa batem com o SQL cru `[must]` `[T0]`

**Dado** um usuário com `fiscal.access` sem empresa na sessão
**Quando** abre o cockpit
**Então** recebe 403 e nada é gravado na chave de cache `biz:0`.

**Dado** notas do mês de duas empresas
**Quando** um usuário comum e um com `jana.superadmin` abrem o cockpit da primeira
**Então** emitidas, autorizadas, rejeitadas e faturamento são os mesmos que o SQL cru da tabela dá para essa empresa — e a nota da vizinha não entra.

- **Regressão que defende:** sem `user.business_id` o `ScopeByBusiness` não filtra, e o painel guardaria o total de todas as empresas na chave `biz:0`; e, para `jana.superadmin`, o scope acrescenta `OR business_id IS NULL` (D15 da auditoria do Fiscal, 2026-11-05). As consultas do cockpit passam a filtrar a empresa explicitamente. Medido em produção no mesmo dia: `nfe_emissoes`, `nfe_certificados` e `nfe_dfe_recebidos` têm `business_id NOT NULL` e 0 linhas nulas — nenhum total muda.
- **Teste:** `Modules/Fiscal/Tests/Feature/CockpitMultiTenantTest.php` — os dois casos `UC-FCKP-16 · …` (tenant 98 × 99).
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FCKP-17 — Atalho para as Naturezas de operação só com a flag e a permissão da Tributação `[must]`

**Dado** a flag `useV2NfeNaturezas` ligada para a empresa e um usuário com `nfe.tributacao.manage`
**Quando** abre o cockpit
**Então** o topo mostra "Naturezas de operação", que leva a `/nfe-brasil/tributacao#naturezas`.

**Dado** a flag desligada, ou um usuário só com `fiscal.access`
**Quando** abre o cockpit
**Então** o atalho não aparece (`naturezasUrl` nulo) — clicar levaria a um 404 ou 403.

- **Regressão que defende:** a seção mora em um lugar só (a Tributação, decisão [F] 2026-11-15); o cockpit é caminho, não segunda cópia. Botão sem a flag ou sem a permissão levaria a uma tela que recusa.
- **Teste:** `Modules/Fiscal/Tests/Feature/CockpitAtalhoNaturezasTest.php` — os três casos `UC-FCKP-17 · …` (empresa 98, sem banco).
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

---

## UC-FCKP-18 — O faturamento aparece em moeda brasileira `[should]`

**Dado** um faturamento fiscal com milhar e centavos
**Quando** o Painel abre
**Então** o ribbon mostra o valor com o símbolo do real, ponto no milhar e vírgula nos centavos; o formato americano não aparece.

- **Teste:** `tests/js/fiscal-cockpit-filtros.test.tsx` — `UC-FCKP-18 · …`. Mordida provada em 2026-11-19: trocando `pt-BR` por `en-US` no `brl()`, o caso cai.
- **Status:** 🧪 veredito da lane `Fiscal · paginação da lista do cockpit (vitest/jsdom)`.

## UC-FCKP-19 — Visões salvas e busca filtram a lista `[must]`

**Dado** notas de NF-e autorizada, NF-e rejeitada, NFC-e e NFS-e
**Quando** o operador escolhe uma visão salva ou busca por cliente
**Então** a lista mostra só as notas daquela visão ("Só serviço", "Só balcão", "Pra resolver hoje", "Todas"); aplicar uma visão limpa a busca.

- **Densidade:** já tem contrato em `fiscal-densidade.test.tsx` (UC-FNFE-14, que inclui o Painel); não se repete aqui.
- **Teste:** `tests/js/fiscal-cockpit-filtros.test.tsx` — os dois casos `UC-FCKP-19 · …`.
- **Status:** 🧪 veredito da lane `Fiscal · paginação da lista do cockpit (vitest/jsdom)`.

## UC-FCKP-20 — Seleção em lote conta e limpa ao filtrar `[should]`

**Dado** a lista do Painel
**Quando** o operador marca notas, usa "Selecionar todas" ou troca o filtro
**Então** a barra de lote aparece com a contagem certa, "Selecionar todas" pega a página e desmarca no segundo clique, e trocar o filtro limpa a seleção.

- **Fora deste caso:** o que cada botão da barra faz — `UC-FCKP-22..24`.
- **Teste:** `tests/js/fiscal-cockpit-filtros.test.tsx` — os dois casos `UC-FCKP-20 · …`.
- **Status:** 🧪 veredito da lane `Fiscal · paginação da lista do cockpit (vitest/jsdom)`.

## UC-FCKP-21 — A série de 14 dias sai de uma consulta só, por empresa `[must]` `[T0]`

**Dado** notas da empresa hoje, há 3 dias e há 20 dias, e uma nota de outra empresa hoje
**Quando** o Painel monta as séries
**Então** são 14 pontos; hoje conta as emitidas, autorizadas e rejeitadas da empresa; há 3 dias conta a autorizada; a de 20 dias e a da outra empresa não entram; e `nfe_emissoes` é consultada uma vez só.

- **Teste:** `Modules/Fiscal/Tests/Feature/CockpitControllerTest.php` — `UC-FCKP-21 · …`. Mede pela diferença antes/depois de semear, porque a lane compartilha o banco.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FCKP-22 — O ZIP de XMLs leva só as notas autorizadas da empresa `[must]` `[T0]`

**Dado** três notas marcadas: uma autorizada da empresa, uma rejeitada da empresa e uma autorizada de outra empresa
**Quando** o operador confirma "Baixar XMLs (ZIP)"
**Então** o ZIP tem um arquivo só, o XML da nota autorizada da empresa, e a resposta conta 2 notas fora; marcadas só notas de outra empresa, nenhum arquivo é gerado (422). Mais de 200 ids no lote são recusados antes de ler o banco.

- **Âncora de contrato:** protótipo `fiscal-page.jsx` (`confirmaSaida`, linhas 487-498): confirmação com o que vai junto e o aviso de LGPD antes de o arquivo sair. Isolamento: R-FISCAL Tier 0 (ADR 0093) — o id vem do navegador.
- **Teste:** `Modules/NfeBrasil/Tests/Feature/NfeLoteControllerTest.php` — `UC-FCKP-22 · …`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FCKP-23 — As DANFEs do lote saem num PDF só, sem nota alheia `[must]` `[T0]`

**Dado** uma nota autorizada da empresa e uma de outra empresa marcadas
**Quando** o operador confirma "Baixar DANFEs (PDF)"
**Então** sai um PDF único com a DANFE da nota da empresa, e a resposta conta 1 nota fora.

- **Teste:** `Modules/NfeBrasil/Tests/Feature/NfeLoteControllerTest.php` — `UC-FCKP-23 · …`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FCKP-24 — O reenvio por e-mail em lote não toca nota de outra empresa `[must]` `[T0]`

**Dado** uma nota de outra empresa e uma rejeitada da empresa marcadas
**Quando** o operador confirma "Reenviar por e-mail"
**Então** nenhum e-mail sai e a resposta conta as 2 como fora. Cada nota autorizada vai só ao e-mail cadastrado do próprio destinatário (o mesmo listener do reenvio de uma nota).

- **Teste:** `Modules/NfeBrasil/Tests/Feature/NfeLoteControllerTest.php` — `UC-FCKP-24 · …`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.
- **Fora destes três casos:** NFS-e marcada fica fora do lote e a confirmação diz quantas; o PDF/XML de NFS-e é de outro módulo.

## UC-FCKP-25 — O alerta de falha da busca não mostra o caminho do servidor `[must]`

**Dado** a busca de notas recebidas falhando com um erro do PHP que cita o arquivo (`called in /home/... on line N`)
**Quando** o alerta é gravado, ou um alerta antigo com o caminho inteiro aparece no cockpit
**Então** o texto mostrado traz o erro sem o caminho do servidor; o log continua com a mensagem inteira.

- **Por que existe:** em 2026-11-24 o alerta do cockpit exibia o caminho da conta de hospedagem a quem abrisse a tela.
- **Teste:** `Modules/NfeBrasil/Tests/Feature/DfeCnpjEAlarmeTest.php` — `UC-FCKP-25 · …`.
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

---

## UC-FCKP-26 — XML, PDF e ↻ da linha só aparecem quando o arquivo existe e a pessoa pode `[must]` `[T0]`

**Dado** a lista de notas com NF-e autorizada com XML, NF-e autorizada sem XML, NF-e rejeitada (cStat 539), NF-e em duplicidade (cStat 204) e NFS-e com e sem XML/PDF
**Quando** a tela "Notas fiscais" monta as linhas
**Então** a NF-e com XML oferece "XML" (o lote de XML do NfeBrasil com essa nota) e "PDF" (`/nfe-brasil/emissoes/{id}/danfe-pdf`); a NF-e sem XML não oferece nenhum dos dois; "↻" aparece só na rejeitada, denegada ou com erro de envio, nunca no cStat 204, e chama `/fiscal/acoes/nfe/{id}/retransmitir` depois de confirmar; a NFS-e oferece `/nfse/{id}/xml` e `/nfse/{id}/pdf` só quando tem o XML da nota e o PDF do provedor. Sem a permissão da rota (consulta da NF-e, `fiscal.nfe.acoes`, `nfse.view`) a ação não aparece. Nota de outra empresa nem entra na lista.

- **Por que existe:** até 2026-12-02 os três botões apareciam em toda linha com o clique vazio: não faziam nada.
- **Teste:** `Modules/Fiscal/Tests/Feature/CockpitAcoesDaLinhaTest.php` — `UC-FCKP-26 · …` (6 casos).
- **Status:** 🧪 veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

---

## UC-FCKP-27 — A gaveta da NF-e tem as ações do protótipo, as mesmas da aba NF-e `[must]`

**Dado** uma NF-e aberta na gaveta da tela "Notas fiscais"
**Quando** ela está autorizada dentro do prazo, rejeitada, ou autorizada fora do prazo de cancelamento
**Então** o rodapé segue o `FxNotaDrawer` do protótipo (`fiscal-page.jsx`): Baixar XML · Baixar DANFE · Carta de correção · Cancelar nota · Retransmitir. Autorizada no prazo oferece Carta de correção e Cancelar nota; rejeitada oferece só Retransmitir; fora do prazo de cancelamento some o Cancelar e fica a Carta de correção. As três ações chamam o mesmo caminho da aba NF-e · NFC-e (`AcoesNota.tsx`): `/fiscal/acoes/nfe/{id da emissão}/cce|cancelar|retransmitir`, com o mesmo texto mínimo e a mesma pergunta "só a nota × a venda junto" (UC-FNFE-51). Baixar XML e Baixar DANFE usam os downloads da linha (UC-FCKP-26) e ficam desabilitados quando a linha não os tem.

- **Por que existe:** até 2026-12-11 esta gaveta mostrava Cancelar e Retransmitir desabilitados ("Em breve"), sem Carta de correção, e o quadro "O que fazer" repetia um Retransmitir desabilitado; a aba NF-e já fazia as três ações.
- **Teste:** `tests/js/fiscal-cockpit-acoes-nota.test.tsx` — `UC-FCKP-27 · …` (6 casos). Mordida: com as ações desligadas, os 5 de ação falham.
- **Status:** 🧪 verde local (vitest); veredito da lane vitest do Fiscal pendente do CI deste PR.

---

## UC-FCKP-28 — O selo da SEFAZ mostra a situação medida do estado `[must]` `[T0]`

**Dado** a última consulta de situação da SEFAZ do estado da empresa **Quando** o cockpit abre **Então** o selo diz o
que foi medido (no ar, lenta ou fora) e quando; sem consulta recente, diz que não há medição. Antes o selo era fixo.

- **Teste:** `Modules/Fiscal/Tests/Feature/SituacaoDaSefazTest.php` — `UC-FCKP-28 · …`.
- **Status: 🧪**

## UC-FCKP-29 — A gaveta de eventos do Painel mostra os eventos reais da semana `[must]` `[T0]`

Até 2026-12-24 a gaveta mostrava 5 eventos inventados, com o selo "demonstração". **Quando** abro os eventos no topo do Painel,
**então** vejo cancelamentos, cartas, EPEC e faixas inutilizadas dos últimos 7 dias, só da minha empresa; o autor sai "—", porque não é gravado.

- **Teste:** `Modules/Fiscal/Tests/Feature/SituacaoDaSefazTest.php` — `UC-FCKP-29 · …`.
- **Status:** 🧪

## UC-FCKP-30 — A mudança de regra oficial aparece nos avisos do Fiscal só com a função ligada `[must]`

**Dado** uma mudança oficial nos próximos 60 dias **Então** o Painel diz o dia, a fonte e quantos produtos ela pega.

- **Contrato:** função `mudancas_de_regra`
- **Teste:** `MudancasDeRegraTest` — `UC-FCKP-30 · …`.
- **Status:** 🧪

## UC-FCKP-31 — Filtro repetido na URL é ignorado, e a tela abre em vez de dar erro 500 `[must]`

**Quando** a URL traz `?status[]=x` **Então** a tela responde como se o filtro não viesse. Vale para o Fiscal, a NF-e e a NFS-e.

- **Contrato:** `FiltroDeUmValorSo`
- **Teste:** `FiltroRepetidoTest` — `UC-FCKP-31 · …`.
- **Status:** 🧪

## UC-FCKP-32 — A nota de serviço recusada conta em "Pra resolver hoje" e em "requerem ação" `[must]` `[T0]`

**Dado** uma NFS-e recusada nos últimos 90 dias **Quando** abro o Fiscal **Então** ela entra na conta do topo e na visão "Pra resolver hoje", com o rótulo "Recusada". **E** sai quando outra nota do mesmo serviço da mesma venda saiu ou está saindo: mesmo código da LC 116, descrição, valor e mês, ou a venda já toda em nota, também com o código corrigido. **E** na venda com dois serviços, a que saiu não encerra a outra, nem com o mesmo valor, nem com o mesmo código. **E** não conta a de outra empresa.

- **Por quê:** com três recusadas na tela, o contador dizia zero.
- **Contrato:** `NfseEmissao::scopeRecusadaEmAberto`
- **Teste:** `NfseRecusadaEmAbertoTest` e `tests/js/fiscal-nfse-recusada-em-aberto.test.tsx` — `UC-FCKP-32 · …`.
- **Status:** 🧪 local, 2027-01-01

## UC-FCKP-33 — "Requerem ação" conta cada nota uma vez `[must]`

**Dado** uma NF-e recusada nos últimos 7 dias **Quando** abro o Fiscal **Então** o topo a conta uma vez, e o alerta dela não soma de novo. **E** a recusada em mês anterior também conta (UC-FCKP-35), mesmo quando os alertas só mostram duas.

- **Por quê:** a mesma nota entrava no número do mês e no alerta, e o topo dizia o dobro.
- **Contrato:** `CockpitController` (`nfeEmAberto` e `contada`) e `Cockpit.tsx` (`totalRej`)
- **Teste:** `NfseRecusadaEmAbertoTest` e `tests/js/fiscal-nfse-recusada-em-aberto.test.tsx` — `UC-FCKP-33 · …`.
- **Status:** 🧪 local, 2027-01-01

## UC-FCKP-34 — O Painel mostra o cliente da venda e a busca acha por ele `[must]` `[T0]`

**Dado** uma nota sem o nome gravado nela, mas com venda **Quando** abro o Painel **Então** a linha mostra nome, documento e UF do cliente da venda, igual à
lista de NF-e. **E** a busca acha por nome, CPF ou CNPJ, com ou sem pontuação. **E** venda de outra empresa não empresta o nome: sai "—".

- **Por quê:** o nome vinha só da nota, que quase nunca o grava: a coluna saía "—" e buscar pelo cliente achava zero.
- **Contrato:** `Modules/Fiscal/Services/ClienteDaNota`, a regra única das duas listas
- **Teste:** `NfeBuscaClienteTest` e `tests/js/fiscal-filtros-e-tabela.test.tsx`
- **Status:** 🧪 a busca, local, 2027-01-01; o servidor, na lane do CI

## UC-FCKP-35 — "Requerem ação" bate com "Pra resolver hoje" `[must]` `[T0]`

**Dado** NF-e recusada, denegada ou com erro de envio em qualquer data **Quando** abro o Painel **Então** o topo a conta, no mesmo conjunto do chip "Pra
resolver hoje", só da empresa. **E** a recusada antiga segue na lista mesmo com mais de 50 notas mais novas. Alertas que não são nota, como o certificado vencido, somam à parte. A faixa do mês continua contando só o mês.

- **Por quê:** o topo dizia "0 requerem ação" ao lado do chip com 8: contava o mês e os últimos 7 dias.
- **Contrato:** `CockpitController` (`nfeEmAberto`), `NotasUnifiedService::listar` e `NfeCockpitController::STATUS_REQUER_ACAO`
- **Teste:** `NfseRecusadaEmAbertoTest` e `tests/js/fiscal-filtros-e-tabela.test.tsx`
- **Status:** 🧪 a tela, local, 2027-01-01; o servidor, na lane do CI

## Backlog de casos (sem id — viram UC quando ganharem contrato + teste)

- **[ATENDIDO em 2026-09-04 → `UC-FCKP-13`] As 4 superfícies de demonstração que SOBRARAM** — o item nasceu sem id porque faltava contrato dizendo qual das três saídas era a certa (fonte real × esconder atrás de flag × declarar Non-Goal). [W] decidiu pela primeira — marcar a procedência na tela — e o caso virou `UC-FCKP-13` acima, com teste que o cita. _As quatro seguem servindo dado inventado: o que mudou é que a tela passou a dizer isso._
- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FCKP-21] ~~A série de 14 dias sai de uma consulta agrupada, sem repetição por dia~~ — Dado emissões nas últimas duas semanas · Quando a série é montada · Então há um ponto por dia por status, calculado de uma vez só. _Anti-hook do charter; sem teste dedicado._
- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FCKP-18] ~~O faturamento aparece formatado em moeda brasileira~~ — comportamento só de frontend, sem cobertura de Feature.
- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FCKP-19 e UC-FCKP-20] ~~Filtros, visões salvas, densidade e seleção em lote da tabela unificada~~
- [~~BACKLOG~~ · feito em 2026-11-23 → UC-FCKP-22..24] ~~Os botões da barra de lote não fazem nada~~ — "Baixar XMLs (ZIP)", "Baixar DANFEs (PDF)" e "Reenviar por e-mail" aparecem ao marcar notas, mas não têm ação: clicar não faz nada. Achado em 2026-11-19 ao escrever o UC-FCKP-20. Ou ganham ação, ou saem da barra.

## Como rodar a suíte

1. **Lane required:** `PHP / Pest (NfeBrasil · MySQL)` roda `CockpitMultiTenantTest` em todo PR que toque `Modules/Fiscal/Tests/**`.
2. **Advisory:** `Pest Fiscal` roda o diretório inteiro em SQLite — `CockpitControllerTest` e `CockpitCacheTest` **pulam** lá (schema MySQL).
3. **Noturna CT 100:** `phpunit.xml` inclui `./Modules/Fiscal/Tests/Feature`; é onde os dois advisory realmente correm.
4. ⛔ **Nunca local** ([ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

## Trilha do tempo

- 2027-01-01 · [C] **+2 UC (34 e 35)** e o `UC-FCKP-33` reescrito: a conta do topo deixa de ter janela de 7 dias. Pedido do [W], das falhas do teste em produção.
- 2026-11-05 · [C] `UC-FCKP-16` — o cockpit recusa sem empresa na sessão e filtra a empresa explicitamente nas consultas (D15 da auditoria do Fiscal). Totais conferidos por dois caminhos (controller × SQL cru) e em produção (contagem antes × depois por empresa, igual).
- 2026-11-05 · [C] `UC-FCKP-15` — o cache dos indicadores passa a cair em cancelamento, inutilização, DF-e e certificado (D14 da auditoria do Fiscal). O teste do listener do `UC-FCKP-06` deixou de fazer o próprio `Cache::forget`: agora chama o listener.
- 2026-07-03 · [CC] stub criado no Passo 3 do programa de ondas — **0 UC**.
- 2026-07-27 · [CC] `sdd-from-source` (Onda 1 / S2): **6 UC** derivados do §6 do SDD; todos herdam testes existentes. O achado do dado de demonstração ficou como `[BACKLOG]` + `CU-FISC-16` ⬜, por ser decisão de produto.
- 2026-09-03 · [CC] Onda 1 Fiscal (Cowork): **UC-FCKP-08** — a fila de alertas passa a ser renderizada (`_components/AlertasFiscais.tsx`). O caso nasce com teste próprio e bite-test; cobre os dois contratos cross-language silenciosos (`goto`→rota, `icon`→glifo).
- 2026-09-04 · [CC] **UC-FCKP-10** — o cert A1 JÁ VENCIDO passa a gerar alerta `crit`. O `$dias > 0` de `computeAlerts()` descartava o pior estado (e também o `dias === 0`); os outros 5 consumidores de `diasAteVencimento()` já classificavam por `$dias < 0`. Bite-test nos dois sentidos no CT 100.
- 2026-09-04 · [C] Onda 2 Fiscal, metade que faltava: **`UC-FCKP-11` criado** — a lista unificada vira operável por teclado. A Onda 2 ([#6707](https://github.com/wagnerra23/oimpresso.com/pull/6707)) entregou o teclado só no `Nfe.tsx`; esta tela seguia com `tabIndex`=0 e `onKeyDown`=0 no arquivo inteiro. Zero CSS novo — o anel `:focus-visible` já mora no `fiscal-cockpit.css` compartilhado. 7 casos, 4 mutações provadas, restore byte-idêntico.
- 2026-09-04 · [CC] Item A2 (autorizado por [W]): **UC-FCKP-12** — as séries de 14 dias passam a ser desenhadas (`_components/RibbonSpark.tsx`). O caso nasce com teste próprio, lane e bite-test de 5 mutações. No mesmo PR, o Goal #2 do charter foi corrigido de *4 KPIs* para *3*, pela cadeia de FORMA (ADR UI-0029) — o protótipo marca três.
