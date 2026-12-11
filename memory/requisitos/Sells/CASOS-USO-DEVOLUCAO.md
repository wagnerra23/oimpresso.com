---
id: requisitos-sells-casos-uso-devolucao
doc: casos-uso
page: /sell-return
charter: _pendente_ (tela 100% Blade — sem twin React)
module: Sells
status: ativo
updated: "2026-12-08"
---

# Casos de uso — Devolução de venda (`sell_return`)

> **Contrato da devolução**, hoje 100% Blade: zero twin React, zero charter. **Mas não é zero teste** —
> a *reintegração de estoque* já é coberta pelo módulo Estoque (ver quadro abaixo). O que falta é o
> contrato do **resto** da operação. É o maior buraco de risco do lote Vendas/PDV
> ([inventário](INVENTARIO-BLADE-VENDAS-PDV.md) §3-C) — e **mexe em estoque**.
>
> ⚠️ **Correção registrada (2026-08-18, mesma sessão).** A 1ª versão deste doc dizia *"zero teste"* e
> declarava 8 CU. Errado: meu detector procurava o nome da **view** (`sell_return.index`) dentro dos
> testes, e por isso não via os que exercitam `TransactionUtil::addSellReturn` **direto**. Varredura
> contada depois (`git grep -l -E "addSellReturn|sell_return|SellReturn" -- tests/ e2e/` → 10 arquivos)
> achou dois testes vivos. **Três CU meus eram duplicata** e foram rebaixados a ponteiro. Mesma família
> do falso-negativo dos recibos no inventário: *busca por nome não é inventário*.

## Estado em 2026-12-08 — dinheiro e estoque da devolução, regra por regra

