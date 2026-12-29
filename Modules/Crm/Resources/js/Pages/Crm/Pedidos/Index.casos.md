---
id: modules-crm-pages-crm-pedidos-index-casos
casos: Crm · Pedido de ordem · /crm/order-request
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra pedidos e valores de clientes. Errar o escopo expõe pedido de outro negócio ou de colega; errar a soma mostra um total de pedidos que não existe.
owner: wagner
last_run: "2026-12-14"
last_run_nota: "2026-12-14 onda F-backend: trocar o status na linha, sem tocar valor (UC-CRMPED-07/08). 2026-12-14 onda F de usabilidade (só apresentação): blocos do CRM, status no selo do CRM, sem permissão dizendo a quem pedir, vazio com \"Limpar filtros\", carga adiada com \"Tentar de novo\". A formatação de valor NÃO mudou (janela do [W]). 2026-11-25 CRM-10/11: cabeçalho único do CRM (título, contexto, selo, Adicionar lead) e barra de abas — nenhum UC muda de comportamento; UCs relidos contra o diff. 2026-11-25 CRM-03: gavetas, janelas e menus montam no .cockpit (prop container) — nenhum UC muda de comportamento; UCs relidos contra o diff."
last_run_ci: "_pendente_ — o trio nasce na thread Crm/17. O veredito por UC entra no manifesto quando a lane verticais-pest rodar; até lá o Status é 🧪."
---

# Casos de Uso & Aceite — Crm · Pedido de ordem (`/crm/order-request`)

> **Âncora:** o [charter](Index.charter.md) (Goals e Anti-hooks), as permissões com que a Blade desenha a
> grade (`so.view_all` / `so.view_own`) e a regra mestre de valor (`memory/proibicoes.md`). Os UCs não derivam do `.tsx`.

---

## UC-CRMPED-01 · A lista responde sempre em Inertia (F5) · `must`

**Dado** que tenho `so.view_all`
**Quando** abro `/crm/order-request`, com a flag `useV2CrmPedidos` ligada ou desligada
**Então** recebo Inertia `Crm/Pedidos/Index` **E** com `?classico=1` recebo um 302 para a mesma URL sem
o parâmetro (os filtros ficam).
**Por quê:** F5 de 2026-12-17 ([W]: *"não deixe telas duplicadas no sistema"): a Blade foi apagada. A view `crm::order_request.all_list` não existe mais.

Status: 🧪

---

## UC-CRMPED-02 · Só pedidos de cliente do meu negócio · `must` `[T0]`

**Dado** um pedido de cliente no meu negócio, outro no negócio vizinho e um pedido de venda interno
**Quando** abro a lista
**Então** vejo só o pedido de cliente do meu negócio.

Status: 🧪

---

## UC-CRMPED-03 · Quem só vê os próprios vê só os que criou · `must`

**Dado** que tenho só `so.view_own`
**Quando** abro a lista
**Então** vejo o pedido que eu criei e não o do colega — e sem `so.view_all` nem `so.view_own`
não vejo pedido nenhum.

Status: 🧪

---

## UC-CRMPED-04 · O total do rodapé é a soma dos pedidos filtrados · `must`

**Dado** dois pedidos de cliente com totais conhecidos, um deles com duas linhas de venda
**Quando** abro a lista
**Então** cada linha traz o total gravado no pedido e o rodapé traz a soma dos dois — sem contar o
pedido em dobro por causa das linhas de venda.

Status: 🧪

---

## UC-CRMPED-05 · Filtro por status e busca por número · `should`

**Dado** um pedido `ordered` e outro `completed` no meu negócio
**Quando** filtro por `completed`, ou busco pelo número do outro
**Então** a lista mostra só o pedido correspondente.

Status: 🧪

---

## UC-CRMPED-06 · Sem permissão orienta; vazio com filtro tem saída · `should`

**Dado** usuário sem permissão de ver vendas **Então** a tela diz a quem pedir ·
**Dado** um filtro de status e nenhum pedido **Então** aparece "Limpar filtros".

Status: 🧪 — `tests/js/crm-onda-f-usabilidade.test.tsx` verde no vitest local em 2026-12-14 (13/13); o veredito do CI entra no manifesto quando o job Frontend rodar no PR.

---

## UC-CRMPED-07 · Admin troca o status do pedido na própria lista, sem mexer no valor · `must`

**Dado** que sou Admin do negócio e há um pedido de cliente "Pedido feito"
**Quando** escolho outro status no seletor da linha
**Então** a tela grava por `PATCH /crm/order-request/{id}/status` (mesma regra da Blade: só Admin, `activityLog` de/para),
a linha mostra o novo status e o aviso diz o que mudou · só os três status da tela são aceitos (outro valor → 422) ·
**e** o total do pedido continua o mesmo — só a coluna `status` é gravada.

Status: 🧪 — onda F-backend 2026-12-14; `CrmPedidosContratoTest` (lane Verticais).

---

## UC-CRMPED-08 · Trocar status respeita Admin e o negócio · `must` `[T0]`

**Dado** que não sou Admin, ou que o pedido é de outro negócio, ou é pedido de venda interno
**Quando** tento trocar o status
**Então** quem não é Admin recebe 403 (e não vê o seletor), e o pedido alheio ou interno devolve 404 sem mudar.

Status: 🧪 — onda F-backend 2026-12-14; `CrmPedidosContratoTest`.
