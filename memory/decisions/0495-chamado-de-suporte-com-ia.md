---
slug: 0495-chamado-de-suporte-com-ia
number: 495
title: "Chamado de suporte com IA — o cliente sempre pode reclamar, e a IA trata primeiro"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
decided_by: [W]
decided_at: "2026-12-11"
module: vozdocliente
quarter: 2026-Q4
tags: [suporte, chamado, ia, jana, voz-do-cliente, whatsapp, atendimento]
supersedes: []
supersedes_partially: []
amends: ["0105-cliente-como-sinal-guiar-sem-mandar"]
superseded_by: []
related:
  - "0105-cliente-como-sinal-guiar-sem-mandar"
  - "0093-multi-tenant-isolation-tier-0"
  - "0035-stack-ai-canonica-wagner-2026-04-26"
  - "0150-kb-unificado-grafo-conhecimento-modulo-ia-central"
  - "0305-modo-suporte-cross-tenant-exceto-operador"
  - "0476-vivafibro-cobranca-teste-gratis-e-somente-leitura"
pii: false
review_triggers:
  - "Mais da metade dos chamados vai para pessoa em 30 dias → a IA não está resolvendo; rever fontes e escopo"
  - "Cliente reabrir chamado que a IA deu como resolvido em mais de 1 a cada 5 → rever o critério de 'resolvido'"
  - "Custo de IA por chamado passar do que o cliente paga pelo uso → rever modelo e cobrança"
  - "Qualquer chamado em que a IA altere dado do cliente → violação desta ADR, parar e investigar"
---

# 0495 — Chamado de suporte com IA

## Contexto

[W] 2026-12-11, textual: *"o cliente vai poder abrir um chamado de suporte sempre, ou seja sempre reclamar.
e vai ser a própria IA quem vai resolver"*.

O que existe hoje, medido no `main` e em produção em 11/12/2026:

- **Botão "Reclamar ou sugerir"** (`Modules/VozDoCliente`, tabela `voz_sinais`). Grava o relato literal, a
  tela de origem e a gravidade. Mas é **sinal para o nosso backlog** (ADR 0105), não chamado: ninguém
  responde ao cliente. E é add-on pago (`vozdocliente_module`), que nenhuma empresa tem; só o superadmin
  consegue relatar. Em produção há 1 relato.
- **Feedback do WhatsApp e do formulário por link** (`Modules/Whatsapp`, tabela `clients_feedbacks`). O
  atendente transcreve o que o cliente disse e faz a triagem à mão em `/atendimento/feedback`.
- **Transcrição de áudio**: passa a ser por canal de atendimento e cobrada por uso (US-WA-330). Até
  11/12 estava travada para a WR2: 1.049 áudios em 30 dias, nenhum transcrito.
- **IA**: `KbAnswerAgent` (Jana) responde a partir de documentos recuperados; o manual do sistema mora em
  `memory/GUIA-DO-SISTEMA.md` (rota `/documentacao`); a base de conhecimento é o módulo KB.

