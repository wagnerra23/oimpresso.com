---
id: resources-js-pages-fiscal-eventos-casos
casos: Eventos Fiscais · /fiscal/eventos
irmaos: Eventos.charter.md (lei) · memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md (§6 CU)
tecnica: Caso de uso = narrativa do operador + critério de aceite (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "revalidado em 2026-12-25 (o quadro interno só aparece ao superadmin; UC-FEVT-08 ganhou o caso). revalidado em 2026-11-24 ao levar a tela à forma do protótipo: a timeline virou o cartão 'Eventos aplicados' (quando, ponto, descrição, cStat em pílula com borda), os chips levam o código do evento, o aviso de janelas legais saiu do topo e a nota de rodapé do protótipo entrou. A âncora fiscal-eventos-timeline segue no cartão (contrato-de-tela limpo); nenhum UC cita classe, rótulo de chip nem o aviso. Anterior: 0 UC executado nesta corrida — Pest roda no CT 100/CI, nunca local (ADR 0062); 3 UC nascem com teste novo no arquivo já listado na allowlist da lane required; veredito pendente das lanes"
related_us: [US-FISCAL-007]
---

> **Revalidação `last_run` 2026-12-03 — faixas inutilizadas entram na aba (UC-FEVT-12, decisão [W]):**
> a timeline passou a ler duas fontes, `nfe_eventos` e `nfe_inutilizacoes`, e ganhou o chip
> "Inutilização (102)" do protótipo; o EPEC ficou. Conferidos os UC 01–11: nenhum muda de
> comportamento — os filtros por tipo de evento seguem iguais e só o `todos` passa a incluir as faixas.
> Os testes que procuram linha por `id` continuam valendo porque a faixa tem id `inut-<n>`.

> **Revalidação `last_run` 2026-12-02 — rótulos do período como no protótipo:** as opções viraram
> "7 dias / 30 dias / 90 dias" (eram "Últimos 7d…") e o subtítulo diz "Últimos N dias". O valor enviado
> (7/30/90) não mudou; nenhum UC cita o rótulo do período.

# Casos de Uso & Aceite — Eventos Fiscais

> **Revalidação `last_run` 2026-09-01 — Onda 1 Fiscal (saneamento `fx-*` → DS):** mudança de
> **apresentação apenas** — `fx-callout` → `<Alert>`, 5 `fx-chip` → `<Button>`, `fx-filters` →
> `<Inline>`. Conferi os 4 UC um a um: **todos assertam backend** — timeline cross-tenant (T0),
> evento registrado não se edita (append-only), os 7 rótulos SEFAZ em português, e o gate
> `fiscal.access` (T0) — em 2026-11-05 o gate passou a `fiscal.nfe.view` (ver UC-FEVT-04).
> Um deles pedia conferência de perto: o **UC-FEVT-03 fala de RÓTULOS**, mas são os rótulos dos
> **eventos** (`ev.label`, vindo do Controller e renderizado no `fx-tl-badge`) — não os dos
> chips de filtro que este PR migrou. O `fx-tl-badge` **não foi tocado**.
>
> **O `fx-timeline` foi MANTIDO, e é decisão declarada, não esquecimento:** ele não é container
> genérico — carrega `position: relative` (contexto de posicionamento dos dots
> `.fx-tl-item::before`), o `::before` que desenha a linha vertical, e o chrome do card. Medido:
> **não existe primitiva de timeline no DS** (zero no `REGISTRY_DS_COMPONENTES.md` e zero em
> `Components/`). Migrar exigiria CRIAR um componente novo do DS, que é soberania [W].
> A âncora `data-contract="fiscal-eventos-timeline"` segue intacta (`contrato-de-tela` rc=0).
> **Nenhum teste re-executado** (Pest = CT 100).

> **Revalidação `last_run` 2026-08-28 — o que foi conferido:** este PR muda a tela em **um único ponto**: o atributo `data-contract="fiscal-eventos-timeline"` no wrapper, âncora do mapa [`fiscal-eventos.map.json`](../../../../memory/requisitos/Fiscal/fiscal-eventos.map.json). Conferi o diff do `.tsx` contra a lista de UC deste arquivo — **nenhum UC depende de atributo de DOM**, logo nenhum aceite mudou. **Nenhum teste foi re-executado** nesta revalidação (Pest = CT 100); os vereditos seguem como estavam.

> Persona: **Eliana [E] (contadora)** — auditoria. A timeline é o registro append-only do que foi feito com cada nota.
>
> **Âncora:** `CU-FISC-05`, `CU-FISC-12` e `CU-FISC-13` do
> [SDD §6](../../../../memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md). Os UC derivam do **CU**, nunca do `.tsx`.
>
> **Status:** ✅ provado por teste verde que cita o UC · 🧪 tem teste, **veredito pendente da lane** · ⬜ não verificado · ❌ quebrou.

## Força do veredito

| Teste | Lane | Bloqueia merge? |
|---|---|---|
| `EventosCockpitMultiTenantTest` | `PHP / Pest (NfeBrasil · MySQL)` | ✅ **sim** — required no [baseline](../../../../governance/required-checks-baseline.json) e na allowlist do workflow |
| `GatesPermissaoFiscalTest` (novo) | `Pest Fiscal` (**pula** em SQLite) + suíte noturna CT 100 | ❌ **não** — advisory |
| `fiscal-debitos-conhecidos.test.tsx` (novo) | `Fiscal Débitos Gate` (vitest/jsdom) | ❌ **não** — advisory ([ADR 0314](../../../../memory/decisions/0314-poda-gates-onda-2-lei-fusoes.md): declarar dívida é transparência, não Tier-0) |

## Rastreabilidade

| UC | O que defende | Prio | CU (SDD §6) | Teste que o cita | Status |
|---|---|---|---|---|---|
| UC-FEVT-01 | isolamento da timeline | `[must]` `[T0]` | CU-FISC-12 | `EventosCockpitMultiTenantTest` | 🧪 |
| UC-FEVT-02 | timeline é append-only | `[must]` `[reg]` | CU-FISC-05 | `EventosCockpitMultiTenantTest` | 🧪 |
| UC-FEVT-03 | os 7 tipos SEFAZ rotulados | `[must]` | CU-FISC-05 | `EventosCockpitMultiTenantTest` | 🧪 |
| UC-FEVT-04 | gate de acesso à timeline | `[must]` `[T0]` | CU-FISC-13 | `GatesPermissaoFiscalTest` | 🧪 |
| UC-FEVT-05 | o CSV não vaza outro business | `[must]` `[T0]` | CU-FISC-12 | `EventosCockpitMultiTenantTest` | 🧪 |
| UC-FEVT-06 | o CSV leva o recorte filtrado | `[must]` | CU-FISC-05 | `EventosCockpitMultiTenantTest` | 🧪 |
| UC-FEVT-07 | a janela do CSV é clampada | `[should]` | CU-FISC-05 | `EventosCockpitMultiTenantTest` | 🧪 |
| UC-FEVT-08 | a tela declara os débitos que ela mesma registra | `[should]` | **—** (ver nota) | `fiscal-debitos-conhecidos.test.tsx` | 🧪 |
| UC-FEVT-09 | a justificativa exibida é cortada em 200 caracteres | `[must]` | CU-FISC-05 | `EventosCockpitMultiTenantTest` | 🧪 |
| UC-FEVT-10 | filtro por categoria e por janela, 30 dias de padrão | `[must]` | CU-FISC-05 | `EventosCockpitMultiTenantTest` | 🧪 |
| UC-FEVT-11 | a nota de origem vem numa consulta só | `[should]` | CU-FISC-05 | `EventosCockpitMultiTenantTest` | 🧪 |
| UC-FEVT-12 | faixas inutilizadas na timeline, no chip e no CSV, só da própria empresa | `[must]` `[T0]` | CU-FISC-05 | `EventosCockpitMultiTenantTest` | 🧪 |

> **Por que o `UC-FEVT-08` tem `—` na coluna CU:** os CU do SDD §6 descrevem o que a tela **faz
> pelo usuário fiscal** (ler a timeline, exportar, manifestar). Este caso é de **transparência
> sobre a própria tela** — meta-comportamento que nenhum CU cobre, porque não existia quando o
> SDD foi escrito. Inventar um CU plausível aqui seria fabricar âncora, que é justamente o que
> este bloco de débitos existe para não fazer. O CU nasce se e quando [W] decidir que declarar
> dívida é requisito de produto.

---

## UC-FEVT-01 — A timeline nunca mostra evento de outro business `[must]` `[T0]`

**Dado** eventos do business ativo e de outro business
**Quando** a timeline carrega
**Então** só os do business ativo aparecem.

- **Regressão que defende:** vazamento cross-tenant Tier 0 ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)) na superfície mais sensível — a trilha de auditoria de quem cancelou e corrigiu o quê.
- **Teste:** `Modules/Fiscal/Tests/Feature/EventosCockpitMultiTenantTest.php` — `it('UC-FEVT-01 · NfeEvento HasBusinessScope esconde cross-tenant — listagem timeline scoped')`
- **Status:** 🧪 lane **required**; veredito pendente.

