---
slug: 0465-devolucao-varias-ocorrencias-por-venda-acumulado-unico
number: 465
title: "Devolução de venda: várias ocorrências parciais por venda, numa tabela própria, com o acumulado único em quantity_returned e no sell_return"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [F]
decided_at: "2026-12-02"
module: sells
quarter: 2026-Q4
tags: [devolucao, sell-return, estoque, valor, financeiro, nfe, multi-tenant, regra-mestre]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "um relatório, a API do Connector ou o Financeiro precisar de uma linha por ocorrência, e não do acumulado"
  - "a compra (onda 5) precisar de regra de saldo diferente da venda"
  - "o depósito virar um conceito próprio do estoque, separado do local (business_location)"
---

# ADR 0465 — Devolução de venda: várias ocorrências parciais por venda, com o acumulado único

> **Status `proposto`.** A regra de negócio foi decidida pelo [F] em 2026-12-02 (decisão 5 do
> roteiro "Devolução V3.2 em produção"). O **desenho** abaixo mexe em estoque e valor, então segue a
> REGRA MESTRE (`memory/proibicoes.md`): dois caminhos comparados, tabela antes→depois e **OK do [W]
> antes de qualquer código da onda 1**. O merge desta ADR é o OK.

## Contexto

**A regra decidida (não reabrir):** uma venda aceita várias devoluções parciais, sem repetir
material. O saldo de cada item é o vendido menos o que já voltou: vendi 5, devolvi 3, cabem só mais
2. A tela mostra, por item, quanto já voltou e em qual ocorrência. Cada ocorrência terá a própria
NF-e de devolução (onda 2).

**Como a produção funciona hoje** (lido no `main` em 2026-12-02):

- `TransactionUtil::addSellReturn` procura o `sell_return` da venda (`return_parent_id`) e, se
  existe, **atualiza**. A quantidade é **atribuída**, não somada:
  `$sell_line->quantity_returned = $quantity`. Uma venda tem no máximo **uma** devolução, e a
  segunda **substitui** a primeira. É o CU-DEV-03 de `memory/requisitos/Sells/CASOS-USO-DEVOLUCAO.md`,
  que esperava justamente esta decisão.
- O estoque se move pela **diferença** entre o `quantity_returned` novo e o antigo
  (`updateQuantitySoldFromSellLine` e `ProductUtil::updateProductQuantity`), sempre no local da venda.
- **Quem lê a devolução como "uma por venda"** e não pode quebrar:
  - **Financeiro:** `DevolucaoVendaTituloService` abate o título da venda pelo `final_total` do
    `sell_return`. Quando o valor muda, estorna a baixa e cria outra (append-only), e é idempotente.
  - **NF-e:** `NfeBrasil/DevolucaoService::planoDaDevolucaoDeVenda` lê o `quantity_returned` por
    linha e declara só o saldo ainda não declarado em outra NF-e de devolução da mesma origem.
  - **API do Connector:** `POST` de devolução manda a **quantidade total** devolvida por linha (mesma
    semântica de "substituir").
  - **Relatórios e telas:** cerca de 120 leituras de `quantity_returned` em `app/` e `Modules/`
    (lucro, estoque, extrato do cliente, Jana, apuração do Simples, vale-troca, entre outras).
- **Não há "depósito" na produção.** O estoque vive por local (`business_locations` e
  `variation_location_details`). O protótipo fala em "Depósito principal", "Avarias e retrabalho" e
  "Perdas", e o motivo do item escolhe o depósito.
- **Nada guarda** motivo, depósito, estado ou rascunho da devolução
  (`memory/requisitos/Sells/RUNBOOK-sell-return-add.md` §6). O `addSellReturn` grava toda devolução
  com `status = final`.

## Decisão

**1. Cada devolução vira uma ocorrência**, numa tabela nova, com os itens noutra:

- `devolucao_ocorrencias`:
  - `business_id` (Tier 0), `area` (`venda` agora, `compra` na onda 5) e `numero` próprio por empresa
    (`DV-0001`; na compra, `DC-0001`);
  - `origem_transaction_id` (a venda) e `acumulador_transaction_id` (o `sell_return`, vazio enquanto
    for rascunho);
  - `modo` (`com_nfe`, `sem_nota`; `consignacao` na onda 8), `estado`, `motivo_geral`, `canal`
    (`tela`, `api` ou `legado`);
  - totais da ocorrência pelo servidor (antes do imposto, imposto, desconto em valor, total);
  - `efetivada_em`, `cancelada_em`, `motivo_cancelamento`, `created_by` e datas.
