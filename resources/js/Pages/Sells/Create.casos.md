---
id: resources-js-pages-sells-create-casos
casos: Venda balcão (Sells/Create V2) · /sells/create
irmaos: Create.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2027-01-02"
---

<!-- REVALIDAÇÃO 2027-01-02 (G-6): a peça repetida soma na linha certa (UC-S25), a quantidade fracionada tem teste próprio (UC-S26) e a venda só vai a
     prazo com um sim (UC-S24), os três novos. UC-S01 muda de texto: agora tem a confirmação. Total, desconto e envio não mudam. -->

<!-- REVALIDAÇÃO 2027-01-01 (G-6): o que nenhuma venda tem é recusado na tela e no servidor (UC-VALC-06 a 08, novos), a quantidade quebrada aparece inteira e a página atualizada no meio do envio avisa (UC-S22, novo). Os casos do rascunho (UC-VLOJ-801, 803, 804, 821) foram reexecutados e passam; nenhum UC anterior muda de texto. -->
<!-- REVALIDAÇÃO 2026-12-30 (G-6, data UTC): o número da venda e o saldo com dois caixas juntos (UC-VNUM-03 e 04, novos), já com as mudanças de #13648 e #13572 na tela. Prova: lanes sells-pest e simultaneas-mariadb-pest do #13662. -->
<!-- REVALIDAÇÃO 2026-12-29 (G-6): a forma livre 3 sem nome sai da lista (UC-S19, novo); a edição antiga do PDV sem configuração (UC-S20, novo); PIX e Boleto nas janelas de pagamento (UC-S16, texto ampliado). Só o servidor muda; a Create.tsx não mudou. -->
<!-- REVALIDAÇÃO 2026-12-28 (G-6), 2ª: o desconto já dado e o limite de quem reabre (UC-VALC-05, novo). A tela só muda na V3; a Create.tsx não mudou. -->
<!-- REVALIDAÇÃO 2026-12-28 (G-6): o rodapé do rascunho (UC-S18, novo) e o nome das formas livres (UC-S16, texto ampliado). Com PIX como nome da primeira vaga livre, o atalho do UC-S09 também a oferece. O envio não muda. -->

