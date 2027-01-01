---
id: resources-js-pages-purchase-show-casos
casos: Detalhe da Compra · /purchases/{id}
irmaos: Show.charter.md (lei) · Show.tsx (código)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o escopo por tenant e a ausência do barcode são duráveis — não mudam quando o detalhe ganhar card novo.
owner: wagner
last_run: "2026-12-30"
last_run_ci: "2026-10-27: cutover F5, Blade purchase.show apagada; UC-PURSHW-02 reescrito e UC-PURSHW-01 ganhou o caso C, ainda sem veredito. Antes: ✅ 2026-09-05: os 10 arquivos de tests/Feature/Purchase/ entraram na allowlist do purchase-pest.yml (#6824/#6827/#6841). Medido em origin/main b863647741: 0 orfaos no diretorio e uc-lane-coverage --check EXIT=0. Os 6 UC desta tela tem lane; 2 com defesa de COMPORTAMENTO (PurchaseShowTenantContratoTest) e os demais ESTRUTURAL (presence-gate, LC-11). Nao restatear a mao: rode scripts/qa/uc-lane-coverage.mjs. HISTORICO (fato datado, preservado): 🟡 A lane purchase-pest.yml nasceu e os UC 01 [T0] e 05 [V0] têm contrato de COMPORTAMENTO em PurchaseShowTenantContratoTest — 4 passed, 8 assertions, run no CT 100, mordida verificada por mutação. Os UC 02/03/04/06 seguem 🔴 sem lane, e o 03 tem o critério ERRADO (casa o comentário do bug-fix) — ver §Divergências. Ver §Dívida de prova."
---

> ℹ️ **2026-12-24 (G-6): preço pelo markup.** Com a chave `markup_na_compra`, o cartão "Preços propostos" ganha o markup e o botão de sugerir; aceitar e recusar vão pelas rotas da loja (UC-VLOJ-310 a 314). Desligada, `markup_na_compra` vem nula e o cartão é o de antes. Nenhum UC desta tela muda de texto nem foi reexecutado.


<!-- REVALIDAÇÃO 2026-12-10 (G-6, onda 5 do roteiro Devolução V3.2): o cabeçalho ganhou o botão
     "Devolver ao fornecedor" quando `permissions.devolver` (purchase.update + compra recebida + algum
     item com saldo), que abre /purchase-return/add/{id}. Nenhum UC desta tela muda; a regra é o
     UC-DCREG-09 de PurchaseReturn/Registrar.casos.md. -->

# Casos de Uso & Aceite — Detalhe da Compra (`/purchases/{id}`)

> **Âncora:** os UC derivam do [`Show.charter.md`](Show.charter.md) (Mission · Goals · Non-Goals ·
> Anti-hooks) cruzado com o
> [`show-visual-comparison.md`](../../../../memory/requisitos/Compras/_telas/show-visual-comparison.md)
> — **nunca do `Show.tsx`**: teste derivado do código é tautológico e trava o desvio em vez de
> pegá-lo ([proibicoes §5](../../../../memory/proibicoes.md) 2026-06-05).
>
> ⚠️ **A 2ª âncora passou a existir em 2026-09-04, e os UC ainda NÃO foram repromovidos.** Quando
> este arquivo nasceu, o Show era a única das quatro telas sem RUNBOOK; agora tem o
> [`RUNBOOK-purchase-show.md`](../../../../memory/requisitos/Compras/_telas/RUNBOOK-purchase-show.md),
> irmão dos de [Index/Create/Edit](../../../../memory/requisitos/Compras/_telas/). O charter segue
> `status: draft` com Non-Goals marcados *"inferência pendente de Wagner"*, então o que o RUNBOOK
> destrava é o que ele **mediu** (dual-path, 404 vs 403, barcode por omissão) — não a intenção, que
> segue com [W]. A contagem de UC abaixo ainda é a de antes: promover exige teste que cite o UC,
> senão nasce órfão e o `casos-gate` G-2 (required) bloqueia quem for atendê-lo.

---

## ✅ Dívida de prova — os 6 UC têm lane; 2 com defesa de COMPORTAMENTO

