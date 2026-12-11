---
date: "2026-12-11"
topic: "Auditoria de usabilidade de Compras pelo ângulo 'o que gera pergunta ao suporte'"
authors: ["W", "C"]
outcomes:
  - "175 conversas reais de suporte com palavras de compra classificadas em 10 temas (12 meses, biz=1)"
  - "Telas de Compras, Purchase, PurchaseOrder, PurchaseRequisition e PurchaseReturn auditadas com arquivo:linha"
  - "1 risco de VALOR/ESTOQUE confirmado por dois caminhos (×1000 no custo com 3 casas decimais) — Tier 0, não corrigido"
  - "Lente de particularidades brasileiras: não existe caminho de XML do fornecedor → compra"
---

# Auditoria de usabilidade de Compras — "não gerar pergunta ao suporte" — 2026-12-11

Pedido do [W] (via sessão coordenadora): auditar Compras no mesmo molde do
[Financeiro](2026-12-11-auditoria-usabilidade-financeiro-suporte.md), com uma lente extra de
particularidades brasileiras pedida depois.

Código auditado: `origin/main` em `bb76769ab9`, só leitura. Nada foi editado.

## TL;DR

Compras não deixa pagar a compra nas telas React, perde compra antiga (limite de 200 sem aviso,
busca por chave que não busca) e mostra etapas inventadas. A devolução transmite NF-e sem confirmação.
Risco Tier 0 (V-1): custo/total/quantidade gravado ×1000 quando o valor tem exatamente 3 casas.
Entrada por XML do fornecedor não existe no web. Nada foi corrigido.

## 1. Método

| Lado | Fonte | Como |
|---|---|---|
| Chamados | `messages` + `conversations` do WhatsApp de suporte (biz=1), inbound, últimos 12 meses | filtro: compra, entrada, xml, fornecedor, custo, pedido de compra, devolu → 563 mensagens / 175 conversas → classificação manual por conversa |
| Telas | `resources/js/Pages/{Compras,Purchase,PurchaseOrder,PurchaseRequisition,PurchaseReturn}/**` + `PurchaseController`, `Modules/Compras`, `DevolucaoCompraController`, `Modules/NfeBrasil` (entrada/devolução) | 4 revisores em paralelo (lista+drawer · criar/editar · devolução · lente BR); os A conferidos pessoalmente |

Personas: Larissa (`memory/clientes/rota-livre/personas/larissa.yml` — não técnica, 1280px, medo de
quebrar) e o pessoal do Martinho (`memory/clientes/martinho-cacambas/personas/` — oficina, compra de peças).

**Limitação:** a maior parte das conversas é do Delphi legado (vocabulário: "grupo de produto",
"Office", "manifesto", "conhecimento de transporte"). Duas conversas são do **web** pelo contexto
(oficina, "sistema online"): *não consigo fazer compras no sistema online para dar entrada nas peças*
e *lancei manualmente a nota de compra de peças e não atualizou custo nem estoque*. Os chamados dizem
quais dúvidas as telas novas precisam evitar. Dado bruto com PII ficou só no scratchpad da sessão.

## 2. O que gera chamado hoje (aprox., conversas)

| # | Tema | Conversas | Origem | Tela web |
|---|---|---|---|---|
| 1 | Nota de devolução (ao fornecedor e de venda): qual CFOP, como emitir, erro na emissão, ICMS/ST | ~40 | Delphi | PurchaseReturn/Registrar + NF-e |
| 2 | Importar XML de nota de entrada falha (procNFe, unidade, peso, "depois da atualização") | ~10 | Delphi | **não existe** (botão desabilitado) |
| 3 | Solicitação/cotação/pedido de compra: campos, total não soma, impressão, aprovação | ~10 | Delphi | PurchaseOrder · PurchaseRequisition |
| 4 | Nota de entrada lançada não aparece (no financeiro, na lista) | ~6 | Delphi | Compras/Index · Show |
| 5 | Custo/estoque não atualiza ou fica estranho após a compra | ~5 | 1 web + Delphi | Create/Edit |
| 6 | Fornecedor: não encontra o já cadastrado, tipo não deixa selecionar, cadastrar por CPF | ~5 | Delphi | SupplierCombobox |
| 7 | Acesso/permissão ao módulo de compras | ~5 | ambos | (permissões) |
| 8 | Relatório de compras / produtos comprados | ~3 | Delphi | export |
| 9 | Não consegue lançar a compra no sistema online | 1 | **web** | Create |
| 10 | Não acha a nota de compra / quantas notas entraram | ~3 | Delphi | busca |

