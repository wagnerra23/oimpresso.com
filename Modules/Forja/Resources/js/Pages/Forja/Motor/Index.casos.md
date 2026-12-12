---
id: resources-js-pages-forja-motor-index-casos
casos: Forja · motor de decisão · /forja/motor
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-12"
---

# Casos de uso — /forja/motor

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (Pest escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.
> Persona: **dono da empresa**. Todos nascem 🧪: os testes rodam só no CI.

## UC-MOTOR-01 · O dono vê só as sugestões da própria empresa
Dado duas empresas com títulos vencidos, quando o ciclo roda para cada uma, cada empresa só tem tarefas com os próprios clientes e o limiar vem do próprio faturamento.
Status: 🧪 (`Tests/Feature/Motor/MotorIsolamentoTest.php`)

## UC-MOTOR-02 · Rodar de novo no mesmo dia não duplica
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-03 · Ninguém decide tarefa de outra empresa
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-04 · Recusar pede motivo
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-05 · Cliente com OS atrasada não recebe cobrança
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-06 · O motor aprende só com o que o dono aprovou, e na empresa certa
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-07 · Grupo de controle nunca vira proposta
Status: 🧪 (`MotorIsolamentoTest.php`)

## UC-MOTOR-08 · Nada é enviado a cliente nesta fase
Status: 🧪 (`MotorArquiteturaTest.php`)

## UC-MOTOR-10 · Título grande vencendo em até 3 dias vira lembrete
Dado títulos a receber em aberto vencendo de hoje até hoje + 3 dias, quando o ciclo roda, a empresa recebe um lembrete por cliente só quando o total do cliente chega ao limiar de aviso (maior entre o mínimo e 3% do faturamento de 30 dias, ou o limiar da política). Título vencido fica com a cobrança; o que vence depois de 3 dias fica fora. Prazo curto, R$ em jogo = total, explicação com os ids dos títulos. Rendeu = metade baixada em 7 dias.
Status: 🧪 (`Tests/Feature/Motor/Fontes/CaixaVendasFontesTest.php`)

## UC-MOTOR-11 · Título grande de outra empresa nunca entra no lembrete
Dado a empresa 2 com títulos vencendo, inclusive de um cliente com o mesmo id de um cliente da empresa 1, o lembrete da empresa 1 só soma os títulos e o nome da própria empresa.
Status: 🧪 (`CaixaVendasFontesTest.php`)

## UC-MOTOR-12 · Furo de caixa previsto em 30 dias vira revisão de caixa
Dado o saldo das contas bancárias (sem as apagadas) mais o a receber menos o a pagar que vencem nos próximos 30 dias, quando algum dia fica negativo, a empresa recebe uma revisão de caixa com o tamanho do furo no pior dia, a data do primeiro dia negativo e os maiores títulos a pagar. Sem saldo bancário cadastrado, a conta usa só a diferença a receber − a pagar e diz isso. O sinal `furo_caixa_30d` é gravado todo dia. Rendeu = furo caiu à metade em 14 dias.
Status: 🧪 (`CaixaVendasFontesTest.php`)

## UC-MOTOR-13 · Caixa de outra empresa não mexe na projeção
Dado a empresa 2 com saldo e recebíveis altos, a projeção da empresa 1 usa só as próprias contas e títulos, e o a pagar da empresa 1 não fura o caixa da 2.
Status: 🧪 (`CaixaVendasFontesTest.php`)

## UC-MOTOR-14 · Orçamento enviado sem resposta há 3 dias vira lembrete
Dado orçamentos de venda (Vendas › Orçamentos, etapa "enviado" ou cotação sem etapa) e orçamentos da gráfica (Comunicação Visual, status "enviado", sem OS e dentro da validade), quando estão parados há 3 dias ou mais, a empresa recebe um lembrete por orçamento com número, cliente, valor e dias parado. Rascunho, aprovado, vencido ou já com OS ficam fora. O orçamento da gráfica usa o mesmo assunto da revisão de margem, para a margem ser revista antes de insistir. Rendeu = virou venda/OS ou foi aprovado em 14 dias.
Status: 🧪 (`CaixaVendasFontesTest.php`)

## UC-MOTOR-15 · Orçamento de outra empresa nunca aparece nem muda a conta
Dado orçamentos e histórico de etapas da empresa 2 (inclusive uma linha da empresa 2 apontando para a venda da empresa 1), a empresa 1 só vê os próprios orçamentos e os dias parados vêm do próprio histórico.
Status: 🧪 (`CaixaVendasFontesTest.php`)

## UC-MOTOR-16 · Cliente que parou de comprar há mais de 180 dias vira reativação
Dado clientes com venda finalizada e não cancelada cuja última compra foi há mais de 180 dias, a empresa recebe uma reativação por cliente com R$ em jogo = ticket médio dos 12 meses antes da última compra, só os 20 maiores. O cliente balcão fica de fora; venda cancelada ou rascunho não conta. Rendeu = nova venda do cliente em 30 dias.
Status: 🧪 (`CaixaVendasFontesTest.php`)

## UC-MOTOR-17 · Venda de outra empresa não reativa nem esconde cliente
Dado uma venda recente na empresa 2 com o mesmo id de cliente de um cliente parado da empresa 1, o cliente da empresa 1 continua parado; os clientes parados da empresa 2 não aparecem.
Status: 🧪 (`CaixaVendasFontesTest.php`)

## UC-MOTOR-18 · Vendas do mês abaixo da meta viram revisão de vendas
Dado uma meta da Jana em R$ de faturamento com período vigente, quando as vendas até ontem ficam no amarelo ou no vermelho contra o esperado em linha reta (alvo × dias decorridos ÷ dias do período), a empresa recebe uma revisão de vendas com realizado, esperado, desvio e quanto falta. Sem meta, compara com a média dos mesmos dias nos 3 meses anteriores e propõe abaixo de −15%. O sinal `vendas_mes` é gravado. Rendeu = o período fechou com ao menos 95% do alvo.
Status: 🧪 (`CaixaVendasFontesTest.php`)

## UC-MOTOR-19 · Meta e vendas de outra empresa nunca entram na régua
Dado a empresa 2 com meta e vendas altas, a empresa 1 sem meta usa a média dos próprios 3 meses anteriores, sem a meta nem as vendas da empresa 2.
Status: 🧪 (`CaixaVendasFontesTest.php`)

## UC-MOTOR-20 · OS atrasada ou que vence hoje vira proposta de aviso ao cliente
Dado OS no Quadro da Produção atrasadas ou vencendo hoje, o motor propõe uma tarefa por OS (`avisar_atraso_os`, chave `os:<id>` / `op:<id>`), com o valor da OS (ou do orçamento) e o cliente do módulo dono (`assunto cliente:<id>`); OS no prazo fica fora. Nada é enviado: o dono decide.
Status: 🧪 (`Tests/Feature/Motor/Fontes/EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-21 · OS de outra empresa nunca completa o cartão
Um cartão da empresa 1 apontando para o id de uma OS da empresa 2 sai sem valor e sem cliente; o valor e o cliente só aparecem no ciclo da empresa 2.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-22 · Aviso de atraso rendeu = OS concluída em até 7 dias
No fim da janela, a OS concluída até a data limite conta como sucesso com o valor da OS; concluída depois não conta; a empresa 2 não mede OS da empresa 1.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-23 · Estoque abaixo do mínimo vira UMA proposta por empresa
Itens com saldo abaixo de `alert_quantity` (só produto com controle de estoque) entram numa única tarefa `repor_estoque` (chave `empresa`), até 30 itens, os de maior valor em falta primeiro; R$ em jogo = Σ (mínimo − saldo) × preço de venda, limitado ao menor entre 20 mil reais e 25% do faturamento de 30 dias.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-24 · Estoque de outra empresa não entra
Saldo de produto de outra empresa, ou saldo num local de outra empresa, não aparece na proposta de reposição.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-25 · Orçamento aberto abaixo da margem mínima vira proposta de revisão
Orçamento `rascunho`/`enviado` cuja margem (receita − custo congelado nos itens) fica abaixo de `margem_minima` (20%) vira `revisar_margem_orcamento` com assunto `orcamento:<id>` e R$ em jogo = o que falta no preço para chegar à mínima. Orçamento com item sem custo fica fora (e é contado).
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-26 · A margem do orçamento só soma itens da própria empresa
Item de outra empresa pendurado no id do orçamento não altera a margem dele.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-27 · Revisão de margem rendeu = repreçado ou cancelado
No fim da janela (14 dias), o orçamento com margem na mínima ou acima, ou recusado/expirado, conta como sucesso; sem mudança, não. A empresa 2 não mede orçamento da empresa 1.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-28 · Produto vendido abaixo do custo vira proposta de revisão de preço
Vendas finalizadas dos últimos 30 dias com preço da linha abaixo do custo de compra cadastrado viram `revisar_preco_produto` por variação (chave `produto:<variation_id>`, as 10 de maior prejuízo), com R$ em jogo = prejuízo líquido de devolução. Rascunho, venda antiga e variação sem custo ficam fora.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-29 · Venda ou produto de outra empresa não entra no prejuízo
Venda da empresa 2 com variação da empresa 1 não soma em nenhuma das duas; cada empresa só vê o próprio produto.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-30 · Certificado A1 vencendo em até 30 dias vira proposta com risco fiscal
Certificado ativo com validade em até 30 dias vira `renovar_certificado` (chave `certificado:<id>`), risco fiscal, prazo curto com 7 dias ou menos, R$ em jogo = faturamento de 30 dias ÷ 30 × 3 dias. Com outro certificado ativo do mesmo titular válido por mais tempo, nada é proposto e a medida rende.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-31 · Certificado de outra empresa não propõe nem conta como renovação
O certificado renovado da empresa 2 não cala o aviso da empresa 1 nem conta como renovação dela.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-32 · Nota rejeitada nas últimas 72 h vira proposta de correção
NF-e/NFC-e `rejeitada` ou `erro_envio` e NFS-e rejeitada atualizadas nos últimos 3 dias viram `corrigir_nfe_rejeitada` (chave `nfe:<id>` / `nfse:<id>`), com o valor da nota, o cStat no título, risco fiscal e prazo curto. Nota autorizada ou mais antiga fica fora.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-33 · Nota rejeitada de outra empresa não aparece
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-34 · Correção de nota rendeu = autorizada ou substituída
No fim da janela (3 dias), a nota autorizada (ou outra emissão autorizada da mesma venda) conta como sucesso com o valor da nota; a empresa 2 não enxerga a nota da empresa 1.
Status: 🧪 (`EntregaMargemFiscalFontesTest.php`)

## UC-MOTOR-40 · O resumo da manhã traz as 3 decisões do topo da própria empresa
Dado propostas do grupo tratado em duas empresas, quando o resumo da empresa 1 é montado, ele lista só as 3 de maior nota da empresa 1, na ordem da tela, sem casos do controle nem já decididos, e diz quantas sobram.
Status: 🧪 (`Tests/Feature/Motor/MotorResumoTest.php`)

## UC-MOTOR-41 · O resumo traz os números do caixa da empresa
Dado sinais do dia (vencido a receber, vendas do mês, furo de caixa em 30 dias), o texto mostra os três em reais; sinal ausente fica de fora, sem inventar.
Status: 🧪 (`MotorResumoTest.php`)

## UC-MOTOR-42 · Um resumo por empresa e por dia
Montar de novo no mesmo dia atualiza a mesma linha: não duplica, não reavisa e não apaga o "lido".
Status: 🧪 (`MotorResumoTest.php`)

## UC-MOTOR-43 · A IA não muda número do resumo
Com `projectmgmt.motor.resumo_ia` ligado, se o texto da IA traz um número que não está no texto da regra, fica o texto da regra (`redigido_por = regra`). Se todos os números batem, fica o da IA (`redigido_por = ia`). Desligado (padrão), a IA nem é chamada.
Status: 🧪 (`MotorResumoTest.php`)

## UC-MOTOR-44 · Aviso só dentro do sistema
O resumo marca `notificado_em` e aparece no topo da tela; nada vai por WhatsApp, e-mail ou notificação externa nesta fase.
Status: 🧪 (`MotorResumoTest.php` + `MotorArquiteturaTest.php`)

## UC-MOTOR-45 · Abrir a tela marca o resumo como lido
Quando o dono abre /forja/motor, o resumo de hoje ganha `lido_em` e a etiqueta "Novo" some na próxima visita. O superadmin olhando não marca.
Status: 🧪 (`MotorResumoTest.php`)

## UC-MOTOR-46 · Filtrar as propostas por objetivo
Os chips Todos, Caixa, Vendas, Entrega, Margem e Fiscal mostram a contagem de cada objetivo e filtram a lista sem mudar a ordem da nota.
Status: 🧪 (`MotorResumoTest.php`, contagens; o filtro na tela não tem teste de navegador)

## UC-MOTOR-47 · O ciclo de eventos só mexe nas ações de prazo curto
`forja:motor:ciclo --eventos` roda só as fontes de `projectmgmt.motor.acoes_eventos`, não expira nem mede, e não chama as outras fontes.
Status: 🧪 (`MotorResumoTest.php`)

## UC-MOTOR-48 · Motor desligado não monta resumo
Com a política da empresa desligada, o resumo não é montado nem gravado.
Status: 🧪 (`MotorResumoTest.php`)
