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
  - 0500-motor-de-decisao-muda-da-forja-para-a-jana
  - 0501-jana-modulo-nucleo-todo-modulo-se-conecta
preconditions:
  - "Protótipo aprovado por [W]: item Jana do menu em prototipo-ui/cowork/Wagner/oimpresso.com.html (rota jana-unica)"
steps:
  - "Seguir as etapas do §4 na ordem; cada uma é um ou mais PRs e entra com a chave desligada"
  - "Conferir cada etapa na empresa 1 antes de abrir a próxima"
---

# Plano da tela única da Jana

> **Etapa 1 do §4 construída nos PRs #12390 (resposta guardada) e #12391 (pausa); as outras, não.** A situação do §3 foi lida no código em `7b6a505418`
> (2026-12-14), sem rodar. "Pronta" quer dizer que código e rota existem.

## 1. O protótipo

- Tela: `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (fonte única).
- No menu: `jana-unica-page.jsx` monta essa tela no protótipo agrupado. O menu é o do sistema, o contador
  do item "Jana" é o número de decisões esperando, e a conversa continua ao sair e voltar.
- As telas ligadas a uma decisão têm "Abrir em …", que leva à tela do sistema.
- A Jana em abas, como está em produção, segue na rota `chat`, fora do menu, para comparar.

### Seis mudanças aprovadas em 2026-12-14 (uso como o Claude Duet)

[W]: "Sim, aprovo as seis". Estão no protótipo e na tela do sistema (`/ia/unica`, chave desligada), menos
"Prontos", que entra na etapa 6 (em 2026-12-16 [W] trocou o nome para **Artefatos**; Arquivos não, que é nome de módulo). O arquivo da mudança 4 é hoje a planilha do resultado do trabalho longo.

1. Abre com uma mensagem curta. Caixa, agenda, metas e o que foi feito à noite só aparecem se a pessoa pedir.
2. A decisão é uma mensagem da Jana, uma por vez, com **Sim**, **Editar** e **Depois**. "Não fazer" fica dentro
   de Depois. O que não é para hoje espera a pessoa tocar em "Ver agora".
3. Tarefas tem duas listas, **Com você** e **Com a Jana**. Agenda, sugestões e adiadas ficam recolhidas.
4. Quando termina, ela avisa na conversa com o arquivo. A mensagem entra abaixo da decisão aberta, para o botão
   Sim não mudar de lugar, e não apaga o que a pessoa está escrevendo.
5. A barra tem Tarefas, Artefatos (era Prontos) e Ajustes. **Metas** continua sendo uma parte da Jana, mas abre pela conversa e
   por Ajustes.
6. No celular ficam só a conversa, o campo de escrever e um ícone, que abre o resto.

Fica o que o Duet não tem: ver o trabalho acontecendo, desfazer e limites do que ela faz sozinha.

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

### Nome e estrutura

**O nome é Jana.** No menu, na tela, no celular e nos avisos. O módulo é `Modules/Jana` e o endereço é
`/ia`. Já era a decisão da ADR 0499 ("Jana é o cérebro único"). "Gerente", "Motor", "Decisões do dia",
"Painel" e "Copiloto" deixam de aparecer para quem usa; "motor" fica só no código, para a parte que decide
por regra.

A Jana tem cinco partes. Função nova entra em uma delas; não se cria sexta parte, item de menu nem módulo.

| Parte | Responde a | O que mora nela | Código hoje |
|---|---|---|---|
| **Conversa** | Quero falar ou pedir | Resumo da manhã, cartão para decidir, histórico, assuntos | `Pages/Jana/Chat` e conversa do motor |
| **Tarefas** | O que está andando? | Precisa de você, em andamento, rotinas e lembretes | `Pages/Forja/Motor/Index` e `Tarefas` |
| **Artefatos** (era Prontos) | Onde está o que ela fez? | Documentos e listas terminados, com versões | Não existe (etapa 6) |
| **Metas** | Como estou indo? | Metas, atalho para os números (Visão geral), alerta que não pede ação | o Painel, que saiu em 2026-12-31, e `Alertas` |
| **Ajustes** | O que ela sabe e pode fazer? | Pausa, o que faz sozinha, regras por cliente, memória, jeito de escrever, avisos | `Pages/Jana/Memoria` e seções de `Motor/Index` |

As telas de trabalho abrem ao lado, mas não são da Jana: título é do Financeiro, OS é da Produção, venda é
de Vendas. Quem grava é sempre o módulo dono.

**Telas**

| Tela | Destino |
|---|---|
| Painel, Conversa, Alertas, Ações, Memória (`/ia/*`) | Saem na etapa 8; o endereço antigo leva à parte certa |
| Decisões do dia e Tarefas (`/forja/motor`) | Saem na etapa 8; idem |
| Aprovar pelo celular | Fica: é o link do WhatsApp |
| Conferir cobranças | Fica em Finanças e abre ao lado |
| Plataforma | Fica, só superadmin |
| Jana Pro (`/ia/pro`) | Fica até [W] definir o plano |

**Módulos:** nenhum é substituído. A Forja volta a ser só a ferramenta do time: a parte que decide
muda para `Modules/Jana/Motor` já, sem esperar a etapa 8 (ADR 0501). A Jana é o núcleo: todo módulo se conecta
a ela como descrito em `RUNBOOK-conectar-modulo.md`, e as configurações dos módulos aparecem em Ajustes.

**Para saber onde uma coisa nova entra**, nesta ordem:

1. É dado ou regra de outro módulo (preço, título, OS)? Fica nele; a Jana só mostra e pede.
2. A pessoa precisa dizer sim? É cartão na Conversa, e aparece em Tarefas.
3. Acontece sem ela olhar? É rotina, em Tarefas.
4. É resultado para abrir depois? Artefatos.
5. É número para acompanhar? Metas.
6. Muda o jeito de a Jana agir? Ajustes.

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
| Avisos no WhatsApp do dono | Desligada por empresa | O dono ligar; "quando a tarefa terminar" fica só na tela por ora: o aviso "Terminei" na conversa abre o arquivo (UC-JUNICA-68). Decisão [W] 2026-12-17: o dono não recebe mensagem sempre; o aviso fora da tela se liga **por módulo**, quando uma parte da empresa precisa olhar, e quem liga é a pessoa ou a Jana ("ele pode ligar ou a IA pode ligar"). Ainda não construído |
| Agenda do dia | Desligada | Credencial Google ou Microsoft; lista na tela; instalações e entregas |
| Conversa única | Pronta | Falta a pergunta feita pelo WhatsApp do dono, que ainda não entra no histórico |
| Jana criar cartão na conversa | Parcial | Liberar as intenções no contrato; evento de cartão no streaming |
| "Depois" com data | Parcial | Gravar a data; hoje volta em cerca de 7 dias |
| Abrir telas ao lado | Parcial | Gavetas reaproveitáveis de título, cliente, OS, venda e produto |
| Dividir conversa e painel (barra ajustável) | Só no protótipo | Guardar a medida por usuário; o protótipo guarda no navegador |
| Caixa da semana | Parcial | Entregar 7 dias do `FluxoCaixaService` |
| Compra | Parcial | Com a chave `janaSimPedidoCompra` ligada, o sim abre um rascunho de pedido por fornecedor (sem preço) na tela de Compras; desligada, cria requisição |
| Pagamento | Parcial | Hoje só revisa; ligar à aprovação do título no Financeiro. Não paga no banco |
| Nota recusada | Parcial | O sim retransmite pelo NfeBrasil atrás de `janaSimCorrigirNfe` (desligada) quando a causa já pode estar resolvida; o motor não corrige cadastro, e sem mudança segue o recado ao contador |
| Preço | Parcial | Hoje grava proposta e não toca o cadastro, por regra escrita no código |
| Regras por cliente | Parcial | Regra de horário é anotada, mas não aplicada |
| Pausa geral | Parcial | O campo existe, sem botão; o que já foi aprovado sai mesmo em pausa |
| Lista de conversas (ícone na barra: nova, busca, assuntos e anteriores) | Parcial | A aba Conversa já tem lista; falta reunir assuntos e contador de decisões |
| Busca nas conversas | Parcial | Buscar no conteúdo; hoje só no título |
| Foto de nota | Pronta | A Jana lê a foto e a conta a pagar abre preenchida ao lado; só grava no Salvar do Financeiro (UC-JUNICA-65) |
| Gráfico na resposta | Pronta para o caixa | Evento `grafico` no streaming (UC-JUNICA-74); outras ferramentas passam a devolver `grafico` |
| Orçamento pela conversa | Pronta | Monta e grava depois do sim (chave na empresa 1); pelo WhatsApp do dono vira o cartão e o código grava em rascunho (UC-JUNICA-64) |
| Artefatos com versões | Pronta | Tarefa longa e o que ela monta a pedido na conversa (UC-JUNICA-54, 60 a 62 e 66) |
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
6. **Guardar e organizar.** Artefatos com versões; assuntos com memória própria; "depois" com data.
7. **Pedir de outro jeito.** Orçamento pela conversa; foto de nota; gráfico; voz.
8. **Troca.** Empresa 1 por 7 dias; depois `/ia` abre a tela única e as abas antigas redirecionam.

**Estado em 2026-12-14.** Etapa 1 no main (#12390, #12391). Etapa 2 construída: peças (#12396), tela em
`/ia/unica` com a chave `useV2JanaTelaUnica` desligada (#12397) e contador no menu. Falta nela: ligar a chave na
empresa 1 e conferir a tela, o contador e o botão de pausa com dados reais. Etapa 3 construída: "cobra o João" e
recado montam a decisão na conversa (UC-JUNICA-15), e o histórico das duas conversas é um só (UC-MOTOR-417). Etapa 4
começada: o título (UC-JUNICA-16), o cliente (UC-JUNICA-17), a venda e a OS (UC-JUNICA-18), o
produto (UC-JUNICA-19) e o caixa previsto (UC-JUNICA-20) abrem ao lado, a busca acha a conversa pelo que foi dito (UC-JUNICA-21) e a agenda de hoje do dono aparece em Tarefas (UC-JUNICA-22). Entregas de OS e instalações na agenda ficam para quando esses módulos se conectarem.

**Estado em 2026-12-15.** Etapa 4: o registro de que a Jana fala na resposta abre ao lado (UC-JUNICA-29), com até
três em abas, e o orçamento da gráfica abre ao lado (UC-JUNICA-30), atrás da chave `useJanaTelasAoLadoNaConversa`.
Etapa 7 começada: orçamento de gráfica pela conversa, gravado em rascunho só depois do sim (UC-JUNICA-28), atrás da
chave `useJanaOrcamentoPelaConversa`. As duas chaves ligam só na empresa 1 pelo workflow
`jana-orcamento-ao-lado-liga-biz1.yml`, depois do merge. A resposta do motor cita o cliente, os títulos e a OS de cada cartão,
então os botões saem também para título e OS. _(2026-12-17: as abas por conversa voltam depois de recarregar ou de uma visita inteira, também no celular, UC-JUNICA-67; o orçamento pelo WhatsApp do dono é o UC-JUNICA-64.)_

**Estado em 2026-12-17.** As chaves por empresa da tela única saíram do código por decisão [W] ("retire a chave e
ligue para todos"): a tela e `/ia` levando a ela, Assuntos, Registro, Artefatos (com Corrigir e Pedir uma mudança),
as telas ao lado na conversa, o rascunho ao lado, o orçamento pela conversa e a Jana no WhatsApp do dono valem para
toda empresa, inclusive a ROTA LIVRE. O orçamento pedido no chat abre a calculadora ao lado; o cartão fica só como
reserva quando a tabela dos rascunhos não existe. Os workflows `jana-tela-unica-liga-biz1.yml` e
`jana-orcamento-ao-lado-liga-biz1.yml` saíram junto: não há mais chave a ligar.
Etapa 7: o gráfico vem dentro da resposta (UC-JUNICA-74), começando pelo caixa da semana, num evento `grafico`
próprio do streaming, só a partir do resultado da ferramenta. Ordem escolhida por [W] para o resto da etapa 7: gráfico,
depois aprovar orçamento pelo WhatsApp do dono, depois foto de nota (que lê e monta o rascunho do lançamento ao lado, e
só grava quando a pessoa salva).

Etapa 6, Artefatos: além do resultado da tarefa longa, entra o que a Jana monta a pedido na conversa (relatório,
lista, documento, texto), guardado como um trabalho já feito de tipo próprio, na mesma tabela das tarefas e com as
mesmas versões, sem tabela nova (UC-JUNICA-66). Orçamento fica de fora: é rascunho do módulo (decisão [W] 2026-12-17).

**Etapa 8, primeira parte (2026-12-17).** Os 7 dias na empresa 1 foram pulados (decisão [W]). Levam à tela única,
com `?classico=1` de saída (UC-JUNICA-70): `/ia/conversa` e `/ia/conversas/{id}` (a mesma conversa), `/ia/metas` e
ver/editar/criar meta (Metas ao lado, `?lado=metas`). Ficam, porque a tela única só tem o link para elas: Alertas
(`/ia/alertas` e a configuração), Ações (`/ia/acoes`, a fila de aprovação), Memória (`/ia/memoria`, o que a Jana
lembra). Ficam pela tabela acima: Jana Pro (a tela Plataforma foi excluída por [W] em 2026-12-30). Falta: Decisões do dia e Tarefas
(`/forja/motor`, rotas da Forja) e trazer Alertas, Ações e Memória para dentro da tela única antes de levá-las.

**Painel (2026-12-31).** `Jana/Index` saiu. `/ia` e `/ia?classico=1` levam à tela única (UC-JUNICA-99); os números
estão na Visão geral (`/home`, US-DASH-007) e "Números do negócio", em Metas, abre ela.

**Estado em 2026-12-17, etapa 5.** O lembrete de orçamento parado (`lembrar_orcamento`) passa a sair com o sim
do dono no cartão, atrás da chave por empresa `janaSimLembrarOrcamento`, desligada (UC-MOTOR-480 a 484). Ligada
só na empresa 1 por decisão [W] (2026-12-17), pelo `jana-sim-chaves-liga-biz1.yml` depois do merge. Já saíam assim o aviso de atraso (`janaSimAvisoAtrasoOs`) e a aprovação de pagamento
(`janaSimAprovaPagamento`). Faltam a recompra, a nota e o pedido de compra.

**Estado em 2026-12-18, etapa 5.** A recompra (contato com o cliente que parou de comprar, `reativar_cliente`)
passa a sair com o sim do dono no cartão, atrás da chave por empresa `janaSimReativarCliente`, desligada
(UC-MOTOR-485 a 489). Ligada só na empresa 1 por decisão [W] (2026-12-18), pelo `jana-sim-chaves-liga-biz1.yml` depois do merge. O texto continua sem oferta, preço ou desconto: cita só a data da última compra. Faltam a nota
e o pedido de compra.

**Estado em 2026-12-18, etapa 5.** A nota recusada (`corrigir_nfe_rejeitada`) passa a ser retransmitida com o sim
do dono no cartão, atrás da chave por empresa `janaSimCorrigirNfe`, desligada (UC-MOTOR-490 a 494). O motor não
corrige cadastro: o cartão vira "retransmitir" só com erro no envio ou com o cadastro do código da SEFAZ (cliente,
produtos da venda ou empresa) mudado depois da rejeição; duplicidade e uso denegado nunca. Fora disso segue o
recado ao contador. A retransmissão é a do botão do Fiscal (`NfeService::retransmitir`, a nota antiga fica
inutilizada, nunca apagada), por contrato do núcleo e num job da fila depois do sim. Ligar na empresa 1 é decisão
[W].

**Estado em 2026-12-18, etapa 5 (pedido de compra).** O sim do dono no cartão de reposição (`repor_estoque`),
atrás da chave por empresa `janaSimPedidoCompra`, desligada, abre um rascunho de compra nova por fornecedor (o da
última compra do item) na tela de Compras, para a pessoa que disse sim conferir e salvar (UC-MOTOR-495 a 498). Só
produto e quantidade: a Jana não grava preço, total, linha de compra nem estoque; o custo e o total são os da tela,
e o pedido só existe no Salvar de sempre. A cotação ao fornecedor segue pelo cartão de mensagem. Chave desligada e
"faz e me avisa" seguem na requisição. Ligar em alguma empresa é decisão [W].

### Módulos ajustados

Ligações lidas no código em `dc4cf5dd5f` (2026-12-14), sem rodar. O motor já lê os sinais de todos estes
módulos; a coluna da direita é só o que muda.

| Módulo | O que muda | Etapas |
|---|---|---|
| Jana | Tela única, conversa única, assuntos, prontos, resposta guardada | 1, 2, 3, 6, 7, 8 |
| Forja (motor) | Pausa, cartão criado na conversa, "depois" com data, ações novas | 1, 3, 5, 6 |
| Menu e permissões | Contador, dono × usuário comum, chave por empresa | 2, 8 |
| Financeiro | Título e caixa da semana ao lado; aprovação de pagamento; foto de nota | 4, 5, 7 |
| Cliente e CRM | Ficha ao lado; recompra; regras por cliente | 4, 5 |
| Vendas | Venda ao lado; orçamento parado | 4, 5 |
| Produção, Repair e Oficina | OS ao lado; entregas na agenda; aviso de atraso | 4, 5 |
| Comunicação Visual | Instalações na agenda; orçamento pela conversa | 4, 7 |
| Compras | Da requisição ao pedido com fornecedor | 5 |
| Produto | Produto ao lado; preço, conforme a decisão do §6 | 4, 5 |
| NfeBrasil e Fiscal | Retransmitir a nota pelo sim (contrato `RetransmissaoDeNota`); o cadastro segue corrigido pela empresa | 5 |
| Whatsapp | Enviar o aviso de atraso, o orçamento e a recompra; avisar que a tarefa terminou | 5 |

Ponto só fornece sinais (férias e divergência) e não muda.

## 5. O que não pode acontecer

- A IA aprovar, ou o cartão sair com texto diferente do que o dono viu.
- "Aprovado" aparecer como "feito" quando a ação só preparou: o rótulo diz o que aconteceu de verdade.
- Dado do dono chegar ao navegador de usuário comum. A permissão é conferida no servidor.
- Valor, preço ou estoque mudar sem a dupla conferência e a tabela antes → depois da regra mestre.

## 6. Decisões de [W]

- Preço: aprovar muda o cadastro, ou continua só gravando a proposta?
- ~~Casa do código~~ **decidido em 2026-12-14 (ADRs 0500 e 0501):** o motor muda de `Modules/Forja` para
  `Modules/Jana/Motor` sem esperar a etapa 8, só mudança de pasta, sem renomear as tabelas `forja_motor_*`.
- Quem usa: só o dono, ou a equipe também, cada um com o que pode ver? Recomendação: começar pelo dono.
- Plano: a Jana entra em todos os pacotes ou só no Jana Pro?
- ~~Quem confirma a mudança feita pelo chat~~ **decidido em 2026-12-15:** "o formulário preenchido esperando salvar,
  como o Claude Code". A Jana preenche a tela ao lado e a pessoa salva ou descarta (§7 e §8).

## 7. Papéis (decisão de [W] em 2026-12-15)

[W]: "software do futuro vai ser só chat, módulo base e representação ao lado. Hoje ainda vai precisar das telas,
mas ela vai ter que se adaptar para aparecer ao lado do chat: a pessoa pede, o chat encontra, abre e modifica ao
lado" — "a pessoa ou o próprio chat" — "o formulário preenchido esperando salvar, como o Claude Code".

| Papel | Faz | Não faz |
|---|---|---|
| **Pessoa** (dono ou usuário) | Pede no chat, vê a tela ao lado, edita, **Salva** ou **Descarta**. É a única que confirma uma mudança. | — |
| **Jana** (o chat) | Entende o pedido, encontra o registro, abre a tela ao lado e **preenche o formulário** como rascunho, com o antes → depois marcado. Explica o que mudou e por quê. | Não salva. Não calcula valor nem estoque. Não vê nem preenche o que a pessoa não pode. Não grava por outro caminho que não o do módulo. |
| **Módulo** (a base) | É dono do dado e da regra: confere empresa e permissão no servidor, valida, calcula preço, total e estoque, e grava. Um só caminho de gravação para a pessoa e para a Jana. | Não confia no que chega do navegador nem da IA: recalcula. |
| **Tela ao lado** (a representação) | A **mesma tela do sistema**, no modo lateral: mostra o registro, recebe o rascunho da Jana, marca os campos alterados, tem Salvar e Descartar e avisa o chat quando salva. | Não é uma segunda tela nem um resumo: as funções são as da tela. O que não couber ao lado abre a tela inteira. |
| **Moldura lateral** (`/ia/unica`) | Abre a tela por tipo e id, até três em abas, guardadas por conversa; recarrega depois de salvar e conta à conversa o que mudou. | Não tem regra de negócio. |
| **Cartão de decisão** (motor) | Fica para o que **não tem tela**: cobrança e recado, ações em lote, trabalho em segundo plano. | Não substitui a tela quando ela existe. |

**Regra única de salvar:** quem salva é sempre a pessoa, na tela ao lado. Mudança que mexe em valor, estoque,
envio a cliente ou que não tem volta mostra o antes → depois do módulo (regra mestre) antes do Salvar.

**A ficha resumo de hoje** (§4 etapa 4) vira só o estado "carregando" da tela, e sai de cada tipo quando a tela
dele couber ao lado. O orçamento pela conversa (UC-JUNICA-28, hoje um cartão) passa a abrir a calculadora da
Comunicação visual preenchida quando ela couber ao lado.

## 8. Telas ao lado de verdade — etapas

Casos de uso: UC-JUNICA-31 a 40 (previstos, abaixo; o 32 já está no contrato). Cada tela adaptada ganha o caso
"abre ao lado" no `.casos.md` dela, e o teste que ela já tem passa a rodar também no modo lateral: um teste por tela,
não um por tela e outro por painel.

1. **Moldura:** abrir a tela real por tipo e id na lateral (modo lateral, sem o menu do sistema), abas por conversa,
   recarregar e avisar o chat depois de salvar (UC-JUNICA-31, 33, 40; as abas por conversa já são o UC-JUNICA-23).
2. **Rascunho da Jana:** a ferramenta preenche o formulário pela regra do módulo, com o antes → depois, e espera
   Salvar (UC-JUNICA-34, 35, 36, 37).
3. **Telas, uma por PR, na ordem do que a Jana mais cita:** venda e orçamento (já abre em gaveta por
   `/sells?open=`), OS da gráfica, cliente, título a receber e a pagar, orçamento da gráfica (UC-JUNICA-32).
4. **Desfazer e conflito** onde o módulo permite (UC-JUNICA-37, 38).
5. **Cartão só para o que não tem tela** (UC-JUNICA-39).

**Custo (pergunta de [W] em 2026-12-15: "refazer duas vendas ou duas compras inteiras vai custar caro?").** Não se
refaz tela nenhuma. A tela ao lado é a **mesma rota** do módulo carregada num quadro sem menu (`?lado=1`); dentro do
quadro a largura é a do painel, e as telas que já se ajustam ao celular se ajustam ali. O que se constrói uma vez só,
para todas as telas: a moldura sem menu (etapa 1) e a proposta da Jana guardada no servidor que o formulário lê e
destaca (etapa 2). O que cada tela paga: caber em cerca de 576 px e ler a proposta no próprio formulário; o salvar,
as regras e os testes continuam os dela. Pesquisa e medição no código em
[`2026-12-15-arte-registro-ao-lado-da-conversa.md`](../../sessions/2026-12-15-arte-registro-ao-lado-da-conversa.md).

### Casos previstos (UC-JUNICA-31 a 40)

Ids reservados. Cada caso passa para `resources/js/Pages/Jana/TelaUnica.casos.md` no PR que o constrói, junto com o
teste que o cita; o `casos-gate` não aceita caso no contrato sem teste.

> **UC-JUNICA-31 a 40: telas ao lado de verdade** (decisão de [W] em 2026-12-15, papéis no `RUNBOOK-tela-unica.md` §7).
> A pessoa pede, a Jana encontra e abre a **mesma tela do sistema** ao lado; a pessoa ou a Jana modificam ali. A Jana
> preenche o formulário e espera a pessoa **Salvar**, como o Claude Code mostra a mudança e espera o aceite. Ainda
> não construídos.

#### UC-JUNICA-31 — [T0] Pedir no chat abre a tela do registro ao lado
**Aceite:** A pessoa pede ("abre o orçamento do João", "mostra a OS 123") e a Jana encontra o registro pela busca do
módulo dono e abre a tela dele ao lado da conversa, no modo lateral, sem o menu do sistema. Mais de um registro
possível: a Jana pergunta qual, com a lista curta. Registro que a pessoa não pode ver, de outra empresa ou inexistente:
"não encontrei", sem dizer qual motivo. Abrir não muda nada.

**Regressão que defende:** abrir registro de outra empresa, ou a Jana "adivinhar" um registro quando havia dúvida.

> 2026-12-15: entregue para a OS da gráfica (contrato em `TelaUnica.casos.md`). Cada módulo diz como achar o tipo
> dele pela tag `jana.encontra-ao-lado`; os outros tipos entram um por PR.
> 2026-12-15: o registro pedido abre direto em "Tela"; o aberto por botão segue no "Resumo".
> 2026-12-15: a venda também (pelo número ou pelo cliente, com a regra da lista de Pedidos).
> 2026-12-15: o cliente também (pelo nome, com "só os próprios").
> 2026-12-15: o orçamento da gráfica também (pelo número ou pelo cliente).

#### UC-JUNICA-32 — A tela ao lado é a mesma tela do sistema
Construído: "Resumo | Tela" no registro ao lado (contrato em `TelaUnica.casos.md`). Falta por tela, na etapa 3:
caber em cerca de 45% de uma tela de 1280px e o teste que a tela já tem rodar também no modo lateral.

#### UC-JUNICA-33 — [T0] A pessoa edita ao lado e a conversa sabe o que mudou
**Aceite:** A pessoa muda um campo na tela ao lado e salva. A gravação é a da tela (mesma validação, mesma
permissão, mesma auditoria). Depois de salvar, a tela recarrega e a conversa recebe uma linha curta do que mudou
("Prazo da OS 123: 18/12 → 20/12"), que a Jana usa na próxima resposta.

**Regressão que defende:** a conversa falar do registro com o dado de antes de a pessoa salvar.

#### UC-JUNICA-34 — [T0] A Jana preenche o formulário e espera a pessoa salvar
**Aceite:** A pessoa pede uma mudança ("muda o prazo da OS 123 para sexta", "põe 10% de desconto no orçamento do
João"). A Jana abre a tela ao lado com o formulário já preenchido, cada campo alterado marcado com o valor de antes e
o novo, e uma linha dizendo o que ela mudou. **Nada é gravado** até a pessoa tocar em **Salvar**. **Descartar** volta
tudo ao que estava. A pessoa pode ajustar o rascunho à mão antes de salvar. Trocar de conversa ou fechar a aba com
rascunho aberto pergunta antes.

**Regressão que defende:** a IA gravar sozinha, ou a pessoa salvar sem ver o que a IA mudou.

> **2026-12-15:** a etapa da OS e o prazo do orçamento da gráfica entregues. O caso vivo está em `resources/js/Pages/Jana/TelaUnica.casos.md` (UC-JUNICA-34).

#### UC-JUNICA-35 — [T0] A Jana só preenche o que a pessoa pode mudar
**Aceite:** O rascunho passa pela mesma regra da tela para a pessoa da sessão: campo que ela não pode editar não é
preenchido, e a Jana diz que esse ela não pode mudar. Registro de outra empresa nunca abre. A permissão é conferida
no servidor ao preencher e de novo ao salvar.

**Regressão que defende:** a IA servir de atalho para mudar o que a pessoa não pode.

#### UC-JUNICA-36 — [T0] Valor e estoque: o módulo calcula, a IA não
**Aceite:** Em mudança que mexe em valor ou estoque, a Jana preenche só as entradas (item, quantidade, medida,
desconto); total, preço, imposto e saldo são calculados pelo módulo antes de aparecer na tela, com o antes → depois.
Salvar grava exatamente o que foi mostrado. Se o cadastro mudou entre mostrar e salvar, a tela avisa, recalcula e
pede para salvar de novo. Envio a cliente nunca sai do salvar sem dizer isso no botão.

**Regressão que defende:** valor inventado pela IA, ou gravado diferente do que a pessoa viu (regra mestre de valor e estoque).

> **2026-12-15:** começado pelo orçamento novo da gráfica. O caso vivo está em `resources/js/Pages/Jana/TelaUnica.casos.md` (UC-JUNICA-36).

#### UC-JUNICA-37 — Outro mudou o registro enquanto o rascunho esperava
**Aceite:** Se outra pessoa salvou o mesmo registro depois que a Jana preencheu, Salvar não sobrescreve: a tela mostra
o que mudou e pede para refazer o rascunho sobre o registro novo.

**Regressão que defende:** apagar sem aviso a mudança de um colega.

_2026-12-15 · feito para a etapa da OS da gráfica:_ o `POST /comunicacao-visual/api/os/{id}/etapa` com o id do rascunho
confere, sob a trava da OS, que a etapa ainda é a de onde a Jana partiu; se não for, responde 409 com o que mudou e não
grava. A ficha recarrega e mostra o rascunho vencido.

#### UC-JUNICA-38 — Desfazer depois de salvar, onde o módulo permite
**Aceite:** Logo depois de salvar, a conversa oferece "Desfazer" quando o módulo sabe voltar (como a mensagem hoje,
5 min). Onde não há volta (nota emitida, mensagem enviada), o botão Salvar diz isso antes.

**Regressão que defende:** a pessoa achar que pode voltar atrás em algo que não tem volta.

> **2026-12-15:** o prazo do orçamento da gráfica ganhou "Desfazer" por 5 minutos, quando o Salvar mudou só o prazo. O caso vivo está em `resources/js/Pages/Jana/TelaUnica.casos.md` (UC-JUNICA-38).

_2026-12-15 · feito para a etapa da OS da gráfica:_ o contrato `PreencheAoLado` ganhou `sem_volta` por campo. A etapa
da OS só avança pela tela, então leva a frase, que a Jana diz e a ficha mostra acima do Salvar. "Desfazer" na conversa
fica para o primeiro registro cuja tela saiba voltar.

_2026-12-16 · "Desfazer" na conversa:_ contrato novo `DesfazAoLado` (par do `PreencheAoLado`, mesmo `tipo`). O
primeiro é o prazo do orçamento da gráfica: a resposta do `mudou-ao-lado` traz a oferta e
`POST /ia/unica/conversas/{id}/desfazer-ao-lado` volta pelo mesmo caminho da calculadora.
Pegadinha: o desfazer mora numa classe própria (`DesfazPrazoDoOrcamentoAoLado`), não na que preenche.
As duas interfaces declaram a constante `TAG`, e uma classe que implementa as duas dá erro fatal ao
carregar (o processo do Pest morre sem mensagem).

#### UC-JUNICA-39 — O cartão fica para o que não tem tela
**Aceite:** Cobrança, recado, ação em lote e trabalho em segundo plano continuam no cartão de decisão (UC-JUNICA-11 e
15). Mudança num registro que tem tela ao lado é sempre o formulário (UC-JUNICA-34). O orçamento pela conversa
(UC-JUNICA-28) passa a abrir a calculadora da Comunicação visual preenchida quando ela couber ao lado.

**Regressão que defende:** dois jeitos de confirmar a mesma mudança.

> **2026-12-15:** entregue. O orçamento pela conversa abre a calculadora preenchida ao lado no lugar do cartão; o caso vivo está em `resources/js/Pages/Jana/TelaUnica.casos.md` (UC-JUNICA-39).

_2026-12-15 · primeira metade:_ a calculadora da gráfica abre preenchida por um rascunho da Jana
(`/comunicacao-visual?rascunho={id}`, tipo `orcamento_grafica_novo`), com o preço por m² do cadastro de agora; o
Salvar é o de sempre e fecha o rascunho. A segunda metade troca o cartão do UC-JUNICA-28 por esse rascunho aberto ao
lado, depois da medição da calculadora a 576px.

#### UC-JUNICA-40 — No celular a tela cobre a conversa
**Aceite:** Estreito, a tela ao lado abre por cima da conversa, que continua viva por baixo; "Voltar à conversa" não
perde o rascunho.

**Regressão que defende:** a tela espremida ao lado da conversa num celular.

> **2026-12-15:** entregue. O caso vivo, com o botão "Tela" que volta à tela escondida, está em `resources/js/Pages/Jana/TelaUnica.casos.md` (UC-JUNICA-40).