## UC-FEVT-02 — Evento registrado não se edita `[must]` `[reg]`

**Dado** um evento SEFAZ já registrado
**Quando** a timeline renderiza
**Então** nenhuma linha oferece edição — o registro é append-only, sem carimbo de atualização.

- **Âncora legal:** CONFAZ SINIEF 07/2005 Art. 14 + LGPD Art. 37 (registro de operações). Corrigir um evento é **emitir outro**, nunca reescrever o anterior.
- **Regressão que defende:** transformar auditoria em rascunho editável.
- **Teste:** `EventosCockpitMultiTenantTest` — `it('UC-FEVT-02 · NfeEvento é append-only (UPDATED_AT = null) — eventos não devem ser editados')`
- **Status:** 🧪 lane **required**; veredito pendente.

## UC-FEVT-03 — Os sete eventos SEFAZ chegam rotulados em português `[must]`

**Dado** eventos de carta de correção, cancelamento, contingência e as quatro manifestações do destinatário
**Quando** a contadora filtra por categoria
**Então** cada tipo é reconhecido, agrupado na categoria certa e exibido com rótulo legível.

- **Regressão que defende:** tipo novo (ou renomeado) cair no rótulo genérico e sumir do filtro — a contadora deixa de ver a categoria inteira sem nenhum erro aparecer.
- **Teste:** `EventosCockpitMultiTenantTest` — `it('UC-FEVT-03 · mapa de TIPOS cobre os 7 códigos SEFAZ canônicos esperados pelo cockpit')`
- **Status:** 🧪 lane **required**; veredito pendente.
- **Fronteira declarada (até 2026-12-02):** inutilização de faixa **não** é evento desta timeline — vive em registro próprio. Continua fora deste UC (que fala de `tpEvento`); desde 2026-12-03 aparece na tela pelo UC-FEVT-12, lida da tabela dela.

