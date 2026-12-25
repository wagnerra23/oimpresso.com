---
casos: Index — RMA, envio ao fabricante · /vendas/devolucoes/rma
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o envio ao fabricante tira mercadoria do estoque e pode gerar conta a receber; estoque, valor e isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "criado em 2026-12-09 (Devolução V3.2 onda 5, decisão do Luiz \"rma OK\"): UC-RMA-01..08. Servidor em tests/Feature/Domain/Devolucao/DevolucaoRmaOnda5Test.php (lane Domain · Pest, MySQL); tela em tests/js/devolucao-onda5-rma.test.tsx (Vitest)."
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-RMA-09; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Index — RMA, envio ao fabricante

> **Fonte:** decisão do Luiz (2026-12-09, "rma OK") + ADR 0465 (ocorrências de devolução).
>
> **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRmaOnda5Test.php` — tenant 98 × vítima 99, `DatabaseTransactions`, conta à mão e tabela antes/depois no cabeçalho. · tela: `tests/js/devolucao-onda5-rma.test.tsx` (Vitest).
> **Lane:** `Domain · Pest (MySQL)` — `.github/workflows/domain-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.
>
> **Conta à mão de base:** produto P com custo de compra 60,00 · estoque no local L = 20 · venda de 10 P · o cliente devolve 2 P por defeito, destino estoque L → 22.

## UC-RMA-01 · Abrir o RMA pela gaveta da devolução `[E0]` `[must]`
- **Narrativa:** O atendente recebeu de volta 2 placas com defeito de fábrica. Na gaveta da devolução, em "Fabricante (RMA)", clica "Enviar ao fabricante", escolhe o fornecedor e confirma a quantidade. O RMA nasce aberto e nada muda no estoque até a mercadoria sair.
- **Aceite:** Dado a devolução DV-x efetivada com 2 P em L (estoque 22) · Quando abre o RMA de 2 P para o fornecedor F · Então nasce RMA-000N "Aberto" com o item (local L, 2 un, custo 60,00), o estoque segue 22 e a gaveta da DV-x mostra "RMA-000N · Aberto · 2 un", sem o botão (nada mais disponível) · Na tela, a quantidade vem com o disponível (5 devolvidas − 3 já em RMA = 2) e 3 é barrado antes de enviar.
- **Teste:** `DevolucaoRmaOnda5Test` — `UC-RMA-01`. · tela: `devolucao-onda5-rma.test.tsx` — `UC-RMA-01`.
- **Status: 🧪**

## UC-RMA-02 · Enviar: a mercadoria sai do estoque `[E0]` `[must]`
- **Narrativa:** A transportadora coletou. O atendente abre o RMA e clica "Enviar ao fabricante": a mercadoria sai do estoque do local onde estava, num ajuste de estoque como o da tela de Ajuste.
- **Aceite:** Dado o RMA aberto de 2 P em L (estoque 22) · Quando envia · Então nasce um ajuste "anormal" em L de 2 × 60,00 = 120,00 com a nota "RMA-000N enviado ao fabricante F", o estoque fica 22 − 2 = 20 e o RMA fica "Enviado" · Enviar de novo é recusado (422) e o estoque segue 20.
- **Teste:** `DevolucaoRmaOnda5Test` — `UC-RMA-02`. · tela: `devolucao-onda5-rma.test.tsx` — `UC-RMA-02`.
- **Status: 🧪**

## UC-RMA-03 · Substituído: a peça trocada volta ao estoque `[E0]` `[must]`
- **Narrativa:** O fabricante trocou as placas. O atendente registra "Substituído": o ajuste do envio é desfeito e o estoque volta. Se algum item do RMA estava em Perdas, "Substituído" não vale: a peça nova desses itens entra pela compra.
- **Aceite:** Dado o RMA enviado de 2 P (estoque 20) · Quando registra "Substituído" · Então o ajuste do envio some, o estoque volta a 20 + 2 = 22 e o RMA fica "Substituído" · Dado um RMA de 1 P que estava em Perdas (estoque 22) · Quando envia · Então o estoque segue 22 (Perdas não mexe) · Quando tenta "Substituído" · Então 422 com "a peça nova desses itens entra pela compra", e na tela a opção vem desligada.
- **Teste:** `DevolucaoRmaOnda5Test` — `UC-RMA-03`. · tela: `devolucao-onda5-rma.test.tsx` — `UC-RMA-03`.
- **Status: 🧪**