<!-- REVALIDAÇÃO 2026-12-24 (G-6): crediário no balcão. Com a chave `crediario`, a venda a prazo é dividida em parcelas e guarda quem retirou
     (UC-VLOJ-130 a 132, 136 e 137). Desligada, a tela e o envio são os de antes. Casos em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`; nenhum UC desta tela muda de texto nem foi reexecutado. -->

<!-- REVALIDAÇÃO 2026-12-24 (G-6), 2ª: leve e pague, cupom, vale-presente e a liberação da gerente. As três primeiras só
     aparecem quando o servidor manda `descontosDaLoja` ou `valePresente` (chaves por empresa); sem elas a tela, o total e o envio
     são os de antes. A quarta só aparece quando a recusa traz `precisa_da_gerente`. Nenhum UC antigo muda de texto ou de status.
     Novos: UC-SDLJ-01 a 07, UC-VALEP-04 e 05. -->

<!-- REVALIDAÇÃO 2026-12-24 (G-6), por leitura do diff do .tsx: a mudança de 22/12 é a que a nota de 21/12 abaixo já descreve (cliente do link vai inteiro para a busca) mais o botão Cadastrar conforme a permissão (UC-SCLI). Nenhum UC desta tela muda
de texto ou de status. Os casos novos do QA são do servidor e nascem com teste próprio. -->

<!-- REVALIDAÇÃO 2026-12-21 (G-6: o .tsx mudou). O cliente que chega pelo link vai inteiro para a busca;
     antes ia só com id e nome, a busca o escolhia de novo sem o saldo, e o crédito dele sumia da venda
     (UC-SADI-02 falhava na tela, com o servidor certo). Sem link, ou com cliente sem crédito, nada muda.
     Novos: UC-SCLI-01, UC-SCLI-02 (cadastrar o cliente na venda) e UC-SPRE-07 (só cadastro da própria
     empresa). -->

<!-- REVALIDAÇÃO 2026-12-07 (G-6: o .tsx mudou — UC-S09, atalho "Restante em <método>").
     `handleAddPayment` passou a receber o método (padrão 'cash'); a linha do valor não mudou, e o botão
     "Adicionar pagamento" chama `handleAddPayment()` sem argumento, gravando a mesma linha de antes. O card
     "Status pgto" e o aviso de saldo trocaram a paleta crua (amber/blue/emerald) pelos tokens de status
     (warning/info/success), sem mudar a regra falta/troco/exato. Total, desconto, itens e envio idênticos:
     UC-S01..S08, UC-VST-*, UC-SRP-*, UC-SBON-01, UC-SDUP-*, UC-SCOND-* e UC-SPRE-* mantêm o status. UC-S09 nasce ⬜. -->

<!-- REVALIDAÇÃO 2026-12-04 (G-6: o .tsx mudou — pagamento "Adiantamento" com o crédito do cliente).
     O form guarda o crédito do cliente escolhido (`creditoCliente`, de `contacts.balance`) e, só quando
     um pagamento troca para a forma "Adiantamento", preenche o valor com `adiantamentoSugerido`. Sem
     cliente com crédito, ou com outra forma, o pagamento segue igual. Nenhum outro UC muda de status.
     UC-SADI-01 nasce ⬜. Na mesma data (P-011): ao escolher um cliente com crédito, a venda abate o
     crédito sozinha (linha "Adiantamento" na frente do envio), com "Não usar o crédito" para recusar.
     Sem cliente com crédito, o envio e os totais ficam iguais. UC-SADI-02 nasce ⬜. -->

<!-- REVALIDAÇÃO 2026-12-01 (G-6: o .tsx mudou — US-SELL-080, venda aberta com cliente e produto do link).
     O form passa a nascer de `props.prefill` (cliente, itens e origem do link). Sem os parâmetros na URL
     o servidor entrega `prefill: null`: `itensIniciais(null)` devolve `[]`, `camposDeOrigem(null)` devolve
     `{}`, o rascunho segue ligado e o efeito do cliente só age com a OS — payload e estado idênticos aos
     de antes. UC-S01..S07, UC-VST-*, UC-SRP-*, UC-SBON-01, UC-SDUP-* e UC-SCOND-* mantêm o status.
     UC-SPRE-01..06 nascem ⬜. -->

<!-- REVALIDAÇÃO 2026-10-29 (G-6: o .tsx mudou — UC-SBON-01, marca de bonificação, P-154).
     O form ganha `bonificacao: false` e o envio ganha `...camposDeSubtipo(props.subType, d.bonificacao)`,
     que devolve `{}` com a marca desligada; a chave `bonificacao` é removida do envio. Venda comum e
     venda de reparo: payload idêntico ao de antes, então UC-S01..S07, UC-VST-*, UC-SRP-* e UC-SDUP-*
     mantêm o status. UC-SBON-01 nasce ⬜. -->

<!-- REVALIDAÇÃO 2026-10-27 (G-6: o .tsx mudou — US-SELL-079, resgate de pontos).
     O total passa a subtrair `rp_redeemed_amount`, que nasce "0.00" e só muda pelo bloco de resgate,
     que só aparece com a flag SELLS_RESGATE_PONTOS_ENABLED e a empresa com pontos. Venda sem resgate:
     total e envio idênticos aos de antes, então UC-S01..S07 e UC-VST-* mantêm o status. UC-SRP-* nascem ⬜. -->

<!-- REVALIDAÇÃO 2026-10-01 (G-6: o .tsx mudou de novo — UC-S04, preço do grupo ao adicionar).
     Mudanças no .tsx: o autocomplete recebe `priceGroupId`, e o preço da linha nova e o da
     troca de grupo saem da mesma função (`precoDaBusca`). Sem grupo de preço, o envio e o
     preço são os de antes. UC-S01 e UC-S02 usam venda sem grupo, logo não são atingidos;
     UC-S03 também não (o tipo da venda não toca o preço). Status mantidos. UC-S04 nasce 🧪. -->

<!-- REVALIDAÇÃO 2026-10-01 (G-6: o .tsx mudou — UC-S03, reparo como tipo de venda).
     A mudança no .tsx foi o `transform` do envio ganhar `...camposDeSubtipo(props.subType)`,
     que devolve `{}` para venda comum. Revalidação por alcance: UC-S01 (fiado) e UC-S02
     (desconto %) exercem venda comum — o payload deles não muda; status de ambos mantido
     como estava (🧪), sem promoção. UC-S03 nasce 🧪, provado pelo Pest da lane sells-pest. -->

<!-- REVALIDAÇÃO 2026-08-17 (G-6: o .tsx mudou depois do last_run anterior).
     A mudança na tela foi UMA linha — o `placeholder` do campo de valor, que exibia
     ao usuário a string de redação `R$ [redacted Tier 0]` (resíduo do filter-repo),
     voltando a `R$ 0,00`. Como cada UC foi revalidado:

     UC-S02 · tests/Feature/Calculo/CalculoValorSellsTest.php — RODADO no CT 100
              (não local, `proibicoes.md` §Ambiente): 14 passed, 1 skipped,
              20 assertions. O teste do caso aparece por nome no output:
              `calculate invoice total desconto percentual nao infla` ✓.

     UC-S01 · e2e/sells-index.spec.ts + e2e/sells-venda-balcao.spec.ts — MEDIDO que
              não dependem do elemento alterado: `sells-index` tem 0 referências a
              placeholder; as 2 de `sells-venda-balcao` são
              `getByPlaceholder(/Buscar por nome, SKU/i)`, a caixa de BUSCA, não o
              campo de valor. Mudar o placeholder do valor não os alcança.

     O que este bump NÃO afirma: que a suíte inteira de Sells foi re-rodada. Ele
     afirma o que foi medido acima, nos dois UCs deste arquivo. -->

<!-- REVALIDAÇÃO 2026-08-26 (G-6: o .tsx mudou depois do last_run de 17/08).
     A mudança na tela foi UMA linha de comportamento: o `onOpenChange` do
     AlertDialog de recuperação de rascunho deixou de chamar `handleDraftDiscard()`
     (que faz `localStorage.removeItem()`, irreversível) e passou a apenas fechar o
     diálogo. Antes, Esc / clique fora / qualquer fechamento que não fosse o botão
     "Recuperar" apagava a venda montada em silêncio — vetor real relatado pela
     ROTA LIVRE durante as janelas de 503 do deploy.

     Como cada UC foi revalidado — por MEDIÇÃO do alcance do diff, não por leitura:

     UC-S01 · e2e/sells-index.spec.ts + e2e/sells-venda-balcao.spec.ts — grep
              contado por `rascunho|Recuperar|Descartar|draftRecover|AlertDialog`:
              **0 ocorrências em cada um**. Nenhum dos dois specs interage com o
              diálogo de rascunho, logo a mudança não os alcança.

     UC-S02 · tests/Feature/Calculo/CalculoValorSellsTest.php — mesmo padrão:
              **0 ocorrências**. É teste de totalizador (`calculateInvoiceTotal` /
              `Util::num_uf`); o diff não toca nenhuma linha de cálculo.

     Controle positivo do padrão de busca: o mesmo grep em `Sells/Create.tsx`
     devolve **55** ocorrências — ou seja, o padrão acha o alvo quando ele existe,
     e o 0 acima é ausência real, não regex quebrada.

     NÃO rodei Pest nem e2e nesta revalidação: `vendor/` e `node_modules/` não
     existem neste worktree e a suíte só roda no CT 100 (`proibicoes.md` §Ambiente).
     O que está afirmado aqui é o ALCANCE do diff — medido — não um veredito de
     execução. O comportamento novo em si ainda não tem teste: está no Backlog
     abaixo, sem id, conforme G-2. -->

<!-- REVALIDAÇÃO 2026-10-26 (G-6: o .tsx mudou depois do last_run de 02/10).
     Commits no .tsx depois de 02/10, medidos com `git log --since=2026-10-01 -- Sells/Create.tsx`
     (clone completo): #8439 (03/10, checklist pré-reparo, senha/padrão e modelos filtrados) e
     #8447 (03/10, venda de reparo aberta a partir da OS). Os dois já trazem o próprio caso neste
     arquivo — UC-S06 e UC-S07 — e mantêm o 🧪. A seção nova desta edição (UC-VST-01..05, ICMS-ST,
     US-SELL-078) é do servidor e não toca o .tsx. Nenhum UC muda de status. -->

<!-- REVALIDAÇÃO 2026-10-02 (G-6: o .tsx mudou depois do last_run de 01/10).
     Única mudança no .tsx: `osOrigem` entrou nas dependências do useMemo do `draftKey`
     (ESLint exhaustive-deps). osOrigem vem das props e não muda durante a tela, então o
     rascunho segue igual: venda aberta da OS não usa rascunho (UC-S07), venda comum usa.
     Nenhum UC muda de status. -->



# Casos de Uso & Aceite — Venda balcão (Sells/Create)

> Tela P0 do fio **venda → estoque → faturamento → caixa** (mandato ONDAS-QUALIDADE Q2).
> O encadeamento backend (venda gera título a receber +30d, recebimento baixa o título)
> é provado por `tests/Feature/TravaSegunda/RetencaoLoopE2ETest.php`; aqui fica o contrato
> DO LADO DA TELA que a Larissa opera no balcão. `Status: ✅` só com veredito `pass` no
> manifesto G-7 (`scripts/casos-test-results.json`).
>
> **Status:** ✅ passa (com prova no manifesto) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.

---

## UC-S01 · Venda balcão a prazo (fiado)
- **Persona:** Larissa @ ROTA LIVRE (balcão, 1280px) — cliente leva o produto e paga depois.
- **Como usa:** abre a venda, busca o produto (nome/SKU/código de barras), confere a linha no carrinho, NÃO informa pagamento, salva e confirma "Gravar a prazo" (UC-S24). O sistema acusa o saldo devedor em vez de bloquear (decisão [W] 2026-05-27 — paridade com o POS Blade que sempre permitiu finalizar sem pagamento).
- **Aceite:** Dado cliente default (Walk-In) + location pré-selecionada · Quando adiciona produto e salva sem pagamento · Então o indicador **"Venda a prazo — saldo devedor R$ X"** aparece antes do submit, a tela pergunta "Gravar a prazo?" e, com o sim, o POST cria a venda (backend `payment_status=due`) e a tela sai do formulário sem erro.
- **Teste:** `e2e/sells-venda-balcao.spec.ts` (Playwright, harness G-3 e2e-gate).
- **Status: 🧪** _(refactor só-de-layout 2026-06-18 — total de itens no rodapé + ordem desconto→pagamento; o fluxo venda-a-prazo não mudou. A prova de 2026-06-11 ficou anterior ao código; re-rodar o e2e + `npm run casos:results` revalida e restaura o status verde.)_

---

## UC-S02 · Venda com desconto percentual não infla o total (dente de cálculo)
- **Persona:** Larissa @ ROTA LIVRE (balcão, 1280px) — aplica um desconto em % sobre o total da venda.
- **Como usa:** monta o carrinho, informa desconto percentual (ex 10,05%) e finaliza. O `final_total` gravado tem que ser o total real com desconto — **nunca** um valor inflado ~×100.000 por erro de parsing de separador decimal.
- **Aceite:** Dado uma venda de `227,90` com desconto de `10,05%` · Quando o totalizador `ProductUtil::calculateInvoiceTotal` roda (que passa por `Util::num_uf`) · Então `total_before_tax = 227.90`, `discount = 22.90395` e `final_total = 204.99605` (jamais `~20.499.605`); e o invariante `final_total ≤ total_before_tax` vale sempre. Round-trip `num_uf(num_f(x)) == x` na precisão de moeda.
- **Divergência de pagamento (caracterizada, não unificada):** `getTotalPaid` é **líquido** (`SUM(IF(is_return=0, amount, amount*-1))` — desconta devolução) e é a **fonte de verdade** do `payment_status` (via `calculatePaymentStatus`); `getTotalAmountPaid` é **bruto** (`SUM(amount)` — ignora `is_return`). O teste trava as duas definições ATUAIS. Unificar = mudança de valor em prod → **US separada sob REGRA MESTRE** (dupla confirmação + antes→depois + OK [W]), nunca pega carona neste PR.
- **Teste:** `tests/Feature/Calculo/CalculoValorSellsTest.php` (Pest, property + golden no totalizador real + discriminação RED + caracterização da divergência). Guards de `num_uf` em isolamento: `tests/Unit/Utils/IncidentValorInfladoNumUfTest.php` + `NumUfHeuristicPtBRTest.php`.
- **Status: 🧪** _(Onda 1.4 — teste green no CT100, mas o veredito ainda não entra no manifesto G-7 `scripts/casos-test-results.json` (Pest fora do harness JUnit e2e). Vira ✅ quando o manifesto carregar o veredito `pass` deste UC. Origem do vetor: incidente 2026-06-05, fix #2279.)_

---

## UC-S03 · Venda aberta como reparo é gravada como reparo, sem mudar valor nem estoque
- **Persona:** técnico de assistência que abre "Nova OS" no Repair. A porta que entrega o tipo ao React é `/pos/create?sub_type=repair` (`SellPosController`). O botão da listagem abre `/sells/create?sub_type=repair` (`SellController`, que lê `?sale_type=`) e passou a **redirecionar** para ela; o menu apontava para `/sells/pos/create` (404 em prod) e foi corrigido para `/pos/create`. Medido 2026-10-01.
- **Como usa:** monta a venda do reparo (peças, serviço, desconto, pagamento) e salva. Reparo é um **tipo de venda** (decisão [W] 2026-10-01: *"é uma venda, tipo de venda igual ao OS auto"*): o cálculo e a baixa de estoque são os da venda comum; só muda onde a venda aparece.
- **Aceite:** Dado o PDV aberto com `sub_type=repair` · Quando salva · Então o envio carrega `sub_type=repair` e `print_label=0`, a venda grava `transactions.sub_type='repair'`, os campos de reparo enviados (ex. nº de série) persistem e a tela volta para a listagem do Repair. **E** uma venda comum idêntica tem o mesmo `final_total`, `total_before_tax`, `tax_amount`, `discount_amount`, as mesmas linhas e a mesma baixa de estoque. **E** se o envio de reparo vier sem `print_label`, a venda grava e redireciona sem erro.
- **Teste:** `tests/Feature/Sells/SellsRepairSubtipoContratoTest.php` (POST `/pos` real, tenant 98, lane `sells-pest`) + `tests/js/sells-subtipo-venda.test.ts` (o que o envio carrega, lane `sells-v3-dominio-gate`).
- **Status: 🧪** _(nasce sem run — Pest só no CI/CT 100; vira ✅ com o veredito `pass` no manifesto G-7.)_
- **Fora deste UC (próximas ondas):** os campos de reparo na tela (aparelho, marca, modelo, série, defeitos, status, prazo, garantia, checklist, senha) e a edição da venda de reparo pelo React.

## UC-S04 · Produto adicionado com grupo de preço entra pelo preço do grupo
- **Persona:** operador do PDV num local com grupo de preço padrão, ou que escolhe um grupo (ou um cliente com grupo) antes de lançar os itens.
- **Como usa:** com o grupo já definido na venda, busca o produto (digitando ou pelo leitor de código) e adiciona.
- **Aceite:** Dado uma venda com grupo de preço · Quando adiciona um produto · Então a busca vai a `/products/list` com `price_group` e a linha entra pelo preço do grupo (fixo → o valor; percentual → % do preço da variação), o mesmo que o POS Blade aplica (`getProductRow` → `getVariationGroupPrice`). **E** variação sem preço naquele grupo entra pelo preço base. **E** sem grupo a busca não leva `price_group` e o preço é o base, como antes.
- **Teste:** `tests/js/sells-busca-preco-grupo.test.tsx` (o envio leva o grupo e a linha usa o preço dele; lane `sells-v3-dominio-gate`) + `tests/Feature/Sells/BuscaProdutoPrecoDeGrupoContratoTest.php` (o preço que o React recebe, calculado em SQL, é igual ao do Blade, calculado em PHP, e à conta feita à mão; tenant 98, lane `sells-pest`).
- **Status: 🧪** _(rodado no CT 100 em 2026-10-01: 5 passed, 25 assertions; vira ✅ com o veredito `pass` no manifesto G-7.)_
- **Preço de grupo 0 (2026-10-02):** segue o Blade (`getProductRow`, `!empty`). Fixo 0 vale e a linha entra em 0; percentual 0 não vale e a linha entra pelo preço base. Medido no MySQL; provado pelo mesmo teste Pest.
- **Fora deste UC:** a tela `Sells/Edit` não tem grupo de preço e segue sem ele.

---

## UC-S05 · Venda de reparo registra o aparelho e o atendimento
- **Persona:** técnico de assistência no balcão.
- **Como usa:** na venda aberta como reparo, a seção **Reparo** pede status (obrigatório, já vem com o status padrão do Repair), entrega prevista, concluído em, garantia, marca, aparelho, modelo, nº de série e o problema relatado (vários, com sugestões das configurações do Repair). Na venda comum a seção não existe. Paridade com o POS Blade de reparo (`repair_pos.blade.php`).
- **Aceite:** Dado a venda aberta como reparo · Então a tela recebe as opções de reparo **só do próprio business** (status de outro business nunca aparece) e sem status não dá pra salvar · Quando salva · Então a venda grava `repair_status_id`, `repair_serial_no`, `repair_due_date` (lido no formato da data da venda) e `repair_defects` no JSON do Tagify (`[{"value":"…"}]`, o que a tela Blade e o recibo leem), com o **mesmo** `final_total` e a mesma baixa de estoque da venda comum.
- **Teste:** `tests/Feature/Sells/SellsRepairSubtipoContratoTest.php` (UC-S05: opções por business + gravação, tenant 98, lane `sells-pest`) + `tests/js/sells-reparo-venda.test.ts` (o que o envio produz, lane `sells-v3-dominio-gate`).
- **Status: 🧪** _(nasce sem run — vira ✅ com o veredito `pass` no manifesto G-7.)_
- **Fora deste UC:** checklist pré-reparo e senha/padrão do aparelho (→ UC-S06) · abrir a venda a partir de uma OS (`job_sheet_id`), que **adiciona peças ao carrinho** e por isso é mudança de valor, sob a REGRA MESTRE.

---

## UC-S06 · Venda de reparo registra checklist pré-reparo e senha/padrão do aparelho
- **Persona:** técnico de assistência recebendo o aparelho no balcão.
- **Como usa:** na seção Reparo, ao trocar marca ou aparelho, a lista de **modelos** se restringe aos que cabem (como o Blade, que recarrega via `/repair/get-device-models`). Escolhido o modelo, aparece o **checklist pré-reparo**: os itens padrão das configurações do Repair e depois os do modelo, cada um Sim / Não / N/A (N/A por padrão). Registra também a **senha** do aparelho e o **padrão de desbloqueio** tocando os pontos da grade 3×3 em ordem.
- **Aceite:** Dado a venda aberta como reparo · Então a tela recebe **só os modelos do próprio business** (modelo de outro business nunca aparece), cada um com seu checklist sem itens vazios · Quando salva com modelo, senha, padrão e respostas · Então a venda grava `repair_model_id`, `repair_security_pwd`, `repair_security_pattern` (a sequência 1–9, formato do `patternlock.js` do Blade) e `repair_checklist` com **todos** os itens exibidos (`not_applicable` onde não houve resposta, como o Blade) — com o **mesmo** `final_total` e a mesma baixa de estoque da venda comum.
- **Teste:** `tests/Feature/Sells/SellsRepairSubtipoContratoTest.php` (UC-S06, tenant 98, lane `sells-pest`) + `tests/js/sells-reparo-venda.test.ts` (filtro de modelos, itens, padrão e envio; lane `sells-v3-dominio-gate`).
- **Status: 🧪** _(nasce sem run.)_
- **Diferença consciente do Blade:** sem marca nem aparelho escolhidos, a lista mostra **todos** os modelos (o Blade, depois de trocar o aparelho para vazio, filtra por `device_id IS NULL`). O padrão é tocado ponto a ponto em vez de arrastado — mesmo valor gravado, e funciona com teclado.

---

## UC-S07 · Venda de reparo aberta a partir de uma OS
- **Persona:** técnico que conclui a OS e vai faturar ("Adicionar fatura" na listagem de OS → `/pos/create?sub_type=repair&job_sheet_id=N`).
- **Como usa:** a venda abre com o **cliente**, o **local**, os dados do aparelho (status, marca, aparelho, modelo, série, defeitos, entrega, senha, padrão, checklist) e as **peças usadas** da OS no carrinho, com aviso do que veio da OS e de peça que não pôde entrar.
- **Valor (REGRA MESTRE):** cada peça entra pelo **mesmo preço** que teria se o operador a adicionasse à mão no React: o `/products/list` com o grupo de preço com que a venda abre, e a regra do `precoDaBusca` (#8455) — preço do grupo se houver, senão o base; a quantidade é a da OS; mesma variação repetida vira uma linha só, somada. O cliente da OS entra pelo próprio `handleCustomerSelect` — se ele tiver grupo de preço, o React reprecifica como faria na mão. A venda leva `repair_job_sheet_id`.
- **Aceite:** Dado uma OS do próprio business com 2 unidades de uma peça de preço 37,50 (valor fictício do teste) · Quando a venda da OS abre · Então a peça vem com `unit_price` = 37,50 = o `selling_price` que `/products/list` devolve pra mesma variação (dupla prova) e `quantity` = 2 · Quando salva · Então `final_total` = 75,00, estoque 10 → 8 e `repair_job_sheet_id` = a OS · Quando a OS é concluída depois · Então **não** nasce uma 2ª venda (o `JobSheetObserver` é idempotente pela OS; controle positivo: OS sem fatura, ao concluir, gera a venda) · Dado uma OS de **outro business** · Então a venda abre **sem** origem, com 200 (antes caía em 500). · Dado o local com **grupo de preço padrão** e preço de grupo 30 para a peça (base 37,50) · Então a peça da OS entra a **30** = o `variation_group_price` que `/products/list?price_group=` devolve ao React.
- **Teste:** `tests/Feature/Sells/SellsRepairSubtipoContratoTest.php` (UC-S07, tenant 98, lane `sells-pest`) + `tests/js/sells-reparo-venda.test.ts` (peças → carrinho, vínculo no envio).
- **Status: 🧪** _(nasce sem run.)_
- **Diferenças conscientes do Blade:** o técnico da OS (`service_staff` → `res_waiter_id`) não é trazido — o PDV React não tem esse campo; a venda da OS não usa rascunho no `localStorage` (recuperar outra venda por cima misturaria origens).

## UC-S08 · Buscar o 2º item logo depois de adicionar o 1º mostra os resultados
- **Persona:** Larissa no balcão, adicionando vários itens seguidos pelo nome ("Jaqueta…", item, "Jaqueta…" de novo).
- **Como usa:** digita o nome, escolhe o produto, e já digita o próximo.
- **Aceite:** Dado que acabei de adicionar um produto pela busca · Quando digito o mesmo termo em seguida (menos de meio segundo depois) · Então a lista abre com o produto em até 2 s. Antes, o resultado que chegava nessa janela era descartado e, como o termo repetido vem do cache com o mesmo objeto, nunca mais era aplicado: a lista ficava fechada (achado do teste de usabilidade por tarefa, Playwright 1280px, 2026-12-06: "Jaqueta…" não apareceu em 15 s numa das rodadas).
- **Valor:** não muda. O conserto só decide QUANDO a lista abre; preço e item vêm do mesmo `/products/list` de sempre.
- **Teste:** `tests/js/sells-busca-produto-segundo-item.test.tsx` (`UC-S08 …`) — falha no código anterior, passa com o conserto. Até 2026-12-07 o arquivo não rodava em lane nenhuma; passou a rodar no Vitest do `Frontend / Vite build`.
- **Status: 🧪**

## UC-S09 · Pagar o que falta com 1 clique no método `[must]`
- **Persona:** Larissa no balcão — cliente paga uma parte em dinheiro e o resto no cartão (ou PIX).
- **Como usa:** digita o valor do 1º pagamento; no aviso "Falta R$ X pra fechar" clica em **Cartão** (ou Dinheiro / PIX).
- **Aceite:** Dado uma venda com saldo a pagar · Quando a pessoa clica em "Restante em <método>" · Então entra uma linha de pagamento com o saldo que falta e aquele método — a mesma linha que "Adicionar pagamento" + escolher o método no select produziria · E os atalhos só aparecem enquanto falta pagar · E só oferecem dinheiro, cartão e o que a empresa chamar de PIX, entre os métodos dela · E o botão "Adicionar pagamento" continua lá, com o mesmo nome.
- **Valor:** não muda. O valor da linha nova sai do `handleAddPayment` da tela, que não mudou (`amount: Math.max(-saldoPagamento, 0)`); o atalho só passa o método. Prova por dois caminhos: (a) o diff do `handleAddPayment` toca só a linha `method`; (b) o teste exige que o clique entregue exatamente a chave do método (`card`), que é o mesmo valor que o select grava.
- **Âncora de contrato:** JTBD da Larissa "registrar venda + pagamento em ≤5 cliques" (`memory/clientes/rota-livre/personas/larissa.yml`) · teste de usabilidade por tarefa T1 (`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` §7: o 2º pagamento custa 3 cliques — adicionar, abrir o select, escolher) · protótipo da tela (`prototipo-ui/cowork/Wagner/vendas-create-page.jsx`, `vc-pay-grid`: método escolhido com 1 clique).
- **Teste:** `tests/js/sells-create-pagar-restante.test.tsx` — `UC-S09 …` (lane Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; local 2026-12-07: 4/4 verdes com o conserto e vermelho com o código de `origin/main` (o componente não existia). Ganho medido na T1 só quando o roteiro `e2e/usabilidade-tarefas/tarefas.spec.ts` usar o atalho (7 → 5 cliques); o roteiro é de outra sessão.

## UC-S10 · A data da venda nasce no dia de hoje em qualquer formato de data da empresa `[must]`
- **Persona:** operador de balcão numa empresa cujo cadastro ficou no formato de data mês/dia/ano (padrão do UltimatePOS) ou com hora de 12 h.
- **Como usa:** abre a tela de venda e salva sem mexer na data.
- **Aceite:** Dado uma empresa com formato de data m/d/Y ou hora de 12 h · Quando a tela de venda abre · Então a data padrão chega como dia/mês/ano e hora de 24 h (`14/12/2026 15:30`) · E a venda gravada é de hoje e aparece na visão "Hoje" da lista de vendas · E a tela em Blade segue recebendo a data no formato da empresa.
- **Âncora de contrato:** a tela lê a data com `toDatetimeLocal` (dia/mês/ano) e o `SellPosController@store` grava com o parse explícito `d/m/Y H:i`. Atrito T6 da medição por tarefa (`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` §10, 2026-12-14: "a lista abriu sem a venda — foi preciso trocar a visão"); a empresa 98 do CI não define `date_format` e fica no padrão `m/d/Y` da migration.
- **Teste:** `tests/Feature/Sells/DataPadraoVendaFormatoTest.php` — `UC-S10 …` (lane `PHP / Pest (Sells · MySQL)`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane e da T6 no E2E.

## UC-SDT-01 · Contar as vendas antigas que gravaram com dia e mês trocados `[should]`
- **Persona:** dono do sistema decidindo se precisa corrigir vendas antigas depois do conserto do UC-S10.
- **Como usa:** roda `php artisan sells:datas-trocadas` (ou o workflow `sells-datas-trocadas.yml`, que roda em produção e publica no resumo do job).
- **Aceite:** Dado uma venda criada em 14/12/2026 numa empresa m/d/Y e gravada em 12/02/2027 · Quando a contagem roda · Então ela é contada como trocada e "no futuro" · E uma venda criada em 05/12 e gravada em 12/05 também é contada · E venda gravada no dia certo, venda de 12/12 e venda retroativa sem a assinatura não são contadas · E o comando não grava nada nem tem modo de correção; sai só id da empresa, formato e contagens. · E com `--detalhe` lista cada venda trocada (até 50 por empresa) com hora gravada × hora de criação em minutos, marcadores de origem (importação, API, tela) e quantas vendas a empresa criou nos mesmos dias, sem cliente nem valor.
- **Âncora de contrato:** `SellsDatasTrocadasCommand::foiTrocada` (data gravada = data de criação lida com dia e mês trocados, com o estouro de mês do PHP, tolerando ±1 dia de fuso).
- **Teste:** `tests/Unit/Console/VendaDataTrocadaTest.php` — `UC-SDT-01 …` (lane `PHP / Pest (Unit)`).
- **Status: ⬜** — contrato nasce neste PR; a correção das vendas achadas é decisão separada, com antes→depois.

---

## ICMS-ST no total da venda (US-SELL-078 · [W] 2026-10-26)

> **Âncora:** US-SELL-078 (`memory/requisitos/Sells/SPEC.md`). O ST é calculado pela conta da NF-e (R-NFE-043) e
> entra no fechamento da venda. Números do fixture do Fiscal: item de 1.000,00 de SC para contribuinte no RJ, ICMS
> 12%, MVA 40%, interna do RJ 18% → ST 132,00. Prova: `tests/Feature/Sells/IcmsStNaVendaContratoTest.php`.

## UC-VST-01 · O caixa recebe o ST do carrinho pela conta da NF-e `[V0]` `[must]`
- **Aceite:** Dado o carrinho com o item de 1.000,00 e cliente contribuinte no RJ · Quando a tela pede o ST (`POST /sells/icms-st`) · Então recebe `132.00`.
- **Teste:** `tests/Feature/Sells/IcmsStNaVendaContratoTest.php` — `UC-VST-01`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VST-02 · Ao gravar, total da venda = vNF = título `[V0]` `[must]`
- **Aceite:** Dado a venda gravada com total 1.132,00 e ST enviado 132,00 · Então a venda guarda `icms_st_valor = 132`, a base da nota é 1.000,00, o vNF é 1.132,00 e o título do Financeiro nasce com 1.132,00.
- **Teste:** `tests/Feature/Sells/IcmsStNaVendaContratoTest.php` — `UC-VST-02`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VST-03 · Total enviado sem o ST é recusado com o valor certo `[V0]` `[must]`
- **Aceite:** Dado a mesma venda gravada com total 1.000,00 e ST enviado 0 · Então a gravação é recusada com "O ICMS-ST desta venda é R$ 132,00, mas o total enviado considerou R$ 0,00. Atualize a venda e salve de novo."
- **Teste:** `tests/Feature/Sells/IcmsStNaVendaContratoTest.php` — `UC-VST-03`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VST-04 · Consumidor final da mesma UF não tem ST `[V0]` `[must]`
- **Aceite:** Dado cliente **sem inscrição estadual** em SC (mesma UF do emitente) · Então o ST é 0 e a venda segue como hoje.
- **Reescrito em 2026-10-29 (P-153, [W] "conserte"):** o aceite de 2026-10-26 dizia *"cliente contribuinte em SC … o ST é 0"*. Era corte de escopo da US-SELL-078, não regra tributária: dentro do estado o contribuinte (quem revende) também paga ST — é o caso do Sabor Brasil, tempero para supermercado em SP com CST 10. O contribuinte da mesma UF passou para o UC-VST-06.
- **Teste:** `tests/Feature/Sells/IcmsStNaVendaContratoTest.php` — `UC-VST-04`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VST-06 · Contribuinte da mesma UF paga o ST pela mesma conta da NF-e `[V0]` `[must]`
- **Aceite:** Dado cliente contribuinte em SC (mesma UF do emitente) e a interna da UF cadastrada · Quando a venda grava com ST enviado 132,00 e total 1.132,00 · Então a venda guarda `icms_st_valor = 132`, pela mesma conta da NF-e (a interna da própria UF vai ao motor, `NfeService::internaDoSt`).
- **Teste:** `tests/Feature/Sells/IcmsStNaVendaContratoTest.php` — `UC-VST-06`; o lado da nota em `Modules/NfeBrasil/Tests/Feature/NfeStDentroDoEstadoTest.php`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VST-07 · Kit que sai em peças na nota: o caixa mostra o ST das peças `[V0]` `[must]`
- **Aceite:** Dado um kit de 1.000,00 marcado para sair em peças, com só uma delas sujeita a ST (250,00 da parte dela) · Quando a venda fecha · Então o caixa mostra 33,00, a venda gravada confere o mesmo valor e, com o kit saindo inteiro, o ST volta a ser o do kit (0,00).
- **Teste:** `tests/Feature/Sells/IcmsStNaVendaContratoTest.php` — `UC-VST-07`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VST-05 · Venda sem cliente identificado não tem ST `[V0]` `[must]`
- **Aceite:** Dado venda sem cliente · Então o ST é 0.
- **Teste:** `tests/Feature/Sells/IcmsStNaVendaContratoTest.php` — `UC-VST-05`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VST-11 · A tela mostra o ICMS-ST e o soma no total `[V0]` `[must]`
- **Aceite:** Dado itens de 1.000,00 e ST de 132,00 pela conta do servidor · Quando a pessoa monta a venda (tela atual ou V3) · Então o resumo mostra "ICMS-ST + 132,00", o total é 1.132,00 e a venda envia os dois · E mudar o carrinho segura o salvar até a conta nova chegar.
- **Teste:** `tests/js/sells-icms-st-no-total.test.tsx` — `UC-VST-11`.
- **Status: 🧪**

## UC-VST-08 · Empresa sem alíquota interna cadastrada não vê diferença `[V0]` `[must]`
- **Aceite:** Dado empresa sem alíquota interna na tabela por UF · Então a tela não pergunta o ST, não espera e envia o mesmo pedido de antes.
- **Teste:** `tests/js/sells-icms-st-no-total.test.tsx` — `UC-VST-08`.
- **Status: 🧪**

## UC-VST-09 · Sem resposta do servidor, avisa e não inventa valor `[V0]` `[must]`
- **Aceite:** Dado a consulta do ST que falha · Então a tela avisa e envia ST 0 · E, se havia ST, o servidor recusa e diz o valor (UC-VST-03).
- **Teste:** `tests/js/sells-icms-st-no-total.test.tsx` — `UC-VST-09`.
- **Status: 🧪**

## UC-VST-10 · Só a alíquota interna da própria empresa liga o ST na tela `[T0]` `[must]`
- **Aceite:** Dado a alíquota interna cadastrada só em outra empresa · Então a minha tela não pergunta o ST · E com a minha cadastrada, pergunta.
- **Teste:** `tests/Feature/Sells/IcmsStNaVendaContratoTest.php` — `UC-VST-10`.
- **Status: 🧪** — roda na lane `sells-pest`.

---

## Cupom por código no caixa (US-SELL-076 · lacunas [W] 2026-10-27)

> Só o servidor (`POST /sells/cupom`), atrás da flag `SELLS_CUPOM` desligada; não toca o `Create.tsx`. A promoção por
> produto, categoria, marca ou período já existe (`discounts`, por linha). Carrinho do exemplo: subtotal 200,00 sem
> promoção, promoção das linhas 20,00. Prova: `tests/Feature/Sells/CupomDaVendaContratoTest.php`.

## UC-VCUP-01 · Cupom que não acumula e dá mais substitui a promoção `[V0]` `[must]`
- **Persona:** vendedor no caixa, com o cliente pedindo o desconto do cupom.
- **Aceite:** Dado um carrinho de 200,00 com promoção de 20,00 e o cupom de 15% que não acumula · Quando o vendedor aplica o cupom · Então o desconto é 30,00, substitui a promoção e o total é 170,00.
- **Teste:** `tests/Feature/Sells/CupomDaVendaContratoTest.php` — `UC-VCUP-01`.
- **Regressão que defende:** somar cupom e promoção quando o cupom não acumula.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## UC-VCUP-02 · Cupom que não acumula e dá menos é recusado `[V0]` `[must]`
- **Persona:** vendedor no caixa, com o cliente pedindo o desconto do cupom.
- **Aceite:** Dado o mesmo carrinho e o cupom de 5% que não acumula · Quando o vendedor aplica o cupom · Então ele é recusado ("A promoção do carrinho já dá mais desconto que este cupom, e ele não acumula.") e fica a promoção (total 180,00).
- **Teste:** `tests/Feature/Sells/CupomDaVendaContratoTest.php` — `UC-VCUP-02`.
- **Regressão que defende:** o cupom trocar a promoção por um desconto menor.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## UC-VCUP-03 · Cupom que acumula incide depois da promoção e não passa da base `[V0]` `[must]`
- **Persona:** vendedor no caixa, com o cliente pedindo o desconto do cupom.
- **Aceite:** Dado o cupom de 10% que acumula · Quando é aplicado · Então o desconto é 18,00 (sobre 180,00) e o total 162,00 · Dado um cupom de valor 250,00 que acumula · Quando é aplicado · Então o desconto para em 180,00.
- **Teste:** `tests/Feature/Sells/CupomDaVendaContratoTest.php` — `UC-VCUP-03`.
- **Regressão que defende:** desconto calculado sobre o subtotal cheio, ou total negativo.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## UC-VCUP-04 · Validade, limite de uso e valor mínimo `[V0]` `[must]`
- **Persona:** vendedor no caixa, com o cliente pedindo o desconto do cupom.
- **Aceite:** Dado um cupom vencido ou ainda não vigente · Quando é aplicado · Então "fora da validade"; dado compra abaixo do mínimo · Então recusado; dado um cupom de uso único já gasto uma vez · Quando se tenta gastar de novo · Então falha, o contador fica em 1 e o cupom passa a "esgotado".
- **Teste:** `tests/Feature/Sells/CupomDaVendaContratoTest.php` — `UC-VCUP-04`.
- **Regressão que defende:** cupom usado além do limite ou fora do período.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## UC-VCUP-05 · A rota só existe ligada; cupom de outra empresa é inválido `[T0]` `[must]`
- **Persona:** vendedor de uma empresa (tenant 98), com outra empresa como adversária.
- **Aceite:** Dado a flag ligada · Quando o vendedor digita " quinze " · Então vale como QUINZE e dá 30,00; dado um cupom que só existe em outra empresa · Então responde "Cupom não encontrado."; dado a flag desligada (padrão) · Então a rota responde 404.
- **Teste:** `tests/Feature/Sells/CupomDaVendaContratoTest.php` — `UC-VCUP-05`.
- **Regressão que defende:** usar cupom de outra empresa.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## Maquininha integrada ao caixa — TEF (US-SELL-075)

> **Âncora:** US-SELL-075 (`memory/requisitos/Sells/SPEC.md`). O caixa manda o valor para a maquininha e a resposta
> (bandeira, NSU, autorização) preenche a linha de pagamento. Camada independente da adquirente; o integrador real é
> decisão [W] (`memory/requisitos/Sells/BRIEFING.md`). Driver `simulador`: valor terminado em ,99 é negado.
> Flag `SELLS_TEF_ENABLED` desligada. Prova: `tests/Feature/Sells/TefCaixaContratoTest.php`.

## UC-TEF-01 · Com a flag desligada a maquininha não existe para a empresa `[V0]` `[must]`
- **Persona:** dono da empresa sem a maquininha contratada.
- **Aceite:** Dado a flag desligada, ou ligada só para outra empresa · Quando o caixa pede uma cobrança · Então recebe 404 e nada é gravado.
- **Teste:** `tests/Feature/Sells/TefCaixaContratoTest.php` — `UC-TEF-01`.
- **Regressão que defende:** US-SELL-075 (nasce atrás de flag): a cobrança não pode existir para quem não ligou.
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## UC-TEF-02 · O valor vai para a máquina e a aprovação traz bandeira, NSU e autorização `[V0]` `[must]`
- **Persona:** balconista cobrando no cartão.
- **Aceite:** Dado crédito de 204,90 em 3x · Quando o caixa envia e depois consulta · Então a cobrança nasce `pendente`, vira `aprovada` com bandeira, NSU e autorização, e grava 20.490 centavos.
- **Teste:** `tests/Feature/Sells/TefCaixaContratoTest.php` — `UC-TEF-02`.
- **Regressão que defende:** US-SELL-075 aceite: a resposta da máquina preenche o pagamento, sem digitação dupla.
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## UC-TEF-03 · O mesmo clique reenviado não cobra duas vezes `[V0]` `[must]`
- **Persona:** balconista que clicou duas vezes ou perdeu a rede no meio.
- **Aceite:** Dado duas chamadas com a mesma chave de idempotência · Então existe uma só cobrança e as duas respostas têm o mesmo id.
- **Teste:** `tests/Feature/Sells/TefCaixaContratoTest.php` — `UC-TEF-03`.
- **Regressão que defende:** cobrança em dobro no cartão do cliente.
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## UC-TEF-04 · Cartão recusado volta como negada `[V0]` `[must]`
- **Persona:** balconista com cartão recusado.
- **Aceite:** Dado débito de 12,99 · Quando a máquina responde · Então o status é `negada` e a autorização fica vazia.
- **Teste:** `tests/Feature/Sells/TefCaixaContratoTest.php` — `UC-TEF-04`.
- **Regressão que defende:** pagamento marcado como pago sem aprovação do emissor.
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## UC-TEF-05 · Cobrança de outra empresa não aparece `[V0]` `[must]`
- **Persona:** balconista da empresa 98; adversário é a empresa 99.
- **Aceite:** Dado uma cobrança da empresa 99 · Quando o caixa da 98 consulta pelo id · Então recebe 404.
- **Teste:** `tests/Feature/Sells/TefCaixaContratoTest.php` — `UC-TEF-05`.
- **Regressão que defende:** vazamento cross-tenant de cobrança (ADR 0093, Tier 0).
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## UC-TEF-06 · Valor com mais de 2 casas é recusado; centavos batem por dois caminhos `[V0]` `[must]`
- **Persona:** balconista com desconto percentual no total.
- **Aceite:** Dado `204.99605` · Então a validação recusa. E 204,99 / 12,5 / 0,1 / 1.000 / 1.234,05 viram 20.499 / 1.250 / 10 / 100.000 / 123.405 centavos.
- **Teste:** `tests/Feature/Sells/TefCaixaContratoTest.php` — `UC-TEF-06`.
- **Regressão que defende:** regra mestre de valor: float ambíguo inflando o valor (incidente 2026-06-05).
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## UC-TEF-07 · Sem resposta da adquirente a cobrança vira erro visível `[V0]` `[must]`
- **Persona:** balconista com a adquirente fora do ar.
- **Aceite:** Dado o driver sem resposta · Quando o caixa envia · Então a cobrança fica `erro`, nunca pendurada.
- **Teste:** `tests/Feature/Sells/TefCaixaContratoTest.php` — `UC-TEF-07`.
- **Regressão que defende:** cobrança presa em "aguardando" sem saída para o caixa.
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## Venda sem internet no caixa (US-SELL-054)

> **Âncora:** US-SELL-054 (`memory/requisitos/Sells/SPEC.md`). O caixa guarda a venda feita sem rede e reenvia o
> mesmo payload ao voltar a conexão, com uma chave por venda (`offline_uuid`). O servidor grava uma vez só.
> Flag `SELLS_OFFLINE_ENABLED` desligada. Números à mão: 10 em estoque, venda de 2 × 50,00 = 100,00, saldo 8.
> Prova: `tests/Feature/Sells/VendaOfflineContratoTest.php`.

## UC-VOFF-01 · A venda reenviada duas vezes grava uma venda e baixa o estoque uma vez `[V0]` `[must]`
- **Persona:** balconista que vendeu sem internet e viu a conexão voltar.
- **Aceite:** Dado a mesma venda enviada duas vezes com a mesma chave · Então existe uma venda de 100,00, o saldo vai de 10 para 8 e fica 8, e a segunda resposta diz `duplicada` com o mesmo id.
- **Teste:** `tests/Feature/Sells/VendaOfflineContratoTest.php` — `UC-VOFF-01`.
- **Regressão que defende:** US-SELL-054: venda e baixa de estoque em dobro ao reenviar (regra mestre de estoque).
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## UC-VOFF-02 · A chave de uma empresa não acha venda de outra `[V0]` `[must]`
- **Persona:** balconista da empresa 98; adversário é a empresa 99.
- **Aceite:** Dado a chave já usada pela empresa 99 · Quando a 98 envia a mesma chave · Então a 98 grava a própria venda.
- **Teste:** `tests/Feature/Sells/VendaOfflineContratoTest.php` — `UC-VOFF-02`.
- **Regressão que defende:** chave de venda de outra empresa apagando a venda desta (ADR 0093, Tier 0).
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## UC-VOFF-03 · Com a flag desligada a chave é ignorada `[V0]` `[must]`
- **Persona:** empresa sem a venda offline ligada.
- **Aceite:** Dado a flag desligada · Então a venda segue o fluxo de hoje (redirect) e nenhuma chave é gravada.
- **Teste:** `tests/Feature/Sells/VendaOfflineContratoTest.php` — `UC-VOFF-03`.
- **Regressão que defende:** mudança de comportamento do caixa de hoje sem a flag.
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## UC-VOFF-04 · Venda offline recusada volta em JSON e não grava a chave `[V0]` `[must]`
- **Persona:** balconista cuja venda offline o servidor recusou.
- **Aceite:** Dado uma venda que o servidor recusa · Então a resposta é `success: 0` em JSON, nenhuma chave é gravada e o estoque fica 10, para o caixa manter a venda na fila.
- **Teste:** `tests/Feature/Sells/VendaOfflineContratoTest.php` — `UC-VOFF-04`.
- **Regressão que defende:** venda recusada sumindo da fila, ou chave gravada sem venda.
- **Status: ⬜** — aguarda o run da lane `sells-pest` deste PR (CT 100 fora do ar).

## Resgate de pontos de fidelidade (US-SELL-079 · [W] 2026-10-27)

> **Âncora:** US-SELL-079 (`memory/requisitos/Sells/SPEC.md`). Os pontos nativos (`business.enable_rp`) já ganham,
> vencem e aparecem na ficha; o caixa React passa a resgatar. Empresa do teste: ponto vale 0,10, resgate mínimo 10
> pontos, venda mínima 20,00. A tela só mostra o resgate com `SELLS_RESGATE_PONTOS_ENABLED`; a conferência no
> servidor vale sempre.

## UC-SRP-01 · Valor do resgate = pontos × valor do ponto, 2 casas `[V0]` `[must]`
- **Persona:** Operador de caixa, conferindo quanto o cliente economiza.
- **Aceite:** Dado o ponto valendo 0,10, 0,15, 0,3333, 0,005 ou 0,0049 · Quando se resgatam 50, 7, 3, 1 e 1 pontos · Então o resgate vale 5,00, 1,05, 1,00, 0,01 e 0,00, igual na tela e no servidor.
- **Teste:** `tests/Feature/Sells/ResgatePontosContratoTest.php` — `UC-SRP-01` · `tests/js/resgate-pontos-valor.test.ts` (a mesma tabela, na conta da tela).
- **Regressão que defende:** Tela e servidor calculando o resgate de formas diferentes, com o total gravado divergindo do mostrado.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest` e no vitest do `ci.yml`.