- `devolucao_ocorrencia_itens`:
  - `business_id`, `ocorrencia_id`, `transaction_sell_line_id` (`purchase_line_id` na onda 5; sempre
    exatamente um dos dois);
  - `quantidade` na unidade base (sempre maior que zero) e a `sub_unit_id` digitada, para exibir;
  - preço unitário da linha da venda (regra da onda 0) e total do item;
  - `motivo` do item, `destino_location_id` e `destino_tipo` (`estoque` ou `perda`);
  - `resolucao` (`devolver` por padrão; `refazer`, `abater` e `nao_entra` chegam na onda 4) e
    `percentual_abatimento` (onda 4).

**2. O acumulado continua onde está.** O `quantity_returned` da linha da venda e o `sell_return` da
venda passam a ser a **soma** das ocorrências efetivadas e não canceladas. Assim, relatórios, API,
Financeiro e NF-e seguem lendo uma devolução por venda, sem mudança.

**3. Estados da ocorrência** (os do protótipo): `rascunho`, `aguardando_recebimento`,
`nota_autorizada`, `financeiro_pendente`, `em_producao`, `concluida` e `cancelada`. A compra ganha
`expedida` na onda 7.

**4. Quatro regras fixas:**

| # | Regra | Como fica garantida |
|---|---|---|
| R1 | **Saldo do item** = vendido − Σ itens (resolução `devolver`) das ocorrências fora de rascunho e não canceladas. | Conferido no servidor ao sair do rascunho, com `lockForUpdate` nas linhas da venda: duas pessoas ao mesmo tempo não passam do saldo. |
| R2 | **`quantity_returned`** = Σ itens das ocorrências **efetivadas** e não canceladas. | Só muda ao efetivar (+) ou cancelar (−), sempre por diferença, com as mesmas funções de estoque de hoje. |
| R3 | **`sell_return` da venda** = Σ totais das ocorrências efetivadas. | Criado na primeira efetivação; recalculado a cada efetivação ou cancelamento. Guarda o desconto como valor fixo somado. Se a soma zerar, ele é excluído como o `destroy` faz hoje. |
| R4 | **Ocorrência efetivada não se apaga:** ela é cancelada, e o cancelamento desfaz exatamente o que ela fez. | Só rascunho pode ser excluído. Com NF-e de devolução autorizada ou a caminho, o cancelamento é recusado (é a trava da onda 0, agora por ocorrência). |

**5. Efetivar** é o momento em que a ocorrência mexe em estoque, no acumulado e, por consequência, no
Financeiro. Proposta: **no recebimento da mercadoria**. No balcão, com a mercadoria na mão, "registrar"
confirma e recebe num clique só. Sem a mercadoria, a ocorrência espera em `aguardando_recebimento` e
já reserva o saldo (R1), mas ainda não muda o estoque. O Financeiro não precisa de código novo: ele
reage à mudança do `sell_return`, como hoje.

**6. Depósito de destino** (proposta; ver pergunta P1):

- o depósito é um **local da empresa**, porque é onde o estoque existe hoje;
- a mercadoria **sempre entra no local da venda**, como hoje, o que mantém certo o vínculo com os
  lotes de compra (`transaction_sell_lines_purchase_lines`);
- se o destino do item é **outro local** (por exemplo, "Avarias e retrabalho"), uma **transferência
  de estoque** automática, pelo mecanismo que já existe, leva a mercadoria até ele;
- **"Perdas"** entra e sai em seguida num **ajuste de estoque anormal** (perda). O estoque vendável
  não muda, o custo volta certo e a perda aparece no relatório de ajustes;
- a relação "motivo → depósito" vem com os padrões do protótipo e cada empresa pode trocar o local.

**7. Caminhos antigos que mandam o total** (API do Connector e qualquer chamada ao `addSellReturn`):
o servidor compara o total pedido com o acumulado. Se aumentou, cria e efetiva uma ocorrência
(`canal = api`) com a diferença. Se diminuiu, recusa com uma mensagem clara: para diminuir, cancele a
ocorrência na tela (pergunta P2).