Descartes: XML de saída pedido pelo contador, ponto eletrônico ("entrada" do funcionário), "cliente
que comprou", orçamento com "entrada" no cartão.

## 3. Cruzamento chamado × tela

- **Tema 4 (nota não aparece) × A-03/A-06/A-08:** a lista para em 200 linhas sem aviso; as abas filtram
  só a página atual; a busca promete chave/NF-e e não busca. A dúvida antiga reaparece igual.
- **Tema 2 (XML) × BR-1:** não há caminho de XML → compra no web. Quem vem do Delphi vai perguntar no primeiro dia.
- **Tema 5 (custo/estoque) × V-1/V-2/A-05:** o custo pode ser gravado ×1000 e o status decide estoque sem avisar.
- **Tema 1 (devolução) × D-01..D-06:** o fluxo existe e é completo, mas emite NF-e sem confirmação e mostra CFOP/CST/rejeição crus.

## 4. Achados — lista, drawer, detalhe, pedido, requisição

| ID | Sev | Onde | O que trava | Pergunta provável | Sugestão |
|---|---|---|---|---|---|
| A-01 | A | `Purchase/Show.tsx:111` (prop `payments` só no tipo), `Compras/components/AcoesDropdown.tsx:146-154` | Não há **pagar a compra** em nenhuma tela React; a Blade tinha `addPayment` | "Onde eu pago essa compra?" | Botão "Registrar pagamento" (gate `permissions.payments`) no Show, drawer e menu |
| A-02 | A | `Purchase/Show.tsx:394-400`, `Compras/components/Drawer.tsx:409-422` | Só "A pagar"; sem vencimento, sem parcelas, sem link para Contas a Pagar | "Já foi pro contas a pagar? Vence quando?" | Mostrar vencimento e link ao título |
| A-03 | A | `app/Http/Controllers/PurchaseController.php:283` `->limit(200)` | Compra antiga some da lista sem aviso; busca filtra só as 200 no browser | "Sumiu a compra de março" | Paginar no servidor ou avisar "mostrando as 200 mais recentes" |
| A-04 | A | `Compras/components/Drawer.tsx:157` `stageIdx(compra.status)` × `Modules/Compras/Services/ComprasService.php:385` | Drawer recebe status cru em inglês; estágios são em PT → barra sempre cinza | "Recebi e não marca estágio" | Mesmo mapeamento `CORE_TO_STAGE` do Index |
| A-05 | A | `Compras/Index.tsx:130-131`, `Drawer.tsx:17-18` | Estágios "Conferido" e "Pago" não existem no core — **informação inventada** | "Já paguei, por que não fica Pago?" | Remover ou derivar de `payment_status` |
| A-06 | A | `Compras/Index.tsx:243-251` | Abas "A pagar/Rascunhos/Em trânsito" filtram só a página atual | "Tenho 40 a pagar e mostra 3" | Filtro no servidor |
| A-07 | A | `Compras/Index.tsx:348` "Em breve" | Filtro **só visual**; sem data/fornecedor | "Como filtro por data?" | Reusar filtros de `Purchase/Index` |
| A-08 | A | `Compras/Index.tsx:269` placeholder × `ComprasService.php:146-149` | Promete busca por NF-e/chave; só busca ref e fornecedor | "Colei a chave e não achou" | Buscar `chave_entrada` ou corrigir texto |
| A-09 | A | `ComprasService.php:183-187` | Rodapé Total/A pagar usa filtro diferente da tabela | "Total não bate com a lista" | Mesma cláusula |
| A-10 | A | `PurchaseOrder/Index.tsx:118-132`, texto `:196` | Pedido não tem "Receber / gerar compra" | "Chegou o pedido, como dou entrada?" | Botão que abre `/purchases/create` pré-preenchido |
| A-11 | A | `Compras/components/AcoesDropdown.tsx:53` `visibility = { canEdit: true, canDelete: true }` | Excluir/Editar aparecem para todos e dão 403 | "Cliquei em excluir e deu erro" | Passar `permissions` |
| M-01 | M | `AcoesDropdown.tsx:78-91` | Excluir sem toast de sucesso/erro | "Excluiu ou não?" | `flash.msg` + `onError` |
| M-02 | M | `AcoesDropdown.tsx:81` × `Purchase/Index.tsx:416` | Só um dos dois avisa que o estoque volta | "Excluir mexe no estoque?" | Mesmo aviso |
| M-03 | M | `Purchase/Index.tsx:113-116` × `Compras/Index.tsx:127` | `ordered` = "Solicitado" numa tela, "Pedido" na outra | "Solicitado é Pedido?" | Glossário único |
| M-04 | M | `Purchase/Index.tsx:142-148` | Selo "Vencido" sem data | "Vencido desde quando?" | Tooltip com vencimento |
| M-05 | M | `Compras/Index.tsx:155-158` | Data dd/mm sem ano | "Essa 03/04 é de que ano?" | dd/mm/aa |
| M-06 | M | `Compras/Index.tsx:302-304`, `Drawer.tsx:508,527` | "Importar XML" desabilitado com "Wave 6" — jargão interno | "O que é Wave 6?" | Esconder ou explicar |
| M-07 | M | `Compras/Index.tsx:203-210` | CSV/Excel/PDF abrem a tela antiga em outra aba, sem filtros | "Cliquei Excel e abriu outra tela" | Export real ou rótulo honesto |
| M-08 | M | `PurchaseOrder/Index.tsx:143`, `PurchaseRequisition/Index.tsx:111-129` | Status/excluir só na "tela clássica"; requisição não abre | "Como mudo o status?" | Ações na linha |
| M-09 | M | `AcoesDropdown.tsx:162-176` | "Atualizar status" abre edição inteira; "Elementos pendentes de notificação" (tradução literal) | "Só queria marcar recebido" | Modal de status; texto claro |
| B-01 | B | `Compras/Index.tsx:739` | "Mostrar N entradas" (sobra de DataTables; "entrada" é ambíguo em compras) | — | "por página" |
| B-02 | B | `Compras/Index.tsx:668` | A pagar = "✓" sem texto | — | "Pago" |