## UC-SRP-02 · Resgate válido é gravado com pontos e valor conferidos `[V0]` `[must]`
- **Persona:** Operador de caixa, com o cliente pedindo para usar os pontos.
- **Aceite:** Dado cliente com 100 pontos · Quando a venda pede 50 pontos e 5,00 · Então o servidor confirma 50 e 5,00.
- **Teste:** `tests/Feature/Sells/ResgatePontosContratoTest.php` — `UC-SRP-02`.
- **Regressão que defende:** Resgate legítimo recusado pela conferência nova.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SRP-03 · Mais pontos que o disponível, abaixo do mínimo ou venda pequena são recusados `[V0]` `[must]`
- **Persona:** Operador de caixa diante de um pedido de resgate que não cabe.
- **Aceite:** Dado cliente com 30 pontos, resgate mínimo de 10 e venda mínima de 20,00 · Quando a venda pede 31 pontos, ou 5 pontos, ou 20 pontos numa venda de 19,99 · Então a gravação é recusada com "O cliente pode resgatar até 30 pontos nesta venda.", "O resgate mínimo é de 10 pontos." e "A venda não atinge o valor mínimo para resgatar pontos."
- **Teste:** `tests/Feature/Sells/ResgatePontosContratoTest.php` — `UC-SRP-03`.
- **Regressão que defende:** Resgatar mais pontos do que o cliente tem (antes só o JavaScript da Blade barrava).
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SRP-04 · Valor que não bate com os pontos é recusado `[V0]` `[must]`
- **Persona:** Quem envia a venda direto ao servidor (tela desatualizada ou requisição feita à mão).
- **Aceite:** Dado cliente com 100 pontos e ponto a 0,10 · Quando a venda pede 50 pontos com valor 50,00 · Então é recusada com a mensagem de que o resgate de 50 pontos vale 5,00 (em reais). Com valor 5,01 (1 centavo) passa e grava 5,00.
- **Teste:** `tests/Feature/Sells/ResgatePontosContratoTest.php` — `UC-SRP-04`.
- **Regressão que defende:** Venda gravada com desconto de pontos maior que o valor dos pontos.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SRP-05 · Cliente padrão, cliente de outra empresa e empresa sem pontos não resgatam `[V0]` `[must]`
- **Persona:** Operador de caixa vendendo para o Cliente padrão ou de outra empresa.
- **Aceite:** Dado o Cliente padrão, ou um cliente da empresa 99, ou a empresa com os pontos desligados · Quando a venda da empresa 98 pede resgate · Então é recusada com "Escolha um cliente cadastrado para resgatar pontos." ou "Os pontos de fidelidade não estão ligados nesta empresa."
- **Teste:** `tests/Feature/Sells/ResgatePontosContratoTest.php` — `UC-SRP-05`.
- **Regressão que defende:** Pontos de um cliente usados em venda de outro cliente ou de outra empresa (Tier 0).
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SRP-06 · A tela só mostra o resgate com a flag ligada e a empresa com pontos `[should]`
- **Persona:** Dono da empresa, que liga ou não o resgate no caixa.
- **Aceite:** Dado a flag `SELLS_RESGATE_PONTOS_ENABLED` desligada, ou a empresa com `enable_rp = 0` · Quando a tela de venda abre · Então não recebe configuração de resgate e o bloco não aparece; com as duas ligadas recebe nome, valor do ponto, venda mínima e resgate mínimo.
- **Teste:** `tests/Feature/Sells/ResgatePontosContratoTest.php` — `UC-SRP-06`.
- **Regressão que defende:** Bloco de resgate aparecendo na ROTA LIVRE sem a flag ligada.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## Bonificação (P-154)

## UC-SBON-01 · Venda marcada como bonificação é gravada como bonificação, sem mudar valor nem estoque `[V0]` `[E0]` `[must]`
- **Persona:** vendedor do Sabor Brasil que entrega mercadoria de bonificação a um supermercado.
- **Como usa:** monta a venda com os itens, marca **Bonificação** (ao lado de "Assinatura recorrente") e finaliza. A marca não aparece na venda de reparo: reparo é outro tipo.
- **Aceite:** Dado a venda de 2 un a 50,00 com 10 em estoque · Quando marco Bonificação e salvo · Então o envio carrega `sub_type=bonificacao`, a venda grava `transactions.sub_type='bonificacao'` com total 100,00 e o estoque fica 8 — os mesmos `final_total`, `total_before_tax`, `tax_amount`, `discount_amount`, linhas e baixa de uma venda comum com os mesmos itens. **E** um `sub_type` fora de `repair`/`bonificacao` é gravado como venda comum.
- **Âncora de contrato:** pedido P-154 (backlog abaixo) · Delphi `VENDA_TIPO BONIFICACAO` · **REGRA MESTRE valor/estoque** ([proibicoes.md](../../../../memory/proibicoes.md)) — dupla prova no teste (conta à mão + venda comum gravada pelo mesmo `store()`).
- **Teste:** `tests/Feature/Sells/SellsBonificacaoContratoTest.php` (POST `/pos` real, tenant 98, lane `PHP / Pest (Sells · MySQL)`) — `UC-SBON-01 …` + `tests/js/sells-subtipo-venda.test.ts` (o que o envio carrega).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.
- **Fora deste UC (outras partes do P-154):** a nota com CFOP 5910/6910 (NF-e) e não nascer título a receber (Financeiro).

---

## Duplicar a venda guardando a origem (P-035)

