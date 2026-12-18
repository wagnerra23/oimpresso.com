---
id: resources-js-pages-sells-pos-index-casos
casos: Lista de POS · /pos
irmaos: Index.charter.md (lei) · tests/Feature/Sells/SellsPosIndexContratoTest.php (defesa) · e2e/sells-pos-index.spec.ts
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-18"
---

<!-- REVALIDAÇÃO 2026-12-18 (G-6): o .tsx mudou só no item "Imprimir recibo" do menu da linha (UC-POS-07). Era um
     link com target="_blank" para /sells/{id}/print, rota que só responde a AJAX: a aba abria em branco. Agora pede o
     recibo por AJAX e abre o diálogo de impressão (printSaleReceipt, o mesmo da lista de vendas). Nenhum outro caso
     desta tela foi tocado. -->
<!-- REVALIDAÇÃO 2026-12-03 (G-6): o .tsx mudou só no destino de "Devolver venda" (UC-POS-08), de
     /sell-return/add/{id} para /vendas/devolucoes/venda/{id} (ADR 0465, onda 1 passo 4: o registro antigo saiu
     e o endereço antigo só redireciona). Nenhum outro caso desta tela foi tocado. -->
<!-- REVALIDAÇÃO 2026-11-03 (G-6): o .tsx mudou só no item "Devolver venda" do menu da linha, de <a> para <Link>
     do Inertia (UC-POS-08). Nenhum outro caso desta tela foi tocado; os testes que os defendem não mudaram. -->

# Casos de Uso & Aceite — Lista de POS

> Textos revisados em `prototipo-ui/cowork/Wagner/cowork-inbox/venda-menu/ListaPos.casos.md` (2026-08-22). Os casos saem do charter e do legado `sale_pos/index`, não do `.tsx`.
>
> **Status:** ✅ passa (com prova no manifesto G-7) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.
> Todos nascem ⬜: o teste roda na lane `sells-pest.yml` (MySQL) e ainda não tem run.

---

## UC-POS-01 · A lista mostra as vendas de POS com o rodapé somado
- **Persona:** Larissa, no fim do turno.
- **Aceite:** Dado 8 vendas de POS, quando abro a lista, então vejo as 8 com total, pago e saldo somados no rodapé.
- **Âncora:** charter R1 + R2.
- **Teste:** `tests/Feature/Sells/SellsPosIndexContratoTest.php` — rodapé vem de `totals` do servidor; venda direta (`is_direct_sale = 1`) e venda de outro business não entram.
- **Status: ⬜**

---

## UC-POS-02 · Filtro "Vencido" deixa só as vencidas e o rodapé recalcula
- **Persona:** Larissa cobrando quem passou do prazo.
- **Aceite:** Dado filtro "Vencido", quando aplico, então só linhas `overdue` restam e o rodapé recalcula.
- **Âncora:** charter R2 + R3.
- **Teste:** `tests/Feature/Sells/SellsPosIndexContratoTest.php`.
- **Status: ⬜**

---

## UC-POS-03 · Venda quitada não oferece "Adicionar pagamento"
- **Persona:** operador de balcão.
- **Aceite:** Dado uma venda quitada, quando abro as ações, então "Adicionar pagamento" não é oferecido.
- **Âncora:** charter R4.
- **Teste:** `tests/Feature/Sells/SellsPosIndexContratoTest.php` — a linha quitada chega com saldo zero (a Page só oferece a ação com saldo > 0). O clique no menu está no backlog do E2E.
- **Status: ⬜**

---

## UC-POS-04 · Sem `sell.delete`, "Excluir" aparece dizendo o motivo
- **Persona:** papel Balcão.
- **Aceite:** Dado papel Balcão, quando abro as ações, então "Excluir" aparece dizendo que falta `sell.delete`.
- **Âncora:** charter R5.
- **Teste:** `tests/Feature/Sells/SellsPosIndexContratoTest.php` — a Page recebe `permissions.delete = false` e o usuário segue vendo a lista.
- **Status: ⬜**

---

## UC-POS-05 · Período "Hoje" deixa só as vendas do dia
- **Persona:** Larissa conferindo o turno.
- **Aceite:** Dado período "Hoje", quando aplico, então só vendas do dia restam.
- **Âncora:** charter R6.
- **Teste:** `tests/Feature/Sells/SellsPosIndexContratoTest.php` — `date_to` com 23:59:59 inclui a venda das 15h do dia.
- **Status: ⬜**

---

## UC-POS-06 · "Ver detalhe" abre o drawer com os itens da venda
- **Aceite:** Dado clique em "Ver detalhe", então abre o drawer com itens que somam exatamente o total da venda.
- **Âncora:** charter Non-Goal 1 (o drawer é o `SaleSheet` do Sells/Index, ponte).
- **Teste:** `e2e/sells-pos-index.spec.ts` (stub `test.fixme`, pendente).
- **Status: ⬜**

---

## UC-POS-07 · "Imprimir recibo" abre a folha de impressão
- **Aceite:** Dado clique em "Imprimir recibo", então o recibo da venda é pedido a `/sells/{id}/print` (no layout de recibo do legado) e abre o diálogo de impressão · E quando o servidor não devolve o recibo, a tela mostra a mensagem dele.
- **Teste:** `e2e/sells-pos-index.spec.ts` (stub `test.fixme`, pendente).
- **Status: ⬜**

---

## UC-POS-08 · "Devolver venda" leva à devolução com a venda no contexto
- **Aceite:** Dado clique em "Devolver venda", então vou pra tela de devolução com a venda no contexto, por visita Inertia (cai no React `SellReturn/Ocorrencias/Registrar`, `/vendas/devolucoes/venda/{id}` — ADR 0465, onda 1 passo 4).
- **Teste:** `e2e/sells-pos-index.spec.ts` (stub `test.fixme`, pendente).
- **Status: ⬜**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Rodapé conta por status de pagamento e por forma (segunda metade da R2).
- **[BACKLOG]** Filtros de local, cliente, vendedor e tipo de serviço.

## Trilha do tempo
- 2026-10-01 · [CL] trio trazido do cowork-inbox para o lado do `.tsx` (thread 01 do playbook venda-menu).
- 2026-11-24 · [CL] revalidação G-6: a tela ganhou a barra de abas do módulo Vendas (`Pages/Sells/_components/AbasVendas.tsx`, slot `below` do `PageHeader`); a lista local de 6 abas saiu, e a aba Assinaturas deixou de apontar para `/subscriptions` (404). Nenhum UC desta tela descreve o cabeçalho nem a navegação entre telas, então nenhum muda. Prova da barra: `tests/js/sells-abas-modulo.test.tsx`.
- 2026-12-11 · [L+C] revalidação G-6: o botão ⋮ das ações da linha passou a ser o `BotaoAcoesLinha` (`_components/BotaoAcoesLinha.tsx`), com a anatomia do de Todas as vendas: 22px, com borda, ícone ⋮. Antes era um ghost de 36px sem borda. O menu e o que ele faz não mudam; nenhum UC muda. Prova: `tests/js/sells-botao-acoes-linha.test.tsx`.
- 2026-12-11 · [L+C] revalidação G-6: o cabeçalho da tabela ganhou a faixa `--bg-2` do protótipo (`prototipo-ui/cowork/Wagner/styles.css`, `.vd-aplus-table thead th`), a mesma nas 9 telas de Vendas; antes era da cor das linhas. Os títulos das colunas passaram a caixa alta, como nas outras listas. Só forma; nenhum UC muda.