## 5. Achados — lançar / editar compra

| ID | Sev | Onde | O que trava | Pergunta provável | Sugestão |
|---|---|---|---|---|---|
| C-01 | A | `Purchase/Create.tsx:559-573`, bloqueio `:352-353` | "Buscar produto pra adicionar" não busca; cria linha livre que depois impede salvar. Só "Adicionar por grade" funciona, até p/ produto sem grade | "Digito o produto e não acha" | Campo vira busca real (`GradeProductCombobox`) |
| C-02 | A | `Purchase/Create.tsx:704-718`, `:180` | "Imposto global" **só visual**: `tax_amount` fica 0 | "Escolhi ICMS e o total não mudou" | Calcular ou remover |
| C-03 | A | `Create.tsx:152` + `PurchaseController.php:381-383` | Status decide se entra no estoque e a tela não diz | "Lancei e o estoque não subiu" | Ajuda: "Recebido = entra no estoque agora" |
| C-04 | A | `Purchase/Edit.tsx:311-324` + `PurchaseController.php:1217` | Recebido→Pedido na edição tira tudo do estoque sem aviso | "Meu estoque ficou negativo" | Confirmação com o estoque que sai |
| C-05 | A | `Purchase/Edit.tsx:180,411` | Lixeira da linha apaga sem confirmar; ao salvar estoque reverte | "Sumiu item e estoque" | Confirmar |
| C-06 | A | `Purchase/Edit.tsx:279-285` | "Fornecedor (ID) *" — campo de número interno | "Qual é o ID?" | `SupplierCombobox` como no Create |
| C-07 | A | `PurchaseController.php:1243-1248` `'msg' => $e->getMessage()` | Erro técnico cru (SQL/inglês) ao editar | "Apareceu 'Undefined array key'" | Mensagem PT + log |
| C-08 | A | `PurchaseController.php:689-694` | Qualquer falha no store vira "algo deu errado" e redireciona: perde o digitado | "Perdi tudo" | `back()->withInput()` + motivo |
| C-09 | M | `Create.tsx:11,667-756` | Sem seção de pagamento; compra sempre nasce "a pagar" e a tela não diz onde pagar | "Como informo que paguei à vista?" | Texto nos Totais + link |
| C-10 | M | `Create.tsx:615-629` | `type="number"` recusa vírgula conforme navegador ("12,50" vira vazio = 0) | **formato BR recusado** | Input pt-BR (`numeric-input-ptbr`) |
| C-11 | M | `PurchaseController.php:580-583` + `ProductUtil.php:1268-1276` | Com a opção da empresa ligada, salvar a compra troca o custo do produto sem avisar | "Por que o custo mudou sozinho?" | Checkbox "atualizar custo" com antes→depois |
| C-12 | M | `Create.tsx:751-753` | "Sem permissão pra ver preços" e os preços aparecem mesmo assim | — | Ocultar de fato |
| C-13 | M | `Purchase/_components/SupplierCombobox.tsx:82,161` | Erro de rede vira "Nenhum fornecedor encontrado" → cadastro duplicado | "Não acha o fornecedor que já existe" (tema 6 do suporte) | Mostrar erro e "tentar de novo" |
| C-14 | B | `Create.tsx:432-435,456` | "Ref. Nº (auto-gerado se vazio)", "Status" | — | "Nº da nota", "Situação" |
| C-15 | B | `Create.tsx:383`, `Edit.tsx:242` | Cancelar descarta tudo sem perguntar | — | "Descartar alterações?" |
| C-16 | B | `Edit.tsx:239` | "dentro do período permitido" sem dizer quantos dias | — | Mostrar prazo |

