---
date: "2026-12-11"
topic: "Auditoria de usabilidade da Cobrança recorrente / assinaturas — o que geraria pergunta ao suporte"
authors: ["W", "C"]
outcomes:
  - "40 achados com arquivo:linha (código do origin/main bb76769ab9), severidade A/M/B, pergunta provável e sugestão"
  - "Seção VALOR separada (Tier 0): reajuste não chega à fatura de assinatura com plano; cancelar não cancela boleto; campo de valor recusa vírgula"
  - "Lente BR em seção própria: multa/juros, protesto, negativação, carnê, IGP-M/IPCA, débito automático, NFS-e mensal, portal do pagador"
  - "Chamados reais: 31 mensagens inbound em 12 meses, 8 sobre geração de mensalidade, todas do legado"
  - "6 tarefas a medir no robô de usabilidade"
---

# Auditoria de usabilidade — Cobrança recorrente / assinaturas (2026-12-11)

Segunda leva da auditoria "não gerar pergunta ao suporte" (a primeira: Vendas, Cliente,
Produto/Estoque e Compras). **Só leitura**: nenhum código alterado, nenhum dado escrito.

- **Escopo:** `resources/js/Pages/RecurringBilling/**`, `resources/js/Pages/Financeiro/AssinaturaAtualizar.tsx`,
  `Modules/RecurringBilling`, `Modules/PaymentGateway`.
- **Base:** `origin/main` em `bb76769ab9`. Dois revisores rodaram em paralelo (frontend e backend). Eu conferi
  pessoalmente os achados A marcados com ✔.
- **Não repete** o que já saiu no Financeiro: Remessa/Retorno só visual, QR Pix desenhado no Financeiro e campo
  de valor do Financeiro que perde a vírgula. O V-F1 abaixo é o mesmo defeito em **outras** telas.
- **Não é** smoke em produção. As severidades vêm da leitura do código; o robô (§7) é quem mede.

## 1. Resumo para quem decide

O módulo **mostra mais do que faz**. A tela de Configurações exibe uma régua de retentativas e uma "NF automática"
que nenhum job executa. Os gráficos de MRR são inventados. O gerador diário cria só a fatura interna, sem emitir
boleto nem Pix. Três defeitos cobram o cliente errado ou deixam pagamento sem baixa:

1. **Reajuste não chega à fatura** quando a assinatura está ligada a um plano (V-B1).
2. **Cancelar a assinatura não cancela o boleto** já emitido no banco (V-B2).
3. **O pagamento que entra pelo PaymentGateway não dá baixa na fatura** enquanto a flag
   `RB_MARCAR_FATURA_PAGA_POR_COBRANCA` estiver desligada. Ligar a flag é decisão [W] (V-B5).

## 2. Chamados reais (WhatsApp de suporte, biz=1, inbound, 12 meses)

Consulta só-leitura via CT 100, usando as palavras do pedido. O texto das mensagens ficou só no scratchpad.

| Tema casado | Mensagens | Conversas |
|---|---|---|
| mensalidade | 16 | 8 |
| assinatura | 11 | 8 |
| reajuste | 3 | 3 |
| carnê | 1 | 1 |
| Pix automático, régua, inadimplente, recorrente, boleto mensal | 0 | 0 |

**Triagem das 31 mensagens:**
- **Descartadas (23):** 9 tratam da cobrança da própria WR ao cliente (redução de mensalidade, máquinas, inativação).
  10 usam "assinatura" no sentido de assinar documento (orçamento, certificado digital). O restante é spam ou
  mensagem de URA de terceiros.
- **Relevantes (8):** todas são do **legado** (tela "gerar mensalidade" do Delphi); nenhuma cita tela web. As dores:
  - "não está gerando o relatório de mensalidade";
  - valor mínimo por cliente marcado ao gerar;
  - venda lançada **depois** de gerar a mensalidade não entra, e o cliente recorre ao "boleto eventual";
  - quer ver a "sequência reajustada";
  - alterou no financeiro os boletos já gerados porque o cliente tinha crédito;
  - quer que o envio ao financeiro junte as cobranças, "igual à geração de mensalidade";
  - quer a soma do total de equipamentos na página de gerar.