## UC-FEVT-04 — A timeline e o CSV exigem `fiscal.nfe.view` `[must]` `[T0]`

**Dado** um usuário sem `fiscal.nfe.view` e sem `superadmin` (com ou sem `fiscal.access`)
**Quando** abre `/fiscal/eventos` ou baixa `/fiscal/eventos/export`
**Então** recebe 403.

> **Mudou em 2026-11-05** (auditoria Fiscal, lote 1.3): até aqui o gate era `fiscal.access`. Todo evento desta timeline é de uma `NfeEmissao` e o CSV leva justificativa de cancelamento e texto de CC-e, então quem a tela de notas (`fiscal.nfe.view`) recusava lia as mesmas notas por aqui. A permissão passou a ser a da tela dona do dado.

- **Âncora de contrato:** `R-FISCAL-003` do [SPEC.md](../../../../memory/requisitos/Fiscal/SPEC.md) §3 + guard em `EventosController@index`.
- **Teste:** `Modules/Fiscal/Tests/Feature/BuscaEventosPermissaoTest.php` — UC-FEVT-04 · `it('timeline e CSV de eventos exigem fiscal.nfe.view: só fiscal.access recebe 403')` + o controle `it('controle: com fiscal.nfe.view a timeline e o CSV abrem')`. O caso sem permissão nenhuma segue em `GatesPermissaoFiscalTest.php` — `it('UC-FEVT-04 · GET /fiscal/eventos aborta 403 sem fiscal.access nem superadmin')`.
- **Status:** 🧪 teste nasce nesta corrida; veredito pendente.