> ✅ **Atualização de 2026-09-05 — o texto abaixo continua verdadeiro para o dia em que foi escrito
> e fica inteiro; o que mudou está aqui.** A leva [#6824](https://github.com/wagnerra23/oimpresso.com/pull/6824)
> / [#6827](https://github.com/wagnerra23/oimpresso.com/pull/6827) / [#6841](https://github.com/wagnerra23/oimpresso.com/pull/6841)
> fechou o diretório: **os 10** arquivos de `tests/Feature/Purchase/` estão na allowlist do
> [`purchase-pest.yml`](../../../../.github/workflows/purchase-pest.yml). Medido em `origin/main`
> (`b863647741`): `node scripts/governance/test-lane-coverage.mjs --json` dá **0 órfãos** naquele
> diretório, e `node scripts/qa/uc-lane-coverage.mjs --check --baseline governance/uc-lane-baseline.json`
> sai **EXIT=0**. Nenhum UC desta tela aponta mais para teste que lane nenhuma roda.
>
> ⚠️ **Ganhar lane não muda a NATUREZA da prova.** Os status foram reconciliados em dois níveis,
> não um: `✅ comportamento · na lane` onde o teste emite request/`actingAs`, e
> `🧪 estrutural · na lane` onde ele casa texto no fonte (presence-gate, LC-11) — classificado
> contando requests por arquivo, não no olho. Um presence-gate que agora roda deixou de ser
> "verde impossível"; **continua** provando forma, não comportamento.
>
> ⚠️ **Dois números do bloco abaixo já nasciam falsos:** a pasta tem **10** arquivos, não 8; e a
> perna *"workflows que citam `tests/Feature/Purchase` → 0"* mediu uma janela em que a lane ainda
> não existia. Não restateie à mão — rode os dois comandos acima.

> ✅ **Atualização de 2026-09-05 — a errata abaixo continua verdadeira para o dia em que foi
> escrita, e fica inteira.** O que mudou: a lane
> [`purchase-pest.yml`](../../../../.github/workflows/purchase-pest.yml) **existe** e roda em CI, e
> os UC **01 `[T0]`** e **05 `[V0]`** ganharam contrato de comportamento em
> [`PurchaseShowTenantContratoTest`](../../../../tests/Feature/Purchase/PurchaseShowTenantContratoTest.php)
> — as **duas** camadas de falha que a errata nomeia, fechadas para esses dois.
> Os UC **02, 03, 04 e 06** seguem `🔴 sem lane`.
>
> ⚠️ **E a errata acertou por um motivo a mais do que sabia, no caso do UC-03.** Ela retirou o
> selo *"estrutural (correto)"* dele por AUSÊNCIA DE LANE. Medido depois, com a lane rodando: o
> assert `not->toContain('Barcode')` **falha** — e o que casa é o **comentário da linha 9** de
> `Show.tsx`, que documenta o próprio bug-fix do 500. Ou seja, mesmo COM lane aquele UC não ficaria
> verde: o instrumento não distingue *renderizar* barcode de *falar sobre* barcode. Ver
> §Divergências — as 3 saídas possíveis estão escritas lá, e a escolha é [W].

> ⚠️ **Correção da v1 deste arquivo (2026-09-05), registrada e não apagada.** A v1 tratava o
> `ShowPageTest` como um teste que **executa** e classificava a dívida como sendo **só**
> presence-gate — chegando a abrir exceção para os UC 03 e 06 (*"🧪 estrutural (correto)"*, sem
> `⚠️`), como se ali houvesse defesa adequada. **O presence-gate é real — mas não era o problema
> principal, e a premissa de que o teste roda era falsa.** Eu medi a perna do **assert** (o que ele
> prova) e **não medi a perna da LANE** (se alguém o invoca). Quem pegou foi o gate
> `uc-lane-coverage` do CI, reprovando os 6 UC desta tela com *"existe e NENHUMA lane
> roda"*. O gate estava certo; eu estava errado.

Medição em `origin/main` (2026-09-05), **três pernas**, todas contadas:

| perna | resultado |
|---|---|
| workflows que citam `tests/Feature/Purchase` (`git grep -c -- .github/`) | **0** |
| linhas `Purchase` em `.github/ci-sqlite-pest.list` (542 linhas) | **0** |
| arquivos de teste em `tests/Feature/Purchase/` | **8** |

**Os 8 arquivos de teste do Purchase são órfãos de CI.** Nenhuma lane os executa — nem a MySQL por
módulo, nem a sqlite curada do `ci.yml`. Logo o `ShowPageTest` **também não roda**:

| teste | requests HTTP | asserts de presença | executa? |
|---|---:|---:|---|
| [`ShowPageTest`](../../../../tests/Feature/Purchase/ShowPageTest.php) | **0** | **44** | 🔴 **não — sem lane** |

**Duas camadas de falha, e a de cima é a que a v1 não tinha nomeado:**

1. **Sem lane** — o teste nunca é invocado. Nas palavras do próprio gate: *"teste fora de toda lane
   é 'verde impossível': existe, pode estar vermelho há meses, e nenhum PR o acorda."*
2. **Presence-gate** — mesmo ganhando lane, o que ele prova é que certas *strings* existem em
   `Show.tsx` e em `PurchaseController.php`. Ele lê os arquivos-fonte e casa texto: pega a
   **remoção** de um trecho, mas não monta tenant, não emite request e não valida resposta. É a
   classe [LC-11](../../../../memory/LICOES_CODE.md), que o ledger alarma com 11 ocorrências.

**Consequência (revista em 2026-09-05):** os UC **01** e **05** têm defesa ativa — comportamental
**e** executada. Os UC **02, 03, 04 e 06** seguem sem nenhuma das duas. Sobre os UC 03 e 06, que a
v1 classificava como *"estrutural (correto)"*: o 06 de fato tem no presence-gate o instrumento
certo e só lhe falta lane; o **03 não** — medido, o critério dele está errado, e lane nenhuma o
deixaria verde (ver o bloco de atualização no topo desta seção).

**Por que o conserto dos outros 4 não está aqui:** o gate diz, com todas as letras, *"conserto NÃO é
mexer na allowlist por conta própria — por que ela existe (custo de CI? teste instável escondido?)
é decisão [W]"*. Concordo, e o motivo é concreto: a pasta `tests/Feature/Purchase/` devolve
**6 failed · 6 skipped · 90 passed (214 assertions)** no CT 100. Pôr esses 8 arquivos na lane
trocaria "invisível" por "vermelho permanente". A lane nasceu com allowlist para admitir só o
comprovadamente verde e crescer daí — o caminho é converter, um UC por vez.

---

## Rastreabilidade

| UC | Título | Tipo | Âncora de contrato | Teste que cita | Status |
|---|---|---|---|---|---|
| UC-PURSHW-01 | Detalhe nunca resolve compra de outro tenant | must `[T0]` | charter Non-Goal 4 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) | `PurchaseShowTenantContratoTest` | ✅ comportamento · na lane |
| UC-PURSHW-02 | Toda requisição recebe a Page React | must | charter §Backend · [ADR 0104](../../../../memory/decisions/0104-processo-mwart-canonico-unico-caminho.md) | `ShowPageTest` | ⬜ não verificado |
| UC-PURSHW-03 | A tela **não** renderiza barcode (mata o 500 do legado) | must `[reg]` | charter §Backend (bug-fix declarado) | `ShowPageTest` | 🧪 estrutural · na lane |
| UC-PURSHW-04 | Editar/Excluir só aparecem com a permissão | must | charter Goals · Anti-hooks | `ShowPageTest` | 🧪 estrutural · na lane |
| UC-PURSHW-05 | A tela não recalcula totais — exibe o que o controller mandou | must `[V0]` | charter Non-Goal 3 | `PurchaseShowTenantContratoTest` | ✅ comportamento (metade backend) · na lane |
| UC-PURSHW-06 | A Page não decide tenant — `business_id` vem das props | must `[T0]` | charter Non-Goal 4 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) | `ShowPageTest` | 🧪 estrutural · na lane |
| UC-PURSHW-07 | Preços propostos pelo recebimento aparecem no detalhe, com aviso da regra em Conferido | must `[T0]` | SPEC US-COM-028 · charter Goals | `PropostasDePrecoContratoTest` | 🧪 sem veredito |
| UC-PURSHW-08 | Aprovar grava o preço proposto e devolve a margem de antes | must `[V0]` | SPEC US-COM-028 · US-COM-026 (`aplicar`) | `PropostasDePrecoContratoTest` | 🧪 sem veredito |
| UC-PURSHW-09 | Recusar mantém o preço; aprovar exige `product.update`, a empresa certa e o preço de antes | must `[T0]` `[V0]` | SPEC US-COM-028 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) | `PropostasDePrecoContratoTest` | 🧪 sem veredito |
| UC-PURSHW-10 | Inspeção da compra recebida: o reprovado sai do estoque e vira devolução ao fornecedor | must `[V0]` | SPEC US-COM-034 | `InspecaoDoRecebimentoTest` | ⬜ não verificado (lane compras-pest sem veredito ainda) |
| UC-PURSHW-11 | Inspeção desligada por padrão; soma errada, reprovado sem motivo, segunda inspeção e compra de outra empresa são recusados | must `[T0]` | SPEC US-COM-034 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) | `InspecaoDoRecebimentoTest` | ⬜ não verificado (lane compras-pest sem veredito ainda) |
| UC-PURSHW-12 | Aprovar a proposta de preço deixa registro no `activity_log`, com o preço de antes e o de depois | must `[V0]` | SPEC US-COM-028 · auditoria Compras 2026-11-05 D4 | `PropostasDePrecoContratoTest` | 🧪 sem veredito |
| UC-PURSHW-14 | Item da compra importada sem produto aparece como texto e entra no subtotal; o total segue o do banco | must `[T0]` `[V0]` | decisão [W] 2026-12-15 (2A) · `CASOS-DE-USO.md` UC-MIG-CMP-02 | `PurchaseShowItensTextoContratoTest` | 🧪 sem veredito |
| UC-PURSHW-15 | Compra sem alíquota mostra "Impostos da nota" e as despesas adicionais; o total segue o do banco | must `[V0]` | decisões 2 e 3 de 2026-12-17 · UC-PURSHW-05 | `PurchaseShowItensTextoContratoTest` | 🧪 sem veredito |
| UC-PURSHW-16 | Excluir pelo detalhe leva para a lista; recusado, fica no detalhe | must `[V0]` | charter Anti-hooks | `ExcluirPelaTelaReactTest` | 🧪 veredito na lane |