**Leitura:** a tela web ainda não tem volume de uso que gere chamado. As dores do legado mostram o que o usuário
espera da web, e várias delas **também faltam lá**: geração em lote com prévia (U-F11), reajuste visível (V-F4/V-B1),
crédito do cliente abatido na próxima cobrança e itens avulsos entrando na fatura do mês. Não é pendência de
migração: é risco de chamado quando o cliente legado chegar.

## 3. VALOR — Tier 0 (seção própria)

Consertar qualquer item desta seção exige a REGRA MESTRE: dupla prova do cálculo, tabela antes→depois e aprovação [W].

| id | sev | arquivo:linha | efeito | pergunta provável | sugestão | BR? |
|---|---|---|---|---|---|---|
| V-B1 ✔ | A | `Modules/RecurringBilling/Services/InvoiceGeneratorService.php:118-124` + `Services/AssinaturaCobrancaService.php:278-283` | O reajuste grava o valor novo só em `metadata.valor`. Se a assinatura tem plano, o gerador fatura pelo `plan.valor`. Troca de ciclo idem. | "Reajustei e o boleto veio com o valor antigo" | O gerador deve preferir o valor negociado, ou o reajuste deve desligar a assinatura do plano. Teste nos dois ramos. | sim (reajuste anual) |
| V-B2 ✔ | A | `Modules/RecurringBilling/Http/Controllers/RecurringBillingController.php:177-181` | Cancelar só troca o status. Faturas e boletos em aberto seguem valendo no banco. O `CancelarCobrancaAsaasJob` só é chamado pela cascata de venda (`app/Jobs/EstornarBoletoJob.php:164`), não por aqui. | "Cancelei e o cliente recebeu boleto" | Ao cancelar, listar as faturas abertas e oferecer cancelá-las no banco, mostrando quais ficaram. | sim (boleto registrado) |
| V-B3 ✔ | A | `InvoiceGeneratorService.php:298` | Plano `custom` com `ciclo_dias` sempre avança 1 mês. | "Plano de 15 dias cobrou mensal" | `addDays(ciclo_dias)`, ou bloquear `custom` no cadastro. | — |
| V-B4 | A | `AssinaturaCobrancaService.php:260-262` + `RecurringBillingController.php:436-440` | Se o Asaas falha no reajuste, o erro só vai para o log e a tela diz "atualizada". | "Mudei o valor e o Asaas cobrou o antigo" | Mostrar o aviso: "atualizado aqui, não no banco — repita". | — |
| V-B5 ✔ | A | `Modules/RecurringBilling/Config/config.php:9` | Com a flag desligada, o pagamento que entra pelo PaymentGateway (inclusive boleto Inter) não marca a fatura como paga. | "Cliente pagou e segue em aberto" | Decisão [W] de ligar. Enquanto isso, mostrar na fatura "baixa manual necessária". | — |
| V-B6 | M | `Jobs/ProcessAsaasWebhookJob.php:92-93,118-123` (o job do Inter tem o mesmo padrão) | Pagamento menor que o valor, ou sobre fatura cancelada, só gera log. | "Pagou sem os centavos e não baixou" | Status "pago a menor" visível e registro na timeline. | sim |
| V-B7 | M | `Modules/PaymentGateway/Services/JurosMultaCarteira.php:50` | Aceita multa de até 100% e juros sem teto. | "Cliente reclamou de multa abusiva" | Avisar acima de 2% de multa (CDC art. 52 §1º, consumidor) e de 1% a.m. de juros. | sim |
| V-B8 | M | `Modules/PaymentGateway/Services/BaixaDeBoletoMigrado.php:62,76` | O que foi pago a mais vira todo juros; a multa fica 0. | "Onde está a multa recebida?" | Separar pelo `multa_pct` da carteira. | sim |
| V-B9 | M | `Jobs/RefundCobrancaAsaasJob.php:163-174` | Com `ASAAS_REFUND_ENABLED=false` o estorno não acontece e o job termina sem erro. | "Estornei e o dinheiro não voltou" | Estado "estorno pendente" visível na tela. | — |
| V-B10 | M | `Http/Requests/StoreAssinaturaRequest.php:43`, `UpdateAssinaturaRequest.php:32` | A regra `numeric` recusa "1.234,56". | "Valor inválido" | Normalizar o formato BR **antes** de validar, sem repetir a armadilha do `num_uf`. | sim |
| V-B11 | B | `Http/Requests/StorePlanRequest.php:46` | Aceita plano de valor zero. | "Fatura zerada?" | `min:0.01`, ou tratar zero como plano gratuito. | — |
| V-F1 ✔ | A | `resources/js/Pages/RecurringBilling/Index.tsx:1626-1634` (nova assinatura) e `:1813-1822` (editar) | O campo é `type="number"` com dica "0,00": a vírgula some ou o botão desabilita. | "Digitei 1.250,00 e não habilita" | Usar `ui/numeric-input-ptbr`. | sim |
| V-F2 | A | `RecurringBilling/_components/PlanoFormDrawer.tsx:151-152` | `parseFloat(...) \|\| 0`: valor que o navegador não aceita vira zero sem aviso. | "O preço do plano ficou zero" | `numeric-input-ptbr` e mínimo de 0,01. | sim |
| V-F3 | A | `Financeiro/AssinaturaAtualizar.tsx:227-235` | "Novo valor" com `type="number"`: com vírgula, a prévia some e o salvar trava. | "Não consigo reajustar" | O mesmo componente de valor BR. | sim |
| V-F4 | A | `RecurringBilling/Index.tsx:1757-1822`, `AssinaturaAtualizar.tsx:61-131` | Reajuste só à mão: sem índice, sem vigência, sem lote. Não diz se a fatura já emitida muda. | "Como aplico o IGP-M em todos? A fatura deste mês muda?" | Texto "vale a partir da próxima fatura". Reajuste em lote por índice, com prévia. | sim |
| V-F5 | A | `PlanoFormDrawer.tsx:148-153` | Mudar o preço do plano não diz o que acontece com as N assinaturas ligadas a ele. | "Os clientes antigos pagam o novo valor?" | Aviso "afeta N assinaturas" antes de salvar. Combina com V-B1. | — |
| V-F6 | M | `RecurringBilling/Index.tsx:573-579`, `Faturas/Index.tsx:473-478`, `Planos/Index.tsx:441-445` | Sparkline de MRR inventado: sempre sobe de 65–72% até o valor atual. | "Caí e o gráfico sobe?" | Esconder até haver histórico real. | — |
| V-F7 | M | `RecurringBilling/Index.tsx:1109-1125` | "Histórico de pagamentos" de 12 meses estimado no navegador, sem ligação com as faturas. | "Diz que falhou em março, mas pagou" | Remover ou ligar às faturas. | — |
| V-F8 | M | `RecurringBilling/Index.tsx:570`, `_components/PresentationMode.tsx:54` | Seta "↑" e sinal "+" fixos mesmo com queda. "baseline" sem explicação. | "Por que ↑ se perdi clientes?" | Seta conforme o sinal; trocar por "sem mês anterior". | — |
| V-F9 | M | `PresentationMode.tsx:30` | O MRR por plano usa critério diferente do MRR do topo e os totais não fecham. | "Não fecha com o MRR" | Mesmo critério nos dois. | — |
| V-F10 | M | `RecurringBilling/Index.tsx:444-446,652-653` | "MRR filtrado" soma assinaturas pausadas e ciclos não mensais como se fossem mensais. | "Filtrado maior que o total" | Normalizar por ciclo e excluir pausadas. | — |