> O parágrafo acima é de agosto e envelheceu: entre 02 e 08/12 a devolução virou **ocorrências**
> em React (ondas 1–3 do [F], PRs #11789, #11799, #11873, #11879, #11899, #11974, #11991, #12067).
> Esta seção junta, num lugar só, **como deve funcionar** (o que o histórico decidiu) e **qual teste
> defende cada regra**. Os casos de tela continuam nos donos deles:
> [Registrar](../../../resources/js/Pages/SellReturn/Ocorrencias/Registrar.casos.md) (UC-DVREG),
> [Ocorrências](../../../resources/js/Pages/SellReturn/Ocorrencias/Index.casos.md) (UC-DVOC),
> [Destinos](../../../resources/js/Pages/SellReturn/Ocorrencias/Destinos.casos.md) (UC-DVDES),
> [Nova devolução](../../../resources/js/Pages/SellReturn/Create.casos.md) (UC-SRCRE).

### Como deve funcionar (fonte: ADR 0465 + PR #12067)

1. **Cada devolução é uma ocorrência** (`DV-0001`…), com itens, motivo e destino por item. Uma venda
   aceita várias, sem repetir material: o **saldo** do item é o vendido menos o que já voltou (R1).
2. **O acumulado não mudou de lugar:** `quantity_returned` da linha e o `sell_return` da venda são a
   **soma** das ocorrências efetivadas e não canceladas (R2, R3). Por isso relatórios, API, NF-e e
   Financeiro seguem lendo uma devolução por venda.
3. **Estoque e dinheiro só se movem ao efetivar**, que é **receber a mercadoria**. Rascunho não mexe
   em nada; "aguardando recebimento" só reserva o saldo.
4. **Destino do item:** a mercadoria entra no local da venda; se o motivo manda para outro local, há
   transferência automática; se manda para **perdas**, entra e sai num ajuste anormal (o vendável não
   muda).
5. **Ocorrência efetivada não se apaga — se cancela**, e o cancelamento desfaz exatamente o que ela
   fez (estoque, acumulado, Financeiro, saldo do cliente). É recusado quando o dinheiro já saiu ou a
   NF-e de devolução existe.
6. **Caminhos antigos que mandam o total** (API do Connector, `addSellReturn`): aumentar vira uma
   ocorrência com a diferença; **diminuir é recusado**.
7. **O que fazer com o valor** (onda 3): abater das parcelas em aberto (da última para a primeira;
   o que passar vira crédito), crédito do cliente com validade, vale-troca sem validade, parcela de
   devolução a pagar, estorno na adquirente do cartão (só registra a autorização), ou cobrar
   normalmente (só venda sem nota). Ocorrência **sem escolha** (API, legado) abate o devido, como
   sempre. Caixa fechado = venda fora do prazo de edição: não deixa abater.
8. **Tier 0:** venda, linha, local, ocorrência, título e boleto de outra empresa não são achados
   (404) e nada é gravado.

### Regra → teste → lane

| Regra (linha da tabela antes→depois da ADR 0465) | Eixo | Teste | Lane | Lane obrigatória? |
|---|---|---|---|---|
| L1 primeira devolução: estoque +3, `sell_return`, título abatido | estoque + valor | `tests/Feature/Domain/Devolucao/OcorrenciaDevolucaoVendaTest.php` | Domain | **não** |
| L2 segunda devolução soma | estoque + valor | idem · `CU-DEV-03` em `tests/Feature/Estoque/DevolucaoContratoTest.php` | Domain · Estoque | não · **sim** |
| L3 passar do saldo é recusado | estoque | idem · `CU-DEV-08` em `DevolucaoGuardaContratoTest` · `UC-DVREG-06` | Domain · Estoque | não · **sim** |
| L4 rascunho não mexe; recebido efetiva | estoque + valor | idem · `UC-DVREG-03/04/05` em `DevolucaoVendaTelasContratoTest` | Domain | **não** |
| L5 cancelar desfaz exatamente | estoque + valor | idem · `UC-DVOC-07` | Domain | **não** |
| L6 motivo "perdas": ajuste anormal | estoque | `DestinoDaDevolucaoTest` | Domain | **não** |
| L7 destino em outro local: transferência | estoque | `DestinoDaDevolucaoTest` | Domain | **não** |
| L8 devolução antiga ganha ocorrência `legado` sem mudar valor | estoque + valor | `OcorrenciaDevolucaoVendaTest` · `BackfillOcorrenciasLegadoTest` | Domain | **não** |
| L9/L10 API: aumentar soma, diminuir recusa | estoque + valor | `OcorrenciaDevolucaoVendaTest` | Domain | **não** |
| Excluir devolução antiga devolve o estoque | estoque | `CU-DEV-05` em `DevolucaoContratoTest` | Estoque | **sim** |
| Desconto % não infla o valor | valor | `CU-DEV-04` em `DevolucaoContratoTest` | Estoque | **sim** |
| Abater título da venda (`UC-FDEV-01..07`) | valor | `Modules/Financeiro/Tests/Feature/DevolucaoAbateTituloContratoTest.php` | Financeiro | **sim** |
| As seis escolhas do valor (`UC-FDEV-08..19`) | valor | `tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php` | Domain | **não** |
| Vale-troca uma vez só; cancelar tira do saldo (`UC-DVOC-14/17`) | valor | `DevolucaoVendaTelasContratoTest` · `tests/Feature/Sells/ValeTrocaContratoTest.php` | Domain · Sells | não · **sim** |
| NF-e não declara o mesmo item duas vezes (`UC-DVOC-22`) | estoque fiscal | `DevolucaoNfePorOcorrenciaTest` | Domain | **não** |

Todos esses testes **rodam e passam** no `main` (lane Domain, run 48121643491, 2026-12-08:
os 8 arquivos de `tests/Feature/Domain/Devolucao` com `PASS`).

### Os casos do Financeiro da devolução (`UC-FDEV`)

Os ids eram citados pelos testes sem estar escritos em nenhum documento. Ficam declarados aqui,
na voz da decisão (PR #12067, decisões do [L] de 08/12):

- **UC-FDEV-01** devolução total de venda em aberto quita o título, sem entrada no caixa.
- **UC-FDEV-02** devolução parcial abate só o devolvido.
- **UC-FDEV-03** devolução maior que o aberto abate só até o aberto; a sobra fica como crédito.
- **UC-FDEV-04** devolução já paga ao cliente não abate: o título volta ao valor da venda.
- **UC-FDEV-05** excluir a devolução estorna o abatimento (append-only).
- **UC-FDEV-06** `[T0]` devolução de outra empresa não toca o título da venda.
- **UC-FDEV-07** o comando `financeiro:devolucoes-abater` mostra sem gravar, grava com `--apply` e não repete.
- **UC-FDEV-08** abater tira da **última** parcela para a primeira.
- **UC-FDEV-09** a sobra além do aberto vira crédito do cliente com validade (padrão 6 meses).
- **UC-FDEV-10** caixa fechado (venda fora do prazo de edição) não deixa abater, e nada muda.
- **UC-FDEV-11** crédito com validade: o uso consome o crédito; vencido, o resto sai do saldo.
- **UC-FDEV-12** vale-troca vai para o saldo e não vence; o Cliente padrão não tem crédito nem vale.
- **UC-FDEV-13** parcela a pagar vira título **pagar** no Financeiro; cancelar a ocorrência cancela o título.
- **UC-FDEV-14** estorno na adquirente só em venda no cartão, até o valor do cartão; cancelar é recusado.
- **UC-FDEV-15** "cobrar normalmente" só em venda sem nota; com NF-e autorizada some e é recusado.
- **UC-FDEV-16** cancelar desfaz: o abatimento devolve as parcelas; crédito sem uso sai do saldo; crédito usado recusa.
- **UC-FDEV-17** reembolso pela gaveta até o que falta pagar; sem `sell.payments` é 403; o modal antigo leva à gaveta.
- **UC-FDEV-18** parcela abatida com boleto fica marcada; "Reemitir boleto" cancela o antigo (nunca automático).
- **UC-FDEV-19** `[T0]` reembolso e boleto de outra empresa são 404; a escolha da 98 não toca a 99.

Decisão 4 do [L] (2026-12-10, "seguir caminho do Luiz"): a devolução **sem escolha financeira** (API,
tela antiga, ocorrência sem o bloco Financeiro) gravada a partir de 2026-12-10 não abate mais a parcela
da venda — nasce a parcela a pagar ao cliente, como no "abater" da tela nova. Teste:
`Modules/Financeiro/Tests/Feature/DevolucaoSemEscolhaAPagarContratoTest.php`.

- **UC-FDEV-20** venda com parcela em aberto: a parcela da venda não muda, nasce a parcela a pagar (compensação, hoje), o Financeiro agrupa.
- **UC-FDEV-21** venda quitada: a mesma parcela a pagar; nada de crédito automático no saldo do cliente.
- **UC-FDEV-22** editar a devolução ajusta a parcela a pagar (cancela a livre e lança a nova); excluir cancela; paga ou agrupada não diminui.
- **UC-FDEV-23** devolução gravada antes de 2026-12-10 segue abatendo como sempre; o comando `financeiro:devolucoes-abater` não toca as novas.
- **UC-FDEV-24** `[T0]` a parcela a pagar da 98 não aparece na 99; devolução na 99 apontando venda da 98 não gera nada.

### O que esta conferência achou

1. **A lane Domain não é obrigatória e disparava só com `app/Domain/**`.** É nela que moram 11 das
   15 linhas da tabela acima. Mexer em `DevolucaoVendaTituloService`, `TituloAutoService`,
   `TransactionUtil::addSellReturn`, `SellReturnController`, `DevolucaoVendaController` ou
   `ValeTrocaService` **não rodava** esses testes, e se rodassem vermelhos o merge seguia.
   O gatilho foi ampliado no mesmo PR desta seção; **tornar a lane obrigatória é decisão do [W]**.
2. **A ADR 0465 segue `proposto`** com três ondas já em produção em cima dela — ratificar é do [W].
3. O caminho do `Modules/Vestuario` ganhou lastro (`CU-DEV-09`, seção abaixo). Segue aberto o `CU-DEV-07`.

## O que JÁ tem dono (não reescrever aqui)

| Comportamento | UC dono | Teste | Dono do doc |
|---|---|---|---|
| Devolução reintegra `qty_available` | `UC-EST-03` | `tests/Feature/Estoque/EstoqueDevolucaoVendaTest.php` | [DOC-RAIZ-ESTOQUE](../Estoque/DOC-RAIZ-ESTOQUE.md) |
| Devolução **parcial** reintegra só o devolvido | `UC-EST-03` | idem (2º `it`) | idem |
| Devolução é *reason-agnostic* (dinheiro / crédito) | `UC-EST-04` | `EstoqueDevolucaoVestuarioTest.php` | idem |
| Tier 0 — devolver `sell_line` de outro business é rejeitado | `UC-EST-04` | idem (3º `it`) | idem |

> Se algum destes precisar mudar, **muda lá** — este doc só aponta.

**Vocabulário (fonte única, com gate):** [`memory/dominio/vendas.md`](../../dominio/vendas.md) —
devolução = `sell_return`; o termo canônico é **"devolução"**, **nunca "estorno"** (estorno é de
*pagamento*, domínio financeiro). O `dominio:check` (G-4) falha o CI se um enum divergir.

**Legenda de status:** ✅ passa (com prova no manifesto) · 🧪 em prova parcial · ⬜ não verificado ·
❌ quebrou. Nenhum dos **5 CU deste doc** tem teste hoje — os ⬜ são exatamente o trabalho.

## Onde o teste vai morar (já tem dono — não criar lane)

`tests/Feature/Estoque/DevolucaoContratoTest.php` → entra na lane **`estoque-pest`**, que é
**REQUIRED** desde a [ADR 0369](../../decisions/0369-tres-lanes-pest-valor-estoque-lei-required-emenda-0314.md)
e cobre no próprio nome *"movimentação de saldo (venda/compra/devolução) no MySQL real"*.

A seleção é **árvore menos quarentena** (`.github/estoque-pest-quarantine.list`, 19 linhas, nenhuma de
devolução) → **arquivo novo entra rodando**, sem allowlist a editar. Roda no **CT 100**, nunca local
([proibicoes §Ambiente](../../proibicoes.md)); tenant de teste é o fictício **98**
([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)) — **biz=4 jamais**.

> Higiene do gatilho: o `paths:` do bloco `push` da lane não lista `SellReturnController.php` nem
> `TransactionUtil.php`. Não é buraco no fluxo normal (o bloco `pull_request` roda **sem** filtro de
> paths), mas somar os dois ao `push` é correto quando este contrato entrar.

---

## Rastreabilidade

Só o **delta** — 5 CU. O que já tem dono está no quadro acima e **não** ganha id novo aqui.

| CU | Caso de uso | Prio | Eixo Tier 0 | Status |
|---|---|---|---|---|
| CU-DEV-03 | Segunda devolução **soma** numa ocorrência nova; diminuir é recusado (ADR 0465) | must | estoque | 🧪 **provado no CI** |
| CU-DEV-04 | Valor da devolução não infla (desconto %) | must | valor | 🧪 **provado no CT 100** |
| CU-DEV-05 | Excluir devolução devolve o estoque ao estado anterior | must | estoque | 🧪 **provado no CT 100** |
| CU-DEV-07 | `access_own_sell_return` limita a devolução própria | must | permissão | ⬜ **sem veredito** |
| CU-DEV-08 | Devolver mais do que foi vendido é recusado | must | estoque | 🧪 **corrigido — trava landada** |
| CU-DEV-09 | Devolução do Vestuário também precisa de lastro na venda | must | estoque + valor | 🧪 **provado no CT 100** |

**Veredito de 2026-08-18** — `docker exec ... php artisan test`, container `oimpresso-staging`, MySQL
real, `business_id=98`:

- `DevolucaoContratoTest` → **3 passed · 16 assertions**, os três nomes visíveis no output (rodou, não
  pulou). Sobe a 🧪, não a ✅: falta o veredito entrar no manifesto G-7.
- `DevolucaoGuardaContratoTest` → **CU-DEV-08 ❌ CONFIRMADO · CU-DEV-07 sem veredito**.

### CU-DEV-08 — achado confirmado **e corrigido** (eixo ESTOQUE Tier 0)

**O achado.** Com o controle positivo VERDE (devolução válida de `2` creditou o estoque — logo o POST
executa mesmo), o contrato reprovou: `POST /sell-return` com quantidade `100` numa venda de `10` levou
`qty_available` de `10.0` para `110.0`. Cem unidades que nunca saíram entraram no estoque.

**A decisão.** [W] em 2026-08-18: *"precisa ter lastro"*.

**Onde a trava ficou, e por quê.** Em `TransactionUtil::addSellReturn`, **antes de qualquer escrita** —
não no controller. Varredura contada dos chamadores: **dois** (`SellReturnController@store` e a **API
pública** `Modules\Connector` .../`Api\SellController@addSellReturn`). Travar só no web deixaria a API,
a superfície mais exposta, aberta.

**Prova em dois caminhos (REGRA MESTRE §1):**

1. *Teste* — `CU-DEV-08` foi de ❌ a ✅, com o controle positivo continuando verde (a devolução válida
   ainda credita, então o verde não é por não-execução). Suíte de devolução: **9 passed / 29 assertions**,
   incluindo os preexistentes `UC-EST-03` e `UC-EST-04` — sem regressão.
2. *Fronteira medida* — venda de `10`:

   | Devolveu | Estoque | Resultado |
   |---:|---|---|
   | 1 | 10 → 11 | aceito |
   | 9,9999 | 10 → 20 | aceito |
   | **10 (total)** | 10 → 20 | **aceito** |
   | 10,5 | 10 → **10** | recusado |
   | 11 | 10 → **10** | recusado |
   | 100 | 10 → **10** | recusado |

   A devolução **total** — o caso legítimo mais comum — continua passando. Era o risco real do fix.

**Dois defeitos do próprio fix, pegos antes de fechar:** (a) a 1ª versão comparava com `num_f`, que
devolve **string formatada** — comparação lexicográfica em código de estoque; (b) a mensagem usava
`num_f`, que lê `session('currency')` sem fallback e **estoura fora de request** — a API do Connector
e qualquer job cairiam num `ErrorException` genérico em vez desta regra. Ambos corrigidos.

### Dado histórico em produção: **não há nada a corrigir** (e a 1ª leitura estava errada)

Medido em prod, 2026-08-18:

```
excesso REAL de devolução (quantity >= 0):  0
```

**Zero registros** de devolução acima do vendido. A trava é puramente preventiva.

⚠️ **Correção de uma afirmação minha.** A primeira medição foi um `COUNT` agregado do predicado
`quantity_returned > quantity` e devolveu 11 linhas (biz=164 com 10, biz=1 com 1). Eu li isso como
*"11 devoluções acima do vendido"* e cheguei a levar a decisão de conserto ao [W] nesses termos.
**Falso.** O dry-run por registro — exigido pela REGRA MESTRE **antes** de qualquer escrita — mostrou
`quantity_returned = 0,0000` nas **onze**: o predicado disparava porque `quantity` é **negativo**
(−1, −2, −4), e `0 > −1`. São linhas de quantidade negativa com devolução zero, e 5 delas nem são
venda (`type=purchase status=received` dentro de `transaction_sell_lines`).

Duas lições, ambas já catalogadas no §5 e reincididas aqui:

1. **Agregado não é evidência do fenômeno** — `COUNT` de um predicado conta o predicado, não a
   história que você atribui a ele. Abrir as linhas custava um `SELECT`.
2. **O dry-run por registro não é burocracia** — foi ele que impediu uma escrita em produção
   (tenant do piloto LIVE) baseada em diagnóstico falso.

**Fica em aberto, como observação e não como ação:** existem 11 linhas com `quantity < 0` em
`transaction_sell_lines`. Não são objeto desta trava e não foram investigadas — o padrão (biz=164,
datas de 2017 e 2024, migração do Office Comercial) sugere legado de importação. Levantar isso é
trabalho próprio, com dono próprio.

### O terceiro caminho, ainda sem lastro

`Modules\Vestuario\Services\DevolucaoService::registrarDevolucao` **não passa** por `addSellReturn` —
chama `ProductUtil::updateProductQuantity` direto (l.336). Seu `validarPayload` (l.350) exige
`quantidade_devolvida > 0`, mas **não** compara com o vendido. É o módulo do cliente piloto: fix
próprio, com teste próprio, em PR separado. **Não coberto por esta trava.**

> **Fechado em 2026-12-08 — `CU-DEV-09`** ([W]: *"corrija"*). O serviço não tem rota, tela nem
> chamador fora dos testes; produção tem **0 linhas** em `vestuario_devolucoes` (medido nesse dia).
> A trava é preventiva, para quando ele for ligado.
>
> **Regra:** antes de gravar, creditar ou reintegrar, a linha da venda precisa existir, ser da venda
> informada e da mesma empresa; saldo = vendido − devolvido pelo núcleo (`quantity_returned`) −
> devolvido pelo próprio serviço. Pedir acima do saldo é recusado, com a linha travada
> (`lockForUpdate`) até o fim da transação. Quantidade fracionada também é recusada: a coluna é
> inteira, e 1,5 gravava 1 e reintegrava 1,5.
>
> **Prova:** `tests/Feature/Estoque/EstoqueDevolucaoVestuarioTest.php` (lane Estoque, obrigatória),
> 6 casos `CU-DEV-09`, com controle positivo: 3 + 2 de uma venda de 5 passa e o estoque sobe 5.
> No CT 100: 16/16 na suíte de devolução do Estoque. Com a trava removida (mutante), 4 casos ficam
> vermelhos.

### CU-DEV-07 — segue sem veredito (o controle positivo não passa)

`GET /sell-return` devolve **403** para o usuário criado com só `access_own_sell_return`, embora
`$alheio->fresh()->can('access_own_sell_return')` seja `true` (assertado no teste). O `index()` não
deveria abortar nesse caso, então o 403 vem de outra camada — provavelmente middleware da rota, ou
usuário de teste sem os campos que o stack UltimatePOS espera. **Não medido qual.**
Enquanto o controle positivo não passar, **nada se afirma** sobre a hipótese do `$sells`.

### O falso-verde que o controle positivo pegou

Na 1ª rodada o CU-DEV-08 passou **verde — e era mentira**. Ele só afirmava "o estoque não mudou", o
que também é verdade quando o POST nem roda (naquele momento faltava `session('user.id')` e o insert
violava `created_by NOT NULL`, caindo no `catch`). O controle positivo entrou depois e derrubou o
verde. Sem ele, este documento teria registrado "guarda existe" — o oposto da verdade.

> A numeração **pula 01/02/06 de propósito** — eles existiram na 1ª versão e viraram ponteiro para
> `UC-EST-03`/`UC-EST-04`. Reciclar o número faria um id significar duas coisas no histórico.

---



## CU-DEV-03 · Segunda devolução **soma**; diminuir é recusado (ADR 0465)
- **Decidido** pelo [F] e aprovado pelo [W] em 2026-12-02 (ADR 0465). Até a onda 1, passo 2, o
  `addSellReturn` **atribuía** a quantidade e a segunda devolução substituía a primeira (perda
  silenciosa: 3 devolvidas, depois "2" → acumulado 2 e estoque −1).
- **Agora:** cada devolução é uma ocorrência (`devolucao_ocorrencias`, DV-0001…). O acumulado
  (`quantity_returned` e o `sell_return` da venda) é a soma das ocorrências efetivadas. O caminho
  antigo "total por linha" (tela atual, Blade, API do Connector) virou adaptador:
  `App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda::registrarTotalPorLinha`.
- **Aceite:** Dado devolução de `3` lançada · Quando pede total `2` · Então é **recusado** e nada muda.
  Quando pede total `5` · Então nasce uma ocorrência de `2`, `quantity_returned = 5`, o estoque sobe
  `2` e continua existindo **um** `sell_return`.
- **Testes:** `tests/Feature/Estoque/DevolucaoContratoTest.php` (CU-DEV-03) e
  `tests/Feature/Domain/Devolucao/OcorrenciaDevolucaoVendaTest.php` (as linhas da tabela da ADR).

## CU-DEV-04 · Valor da devolução não infla (desconto percentual)
- **Por que:** `addSellReturn` chama `ProductUtil::calculateInvoiceTotal(...)` e passa `discount_amount`
  por `num_uf` — **o mesmo vetor** do incidente de 2026-06-05 que inflou 16 vendas da ROTA LIVRE ~×100k.
- **Aceite:** Dado devolução de `227,90` com desconto de `10,05%` · Quando `addSellReturn` grava ·
  Então `final_total = 204.99605` (jamais `~20.499.605`) e vale sempre `final_total ≤ total_before_tax`.
- **Vizinho a caracterizar:** `addSellReturn($input, $biz, $user, $uf_number = true)` — com `$uf_number
  = false` o parsing pt-BR **não** roda. Travar as duas chamadas como estão; unificar é US separada.

## CU-DEV-05 · Excluir devolução devolve o estoque ao estado anterior
- **Aceite:** Dado devolução de `3` lançada (estoque `X+3`) · Quando exclui · Então `quantity_returned`
  volta a `0`, `qty_available` volta a `X`, a `transactions` do `sell_return` é removida e cada
  `transaction_payments` dela emite `TransactionPaymentDeleted`.
- **Nota:** `destroy` roda dentro de `DB::beginTransaction()`; a asserção é do estado **após** o commit.


## CU-DEV-07 · `access_own_sell_return` limita à devolução própria — **failing-first**
- **Aceite:** Dado usuário **sem** `access_sell_return` e **com** `access_own_sell_return` · Quando pede
  `show`/`destroy` de devolução criada por outro · Então recebe negativa clara, sem erro genérico.
- 🔴 **Hipótese medida, ainda não provada:** o filtro "só as minhas" usa `$sells` em `show()` (l.345) e
  `destroy()` (l.412), mas `$sells` só é **definido na l.64, dentro de `index()`**. Varredura contada:
  11 ocorrências de `$sells` no arquivo — 9 dentro de `index()` (legítimas), **2 fora de escopo**.
  Se a leitura estiver certa, esses dois caminhos lançam antes de filtrar e o erro cai no `catch`
  genérico como *"algo deu errado"*. **Não é conclusão** — vira achado quando o teste ficar vermelho
  (§5 2026-07-15: achado exige varredura contada **+** âncora de contrato **+** vermelho rodado).
  O `index()`, que usa a variável certa, é o **controle positivo** do teste.

## CU-DEV-08 · Devolver mais do que foi vendido é recusado — **failing-first**
- **Aceite:** Dado venda com qty `10` · Quando lança devolução de `100` · Então é recusada e o estoque
  **não** é creditado.
- 🔴 **Hipótese medida:** não localizei trava nos dois lados. No front, o input de quantidade de
  `sell_return/partials/product_row.blade.php` (l.26) **não** tem `data-rule-max-value` — o do PDV
  (`sale_pos/product_row.blade.php`) tem. No back, `store()` faz `$request->except('_token')` e entrega
  ao `addSellReturn` **sem `validate()`**. Se confirmado, é crédito de estoque sem lastro.
- ⚠️ Vermelho aqui é **o achado**, não bug de teste. O conserto é decisão [W] sob REGRA MESTRE.

---

## Backlog (sem id até ter teste que os defenda — regra G-2)

- **[BACKLOG] Recibo da devolução** (`sell_return/receipt.blade.php`, 397 ln) — contrato de saída.
- **[BACKLOG] Devolução na listagem de vendas** — o indicador já é coberto por `UC-SIDX-01`
  ([Sells/Index.casos.md](../../../resources/js/Pages/Sells/Index.casos.md)); aqui seria o inverso.
- **[BACKLOG] Reward points recalculados na devolução** — `addSellReturn` mexe em `rp_earned` quando
  `enable_rp=1`; ROTA LIVRE não usa, então fica sem teste até haver tenant que use.
- ~~**[BACKLOG] Efeito no Financeiro**~~ — resolvido pela onda 3 (#12067): ver `UC-FDEV-01..19` acima.

## Fontes usadas (ordem canônica de how-trabalhar.md)

1. **Canon:** `memory/dominio/vendas.md` (vocabulário, com gate) · ADR 0369 (lane) · ADR 0093
   (multi-tenant) · `proibicoes.md` REGRA MESTRE (valor/estoque).
2. **Código, só para confirmar:** `SellReturnController` (594 ln) · `TransactionUtil::addSellReturn`
   (6081-6192).
3. **Legado Delphi:** **não localizado** — não há `ANTI-REGRESSAO-*` de devolução. Se existir contrato
   de paridade do WR Comercial, ele **precede** o que está escrito aqui e estes CU se corrigem.
4. **Mercado:** não consultado (1-3 bastaram).
5. ~~**Perguntar ao [W]:** CU-DEV-03 (upsert é intencional?)~~ — decidido na ADR 0465 (soma por ocorrência).

## Trilha do tempo

- 2026-08-18 · [CC] criado a partir do [inventário](INVENTARIO-BLADE-VENDAS-PDV.md). 8 CU derivados de
  canon + código; nenhum com teste ainda. Duas hipóteses medidas e **não** afirmadas como achado
  (CU-DEV-07 escopo de `$sells`, CU-DEV-08 ausência de trava de quantidade).
