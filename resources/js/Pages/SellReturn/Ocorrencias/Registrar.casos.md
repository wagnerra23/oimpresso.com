---
casos: Registrar — ocorrência de devolução de venda · /vendas/devolucoes/venda/{venda}
irmaos: Registrar.charter.md (lei) · Registrar.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: valor e estoque da devolução passam por aqui; o saldo por item e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-08"
last_run_ci: "criado em 2026-12-03 (ADR 0465, onda 1, passo 3). Veredito dos UCs segue o da lane Domain · Pest (MySQL); passo 4 trouxe UC-DVREG-09 e 10 (prévia financeira e vale-troca); onda 2 (2026-12-04) trouxe UC-DVREG-11 (NF-e de devolução ao concluir); onda 3 (2026-12-08) trouxe UC-DVREG-12 (o que fazer com o valor: abater, crédito, vale, parcela a pagar, estorno, cobrar), teste em DevolucaoFinanceiroOnda3Test"
---

# Casos de Uso & Aceite — Registrar — ocorrência de devolução de venda

<!-- REVALIDAÇÃO 2026-12-08 (G-6, onda 3): o bloco "Financeiro" troca o rádio "Pagar depois / Vale-troca"
pela escolha da onda 3 (EscolhaFinanceira): abater as parcelas, crédito com validade, vale-troca, parcela a
pagar, estorno na adquirente e cobrar normalmente, com as opções e os bloqueios vindos do servidor. A tela
manda `financeiro` no concluir em vez de `vale_troca`. O servidor ainda aceita `vale_troca` sem
`financeiro` (API e caminho antigo), então UC-DVREG-10 segue valendo pelo POST; UC-DVREG-01..09 e 11
intactos (mesmo payload). Novo: UC-DVREG-12. -->

> **Fonte:** protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda) + ADR 0465.
>
> **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoVendaTelasContratoTest.php` — tenant 98 × vítima 99, `DatabaseTransactions`, conta à mão no cabeçalho.
> **Lane:** `Domain · Pest (MySQL)` — `.github/workflows/domain-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-DVREG-01 · Saldo por linha e "já voltou N na DV-x" `[must]`
- **Aceite:** Dado 2 de 5 já devolvidas na DV-xxxx · Quando abre o registro · Então a linha traz vendida 5, devolvida 2, reservada 0, saldo 3, preço 10,00 e a ocorrência DV-xxxx com 2; os 6 motivos com o depósito da empresa; os locais só da empresa.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-01`.
- **Status: 🧪**

## UC-DVREG-02 · Venda de outra empresa: 404 e nada gravado `[T0]` `[must]`
- **Aceite:** Dado uma venda do tenant 99 · Quando abre o registro ou posta rascunho/concluir · Então 404; linha alheia em venda própria dá 422; retomar rascunho alheio dá 404; nada muda nos dois.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-02`.
- **Status: 🧪**

## UC-DVREG-03 · Rascunho no servidor, sem mexer em estoque, mesmo número `[V0]` `[E0]` `[must]`
- **Aceite:** Dado um rascunho de 3 un (30,00) · Então estoque e devolvido não mudam e o saldo segue 5 · Quando salva de novo com 1 un · Então o mesmo DV-xxxx, total 10,00, um item · Quando abre `?rascunho=` · Então os itens voltam.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-03`.
- **Status: 🧪**

## UC-DVREG-04 · Concluir com a mercadoria na mão `[V0]` `[E0]` `[must]`
- **Aceite:** Dado venda de 5 × 10,00 e estoque 5 · Quando conclui 2 un · Então concluída, total 20,00, estoque 7, devolvido 2, sell_return 20,00, canal tela, autor o usuário.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-04`.
- **Status: 🧪**