## 4. Usabilidade (fora de valor)

| id | sev | arquivo:linha | o que trava | pergunta provável | sugestão | BR? |
|---|---|---|---|---|---|---|
| U-F1 ✔ | A | `RecurringBilling/_components/troubleshooters-data.ts:33,60,70` | O diagnóstico manda "escalar/notificar" um nome próprio fixo no código, que todos os clientes veem. | "Quem é essa pessoa?" | "o responsável financeiro" (configurável). | — |
| U-F2 | A | `RecurringBilling/Index.tsx:1058-1063,1085-1089` | Cancelar usa `window.prompt` já preenchido: um Enter cancela. Não diz o que acontece com faturas, Pix Automático e cartão. | "Cancelei sem querer" | Diálogo com motivo em lista e as consequências. | — |
| U-B1 ✔ | A | `Http/Controllers/ConfiguracoesController.php:65-88` | Mostra a régua (+3/+7/+15 dias) que nenhum job executa. Não há lembrete agendado no módulo nem no Kernel. | "A régua não cobra" | Marcar como "não ativa" até existir. | sim |
| U-F6 | A | `Configuracoes/Index.tsx:232-272,281-306` | Régua e NF automática aparecem como interruptor que não liga. | "Liguei e não funcionou" | Tirar a aparência de interruptor; dizer onde configurar hoje. | sim |
| U-B2 | A | `InvoiceGeneratorService.php:84` + `Routes/web.php` | O cron das 03:00 só cria a fatura interna; não emite boleto/Pix (só o Pix Automático, que nasce desligado). | "Gerou a fatura, cadê o boleto?" | Emitir pela `PaymentGatewayService` ou dizer na tela que não emite. | sim |
| U-F3 | A | `Faturas/Index.tsx:634-686` | A única ação na fatura é Cancelar: sem baixa manual, 2ª via, link do boleto/Pix, reenvio ou consulta ao banco. | "Pagou e segue em aberto, como dou baixa?" | Baixa manual com comprovante, sincronizar, 2ª via. | sim |
| U-F7 | A | `Faturas/Index.tsx` (sem coluna NF), `RecurringBilling/Index.tsx:1006-1016` | Não dá para ver nem emitir a NF de um boleto pago. Falta NFS-e mensal em lote. | "Onde está a nota da fatura paga?" | Coluna NF por fatura e emissão em lote. | sim (NFS-e) |
| U-B3 | A | `Routes/web.php` | Não há rota pública: sem portal do pagador nem 2ª via. | "Como o cliente tira a 2ª via?" | Portal com link assinado. | sim |
| U-B5 | M | `ConfiguracoesController.php:95` + `Modules/NfeBrasil/Listeners/EmitirNFeAoReceberPagamento.php:77,102` | `nfe_auto.ativo` fixo em false: a tela não diz quais 2 flags e qual opt-in faltam. | "Boleto pago não gerou NF" | Ler o estado real e listar o que falta. | sim |
| U-B4 ✔ | M | `RecurringBillingController.php:227-232` | "Pausada até dd/mm" não volta sozinha: nenhum job lê `paused_until`. | "Passou a data e não voltou a cobrar" | Agendar a retomada ou mudar o texto para "lembrete". | — |
| U-B6 | M | `ProcessAsaasWebhookJob.php:184-185` | Só o Asaas marca a fatura vencida; Inter e Pix seguem "em aberto". | "Por que não aparece vencida?" | Rotina diária que marca vencidas. | — |
| U-F3b | M | `RecurringBilling/Index.tsx:1067-1092` | Sem "cobrar agora", "retentar" ou "reenviar 2ª via" na assinatura. | "Como gero o boleto deste cliente agora?" | Botões de ação. | sim |
| U-F11 | M | `RecurringBilling/Index.tsx` | Não há geração em lote do mês com prévia. É a mesma dor do legado (§2). | "Como gero as cobranças do mês?" | "Gerar cobranças do período" com prévia. | sim |
| U-F4 | M | `RecurringBilling/Index.tsx:213-238,594-597` | "retentando 2/3", "falhou 3x" sem explicação e sem próxima data. "Retentar" não faz sentido para boleto. | "O que é retentando?" | Explicação ao passar o mouse e a data da próxima tentativa. | parcial |
| U-F5 | M | `Configuracoes/Index.tsx:192,225,278,350,354` | Jargão: "dunning", "Listener via NfeBrasil", "US-RB-044", "sandbox". | "O que é dunning?" | "Régua de cobrança". | — |
| U-F8 | M | `Faturas/Index.tsx:736-740` | Rodapé com rota HTTP e "audit log Spatie" visível ao usuário. | "Que código é esse?" | Remover. | — |
| U-F9 / U-B8 | M | `Faturas/Index.tsx:292,320-327`, `Http/Controllers/InvoiceController.php:129,133` | Motivo de cancelamento já vem "ACERTOS". O erro de permissão mostra o nome interno. O `CancelInvoiceRequest` (`notificar_cliente`) não é usado. | "O cliente foi avisado?" | Campo vazio ou lista de motivos; mensagem amigável. | — |
| U-F12 | M | `_components/JanaPanel.tsx:16-24,82-84` | "Jana · IA — Sugerir" mostra texto fixo como se fosse IA. | "A IA sempre diz o mesmo" | Chamar de "dica" ou ligar à IA. | — |
| U-F13 | M | `Financeiro/AssinaturaAtualizar.tsx:197,201-202,248,263` | Mostra "active", "cartao" e data ISO. | "O que é active?" | Rótulos em PT e data dd/mm/aaaa. | sim |
| U-B7 | M | `AssinaturaCobrancaService.php` (~85, ~150, ~306) | Mensagens técnicas: "Invoice já paga", exceção crua do banco. | "O que é esse erro?" | PT com instrução. | — |
| U-B9 | M | `AssinaturaCobrancaService.php` (ramo C6, HTTP 501) | Cancelamento no C6 é manual, e a fatura também fica aberta aqui. | "Cancelei no C6, e aqui?" | Botão "já cancelei no banco". | sim |
| U-B10 | M | `StoreAssinaturaRequest.php:45`, `PauseSubscriptionRequest.php:24` | A regra `date` aceita "11/12/2026" no formato americano, sem erro. | "A data ficou errada" | `date_format:Y-m-d` ou converter de dd/mm. | sim |
| U-F10 | M | sem tela | Sem link do portal do cliente por assinatura. | "Como o cliente acessa os boletos?" | Link copiável. | sim |
| U-B16 | B | `Modules/PaymentGateway/Http/Controllers/Webhooks/*` (~51, ~62) | `signature_invalid` / `credential_not_found` só aparecem no log. | "Configurei o webhook e nada baixa" | Alerta no painel de gateways. | — |
| U-F14 | B | `RecurringBilling/Index.tsx:1757-1759` | Editar assume "mensal" quando o ciclo é desconhecido. | "Meu anual virou mensal" | Mostrar o ciclo real e bloquear. | — |
| U-F15 / U-B11 / U-B12 / U-B15 | B | `Index.tsx:1061`, `Planos/Index.tsx:365`, `StorePlanRequest.php:66-71`, `StoreAssinaturaRequest.php:59`, drivers `AsaasDriver.php:67`/`C6Driver.php:162`/`BBApiDriver.php:255` | Códigos e inglês na mensagem ("422", "quarterly", "cartao", "Onda 4c"). | "O que é 422?" | Rótulos em PT num ponto único. | — |
| U-B13 | B | `RecurringBillingController.php:180` | A `observacao` do cancelamento é validada e não é gravada. | "Onde está o que escrevi?" | Gravar em `SubscriptionEvent`. | — |
| U-B14 | B | `RecurringBillingController.php:195` | Com a flag do Pix Automático desligada, a rota devolve 404 genérico. | "Página não encontrada" | Esconder o botão. | sim |
| U-F16 | B | `RecurringBilling/Index.tsx:1439-1530` | Nova assinatura sem dia de vencimento fixo e sem pro rata. | "Quero vencimento todo dia 10" | Campo "dia de vencimento". | sim |