**8. NF-e por ocorrência (onda 2).** A NF-e de devolução guarda `metadata->devolucao->ocorrencia_id`, e
os itens dela são os itens da ocorrência. A conta de saldo de `saldoDevolvido` continua como trava.

**9. Dados antigos.** Cada `sell_return` existente ganha uma ocorrência `canal = legado`, `concluida`,
efetivada na data da devolução. Os itens saem do `quantity_returned > 0` de cada linha, e os totais
são **copiados** do `sell_return`, nunca recalculados. Antes de gravar, um comando faz o dry-run por
empresa (quantas devoluções, soma de valores e quantidades). Depois de gravar, ele confere R2 e R3
linha a linha. **Não muda nenhum valor nem estoque:** só cria linhas novas.

**10. Tier 0.** As duas tabelas têm `business_id` e todo acesso filtra por ele. Venda, linha, local e
ocorrência são conferidos contra a empresa, como a onda 0 fez. Os testes usam o tenant 98 (dono) e o
99 (vítima), nunca biz=4, e valor e estoque têm dupla prova: conta à mão e banco.

**11. Compra (onda 5)** usa as mesmas tabelas com `area = compra`. Lá, o acumulado é o
`purchase_lines.quantity_returned` e o `purchase_return`. A efetivação depende da decisão 1 do
roteiro (estoque sai ao emitir ou ao expedir).

## Justificativa — os três caminhos

| | A. Ocorrências + acumulado único (**escolhido**) | B. Um `sell_return` por ocorrência | C. Só trocar "substitui" por "soma" |
|---|---|---|---|
| Relatórios, API, Financeiro e NF-e | Não mudam: seguem lendo um `sell_return` e `quantity_returned`. | Quebram: `->first()` no `addSellReturn`, a relação 1:1 da venda com a devolução, `planoDaDevolucaoDeVenda` e o extrato. | Não mudam. |
| Motivo, depósito, estado, rascunho e NF-e por ocorrência | Sim, na tabela nova. | Sim, mas espalhados em `transactions`. | **Não:** não há onde guardar. |
| "Já voltou 3, na DV-0012" | Sim. | Sim. | Não. |
| Tamanho da mudança no motor de estoque | Pequeno: as mesmas funções, chamadas por diferença. | Grande: cada leitor de devolução precisa de revisão. | Mínimo. |

B põe em risco todas as leituras de devolução do sistema, para ganhar o que A já dá. C cumpre o saldo,
mas não cumpre a outra metade da decisão: mostrar em qual ocorrência o item voltou e dar uma NF-e
para cada ocorrência.

**Reabrir quando:** algum leitor do acumulado precisar de uma linha por ocorrência (aí ele passa a ler
a tabela nova, e o acumulado continua), ou o estoque ganhar "depósito" como conceito próprio.

## Tabela antes → depois (REGRA MESTRE #2)

Venda de 5 unidades a R$ 10,00, sem imposto, título de R$ 50,00 em aberto.

| # | Situação | Hoje | Com esta ADR |
|---|---|---|---|
| 1 | Primeira devolução de 3 | `sell_return` de R$ 30; `quantity_returned` = 3; estoque +3; título abatido em R$ 30. | **Igual**, mais a ocorrência DV-0001 (3 un, R$ 30). |
| 2 | Depois, devolve mais 2 | A tela reabre com 3. Se a pessoa digita 2, o acumulado vira 2, o estoque **−1** e o abate cai para R$ 20 (perda silenciosa do CU-DEV-03). | Nova DV-0002 (2 un, R$ 20). Acumulado 5; estoque +2; `sell_return` de R$ 50; abate re-sincronizado em R$ 50. |
| 3 | Tenta devolver mais 1 | Cabe, porque o total pedido (até 5) substitui o anterior. | **Recusado:** saldo 0. |
| 4 | Salva um rascunho | Não existe; toda devolução nasce final. | Nada muda em estoque, valor ou Financeiro até efetivar. |
| 5 | Cancela a DV-0002 | Só dá para excluir a devolução inteira (estoque −5). | Estoque −2, acumulado 3, `sell_return` de R$ 30, abate re-sincronizado em R$ 30. |
| 6 | Item com motivo "Personalizado sem reaproveitamento" (Perdas) | Volta ao estoque vendável. | Entra e sai num ajuste de perda: o estoque vendável não muda e a perda fica registrada. |
| 7 | Item com motivo "Defeito" e destino em outro local | Volta ao local da venda. | Volta ao local da venda e é transferido para o local de avarias, com os dois registros. |
| 8 | Devoluções já gravadas | — | **Nenhum valor ou estoque muda;** cada uma ganha uma ocorrência `legado`. |
| 9 | API do Connector pede total 5 depois de 3 | Acumulado 5. | Igual: vira uma ocorrência `api` de 2. |
| 10 | API do Connector pede total 2 depois de 3 | Acumulado 2, estoque −1. | **Recusado** com mensagem (P2). |

