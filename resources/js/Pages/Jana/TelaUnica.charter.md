---
id: resources-js-pages-jana-telaunica-charter
page: /ia/unica
component: resources/js/Pages/Jana/TelaUnica.tsx
owner: wagner
status: live
last_validated: "2026-12-18"
smoke: "2026-12-18 — render prod OK em /ia/unica (navegador do app, sessão WR2 Sistemas, 1280 x 800, tema escuro), depois do deploy de #12754, #12755, #12757 e #12758: conversa centrada em 760 px, campo 760 x 46, fala 15 px, título da decisão 18 px, botões 38 px; com um título aberto, a aba fica na barra, tocar nela leva o foco a #jana-lado-conteudo e Esconder o painel esconde; atalho Jana com aria-current único; cartão de uso abre no anel. Medido com a sonda do design-diff (TelaUnica-visual-comparison.md). Conferido de novo depois do deploy de #12763 e #12764: fala em x=424 como no protótipo, ícones da barra e do campo com traço 1,8, plano do menu com contraste novo (E2E TelaUnicaBrowserTest 5/5 com axe a 1280, 1440 e 375 px, runs 50351414818 e 50361351889)."
parent_module: Jana
parent_adr: memory/decisions/0499-gerente-de-gabinete-jana-cerebro-unico-whatsapp-do-dono-mcp.md
related_prototype: prototipo-ui/cowork/Wagner/jana-unica-page.jsx
related_adrs: [93, 104, 438, 496, 499]
related_charters:
  - resources/js/Pages/Jana/Chat.charter.md
related_us: [US-COPI-148]
runbook: memory/requisitos/Jana/RUNBOOK-tela-unica.md
related_casos:
  - resources/js/Pages/Jana/TelaUnica.casos.md
alcance:
  rota: /ia/unica
  rota_nome: jana.unica
  permission: jana.access
  menu_hook: Modules/Jana/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: jana_module
tier: A
charter_version: 26
permissao: jana.access
---

# Page Charter — `/ia/unica` (a Jana numa tela só)

## Mission

Falar com a Jana, decidir e acompanhar sem sair da conversa.

## Goals