## 5. Lente de particularidades brasileiras

| Item | Hoje | O que o usuário brasileiro espera ver |
|---|---|---|
| Boleto registrado | Existe pelos drivers do PaymentGateway, mas o gerador recorrente não o emite (U-B2), e cancelar a assinatura não o baixa (V-B2). | Gerar a assinatura e o boleto já sair registrado; cancelar e o boleto ser baixado no banco. |
| Pix cobrança | Não há emissão por fatura recorrente. | Pix copia-e-cola e QR em cada fatura, e baixa sozinho ao pagar. |
| Pix Automático | **Real**: QR gerado de verdade em `PixAutomaticoBloco.tsx`, com estados explicados. Nasce desligado por flag (decisão [W]). Com a flag desligada, a rota dá 404 genérico (U-B14). | Autorizar uma vez e debitar todo mês; status da autorização visível. |
| Carnê | Não existe. | Carnê com 12 boletos impresso de uma vez, comum no varejo e em mensalidades. |
| Multa 2% e juros 1% a.m. | Não configurável na tela (Configurações não tem). Existe no PaymentGateway por carteira, sem teto (V-B7), e a baixa mistura multa com juros (V-B8). | Padrão 2% de multa e 1% a.m. pro rata, já impresso no boleto e separado no recebimento. |
| Protesto | Não existe. | "Protestar após N dias" no boleto registrado. |
| Negativação | Não existe. | Envio a Serasa/SPC após N dias, com aviso prévio ao devedor (exigência do CDC). |
| Reajuste IGP-M/IPCA | Só à mão, uma assinatura por vez, e não chega à fatura com plano (V-B1, V-F4). | Escolher o índice, ver a prévia por contrato, aplicar em lote no aniversário e avisar o cliente. |
| Débito automático | Não existe (só cartão recorrente informativo e Pix Automático). | Débito em conta por convênio do banco. |
| NFS-e mensal | Existe a configuração fiscal por plano (CFOP / item LC 116). A emissão automática depende de 2 flags e de um opt-in invisíveis na tela (U-B5). Não há coluna NF por fatura nem emissão em lote (U-F7). | Fatura paga gera NFS-e sozinha e a nota aparece ao lado da fatura; emissão em lote no fim do mês. |
| Portal do pagador | Não existe (U-B3). | Link para o cliente ver boletos, 2ª via e notas. |