---

## UC-PURSHW-01 · Detalhe nunca resolve compra de outro tenant · `must` `[T0]`

- **Persona:** Wagner / WR2 SC (biz=1) — o detalhe expõe fornecedor, custo unitário e margem; um
  vazamento aqui entrega a estrutura de custo do concorrente.
- **Aceite:** Dado uma compra do negócio 98 · Quando o usuário do negócio 1 pede
  `GET /purchases/{id}` · Então **não** recebe o detalhe (404/403 conforme o canon da rota). E,
  como **controle positivo**, o mesmo endpoint para uma compra do próprio negócio responde 200 —
  sem o par, um `abort` incondicional passaria no teste.
- **Teste:** [`PurchaseShowTenantContratoTest`](../../../../tests/Feature/Purchase/PurchaseShowTenantContratoTest.php)
  — *"UC-PURSHW-01 (A · controle positivo) o detalhe da PROPRIA compra responde 200"* ·
  *"UC-PURSHW-01 (B · contrato T0) o detalhe de compra de OUTRO business responde 404"*.
  Os asserts de [`ShowPageTest`](../../../../tests/Feature/Purchase/ShowPageTest.php) **permanecem
  no arquivo**, mas seguem sem lane.
- **Contrato:** charter §Non-Goals item 4 (*"IDs de outro negócio devem retornar 404/403"*) ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** o model `Transaction` **não tem global scope** — o isolamento é escrito
  à mão em cada query. Essa mesma ausência produziu um IDOR de escrita real no `update` desta mesma
  controller ([`UpdateCrossTenantIdorTest`](../../../../tests/Feature/Purchase/UpdateCrossTenantIdorTest.php)).