## UC-FEVT-05 — O CSV exportado nunca traz evento de outro business `[must]` `[T0]`

**Dado** eventos do business ativo e de outro business no mesmo período
**Quando** a contadora exporta a timeline em CSV
**Então** o arquivo contém apenas os eventos do business ativo.

- **Regressão que defende:** o mesmo vazamento Tier 0 do UC-FEVT-01, por uma porta nova. Um export é pior que a tela: o arquivo sai do sistema, vai por e-mail ao contador e não deixa rastro de quem viu o quê. O filtro vem do global scope `HasBusinessScope` ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)), nunca de `where` manual no Controller.
- **Teste:** `Modules/Fiscal/Tests/Feature/EventosCockpitMultiTenantTest.php` — `it('UC-FEVT-05 · o CSV exportado nunca traz evento de outro business')`. Tem controle positivo: a linha do próprio tenant **está** no arquivo, senão o "não contém" passaria vácuo com um CSV vazio.
- **Status:** 🧪 lane **required**; veredito pendente.

## UC-FEVT-06 — O CSV leva o recorte que está filtrado, não a timeline inteira `[must]`

**Dado** eventos de tipos diferentes no período
**Quando** a contadora filtra por um tipo e exporta
**Então** o arquivo traz só aquele tipo — e o filtro oposto traz só o outro.

- **Regressão que defende:** export que ignora o filtro entrega um arquivo que não corresponde à tela, e a contadora concilia contra o recorte errado sem nenhum erro aparecer. O contrário — exportar só a página de 50 — é a mesma falha ao contrário: quem filtrou 90 dias espera levar os 90 dias.
- **Teste:** `EventosCockpitMultiTenantTest` — `it('UC-FEVT-06 · o CSV respeita o filtro de tipo ativo …')`. Assertiva dos dois lados (`cancel` e `cce`), o que prova que o recorte é **por tipo** e não "só o primeiro".
- **Status:** 🧪 lane **required**; veredito pendente.

## UC-FEVT-07 — A janela do CSV é clampada nas opções da tela `[should]`

**Dado** um pedido de export com período fora das opções oferecidas
**Quando** o arquivo é gerado
**Então** a janela cai no padrão de 30 dias.

- **Regressão que defende:** a tela oferece 7/30/90, mas o período chega por query string. Sem teto, `?dias=99999` vira varredura de tabela inteira num request síncrono — e o export, ao contrário da tela, não tem paginação para segurar.
- **Fronteira honesta:** o clamp vale **só para o export**. A `index()` segue com `max(1, dias)` sem teto, protegida pelo `paginate(50)` — mudar isso altera comportamento de tela viva e é decisão [W], fora do escopo desta onda.
- **Teste:** `EventosCockpitMultiTenantTest` — `it('UC-FEVT-07 · a janela do CSV é clampada …')`.
- **Status:** 🧪 lane **required**; veredito pendente.

---

## Divergência protótipo × produção — EPEC vs Inutilização (resolvida a favor do vivo)

O protótipo Cowork ([`fiscal-subpages.jsx:33`](../../../../prototipo-ui/cowork/Wagner/fiscal-subpages.jsx)) oferece um chip **"Inutilização (102)"** onde a tela viva tem **EPEC**. Medido nesta onda, o **vivo está certo** — e a razão é estrutural, não de preferência:

| Evidência | O que diz |
|---|---|
| `nfe_eventos.emissao_id` | FK **NOT NULL** para `nfe_emissoes` (migration `2026_05_06_002002`). Todo evento pertence a uma nota que **existe**. |
| Inutilização, por definição | É sobre faixa de numeração **nunca usada** — não há nota, logo não há `emissao_id` possível. Não cabe nesta tabela por construção. |
| `nfe_inutilizacoes` | Tabela própria (`modelo`/`serie`/`numero_de`/`numero_ate`/`cstat`), sem `emissao_id`. Tem Model, Controller e Service próprios. |
| `102` é **cStat**, não `tpEvento` | É o código de *retorno* que autoriza a inutilização — `NfeInutilizacaoService:142` faz literalmente `$status = $cstat === '102' ? 'autorizado' : 'rejeitado'`. Os chips desta tela filtram por `tipo` (tpEvento). Pôr `102` ao lado de `110110`/`110111` mistura duas dimensões: um chip "Inutilização" filtraria, em `nfe_eventos`, um valor que **nunca** existe ali — chip morto por construção. |
| Lei | A inutilização é serviço SEFAZ próprio (`nfeInutilizacaoNF`), ancorado em **CONFAZ Ajuste SINIEF 07/2005 Art. 14** (docblock de `NfeInutilizacaoService`) — a mesma lei que sustenta o append-only do UC-FEVT-02. |
| `110140` (EPEC) | `tpEvento` legítimo de NF-e, gravado em `nfe_eventos`. Permanece. |

> **Atualização 2026-12-03 (decisão [W]):** a tabela acima continua verdadeira e foi ela que
> definiu COMO a inutilização entrou: não pelo filtro de `tpEvento` (seria o chip morto descrito
> acima), e sim lendo `nfe_inutilizacoes` à parte e juntando as duas listas no servidor. Nenhum
> schema mudou. O chip "Inutilização (102)" foi acrescentado e o EPEC continua. Ver UC-FEVT-12.

**Nada foi trocado** (até 2026-12-02), e a decisão já era canon antes desta medição: o charter declara Non-Goal *"Inutilização (vive em NfeInutilizacao — Model separado, sub-página futura)"*, e o UC-FEVT-03 abaixo já registrava a fronteira. Esta seção acrescenta a **prova estrutural**, que faltava. Trocar o chip exigiria mudar o schema — decisão [W], não conserto de onda.

---

## UC-FEVT-08 — A tela declara os débitos que os casos.md dela já registram `[should]`

**Dado** que esta tela tem itens em `## UC-FEVT-09 — A justificativa exibida é cortada em 200 caracteres `[must]`

**Dado** um evento com justificativa longa
**Quando** a linha aparece na timeline
**Então** só os primeiros 200 caracteres vêm na tela; o resto não sai do servidor.

- **Por que existe:** anti-hook do charter. O motivo devolvido pela SEFAZ pode trazer dado pessoal do XML. O CSV já corta igual (`mapLinhaCsv`).
- **Teste:** `EventosCockpitMultiTenantTest` — `it('UC-FEVT-09 · a justificativa exibida é cortada em 200 caracteres')`.
- **Status:** 🧪 veredito da lane.

## UC-FEVT-10 — Filtro por categoria e por janela, com 30 dias de padrão `[must]`

**Dado** um cancelamento de hoje, um de 40 dias atrás e uma carta de correção de hoje
**Quando** filtro por janela e por categoria
**Então** 30 dias traz os dois de hoje e não o antigo; 90 dias traz o antigo; "cancelamento" não traz a carta de correção e vice-versa; sem filtro, a tela abre em 30 dias.

- **Teste:** `EventosCockpitMultiTenantTest` — `it('UC-FEVT-10 · filtro por categoria e por janela …')`.
- **Status:** 🧪 veredito da lane.

## UC-FEVT-11 — A nota de origem vem numa consulta só `[should]`

**Dado** três eventos de notas diferentes
**Quando** a timeline carrega
**Então** cada linha traz a sua nota, e as notas vêm numa única consulta a `nfe_emissoes`, não uma por evento.

- **Por que existe:** o charter limita a um relacionamento carregado. Tirar o `with(['emissao…'])` faria a página de 50 linhas disparar 50 consultas.
- **Teste:** `EventosCockpitMultiTenantTest` — `it('UC-FEVT-11 · a nota de origem vem junto numa consulta só …')`.
- **Status:** 🧪 veredito da lane.

---

## Backlog de casos` abaixo
**Quando** o superadmin abre `/fiscal/eventos`
**Então** ela lê, no rodapé, "Débitos conhecidos desta tela" com um item por bullet `[BACKLOG]` —
e cada item carrega a âncora (`Arquivo.casos.md:linha`) de onde saiu.