## 6. Ordem sugerida

1. **VALOR (decisão [W] + REGRA MESTRE):** V-B1, V-B2, V-B5 e os campos V-F1/V-F2/V-F3.
2. **Funcionalidade só visual:** U-B1/U-F6 (régua), V-F6/V-F7/V-F8 (gráficos inventados), U-F12 (Jana fixa), U-F1 (nome fixo). Correção barata, corta pergunta na hora.
3. **Ciclo do mês:** U-B2 (emitir boleto/Pix), U-F3 (baixa manual e 2ª via), U-F11 (geração em lote com prévia).
4. **BR:** multa/juros na Configuração, reajuste por índice em lote, NFS-e por fatura, portal.

## 7. Tarefas a medir no robô (`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md`)

Para entrar no método do robô (cada tarefa com fonte e passo esperado):

| # | Tarefa | Fonte | Onde o robô deve travar hoje |
|---|---|---|---|
| R-1 | Criar plano mensal com valor "1.250,00" | V-F2 | campo de valor recusa a vírgula |
| R-2 | Criar assinatura de um cliente nesse plano, vencimento dia 10 | V-F1, U-F16 | valor e falta de dia fixo |
| R-3 | Reajustar uma assinatura em 5% e conferir a próxima fatura | V-F3, V-B1 | campo de valor; a fatura sai com o valor antigo |
| R-4 | Dar baixa numa fatura que o cliente pagou fora | U-F3, V-B5 | não há ação de baixa |
| R-5 | Cancelar uma assinatura com boleto em aberto | U-F2, V-B2 | prompt sem consequências; o boleto segue ativo |
| R-6 | Achar a NF de uma fatura paga | U-F7, U-B5 | não há coluna nem explicação |

## 8. Limites

- Só leitura de código; nada foi aberto no navegador nem em produção.
- Linhas com "~" são aproximadas.
- Volume de chamados baixo: 8 relevantes em 12 meses, todos do legado. A severidade vem do código, não da frequência.
- Nenhum dado de cliente, valor em R$ ou PII neste documento.