- **Status: ✅ comportamento · na lane** (2026-09-05) — a compra vizinha é criada e a rota responde
  **404** (não 403: não revelar a existência do recurso alheio, ADR 0093 defense-in-depth), com o
  controle positivo (200 na própria) que impede o verde por vácuo — sem ele, um `abort()`
  incondicional ou uma rota quebrada dariam 404 em tudo e pareceriam isolamento.
  **Morde:** `show()` resolvendo sem `where('business_id')` ⇒ `1 failed`, exatamente no assert do
  404, com os 3 outros verdes. Deixou de ser *"o UC mais caro do arquivo e o menos defendido"*.

---

## UC-PURSHW-02 · Toda requisição recebe a Page React · `must`

- **Persona:** Maiara/Felipe abrem o detalhe pelo SPA, pela aba Compras do contato ou por um
  pagamento; em todos os casos cai na mesma tela.
- **Aceite:** Dado `PurchaseController@show` · Quando o request chega, seja visita Inertia, GET comum
  ou XHR sem `X-Inertia` (o que o modal antigo fazia) · Então devolve a Page Inertia `Purchase/Show`.
- **Mudança de 2026-10-27 (cutover F5):** até aqui o XHR sem `X-Inertia` recebia a Blade
  `purchase.show`, um fragmento de modal já quebrado em prod pelo `DNS1D::getBarcodePNG()` do
  `show_details`. A Blade foi apagada; os três links que abriam o modal (menu e linha da aba Compras
  do contato, linha de pagamento do contato e pagamentos filhos) passaram a abrir esta tela em nova
  aba. `show_details` segue vivo: é a impressão da compra e o show do pedido de compra.
- **Teste:** [`ShowPageTest`](../../../../tests/Feature/Purchase/ShowPageTest.php) — *"Controller@show
  abre sempre a Page React (cutover 2026-10-27, sem dual path)"* · *"Controller@show não tem mais a
  Blade do modal (cutover 2026-10-27)"* · *"Controller@show tem permission re-adicionada (não
  comentada)"*. Comportamento: [`PurchaseShowTenantContratoTest`](../../../../tests/Feature/Purchase/PurchaseShowTenantContratoTest.php)
  — *"UC-PURSHW-01 (C · cutover 2026-10-27)"*.
- **Contrato:** charter §Backend · [ADR 0104 MWART](../../../../memory/decisions/0104-processo-mwart-canonico-unico-caminho.md) (F5 CUTOVER autorizado por [W] em 2026-10-27).
- **Regressão que defende:** a asserção *"permission re-adicionada (não comentada)"* existe porque a
  permissão **já esteve comentada** neste método. Um `//` numa linha de autorização é a mudança mais
  barata de escrever e a mais cara de descobrir.
- **Status: ⬜ não verificado** — o caso mudou no cutover de 2026-10-27 e ainda não rodou. A prova de comportamento é o *"UC-PURSHW-01 (C)"* de `PurchaseShowTenantContratoTest`, na lane `purchase-pest`.

---

## UC-PURSHW-03 · A tela **não** renderiza barcode (mata o 500 do legado) · `must` `[reg]`

- **Persona:** qualquer operador abrindo o detalhe de uma compra — o legado devolvia **500**, ou
  seja, a tela simplesmente não abria.
- **Aceite:** Dado `Show.tsx` · Quando o arquivo é lido · Então **não** existe geração de código de
  barras no detalhe (o Blade legado gerava via DNS1D e estourava). A impressão de etiqueta é fluxo
  dedicado (`/labels/show`), não responsabilidade desta tela.
- **Teste:** [`ShowPageTest`](../../../../tests/Feature/Purchase/ShowPageTest.php) — *"Page NÃO
  renderiza barcode (bug-fix por omissão — linha 430 Blade DNS1D)"*.