A dupla prova (REGRA MESTRE #1) vai nos testes da onda 1: cada linha acima vira um teste Pest com a
conta à mão no título e a leitura do banco (estoque em `variation_location_details`,
`quantity_returned`, `sell_return.final_total` e a baixa no título).

## Perguntas abertas (para [F] e [W])

- **P1. Depósito:** usar os locais da empresa, com transferência automática e "Perdas" como ajuste de
  perda (proposta do item 6)? A alternativa mais simples é "Perdas" não entrar no estoque e não haver
  transferência, mas aí o custo e o rastro da perda se perdem.
- **P2. Redução pela API:** recusar (proposta) ou traduzir em cancelamento de ocorrências? Recusar
  muda o contrato para quem hoje reduz pela API.
- **P3. Momento de efetivar:** no recebimento (proposta) ou ao confirmar?
- **P4. Numeração:** a ocorrência ganha `DV-0001` próprio e o `sell_return` mantém o número antigo.
  Está bom assim?

## Consequências

**Positivas:**

- A segunda devolução deixa de apagar a primeira (fim do CU-DEV-03).
- O saldo por item fica garantido no servidor, inclusive com duas pessoas ao mesmo tempo.
- Motivo, depósito, estado, rascunho e NF-e passam a ter onde morar.
- Ninguém que lê a devolução hoje precisa mudar.

**Negativas / trade-offs:**

- Existem duas fontes que precisam bater: a tabela de ocorrências e o acumulado. R2 e R3 são
  conferidas por teste e pelo comando de verificação do backfill, e só o serviço de ocorrências
  escreve no acumulado.
- Diminuir uma devolução passa a ser cancelar uma ocorrência inteira e lançar outra.
- Uma ocorrência com destino em outro local gera dois registros de estoque (entrada e transferência).

**Riscos mitigados:** devolução que some quando o cliente volta (CU-DEV-03); passar do vendido em
devoluções simultâneas; NF-e de devolução declarando o que outra ocorrência já declarou.

## Como a onda 1 entra (um PR por passo)

1. Migrações, models e o comando de backfill com dry-run. Sem mudança de comportamento.
2. Serviço de ocorrências (criar rascunho, confirmar, receber/efetivar, cancelar). O `addSellReturn`
   vira adaptador do caminho "total por linha". Testes das 10 linhas da tabela acima, com tenants 98 e
   99.
3. Telas React:
   - lista com abas por estado, KPIs e gaveta;
   - registro com saldo e "já voltou N na DV-x";
   - rascunho no servidor;
   - motivo e depósito por item.
4. Menu sem recarregar e desligamento das flags `mwart.vendas_sell_return_*` (decisão 8, do [W]).

## Referências

- Roteiro "Devolução V3.2 em produção" (Claude Docs, 2026-12-02): decisão 5 e onda 1.
- `memory/requisitos/Sells/CASOS-USO-DEVOLUCAO.md`: CU-DEV-03 (substitui), CU-DEV-05 e CU-DEV-08.
- `memory/proibicoes.md`: REGRA MESTRE de valor e estoque.
- `app/Utils/TransactionUtil.php` `addSellReturn`;
  `Modules/Financeiro/Services/DevolucaoVendaTituloService.php`;
  `Modules/NfeBrasil/Services/DevolucaoService.php`;
  `Modules/Connector/Http/Controllers/Api/SellController.php` `addSellReturn`.
- PR #11776 (onda 0): preço e imposto pelo servidor e trava de NF-e, que esta ADR estende para cada
  ocorrência.
- ADR 0093: isolamento multi-tenant (Tier 0).