- A conversa fica no centro e não some nem recomeça quando algo abre ao lado.
- A decisão chega como mensagem, uma por vez, com Sim, Editar e Depois.
- A decisão vem num cartão: título e valor no alto, atraso, a mensagem, os registros em tom de apoio e os botões; o que falta para hoje fica fora dele (UC-JUNICA-101).
- "Cobra o João" na conversa monta a decisão, que abre logo abaixo da resposta e espera o sim.
- Começa só com a conversa. Tarefas e Ajustes abrem ao lado, um por vez; Metas, pela conversa e por Ajustes. A divisa arrasta e a medida fica no navegador.
- Com menos de 680 px de espaço, o painel cobre a conversa, que continua viva por baixo.
- A lista de assuntos abre por um ícone na barra e fica ao lado da conversa, de 200 a 480 px, até a pessoa fechar; no celular cobre a conversa (UC-JUNICA-93). "Nova conversa" fica dentro dela (o + do cabeçalho) e volta para esta tela (UC-JUNICA-69).
- No menu lateral, "Conversar com Jana" e o item "Jana" abrem esta tela; a versão em abas fica fora do menu e as abas antigas não têm mais "Painel" (UC-JUNICA-71).
- A conversa sem nome aparece com a primeira pergunta da pessoa; o título gravado não muda (UC-JUNICA-95).
- O que a pessoa deixou para depois não some quando há muitas decididas (UC-JUNICA-96).
- "Buscar conversas" acha pelo título e pelo que foi dito, e mostra o trecho em que a palavra aparece.
- Em Tarefas, a agenda de hoje do dono (Google ou Outlook conectados) aparece antes das rotinas, com o choque de horário marcado.
- Os registros abertos ao lado ficam em até três abas, no fim da barra de cima (o painel do registro fica sem linha de título), e cada conversa guarda as suas (como cada sessão no Claude Code), também depois de recarregar ou de uma visita inteira, na aba do navegador (UC-JUNICA-67). Com abas, Tarefas, Artefatos e Ajustes ficam só com o ícone; sem abas, com o nome. Tocar na aba à vista leva ao painel; esconder é o botão "Esconder o painel", ao lado das abas enquanto um registro está aberto. Até 1.100 px, com abas, o estado da Jana fica só na bolinha (UC-JUNICA-23).
- O painel ao lado funciona pelo teclado: o foco vai a ele ao abrir, e Esc fecha e devolve o foco a quem abriu. A lista de assuntos também recebe o foco ao abrir; Esc só a fecha na tela estreita, onde ela cobre a conversa.
- O registro em que a decisão se apoia fica à vista na conversa, sem abrir "Ver detalhes". Vários títulos ficam num botão só, "Ver os N títulos", que abre ao lado a lista com número, vencimento e valor (UC-JUNICA-97).
- Atalhos com Alt+Shift: T para Tarefas, A para Ajustes, C para as conversas.
- Ctrl+Enter aprova a decisão à vista, fora de campos e do painel ao lado (UC-JUNICA-42).
- No campo, o dono escreve "pare" e "volte" para pausar e tirar da pausa; "aprova" escrito não aprova, manda tocar no Sim (UC-JUNICA-50).
- No campo, um microfone quando o navegador tem ditado: a pausa na fala envia e a resposta é lida em voz alta. O "+" mostra só o que a Jana atende para a pessoa: orçamento (com a ferramenta dele) e lembrete (dono) (UC-JUNICA-51).
- Dentro do campo, uma dica em texto apagado até a pessoa falar: o Tab preenche sem enviar, e sem perguntas prontas acima; abaixo, o aviso de que a IA pode errar (UC-JUNICA-41).
- A abertura é uma frase; o resumo da manhã aparece se o dono pedir. A barra diz quantas decisões estão em aberto, com uma bolinha quando alguma é para hoje (UC-JUNICA-87), e a frase do estado não contradiz esse número (UC-JUNICA-98).
- No celular, a barra tem um ícone só, que abre Tarefas, Artefatos (quando há), Ajustes e Conversas.
- No celular, o que abre ao lado cobre a conversa; o fechar é "Voltar à conversa" (o texto digitado fica) e "Tela" na barra volta à última tela vista (UC-JUNICA-40).
- Toda configuração da Jana se abre por Ajustes: Metas, o que ela lembra, Conectar meu Claude e o Plano. Com o menu por ramo, nenhuma delas é aba do alto, nem Decisões, que é Tarefas (UC-JUNICA-88).
- Em Ajustes, cada pessoa muda as configurações dos módulos conectados que ela já podia mudar na tela deles.
- Em Ajustes, a seção Plano diz o plano da Jana pelo pacote da empresa e o uso do mês; no Pro, contra a franquia que vem do servidor. Sem o Pro, abre ali o comparativo. Sem teste grátis por enquanto (UC-JUNICA-49).
- Tarefas tem duas listas, Com você e Com a Jana; o resto fica recolhido.
- O que a pessoa deixou para depois fica num recolhido próprio, e um toque traz de volta para decidir (UC-JUNICA-43).
- Em Com a Jana, "Peça uma tarefa" entrega o pedido à conversa, por onde a tarefa nasce (UC-JUNICA-44).
- Na lista, os assuntos com conversa e os da pessoa são linhas; só o criado por ela se apaga (UC-JUNICA-55).
- Num assunto, "lembre que…" guarda só ali; o topo mostra "O que combinamos aqui" com Esquecer, e a IA daquele assunto recebe o combinado (UC-JUNICA-56).
- Em Ajustes, o dono vê o Registro do que foi aprovado nos últimos 30 dias: quem aprovou, por onde, quando e se foi desfeito; só leitura (UC-JUNICA-58).
- Em Ajustes, o dono escolhe em Quem responde uma pessoa da empresa para cada área das tarefas (financeiro, fiscal, produção, compras, comercial, pessoas). Pagamentos, preços, margem e metas ficam sempre com ele, e ele continua vendo tudo. Passar uma área para outra pessoa é do Jana Pro: sem ele, as escolhas aparecem travadas em "Você" (UC-JUNICA-84, ADR 0506).
- Quem responde por uma área abre a Jana e decide ali, na conversa, uma decisão por vez, só das áreas dela, com o mesmo cartão do dono; não recebe nada da parte do dono (UC-JUNICA-85, ADR 0506).
- O que está com alguém da equipe sai da conversa do dono e fica em Tarefas › Com a equipe; o dono pode pegar para decidir (grava no servidor: sai da pessoa, do aviso e do decidir dela), e o que fica um dia sem resposta volta para ele dizendo com quem estava (UC-JUNICA-86, ADR 0506).
- Num assunto de partida, a dica do campo é a daquele assunto; Cobrança, Contas e notas e o criado pela pessoa ficam sem dica (UC-JUNICA-57).
- Num assunto de partida, só as decisões dos tipos dele, com "N decisões esperam você neste assunto" no topo; em Tudo, todas; tipo sem assunto fica só em Tudo (UC-JUNICA-59).
- Num assunto, o topo mostra a última conversa de um dia anterior (quando, a pergunta e o começo da resposta) com Abrir conversa, que rola até ela; só da pessoa e da empresa da sessão (UC-JUNICA-75).
- Artefatos, só do dono, lista o resultado de cada tarefa longa feita, com "Novo" até abrir, e abre ao lado (UC-JUNICA-54).
- No artefato aberto, Corrigir edita a frase e as células ali mesmo e salva como versão nova; Versões mostra as anteriores para ler. (UC-JUNICA-60).
- Pedir uma mudança vira tarefa da Jana e volta como versão nova, só com o que já está no arquivo. (UC-JUNICA-61).
- O arquivo aberto em Artefatos vira aba com o nome dele, junto das abas dos registros; "Artefatos" volta à lista e a aba fica (UC-JUNICA-62).
- O que a Jana monta a pedido na conversa (relatório, lista, documento, texto) entra em Artefatos, e a resposta mostra "Guardei em Artefatos." com o botão de abrir; orçamento fica no módulo (UC-JUNICA-66).
- "Avisos da Jana" traz os desvios de meta acima do corte (a conta de /ia/alertas), com "Perguntar" na conversa (UC-JUNICA-45).
- No recado com mais de uma pessoa possível, "Quem recebe" troca a pessoa antes do sim; trocar não envia nada (UC-JUNICA-46).
- A mensagem aprovada que não saiu volta à conversa com o motivo e o que fazer; no recado com outra pessoa possível, "Usar outro contato" devolve à fila um cartão novo para ela, sem enviar nada (UC-JUNICA-79).
- Depois do sim, a conversa diz o que a Jana aprendeu e, se o motor sugerir, pergunta se pode fazer sozinha (UC-JUNICA-47).
- "Sugestões da Jana" traz levantamentos que os dados justificam; "Pode fazer" pede na conversa e "Agora não" tira por uma semana (UC-JUNICA-72).
- Em pausa, a conversa diz que a Jana só responde e oferece "Voltar a trabalhar" ali mesmo (UC-JUNICA-53).
- No detalhe da tarefa, a janela Ao vivo mostra o que a Jana está lendo (só com leitura de verdade), a pessoa orienta a Jana (o texto entra nos passos) e assume a tarefa ou a devolve; só onde a tarefa aceita (UC-JUNICA-48).
- O cartão abre ao lado a OS, a venda, o cliente, o produto, o caixa previsto e os títulos que ele usou, com o dado que pesou em destaque, pela conversa e por Tarefas.
- Quando a Jana termina um trabalho, ela avisa na conversa, abaixo da decisão aberta, com o resultado.
- Quando a resposta da Jana fala de um registro (OS, orçamento, cliente, título), a conversa oferece abri-lo ao lado. Os registros vêm do resultado das ferramentas do turno, nunca do texto da IA, e só aparecem os que a pessoa pode abrir.
- O orçamento da gráfica abre ao lado com cliente, itens, m², valor, data, validade e situação.
- Até três registros abertos ao lado, em abas na linha do título: abrir de novo leva à aba que existe, a quarta fecha a mais antiga, o X fecha a aba à vista e mostra a vizinha. A barra só aparece com duas ou mais.
- Trocar de conversa ou fechar a aba com rascunho da Jana sem salvar num registro aberto ao lado pergunta antes; o rascunho fica guardado (UC-JUNICA-34).
- Enquanto a IA não responde, uma faixa logo abaixo da barra diz que a Jana não consegue responder e desde quando.
- O resto usa as peças e as rotas que já existiam em `/forja/motor`, `/ia` e `/ia/conversa`.

