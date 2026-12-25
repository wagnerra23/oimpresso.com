---
casos: Nova devolução · origem · /sell-return/create
irmaos: Create.charter.md (lei) · Create.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela decide QUAIS vendas a pessoa pode devolver — isso não muda num refactor visual.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "revalidado em 2026-12-25 (só a frase de ajuda da devolução sem nota mudou; nenhum UC muda). revalidado em 2026-12-03 (passo 4 da ADR 0465: a escolha leva sempre ao registro das ocorrências, sem o parâmetro `para`; nenhum UC muda). Veredito dos UCs segue o da lane PHP / Pest (Sells · MySQL)"
---

# Casos de Uso & Aceite — Nova devolução · origem

<!-- REVALIDAÇÃO 2026-12-14 (G-6, onda 9 · desvios): com a chave DEVOLUCAO_DESVIOS ligada, o pé da seção 1
ganha "Não é devolução?" (garantia com troca de peça · conserto, industrialização, demonstração, comodato),
que troca o corpo da seção 1 e a lateral pelo painel (_components/desvios.tsx). Só informa: não grava,
não mexe em estoque nem em valor. Com a chave desligada a prop `desvios` é null e a tela segue igual.
UC-SRCRE-01..12 intactos; entra o UC-SRCRE-13. -->
<!-- REVALIDAÇÃO 2026-12-14 (G-6, onda 8): com a flag de consignação ligada, o filtro de nota ganha
"Consignação", que lista as remessas abertas (com o que está em poder do revendedor) e leva ao acerto em
`/vendas/consignacoes/{id}/acerto`. Com a flag desligada a tela segue igual. UC-SRCRE-01..09 intactos;
entra o UC-SRCRE-12. -->
<!-- REVALIDAÇÃO 2026-12-03 (G-6, passo 4): o registro antigo (`/sell-return/add`, SellReturn/Add) saiu. "Usar
esta venda" e a fila levam sempre a `/vendas/devolucoes/venda/{id}`, e a venda que já tem devolução também
pode ser escolhida. O parâmetro `para` deixou de existir. UC-SRCRE-01..09 intactos. -->
<!-- REVALIDAÇÃO 2026-12-03 (G-6): `?para=ocorrencia` (ADR 0465, onda 1, passo 3) — "Usar esta venda" e a
fila levam a `/vendas/devolucoes/venda/{id}`, e a venda que já tem devolução também pode ser escolhida
(o registro das ocorrências aceita várias por venda). Sem o parâmetro, a tela segue igual; UC-SRCRE-01..08
intactos. O parâmetro volta em `filtros.para` e é coberto por UC-DVREG-* (registro das ocorrências). -->

> **Fonte:** etapa 1 "Origem da devolução" do protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html`
> (modo venda) + o escopo do caminho Blade que acha a venda pelo número
> (`SellReturnController@validateInvoiceToReturn`).
>
> **Teste:** `tests/Feature/Sells/SellReturnCreateContratoTest.php` — tenant 98 × adversário 99,
> `DatabaseTransactions`. **Lane:** `PHP / Pest (Sells · MySQL)` — `.github/workflows/sells-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-SRCRE-01 · "+ Nova devolução" abre a escolha da venda `[must]`
- **Persona:** Larissa — está na lista de devoluções e precisa registrar uma nova.
- **Aceite:** Dado uma visita Inertia a `/sell-return/create` · Quando a pessoa tem `access_sell_return` · Então recebe o componente `SellReturn/Create`, com as vendas carregadas em seguida (prop deferida). O botão da lista aponta para essa rota.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-01`.
- **Regressão que defende:** o botão voltar a levar para `/sells` e a pessoa sair da área de devoluções (o defeito reportado em 2026-11-24).
- **Status: 🧪**

## UC-SRCRE-02 · Venda de outro business não aparece `[T0]` `[must]`
- **Aceite:** Dado uma venda final no tenant 99 · Quando o usuário do tenant 98 abre a tela · Então ela não está na lista, nem pela busca do número.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-02`.
- **Status: 🧪**

## UC-SRCRE-03 · Só vendas finalizadas `[must]`
- **Aceite:** Dado um rascunho e uma devolução na mesma empresa · Quando a tela lista · Então nenhum dos dois aparece; só `type=sell` com `status=final`.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-03`.
- **Status: 🧪**

## UC-SRCRE-04 · Filtro Com NF-e × Sem nota `[must]`
- **Aceite:** Dado uma venda com NF-e autorizada e outra sem nota · Quando filtra "Com NF-e" · Então só a primeira aparece, com o número da nota · Quando filtra "Sem nota" · Então só a segunda.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-04`.
- **Status: 🧪**

## UC-SRCRE-05 · Busca por número da venda `[must]`
- **Aceite:** Dado várias vendas · Quando busca pelo número de uma delas · Então só ela aparece.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-05`.
- **Status: 🧪**

## UC-SRCRE-06 · Sem permissão de devolução, 403 `[must]`
- **Aceite:** Dado usuário sem `access_sell_return` nem `access_own_sell_return` · Quando abre a tela · Então recebe 403.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-06`.
- **Status: 🧪**