- **Contrato:** charter §Backend (*"substitui os Blade legacy show + show_details (430+ linhas) e
  mata o bug 500 do barcode"*).
- **Regressão que defende:** um bug-fix **por omissão** é o mais frágil que existe — nada no código
  explica por que aquilo *não* está lá, então a próxima pessoa que buscar paridade com o Blade
  reintroduz o barcode de boa-fé e ressuscita o 500.
- **Status: 🧪 estrutural · na lane** — aqui o contrato *é* a ausência de um literal no arquivo, então o
  presence-gate **seria** o instrumento certo, não um substituto de teste de comportamento. Só que
  ele também não roda — instrumento certo, nunca acionado. A v1 marcava *"🧪 estrutural (correto)"*
  sem `⚠️`; a exceção valia para o eixo do presence-gate, e some no eixo da lane. Num bug-fix **por
  omissão** isso é o pior caso: nada no código explica por que o barcode não está lá, e não há teste
  ativo que reclame quando alguém o reintroduzir de boa-fé.

---

## UC-PURSHW-04 · Editar/Excluir só aparecem com a permissão · `must`

- **Persona:** operador de conferência (só leitura) não pode ver botão que ele não pode usar.
- **Aceite:** Dado o detalhe renderizado · Quando o usuário não tem `purchase.update` /
  `purchase.delete` · Então os botões Editar e Excluir **não** são renderizados — e a exclusão,
  quando disponível, exige `confirm()` com a referência da compra antes do `router.delete`.
- **Teste:** [`ShowPageTest`](../../../../tests/Feature/Purchase/ShowPageTest.php) — *"Page respeita
  permissions (update/delete renderizam condicionalmente)"* · *"Page tem botões ação
  Voltar/Imprimir/Editar/Excluir"* · *"Controller@showInertia retorna permissions completas"*.
- **Contrato:** charter §Goals · §Anti-hooks (*"Exclusão nunca dispara sozinha"*).
- **Regressão que defende:** esconder o botão é UX; **o backend continua sendo a autoridade**. Este
  UC defende a metade visível — a metade de servidor pertence ao Edit/Destroy e está registrada em
  `[BACKLOG]` porque não há teste que a exercite.
- **Status: 🧪 estrutural · na lane** — casamento de texto no `.tsx`; nenhum usuário sem permissão é montado, e
  nenhuma lane executa o casamento de texto.

---

## UC-PURSHW-05 · A tela não recalcula totais — exibe o que o controller mandou · `must` `[V0]`

- **Persona:** **Larissa @ ROTA LIVRE (biz=4)** — o total exibido tem que ser o total gravado; um
  arredondamento diferente no cliente faz a tela discordar do financeiro.
- **Aceite:** Dado o detalhe de uma compra · Quando os totais (subtotal, desconto, impostos, frete,
  total, pago, a pagar) são exibidos · Então os valores vêm prontos do controller e a tela apenas
  **formata** em pt-BR — nunca recalcula, nunca reagrega.
- **Teste:** [`PurchaseShowTenantContratoTest`](../../../../tests/Feature/Purchase/PurchaseShowTenantContratoTest.php)
  — *"UC-PURSHW-05 [V0] o final_total do payload e o do BANCO, nao uma derivacao das linhas"* ·
  *"UC-PURSHW-05 [V0] antes -> depois: mudar o total no banco move o payload na MESMA medida"*.
  Os asserts de formatação de [`ShowPageTest`](../../../../tests/Feature/Purchase/ShowPageTest.php)
  **permanecem no arquivo**, mas seguem sem lane.
- **Contrato:** charter §Non-Goals item 3 (*"Não recalcula totais no cliente — os valores vêm
  prontos do controller"*) · [proibicoes §REGRA MESTRE — CÁLCULO DE VALOR](../../../../memory/proibicoes.md).
- **Regressão que defende:** o incidente de 2026-06-05 (biz=4) inflou 16 vendas ~×100k porque um
  número atravessou uma fronteira de formatação com a interpretação errada de separador. Cálculo em
  duas camadas é a porta por onde isso entra; esta tela é explicitamente **uma camada só**.
- **Status: ✅ comportamento (metade backend) · na lane** (2026-09-05) — e o recorte importa, então
  fica dito: *"a TELA não recalcula"* é contrato do `.tsx` e só Playwright provaria. O que o teste de
  request prova é **a metade que decide o resultado**: o valor que chega à tela é o do **banco**, não
  uma derivação. A prova é uma discrepância deliberada — a compra nasce com `final_total` 1234,56 e
  **sem** `purchase_lines`, então qualquer agregação daria 0; se o payload trouxer 1234,56, o número
  atravessou intacto. Um assert que só comparasse payload×banco ficaria verde mesmo com
  `final_total = $net_total`, porque numa compra bem-comportada os dois coincidem — a discrepância
  é o que discrimina. Segundo caminho (a REGRA MESTRE exige dois): antes→depois, mudar o total no
  banco move o payload na mesma medida, com número concreto.
  **Morde:** trocar `$final_total = (float) $purchase->final_total` por `$net_total` ⇒ `2 failed` —
  caem os **dois** caminhos, que é o comportamento esperado de uma prova de valor.

---

## UC-PURSHW-06 · A Page não decide tenant — `business_id` vem das props · `must` `[T0]`

- **Persona:** Wagner — o front nunca é a autoridade sobre de quem é o dado.
- **Aceite:** Dado `Show.tsx` · Quando o arquivo é lido · Então **não** existe `business_id`
  hardcoded; o recorte de tenant é resolvido no controller e chega pronto nas props.
- **Teste:** [`ShowPageTest`](../../../../tests/Feature/Purchase/ShowPageTest.php) — *"Page NÃO tem
  business_id hardcoded (vem das props via Controller)"*.
- **Contrato:** charter §Non-Goals item 4 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** um `business_id` fixo numa Page parece constante de config em review e
  só se revela no segundo tenant.
- **Status: 🧪 estrutural · na lane** — ausência de literal *é* o contrato, então o presence-gate **seria** o
  instrumento certo. Só que ele também não roda — instrumento certo, nunca acionado. A v1 marcava
  *"🧪 estrutural (correto)"* sem `⚠️`; a exceção valia para o eixo do presence-gate, e some no eixo
  da lane.

---

## UC-PURSHW-07 · Preços propostos pelo recebimento aparecem no detalhe · `must` `[T0]`

- **Persona:** dono que deixou a regra de custo em "Propõe novo preço" (Fluxos › Empresa, card Compra).
- **Aceite:** Dado uma compra recebida que gerou proposta · Quando abro o detalhe · Então a seção
  "Preços propostos" lista produto, custo antes→depois, preço antes→proposto e a situação. Outra empresa
  não vê a proposta, nem pelo id da compra. Com a regra em Conferido, a seção avisa que a compra não tem
  essa etapa e que o recebimento não atualiza custo nem preço.
- **Teste:** [`PropostasDePrecoContratoTest`](../../../../Modules/Compras/Tests/Feature/PropostasDePrecoContratoTest.php).
- **Contrato:** SPEC US-COM-028 · charter Goals.
- **Status: 🧪 sem veredito**

## UC-PURSHW-08 · Aprovar grava o preço proposto e devolve a margem de antes · `must` `[V0]`

- **Aceite:** Dado custo 11,0000/12,1000, preço 15,0000/16,5000 e proposta 18,1500 (imposto 10%) ·
  Quando aprovo · Então o preço fica 16,5000/18,1500 e a margem 50,0000 — o mesmo que a regra `aplicar`
  daria no recebimento (segundo caminho, no próprio teste). A proposta fica `aprovada`, com quem e quando.
- **Teste:** [`PropostasDePrecoContratoTest`](../../../../Modules/Compras/Tests/Feature/PropostasDePrecoContratoTest.php).
- **Contrato:** SPEC US-COM-028 · US-COM-026 (`aplicar`) · regra mestre de valor (proibicoes.md).
- **Status: 🧪 sem veredito**

## UC-PURSHW-09 · Recusar mantém o preço; aprovar tem três travas · `must` `[T0]` `[V0]`

- **Aceite:** Recusar não muda a variação. Aprovar recusa quando o preço mudou depois da proposta
  (sobrescreveria a mudança), devolve 403 sem `product.update` e 404 para proposta de outra empresa.
- **Teste:** [`PropostasDePrecoContratoTest`](../../../../Modules/Compras/Tests/Feature/PropostasDePrecoContratoTest.php).
- **Contrato:** SPEC US-COM-028 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Status: 🧪 sem veredito**

## UC-PURSHW-10 · Inspeção da compra recebida: o reprovado vira devolução · `must` `[V0]`

- **Persona:** quem recebe a mercadoria e confere a qualidade (o comprador ou o conferente da loja).
- **Aceite:** **Dado** uma compra recebida com 10 lonas a 12,50, **quando** a inspeção marca 7
  aprovadas e 3 reprovadas (motivo "rasgada"), **então** o estoque vai de 10 a 7 (saldo e soma das
  compras recebidas) e nasce uma devolução de compra de 3 × 12,50 = 37,50. Tudo aprovado não mexe no
  estoque nem cria devolução; tudo reprovado zera a linha no estoque.
- **Regressão que defende:** o reprovado ficar à venda no estoque disponível, ou a devolução sair com
  valor diferente do que a tela de devolução de compra calcularia.
- **Teste:** [`InspecaoDoRecebimentoTest`](../../../../Modules/Compras/Tests/Feature/InspecaoDoRecebimentoTest.php).
- **Contrato:** SPEC US-COM-034. A tela vem depois do protótipo; hoje é o serviço.
- **Status: ⬜ não verificado** — a lane `compras-pest` ainda não deu veredito.

## UC-PURSHW-11 · Inspeção desligada por padrão e com travas · `must` `[T0]`

- **Persona:** o mesmo conferente; e, para o isolamento, um usuário da empresa 99 (adversária).
- **Aceite:** **Dado** a compra recebida da empresa 98, **quando** a inspeção chega com a chave
  `compras_inspecao_recebimento` desligada, com aprovado + reprovado diferente do recebido, com
  reprovado sem motivo, pela segunda vez na mesma linha, ou pela empresa 99 (mesmo com a chave dela
  ligada), **então** é recusada e o estoque não muda.
- **Regressão que defende:** feature ligada sem decisão da empresa; estoque baixado duas vezes pela
  mesma linha; uma empresa mexer no estoque e na devolução de outra (Tier 0).
- **Teste:** [`InspecaoDoRecebimentoTest`](../../../../Modules/Compras/Tests/Feature/InspecaoDoRecebimentoTest.php).
- **Contrato:** SPEC US-COM-034 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Status: ⬜ não verificado** — a lane `compras-pest` ainda não deu veredito.

---

## UC-PURSHW-12 · Aprovar a proposta de preço deixa registro · `must` `[V0]`

- **Persona:** quem aprova o preço proposto pelo recebimento (`product.update`).
- **Aceite:** **Dado** uma proposta pendente, **quando** ela é aprovada, **então** o `activity_log` ganha uma
  entrada `compras_preco_proposto_aprovado` na variação, na empresa da proposta, com quem aprovou, o id da
  proposta e os preços de antes e de depois. A recusa grava `compras_preco_proposto_recusado` (código no mesmo PR; este teste exerce só a aprovação).
- **Regressão que defende:** aprovar muda o preço de venda do produto, e até 2026-11-06 nada registrava quem
  mudou nem qual era o preço anterior.
- **Teste:** [`PropostasDePrecoContratoTest`](../../../../Modules/Compras/Tests/Feature/PropostasDePrecoContratoTest.php).
- **Contrato:** SPEC US-COM-028 · auditoria Compras 2026-11-05, achado D4 (lote 2.4).
- **Status: 🧪 sem veredito**

---

## UC-PURSHW-13 · Excluir compra pelo detalhe pede confirmação no diálogo do DS · `must`
- **Aceite:** Dado o detalhe de uma compra e permissão de excluir · Quando clico em "Excluir" · Então abre o diálogo "Excluir compra?" com a referência; só o "Excluir" do diálogo chama `DELETE /purchases/{id}`; o `confirm()` nativo não é usado.
- **Fonte:** mesmo contrato da lista (`Index.casos.md` UC-PURIDX-08).
- **Teste:** `tests/js/estoque-compras-usabilidade.test.tsx` (vitest, job Frontend / Vite build) — `describe('UC-PURSHW-13 · …')`.
- **Status: 🧪**

## UC-PURSHW-14 · O item da compra importada cujo produto não existe mais aparece como texto e entra no subtotal · `must` `[T0]` `[V0]`
- **Persona:** quem abre uma compra antiga trazida do Delphi e confere os itens contra o total da nota. Se o item cujo produto foi apagado sumir da tabela, a soma dos itens fica menor que o total e a compra parece errada.
- **Aceite:** Dado uma compra sem item em texto · Quando abro `/purchases/{id}` · Então `purchase.itens_texto` é uma lista vazia e o subtotal não muda. Dado os itens "PS2 · Placa PS 2mm · 3 UN a 12,50" e "Parafuso · 2 UN a 0,335", gravados pelo importador em `itens_historico_texto` · Então os dois vêm em `purchase.itens_texto` com código, descrição, quantidade, unidade, valor unitário e subtotal (37,50 e 0,67), `itens_texto_total` é 38,17, o subtotal (`net_total`) sobe exatamente 38,17, e o total da nota (`final_total`) segue o do banco, sem mudar. A tela mostra cada um na tabela de itens com "produto não cadastrado". Um item em texto de outra empresa apontando para a mesma compra não aparece nem entra na soma.
- **Âncora:** decisão [W] 2026-12-15, "2A" (`memory/decisions/proposals/2026-12-14-mesmo-produto-repetido-na-venda-decisao-w.md`) · `scripts/legacy-migration/CASOS-DE-USO.md` UC-MIG-CMP-02. Mesmo contrato da venda (`Sells/Show.casos.md` UC-VSHOW-28).
- **Teste:** `tests/Feature/Purchase/PurchaseShowItensTextoContratoTest.php` — `UC-PURSHW-14`.
- **Status: 🧪** — roda na lane `purchase-pest`.

## UC-PURSHW-15 · Compra sem alíquota mostra "Impostos da nota" e as despesas adicionais · `must` `[V0]`
- **Persona:** quem abre uma compra trazida do Delphi (ou lançada sem alíquota) e confere a conta do detalhe. Sem essas linhas, subtotal − desconto + frete não chega ao total mostrado.
- **Aceite:** Dado uma compra sem alíquota (`tax_id` vazio) e sem imposto nem despesa · Quando abro `/purchases/{id}` · Então `tax_breakdown` e `additional_expenses` vêm vazios. Dado a mesma compra com imposto 100,00, "Outras despesas" 30,00 e uma despesa de 5,50 sem nome · Então `tax_breakdown` traz "Impostos da nota" 100,00, `additional_expenses` traz "Outras despesas" 30,00 e "Despesa adicional" 5,50, e o total da nota (`final_total`) segue o do banco, sem mudar.
- **Âncora:** decisões 2 e 3 de [`2026-12-16-compra-importada-impostos-no-total-decisao-w.md`](../../../../memory/decisions/proposals/2026-12-16-compra-importada-impostos-no-total-decisao-w.md) · UC-PURSHW-05 (a tela não recalcula o total).
- **Teste:** `tests/Feature/Purchase/PurchaseShowItensTextoContratoTest.php` — `UC-PURSHW-15`.
- **Status: 🧪** — roda na lane `purchase-pest`.

## UC-PURSHW-16 · Excluir pelo detalhe leva para a lista; recusado, fica no detalhe · `must` `[V0]`
- **Aceite:** Dado o detalhe de uma compra recebida · Quando excluo · Então vou para a lista com o aviso, porque o detalhe deixou de existir, e o estoque sai uma vez · E, se a compra não pode ser excluída, continuo no detalhe com o motivo e o saldo não muda.
- **Regressão que defende:** a resposta era o JSON da tela antiga: a compra sumia e a pessoa ficava no detalhe dela, com a janela de erro do sistema.
- **Teste:** `tests/Feature/Estoque/ExcluirPelaTelaReactTest.php` — `UC-PURSHW-16`.
- **Status: 🧪** — veredito na lane.

## `[BACKLOG]` — achados sem contrato em 2 fontes, ou sem teste que os defenda

> Regra dura: comportamento com contrato em **≥2 fontes** vira UC com id; contrato em 1 fonte só, ou
> achado sem âncora, vira bullet sem id. UC com id sem teste é **órfão**, e o `casos-gate` G-2
> (required) bloqueia o merge de quem for atendê-lo
> ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-16).

- `[BACKLOG]` **Repromover os UC agora que a 2ª âncora existe.** O pré-requisito foi pago em
  2026-09-04 — o [`RUNBOOK-purchase-show.md`](../../../../memory/requisitos/Compras/_telas/RUNBOOK-purchase-show.md)
  mede dual-path, ordem 403→404, props e o barcode-por-omissão. O que **não** foi pago: cada
  promoção exige um teste que cite o UC (G-2), e o `ShowPageTest` de hoje é estrutural. Non-Goal
  marcado *"inferência pendente de Wagner"* segue fora — RUNBOOK mede comportamento, não decide
  intenção.
- `[BACKLOG]` **Sem timeline/histórico de auditoria.** O charter declara como Non-Goal, mas com a
  ressalva *"inferência pendente de Wagner"*. Enquanto for inferência do agente e não decisão de
  [W], não vira UC (*"UC não é canal de pedido"*).
- `[BACKLOG]` **Pagamento não é lançado nesta tela.** Mesmo caso do item acima: Non-Goal marcado
  como inferência pendente.
- `[BACKLOG]` **A autorização de servidor no destroy/update não é exercitada por teste algum desta
  tela.** UC-PURSHW-04 cobre só a face visível (o botão). A metade que importa — o backend recusar a
  ação de quem não pode — pertence ao Edit e hoje só tem
  [`UpdateCrossTenantIdorTest`](../../../../tests/Feature/Purchase/UpdateCrossTenantIdorTest.php),
  que está **sem lane E em quarentena** — dupla (ver `Edit.casos.md`).

---

## ⚠️ Divergências que precisam de [W] (não corrigidas aqui — são INTENÇÃO)

1. **O charter está `status: draft`** e diz explicitamente que [W] aprova Non-Goals + Anti-hooks
   antes de virar `live`. Três dos quatro Non-Goals trazem *"inferência pendente de Wagner"* — este
   `casos.md` só promoveu a UC os que têm apoio em outra fonte.
2. **A tela não tinha teste de comportamento nem E2E — e o que tem não roda.** `ShowPageTest` tem 44
   asserts e 0 requests, e **nenhuma lane executa o arquivo**. **Parcialmente fechado em
   2026-09-05:** a lane [`purchase-pest.yml`](../../../../.github/workflows/purchase-pest.yml)
   existe e os UC 01 `[T0]` e 05 `[V0]` têm defesa comportamental executada. Os UC **02, 03, 04 e
   06** seguem `🔴 sem lane`, e o `screen-coverage` continua marcando `Purchase · 0 de 4 E2E ·
   0 de 4 VRT` — o eixo E2E/VRT segue inteiramente descoberto.
3. **O UC-PURSHW-03 tem o CRITÉRIO errado, e o conserto muda o CONTRATO — por isso é [W].**
   A errata retirou o selo *"estrutural (correto)"* dele por ausência de lane. Medido depois, com a
   lane rodando: o assert `not->toContain('Barcode')` **falha**, e o que casa é o **comentário da
   linha 9** de `Show.tsx` — `// Mata bug 500 em prod (DNS1D::getBarcodePNG linha 430 quebrada)` —
   que documenta o próprio bug-fix. Mesmo COM lane ele não ficaria verde. A ironia é exata: a
   §Regressão deste UC diz que bug-fix por omissão é frágil porque *"nada no código explica por que
   aquilo não está lá"*; alguém escreveu a explicação — o conserto certo — e isso quebrou o teste
   que defendia o mesmo contrato. As saídas **não são equivalentes**:
   - **(a)** apertar o assert para casar **código** (`import ... Barcode`, `<Barcode`, `DNS1D::`)
     em vez da string nua — mantém o contrato e para de punir a explicação;
   - **(b)** remover o comentário de `Show.tsx:9` — faria passar, mas apaga justamente o que a
     §Regressão pede que exista;
   - **(c)** aceitar que o presence-gate não exprime este contrato e movê-lo para um teste que
     renderize a página.
   Recomendo **(a)**. Não apliquei porque mudar o critério de um UC é mudar contrato, não consertar
   bug.
4. **`UpdateCrossTenantIdorTest`, a defesa nomeada do IDOR de escrita desta controller, não roda em
   lugar nenhum.** Tem `markTestSkipped` fora de sqlite (schema sintético manual) e nenhuma lane
   sqlite o inclui. Além disso não exercita o controller: replica o padrão
   `Transaction::where('business_id',…)` inline e asserta sobre o Eloquent, com um único assert
   tocando o fonte por regex. O IDOR que ele nomeia está fechado no código — mas a prova disso é
   estrutural, e o `show()` desta mesma controller só passou a ter prova real agora (UC-01).

> 2026-12-30 · Quem não vê preço de compra, na empresa com `custo_so_para_quem_ve`: UC-EST-91 em [Movimentação](../Estoque/Movimentacao.casos.md).