## Etapa 6 — Artefatos e Assuntos (no ar; trocar um nome segue sendo decisão [W])

Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`prontos()`, `doc()`, `ASS`, `sobre()`) e
RUNBOOK-tela-unica §2 e §4, etapa 6. Os nomes seguem o protótipo; trocar um nome é decisão [W] e muda o protótipo
junto (foi o que aconteceu com Prontos → Artefatos).

**Artefatos** ("Onde está o que ela fez?"; era "Prontos", trocado por [W] em 2026-12-16; Arquivos não, que é nome de módulo)
- Entra na barra de cima, entre Tarefas e Ajustes, com a contagem de arquivos novos. Abre ao lado, como os outros.
- Lista tudo que a Jana terminou, o mais novo primeiro, com "Novo" até a pessoa abrir: o resultado de cada tarefa
  longa (a planilha que hoje fica no cartão da tarefa) e o que ela montou pela conversa.
- O arquivo abre ao lado: texto ou tabela, com **Corrigir** (a pessoa edita ali mesmo e salva) e **Pedir uma
  mudança** (o pedido vai para a conversa e volta como versão nova).
- Cada correção ou mudança guarda uma versão; a anterior continua consultável. Nada se apaga sozinho.
- O aviso "Terminei uma tarefa" na conversa abre o arquivo em Artefatos (UC-JUNICA-68).
- Só o dono vê Artefatos nesta etapa, e só os da empresa da sessão (Tier 0).

