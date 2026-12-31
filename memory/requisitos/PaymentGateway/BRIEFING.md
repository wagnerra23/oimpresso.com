---
id: requisitos-payment-gateway-briefing
module: PaymentGateway
status: parcial
status_nota: "em uso interno na empresa dona do SaaS e com drivers novos (C6, BB, Cora, Sicredi) ainda sem cobrança real confirmada aqui"
updated_at: "2026-12-31"
---

# BRIEFING — PaymentGateway

> Estado do código em `origin/main` (`dae526b21d`) em 2026-12-22. Volume e variáveis de ambiente de
> produção não foram medidos nesta atualização.

## Estado atual
Camada técnica de cobrança do oimpresso: boleto, Pix, cartão, retorno CNAB, avisos dos bancos e cofre de credenciais. Venda, Financeiro, RecurringBilling e Superadmin cobram por ela, sem saber qual banco está embaixo. Foi extraída do RecurringBilling pela ADR 0170, hoje arquivada; qual ADR passa a ser o charter do módulo é decisão pendente do [W].

O caminho completo de "cobrança emitida" até "venda e título baixados" está no [SDD de baixa de cobrança](SDD-baixa-de-cobranca-v1.0.md). O escopo está no [SCOPE](SCOPE.md), o contrato no [CONTRACTS](CONTRACTS.md) e a operação no [RUNBOOK](RUNBOOK-operacao-cobranca.md).

## Capacidades
- **Drivers de API:** Inter, Asaas, C6, Banco do Brasil, Cora, Sicredi, Sicoob, Pagar.me e Pix Automático do BCB (`Services/Drivers/`). C6, BB, Cora e Sicredi foram escritos ou refeitos em dezembro de 2026 pela API oficial de cada banco.
- **CNAB:** remessa e PDF do boleto, e leitura do retorno, por banco (`Services/Cnab/Drivers/`).
- **Inter por arquivo:** um arquivo leva o lote do dia, e a tela "Arquivos do Inter" abre no passo de hoje (enviar, trazer a confirmação, trazer os pagamentos). Quem troca arquivos tem permissão própria (US-PG-016).
- **Aviso do banco dá baixa sozinho:** aviso autêntico faz o sistema perguntar ao banco e gravar o valor e a data que o banco informa. O nome do evento não decide nada (`ConferirCobrancaDoAvisoJob`, UC-COB-13).
- **Avisos recusados sem prova de origem:** cada gateway tem a sua validação e, sem segredo cadastrado, a resposta é `401` (`WebhookProcessor::validateSignature`). C6, Cora e Sicredi não assinam os avisos; neles vale o identificador ou o token da URL, e o aviso serve só de gatilho.
- **Baixa única:** a cobrança é travada no banco antes de ser marcada; dois avisos juntos geram um `CobrancaPaga` só.
- **Conferência agendada no Inter:** Pix a cada 10 minutos; boletos da mensalidade de hora em hora, só nas empresas configuradas.
- **C6 no detalhe da Cobrança:** 2ª via em PDF, consultar e cancelar direto no banco (UC-COB-32..34). A baixa pela consulta e a conferência de hora em hora existem e nascem desligadas (`PAYMENTGATEWAY_C6_CONFERIR_BOLETOS`, decisão [W]).
- **Pagamento chega à venda e ao título:** a cobrança paga de uma venda vira pagamento nela, e o boleto de um título baixa esse título, em qualquer empresa.
- **Cobrança do fim do teste × contrato:** quando o contrato de mensalidade nasce, a cobrança do teste em aberto cai no banco; a já paga só avisa a equipe. A rotina das 08:00 repete o que faltou, e `paymentgateway:teste-e-contrato` conta os casos (US-RB-086).
- **Fila própria:** worker agendado para a fila `paymentgateway`.
- **Credenciais:** `config_json` criptografado; credencial já usada é desativada, não apagada; telas exigem `business_settings.access`.
- **Trilha:** avisos e retornos CNAB só crescem.
- **Maquininha (TEF):** contrato e simulador prontos, com a chave `SELLS_TEF_ENABLED` desligada por padrão. Não há driver de adquirente real.

## Chaves que mexem em valor
| Chave | Padrão | Efeito |
|---|---|---|
| `PAYMENTGATEWAY_LANCAR_PAGAMENTO_NA_VENDA` | **ligada** desde 2026-12-11, decisão [W] | cobrança paga vira pagamento na venda |
| `PAYMENTGATEWAY_RETRY_ORPHAN_WEBHOOKS_ENABLED` | desligada | reprocessa aviso que chegou antes da cobrança |
| `RB_MARCAR_FATURA_PAGA_POR_COBRANCA` | desligada | cobrança paga quita a fatura da assinatura |
| `PAYMENTGATEWAY_C6_CONFERIR_BOLETOS` | desligada | boleto do C6 pago no banco vira baixa pela conferência de hora em hora e pelo botão "Consultar" |
| `RB_COBRAR_PIX_AUTOMATICO` | desligada | processa avisos do Pix Automático |

## Em revisão
- [#13014](https://github.com/wagnerra23/oimpresso.com/pull/13014): limite de taxa nos webhooks, recusa de credencial inativa e resposta igual quando a empresa não tem gateway (US-PG-003, parcial).
- [#13062](https://github.com/wagnerra23/oimpresso.com/pull/13062) e [#13120](https://github.com/wagnerra23/oimpresso.com/pull/13120): retorno CNAB com prévia; só aplica depois de confirmar.

## Gaps
- **Aviso de Pix do Inter:** a URL não está cadastrada (US-PG-005) e a autenticação esperada pelo código não é a que o Inter usa (US-PG-006). Quem cobre é a conferência agendada.
- **Outros bancos não têm conferência agendada:** aviso perdido só se resolve por consulta manual.
- **Regras que divergem entre os caminhos de baixa:** cobrança cancelada que recebe pagamento e valor pago diferente do cobrado. Pedem decisão do [W] (SDD §5.5).
- **Banco do Brasil pela API:** falta cadastrar a credencial e fazer o smoke na homologação (US-PG-015).
- **Estorno:** não é uniforme entre os drivers (US-PG-010).
- **SPEC atrasado em relação ao código:** US-PG-001 e US-PG-002 têm código e teste, mas seguem `todo` por falta de aceite.

## Última mudança
2026-12-30: 2ª via, consultar e cancelar o boleto do C6 pelo detalhe da Cobrança; a conta destino certa na lista ([#13752](https://github.com/wagnerra23/oimpresso.com/pull/13752)). 2026-12-22: boleto do Inter passa a completar linha digitável e Pix depois da emissão, e o pago dá baixa sozinho ([#12946](https://github.com/wagnerra23/oimpresso.com/pull/12946)). Antes, em dezembro: drivers de C6, BB, Cora e Sicredi, e a correção das cobranças com status vazio ([#12162](https://github.com/wagnerra23/oimpresso.com/pull/12162)). Em novembro: correções da auditoria de 2026-11-19, com trava contra baixa dupla, isolamento entre empresas, fila sem worker e trilha que só cresce.

A nota de mercado vive na [CAPTERRA-FICHA](CAPTERRA-FICHA.md), não aqui.