**Código morto (sem rota — conferido com `git grep`):** `app/Http/Controllers/PurchaseXmlController.php`
tem busca de produto sem `business_id` (`:236-247`, `:221`, `:552`) com argumentos invertidos, soma
estoque direto (`:479-494`), duplica contas a pagar (`:499-529`) e `echo $e->getMessage()` (`:196`).
Hoje não é alcançável; **se alguém religar a rota para "resolver o XML", entra um vazamento cross-tenant
Tier 0**. Registrar como "não religar sem reescrever".

## 6. Achados — devolução ao fornecedor

| ID | Sev | Onde | O que trava | Pergunta provável | Sugestão |
|---|---|---|---|---|---|
| D-01 | A | `PurchaseReturn/Registrar.tsx:619-621` "Concluir devolução" | 1 clique: baixa estoque, gera crédito do fornecedor e (com a chave ligada, `_components/PainelNfeRegistro.tsx:50`) transmite NF-e. Sem revisão | "Cliquei sem querer e foi pra SEFAZ" | Diálogo com itens, total, local e "a NF-e será transmitida" |
| D-02 | A | `_components/NfeDevolucaoCompra.tsx:287-289` | Emitir NF-e da gaveta sem confirmação; prévia opcional | "Emiti sem ver e saiu CFOP errado" | Confirmar dentro da prévia |
| D-03 | A | `app/Domain/Devolucao/Services/NfeDaDevolucaoCompra.php:195-197`; `NfeDevolucaoCompra.tsx:210,237-238` | Rejeição SEFAZ crua ("erro_envio", "Rejeição 225…") | "O que eu faço com isso?" | Traduzir códigos comuns + próximo passo |
| D-04 | A | `app/Http/Controllers/DevolucaoCompraController.php:336` | Cancelamento falho mostra só "(501)" | "Não cancela, dá 501" | Explicar prazo e caminho |
| D-05 | A | `NfeDaDevolucaoCompra.php:46-54`, `Registrar.tsx:613,636` | Sem flag/permissão o painel some e o aviso diz que a NF-e "vem na próxima etapa"; certificado não é checado antes | "Cadê o botão de emitir?" | Dizer o motivo; checar certificado antes |
| D-06 | A | `NfeDevolucaoCompra.tsx:328,339`; `ParametrosFiscaisCompra.tsx:111,128,174,184` | CFOP, "CST 00 → 00", "(CRT)", `impostoDevol` (tag XML), "CST 49 … EFD" crus | "O que é CST 49?" | "Detalhes fiscais" recolhido + texto leigo |
| D-07 | M | `ParametrosFiscaisCompra.tsx:115,164,197-227` | "Finalidade da compra" sem exemplo; ST "confirme com o contador" sem padrão; casar item da NF-e à mão | "Qual eu escolho?" | Padrão recomendado + exemplo |
| D-08 | M | `Modules/NfeBrasil/Services/DevolucaoCompraService.php:185,276,1097,1111` | "saldo 0.5" com ponto, "Empresa {id} não encontrada" | — | Formato BR, sem ID interno |
| D-09 | M | `Registrar.tsx:272,392` | "(onda 6)", "entrada por XML desta empresa ainda está desligada" — jargão interno | "Quem liga?" | Remover jargão; dizer quem liga |
| D-10 | M | `PurchaseReturn/Index.tsx:302` | Excluir rascunho sem confirmar | "Sumiu meu rascunho" | Confirmar |
| D-11 | M | `Registrar.tsx:158,291,334,672` | Só compra "recebida" pode devolver; botões cinza sem dizer como | — | Tooltip + link |
| D-12 | M | `Registrar.tsx:565-574` | Quantidade em `Input` livre, sem máscara pt-BR | formato BR | `numeric-input-ptbr` |
| D-13 | M | `Registrar.tsx:489`, `Index.tsx:200` | Data impressa crua (risco de ISO) | — | `fmtDataBr` |
| D-14 | B | `NfeDevolucaoCompra.tsx:215,373`, `Index.tsx:310` | "15 a 255 letras" sem contador; botão cinza sem motivo; "DIFAL (só no texto)" | — | Contador e texto |