## UC-RMA-04 · Creditado: título a receber do fornecedor `[V0]` `[must]`
- **Narrativa:** O fabricante não troca, mas dá crédito de 150,00. O atendente registra "Creditado" com o valor e o vencimento: nasce uma conta a receber do fornecedor no Financeiro. O estoque fica fora.
- **Aceite:** Dado o RMA enviado de 2 P (estoque 20) · Quando registra "Creditado" sem valor · Então 422 e nada muda · Quando registra "Creditado" com 150,00 e vencimento daqui a 10 dias · Então o estoque segue 20, nasce 1 título a receber de 150,00 (aberto 150,00) do fornecedor F, origem manual, com "Crédito do RMA-000N (fabricante)" e o vencimento informado, e o RMA guarda o valor e o título · Quando o valor é digitado com ponto (150.50) · Então vai 150,50, não 15.050 · Resolvido não cancela (422) · Sem o módulo Financeiro, "Creditado" é recusado com a mensagem e a tela avisa.
- **Teste:** `DevolucaoRmaOnda5Test` — `UC-RMA-04`. · tela: `devolucao-onda5-rma.test.tsx` — `UC-RMA-04`.
- **Status: 🧪**

## UC-RMA-05 · Recusado e cancelar `[E0]` `[must]`
- **Narrativa:** O fabricante recusou: a mercadoria fica fora e nada vai ao Financeiro. Ou o envio não vai acontecer: o atendente cancela o RMA com o motivo; se já tinha saído, o estoque volta.
- **Aceite:** Dado o RMA aberto de 1 P (estoque 22) · Quando cancela com motivo · Então o estoque segue 22 (nada a desfazer) · Dado o RMA enviado de 2 P (estoque 20) · Quando cancela · Então o ajuste some e o estoque volta a 22, e os 2 P ficam disponíveis para outro RMA · Motivo com menos de 3 letras: 422 · Cancelado de novo: 422 · Dado outro RMA de 2 P enviado (20) · Quando registra "Recusado" · Então o estoque segue 20 e nenhum título nasce.
- **Teste:** `DevolucaoRmaOnda5Test` — `UC-RMA-05`. · tela: `devolucao-onda5-rma.test.tsx` — `UC-RMA-05`.
- **Status: 🧪**

## UC-RMA-06 · Lista com abas por estado e gaveta `[must]`
- **Narrativa:** O comprador acompanha os envios ao fabricante: abas por estado (só as que têm registro), fornecedor, custo dos itens e crédito; a linha abre a gaveta com os itens, a devolução de origem de cada um e as ações do estado.
- **Aceite:** Dado um RMA de 2 P × 60,00 · Quando abre `/vendas/devolucoes/rma` · Então vê o RMA, o fornecedor, o custo 120,00 e a aba do estado com 1 · A gaveta (`?ver=`) lista o item com a DV de origem (link) e o local; resolvido não mostra Cancelar · Na tela, aba sem registro não aparece.
- **Teste:** `DevolucaoRmaOnda5Test` — `UC-RMA-06`. · tela: `devolucao-onda5-rma.test.tsx` — `UC-RMA-06`.
- **Status: 🧪**

## UC-RMA-07 · Isolamento por empresa `[T0]` `[must]`
- **Narrativa:** Uma empresa nunca vê nem mexe no RMA de outra, nem usa item ou fornecedor de outra.
- **Aceite:** Dado o RMA aberto do tenant 98 · Quando o 99 tenta enviar, resolver ou cancelar · Então 404, e `?ver=` não traz o detalhe · Quando o 98 tenta abrir RMA com item de devolução do 99 · Então 422 "Item da devolução não encontrado nesta empresa." · Com fornecedor do 99 · Então 422 · Ao fim, o RMA do 98 segue aberto, o estoque do 98 segue 22, o do 99 não muda e o 99 não tem RMA.
- **Teste:** `DevolucaoRmaOnda5Test` — `UC-RMA-07`.
- **Status: 🧪**

## UC-RMA-08 · Quantidade, regra do item e a devolução com RMA `[E0]` `[must]`
- **Narrativa:** O mesmo item não vai ao fabricante mais vezes do que voltou, só vai o que foi recebido, e a devolução que já tem item no fabricante não pode ser desfeita sem antes cancelar o RMA.
- **Aceite:** Dado 2 P devolvidos · Quando abre RMA de 3 · Então 422 e nenhum RMA · Quando abre de 2 · Então abre; mais 1 · Então 422 ("já em outro RMA") · Item de rascunho (sem recebimento) e fornecedor que é só cliente: 422 · Quando cancela a devolução com o item no RMA · Então 422 citando o RMA e o estoque segue 22 · Cancelado o RMA aberto, a devolução cancela: 22 − 2 = 20.
- **Teste:** `DevolucaoRmaOnda5Test` — `UC-RMA-08`.
- **Status: 🧪**

## UC-RMA-09 · Depois das 21h, o crédito do fabricante sugere vencimento de hoje `[V0]` `[must]`
- **Persona:** quem resolve o RMA à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando resolvo o RMA como creditado · Então o vencimento sugerido e o mínimo são 20/12.
- **Teste:** `tests/js/devolucoes-hoje-no-fuso-do-brasil.test.tsx` — `UC-RMA-09` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.
