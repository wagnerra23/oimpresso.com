---
date: "2026-12-11"
topic: "Auditoria de usabilidade de Vendas pelo ângulo 'o que gera pergunta ao suporte'"
authors: ["W", "C"]
outcomes:
  - "355 conversas reais de suporte com palavras de venda classificadas (12 meses, biz=1): 304 com tema, nota fiscal em 65%"
  - "Telas de Vendas, Devolução e Pedidos auditadas: 22 achados A, 35 M, 10 B, com arquivo:linha"
  - "Achados A mais graves conferidos pessoalmente no código: lote de NF-e simulado com protocolo aleatório, rejeição exibida como sucesso, venda de balcão salva como fiado"
  - "7 riscos de VALOR/ESTOQUE (Tier 0) — não corrigidos; seção de particularidades brasileiras a pedido do [W]"
---

# Auditoria de usabilidade de Vendas — "não gerar pergunta ao suporte" — 2026-12-11

## TL;DR

Nota fiscal domina os chamados de venda (65%). Na tela web, o lote de NF-e é simulado, a rejeição aparece
como sucesso e o modal de NF-e mostra dados zerados; cancelar venda está escondido em "Pipeline FSM" e
pedido não vira venda. 7 riscos de valor/estoque listados, nada corrigido.

## Contexto

Pedido do [W]: auditoria de usabilidade dos 8 módulos do núcleo, uma sessão por módulo; esta é Vendas.
Acréscimo do [W] no meio da sessão: lente própria de **particularidades brasileiras** (§6).

Código auditado: `origin/main` em `bb76769ab9`, só leitura. Nada foi editado.

## 1. Método

| Lado | Fonte | Como |
|---|---|---|
| Chamados | `messages` + `conversations` do WhatsApp de suporte (biz=1), inbound, 2025-12-11 → 2026-12-11 | filtro por palavra (venda, PDV, cupom, nota, NFC, NF-e, rejeição, desconto, troca, devolução, cancelar, estoque, preço, caixa) → 2.616 mensagens / 355 conversas → classificação por conversa (regras + conferência de amostra; números ±10%) |
| Telas | `resources/js/Pages/Sells/**`, `SellReturn/**`, `SalesOrder/**` + drawers + `SellController`, `SaleFsmActionController`, `SellReturnController`, `SalesOrderController`, `Modules/NfeBrasil/.../NfeEmissaoController` | 3 revisores em paralelo (criar/editar/PDV · lista/detalhe/fiscal/cancelar · devolução/pedidos), rubrica do pedido; achados A principais conferidos no código pela sessão |

Persona: Larissa (`memory/clientes/rota-livre/personas/larissa.yml`) — não técnica, pressa, 1280px.

**Contexto que muda a prioridade:** `/sells/create` só abre `Sells/Create` (V2) com a flag
`useV2SellsCreate` ligada para a empresa (`SellController.php:1129-1132`); a V3 vem de
`SellsV3Controller.php:87` e foi auditada só por busca de padrões. `Pos/Index` é só a lista do PDV.

**Limitação:** só 12 das 304 conversas citam explicitamente o sistema web; 15 têm vocabulário do
Delphi legado; ~90% falam só "o sistema". Os chamados dizem **quais dúvidas as telas novas
precisam evitar**, não medem defeito das telas web. O export (com PII) ficou só no scratchpad da
sessão, nunca no git.

## 2. O que gera chamado hoje (304 conversas com tema; uma conversa pode ter mais de um)

| # | Tema | Conversas | Exemplo parafraseado | Tela web correspondente |
|---|---|---|---|---|
| 1 | Nota (NF-e/NFC-e/NFS-e): não emite, rejeitada, XML, certificado, numeração | 231 | não consegue finalizar a nota, erro ou nota duplicada; pede XML do mês | Sells/Show › FiscalSection · VdNfeEmitModal · lote |
| 2 | Cancelar venda ou nota | 95 | nota cancelada mas a venda segue no contas a receber | SaleSheet › "Pipeline FSM" |
| 3 | Devolução/troca (inclui NF de devolução) | 68 | não sabe preencher tributos da nota de devolução | SellReturn/Ocorrencias |
| 4 | Consultar venda antiga / relatório | 59 | "antes eu via em Consultar vendas, onde vejo agora?" | Sells/Index (visão salva) |
| 5 | Orçamento/pedido/OS → venda; duplicar | 43 | não consegue duplicar orçamento ou venda | SalesOrder/Index |
| 6 | Estoque errado/negativo/bloqueio | 37 | aviso de estoque mínimo impede faturar | Create (busca de produto) |
| 7 | Cupom/impressora/recibo | 34 | impressão parou de mostrar dado; nota à vista não imprime | SaleSheet › imprimir |
| 8 | Preço/tabela de preço | 29 | tabela por cliente, mas a venda mostra todos os produtos | Create |
| 9 | Caixa/fechamento do PDV | 21 | diferença entre caixas; como abrir o caixa | (fora do escopo desta auditoria) |
| 10 | Desconto | 18 | quer acréscimo que não apareça na nota | Create (desconto do pedido) |
| 11 | Venda a prazo/parcelada | 10 | erro ao confirmar parcelas; não exclui parcela | Create (pagamento) |
| 12 | Cliente na venda | 7 | aviso (sem bloquear) quando cliente passa do limite em aberto | Create (cliente) |