## 7. VALOR / ESTOQUE (Tier 0 — não corrigido, exige dupla prova + antes→depois + aprovação [W])

**V-1 — custo gravado ×1000 quando o preço com desconto dá exatamente 3 casas (CONFIRMADO por dois caminhos).**
- Caminho (a), frontend: `Purchase/Create.tsx:226-229` calcula `purchase_price = base * (1 - desc)` sem
  arredondar; o `transform` (`:358-363`) envia o número cru. Medido no Node: custo 12,35 com 10% de
  desconto → `String(12.35*0.9)` = `"11.115"`.
- Caminho (b), backend: `app/Utils/ProductUtil.php:1250` passa por `num_uf`; `app/Utils/Util.php:89-93`
  trata "1 ponto + exatamente 3 dígitos" como milhar → `"11.115"` vira **11115**.
- Mesma regra pega o **total** (desconto % no total: 3 × 12,35 − 10% → `"33.345"` → 33345, `PurchaseController.php:591`)
  e a **quantidade** fracionada (0,125 kg → 125, `ProductUtil.php:1220`).
- Valores com mais de 3 casas (ex. 9.764999…) escapam — por isso o defeito é intermitente.
- É a mesma família do incidente de 2026-06-05 em vendas (proibicoes, Regra Mestre de valor). Lá o
  conserto foi arredondar no submit; Compras não recebeu.
- Não medido: se já existe compra gravada assim em produção. Próximo passo sugerido: SELECT só leitura
  de `purchase_lines.purchase_price` muito acima de `variations.default_purchase_price`, sem tocar dado.

**V-2 — status decide estoque sem dizer** (C-03, C-04): editar recebido→pedido com parte vendida deixa
estoque negativo (ex.: 50 recebidos, 30 vendidos → −30) sem aviso.

**V-3 — custo do produto sobrescrito ao salvar** (C-11), sem antes→depois.

**V-4 — frete não entra no custo unitário** (`Create.tsx:645,740-748`): 10 un × 10 + frete 20 → custo
em estoque fica 10, não 12; margem aparece maior.

**V-5 — imposto selecionável que não soma** (C-02): ICMS 18% em compra de 1.000 → total segue 1.000.

**V-6 — devolução:** estoque sai ao concluir mesmo se a NF-e for rejeitada (`Registrar.tsx:612-614`);
"Valor que volta" (`:587-598`) ≠ "Total da nota" da prévia (`NfeDevolucaoCompra.tsx:363-370`, inclui IPI/ST/frete)
sem explicação; não diz se vira conta a receber nem como lançar crédito × reembolso; "Devolver todo o
saldo" (`Registrar.tsx:520`) + D-01 = dois cliques para zerar o saldo.

## 8. Lente: particularidades brasileiras