## UC-SDUP-01 · Duplicar cria um rascunho novo que guarda a venda de origem `[must]`
- **Persona:** vendedor que repete o pedido de um cliente (recompra).
- **Como usa:** na lista, menu ⋮ → **Duplicar**; abre o rascunho novo para editar.
- **Aceite:** Dado a V-150 · Quando duplico · Então nasce um rascunho da mesma empresa, sem pagamento, com número novo, que guarda a V-150 como origem.
- **Âncora de contrato:** pedido P-035 (backlog abaixo) · `SellController::duplicateSell`.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-01 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SDUP-02 · A cópia leva os mesmos itens e preços e não mexe no estoque `[V0]` `[must]`
- **Persona:** vendedor — o pedido repetido sai como estava.
- **Como usa:** abre o rascunho duplicado e confere os itens antes de finalizar.
- **Aceite:** Dado a origem com 3 un a 20,00 (60,00), cliente sem tabela de preço, e 10 un em estoque · Quando duplico · Então a cópia tem 3 un a 20,00 e total 60,00, linha igual à da origem, e o estoque continua 10.
- **Âncora de contrato:** **REGRA MESTRE valor/estoque** ([proibicoes.md](../../../../memory/proibicoes.md)) — dupla prova no teste (conta à mão + linhas da cópia contra as da origem). Vale para cliente sem tabela de preço; com tabela, a D-05 manda usar a tabela de hoje (UC-SDUP-08).
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-02 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SDUP-03 · A cópia nasce fora do pipeline FSM `[must]`
- **Persona:** quem acompanha a venda pelo pipeline.
- **Como usa:** não usa: a cópia não aparece numa etapa que não percorreu.
- **Aceite:** Dado a origem numa etapa do pipeline · Quando duplico · Então a cópia não tem processo nem etapa e a origem continua na etapa dela.
- **Âncora de contrato:** [ADR 0143](../../../../memory/decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md) — etapa só muda pelo `ExecuteStageActionService`; antes a cópia herdava a etapa da origem sem histórico.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-03 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## A condição do cliente preenche a venda (P-026)

## UC-SCOND-01 · A busca de cliente traz o sinal e o prazo do cliente
- **Persona:** vendedor que atende cliente fixo com condição própria.
- **Como usa:** escolhe o cliente; o prazo e o sinal da venda já vêm preenchidos (em "Mais opções").
- **Aceite:** Dado o cliente com sinal de 50% e prazo de 28 dias · Quando a busca de cliente da venda o devolve · Então vêm o sinal 50 e o prazo 28; cliente sem condição vem sem sinal (segue a empresa).
- **Âncora de contrato:** pedido P-026 · condição do cliente do P-025 (`Cliente/Index.casos.md`, UC-CIDX-09..11) · `ContactController::getCustomers`.
- **Teste:** `tests/Feature/Sells/SellsCondicaoClienteContratoTest.php` (lane `PHP / Pest (Sells · MySQL)`) — `UC-SCOND-01 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCOND-02 · O vendedor troca o sinal na venda, e ele vale para as OS dela `[V0]` `[must]`
- **Persona:** vendedor que negocia um sinal diferente para este pedido.
- **Aceite:** Dado a empresa com 30% e o cliente com 50% · Quando a venda é gravada com 40% · Então a venda guarda 40% e as OS dela exigem 40,00 de 100,00; gravada sem sinal, vale o do cliente (50%); gravada com 0, não exige sinal. O total da venda é o mesmo nos três casos.
- **Âncora de contrato:** pedido P-026 · `SinalDaOrdem::minimo` (venda > cliente > empresa) · **REGRA MESTRE valor** — dupla prova no teste (100,00 à mão e igual à venda sem sinal; 40,00 à mão e pelo MySQL).
- **Teste:** `tests/Feature/Sells/SellsCondicaoClienteContratoTest.php` — `UC-SCOND-02 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SCOND-03 · Sinal acima de 100% é recusado
- **Aceite:** Dado uma venda com sinal de 101% · Quando é enviada · Então volta com erro no campo do sinal e nenhuma venda é gravada.
- **Âncora de contrato:** pedido P-026 · `SellPosController@store`.
- **Teste:** `tests/Feature/Sells/SellsCondicaoClienteContratoTest.php` — `UC-SCOND-03 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.


---

## UC-SDUP-08 · Cliente com tabela: a cópia sai com o preço da tabela de hoje `[V0]` `[must]`
- **Persona:** vendedor que repete o pedido de um cliente que compra pela tabela.
- **Como usa:** duplica; o rascunho já vem com o preço de hoje da tabela do cliente.
- **Aceite:** Dado a origem com 3 un a 20,00 (60,00) e o cliente com tabela própria que hoje cobra 25,00 · Quando duplico · Então a cópia tem 3 un a 25,00 e total 75,00, guarda a tabela, e a origem segue 60,00; o estoque não mexe.
- **Âncora de contrato:** decisão D-05 (2026-11-04) · tabela do cliente como na busca da venda (P-087) · **REGRA MESTRE valor** — dupla prova no teste (75,00 à mão e soma das linhas = total gravado).
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-08 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SDUP-09 · Item sem preço na tabela fica com o preço da origem `[V0]`
- **Aceite:** Dado a origem com 3 un a 20,00 (na tabela a 25,00) e 2 un a 10,00 (fora da tabela), total 80,00 · Quando duplico · Então a cópia tem 3 × 25,00 + 2 × 10,00 = 95,00.
- **Âncora de contrato:** decisão D-05 · **REGRA MESTRE valor**.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` — `UC-SDUP-09 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SDUP-10 · O desconto da linha e o frete do pedido ficam como estavam `[V0]`
- **Aceite:** Dado a origem com 3 un a 20,00 com 10% de desconto (54,00) e frete 5,00 (59,00), e a tabela a 30,00 · Quando duplico · Então a linha vai a 30,00 com os mesmos 10% (27,00), base 81,00 e total 86,00.
- **Âncora de contrato:** decisão D-05 · conta da linha igual à da venda (`TransactionUtil`, desconto fixo ou %) · **REGRA MESTRE valor**.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` — `UC-SDUP-10 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SDUP-11 · Tabela de outra empresa gravada no cliente não reprecifica `[T0]`
- **Aceite:** Dado o cliente apontando para uma tabela de outra empresa · Quando duplico · Então a cópia fica com o preço da origem (60,00).
- **Âncora de contrato:** [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) · decisão D-05.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` — `UC-SDUP-11 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SDUP-13 · Repetir a venda leva a medida e a arte de cada item `[must]`
- **Persona:** vendedor da gráfica que repete o pedido de um cliente.
- **Aceite:** Dado uma venda cujo item tem altura, largura, peças, tipo de impressão, acabamento, arquivo de arte e observação de produção · Quando duplico · Então o item da cópia tem os mesmos dados; prazo, prioridade, posto e responsável ficam vazios, porque são do pedido antigo. Valor e estoque não mudam (UC-SDUP-02).
- **Âncora de contrato:** defeito achado na lista de casos da gráfica (2026-12-24): a cópia chegava à produção sem medida nem arte · `App\Services\Sells\ProducaoNaCopiaDaVenda`.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-13 …`.
- **Status: 🧪** — contrato nasce neste PR; veredito pendente da lane.

---

## Venda aberta com cliente e produto do link (US-SELL-080 · Fisio "Renovar pacote")

> **Âncora:** US-SELL-080 (`memory/requisitos/Sells/SPEC.md`) · lacuna 4 do núcleo em
> `memory/requisitos/Fisio/SPEC.md` (US-FISIO-022). `/sells/create` e `/pos/create` aceitam
> `?contact_id=&product_id=&variation_id=&qty=&origem=`; o servidor resolve tudo no business da sessão
> (`App\Services\Sells\VendaPreenchida`) e entrega a prop `prefill`.

