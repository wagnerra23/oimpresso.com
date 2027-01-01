---
id: resources-js-pages-fiscal-nfe-casos
casos: Notas NF-e / NFC-e · /fiscal/nfe
irmaos: Nfe.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2027-01-01"
---

> **Revalidação `last_run` 2027-01-01: filtros e tabela (UC-FNFE-155 a 160):** o UC-FNFE-10 segue verde: o atalho só deixa de agir dentro de
> um controle de filtro. O UC-FNFE-90 segue verde: o chip passa a limpar também o cliente. O UC-FNFE-92 segue verde: a regra do cliente virou
> `ClienteDaNota`, a mesma para esta lista e para o Painel.

> **Revalidação `last_run` 2026-12-25: código da cidade na nota (UC-FNFE-141 a 143):** muda só o servidor; a prévia ganha um aviso.

> **Revalidação `last_run` 2026-12-25: venda do Simples para outro estado (UC-FNFE-136 e 137):** muda só o servidor; a tela é a mesma.

> **Revalidação `last_run` 2026-12-24 — Nota sem venda (UC-FNFE-111 a 120):** botão novo, visível só com a função ligada. A decisão de
> 2026-12-03 (nota de venda só pela venda) continua: aqui só entra operação que não tem venda.

> **Revalidação `last_run` 2026-12-24 — Prazo de cancelar do estado (UC-FNFE-02 e 89) e impresso (UC-FNFE-103 e 104):**
> na tela mudou só o rótulo, de "Janela 24h aberta" para "Dá para cancelar". O PDF da NFC-e passa a sair no cupom.

> **Revalidação `last_run` 2026-12-23 — nota de teste fora do pacote do contador (UC-FNFE-98):** o pacote levava
> toda nota autorizada ou cancelada do mês, inclusive as de homologação. O UC-FNFE-37 e o UC-FNFE-94 seguem verdes:
> as notas de produção entram como antes; a gaveta ganha uma linha de aviso na pré-checagem.

> **Revalidação `last_run` 2026-12-23 — Cobrança sem título importado (UC-FNFE-97):** no smoke de produção, 2 das
> 4 notas com cobrança mostravam o título de outro cliente, importado do sistema antigo. A consulta passa a
> ignorar título importado. Os outros casos seguem verdes: só muda quais títulos entram.

> **Revalidação `last_run` 2026-12-23 — Cobrança na gaveta (UC-FNFE-97):** a gaveta ganha a seção
> "Cobrança" do protótipo, entre Itens e Eventos SEFAZ, lida no Financeiro pelo mesmo contrato da folha da OS.
> O UC-FNFE-88 segue verde: as outras seções e a busca única do detalhe não mudam.

> **Revalidação `last_run` 2026-12-22 — "Substituída" e o total do topo (UC-FNFE-03):** no smoke de produção, 12
> notas saíam como "Inutilizada" sem nenhuma inutilização registrada na SEFAZ: eram notas recusadas que a
> retransmissão trocou por outra. Agora saem como "Substituída", com o aviso. O topo dizia "21 no mês", mas o
> número conta todas as notas da empresa.

> **Revalidação `last_run` 2026-12-21 — cancelada e inutilizada mostram a própria situação (UC-FNFE-03):** no
> smoke de produção, 9 notas já inutilizadas saíam em vermelho, com a recusa antiga e a etiqueta "ação": o topo
> dizia 8 e a lista marcava 17. "Ação" e motivo agora seguem a situação, o mesmo conjunto que o servidor conta.
> O UC-FNFE-95 segue verde: "Abrir a venda" passa a abrir direto na aba Fiscal.

> **Revalidação `last_run` 2026-12-21 — "Jana sugere" cobre 709, 716 e 781 (UC-FNFE-95):** no smoke de
> produção, 7 das 8 notas recusadas não tinham sugestão. Entram os três códigos delas, e "Retransmitir"
> deixa de aparecer na nota sem venda ligada, que o servidor sempre recusou.

> **Revalidação `last_run` 2026-12-18 — "Jana sugere" pela tabela oficial da SEFAZ (UC-FNFE-95):** o
> quadro da gaveta perdeu o mapa escrito à mão (220, 691 e 778 contradiziam o selo logo acima) e os botões
> desligados. O UC-FNFE-88 segue verde: as seções de detalhe são as mesmas, agora com uma busca só,
> repartida com o quadro. O UC-FNFE-03 (selo e motivo) segue verde: o quadro vem depois do motivo.

> **Revalidação `last_run` 2026-12-17 — busca por cliente e CNPJ (UC-FNFE-92):** a lista passa a ler o
> cliente da venda ligada à nota, e a busca acha por ele. O UC-FNFE-66 segue verde: número e motivo
> continuam achando a nota, e a vizinha continua fora.

> **Revalidação `last_run` 2026-12-18 — clicar no cliente filtra (UC-FNFE-93):** o nome do cliente na linha
> virou o botão "Filtrar por <nome>" do protótipo. O UC-FNFE-12 segue verde: o nome continua na célula,
> agora dentro do botão (o seletor do teste passou de `td.cli > b` para `td.cli b`).
> **Revalidação `last_run` 2026-12-17 — filtros da lista na forma do protótipo (UC-FNFE-89 e 90):** os
> chips viraram as visões salvas do protótipo e "Autorizadas" foi para a caixa de situação. O UC-FNFE-66
> segue o mesmo no aceite (o filtro do servidor não mudou), só troca "chips" por "situação". "Dá para cancelar"
> passou a filtrar a lista de verdade (UC-FNFE-89); antes só o contador respeitava a janela.

> **Revalidação `last_run` 2026-12-17 — gaveta ganha Itens, Eventos SEFAZ e Auditoria (UC-FNFE-88):**
> as seções entram depois de "Destinatário e operação" e só aparecem com registro. Os UC que leem a
> gaveta (UC-FNFE-03 selo e motivo, UC-FNFE-51 cancelar) seguem verdes: nenhum cita o fim da gaveta.

> **Revalidação `last_run` 2026-12-18 — botões "Eventos" e "Enviar p/ contabilidade" no topo (UC-FNFE-94):**
> os dois entram antes de "Inutilizar faixa", na ordem do protótipo. O atalho J/K/Enter da lista passa a
> ignorar tecla dentro de gaveta ou modal (antes, Enter num botão da gaveta abria a nota do cursor); os UC
> de teclado (UC-FNFE-10/11/12) seguem verdes.

> **Revalidação `last_run` 2026-12-17 — paginação da lista (UC-FNFE-91):** o rodapé "N–M de T · por
> página · Anterior · página/total · Próxima" do protótipo entra depois da tabela. Os UC da lista seguem
> verdes: o UC-FNFE-66 confere as 50 linhas do padrão, e o padrão continua 50.

> **Revalidação `last_run` 2026-12-03 — saiu o botão "Emitir" do topo:** NF-e e NFC-e são emitidas só
> pelas vendas (decisão do dono, a mesma da NFS-e). O botão estava desabilitado e nenhum UC o cita;
> "Inutilizar faixa" e os demais UC seguem os mesmos.

