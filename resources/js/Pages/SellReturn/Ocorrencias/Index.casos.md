---
casos: Index — ocorrências de devolução de venda · /vendas/devolucoes
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: valor e estoque da devolução passam por aqui; o saldo por item e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "criado em 2026-12-03 (ADR 0465, onda 1, passo 3); passo 4 trouxe UC-DVOC-10..16 (situação do pagamento, vale-troca, impressão, NF-e de devolução e menu); 2026-12-04 trouxe UC-DVOC-18 (aba Anteriores, só leitura); onda 2 (2026-12-04) refez UC-DVOC-10..12 e trouxe UC-DVOC-19..26 (NF-e de devolução por ocorrência). Veredito dos UCs segue o da lane Domain · Pest (MySQL); onda 3 (2026-12-08) trouxe UC-DVOC-27 e 28 (bloco Financeiro da gaveta: escolha gravada, reembolso ao cliente e "Reemitir boleto"), teste em DevolucaoFinanceiroOnda3Test; onda 4 (2026-12-08) trouxe UC-DVOC-29..31 (resolução por item, refação e Nota de Crédito na gaveta, documentos pendentes e cancelamento), teste em DevolucaoRefazerAbaterOnda4Test; pontos do Wagner (2026-12-09) trouxeram UC-DVOC-32 e 33 (aba Rastro), teste em DevolucaoRastroOnda4Test; comparação com o mercado (2026-12-09) trouxe UC-DVOC-34 (refação na OS do setor), teste em DevolucaoSetoresOnda4Test; onda 5 (2026-12-09) trouxe UC-DVOC-35 e 36 (aprovar pela gaveta e inspeção no recebimento), teste em DevolucaoAlcadaInspecaoOnda5Test; onda 5 · RMA (2026-12-09) trouxe UC-DVOC-37 (Fabricante (RMA) na gaveta), teste em DevolucaoRmaOnda5Test; relatório por causa (2026-12-10) trouxe UC-DVOC-38 (botão \"Por causa\" no cabeçalho), teste em DevolucaoPorCausaRelatorioTest; 2026-12-10 (PR #12201, [L+C]) revalidação G-6 só de espaçamento: cards, abas Todas/Anteriores e lista recuados 24px e linha em cima da barra das abas, nenhum UC muda"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6, ADR 0511): com o menu por ramo ligado na empresa, "Por causa", "RMA" e "Motivo → depósito"
saem do cabeçalho, porque já são abas no alto da tela. A faixa de estados só aparece quando há
mais de um. Sem a chave, os três botões e a faixa seguem onde estavam. Nenhum UC muda de regra. -->

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-DVOC-39; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Index — ocorrências de devolução de venda

<!-- REVALIDAÇÃO 2026-12-10 (G-6, relatório por causa): o cabeçalho ganha o botão "Por causa"
     (/vendas/devolucoes/por-causa, tela nova SellReturn/PorCausa, só leitura). Esse botão é a
     mudança desta tela, coberta pelo UC-DVOC-38 novo. Fora dele, a tabela e a gaveta não mudam:
     mesmas props e mesmas ações. UC-DVOC-01..37 intactos. -->

<!-- REVALIDAÇÃO 2026-12-09 (G-6, onda 5 · RMA, decisão do Luiz "rma OK"): a gaveta ganha o bloco
     "Fabricante (RMA)" (RmaDaGaveta) na ocorrência com item "Devolver": lista o que já foi ao
     fabricante (RMA-0001, estado, quantidade, link para o RMA) e, com a mercadoria recebida e algo
     ainda disponível, "Enviar ao fabricante" (fornecedor da empresa + quantidade até o disponível →
     POST /vendas/devolucoes/rma). A prop `detalhe` ganha `rma` e `acoes.rma`. O cabeçalho ganha o
     link "RMA" (/vendas/devolucoes/rma). Cancelar a ocorrência com item num RMA não cancelado é
     recusado (o estoque sairia duas vezes). UC-DVOC-01..36 intactos. Novo: UC-DVOC-37. -->