## UC-SPRE-01 · Sem parâmetros, a tela de venda é a de sempre `[must]`
- **Persona:** Operador de caixa abrindo a venda pelo menu.
- **Aceite:** Dado a venda aberta sem nenhum dos parâmetros · Quando a tela carrega · Então `prefill` vem nulo, o carrinho vazio, o cliente padrão e o rascunho funciona como antes.
- **Teste:** `tests/Feature/Sells/VendaPreenchidaContratoTest.php` — `UC-SPRE-01` · `tests/Unit/Sells/VendaPreenchidaRegrasTest.php` — `UC-SPRE-01` · `tests/js/sells-venda-preenchida.test.ts` — `UC-SPRE-01`.
- **Regressão que defende:** A porta nova mudando a venda comum.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest` e no vitest do `ci.yml`.

## UC-SPRE-02 · Cliente e produto da própria empresa chegam preenchidos `[V0]` `[must]`
- **Persona:** Fisioterapeuta clicando "Renovar pacote" na ficha do paciente.
- **Aceite:** Dado um cliente e um produto vendável no local da venda · Quando a venda abre com `contact_id`, `product_id`, `qty=3` e `origem=fisio_pacote:12` · Então o cliente vem escolhido (com prazo, endereço e grupo de preço dele), o carrinho tem 1 linha com quantidade 3 e a origem vai junto no envio.
- **Teste:** `tests/Feature/Sells/VendaPreenchidaContratoTest.php` — `UC-SPRE-02` · `tests/Unit/Sells/VendaPreenchidaRegrasTest.php` — `UC-SPRE-02` · `tests/js/sells-venda-preenchida.test.ts` — `UC-SPRE-02`.
- **Regressão que defende:** O "Renovar pacote" abrindo a venda vazia.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SPRE-03 · O preço da linha é o mesmo da busca manual `[V0]` `[must]`
- **Persona:** Operador conferindo o valor antes de finalizar.
- **Aceite:** Dado o produto a 123,45 e o grupo de preço a 99,90 (fixo) · Quando a venda abre pelo link sem grupo e com grupo · Então a linha vale 123,45 e 99,90, os mesmos números gravados em `variations` e `variation_group_prices`. O link não traz preço: quem decide é o servidor.
- **Teste:** `tests/Feature/Sells/VendaPreenchidaContratoTest.php` — `UC-SPRE-03`.
- **Regressão que defende:** Preço do link divergindo do preço do produto adicionado à mão.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SPRE-04 · Cliente e produto de outra empresa são ignorados `[T0]` `[must]`
- **Persona:** Alguém trocando os ids da URL.
- **Aceite:** Dado um cliente e um produto do business 2 · Quando a venda do business 1 abre com os ids deles · Então nada deles chega à tela (nem o nome), e o aviso é o mesmo de "não encontrado".
- **Teste:** `tests/Feature/Sells/VendaPreenchidaContratoTest.php` — `UC-SPRE-04`.
- **Regressão que defende:** Vazamento de cadastro entre empresas pela URL.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SPRE-05 · Produto inexistente, fora do local ou id malformado é ignorado `[must]`
- **Persona:** Link antigo, de produto apagado ou de outro local.
- **Aceite:** Dado `product_id` inexistente, `abc`, `-1`, `0` ou `1 OR 1=1` · Quando a venda abre · Então o carrinho fica vazio e aparece "O produto indicado no link não foi encontrado ou não está disponível neste local. Adicione o produto."
- **Teste:** `tests/Feature/Sells/VendaPreenchidaContratoTest.php` — `UC-SPRE-05` · `tests/Unit/Sells/VendaPreenchidaRegrasTest.php` — `UC-SPRE-05`.
- **Regressão que defende:** Tela quebrando (500) ou linha fantasma com link ruim.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SPRE-06 · A origem da venda fica gravada `[must]`
- **Persona:** O módulo Fisio, procurando a venda do pacote para ligar.
- **Aceite:** Dado `origem=fisio_pacote:12` · Quando a venda é gravada · Então `transactions.origem` = `fisio_pacote:12`, só na venda da própria empresa. Origem fora do formato `<modulo>:<id>` não grava nada.
- **Teste:** `tests/Feature/Sells/VendaPreenchidaContratoTest.php` — `UC-SPRE-06` · `tests/Unit/Sells/VendaPreenchidaRegrasTest.php` — `UC-SPRE-06` · `tests/js/sells-venda-preenchida.test.ts` — `UC-SPRE-06`.
- **Regressão que defende:** O Fisio sem como achar a venda do pacote renovado.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SPRE-07 · A venda só aceita cadastro da própria empresa `[T0]` `[V0]` `[E0]` `[must]`
- **Persona:** qualquer empresa do sistema.
- **Aceite:** Dado um usuário da empresa 99 · Quando grava ou edita uma venda com o cliente, o local, o produto, a variação, o componente de kit, o modificador, o comissionado, a tabela de preço ou o imposto da empresa 98 · Então é recusado (422; na tela, volta com o aviso), sem dizer de quem é o registro, nada é gravado e o estoque da 98 não muda · Dado a empresa 98 com os próprios cadastros · Então rascunho, orçamento, venda a prazo e edição gravam como antes, inclusive a venda antiga de cliente ou produto apagado.
- **Teste:** `tests/Feature/Domain/Sells/VendaSoDaPropriaEmpresaContratoTest.php` — `UC-SPRE-07` · `e2e/usabilidade-tarefas/tarefas2-vendas.spec.ts` (QA T23).
- **Regressão que defende:** Uma empresa gravar venda com o cliente e o produto de outra (medido em 2026-12-21).
- **Status: 🧪**

## UC-SADI-01 · Escolher "Adiantamento" já traz o crédito do cliente `[V0]` `[must]`
- **Persona:** Larissa (ROTA LIVRE), vendendo para um cliente que tem vale-troca.
- **Aceite:** Dado um cliente com 60,00 de crédito (saldo de Adiantamento) · Quando escolho a forma "Adiantamento" num pagamento de uma venda de 100,00 · Então o valor vem 60,00 e faltam 40,00 em outra forma · Dado uma venda de 45,50 · Então vem 45,50 e sobram 14,50 de crédito · Dado 70,00 já pagos em outra forma · Então vem 30,00 · Dado o cliente padrão (sem crédito) · Então o valor não muda. Conta em centavos, 2 casas. O valor pode ser alterado; o servidor recusa o que passar do saldo. A busca de cliente mostra esse saldo como "de crédito", não como dívida. (ROTA LIVRE 2026-12-04; parte do backlog P-011.)
- **Teste:** `tests/js/sells-adiantamento-sugerido.test.ts` — `UC-SADI-01`.
- **Regressão que defende:** A loja digitando o crédito à mão, ou lendo o vale-troca como dívida.
- **Status: ⬜** — não verificado: aguarda o primeiro run no CI.

## UC-SADI-02 · Escolher o cliente já abate o crédito dele, e dá para recusar `[V0]` `[must]`
- **Persona:** Larissa (ROTA LIVRE), vendendo para um cliente que tem vale-troca.
- **Aceite:** Dado um cliente com 60,00 de crédito · Quando escolho o cliente numa venda de 100,00 · Então aparece "Crédito do cliente abatido: 60,00", o total pago já conta 60,00 e faltam 40,00 · Quando a venda cai para 30,00 · Então o abatido vira 30,00 · Quando clico "Não usar o crédito" · Então nada é abatido e o crédito fica intacto, e "Usar o crédito" volta a abater · Quando troco de cliente · Então vale o crédito do novo cliente · Dado o cliente padrão · Então nada aparece · Dado a venda aberta pelo link com o cliente (`?contact_id=`) · Então o crédito dele também é abatido. Ao salvar, o abatido vai ao servidor como um pagamento "Adiantamento" na frente dos outros; o servidor recusa se passar do saldo. Conta em centavos, 2 casas. (P-011; decisão [W] verificada em 2026-10-23: o abatimento é automático, recusar é a exceção.)
- **Teste:** `tests/js/sells-adiantamento-sugerido.test.ts` — `UC-SADI-02` · `tests/Feature/Sells/VendaPreenchidaContratoTest.php` — `UC-SADI-02` (venda aberta pelo link `?contact_id=` traz o crédito) · `e2e/usabilidade-tarefas/tarefas2-vendas.spec.ts` (T24: a venda da troca abate o vale).
- **Regressão que defende:** O vendedor esquecendo de usar o crédito do cliente, ou o crédito passando do total da venda.
- **Status: ⬜** — não verificado: aguarda o primeiro run no CI.

## UC-SADI-03 · O servidor confere a soma das linhas "Adiantamento" contra o saldo `[V0]` `[must]`
- **Persona:** Larissa (ROTA LIVRE), com o crédito abatido sozinho e mais uma linha "Adiantamento" lançada à mão.
- **Aceite:** Dado um cliente com 60,00 de saldo · Quando a venda grava duas linhas "Adiantamento" de 40,00 e 20,00 · Então as duas são gravadas · Quando grava 40,00 e 40,00 · Então a venda é recusada por saldo insuficiente e nenhuma linha é gravada · Dado saldo 0,30 · Então 0,10 + 0,20 é aceito (conta em centavos). Antes cada linha era conferida sozinha e 40,00 + 40,00 passava.
- **Teste:** `tests/Feature/Sells/AdiantamentoSomaContratoTest.php` — `UC-SADI-03`.
- **Regressão que defende:** O cliente usando mais crédito do que tem, com o saldo ficando negativo.
- **Status: ⬜** — não verificado: aguarda o primeiro run na lane `sells-pest`.

## UC-SCLI-01 · Cadastrar o cliente sem sair da venda `[must]`
- **Persona:** Larissa (ROTA LIVRE), com um cliente novo no balcão.
- **Aceite:** Dado um nome que a busca não acha · Quando clico "Cadastrar «nome»" · Então o painel abre com o nome já escrito · Quando clico "Cadastrar e usar" ou aperto Enter · Então o cliente é gravado uma vez e fica escolhido na venda, com os itens intactos · Dado um e-mail inválido · Então o aviso aparece no campo e nada é gravado · Dado que o servidor não conseguiu gravar (`success: false`) · Então a mensagem dele aparece no painel, que continua aberto.
- **Teste:** `tests/js/sells-cadastrar-cliente-na-venda.test.tsx` — `UC-SCLI-01` · `e2e/usabilidade-tarefas/tarefas2-vendas.spec.ts` (T23 e QA T23).
- **Regressão que defende:** O painel dizer "Cadastro feito" quando nada foi gravado, e o Enter não fazer nada.
- **Status: 🧪**

## UC-SCLI-02 · Quem não pode cadastrar cliente não vê "Cadastrar" na busca `[must]`
- **Persona:** vendedor sem permissão de cadastro.
- **Aceite:** Dado um usuário sem `customer.create` nem `customer.view_own` em `/sells/create` · Quando busca um nome que não existe · Então vê "Nenhum cliente encontrado" sem "Cadastrar", e o POST em `/contacts` responde 403 · No balcão (`/pos/create`), que ainda não informa a permissão · Então a opção segue aparecendo e o servidor recusa.
- **Teste:** `tests/js/sells-cadastrar-cliente-na-venda.test.tsx` — `UC-SCLI-02` · `tests/Feature/Sells/VendaPreenchidaContratoTest.php` — `UC-SCLI-02`.
- **Regressão que defende:** O vendedor preencher o cadastro inteiro para só então ser recusado.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão. Itens abaixo SEM token de UC de
> propósito até existir teste real — visíveis, não esquecidos, sem virar dívida no baseline.

- **[BACKLOG] Venda paga no ato (dinheiro/PIX) fecha sem saldo devedor** — caminho feliz com pagamento integral; exige modelar o bloco de pagamentos no harness.
- **[BACKLOG] Bloqueio por limite de crédito** — backend devolve `errors.venda` e o carrinho fica intacto (toast 8s) — exige fixture de limite no seed.

**Casos pedidos em 2026-10-23 — limite de crédito, saldo a favor e pedido de compra do cliente**

- **[BACKLOG] Venda acima do limite de crédito avisa ou bloqueia, conforme a empresa (US-CRM-081)**
  `[V0]` — detalha o item acima. Aceite: Dado um cliente com limite de 2.000,00 e 1.500,00 em aberto,
  Quando salvo uma venda a prazo de 800,00, Então com a empresa em "avisar" a venda salva e mostra
  "passa 300,00 do limite"; em "bloquear" a venda não salva, o carrinho fica como estava e a mensagem
  diz quanto passou. O que conta é o valor que fica em aberto: a parte paga no ato não usa limite, e a
  venda com 100% de adiantamento passa mesmo com o limite estourado, como no Omie. Hoje
  o sistema calcula (`TransactionUtil::isCustomerCreditLimitExeeded()`) e só avisa. Mexe em valor:
  Regra Mestre.
  - Pedido: P-010
  - Âncora: US-CRM-081
  - Fazer: Escolha por empresa (avisar ou bloquear); checar ao salvar; mensagem com o valor.
  - Hoje: part | Em parte | O sistema calcula o limite e só avisa
  - Comunicação visual: part | Cliente empresa | venda a prazo
  - Clientes: Madereira Spilere
  - Etiquetas: valor, part, cv
- **[BACKLOG] Usar o saldo a favor do cliente na venda** `[V0]` — Aceite: Dado um cliente com 120,00 a
  favor e uma venda de 500,00, Quando escolho o cliente, Então a venda já abate os 120,00 (entra um
  pagamento "Adiantamento" de 120,00, ficam 380,00 a receber e o saldo do cliente vai a 0,00), e o
  vendedor pode recusar o abatimento, voltando o saldo como estava. Nunca usa mais que o saldo nem mais
  que o total da venda (o Adiantamento já trava no saldo hoje). Mexe em valor: Regra Mestre. Fonte:
  protótipo do [W] `cliente-drawer760.jsx` ("créditos a favor, abatidos na próxima venda; o vendedor
  pode recusar"); US-VEST-021. Verificado contra as regras do [W] em 2026-10-23: o abatimento é automático, e recusar é a exceção.
  - Pedido: P-011
  - Âncora: Protótipo do drawer do cliente · US-VEST-021
  - Fazer: Abater o saldo ao escolher o cliente, com o botão de recusar; nunca passar do saldo nem do total.
  - Hoje: yes | Feito em 2026-12-04 na venda nova (Sells/Create): UC-SADI-02, abatimento automático com "Não usar o crédito". A Venda V3 ainda não
  - Comunicação visual: gray | Pouco | veio do vestuário
  - Clientes: NewPrint
  - Etiquetas: valor, part
- **[BACKLOG] Número do pedido de compra do cliente** — o cliente empresa manda o próprio número de
  pedido e quer vê-lo na nota. Aceite: Dado um cliente que enviou o pedido "4500012345", Quando
  preencho "Pedido do cliente" na venda, Então o número fica gravado na venda, sai em cada OS da venda
  e vai para a NF-e e a NFS-e no campo `xPed` (o número do item do pedido em `nItemPed`, quando houver).
  Campo opcional; venda sem ele segue como hoje. Fonte: layout da NF-e (grupo do produto) e o schema
  da NFS-e nacional no módulo NfeBrasil (`xPed`).
  - Pedido: P-012
  - Âncora: NF-e e NFS-e (`xPed`, `nItemPed`)
  - Fazer: Campo novo na venda; copiar para a OS; preencher o campo da nota na emissão.
  - Hoje: miss | Não tem | 
  - Comunicação visual: part | Cliente empresa | redes e construtoras
  - Clientes: Zoom, Techpress
  - Etiquetas: miss, cv
- **[BACKLOG] Venda de serviço para cliente que retém ISS (UC-FLX-30)** `[V0]` — Aceite: Dado um
  cliente marcado no cadastro como tomador que retém ISS e uma venda com instalação de 660,00 (ISS de
  5%), Quando monto a venda, Então o resumo mostra "ISS retido previsto 33,00 · cliente paga" o total
  menos 33,00, avisando que o valor exato sai na NFS-e; o total da venda não muda. Mexe em valor: Regra
  Mestre. Fonte: US-FIN-072 (a retenção vira baixa quando a NFS-e é autorizada).
  - Pedido: P-013
  - Âncora: `UC-FLX-30` · US-FIN-072
  - Fazer: Marca "retém ISS" no cadastro do cliente; prever o retido pela alíquota do serviço; só aviso.
  - Hoje: miss | Não tem | 
  - Comunicação visual: ok | Sim | NFS-e com retenção
  - Clientes: Techpress
  - Etiquetas: valor, miss, cv
- **[BACKLOG] Quem recebe comissão: vendedor, representante, agência ou ninguém** `[V0]` — Aceite:
  Dado a venda, Quando escolho quem recebe comissão (o vendedor, um representante ou uma agência) ou
  deixo "Sem comissionado", Então a venda grava a escolha; sem comissionado, nenhuma comissão nasce no
  faturamento; com comissionado, a comissão nasce pela regra dele (UC-FLX-05). Comissionado de outra
  empresa nunca aparece na lista. Fonte: Comissionados (`sales_commission_agents`, representante
  externo).
  - Pedido: P-014
  - Âncora: `UC-FLX-05` · Comissionados
  - Fazer: Opção "Sem comissionado"; lista só da empresa; comissão pela regra de cada comissionado.
  - Hoje: part | Em parte | O cadastro de comissionados existe
  - Comunicação visual: ok | Sim | agência comum em CV
  - Clientes: Techpress
  - Etiquetas: part, cv, decisao
- **[BACKLOG] Crédito disponível ao escolher o cliente** `[V0]` — Aceite: Dado um cliente com limite
  de 2.000,00 e 1.500,00 em aberto, Quando escolho o cliente na venda, Então o resumo mostra
  "Disponível 500,00" antes de salvar; cliente sem limite não mostra nada. Fonte: DecoNetwork (crédito
  restante no orçamento e no pedido); US-CRM-081.
  - Pedido: P-027
  - Âncora: US-CRM-081 · DecoNetwork
  - Fazer: Mostrar o disponível no resumo da venda, com o mesmo cálculo do caso 16.
  - Hoje: part | Em parte | O cálculo do limite existe e só avisa ao salvar
  - Comunicação visual: part | Cliente empresa | venda a prazo
  - Clientes: Madereira Spilere
  - Etiquetas: valor, part, cv
- **[BACKLOG] A condição do cliente preenche a venda** `[V0]` — Aceite: Dado o cliente com condição
  própria de sinal de 50% e prazo de 28 dias, Quando faço uma venda para ele, Então a venda vem com
  esse sinal e esse prazo, e o vendedor pode trocar; cliente sem condição usa a da empresa. Fonte:
  DecoNetwork (condições por cliente); o caso irmão está em `Cliente/Index.casos.md`.
  - Pedido: P-026
  - Âncora: `UC-FLX-28` · DecoNetwork
  - Fazer: Ler a condição do cliente ao escolhê-lo; permitir trocar na venda.
  - Hoje: part | Em parte | A busca de cliente traz sinal e prazo, a tela preenche os dois e o vendedor pode trocar; o sinal gravado na venda vale para as OS dela (UC-SCOND-01..03, 2026-10-29). Falta conferir no runtime
  - Comunicação visual: ok | Sim | cliente fixo com sinal diferente
  - Clientes: NewPrint, Sabor Brasil, ArtLaser
  - Etiquetas: valor, part, cv
- **[BACKLOG] Cobrar o sinal por link** `[V0]` — Aceite: Dado o sinal mínimo de 30% e uma venda
  aprovada de 1.000,00, Quando gero a cobrança do sinal, Então sai uma cobrança de 300,00 (Pix ou
  boleto) com link para o cliente, e o vendedor pode trocar o valor; paga, o retorno do banco lança o
  pagamento na venda e libera a OS (UC-PCLIB-08). Mexe em valor: Regra Mestre. Fonte: Printavo
  (pedido de pagamento com o valor escolhido); UC-FLX-28.
  - Pedido: P-028
  - Âncora: `UC-FLX-28` · `UC-PCLIB-08` · Printavo
  - Fazer: Gerar a cobrança do sinal pelo valor exigido, com o valor editável pelo vendedor.
  - Hoje: part | Em parte | O retorno do banco já libera a OS
  - Comunicação visual: ok | Sim | cobrar o sinal antes de produzir
  - Clientes: Ecopias, Fixar
  - Etiquetas: valor, part, cv
- **[BACKLOG] Duplicar abre a venda nova com a origem** — Aceite: Quando duplico a V-150, Então abre um
  rascunho com o mesmo cliente e os mesmos itens, sem pagamento, sem nota e com número novo, e o topo
  mostra "Duplicada de V-150"; a origem fica gravada na venda nova. Hoje a cópia não guarda a origem
  (`SellController::duplicateSell`, medido em 23/10/2026). Em aberto para o [W]: a cópia mantém os
  preços da origem ou recalcula pela tabela de hoje.
  - Pedido: P-035
  - Âncora: `SellController::duplicateSell`
  - Fazer: Guardar a origem ao duplicar; decidir se os preços vêm da origem ou da tabela de hoje.
  - Hoje: ok | Sim | A cópia guarda a origem (UC-SDUP-01..03) e o topo do rascunho mostra "Duplicada de" (UC-SDUP-07, `Edit.casos.md`, 2026-10-29); e, pela D-05 (2026-11-04), sai com o preço da tabela de hoje do cliente (UC-SDUP-08..11) e lista os itens que mudaram (UC-SDUP-12)
  - Comunicação visual: ok | Sim | recompra do mesmo serviço
  - Clientes: Zoom, Techpress, Sabor Brasil, Display Paraná, Estilo
  - Etiquetas: part, cv, decisao
- **[BACKLOG] Venda para entrega futura** `[V0]` `[E0]` — Aceite: Dado uma venda marcada "entrega
  futura" de 1.000 folhetos, Quando faturo, Então sai a nota de simples faturamento com o valor total
  e o estoque não baixa; a cada entrega sai uma nota de remessa com a quantidade entregue, ligada à de
  faturamento, e só então o estoque baixa; nunca se entrega mais que o faturado. CFOP de exemplo:
  5.922 no faturamento, 5.116 (produção própria) ou 5.117 (revenda) na remessa; o CFOP e o destaque
  do ICMS ficam com o contador. Mexe em valor e estoque: Regra Mestre. Fonte: UC-TRB-24 do protótipo
  fiscal (falta).
  - Pedido: P-036
  - Âncora: `UC-TRB-24` · CFOP de exemplo 5.922 e 5.116/5.117
  - Fazer: Marca "entrega futura" na venda; notas de faturamento e de remessa; estoque só na remessa; o contador decide o CFOP.
  - Hoje: miss | Não tem | 
  - Comunicação visual: ok | Sim | entrega em lotes
  - Clientes: Mil Letras
  - Etiquetas: valor, miss, cv
- **[BACKLOG] Item com imposto faltando avisa ao montar a venda** — Aceite: Dado um produto sem NCM
  ou com a natureza fiscal "a decidir pelo contador", Quando o adiciono à venda, Então a linha mostra o
  que falta para a nota sair, sem impedir salvar a venda. Quem pode editar produto ganha na linha um
  "Informar NCM", que grava no produto; quem não pode vê só o aviso. Fonte: CU-PROD-18 (aviso no
  cadastro do produto) e UC-TRB-16 do protótipo fiscal ("pronto pra emitir"). Pedido da PraMoto
  (2026-10-27): os produtos comprados sem nota entram sem NCM.
  - Pedido: P-047
  - Âncora: `CU-PROD-18` · `UC-TRB-16`
  - Fazer: Levar à venda o aviso que hoje existe só no cadastro do produto, com um "Informar NCM" que grava no produto para quem pode editar produto.
  - Hoje: part | Em parte | O aviso existe só no cadastro do produto
  - Comunicação visual: ok | Sim | mercadoria × serviço em cada item
  - Clientes: PraMoto, Estilo
  - Etiquetas: part, cv
- **[BACKLOG] Cliente sem dados para a nota avisa ao ser escolhido** — Aceite: Dado um cliente sem
  CPF ou CNPJ, sem endereço com município ou sem a indicação de contribuinte do ICMS, Quando o escolho
  numa venda, Então o resumo mostra "Faltam dados para a nota" e quais, com link para completar o
  cadastro, sem impedir salvar a venda. Fonte: grupo do destinatário da NF-e.
  - Pedido: P-048
  - Âncora: Grupo do destinatário da nf-e
  - Fazer: Aviso no resumo da venda ao escolher o cliente.
  - Hoje: miss | Não tem | 
  - Comunicação visual: part | Cliente empresa | nota para empresa
  - Clientes: Techpress, PraMoto
  - Etiquetas: miss, cv
- **[BACKLOG] Instrução de execução no item da venda** (pedido de 2026-10-23) — Aceite: Dado uma
  venda com o item "Fachada em ACM 3 x 1 m", Quando escrevo no item "instalar no 2º andar, cliente
  libera o acesso às 8h", Então a instrução fica gravada no item, sai na ficha da OS e aparece para
  quem executa na produção. Item sem instrução não mostra nada. Hoje o Blade grava a nota do item
  (`sell_line_note`); a venda React não tem o campo. A produção mostra a instrução
  (Producao/Apontamento/Index.casos.md, mesmo pedido).
  - Pedido: P-057
  - Âncora: Nota do item do Blade (`sell_line_note`) · `Sells/Create.casos.md`
  - Fazer: Campo de instrução em cada item da venda, levado à OS e à ficha impressa.
  - Hoje: part | Em parte | O Blade grava a nota do item; a venda nova não tem o campo
  - Comunicação visual: ok | Sim | instalação e acabamento
  - Clientes: Extreme, Zoom, Max Comunicação
  - Etiquetas: part, cv
- **[BACKLOG] Venda condicional** (pedido de 2026-10-23) `[V0]` `[E0]` — Aceite: Dado uma venda
  marcada "condicional" com 5 peças, Quando o cliente leva as peças, Então elas saem do estoque
  disponível, a venda fica "Condicional em aberto" e não gera conta a receber nem nota de venda; Quando
  o cliente devolve 3 peças e fica com 2, Então as 3 voltam ao estoque e a venda vira venda normal das 2
  peças, com valor e conta a receber só delas. Mexe em valor e estoque: Regra Mestre. A nota de
  remessa, se houver, é decisão do contador.
  - Pedido: P-059
  - Âncora: `Sells/Create.casos.md`
  - Fazer: Tipo "Condicional" na venda, com retorno das peças e conversão no que ficou. A nota de remessa, se houver, o contador decide.
  - Hoje: miss | Não tem | Não há venda condicional
  - Comunicação visual: gray | Pouco | é do vestuário
  - Clientes: Rota Livre
  - Etiquetas: valor, miss
- **[BACKLOG] Funcionário que executou o serviço, por item** (pedido de 2026-10-23) — Aceite: Dado uma
  venda com os serviços "troca de óleo" e "alinhamento", Quando indico quem executou cada um, Então o
  nome fica gravado no item e aparece na consulta da venda e na comissão de quem executou. Hoje o
  backend grava `res_service_staff_id` por item (vindo do Blade de restaurante); a venda React não tem
  o campo. A OS tem o caso irmão (Repair/JobSheet/Create.casos.md).
  - Pedido: P-060
  - Âncora: `res_service_staff_id` por item · `Sells/Create.casos.md`
  - Fazer: Campo "Executado por" em cada item de serviço da venda.
  - Hoje: part | Em parte | O backend grava o funcionário por item; a venda nova não tem o campo
  - Comunicação visual: ok | Sim | instalador de cada serviço
  - Clientes: Global Pneus, PraMoto, Mecânica Casa Grande
  - Etiquetas: part, cv, decisao
- **[BACKLOG] Modelo e série do aparelho na venda da pilha** (pedido de 2026-10-23) — Aceite: Dado um
  produto do tipo pilha ou bateria, Quando o adiciono à venda, Então informo o modelo e o número de
  série do aparelho onde ela vai; os dois saem na consulta da venda e na garantia. Produto de outro
  tipo não pede nada. O cadastro do produto diz quais modelos usam a pilha
  (Produto/Index.casos.md, mesmo pedido).
  - Pedido: P-063
  - Âncora: `Sells/Create.casos.md`
  - Fazer: Campos de modelo e série do aparelho no item, só para produto do tipo pilha.
  - Hoje: miss | Não tem | Não há o campo
  - Comunicação visual: gray | Pouco | não é do ramo
  - Etiquetas: miss
- **[BACKLOG] Montar o kit dentro da venda** (pedido de 2026-10-23) `[V0]` `[E0]` — Aceite: Dado o
  kit "Cortina completa", Quando o adiciono à venda e escolho os componentes (tecido 4,2 m, trilho 2 m e
  2 suportes), Então a linha mostra o kit com os componentes e as quantidades, o preço do kit é o da
  tabela ou a soma dos componentes, conforme o cadastro do kit, e a baixa de estoque sai de cada
  componente. Trocar um componente refaz o preço e a baixa. Mexe em valor e estoque: Regra Mestre.
  Hoje o produto do tipo combo (kit) e a composição existem no cadastro
  (`memory/requisitos/Produto/_telas/bom-combo.casos.md`); a busca da venda reconhece o tipo `combo`,
  mas não monta os componentes na venda.
  - Pedido: P-066
  - Âncora: Combo e composição do cadastro (`bom-combo.casos.md`) · `Sells/Create.casos.md`
  - Fazer: Montar os componentes do kit na linha da venda, com preço e baixa por componente.
  - Hoje: part | Em parte | O cadastro tem o kit e a composição; a venda não monta os componentes
  - Comunicação visual: ok | Sim | placa com suporte e fixação
  - Clientes: Lessa Cortinas, Display Paraná, MidiaOff
  - Etiquetas: valor, part, cv
- **[BACKLOG] A tabela de preço do cliente preenche os preços** (pedido de 2026-10-23) `[V0]` — Aceite:
  Dado um cliente ligado à tabela "Atacado", Quando o escolho na venda, Então os itens passam a usar os
  preços dessa tabela, e o vendedor vê qual tabela está valendo; cliente sem tabela usa a padrão. Hoje
  isso já funciona pelo grupo do cliente (o grupo aponta a tabela e a venda reprecifica ao escolher o
  cliente), mas não há tabela no próprio cliente: um cliente com preço só dele precisa de um grupo só
  dele. Sem caso nem teste até agora.
  - Pedido: P-087
  - Âncora: Grupo do cliente (`Cliente/Grupos`) · `Sells/Create.casos.md`
  - Fazer: Permitir a tabela no próprio cliente, além do grupo, e mostrar na venda qual está valendo.
  - Hoje: part | Em parte | A tabela própria do cliente vale no lugar da do grupo na busca de cliente da venda (UC-CIDX-06..08, `Cliente/Index.casos.md`, 2026-10-29); falta conferir no runtime que a venda mostra qual tabela está valendo
  - Comunicação visual: ok | Sim | preço combinado por cliente
  - Clientes: Sabor Brasil
  - Etiquetas: valor, part, cv
- **[BACKLOG] A tabela de preço segue o canal de venda** (pedido de 2026-10-23) `[V0]` — Aceite: Dado as
  tabelas Varejo e Atacado, Quando escolho o canal "Atacado", Então os itens usam a tabela de
  atacado, e trocar o canal refaz os preços dos itens já lançados. Hoje a venda tem o seletor de tabela
  de preço (`price_group_id`), mas não um canal que escolha a tabela.
  Chamado de canal, e não de tipo de venda, porque o [W] já usa "tipo de venda" para balcão, reparo e
  OS (decisão de 2026-10-01). Verificado contra as regras do [W] em 2026-10-23.
  - Pedido: P-088
  - Âncora: Seletor de tabela da venda (`price_group_id`) · `Sells/Create.casos.md`
  - Fazer: Canal de venda (varejo, atacado) ligado a uma tabela de preço, escolhido na venda. Não chamar de "tipo de venda": o Wagner usa esse nome para balcão, reparo e OS.
  - Hoje: part | Em parte | A venda tem o seletor de tabela, não um canal de venda
  - Comunicação visual: ok | Sim | revenda e consumidor final
  - Clientes: Martinho, ArtLaser, Medeiros Produto de Limpeza
  - Etiquetas: valor, part, cv
- **[BACKLOG] Consignação para revendedor** (comparação com concorrentes, 2026-10-23) `[V0]` `[E0]` —
  Aceite: Dado um revendedor que recebe 20 placas em consignação, Quando faço a remessa, Então as 20
  saem do estoque próprio e ficam como "em poder de terceiros", sem conta a receber; Quando ele presta
  contas de 12 vendidas e devolve 8, Então nasce a venda das 12 com a conta a receber, as 8 voltam ao
  estoque e o saldo em consignação zera. Mexe em valor e estoque: Regra Mestre. Os CFOP da remessa e
  do retorno são decisão do contador. Fonte: Omie (consignação, com estoque de terceiros e devolução
  simbólica). Hoje não existe; a venda condicional (acima) é para o consumidor final.
  - Pedido: P-094
  - Âncora: Omie (consignação com estoque de terceiros) · `Sells/Create.casos.md`
  - Fazer: Remessa em consignação, saldo por revendedor e prestação de contas. O contador decide os CFOP.
  - Hoje: miss | Não tem | Não existe; a venda condicional (caso 59) é para o consumidor
  - Comunicação visual: gray | Pouco | revenda em consignação
  - Etiquetas: valor, miss
- **[BACKLOG] Tabela de preço com validade e por forma de pagamento, vendedor ou região** (comparação
  com concorrentes, 2026-10-23) `[V0]` — Aceite: Dado a tabela "Promoção de outubro" válida de 01/10 a
  31/10 e ligada à forma de pagamento Pix, Quando faço uma venda em 15/10 com Pix, Então os itens usam
  essa tabela; em 01/11, ou com outra forma de pagamento, voltam à tabela que valia antes. O mesmo vale
  para a tabela ligada a um vendedor, a uma região ou a uma loja. Fonte: Bling (lista de preços com
  vigência, ligada a contato, vendedor, forma de pagamento, região ou loja). Hoje a tabela vem do grupo
  do cliente ou do seletor da venda, sem validade nem esses vínculos.
  - Pedido: P-095
  - Âncora: Bling (lista de preços com vigência e vínculos) · `Sells/Create.casos.md`
  - Fazer: Validade na tabela de preço e vínculo com forma de pagamento, vendedor, região e loja.
  - Hoje: part | Em parte | A tabela vem do grupo do cliente ou do seletor da venda, sem validade nem esses vínculos
  - Comunicação visual: ok | Sim | preço à vista e a prazo
  - Etiquetas: valor, part, cv
- **[BACKLOG] Emissão NF-e da venda (homolog/stub SEFAZ)** — wire já existe (suítes NfeBrasil); espelhar como UC quando o fluxo de emissão entrar no harness e2e.
- **[BACKLOG] Fechar o diálogo de rascunho preserva a venda montada** — Dado um rascunho salvo · Quando o operador fecha o diálogo de recuperação SEM escolher (Esc, clique fora) · Então o rascunho **continua** no `localStorage` e a pergunta volta na próxima montagem; só o botão "Descartar" apaga. Exige exercitar `AlertDialog` do Radix no harness e2e (incluindo se `Esc` de fato fecha nesta versão, que não foi verificado). Origem: ROTA LIVRE perdeu venda montada durante janela de 503 do deploy, 2026-08-26.

## Decisões pendentes [W]

Perguntas do documento "Casos de uso por tela" que só o [W] responde. Cada uma diz quais pedidos ela destrava.

- **[DECISÃO] D-05 · Ao duplicar, os preços vêm da venda de origem ou da tabela de hoje?**
  - Estado: Decidida em 2026-11-04 · [W] por [F] — Tabela de hoje. Item sem preço na tabela, ou cliente sem tabela, fica com o preço da origem; o rascunho mostra quais itens mudaram de preço. Vale também para copiar orçamento (P-037).
  - Opção: Preço da origem — É o que a cópia faz hoje: copia os itens como estavam. Bom para repetir um pedido negociado.
  - Opção: Tabela de hoje — Recalcula pelo preço atual. Evita vender abaixo do custo quando o material subiu.
  - Destrava: P-035, P-037, P-079
  - Ligação: P-079 (duplicar o rascunho) cita esta decisão.
- **[DECISÃO] D-06 · Quem confirma os CFOP das remessas e da entrega futura?**
  - Estado: Em aberto
  - Texto: Os casos citam CFOP só como exemplo (5.915 e 1.916 no conserto, 5.949 e 1.949 na garantia, 5.922 e 5.116 ou 5.117 na entrega futura; 5.152 e 6.152 na transferência entre filiais com CNPJ diferente, caso 92). A nota de entrada de bem usado comprado de pessoa física (caso 101) entra na mesma pergunta. Quem decide é o contador, como já acontece na natureza fiscal do produto.
  - Destrava: P-036, P-101, P-092
  - Ligação: também destrava P-041, P-042, P-043, que ainda não está no git.
- **[DECISÃO] D-26 · Quem executou o serviço ganha comissão própria?**
  - Estado: Em aberto
  - Texto: Os casos 60 e 61 gravam quem executou cada serviço da venda e da OS e falam em "comissão de quem executou". Hoje a comissão é só do vendedor ou do comissionado da venda.
  - Opção: Comissão do executor, além da do vendedor — Cada serviço paga a comissão do executor pela regra dele, sem tirar a do vendedor.
  - Opção: Só registra o nome — O executor fica gravado para consulta e produtividade, sem comissão.
  - Destrava: P-060, P-061

## Como rodar a suíte
1. **E2E:** `npm run e2e:check` no harness do CI (e2e-gate, gate de PR desde Onda Q1) — vereditos viram manifesto via `npm run casos:results`.
2. **Cadência:** rodar ao fim de toda mexida em Sells/Create. UC ❌ = regressão → lição + conserto antes de seguir.

## Pedidos de clientes

> Pedidos de clientes registrados com `node scripts/casos-backlog/novo.mjs`. Cada um aparece na
> página "Casos de uso por tela"; quando ganhar teste, vira caso de uso com id e a linha `Pedido de origem`.

- `[BACKLOG]` **O ICMS-ST de cada item sai certo para o supermercado em SP** `[V0]` — Dado um tempero com CST
  10, MVA de 62,3% e alíquota interna de 18%, e o cliente supermercado contribuinte em SP, Quando ele entra na
  venda, Então a venda calcula o ST do item e soma ao total, com o mesmo valor que vai na nota. O tempero com
  CST 20 entra com a base reduzida e sem ST, e a venda pela empresa do Simples (CSOSN 500, ST já retido) não
  calcula ST. Hoje o Sabor Brasil emite assim pelo Delphi: 215 itens com ST desde 2024, todos com o mesmo MVA
  e alíquota. Mexe em valor: Regra Mestre. Pedido de Sabor Brasil. Mexe em valor ou estoque: Regra Mestre.
  - Pedido: P-153
  - Âncora: US-SELL-078 · seção ICMS-ST deste arquivo
  - Fazer: Conferir os três cenários do cliente (CST 10 com MVA, CST 20 com redução, CSOSN 500) contra o cálculo da US-SELL-078 antes da virada.
  - Hoje: part | Em parte | Dentro do estado, para contribuinte, o ST sai na nota e no total da venda (#10162): no `main` de 2026-10-29 o `NfeStDentroDoEstadoTest` passou 5 de 5 (lane NfeBrasil, run 40956167311) e o UC-VST-06 passou (lane Sells, run 40951464966). Falta conferir os outros dois cenários do cliente: CST 20 com base reduzida e CSOSN 500
  - Clientes: Sabor Brasil
  - Etiquetas: valor, part

- `[BACKLOG]` **Bonificação sai como nota de bonificação, sem cobrança** `[V0]` `[E0]` — Dado uma venda
  marcada como bonificação para um supermercado, Quando ela é finalizada, Então a nota sai com CFOP 5910,
  nenhum título nasce no Financeiro e o estoque baixa como numa venda. O Sabor Brasil fez 12 bonificações
  desde 2024 pelo Delphi. Mexe em valor e estoque: Regra Mestre. Pedido de Sabor Brasil. Mexe em valor ou
  estoque: Regra Mestre.
  - Pedido: P-154
  - Âncora: Delphi: VENDA_TIPO BONIFICACAO e BONIFICAÇÃO SEM ST · CFOP 5910
  - Fazer: Tipo de operação bonificação na venda, com CFOP próprio, sem título a receber e com baixa de estoque.
  - Hoje: part | Em parte | A venda já é marcada e gravada como bonificação (UC-SBON-01, 2026-10-29); falta a nota sair com CFOP 5910/6910 e o Financeiro não criar título
  - Clientes: Sabor Brasil
  - Etiquetas: valor, miss

## Trilha do tempo
- 2027-01-02 · [W+C] +UC-S24, UC-S25 e UC-S26; UC-S01 ganha a confirmação. Testes em `sells-create-peca-quantidade-prazo.test.tsx`, vistos vermelhos sem cada conserto.
- 2027-01-02 · [W+C] +UC-S31 a UC-S33: o aviso diz o que foi salvo, os itens cabem no celular, e a tecla não grava no cliente de antes.
- 2027-01-02 · [W+C] +UC-S30: o Ctrl+Enter grava a venda como está na tela. O botão não muda.
- 2026-12-31 · [W+C] +UC-S21: a prop `posSettings` saiu da resposta e do tipo da tela, que não a usava. Nenhum outro UC muda.
- 2026-12-29 · [W+C] A linha pede o número de série também no produto que já tem peça registrada, com a regra ligada (UC-SEDIT-50 em `Edit.casos.md`).
- 2026-12-30 · [W+C] Revalidado (G-6), por leitura do diff: a tela abre sem internet com a regra ligada (UC-VLOJ-821) e a busca escolhe os campos (UC-V459 da Venda V3). Nenhum UC desta tela muda de texto nem foi reexecutado; last_run 2026-12-29 → 2026-12-30.
- 2026-12-29 · [W+C] Revalidado (G-6): só o nome de uma função do pedido a entregar mudou, porque a Venda V3 já tinha outra com o mesmo nome. Nenhum UC muda; last_run 2026-12-28 → 2026-12-29.
- 2026-12-25 · [W+C] Revalidado (G-6): junção com a loja de roupa; de novo aqui, só a observação da proposta aceita, que entra preenchida na venda. Testes de tela da lista do CI verdes (1.353). last_run 2026-12-24 → 2026-12-25.
- 2026-12-01 · [W+C] **UC-SPRE-01..06** (US-SELL-080, lacuna 4 do Fisio): a venda abre com cliente e produto do link, validados no business da sessão; a origem (`fisio_pacote:{id}`) fica em `transactions.origem`. O `Create.tsx` muda por isso. Testes `VendaPreenchidaContratoTest.php`, `VendaPreenchidaRegrasTest.php` e `sells-venda-preenchida.test.ts`.
- 2026-11-04 · [F+C] D-05 decidida: a cópia sai com o preço da tabela de hoje do cliente (UC-SDUP-08..11); vale também para copiar orçamento.
- 2026-10-30 · [W+C] Decisão pendente D-26 do documento "Casos de uso por tela" (casos 60 e 61, que não tinham pergunta); o caso 79 passa a destravar com a D-05 e o caso 92 com a D-06.
- 2026-10-29 · [W+C] **UC-SCOND-01..03** (P-026): o sinal do cliente vem na busca, preenche a venda ("Sinal para liberar a produção", em Mais opções) e o vendedor pode trocar; `transactions.sinal_minimo_pct` guarda a troca. O `Create.tsx` muda por isso.
- 2026-10-29 · [W+C] **UC-SDUP-01..03** (P-035): a cópia guarda a origem, leva itens e preços da origem sem mexer no estoque e nasce fora do pipeline FSM. Falta o topo do rascunho e a D-05. Teste `SellsDuplicarContratoTest.php`.
- 2026-10-28 · [W+C] Decisões pendentes D-05, D-06 do documento "Casos de uso por tela", sem id de caso.
- 2026-06-11 · [CL] criado na Onda Q2 (mandato ONDAS-QUALIDADE) com UC-S01 venda a prazo + spec Playwright `sells-venda-balcao.spec.ts`; produto E2E-0001 entrou no VisregTenantSeeder (enable_stock=0).
- 2026-06-18 · [CC] refactor só-de-layout (Wagner): total de itens no rodapé do card Produtos + card de desconto (Resumo) movido pra antes do Pagamento. Sem mudança de comportamento — UC-S01 baixado pra 🧪 até re-rodar o e2e (G-7 frescor).
- 2026-08-26 · [CC] Fechar o diálogo de recuperação parou de apagar o rascunho (o `onOpenChange` chamava `handleDraftDiscard()` → `localStorage.removeItem()`, irreversível; agora só o botão "Descartar" apaga). Mudança de COMPORTAMENTO, não de layout. UC-S01 e UC-S02 revalidados por medição de alcance (0 ocorrências do diálogo nos testes de ambos; controle positivo 55 no `.tsx`) — nenhum dos dois é atingido, então nenhum foi rebaixado. Comportamento novo entrou no Backlog sem id (G-2) até haver teste que o exercite. Origem: ROTA LIVRE perdendo venda montada nas janelas de 503 do deploy.
- 2026-10-01 · [CL] UC-S03 (reparo como tipo de venda, onda 1): o envio passou a carregar `sub_type` quando o PDV é aberto como reparo; antes a venda de reparo pelo React gravava como venda comum. Medido em prod: 6 vendas de reparo no total, todas do biz=1, a última em 2023-10-11 — defeito latente, sem dado real perdido. UC-S01/S02 não são atingidos (venda comum envia exatamente o mesmo payload de antes).
- 2026-10-02 · [CL] UC-S04, preço de grupo 0 alinhado ao Blade. A anotação de 2026-10-01 ("o Blade trata 0 como sem preço") estava incompleta: medido no MySQL, o Blade usa o fixo 0 e ignora só o percentual 0. O `filterProduct` passou a devolver NULL no percentual que dá 0. Impacto em prod: nenhum (os 3305 preços de grupo são todos fixos).
- 2026-10-01 · [CL] UC-S04: o autocomplete passou a mandar `price_group`, e o produto adicionado com grupo definido entra pelo preço do grupo, como no POS Blade. Antes, só a troca de grupo reprecificava, e só as linhas que já estavam no carrinho. Medido em prod: nenhuma venda com grupo de preço desde 2026-05-27 (a coluna é gravada: 90 vendas com grupo de 2021 a 2026-04-24, um único business) — defeito latente, nenhum valor gravado muda.
- 2026-07-02 · [CC] Onda 1.4 (dente de cálculo): UC-S02 declarado com teste no MESMO PR (coordenação 1.3 ↔ 1.4, regra "declarar UC + teste = 1 PR"). Property `num_uf(num_f(x))==x` + golden no totalizador real `calculateInvoiceTotal` (227,90 − 10,05% = 204.99605, não infla) + discriminação RED vs strip-do-ponto + caracterização da divergência `getTotalPaid`(líquido) ≠ `getTotalAmountPaid`(bruto). TEST-ONLY — nenhum método de cálculo alterado.
- 2026-10-23 · [M+C] Backlog de limite de crédito (avisar ou bloquear), saldo a favor na venda e pedido de compra do cliente, sem id.
- 2026-10-23 · [M+C] Backlog de ISS retido previsto e de quem recebe comissão, sem id.
- 2026-10-23 · [M+C] Backlog da comparação com concorrentes: crédito disponível, condição do cliente e cobrança do sinal por link, sem id; o caso do limite ganhou o aceite do adiantamento (Omie).
- 2026-10-23 · [M+C] Backlog de duplicar com a origem e de venda para entrega futura, sem id.
- 2026-10-23 · [M+C] Backlog: aviso de imposto faltando no item e de dados do cliente faltando para a nota, sem id.
- 2026-10-23 · [M+C] Revalidado (G-6): as mudanças em `Create.tsx` depois do last_run 2026-10-02 são a venda de reparo (#8426, #8439 e #8447), descritas pelos UC-S05, S06 e S07 desta tela. Nenhum UC foi reexecutado; last_run 2026-10-02 → 2026-10-23.
- 2026-10-27 · [W+C] Revalidado (G-6): a mudança em `Create.tsx` depois do last_run 2026-10-26 é o resgate de pontos no caixa (US-SELL-079), descrito pelos UC-SRP desta tela. Nenhum outro UC muda de status; last_run 2026-10-26 → 2026-10-27.
- 2026-10-27 · [F+C] Backlog "Item com imposto faltando": o "Informar NCM" na linha da venda, pedido da PraMoto. Sem id.
- 2026-10-29 · [W+C] Pedido P-153 "O ICMS-ST de cada item sai certo para o supermercado em SP" (Sabor Brasil), registrado com casos-backlog/novo.mjs. Sem id de UC.
- 2026-10-29 · [W+C] Pedido P-154 "Bonificação sai como nota de bonificação, sem cobrança" (Sabor Brasil), registrado com casos-backlog/novo.mjs. Sem id de UC.
- 2026-10-29 · [W+C] **UC-SBON-01** (P-154, parte 1 de 3): a venda pode ser marcada como bonificação e grava `sub_type='bonificacao'`, com o mesmo valor e a mesma baixa de estoque da venda comum; o `store()` passou a aceitar só `repair` e `bonificacao` como tipo. Nota CFOP 5910 e Financeiro sem título seguem pendentes. Teste `SellsBonificacaoContratoTest.php`.
- 2026-12-04 · [W+C] **UC-SADI-01**: escolher a forma "Adiantamento" preenche o valor com o crédito do cliente, limitado ao que falta receber; a busca de cliente mostra o saldo como "de crédito" em vez de "devedor". Revalidado (G-6): last_run 2026-12-01 → 2026-12-04.
- 2026-12-04 · [W+C] **UC-SADI-02** (P-011): escolher o cliente abate o crédito dele sozinho, com "Não usar o crédito"; o abatido vai como pagamento "Adiantamento" na frente do envio.
- 2026-12-04 · [W+C] **UC-SADI-03**: o servidor (`TransactionUtil::createOrUpdatePaymentLines`) passa a conferir a soma das linhas "Adiantamento" contra o saldo do cliente, não cada linha sozinha.

> Alçada conferida no servidor (UC-VALC): `app/Services/Sells/AlcadaDaVenda.php`, na criação e na edição. Venda feita sem internet não passa por aqui: já foi entregue ao cliente.

## UC-VALC-01 · O total não pode ser menor que a soma dos itens `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado 3 itens de 20,00 · Quando o pedido chega com total 1,00 · Então é recusado e a mensagem diz a soma certa (60,00); com 60,00, grava. Frete, despesa e imposto aumentam o total e não entram na conta. A folga cobre só o arredondamento.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VALC-01`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VALC-02 · Desconto acima do limite do vendedor é recusado `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado um vendedor com limite de 10% · Quando manda 50% de desconto · Então é recusado com o limite na mensagem; com 10%, grava.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VALC-02`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VALC-03 · Com a trava ligada, sem permissão ninguém vende abaixo da tabela `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado `VENDA_ALCADA_PRECO_NO_SERVIDOR` ligada e um vendedor sem permissão de mudar preço · Quando vende por 1,00 o item de 20,00 · Então é recusado; com a permissão, vende por 15,00.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VALC-03`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VALC-04 · Com a trava desligada a venda passa e fica registrada `[should]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado a trava desligada (padrão) · Quando a mesma venda chega · Então grava como hoje e o log guarda `venda.alcada.seria_recusada`, para medir antes de ligar.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VALC-04`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VALC-05 · O desconto do total já dado não cresce sozinho quando a venda muda `[V0]` `[must]`
- **Persona:** vendedor com limite de 5%, reabrindo o orçamento ou a venda em que já há desconto.
- **Aceite:** Dado um orçamento de 3 peças com 30% dados pela gerente · Quando ele salva sem mexer, ou com menos peças · Então grava · Quando sobe para 300 peças ou põe um item novo mantendo os 30% · Então é recusado com o limite na mensagem, como um desconto novo.
- **E** dado o desconto de 300,00 em 300 peças de 20,00 · Quando ele baixa para 16 peças mantendo os 300,00 · Então é recusado (pagaria 20,00 no lugar de 320,00) · Com mais peças, grava.
- **E** com o desconto dentro do limite, grava com quantas peças quiser; a venda nova deixa salvar o que já estava, em vez de travar no limite.
- **E** vale no servidor para a venda nova, o Editar venda e a integração, com ou sem a regra da loja. Desconto NOVO pela integração, sem a regra da loja, segue sem conferência (UC-VLOJ-780).
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php`, `tests/Feature/Domain/Loja/LimiteNaTabelaENaIntegracaoTest.php` e `tests/js/sells-v3-valores-gravados.test.tsx` — `UC-VALC-05`.
- **Regressão que defende:** o servidor só comparava o valor do desconto com o gravado, e o mesmo desconto valia para qualquer quantidade.
- **Status: 🧪**