Descartes: ~36 de fato (pesquisa de satisfação, robôs de terceiros, rede/login, "trocar" genérico) +
~15 que eram dúvida de nota/caixa não pegas pela regra.

## 3. Cruzamento chamado × tela — onde a tela nova repete a dúvida antiga

| Tema (conversas) | O que a tela web faz hoje | Sev. |
|---|---|---|
| 1 Nota (231) | **Lote de NF-e/NFS-e é simulado**: nenhuma chamada ao servidor, `Math.random() < 0.85` decide sucesso e gera protocolo aleatório "35260100000…"; marca as vendas como emitidas (`Sells/_components/VdBulkEmitModal.tsx:61-71`, aberto por `Index.tsx:1887`). **Conferido** | A |
| 1 Nota | **Rejeição aparece como sucesso**: o servidor responde 200 com `emissao` (status pode ser `rejeitada`, `NfeEmissaoController.php:139-141`); a tela só olha `res.ok` e mostra "NFC-e emitida — aguarde processamento SEFAZ" em verde (`FiscalSection.tsx:113-117`). **Conferido** | A |
| 1 Nota | Modal de NF-e mostra NCM `00000000`, CFOP fixo, CNPJ zerado e "XML que será transmitido" de demonstração, mas transmite de verdade (`Show.tsx:633-660`, `VdNfeEmitModal.tsx:78-90,311`). Comentário em `Show.tsx:631-633` ainda diz "stub… mock SEFAZ". **Conferido** | A |
| 1 Nota | Rejeição crua ("Rejeição 778…") e dica "Revise CFOP/NCM/CST" sem dizer onde (`FiscalSection.tsx:394`, `VdNfeEmitModal.tsx:343-355`); "Modo contingência ativado" exibido em qualquer falha de rede/500, sem contingência real | A |
| 1 Nota | Emitir NFC-e e Emitir NF-e com 1 clique, lado a lado, sem confirmar nem explicar a diferença (`FiscalSection.tsx:251,266`) | A |
| 1 Nota | Erro 500 devolve `$e->getMessage()` cru (`NfeEmissaoController.php:133-136`); `res.json()` sem `catch` → "Unexpected token '<'" em sessão expirada (`FiscalSection.tsx:108`) | A |
| 2 Cancelar (95) | Não há botão "Cancelar venda": a ação mora numa seção chamada **"Pipeline FSM"** com "Estágio atual", "(terminal)", "Transição aplicada" (`SaleSheet.tsx:769`, `FsmActionPanel.tsx:222-304`). **Conferido** | A |
| 2 Cancelar | Venda antiga sem pipeline não tem como cancelar; erro com `stage_id`/`business` (`SaleFsmActionController.php:195,207`) | A |
| 2 Cancelar | Recusa de cancelamento esconde o motivo útil (`pendencias` com "devolva os pagamentos…", `CancelamentoDaVenda.php:68`) — a tela só lê `json.error` (`FsmActionPanel.tsx:213`); 500 mostra "Falha interna: " + exceção (`SaleFsmActionController.php:159`). **Conferido** | A |
| 2 Cancelar | Não existe "Cancelar só a nota" (`FiscalSection.tsx:3`); "Excluir venda" × "Cancelar" sem explicar a diferença (`Show.tsx:460-470`) | M |
| 3 Devolução (68) | "Concluir ocorrência" devolve estoque, grava Financeiro e pode emitir NF-e com 1 clique (`Registrar.tsx:1141`); "Receber mercadoria"/"Dar vale-troca" idem (`Ocorrencias/Index.tsx:700,709`) | A |
| 3 Devolução | Vocabulário de gráfica numa loja de roupa: "Refazer · OS de retrabalho", "Abater · Nota de Crédito", "Causa: Produção/Arte" (`_components/resolucao.ts:22-23`) | A |
| 3 Devolução | Troca por outro tamanho sem caminho direto (só via vale + checkbox escondido, `Registrar.tsx:1107`) | M |
| 4 Venda antiga (59) | Lista abre em "Hoje" (`visaoSalva.ts:15-20`); busca menciona "chave SEFAZ (44 dígitos)" | M |
| 5 Pedido → venda (43) | **Não há ação de converter pedido em venda**; o subtítulo diz "Pedidos que ainda não viraram venda" e a única ação é "Status" (`SalesOrder/Index.tsx:188-197`). **Conferido** | A |
| 5 Pedido | Falha de carga vira "Nenhum pedido" (`catch { setLinhas([]) }`, `SalesOrder/Index.tsx:121-122`); lista corta em 100 sem avisar (`:94`). **Conferido** | A |
| 7 Recibo (34) | Falha ao reimprimir → `window.alert(err.message)` (`SaleSheet.tsx:894`); atalho "P" imprime o padrão, o térmico 80mm fica no menu (`Show.tsx:614`) | A / B |
| 11 Parcelado (10) | Venda de balcão vira fiado sem perguntar (ver V1); não há campo de parcelas do cartão | A |