## UC-DVREG-05 · Concluir sem a mercadoria reserva o saldo `[E0]` `[must]`
- **Aceite:** Quando conclui 2 un sem receber · Então aguardando o recebimento, estoque e devolvido iguais, e o registro mostra reservada 2 e saldo 3.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-05`.
- **Status: 🧪**

## UC-DVREG-06 · Passar do saldo é recusado `[E0]` `[must]`
- **Aceite:** Quando pede 6 de um saldo 5 · Então 422 com mensagem, nada muda e não sobra rascunho.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-06`.
- **Status: 🧪**

## UC-DVREG-07 · Motivo e depósito por item `[must]`
- **Aceite:** Quando grava um item "personalizado" para Perdas · Então o item guarda motivo, destino perda e o local da venda · Quando manda motivo fora da lista · Então 422.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-07`.
- **Status: 🧪**

## UC-DVREG-08 · Depósito de outra empresa é recusado `[T0]` `[must]`
- **Aceite:** Quando manda como depósito um local do tenant 99 · Então 422 e nada gravado nos dois.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-08`.
- **Status: 🧪**

## UC-DVREG-09 · Prévia financeira pela conta do servidor, sem gravar `[V0]` `[T0]` `[must]`
- **Aceite:** Dado a venda de 5 × 10,00 sem devolução · Quando pede a prévia de 2 un · Então a ocorrência dá 20,00, a devolução da venda vai de 0 a 20,00, o devido ao cliente é 20,00 e nada é gravado · Depois de receber essas 2, a prévia de mais 1 un dá 10,00 e leva a devolução de 20,00 a 30,00 · Com título da venda em aberto, mostra quanto abate e quanto vira crédito · Venda do tenant 99 → 404. (Vinha do registro antigo, UC-SRADD-09.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-09`.
- **Status: 🧪**

## UC-DVREG-10 · Concluir com vale-troca `[V0]` `[E0]` `[must]`
- **Aceite:** Dado uma venda com cliente cadastrado (saldo 0) · Quando conclui 2 un com a mercadoria e "Vale-troca" · Então estoque 5 → 7, a devolução da venda é 20,00 e já fica paga, e o saldo do cliente vai a 20,00 · Sem a mercadoria · Então o vale é ignorado · Com o Cliente padrão · Então a opção vem desligada, e se pedida a devolução fica gravada e o vale é recusado com o motivo. (US-VEST-021.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVREG-10`.
- **Status: 🧪**

## UC-DVREG-11 · Emitir a NF-e de devolução ao concluir `[V0]` `[E0]` `[must]`
- **Aceite:** Dado a flag ligada, a permissão fiscal e a venda com NF-e autorizada · Então o registro mostra "Emitir a NF-e de devolução ao concluir" já marcado, com os avisos da nota da venda · Quando conclui 1 un com a mercadoria · Então a NF-e da ocorrência nova sai com 1 un e o devolvido vai a 3 · Dado a nota da venda cancelada · Quando conclui · Então a devolução fica gravada (devolvido 4) e a resposta diz por que a nota não saiu. Sem a mercadoria, a nota não sai (sai no recebimento).
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVREG-11`.
- **Status: 🧪**

## UC-DVREG-12 · O que fazer com o valor da devolução (onda 3) `[V0]` `[E0]` `[must]`
- **Aceite:** Dado a venda a prazo em 3 parcelas abertas (20,00 · 15,00 · 15,00) e o caixa aberto · Quando abre o registro · Então o bloco Financeiro lista as parcelas, oferece "Abater das parcelas em aberto" já marcado, crédito com validade, vale-troca, parcela a pagar, "Cobrar normalmente" (só venda sem nota) e o estorno (só venda no cartão) · Quando conclui 2 un abatendo · Então as parcelas ficam 20,00 · 10,00 · 0,00 (da última para a primeira) e o estoque 5 → 7 · Dado o caixa fechado (venda fora do prazo de edição) · Então abater vem bloqueado e o POST é recusado sem mexer em nada.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php` — `UC-DVREG-12` (com UC-FDEV-08..16).
- **Status: 🧪**