## UC-VALC-06 · Quantidade zero ou negativa não vira venda `[V0]` `[E0]` `[must]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado um item com quantidade 0, em branco ou -2 · Quando finalizo a venda, nova ou editada · Então o servidor recusa com o motivo, nada é gravado e o estoque não muda. A tela mostra "A quantidade precisa ser maior que zero." no item e não deixa salvar.
- **E** preço zero (brinde) e desconto de 100% seguem valendo. Orçamento aceita item com zero, e só vira venda, pelo botão ou pela edição, com a quantidade certa. A venda antiga gravada assim continua editável no resto.
- **E** produto por m² ou metro mostra a quantidade com as casas que tem: 2,4 aparecia como 2, e a venda cobrava 2,4.
- **E** no celular a quantidade, o preço e o desconto aparecem inteiros (2,4, e não 2): a tabela rola para o lado em vez de espremer o campo, e o motivo da recusa do item fica acima dela, com o nome do item.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` e `tests/js/loja-venda-rascunho-e-pagamento.test.tsx` — `UC-VALC-06`.
- **Regressão que defende:** -2 peças virava venda final paga de R$ 0,00 e punha duas peças no estoque.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-VALC-07 · Desconto maior que o valor da venda é recusado `[V0]` `[must]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado uma venda de 60,00 · Quando o desconto é 150% ou R$ 61,00 · Então a tela e o servidor recusam, com o valor da venda na mensagem · Com 100% ou R$ 60,00, grava.
- **E** o valor da venda é tudo o que ela cobra: itens, adicional do PDV, frete, embalagem e despesas. Pizza de 20,00 com borda de 15,00 e desconto de 30,00 grava 5,00; item de 50,00 com frete de 20,00 e desconto de 60,00 grava 10,00, na venda nova e na antiga.
- **E** desconto igual ao total que a tela mostra passa, mesmo com medida quebrada: a tela arredonda linha por linha. Orçamento antigo com desconto que não cabe no valor não vira venda pelo botão, mesmo gravado com total zero; o de brinde, com desconto do valor inteiro, vira.
- **Teste:** os do UC-VALC-06 — `UC-VALC-07`.
- **Regressão que defende:** a venda era gravada por R$ 0,00, como paga.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-VALC-08 · Desconto do item maior que o preço dele é recusado `[V0]` `[must]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado 3 peças de 20,00 · Quando o desconto da linha é R$ 61,00 · Então é recusado, com ou sem limite de desconto na pessoa · Com R$ 25,00, grava: na venda nova o desconto em R$ é da linha inteira.
- **Teste:** os do UC-VALC-06 — `UC-VALC-08`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S22 · Página atualizada com a venda sendo salva avisa em vez de voltar calada `[must]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado uma venda com o envio no ar · Quando atualizo a página · Então a tela volta dizendo o valor da venda e que ela pode já estar gravada, com o caminho da lista · E só devolve o que foi digitado se eu disser que ela não está lá.
- **E** ir olhar a lista não joga nada fora: na volta à venda nova o aviso segue ali, por 24 horas, até eu dizer que a venda está ou não está gravada.
- **E** venda que respondeu, ou tela só aberta de novo, não mostra o aviso.
- **Teste:** `tests/js/loja-venda-rascunho-e-pagamento.test.tsx` — `UC-S22`.
- **Regressão que defende:** a venda era gravada, a tela voltava vazia, e a pessoa fazia outra igual.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-VALC-09 · Desconto em % com três casas grava o que a tela mostrou `[V0]` `[must]`
- **Fonte:** contagem no servidor, só leitura, 01/01/2027: vendas com desconto gravado acima de 100% e total certo.
- **Aceite:** Dado 213,90 em itens e 5,093% de desconto, para fechar em 203,01 · Quando salvo, com ou sem arquivo anexado · Então grava 5,093% e 203,01 · E quantidade e preço de três casas também chegam inteiros com anexo · E a venda antiga que ficou com 5093% é editada no resto e guarda o mesmo total · E o mesmo vale para o desconto em % de cada item, na venda nova e na edição.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` e `tests/js/numero-em-formulario.test.ts` — `UC-VALC-09`.
- **Regressão que defende:** com anexo, o número vira texto ("5.093") e era lido como 5.093 mil. O valor cobrado sempre foi o da tela; só o desconto ficava errado.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S23 · Data de outro ano é perguntada antes de gravar `[must]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado uma venda com data de mais de 90 dias atrás, ou de mais de 30 dias à frente · Quando salvo · Então a tela diz a data por extenso e há quanto tempo ("02/01/2026, há 12 meses") e pergunta · E, confirmada, grava com a data digitada. Nada é barrado, e a venda do mês passado não pergunta.
- **Teste:** `tests/js/loja-venda-rascunho-e-pagamento.test.tsx` e `tests/js/data-distante.test.tsx` — `UC-S23`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S13 · A busca e a linha da venda falam como a loja `[should]`
- **Fonte:** ensaio da demonstração da loja de roupa pelas telas, 24/12/2026, a pedido de [W] ("Pode fazer as demonstrações acima de 9.75").
- **Aceite:** Dado uma camiseta, que não controla número de série · Quando a vendedora busca e põe na venda · Então vê "10 Un em estoque", e a linha não pede IMEI. O campo de série aparece só no produto que controla série, ou que já tem peça registrada (UC-SEDIT-50).
- **Teste:** `JornadaLojaDeRoupaTest` (a busca devolve `enable_sr_no`); `tests/js/loja-de-roupa-demonstracao.test.tsx`.
- **Regressão que defende:** "est. 10.0000Un" e campo de IMEI em toda peça de roupa.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S14 · No cartão, só o que a loja confere na maquininha `[must]`
- **Fonte:** ensaio da demonstração da loja de roupa pelas telas, 24/12/2026, a pedido de [W] ("Pode fazer as demonstrações acima de 9.75").
- **Aceite:** Dado um pagamento em cartão · Então a tela pede final do cartão (4 dígitos), NSU e tipo, e não existe campo para número inteiro, validade ou código de segurança; número inteiro colado vira só o final. A recusa do servidor (desconto acima do limite) some do rodapé quando a venda é corrigida.
- **Teste:** `tests/js/loja-de-roupa-demonstracao.test.tsx` — `UC-S14`.
- **Regressão que defende:** guardar o cartão do cliente; mensagem de recusa que fica depois do acerto.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S15 · Serviço não diz "0 em estoque", e a venda não mostra nome interno
- **Fonte:** ensaio da demonstração da empresa de software, 28/12/2026: "0 Pc(s) em estoque" num serviço e "Implantação — DUMMY" na linha da venda.
- **Aceite:** Dado um item que não controla estoque · Quando busco e ponho na venda · Então a busca não fala de estoque e a linha traz só o nome dele; o produto com estoque zerado continua dizendo "0 em estoque", e o tamanho ou a cor continuam na linha. O código do item aparece sempre, também no produto sem tamanho nem cor.
- **Teste:** `tests/js/sells-busca-produto-segundo-item.test.tsx` — `UC-S15`; `e2e/sells-venda-balcao.spec.ts` — `UC-S01` (a linha diz "SKU" e o código).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S16 · A venda fala português mesmo com o usuário em inglês
- **Fonte:** avaliação das demonstrações, 28/12/2026: "Bank Transfer", "Default" e "Sale added successfully" no meio da venda.
- **Aceite:** Dado um usuário com o idioma em inglês, como nascia a empresa criada antes de 25/12/2026 · Quando abro a venda nova, pelo menu ou pelo link direto · Então leio "Transferência bancária" e a numeração "Padrão", e o aviso de sucesso vem em português · E o nome gravado não muda · E a empresa nova nasce com "Consumidor final", numeração "Padrão" e recibo em português · E as formas livres 1 e 2 sem nome se chamam PIX e Boleto, como na lista, na venda nova, no PDV, na edição e nas janelas de editar e receber o pagamento da venda · E o nome que a empresa deu vale mais e não se repete · E "Crediário" não é oferecido como forma de pagar, porque a venda sairia paga; a venda antiga com ela continua com o nome (a vaga 3 sem nome: UC-S19).
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` — `UC-S16`.
- **Regressão que defende:** texto em inglês numa tela que só existe em português; recibo novo com "Invoice", "Product" e "Total Due".
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S19 · "Pagamento personalizado 3" sem nome não é oferecido `[V0]` `[must]`
- **Fonte:** decisão do dono, 29/12/2026: forma de pagamento sem nome não é oferecida; na lista ela aparece como "Crediário", que é a prazo.
- **Aceite:** Dado uma empresa que não deu nome à forma livre 3, mesmo que a loja a tenha ligada · Quando registro ou edito dinheiro (venda nova, PDV, edição da venda, edição do pagamento, "Adicionar pagamento", "Pagar" na ficha do cliente e do fornecedor, compra, despesa, folha, devolução na hora, reembolso, vale-presente, casco e a lista de formas da loja no aplicativo) · Então a forma 3 não está na lista, e as outras continuam · E, se a empresa deu nome a ela, nada muda · E a venda ou o pagamento que já usa a forma 3 abre com ela marcada, e salvar sem mexer mantém forma, valor e situação · E o que chega de uma página aberta antes, ou da venda feita sem internet, ainda é gravado.
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php`, `tests/Feature/Domain/Loja/DevolverNaHoraTest.php`, `tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php`, `tests/Feature/Domain/Loja/ValePresenteTest.php`, `tests/Feature/Estoque/BalcaoDePecasTest.php`, `Modules/Essentials/Tests/Feature/PayrollPermissaoFolhaTest.php` — `UC-S19`.
- **Regressão que defende:** venda a prazo gravada como paga; ou, ao tirar a opção também de quem já a usa, a tela antiga marcar outra forma e gravar por cima.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S24 · A venda só vai a prazo depois de um sim `[V0]` `[must]`
- **Fonte:** comparação da tela de venda com o PDV antigo, 01/01/2027; conserto pedido por [W]. A decisão de 27/05/2026 continua: vender a prazo é permitido.
- **Aceite:** Dado uma venda final em que falta receber · Quando salvo, por qualquer botão ou por Ctrl+Enter · Então a tela pergunta "Gravar a prazo?", diz quanto falta e avisa se nenhum cliente foi escolhido · E o foco nasce em "Voltar e receber", que não grava · E "Gravar a prazo" grava uma vez só · E, se o servidor recusar, salvar de novo não repete a pergunta, a não ser que o que falta tenha mudado · E venda paga, rascunho, orçamento, pedido, bonificação e crediário em parcelas não perguntam.
- **Teste:** `tests/js/sells-create-peca-quantidade-prazo.test.tsx` — `UC-S24`; `e2e/sells-venda-balcao.spec.ts` (o sim grava).
- **Regressão que defende:** esquecer o pagamento e gravar fiado no nome do consumidor final.
- **Status: 🧪**