## 4. Achados por tela (fora do cruzamento acima)

### A — Larissa trava ou liga
- **A-1** Edit: preço, quantidade, desconto e frete com `parseFloat(e.target.value) || 0` em `type="number"` — "1.234,56" vira 0 sem aviso (`Sells/Edit.tsx:758,851,862,875,1055`). **Conferido.** (também V2)
- **A-2** Create: mesmo produto em outro tamanho cria linha nova em vez de somar (`Create.tsx:397-404` — `find` só por `product_id`, depois compara variação da 1ª linha achada). **Conferido.** Vestuário vende grade, é o caso típico.
- **A-3** Erros em inglês "Unauthorized action." (`SellReturnController.php:61,84,200,221,279,358,563,589`) e "Algo deu errado…" sem ação (`:258,409`, `SalesOrderController.php:186`). Rebaixado a M se a tela não exibir o 403 cru.

### M
- Create: teto de desconto não é reavaliado quando o carrinho muda (`Create.tsx:378-388`); crédito do cliente entra como pago sozinho (`:619-622`); erros dentro de "Mais opções" fechado ficam invisíveis (`:844-875`).
- Edit: recuperar rascunho via `confirm()` nativo; "Cancelar" apaga o rascunho para sempre (`Edit.tsx:378-387`).
- CreateV3: não achei rascunho nem `beforeunload` — conferir se está em uso antes de priorizar.
- Pagamento rápido: erro de rede cru "Failed to fetch" (`QuickPaymentDialog.tsx:128-130`).
- NFS-e: qualquer 200 vira "autorizada" (`VdNfseEmitModal.tsx:147-151`). Após emitir, "emitida" quando ainda não autorizada (`FiscalSection.tsx:116`). "Reenviar email" não diz para qual e-mail (`:414`).
- Drawer: "Transcript", "Apresentar", "packing slip", "Ver tela →" (`SaleSheet.tsx:861,870,901`); seção de OS fala em "Idempotente", "caçambas" (`:796-799`); motivo de cancelamento pode ficar vazio e vai "Cancelamento via FSM" à SEFAZ e ao cliente (`FsmActionPanel.tsx:343`, `CancelarVendaCascade.php:45`).
- Devolução: erro como "HTTP 419" (`_components/ocorrencia.ts:53`); trocar de cliente apaga a seleção sem desfazer (`Create.tsx:165-169`); "Fechamento fiscal" (`:269`); sem aviso ao sair com itens marcados (`Registrar.tsx`); "Excluir rascunho" sem confirmar (`Ocorrencias/Index.tsx:720`); cancelar devolução não diz o que acontece com vale já usado (`:686`).
- Pedidos: "Concluído" irreversível sem confirmar (`SalesOrder/Index.tsx:282,300`); `enable_sales_order` e "POS" na tela (`:230,273`); erro de status descarta a mensagem do servidor (`:163`).

### B
- PDV: excluir venda com `confirm()`/`alert()` nativos (`Pos/Index.tsx:143,152`). "NFe" × "NF-e" misturados (`FiscalSection.tsx:116,278`). Cores dos estágios sem legenda (`FsmActionPanel.tsx:52-67`). Motivo de cancelamento de devolução exige 3 letras sem dizer (`Ocorrencias/Index.tsx:728`). "Vale-troca" vira "Adiantamento" no caixa. Pedido abre `/sells/{id}` com `<a href>` e perde filtros (`SalesOrder/Index.tsx:173`). "Status pgto" mostra Falta/Troco sem o total pago (`Create.tsx:1220`).