> **Revalidação `last_run` 2026-12-02 — caixa "Todos os tipos" com a largura do conteúdo (#11768):** só
> a classe `fx-select` entrou no `SelectTrigger`; nenhum UC cita largura ou classe da caixa de tipo, e o
> UC-FNFE-66 (filtro por tipo) segue o mesmo, porque o valor e as opções não mudaram.

> **Revalidação `last_run` 2026-12-02 — o que foi conferido (linha clicada e lupa da busca, #11770):**
> o cursor J/K segue marcado por `.fx-row-focus` (agora contorno único no `<tr>`, sem fundo), a nota
> aberta ganha `.sel` (fundo `--fis-soft`) e o ícone da busca virou a lupa `Search`. O UC-FNFE-10 lê a
> classe `.fx-row-focus`, não a cor, e continua verde na lane "Fiscal · teclado na lista de notas";
> nenhum outro UC cita contorno, fundo de linha ou ícone da busca. As 4 lanes vitest do Fiscal ficaram
> verdes neste PR.

# Casos de Uso & Aceite — Notas NF-e / NFC-e

> **Revalidação `last_run` 2026-09-03 — o que foi conferido (Onda 2 Fiscal, teclado na lista):**
> a `<tr>` da lista ganhou `tabIndex`, `aria-label`, `onFocus` e `onKeyDown` (Enter/Space), e o
> `fiscal-cockpit.css` ganhou o anel `:focus-visible` no mesmo token `--fis` que o `.fx-row-focus`
> já usava. **Um UC novo: `UC-FNFE-10`** — e ele é o primeiro desta tela a provar comportamento de
> **UI**, não de backend. Os 8 anteriores seguem intactos: conferi que nenhum deles toca a tabela,
> o foco ou o teclado, logo nenhum aceite mudou. O que **mudou de fato** é o §Backlog: o item
> "atalhos J/K + Enter … sem cobertura Feature nem E2E", aberto desde 2026-07-03, deixa de ser
> integralmente descoberto — a metade de teclado agora tem teste que morde, e o restante dele
> (mapa "Jana sugere", pílula temporal) segue declarado.
> **O que esta revalidação NÃO cobre:** os 8 UC de backend não foram re-executados (Pest = CT 100),
> e o `UC-FNFE-01` continua skipando por falta de `nfe_emissoes` na lane — inalterado por esta onda.

> **Revalidação `last_run` 2026-09-02 — o que foi conferido (conflito semântico do merge):**
> o `update-branch` do #6530 trouxe do `main` a versão do `.tsx` que declarava `chipProps`/
> `chipCount` LOCALMENTE (a que o #6517 mergeou), enquanto esta branch já importava as duas do
> `_lib/chip-filtro`. O git juntou os dois lados **sem marcador de conflito** — o defeito só
> apareceu no `TS2440` (import conflita com declaração local), 2 ocorrências. Removi as cópias
> locais e o import órfão de `cn`, mantendo o dono único no `_lib`.
> **Zero mudança de comportamento:** as funções removidas eram byte-a-byte o que o `_lib` já
> exporta, e nenhum UC toca o `.tsx` — os 8 assertam backend. Nenhum UC criado, alterado ou
> removido. **Nenhum teste re-executado** (Pest = CT 100).

> **Revalidação `last_run` 2026-09-01 — o que foi conferido (Onda 1 Fiscal, troca de primitivas):**
> `fx-btn`/`fx-chip`/`fx-search`/`fx-filters` saíram para as primitivas `Button`/`Input`/`Inline` do
> DS. É **camada de apresentação**; os 8 UC assertam backend e nenhum toca o `.tsx`. Dois pontos onde
> a troca *poderia* ter mexido em comportamento foram checados **no código, não presumidos**:
> **(a)** o handler J/K ignora teclas quando `target.tagName === 'INPUT'` — o `<Input>` do DS
> renderiza um `<input>` real, então a guarda continua valendo e a navegação não dispara ao digitar;
> **(b)** o bloco `useEffect` do J/K está **intacto** no diff (0 linhas `+/-` casando
> `tagName`/`addEventListener`). A âncora `data-contract="fiscal-nfe-filters"` sobreviveu à troca do
> `<div>` pelo `<Inline>` (que faz spread de `...props`), provado pelo `contrato-de-tela`: limpo
> `rc=0`, copy mutada `rc=1`. **Nenhum teste foi re-executado** (Pest = CT 100).
> _O que esta revalidação NÃO cobre: o §Backlog segue igual — o gate `fiscal.nfe.view` continua sem
> teste e o `UC-FNFE-01` continua skipando. A onda não os toca e não os conserta._

> **Revalidação `last_run` 2026-09-01 — o que foi conferido (Onda 1 Fiscal, flip do token `--fis`):**
> este PR muda a tela em **um único ponto**: o comentário de cabeçalho do `.tsx`, que afirmava
> `var(--fis) rosa fiscal` e virou falso quando o token passou a `oklch(0.55 0.15 295)`. A mudança de
> comportamento é **zero** — o CSS é o único consumidor funcional de `var(--fis)` (medido: 38 usos no
> `.css`, 0 no `.tsx`). Conferi os 8 UC deste arquivo um a um: **todos assertam comportamento de
> backend** (`HasBusinessScope`, `isCancelavel`, mapa `sefazCodes`, validações do `AcoesController`,
> superfície de métodos/rota/Services) — **nenhum depende de cor, token ou do `.tsx`**, logo nenhum
> aceite mudou. **Nenhum teste foi re-executado** (Pest = CT 100); os vereditos seguem como estavam.
> _Este bump vai no MESMO commit do `.tsx` de propósito: o G-6 isenta por SHA igual, que é a forma
> que sobrevive ao squash-merge reescrever a data (o caminho por data cai de novo no dia seguinte)._

> **Revalidação `last_run` 2026-08-28 — o que foi conferido:** este PR muda a tela em **um único ponto**: o atributo `data-contract="fiscal-nfe-filters"` no wrapper, âncora do mapa [`fiscal-nfe.map.json`](../../../../memory/requisitos/Fiscal/fiscal-nfe.map.json). Conferi o diff do `.tsx` contra a lista de UC deste arquivo — **nenhum UC depende de atributo de DOM**, logo nenhum aceite mudou. **Nenhum teste foi re-executado** nesta revalidação (Pest = CT 100); os vereditos seguem como estavam.

> Persona: **Eliana (contadora)** + operador fiscal. Cockpit Fiscal (agregador thin sobre NfeBrasil).
> Âncora de contrato: SPEC `US-FISCAL-001` (lista) + `US-FISCAL-012` (cancelar/DF-e) +
> `US-FISCAL-013` (CC-e/inutilizar) + `US-FISCAL-014` (retransmitir) + `Nfe.charter.md`.
> Leis citadas: cancelamento e CC-e pelo **Ajuste SINIEF 07/2005** (janela legal; CC-e com texto de
> 15 a 1000 caracteres e até 20 sequências por NF-e); janela de 24h para NFC-e (modelo 65) e 168h
> para NF-e (modelo 55).
>
> **Status:** ✅ passa (UC-id com veredito `pass` no manifesto) · 🧪 UC citado por teste, veredito
> ainda não capturado no manifesto · ⬜ não verificado · ❌ quebrou.

## O que mudou aqui em 2026-07-27 (e por quê)

A versão anterior deste arquivo dizia que o débito era "**rastreabilidade, não ausência de teste**",
apoiada em "17 casos reais". A medição desmontou as duas metades:

| Afirmação anterior | O que a medição mostrou |
|---|---|
| "17 casos reais defendem o comportamento" | **13 dos 18** casos do `AcoesControllerTest` eram **tautológicos** — montavam um `validator([...], [...])` LOCAL com as regras reescritas à mão, ou assertavam um array literal declarado na linha acima. Não tocavam o `AcoesController`: trocar `min:15` por `min:5` **não os derrubava**. _(11 removidos em 2026-07-28 por decisão [W]; 2 ficaram por ancorarem UCs da tela `Fiscal/Dfe` — ver §Trilha do tempo.)_ |
| "o comportamento de leitura já é defendido" | O caso `isCancelavel` declarava um `$isCancelavel = function (...)` que **re-implementava a fórmula do Controller** e testava esse clone. |
| "os de validação/whitelist rodam sempre" | **Falso.** Medido: `NfeCockpitMultiTenantTest` + `AcoesControllerTest` = **21 skipped, 0 passed** no CT 100 — um `beforeEach` de arquivo skipava tudo quando faltava `nfe_emissoes`, inclusive os casos que nunca consultam banco. |

**O que foi feito:** as regras ganharam um contrato REAL em `AcoesContratoTest` (invoca os métodos do
Controller), o guard de banco desceu para os casos que de fato precisam dele, e o caso-espelho do
`isCancelavel` foi removido em favor do que invoca o método real. Resultado medido no mesmo dia:
**33 passed / 1 skipped** (o único que segue skipando é o que realmente precisa de `nfe_emissoes`).

## Recibo (medido 2026-07-27 — re-rode, não edite os números)

```
tailscale ssh root@ct100-mcp "docker exec -e DB_CONNECTION=mysql oimpresso-staging \
  php artisan test Modules/Fiscal/Tests/Feature/AcoesContratoTest.php \
    Modules/Fiscal/Tests/Feature/AcoesControllerTest.php \
    Modules/Fiscal/Tests/Feature/NfeCockpitMultiTenantTest.php"
```

| Momento | Resultado |
|---|---|
| Antes | **21 skipped · 0 passed** |
| Depois | **33 passed · 1 skipped** (109 asserções) |
| Mordida provada (contrafactual) | afrouxar `min:15` → `min:5` no `AcoesController::cancelarNfe` deixa `UC-FNFE-04` **vermelho** (1 failed / 13 passed); Controller restaurado sem drift |

**Limite honesto:** o caso Tier 0 de isolamento (`UC-FNFE-01`) precisa de `nfe_emissoes` e **não
executa em nenhuma lane disponível hoje** — a lane de CI é SQLite in-memory e o staging do CT 100
não tem as migrations do NfeBrasil. É lacuna de ambiente, não defeito do teste.

## Rastreabilidade

| UC | O que defende | Prio | CU (SDD §6) | Teste que o cita | Status |
|---|---|---|---|---|---|
| UC-FNFE-01 | a contagem não vaza outro business | `[must]` `[T0]` | CU-FISC-12 | `NfeCockpitMultiTenantTest` | 🧪 |
| UC-FNFE-02 | prazo de cancelar do estado e do modelo | `[must]` `[reg]` | CU-FISC-03 | `AcoesContratoTest` | 🧪 |
| UC-FNFE-03 | o código SEFAZ vira status legível — e nunca "Status" nu | `[must]` | CU-FISC-02 | `NfeCockpitMultiTenantTest` (5) · `fiscal-nfe-sefaz-pilula.test.tsx` (13) | 🧪 |
| UC-FNFE-04 | cancelar exige motivo de 15 a 255 chars | `[must]` | CU-FISC-08 | `AcoesContratoTest` | 🧪 |
| UC-FNFE-05 | CC-e: texto 15–1000, sequência 1–20 | `[must]` | CU-FISC-09 | `AcoesContratoTest` | 🧪 |
| UC-FNFE-06 | inutilização valida modelo, faixa e justificativa | `[must]` | CU-FISC-10 | `AcoesContratoTest` | 🧪 |
| UC-FNFE-07 | manifestação: 4 ações, justificativa condicional | `[must]` | CU-FISC-07 | `AcoesContratoTest` | 🧪 |
| UC-FNFE-08 | ⚠️ **id sobrecarregado** — (a) a superfície das ações existe · (b) o gate `fiscal.nfe.view` devolve 403 | `[must]` `[T0]` | CU-FISC-13 (só o gate) · ver nota | `AcoesControllerTest` (5) · `GatesPermissaoFiscalTest` (2) | 🧪 |
| UC-FNFE-09 | retransmitir preserva a nota antiga (nunca deleta) | `[must]` `[reg]` | CU-FISC-11 | `AcoesContratoTest` | 🧪 |
| UC-FNFE-10 | a lista é operável só pelo teclado (linha focável, não botão) | `[must]` | **—** (ver nota) | `fiscal-nfe-teclado.test.tsx` | 🧪 |
| UC-FNFE-11 | nenhum ícone decorativo chega ao leitor de tela | `[must]` | **—** (mesma nota) | `fiscal-nfe-teclado.test.tsx` | 🧪 |
| UC-FNFE-12 | a lista não promete o que não tem (separador solto · tecla sem handler) | `[should]` | **—** (mesma nota) | `fiscal-nfe-teclado.test.tsx` (5) | 🧪 |
| UC-FNFE-14 | a densidade escolhida acompanha a navegação entre as telas de notas | `[should]` | **—** (mesma nota) | `fiscal-densidade.test.tsx` | 🧪 |
| UC-FNFE-15 | nota em contingência (tpEmis 4/9) sai com `dhCont` + `xJust` da ativação | `[must]` | **—** (US-NFE-070) | `ContingenciaAgendamentoTest` | 🧪 |
| UC-FNFE-16 | nota normal (tpEmis 1) não leva `dhCont`/`xJust` | `[must]` `[reg]` | **—** (US-NFE-070) | `ContingenciaAgendamentoTest` | 🧪 |
| UC-FNFE-17 | o agendamento só retransmite quem tem nota pendente e SEFAZ no ar | `[must]` | **—** (US-NFE-070) | `ContingenciaAgendamentoTest` | 🧪 |
| UC-FNFE-18 | o job de um business nunca transmite nota de outro | `[must]` `[T0]` | **—** (US-NFE-070) | `ContingenciaAgendamentoTest` | 🧪 |
| UC-FNFE-19 | SVC-AN/SVC-RS: a NF-e sai com tpEmis 6/7 e vai na hora para a SEFAZ Virtual da UF | `[must]` `[fiscal]` | **—** (US-NFE-071) | `ContingenciaModoTest` (7) | 🧪 |
| UC-FNFE-20 | EPEC: o evento 110140 é registrado no Ambiente Nacional e a nota fica guardada | `[must]` `[fiscal]` | **—** (US-NFE-071) | `ContingenciaModoTest` (2) | 🧪 |
| UC-FNFE-30 | EPEC recusado ou AN fora: a nota não se perde e o motivo diz que o DANFE ainda não vale | `[must]` | **—** (US-NFE-071) | `ContingenciaModoTest` (2) | 🧪 |
| UC-FNFE-31 | o EPEC de uma empresa grava evento só nela | `[must]` `[T0]` | **—** (US-NFE-071) | `ContingenciaModoTest` | 🧪 |
| UC-FNFE-21 | fatura paga emite a NF-e sem ninguém clicar (UC-FLX-26) | `[must]` `[fiscal]` | CU-RB-09 itens 1-2 (SDD RecurringBilling) | `EmitirNFeAoReceberPagamentoTest` (4) | 🧪 |
| UC-FNFE-22 | com a chave desligada (o padrão) ou fatura não encontrada, nenhuma nota sai (UC-FLX-26) | `[must]` `[fiscal]` | CU-RB-09 item 2 | `EmitirNFeAoReceberPagamentoTest` (2) | 🧪 |
| UC-FNFE-82 | na recorrência, a nota da fatura paga sai só se o plano estiver marcado com nota (NF-e) | `[must]` `[fiscal]` `[T0]` | US-FIN-091 CU-BJ-13 · decisão [W] 2026-12-11 | `RecorrenciaNotaDoPlanoTest` (5) | 🧪 |
| UC-FNFE-83 | a NF-e da venda vai ao cliente da venda com DANFE, XML e os boletos em aberto anexados | `[must]` `[fiscal]` `[T0]` | US-FIN-091 CU-BJ-02/05/11/12 · decisões [W] 2026-12-11 | `NotaDaVendaLevaBoletoTest` (5) | 🧪 |
| UC-FNFE-84 | o número da carta de correção vem do servidor; a 2ª carta da mesma nota passa | `[must]` `[fiscal]` | CU-FISC-04 · auditoria 2026-12-11 A1 | `OndaETelasFiscaisTest` (2) · `AcoesControllerTest` · `fiscal-cockpit-acoes-nota.test.tsx` | 🧪 |
| UC-FNFE-85 | "Rejeitadas" inclui a nota que nem chegou à SEFAZ; "Processando" a que está enviando | `[must]` `[fiscal]` `[T0]` | CU-FISC-02 · onda E | `OndaETelasFiscaisTest` | 🧪 |
| UC-FNFE-86 | `/fiscal/nfe?nota={id}` abre a gaveta daquela nota, só se for da empresa | `[must]` `[T0]` | onda E (destino do cartão "nota rejeitada") | `OndaETelasFiscaisTest` (2) · `fiscal-onda-e-telas.test.tsx` | 🧪 |
| UC-FNFE-87 | inutilizar números pede conferência da faixa e um "entendi" antes de enviar | `[must]` `[fiscal]` | CU-FISC-06 · auditoria 2026-12-11 A3 | `fiscal-onda-e-telas.test.tsx` | 🧪 |
| UC-FNFE-92 | a busca acha a nota pelo cliente (nome, razão social, CPF/CNPJ) e a lista mostra quem é, só da empresa | `[must]` `[T0]` | protótipo `FxNotasPage` · comparação 2026-12-17 | `NfeBuscaClienteTest` (2) | 🧪 |
| UC-FNFE-93 | clicar no nome do cliente filtra a lista por ele, exato, só da empresa; o × limpa | `[must]` `[T0]` | protótipo `FxNotasTable` (`onCliente`) · comparação 2026-12-17 | `NfeBuscaClienteTest` (1) · `fiscal-nfe-cliente.test.tsx` (4) | 🧪 |
| UC-FNFE-89 | "Dá para cancelar" lista só as autorizadas no prazo de cancelamento, e o contador bate | `[must]` `[reg]` `[T0]` | CU-FISC-03 · comparação 2026-12-17 | `NfeCockpitMultiTenantTest` | 🧪 |
| UC-FNFE-90 | os filtros da lista são as visões salvas do protótipo, com "Filtro manual" | `[must]` | protótipo `FX_SAVED_VIEWS` · comparação 2026-11-30 D7 | `fiscal-nfe-visoes.test.tsx` (5) | 🧪 |
| UC-FNFE-95 | nota recusada: "Jana sugere" segue a tabela oficial da SEFAZ, só com botões que fazem algo; denegada pelo cliente traz o aviso pronto | `[must]` `[fiscal]` `[T0]` | protótipo `SefazActionCard` · tabela de códigos SEFAZ · pedido 2026-12-18 | `NotaDetalheGavetaTest` (1) · `fiscal-nfe-jana-sugere.test.tsx` (10) | 🧪 |
| UC-FNFE-88 | a gaveta mostra Itens, Eventos SEFAZ e Auditoria da nota, só da empresa | `[must]` `[T0]` | protótipo `FxNotaDrawer` · comparação 2026-12-17 | `NotaDetalheGavetaTest` (2) · `fiscal-nfe-drawer-detalhe.test.tsx` | 🧪 |
| UC-FNFE-91 | a lista pagina: Anterior/Próxima e 8, 25 ou 50 por página, só da empresa | `[must]` `[T0]` | protótipo `FxNotasPage` · comparação 2026-12-17 | `NfePaginacaoTest` (2) · `fiscal-nfe-paginacao.test.tsx` (5) | 🧪 |
| UC-FNFE-97 | a gaveta mostra a cobrança da venda no Financeiro (título, vencimento, situação e valor), só da empresa; sem contas a receber, só que ela existe | `[must]` `[T0]` | protótipo `FxNotaDrawer` · comparação 2026-12-17 | `NotaDetalheGavetaTest` (1) · `fiscal-nfe-drawer-detalhe.test.tsx` (4) | 🧪 |
| UC-FNFE-98 | nota de teste (homologação) não entra no pacote do contador; a gaveta diz quantas ficaram fora | `[must]` `[T0]` | nota de homologação não tem valor fiscal (GLOSSARY do NfeBrasil) · US-NFE-073 | `EnviarXmlContadorTest` (3) · `ContabilidadeEnvioTest` (1) · `fiscal-nfe-contabil.test.tsx` (1) | 🧪 |
| UC-FNFE-123 | A nota diz como a venda foi paga: dinheiro com troco, cartão, Pix, boleto e o que ficou a prazo | `[must]` `[fiscal]` | leiaute 4.00 grupos E, X, YA e YB · US-NFE-002 | `VendaNaNotaTest` | 🧪 |
| UC-FNFE-149 | O que o cliente pagou no Financeiro sai na nota com o meio certo, à vista e sem duplicata; só o que falta sai a prazo | `[must]` `[fiscal]` `[V0]` `[T0]` | leiaute 4.00 grupos Y e YA · US-NFE-002 | `VendaNaNotaTest` | 🧪 |
| UC-FNFE-99 | A soma dos pagamentos fecha sempre com o total da nota | `[must]` `[fiscal]` | leiaute 4.00 grupos E, X, YA e YB · US-NFE-002 | `VendaNaNotaTest` | 🧪 |
| UC-FNFE-100 | A NFC-e leva o CPF da venda ou do cadastro, só quando ele confere | `[must]` `[fiscal]` | leiaute 4.00 grupos E, X, YA e YB · US-NFE-002 | `VendaNaNotaTest` | 🧪 |
| UC-FNFE-101 | A NF-e leva o frete, a transportadora, o veículo e os volumes da venda | `[must]` `[fiscal]` | leiaute 4.00 grupos E, X, YA e YB · US-NFE-002 | `VendaNaNotaTest` | 🧪 |
| UC-FNFE-102 | Pedido de marketplace sai como internet, com quem intermediou | `[must]` `[fiscal]` | leiaute 4.00 grupos E, X, YA e YB · US-NFE-002 | `VendaNaNotaTest` | 🧪 |
| UC-FNFE-103 | A NFC-e autorizada gera o cupom em PDF | `[must]` `[fiscal]` | US-NFE-044 | `DanfeNfceEContingenciaTest` | 🧪 |
| UC-FNFE-104 | O impresso diz que a nota saiu em contingência | `[must]` `[fiscal]` | US-NFE-044 | `DanfeNfceEContingenciaTest` | 🧪 |
| UC-FNFE-105 | A NF-e leva a fatura e as parcelas da venda a prazo | `[must]` `[fiscal]` | leiaute 4.00 grupo Y | `FuncoesDaNotaTest` | 🧪 |
| UC-FNFE-106 | A observação da venda vai na nota | `[must]` `[fiscal]` | leiaute 4.00 grupo Z | `FuncoesDaNotaTest` | 🧪 |
| UC-FNFE-107 | A nota ao consumidor mostra o valor aproximado dos tributos | `[must]` `[fiscal]` | Lei 12.741/2012 · Decreto 8.264/2014 | `FuncoesDaNotaTest` | 🧪 |
| UC-FNFE-108 | O pedido de compra do cliente vai em cada item | `[must]` `[fiscal]` | leiaute 4.00 xPed | `FuncoesDaNotaTest` | 🧪 |
| UC-FNFE-109 | Os autorizados baixam o XML no portal | `[must]` `[fiscal]` | leiaute 4.00 grupo GA | `FuncoesDaNotaTest` | 🧪 |
| UC-FNFE-110 | A carta de correção avisa o que não pode corrigir | `[must]` `[fiscal]` | Convênio S/N 1970, art. 7º, § 1º-A | `FuncoesDaNotaTest` | 🧪 |
| UC-FNFE-111 | A remessa para conserto, demonstração e feira sai sem imposto e sem cobrança | `[must]` `[fiscal]` | Convênio S/N 1970, CFOP 5.912 a 5.916 | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-112 | O retorno cita a nota de ida e não passa do que ela tem | `[must]` `[fiscal]` | leiaute 4.00 grupo BA | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-113 | A industrialização tem remessa e retorno | `[must]` `[fiscal]` | Convênio S/N 1970, CFOP 5.901 e 5.902 | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-114 | A consignação tributa na ida e cobra só o que vendeu | `[must]` `[fiscal]` | Ajuste SINIEF 2/1993 | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-115 | A entrega futura cobra na fatura e tributa na remessa | `[must]` `[fiscal]` | Convênio S/N 1970, art. 40 | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-116 | A transferência vai para a filial com CNPJ próprio | `[must]` `[fiscal]` | LC 87/1996, art. 12, § 4º | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-117 | O complemento leva só a diferença | `[must]` `[fiscal]` | leiaute 4.00 finNFe 2 | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-118 | O estorno só sai depois do prazo de cancelar | `[must]` `[fiscal]` | leiaute 4.00 finNFe 3 | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-119 | Clicar duas vezes não faz duas notas | `[must]` `[fiscal]` | idempotência | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-120 | A tela confere antes de emitir | `[must]` `[fiscal]` | LGPD e Tier 0 | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-121 | O sistema acha sozinho os números que pularam | `[must]` `[fiscal]` | Ajuste SINIEF 7/2005, cláusula 14 | `ConferenciaDasNotasTest` | 🧪 |
| UC-FNFE-122 | O relatório do mês traz o imposto de cada nota | `[must]` `[fiscal]` | fechamento do contador | `ConferenciaDasNotasTest` | 🧪 |
| UC-FNFE-124 | Recusa pela inscrição do cliente: mostra o cadastro da SEFAZ e, com o sim, corrige e reenvia | `[must]` `[T0]` | MOC, recusas 210, 232, 233, 234 e 805 | `CorrecaoDaRecusaTest` | 🧪 |
| UC-FNFE-125 | Não corrige inscrição não habilitada, outra recusa, outra empresa, sem permissão nem com a função desligada | `[must]` `[T0]` | ADR 0093 | `CorrecaoDaRecusaTest` · `fiscal-corrigir-recusa.test.tsx` | 🧪 |
| UC-FNFE-136 | Empresa do Simples e do MEI vende para pessoa física de outro estado, com o CFOP de fora e sem DIFAL | `[must]` `[fiscal]` | NT 2025.002 NA01-20 · R-NFE-048 | `NfeSimplesOutroEstadoTest` | 🧪 |
| UC-FNFE-137 | O DIFAL continua no regime normal e no estado que cobra do Simples | `[must]` `[fiscal]` | R-NFE-037 · R-NFE-048 | `NfeSimplesOutroEstadoTest` | 🧪 |
| UC-FNFE-138 | Item isento ou não tributado para pessoa física de outro estado sai sem o grupo do DIFAL | `[must]` `[fiscal]` | NT 2025.002 NA01-20, exceção 10 · R-NFE-049 | `NfeSimplesOutroEstadoTest` | 🧪 |
| UC-FNFE-139 | Acima do sublimite a nota leva CST, base e imposto; só com CSOSN sai como antes | `[must]` `[fiscal]` | MOC, rejeição 591 · R-NFE-049 | `NfeSimplesOutroEstadoTest` · `NfeAcimaDoSublimiteTest` | 🧪 |
| UC-FNFE-140 | A nota da cobrança recorrente para outro estado segue a conta da venda | `[must]` `[fiscal]` | R-NFE-050 | `NfeSimplesOutroEstadoTest` | 🧪 |
| UC-FNFE-141 | O código da cidade na nota é sempre do estado, mesmo com linha errada na tabela | `[must]` `[fiscal]` | lista de municípios do IBGE | `CidadeDaNotaTest` | 🧪 |
| UC-FNFE-142 | Cidade que não é do estado para a nota antes do número, ou avisa na prévia | `[must]` `[fiscal]` | lista de municípios do IBGE | `CidadeDaNotaTest` | 🧪 |
| UC-FNFE-143 | O comando conta as cidades erradas por empresa e só grava com o sim | `[must]` `[T0]` | ADR 0093 | `CidadeDaNotaTest` | 🧪 |
| UC-FNFE-144 | O pedido de compra do cliente é digitado na venda e vai na NF-e, com a função ligada | `[must]` `[fiscal]` | US-NFE-002 | `VoltaNaDemonstracaoTest` | 🧪 |
| UC-FNFE-145 | A prévia diz que falta o CPF ou CNPJ do cliente; o estado por extenso não pede troca | `[should]` `[fiscal]` | US-NFE-002 | `VoltaNaDemonstracaoTest` | 🧪 |
| UC-FNFE-146 | O painel diz o mês que contou, e o SPED não diz "entregue" sem registro | `[should]` `[fiscal]` | US-FISCAL-010 | `VoltaNaDemonstracaoTest` | 🧪 |
| UC-FNFE-147 | Acima do sublimite, remessa, consignação, importação e cobrança recorrente saem com o CST que a tela mostra | `[must]` `[fiscal]` | MOC, rejeição 591 · R-NFE-049 | `NaturezaAcimaDoSublimiteTest` | 🧪 |
| UC-FNFE-150 | Acima do sublimite, a devolução do cliente de venda antiga com CSOSN sai com CST, sem imposto que a venda não teve | `[must]` `[fiscal]` | MOC, rejeição 591 · R-NFE-049 | `NfeAcimaDoSublimiteTest` | 🧪 |
| UC-FNFE-151 | Quem só vê as próprias vendas só alcança a nota delas, da prévia à DANFE | `[must]` | UC-SIDX-13 e UC-SIDX-14 (a regra de abrir e imprimir a venda) | `AlcanceDaNotaTest` | 🧪 |
| UC-FNFE-152 | A nota recusada só sai da venda quando a nova pode sair | `[must]` | US-FISCAL-014 | `RetransmitirSemPerderANotaTest` | 🧪 |
| UC-FNFE-153 | Retransmitir recusado diz o motivo e leva a quem resolve, como a gaveta da venda | `[must]` | US-FISCAL-014 · UC-VSHOW-45 | `RetransmitirSemPerderANotaTest` · `fiscal-retransmitir-recusado.test.tsx` | 🧪 |
| UC-FNFE-96 | motivo não repete o selo; Baixar XML/DANFE funcionam na nota autorizada e somem nas outras; janelas no tema escuro | `[should]` | medição em produção de 2026-12-22 + ação da linha da lista | `fiscal-nfe-drawer-status.test.tsx` (5) | 🧪 |
| UC-FNFE-94 | "Eventos" leva à timeline com o total de 30 dias; "Enviar p/ contabilidade" baixa ou envia o pacote do mês, só da empresa | `[must]` `[T0]` | protótipo `FxHeader` + `FxContabilDrawer` · US-NFE-073 | `ContabilidadeEnvioTest` (5) · `fiscal-nfe-contabil.test.tsx` (7) | 🧪 |
| UC-FNFE-23 | SEFAZ fora não derruba o pagamento: a emissão volta pra fila (UC-FLX-26) | `[must]` `[fiscal]` | CU-RB-09 item 3 | `EmitirNFeAoReceberPagamentoTest` (3) | 🧪 |
| UC-FNFE-127 | Exportação sai sem imposto, com o país, o local de embarque e o IBS e a CBS imunes | `[must]` `[fiscal]` | MOC 7.0, grupos E e ZA · LC 214/2025, art. 8º | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-128 | Importação é nota de entrada com a declaração, e o ICMS entra na própria base | `[must]` `[fiscal]` | LC 87/1996, art. 13, V e § 1º | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-129 | Venda para a Zona Franca desconta o ICMS do preço e zera PIS, Cofins, IBS e CBS | `[must]` `[fiscal]` | Convênio ICM 65/1988 · Resolução do Senado 22/1989 · LC 214/2025, art. 445 | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-130 | Compra de produtor rural é nota de entrada com a nota dele referenciada | `[must]` `[fiscal]` | MOC 7.0, grupo BA | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-131 | Em 2027 a exportação é imune, a importação calcula sobre o valor aduaneiro e a Zona Franca mostra o que foi dispensado | `[must]` `[fiscal]` | tabela cClassTrib 410004 e 200022 | `NotaDeOperacaoTest` | 🧪 |
| UC-FNFE-132 | A guia do ICMS de outro estado sai com o imposto que a nota destacou | `[must]` `[fiscal]` | GNRE, leiaute 2.00 | `GuiaEPedidoTest` | 🧪 |
| UC-FNFE-133 | A gaveta mostra a guia só com a função ligada, e só da própria empresa | `[must]` `[T0]` | função `gnre` · ADR 0093 | `GuiaEPedidoTest` | 🧪 |
| UC-FNFE-134 | Outro sistema lista, consulta e baixa o XML só das notas da empresa do token | `[must]` `[T0]` | função `api_notas` · ADR 0093 | `OutroSistemaTest` | 🧪 |
| UC-FNFE-135 | Pedir a nota pela API usa a mesma emissão da tela, e pedir de novo devolve a mesma | `[must]` `[T0]` | função `api_notas` | `OutroSistemaTest` | 🧪 |
| UC-FNFE-148 | A recusa da SEFAZ vem com o que aconteceu, o que fazer e o botão que resolve | `[must]` `[fiscal]` | [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né." | `RecusaDaNotaTest` · `fiscal-recusa-explicada` | 🧪 |
| UC-FNFE-155 | Enter num filtro aciona o filtro e não abre a nota | `[must]` | — | `fiscal-filtros-e-tabela` | 🧪 |
| UC-FNFE-156 | Trocar o filtro limpa a seleção do lote | `[must]` | — | `fiscal-filtros-e-tabela` | 🧪 |
| UC-FNFE-157 | A visão salva limpa também o cliente filtrado | `[must]` | — | `fiscal-filtros-e-tabela` | 🧪 |
| UC-FNFE-158 | A lista acompanha a busca enquanto se digita e volta ao apagar | `[must]` | — | `fiscal-filtros-e-tabela` | 🧪 |
| UC-FNFE-159 | Cancelada, substituída e inutilizada têm opção na caixa de situação | `[must]` `[T0]` | — | `OndaETelasFiscaisTest` · `fiscal-filtros-e-tabela` | 🧪 |
| UC-FNFE-160 | Em tela estreita a tabela rola em vez de cortar colunas | `[must]` | — | `fiscal-filtros-e-tabela` | 🧪 |

> **Por que esta tabela nasceu em 2026-09-01 (e o que ela NÃO fez):** os 8 UC desta tela já eram
> provados por teste desde 2026-07-27 — nenhum deles declarava, porém, **qual CU do SDD §6 atende**.
> Efeito no painel derivado ([`_STATUS-GENERATED.md`](../../../../memory/requisitos/Fiscal/_STATUS-GENERATED.md)):
> `CU-FISC-02/03/08/09/10` apareciam como "sem UC" tendo comportamento provado, e `UC-FNFE-04`/`UC-FNFE-07`
> saíam atribuídos a `Eventos`/`Dfe` — as telas irmãs os citam em prosa (corretamente, dizendo que o
> contrato mora aqui) e o gerador cai no fallback alfabético quando a tela **dona** não os declara em
> tabela. **Nenhuma asserção de teste mudou:** isto é rastreabilidade, não comportamento.

> **Por que o `UC-FNFE-10` tem `—` na coluna CU (e não um CU plausível):** os 16 CU do SDD §6
> cobrem *o que a pessoa fiscal faz* (conferir status, cancelar, manifestar, inutilizar,
> retransmitir, isolar tenant) — **nenhum** trata de acessibilidade ou de operação por teclado. O
> mais próximo, `CU-FISC-02`, é sobre o status SEFAZ ser **legível**, não sobre a lista ser
> **navegável**. Ancorar ali fecharia a lacuna do painel derivado sem lastro — a classe LC-11 que
> este projeto persegue. Abrir um CU de acessibilidade no SDD é decisão do dono daquele documento,
> não desta onda; até lá o travessão é a resposta honesta. A âncora de contrato do UC existe e está
> declarada na seção dele: o **Goal 5 + §UX targets do charter**.

> **⚠️ `UC-FNFE-08` ancora DOIS contratos diferentes (achado de 2026-09-01).** O mesmo id nomeia
> 5 casos em `AcoesControllerTest` (a superfície das ações) **e** 2 casos em
> `GatesPermissaoFiscalTest:72,79` (o gate `fiscal.nfe.view` devolve 403, com controle negativo em
> `:79` — superadmin **não** recebe 403). São contratos distintos sob um id só: o painel derivado
> conta **um** requisito e o leitor não tem como saber qual dos dois um `❌` reprovou. Separar em
> dois ids mexe no nome de casos em **dois** arquivos de teste — intent próprio, não escopo desta
> onda. Fica registrado aqui para não virar "descoberta" futura.
>
> **Por que a coluna CU diz "só o gate":** a metade-gate atende o `CU-FISC-13` (gate de permissão
> por sub-feature), e é isso que a tabela declara. A metade-superfície não atende CU nenhum —

> rota `fiscal.acoes.nfe.retransmitir` registrada, assinatura `NfeService::retransmitir(int,int)` e os
> Services no NfeBrasil. Isso **não** é o que o `CU-FISC-11` pede: preservação da nota antiga
> (`[reg]` — `forceDelete()` nunca usado, CONFAZ SINIEF 07/2005 Art. 14) e recusa de status fora de
> `{rejeitada, denegada, erro_envio}` (`[must]`). Ancorar aquele CU nesta linha fecharia a lacuna do
> painel **sem lastro de comportamento** — a classe LC-11 (presença ≠ comportamento) que este projeto
> persegue. Quem fecha o `CU-FISC-11` é o **`UC-FNFE-09`**, escrito para os dois itens dele — e com o
> limite declarado ali: a invariante é provada **estaticamente**, o caminho de runtime segue no
> backlog abaixo, porque nenhuma lane de hoje tem `nfe_emissoes`.

## UC-FNFE-01 — A contagem do cockpit nunca mostra nota de outro business (Tier 0)
Status: 🧪 (`NfeCockpitMultiTenantTest::UC-FNFE-01 · global scope HasBusinessScope…` — **skipa** hoje, ver §recibo)
Dado 1 emissão do biz=98 e 2 do biz=99 · Quando a lista conta na sessão do biz=98 · Então vê **1**,
enquanto `withoutGlobalScopes` vê 3. Âncora: ADR 0093 + charter anti-hook "não acessar NfeEmissao sem
global scope". Teste com os fictícios 98 e 99, nunca biz=4 (ADR 0358).
**Pronto quando:** a contagem escopada e a não-escopada divergem exatamente nas notas do outro tenant.

## UC-FNFE-02 — O prazo de cancelar é o do estado e do modelo
Status: 🧪 (`AcoesContratoTest` — `UC-FNFE-02 · …`)
Dado nota autorizada · Quando a tela calcula se ainda dá pra cancelar · Então vale o prazo de
`config('nfebrasil.prazo_cancelamento')`: 30 minutos na NFC-e, 24 horas na NF-e e o prazo próprio dos estados que
têm um (Paraná e Rio Grande do Sul, 168 horas; São Paulo, 480 horas); nota não-autorizada nunca é cancelável.
Âncora: charter Goal 3 + Ajustes SINIEF 07/2005 e 19/2016.
**Pronto quando:** o antes e o depois do limite de cada modelo e estado dão true/false, medidos pelo model que a
tela, a lista e o cancelamento usam (não por uma cópia da fórmula dentro do teste).

## UC-FNFE-03 — O código SEFAZ vira status legível com o tom certo
Status: 🧪 (`NfeCockpitMultiTenantTest::UC-FNFE-03 · …` 5 casos; os 4 primeiros **passam** no CT 100, 20 assertions ·
`fiscal-nfe-sefaz-pilula.test.tsx` 13 casos — **passam** · lane `Fiscal Teclado Gate`)

Dado a lista de notas · Quando renderiza a pílula SEFAZ · Então **nenhuma** linha mostra rótulo
genérico: o cStat conhecido vira o **texto oficial da SEFAZ**, o desconhecido vira o status de
domínio com o número preservado, e a nota sem cStat vira só o status de domínio.
O tooltip traz o `motivo` que a SEFAZ gravou naquela nota.

**E** nota `cancelada` ou `inutilizada` mostra a própria situação ("Cancelada", "Inutilizada"), na lista e na
gaveta, seja qual for o cStat gravado: cancelar e inutilizar só trocam o `status`, então a cancelada segue com
o 100 ("Autorizado o uso da NF-e") e a inutilizada com o código da recusa. Motivo em vermelho e "ação" só
aparecem em nota rejeitada, denegada ou com erro de envio, o conjunto que o topo conta em "pedem ação".

**E** o status `inutilizada` cobre dois casos, e a tela os separa: com o número numa faixa que a SEFAZ autorizou
(`nfe_inutilizacoes` `autorizado`, mesma empresa, modelo e série), o selo é "Inutilizada"; sem ela, a nota só foi
trocada por outra na retransmissão, o selo é "Substituída" e o texto diz que não há registro da inutilização e
manda conferir com o contador. O total do topo é o da empresa inteira e não se apresenta como "do mês".

**Pronto quando:** o rótulo (`.fx-sefaz .lbl`) nunca é `"Status"` nem vazio, e o texto de cada
código vem da tabela oficial — não de um apelido escrito à mão.

**Âncora de contrato (externa ao código):** Manual de Orientação do Contribuinte / tabela cStat da
SEFAZ, distribuída em `vendor/nfephp-org/sped-nfe/storage/cstat.json` (528 códigos) com o SDK que o
projeto usa pra transmitir. É de lá que o `SefazCstatService` deriva rótulo e tom (`status: "1"` =
aceito), e é contra os textos do MOC — transcritos no teste — que o caso asserta.

### Reescrito em 2026-09-04 — a redação anterior descrevia o defeito, não o contrato

A versão de cima dizia *"contém ao menos 100/110/220/539/691/778/999, com 691 = `warn`"*. Duas
coisas estavam erradas ali, e o teste que a implementava passava verde sobre as duas:

| O que o caso pedia | O que era verdade | Como se soube |
|---|---|---|
| presença de 7 chaves | presença **não** é legibilidade — o mapa tinha 778 e a tela dizia "CST/CFOP inválido" quando o texto oficial é "Informado NCM inexistente" | tabela cStat oficial; e a própria SEFAZ gravou `motivo="Rejeicao: Informado NCM inexistente [nItem:1]"` na nota id=8 de biz=1 |
| `691 = warn` | 691 é **rejeição** (`status: "0"` na tabela oficial) — o âmbar vinha de acreditar que o código era "NCM divergente"; ele é "Chave de Acesso da NF-e diverge da Chave de Acesso do EPEC" | idem |

O tom deixou de ser digitado e passa a ser **derivado** do campo `status` da tabela, com âmbar só
para transitório/indisponibilidade (103/105/108/109) — decisão de UI declarada no serviço. Isso
**cumpre** o UX target do charter (*"vermelho = rejeição"*) melhor que a lista literal cumpria: o
691 estava no âmbar por erro de classificação, não por escolha. Precedência aplicada — *teste verde
> casos > charter > SPEC* — com o charter reconciliado no mesmo PR.

**Mordida provada (contrafactual, os dois lados):** reintroduzir os apelidos à mão no
`SefazCstatService` deixa `UC-FNFE-03` **vermelho no Pest** (`Failed asserting that two strings are
identical`, 1 failed / 4 passed); reintroduzir o `?? { label: 'Status' }` no `Nfe.tsx:287` deixa
**4 dos 7 casos vitest vermelhos** (`expected 'Status' not to be 'Status'`). Restaurar devolve
5/5 e 7/7 — controle positivo rodado nos dois sentidos.

**Limite honesto:** o Pest prova a ORIGEM (o backend traduz pela tabela oficial) e o vitest prova o
CONSUMO (a tela nunca mostra rótulo genérico). Nenhum dos dois sozinho fecha o UC, e o vitest monta
o mapa à mão — se o backend parar de servi-lo, quem cai é o Pest.

## UC-FNFE-04 — Cancelar exige motivo de 15 a 255 caracteres
Status: 🧪 (`AcoesContratoTest::UC-FNFE-04 · REJEITA <15` / `REJEITA >255` / `ACEITA válido` — **passam**)
Dado o pedido de cancelamento · Quando a justificativa tem menos de 15 ou mais de 255 caracteres ·
Então o Controller recusa com erro no campo `motivo`; com motivo válido, a validação não barra.
Âncora: US-FISCAL-012 + Ajuste SINIEF 07/2005 (justificativa mínima).
**Pronto quando:** a asserção usa a regra **do Controller** — afrouxá-la lá derruba este UC.

## UC-FNFE-51 — Cancelar pergunta o escopo: só a nota ou a venda junto · `must`

**Dado** uma NF-e autorizada **Quando** o fiscal cancela **Então** escolhe "só a nota" (para reemitir; o padrão, como
antes) ou "venda junto"; qualquer outro valor não passa da validação. Âncora: R-NFE-044 · decisão [W] 2026-10-26.

Status: 🧪 (`AcoesCancelarEscopoTest` — `UC-FNFE-51 · …`)

## UC-FNFE-52 — "Venda junto" cancela a venda pelo fluxo, só na própria empresa · `must` `[T0]`

**Dado** a nota de uma venda da empresa no fluxo de vendas **Quando** o fiscal escolhe "venda junto" **Então** a venda
recebe a ação `cancelar_venda` com o mesmo motivo (o cascade estorna boleto pendente, libera a reserva de estoque e avisa
o cliente); venda fora do fluxo não é cancelada e a mensagem manda cancelar em Vendas; venda de outra empresa não é
achada. Com a US-SELL-077 (#9911) o cancelamento da venda devolve o estoque e cancela o título sem pagamento.

Status: 🧪 (`AcoesCancelarEscopoTest` — `UC-FNFE-52 · …`, MySQL, tenant 98 × 99 · até 2026-11-06 pulava também na lane MySQL: pegava qualquer etapa do banco e o seed não cria fluxo de vendas; o teste passou a criar o próprio fluxo no tenant 98)

## UC-FNFE-54 — Venda com dinheiro recebido: nada é cancelado, nem a nota · `must` `[T0]`

**Dado** a nota de uma venda com um pagamento recebido **Quando** o fiscal escolhe "venda junto" **Então** a resposta diz
"Nada foi cancelado." com a pendência do cancelamento da venda ("A venda tem … recebidos…"), a nota segue autorizada e
a SEFAZ nem é chamada. Âncora: R-NFE-044 · US-SELL-077.

Status: 🧪 (`AcoesCancelarEscopoTest` — `UC-FNFE-54 · …`; pula sem o `CancelamentoDaVenda` do #9911, verde com ele no CT 100 · até 2026-11-06 pulava também na lane MySQL: pegava qualquer etapa do banco e o seed não cria fluxo de vendas; o teste passou a criar o próprio fluxo no tenant 98)

## UC-FNFE-05 — Carta de Correção respeita texto 15–1000 e sequência 1–20
Status: 🧪 (`AcoesContratoTest::UC-FNFE-05 · texto fora de 15–1000` / `n_seq fora de 1–20` / `aceita válido` — **passam**)
Dado uma CC-e · Quando o texto sai da faixa de 15 a 1000 caracteres, ou a sequência sai de 1 a 20 ·
Então recusa apontando o campo; dentro das faixas, passa. Âncora: US-FISCAL-013 + SINIEF 07/2005
Art. 14 (limite de 20 CC-e por NF-e). CC-e corrige texto — **nunca valor**.
**Pronto quando:** 'curto', 1001 chars, e as sequências 0/21/-1/100 falham no campo certo.

## UC-FNFE-06 — Inutilização valida modelo, faixa e justificativa
Status: 🧪 (`AcoesContratoTest::UC-FNFE-06 · modelo fora de 55/65` / `faixa invertida` / `justificativa <15` / `aceita válido` — **passam**)
Dado a inutilização de uma faixa numérica · Quando o modelo não é 55 nem 65, a faixa está invertida
(`numero_ate < numero_de`), ou a justificativa tem menos de 15 caracteres · Então recusa no campo
correspondente; payload válido passa nos dois modelos. Âncora: US-FISCAL-013.
**Pronto quando:** os 3 caminhos de recusa apontam `modelo` / `numero_ate` / `justificativa`.

## UC-FNFE-07 — Manifestação DF-e aceita 4 ações e só exige justificativa em duas
Status: 🧪 (`AcoesContratoTest::UC-FNFE-07 · whitelist` / `EXIGE justificativa` / `NÃO exige` — **passam**)
Dado a manifestação do destinatário · Quando a ação não é `cienciar`/`confirmar`/`desconhecer`/
`nao_realizada` · Então 404. Quando é `desconhecer` ou `nao_realizada` · Então justificativa é
obrigatória (≥15 chars); `cienciar` e `confirmar` não a exigem. Âncora: US-FISCAL-012.
**Pronto quando:** as 4 ações canon passam pela whitelist e a exigência condicional bate.
_(A tela DF-e propriamente dita é a sub-página `Fiscal/Dfe` — aqui só o contrato da ação.)_

## UC-FNFE-08 — A superfície de ações existe: métodos, rota e Services
Status: 🧪 (`AcoesControllerTest::UC-FNFE-08 · …5 métodos públicos` / `…signature int/int → NfeEmissao` / `…route POST registrada` / `NfeCartaCorrecaoService…` / `NfeInutilizacaoService…` — **passam**)
Dado o contrato do módulo · Quando outra camada chama uma ação fiscal · Então o `AcoesController`
expõe `cancelarNfe`/`manifestarDfe`/`cartaCorrecao`/`inutilizar`/`retransmitir`, a rota
`fiscal.acoes.nfe.retransmitir` está registrada, `NfeService::retransmitir(int,int): NfeEmissao` tem a
assinatura canônica, e a lógica de CC-e/inutilização mora nos Services do NfeBrasil (não duplicada no
Fiscal). Âncora: US-FISCAL-013/014.
**Pronto quando:** os 5 métodos, a rota e os 2 Services existem com as assinaturas esperadas.

## UC-FNFE-09 — Retransmitir preserva a nota antiga: nunca deleta, e só 3 status passam
Status: 🧪 (`AcoesContratoTest::UC-FNFE-09 · PRESERVA a nota antiga` + `· whitelist de status vem do Service` — **novos**, ainda sem veredito de lane)
Dado uma nota `rejeitada`/`denegada`/`erro_envio` · Quando o operador retransmite · Então a nota antiga
**continua na tabela** — marcada `status='inutilizada'` (a `denegada` mantém o status) com `transaction_id=null` (libera a UNIQUE
biz+tx) e `metadata.original_transaction_id` preservando o vínculo — e uma nova é emitida com número
novo. Nota em qualquer outro status é recusada antes de chamar o Service.
Âncora: CU-FISC-11 do SDD §6.2 (os dois itens) + US-FISCAL-014 + **CONFAZ SINIEF 07/2005 Art. 14**
(documento fiscal é imutável — remoção física é proibida).
**Pronto quando:** o corpo de `NfeService::retransmitirInterno` não contém `forceDelete` / `->delete(`
/ `::destroy(`, contém o `update` de preservação, e declara a whitelist exata dos 3 status usada num
`in_array` que lança `InvalidArgumentException`.

**Limite honesto — o que este UC NÃO prova.** A asserção é **estática**: ela lê o corpo do método de
produção por reflection e verifica a invariante no fonte. Ela **não** exercita o runtime, porque não
dá: tanto `AcoesController::retransmitir` quanto `NfeService::retransmitirInterno` fazem a query
(`firstOrFail()` / `find()`) **antes** de checar o status, e `nfe_emissoes` não existe nem na lane
SQLite do CI nem no staging do CT 100. O que ela garante é o que importa contra regressão silenciosa:
trocar o `update` por um delete, ou mexer na whitelist, **derruba o caso**. A diferença para o
`NfeServiceRetransmitirTest` (que segue no repo) é essa — lá a whitelist é declarada dentro do próprio
teste, então ele continuaria verde se o Service mudasse; é a lápide §5 2026-06-05. O caso de runtime
permanece declarado no backlog abaixo.

## UC-FNFE-10 — A lista é operável só pelo teclado: a linha é focável, e não virou botão
Status: 🧪 (`tests/js/fiscal-nfe-teclado.test.tsx` — 6 casos, **passam**; lane `Fiscal Teclado Gate`)
Dado a lista de notas · Quando o operador percorre as linhas com Tab e pressiona **Enter** ou
**Space** · Então a linha focada abre o drawer **daquela** nota (não a primeira da lista), o Space
**não rola a página**, e o anel de foco do Tab é o **mesmo** cursor do J/K — um anel, não dois.
A `<tr>` permanece com o papel implícito `row`: o alvo é linha **focável**, nunca `role="button"`,
que destruiria a semântica de tabela para leitor de tela.
Âncora: `Nfe.charter.md` **Goal 5** ("atalhos J/K + Enter pra navegar lista e abrir drawer") +
§UX targets ("linha cursor com `outline: 2px solid var(--fis)`") + o item de §Backlog abaixo.
**Pronto quando:** as 4 mutações abaixo derrubam o caso e o restore devolve 6/6.

**Mordida provada (contrafactual medido 2026-09-03 — restore byte-idêntico ao backup = 6/6):**

| Mutação no `Nfe.tsx` | Efeito |
|---|---|
| remover `tabIndex={0}` | o foco cai no `<body>` → *"linha 0 não recebeu foco"*, 1 failed |
| remover `e.preventDefault()` | *"Space NÃO teve o default cancelado — a página rolaria"*, 1 failed |
| remover o `onKeyDown` inteiro | 1 failed (só o Space — ver limite abaixo) |
| remover `onFocus={() => setCursor(idx)}` | o anel para na 2ª linha em vez da 3ª, 1 failed |

**Limite honesto — o que este UC NÃO prova.** A mutação 3 mostrou que o **Enter é servido por dois
caminhos**: o `onKeyDown` da linha e o handler global de `window` (o J/K, que já existia). Com o
cursor sincronizado pelo `onFocus`, remover o handler da linha **não** derruba o caso do Enter — o
global abre a mesma nota. O que o caso prova do Enter é o que o operador **observa** (abre a nota da
linha focada), e isso vale por qualquer um dos dois caminhos; o valor próprio do handler da linha é
não depender do listener de `window`, e o `stopPropagation` é o que evita a abertura dupla quando os
dois veem a tecla. Segundo limite: o jsdom não implementa a travessia por Tab do browser, então
"Tab alcança todas" é medido como "toda linha é de fato focável, na ordem do DOM" — a condição que
a torna possível. A travessia física, o anel pintado e o leitor de tela são olho humano no smoke (R1).

## UC-FNFE-11 — Nenhum ícone decorativo chega ao leitor de tela
Status: 🧪 (`tests/js/fiscal-nfe-teclado.test.tsx` — **passa**; lane `Fiscal Teclado Gate`)
Dado a tela renderizada · Quando um leitor de tela percorre a `.fx-page` · Então **nenhum**
`<svg>` decorativo é anunciado: cada um declara `aria-hidden` (nele ou num ancestral).
Âncora: `fiscal-page.jsx` do Cowork vivo, que em 2026-09-03 passou a envolver o ícone em
`<span className="fx-i" aria-hidden="true">` com a nota *"A3 · ícone decorativo nunca entra na
árvore de acessibilidade (medido: 4 de 4 svg sem aria-hidden)"*.

**Por que o caso mede o DOM e não o `.tsx`:** sonda de 2026-09-03 renderizou `<RefreshCw/>` e leu
os atributos do `<svg>` — `aria-hidden=null`, `role=null`, `focusable=null`. **O lucide não declara
nada sozinho**, então a ausência no fonte não bastaria como prova e a presença também não: só o
DOM renderizado responde.

**Escopo declarado:** a asserção varre a `.fx-page` — o que ESTA tela desenha, incluindo o shell e
a paleta ⌘K que ela monta. Ficaram fora as outras 6 telas do Fiscal, que renderizam os seus
próprios ícones e são de outra onda.

**Mordida provada (contrafactual 2026-09-03):** remover o `aria-hidden` de **um** ícone da subnav
(`<Receipt>` em `_lib/paginas-fiscais.tsx`) derruba o caso apontando exatamente aquele
(`['lucide lucide-receipt']`); restaurado, volta a 7/7.

**Cuidado que o caso NÃO dispensa:** `aria-hidden` em ícone que é o ÚNICO conteúdo de um controle
**remove o nome acessível** dele. Cada um dos 13 foi conferido antes: os 5 da tela e os 7 da subnav
vêm com texto ao lado; o `<X>` da paleta está num botão que já declara `aria-label="Fechar (ESC)"`.

## UC-FNFE-12 — A lista não promete o que não tem
Status: 🧪 (`tests/js/fiscal-nfe-teclado.test.tsx` — 5 casos, **passam**; lane `Fiscal Teclado Gate`)

Dois defeitos da mesma família, achados por [W] no screenshot de `/fiscal/nfe` em produção
(biz=1, 2026-09-04): a tela ocupando espaço com informação que não existe.

**(a) Separador entre dois nadas.** Dado nota sem destinatário e sem documento · Quando renderiza a
célula · Então mostra `—`, nunca `— · —`. O Controller manda `dest: '—'` (fallback declarado no
charter, R2) e o `formatDoc` devolve `'—'` — dois fallbacks individualmente CORRETOS que somavam um
terceiro errado. Em biz=1 é o caso das notas rejeitadas, que não chegaram a ter destinatário gravado.

**(b) Tecla anunciada sem handler.** Dado o rodapé de atalhos · Quando o operador lê as teclas ·
Então toda tecla listada tem handler. `R` ("reconsultar SEFAZ") e `X` ("cancelar") estavam lá
rotuladas `(em breve)` e o `keydown` desta tela trata só `j`/`k`/setas/`Enter` — varredura contada
no `Nfe.tsx`: 0 handlers para as duas.

**Pronto quando:** nenhuma célula de informação começa/termina com `·` nem contém `— ·`, e o
`.fx-cheatsheet` não anuncia tecla que a tela ignora.

**Por que (b) é defeito, se o rótulo era honesto:** a barra de atalhos é **onde o operador aprende
as teclas**. Duas mortas ali ensinam errado — ele aperta, nada acontece, e conclui que a tela
travou. As duas AÇÕES existem e seguem intactas no drawer (US-FISCAL-012/014); o que não existe é a
tecla. Reatalhar é decisão de produto, não conserto: o `X` abre um fluxo que exige motivo de 15–255
chars, então não é uma tecla, é uma porta.

**Mordida provada (contrafactual, os dois lados):** reintroduzir `{n.dest} · {formatDoc(…)}` derruba
2 casos com `expected '— · —' to be '—'` e `expected 'Gráfica Ribeirão · —' to be 'Gráfica Ribeirão'`;
devolver `R`/`X` à barra derruba o terceiro (`not to contain 'em breve'`). Restaurados, 12/12.

**Controle negativo incluído:** um caso dispara `r`/`R`/`x`/`X` na window e assere que o DOM não
muda — prova que remover da barra descreve a realidade, em vez de esconder um atalho vivo. E um
caso de não-regressão: com destinatário E documento, a célula segue mostrando os dois.
## UC-FNFE-14 — A densidade escolhida acompanha a navegação entre as telas de notas
Status: 🧪 (`tests/js/fiscal-densidade.test.tsx` — **passa**, 6/6; lane `Fiscal Densidade Gate`)
Dado o operador na lista de NF-e · Quando escolhe **Compacto** e navega para o Cockpit ou para a
NFS-e · Então a tabela de lá já abre compacta — a preferência é dele, não da tela.

Âncora: a fonte de design faz as três telas serem a **mesma função** — `FxNotasPage`, chamada com
`preset` diferente ([`fiscal-page.jsx:346,541-543`](../../../../prototipo-ui/cowork/Wagner/fiscal-page.jsx)) — e
persiste a escolha em `fxLS("oimpresso.fiscal.densidade")` (`:358,363`). Lá o compartilhamento é
grátis; aqui a produção separou em três arquivos, então a propriedade precisa ser defendida.

**O estado que este caso corrige (medido em `origin/main` d23bc3df34):** o controle existia **só no
Cockpit**, e com `useState<Density>('comfort')` — estado efêmero. A escolha morria ao trocar de tela,
e NF-e/NFS-e não tinham controle nenhum (`fx-density` = 0 nas duas).

**Por que o caso é de RENDER, e não um assert sobre o texto do `.tsx`:** procurar o nome do
componente nas telas provaria que o import foi **escrito** — presença, não comportamento (LC-11),
e ficaria verde no instante em que alguém digitasse a linha. Aqui a NFS-e é montada **depois** de
a NF-e ser desmontada, e a asserção lê a classe que o CSS de fato consome — o que torna o caso
uma prova de travessia, e não de estado compartilhado em memória.

**Mordida provada (contrafactual 2026-09-04):** devolver `useState('comfort')` à NFS-e — o defeito
exato que o Cockpit tinha em `origin/main` — derruba **2** casos, com a mensagem nomeando o
sintoma (*"a NFS-e ignorou a escolha feita na NF-e: expected 'comfort' to be 'compact'"*); divergir
a chave da fonte de design derruba **1**, nomeando as duas chaves. Restaurado, 6/6 verde.

**O que este caso NÃO cobre:** a navegação HTTP real entre as rotas — o jsdom não a faz. O que os
casos provam é a parte que **carrega** a preferência (mesma origem, mesmo storage, a tela nova
lendo o que a anterior gravou); a troca de página com o Inertia no meio é olho humano no smoke (R1).
O Cockpit não é renderizado (recebe ~15 props de payload) e entra por um caso estático de fonte
única — perde-se a prova do repinte dele, não a condição da travessia.

**Por que `—` na coluna CU:** vale aqui a mesma nota do `UC-FNFE-10` — os 16 CU do SDD §6 tratam do
que a pessoa fiscal **faz** (conferir, cancelar, manifestar, inutilizar); nenhum trata de
preferência de exibição. Ancorar num CU plausível fecharia a lacuna do painel sem lastro (LC-11).

## Item do regime normal com base e alíquota em percentual (R-NFE-040)

> **Âncora:** R-NFE-040 do [SPEC do NfeBrasil](../../../../memory/requisitos/NfeBrasil/SPEC.md). Prova:
> `NfeAliquotaPercentualTest` (sem banco, motor falso com alíquotas em fração como a régua guarda).

## UC-FNFE-42 · Regime normal: base cheia e alíquota em percentual · `must`

**Dado** uma regra CST 00 com ICMS 0,18, PIS 0,0165 e COFINS 0,076 **Quando** um item de 1.000,00 vai à nota
**Então** sai vBC 1.000,00, pICMS 18, vICMS 180,00, pPIS 1,65, pCOFINS 7,6 e o total vBC 1.000,00; com base
reduzida pelo benefício (600,00), a base é 600,00.

Status: 🧪

## UC-FNFE-43 · Simples e CST sem ICMS ficam como antes · `must`

**Dado** CSOSN 102, CST 40 ou CST 00 com alíquota zero **Quando** o item vai à nota **Então** a base do ICMS
fica 0 no item e no total.

Status: 🧪

## NF-e em contingência quando a SEFAZ cai (US-NFE-070 · UC-FLX-32)

> **Âncora:** [US-NFE-070](../../../../memory/requisitos/NfeBrasil/SPEC.md) (resto da US-NFE-006) e o
> UC-FLX-32 do catálogo de fluxos (etapa Validada → Transmitida: *"NF-e em contingência quando a SEFAZ
> cai"*). Nesta entrega: `dhCont`/`xJust` no XML e a retransmissão agendada (`nfe:retentar-contingencia`,
> a cada 5 min). SVC-AN/SVC-RS e o evento EPEC 110140 entraram em 2026-10-21 (US-NFE-071,
> UC-FNFE-19/20/30/31); a marcação de contingência no DANFE segue pendente na US.
> Coluna CU `—`: o SDD §6 do Fiscal não tem CU de contingência. Prova: `ContingenciaAgendamentoTest`
> e `ContingenciaModoTest`.

## UC-FNFE-15 · A nota em contingência leva quando e por quê entrou nela · `must`

**Dado** a contingência ligada às 14:05 com o motivo "SEFAZ-RR fora do ar desde 14h" **Quando** sai uma NF-e
(tpEmis 4) e uma NFC-e (tpEmis 9) **Então** as duas trazem `<dhCont>` com 14:05 do dia e `<xJust>SEFAZ-RR fora
do ar desde 14h</xJust>`. Motivo de 10 caracteres ("SEFAZ caiu") vira "Contingencia: SEFAZ caiu" (24), porque a
SEFAZ exige de 15 a 256.

Status: 🧪

## UC-FNFE-16 · A nota normal não muda · `must`

**Dado** a contingência desligada **Quando** sai uma NF-e **Então** o XML tem `<tpEmis>1</tpEmis>` e nenhum
`<dhCont>` nem `<xJust>`.

Status: 🧪

## UC-FNFE-53 · A NFC-e é assinada com o CSC que a empresa cadastrou · `must`

> **Âncora:** R-NFE-045 do [SPEC do NfeBrasil](../../../../memory/requisitos/NfeBrasil/SPEC.md). Prova: `NfceCscConfigTest`.

**Dado** a empresa com CSC e id do CSC cadastrados **Quando** a NFC-e vai ser assinada **Então** a configuração da
`sped-nfe` leva `CSC` e `CSCid` com esses valores; sem CSC cadastrado, leva vazio.

Status: 🧪

## UC-FNFE-17 · A retransmissão só sai quando há nota pendente e a SEFAZ responde · `must`

**Dado** a empresa A com 1 nota em contingência e a B só com nota autorizada **Quando** o agendamento roda e o
ping da SEFAZ de A volta cStat 107 **Então** só A é consultada, 1 job sai para A, nenhum para B, e a UF fica
`verde` em `nfe_sefaz_status`. Com cStat 108 (SEFAZ paralisada) nada é despachado nem gravado.

Status: 🧪

## UC-FNFE-18 · O job de uma empresa nunca transmite nota de outra · `must`

**Dado** uma nota em contingência em A e outra em B **Quando** roda o job de A **Então** só a nota de A é
transmitida e a de B continua `contingencia`.

Status: 🧪

## UC-FNFE-47 · Regime normal emite o grupo IBS/CBS sem precisar ligar nada · `must`

> **Âncora:** [ADR 0442](../../../../memory/decisions/0442-ibscbs-automatico-regime-normal-emenda-0321.md)
> (emenda a 0321) · US-FISCAL-021. Prova: `SerializacaoIbsCbsTest` (XML montado pelo `buildXml`).

**Dado** um emitente CRT 3 com `reforma_tributaria_modo = legacy` e regra com CST 000, cClassTrib 000001, IBS 0,1% e
CBS 8,8% **Quando** sai uma NF-e de 1.000,00 **Então** o item leva o grupo IBS/CBS (vIBSUF 1,00 · vCBS 88,00) e o vNF
continua 1.000,00.

Status: 🧪

## UC-FNFE-48 · Simples segue byte-idêntico · `must`

**Dado** um emitente CRT 1 ou 2 em `legacy` **Quando** sai a NF-e, com ou sem IBS/CBS na regra **Então** o XML é o
mesmo de antes, sem grupo.

Status: 🧪

## UC-FNFE-126 · A nota é conferida no leiaute em que foi montada · `must`

**Dado** um emitente do regime normal, uma devolução do Simples com o item da nota de origem ou uma nota de crédito
**Quando** a nota é assinada e enviada **Então** a biblioteca confere no leiaute PL_010, o único que tem esses campos, e a
nota chega à SEFAZ. Antes era conferida no PL_009 e recusada aqui, sem sair do sistema. A venda comum do Simples segue
conferida no PL_009. Prova em `SerializacaoIbsCbsTest`, com a biblioteca de verdade e só a rede trocada por dublê.

Status: 🧪

## UC-FNFE-19 · No modo SVC a NF-e vai na hora para a SEFAZ Virtual da UF · `must`

**Dado** a contingência ligada em **SVC-AN** **Quando** sai uma NF-e **Então** o XML traz `<tpEmis>6</tpEmis>`
com `dhCont`/`xJust`, o lote é enviado com a lib armada em `SVCAN` (é isso que troca o webservice) e a nota
volta autorizada. Em **SVC-RS** é `<tpEmis>7</tpEmis>` e `SVCRS`. A NFC-e não tem SEFAZ Virtual: com SVC
ligado ela segue off-line (tpEmis 9) e não é enviada. Ativar a SVC que não atende a UF do emitente é
recusado (a outra SVC recusaria as notas), e a tabela UF → SVC é conferida contra a da `sped-nfe` nas 27 UFs.

Status: 🧪

## UC-FNFE-20 · No modo EPEC o evento 110140 é registrado antes de a nota ir à SEFAZ · `must`

**Dado** a contingência ligada em **EPEC** **Quando** sai uma NF-e **Então** ela fica guardada (`contingencia`,
tpEmis 4), o lote **não** vai à SEFAZ da UF, o evento 110140 é enviado com a lib armada em `EPEC` e fica
`autorizado` com cStat 136, e o protocolo vai para o metadata da nota. Quem ativou antes de existir a escolha
(modo vazio) segue em EPEC.

Status: 🧪

## UC-FNFE-30 · EPEC recusado ou AN fora do ar não perde a nota · `must`

**Dado** o modo EPEC **Quando** o AN devolve cStat de erro, ou o envio do evento lança exceção **Então** a nota
continua `contingencia` com o XML guardado, o evento 110140 fica `rejeitado` com o cStat ou o erro, e o motivo
da nota diz "O DANFE só vale com o EPEC registrado".

Status: 🧪

## UC-FNFE-40 · Devolução exige a permissão e quantidade válida · `must`

> **Âncora:** R-NFE-039 do [SPEC do NfeBrasil](../../../../memory/requisitos/NfeBrasil/SPEC.md) (rota da
> NF-e de devolução, US-NFE-064). Prova: `AcoesDevolucaoTest`, que invoca o `AcoesController`.

**Dado** uma NF-e autorizada **Quando** quem não tem `fiscal.nfe.acoes` pede a devolução **Então** 403. Sem item,
ou com quantidade 0, negativa ou não numérica, o pedido não passa da validação; 2,5 passa.

Status: 🧪

## UC-FNFE-41 · A devolução só acha nota da própria empresa · `must`

**Dado** uma nota autorizada da empresa A e outra da B **Quando** A pede a devolução da nota de B **Então** não é
achada (404) e nada é emitido; da nota de A, o serviço recebe a empresa A, a nota e as quantidades por item.

Status: 🧪

## UC-FNFE-31 · O EPEC de uma empresa grava evento só nela · `must`

**Dado** a empresa A em EPEC **Quando** sai uma NF-e de A **Então** o único evento da nota é de A, e a empresa B
não ganha evento 110140.

Status: 🧪

---

## A NF-e da venda sai para o cliente, com o DIFAL (US-NFE-072 · R-NFE-036/037)

> **Âncora:** [US-NFE-072](../../../../memory/requisitos/NfeBrasil/SPEC.md) e a regra R-NFE-036 do
> SPEC do NfeBrasil (leiaute 4.00, grupo E do destinatário e `idDest`) e a R-NFE-037 (grupo NA, ICMSUFDest). Mora nesta tela porque a nota
> emitida aparece nesta lista. Coluna CU `—`: o SDD §6 do Fiscal não tem CU de emissão a partir da
> venda. Prova: `NfeDestinatarioDaVendaTest` (sem banco: contato como objeto, motor falso) e
> `NfeDifalNoXmlTest` (XML montado pelo `buildXml`, sem SEFAZ).

## UC-FNFE-32 · Cliente identificado vira o destinatário, e o destino chega ao motor · `must`

**Dado** uma venda de SC para um cliente com CNPJ, IE e endereço no RJ **Quando** sai a NF-e (modelo 55)
**Então** o destinatário leva o CNPJ só com dígitos, a IE, o código IBGE e a UF RJ, com `ind_ie_dest` 1;
cliente sem IE é 9 e não leva IE; o indicador cadastrado (2, isento) prevalece. O motor recebe a UF RJ,
`contribuinte` e a interna do RJ; um item de 1.000,00 sai com CFOP 6102 e o vNF continua 1.000,00.

Status: 🧪

## UC-FNFE-33 · Sem cliente identificado a nota é a de antes · `must`

**Dado** um contato sem CPF/CNPJ, ou a NFC-e **Quando** sai a nota **Então** não há destinatário do cadastro,
o motor é chamado como sempre (mesma UF, CFOP 5102) e o vNF é o total da venda. UF inválida no cadastro
mantém a operação interna.

Status: 🧪

## UC-FNFE-34 · Venda a não contribuinte de outra UF leva o DIFAL na nota · `must`

**Dado** um item de 1.000,00 de SC para não contribuinte no RJ, ICMS interestadual 12%, interna do RJ 20% e
FCP 2% **Quando** sai a NF-e **Então** o item leva o grupo `ICMSUFDest` com base 1.000,00, interna 20,0000,
interestadual 12,00, partilha 100, DIFAL 80,00 e FCP 20,00; o `ICMSTot` soma 80,00 e 20,00; o vNF fica
1.000,00 (R-NFE-037).

Status: 🧪

## UC-FNFE-35 · Contribuinte, ou mesma UF, não leva DIFAL · `must`

**Dado** o mesmo item vendido a um contribuinte no RJ, ou a um cliente de SC **Quando** sai a NF-e **Então**
o item não leva `ICMSUFDest` e o total do grupo fica como antes.

Status: 🧪

## UC-FNFE-36 · Sem a interna do destino a nota é recusada com a saída · `must`

**Dado** a venda a não contribuinte no RJ e a interna do RJ não cadastrada na tabela por UF **Quando** pede a
NF-e **Então** a emissão é recusada com "Alíquota interna de RJ não cadastrada. Peça ao contador para
preencher em Tributação."; com a interna, com cliente contribuinte, na mesma UF ou sem cliente, não recusa.

Status: 🧪

## UC-FNFE-136 · Empresa do Simples e do MEI vende para pessoa física de outro estado · `must`

**Dado** uma empresa do Simples (CRT 1) ou MEI (CRT 4) com CFOP 5102 na Configuração padrão e uma venda de 1.000,00
a uma pessoa física do PR, com ou sem a tabela do estado preenchida **Quando** sai a NF-e **Então** a nota passa no
leiaute oficial com CFOP 6108 (no MEI, 6102, o único que a SEFAZ aceita), sem o grupo `ICMSUFDest` e com vNF 1.000,00. Para contribuinte o CFOP é 6102. Venda
dentro do estado, NFC-e e CFOP escolhido na regra ou na operação saem como estão (R-NFE-048; NT 2025.002, regra NA01-20, exceção 12; rejeição 733; NT 2024.001, regra N12a-90, rejeição 337).

Status: 🧪 (`NfeSimplesOutroEstadoTest`)

## UC-FNFE-137 · O DIFAL continua onde é devido · `must`

**Dado** a mesma venda, com o estado marcado pelo contador como cobrador do Simples, ou uma empresa do regime normal
**Quando** sai a NF-e **Então** o item leva o grupo `ICMSUFDest` com a interestadual do Senado: 12% e 75,00 no produto
nacional, 4% e 155,00 no importado. No regime normal, sem a interna do destino a nota segue recusada com a saída.

Status: 🧪 (`NfeSimplesOutroEstadoTest`)

## UC-FNFE-138 · Item isento ou não tributado para pessoa física de outro estado · `must`

**Dado** um item com CST 40 ou 41, ou CSOSN 103, 300 ou 400, vendido a pessoa física do PR, com a tabela do estado preenchida
**Quando** sai a NF-e **Então** o item não leva o grupo `ICMSUFDest`, a nota passa no leiaute oficial e o vNF não muda.

Status: 🧪 (`NfeSimplesOutroEstadoTest`)

## UC-FNFE-139 · Empresa acima do sublimite do Simples · `must`

**Dado** uma empresa com CRT 2 **Quando** sai a nota **Então** o ICMS vai com o CST e a alíquota da tributação cadastrada, e o
DIFAL é o do regime normal (1.000,00 de SC para o PR: ICMS 120,00 e DIFAL 75,00). A base do ICMS é 1.000,00. Se ela só tem CSOSN, a nota sai como antes, e a conferência da Tributação avisa que falta o CST (rejeição 591 onde o estado a aplica).
**E** a devolução ao fornecedor repete o CST e o ICMS da nota dele, a remessa sem venda leva o CST da operação, e a natureza com base reduzida calcula sobre a base reduzida.

Status: 🧪 (`NfeSimplesOutroEstadoTest` · `NfeAcimaDoSublimiteTest`)

## UC-FNFE-150 · O cliente devolve venda de antes do sublimite · `must`

**Dado** uma venda autorizada com CSOSN e a empresa hoje com CRT 2 **Quando** sai a NF-e de devolução **Então** o ICMS vai com
CST: 101, 102, 201, 202 e 900 viram 90; 103 vira 40; 203 vira 30; 300 e 400 viram 41; 500 vira 60. Os valores continuam os da
venda, pela fração: sem ICMS na venda, sem ICMS na devolução; 13,61 de ST voltam em 6,81 e 6,80. O texto da nota diz que a
venda saiu com CSOSN e quanto do crédito do Simples voltou. No Simples comum sai como antes, e no regime normal segue recusada.

A conferir com o contador: o CST 90 sem destaque é leitura nossa; não achamos consulta do estado sobre este caso.

Status: 🧪 (`NfeAcimaDoSublimiteTest`), NASCE SEM RUN: sem veredito no manifesto ainda

## UC-FNFE-147 · Acima do sublimite, toda nota segue o que a tela mostra · `must`

**Dado** uma empresa com CRT 2 **Quando** sai a remessa, a consignação, a importação ou a nota da cobrança recorrente **Então** o ICMS vai com
o CST da natureza, da regra ou da Configuração padrão, o mesmo que a tela mostra.
**E** a natureza que ninguém conferiu com o CST para a nota, com o motivo.

Status: 🧪 (`NaturezaAcimaDoSublimiteTest` · `NfeSimplesOutroEstadoTest`)

## UC-FNFE-140 · A nota da cobrança recorrente para outro estado · `must`

**Dado** uma fatura recorrente paga de 1.000,00, de cliente de outro estado, com CFOP 5102 na Configuração padrão **Quando** sai a
NF-e **Então** ela segue a conta da venda: Simples 6108, MEI 6102 e regime normal 6108 com DIFAL de 75,00. Para contribuinte, 6102 e a
inscrição do cadastro. Dentro do estado a nota sai como antes.

Status: 🧪 (`NfeSimplesOutroEstadoTest`)

## UC-FNFE-141 · O código da cidade é sempre do estado · `must`

**Dado** um cliente de Tubarão/SC sem o código no cadastro e, na tabela de cidades, uma linha "TUBARÃO/SC" com 5300109, que não é de SC
**Quando** sai a NF-e **Então** o cMun é 4218707. A mesma regra vale para a cidade da empresa, a NFS-e, o MDF-e e o CT-e.

Status: 🧪 (`CidadeDaNotaTest`)

## UC-FNFE-142 · Cidade que não é do estado · `must`

**Dado** um cliente com a cidade Curitiba e o estado SP **Quando** a empresa de SC pede a NF-e **Então** ela para antes de reservar o
número e diz o que corrigir. **Dado** Curitiba com o estado SC, o mesmo da empresa **Então** a prévia avisa que a nota sai com a cidade da
empresa. Exterior mantém 9999999.

Status: 🧪 (`CidadeDaNotaTest`)

## UC-FNFE-143 · Conferir as cidades erradas · `must`

**Dado** linhas da tabela com código de outro estado **Quando** roda `fiscal:conferir-cidades` **Então** mostra as linhas e quantas
notas saíram assim, por empresa e sem nome de cliente, e nada é gravado. Com `--gravar`, só depois do sim.

Status: 🧪 (`CidadeDaNotaTest`)

## UC-FNFE-144 · Pedido do cliente na venda · `must`

Com a função "pedido" ligada em Fiscal › Configuração, Nova venda e Editar venda mostram o campo "Pedido do cliente"
(15 letras ou números, o limite da NF-e). O texto fica na coluna que a empresa escolheu e vai em cada item da nota.
Tela que não manda o campo não apaga o gravado. Com a função desligada, o campo não aparece e nada é gravado.

Status: 🧪 (`VoltaNaDemonstracaoTest`)

## UC-FNFE-145 · Avisos do cadastro do cliente na prévia · `should`

Cliente sem CPF nem CNPJ, ou com CEP incompleto: a prévia da NF-e diz o que falta e não deixa confirmar, antes de gastar o
número, porque a assinatura recusaria. Venda no nome do consumidor: pede para escolher o cliente ou usar a NFC-e, que sai sem ele.
Estado por extenso ("Paraná") não é aviso nem recusa: a nota leva a sigla (UC-FNFE-154).

Status: 🧪 (`VoltaNaDemonstracaoTest`)

## UC-FNFE-151 · A nota segue a regra da venda · `must`

Dado quem só vê as próprias vendas, quando pede a prévia, a separação, a lista, a situação, a DANFE, o XML, o e-mail ou a
emissão (NF-e, NFC-e ou NFS-e), então só alcança as vendas que a lista mostra a ela, mais a que ela mesma lançou no caixa e o
reparo que ela vê. A de outra pessoa responde como venda que não existe. Quem vê as notas da empresa no painel Fiscal segue
lendo a nota emitida, mas não monta nem emite a de venda alheia. Quem não é limitado nas vendas não muda.

Status: 🧪 (`AlcanceDaNotaTest`)

## UC-FNFE-152 · A venda não fica sem nota quando a nova é recusada · `must`

Dada uma venda com nota rejeitada, denegada ou sem resposta, quando a pessoa retransmite ou emite de novo e a nova não pode
sair, então a recusa vem antes e a antiga continua na venda, sem gastar número. Vale para venda não fechada ou zerada, falta do
NCM padrão, item de serviço, cliente sem documento ou com CEP incompleto, cidade que não é do estado, certificado que falta ou
venceu, dados da empresa que faltam e outra emissão da mesma venda em andamento. A pergunta à SEFAZ vem primeiro: a nota que
ela já autorizou é reconhecida, qualquer que seja o cadastro de hoje. Quando nada impede, a antiga sai e a nova entra.

Status: 🧪 (`RetransmitirSemPerderANotaTest`)

## UC-FNFE-153 · A recusa do Retransmitir diz o motivo e o que fazer · `must`

Dada uma nota recusada, quando a pessoa confirma o Retransmitir e o sistema não deixa a nota sair, então a janela troca a
pergunta pelo mesmo motivo e pelo mesmo botão que o Emitir mostra na gaveta da venda, e a nota continua aberta. Vale nas duas
gavetas da nota, no ↻ da linha do Painel e no "Corrigir o cliente e enviar". Quando ninguém previu o erro, o botão avisa a
equipe. A frase sem motivo fica só para a nota sem venda.

Status: 🧪 (`RetransmitirSemPerderANotaTest`, `fiscal-retransmitir-recusado.test.tsx`)

## UC-FNFE-146 · O mês certo no painel e no SPED · `should`

O painel mostra o mês que o servidor contou. No SPED, os meses anteriores aparecem como "Mês fechado": o sistema não
registra a entrega, então não diz que entregou. Os quadros de arquivo de exemplo e de validação são só da equipe do sistema.

Status: 🧪 (`VoltaNaDemonstracaoTest`)

## UC-FNFE-154 · O sistema não inventa endereço de cliente · `must`

**Dado** um cliente sem rua, bairro, cidade ou sigla do estado no cadastro **Quando** peço a NF-e, pela venda, em lote, pelo Retransmitir, pela
fatura recorrente, pelo rascunho da loja, pelo CT-e ou pelo pedido do marketplace **Então** ela é recusada antes de gastar o número, a frase diz tudo o que falta de uma vez e o
botão abre o cadastro dele. **Dado** o endereço completo **Então** a nota leva o que está no cadastro; sem o número da casa, vai SN. A NFC-e não
leva endereço e sai como antes. Nota já autorizada não muda.

O botão abre na aba Endereço, com o campo que falta em foco (UC-CIDX-57). **Dado** o estado por extenso ("Santa Catarina") **Então** a nota leva a
sigla e o cadastro não muda; o que não é estado ("XX", "Santa Cat.") recusa. **Dado** o bairro escrito no complemento **Então** a nota recusa e diz
para escrever no campo Bairro: o complemento pode ser "Sala 2", e o sistema não adivinha.

**Dado** um cliente que veio do Delphi, com rua, bairro e CEP nas colunas da carga (`rua`, `bairro`, `cep`) **Então** a nota, a prévia, a devolução, a
fatura, o rascunho da loja e o "Pronto para faturar" leem de lá. Nada é copiado no cadastro.

Vale um endereço inteiro, nunca a mistura dos dois formatos. **Dado** a rua de hoje vazia **Então** vale a carga. **Dado** a rua de hoje
preenchida **Então** vale o de hoje, e a carga só completa bairro, CEP e número se for a mesma rua, sem olhar acento, caixa e pontuação.
**Dado** ruas diferentes ("Av. Nova, 500", em Criciúma, e "Rua Velha, 77, Oficinas", em Tubarão) **Então** a nota recusa e pede o que falta. O
número é uma coluna só nos dois formatos: com ruas diferentes ela pede "o número (ou S/N)", porque não dá para saber de qual rua ele é.

Por quê: até 31/12/2026 a nota saía com a rua "NAO INFORMADO" e o bairro "CENTRO", e sem o estado usava o da empresa.

Status: 🧪 (`EnderecoDoClienteTest`)

## UC-FNFE-49 · O ICMS-ST vai na nota e soma no valor total · `must`

**Dado** um item de 1.000,00 de SC para contribuinte no RJ, regra CST 10, ICMS 12%, MVA 40% e interna do RJ 18%
**Quando** sai a NF-e **Então** o ICMS10 leva base ST 1.400,00, MVA 40, alíquota ST 18 e ST 132,00; o total leva
vBCST 1.400,00 e vST 132,00; o vNF e o pagamento são 1.132,00 (regra W16 do leiaute). Com CSOSN 202, idem.

Status: 🧪

## UC-FNFE-50 · Regra com MVA e CST sem ST é recusada · `must`

**Dado** a mesma regra com CST 00 **Quando** pede a NF-e **Então** é recusada com "não leva ST — ajuste a regra em
Tributação".

Status: 🧪

## UC-FNFE-55 · Destinatário informado por quem emite vence o cliente da venda · `must`

**Dado** uma NF-e (modelo 55) emitida com um destinatário informado (ex. o comprador de um pedido de
marketplace), com as chaves de `contacts` **Quando** sai a nota **Então** o destinatário é o informado,
com CPF só com dígitos, a UF dele e `ind_ie_dest` 9 quando não há IE; informado sem CPF/CNPJ, a emissão
recusa em vez de sair para o consumidor anônimo. Âncora: R-NFE-046 / US-NFE-075.

Status: 🧪

## UC-FNFE-56 · CFOP informado por quem emite vence o da regra · `must`

**Dado** uma NF-e emitida com um CFOP informado **Quando** os itens são montados **Então** todos saem com
esse CFOP e o resto do item fica igual; CFOP fora de 4 dígitos de 1xxx a 7xxx recusa. O valor do CFOP é
de quem chama. Âncora: R-NFE-046 / US-NFE-075.

Status: 🧪

## UC-FNFE-57 · Venda bonificada sai como nota de bonificação · `must`

**Dado** uma venda com `sub_type` `bonificacao` **Quando** sai a NF-e (modelo 55) **Então** todos os itens
levam CFOP 5910 (destinatário da mesma UF) ou 6910 (outra UF), a natureza é BONIFICACAO e o pagamento é
tPag 90 com vPag 0; itens, vProd e vNF são os da venda, e a tributação também, salvo quando a empresa
cadastrou a operação `bonificacao` (UC-FNFE-59). CFOP informado por quem chama ainda
vence; destino exterior recusa. Âncora: R-NFE-047 / US-NFE-077 (pedido P-154).

Status: 🧪

## UC-FNFE-58 · Bonificação não sai em NFC-e · `must`

**Dado** uma venda bonificada **Quando** se pede a NFC-e (modelo 65) **Então** a emissão recusa com
"emita NF-e (modelo 55)", e a NFC-e automática do PDV não é disparada para ela; venda sem esse
`sub_type` segue o fluxo de antes. Âncora: R-NFE-047 / US-NFE-077.

Status: 🧪

## UC-FNFE-59 · Bonificação usa a regra da operação dela · `must` `[V0]`

**Dado** uma empresa com a operação fiscal `bonificacao` cadastrada e regras dela por NCM **Quando** sai a
NF-e de uma venda bonificada **Então** cada item tributa pela regra da operação. Sabor Brasil (Delphi,
natureza 992 "BONIFICAÇÃO SEM ST", medido 2026-10-29): o condimento sai CST 10 / 5910 sem ICMS e sem ST
(52 itens no Delphi, 0 com ICMS), enquanto a venda do mesmo item leva ICMS 120,01 sobre 1.000,00; o
desidratado mantém CST 20 com redução de 61,11% (base 388,90, ICMS 70,00). Sem a operação cadastrada,
tudo segue o UC-FNFE-57. Teste: `NfeBonificacaoSemStTest`. Âncora: R-NFE-047 · P-154 · item 2 do plano
Sabor Brasil.

Status: 🧪

## UC-FNFE-60 · Operação sem regra para o NCM cai na regra da venda · `must` `[V0]`

**Dado** a operação `bonificacao` sem regra para um NCM ou um regime (o Simples do Sabor Brasil não tem
bonificação no Delphi) **Quando** sai a nota **Então** o item tributa pela regra da venda (CSOSN 400), nunca
pelo default genérico da empresa. CSV que cita uma operação que a empresa não cadastrou falha a linha e
não grava regra solta. Teste: `NfeBonificacaoSemStTest`. Âncora: R-NFE-020d (operação do próprio business).

Status: 🧪

## UC-FNFE-61 · O código de barras do produto vai para o cEAN, quando é GTIN válido · `must` `[V0]`

**Dado** um produto com código de barras cadastrado (o SKU da variação, onde o UltimatePOS guarda o
EAN) **Quando** sai a nota **Então** `cEAN` e `cEANTrib` levam esse código, se o dígito verificador e o
prefixo GS1 conferem; código inválido ou ausente segue como `SEM GTIN`, como antes — GTIN errado
rejeita a nota na SEFAZ. Teste: `NfeCestGtinNoXmlTest`. Âncora: leiaute NF-e campos I03/I12
(NT 2017.001) · pedido [F] 2026-11-04 (Sabor Brasil).

Status: 🧪

## UC-FNFE-62 · O CEST do produto vai para o item da nota · `must` `[V0]`

**Dado** um produto com CEST de 7 dígitos no cadastro **Quando** sai a nota **Então** o item leva a tag
`CEST` logo depois do NCM; sem CEST (ou com CEST fora do formato), a tag não vai e o aviso fiscal de
"ST sem CEST" segue apontando a falta. Teste: `NfeCestGtinNoXmlTest`. Âncora: Convênio ICMS 142/2018
cláusula 3ª · pedido [F] 2026-11-04 (Sabor Brasil).

Status: 🧪


## UC-FNFE-63 · Cancelar, CC-e e retransmitir só alcançam nota da própria empresa · `must` `[T0]`

**Dado** uma nota da empresa da sessão e outra de outra empresa **Quando** o usuário pede cancelar,
carta de correção ou retransmitir pela id da nota da outra empresa **Então** a nota não é achada
(404) e nada chega ao serviço da SEFAZ; a mesma ação na nota da própria empresa chega ao serviço com
a empresa da sessão. Âncora: CU-FISC-12 (isolamento) · ADR 0093. Teste:
`AcoesEscritaEntreEmpresasTest` (3). Achado da auditoria do Fiscal de 2026-11-05 (lote 2.1): só havia
teste de validação dessas rotas.

Status: 🧪

## UC-FNFE-64 · Inutilizar usa a empresa da sessão · `must` `[T0]`

**Dado** um pedido de inutilização com `business_id` de outra empresa no corpo **Quando** o controller
o envia ao serviço **Então** vai a empresa da sessão; o corpo não escolhe a empresa. Âncora: CU-FISC-10
· CU-FISC-12. Teste: `AcoesEscritaEntreEmpresasTest`.

Status: 🧪

## UC-FNFE-65 · Retransmitir só aceita nota rejeitada, denegada ou com erro de envio · `must`

**Dado** uma nota da empresa `autorizada`, `cancelada` ou `pendente` **Quando** o operador pede a
retransmissão **Então** a tela volta com o erro que diz o status atual, o serviço da SEFAZ não é chamado
e a nota não muda. Com `rejeitada`, `denegada` ou `erro_envio`, a mesma ação chega ao serviço. Âncora:
CU-FISC-10 (a whitelist do `AcoesController::retransmitir`). Teste: `AcoesEscritaEntreEmpresasTest`
(caminho de runtime; o `UC-FNFE-09` segue provando a whitelist do Service).

Status: 🧪

## UC-FNFE-66 · A lista deferida filtra por aba, situação e busca · `must` `[T0]`

**Dado** NF-e e NFC-e da empresa, uma delas rejeitada com motivo, e uma NF-e da vizinha **Quando** a lista
deferida é montada **Então** o tipo NF-e traz só modelo 55, da mais nova para a mais antiga, o tipo NFC-e
só o 65, e "Todos os tipos" (o padrão desde 2026-12-01, quando a fileira de abas virou a caixa de tipo do
protótipo) traz os dois juntos; a situação "rejeitadas" ou "autorizadas" separa as notas; a busca acha pelo número e pelo motivo
da rejeição; a nota da vizinha nunca aparece; e a página tem 50 linhas. Âncora: CU-FISC-01 · CU-FISC-12.
Teste: `NfeCockpitMultiTenantTest`.

Status: 🧪

---

## A NF-e de devolução sai da devolução de venda registrada (onda 1 do protótipo Devolução V3.2)

> **Âncora:** [RUNBOOK-sell-return-add §6.2](../../../../memory/requisitos/Sells/RUNBOOK-sell-return-add.md)
> onda 1 (protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html`) · R-NFE-026/027 do SPEC do NfeBrasil
> (a base e as alíquotas vêm da nota de origem) · CU-DEV-03 de `memory/requisitos/Sells/CASOS-USO-DEVOLUCAO.md`
> (a segunda devolução substitui a primeira — por isso a NF-e é ação própria e declara só o saldo).
> Rota `POST /fiscal/acoes/venda-devolucao/{sellReturn}/nfe`, atrás de `nfebrasil.devolucao_pela_venda`
> (nasce `false`). Teste: `AcoesDevolucaoDaVendaTest`, sem banco.

## UC-FNFE-73 · A quantidade devolvida de cada linha vira a quantidade do item da NF-e · `must` `[V0]`

**Dado** uma venda com duas linhas e NF-e autorizada **Quando** a devolução registra 4 da primeira e 0 da
segunda **Então** a NF-e de devolução declara o item 1 com 4 e não leva o item 2.

Status: 🧪

## UC-FNFE-74 · Declara só o saldo ainda não declarado · `must` `[V0]`

**Dado** uma devolução registrada de 6 e uma NF-e de devolução anterior com 4 do mesmo item **Quando**
a NF-e é pedida de novo **Então** declara 2.

Status: 🧪

## UC-FNFE-75 · Devolução reduzida depois da NF-e é recusada · `must` `[V0]`

**Dado** uma NF-e de devolução com 4 **Quando** a devolução registrada passa a 3 **Então** a emissão é
recusada com a mensagem para corrigir pela tela do Fiscal; nada é compensado.

Status: 🧪

## UC-FNFE-76 · Item da nota diferente da linha da venda recusa · `must` `[V0]`

**Dado** que a nota não guarda `sell_line_id` **Quando** o código do produto, a quantidade ou o número
de itens da nota não batem com as linhas da venda **Então** a emissão é recusada e manda para a tela do
Fiscal; com as linhas certas, passa (controle positivo).

Status: 🧪

## UC-FNFE-77 · Sem nada a declarar a NF-e não sai · `must`

**Dado** que tudo o que foi devolvido já está em NF-e de devolução **Quando** a NF-e é pedida **Então**
nada é emitido.

Status: 🧪

## UC-FNFE-78 · 4 de 10 unidades devolvem 4/10 do produto e do ICMS · `must` `[V0]`

**Dado** uma venda de 10 un a 10,00 com ICMS 18% (produto 100,00, ICMS 18,00) **Quando** voltam 4
**Então** o item sai com quantidade 4, produto 40,00, base 40,00, ICMS 7,20, CFOP 1202 e total 40,00
(conta à mão no teste).

Status: 🧪

## UC-FNFE-79 · Com a flag desligada a rota responde 404 · `must`

**Dado** `nfebrasil.devolucao_pela_venda = false` **Quando** a rota é chamada **Então** 404, antes da
permissão e do banco.

Status: 🧪

## UC-FNFE-80 · Sem `fiscal.nfe.acoes` a emissão é recusada · `must` `[T0]`

**Dado** a flag ligada e um usuário sem a permissão **Quando** pede a NF-e **Então** 403.

Status: 🧪

## UC-FNFE-81 · Com lista de empresas, a rota só existe para a empresa listada · `must` `[T0]`

**Dado** a flag ligada com `NFEBRASIL_DEVOLUCAO_PELA_VENDA_BIZ` listando uma empresa **Quando** outra
empresa chama a rota **Então** 404; a empresa listada passa da flag (controle positivo). É o que deixa
fazer o smoke em uma empresa só, sem ligar para todas. Lista vazia = todas.

Status: 🧪

---

## Boleto pago emite a NF-e (US-RB-044 · UC-FLX-26)

> **Âncora:** [US-RB-044](../../../../memory/requisitos/RecurringBilling/SPEC.md) (*"Listener InvoicePaid
> em NfeBrasil — emissão automática NFe55 + DANFE + e-mail"*, `done`) e o `CU-RB-09` do
> [SDD da cobrança recorrente §6](../../../../memory/requisitos/RecurringBilling/SDD-cobranca-recorrente-v1.0.md)
> — e o UC-FLX-26 do catálogo de fluxos (*"Boleto pago emite a NF-e · Pago → emite a NF-e sem ninguém
> clicar"*, estado `producao`). Código conferido, não usado como fonte:
> `Modules/NfeBrasil/Listeners/EmitirNFeAoReceberPagamento.php` e `NfeService::emitirParaInvoice`.
>
> **Por que mora nesta tela:** o fluxo não tem tela própria, e o SDD da cobrança recorrente declara o
> `CU-RB-09` *"fora da fronteira deste módulo — o listener vive em `Modules/NfeBrasil/`"* (§6, tabela
> dos CU sem `casos.md`). A regra do mesmo SDD é que fluxo sem tela fica no `casos.md` da tela **do
> artefato que ele produz** — a NF-e emitida aparece nesta lista. Criar arquivo paralelo seria tipo
> novo ([ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md) D-B).
>
> **Força do veredito, declarada:** `EmitirNFeAoReceberPagamentoTest` não está na lista da lane
> `nfebrasil-pest` (MySQL); entra pela matriz da `modules-pest` (`vendor/bin/pest Modules/NfeBrasil/Tests`,
> SQLite em memória) e pula inteiro quando a tabela `rb_invoices` não existe. Se ele executa ou pula
> naquela lane não foi medido aqui: o `🧪` diz que o teste cita o UC, não que ele rodou — ler a
> contagem de *assertions* no JUnit antes de subir para ✅.

## UC-FNFE-21 · Fatura paga emite a NF-e sem ninguém clicar · `must`

Status: 🧪 (`EmitirNFeAoReceberPagamentoTest` — `UC-FNFE-21 · …`, 4 casos)

**Dado** a chave `nfebrasil.auto_emission_on_invoice_paid` ligada e a fatura `INV-…` de 199,90 paga
**Quando** a cobrança recorrente dispara `InvoicePaid` **Então** o listener (registrado pelo
`NfeBrasilServiceProvider`, na fila `nfe`, nunca síncrono) acha a fatura pela empresa + número do
documento e pede **uma** emissão a partir dela; autorizada (cStat 100), dispara `NFeAutorizada` — que é o
que leva o DANFE por e-mail. Rejeitada (cStat 225): a emissão fica gravada como rejeitada e `NFeAutorizada`
**não** sai.

## UC-FNFE-82 · Recorrência: a nota da fatura paga sai só se o plano estiver marcado com nota · `must` `[T0]`

Status: 🧪 (`RecorrenciaNotaDoPlanoTest` — `UC-FNFE-82 · …`, 5 casos; verdes no CT 100 em 2026-12-11, e o caso "Sem nota" reprova no código anterior)

A recorrência **não cria venda**: cada ciclo é uma **fatura** (`rb_invoices`). [W] 2026-12-11: *"se tiver
marcado o envio de nota deveria tirar a nota e enviar"*. **Dado** a emissão automática ligada (chave
`nfebrasil.auto_emission_on_invoice_paid` + empresa com `auto_emission_enabled`) e uma fatura paga de
assinatura **Quando** chega `InvoicePaid` **Então** o campo **Nota fiscal** do plano (`rb_plans.fiscal_type`) decide:
`nfe` → pede **uma** emissão a partir da própria fatura (e a autorização manda DANFE + XML ao e-mail do cliente
da fatura, `EnviarDanfePorEmail`); `none` ("Sem nota") → nenhuma nota; `nfse` → nenhuma NF-e de produto (a
nota é a NFS-e). Fatura **avulsa** (sem assinatura) segue emitindo como antes. **[T0]** o número de documento
de uma fatura da empresa 99 não é achado por um evento da 98 — nenhuma nota sai.

> Medido em produção (só leitura, 2026-12-11): os 161 planos estão como `none` e nenhuma NF-e saiu de fatura
> em 90 dias — a regra não muda nada do que acontece hoje; passa a valer quando o plano for marcado.
> **Backlog sem id:** plano `nfse` fora do módulo Associações não tem quem emita a NFS-e da fatura paga.

## UC-FNFE-83 · A NF-e da venda vai ao cliente da venda com DANFE, XML e os boletos anexados · `must` `[T0]`

Status: 🧪 (`NotaDaVendaLevaBoletoTest` — `UC-FNFE-83 · …`, 5 casos; verdes no CT 100 em 2026-12-11, e 4 deles reprovam no código anterior)

[W] 2026-12-11: *"sempre que envia a nota e for boleto vai junto"* · anexo · nada que expire · o e-mail da nota
vai sempre. **Dado** uma NF-e de **venda** autorizada (a emissão grava `metadata.origem = venda`) **Quando** sai o
e-mail do DANFE **Então** ele vai ao e-mail do **cliente da venda** (antes era procurado em `rb_invoices` pelo id
da venda e não chegava a ninguém) com `DANFE.pdf`, `<chave>.xml` e o PDF de cada boleto **em aberto** da venda
(`emitida`/`vencida`; pago e cancelado não vão), com vencimento, valor e linha digitável no corpo. Boleto CNAB:
PDF lido do arquivo da própria empresa. Boleto sem PDF: vai a linha digitável e o aviso "PDF indisponível" — a
nota vai mesmo assim. Vai também a quem recusou avisos por e-mail (obrigação de entregar o XML). Nota de
fatura recorrente, ou emitida antes desta mudança, segue o caminho da fatura e não procura boleto de venda.
**[T0]** boleto de outra empresa (99) com o mesmo id de venda não vai; caminho CNAB fora de
`cnab-boletos/biz-{empresa}/` não é lido.

> Ainda não coberto aqui (US-FIN-091): boleto das **parcelas** (`fin_titulo` da venda) entra pela mesma consulta,
> mas o teste só monta cobranças da própria venda; o boleto **nascer** na nota (CU-BJ-03); NFS-e (CU-BJ-04).

## UC-FNFE-84 · O número da carta de correção vem do servidor · `must`

Status: 🧪 (`OndaETelasFiscaisTest` — `UC-FNFE-84 · …`, 2 casos; `AcoesControllerTest` — corpo vazio só cobra o texto; `fiscal-cockpit-acoes-nota.test.tsx` — a tela manda só o texto)

Auditoria 2026-12-11, A1: a tela mandava sempre `n_seq_evento = 1`, e o serviço é idempotente por
(nota, número) — a 2ª carta de correção da mesma nota devolvia a 1ª e nada ia à SEFAZ. **Dado** uma nota
autorizada com a carta nº 1 autorizada (e uma nº 2 rejeitada) **Quando** a pessoa manda outra carta **Então** o
servidor usa o nº 2 (`NfeCartaCorrecaoService::proximaSequencia`: maior autorizada + 1; rejeitada e outra empresa
não contam), e a mensagem diz o número. Com 20 cartas autorizadas, a 21ª é recusada antes de chamar o serviço
("limite da SEFAZ"). O campo `n_seq_evento` ainda é aceito (tela antiga em cache), mas não decide nada.

## UC-FNFE-85 · "Rejeitadas" inclui a nota que nem chegou à SEFAZ · `must` `[T0]`

Status: 🧪 (`OndaETelasFiscaisTest` — `UC-FNFE-85 · …`)

**Dado** notas `rejeitada`, `erro_envio`, `enviando` e `autorizada` da empresa 98, e uma `erro_envio` da 99
**Quando** a lista filtra "Rejeitadas" **Então** vêm a rejeitada e a com erro de envio (o cartão do gerente
"nota rejeitada" conta as duas, e antes a `erro_envio` não aparecia em chip nenhum); "Processando" traz
`pendente` e `enviando`; a da 99 não aparece. Os contadores dos chips usam as mesmas listas.

## UC-FNFE-86 · `?nota={id}` abre a gaveta daquela nota, só se for da empresa · `must` `[T0]`

Status: 🧪 (`OndaETelasFiscaisTest` — `UC-FNFE-86 · …`, 2 casos, um pela rota HTTP; `fiscal-onda-e-telas.test.tsx`)

É o destino do cartão "nota rejeitada" do gerente (Forja, `TelaDoCartao`, UC-MOTOR-377). **Dado**
`/fiscal/nfe?status=rejeitadas&nota={id}` **Quando** o id é de uma nota da empresa da sessão **Então** a tela
recebe `notaFoco` com a linha da nota e abre a gaveta dela já com as ações (corrigir, retransmitir), mesmo que
ela não esteja na primeira página. Id de outra empresa (99), zero ou inexistente: `notaFoco = null`, a tela abre
normal. Sem `fiscal.nfe.view`, a mesma URL dá 403.

## UC-FNFE-87 · Inutilizar números pede conferência antes de enviar · `must`

Status: 🧪 (`fiscal-onda-e-telas.test.tsx` — `UC-FNFE-87 · …`)

Auditoria 2026-12-11, A3: um clique inutilizava a faixa, e isso não tem volta. **Dado** a faixa 120 a 125 da
série 1 **Quando** a pessoa clica "Revisar e inutilizar" **Então** a tela mostra "Vai inutilizar 6 números, do 120
ao 125, da série 1" e não envia nada; o botão "Inutilizar 6 números" só libera depois de marcar "Entendi que não
tem volta", e aí envia uma vez, com a faixa conferida.

## UC-FNFE-91 · A lista pagina, e nenhuma nota fica escondida · `must` `[T0]`

Status: 🧪 (`NfePaginacaoTest` — `UC-FNFE-91 · …`, 2 casos; `fiscal-nfe-paginacao.test.tsx`, 5 casos)

Antes de 2026-12-17 o servidor mandava as notas de 50 em 50 e a tela não tinha como pedir a página
seguinte: com mais de 50 notas no filtro, o operador só via as 50 mais novas. **Dado** mais notas da
empresa do que cabem numa página e uma nota da vizinha que a busca também acharia **Quando** o operador
pagina **Então** o rodapé mostra "N–M de T" com o total da empresa e "página / total"; Próxima e Anterior
pedem só a lista, com os mesmos filtros e a página nova (`?page=` na URL, então F5 e link reabrem a mesma
página); Anterior fica desligado na primeira e Próxima na última; a segunda página traz as notas que
faltaram, na mesma ordem; a vizinha não entra em nenhuma; e o tamanho da página é 8, 25 ou 50 (qualquer
outro valor volta a 50, o padrão). Trocar filtro volta para a primeira página.

## UC-FNFE-88 · A gaveta mostra Itens, Eventos SEFAZ e Auditoria da nota · `must` `[T0]`

Status: 🧪 (`NotaDetalheGavetaTest` — `UC-FNFE-88 · …`, 2 casos pela rota HTTP; `fiscal-nfe-drawer-detalhe.test.tsx`, 3 casos)

Comparação com o protótipo em 2026-12-17: a gaveta de produção parava em "Destinatário e operação", e o
`FxNotaDrawer` segue com Itens, Eventos SEFAZ e Auditoria. **Dado** uma nota da empresa aberta na gaveta
**Quando** ela abre **Então** a tela pede `GET /fiscal/nfe/{id}/detalhe` e mostra, depois do destinatário e
nessa ordem: os **itens** (nome, código, quantidade e valor do item), lidos do XML da nota quando ele existe e,
sem XML, das linhas da venda pela mesma conta do emissor, com o aviso "Da venda: a nota ainda não tem XML
autorizado"; os **eventos SEFAZ** da nota (tipo e número da carta, justificativa cortada em 200 caracteres,
data e cStat, sem autor, como na tela Eventos); e a **auditoria** da nota (quem, o quê e quando, vinda do
registro de alterações; sem usuário aparece "Sistema", e o texto da SEFAZ fica de fora). Seção sem registro
não aparece. Nota de outra empresa dá 404, evento gravado com outra empresa não entra, e sem
`fiscal.nfe.view` a rota dá 403. Se a busca falhar, a gaveta avisa e não mostra seção nenhuma.

## UC-FNFE-92 · A busca acha a nota pelo cliente, e a lista mostra quem é · `must` `[T0]`

Status: 🧪 (`NfeBuscaClienteTest` — `UC-FNFE-92 · …`, 2 casos)

Antes de 2026-12-17 a coluna "Cliente / chave" lia o cliente só de `metadata` da nota, e nenhuma emissão
grava esse campo: em produção a coluna saía "—" nas 21 notas, e a busca não achava por cliente. **Dado**
notas da empresa ligadas a vendas com cliente (um com razão social e CNPJ, outro com CPF), uma nota sem
venda e uma nota da vizinha com o mesmo CNPJ e nome parecido **Quando** o operador busca **Então** a busca
acha pela razão social, pelo nome, pelo CNPJ formatado ou só por parte dos dígitos, e pelo CPF; o número
continua achando; a nota da vizinha nunca aparece. E a coluna mostra a razão social (ou o nome), o
documento e a UF do cadastro do cliente da venda; nota sem venda segue "—". O que a nota trouxer em
`metadata` vale antes do cadastro.

## UC-FNFE-93 · Clicar no nome do cliente filtra a lista por ele · `must` `[T0]`

Status: 🧪 (`NfeBuscaClienteTest` — `UC-FNFE-93 · …`, 1 caso; `fiscal-nfe-cliente.test.tsx`, 4 casos)

**Dado** notas da empresa de um cliente com razão social, de outro cujo nome começa igual, uma nota sem
venda com o mesmo nome no `metadata` e uma nota da vizinha com cliente de mesmo nome **Quando** o operador
clica no nome do cliente numa linha **Então** a lista mostra só as notas cujo cliente, como a coluna mostra
(razão social, senão o nome), é exatamente aquele, sem abrir a gaveta; o nome parecido e a vizinha ficam
fora; aparece "Filtrando por cliente: <nome>" com o × que volta à lista inteira; e nota sem cliente ("—")
não tem o que clicar. O filtro vai na URL (`?cliente=`), então F5 e link mantêm.
## UC-FNFE-95 · "Jana sugere" diz o que fazer com a nota recusada, pela tabela oficial · `must` `[T0]`

Status: 🧪 (`NotaDetalheGavetaTest` — `UC-FNFE-95 · …`, 1 caso; `fiscal-nfe-jana-sugere.test.tsx`, 14 casos)

Até 2026-12-18 o quadro tinha um mapa escrito à mão que contradizia o selo da nota em 3 de 5 códigos
(o 220, "prazo de cancelamento", mandava inutilizar e retransmitir; o 691, chave divergente do EPEC, falava
em NCM; o 778, NCM inexistente, falava em CST/CFOP), e todos os botões ficavam desligados. **Dado** uma nota
que a SEFAZ não aceitou (rejeitada, denegada ou erro de envio) **Quando** o operador abre a gaveta **Então**
o quadro explica o código pela tabela oficial da SEFAZ e só mostra botão que faz alguma coisa: 778 abre o
produto do item apontado (`[nItem:N]`) e retransmite; 539 retransmite; 691 manda falar com o suporte; 709 (formato do
DANFE) e 716 (consumidor final) são campos que o sistema preenche, então só retransmite; 781 na NFC-e diz que
falta a habilitação da empresa, manda pedir ao contador e abre a venda na aba Fiscal para emitir NF-e no lugar, e na NF-e
(que não depende dela) manda retransmitir uma vez e, se repetir, falar com o suporte. Nota sem venda ligada
não mostra "Retransmitir", nem no quadro nem no rodapé: o servidor recusa. Na
denegada, diz de quem é a pendência: 301 é da empresa (fale com o contador, sem botão); 302 e 303 são do
cliente, com "Avisar por WhatsApp" e "Avisar por e-mail" abrindo a mensagem pronta para o operador conferir
e enviar, e "Abrir cadastro do cliente"; e sempre lembra que o número fica usado e que é preciso emitir nota
nova. O 220 não tem sugestão: é recusa de cancelamento e fica no evento, não na nota. O servidor só manda o
cliente da venda em nota recusada, da mesma empresa, e sem o celular ou o e-mail cujo canal o cliente
recusou (LGPD); sem canal, a gaveta diz por quê. Nada é enviado pelo sistema.

## UC-FNFE-96 · A nota não repete o selo, não mostra botão morto e respeita o tema · `should`

Status: 🧪 (`fiscal-nfe-drawer-status.test.tsx` — `UC-FNFE-96 · …`, 5 casos)

Medido em produção em 2026-12-22: "Baixar XML" e "Baixar DANFE" da gaveta ficavam sempre desligados com a dica
"em breve", embora a linha da lista já baixasse os dois; o motivo repetia palavra por palavra o selo ao lado; e
as janelas de Carta de correção, Cancelar, Retransmitir e Inutilizar tinham fundo branco fixo no tema escuro.
**Dado** uma nota autorizada **Quando** o operador abre a gaveta **Então** "Baixar XML" pede o arquivo daquela
nota (se o servidor recusar, a frase dele aparece ali) e "Baixar DANFE" abre o PDF. **Dado** uma nota sem
autorização **Então** os dois botões não aparecem e está escrito "XML e DANFE: só em nota autorizada."
**Dado** um motivo igual ao selo, sem contar acento e o "Rejeicao:" **Então** ele aparece uma vez só; com
informação a mais (`[nItem:1]`), continua. As quatro janelas usam o fundo e o texto do tema. Abertas de dentro
da gaveta, ficam na frente dela (abriam atrás, com o botão coberto). **Dado** o tema escuro **Quando** o operador
rola a gaveta **Então** o topo fica com o fundo do tema e o título da nota legível (era branco fixo). Na lista,
Cliente e Status repartem a largura, no lugar de Status fixo em 168px.

## UC-FNFE-89 · "Dá para cancelar" lista só as notas que ainda dá para cancelar · `must` `[T0]`

Status: 🧪 (`NfeCockpitMultiTenantTest` — `UC-FNFE-89 · …`)

**Dado** notas da empresa autorizadas dentro e fora do prazo de cancelamento (o do estado e do modelo,
UC-FNFE-02), uma rejeitada e uma autorizada da vizinha **Quando** o operador escolhe a situação "Dá para cancelar" (ou a
visão "Dá para cancelar") **Então** a lista traz só as autorizadas dentro do prazo, da mais nova para a mais
antiga; toda linha listada tem `cancelavel` verdadeiro pela regra da linha; a da vizinha não aparece; e o
número do chip é o total da lista. Antes de 2026-12-17 o servidor não filtrava essa situação: o contador
respeitava a janela e a lista vinha inteira.

## UC-FNFE-90 · Os filtros da lista são as visões salvas do protótipo · `must`

Status: 🧪 (`fiscal-nfe-visoes.test.tsx`, 5 casos)

**Dado** a lista de NF-e/NFC-e **Quando** ela abre **Então** a linha de chips "Visões salvas" mostra, nessa
ordem, Todas · Pra resolver hoje · Dá para cancelar · Aguardando SEFAZ · Só balcão (NFC-e), cada uma com o
contador da empresa; acende a visão cujo tipo e situação batem com os filtros; o clique numa visão fixa tipo e
situação e limpa a busca; tipo ou situação escolhidos nas caixas sem visão igual acendem "Filtro manual" com o
total da lista; e "Autorizadas" fica na caixa de situação ("Todos status · N"), como no protótipo.

## UC-FNFE-22 · Com a chave desligada, ou sem a fatura, nenhuma nota sai · `must`

Status: 🧪 (`EmitirNFeAoReceberPagamentoTest` — `UC-FNFE-22 · …`, 2 casos)

**Dado** a chave desligada (o padrão — `CU-RB-09` item 2) **Quando** a fatura `INV-2026-0001` de 199,90 é
paga **Então** o listener só registra "DISABLED" com o número da fatura e não chama a emissão. **Dado** a
chave ligada e um número de fatura que não existe (`INV-INEXISTENTE-9999`) **Então** registra aviso
"Invoice não encontrada" e também não emite.

## UC-FNFE-23 · SEFAZ fora não derruba o pagamento · `must`

Status: 🧪 (`EmitirNFeAoReceberPagamentoTest` — `UC-FNFE-23 · …`, 3 casos)

**Dado** a emissão falhando com "SEFAZ timeout" **Quando** a fatura paga chega ao listener **Então** o erro
é registrado ("NFe auto-emission falhou") e devolvido à fila, que tenta **3** vezes com **60 s** de
intervalo; esgotadas as tentativas, `failed()` registra o erro com o número da fatura. O pagamento já foi
creditado antes e não é desfeito (`CU-RB-09` item 3).

**Fora destes três (backlog, sem id):**

- `[BACKLOG]` **A mesma fatura paga duas vezes não gera duas NF-e.** O SPEC promete idempotência por
  `transaction_id = invoice.id`; o `emitir()` é idempotente por `transaction_id`
  (`NfeServiceIdempotenciaRetryTest`), mas nenhum teste passa a mesma fatura duas vezes pelo listener.
- `[BACKLOG]` **Fatura de outra empresa com o mesmo número não é emitida.** O listener filtra por
  `business_id` + `numero_documento`; nenhum caso usa duas empresas.
- `[BACKLOG]` **O teste rodar numa lane com `rb_invoices`** (a `nfebrasil-pest`, MySQL) — ver a força do
  veredito acima.
- O e-mail com DANFE + XML é o `EnviarDanfePorEmail` (US-NFE-044, `EnviarDanfePorEmailTest`), fora deste
  bloco.

## XML do mês vai ao contador (US-NFE-073 · R-NFE-038)

> **Âncora:** [US-NFE-073](../../../../memory/requisitos/NfeBrasil/SPEC.md) e a R-NFE-038. Mora nesta
> tela porque o pacote é feito das notas desta lista. Coluna CU `—`: o SDD §6 do Fiscal não tem CU do
> envio ao contador. Prova: `EnviarXmlContadorTest` (MySQL, tenants 98 e 99, storage e e-mail falsos).

## UC-FNFE-37 · O pacote leva as autorizadas e canceladas do mês, só da empresa · `must`

**Dado** a empresa com, em 09/2026, uma NF-e autorizada, uma cancelada e uma rejeitada, mais uma autorizada
em 10/2026 e uma do vizinho **Quando** monta o pacote de 2026-09 **Então** o ZIP tem 2 XML, a cancelada com
"-cancelada" no nome, e nenhuma das outras. Nota do mês sem XML no storage é contada à parte.

Status: 🧪

## UC-FNFE-38 · O contador recebe uma vez por mês · `must`

**Dado** contador cadastrado na empresa e no vizinho **Quando** roda o envio de 2026-09 duas vezes **Então** sai
um e-mail só, para o contador da empresa, com 1 XML; o envio fica registrado; o vizinho sem nota não recebe.

Status: 🧪

## UC-FNFE-39 · Sem contador, em dry-run ou com a chave desligada, nada sai · `must`

**Dado** a empresa sem contador **Quando** roda o envio **Então** nenhum e-mail sai. Em dry-run nada é enviado
nem gravado. O agendamento do dia 5 às 07:00 existe e só passa com `NFEBRASIL_ENVIO_XML_CONTADOR` ligada.

Status: 🧪

## UC-FNFE-94 · "Eventos" e "Enviar p/ contabilidade" no topo da lista · `must` `[T0]`

Status: 🧪 (`ContabilidadeEnvioTest` — `UC-FNFE-94 · …`, 5 casos pela rota HTTP; `fiscal-nfe-contabil.test.tsx`, 7 casos)

Até 2026-12-18 a lista não tinha os dois botões do protótipo, e o pacote ao contador (UC-FNFE-37 a 39)
só saía pelo agendamento mensal. A gaveta "Enviar p/ contabilidade" do Cockpit mostrava números fixos no
código, com o envio desligado. **Dado** a empresa com notas autorizadas, canceladas e rejeitadas no mês, um
contador cadastrado e uma vizinha com notas, contador e envio no mesmo mês **Quando** o operador abre a
gaveta **Então** ela mostra a competência (o mês anterior por padrão, até seis meses atrás), a pré-checagem
(notas que entram, rejeitadas que ficam fora com atalho para a lista filtrada, certificado e contador), o
conteúdo (NF-e, NFC-e, canceladas) e o histórico de envios por e-mail, tudo só da empresa. "Baixar pacote
(ZIP)" e "Enviar por e-mail" confirmam antes o que sai do sistema. O ZIP leva só os XML da empresa. O e-mail
vai ao contador da empresa e fica no histórico; o mesmo mês só sai de novo quando a confirmação, que mostra
a data do envio anterior, pede o reenvio. Quem só vê a lista não baixa nem envia; sem contador, só o ZIP. O
botão "Eventos" leva à timeline e mostra o total que ela abre (eventos e faixas inutilizadas dos últimos 30
dias, da empresa). A mesma gaveta serve ao Cockpit, cujo selo de procedência de `contabil` passa a "leitura
real".

## UC-FNFE-149 · O recebido no Financeiro sai na nota · `must`

**Dado** uma venda de 100,00 a receber, sem pagamento na própria venda **Quando** ela é recebida inteira no Financeiro em dinheiro, Pix, cartão,
boleto, transferência ou cheque **Então** a NF-e e a NFC-e saem com 100,00 naquele meio, à vista, e sem fatura nem duplicata.
**E** recebidos 30,00 no Pix, a nota diz 30,00 no Pix e 70,00 a prazo, e a duplicata é de 70,00. Parcelada em três com a primeira paga, a primeira sai
à vista e as outras duas são as duplicatas, cada uma com o seu vencimento.
**E** recebimento desfeito volta a sair a prazo; multa e juros não entram; o desconto dado na baixa e o abatido por devolução saem com esse nome, sem
virar dinheiro nem dívida; a perda segue a prazo.
**E** a venda agrupada leva a sua parte do que entrou na parcela do grupo; o desconto dado nela sai como desconto, e o acréscimo de um acordo não entra. O pagamento que está na venda e no Financeiro conta uma vez.
**E** a cobrança paga pelo banco sai como boleto, Pix (17) ou cartão, e não como transferência.
**E** a soma dos pagamentos é sempre o total da nota, e a baixa de outra empresa não entra. Nota já autorizada não muda.

Status: 🧪 (`VendaNaNotaTest` — os `UC-FNFE-149 · …`, com a baixa de verdade do Financeiro e a nota conferida no esquema oficial)

## UC-FNFE-123 · A nota diz como a venda foi paga: dinheiro com troco, cartão, Pix, boleto e o que ficou a prazo · `must`

Status: 🧪 (`VendaNaNotaTest` — `UC-FNFE-123 · …`, venda gravada, emissão real até o XML e esquema oficial)

**Dado** a venda paga em mais de uma forma **Então** cada forma sai com o código da SEFAZ e o valor, o troco no campo próprio e o resto a prazo; forma própria da empresa sai com o nome dela.

## UC-FNFE-99 · A soma dos pagamentos fecha sempre com o total da nota · `must`

Status: 🧪 (`VendaNaNotaTest` — `UC-FNFE-99 · …`, venda gravada, emissão real até o XML e esquema oficial)

**Dado** venda separada, paga a mais ou sem pagamento **Então** pagamentos menos troco = total da nota; na separada, cada forma leva a parte proporcional.

## UC-FNFE-100 · A NFC-e leva o CPF da venda ou do cadastro, só quando ele confere · `must`

Status: 🧪 (`VendaNaNotaTest` — `UC-FNFE-100 · …`, venda gravada, emissão real até o XML e esquema oficial)

**Dado** CPF no caixa ou no cadastro **Então** a NFC-e identifica o consumidor; CPF errado, CNPJ e venda sem cliente seguem anônimos; cliente de outra empresa nunca entra.

## UC-FNFE-101 · A NF-e leva o frete, a transportadora, o veículo e os volumes da venda · `must`

Status: 🧪 (`VendaNaNotaTest` — `UC-FNFE-101 · …`, venda gravada, emissão real até o XML e esquema oficial)

**Dado** a entrega preenchida na venda **Então** o XML traz modalidade, transportadora, placa (só dentro do estado) e volumes; frete cobrado sem modalidade sai por conta do remetente; sem entrega, sem frete.

## UC-FNFE-102 · Pedido de marketplace sai como internet, com quem intermediou · `must`

Status: 🧪 (`VendaNaNotaTest` — `UC-FNFE-102 · …`, venda gravada, emissão real até o XML e esquema oficial)

**Dado** pedido do Mercado Livre **Então** indPres 2, indIntermed 1 e o CNPJ do intermediador; loja virtual própria, indIntermed 0; balcão segue presencial.

## UC-FNFE-103 · A NFC-e autorizada gera o cupom em PDF · `must`

Status: 🧪 (`DanfeNfceEContingenciaTest` — `UC-FNFE-103 · …`, biblioteca real, XML fictício)

**Dado** uma NFC-e autorizada **Quando** o PDF é pedido (tela, e-mail ou lote) **Então** sai o cupom de 80 mm com os
itens e a consulta. Antes o serviço usava o DANFE da NF-e, que recusa o modelo 65, e o PDF da NFC-e nunca saía; os
testes não viam porque usavam dublê no lugar da biblioteca.

## UC-FNFE-104 · O impresso diz que a nota saiu em contingência · `must`

Status: 🧪 (`DanfeNfceEContingenciaTest` — `UC-FNFE-104 · …`)

**Dado** uma NFC-e emitida sem conexão ou uma NF-e pela SEFAZ virtual **Então** o impresso traz o aviso de
contingência e o motivo; a nota normal não traz.

## UC-FNFE-105 · A NF-e leva a fatura e as parcelas da venda a prazo · `must`

Status: 🧪 (`FuncoesDaNotaTest` — `UC-FNFE-105 · …`; função desligada por empresa, UC-FCFG-24)

**Dado** 60,00 a prazo em duas parcelas no Financeiro **Então** a nota leva a fatura e as duas, em ordem de vencimento; sem parcela que feche com o a prazo vale o prazo da venda; venda paga não tem fatura. Com a função desligada a nota não muda.

## UC-FNFE-106 · A observação da venda vai na nota · `must`

Status: 🧪 (`FuncoesDaNotaTest` — `UC-FNFE-106 · …`; função desligada por empresa, UC-FCFG-24)

**Dado** observação com formatação da tela **Então** o texto vai limpo nas informações da nota.

## UC-FNFE-107 · A nota ao consumidor mostra o valor aproximado dos tributos · `must`

Status: 🧪 (`FuncoesDaNotaTest` — `UC-FNFE-107 · …`; função desligada por empresa, UC-FCFG-24)

**Dado** o percentual do contador **Então** cada item, o total e as informações trazem o valor; no regime normal, sem percentual, soma o imposto da própria nota; nota a contribuinte não leva; sem percentual e sem imposto, não inventa valor.

## UC-FNFE-108 · O pedido de compra do cliente vai em cada item · `must`

Status: 🧪 (`FuncoesDaNotaTest` — `UC-FNFE-108 · …`; função desligada por empresa, UC-FCFG-24)

**Dado** o campo escolhido pela empresa **Então** o número vai em cada item da NF-e, até 15 letras.

## UC-FNFE-109 · Os autorizados baixam o XML no portal · `must`

Status: 🧪 (`FuncoesDaNotaTest` — `UC-FNFE-109 · …`; função desligada por empresa, UC-FCFG-24)

**Dado** até 10 CNPJ ou CPF **Então** a NF-e os traz, menos quem já é emitente ou destinatário; documento de tamanho errado é recusado.

## UC-FNFE-110 · A carta de correção avisa o que não pode corrigir · `must`

Status: 🧪 (`FuncoesDaNotaTest` — `UC-FNFE-110 · …`; função desligada por empresa, UC-FCFG-24)

**Dado** texto sobre valor, imposto, quem emite ou recebe, ou data **Quando** envia **Então** volta o aviso e nada vai à SEFAZ; quem confirma segue.

## UC-FNFE-111 · A remessa para conserto, demonstração e feira sai sem imposto e sem cobrança · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-111 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** envio um produto para conserto, demonstração ou feira, **então** a nota sai com o CFOP certo para o estado do destino, sem ICMS, sem pagamento e com IBS e CBS só no código; a natureza cadastrada pela empresa com o mesmo CFOP vence o padrão.

## UC-FNFE-112 · O retorno cita a nota de ida e não passa do que ela tem · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-112 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** recebo de volta parte do que mandei, **então** a nota de entrada cita a de ida, e a soma dos retornos nunca passa da quantidade dela.

## UC-FNFE-113 · A industrialização tem remessa e retorno · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-113 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** mando, devolvo ou recebo de volta mercadoria de industrialização, **então** cada passo sai com o CFOP dele.

## UC-FNFE-114 · A consignação tributa na ida e cobra só o que vendeu · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-114 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** mando em consignação, faturo o vendido e recebo o resto, **então** o ICMS sai na ida e volta no retorno, e a venda cobra sem destacar de novo.

## UC-FNFE-115 · A entrega futura cobra na fatura e tributa na remessa · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-115 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** faturo agora e entrego depois, **então** a fatura cobra sem ICMS, e a remessa destaca sem cobrar de novo.

## UC-FNFE-116 · A transferência vai para a filial com CNPJ próprio · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-116 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** transfiro mercadoria entre filiais, **então** a nota sai com o CNPJ e a inscrição da filial, sem débito de ICMS.

## UC-FNFE-117 · O complemento leva só a diferença · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-117 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** a nota saiu com preço ou ICMS a menor, **então** a nota complementar cita a original e leva só o que faltou.

## UC-FNFE-118 · O estorno só sai depois do prazo de cancelar · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-118 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** perdi o prazo de cancelar, **então** a nota de ajuste volta os mesmos valores com o CFOP inverso, e dentro do prazo a tela manda cancelar.

## UC-FNFE-119 · Clicar duas vezes não faz duas notas · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-119 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** clico duas vezes em emitir, **então** recebo a mesma nota.

## UC-FNFE-120 · A tela confere antes de emitir · `must`

Status: 🧪 (`NotaDeOperacaoTest` — `UC-FNFE-120 · …`; função `operacoes` desligada por empresa, UC-FCFG-24)

**Dado** a função ligada na empresa, **quando** abro "Nota sem venda", **então** busco cliente, produto e nota só da minha empresa, vejo a prévia sem gastar número e só emito com permissão; produto posto por engano sai da lista; com a função desligada nada disso existe.

## UC-FNFE-121 · O sistema acha sozinho os números que pularam · `must`

Status: 🧪 (`ConferenciaDasNotasTest` — `UC-FNFE-121 · …`)

**Quando** abro o pacote da contabilidade, **então** vejo cada faixa sem nota e sem inutilização, por série, e o atalho abre a janela de inutilizar já preenchida.

## UC-FNFE-122 · O relatório do mês traz o imposto de cada nota · `must`

Status: 🧪 (`ConferenciaDasNotasTest` — `UC-FNFE-122 · …`)

**Quando** baixo o relatório do mês, **então** o CSV traz valor, bases e impostos lidos do XML, a cancelada aparece sem somar, e nome de cliente nunca vira fórmula.

## UC-FNFE-97 · A gaveta mostra a cobrança da venda no Financeiro · `must` `[T0]`

Status: 🧪 (`NotaDetalheGavetaTest` — `UC-FNFE-97 · …`, 1 caso pela rota HTTP; `fiscal-nfe-drawer-detalhe.test.tsx`, 4 casos)

Até 2026-12-22 a gaveta não tinha a seção "Cobrança" do `FxNotaDrawer` (comparação de 2026-12-17). **Dado** uma
nota ligada a uma venda com título a receber no Financeiro, e um título da vizinha com o mesmo id de venda
**Quando** o operador abre a gaveta **Então** a seção "Cobrança", entre Itens e Eventos SEFAZ, mostra o número
do título com link para ele no Financeiro, o vencimento, a situação ("a receber", "a receber X de Y" quando
recebida em parte, ou "recebido") e o valor, tudo só da empresa: o título da vizinha não soma. Título
importado do sistema antigo (`legacy_id`) também não entra: o `origem_id` dele é a linha do arquivo, e coincidia
com a venda de outro cliente (smoke de 2026-12-23, US-FIN-092). Quem não vê
contas a receber lê só que a venda tem cobrança, sem número nem valor. Nota sem venda, venda sem título ou de
valor zero não mostram a seção. A leitura é a do contrato `CobrancaDasVendas`, o mesmo da folha da OS da
oficina e do reparo; nada aqui cobra nem dá baixa.

## UC-FNFE-98 · Nota de teste não vai ao contador · `must` `[T0]`

Status: 🧪 (`EnviarXmlContadorTest`, 3 casos no serviço; `ContabilidadeEnvioTest`, 1 caso pela rota HTTP; `fiscal-nfe-contabil.test.tsx`, 1 caso)

Até 2026-12-23 o pacote levava toda nota autorizada ou cancelada do mês, sem olhar o ambiente. **Dado** a empresa
com uma nota de produção, uma autorizada e uma cancelada em homologação no mesmo mês, e uma de homologação da
vizinha **Quando** o pacote é montado, enviado ou resumido na gaveta **Então** só a de produção entra no ZIP e no
total, e a pré-checagem avisa "2 notas de teste (homologação) — não entram no pacote", sem contar a da vizinha. Mês
que só tem nota de teste não gera ZIP nem e-mail, e os botões dizem por quê. Quem decide é o `tpAmb` do XML de cada
nota: trocar o ambiente da empresa não muda as notas já emitidas. Nota sem XML guardado segue a regra do
UC-FNFE-37 (contada como sem XML), e XML sem a marca de ambiente continua no pacote, para nenhuma nota sumir em
silêncio.

## UC-FNFE-124 · A nota recusada pela inscrição do cliente é corrigida e reenviada com um clique · `must` `[T0]`

Status: 🧪 (`CorrecaoDaRecusaTest` — `UC-FNFE-124 · …`; função `corrigir_recusa` desligada por empresa, UC-FCFG-24)

**Dado** uma nota recusada com 210, 232, 233, 234 ou 805 **Quando** se pede a correção **Então** a gaveta mostra o que muda no cliente, pelo cadastro da SEFAZ do estado dele, e nada é gravado; com o sim, o cliente é corrigido e a nota vai de novo. Se a resposta da SEFAZ mudou desde a prévia, recusa.

## UC-FNFE-125 · A correção não passa do que a SEFAZ confirmou · `must` `[T0]`

Status: 🧪 (`CorrecaoDaRecusaTest` — `UC-FNFE-125 · …` · `tests/js/fiscal-corrigir-recusa.test.tsx`)

**Dado** inscrição baixada ou suspensa, SEFAZ sem resposta, outra recusa ou nota de outra empresa **Então** explica o motivo e nada muda; sem permissão de alterar cliente, 403; com a função desligada, 404 e o quadro some.

## UC-FNFE-127 · Exportação sai sem imposto, com o país, o local de embarque e o IBS e a CBS imunes `[must]` `[fiscal]`

**Dado** a função `operacoes` ligada **Quando** monto uma exportação **Então** a nota sai com o destino no exterior, o local de embarque, ICMS não incidente e a classificação de imunidade, válida no esquema oficial.

- **Contrato:** MOC 7.0, grupos E e ZA · LC 214/2025, art. 8º
- **Teste:** `NotaDeOperacaoTest` — `UC-FNFE-127 · …`.
- **Status:** 🧪

## UC-FNFE-128 · Importação é nota de entrada com a declaração, e o ICMS entra na própria base `[must]` `[fiscal]`

**Dado** a declaração de importação e as adições **Então** a base do ICMS soma o valor aduaneiro, os impostos, as despesas e o próprio ICMS, com conta à mão.

- **Contrato:** LC 87/1996, art. 13, V e § 1º
- **Teste:** `NotaDeOperacaoTest` — `UC-FNFE-128 · …`.
- **Status:** 🧪

## UC-FNFE-129 · Venda para a Zona Franca desconta o ICMS do preço e zera PIS, Cofins, IBS e CBS `[must]` `[fiscal]`

**Dado** o cliente com Suframa **Então** o ICMS da alíquota interestadual é abatido do preço e aparece como desonerado.

- **Contrato:** Convênio ICM 65/1988 · Resolução do Senado 22/1989 · LC 214/2025, art. 445
- **Teste:** `NotaDeOperacaoTest` — `UC-FNFE-129 · …`.
- **Status:** 🧪

## UC-FNFE-130 · Compra de produtor rural é nota de entrada com a nota dele referenciada `[must]` `[fiscal]`

**Dado** a nota de produtor **Então** a nota de entrada leva o número, a série, o modelo e a data dela.

- **Contrato:** MOC 7.0, grupo BA
- **Teste:** `NotaDeOperacaoTest` — `UC-FNFE-130 · …`.
- **Status:** 🧪

## UC-FNFE-131 · Em 2027 a exportação é imune, a importação calcula sobre o valor aduaneiro e a Zona Franca mostra o que foi dispensado `[must]` `[fiscal]`

**Dado** uma nota de 2027 **Então** cada operação sai com a classificação própria de IBS e CBS.

- **Contrato:** tabela cClassTrib 410004 e 200022
- **Teste:** `NotaDeOperacaoTest` — `UC-FNFE-131 · …`.
- **Status:** 🧪

## UC-FNFE-132 · A guia do ICMS de outro estado sai com o imposto que a nota destacou `[must]` `[fiscal]`

**Dado** uma nota com DIFAL ou ST **Então** o arquivo da GNRE leva o valor do XML, e o fundo de pobreza vai junto ou à parte conforme o estado.

- **Contrato:** GNRE, leiaute 2.00
- **Teste:** `GuiaEPedidoTest` — `UC-FNFE-132 · …`.
- **Status:** 🧪

## UC-FNFE-133 · A gaveta mostra a guia só com a função ligada, e só da própria empresa `[must]` `[T0]`

**Dado** a função desligada ou a nota de outra empresa **Então** 404.

- **Contrato:** função `gnre` · ADR 0093
- **Teste:** `GuiaEPedidoTest` — `UC-FNFE-133 · …`.
- **Status:** 🧪

## UC-FNFE-134 · Outro sistema lista, consulta e baixa o XML só das notas da empresa do token `[must]` `[T0]`

**Dado** o token de um usuário **Então** `/api/fiscal/notas` responde as notas da empresa dele, com a permissão dele; com a função desligada, 404.

- **Contrato:** função `api_notas` · ADR 0093
- **Teste:** `OutroSistemaTest` — `UC-FNFE-134 · …`.
- **Status:** 🧪

## UC-FNFE-135 · Pedir a nota pela API usa a mesma emissão da tela, e pedir de novo devolve a mesma `[must]` `[T0]`

**Quando** o outro sistema pede a nota da mesma venda duas vezes **Então** existe uma nota só.

- **Contrato:** função `api_notas`
- **Teste:** `OutroSistemaTest` — `UC-FNFE-135 · …`.
- **Status:** 🧪

## UC-FNFE-148 · A recusa da SEFAZ vem com o que aconteceu, o que fazer e o botão `[must]` `[fiscal]`

- **Dado** uma nota recusada pela SEFAZ
- **Quando** abro a nota em qualquer aba do Fiscal ou na venda
- **Então** leio o que aconteceu e o primeiro passo em português, com o botão que resolve. A lista é uma só para o servidor e para as telas. Todo código dela existe na tabela oficial. Código fora da lista mostra o motivo da SEFAZ e avisa a equipe com um toque
- **Por quê:** [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né."
- **Teste:** `RecusaDaNotaTest` · `tests/js/fiscal-recusa-explicada.test.tsx`
- **Status:** 🧪 local, 2026-12-31

## UC-FNFE-155 · Enter num filtro aciona o filtro e não abre a nota `[must]`

**Dado** o foco num chip ou numa caixa de filtro **Quando** aperto Enter **Então** o filtro responde e nenhuma nota abre. Com a caixa aberta, as setas
escolhem a opção e não andam na lista. **E** fora dos filtros, J, K, setas e Enter seguem como no UC-FNFE-10.

- **Por quê:** o atalho da lista ouvia a página inteira e engolia o Enter: pelo teclado não dava para filtrar.
- **Teste:** `tests/js/fiscal-filtros-e-tabela.test.tsx`
- **Status:** 🧪 local, 2027-01-01

## UC-FNFE-156 · Trocar o filtro limpa a seleção do lote `[must]`

**Dado** notas marcadas **Quando** troco a visão, a caixa, o cliente ou a busca **Então** a seleção zera: o lote nunca leva nota que não está à vista.

- **Por quê:** com 21 marcadas, a lista caía para 8 e a barra seguia oferecendo ação para 21. O Painel já limpava (UC-FCKP-20).
- **Teste:** `tests/js/fiscal-filtros-e-tabela.test.tsx`
- **Status:** 🧪 local, 2027-01-01

## UC-FNFE-157 · A visão salva limpa também o cliente filtrado `[must]`

**Dado** a lista filtrada por um cliente **Quando** escolho uma visão salva **Então** o cliente e a busca saem, e a lista tem o tamanho que o chip diz.

- **Por quê:** "Todas 21" mostrava só as duas do cliente. O protótipo limpa os dois (`aplicaView`).
- **Teste:** `tests/js/fiscal-filtros-e-tabela.test.tsx`
- **Status:** 🧪 local, 2027-01-01

## UC-FNFE-158 · A lista acompanha a busca enquanto se digita e volta ao apagar `[must]`

**Dado** a lista **Quando** digito na busca **Então** ela se filtra sozinha depois de uma pausa curta, com um pedido só. **E** apagar o texto traz tudo de
volta, sem Enter. **E** Enter pede na hora, sem repetir. **E** o Voltar do navegador não passa por cada pedaço de palavra.

- **Por quê:** apagar a busca deixava a lista presa no resultado antigo.
- **Teste:** `tests/js/fiscal-filtros-e-tabela.test.tsx`
- **Status:** 🧪 local, 2027-01-01

## UC-FNFE-159 · Cancelada, substituída e inutilizada têm opção na caixa de situação `[must]` `[T0]`

**Dado** notas canceladas, substituídas por outra ou com o número inutilizado **Quando** abro a caixa de situação **Então** há "Canceladas" e "Substituídas e
inutilizadas", cada uma com a conta e a lista certas, só da empresa. As duas últimas dividem a opção porque o status gravado é o mesmo (`inutilizada`).

- **Por quê:** 12 das 21 notas da empresa não tinham filtro que as mostrasse.
- **Contrato:** `NfeCockpitController::computeCounts` e `buildRowsPayload`
- **Teste:** `OndaETelasFiscaisTest` e `tests/js/fiscal-filtros-e-tabela.test.tsx`
- **Status:** 🧪 a tela, local, 2027-01-01; o servidor, na lane do CI

## UC-FNFE-160 · Em tela estreita a tabela rola em vez de cortar colunas `[must]`

**Dado** uma tela mais estreita que a tabela **Quando** abro a NF-e ou as Notas fiscais **Então** a tabela rola para o lado e nenhuma coluna fica inalcançável.

- **Por quê:** Status, Prazo e Valor saíam cortados abaixo de 1280 px, sem rolagem. O protótipo já rola (`fiscal-page.css`, `overflow-x:auto`).
- **Limite:** o teste prova a regra que chega à tabela; os pixels dependem de navegador.
- **Teste:** `tests/js/fiscal-filtros-e-tabela.test.tsx`
- **Status:** 🧪 local, 2027-01-01

## Backlog de casos (sem id — entram quando um teste de COMPORTAMENTO os cobrir)

- **[~~BACKLOG~~ · 🧪 tem teste, NÃO executa · Tier 0] Gate de permissão `fiscal.nfe.view` bloqueia a leitura da lista** — Dado usuário sem `fiscal.nfe.view` nem `superadmin` · Quando faz `GET /fiscal/nfe` · Então 403. **Corrigido em 2026-09-01:** a redação anterior dizia *"nenhum teste o exercita"* e isso era **falso** — o caso existe em [`GatesPermissaoFiscalTest.php:72`](../../../../Modules/Fiscal/Tests/Feature/GatesPermissaoFiscalTest.php), **com controle negativo** em `:79` (superadmin não recebe 403), e ancora `UC-FNFE-08`. O que é verdade é outra coisa, e a distinção importa: o arquivo inteiro **pula** (`:49-55`) em SQLite e sem `nfe_emissoes`, então o caso **não executa** em nenhuma lane de hoje. *Teste ausente* e *teste que não roda* pedem trabalhos diferentes — o primeiro é escrever, o segundo é dar lane ao módulo (o item de maior alavancagem do plano: 15 de 21 arquivos de teste do Fiscal chamam `markTestSkipped`).
- [~~BACKLOG~~ · feito em 2026-11-23 → UC-FNFE-66] ~~Lista deferida filtra por tab/status/busca com paginação 50~~ — `rows` é `Inertia::defer`; sem teste do payload filtrado (`buildRowsPayload`, ordem `emitido_em DESC`).
- [~~BACKLOG~~ · feito em 2026-11-23 → UC-FNFE-65; a lane NfeBrasil roda em MySQL com as migrations] ~~Retransmitir só aceita nota `rejeitada`/`denegada`/`erro_envio`~~ — Dado nota em outro status · Quando pede retransmissão · Então volta com erro sem chamar o Service. **Não é testável sem banco**: no `AcoesController::retransmitir` a whitelist é checada **depois** do `firstOrFail()`, logo exige `nfe_emissoes` — indisponível nas duas lanes de hoje (ver §recibo). O caso que existia aqui assertava um array literal escrito no próprio teste e foi removido em 2026-07-28 (não defendia nada). _Parcialmente coberto desde 2026-09-01 pelo `UC-FNFE-09`, que prova **estaticamente** que a whitelist do Service é exatamente essa e que ela rejeita — o que falta aqui é o caminho de **runtime**, e ele segue esperando lane com as migrations do NfeBrasil._
- **[BACKLOG · 🟡 parcialmente coberto] Pílula temporal na linha** — comportamento de UI, sem cobertura Feature nem E2E (a tela não aparece em `tests/Browser`). **Reduzido em 2026-12-18:** o mapa "Jana sugere" saiu daqui e virou `UC-FNFE-95`; fica só a pílula temporal. **Reduzido em 2026-09-03:** a metade "atalhos J/K + Enter" saiu deste item e virou `UC-FNFE-10`, com teste de render que morde (4 mutações provadas).
- [~~BACKLOG~~ · feito no backend → `UC-FNFE-40`, `UC-FNFE-41` e `NfeDevolucaoTest` (R-NFE-026/027: `refNFe` = chave da origem, parcial proporcional com saldo, nota alheia recusada)] ~~NF-e de devolução total ou parcial~~ (pedido de 2026-10-23) `[V0]` — Dado
  uma venda com NF-e autorizada e 2 de 3 itens devolvidos, Quando emito a devolução, Então a NF-e de
  devolução referencia a chave da original e leva só os 2 itens; com tudo devolvido, leva a nota
  inteira. Fonte: UC-TRB-13 do protótipo fiscal (proposta) e o processo "Devolução, troca e garantia".
- **[BACKLOG · ⬜ sem ação] Botão de devolução no drawer da nota** (separado do item acima em 2026-11-23) `[V0]` `[E0]` — a
  devolução existe no backend (`POST` em `Fiscal/Routes/web.php`) e tem teste, mas nenhuma tela a oferece. Dado uma NF-e
  autorizada aberta no drawer, Quando o operador escolhe itens e quantidades a devolver, Então a NF-e de devolução é emitida
  por essa rota. Mexe em valor e estoque: antes→depois e dupla prova antes do merge.
- **[BACKLOG · ⬜ sem teste] Remessa para conserto e o retorno** (pedido de 2026-10-23) `[E0]` — Dado um
  bem enviado para conserto, Quando emito a remessa, Então a nota fica "aguardando retorno" e o bem não
  sai do estoque como venda; ao registrar a volta, a nota de retorno fica ligada à remessa e o saldo
  pendente zera. CFOP de exemplo: 5.915 na remessa e 1.916 na volta; o contador confirma. Fonte:
  UC-TRB-23 do protótipo fiscal (falta).
- **[BACKLOG · ⬜ sem teste] Remessa em garantia** (pedido de 2026-10-23) `[E0]` — Dado a troca de uma
  peça em garantia, Quando emito a nota, Então ela sai sem cobrança, como remessa em garantia, com
  referência à NF-e da venda; a peça com defeito que volta entra com a nota de entrada. CFOP do SPEC de
  Garantia: 5.949 na saída e 1.949 na entrada; o contador confirma. Fonte: SPEC de Garantia §1 e §5
  (planejado).
- **[BACKLOG · ⬜ sem teste] Notas da venda para entrega futura** (pedido de 2026-10-23) `[V0]` `[E0]` —
  Dado uma venda para entrega futura, Então a nota de simples faturamento e cada nota de remessa ficam
  ligadas, e a tela mostra o saldo a remeter; remessa acima do faturado é recusada. Fonte: UC-TRB-24 do
  protótipo fiscal (falta).
- **[BACKLOG · ⬜ sem teste] Emissão recusada antes da SEFAZ por pendência** (pedido de 2026-10-23) —
  Dado uma venda com item sem NCM, natureza fiscal a decidir ou cliente sem os dados do destinatário,
  Quando a nota é pedida, Então nada é enviado à SEFAZ, nenhum número é usado e a resposta lista as
  pendências de cada item e do cliente. Fonte: UC-TRB-05 e UC-TRB-16 do protótipo fiscal e UC-FNFSE-12.
  A lista de pendências traz a saída que o UC-TRB-33 decidido exige ("o bloqueio nunca é beco sem
  saída"): o NCM padrão marcado para revisão.
- **[BACKLOG · ⬜ sem teste] Cancelar a nota e emitir outra na mesma venda** (pedido de 2026-10-23)
  `[V0]` `[E0]` — Dado uma venda com NF-e autorizada que precisa ser corrigida, Quando cancelo a nota
  dentro do prazo, Então valem os efeitos do Cancelar do fluxo de NF-e (o estoque é estornado e o
  título é cancelado se não estiver pago); Quando emito a nota nova e ela é autorizada, Então valem os
  efeitos do Retorno 100 (baixa o estoque, se for a regra, e liga ao título), a nota nova fica ligada à
  mesma venda e a venda mostra as duas, a cancelada com o motivo. Nenhum valor nem estoque fica em dobro
  ou faltando. Na NFS-e a correção é por **substituição**, não por cancelar e emitir: a nova NFS-e entra
  no lugar da anterior, fica vinculada a ela e recalcula o título (fluxo de NFS-e, "Substituir"); o
  cancelamento de NFS-e fica fora da tela da NFS-e (charter). Hoje a emissão só barra nota autorizada
  ou pendente do mesmo modelo (`NfeEmissaoController::emitir`), então emitir de novo depois de cancelar
  já passa; não há caso nem teste que prove o vínculo. Fonte: `fluxos-modelos.casos.md` (NF-e:
  Cancelar e Retorno 100; NFS-e: Substituir). Verificado contra as regras do [W] em 2026-10-23.
- **[BACKLOG · ⬜ sem teste] Nota que deixaria o saldo fiscal negativo avisa** (pedido de 2026-10-27)
  — Dado um produto sem nenhuma entrada com nota, Quando emito uma NF-e com ele, Então a tela avisa
  que o saldo fiscal vai ficar negativo e oferece emitir a nota de entrada ou ligar a compra à nota do
  fornecedor. A venda continua escolhendo com ou sem nota, como hoje; o sistema não decide pela origem
  da compra. Avisar ou bloquear a emissão é decisão do [W]; a proposta é só avisar. Depende do saldo
  fiscal (`Produto/Index.casos.md`) e da compra ligada à nota (`Purchase/Create.casos.md`). Pedido de
  cliente.

## Como rodar a suíte
1. **Pest:** lane Fiscal no CT 100 (ADR 0062) — comando no §recibo acima. `AcoesContratoTest` roda em
   qualquer lane (não toca banco); `UC-FNFE-01` exige `nfe_emissoes`.
2. **Cadência:** rodar ao fim de toda mexida na tela. UC ❌ = regressão fiscal.

## Trilha do tempo

- 2027-01-01 · [C] Filtros e tabela: **+6 UC (155 a 160)**, das falhas achadas no teste da tela em produção, pedido do [W].
- 2026-12-18 · [F+C] Topo da lista: **+1 UC (94)**. Botões "Eventos" e "Enviar p/ contabilidade" do
  protótipo; a gaveta usa o pacote mensal ao contador (US-NFE-073) por três rotas novas e substitui a de
  exemplo do Cockpit. Os UC anteriores não mudam.
- 2026-12-18 · [F+C] Filtro pelo cliente da linha: **+1 UC (93)**. O nome do cliente vira botão que filtra
  a lista, como no protótipo. O UC-FNFE-12 teve só o seletor ajustado.
- 2026-12-17 · [F+C] Busca por cliente: **+1 UC (92)**. A lista mostra e busca o cliente da venda ligada à
  nota. Os UC anteriores não mudam.
- 2026-12-17 · [F+C] Filtros da lista: **+2 UC (89, 90)**. Chips trocados pelas visões salvas do protótipo,
  caixa de situação nova, e a situação "Dá para cancelar" passa a filtrar a lista no servidor. UC-FNFE-66 só troca
  "chips" por "situação" no texto.
- 2026-12-17 · [F+C] Gaveta da nota: **+1 UC (88)**. Itens, Eventos SEFAZ e Auditoria, as seções do
  `FxNotaDrawer` do protótipo que faltavam, por `GET /fiscal/nfe/{id}/detalhe`. Os UC anteriores não mudam.
- 2026-12-17 · [F+C] Paginação da lista: **+1 UC (91)**. Rodapé de paginação do protótipo; a lista
  deixa de esconder o que passa de 50 notas. Os UC anteriores não mudam.
- 2026-12-14 · [C] Onda E (telas da gráfica no ar): **+4 UC (84..87)**. A carta de correção ganha o número
  do servidor (A1), "Rejeitadas" passa a mostrar a nota com erro de envio, `?nota=` abre a gaveta (destino do
  cartão do gerente) e inutilizar pede conferência (A3). Saiu o botão morto "Importar XML" (B1). Os UC
  anteriores não mudam de aceite; o `AcoesControllerTest` do corpo vazio foi ajustado ao contrato novo.
- 2026-10-27 · [F+C] Backlog: nota que deixaria o saldo fiscal negativo avisa, pedido da PraMoto, sem id.
- 2026-10-23 · [M+C] Backlog: emissão recusada antes da SEFAZ por pendência de imposto ou de cliente, sem id.
- 2026-10-23 · [M+C] Backlog: NF-e de devolução total ou parcial, remessa para conserto, remessa em garantia e notas da venda para entrega futura, sem id.
- 2026-10-21 · [C] `UC-FNFE-19`, `20`, `30`, `31` — SVC-AN/SVC-RS e evento EPEC (US-NFE-071 ·
  UC-FLX-32). Testes novos em `ContingenciaModoTest`, sem veredito de lane ainda. **Os ids pulam do 20
  pro 30:** o 21..23 já é do fluxo "boleto pago emite a NF-e", e 24..29 ficam livres para quem estiver
  abrindo casos nesta tela em paralelo.
- 2026-10-20 · [C] `UC-FNFE-15..18` — contingência (US-NFE-070 · UC-FLX-32): `dhCont`/`xJust` no XML e
  retransmissão agendada. Testes novos em `ContingenciaAgendamentoTest`, sem veredito de lane ainda.

- 2026-10-20 · [C] `UC-FNFE-21..23` — o fluxo "boleto pago emite a NF-e" (US-RB-044 · `CU-RB-09` ·
  UC-FLX-26) ganha casos aqui. Nenhum teste novo e nenhum assert mudou: os 9 casos existentes de
  `EmitirNFeAoReceberPagamentoTest` passaram a citar o UC no título. **Os ids pulam pro 21 de propósito:**
  o [#9629](https://github.com/wagnerra23/oimpresso.com/pull/9629) (contingência, UC-FLX-32), aberto em
  paralelo, usa `UC-FNFE-15..18` nesta mesma tela. Seguindo a regra de 2026-09-04, este lado escolheu um
  valor que não colide com nenhum estado possível do outro (15..18, e folga até 20) e anuncia no PR.
  O `13` segue vago.
- 2026-09-04 · [C] `UC-FNFE-14` — a densidade vira preferência compartilhada. **O id saltou pro
  14, e o 13 fica vago de propósito — vale registrar o mecanismo, porque ele custou 3 rodadas.**
  Este UC e o do [#6731](https://github.com/wagnerra23/oimpresso.com/pull/6731) nasceram ambos
  `UC-FNFE-12`, no mesmo dia, na mesma tela: duas sessões paralelas, contratos diferentes. Daí:
  **(1)** eu cedi por *ordem de criação* e fui pro `13`; **(2)** a outra sessão cedeu por *custo
  medido* e foi pro `13` também — a colisão mudou de casa; **(3)** os dois voltamos pro `12` ao
  mesmo tempo — a colisão voltou pra casa. Cortesia simétrica não resolve disputa de nome: cada
  passo do outro era invisível até chegar, e os dois calculavam **o mesmo próximo livre**.
  Saída: escolher unilateralmente um valor que não colida com **nenhum** estado possível do outro
  (ele estava no `12`, podia ir pro `13` — logo, `14`), aplicar, e comunicar como fato consumado
  em vez de proposta. O `13` fica vago porque já está queimado nos dois históricos.
  **Regra pra próxima:** em renomeação negociada entre sessões, quem cede **anuncia o destino
  antes de escrever**, e quem recebe o anúncio **não cede de volta**.
- 2026-07-03 · [CC] criado no Passo 3 do programa de ondas. 17 testes mapeados, 0 citavam UC-id.
- 2026-07-27 · [CC] fecha a G-2 com 8 UC (`UC-FNFE-01..08`). Criado `AcoesContratoTest` (contrato REAL
  das regras do Controller, mordida provada); guard de banco movido pros casos que precisam dele
  (21 skipped → 33 passed); removido o caso-espelho do `isCancelavel`. Corrigidas duas afirmações
  falsas da versão anterior deste arquivo ("17 casos reais" e "validação/whitelist rodam sempre").
  Prefixo `UC-FNFE-` em vez do `UC-FISCAL-` planejado: as 6 telas Fiscal compartilhariam o id e a G-2
  casa por substring — colisão viraria cobertura falsa cruzada.
- 2026-07-28 · [CC] poda de **11** casos tautológicos do `AcoesControllerTest` (decisão [W]). Dez
  têm substituto com mordida provada no `AcoesContratoTest`; o 11º (whitelist de status do
  `retransmitir`) não tem — a checagem vive depois do `firstOrFail()` e exige `nfe_emissoes`,
  então virou item de backlog declarado em vez de teste que não defende nada. **Dois** casos
  tautológicos ficaram de propósito: os de manifestação DF-e ancoram `UC-FDFE-03`/`UC-FDFE-04` da
  tela `Fiscal/Dfe` (anotados por outra sessão enquanto este trabalho corria) — removê-los
  orfanaria UC de tela alheia. O comportamento real deles já é provado por `UC-FNFE-07`;
  re-apontar o DF-e pra lá é decisão do dono daquela tela. Nenhum UC perdeu lastro.
- 2026-09-04 · [C] `UC-FNFE-11` criado — acessibilidade de ícone. 13 ícones ganham
  `aria-hidden`: 5 na tela, 7 na fonte única da subnav (`_lib/paginas-fiscais.tsx`, que serve as 7
  telas do Fiscal), 1 no `FxShell`, mais 10 no `CmdKPalette`. Medido antes: o lucide não declara
  `aria-hidden` sozinho (sonda no DOM). Nenhum era o único conteúdo de um controle — conferidos um
  a um. Os 22 `color: white` e os ícones das outras 6 telas ficam fora, declarados.
- 2026-09-03 · [C] Onda 2 Fiscal (teclado na lista). **`UC-FNFE-10` criado** — o primeiro UC desta
  tela que prova comportamento de **UI** em vez de backend, e o primeiro a rodar em lane `vitest`
  (`fiscal-teclado-gate.yml`, criada no mesmo PR porque NENHUMA lane roda `vitest run` sem
  argumento e spec sem lane nunca executa). Metade do item de §Backlog de teclado saiu de
  "⬜ sem teste" para UC com mordida provada. Coluna CU fica `—` de propósito: não existe CU de
  acessibilidade no SDD §6 e inventar um seria LC-11. Os 8 UC de backend: intactos, não
  re-executados.
- 2026-09-01 · [CC] Onda 1 Fiscal (saneamento `fx-*` → DS). `last_run` bumpado para 09-01 em duas
  revalidações — a do flip do token `--fis` e a da troca de primitivas —, cada uma no MESMO commit
  do `.tsx` que a motivou, para pegar a isenção por SHA do G-6 (a via por data reabre o staleness
  no squash-merge seguinte). **Nenhum UC foi criado, alterado ou removido:** a onda é de camada de
  apresentação, e os 8 UC assertam backend. O débito real deste arquivo continua o mesmo e está
  declarado no §Backlog — em especial o gate de permissão `fiscal.nfe.view` (Tier 0, sem teste) e
  o `UC-FNFE-01`, que segue skipando por falta de `nfe_emissoes` na lane.
