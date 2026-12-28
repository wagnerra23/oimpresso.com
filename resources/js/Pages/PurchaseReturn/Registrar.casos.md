---
casos: Registrar — devolução de compra (ocorrência DC) · /purchase-return/nova · /purchase-return/compra/{compra}
irmaos: Registrar.charter.md (lei) · Registrar.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: estoque e valor da devolução ao fornecedor passam por aqui; o saldo por item, a nota certa e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-28"
last_run_ci: "criado em 2026-12-10 (onda 5 do roteiro Devolução V3.2, ADR 0465 item 11). Veredito dos UCs segue o da lane Domain · Pest (MySQL), teste em tests/Feature/Domain/Devolucao/DevolucaoCompraOnda5Test.php."
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-DCREG-23; os demais UCs não mudam. -->

<!-- REVALIDAÇÃO 2026-12-14 (G-6, onda 9 · desvios): com a chave DEVOLUCAO_DESVIOS ligada, o pé da seção 1
     (na busca da nota e na compra escolhida) ganha "Não é devolução?", que troca o corpo da seção 1 e a
     lateral pelo painel no modo compra (SellReturn/_components/desvios.tsx). Só informa: os itens digitados
     continuam lá ao voltar, nada é gravado. Com a chave desligada a prop `desvios` é null e a tela segue igual:
     UC-DCREG-01..21 intactos. Novo: UC-DCREG-22, teste em tests/Feature/Domain/Devolucao/DesviosOnda9Test.php. -->

<!-- REVALIDAÇÃO 2026-12-14 (G-6, correções da onda 7): Registrar.tsx: limite da linha pelo local de saída (saldo_outro_local), prévia com os locais e o texto do acerto na compra com NF-e. Com a chave da onda 7
     desligada, `expedicao` é null, o limite é o saldo de antes e o corpo da prévia é o mesmo. -->

<!-- REVALIDAÇÃO 2026-12-11 (G-6, onda 6 do roteiro Devolução V3.2, "Compras: NF-e de devolução de
     compra"): o Registrar.tsx ganhou o painel "NF-e de devolução" (_components/PainelNfeRegistro.tsx, prop
     adiada `fiscal`) atrás da flag NFEBRASIL_DEVOLUCAO_COMPRA e da permissão fiscal.nfe.acoes. Com a flag
     desligada `fiscal` é null, o painel não aparece e a gravação manda o mesmo corpo de antes:
     UC-DCREG-01..09 seguem valendo. Novos: UC-DCREG-10..11, teste em
     tests/Feature/Domain/Devolucao/DevolucaoCompraOnda6Test.php. -->