**Assuntos** ("conversas por assunto")
- O ícone de conversas abre a **lista de assuntos**: decisões, tarefas, avisos e conversas da pessoa, por ordem de
  chegada e por dia, cada linha com módulo, título inteiro, importância e estado (UC-JUNICA-89 e 90). Urgente não sobe
  e concluída não desce. O **+** cria conversa ou assunto (nome curto, até 24 letras) e
  pede uma conferência à Jana (UC-JUNICA-92). O funil filtra por estado e módulo (UC-JUNICA-91).
- O chamado que a pessoa abriu entra na lista quando a equipe pergunta ou responde; o dono da plataforma vê também os que
  esperam a decisão dele; quem responde por uma área vê o que ela mesma decidiu ou adiou na semana (UC-JUNICA-94).
- Os assuntos de partida vêm dos módulos que a empresa tem (Cobrança, Produção, Vendas, Contas e notas). Cada
  decisão cai no assunto do módulo dela.
- Dentro de um assunto: só as mensagens e as decisões dele, quantas decisões esperam ali, a última conversa e a
  dica do assunto dentro do campo. "Lembre que…" dito ali vale só ali; dito em Tudo vale para todos.
- Em Tudo entram as mensagens de hoje dos assuntos; a da pessoa que veio de um assunto leva um selo com o nome dele, e o selo abre o assunto (UC-JUNICA-63).
- Só o assunto que a pessoa criou tem **Apagar assunto**. Apagar devolve as mensagens para Tudo e apaga a memória
  daquele assunto, depois de confirmar.
- Cada pessoa tem os seus assuntos; a memória do assunto é da empresa e da pessoa, nunca passa para outra empresa.

## Non-Goals

- Não refaz o Painel antigo, que saiu em 2026-12-31: os números estão na Visão geral (`/home`), e `/ia`, com ou sem `?classico=1`, leva à tela única em toda empresa, sem chave (decisão [W]: "retire a chave e ligue para todos", UC-JUNICA-99). Não apaga as telas antigas que levam à tela única desde a etapa 8 (UC-JUNICA-70): Conversa e Metas seguem em `?classico=1`; Alertas, Ações e Memória não levam, porque a tela única não tem parte igual.
- Pela conversa, só monta cobrança de um cliente e recado; preço, pagamento e compra são a etapa 5. Artefatos e Assuntos entram como na seção "Etapa 6" abaixo. No "+" do campo, relatório e regra ficam de fora até existirem. A foto de nota só prepara a conta a pagar ao lado; quem grava é o Salvar do Financeiro (UC-JUNICA-65).
- Não mostra botão de coisa que ainda não existe.

## Automation Anti-hooks

- Nunca mandar ao navegador de quem não é dono nenhuma parte de `TelaDoDono::PARTES`, nem vazia.
- Nunca aprovar por aqui sem passar pela rota do motor, que confere o texto que o dono viu.
- Nunca salvar sem o sim um ajuste que mexe em preço, estoque ou algo que sai da empresa.
- Nunca recarregar a tela sozinha para atualizar as tarefas: apagaria o que a pessoa está escrevendo.
- Nunca dizer por que um registro não abre (não existe, outra empresa ou sem permissão): a resposta é uma só.
- Nunca tirar do texto da resposta da IA o registro a oferecer ao lado: só do resultado das ferramentas, conferido pela porta das fichas.
- Nunca abrir conversa de outra pessoa ou de outra empresa por `?conversa=`.
- Nunca achar na busca conversa de outra pessoa ou de outra empresa, nem mensagem de sistema.
- Nunca mudar a agenda do dono pela tela única: a agenda é só leitura.
- Nunca abrir a decisão como aba: ela já está na conversa. Aba é registro, arquivo de Artefatos ou a lista de títulos de uma decisão (UC-JUNICA-97), e cada um tem uma aba só.

## UX Targets

- Cabe em 1280 px com o painel aberto e em 375 px sem rolagem para o lado.
- Aprovar um cartão não faz a lista piscar.