## UC-SRCRE-07 · Venda já devolvida avisa "Abrir devolução" `[should]`
- **Aceite:** Dado uma venda que já tem devolução · Quando aparece na lista · Então a linha traz o número da devolução, e o botão abre o mesmo registro na edição.
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-07`.
- **Status: 🧪**

## UC-SRCRE-08 · Cada venda traz o cliente dela `[must]`
- **Aceite:** Dado uma venda finalizada com cliente · Quando aparece na lista · Então traz o `contato_id` do cliente, que a tela usa para só juntar na mesma devolução vendas do mesmo cliente (pedido [W] 2026-11-24).
- **Teste:** `SellReturnCreateContratoTest` — `UC-SRCRE-08`.
- **Status: 🧪**

## UC-SRCRE-09 · Várias vendas do mesmo cliente viram uma fila de devoluções `[must]`
- **Aceite:** Dado duas ou mais vendas do mesmo cliente escolhidas com um clique · Quando o usuário continua · Então o registro abre a primeira e, a cada devolução salva, abre a próxima na ordem escolhida; cada venda vira a sua própria devolução, pelo mesmo `store()` (pedido [W] 2026-11-24).
- **Teste:** `tests/js/sell-return-fila.test.ts` — `UC-SRCRE-09`.
- **Status: 🧪**

## UC-SRCRE-12 · Filtro Consignação lista as remessas abertas e leva ao acerto `[should]`
- **Aceite:** Dado a consignação ligada para a empresa e uma remessa aberta · Quando o usuário escolhe o filtro "Consignação" · Então a tela lista as remessas abertas (revendedor, quantidade e valor em poder) com o botão "Fazer acerto", e as remessas de outra empresa não aparecem. Com a flag desligada o filtro não existe.
- **Teste:** `ConsignacaoOnda8Test` — `UC-SRCRE-12`.
- **Status: 🧪**

## UC-SRCRE-13 · "Não é devolução?" explica garantia e remessa/retorno e leva ao processo certo `[should]`
- **Persona:** Larissa — o cliente trouxe a peça na garantia (ou um equipamento para conserto) e ela ia lançar como devolução.
- **Aceite:** Dado a chave DEVOLUCAO_DESVIOS ligada para a empresa · Quando ela clica em "Garantia com troca de peça" no pé da seção 1 · Então a seção 1 diz que a garantia não desfaz a venda, com a peça nova em CFOP 5.949 e a defeituosa em 1.949, e "Abrir garantia" vem cinza com "o processo de garantia ainda não existe" · E em "Conserto, industrialização, demonstração, comodato" a tabela traz as 5 operações com remessa → retorno (conserto 1.915/5.916 e 5.915/1.916, industrialização 1.901 → 5.902/5.903 + 5.124, demonstração 5.912 → 1.913, comodato 5.908 → 1.909 e locação 5.949 → 1.949, consignação 5.917 → 1.918/1.919) · E "Abrir" só leva à tela que existe e que ela pode abrir (OS de reparo com `job_sheet.create`, cobrança recorrente com `recurringbilling.access`, Vendas › Consignações com a chave da onda 8 ligada para a empresa); o resto vem cinza com o aviso · E a lateral diz "NF-e de devolução: não emite · Venda original: continua valendo" · E "Voltar à devolução" volta à lista. Com a chave desligada (ou ligada só para outra empresa) o painel não aparece.
- **Teste:** `tests/Feature/Domain/Devolucao/DesviosOnda9Test.php` — `UC-SRCRE-13`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** "Abrir garantia" levar ao processo de garantia quando a SPEC Garantia virar tela (hoje só informa — decisão do Luiz, 2026-12-14).
- **[BACKLOG]** Remessa e retorno de industrialização e de demonstração (processo novo); hoje o "Abrir" vem cinza.

### Pedidos de clientes vindos da tela antiga

> Vieram de `SellReturn/Add.casos.md`, apagado junto com a tela antiga no #11899 (devolução, onda 1). Texto preservado como estava; os `UC-SRADD-*` citados eram dessa tela. A decisão D-01 de `Sells/Index.casos.md` destrava o P-017.

- **[BACKLOG]** A devolução pode virar saldo a favor do cliente (pedido de 2026-10-23) `[V0]` — Aceite:
  Dado uma venda paga de 200,00 e um cliente identificado, Quando devolvo um item de 80,00 e o gerente
  aprova "trocar com crédito", Então nenhum dinheiro sai do caixa e o cliente fica com 80,00 a favor,
  válidos por 6 meses, que aparecem no drawer do cliente e podem ser usados na próxima venda; escolher
  "devolver o dinheiro" segue como hoje. Segue o processo "Devolução, troca e garantia" do [W]
  (`fluxos-processos.jsx`: "Trocar com crédito", aprovado pelo gerente com cliente identificado; "Lançar
  crédito", com validade de 6 meses). Depende do [W]: o charter desta tela diz "não mudar `store()` nem
  `addSellReturn()`" (regra escrita na migração), e lançar o crédito ao salvar muda isso. Mexe em valor:
  Regra Mestre. Verificado contra as regras do [W] em 2026-10-23.
  - Pedido: P-017
  - Âncora: Processo "Devolução, troca e garantia" do Wagner · US-VEST-021
  - Fazer: Opção "trocar com crédito" aprovada pelo gerente; crédito com validade de 6 meses.
  - Hoje: miss | Não tem | 
  - Comunicação visual: gray | Pouco | veio do vestuário
  - Clientes: NewPrint
  - Etiquetas: valor, miss, decisao
- **[BACKLOG]** Devolver tudo (pedido de 2026-10-23) `[V0]` `[E0]` — Dado uma venda de 3 itens, Quando
  clico "Devolver tudo", Então cada linha vem com a quantidade que ainda pode voltar e o total é o da
  venda menos o já devolvido; a devolução parcial continua digitando a quantidade de cada linha
  (UC-SRADD-04). Mexe em valor e estoque: Regra Mestre.
  - Pedido: P-038
  - Âncora: `UC-SRADD-04` · processo de devolução de Fluxos
  - Fazer: Botão que preenche as quantidades que faltam voltar.
  - Hoje: ok | Tem | Botão "Devolver tudo", coluna "Já devolvida" e "Volta agora" (UC-SRADD-08)
  - Comunicação visual: gray | Pouco | sob encomenda quase não volta
  - Clientes: Fixar, Safety, Estilo, Max Comunicação, Ciasul, Extreme, Mecânica Casa Grande, Wow Comunicação, Litoral Comunicação, Placa Fácil, Makan, Lamac, Zoom, Lessa Cortinas, Movesul, Sabor Brasil, DMB, Mecânica Lebrinha, Jo Painéis, CyberStudio, GP, GSX, Molas Patrício, Display Paraná, Ntrogen, MidiaOff, Quimeco, Vargas
  - Etiquetas: valor, part
- **[BACKLOG]** A segunda devolução da mesma venda só aceita o que ainda não voltou (pedido de
  2026-10-23) `[E0]` — Dado 3 unidades vendidas e 2 já devolvidas, Quando abro a devolução de novo,
  Então o teto da linha é 1. Fonte: processo "Devolução, troca e garantia" de Fluxos ("quantidade até
  a vendida, devolução total ou parcial").
  - Pedido: P-039
  - Âncora: Processo de devolução de Fluxos
  - Fazer: Descontar do teto o que já foi devolvido.
  - Hoje: ok | Tem | Medido em 29/10/2026: desconta. O campo é acumulado (reabrir traz as 2 já devolvidas, teto 3) e salvar 3 sobe o estoque só 1 — UC-SRADD-07
  - Comunicação visual: gray | Pouco | sob encomenda quase não volta
  - Clientes: Fixar, Safety, Estilo, Max Comunicação, Ciasul, Extreme, Mecânica Casa Grande, Wow Comunicação, Litoral Comunicação, Placa Fácil, Makan, Lamac, Zoom, Lessa Cortinas, Movesul, Sabor Brasil, DMB, Mecânica Lebrinha, Jo Painéis, CyberStudio, GP, GSX, Molas Patrício, Display Paraná, Ntrogen, MidiaOff, Quimeco, Vargas
  - Etiquetas: valor, decisao
- **[BACKLOG]** Receber a nota de devolução emitida pelo cliente (comparação com concorrentes,
  2026-10-23) `[V0]` `[E0]` — Dado um cliente empresa que devolve 2 itens com a própria NF-e de
  devolução, Quando informo a chave dessa nota (ou ela chega pelo DF-e), Então a devolução é registrada
  ligada à venda original, com os itens e as quantidades da nota, o estoque volta e o financeiro fica
  igual ao da devolução que nós emitimos; nota com item que não estava na venda é recusada. Fonte: Omie
  (importação da NF-e de devolução pela chave ou pelo XML, associada ao pedido de venda). Hoje a nota
  do cliente pode chegar pela manifestação do DF-e, mas não vira devolução ligada à venda.
  - Pedido: P-093
  - Âncora: Omie (importar a NF-e de devolução pela chave ou XML) · `SellReturn/Add.casos.md`
  - Fazer: Registrar a devolução a partir da nota do cliente, ligada à venda.
  - Hoje: part | Em parte | A nota pode chegar pela manifestação do DF-e, mas não vira devolução ligada à venda
  - Comunicação visual: part | Cliente empresa | cliente empresa devolve com nota
  - Etiquetas: valor, part, cv

## Trilha do tempo
- 2026-11-24 · [CC] tela nasce por criar-tela.mjs (PT-01) e é preenchida com a etapa 1 do protótipo Devolução V3. Refs: UI-0013 · ADR 0264 G-1/G-2 · ADR 0093.
- 2026-11-24 · [CC] pedido [W] por print: um clique na linha escolhe a venda e soma no totalizador; várias vendas do mesmo cliente entram juntas (UC-SRCRE-08/09).
- 2026-12-14 · [F+C] UC-SRCRE-13 (onda 9: painel "Não é devolução?", chave DEVOLUCAO_DESVIOS desligada).