| # | Tema | Particularidade BR? | Estado | O que o brasileiro espera ver | Sev |
|---|---|---|---|---|---|
| BR-1 | Entrada por XML da NF-e | Sim | **Não existe no web**: botão desabilitado (`Compras/Index.tsx:302`); `ImportarXmlEntradaService` atrás de flag off (`Modules/NfeBrasil/Config/config.php:50`) e só grava `NfeDfeRecebido`; o job de virar compra é só comentário (`Modules/Compras/Providers/ComprasServiceProvider.php:13`); o próprio repo admite em `app/Domain/Fsm/Modelos/CatalogoProcessos.php:127` | Soltar o XML → conferir fornecedor/produtos/de-para → salvar = estoque + custo + contas a pagar | A |
| BR-2 | Busca automática DF-e (SEFAZ) | Sim | Existe (`DistribuicaoDfeService.php:56-148`), 1×/dia 06:15 (`app/Console/Kernel.php:1710-1713`) + sincronizar manual | "Notas emitidas contra meu CNPJ" do dia | B |
| BR-3 | Manifestação do destinatário | Sim | 4 eventos ok (`ManifestacaoService.php:27-68`), mas confirmar não vira compra | Confirmar e já dar entrada | M |
| BR-4 | Chave de 44 dígitos | Sim | Só valida tamanho (`ImportarXmlEntradaService.php:45`), sem DV mód. 11; busca não procura chave (A-08) | Colar a chave e achar a compra | A (busca) / M (DV) |
| BR-5 | CFOP entrada × saída | Sim | Grava o CFOP do fornecedor como veio (`LeitorNfeEntrada.php:58`); sem 5102→1102 | CFOP de entrada correto para o contador | M |
| BR-6 | Crédito ICMS/IPI/ST e custo | Sim | Lê só vICMS (`LeitorNfeEntrada.php:105-116`); custo usa uma alíquota só (`Modules/Compras/Services/AplicarCustoDoRecebimento.php:107-109`) | Simples: custo soma IPI+ST. Real/Presumido: desconta ICMS recuperável | A |
| BR-7 | Frete FOB/CIF e rateio | Sim | Sem `modFrete`; 1 campo de frete fora do custo (V-4) | Frete rateado no custo de cada item | M |
| BR-8 | Duplicatas → contas a pagar | Sim | `cobr/dup` não é lido no caminho novo; compra manual gera uma parcela só (`PurchaseController.php:572`) | 3 boletos 30/60/90 = 3 contas a pagar com datas do XML | A |
| BR-9 | NF-e de devolução ao fornecedor | Sim | **Existe e completa** (`DevolucaoCompraService.php`: finNFe 4, chave referenciada `:525`, CFOP 202/411 `:76,124`, 3 modos de ST) — problema é de uso (D-01..D-06); pede o XML de novo quando a flag de entrada está off (`app/Domain/Devolucao/Services/NotaDoFornecedor.php:251`) | Escolher a compra e emitir | B |
| BR-10 | Simples × Presumido/Real | Sim | Tratado na devolução (`DevolucaoCompraService.php:188-195`), ignorado na entrada | "Sou Simples, aproveito crédito?" respondido pelo sistema | M |

## 9. Tarefas a medir no robô (`USABILIDADE-POR-TAREFA.md`)

Propostas para entrar em `e2e/usabilidade-tarefas/tarefas.spec.ts` (tenant 98, 1280×800):

1. **Lançar compra manual de 2 produtos e receber no estoque** — entrada `/compras`; mede achar o
   produto (C-01), status (C-03), e conferir estoque subindo. Inclui item com desconto de 10% em 12,35
   e verifica o custo gravado (prova de regressão de V-1).
2. **Achar uma compra de 8 meses atrás pela chave ou nº da nota** — entrada `/compras`; mede A-03/A-07/A-08.
3. **Ver se a compra virou conta a pagar e pagar** — hoje termina em **contorno** (A-01/A-02).
4. **Receber um pedido de compra** — entrada `/purchase-order`; hoje termina em contorno (A-10).
5. **Devolver 1 item ao fornecedor com prévia da NF-e (sem transmitir)** — mede D-01/D-02/D-06.
6. **Dar entrada por XML** — fica registrada como **impossível** até BR-1 existir.

## 10. Prioridade sugerida (para quem for corrigir — nada foi corrigido aqui)

1. V-1 (×1000) — Tier 0, Regra Mestre: dupla prova + antes→depois + [W].
2. A-01/A-02 (pagar e ver o contas a pagar) e A-03/A-08 (achar compra antiga).
3. D-01/D-02 (confirmação antes de transmitir NF-e e baixar estoque).
4. BR-1 + BR-8 (XML → compra com duplicatas), sem religar o `PurchaseXmlController`.
5. Jargão interno exposto ("Wave 6", "onda 6", "Em breve") — barato e tira dúvida imediata.