## UC-S26 · A quantidade fracionada aparece como vai ser gravada `[V0]` `[must]`
- **Fonte:** comparação da tela de venda com o PDV antigo, 01/01/2027; conserto pedido por [W].
- **Aceite:** Dado um item com quantidade 1,5 · Quando saio do campo · Então leio 1,5, e não 2 · E quantidade inteira segue sem vírgula · E o que vai para o servidor e o total são os de antes.
- **Teste:** `tests/js/sells-create-peca-quantidade-prazo.test.tsx` — `UC-S26`.
- **Regressão que defende:** a tela mostrar 2 e cobrar 1,5.
- **Status: 🧪**

## UC-S25 · A peça repetida soma na linha da mesma variação `[V0]` `[must]`
- **Fonte:** comparação da tela de venda com o PDV antigo, 01/01/2027; conserto pedido por [W].
- **Aceite:** Dado o mesmo produto em dois tamanhos · Quando bipo P, G, G, G · Então a venda tem duas linhas, 1 P e 3 G · E, se um rascunho antigo já trouxer a mesma variação em duas linhas, só uma recebe a peça.
- **Teste:** `tests/js/sells-create-peca-quantidade-prazo.test.tsx` — `UC-S25`.
- **Regressão que defende:** quatro linhas para duas peças diferentes, que atrapalham conferir a venda no balcão.
- **Status: 🧪**

## UC-S21 · A chave secreta de cartão da empresa não vai para o navegador `[T0]` `[must]`
- **Fonte:** revisão das respostas das telas, 31/12/2026.
- **Aceite:** Dado uma empresa com a chave secreta do Stripe e a do Razorpay gravadas · Quando um vendedor abre a venda nova, o pedido de venda ou o PDV · Então nenhuma das duas aparece em lugar nenhum da resposta, nem na página inteira nem na troca de tela.
- **Teste:** `tests/Feature/Sells/ChaveSecretaForaDaVendaTest.php` — `UC-S21`.
- **Regressão que defende:** a prop `posSettings` levava as configurações do PDV inteiras, com as chaves, e nenhuma tela a usava.
- **Status: 🧪**