<!-- REVALIDAÇÃO 2026-12-09 (G-6, onda 5 · decisão do Luiz "8 pode fazer"): a gaveta ganha o bloco
     "Aprovação" no rascunho acima do limite da empresa (quem pediu e quando; "Aprovar devolução" só
     para o administrador ou quem tem `sell_return.aprovar`; aprovada mostra até quanto) e, na
     ocorrência aguardando o recebimento, o bloco "Inspeção no recebimento": o laudo de cada item vai
     com "Receber mercadoria"; obrigatória sem laudo desliga o botão. Cada item mostra o laudo dado.
     Novos: UC-DVOC-35 e 36. -->

<!-- REVALIDAÇÃO 2026-12-09 (G-6, comparação com o mercado, PR #12132): na gaveta, a Refação de uma
     venda que veio de OS da Oficina ou da Assistência técnica mostra "OS de garantia na Oficina"
     (número, situação e link para a OS) no lugar da OS de retrabalho da Produção e da venda em
     rascunho; o subtítulo cobrável diz "na própria OS". Cancelar a ocorrência cancela essa OS se ela
     não andou. Novo: UC-DVOC-34. UC-DVOC-07 ganha a ressalva da parcela agrupada. -->

<!-- REVALIDAÇÃO 2026-12-09 (G-6, decisão do Luiz no PR #12132): no bloco Financeiro da gaveta, a
     escolha "abater" mostra a parcela a pagar que a devolução gerou e, depois que o Financeiro agrupa,
     o grupo (G-0001) e o saldo; antes disso, "aguardando o agrupamento". Cancelar a ocorrência com a
     parcela agrupada é recusado até o Financeiro desfazer o grupo. A aba Rastro explica por que não há
     baixa nas parcelas da venda. UC-DVOC-28 muda (boleto da parcela agrupada). -->
<!-- REVALIDAÇÃO 2026-12-09 (G-6, onda 4 · pontos do Wagner): a gaveta ganha as abas Resumo e Rastro
     (RastroDaGaveta). O Rastro lista cada efeito (parte, motivo, causa, conta, valor, documento com
     link: NF-e, Nota de Crédito, OS com custo, título), as baixas no Financeiro feitas por esta
     ocorrência e o total por causa. O item mostra a parte ("parte 2 de 2") e a causa. A prop
     `detalhe` ganha `rastro`; nenhuma rota nova. UC-DVOC-01..31 intactos. Novos: UC-DVOC-32 e 33. -->
<!-- REVALIDAÇÃO 2026-12-08 (G-6, onda 4): a gaveta mostra a resolução de cada item (devolver,
refazer, abater com percentual e base), o abatimento no bloco Valor, a refação (OS de retrabalho com a
etapa e a venda nova em rascunho), a Nota de Crédito (ou "só no financeiro") e "Gerar documentos
pendentes" (`acoes.documentos`, POST /{ocorrencia}/documentos). "Receber mercadoria" agora também gera
a Nota de Crédito e a OS da ocorrência. UC-DVOC-01..28 intactos (mesmo payload, campos a mais).
Novos: UC-DVOC-29..31. -->

<!-- REVALIDAÇÃO 2026-12-08 (G-6, onda 3): a gaveta ganha o bloco "Financeiro" (FinanceiroDaGaveta): o que
a escolha da ocorrência gravou (crédito e validade, parcela a pagar, estorno, abatimento), as parcelas da
venda com "Reemitir boleto" e o reembolso ao cliente, que substitui o modal antigo "Pagar devolução" da
tela de contatos. `acoes.reembolsar` é novo. "Dar vale-troca" (UC-DVOC-14) segue igual. UC-DVOC-01..26
intactos (mesmo payload, só um campo a mais). Novos: UC-DVOC-27 e 28. -->

> **Fonte:** protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda) + ADR 0465.
>
> **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoVendaTelasContratoTest.php` — tenant 98 × vítima 99, `DatabaseTransactions`, conta à mão no cabeçalho.
> **Lane:** `Domain · Pest (MySQL)` — `.github/workflows/domain-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-DVOC-01 · Lista com abas por estado, KPIs e a ocorrência `[must]`
- **Aceite:** Dado uma devolução de 2 un × 10,00 concluída · Quando a visita Inertia abre `/vendas/devolucoes` · Então recebe `SellReturn/Ocorrencias/Index`, a aba "Concluída" conta 1, o KPI de valor do mês é 20,00 e a linha traz DV-xxxx, o motivo e 20,00.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-01`.
- **Status: 🧪**

## UC-DVOC-02 · Ocorrência de outra empresa não aparece nem aceita ação `[T0]` `[must]`
- **Aceite:** Dado uma ocorrência em rascunho no tenant 99 · Quando o usuário do 98 lista, abre `?ver=` e chama confirmar, receber, cancelar e excluir · Então não aparece, a gaveta vem vazia, cada ação responde 404 e nada muda no 99.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-02`.
- **Status: 🧪**

## UC-DVOC-03 · Sem permissão, 403 `[must]`
- **Aceite:** Dado usuário sem `access_sell_return` nem `access_own_sell_return` · Quando abre a lista, o registro, a configuração ou posta concluir · Então 403 e nada muda.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-03`.
- **Status: 🧪**

## UC-DVOC-04 · Aba filtra pelo estado e a busca pelo número `[must]`
- **Aceite:** Dado um rascunho e uma concluída · Quando escolhe a aba Rascunho · Então só rascunhos · Quando busca o número da concluída · Então só ela.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-04`.
- **Status: 🧪**

## UC-DVOC-05 · Gaveta com itens, motivo → destino e ações do estado `[must]`
- **Aceite:** Dado uma ocorrência aguardando o recebimento, motivo defeito, destino Avarias · Quando abre a gaveta · Então traz o item (2 un, "Defeito de fabricação", estoque) e as ações receber e cancelar, sem continuar/excluir.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-05`.
- **Status: 🧪**

## UC-DVOC-06 · Receber pela gaveta efetiva a ocorrência `[V0]` `[E0]` `[must]`
- **Aceite:** Dado uma ocorrência de 2 un aguardando · Quando recebe · Então estado concluída, estoque 5 → 7, devolvido 2, sell_return 20,00, R2/R3 sem divergência.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-06`.
- **Status: 🧪**

## UC-DVOC-07 · Cancelar exige motivo e desfaz tudo `[V0]` `[E0]` `[must]`
- **Aceite:** Dado uma ocorrência concluída de 2 un · Quando cancela sem motivo · Então 422 · Quando cancela com motivo · Então estado cancelada e estoque, devolvido e sell_return voltam exatamente ao antes · Com a parcela a pagar da devolução já agrupada no Financeiro, recusa até o Financeiro desfazer o grupo.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-07`.
- **Status: 🧪**

## UC-DVOC-08 · Só rascunho se exclui `[must]`
- **Aceite:** Dado um rascunho · Quando exclui · Então ele e os itens somem · Dado uma concluída · Quando tenta excluir · Então 422 e ela fica.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-08`.
- **Status: 🧪**

## UC-DVOC-09 · "Só as minhas" para access_own_sell_return `[must]`
- **Aceite:** Dado uma ocorrência criada por outro usuário da empresa · Quando quem só tem `access_own_sell_return` lista ou exclui · Então não vê e recebe 404; vê só a que criou.
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-09`.
- **Status: 🧪**

## UC-DVOC-10 · NF-e de devolução só aparece com a flag da empresa e permissão fiscal `[must]`
- **Aceite:** Dado uma ocorrência na gaveta · Quando `NFEBRASIL_DEVOLUCAO_PELA_VENDA` está desligada, a empresa não está na lista `_BIZ` ou o usuário não tem `fiscal.nfe.acoes` · Então a seção "NF-e de devolução" não aparece · Com as duas · Então aparece. (Era o UC-SRADD-10 do registro antigo; onda 2: a seção é da ocorrência, não da devolução da venda inteira.)
- **Teste:** `DevolucaoVendaGavetaNfeTest` — `UC-DVOC-10`.
- **Status: 🧪**

## UC-DVOC-11 · Quando a emissão seria recusada, a gaveta diz o motivo e não oferece o botão `[must]`
- **Aceite:** Dado uma ocorrência ainda não recebida · Então a seção diz que a nota sai depois do recebimento · Dado uma ocorrência recebida que a rota de emissão recusaria (ex.: a venda não tem NF-e autorizada) · Quando abre a gaveta · Então a seção mostra o motivo e não tem o botão "Emitir NF-e de devolução" · Se a última tentativa foi rejeitada pela SEFAZ · Então mostra o número e o motivo da rejeição. (Era o UC-SRADD-11.)
- **Teste:** `DevolucaoVendaGavetaNfeTest` — `UC-DVOC-11`.
- **Status: 🧪**

## UC-DVOC-12 · Quando dá para emitir, a gaveta oferece a prévia e o botão; com a nota emitida, mostra a nota `[must]`
- **Aceite:** Dado uma ocorrência recebida cuja venda tem NF-e autorizada · Quando abre a gaveta · Então a seção oferece "Ver prévia" e "Emitir NF-e de devolução" (`POST /vendas/devolucoes/{id}/nfe`) e mostra os avisos (nota da venda com menos de 24 h: cancele em vez de devolver; mais de 30 dias: fora do prazo de desistência) · Dado a nota já emitida · Então mostra número, série, situação e chave, sem o botão. (Era o UC-SRADD-12; onda 2.)
- **Teste:** `DevolucaoVendaGavetaNfeTest` — `UC-DVOC-12`.
- **Status: 🧪**

## UC-DVOC-13 · Situação do pagamento ao cliente na lista, no KPI e na gaveta `[must]`
- **Aceite:** Dado uma ocorrência de 2 × 10,00 recebida e um rascunho · Quando abre a lista · Então a recebida mostra "A pagar" (`due`), o rascunho não mostra pagamento e o KPI "A pagar ao cliente" conta 1 · Quando abre a gaveta · Então a devolução da venda traz total 20,00, pago 0, a pagar 20,00. (Vinha da lista antiga `/sell-return`.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-13`.
- **Status: 🧪**

## UC-DVOC-14 · Vale-troca pela gaveta, uma vez só `[V0]` `[T0]` `[must]`
- **Aceite:** Dado uma ocorrência recebida de 20,00 numa venda com cliente cadastrado (saldo 0) · Quando dá o vale-troca · Então o saldo do cliente vai a 20,00, a devolução fica paga e o botão some · Quando tenta de novo · Então 422 e o saldo fica 20,00 · Dado uma ocorrência do tenant 99 · Então 404 · Dado um rascunho · Então 422. (US-VEST-021; vinha do registro antigo.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-14`.
- **Status: 🧪**

## UC-DVOC-15 · Impressão da devolução da venda `[T0]` `[must]`
- **Aceite:** Dado uma ocorrência recebida · Quando abre a gaveta · Então há "Imprimir devolução", que imprime a devolução da venda pela rota `/sell-return/print/{id}` · Dado a devolução de uma venda do tenant 99 · Então a rota responde sem recibo (`success: 0`). (Vinha da lista antiga.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-15`.
- **Status: 🧪**

## UC-DVOC-16 · O menu abre a lista sem recarregar `[must]`
- **Aceite:** Dado o item "Devoluções" do menu de Vendas · Então ele aponta para `/vendas/devolucoes`, que está nas rotas Inertia do `LegacyMenuAdapter` (abre sem recarregar) · Quando alguém abre `/sell-return` ou `/sell-return/add/{venda}` (favorito, link antigo) · Então é levado à lista ou ao registro das ocorrências. (ADR 0465, decisão 8: sem flag.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-16`.
- **Status: 🧪**

## UC-DVOC-17 · Cancelar a devolução tira o vale-troca do saldo do cliente `[V0]` `[must]`
- **Aceite:** Dado uma ocorrência recebida de 20,00 com vale-troca dado (saldo do cliente 20,00) · Quando cancela a ocorrência · Então a devolução da venda some, o pagamento do vale some e o saldo do cliente volta a 0,00 (não sobe para 40,00). (US-VEST-021; ROTA LIVRE 2026-12-04: cancelar depois do vale somava o vale de novo.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-17`.
- **Status: 🧪**

## UC-DVOC-18 · Aba "Anteriores": a devolução antiga aparece como está, só para consulta `[V0]` `[T0]` `[must]`
- **Aceite:** Dado uma devolução de venda gravada antes das ocorrências (sem ocorrência que a use), com o desconto fixo da venda inteira herdado (20,00 − 90,00 = −70,00, "Pago") · Quando abre a aba "Anteriores" · Então ela aparece com −70,00 e "Pago", exatamente como está gravada, com o botão "Imprimir" · E nada é gravado (a devolução fica igual e nenhuma ocorrência nasce) · "Todas" não conta a anterior · Quando a venda ganha uma ocorrência · Então a devolução sai de "Anteriores" · A devolução antiga de outra empresa não aparece · Quem só tem `access_own_sell_return` vê só as que gravou. (Decisão do [F] em 2026-12-04: dado real de cliente não ganha linha nem muda; o backfill não roda na empresa com histórico real.)
- **Teste:** `DevolucaoVendaTelasContratoTest` — `UC-DVOC-18`.
- **Status: 🧪**

## UC-DVOC-19 · A NF-e da ocorrência declara os itens dela, pela fração da origem `[V0]` `[must]`
- **Aceite:** Dado a venda de 5 × 10,00 com NF-e autorizada (vProd 50,00, ICMS 18% = 9,00) e a ocorrência recebida de 2 un · Quando monta a NF-e · Então declara o item 1 com 2 un, vProd 20,00, vBC 20,00, vICMS 3,60, vNF 20,00, CFOP 5102 → 1202, finalidade 4, entrada, referência à origem no item (nItem 1) e não no cabeçalho, e o texto complementar cita a ocorrência e a nota (número, série, data, valor) · E montar não grava nada (estoque 7, devolvido 2, nenhuma linha em `nfe_emissoes`).
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVOC-19`.
- **Status: 🧪**

## UC-DVOC-20 · Emitir pela gaveta, uma vez só `[must]`
- **Aceite:** Dado a ocorrência recebida com a origem autorizada · Quando emite · Então o emissor recebe a nota uma vez, com a ocorrência no metadata, e a ocorrência passa a "com NF-e" · Quando já há nota valendo (autorizada ou a caminho) · Então a segunda tentativa recusa com o número da nota existente (422) e o emissor não é chamado de novo.
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVOC-20`.
- **Status: 🧪**

## UC-DVOC-21 · Recusas: sem nota, NFC-e desligada, contingência, cancelada, sem recebimento `[must]`
- **Aceite:** Dado a venda sem NF-e · Então "não tem NF-e (modelo 55) autorizada" · Dado a venda com NFC-e e a devolução de NFC-e desligada · Então diz que a de NFC-e ainda não está ligada · Dado a NFC-e em contingência · Então espera a autorização · Dado a nota cancelada · Então não cabe devolução · Dado a ocorrência aguardando o recebimento · Então a nota sai no recebimento.
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVOC-21`.
- **Status: 🧪**

## UC-DVOC-22 · Não declara duas vezes o mesmo item `[E0]` `[must]`
- **Aceite:** Dado que outra NF-e de devolução da mesma origem já declarou as 2 un que voltaram · Quando a ocorrência pede a nota das suas 2 un · Então recusa: declararia 4 de 2.
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVOC-22`.
- **Status: 🧪**

## UC-DVOC-23 · Ocorrência e nota de outra empresa não são achadas `[T0]` `[must]`
- **Aceite:** Dado uma ocorrência recebida do tenant 99 · Quando o 98 pede o plano, a prévia ou a emissão · Então "não encontrada nesta empresa" / 404 e nenhuma nota nova no 99.
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVOC-23`.
- **Status: 🧪**

## UC-DVOC-24 · Rotas fechadas sem a flag ou sem permissão fiscal `[must]`
- **Aceite:** Dado `NFEBRASIL_DEVOLUCAO_PELA_VENDA` desligada · Então prévia e emissão respondem 404 · Dado o usuário sem `fiscal.nfe.acoes` · Então 403.
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVOC-24`.
- **Status: 🧪**

## UC-DVOC-25 · Prévia da nota antes de emitir, sem gravar `[V0]` `[must]`
- **Aceite:** Dado a ocorrência recebida · Quando pede a prévia · Então vê itens (CFOP 1202), totais (nota 20,00), tipo de referência, texto complementar e o XML (ou o motivo de não montar) · E nada é gravado.
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVOC-25`.
- **Status: 🧪**

## UC-DVOC-26 · Devolução de NFC-e: destinatário é o cliente da venda, com assinatura no texto `[must]`
- **Aceite:** Dado a devolução de NFC-e ligada e a venda com NFC-e autorizada · Quando o cliente não tem endereço · Então recusa pedindo o endereço · Com CPF e endereço · Então a NF-e 55 sai para o cliente (CPF dele, não o documento da nota de origem), não contribuinte (indIEDest 9), operação interna, e o texto complementar cita a NFC-e e traz o campo de assinatura com RG e CPF.
- **Teste:** `DevolucaoNfePorOcorrenciaTest` — `UC-DVOC-26`.
- **Status: 🧪**

## UC-DVOC-27 · Reembolso ao cliente pela gaveta `[V0]` `[must]`
- **Aceite:** Dado a devolução de 20,00 recebida, sem parcela abatida · Quando abre a gaveta · Então "A pagar ao cliente" mostra 20,00 e "Devolver o dinheiro ao cliente" aparece (só com `sell.payments`) · Quando pede 25,00 · Então recusa · Quando registra 12,00 e depois 8,00 em dinheiro · Então sobra 0,00 e a devolução fica paga · Sem `sell.payments` · Então 403 e o botão some · O modal antigo do contato só aponta para a gaveta.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php` — `UC-DVOC-27` (com UC-FDEV-17).
- **Status: 🧪**

## UC-DVOC-28 · Parcela com boleto agrupada: avisar e "Reemitir boleto" `[must]`
- **Aceite:** Dado a parcela 2 com boleto de 15,00 · Quando a devolução escolhe "abater" · Então a parcela 2 não muda e não é marcada · Quando o Financeiro agrupa a parcela 2 com a parcela a pagar da devolução · Então a gaveta marca "boleto a reemitir" (15,00 → 0,00) · Quando clica "Reemitir boleto" · Então o boleto antigo é cancelado no banco, não há valor a cobrar em boleto e a marca sai · Com valor em aberto, o novo só sai com conta bancária ativa · Título de outra empresa ou de outra venda: 404.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php` — `UC-DVOC-28` (com UC-FDEV-18 e 19).
- **Status: 🧪**

## UC-DVOC-29 · Gaveta mostra a resolução, a refação e a Nota de Crédito `[must]`
- **Aceite:** Dado uma ocorrência que devolveu 1, refez 2 (cobrável) e abateu 20% de outro · Quando abre a gaveta · Então cada item diz a resolução ("Refazer 2 un → OS de retrabalho", "Abater 20% de 300,00"), o Valor traz o abatimento, a Refação lista a OS com a etapa e a venda nova em rascunho, e a Nota de Crédito aparece com número e situação (ou "só no financeiro" na venda sem NF-e).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php` — `UC-DVOC-29`.
- **Status: 🧪**

## UC-DVOC-30 · "Gerar documentos pendentes" refaz só o que falta `[must]`
- **Aceite:** Dado uma ocorrência efetivada cuja OS ou Nota de Crédito não saiu · Então `acoes.documentos` vem ligado · Quando clica "Gerar documentos pendentes" · Então só o que falta é criado (duas chamadas não criam duas OS nem duas vendas) · Ocorrência de outra empresa: 404.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php` — `UC-DVOC-30`.
- **Status: 🧪**

## UC-DVOC-31 · Cancelar desfaz a refação; Nota de Crédito valendo trava `[E0]` `[must]`
- **Aceite:** Dado a refação com a OS ainda aguardando liberação e a venda nova em rascunho · Quando cancela a ocorrência · Então a OS fica cancelada e a venda rascunho é excluída · Se a OS já foi liberada ou a venda nova foi finalizada · Então o cancelamento é recusado e nada muda · Com Nota de Crédito valendo · Então recusa pedindo para cancelar a nota no Fiscal antes.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php` — `UC-DVOC-31`.
- **Status: 🧪**

## UC-DVOC-32 · Aba Rastro: para onde foi cada valor `[V0]` `[must]`
- **Aceite:** Dado uma ocorrência efetivada que devolveu 3 placas (Produção) e abateu 10% do banner (Comercial) · Quando abre a gaveta na aba Rastro · Então aparecem as linhas do razão com conta e valor (300,00 em devolução de vendas, 50,00 em abatimento concedido), a baixa no Financeiro com o título e a observação "DV-…", o total por causa (Produção 300,00 · Comercial 50,00) e "confere" (soma = total da ocorrência).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRastroOnda4Test.php` — `UC-DVOC-32`.
- **Status: 🧪**

## UC-DVOC-33 · Rastro de outra empresa: 404 `[T0]` `[must]`
- **Aceite:** Dado uma ocorrência do tenant 99 · Quando o tenant 98 abre `?ver=` com o id dela · Então não recebe o detalhe nem o rastro, e o razão do 98 não ganha linha do 99.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRastroOnda4Test.php` — `UC-DVOC-33`.
- **Status: 🧪**

## UC-DVOC-34 · Refação na OS do setor: a gaveta mostra a OS de garantia `[E0]` `[must]`
- **Aceite:** Dado uma ocorrência de venda que veio de OS da Oficina, com 1 item refeito em garantia · Quando abre a gaveta · Então a Refação mostra "OS de garantia na Oficina", o número (OS-000NN), a situação (etapa) e o link `/oficina-auto/ordens-servico/{id}`; não lista OS da Produção nem venda em rascunho, e "Gerar documentos pendentes" não pede a OS de novo · Na Assistência técnica, o mesmo com o número da OS do reparo.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoSetoresOnda4Test.php` — `UC-DVREG-22` (a gaveta lê o mesmo `resumo` da refação). · tela: `tests/js/devolucao-onda4-setores.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVOC-35 · Aprovar a devolução acima do limite pela gaveta `[E0]` `[T0]` `[must]`
- **Aceite:** Dado um rascunho de 200,00 com o limite de 150,00 e a aprovação pedida · Quando o administrador abre a gaveta · Então vê "Passa do limite de 150,00 ... Pedida em dd/mm/aaaa" e "Aprovar devolução" · Quando aprova · Então a aprovação vale até 200,00 e quem registrou conclui · Quem não aprova não vê o botão (e o POST aprovar devolve 422) · O administrador de outra empresa recebe 404 · Aprovada, a gaveta mostra "Aprovada em ... até 200,00".
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoAlcadaInspecaoOnda5Test.php` — `UC-DVOC-35`. · tela: `tests/js/devolucao-onda5-alcada-inspecao.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVOC-36 · Receber pela gaveta com o laudo da inspeção `[E0]` `[must]`
- **Aceite:** Dado a inspeção obrigatória e uma ocorrência aguardando o recebimento de 1 placa (estoque 20) · Quando recebe sem laudo · Então 422 e estoque 20 · Quando o laudo aponta para um item que não é desta ocorrência · Então 422 e estoque 20 · Quando recebe com "Conforme" e a observação "Lacre ok" · Então recebe (20 + 1 = 21) e a gaveta mostra "Inspeção: Conforme · Lacre ok" no item · Avariado vai para Perdas (como no UC-DVREG-25).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoAlcadaInspecaoOnda5Test.php` — `UC-DVOC-36`. · tela: `tests/js/devolucao-onda5-alcada-inspecao.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVOC-37 · Enviar ao fabricante (RMA) pela gaveta `[E0]` `[T0]` `[must]`
- **Narrativa:** O atendente recebeu de volta 2 placas com defeito de fábrica. Na gaveta da devolução, o bloco "Fabricante (RMA)" mostra que nada foi ao fabricante; ele clica "Enviar ao fabricante", escolhe o fornecedor e abre o RMA com as 2. Depois a gaveta mostra "RMA-000N · Aberto · 2 un" e não oferece mais o botão.
- **Aceite:** Dado a DV-x efetivada com 2 P no local L (estoque 22) e o fornecedor F da empresa · Quando abre a gaveta · Então `rma.itens[0]` tem disponível 2, `acoes.rma` ligado e F na lista de fornecedores (o fornecedor de outra empresa não aparece) · Quando abre o RMA de 2 · Então o estoque segue 22, a gaveta mostra o RMA no item (em RMA 2, disponível 0) e `acoes.rma` desligado · Na tela, a quantidade vem com o disponível e acima dele é barrada · Cancelar a DV-x com o item no RMA: 422 citando o RMA (estoque 22).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoRmaOnda5Test.php` — `UC-DVOC-37` (e UC-RMA-08 para o cancelamento). · tela: `tests/js/devolucao-onda5-rma.test.tsx` (Vitest).
- **Status: 🧪**

## UC-DVOC-38 · Abrir o relatório por causa pela lista `[should]`
- **Narrativa:** O gerente está na lista de devoluções e quer ver o mês inteiro por causa (Produção, Arte, Comercial, Transporte, Cliente). Clica "Por causa" no cabeçalho e cai no relatório do mês atual.
- **Aceite:** Dado a lista de devoluções · Quando olha o cabeçalho · Então o botão "Por causa" leva a `/vendas/devolucoes/por-causa` · Quando abre essa rota com a mesma permissão da lista · Então 200 com o relatório do mês (casos em `SellReturn/PorCausa/Index.casos.md`).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoPorCausaRelatorioTest.php` — `UC-DVOC-38`. · tela: `tests/js/devolucao-por-causa.test.tsx` — `UC-DVOC-38`.
- **Status: 🧪**

## UC-DVOC-39 · Depois das 21h, o reembolso é registrado com a data de hoje `[V0]` `[must]`
- **Persona:** quem devolve o dinheiro ao cliente à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando registro o reembolso pela gaveta · Então a data sugerida, o máximo e a data enviada são 20/12.
- **Teste:** `tests/js/devolucoes-hoje-no-fuso-do-brasil.test.tsx` — `UC-DVOC-39` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-DVOC-40 · A gaveta mostra por que a devolução saiu acima do valor pago `[V0]` `[must]`
- **Persona:** quem confere as devoluções depois (dono, financeiro).
- **Aceite:** Dado uma devolução concluída com desconto menor que o da venda e o motivo "troca pelo preço da etiqueta" · Quando abro a gaveta · Então, abaixo do Valor, aparece "Devolveu mais que o valor pago: troca pelo preço da etiqueta · <quem registrou>". Sem motivo gravado, a linha não aparece.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoDescontoDaVendaTest.php` — `UC-DVOC-40` (lane Domain · Pest MySQL); a tela em `tests/js/devolucao-gaveta-motivo-desconto.test.tsx` (Vitest).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.