## 5. Riscos de VALOR / ESTOQUE (Tier 0 — regra mestre de cálculo)

Não corrigidos. Cada conserto exige dupla prova + tabela antes→depois + aprovação [W].

| # | Onde | O que acontece | Conferido |
|---|---|---|---|
| V1 | `Sells/Create.tsx:260-267` + `:686-702` | Pagamento inicia em zero e o Salvar habilita sem pagamento (decisão [W] 2026-05-27 para o fiado): venda de balcão esquecida vira "a receber", inclusive com Consumidor final. Conserto mexe em regra decidida — só com [W] | sim |
| V2 | `Sells/Edit.tsx:758,851,862,875,1055` | Preço/qtd/desconto/frete com vírgula ou milhar gravam 0 | sim |
| V3 | `Sells/Create.tsx:1614,1665,2094` · `ProductLineCard.tsx:126,144,167` | Desconto do pedido, despesas e frete em `type="number"` + `Number()` — resultado depende do navegador | não (revisor) |
| V4 | `FinanceiroDaGaveta.tsx:134` (reembolso de devolução) · `QuickPaymentDialog.tsx:113` · `QuickPaymentPopover.tsx:120` · `SaleSheet.tsx:284` | `replace(',', '.')` só na 1ª vírgula: "1.234,56" → NaN → recusado ("informe valor maior que zero"); campo de reembolso já vem preenchido com ponto (`toFixed(2)`) | sim (gaveta) |
| V5 | `Sells/Create.tsx:397-404` | Mesmo produto/outro tamanho duplica linha — estoque baixa na variação certa, mas a lojista vê 2 linhas e pode remover a errada | sim |
| V6 | `CancelamentoDaVenda.php:33-37` · `CancelarVendaCascade.php:116-150` | Estoque só volta se a venda estiver `final`; cancelamento da nota roda em fila e falha (prazo de 24h da NFC-e) só vai ao log — venda cancelada com nota autorizada, sem aviso; a tela não mostra `estoque_linhas`/`titulo_cancelado` | não (revisor) |
| V7 | `VdNfeEmitModal.tsx:78` | Total da revisão recalculado na tela por soma dos itens; pode divergir de `final_total` com desconto/frete | não (revisor) |

## 6. Particularidades brasileiras (lente pedida pelo [W])

| Tema BR | O que a tela faz | O que a lojista brasileira espera | Sev. |
|---|---|---|---|
| Vírgula decimal e milhar | Edit, frete/desconto da Create, pagamento rápido, reembolso e comissão (`CommissionSplitEditor.tsx:32`: "12,5" → 12) não aceitam "1.234,56" (V2–V4) | digitar "1.234,56" em qualquer valor; o parser `parseDecimalPtBR`/`NumericInputPtBR` já existe no repo | A |
| Data dd/mm/aaaa | "Pago em" é texto livre, sem máscara nem calendário (`PaymentRow.tsx:238-246`) | calendário em dd/mm/aaaa | M |
| CPF/CNPJ e telefone com DDD | Cadastro rápido sem máscara nem dígito verificador (`QuickAddCustomerSheet.tsx:118-121,280-290`); busca por CPF com e sem pontos não verificada (`CustomerSearchAutocomplete.tsx:90`) | máscara automática, aceitar com/sem pontos, "CPF inválido" na hora, aviso de que a NF-e exige documento válido | M |
| Cartão parcelado | Não há campo de parcelas; só o exemplo "parcela 1/3" na observação (`PaymentRow.tsx:468`) | "Crédito 3x sem juros / com juros" e valor da parcela | A |
| Maquininha | Pede número completo, validade e CVV do cartão (`PaymentRow.tsx:297-390`) — ninguém digita isso com maquininha e guardar CVV é problema de PCI | bandeira, últimos 4 dígitos e NSU/autorização | A |
| Pix | Métodos vêm de `paymentTypes` (`PaymentRow.tsx:226`); não confirmado se Pix é método próprio | Pix como opção de primeira classe | a medir |
| Fiado / crediário | Fiado sai sem perguntar e sem vencimento/parcelas (V1); permitido para Consumidor final | "Vender fiado para Fulano?" + vencimento; bloquear fiado anônimo | A |
| Troco | Calculado sobre o total sem olhar o método — "troco" no cartão igual ao dinheiro | troco só em dinheiro | M |
| Desconto à vista | Sem atalho por método; conferido só ao digitar | "À vista 5%" ligado ao método | B |
| NFC-e × NF-e | Botões lado a lado sem explicação (`FiscalSection.tsx:251-278`) | "Cupom (consumidor)" × "Nota para empresa (CNPJ)" | A |
| Rejeição SEFAZ | Texto cru + "Revise CFOP/NCM/CST" | "O produto X está sem classificação fiscal. [Corrigir cadastro]" — o padrão `acao.url` já existe para NCM (`FiscalSection.tsx:109`); falta tabela dos códigos comuns (NCM, CPF/CNPJ do destinatário, duplicidade, certificado vencido) | A |
| Contingência | Anunciada em qualquer falha, sem ter ocorrido | dizer só quando houver contingência de fato | A |
| Cancelamento / carta de correção | Sem "Cancelar nota" e sem carta de correção; prazo de 24h da NFC-e não avisado | cancelar só a nota, com motivo ≥15 caracteres e aviso de prazo; carta de correção para erro de texto | M |
| Simples Nacional / MEI | Nenhum tratamento na tela (regime, CSOSN) | aviso de regime quando afeta a nota | B |
| Troca pelo CDC (7 dias) | Troca por outro tamanho escondida atrás do vale-troca | "Trocar por outro tamanho" direto | M |
| Termos para leigo | "Pipeline FSM", "Transição", "Estágio terminal", "Transcript", "packing slip", "Abater", "OS de retrabalho", "POS", `enable_sales_order` | "Andamento da venda", "Venda cancelada", "Resumo para imprimir", "Romaneio", "Dar desconto", "Ponto de venda" | A |