- **O que defende:** que a lista seja **derivada**, não escrita. O protótipo Cowork
  ([`fiscal-subpages.jsx:9-25`](../../../../prototipo-ui/cowork/Wagner/fiscal-subpages.jsx)) desenha este
  bloco a partir de uma constante à mão (`FX_DEBITOS`), e ela **já mente**: afirma *"Gate
  fiscal.nfe.view sem teste — nenhum teste o exercita"*, frase que ficou falsa em 2026-09-01,
  quando [`Nfe.casos.md:298`](Nfe.casos.md) foi corrigido e o bullet **tachado**. Copiar aquela
  constante publicaria a mentira em produção. Aqui a fonte é o próprio `.casos.md`, via
  [`scripts/governance/fiscal-debitos-derive.mjs`](../../../../scripts/governance/fiscal-debitos-derive.mjs)
  — pagar a dívida e tachar o bullet **remove o item da tela no mesmo commit**.
- **Quem vê (2026-12-25):** só o superadmin. O texto é interno, de quem faz o sistema; empresa
  cliente e usuário em acesso de suporte não veem este quadro nem o de decisão pendente.
- **Estado vazio:** nó **ausente** — tela sem débito não desenha contêiner nem mensagem, o mesmo
  contrato que a fila de alertas do cockpit já segue.
- **Mordida provada** (4 mutações, restore byte-idêntico): remover o render do `FxShell` → 4
  vermelhos; parar de excluir bullet tachado → o `fiscal.nfe.view` reaparece, 1 vermelho; derivar
  o rótulo do tom → `source-grep` vira "sem teste", 1 vermelho; trocar o nó ausente por contêiner
  vazio → 1 vermelho.
- **Fronteira honesta:** o teste mede o **DOM** (títulos, tons, âncoras, ausência). A borda tonal
  e a leitura em 1280px no tema escuro são olho humano no smoke (R1).
- **Forma (2026-11-23):** o item passou de `Alert` + `Badge` para o `.fx-debito` do protótipo
  (`fiscal-page.css` L216-223), medido produção × protótipo no escuro. O rótulo do marcador
  (`sem teste`, `source-grep`) não aparece na tela, porque o protótipo não o mostra; segue no
  atributo `data-rotulo`, que é o que o teste lê.
- **Teste:** `tests/js/fiscal-debitos-conhecidos.test.tsx` — 6 casos citando `UC-FEVT-08`;
  `GatesPermissaoFiscalTest` prova que o servidor não dá a marca ao administrador da empresa.
- **Status:** 🧪 lane **advisory**; veredito pendente.

## UC-FEVT-12 — Faixas inutilizadas aparecem na timeline, só as da própria empresa `[must]` `[T0]`

**Dado** uma faixa de números inutilizada pela empresa ativa e outra de outra empresa, no período
**Quando** a contadora abre a aba Eventos em "Todos" ou no chip "Inutilização (102)", ou exporta o CSV
**Então** vê a faixa da própria empresa (modelo, série, números, justificativa e cStat 102), nunca a da outra; o chip conta só as dela e os filtros por tipo de evento não trazem faixa.

