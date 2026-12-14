---
id: requisitos-jana-runbook-tela-unica
slug: jana-runbook-tela-unica
title: "Jana — Plano da tela única (Jana + Gerente) no menu do sistema"
type: runbook
module: Jana
tela: Jana/TelaUnica
owner: W
status: rascunho
date: "2026-12-14"
last_validated: "2026-12-14"
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
  - 0438-artefato-substitui-cowork-como-superficie-do-prototipo
  - 0499-gerente-de-gabinete-jana-cerebro-unico-whatsapp-do-dono-mcp
preconditions:
  - "Protótipo aprovado por [W]: item Jana do menu em prototipo-ui/cowork/Wagner/oimpresso.com.html (rota jana-unica)"
steps:
  - "Seguir as etapas do §4 na ordem; cada uma é um ou mais PRs e entra com a chave desligada"
  - "Conferir cada etapa na empresa 1 antes de abrir a próxima"
---

# Plano da tela única da Jana

> **Só plano: nenhuma etapa do §4 foi construída.** A situação do §3 foi lida no código em `7b6a505418`
> (2026-12-14), sem rodar. "Pronta" quer dizer que código e rota existem.

## 1. O protótipo

- Tela: `prototipo-ui/cowork/Wagner/jana-tela-unica.html` (fonte única).
- No menu: `jana-unica-page.jsx` monta essa tela no protótipo agrupado. O menu é o do sistema, o contador
  do item "Jana" é o número de decisões esperando, e a conversa continua ao sair e voltar.
- As telas ligadas a uma decisão têm "Abrir em …", que leva à tela do sistema.
- A Jana em abas, como está em produção, segue na rota `chat`, fora do menu, para comparar.

## 2. Como fica no sistema

| Hoje | Na tela única |
|---|---|
| Menu Jana → `/ia` (Painel), com 7 abas | Menu Jana → `/ia`, conversa no centro |
| Aba Painel | Resumo da manhã (conversa) e Metas (ao lado) |
| Aba Decisões (`/forja/motor`) | Cartão na conversa e Tarefas (ao lado) |
| Aba Conversa | O centro da tela |
| Aba Alertas | Alerta que pede ação vira decisão; o resto fica em Metas |
| Aba Ações (só registra) | Sai: quem propõe ação é o cartão do motor |
| Aba Memória | Ajustes |
| Aba Plataforma | Continua só para superadmin, fora da tela do dono |
| Conferir cobranças, no menu Finanças | Fica lá e também abre ao lado |

Quem é dono vê tudo. Usuário comum vê conversa, metas e memória dele, conforme a permissão; cartões,
tarefas e regras do dono não são enviados ao navegador dele.

## 3. Funções

| Função | Situação | O que falta |
|---|---|---|
| Aprovar, editar e recusar cartão | Pronta | Encaixar |
| Tarefas longas com etapas | Pronta | Encaixar; orientar e assumir a tarefa não existem |
| Rotinas e lembretes | Pronta | Encaixar |
| Metas | Pronta | Encaixar |
| Jeito de escrever, degraus de confiança | Pronta | Encaixar |
| Memória do negócio | Pronta, em dois lugares | Uma ler a outra |
| Desfazer (5 min) | Pronta só para mensagem | Estender a compra e preço |
| WhatsApp ao cliente | Desligada por empresa | O dono ligar. Só cobrança e lembrete saem hoje |
| Avisos no WhatsApp do dono | Desligada por empresa | O dono ligar; "quando a tarefa terminar" não existe |
| Agenda do dia | Desligada | Credencial Google ou Microsoft; lista na tela; instalações e entregas |
| Conversa única | Parcial | Há duas (`jana_conversas`, `forja_motor_conversas`) |
| Jana criar cartão na conversa | Parcial | Liberar as intenções no contrato; evento de cartão no streaming |
| "Depois" com data | Parcial | Gravar a data; hoje volta em cerca de 7 dias |
| Abrir telas ao lado | Parcial | Gavetas reaproveitáveis de título, cliente, OS, venda e produto |
| Caixa da semana | Parcial | Entregar 7 dias do `FluxoCaixaService` |
| Compra | Parcial | Hoje cria requisição; falta fornecedor e pedido |
| Pagamento | Parcial | Hoje só revisa; ligar à aprovação do título no Financeiro. Não paga no banco |
| Nota recusada | Parcial | Corrigir o cadastro e retransmitir depois do sim |
| Preço | Parcial | Hoje grava proposta e não toca o cadastro, por regra escrita no código |
| Regras por cliente | Parcial | Regra de horário é anotada, mas não aplicada |
| Pausa geral | Parcial | O campo existe, sem botão; o que já foi aprovado sai mesmo em pausa |
| Busca nas conversas | Parcial | Buscar no conteúdo; hoje só no título |
| Foto de nota | Parcial | Há leitor de boleto; falta o de nota e o lançamento |
| Gráfico na resposta | Parcial | Evento próprio no streaming |
| Orçamento pela conversa | Não existe | O cálculo existe na Comunicação Visual; falta a ferramenta da Jana |
| Prontos com versões | Não existe | Tabela, versões e editor |
| Assuntos e memória por assunto | Não existe | Campo de assunto na conversa, no cartão e na memória |
| Voz | Não existe | Ditado e leitura no navegador; a do protótipo só funciona no Claude |

## 4. Etapas

1. **Consertos antes de juntar.** A conversa da Jana devolve resposta guardada para pergunta igual ou
   parecida antes de consultar o motor (`LaravelAiSdkDriver::responderChatStream`): pedido e pergunta de
   decisão não podem usar essa resposta. Criar o botão de pausa, e a pausa segurar também o já aprovado.
2. **A tela, com o que está pronto.** Conversa no centro; Tarefas, Metas e Ajustes ao lado, reusando as
   peças atuais. Chave por empresa, desligada. Contador no menu.
3. **Uma conversa só.** A Jana cria o cartão na conversa. O sim usa a mesma rota de decisão de hoje, que
   confere o texto exato que o dono viu.
4. **Telas ao lado.** Título, cliente, OS, venda e produto; caixa da semana; agenda; busca nas conversas.
5. **O sim que executa.** Aviso de atraso, orçamento parado e recompra; nota; aprovação de pagamento;
   pedido de compra. Um PR por ação, cada um com chave. Preço depende de decisão de [W].
6. **Guardar e organizar.** Prontos com versões; assuntos com memória própria; "depois" com data.
7. **Pedir de outro jeito.** Orçamento pela conversa; foto de nota; gráfico; voz.
8. **Troca.** Empresa 1 por 7 dias; depois `/ia` abre a tela única e as abas antigas redirecionam.

## 5. O que não pode acontecer

- A IA aprovar, ou o cartão sair com texto diferente do que o dono viu.
- "Aprovado" aparecer como "feito" quando a ação só preparou: o rótulo diz o que aconteceu de verdade.
- Dado do dono chegar ao navegador de usuário comum. A permissão é conferida no servidor.
- Valor, preço ou estoque mudar sem a dupla conferência e a tabela antes → depois da regra mestre.

## 6. Decisões de [W]

- Preço: aprovar muda o cadastro, ou continua só gravando a proposta?