## UC-S20 · A edição antiga do PDV abre em empresa sem configuração de PDV salva `[must]`
- **Fonte:** teste do UC-S19, 30/12/2026.
- **Aceite:** Dado uma empresa que nunca salvou as configurações do PDV, ou salvou só parte delas · Quando abro a edição antiga do PDV ou peço mais uma linha de pagamento nela · Então a tela abre, com os valores de fábrica no que falta.
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` — `UC-S20`.
- **Regressão que defende:** ler uma configuração que nunca foi gravada e derrubar a tela.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S18 · Rascunho e orçamento não falam em saldo devedor
- **Fonte:** visita à demonstração de software, 28/12/2026: o rascunho dizia "Venda a prazo — saldo devedor".
- **Aceite:** Dado uma venda nova com situação Rascunho ou Orçamento e nada pago · Quando olho o rodapé · Então leio "Ainda não é venda: nada a receber por enquanto." · E a venda final sem pagamento segue dizendo o saldo devedor.
- **Teste:** `tests/js/loja-venda-rascunho-e-pagamento.test.tsx` — `UC-S18`.
- **Regressão que defende:** cobrar na tela o que ainda não é venda.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-S17 · Aberta como pedido de venda, a tela grava pedido, e não venda `[V0]` `[must]`
- **Fonte:** teste das telas de estoque no navegador, 29/12/2026: "Adicionar" na lista de pedidos de venda abria a venda comum e gravava venda.
- **Aceite:** Dado a tela aberta por "Adicionar" em Pedidos de venda · Quando salvo · Então nasce um pedido, o estoque não baixa, não há pagamento nem conta a receber, e volto para a lista de pedidos · E a tela diz que é pedido e não mostra pagamento · E a venda comum continua igual.
- **Teste:** `tests/Feature/Sells/PedidoDeVendaPelaTelaTest.php` · `tests/js/sells-subtipo-venda.test.ts`
- **Regressão que defende:** pedido gravado como venda final, que baixa estoque e cobra o cliente antes da hora.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

> Descontos da loja, vale-presente e liberação da gerente. A conta e as travas são do servidor: UC-VLOJ-200 a 214, 220 a 226, 235 e 236.

## UC-SDLJ-01 · Chaves desligadas, venda de sempre
- **Persona:** vendedora no caixa
- **Aceite:** Dado `leve_pague` e `cupom` desligadas · Quando monta e salva a venda · Então nada é pedido ao servidor e nada a mais vai no envio
- **Teste:** `tests/js/sells-descontos-da-loja.test.tsx`
- **Regressão que defende:** mudança em loja que não ligou a função
- **Status: ⬜** (contrato nasce neste PR)

## UC-SDLJ-02 · A tela mostra e manda a mesma conta
- **Persona:** vendedora no caixa
- **Aceite:** Dado uma campanha · Quando muda o carrinho · Então pede a conta uma vez por mudança, segura o salvar enquanto espera e manda o que mostrou
- **Teste:** `tests/js/sells-descontos-da-loja.test.tsx`
- **Regressão que defende:** cliente ouvir um total e pagar outro
- **Status: ⬜** (contrato nasce neste PR)

## UC-SDLJ-03 · Sem resposta, sem desconto inventado
- **Persona:** vendedora no caixa
- **Aceite:** Dado que o servidor não respondeu · Quando olha o resumo · Então lê o aviso e nenhum desconto aparece
- **Teste:** `tests/js/sells-descontos-da-loja.test.tsx`
- **Regressão que defende:** desconto antigo preso na tela
- **Status: ⬜** (contrato nasce neste PR)

## UC-SDLJ-04 · O resumo explica o desconto
- **Persona:** cliente no balcão
- **Aceite:** Dado campanha e cupom · Quando olha o resumo · Então lê quantas peças saem de graça e quanto o cupom desconta
- **Teste:** `tests/js/sells-descontos-da-loja.test.tsx`
- **Regressão que defende:** total menor sem explicação
- **Status: ⬜** (contrato nasce neste PR)

## UC-SDLJ-05 · Campo do cupom
- **Persona:** vendedora no caixa
- **Aceite:** Dado um código · Quando tecla Enter · Então aplica sem salvar a venda; a recusa vem em palavras e "Tirar" limpa
- **Teste:** `tests/js/sells-descontos-da-loja.test.tsx`
- **Regressão que defende:** Enter no cupom salvando a venda
- **Status: ⬜** (contrato nasce neste PR)

## UC-SDLJ-06 · A gerente libera e a venda salva sozinha
- **Persona:** vendedora e gerente
- **Aceite:** Dado a venda recusada pelo limite de desconto · Quando a gerente digita usuário e senha no aviso · Então a venda é salva de novo do jeito que foi pedida; sem o pedido do servidor, o aviso não aparece
- **Teste:** `tests/js/sells-liberar-desconto.test.tsx`
- **Regressão que defende:** digitar a venda outra vez depois de liberada
- **Status: ⬜** (contrato nasce neste PR)

## UC-SDLJ-07 · Senha errada
- **Persona:** gerente
- **Aceite:** Dado a senha errada · Quando envia · Então lê o motivo, o campo da senha volta vazio, a venda não é salva e o navegador não oferece guardar a senha
- **Teste:** `tests/js/sells-liberar-desconto.test.tsx`
- **Regressão que defende:** senha da gerente salva no navegador da vendedora
- **Status: ⬜** (contrato nasce neste PR)

## UC-VALEP-04 · Cada vale paga até onde dá
- **Persona:** vendedora no caixa
- **Aceite:** Dado dois vales numa venda · Quando fecha · Então cada um paga até o que falta e só o usado vai para o servidor
- **Teste:** `tests/js/loja-vale-presente.test.tsx`
- **Regressão que defende:** vale gasto sem precisar
- **Status: ⬜** (contrato nasce neste PR)

## UC-VALEP-05 · Campo do vale na venda
- **Persona:** vendedora no caixa
- **Aceite:** Dado o código do vale · Quando tecla Enter · Então confere o saldo; repetido é recusado e "Tirar" tira
- **Teste:** `tests/js/loja-vale-presente.test.tsx`
- **Regressão que defende:** o mesmo vale lançado duas vezes
- **Status: ⬜** (contrato nasce neste PR)

## UC-V2OFF-01 · A fila reenvia com a mesma chave
- **Persona:** vendedora
- **Aceite:** Dado duas vendas guardadas · Quando a rede volta · Então só sai da fila a que o servidor confirmou, e a recusada fica com o motivo
- **Teste:** `tests/js/venda-sem-internet.test.tsx`
- **Regressão que defende:** venda perdida ou em dobro
- **Status: ⬜** (contrato nasce neste PR)

## UC-V2OFF-02 · Queda no meio e wi-fi sem internet
- **Persona:** vendedora
- **Aceite:** Dado a rede caindo durante o envio · Quando tenta · Então nada sai da fila; sessão terminada avisa para entrar de novo
- **Teste:** `tests/js/venda-sem-internet.test.tsx`
- **Regressão que defende:** fila apagada sem gravar
- **Status: ⬜** (contrato nasce neste PR)

## UC-V2OFF-03 · O que precisa de internet
- **Persona:** vendedora
- **Aceite:** Dado fiado, vale, crédito, cupom ou parcelas · Quando tenta guardar · Então lê o que tirar
- **Teste:** `tests/js/venda-sem-internet.test.tsx`
- **Regressão que defende:** limite de crédito furado sem rede
- **Status: ⬜** (contrato nasce neste PR)

## UC-V2OFF-04 · Achar a peça sem internet
- **Persona:** vendedora
- **Aceite:** Dado a lista guardada · Quando busca por nome, tamanho ou código · Então acha a peça da loja certa
- **Teste:** `tests/js/venda-sem-internet.test.tsx`
- **Regressão que defende:** caixa aberto sem ter o que vender
- **Status: ⬜** (contrato nasce neste PR)

## UC-V2OFF-05 · Aviso e fila na tela
- **Persona:** vendedora
- **Aceite:** Dado a queda · Quando volta · Então envia sozinho, mostra o que falhou e só tira da fila com confirmação
- **Teste:** `tests/js/venda-sem-internet.test.tsx`
- **Regressão que defende:** ninguém saber que há venda parada
- **Status: ⬜** (contrato nasce neste PR)

## UC-V2PIX-01 · Esperar o banco
- **Persona:** vendedora
- **Aceite:** Dado um Pix de 80,00 · Quando o banco confirma · Então a venda conclui uma vez só
- **Teste:** `tests/js/receber-pix-no-caixa.test.tsx`
- **Regressão que defende:** peça entregue sem o dinheiro
- **Status: ⬜** (contrato nasce neste PR)

## UC-V2PIX-02 · Pix sem venda
- **Persona:** vendedora
- **Aceite:** Dado um Pix igual já pago e sem venda · Quando abre a janela · Então pergunta se é deste cliente antes de cobrar outro
- **Teste:** `tests/js/receber-pix-no-caixa.test.tsx`
- **Regressão que defende:** cobrar duas vezes
- **Status: ⬜** (contrato nasce neste PR)

## UC-V2PIX-03 · Pix de outro dia
- **Persona:** vendedora
- **Aceite:** Dado um Pix pago e sem venda de três dias atrás · Quando abre a janela · Então ele é oferecido com a data; o de hoje, só com a hora
- **Teste:** `tests/js/receber-pix-no-caixa.test.tsx`
- **Regressão que defende:** Pix pago que some da lista em 24 horas
- **Status: ⬜** (contrato nasce neste PR)

## UC-GRADL-01 · A faixa acompanha a quantidade
- **Persona:** vendedora de atacado
- **Aceite:** Dado 12 peças do modelo a 10% (chave `pedido_por_grade`) · Quando tira uma · Então volta ao preço cheio; o preço que ela digitou fica e não declara faixa; promoção e faixa não se somam
- **Teste:** `tests/js/loja-atacado-e-clientes.test.tsx`
- **Regressão que defende:** 11 peças pelo preço de 12
- **Status: ⬜** (contrato nasce neste PR)

## UC-GRADL-02 · Digitar o pedido na grade
- **Persona:** vendedora de atacado
- **Aceite:** Dado a peça com tamanho e cor · Quando digita as quantidades · Então vê o total, a próxima faixa e o que não tem saldo, e as linhas entram na venda; reabrir traz o que já está nela
- **Teste:** `tests/js/loja-atacado-e-clientes.test.tsx`
- **Regressão que defende:** peça em dobro ao reabrir a grade
- **Status: ⬜** (contrato nasce neste PR)

## UC-SALDO-01 · Avisar antes de vender sem estoque
- **Persona:** vendedora
- **Aceite:** Dado 2 peças na loja · Quando a venda leva 3 · Então a linha avisa; com 2, não
- **Teste:** `tests/js/loja-aviso-sem-saldo.test.tsx`
- **Regressão que defende:** saldo negativo descoberto só na contagem
- **Status: ⬜** (contrato nasce neste PR)

## UC-SALDO-02 · Quando não avisar
- **Persona:** vendedora
- **Aceite:** Dado peça sem controle de estoque, linha antiga ou loja trocada depois da busca · Então não há aviso
- **Teste:** `tests/js/loja-aviso-sem-saldo.test.tsx`
- **Regressão que defende:** aviso falso no balcão
- **Status: ⬜** (contrato nasce neste PR)

## UC-VNUM-01 · Dois caixas fecham no mesmo instante e cada venda tem o seu número
- **Persona:** operador de caixa
- **Aceite:** Dado vários caixas da mesma empresa · Quando fecham vendas no mesmo instante · Então cada venda sai com um número só dela, em sequência · E a venda que não fecha devolve o número, sem deixar buraco · E nada do que já está gravado é renumerado
- **Teste:** `tests/Feature/Sells/NumeroDaVendaAoMesmoTempoTest.php`
- **Regressão que defende:** o contador lido antes da trava: seis caixas juntos gravavam 391 vendas com 191 números
- **Status: ⬜** (contrato nasce neste PR)

## UC-VNUM-02 · Saber quantas vendas antigas ficaram com número repetido
- **Persona:** dono da plataforma
- **Aceite:** Dado vendas já gravadas · Quando roda `php artisan sells:numeros-repetidos` · Então vê, por empresa, quantos números e quantas vendas se repetem, quantas nasceram com até um minuto uma da outra, a última e alguns exemplos · E não aparece nome de cliente nem valor, e nada é gravado
- **Teste:** `tests/Feature/Sells/NumeroDaVendaAoMesmoTempoTest.php`
- **Status: ⬜** (contrato nasce neste PR)

## UC-VNUM-03 · Dois caixas gravam no mesmo instante e nenhuma venda se perde
- **Persona:** operador de caixa
- **Aceite:** Dado três caixas da mesma empresa · Quando gravam no mesmo instante · Então as três vendas entram, com número próprio, estoque e pagamento certos · E se o banco ainda assim desfizer uma, a tela diz que outra pessoa gravou ao mesmo tempo e pede para tentar de novo, no lugar de "algo deu errado"
- **Teste:** `tests/Feature/Sells/NumeroDaVendaAoMesmoTempoTest.php` (lanes `sells-pest` e `simultaneas-mariadb-pest`, esta no banco da produção)
- **Regressão que defende:** no MariaDB 11.8, travar o contador depois da primeira leitura dá o erro 1020 e a venda do segundo caixa não grava; o MySQL dos testes não mostrava
- **Status: ⬜** (contrato nasce neste PR)

## UC-VNUM-04 · O mesmo orçamento convertido por duas pessoas juntas vira uma venda só
- **Persona:** vendedora
- **Aceite:** Dado um orçamento em aberto em dois computadores · Quando os dois o transformam em venda no mesmo instante, pelo botão Converter ou fechando pela edição · Então uma venda entra, o estoque baixa uma vez e sai um número só · E a segunda pessoa lê que outra acabou de gravar esta venda
- **Teste:** `tests/Feature/Sells/NumeroDaVendaAoMesmoTempoTest.php` (lanes `sells-pest` e `simultaneas-mariadb-pest`, esta no banco da produção)
- **Regressão que defende:** esperar a vez sem reler a situação: a segunda gravação seguia com o orçamento em aberto que tinha lido antes e baixava o estoque de novo
- **Status: ⬜** (contrato nasce neste PR)

## UC-SALDO-03 · Na Venda V3
- **Persona:** vendedora
- **Aceite:** Dado a janela de lançar o item · Quando a quantidade passa do saldo · Então diz se vai gerar saldo negativo ou se a venda não grava
- **Teste:** `tests/js/loja-aviso-sem-saldo.test.tsx`
- **Regressão que defende:** aviso perdido numa mudança da tela
- **Status: ⬜** (contrato nasce neste PR)

- 2026-12-25 · [W+C] defeitos do percurso da loja de roupa, casos UC-VLOJ em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`. **UC-VLOJ-712, 713, 714 e 723**: servidor lento segue o caminho normal de salvar, a venda guardada entra na hora da loja, salvar de novo não repete, e a grade mostra o saldo antes de digitar.

- 2026-12-28 · [W+C] sai o campo "Imposto do pedido"; a venda nova não soma imposto antigo ao total (ADR ARQ-0008).

<!-- US-SELL-088, pedido [W] 2026-12-28: "mostrar e avisar no PDV, sem bloquear. Isso deve ser configurado o default deve deixar passar". -->

## UC-S30 · O Ctrl+Enter grava o que está na tela `[V0]` `[must]`
- **Persona:** operador de caixa que fecha a venda sem tirar a mão do teclado.
- **Aceite:** Dado 1 peça de R$ 200,00 na venda · Quando mudo a quantidade para 3 e aperto Ctrl+Enter (⌘+Enter no Mac) · Então vai tudo igual ao botão "Salvar venda", com total de R$ 600,00 · E segurar a tecla grava uma vez só · E com uma janela aberta a tecla não grava a venda por baixo dela.
- **E** com o foco numa caixa de marcar ou numa lista ela grava do mesmo jeito.
- **E** vale no PDV, que é a mesma tela. Na edição, UC-SEDIT-56; na venda da gráfica, UC-V461.
- **Teste:** `tests/js/sells-atalho-de-gravar.test.tsx` — `UC-S30`.
- **Regressão que defende:** o atalho guardava a venda do momento em que ela ficou pronta para salvar, e mandava quantidade 3 com total de 1.
- **Status: 🧪**

## UC-S31 · O aviso diz o que foi salvo `[must]`
- **Persona:** vendedor.
- **Aceite:** Dado uma venda nova · Quando salvo como orçamento · Então o aviso é "Orçamento salvo com sucesso" · E como rascunho, "Rascunho salvo com sucesso" · E a venda segue "Venda adicionada com sucesso"
- **Teste:** `tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php` — `UC-S31`.
- **Status: ⬜** (contrato nasce neste PR)

## UC-S32 · No celular cada item é um quadro, sem rolar para o lado `[must]`
- **Persona:** vendedor no celular.
- **Aceite:** Dado um item na venda em 390 px · Quando confiro · Então quantidade, preço, desconto e subtotal aparecem com o nome, um abaixo do outro, e a lixeira fica no canto · E no computador segue a tabela. Vale também na compra.
- **Teste:** `tests/js/sells-atalho-de-gravar.test.tsx`.
- **Status: ⬜** (contrato nasce neste PR)

## UC-S33 · O Ctrl+Enter não grava no cliente de antes quando há um nome digitado `[must]`
- **Persona:** vendedor com pressa.
- **Aceite:** Dado o cliente digitado e não escolhido na lista · Quando aperto Ctrl+Enter · Então a tela avisa, volta para a busca e nada é gravado · E escolhido o cliente, ou apagado o texto, grava. Vale também na edição.
- **Teste:** `tests/js/sells-atalho-de-gravar.test.tsx` — `UC-S33`.
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-01 · Ver a peça reservada e vender mesmo assim (padrão)
- **Persona:** operador de caixa
- **Aceite:** Dado 10 no estoque da filial e 3 reservadas para outra OS · Quando a peça entra na venda · Então a linha mostra "7 disponíveis, 3 reservadas" · E ao vender 8 aparece o aviso, a venda grava e o saldo fica 2
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-02 · Empresa que não vende peça reservada
- **Persona:** dono da loja
- **Aceite:** Dado "Vender peça reservada" desligado e o mesmo estoque · Quando vende 8 · Então o servidor recusa dizendo o motivo, sem gravar venda nem mexer em saldo e lote · E vender 7 grava e deixa as 3 reservadas
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Regressão que defende:** trava só na tela, que a chamada direta ao servidor furaria
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-03 · Editar a venda com o bloqueio ligado
- **Persona:** operador de caixa
- **Aceite:** Dado uma venda de 5 já gravada, saldo 5 e 3 reservadas · Quando a edição sobe para 8 · Então é recusada e a linha segue em 5 · E salvar sem mudar, ou subir até 7, grava
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Regressão que defende:** venda antiga que não abre nem salva porque a peça foi reservada depois
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-04 · Orçamento que vira venda com o bloqueio ligado
- **Persona:** vendedor
- **Aceite:** Dado um orçamento de 8, saldo 10 e 3 reservadas para outra OS · Quando converte em venda · Então é recusado e continua orçamento · E, liberada a reserva, converte
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-05 · Faturar a OS que reservou a peça
- **Persona:** atendente da assistência
- **Aceite:** Dado a OS com 3 peças reservadas · Quando a venda dessa OS é feita · Então a reserva dela não aparece nem conta · E a reserva de outra OS continua contando
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Regressão que defende:** avisar o operador contra a própria OS
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-06 · A reserva da própria venda não conta
- **Persona:** operador de caixa
- **Aceite:** Dado um rascunho com reserva · Quando ele é aberto e finalizado · Então a reserva dele não conta · E a OS que tem o mesmo número da venda continua contando
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Regressão que defende:** confundir venda e OS pelo número
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-07 · O que não conta como reserva
- **Persona:** operador de caixa
- **Aceite:** Dado reserva de outra empresa, de outra filial ou já encerrada · Então nada aparece e a venda não é recusada
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Regressão que defende:** dado de uma empresa ou filial aparecendo em outra
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-08 · Sem reserva, tudo como antes
- **Persona:** operador de caixa
- **Aceite:** Dado peça sem reserva, com ou sem o bloqueio · Então a linha não mostra nada e "Vender sem estoque" segue valendo como antes
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-09 · Quem pode consultar
- **Persona:** dono da loja
- **Aceite:** Dado alguém sem acesso à filial, ou de outra empresa · Então a consulta volta vazia · E sem permissão de venda, 403
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-10 · Edição na tela clássica
- **Persona:** operador de caixa
- **Aceite:** Dado `/pos/{id}/edit` · Quando a linha tem peça reservada · Então mostra a mesma conta · E sem reserva a linha fica como antes
- **Teste:** `tests/Feature/Estoque/VendaDePecaReservadaTest.php`
- **Status: ⬜** (contrato nasce neste PR)

## UC-SRES-11 · O aviso na linha
- **Persona:** operador de caixa
- **Aceite:** Dado a linha com reserva · Quando a soma das linhas da mesma peça passa do disponível · Então aparece o aviso; até o disponível, só a conta · E carrinho vazio não consulta, trocar de loja descarta a resposta anterior e falha de rede não mostra nada
- **Teste:** `tests/js/peca-reservada.test.tsx`
- **Status: ⬜** (contrato nasce neste PR)