## 7. Ordem de conserto sugerida

1. **Esconder o lote de NF-e simulado** (`VdBulkEmitModal`) até ligar ao endpoint real — mente que emitiu nota. Sem valor; conserto pequeno.
2. **Rejeição como sucesso** (`FiscalSection.tsx:113-117`) + motivo traduzido + confirmação NFC-e/NF-e.
3. **Modal de NF-e com dados reais** (sem NCM/CNPJ zerados e XML de demonstração) e sem "contingência" falsa.
4. **Cancelar venda**: botão próprio no rodapé, `pendencias` exibidas, mensagens sem jargão, resultado de estoque/nota mostrado.
5. **Pedido → venda**: ação "Gerar venda" e estado de erro na lista de pedidos.
6. **Vírgula/milhar** (V2–V4) — Tier 0, dupla prova.
7. **Devolução**: confirmação antes de Concluir/Receber/Vale com resumo; vocabulário de vestuário.
8. **Fiado sem querer** (V1) e cartão parcelado/maquininha — decisões de produto com [W].
9. M e B restantes por tela.

## 8. Tarefas a medir no robô (`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md`)

Vendas já tem **T1** (venda de balcão com desconto e pagamento misto) e **T6** (consultar e reimprimir).
Propostas novas, cada uma fechável por um item acima:

| Proposta | Tarefa | Mede | Itens |
|---|---|---|---|
| T1 (já existe) | acrescentar caso "esquecer o pagamento" | a venda não pode sair "a receber" sem confirmação | V1 |
| T6 (já existe) | acrescentar falha de impressão | mensagem com instrução, sem `alert` nativo | §3 tema 7 |
| V-T7 | cancelar uma venda de hoje com nota | cliques até achar a ação; texto final diz estoque e nota | §3 tema 2, V6 |
| V-T8 | emitir NFC-e de uma venda com produto sem NCM | erro diz o que corrigir e leva ao cadastro | §3 tema 1 |
| V-T9 | trocar uma peça por outro tamanho | caminho sem vale manual; confirmação com resumo | §3 tema 3 |
| V-T10 | transformar um pedido em venda | ação existe e conclui | §3 tema 5 |
| V-T11 | editar o preço de uma venda para "1.234,56" | valor gravado igual ao digitado | V2–V4 |
| V-T12 | achar uma venda de 3 meses atrás pelo nome do cliente | encontra sem trocar a visão | §3 tema 4 |

## 9. O que não foi verificado

Drawers da V3 (`ParcelasDrawer`, `EntregaFrete`, `LancarItem`, `PagarRestanteEm`), mensagens de
`StoreSellRequest`, trechos de devolução no `TransactionUtil`, se o Pix existe como método, e nenhuma
tela foi aberta no navegador (auditoria de código). Os chamados foram classificados por regra + amostra.