<!-- REVALIDAÇÃO 2026-12-11 (G-6, onda 7 do roteiro Devolução V3.2, "Compras: expedição e conta a
     pagar"): o Registrar.tsx ganhou a coluna "Sai de" (local de saída por item) e o bloco "Financeiro"
     (_components/AcertoFinanceiroCompra.tsx: abater, receber do fornecedor ou crédito), atrás da chave
     COMPRAS_DEVOLUCAO_EXPEDICAO (desligada por padrão). Com a chave desligada a prop `expedicao` é null,
     a coluna e o bloco não aparecem, a gravação manda o mesmo corpo de antes e o servidor ignora
     `locais` e `financeiro`: UC-DCREG-01..11 seguem valendo. Novos: UC-DCREG-12..15, teste em
     tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php. -->

# Casos de Uso & Aceite — Registrar — devolução de compra

> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.
> Conta à mão de todos os números: docblock do teste (compra de 10 un × 12,50, estoque 50).

## UC-DCREG-01 · Achar a nota pela chave ou pelo número · `[T0]`
- **Persona:** o comprador com a NF-e do fornecedor na mão (ou o número dela) e mercadoria para devolver.
- **Aceite:** Dado uma compra com a chave de entrada · Quando busco pela chave (44 dígitos) ou pelo número da nota ·
  Então a nota aparece com o número, a série e a compra ligada · E a tela de registro da compra mostra a nota · E a
  chave e o número de uma nota de outra empresa não acham nada.
- **Status: 🧪**

## UC-DCREG-02 · Ligar a nota à compra lançada à mão · `[T0]`
- **Aceite:** Dado uma compra sem nota · Quando ligo uma chave cujo CNPJ não é o do fornecedor · Então é recusado e
  nada é gravado · E com o CNPJ do fornecedor a chave é gravada na compra · E a mesma chave não vai para outra compra
  · E a compra de outra empresa é 404.
- **Status: 🧪**

## UC-DCREG-03 · Ler o XML da nota
- **Aceite:** Dado o XML de uma NF-e emitida para a empresa · Quando importo · Então a tela mostra a nota e as compras
  do mesmo fornecedor sem nota · E, com a entrada por XML desligada, nada é guardado e vem o aviso · E XML emitido para
  outro CNPJ é recusado.
- **Status: 🧪**

## UC-DCREG-04 · Várias devoluções parciais, até o saldo · `[valor]` `[estoque]`
- **Aceite:** Dado a compra de 10 un × 12,50 e estoque 50 · Quando concluo 3 un e depois 2 un · Então são duas DC
  (37,50 e 25,00) · E o estoque vai 50 → 47 → 45, o devolvido da linha vai a 5 e a devolução da compra soma 62,50,
  uma só, no local da compra · E a tela mostra saldo 5 e "já voltou" com as duas DC.
- **Status: 🧪**

## UC-DCREG-05 · Acima do saldo, o servidor recusa · `[estoque]`
- **Aceite:** Dado saldo 10 · Quando peço 11 · Então 422 e nada muda · E depois de devolver 3, pedir 8 (saldo 7) é
  recusado na gravação e na prévia.
- **Status: 🧪**

## UC-DCREG-06 · Rascunho no servidor, com o mesmo número · `[valor]` `[estoque]`
- **Aceite:** Dado um rascunho de 4 un · Então o estoque, o devolvido e o valor não mudam e a prévia mostra 50,00 · E
  salvar de novo com 1 un mantém o número, com 1 item · E `?rascunho=` retoma · E concluir o rascunho mantém o número
  e tira 1 un do estoque.
- **Status: 🧪**

## UC-DCREG-07 · A devolução de antes entra na soma · `[valor]` `[estoque]`
- **Aceite:** Dado uma devolução de 2 un gravada pela tela antiga (25,00) · Quando salvo um rascunho e concluo 3 un pela
  tela nova · Então a de antes vira uma ocorrência "legado" com os mesmos 2 un e 25,00, sem mexer no estoque · E a
  devolução da compra fica 62,50, o devolvido 5 e o estoque 45.
- **Status: 🧪**

## UC-DCREG-08 · Atrás da flag, e só a compra da empresa · `[T0]`
- **Aceite:** Dado a flag desligada · Quando abro as telas novas · Então voltam para a lista e para o formulário antigos
  e gravar é 403 · E com a flag ligada o "Devolver" antigo (`/purchase-return/add/{id}`) leva à tela nova, e
  `?legacy=1` ainda abre o formulário antigo · E a compra de outra empresa é 404 no registro, na gravação e na prévia,
  e a linha de outra empresa não entra na minha compra.
- **Status: 🧪**

## UC-DCREG-09 · "Devolver ao fornecedor" só quando dá para devolver
- **Aceite:** Dado a lista de compras · Então a compra recebida com algum item com saldo traz `pode_devolver` · E,
  depois de devolver tudo, não traz mais. O menu de /compras e o botão da compra seguem a mesma regra, com
  `purchase.update` (antes "Reembolso de compra" aparecia sem permissão e sumia depois da primeira devolução).
- **Status: 🧪**

## UC-DCREG-10 · Compra com NF-e importa o XML; compra sem nota só faz os lançamentos
- **Persona:** o comprador que vai devolver e precisa que a nota de devolução saia certa.
- **Aceite:** Dado a compra ligada à NF-e do fornecedor sem o XML guardado · Quando abro o registro · Então o painel pede
  o XML · E o XML de outra nota, de outro destinatário ou não autorizado é recusado sem guardar nada · E o XML certo é
  guardado e o painel mostra o regime, os parâmetros e o item da nota de cada linha · E a compra sem nota conclui a
  devolução (o estoque sai) sem NF-e de devolução (decisão do Luiz, 2026-12-11).
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda6Test.php` (teste `UC-DCREG-10`).
- **Status: 🧪**

## UC-DCREG-11 · "Emitir a NF-e ao concluir" · `[estoque]`
- **Aceite:** Dado a compra com o XML guardado · Quando concluo com "Emitir a NF-e ao concluir" · Então a nota da
  ocorrência nova vai ao emissor · E se a SEFAZ recusar, a devolução fica salva (o estoque saiu) e a resposta traz o
  motivo; a nota sai depois pela gaveta · E sem a permissão fiscal os parâmetros mandados são ignorados.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda6Test.php` (testes `UC-DCREG-11` e `UC-DEVC-12`).
- **Status: 🧪**

## UC-DCREG-12 · Cada item sai do local escolhido; sem nota, sai ao concluir · `[T0]` `[estoque]`
- **Persona:** o estoquista que separou a peça no local "garantia" para devolver ao fornecedor.
- **Aceite:** Dado a compra sem NF-e do fornecedor, lançada no local L, e a mercadoria no local G · Quando concluo 16 un
  saindo de G · Então G vai de 20 a 4, L não muda e a devolução já nasce "Expedida" · E a gaveta diz o local de saída
  de cada item · E cancelar devolve ao local G · E um local de outra empresa é recusado sem gravar nada · E com a
  chave desligada o local pedido é ignorado e o estoque sai do local da compra, como antes.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (testes `UC-DCREG-12`).
- **Status: 🧪**

## UC-DCREG-13 · Abater no que falta pagar da compra · `[valor]`
- **Persona:** o financeiro que ainda não pagou a compra e combinou com o fornecedor descontar a devolução.
- **Aceite:** Dado a compra de 1.000,00 com a parcela a pagar em aberto · Quando concluo a devolução de 200,00 com
  "Abater" · Então nasce uma parcela a receber de 200,00 (compensação, hoje) e a parcela da compra continua 1.000,00 ·
  E o extrato do fornecedor diz 800,00, igual ao Financeiro (1.000,00 − 200,00; agrupadas, uma parcela de 800,00 a
  pagar) · E cancelar antes de agrupar cancela a parcela a receber · E depois de agrupada a devolução não cancela.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (teste `UC-DCREG-13`).
- **Status: 🧪**

## UC-DCREG-14 · O fornecedor devolve o dinheiro (conta a receber) · `[valor]`
- **Aceite:** Dado a compra já paga · Quando concluo a devolução de 200,00 com "Fornecedor devolve o dinheiro", PIX,
  vencimento daqui a 5 dias · Então nasce a conta a receber de 200,00 com essa forma e esse vencimento · E o extrato
  diz que o fornecedor deve 200,00, igual ao Financeiro · E sem forma, ou com vencimento no passado, é recusado · E
  "Abater" é recusado quando a compra não tem parcela a pagar em aberto · E cancelar cancela a conta a receber.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (teste `UC-DCREG-14`).
- **Status: 🧪**

## UC-DCREG-15 · Crédito com o fornecedor · `[valor]`
- **Aceite:** Dado a compra de 1.000,00 a pagar · Quando concluo a devolução de 200,00 com "Crédito com o fornecedor" ·
  Então o saldo com o fornecedor vai de 0 a 200,00 (não vence: "a regra é deles") e a parcela de 1.000,00 continua ·
  E o extrato diz 1.000,00, igual ao Financeiro · E com o crédito já usado a devolução não cancela · E com o crédito
  inteiro cancelar tira o crédito.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (teste `UC-DCREG-15`).
- **Status: 🧪**

## UC-DCREG-16 · Sair de outro local mantém saldo e lotes certos nos dois · `[estoque]`
- **Persona:** o estoquista que devolve a peça separada no local "garantia" de uma compra lançada no local da loja.
- **Aceite:** Dado 80 un compradas em L e 20 transferidas para G · Quando concluo 16 un saindo de G · Então nasce a
  transferência de 16 de G para L, G fica com 4 e L com 60, no saldo físico e nos lotes · E as 60 de L podem ser vendidas ·
  E cancelar devolve as 16 a G, mesmo que L já tenha vendido tudo · E sem saldo em G a devolução é recusada sem gravar nada.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (testes `UC-DCREG-16`).
- **Status: 🧪**

## UC-DCREG-17 · O desconto do total da compra volta na proporção · `[valor]`
- **Persona:** o financeiro que negociou 10% no total da compra e não pode cobrar do fornecedor mais do que pagou.
- **Aceite:** Dado a compra de 1.000,00 com 10% (900,00) · Quando devolvo 200,00 de itens · Então a prévia, a devolução
  e a parcela valem 180,00, e o extrato e o Financeiro dizem 720,00 · E com desconto fixo e imposto, devolver tudo em
  duas vezes dá o total da compra.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (testes `UC-DCREG-17`).
- **Status: 🧪**

## UC-DCREG-18 · Material já usado na produção não volta ao fornecedor · `[estoque]`
- **Aceite:** Dado 80 un compradas e 70 consumidas na produção · Quando devolvo 16 · Então é recusado (sobram 10), sem
  gravar nada · E devolver 10 é aceito.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (teste `UC-DCREG-18`).
- **Status: 🧪**

## UC-DCREG-19 · Peça em garantia de uma compra já toda vendida · `[T0]` `[estoque]` `[valor]`
- **Persona:** o estoquista com a peça que o cliente devolveu por defeito, guardada no local "garantia".
- **Aceite:** Dado 80 un compradas em L e todas vendidas, e 20 un em G · Quando devolvo 16 un saindo de L · Então é
  recusado e a mensagem manda escolher o local onde a peça está · E saindo de G é aceito: G fica com 4, no saldo e nos
  lotes, L continua com 0 nos dois, e o custo das vendas antigas não muda · E cancelar volta tudo ao que era, lote por
  lote · E passar de 80 devolvidas é recusado.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (testes `UC-DCREG-19`).
- **Status: 🧪**

## UC-DCREG-20 · Frete, IPI e ST da compra voltam no acerto, na proporção · `[valor]`
- **Persona:** o financeiro que pagou frete, IPI e ST ao fornecedor e devolve parte da mercadoria.
- **Aceite:** Dado a compra de 1.000,00 em itens com frete 60,00 e despesas de IPI 50,00 e ST 40,00 (1.150,00) · Quando
  devolvo 200,00 de itens · Então a prévia, a devolução e a parcela valem 230,00, e o extrato e o Financeiro dizem
  920,00 · E com desconto e imposto, devolver tudo em três vezes dá o total da compra · E cancelar volta ao que era ·
  E com a chave da onda 7 desligada o valor é o dos itens.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (testes `UC-DCREG-20`).
- **Status: 🧪**

## UC-DCREG-21 · Escolher se o frete volta na devolução · `[valor]`
- **Persona:** o financeiro cujo fornecedor devolve a mercadoria e os impostos, mas não o frete.
- **Aceite:** Dado a compra de 1.150,00 (itens 1.000,00, frete 60,00, IPI 50,00 e ST 40,00) · Quando devolvo 200,00 de
  itens sem o frete · Então a prévia e a devolução valem 218,00 · E a gaveta diz que o frete não volta · E sem
  responder, o frete volta (230,00) · E o rascunho guarda a escolha · E compra sem frete não mostra a pergunta.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoCompraOnda7Test.php` (teste `UC-DCREG-21`).
- **Status: 🧪**

## UC-DCREG-22 · "Não é devolução?" no modo compra · `[should]`
- **Persona:** o comprador que vai mandar a peça com defeito ao fornecedor na garantia, ou um equipamento para conserto fora, e ia lançar como devolução.
- **Aceite:** Dado a chave DEVOLUCAO_DESVIOS ligada para a empresa · Quando clico em "Garantia com troca de peça" · Então a seção 1 diz que a garantia do fornecedor não desfaz a compra (a peça com defeito vai em CFOP 5.949, a nova entra em 1.949) e "Abrir garantia" vem cinza · E em "Conserto, industrialização, demonstração, comodato" aparecem as mesmas 5 operações da venda com os CFOPs do lado da empresa (conserto 5.915 → 1.916, industrialização 5.901 → 1.902/1.903 + 1.124, demonstração recebida 1.912 → 5.913, comodato recebido 1.908 → 5.909, consignação recebida 1.917 → 5.918) · E todos os "Abrir" vêm cinza com "Ainda não existe no sistema." (a OS de reparo, o contrato recorrente e a consignação de Vendas são do lado do cliente) · E a lateral diz "Compra original: continua valendo" · E abrir o painel não grava nada. Com a chave desligada o painel não aparece.
- **Teste:** `tests/Feature/Domain/Devolucao/DesviosOnda9Test.php` (teste `UC-DCREG-22`).
- **Status: 🧪**

## UC-DCREG-23 · Depois das 21h, o fornecedor pode devolver o dinheiro ainda hoje `[V0]` `[must]`
- **Persona:** quem devolve a compra à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando escolho receber do fornecedor · Então o campo aceita 20/12 como vencimento (antes o mínimo era 21/12).
- **Teste:** `tests/js/devolucoes-hoje-no-fuso-do-brasil.test.tsx` — `UC-DCREG-23` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-DCREG-24 · Abater diz o que vai acontecer, e na empresa que ligou a regra desconta na hora `[valor]` `[must]`

- **Aceite:** Dado uma compra de 300,00 em aberto e a regra `acerto_da_devolucao` ligada na empresa · Quando devolvo 20,00 e escolho abater · Então a tela diz que desconta do que falta pagar, e ao concluir fica uma conta só, de 280,00. Cancelar a devolução volta a 300,00. Sem a regra, o Financeiro agrupa à mão, como antes.
- **Teste:** `tests/js/devolucoes-hoje-no-fuso-do-brasil.test.tsx` · `tests/Feature/Estoque/AcertoEHoraDasComprasTest.php` (UC-SUPRI-65, UC-SUPRI-66 e UC-SUPRI-67).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Compra com sub-unidade (caixa com 12): quantidade digitada na unidade da linha, convertida no servidor.
- [BACKLOG] Guardar o XML pela entrada por XML (`nfebrasil.entrada_xml_enabled` ligada) e ligar a nota guardada.

- [BACKLOG] Peça de volta no mesmo local da compra, com a compra já consumida por outras vendas: segue recusada pelo
  saldo da compra (só o local separado da garantia é aceito).
- [BACKLOG] Uma mesma linha saindo de dois locais: hoje cada linha tem um só local de saída.
- [BACKLOG] Compra com lote, validade ou número de série: a tela não mostra nem deixa escolher o lote que sai.

## Trilha do tempo
- 2026-12-14 · [W+C] UC-DCREG-21 (escolher se o frete volta na devolução).
- 2026-12-14 · [W+C] UC-DCREG-20 (frete, IPI e ST lançados na compra entram no acerto, na proporção).
- 2026-12-14 · [W+C] UC-DCREG-19 (peça em garantia de compra já toda vendida; saiu do backlog).
- 2026-12-14 · [W+C] UC-DCREG-16..18 (saída por outro local com transferência; desconto do total proporcional; material usado na produção fora do saldo).
- 2026-12-10 · [F+C] criado com a onda 5 do roteiro "Devolução V3.2 em produção".
- 2026-12-11 · [F+C] UC-DCREG-10..11 (onda 6: painel da NF-e de devolução de compra).
- 2026-12-11 · [F+C] UC-DCREG-12..15 (onda 7: local de saída por item e acerto no Financeiro).
- 2026-12-14 · [F+C] UC-DCREG-22 (onda 9: painel "Não é devolução?" no modo compra, chave DEVOLUCAO_DESVIOS desligada).