Cada peça resolve um pedaço, e nenhuma fecha o ciclo com o cliente. Em dezembro, uma tentativa de juntar
as duas caixas lendo as duas tabelas lado a lado (PR #12240) misturou módulos e deixou a triagem em dois
lugares. [W] recusou o caminho: *"não misture os módulos"*.

## Decisão

1. **Existe uma entidade só: o chamado.** Ele mora no módulo `VozDoCliente`, que passa a ser o dono do
   suporte ao cliente. Cada chamado tem empresa, quem abriu, canal de entrada, texto literal (nunca
   reescrito), tela de origem quando houver, situação e o histórico de respostas.
2. **Qualquer canal abre o mesmo chamado, e cada módulo fica no seu lugar.** O chamado é da empresa
   **cliente**, não de quem o recebeu. No WhatsApp a reclamação chega no número da WR2 (empresa 1), e
   hoje nada liga o contato à empresa cliente: o `clients_feedbacks` guarda só um `cliente_slug` em texto.
   Antes de o WhatsApp abrir chamado, o contato precisa estar ligado à empresa cliente; sem essa ligação,
   o chamado vai para a fila humana para alguém identificar a empresa, e a IA não lê dado nenhum.
   Quanto à gravação, o botão grava direto. O
   WhatsApp e o formulário **não escrevem na tabela do chamado**: chamam o contrato do `VozDoCliente`
   (`AbrirChamado`) com o texto (o áudio já transcrito, quando o canal tem transcrição ligada). O
   `VozDoCliente` não lê tabela de outro módulo.
3. **O cliente sempre pode abrir chamado, e abrir chamado não é cobrado.** O botão aparece para todo
   usuário de toda empresa, sem pacote. Cobrar por reclamação faria o cliente pagar pelo nosso defeito e
   o desestimularia a reclamar, que é o contrário do que se quer. O que é cobrado por uso é o que a
   empresa usa no atendimento **dela**: a transcrição de áudio dos canais dela (US-WA-330). Se a IA do
   chamado entrar no preço, é como plano, não por chamado; decisão do [W], fora do git.
4. **A IA trata o chamado antes de uma pessoa.** Ela pode:
   - responder dúvida de uso com o manual e a base de conhecimento, sabendo em que tela o cliente estava;
   - diagnosticar lendo os dados da empresa do cliente, **só leitura** e sempre com o `business_id` dele;
   - quando é defeito do sistema, abrir a tarefa para o desenvolvimento (MCP `tasks-create`) e dizer ao
     cliente que foi aberta.
5. **A IA nunca altera dado do cliente.** Corrigir cadastro, configuração, valor ou estoque passa por uma
   pessoa. Ela pode **propor** a correção no chamado; quem aplica é humano.
6. **O cliente fecha o ciclo.** Toda resposta da IA pergunta "resolveu?". Sim fecha o chamado. Não, ou
   nenhuma resposta da IA com confiança, passa o chamado para a fila humana com o que a IA já viu.
   **A fila humana é a nossa equipe de suporte**, não a empresa cliente: o superadmin e quem tem a
   capacidade de suporte da ADR 0305, vendo os chamados de todas as empresas (PR #12238). A empresa
   cliente vê os próprios chamados e as respostas.
7. **A IA só resolve o que está escrito.** Dúvida de uso ela responde com o manual do sistema
   (`memory/GUIA-DO-SISTEMA.md`) e a ajuda de cada tela. A base de conhecimento (módulo KB) hoje é quase
   toda documento interno de governança (BRIEFING do KB, medido em 2026-07-17); a IA não usa documento
   interno para responder cliente. Escrever o manual de uso das telas faz parte da onda 3. Defeito a IA
   não resolve: ela confirma, abre a tarefa e avisa o cliente.
8. **O relato continua sendo sinal.** Chamado fechado como defeito ou como pedido de melhoria segue
   alimentando o backlog, como a ADR 0105 manda. Esta ADR emenda a 0105 só no ponto de que o cliente
   passa a ter resposta; o critério do backlog não muda.

## Fora desta decisão

- Atendimento comercial no WhatsApp (venda, orçamento). Isso é a Inbox e o bot de menu (US-WA-324/327).
- O Modo Suporte cross-tenant da equipe (ADR 0305) continua só leitura e separado: é a pessoa olhando a
  empresa do cliente; aqui é a IA respondendo dentro da empresa dele.
- Migrar os `clients_feedbacks` antigos. Eles ficam onde estão; só os novos passam a virar chamado.
- Empresa que guarda dado de saúde: a IA do chamado **não lê** os dados clínicos (prontuário, laudo).
  Ela responde dúvida de uso e encaminha; o diagnóstico em dado de saúde é sempre humano.

## Consequências

- O PR #12240 (caixa lendo as duas tabelas) é fechado. O PR #12238 (superadmin vê todas as empresas) e a
  US-WA-330 (transcrição por canal) seguem, porque servem a este fluxo.
- O `VozDoCliente` deixa de ser add-on: o pacote `vozdocliente_module` sai do botão. A permissão
  `vozdocliente.triar` continua sendo de quem atende a fila humana.
- O feedback do WhatsApp (`/atendimento/feedback`) passa a abrir chamado. A tela de triagem dele perde o
  papel de caixa e vira histórico.
- Custo: cada chamado custa tokens de IA, e esse custo é nosso. Ele é registrado por empresa desde a
  primeira resposta, para sabermos quanto o suporte de cada cliente custa.
- Risco principal: a IA responder errado com confiança. A defesa é o "resolveu?" do cliente, o
  encaminhamento por baixa confiança e o gatilho de revisão sobre reabertura.

## Ondas

| Onda | Entrega | US |
|---|---|---|
| 1 | Entidade chamado + contrato `AbrirChamado`; botão para todos abre chamado; fila humana na caixa | US-VOZDOCLIENTE-004, US-VOZDOCLIENTE-005 |
| 2 | Ligar o contato do WhatsApp à empresa cliente; WhatsApp e formulário abrem chamado pelo contrato | US-VOZDOCLIENTE-006 |
| 3 | Manual de uso das telas; IA responde dúvida de uso com ele e pergunta "resolveu?" | US-VOZDOCLIENTE-007 |
| 4 | IA diagnostica em só leitura e abre tarefa de defeito | US-VOZDOCLIENTE-008 |