- **Âncora de contrato:** decisão [W] 2026-12-03 (chip do protótipo `fiscal-subpages.jsx:33`); a prova estrutural de por que a faixa não é `NfeEvento` está na seção "Divergência protótipo × produção" acima.
- **Regressão que defende:** vazamento Tier 0 por uma segunda tabela (cada lado da união passa pelo global scope do próprio Model, [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)); e o chip que conta zero para sempre por filtrar `tpEvento` 102.
- **Teste:** `EventosCockpitMultiTenantTest` — `it('UC-FEVT-12 · a faixa inutilizada aparece na timeline e no chip Inutilização, só da própria empresa')` e `it('UC-FEVT-12 · o CSV leva a faixa inutilizada da própria empresa e nunca a da vizinha')`. Têm controle de existência da faixa vizinha.
- **Status:** 🧪 lane **required**; veredito pendente.

---

## Backlog de casos (sem id — viram UC quando ganharem contrato + teste)

- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FEVT-09] ~~A justificativa exibida é truncada, para não vazar PII do XML~~ — Dado um evento com justificativa longa · Quando a linha renderiza · Então só um trecho inicial aparece. _Anti-hook do charter (o texto do motivo da SEFAZ pode conter dado pessoal); o corte existe no Controller, sem teste._
- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FEVT-10] ~~Filtro por categoria e por janela de tempo~~ — 7, 30 ou 90 dias, com 30 como padrão. _Existe no Controller; sem teste do resultado._
- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FEVT-11] ~~A nota de origem vem junto sem multiplicar consultas~~ — o charter limita a **um** relacionamento carregado; nenhum teste guarda esse limite.
- [~~BACKLOG~~ · tirado da lista em 2026-11-23: é apontador, não dívida] ~~As ações que GERAM evento~~ (cancelamento, carta de correção, inutilização, retransmissão, manifestação) têm contrato em [`Nfe.casos.md`](Nfe.casos.md) (`UC-FNFE-04..07`) e [`Dfe.casos.md`](Dfe.casos.md) (`UC-FDFE-03/04`) — o dispatch vive lá, esta tela só **lê** o resultado. Não se duplica UC entre telas irmãs.

## Como rodar a suíte

1. **Lane required:** `PHP / Pest (NfeBrasil · MySQL)` roda `EventosCockpitMultiTenantTest` em todo PR que toque `Modules/Fiscal/Tests/**`.
2. **Advisory + noturna:** `Pest Fiscal` (SQLite, pula) e a suíte noturna CT 100 (MySQL, roda).
3. ⛔ **Nunca local** ([ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

## Trilha do tempo

- 2026-07-03 · [CC] stub criado no Passo 3 do programa de ondas — **0 UC**.
- 2026-07-27 · [CC] `sdd-from-source` (Onda 1 / S2): **4 UC** derivados do §6 do SDD. Os 8 itens de backlog que citavam ações de mutação foram **movidos** para as telas donas (`Nfe`/`Dfe`) em vez de duplicados — UC não se repete entre telas irmãs.
- 2026-09-04 · [C] Onda 5 Cowork (débitos declarados): **+1 UC** (`UC-FEVT-08`). O bloco é montado
  uma vez no `FxShell` e resolvido por `route`, como no protótipo — as sete telas o herdam, e esta
  é a dona do contrato por ser uma das duas onde o protótipo o desenha. **Nenhum bullet de
  `## Backlog` virou UC**: eles continuam sendo a FONTE do bloco, e promovê-los mudaria o
  denominador que o gerador lê.
- 2026-12-03 · [C] **+1 UC** (`UC-FEVT-12`): faixas inutilizadas entram na timeline, no chip "Inutilização (102)" e no CSV, por decisão [W]. A fronteira declarada até 2026-12-02 fica registrada nos UC-FEVT-03 e na seção de divergência.
- 2026-09-03 · [CC] Onda 7 (export CSV): **+3 UC** (05 cross-tenant do arquivo · 06 recorte filtrado · 07 clamp da janela). Os testes foram escritos **dentro do `EventosCockpitMultiTenantTest`**, não num arquivo novo: a allowlist da lane required lista os testes um a um, e arquivo novo nasceria sem execução. Registrada também a **divergência EPEC × Inutilização** do protótipo, resolvida a favor do vivo com prova estrutural (FK `emissao_id` NOT NULL) — nada trocado na tela.
