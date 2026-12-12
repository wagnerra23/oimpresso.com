---
slug: 0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440
number: 497
title: "Envio de mensagem ao cliente pela Jana, com aprovação do dono — extensão da ADR 0440"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-12"
module: jana
quarter: 2026-Q4
tags: [jana, ia, whatsapp, cobranca, envio-a-terceiro, aprovacao-humana, multi-tenant]
supersedes: []
supersedes_partially: []
amends: ["0440-jana-propoe-acao-usuario-confirma"]
superseded_by: []
related:
  - "0440-jana-propoe-acao-usuario-confirma"
  - "0496-motor-de-decisao-regra-medida-ia-so-escreve"
  - "0093-multi-tenant-isolation-tier-0"
  - "0141-agents-tool-use-pattern-claude-code"
pii: false
review_triggers:
  - "Mensagem enviada com valor, título ou destinatário diferente do banco → violação, parar o envio"
  - "Reclamação de cliente final por excesso de mensagens → rever limites de frequência"
  - "Bloqueio ou aviso do canal de WhatsApp por volume → rever limites e canal"
  - "Pedido de envio sem aprovação (automático) → ADR própria"
---

# ADR 0497 — Envio de mensagem ao cliente pela Jana, com aprovação do dono (extensão da ADR 0440)

## Contexto

A ADR 0440 (item 5) deixou "envio a terceiro" fora das primeiras ações da Jana até ter ADR própria.
O motor de decisão (ADR 0496) precisa enviar mensagens da empresa para os clientes dela: lembrete de
cobrança com link de pagamento, lembrete de orçamento, aviso de atraso de entrega e reativação. Os
serviços de envio já existem (`NotificadorClienteWhatsapp`, `EnvioDeCobrancaAoCliente`,
`LinkDePagamentoDoTitulo`). Esta é a ADR própria que a 0440 pede para esse caso.
O Wagner aceitou esta ADR em 2026-12-12. Aceitar não liga o envio: a chave `envio_cliente` continua
desligada no código e ligá-la é uma mudança revisada à parte.

## Decisão

1. **Escopo:** mensagem da empresa para um contato cadastrado dela, pelos canais que o oimpresso já
   usa (WhatsApp e e-mail). Pagamento, baixa, documento fiscal e mensagem a fornecedor continuam
   fora e exigem ADR própria.
2. **Campos vêm do banco.** Destinatário, valor, número do título ou da OS e link saem do banco. O
   modelo só redige o texto em volta. Antes do envio, todo valor e número citado no texto é conferido
   com o banco; se não bater, a proposta é descartada.
3. **Aprovação por mensagem ou por lote exibido.** Quem tem permissão de enviar cobrança aprova cada
   mensagem, ou um lote mostrado inteiro (cada destinatário e cada texto). A aprovação vale só para o
   que foi mostrado.
4. **Limites de frequência:** no máximo 1 mensagem do motor por cliente a cada 48 h; título com
   lembrete da régua ou boleto reemitido há menos de 48 h fica de fora; só em horário comercial;
   cliente que pediu para não receber não recebe.
5. **Resposta do cliente** é lida pelo leitor isolado da ADR 0496 e vira intenção num JSON fechado.
   Dizer que já pagou nunca baixa título: vira tarefa de conferência. Contestação vira tarefa para
   uma pessoa.
6. **Auditoria** por `business_id`: proposta, aprovação, texto enviado, entrega e resposta.
7. **Atrás de flag** própria, desligada por padrão (`copiloto.envio_cliente.enabled`).

## Justificativa

Mantém a regra da 0440 (a Jana propõe, a pessoa confirma, o serviço da tela executa) e fecha as
duas portas de erro mais caras de um envio: valor ou destinatário errado (vêm do banco e são
conferidos) e excesso de contato (limites fixos). O lote exibido evita um clique por mensagem sem
virar envio automático.

Reabrir se os gatilhos acenderem ou se o canal de WhatsApp mudar.

## Consequências

**Positivas:** a cobrança e os lembretes passam a sair com um toque do dono; tudo auditado; o texto
da IA não consegue mudar valor nem destinatário.

**Negativas / Trade-offs:** a conferência de valores pode descartar mensagens boas com número
formatado de outro jeito; o canal de WhatsApp em produção não é a API oficial, então volume alto
tem risco de bloqueio do número.

**Riscos mitigados:** cobrança errada, mensagem para a pessoa errada, cliente incomodado, baixa
indevida por "já paguei", envio sem decisão humana.

## Referências

- ADR 0440 — a Jana propõe, o usuário confirma (item 5 estendido aqui)
- ADR 0496 — motor de decisão
- `Modules/Whatsapp/Services/Notify/NotificadorClienteWhatsapp.php`, `Modules/Financeiro/Services/EnvioDeCobrancaAoCliente.php`
