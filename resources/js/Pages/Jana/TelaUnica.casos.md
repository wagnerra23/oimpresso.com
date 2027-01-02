---
id: resources-js-pages-jana-telaunica-casos
casos: Jana numa tela só · decisão na conversa · Tarefas e Ajustes ao lado · /ia/unica
irmaos: TelaUnica.charter.md (lei) · memory/requisitos/Jana/RUNBOOK-tela-unica.md (plano)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-31"
---

> ℹ️ **2026-12-31 (UC-JUNICA-86, ADR 0516).** A lista "Com a equipe" e o "Decidir eu mesmo" saíram: a Jana mostra só o que é de quem a abre. UC reescrito, com os testes dele.

> ℹ️ **2026-12-31 (UC-JUNICA-41 e 57).** Saem as perguntas prontas acima do campo; a dica fica dentro dele e o Tab preenche (o protótipo vem primeiro na forma). Os dois casos foram reescritos com os testes deles.

> ℹ️ **`last_run` → 2026-12-31 (G-6).** O UC-JUNICA-100 passa a contar também as novidades da semana. Os outros UCs não foram reexecutados.

> ℹ️ **`last_run` → 2026-12-31 (G-6).** Entra o UC-JUNICA-100, e o UC-JUNICA-94 ganha o teste da troca de chamado (tela branca no Chrome novo). Os outros UCs não foram reexecutados.

> ℹ️ **`last_run` 2026-12-30 → 2026-12-31 (G-6).** O Painel antigo saiu: entra o UC-JUNICA-99 e chegam os casos das metas (UC-JPAIN-*). Os outros casos não foram reexecutados: a data registra *trio reconciliado com a tela nesta data*.

> ℹ️ **2026-12-30 (UC-JUNICA-94).** Chamados e as decisões passadas de quem responde por uma área entram na lista.

> ℹ️ **2026-12-30 (UC-JUNICA-93).** A lista passa para o lado da conversa, com divisa. O UC-JUNICA-24 foi reescrito no que isso mudou: no computador, Esc não fecha mais a lista.

> ℹ️ **2026-12-30 (UC-JUNICA-89 e 90).** O histórico vira a lista de assuntos por dia, com estado em cada linha. UC-JUNICA-21, 55 e 69 reescritos no que a forma nova mudou (o protótipo vem primeiro na forma), com os testes deles.

> ℹ️ **`last_run` 2026-12-28 → 2026-12-30 (G-6).** Entram o UC-JUNICA-95 e o UC-JUNICA-96 (dados da lista de assuntos, sem mudar a forma da tela). Os outros UCs não foram reexecutados: o bump registra *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-12-28 → 2026-12-30 (G-6).** Entra o UC-JUNICA-97 (vários títulos num botão só), com spec próprio; os UC-JUNICA-16, 23 e 26 foram ajustados e os testes deles rodaram verdes. Os outros UCs não foram reexecutados: o bump registra *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-12-22 → 2026-12-23 (G-6).** A tela mudou na main com o [#13296](https://github.com/wagnerra23/oimpresso.com/pull/13296): o menu saiu do JSX para `Page.layout`, sem mudar o que a tela mostra. Conferido em 2026-12-23: 321 testes de tela em `tests/` que citam a Jana verdes. Pest não rodou local: o veredito é o das lanes do PR. Nenhum `Status` de UC mudou.

> ℹ️ **`last_run` 2026-12-18 → 2026-12-21 (G-6).** A tela mudou na main com o [#12889](https://github.com/wagnerra23/oimpresso.com/pull/12889) (a conversa de quem responde por uma área, UC-JUNICA-85). Conferido contra a tela de hoje: este PR acrescenta o UC-JUNICA-86 (Com a equipe), com casos novos no `jana-tela-unica.test.tsx` e no `jana-tela-unica-com-a-equipe.test.tsx`, verdes. Os outros UCs não foram reexecutados: o bump registra *trio reconciliado com a tela nesta data*.

> ℹ️ **2026-12-18 (UC-JUNICA-61).** A mudança que para ou termina relê Artefatos; caso novo no `jana-tela-unica.test.tsx`, verde, e vermelho sem o conserto.

> ℹ️ **`last_run` 2026-12-17 → 2026-12-18 (G-6).** A tela mudou na main com o [#12664](https://github.com/wagnerra23/oimpresso.com/pull/12664) (o gráfico na resposta, UC-JUNICA-74). Conferido contra a tela de hoje: este PR (UC-JUNICA-64, aprovar o orçamento pelo WhatsApp do dono) não toca na tela; o cartão continua o mesmo da conversa. **Nenhum UC foi reexecutado**: o bump registra *trio reconciliado com a tela nesta data*.

# Casos de uso — /ia/unica (a Jana numa tela só)

> **Status:** ✅ passa (provado por teste) · 🧪 em teste · ⬜ não verificado · ❌ quebrou.

> Derivados do `RUNBOOK-tela-unica.md` (§2, §4 etapa 2, §5) e do protótipo `jana-unica-page.jsx`.

## UC-JUNICA-01 — A chave da empresa decide por onde a Jana abre
Status: 🧪 (`TelaUnicaTest`)

**Aceite:** Em toda empresa, sem chave desde 2026-12-17 (decisão [W]: "retire a chave e ligue para todos"), `/ia` leva à
tela única; sem empresa na sessão, `/ia/unica` responde 404; e `/ia?classico=1` leva à mesma tela (UC-JUNICA-99).

**Regressão que defende:** empresa sem a chave cair numa tela que ainda não foi conferida.

## UC-JUNICA-02 — [T0] Quem não é dono não recebe nada do dono
Status: 🧪 (`TelaUnicaTest`)

**Aceite:** Dado usuário com `jana.access` que não é dono da empresa da sessão · Quando abre a tela · Então
as props trazem `ehDono: false` e nenhuma chave de `TelaDoDono::PARTES`, e a montagem do motor nem roda.
Dono de uma empresa com a sessão em outra também não é dono.

**Regressão que defende:** esconder só no navegador o que o servidor já mandou.

## UC-JUNICA-03 — O dono recebe tudo numa montagem só
Status: 🧪 (`TelaUnicaTest`)

**Aceite:** As partes do dono chegam depois da primeira pintura, com uma única montagem. Logo depois de uma
ação (aprovar, recusar, pausar) chegam junto com a resposta. Toda parte do contrato existe em `/forja/motor`.

## UC-JUNICA-04 — [T0] `?conversa=` só abre conversa da própria pessoa, na própria empresa
Status: 🧪 (`TelaUnicaTest`)

**Aceite:** Conversa de outra pessoa ou de outra empresa responde 404.

## UC-JUNICA-05 — A rota fica no grupo protegido da Jana
Status: 🧪 (`TelaUnicaTest`)

**Aceite:** `jana.unica` responde em `/ia/unica` com login, dados da sessão e `can:jana.access`.

## UC-JUNICA-06 — O painel abre ao lado, e a conversa não sai do lugar
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** A tela começa só com a conversa, e o botão Tarefas diz quantas decisões estão em aberto, com uma bolinha quando alguma é para hoje (UC-JUNICA-87). Metas não tem
botão na barra: abre pela conversa e por Ajustes, e volta para Ajustes. Fechar o painel não remonta a conversa.
A escolha fica guardada para a próxima visita.

## UC-JUNICA-07 — Usuário comum vê Metas e Ajustes, sem Tarefas
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** Sem botão Tarefas, sem estado do motor e sem Pausar, mesmo com "tarefas" guardado no navegador.
Em Ajustes há o acesso à memória.

## UC-JUNICA-08 — No celular, só a conversa e um ícone
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** Abaixo de 680 px a barra tem um ícone só, com a contagem; Tarefas, Ajustes e Conversas ficam
dentro dele. A frase do estado sai da barra e não há divisa. "Em pausa" continua à vista.

## UC-JUNICA-09 — [T0] Ajustes recebe só os módulos que a pessoa pode configurar
Status: 🧪 (`TelaUnicaTest`)

**Aceite:** A lista chega depois da primeira pintura e traz só o módulo que a pessoa pode configurar na
empresa da sessão. Sem permissão, ou com a sessão em outra empresa, o módulo não vai nem com o nome.

## UC-JUNICA-10 — Mudar um ajuste de módulo sem sair da conversa
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** Ajuste simples salva no toque e só os módulos recarregam. O que mexe em preço, estoque ou algo que
sai da empresa mostra o aviso e só salva depois de "Sim, mudar"; cancelar não salva nada. Texto só salva
quando mudou. Sem módulo para configurar, a seção não aparece.

## UC-JUNICA-11 — [T0] Decidir dentro da conversa, uma por vez
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** A decisão é uma mensagem com Sim, Editar e Depois, pela rota do motor. O sim manda o hash do texto
que o dono viu; texto editado vai junto com o hash do texto do sistema. "Depois" abre "Daqui a uma semana" e
"Não fazer", e sozinho não decide nada. Com o envio desligado ou em pausa, o botão não promete mandar.

**Regressão que defende:** aprovar pela conversa um texto diferente do que estava na tela.

## UC-JUNICA-12 — A conversa não é atropelada pela decisão
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** O que o motor marcou só para a lista espera "Ver agora". Quando a pessoa pergunta algo, a decisão se
recolhe numa linha, para a resposta ficar à vista, e "Voltar à decisão" a traz de volta.

## UC-JUNICA-13 — Tarefas em duas listas
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `tests/js/jana-tela-unica-pedir-tarefa.test.tsx`)

**Aceite:** "Com você" traz decisões, valores para confirmar e o que só a pessoa pode fazer, com o que é de hoje
primeiro. "Com a Jana" traz o que ela está fazendo, com as etapas. Terminadas, decididas, lembretes e resultados
ficam recolhidos. Tarefa que só espera cartões não conta duas vezes. "Aprovar várias" abre a lista completa. Cada
linha tem o título numa linha só, cortado com "…" e inteiro ao passar o mouse, com o valor à direita e embaixo
o "Para hoje" em âmbar ou o andamento (protótipo `jana-unica-page.jsx`, Tarefas).

## UC-JUNICA-14 — [T0] A Jana avisa na conversa quando termina
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `TelaUnicaTest`)

**Aceite:** A tela pergunta de tempos em tempos só pelas tarefas, sem recarregar, e o servidor responde só ao dono
da empresa da sessão. O aviso entra abaixo da decisão aberta, com o resultado e a planilha; "Já vi" o dispensa.
Lembrete e tarefa que a própria pessoa encerrou não viram aviso.

**Regressão que defende:** a atualização apagar o que a pessoa está escrevendo, ou entregar tarefas a quem não é dono.

## UC-JUNICA-15 — [T0] Pedir na conversa monta a decisão ali mesmo
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`, `ChatStreamObservabilityTest` e `MotorGerenteTarefasTest`)

**Aceite:** "Cobra o João" ou "avisa o João da produção que..." monta um cartão, que abre logo abaixo da resposta,
na frente da fila, com Sim, Editar e Depois. Nada sai antes do sim. A próxima pergunta recolhe o cartão. Qual
cartão abrir vem do motor, nunca do texto da IA; quem não é dono não monta nada.

**Regressão que defende:** mandar o dono para outra tela, ou a resposta dizer "pronto" sem existir cartão.

## UC-JUNICA-16 — [T0] O título abre ao lado da conversa
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `FichaAoLadoTest`)

**Aceite:** Em "Ver detalhes" da decisão, cada título que pesou abre ao lado, com o dado usado em destaque e o
link para a tela do Financeiro. Com vários títulos, eles abrem pela lista (UC-JUNICA-97). A conversa continua no lugar; "Voltar" traz o painel que estava aberto. Só
mostra o que a pessoa já podia ver na Visão Unificada, na empresa da sessão; fora disso a resposta é uma só.

**Regressão que defende:** mostrar título de outra empresa ou a quem só pode ver o outro tipo de conta.

## UC-JUNICA-17 — [T0] O cliente abre ao lado da conversa
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `ClienteAoLadoTest`)

**Aceite:** Pela decisão na conversa e pela lista de Tarefas, o cliente abre ao lado com contato, celular, cidade,
primeira e última compra e a observação comercial; campo vazio não aparece. Quem só vê os próprios clientes só
abre os próprios. Outra empresa, sem permissão ou só fornecedor: a mesma resposta, sem dizer qual.

**Regressão que defende:** mostrar cliente de outra empresa, ou de outro vendedor a quem só vê os próprios.

## UC-JUNICA-18 — [T0] A venda e a OS abrem ao lado da conversa
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `VendaEOsAoLadoTest`)

**Aceite:** Da decisão, a pessoa abre ao lado a venda (ou o orçamento), a OS da produção ou a OS da gráfica, com o prazo
em destaque na OS atrasada. Cada uma segue a regra da tela dela: empresa, local, pacote, permissão e "só as próprias
vendas". Fora disso a resposta é uma só.

**Regressão que defende:** mostrar venda ou OS de outra empresa, ou venda de outro vendedor a quem só vê as próprias.

## UC-JUNICA-19 — [T0] O produto abre ao lado da conversa
Status: 🧪 (`ProdutoECaixaAoLadoTest`)

**Aceite:** Na decisão de repor estoque ou revisar preço, a pessoa abre o produto ao lado: saldo, mínimo, reservado, preço
e custo. Preço e custo dependem da permissão de cada um; saldo e reservado contam só os locais da pessoa.

**Regressão que defende:** mostrar produto de outra empresa, ou o custo a quem não pode ver.

## UC-JUNICA-20 — [T0] O caixa previsto abre ao lado da conversa
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `ProdutoECaixaAoLadoTest`)

**Aceite:** Em Metas, "Caixa da semana" mostra o saldo de hoje, o que entra e sai em 7 dias, o dia mais apertado e o gráfico.
Na decisão de caixa, abre com os mesmos dias que ela olhou. A conta é a de `/financeiro/fluxo` (UC-FLX-08), e o botão
só aparece para quem pode ver aquela tela. Sem saldo de banco informado, mostra só o que entra e o que sai.

**Regressão que defende:** outra conta de caixa, que diria um número diferente do Financeiro.

## UC-JUNICA-21 — [T0] Buscar conversas acha pelo que foi dito
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `BuscaNasConversasTest`)

**Aceite:** Na lista, a busca acha a conversa pelo título (e a decisão ou tarefa, UC-JUNICA-90), na hora, e pelo que a pessoa ou a Jana escreveram, a
partir de duas letras, mostrando o trecho em volta da palavra. Só acha conversas da própria pessoa na própria
empresa; a colega da mesma empresa não acha as dela. Mensagem de sistema não conta. Sem resposta do servidor, fica a
busca pelo título.

## UC-JUNICA-22 — [T0] A agenda de hoje do dono aparece em Tarefas
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `AgendaNaTelaUnicaTest`)

**Aceite:** Com a agenda do Google ou do Outlook conectada pelo dono em /forja/motor, Tarefas mostra "Agenda e
rotinas" com os compromissos de hoje (hora, título, até quando, "O dia todo") antes das rotinas. Compromisso que cruza
com outro aparece marcado, e a seção já abre. Sem agenda conectada, a seção segue "Lembretes e rotinas" e não aparece
agenda nenhuma. Só leitura: mudar compromisso é na própria agenda. Quem não é dono não recebe a agenda.

## UC-JUNICA-23 — Os registros abertos ao lado ficam em abas, por conversa
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** Cada registro aberto ao lado da conversa (título, cliente, venda, OS, produto, caixa) vira uma aba. No
computador as abas ficam no fim da barra de cima, já com uma só, e o painel do registro não tem linha de título: o
conteúdo começa logo abaixo da barra (venda, produção e compra precisam de cada milímetro). Com abas abertas, Tarefas
e Ajustes ficam só com o ícone; sem abas, mostram o nome. Tocar na aba à vista leva ao painel, sem
escondê-lo; esconder é o botão "Esconder o painel", à vista ao lado das abas enquanto um registro está aberto ([W]
2026-12-18). Até 1.100 px de tela, com abas, o estado da Jana fica só na bolinha e as abas ganham mais espaço. No celular as abas viram um seletor na linha do título. No máximo três: a quarta
tira a mais antiga. Abrir de novo um registro que já tem aba leva a ela, sem abrir outra. Fechar a aba à vista mostra
a vizinha. Cada conversa guarda as suas abas: trocar de conversa mostra as dela e voltar traz de volta as da primeira.
Pelo teclado, só a aba à vista entra no Tab, as setas trocam de aba e Delete fecha. No celular, as abas viram um menu
com o nome da aba à vista. As abas ficam só na tela: nada vai ao servidor.

## UC-JUNICA-24 — O painel ao lado pelo teclado
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `tests/Browser/Jana/TelaUnicaBrowserTest.php`)

**Aceite:** Abrir Tarefas, Ajustes, Metas ou um registro leva o foco ao título do painel (no computador, ao abrir um registro,
o foco vai à aba à vista na barra de cima, que é o que se vê). Esc fecha o painel, também com o foco na aba, e devolve
o foco ao botão que o abriu. Abrir a página com o painel guardado aberto não tira o foco de onde ele está. O mesmo
vale para as conversas: abrir leva o foco à busca. No computador a lista fica ao lado da conversa, que segue no Tab, e só
fecha pelo botão ou por Alt+Shift+C (UC-JUNICA-93). Na tela estreita a lista e o painel abrem por cima: Esc fecha e
devolve o foco ao botão, e a conversa sai do Tab e do leitor de tela enquanto isso.

## UC-JUNICA-25 — A faixa avisa quando a IA não está respondendo
Status: 🧪 (`TelaUnicaTest` e `tests/js/jana-tela-unica.test.tsx`)

**Aceite:** Enquanto o monitor da IA (`MonitorDaIa`) diz que ela está fora, a tela mostra logo abaixo da barra uma
faixa de aviso: "A Jana não consegue responder agora", desde quando (hoje, ontem ou a data, com a hora) e o motivo em
palavras simples (falta de crédito, chave recusada ou fora do ar). Aparece para todos que usam a tela, dono ou não:
é o estado da conta da IA e não leva dado da empresa. Enquanto a faixa aparece, o campo de mensagem fica travado ("A Jana não está respondendo agora") e os atalhos de pergunta somem, para a pessoa não escrever algo que vai falhar. Com a IA respondendo, a prop vem `null`, não há faixa e o campo fica livre. A faixa
some sozinha na próxima abertura da tela depois que a IA volta; a tela não recarrega sozinha para isso.

**Regressão que defende:** 10/12 a 14/12/2026, a IA ficou sem crédito e a conversa só falhava, sem ninguém na tela
saber por quê.

## UC-JUNICA-26 — O registro da decisão fica à vista
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** Na decisão dentro da conversa, os registros em que ela se apoia (título, cliente, venda, OS) aparecem
como botões à vista, sem abrir "Ver detalhes". Tocar num deles abre o registro ao lado, numa aba. Vários títulos
ficam num botão só (UC-JUNICA-97).

## UC-JUNICA-27 — Atalhos de teclado
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** Alt+Shift+T abre e fecha Tarefas, Alt+Shift+A abre Ajustes e Alt+Shift+C abre as conversas. Sem o
Alt+Shift a letra é só letra, para não roubar a digitação. Quem não é dono não abre Tarefas pelo atalho. Os botões
dizem o atalho no `title` e em `aria-keyshortcuts`.

## UC-JUNICA-28 — [T0] Orçamento pela conversa só grava depois do sim
Status: 🧪 (`OrcamentoPelaConversaTest`)

**Aceite:** O dono pede no chat ("orçamento pro João Silva: 2 banners
de lona 3x1,5m com ilhós", "quanto fica 10m² de adesivo vinil pra Gráfica Alfa?") e a Jana mostra um cartão com
cliente, itens, medidas, m² e valor. O valor sai do `OrcamentoCalculator` da Comunicação visual, nunca da IA. Nada
é gravado até o Sim; o Sim grava o orçamento em rascunho com o mesmo valor do cartão. Depois e Não não gravam. Se o
preço do cadastro mudou entre o cartão e o Sim, o sim é recusado e nada é gravado. Cliente com homônimo, material não
achado ou item sem medida vira pergunta, sem cartão. Chave desligada, quem não é dono ou pacote da Comunicação visual
inativo: sem cartão. Nada é enviado ao cliente. Com a calculadora ao lado ligada, no lugar do cartão abre a calculadora
preenchida (UC-JUNICA-39).

**Regressão que defende:** a IA inventar preço, gravar sem o sim, gravar valor diferente do mostrado, usar cliente,
material ou preço de outra empresa, ou uma mensagem sair para o cliente.

## UC-JUNICA-64 — [T0] Aprovar o orçamento pelo WhatsApp do dono
Status: 🧪 (`Modules/Jana/Tests/Feature/OrcamentoPelaConversaTest.php`, os `UC-JUNICA-64 …`)

**Aceite:** O dono pede o orçamento pelo WhatsApp dele ("orçamento pro João Silva: 2 banners de lona 3x1,5m com
ilhós"). No celular não há tela ao lado: vira o cartão do motor (UC-JUNICA-28), mesmo onde a calculadora ao lado
existe. A resposta que chega a ele é o texto do cartão, com o valor do cálculo da Comunicação Visual (nunca a frase da
IA), e o código: "Para gravar em rascunho, responda ABC4 (vale até 14:30).". Responder o código aprova pelo mesmo
caminho da tela (UC-MOTOR-378), com recibo de origem WhatsApp, e grava na hora o orçamento em rascunho com o mesmo
valor que ele leu; a resposta diz o número e o valor gravados e que nada foi enviado ao cliente. Preço do cadastro
mudado depois do código: nada é aprovado nem gravado, e ele confere o texto novo pelo link. O código só vale do celular
do dono e na empresa dele. Sem código (desligado), a resposta manda aprovar pelo link. Fonte: RUNBOOK-tela-unica §3,
"Orçamento pela conversa: falta aprovar pelo WhatsApp do dono", e ADR 0499 (aprovar continua só pelo cartão).

**Regressão que defende:** o dono aprovar um valor diferente do que leu, a IA escrever o valor no WhatsApp, o código
gravar orçamento de outra empresa ou de quem não é o dono, ou algo sair para o cliente.

## UC-JUNICA-29 — [T0] O registro de que a Jana fala abre ao lado
Status: 🧪 (`RegistrosCitadosTest`, `MotorGerenteTarefasTest`, `tests/js/jana-tela-unica.test.tsx` e `tests/js/jana-chat-registros-da-resposta.test.tsx` e `tests/js/jana-ficha-tela-ao-lado.test.tsx`)

**Aceite:** Quando as ferramentas do turno devolvem registros (cliente,
produto, OS, orçamento, título), a resposta mostra "Abrir ao lado" com até 8 botões, com o título da ficha. Clicar
abre a ficha ao lado sem tirar a conversa. Os registros vêm só do resultado das ferramentas, nunca do texto da IA, e
cada um é conferido pela mesma porta da ficha: tipo desconhecido, id inexistente, outra empresa ou sem permissão
ficam de fora, sem dizer por quê. Chave desligada: nenhum botão, e o fim da resposta não leva `ligadas`. As abas são as do UC-JUNICA-23.

Quem cita é a ferramenta: a resposta do motor traz o cliente e os maiores títulos da lista de vencidos, e de cada
cartão citado os registros que ele usou (OS, título, venda, cliente, produto), os mesmos do cartão na tela
(`MotorGerenteTarefasTest`).

**Regressão que defende:** um botão vindo de número inventado pela IA, ou de registro de outra empresa.

## UC-JUNICA-30 — [T0] O orçamento da gráfica abre ao lado
Status: 🧪 (`OrcamentoGraficaAoLadoTest` e `tests/js/jana-tela-unica.test.tsx`)

**Aceite:** O orçamento da Comunicação visual abre ao lado com cliente, itens, m², valor, data, validade e situação,
e o link `/comunicacao-visual?orcamento={id}`. Abre para quem vê ou cria orçamento (ou superadmin), com o pacote ativo.
Outra empresa, apagado, só permissão de OS, sem permissão ou sem pacote: a mesma resposta.

**Regressão que defende:** orçamento ou cliente vazando entre empresas, ou permissão mais frouxa que a da tela do orçamento.

## UC-JUNICA-31 — [T0] Pedir no chat abre o registro ao lado
Status: 🧪 parcial: a OS e o orçamento da gráfica, a venda, o cliente, o produto, o título do Financeiro, o caixa previsto e a OS por item da Produção (`AbrirOsAoLadoPelaJanaTest`, `AbrirOrcamentoAoLadoPelaJanaTest`, `AbrirVendaAoLadoTest`, `AbrirClienteAoLadoTest`, `AbrirProdutoAoLadoTest`, `AbrirTituloAoLadoTest`, `AbrirCaixaAoLadoTest`, `AbrirOrdemDeProducaoAoLadoTest`, `AbrirAoLadoTest`, `tests/js/jana-tela-unica.test.tsx` e `tests/js/jana-chat-registros-da-resposta.test.tsx`)

**Aceite:** A pessoa pede ("mostra a OS 123", "abre a OS do João") e a Jana
procura pelo módulo dono do registro (pelo número ou pelo nome do cliente; na OS, o do orçamento de origem). Quem só
vê OS não acha orçamento, como na ficha. Um registro só: ele
abre ao lado sozinho, no fim da resposta, sem a pessoa tocar em nada. Mais de um (o mesmo número em anos diferentes,
ou vários do mesmo cliente): nada abre, a Jana pergunta qual e a lista curta (até cinco) vira botões. Nenhum, de outra
empresa ou sem permissão: "não encontrei", sem dizer o motivo. Cada candidato passa pela mesma ficha do painel antes de
aparecer, e de novo no fim da resposta. O registro pedido abre direto em "Tela" (a tela do módulo no quadro
sem menu), e "Resumo" fica a um toque; se ele já estava numa aba, a mesma aba passa à tela. O que abre por botão
continua no "Resumo", e sem endereço interno também. Abrir não muda nada. Chave desligada: a ferramenta nem entra na conversa.

A venda (e o orçamento de venda) é achada pelo número ("venda 45" acha a 0045) ou pelo cliente, com a regra da lista de
Pedidos: quem só vê as próprias vendas não recebe a de outro vendedor.

O cliente é achado pelo nome ou razão social: o nome igual ao pedido vem sozinho, senão os que contêm o nome, já sem
os que a pessoa não vê ("só os próprios").

O produto é achado pelo código (o do produto ou o de uma variação) ou pelo nome, com a permissão de ver produto e
sem o modificador, que a lista de Produtos não mostra: código igual vem sozinho, depois o nome igual, depois os que
contêm o nome.

O título do Financeiro é achado pelo número ("título 2231", "boleto 2231") ou pelo cliente ou fornecedor ("a conta
da Padaria"), só nos tipos que a pessoa vê na Visão Unificada (a receber, a pagar ou os dois), os em aberto primeiro.
Número que não existe não vira busca por nome.

O caixa previsto, que não é registro, é achado pelo prazo: "o caixa da semana" (7 dias, também quando não se diz
prazo), "caixa dos próximos 15 dias", "de 2 semanas", "da quinzena", "do mês" (30). Prazo fora de 7 a 30 dias não
vira outro: "não encontrei". Com a permissão do fluxo de caixa.

A OS por item da Produção (OP) é achada pelo número ("OP 12"), pela venda ("a OP da venda 1164") ou pelo cliente da
venda, com o pacote da Produção e a permissão de acessá-la, as mais novas primeiro. Código solto que não é o número
não vira busca por nome.

Falta: os outros tipos de registro, um por PR.

**Regressão que defende:** abrir registro de outra empresa, ou a Jana escolher um registro quando havia dúvida.

## UC-JUNICA-32 — A tela ao lado é a mesma tela do sistema
Status: 🧪 (`tests/js/jana-ficha-tela-ao-lado.test.tsx`, `tests/js/shell-moldura-ao-lado.test.tsx` e `MolduraAoLadoTest`)

**Aceite:** O registro aberto ao lado tem "Resumo | Tela". Tela mostra a
tela real do módulo: a mesma rota do link da ficha, com `lado=1`, num quadro que o servidor serve sem o menu do sistema
(UC-SHELL-09). Abaixo dela, "Abrir a tela inteira" leva à mesma rota sem o quadro. Resumo volta para a ficha. Trocar de
registro volta para o Resumo. Só endereço interno vira quadro; link para fora, ou chave desligada, fica só no Resumo.
A permissão é a da própria tela do módulo, porque é ela que carrega.

**Regressão que defende:** duas telas para o mesmo registro com regras que se separam, ou o quadro abrir endereço de
fora do sistema.

## UC-JUNICA-33 — [T0] A pessoa salva na tela ao lado e a conversa sabe o que mudou
Status: 🧪 (`MudouAoLadoTest`, `tests/js/jana-ficha-tela-ao-lado.test.tsx` e `tests/js/shell-moldura-ao-lado.test.tsx`)

**Aceite:** A pessoa salva na tela de verdade ao lado (Tela, UC-JUNICA-32). A gravação é a da própria tela. Quando a
tela termina a visita no quadro, ela avisa o painel (só para o pai, na mesma origem; o painel só acredita no próprio
quadro). O painel manda ao servidor o que mostrava; o servidor relê o registro pelo módulo dono, com a permissão da
pessoa, e guarda na conversa uma linha só com o que mudou ("Salvo na tela ao lado, OS 12: Etapa: Produção →
Acabamento."). O painel mostra "A conversa já sabe: …" e o resumo passa a ser o de agora. A Jana recebe as linhas
salvas depois da última resposta dela e usa o dado novo. Nada mudou: nada é guardado. Conversa de outra pessoa,
registro que a pessoa não vê ou chave desligada: 404 e nada guardado.

**Regressão que defende:** a conversa falar do registro com o dado de antes de a pessoa salvar.

## UC-JUNICA-34 — [T0] A Jana preenche e espera a pessoa salvar
Status: 🧪 parcial: a etapa da OS, o prazo, o desconto e as peças do orçamento da gráfica, e o aviso ao sair com rascunho aberto (`OsRascunhoDaJanaTest`, `OrcamentoPrazoDaJanaTest`, `OrcamentoDescontoDaJanaTest`, `OrcamentoPecasDaJanaTest`, `RascunhoAoSairTest`, `tests/js/cv-rascunho-jana-prazo.test.tsx` e `tests/js/jana-rascunho-ao-sair.test.tsx`)

**Aceite:** A pessoa pede uma mudança ("passa a
OS 12 para acabamento") e a Jana guarda um rascunho no servidor com o valor de antes e o novo, e abre a OS ao lado.
**Nada é gravado** até a pessoa tocar em Salvar na tela da OS, que é o mesmo botão de avançar etapa; salvar fecha o
rascunho. Descartar fecha o rascunho e a OS fica como estava; só quem pediu descarta. Um novo pedido para a mesma OS
substitui o anterior. Se a OS mudou depois que a Jana preencheu, a ficha marca o rascunho como vencido. Marcar como
entregue gera a venda, por isso a Jana não preenche essa etapa: manda fazer pelo botão da tela.

Feito também: o prazo de entrega de um orçamento gravado da gráfica. A calculadora reabre o orçamento com o prazo
novo no campo e uma faixa com o antes → depois; o Salvar é o de sempre e fecha o rascunho, Descartar volta o prazo
gravado, e prazo mudado depois marca o rascunho como vencido sem trocar nada.

Feito também: o desconto de um orçamento gravado da gráfica, em reais, sozinho ou junto com o prazo. A calculadora
reabre com o desconto novo no campo e a faixa diz o desconto e o total antes → depois; Descartar volta o desconto
gravado, e desconto mudado depois marca o rascunho como vencido. A Jana recusa porcentagem e desconto maior que o valor
do orçamento sem desconto, e avisa antes que o desconto salvo não volta pelo Desfazer.

Feito também: a quantidade, a largura e a altura de uma peça que já existe no orçamento gravado, pela posição na
calculadora ("põe 3 na peça 1"). A calculadora reabre com a peça mudada e a faixa diz cada mudança e o total antes →
depois; Descartar volta a peça gravada, e peça mudada depois marca o rascunho como vencido. A Jana não cria nem apaga
peça, não troca material, não junta peça com desconto no mesmo pedido, e avisa antes que a mudança não volta pelo
Desfazer.

Feito também: trocar de conversa ou fechar a aba com rascunho da Jana sem salvar pergunta antes. O painel pergunta
ao servidor quais registros abertos ao lado têm rascunho aberto da própria pessoa, na própria empresa (só o tipo e o
id que ele mandou voltam), quando as abas mudam e a cada aviso da tela ao lado (salvou ou descartou lá). Sair para
outra conversa, "Nova conversa" ou outra página pergunta "A Jana deixou um rascunho sem salvar em OS 12. Sair desta
conversa mesmo assim?"; "não" fica, "sim" sai e o rascunho continua guardado. Recarga da mesma conversa não pergunta.
Fechar ou recarregar a aba avisa pelo navegador. Chave desligada: nem pergunta ao servidor.

Falta: os outros registros. O aviso com Salvar/Descartar na tela da OS é o UC-CVOSF-09; o Salvar sobre OS
que um colega mudou é o UC-JUNICA-37.

**Regressão que defende:** a IA gravar sozinha, ou a pessoa salvar sem ver o que a IA mudou.

## UC-JUNICA-35 — [T0] A Jana só preenche o que a pessoa pode mudar
Status: 🧪 parcial: a etapa da OS e o prazo do orçamento da gráfica (`OsRascunhoDaJanaTest` e `OrcamentoPrazoDaJanaTest`)

**Aceite:** O rascunho passa pela regra da tela para a pessoa da sessão: sem permissão de mudar a etapa, OS de outra
empresa, pessoa de outra empresa, pulo de etapa que a tela não deixa, ou entregue: a Jana responde o motivo e nada é
guardado. A permissão é conferida ao preencher e de novo ao salvar, porque o salvar é o endpoint da própria tela.

**Regressão que defende:** a IA servir de atalho para mudar o que a pessoa não pode.

## UC-JUNICA-36 — [T0] Valor e estoque: o módulo calcula, a IA não
Status: 🧪 parcial: o orçamento novo da gráfica e o desconto e as peças do orçamento gravado (`OrcamentoNovoDaJanaTest`, `OrcamentoDescontoDaJanaTest`, `OrcamentoPecasDaJanaTest`, `tests/js/cv-rascunho-jana-orcamento.test.tsx` e `tests/js/cv-rascunho-jana-prazo.test.tsx`)

**Aceite:** A Jana preenche só as entradas (cliente, peça, material, medida, quantidade); preço por m², acabamentos e
total saem do cadastro de agora e do cálculo do módulo (`OrcamentoCalculator`). O Salvar do orçamento que a Jana
preencheu leva o total que a tela mostrou; se o servidor calcular outro (o cadastro mudou entre mostrar e salvar), nada
é gravado, a mensagem diz o antes → depois ("era … e agora é …"), a tela passa a mostrar o novo total e o rascunho
continua aberto. Salvar de novo grava exatamente esse total. Salvar não envia nada ao cliente. Sem rascunho da Jana, o
Salvar de sempre não muda.

Feito também: o antes → depois de um registro que já existia. No desconto do orçamento gravado, a Jana propõe só o
número; a faixa da calculadora mostra o total de antes e o de agora, e o Salvar com o total de antes do desconto
responde 409 sem gravar. Nas peças é igual: a Jana muda quantidade e medida, o preço e o total são da calculadora.

Começado na venda (`SellsItemDaJanaContratoTest`): a Jana propõe a quantidade de um item com a mesma regra da
edição (quem edita venda, prazo de edição, sem devolução, sem a trava de nota, pagamento ou acerto) e o total novo
calculado pelo núcleo, com o desconto da venda; nada é gravado. O Salvar da edição (`PUT /pos/{id}`) com o
rascunho grava só o total que a tela mostrou: se o servidor calcular outro, nada é gravado e a mensagem diz era e
agora; salvo, o rascunho fecha. Ligada na conversa: a ficha da venda com rascunho abre a edição ao lado
(`/sells/{id}/edit`), que já vem com a quantidade da Jana, mostra o antes → depois e o total recalculado agora
(`sells-edit-rascunho-jana.test.tsx`); se a pessoa mexe na venda depois, o Salvar é o de sempre, e venda que mudou
desde a conversa não troca nada. O desconto da venda inteira vai pelo mesmo caminho: a Jana propõe só o número
(10% ou um valor em reais), com a permissão do campo na edição; acima de 100% ou maior que os itens, nada é
proposto. A edição abre com o desconto dela, e o Salvar grava o total que a tela mostrou. O preço do item vai igual:
a Jana propõe o preço de uma unidade antes do desconto do item, com a permissão do preço na edição; o valor que soma
no total sai dele com o desconto e o imposto gravados na linha, a mesma conta da tela. Item vendido em caixa: a
Jana fala em caixas, como a tela mostra (quantidade em caixas, preço da caixa), e o total sai na unidade base, como
o servidor grava (`sells-rascunho-jana-caixa.test.ts`). Kit muda pela linha do kit, e as peças acompanham. Item
com adicional muda só o preço: a quantidade dele a tela trava, e a Jana responde que não muda.

Começado no estoque, pela decisão do protótipo "Comprar 2 rolos de lona" (Compras › Pedidos): a Jana guarda uma
compra nova só com fornecedor, produto e quantidade, sem valor (`CompraNovaDaJanaTest`). A ficha abre ao lado para
quem cria compra, a tela de compra recebe o rascunho da pessoa (`?rascunho={id}`) e o Salvar de sempre o fecha.
Produto de outra empresa, inativo ou sem controle de estoque não entra, como na busca da tela.

A tela de compra aplica o rascunho (UC-PURCRE-22, `purchase-rascunho-jana.test.tsx`): fornecedor e itens entram pelo
caminho da busca, com o custo do cadastro; item com grade abre a grade e para, e um aviso pede conferir e salvar.

Na conversa, "compra 2 rolos de lona da Lonas do Sul" preenche a compra e a abre ao lado
(`CompraPelaConversaTool`, só para quem cria compra): fornecedor e produto são achados pelo nome na empresa, com a
regra da busca da tela; nome que não acha ou que acha mais de um volta como pergunta, e preço falado não entra
(`CompraNovaDaJanaTest`).

Começado na OP da Produção (o material gasto): "usei 3 de lona na OP 12" vira rascunho só para quem tem a
etapa iniciada na OP, com um dos materiais que o Apontamento oferece para ela, achado pelo nome, e a quantidade; custo
nenhum (`ProducaoMaterialContratoTest`). A ficha ao lado leva ao Apontamento, que recebe o rascunho da etapa rodando, e
a baixa de sempre (`POST /producao/apontamento/material`) com o rascunho tira do estoque e o fecha. Antes de baixar, a
Jana avisa que o material não volta pela tela.

No Apontamento, o formulário de material da etapa abre sozinho, preenchido com o material e a quantidade da conversa,
com o aviso de que não volta; o operador confere ou corrige e baixa (UC-PCAPA-08, `producao-apontamento-rascunho-jana.test.tsx`).

**Regressão que defende:** valor inventado pela IA, ou gravado diferente do que a pessoa viu (regra mestre de valor e estoque).

## UC-JUNICA-37 — [T0] Outro mudou o registro enquanto o rascunho esperava
Status: 🧪 parcial: a etapa da OS da gráfica (`OsRascunhoDaJanaTest` e `tests/js/cv-ordem-rascunho-jana.test.tsx`) e o prazo, o desconto e as peças do orçamento da gráfica (`OrcamentoPrazoDaJanaTest` e `tests/js/cv-rascunho-jana-prazo.test.tsx`)

**Aceite:** Se outra pessoa salvou o mesmo registro depois que a Jana preencheu, Salvar não sobrescreve: o servidor
compara a etapa de onde a Jana partiu com a da OS agora, dentro da mesma trava do salvar, e responde 409 com o que
mudou ("estava em Produção e agora está em Acabamento"). Nada é gravado e o rascunho fica aberto; a ficha recarrega,
mostra a OS de agora e o rascunho vencido, só com Descartar, e pede para refazer o pedido na conversa. O Salvar também
recusa rascunho que não é aberto da própria pessoa, ou etapa diferente da que a Jana preencheu.

Feito também no orçamento gravado da gráfica: o Salvar com o rascunho da Jana compara, dentro da trava, o prazo, o
desconto e cada peça (quantidade, largura, altura) de onde a Jana partiu com o gravado agora. Se um colega mudou algum,
responde 409 com cada campo ("Prazo de entrega era … e agora é …"), nada é gravado e o rascunho fica aberto; a
calculadora reabre o orçamento gravado, com o rascunho vencido. Rascunho que não está mais aberto também dá 409.

Falta: os outros registros e campos, quando tiverem rascunho.

**Regressão que defende:** apagar sem aviso a mudança de um colega.

## UC-JUNICA-38 — Desfazer depois de salvar, onde o módulo permite
Status: 🧪 parcial: a etapa da OS da gráfica, que não tem volta (`OsRascunhoDaJanaTest` e `tests/js/cv-ordem-rascunho-jana.test.tsx`), e o prazo do orçamento da gráfica, que tem, na calculadora e na conversa (`OrcamentoPrazoDaJanaTest`, `tests/js/cv-rascunho-jana-prazo.test.tsx` e `tests/js/jana-desfazer-na-conversa.test.tsx`)

**Aceite:** Logo depois de salvar, a conversa oferece "Desfazer" quando o módulo sabe voltar. Onde não há volta, o
Salvar diz isso antes: o módulo marca o campo com `sem_volta` e a frase aparece na resposta da Jana e no aviso da ficha,
acima do Salvar. A etapa da OS só avança pela tela (`OrdemController::proximas`), então a frase é "Depois de salvar, a
OS não volta para Produção: a tela só avança etapa"; o teste confere que a tela de fato recusa voltar.

Feito: o prazo de entrega do orçamento da gráfica. Quando o Salvar do prazo que a Jana preencheu mudou só o prazo
(mesmos valores e nenhum link do cliente fechado), a calculadora mostra logo abaixo "Desfazer: o prazo volta para …"
até 5 minutos depois. Desfazer põe de volta só o prazo de antes, para a mesma pessoa, uma vez; se o prazo mudou de novo
nesse meio tempo, nada é desfeito. Se o Salvar mudou valor ou fechou o link do cliente, não há Desfazer.

Feito também: o "Desfazer" aparece na conversa. Quando a tela ao lado salva e conta à conversa o que mudou, o servidor
diz se aquele Salvar tem volta (o último rascunho da pessoa naquele registro, salvo há menos de 5 minutos, com o que
voltar guardado) e a conversa mostra no fim "Salvo na tela ao lado: …" com o botão do módulo até o tempo acabar.
Desfazer pela conversa é o mesmo caminho do desfazer da calculadora (o módulo diz que sabe voltar com
`DesfazAoLado`): mesma pessoa, mesma empresa, uma vez, e nada se o prazo mudou depois. A conversa recebe a linha do
que voltou e a tela ao lado recarrega. A ficha do orçamento passou a mostrar o prazo de entrega, sem o qual a linha do
que mudou não via a troca de prazo.

Falta: os outros registros, quando tiverem rascunho com volta.

**Regressão que defende:** a pessoa achar que pode voltar atrás em algo que não tem volta.

## UC-JUNICA-39 — [T0] O cartão fica para o que não tem tela
Status: 🧪 (`OrcamentoNovoDaJanaTest`, `OrcamentoPelaConversaTest` e `tests/js/cv-rascunho-jana-orcamento.test.tsx`)

**Aceite:** Cobrança, recado, ação em lote e trabalho em segundo plano continuam no cartão de decisão (UC-JUNICA-11 e
15). Mudança num registro que tem tela ao lado é sempre o formulário (UC-JUNICA-34). O orçamento pela conversa
(UC-JUNICA-28) passa a abrir a calculadora da Comunicação visual preenchida quando ela couber ao lado.

Feito: `/comunicacao-visual?rascunho={id}` abre a calculadora com o rascunho aberto da própria pessoa (tipo
`orcamento_grafica_novo`), com cliente e material relidos na empresa e o preço por m² do cadastro de agora; material ou
cliente de fora fica vazio para escolher na tela. Nada é gravado até o Salvar, que é o de sempre (confere e grava pelo
servidor) e fecha o rascunho; Descartar fecha o rascunho e esvazia a calculadora.

Feito também: com as chaves da tela ao lado e do rascunho ligadas, o orçamento pela conversa não monta mais o cartão
do UC-JUNICA-28. A Jana guarda o rascunho (só ids, medidas e quantidades, nenhum preço) e a calculadora abre sozinha ao
lado, com a ficha "Orçamento novo" só para quem pediu. A resposta não diz valor: o total é o da calculadora, o mesmo
que o cartão daria. Sem essas chaves, segue o cartão.

**Regressão que defende:** dois jeitos de confirmar a mesma mudança.

## UC-JUNICA-40 — No celular a tela cobre a conversa
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `tests/Browser/Jana/TelaUnicaBrowserTest.php`, os `UC-JUNICA-40 …`)

**Aceite:** Estreito (o espaço da conversa não cabe dois lados), o que abre ao lado (registro, Tarefas, Ajustes, Metas)
abre por cima da conversa, na largura toda e sem rolagem lateral. A conversa continua montada por baixo, fora do Tab e
do leitor de tela enquanto está coberta. O fechar do painel diz para onde leva: **Voltar à conversa**, e o que a pessoa
já tinha digitado na caixa da conversa continua lá. Os registros abertos não se perdem: com a conversa à vista, a barra
de cima mostra **Tela**, que volta à última tela vista (se ela foi fechada, à mais recente). Largo, nada muda: o painel
fica ao lado e fecha pelo X.

**Regressão que defende:** a tela espremida ao lado da conversa num celular, ou voltar à conversa e perder o que foi
digitado ou a tela que estava aberta.

## UC-JUNICA-41 — Uma dica dentro do campo até a pessoa falar, e o aviso de que a IA erra
Status: 🧪 (`tests/js/jana-tela-unica-chips.test.tsx`, os `UC-JUNICA-41 …`)

**Aceite:** Não há perguntas acima do campo. Dentro dele, em texto apagado, fica uma dica por vez: em Tudo e na conversa
nova, "Como está o caixa da semana?". O Tab preenche o campo com a dica, sem enviar, e o foco fica no campo. O botão
"Tab" ao lado faz o mesmo; no celular ele diz "Usar". Com o campo já preenchido, sem dica, ou com Shift, Ctrl, Alt ou
Meta, o Tab segue mudando o foco. Apagar o texto traz a dica de volta. Depois que a pessoa falou nesta conversa, ou com a
IA fora, não há dica. O campo se chama "Escreva para a Jana" para o leitor de tela, que anuncia também a dica e a tecla. Abaixo do campo, "A Jana é uma IA e pode errar. Confira
antes de aprovar.", que sai no celular e em tela baixa. O Chat da Jana (`/ia/conversa`) continua com os chips dele.
Fonte: pedido do [W] em 2026-12-30 ("as dicas pode ficar aqui no tab, como no claude") e protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`dica` e `usaDica`).

**Regressão que defende:** as perguntas prontas voltarem para cima do campo, o Tab enviar sozinho, apagar o que a pessoa
escreveu ou prender o foco de quem navega pelo teclado, ou o aviso de que a IA erra sumir de perto do Sim.
## UC-JUNICA-42 — Ctrl+Enter aprova a decisão à vista
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-42 …`)

**Aceite:** Com uma decisão na conversa e o Sim habilitado, Ctrl+Enter faz o mesmo que tocar no Sim (mesma rota, mesmo
hash do texto que o dono viu). O botão anuncia o atalho (`aria-keyshortcuts`). Nada acontece com o foco num campo
(inclusive o da conversa e o do texto em edição), no painel ao lado ou numa janela, nem enquanto o texto está sendo
editado.

**Regressão que defende:** aprovar sem querer quem está escrevendo, ou o atalho do protótipo não existir.

## UC-JUNICA-43 — Você deixou para depois: um toque traz de volta
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`, o `UC-JUNICA-43 …`; o motor em `MotorEnvioTest.php`, UC-MOTOR-463)

**Aceite:** Em Tarefas, as decisões que a pessoa deixou para depois (parqueadas nos últimos 7 dias) ficam num recolhido
próprio, **Você deixou para depois (n)**, e saem de "Você já decidiu". Cada linha mostra a tarefa, o valor e "toque para
trazer agora"; o toque pede ao motor (`POST /forja/motor/{id}/trazer`) e a decisão volta para "Com você" como proposta,
para decidir de novo do jeito de sempre. Nada é aprovado nem enviado ao trazer. Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx`, vista Tarefas.

**Regressão que defende:** a decisão adiada ficar perdida no meio das já decididas, sem caminho de volta.

## UC-JUNICA-44 — "Peça uma tarefa" em Com a Jana
Status: 🧪 (`tests/js/jana-tela-unica-pedir-tarefa.test.tsx` e `tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-44 …`)

**Aceite:** Abaixo da lista **Com a Jana**, um campo "Peça uma tarefa e ela começa já" com o botão **Pedir uma tarefa**
(travado sem texto). Pedir entrega o texto à conversa como mensagem da pessoa, que é por onde tarefa nasce no motor;
o campo esvazia e avisa "Pedi na conversa. A tarefa aparece aqui quando a Jana começar." O painel fica aberto. Com a
IA fora do ar o campo não aparece, e um pedido que chegue assim não é mandado. Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx`, vista Tarefas (`manda('ft', …)`).

**Regressão que defende:** ter de sair de Tarefas e ir à conversa para pedir uma tarefa, ou um pedido nascer por fora
da conversa sem passar pelo que a Jana confere.

## UC-JUNICA-50 — Comandos no campo: pare, volte e aprovar escrito
Status: 🧪 (`tests/js/jana-tela-unica-comandos.test.tsx` e `tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-50 …`)

**Aceite:** Para o dono, o campo da conversa resolve sem chamar a IA o que o protótipo aceita digitado e o motor não
atende pela conversa. "Pare" (ou "pausa", "pausar", com "tudo") põe a Jana em pausa pela mesma rota do botão Pausar de
Ajustes e responde "Parei. Respondo, mas não faço nada sozinha até você mandar voltar."; já em pausa, só avisa. "Volte"
(ou "pode voltar a trabalhar") tira da pausa e responde "Voltei a trabalhar."; fora da pausa, só avisa. "Aprova",
"manda", "pode mandar", "confirmo" sozinhos não aprovam nada e respondem "Para aprovar, toque em Sim na mensagem. Assim
nada sai por engano." O comando e a resposta aparecem na conversa, como no protótipo: a mensagem de quem digitou e a da
Jana logo abaixo, no ponto da conversa em que foram ditos. Não são guardados no servidor: continuam ali quando a página
recarrega (a pausa recarrega) e somem ao trocar de conversa ou abrir a tela de novo. Pedido com
mais palavras ("manda a segunda via pro João", "pare de cobrar o Bar do Zé") e "lembre que…", lembrete, rotina e tarefa
seguem para a Jana, que os repassa ao motor. Quem não é dono e o Chat da Jana (`/ia/conversa`) não têm estes comandos.

**Regressão que defende:** "aprova" escrito virar aprovação sem o dono ver o texto, "pare" escrito não parar nada, ou o
campo engolir um pedido de verdade que começa com "manda".

## UC-JUNICA-78 — [T0] "Pode cobrar até N sem me perguntar" na conversa
Status: 🧪 (`Modules/Forja/Tests/Feature/Motor/MotorEnvioTest.php`, os `UC-JUNICA-78 …`)

**Aceite:** O dono escreve na conversa da tela única "pode cobrar até N sem me perguntar" (ou "sozinha", com "R$",
milhar com ponto, centavos com vírgula, "2 mil"). A Jana repassa a frase ao motor, que muda o degrau das cobranças para
"Faz e me avisa" com o limite por título N, pela mesma regra de "Quanto o motor faz sozinho" e de "Mandar sem me
perguntar" (`DegrausDeConfianca`, ADR 0498): a linha gravada é a mesma que a tela grava com o número digitado. Os
títulos pagos exigidos do cliente são os que o dono disser ("com 5 títulos pagos"), senão os já guardados, senão o
mínimo do sistema. A resposta diz o que passou a valer (o valor, os títulos pagos, que acima disso o cartão espera o
dono e que só sai com o envio ao cliente ligado) e como desfazer: escrever "quero aprovar cada cobrança", que volta a
"Eu aprovo cada um", ou usar a tela. Frase de novo com outro valor ajusta o limite. Valor por extenso ou ilegível, ou
tipo que não manda mensagem ao cliente, não muda nada e a resposta diz por quê. Só o dono da empresa muda (quem não é
dono e conversa sem usuário recebem a recusa, sem gravar nada); a mudança vale só na empresa da conversa e fica
registrada como mudança pela conversa. "Pode cobrar o João" e "até N" sem "sozinha"/"sem me perguntar" não mudam
degrau. O MCP de leitura continua recusando.

**Fora daqui:** o item "Criar uma regra" do "+" do campo segue fora até [W] liberar no charter; a frase escrita já
funciona.

**Regressão que defende:** a Jana agir sozinha acima do valor que o dono disse, ler "1.500" como 1,5 ou 15, um
funcionário ou outra empresa abrir a autonomia, ou a conversa prometer uma regra que o motor não gravou.

## UC-JUNICA-51 — Voz e o "+" do campo
Status: 🧪 (`tests/js/jana-tela-unica-voz.test.tsx`, `tests/js/jana-tela-unica.test.tsx` e `Modules/Jana/Tests/Feature/TelaUnicaTest.php`, os `UC-JUNICA-51 …`)

**Aceite:** Na tela única, o campo tem um microfone ("Falar") quando o navegador tem ditado (Web Speech API); sem ele, o
microfone não aparece. Tocar abre o microfone ("Abrindo o microfone…", depois "Ouvindo. Quando você parar de falar, eu
respondo."), o que a pessoa fala vai para o campo, e a pausa na fala envia. A resposta ao que foi falado é lida em voz
alta; ao que foi escrito, não. Microfone negado: o botão some e o campo diz "O microfone não está liberado aqui. Dá para
continuar escrevendo." Silêncio não envia nada. O "+" ("O que você quer fazer?") só aparece com alguma ação, e só com as
que a Jana atende para a pessoa: "Fazer um orçamento", quando a Jana monta orçamento pela conversa para ela
(`orcamentoPelaConversa`, o mesmo contrato da ferramenta), e "Criar um lembrete", para o dono. Escolher uma põe o
começo do pedido no campo, sem enviar, com o foco no campo; Esc fecha e devolve o foco ao "+". O Chat da Jana
(`/ia/conversa`) não tem microfone nem "+".

**Regressão que defende:** botão de coisa que não existe (o microfone num navegador sem ditado, ou uma ação do "+" que
a Jana não atende), ou a fala sair enviada sem a pessoa ter falado.

## UC-JUNICA-52 — "Pedir uma tarefa" no "+" do campo
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `tests/js/jana-tela-unica-voz.test.tsx`, os `UC-JUNICA-52 …`)

**Aceite:** Para o dono, com a IA no ar, o "+" do campo tem "Pedir uma tarefa". Escolher abre Tarefas ao lado com o foco
no campo "Pedir uma tarefa" do painel, e nada é escrito no campo da conversa; escolher de novo devolve o foco ao campo.
Abrir Tarefas pela barra não puxa o foco para lá. Com a IA fora, ou para quem não é dono, o item não aparece (o painel
também não deixa pedir).

**Regressão que defende:** item do "+" que leva a um campo que a pessoa não pode usar, ou o foco roubado ao abrir
Tarefas por outro caminho.

## UC-JUNICA-54 — Artefatos: o que a Jana terminou, num lugar só
Status: 🧪 (`Modules/Forja/Tests/Feature/Motor/ArtefatosDaJanaTest.php` e `tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-54 …`)

**Aceite:** Só para o dono, **Artefatos** entra na barra entre Tarefas e Ajustes, com quantos são novos
("Artefatos, 2 novos") e abre ao lado como os outros. A lista traz o resultado de cada tarefa longa feita, da
empresa da sessão, o mais novo primeiro, com "Novo" até abrir; só acende como novo o que terminou nos últimos
14 dias. Abrir mostra a frase e as tabelas, com **Baixar planilha** quando há tabela, e tira o "Novo" no servidor.
Quem não é dono não vê o botão, nem com a escolha guardada no navegador. Vale para
toda empresa, sem chave desde 2026-12-17 (decisão [W]). Corrigir e as versões estão no UC-JUNICA-60;
Pedir uma mudança, no UC-JUNICA-61. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx`
(`prontos()`, `doc()`, `arq()`) e charter, seção "Etapa 6".

**Regressão que defende:** o resultado de uma tarefa sumir junto com o cartão depois de alguns dias, ou o
artefato de uma empresa aparecer (ou ser marcado como lido) a partir de outra.

## UC-JUNICA-60 — Artefatos: Corrigir e versões
Status: 🧪 (`Modules/Forja/Tests/Feature/Motor/ArtefatosDaJanaTest.php` e `tests/js/jana-tela-unica-artefatos.test.tsx`, os `UC-JUNICA-60 …`)

**Aceite:** Com o artefato aberto, **Corrigir** troca a frase e as células da tabela por campos ali mesmo; **Salvar**
guarda tudo como uma versão nova e **Cancelar** desiste. Colunas e número de linhas não mudam por aqui; frase vazia,
frase com mais de 400 letras, célula com mais de 200 ou tabela que mudou desde a abertura voltam com o motivo, e
a edição continua aberta. Salvar sem mudar nada não cria versão. A versão 1 é a que a Jana entregou e nunca muda;
**Versões** lista todas, a mais nova primeiro ("Versão 2 · corrigida em …", "Versão 1 · da Jana em …"), e **Ver**
abre uma anterior só para ler, com "Voltar à atual". Na versão corrigida, a origem de cada número some e o
resultado diz que foi corrigido à mão. Só o dono, só da empresa da sessão: artefato de outra empresa não se
corrige (404). Vale para toda empresa, sem chave desde 2026-12-17 (decisão [W]). Nada
se apaga. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`doc()`, botão Corrigir/Salvar) e
charter, seção "Etapa 6" (a lista de versões não está no protótipo: segue a regra "a anterior continua consultável").

**Regressão que defende:** a correção do dono apagar o que a Jana entregou, ou o artefato de uma empresa ser
corrigido a partir de outra.

## UC-JUNICA-61 — Artefatos: Pedir uma mudança
Status: 🧪 (`Modules/Forja/Tests/Feature/Motor/ArtefatosDaJanaTest.php`, `tests/js/jana-tela-unica-artefatos.test.tsx` e `tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-61 …`)

**Aceite:** Com o artefato aberto (na versão atual), um campo "Peça uma mudança neste arquivo" com o botão **Pedir uma
mudança**, travado sem texto. Pedir vira tarefa da Jana, "Mudar o arquivo: {título}", com os passos Entender o pedido,
Mudar o arquivo e Avisar você; o campo esvazia e diz "Vou mudar o arquivo e aviso quando ficar pronto.". A Jana refaz
a versão atual e o resultado vira uma versão nova ("Versão N · mudada a pedido em …"); a anterior continua em Versões.
Ela só pode tirar, reordenar, filtrar ou renomear o que já está no arquivo: célula que não existia, linha a mais ou
número na frase que não está no arquivo param a tarefa com o motivo, e nada é gravado. Quando termina (ou para), o
aviso de tarefa terminada aparece na conversa. Enquanto um pedido está em andamento, o campo dá lugar a "A Jana está
mudando este arquivo: “{pedido}”…", e pedir de novo não cria outra tarefa. Quando o pedido sai de "trabalhando"
(parou ou ficou pronto), a tela relê só a lista de Artefatos na próxima pergunta pelas tarefas: o campo destrava e a
versão nova aparece, sem esperar outra mensagem ou um clique. Conta no teto de gasto de IA do dia; sem
teto ou com a IA fora, a tarefa para dizendo isso. Só o dono, só da empresa da sessão: o artefato tem de ser dela
(404). Vale para toda empresa, sem chave desde 2026-12-17 (decisão [W]); com a IA fora do ar, o servidor não marca o artefato, o campo não aparece e a rota responde 404. Nada
sai da empresa. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`doc()`, `manda('fd', …)`: vira
tarefa "Mudar o arquivo" com os três passos) e charter, seção "Etapa 6". O pedido não aparece escrito na conversa: ele
vira tarefa, como no protótipo, e a conversa recebe o aviso do fim.

**Regressão que defende:** a Jana inventar número ou linha ao mudar um arquivo, a mudança apagar a versão anterior,
ou um pedido mudar o artefato de outra empresa. E o painel dizer "A Jana está mudando este arquivo" com o campo
travado depois que a tarefa já parou (visto em produção em 2026-12-18: a pergunta de tempos em tempos só relia as
tarefas, nunca Artefatos).

## UC-JUNICA-62 — Artefatos: o arquivo aberto vira aba
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-62 …`)

**Aceite:** Abrir um arquivo em Artefatos põe uma aba com o nome dele, junto das abas dos registros abertos ao lado
(UC-JUNICA-23): no fim da barra de cima, até três por conversa, a quarta fecha a mais antiga; no celular, no menu da
linha do título. A aba mostra o mesmo arquivo que abria dentro da lista, com Corrigir, Versões e Pedir uma mudança
quando as chaves deles estão ligadas. **Artefatos** volta à lista e a aba fica; tocar na aba volta ao arquivo, e o X
fecha. O arquivo não é registro de módulo: não busca ficha nem entra na conferência de rascunho ao sair da conversa.
Se o arquivo sumir da lista, a aba diz "Não achei mais este arquivo.". Vale onde Artefatos vale: toda empresa,
sem chave desde 2026-12-17 (decisão [W]). Fonte:
protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`painel()`: `reg=/^(tela|doc)/` põe na aba tanto a tela
ligada quanto o arquivo `doc`) e charter, regra das abas.

**Regressão que defende:** o arquivo aberto sumir ao trocar de painel, ou a aba de um arquivo mandar ao servidor um
"registro" que não existe.

## UC-JUNICA-70 — As telas antigas da Jana levam à tela única
Status: 🧪 (`Modules/Jana/Tests/Feature/Chat/ChatAntiHooksTier0Test.php`, `Modules/Jana/Tests/Feature/MetasControllerBaselineTest.php`
e `tests/js/jana-tela-unica-lado.test.ts`, os `UC-JUNICA-70 …`)

**Aceite:** Etapa 8 do `RUNBOOK-tela-unica.md` §8, sem os 7 dias na empresa 1 (decisão [W] 2026-12-17). Só leva quem
tem a parte equivalente na tela única: `/ia/conversa` abre a tela única na conversa aberta; `/ia/conversas/{id}` abre a
tela única naquela conversa (`?conversa=`); `/ia/metas` e os antigos ver, editar e criar meta abrem as Metas ao lado
(`?lado=metas`), que valem até em tela estreita. A conversa de outra pessoa ou de outra empresa continua barrada
antes de levar (403/404). Com `?classico=1` a tela antiga segue abrindo, e trocar de conversa dentro dela continua nela.
Alertas, Ações, Memória, Jana Pro e Plataforma ficam onde estão: a tela única não tem parte equivalente, só os links
para elas.

**Regressão que defende:** levar a pessoa para uma tela que não tem o que ela foi buscar, ou a conversa alheia
abrir pelo caminho novo.
## UC-JUNICA-68 — [T0] O aviso "Terminei" abre o arquivo em Artefatos
Status: 🧪 (`Modules/Forja/Tests/Feature/Motor/AvisoTerminouArtefatoTest.php` e `tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-68 …`)

**Aceite:** Quando uma tarefa longa termina com resultado, o aviso "Terminei: …" na conversa (UC-JUNICA-14) traz
**Abrir o arquivo**, que abre o arquivo dela em Artefatos numa aba, como a lista abre (UC-JUNICA-62), e tira o "Novo"
no servidor. O pedido de mudança de um arquivo (UC-JUNICA-61), ao terminar, abre o arquivo que ele mudou. O servidor
diz qual arquivo cada tarefa deixou; tarefa sem arquivo, ainda trabalhando ou de outra empresa não aponta nenhum, e
quem não é dono não recebe a lista (o portão do UC-JUNICA-14). Arquivo que acabou de nascer e ainda não está na lista
mostra "carregando" até a lista de Artefatos voltar, sem "Não achei". Sem arquivo, ou sem Artefatos para a pessoa, o
aviso segue com "Ver o resultado" ali mesmo. O aviso só aparece na tela, por decisão [W] em 2026-12-17 ("Só na tela por
ora"): nada é enviado pelo WhatsApp do dono nem a cliente. Avisar fora da tela não é sempre para o dono: vai ser
ligado por módulo, pela pessoa ou pela Jana, quando uma parte da empresa precisar olhar (RUNBOOK-tela-unica §4).
Fonte: charter, Etapa 6 ("O aviso 'Terminei uma tarefa' na conversa abre o arquivo em Artefatos") e protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`termina()` põe na conversa "Terminei: …" com o arquivo `doc`).

**Regressão que defende:** o aviso levar a um arquivo de outra empresa, ou dizer "Não achei" sobre o arquivo que
acabou de ficar pronto.

## UC-JUNICA-66 — [T0] Artefatos: o que a Jana monta pela conversa
Status: 🧪 (`Modules/Forja/Tests/Feature/Motor/ArtefatoDaConversaTest.php` e `tests/js/jana-tela-unica-artefatos.test.tsx`, os `UC-JUNICA-66 …`)

**Aceite:** Quando o dono pede para fazer, montar, preparar, escrever, gerar ou criar um relatório, lista, documento,
texto, tabela, planilha, resumo, carta ou comunicado, a resposta inteira da Jana entra em Artefatos como arquivo
novo, com o pedido como título: cada tabela da resposta vira tabela (com Baixar planilha) e o resto vira o texto.
Logo abaixo da resposta aparece "Guardei em Artefatos." com o botão que abre o arquivo como aba (UC-JUNICA-62). Abre
com Corrigir (texto de até 4.000 letras), Versões e Pedir uma mudança, como o da tarefa longa, e "De onde veio" diz que
foi montado na conversa. Não entra: conversa comum, orçamento (é rascunho do módulo, UC-JUNICA-39; decisão [W]
2026-12-17), resposta que montou cartão de decisão, que pediu esclarecimento, cancelada ou com erro. A mesma mensagem
não vira dois arquivos. Não aparece em Tarefas. Só para o dono, na empresa da conversa. Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`mandou()`: "faça/monte/prepare … relatório" responde com `doc`, que
entra em `DOCS` como Novo) e charter, seção "Etapa 6".

**Regressão que defende:** arquivo de outra empresa ou de quem não é dono em Artefatos, conversa comum enchendo
Artefatos, o orçamento aparecendo duas vezes, ou o arquivo da conversa virando tarefa feita em Tarefas.

## UC-JUNICA-65 — [T0] Foto de nota vira a conta a pagar ao lado
Status: 🧪 (`Modules/Jana/Tests/Feature/FotoDeNotaTest.php`, `Modules/Financeiro/Tests/Feature/ContaPagarDaNotaTest.php` e `tests/js/jana-tela-unica-foto-nota.test.ts`, os `UC-JUNICA-65 …`)

**Aceite:** No "+" do campo, **Mandar foto de nota** ("Ela lê e prepara o lançamento") abre a câmera ou a galeria.
A Jana lê a foto e copia fornecedor, número, emissão, vencimento, valor total e o que foi comprado; não calcula
nada. O Financeiro guarda o RASCUNHO da conta a pagar desta pessoa nesta empresa, e a "Nova conta a pagar" da Visão
Unificada abre ao lado já preenchida, com a frase "nada foi gravado até você salvar". A linha abaixo do campo diz o
que foi lido (fornecedor, valor e vencimento). A conta só existe no **Salvar** da tela, o `POST /financeiro/unificado`
de sempre, que valida tudo de novo e fecha só o rascunho dela. Sem fornecedor ou valor total legível, ou valor fora
do que a tela aceita, não guarda nada e pede outra foto; com a IA fora, diz que não leu. Só imagem até 5 MB, e a
foto não é guardada. Só para quem lança conta a pagar; a ficha e o rascunho são só da pessoa e da empresa da
sessão. Nada é enviado a ninguém. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`FAZ`,
"Mandar foto de nota") e a decisão [W] de 2026-12-17: lê e monta o rascunho, só grava no Salvar.

**Regressão que defende:** a conta ser gravada sem a pessoa ver, um valor diferente do escrito na nota chegar ao
título, ou o rascunho de uma pessoa abrir para outra ou outra empresa.

## UC-JUNICA-67 — As abas de cada conversa voltam depois de uma visita inteira
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-67 …`)

**Aceite:** As abas do UC-JUNICA-23 e do UC-JUNICA-62 ficam guardadas por conversa também quando a página é montada
de novo: Nova conversa, recarregar, chegar de outra tela. Voltar à conversa traz as abas dela escondidas, na ordem em
que estavam; tocar numa aba abre a ficha ou a tela de novo, pela mesma porta (permissão e empresa conferidas outra
vez). No celular, "Tela" volta à que estava à vista. Ficam na aba do navegador: fechar a aba do navegador apaga, e
nada vai ao servidor. Guarda só tipo, id e nome de cada aba (nunca valor) das últimas vinte conversas com aba;
guardado estragado é ignorado. Fonte: charter, regra das abas ("cada conversa guarda as suas, como cada sessão no
Claude Code") e UC-JUNICA-23 ("as abas ficam só na tela: nada vai ao servidor").

**Regressão que defende:** as abas sumirem quando a página desmonta (o estado só na memória da tela), ou o nome do
cliente ficar guardado no computador depois de fechar a aba do navegador.

## UC-JUNICA-45 — Avisos da Jana em Tarefas
Status: 🧪 (`tests/js/jana-tela-unica-avisos.test.tsx` e `Modules/Jana/Tests/Feature/TelaUnicaTest.php`, os `UC-JUNICA-45 …`)

**Aceite:** Em Tarefas, depois de "Agenda e rotinas", um recolhido **Avisos da Jana (n)** com os desvios de meta que
passaram do corte, o maior primeiro. A conta é a de `/ia/alertas` e do sino (`AlertaService`): a tela só escreve
"{meta} está N% abaixo/acima do previsto" e, embaixo, o previsto até a data da apuração e o realizado. **Perguntar**
leva a frase do aviso para a conversa (o mesmo caminho do UC-JUNICA-44); com a IA fora não há botão. Sem desvio
acima do corte, o grupo não aparece. Só o dono recebe os avisos, depois da primeira pintura, e só da empresa da
sessão (mais as metas da plataforma, como em `/ia/alertas`). Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx`, vista Tarefas (`mais('avi', …)`).

**Regressão que defende:** um desvio de meta que só aparece em outra aba, ou um aviso inventado que a conta de
alertas não sustenta.

## UC-JUNICA-46 — Usar outro contato no recado, antes do sim
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-46 …`; o motor em `MotorEnvioTest.php`, UC-MOTOR-464)

**Aceite:** No recado a fornecedor, funcionário ou parceiro que teve mais de uma pessoa possível, a linha de quem recebe
é **WhatsApp para [Quem recebe ⌄]**, como no protótipo: a escolha lista as pessoas (as que seguem no cadastro da
empresa), com a atual marcada. Escolher outra pede ao motor a troca (`POST /forja/motor/{id}/destinatario`); o cartão
volta com o texto e o hash da pessoa nova. Enquanto o motor remonta, o Sim fica parado; escolher a mesma pessoa não pede
nada. Trocar não aprova nem envia nada. Com uma pessoa só, e na cobrança do cliente (um contato no cadastro), a escolha
não aparece. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx`, `quem` no cartão (`<select data-dest
aria-label="Quem recebe">`).

**Regressão que defende:** mandar o recado para a pessoa errada sem caminho de troca, ou trocar o contato e aprovar o
texto montado para a pessoa de antes.

## UC-JUNICA-47 — O que a Jana aprendeu depois do sim
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-47 …`)

**Aceite:** Depois que o servidor aceita o sim, a conversa diz o que a Jana aprendeu, até a próxima mensagem. Texto
mudado: "Você mudou o texto. Vou aprender com isso…" (o jeito de escrever aprende por regra, US-FORJA-016). Se o motor
tem sugestão de degrau para aquele tipo de tarefa, a Jana mostra a frase da sugestão com **Pode** (muda o degrau pela
rota de Ajustes, `POST /forja/motor/degraus`) e **Continue perguntando** (dispensa, `POST /forja/motor/degraus/sugestao`),
e depois a resposta. Sem edição e sem sugestão, nada aparece; sim recusado pelo servidor não mostra aprendizado.
Fonte: protótipo, `aprovar`/`responde` (linhas 609-616). Diferente de propósito: o protótipo pergunta "escrever sempre
assim para este cliente?"; o motor aprende o jeito por empresa e tipo de mensagem, sem regra por cliente, então a tela
informa em vez de perguntar.

**Regressão que defende:** o sim sumir sem a Jana dizer o que guardou, ou prometer um aprendizado que o motor não faz.

## UC-JUNICA-72 — Sugestões da Jana em Tarefas
Status: 🧪 (`tests/js/jana-tela-unica-sugestoes.test.tsx` e `Modules/Forja/Tests/Feature/Motor/MotorGerenteTrabalhoLongoTest.php`, os `UC-JUNICA-72 …`)

**Aceite:** Em Tarefas, depois de "Resultados da semana e do mês" e antes de "Você deixou para depois", um recolhido
**Sugestões da Jana (n)** com levantamentos que os dados da empresa justificam: clientes que pararam de comprar, quem
está devendo e OS atrasadas. Cada sugestão diz o que fazer e o porquê (o resumo da mesma ferramenta de leitura que a
tarefa usa); os passos aparecem na tarefa, depois que ela nasce. **Pode fazer** manda para a conversa um pedido que ela já entende como tarefa (o mesmo caminho do
UC-JUNICA-44), e a tarefa nasce por lá; com a IA fora não há esse botão. **Agora não** tira a sugestão por uma
semana, só para quem disse. Sem dado, sem sugestão; com a mesma tarefa já aberta, a sugestão some. Só leitura, só o
dono, só a empresa da sessão; nada é enviado a cliente. Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx`, vista Tarefas (`SUG` e `data-sug`).

**Regressão que defende:** sugestão sem dado que a sustente, sugestão de uma empresa aparecendo na outra, ou um
"Pode fazer" que cria tarefa por fora da conversa.

## UC-JUNICA-49 — Ajustes mostra o plano da Jana, o uso do mês e a franquia do Pro
Status: 🧪 (`tests/js/jana-tela-unica-plano.test.tsx`, `TelaUnicaTest` e `TrabalhosLongosDoMesTest`, os `UC-JUNICA-49 …`)

**Aceite:** Em Ajustes, a seção **Plano** diz "Jana no seu plano" ou "Jana Pro", conforme o pacote da empresa
(`jana_pro_module`, marcado no Superadmin), e mostra quantas respostas a Jana deu na empresa neste mês, contando as
dela nas conversas da empresa da sessão (fala da pessoa, mês passado e outra empresa ficam fora). Com o Pro, o uso
aparece contra a franquia, com barra: respostas ("N de 1.000") e trabalhos longos pedidos ao gerente da Forja no mês
("N de 100", em qualquer estado, só da empresa, pelo contrato `TrabalhosLongosDoMes`); os números da franquia vêm de
`jana.pro_franquia` no servidor (decisão [W] 2026-12-15, confirmada em 2026-12-16). Sem o Pro, lista o que fica no
Pro e oferece "Conhecer o Jana Pro", que abre ali mesmo a tabela "No seu plano × Jana Pro" (com "Trabalhos longos
(100 por mês)"), "Por mês: Do seu pacote", "Para: a empresa toda" e "Respostas da IA: 1.000"; "Agora não" volta. Com o
Pro, não oferece o Pro de novo. Sem "Testar 14 dias grátis" por enquanto ([W] 2026-12-16: "teste grátis não no
início").

**Regressão que defende:** franquia escrita à mão na tela divergir da do servidor, oferecer teste grátis que não
existe, ou contar no uso da empresa respostas ou trabalhos longos de outra empresa.

## UC-JUNICA-53 — A pausa dita na própria conversa
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`, o `UC-JUNICA-53 …`)

**Aceite:** Com o motor em pausa, a conversa mostra, logo depois da abertura, a linha "Estou em pausa: respondo, mas
não faço nada sozinha." com **Voltar a trabalhar**, que tira a pausa (a mesma do painel e de `/forja/motor`). Fora da
pausa, a linha não aparece. A barra de cima segue dizendo "Em pausa". Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx`, a linha da pausa na thread (`data-a="acordar"`).

**Regressão que defende:** a pessoa pausa, volta à conversa e não vê que a Jana parou de agir; ou precisa abrir o
painel para tirar a pausa.

## UC-JUNICA-55 — Assuntos: conversas por assunto, de cada pessoa
Status: 🧪 (`Modules/Jana/Tests/Feature/TelaUnicaTest.php` e `tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-55 …`)

**Aceite:** Na lista, cada assunto com conversa, e cada um criado pela pessoa, é uma linha; o de partida ainda sem
conversa só aparece para quem procura por ele. O **+** tem Novo assunto (nome de 1 a 24 letras, sem repetir). Os de partida vêm dos módulos que a empresa tem: Cobrança (Financeiro),
Produção (Produção, Reparo ou Fabricação), Vendas (toda empresa), Contas e notas (Financeiro ou NF-e) e Chamados (só o
superadmin, UC-VOZ-39 em `VozDoCliente/Caixa.casos.md`). Cada assunto
é uma conversa própria da pessoa: abrir um assunto mostra o nome no topo e só as mensagens dele, e o que se diz ali
fica ali. A conversa do assunto não aparece nas anteriores nem vira a conversa de hoje. Só o assunto que a pessoa
criou tem **Apagar assunto**, com confirmação; apagar devolve as mensagens para Tudo. Cada pessoa tem os seus, na
empresa da sessão. Vale para toda empresa, sem chave desde 2026-12-17
(decisão [W]). As decisões de cada assunto estão no UC-JUNICA-59 e a memória dele no
UC-JUNICA-56. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`ASS`,
`sobre()`, `novoas`, `tiraas`) e charter, seção "Etapa 6".

**Regressão que defende:** o assunto de uma pessoa ou empresa aparecer para outra, um assunto de partida ser
apagado, ou a conversa de um assunto virar a conversa de hoje.

## UC-JUNICA-56 — O que combinamos aqui, só no assunto
Status: 🧪 (`Modules/Jana/Tests/Feature/TelaUnicaTest.php` e `tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-56 …`)

**Aceite:** Dentro de um assunto, "lembre que…" (ou "guarde que…", "anote que…") guarda a frase só naquele
assunto e a Jana responde "Guardei, e vale só em {assunto}." sem chamar a IA. O topo do assunto mostra **O que
combinamos aqui**, com **Esquecer** em cada frase, e lembra que para guardar algo basta dizer "lembre que…"; num
assunto criado pela pessoa e ainda sem nada combinado, diz "Assunto novo. O que você disser aqui fica guardado só
aqui." Cada resposta naquele assunto leva o combinado para a IA; outro assunto, Tudo e outra pessoa não. O que se
diz num assunto não vira fato da memória geral. Em Tudo, "lembre que…" segue o caminho de sempre. Vale para
toda empresa (sem chave desde 2026-12-17), por pessoa. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx`
(`sobre()`, "O que combinamos aqui", `lembre|guarde|anote … que`) e charter, seção "Etapa 6".

**Regressão que defende:** algo combinado num assunto mudar as respostas de outro assunto ou de outra pessoa, ou
o combinado sumir da resposta dali.

## UC-JUNICA-58 — Registro do que foi aprovado, em Ajustes
Status: 🧪 (`Modules/Jana/Tests/Feature/TelaUnicaTest.php`, `tests/js/jana-tela-unica.test.tsx` e `tests/js/jana-tela-unica-registro.test.tsx`, os `UC-JUNICA-58 …`)

**Aceite:** Em Ajustes, o dono vê **Registro**: as aprovações dos últimos 30 dias (até 50), a mais nova primeiro. Cada
linha diz o tipo do trabalho, o começo do que foi aprovado, quem aprovou ("Você", o nome de outra pessoa ou "Sua regra
'faz e me avisa'"), por onde (na tela, pelo celular, pelo WhatsApp ou pelo app) e quando; a que foi desfeita leva
"Desfeita". Sem aprovações, diz "Nada aprovado nos últimos 30 dias". Só lê o livro de aprovações
(`jana_acao_aprovacoes`): nada ali se apaga nem muda. Só o dono vê, só da empresa da sessão. Vale para
toda empresa, sem chave desde 2026-12-17 (decisão [W]). Fonte: medição de usabilidade rev 20
("Controle da empresa": falta a trilha de auditoria numa tela para o dono), pedido do [W] em 2026-12-17, e protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`ajustes()`, seção `reg`).

**Regressão que defende:** aprovação de outra empresa aparecer, alguém que não é o dono ver o registro, ou uma
aprovação feita por regra aparecer como se fosse da pessoa.

## UC-JUNICA-59 — Decisões do assunto
Status: 🧪 (`Modules/Jana/Tests/Feature/TelaUnicaTest.php` e `tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-59 …`)

**Aceite:** Num assunto de partida, o dono vê na conversa só as decisões dos tipos daquele assunto, uma por vez, como
em Tudo, e o topo diz "N decisões esperam você neste assunto." (ou "Nada esperando você neste assunto."). A
abertura do dia (saudação, resumo da manhã, metas) fica só em Tudo. Distribuição: Cobrança = cobrar cliente,
lembrete antes do vencimento, lembrete de título grande; Produção = aviso de atraso de OS, repor estoque; Vendas =
lembrete de orçamento, cliente parado, orçamento pela conversa, margem do orçamento, preço do produto, vendas do
mês; Contas e notas = corrigir nota recusada, aprovar pagamento, furo de caixa, renovar certificado. Em Tudo ficam
todas. Tipo fora da lista (o recado a fornecedor, funcionário ou parceiro, entre outros) fica só em Tudo, e a
decisão de um assunto que a empresa não tem também. Assunto criado pela pessoa não tem decisões. Quem não é dono
não vê decisões nem contagem. Vale para toda empresa. Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`aqui`, `fila` e `sobre`) e distribuição aprovada pelo [W] em
2026-12-17.

**Regressão que defende:** um assunto mostrar decisão de outro, uma decisão sumir de Tudo, ou um tipo escrito errado
esconder a decisão do assunto.

## UC-JUNICA-57 — A dica do assunto
Status: 🧪 (`Modules/Jana/Tests/Feature/TelaUnicaTest.php`, `tests/js/jana-tela-unica.test.tsx` e `tests/js/jana-tela-unica-chips.test.tsx`, os `UC-JUNICA-57 …`)

**Aceite:** Num assunto de partida, a dica dentro do campo é a daquele assunto: Produção "O que pode atrasar?", Vendas
"Faça um relatório das vendas do mês" e Chamados "Quais chamados ainda ninguém pegou?". Cobrança e Contas e notas, que
são o Finanças do protótipo, ficam sem dica a pedido do [W], e o assunto criado pela pessoa também. Sem dica, o campo
mostra "Pergunte ou peça algo". Em Tudo vale a dica do UC-JUNICA-41, e o resto da regra também é a de lá. Vale para toda
empresa. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (campo `dica` de `ASS`).

**Regressão que defende:** um assunto mostrar a dica de outro, Finanças voltar a ter dica, ou uma dica citar cliente que
não existe.
## UC-JUNICA-63 — Selo do assunto nas mensagens de Tudo
Status: 🧪 (`Modules/Jana/Tests/Feature/TelaUnicaTest.php` e `tests/js/jana-tela-unica-selo.test.tsx`, os `UC-JUNICA-63 …`)

**Aceite:** Em Tudo (a conversa de hoje), entram também as mensagens que a pessoa trocou nos assuntos dela desde
que a conversa de hoje começou, na ordem em que foram ditas. A mensagem da pessoa que veio de um assunto leva, acima
do texto, um selo com o nome do assunto; tocar no selo abre a conversa daquele assunto. Mensagem dita em Tudo não
leva selo. Dentro de um assunto e numa conversa anterior, só as mensagens dela, sem selo. Só os assuntos da própria
pessoa, na empresa da sessão. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`bolha`, o
`.lk.de` com `data-as`, e `conversa()`, que em Tudo mostra as mensagens de todos os assuntos) e charter, seção
"Assuntos".

**Regressão que defende:** mensagem de assunto de outra pessoa ou empresa aparecer em Tudo, o selo sumir, ou
aparecer selo em mensagem que não é de assunto.

## UC-JUNICA-75 — [T0] A última conversa do assunto, no topo
Status: 🧪 (`Modules/Jana/Tests/Feature/TelaUnicaTest.php` e `tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-75 …`)

**Aceite:** Ao abrir um assunto, o topo mostra "Última conversa, {quando}: “{pergunta}” {começo da resposta}" e o
link **Abrir conversa**, que rola a conversa até essa pergunta. É a pergunta mais recente que a pessoa fez naquele
assunto num dia anterior a hoje; a de hoje já está na conversa logo abaixo e não se repete no topo. Quando: "ontem",
o dia da semana até seis dias atrás, e "em dd/mm" depois disso. Pergunta até 120 letras e resposta até 160, cortadas
com "…"; sem resposta, só a pergunta. Sem conversa de um dia anterior, a linha não aparece. Só a conversa de um
assunto da pessoa da sessão, na empresa da sessão: de outra pessoa, de outra empresa ou fora de um assunto, nada. A
linha vem depois da primeira pintura (`Inertia::defer`) e troca junto com o assunto. Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`sobre()`: "Última conversa, ontem: …") e charter, seção
"Etapa 6".

**Regressão que defende:** o topo mostrar conversa de outra pessoa ou de outra empresa, ou repetir a última
mensagem de hoje que já está logo abaixo.

## UC-JUNICA-48 — Detalhe da tarefa da Jana: ao vivo, orientar e assumir
Status: 🧪 (`tests/js/jana-tarefa-orientar-assumir.test.tsx`, os `UC-JUNICA-48 …`; regra no motor: UC-MOTOR-470 a 473)

**Aceite:** No detalhe de uma tarefa que lê dados da empresa (trabalho longo), a janela **Ao vivo** mostra a etapa
que ela está fazendo e as primeiras linhas da última leitura; a linha de baixo fica destacada ("lendo agora") só
enquanto ela trabalha. Parada, a janela fica sem destaque; feita, cancelada, sem leitura ou leitura vazia, não
aparece. Ela se atualiza com a lista de tarefas, que é perguntada de novo a cada 30 s enquanto alguma trabalha.
No detalhe de uma tarefa em Tarefas, o campo "Oriente: inclua, tire, mude…" manda o texto à tarefa, que
ganha o passo "Você orientou: …" antes do que falta; o campo limpa quando o servidor anota. "Assumir" passa à pessoa
os passos que faltam: a tarefa vai para Com você, diz "Está com você. A Jana espera.", troca o botão por "Devolver para
a Jana" e não mostra Parar. Campo e botão só aparecem quando o servidor diz que a tarefa aceita (trabalho longo, feita
ou cancelada não aceitam). Nada é enviado a cliente.

**Regressão que defende:** janela ao vivo inventada (sem leitura de verdade) ou destacando tarefa parada, orientação que some, a Jana seguir mexendo numa tarefa que a pessoa assumiu, ou botão de
orientar e assumir onde a tarefa não aceita.

## UC-JUNICA-73 — [T0] A Jana responde o caixa na conversa, com os números
Status: 🧪 (`Modules/Jana/Tests/Feature/CaixaNaConversaTest.php`)

**Aceite:** "Como está o caixa da semana?" (ou do saldo, do que entra e sai) é respondido na conversa, em poucas
frases, com o saldo nas contas, o que entra e o que sai no prazo e o dia mais apertado, sem abrir a tela sozinha; o
caixa vira o botão "Abrir ao lado", com o gráfico. Prazo de 7 a 30 dias, 7 quando não se diz. Os números são os da
ficha do caixa do Financeiro (a mesma conta de `/financeiro/fluxo` e do UC-JUNICA-20), da empresa da conversa e com a
permissão do fluxo de caixa; sem ela, "Não consigo ver o caixa por aqui", sem número. Sem saldo de banco informado, a
ficha não inventa saldo nem dia mais apertado. Em toda empresa (sem chave desde 2026-12-17), com
usuário na conversa. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (pergunta pronta "Como está o
caixa da semana?", respondida no chat com os números e o gráfico).

**Regressão que defende:** a Jana dizer só "a tela já abriu" sem nenhum número (o que produção fazia em 2026-12-17),
fazer outra conta de caixa que diria número diferente do Financeiro, ou mostrar o caixa de outra empresa ou a quem não
tem a permissão.

## UC-JUNICA-74 — [T0] O gráfico vem dentro da resposta
Status: 🧪 (`Modules/Jana/Tests/Feature/CaixaNaConversaTest.php`, `Modules/Jana/Tests/Feature/Chat/GraficoNoStreamTest.php`,
`Modules/Jana/Tests/Unit/GraficosDaRespostaTest.php` e `tests/js/jana-tela-unica-grafico.test.tsx`, os `UC-JUNICA-74 …`)

**Aceite:** Quando a resposta da Jana é de um número que muda dia a dia, o gráfico aparece logo embaixo dela, na
conversa, sem abrir nada ao lado. O primeiro é o caixa (UC-JUNICA-73): "Como está o caixa da semana?" responde com os
números e, embaixo, "Saldo previsto, dia a dia", com o mesmo desenho e a mesma série da ficha do caixa ao lado (a
conta de `/financeiro/fluxo`). O gráfico sai só do resultado da ferramenta, num evento `grafico` próprio do streaming,
antes do fim; nunca do texto da IA. No máximo dois gráficos por resposta e 31 pontos por gráfico; série com menos de
dois pontos não vira gráfico. Sem a permissão do fluxo de caixa, nem número nem gráfico, e a empresa é a da conversa.
O leitor de tela ouve o título, o primeiro e o último dia e o dia mais baixo. A próxima pergunta apaga o gráfico da
resposta anterior; ao recarregar a conversa ele não volta (fica o texto e o botão do caixa no histórico do turno). Só
leitura: não mexe em valor nem envia mensagem. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx`
(resposta do caixa termina em `grafico()`) e RUNBOOK-tela-unica §3, "Gráfico na resposta: evento próprio no streaming".

**Regressão que defende:** a IA desenhar um gráfico com número que ela mesma escreveu, o gráfico do chat dizer valor
diferente do caixa ao lado, ou mostrar a série de outra empresa ou a quem não tem a permissão.

## UC-JUNICA-69 — "Nova conversa" fica dentro do histórico
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** A barra de cima não tem mais o lápis de "Nova conversa". Ela fica no + ao lado da busca da lista (o
ícone do relógio) e volta para esta tela. No estreito, o histórico abre pelo menu, em "Conversas".

**Origem:** pedido [W] 2026-12-18 ("dentro do histórico, pelo menos era isso que eu esperaria").

## UC-JUNICA-71 — O menu leva à tela única
Status: 🧪 (`Modules/Jana/Tests/Feature/MenuTelaUnicaContratoTest.php`, os `UC-JUNICA-71 …`)

**Aceite:** No menu lateral, o botão "Conversar com Jana" e o item "Jana" do dropdown levam a `/ia/unica`, para o dono,
o funcionário com `jana.access` e o superadmin, em qualquer empresa. O dropdown não tem mais "Conversar"
(`/ia/conversa`) nem "Painel" (`/ia`): a versão em abas fica fora do menu, como no protótipo
(`prototipo-ui/cowork/Wagner/data.jsx`, item "Jana" e `FORA_DA_NAV`). As abas das telas antigas não têm mais "Painel",
e "Conversa" segue em `/ia/conversa`; as `key` das abas não mudam e "Decisões" segue só para o dono e
o superadmin. A mesa da equipe não é aba da Jana, nem para quem a abre: a porta é o botão "Aprovar" da Equipe (ADR 0509). Decisão [W] 2026-12-17 sobre a
tabela item → destino.

**Regressão que defende:** o menu levar à conversa antiga ou chamar de "Painel" um link que abre a tela única, a aba
"Painel" do modo antigo jogar a pessoa para fora dele, ou um rename de `key` apagar o destaque da aba em silêncio.

## UC-JUNICA-79 — [T0] O envio que não saiu volta à conversa
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`, os `UC-JUNICA-79 …`; o motor em `MotorEnvioTest.php`, `UC-JUNICA-79`)

**Aceite:** Mensagem aprovada que o WhatsApp recusou (sem celular, pediu para não receber, sem canal, erro) aparece na
conversa por 24 horas depois do sim: um alerta com **"<título>: não saiu, <motivo>."** e o que fazer. No recado que teve
mais de uma pessoa possível, o registro mostra **Usar outro contato**: o motor (`POST /forja/motor/{id}/outro-contato`)
cria um cartão novo para outra pessoa das opções, que abre na conversa com o texto dela, e a pessoa aprova de novo. A
tarefa que falhou fica como está, nada é enviado nesse toque, e cada tarefa volta à fila uma vez só ("Voltou para a sua
fila com outro contato."). Sem outra pessoa, o registro diz "Faça o contato como sempre.". Outra empresa não reabre a
tarefa desta. Fonte: protótipo `jana-unica-page.jsx`, `registro()` com o alerta e `data-outro`, e `enviar()` ("Não
consegui enviar. Escolha outro contato.").

**Fora, por ora:** a mensagem que a fila do WhatsApp aceitou e não chegou ao aparelho (no protótipo, "este número não
tem WhatsApp") não volta para a tarefa do motor; e a cobrança tem um contato só (UC-JUNICA-46).

**Regressão que defende:** o dono achar que a mensagem saiu porque disse "Sim", ou reenviar para a mesma pessoa sem
saber que falhou.

## UC-JUNICA-81 — [T0] A Jana responde as mensalidades na conversa, só lendo
Status: 🧪 (`Modules/Jana/Tests/Feature/MensalidadesNaConversaTest.php`)

**Aceite:** "Como estão as mensalidades?" (ou das assinaturas, das faturas recorrentes, das notas delas) é
respondido na conversa com os números do mês: assinaturas ativas; faturas pagas, em aberto e vencidas, com
quantidade e valor; as faturas pagas sem NFS-e (número e cliente) e as assinaturas sem nota configurada. Mês
pedido como AAAA-MM, o atual quando não se diz. Os números são os da ficha `mensalidades` do RecurringBilling, que
vira o botão "Abrir ao lado"; a Jana não lê as tabelas da Cobrança Recorrente. Só da empresa da conversa, com o
pacote da Cobrança Recorrente e a permissão `recurringbilling.access`; sem eles, "Não consigo ver as mensalidades
por aqui", sem número. A consulta não emite nota, não cobra e não muda nada. Fonte: pedido [W] de 2026-12-18
(programa da cobrança de mensalidades com NFS-e pela Recorrência; a tela central da cobrança é a Jana).

**Regressão que defende:** mostrar mensalidade de outra empresa, ou a quem não tem o pacote ou a permissão; a Jana
dizer que emitiu ou cobrou numa consulta; ou contar a fatura vencida como em aberto.

## UC-JUNICA-80 — "O que ela faz sozinha" em Ajustes, uma linha por tipo
Status: 🧪 (`tests/js/jana-tela-unica-faz-sozinha.test.tsx`, os `UC-JUNICA-80 …`)

**Aceite:** Em Ajustes, a seção **O que ela faz sozinha** vem recolhida e diz em uma linha como está: "Hoje ela
sempre pergunta antes" quando todo tipo de trabalho está em "Eu aprovo cada um", e "N tipo(s) de trabalho sem
perguntar um a um" quando algum está em lote ou em "Faz e me avisa". Aberta, mostra uma linha por tipo de trabalho:
o nome à esquerda e a escolha do degrau à direita, ligada ao nome. Com um degrau só permitido, a linha mostra o
texto, sem escolha. Mudar a escolha grava em `/forja/motor/degraus`; a sugestão do motor aparece na própria linha e
responde por `/forja/motor/degraus` ("Passar para …") e `/forja/motor/degraus/sugestao` ("Agora não"). Em "Faz e me
avisa" com limites pendentes, a linha diz para dar os limites em "Mandar sem me perguntar". Sem tipos de trabalho,
a seção não aparece. Nada no painel passa da largura dele: os botões de ação da regra e as abas da memória quebram a
linha. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (seção `faz`, "O que ela faz sozinha").

**Regressão que defende:** voltar o cartão grande da tela do Motor para dentro do painel, que a 1280 px criava
rolagem para o lado (botão de 407 px num painel de 326 px, medido em produção em 2026-12-18).

## UC-JUNICA-82 — [T0] A mensalidade vencida entra na cobrança da Jana pelo caminho dos títulos
Status: 🧪 (`Modules/RecurringBilling/Tests/Feature/FaturaVencidaEntraNaCobrancaDaJanaTest.php`)

**Aceite:** Com `recurringbilling.titulo_no_financeiro` ligado, a fatura recorrente vira título a receber
`recurring:{fatura}` (US-RB-058) e, vencida, entra no assunto "Cobrança" pelo cartão `cobrar_cliente` do motor, o
mesmo dos títulos: "Cobrar <cliente>" com o valor da fatura em jogo e o título dentro. Não há código novo na Jana
nem no motor para isso. Mensagem e 2ª via seguem no cartão de decisão, com o sim da pessoa. Mensalista sem celular
fica na conferência das cobranças, como qualquer título. Só a empresa da fatura: a 99 não vê a mensalidade da 98.
Com a flag desligada (o padrão de produção até decisão [W]) a fatura não vira título e não entra na cobrança.
Fonte: pedido [W] de 2026-12-18 ("a tela central seria a IA criando e ajudando a cobrar").

**Regressão que defende:** a mensalidade vencida ficar fora da cobrança com a flag ligada, ser cobrada em outra
empresa, ou a Jana cobrar sem o sim da pessoa no cartão.

## UC-JUNICA-83 — [T0] Mensalidade pedida na conversa abre preenchida no drawer "Nova assinatura"
Status: 🧪 (`Modules/RecurringBilling/Tests/Feature/AssinaturaNovaDaJanaTest.php`)

**Aceite:** "Cria a mensalidade do cliente X de 150 todo dia 10 com nota de serviço 17.14" vira um RASCUNHO de assinatura
(`jana_rascunhos`, tipo `assinatura_nova`) pelo contrato `MensalidadeParaCriar` do núcleo. A Jana não grava a assinatura.
A ficha ao lado abre `/recurring-billing?rascunho={id}`, e a tela recebe a prop `rascunhoAssinatura` com os nomes que o
store recebe (`contact_id`, `contact_name`, `plan_id`, `valor`, `ciclo`, `data_proxima_cobranca`, `gateway`,
`forma_pagamento`, `descricao`, `nota{tipo,servico,descricao}`). "Todo dia 10" vira a próxima data dia 10, e um mês
sem o dia usa o último dia. Valor com separador de milhar ("1.500,00") volta como pergunta. NFS-e sem código de
serviço também volta como pergunta. A pessoa confere e salva. O store fecha só o rascunho dela. O cliente é achado
só na empresa. A 99 não acha o cliente da 98 nem abre o rascunho dela. Sem a permissão de criar assinatura ou sem o
pacote, nada é guardado. O drawer preenchido pela prop é do Chip 3 (PR seguinte ao #12785).
Mês que já tem conta a receber do Delphi para o cliente (`metadata.legacy_source = wr-comercial-delphi`, contrato
`MesesCobradosNoLegado` do Financeiro) é pulado: a data vai para o mesmo dia do mês seguinte livre e a Jana avisa
(regra [W] 2026-12-18: nunca cobrar duas vezes o mesmo mês). Título cancelado, de outra origem ou de outra empresa não conta.
Fonte: pedido [W] de 2026-12-18 ("a tela central seria a IA criando e ajudando a cobrar").

**Regressão que defende:** a Jana gravar a assinatura sozinha, abrir rascunho ou cliente de outra empresa, ou mandar
ao drawer um valor ou uma data que a tela recusaria.

## UC-JUNICA-84 — Ajustes › "Quem responde" por área, só no Jana Pro
Status: 🧪 (`tests/js/jana-tela-unica-quem-responde.test.tsx`, `Modules/Forja/Tests/Feature/Motor/ResponsavelPorAreaTest.php` e, no navegador, `tests/Browser/Jana/TelaUnicaFuncoesBrowserTest.php`, os `UC-JUNICA-84 …`)

**Aceite:** Em Ajustes, logo depois de **O que ela faz sozinha**, o dono vê a seção **Quem responde**, recolhida, que
diz em uma linha como está: "Tudo vem para você" ou "N área(s) com alguém da equipe". Aberta, mostra uma linha por
área (Financeiro, Fiscal, Produção, Compras, Comercial, Pessoas), com o que ela traz e a escolha de quem responde:
"Você" ou uma pessoa ativa da própria empresa. Escolher grava em `/forja/motor/responsaveis`; "Você" devolve a área
ao dono. Enquanto grava, a linha fica ocupada (`aria-busy`); gravado, a seção avisa com quem a área ficou ("Produção
agora fica com Rafael."), num aviso que o leitor de tela anuncia. A última linha diz que pagamentos, preços, margem e metas ficam sempre com o dono. Sem o Jana Pro, as
escolhas aparecem travadas em "Você" e a seção diz que a equipe usar a Jana faz parte do Pro. O erro do motor aparece
na seção. Só o dono recebe a seção: quem responde por uma área não a vê. Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (seção `qrs`, "Quem responde"), decisão [W] 2026-12-21 ("Sim, só no
Pro"), ADR 0506.

**Regressão que defende:** mostrar alguém de outra empresa na lista, deixar escolher sem o Pro, ou a tela dizer que
uma área está com alguém quando o plano não deixa.

## UC-JUNICA-85 — Quem responde por uma área decide na própria conversa
Status: 🧪 (`tests/js/jana-tela-unica-responsavel.test.tsx`, `tests/js/jana-tela-unica.test.tsx`, `Modules/Jana/Tests/Feature/TelaUnicaTest.php` e `Modules/Forja/Tests/Feature/Motor/ResponsavelPorAreaTest.php` e, no navegador, `tests/Browser/Jana/TelaUnicaFuncoesBrowserTest.php`, os `UC-JUNICA-85 …`)

**Aceite:** Quem o dono escolheu em Ajustes › Quem responde abre a Jana e vê, na conversa de Tudo, uma abertura pelo
nome que conta só as decisões das áreas dela ("Bom dia, Eliana! 2 coisas precisam de você.") e diz por quais áreas
responde. Abaixo, uma decisão por vez, com o mesmo cartão do dono: a mensagem exata, Sim, Editar e Depois. O sim vai
pela rota de decidir do motor, que confere a área no servidor. Ela não recebe nada da parte do dono (metas, caixa,
regras, conversas) e nenhum cartão de outra área, do dono (pagamento, preço) ou de outra empresa. O dono, quem não
responde por nada e qualquer pessoa de empresa sem o Jana Pro não recebem essa parte. Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx` ("Ver como a Eliana vê"), pedido [W] 2026-12-21 ("Sim, comece",
"faça tudo"), ADR 0506.

**Regressão que defende:** quem responde por uma área ver cartão de outra área ou de outra empresa, ou abrir a Jana
e não achar nada para decidir.

## UC-JUNICA-87 — O número conta as tarefas em aberto, e a bolinha avisa do que é para hoje
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `Modules/Forja/Tests/Feature/Motor/MotorResumoTest.php`)

**Aceite:** Dado o dono com 142 decisões em aberto, 4 delas marcadas pelo motor para avisar agora ou no resumo do dia · Então o
botão Tarefas mostra 142 e uma bolinha ao lado, e o leitor de tela ouve "Tarefas, 142 em aberto, 4 para hoje" · E sem nada
para hoje o número fica e a bolinha some · E quem não é dono não vê número nem bolinha · E a conta é só da empresa da sessão.

**Regressão que defende:** a barra mostrava só a fila inteira (142) ao lado da frase "4 coisas precisam de você hoje", sem
dizer que havia algo para hoje ([W] 2026-12-30: "número conta as tarefas abertas, e o ícone aparece se tem coisa nova").

**Limite conhecido:** a bolinha segue o que o motor marcou para hoje, não o que a pessoa já abriu; "não lida" de verdade
depende de guardar o que foi aberto, que entra com a lista de assuntos. O item Jana do menu segue só com o número.

## UC-JUNICA-98 — A frase do estado não contradiz o número de Tarefas
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** Sem nada andando, a frase ao lado do nome da Jana diz "Esperando você" quando há decisão em aberto e "Nada esperando
você" quando não há · E com tarefa andando segue "Trabalhando em N tarefas" · E em pausa segue "Em pausa".

**Regressão que defende:** a barra dizia "Sem tarefas agora" ao lado do botão "Tarefas 142" ([W] 2026-12-31).

## UC-JUNICA-100 — O chamado que espera o dono aparece na saudação e no topo
Status: 🧪 (`tests/js/jana-tela-unica-lista.test.tsx`, os `UC-JUNICA-100 …`)

**Aceite:** Para o dono da plataforma, com a lista de assuntos fechada, a saudação diz "1 chamado espera a sua decisão." (ou
quantos) com o botão que abre o canal Chamados, e a frase ao lado do nome da Jana diz "Esperando você" · E sem nenhum
esperando, as duas seguem dizendo "Nada" · E o rascunho das novidades da semana conta do mesmo jeito, com "Ver as novidades" (UC-VOZ-45) · E quem não tem o canal nem pergunta ao servidor.

**Regressão que defende:** a Jana dizia "Nada precisa de você agora" com um chamado parado à espera da aprovação; ele só
aparecia para quem abrisse a lista de conversas (ensaio de 2026-12-31).

## UC-JUNICA-86 — A Jana mostra ao dono só o que é dele, e o que fica parado com a equipe volta para ele
Status: 🧪 (`tests/js/jana-tela-unica-com-a-equipe.test.tsx`, `tests/js/jana-tela-unica.test.tsx` e `Modules/Forja/Tests/Feature/Motor/ResponsavelPorAreaTest.php` e, no navegador, `tests/Browser/Jana/TelaUnicaFuncoesBrowserTest.php`, os `UC-JUNICA-86 …`)

**Aceite:** Dado uma área passada a alguém no Jana Pro · Então a decisão dela não vai para a Jana do dono: não aparece
na conversa, em Tarefas nem na lista de assuntos, e não conta no botão Tarefas nem no número do menu, porque o servidor
não a manda · E não há lista "Com a equipe" nem "Decidir eu mesmo" · E o que essa pessoa decidiu fica na Jana dela, fora
de "Você já decidiu" · E passadas 24 horas sem resposta, a decisão volta sozinha, com a nota "Estava com X, que não
respondeu desde ontem. Voltou para você." · E se quem responde também é administrador, a área dele aparece na Jana dele ·
E tarefa do dono, de área sem ninguém ou de empresa sem o Pro fica com o dono, sem nota; a de outra empresa nunca entra.
A lista de /forja/motor segue com a empresa inteira, e o dono pode devolver a área para si em Ajustes › Quem responde.
A que ele já tinha pegado antes desta mudança segue dele. Fonte: ADR 0516 ([W] 2026-12-31: "A Jana é minha assistente.
Ou seja assistente pessoal do usuário"), que emenda a ADR 0506.

**Regressão que defende:** a Jana de uma pessoa mostrar ou contar o trabalho de outra, ou uma decisão parada com a
equipe não voltar para o dono.

## UC-JUNICA-95 — A conversa sem nome aparece pela primeira pergunta, e cada cartão diz quando chegou
Status: 🧪 (`Modules/Jana/Tests/Feature/TelaUnicaTest.php`, o `UC-JUNICA-95 …`; a hora de chegada em `Modules/Forja/Tests/Feature/Motor/MotorEnvioTest.php`, o `UC-JUNICA-96 …`)

**Aceite:** Na lista, a conversa que ficou com o título "Nova conversa" (ou sem título) aparece com a primeira pergunta
da pessoa, numa linha de até 90 letras. O título gravado não muda, e o nome que já existia fica como está. Cada conversa
diz se a pessoa já perguntou algo (`tem_pergunta`); sem pergunta, continua "Nova conversa". Só entram conversas da
própria pessoa, na empresa dela. Cada decisão leva a hora em que chegou (`chegou_em`), e não só o dia do ciclo: é a
base da lista por ordem de chegada, decisão [W] 2026-12-30 ("é por ordem de chegada os assuntos tudo igual").

**Regressão que defende:** várias linhas iguais de "Nova conversa", em que a pessoa não acha o que perguntou.

## UC-JUNICA-96 — A decisão adiada não some depois de muitas decididas
Status: 🧪 (`Modules/Forja/Tests/Feature/Motor/MotorEnvioTest.php`, o `UC-JUNICA-96 …`)

**Aceite:** As decisões deixadas para depois nos últimos 7 dias vêm com limite próprio (50), fora do limite de 20 das
aprovadas e recusadas. A última decidida continua em cima. Nada de outra empresa entra.

**Regressão que defende:** 20 decisões num dia tirarem a adiada de "Você deixou para depois", sem caminho de volta.

## UC-JUNICA-89 — A lista de assuntos: uma linha por decisão, tarefa, aviso e conversa, por ordem de chegada
Status: 🧪 (`tests/js/jana-tela-unica-lista.test.tsx` e `Modules/Jana/Tests/Feature/TelaUnicaTest.php`, os `UC-JUNICA-89 …`)

**Aceite:** A lista junta o que é da pessoa numa ordem só, a de chegada, com o último em cima, separada por dia (Hoje,
Ontem, o dia da semana, a data). Urgente não sobe, concluída não desce, e decidir, adiar ou abrir não muda o lugar. Para
conversa e assunto vale a última mensagem. Cada linha tem um estado:

| Estado | Quando |
|---|---|
| Nova | decisão ou aviso que a pessoa ainda não abriu neste navegador |
| Esperando você | decisão já aberta, ou tarefa em passo do dono |
| A Jana está trabalhando | tarefa em andamento |
| Pronta para conferir | tarefa terminada ou com relatório, até ser aberta |
| Adiada | decisão deixada para depois, ou tarefa que a pessoa parou |
| Concluída | decidida, tarefa já vista, aviso já aberto e conversas |
| Travada | envio aprovado que não saiu, ou tarefa parada por problema; fora do horário comercial não é trava |

Triângulo é urgente e relógio é "precisa de você hoje"; concluída e adiada não mostram importância. Conversa sem
pergunta não aparece, menos a de hoje. O que está com a equipe não aparece para o dono, a não ser que ele pegue. A
última mensagem de um assunto é só da própria pessoa, na empresa da sessão. Decisão [W] 2026-12-30.

**Regressão que defende:** a lista reordenar sozinha e a pessoa perder de vista o que estava lendo.

## UC-JUNICA-90 — A linha da lista diz o que é e leva ao lugar certo
Status: 🧪 (`tests/js/jana-tela-unica-lista.test.tsx`, os `UC-JUNICA-90 …`, e `tests/Browser/Jana/TelaUnicaFuncoesBrowserTest.php`)

**Aceite:** A linha tem o ícone do módulo, o título inteiro (o que não cabe some em degradê, sem reticências), a
importância e o estado, com cor e forma, e o mesmo em texto para leitor de tela. Tocar numa decisão abre a conversa do
assunto dela com ela à frente; sem assunto, na conversa de hoje. Adiada, concluída e aviso abrem Tarefas; tarefa com
arquivo abre o arquivo. A busca acha também decisão e tarefa pelo título, sem ligar para acento. As arquivadas
ficam no filtro (UC-JUNICA-91). Quem não é o dono vê só as conversas dele. Fonte: protótipo
`prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`.hs`).

**Regressão que defende:** título cortado, sem dar para saber qual cliente é, e tocar na decisão sem ela aparecer.

## UC-JUNICA-91 — Filtrar a lista por estado e por módulo
Status: 🧪 (`tests/js/jana-tela-unica-lista.test.tsx`, os `UC-JUNICA-91 …`)

**Aceite:** O funil fica dentro da busca e abre um menu com os sete estados, que serve de legenda, e os módulos presentes
na lista, cada um com a contagem. Escolhe-se um estado e um módulo, e os dois se somam. Com filtro, o botão e o campo
dizem qual é, e "Mostrar tudo" limpa. As conversas arquivadas só aparecem no filtro Arquivadas. O filtro continua ao
fechar e reabrir a lista. O módulo que deixou de existir na lista não filtra mais nada.

**Regressão que defende:** a lista filtrada parecer vazia sem dizer por quê, e as arquivadas ficarem sem caminho.

## UC-JUNICA-92 — Pedir uma conferência
Status: 🧪 (`tests/js/jana-tela-unica-lista.test.tsx`, o `UC-JUNICA-92 …`)

**Aceite:** No +, "Pedir uma conferência" abre um campo (até 80 letras) e entrega o pedido à conversa, que é por onde a
tarefa da Jana nasce (UC-JUNICA-44). Pedido vazio não vai. Só o dono pede, e só com a Jana respondendo.

## UC-JUNICA-93 — A lista fica ao lado da conversa, na largura que a pessoa quer
Status: 🧪 (`tests/js/jana-tela-unica-lista.test.tsx`, os `UC-JUNICA-93 …`, e `tests/Browser/Jana/TelaUnicaFuncoesBrowserTest.php`)

**Aceite:** No computador a lista abre ao lado da conversa, com 248 px, e continua aberta depois de escolher uma linha e
na próxima visita. A divisa arrasta de 200 a 480 px e também anda pelo teclado (setas, Home e End); duplo clique volta a
248 px, e a largura fica guardada no navegador. A lista cede antes de apertar a conversa. Com o painel aberto e sem lugar
para os três, ela passa por cima, até 320 px. No celular ela cobre a conversa, nasce fechada, e escolher uma linha
mostra a conversa. Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`.hs`, `#sp`).

**Regressão que defende:** a lista fechar a cada escolha, ou apertar a conversa até não dar para ler.

## UC-JUNICA-94 — [T0] Chamados na lista, e a lista de quem responde por uma área
Status: 🧪 (`tests/js/jana-tela-unica-lista.test.tsx`, os `UC-JUNICA-94 …`, `ResponsavelPorAreaTest` e `ConversaContratoTest`)

**Aceite:** O chamado que a pessoa abriu entra na lista quando a equipe pergunta ou responde, na hora em que falou:
"Seu chamado 83 foi respondido" (Nova até abrir, depois Concluída) ou "A equipe tem uma pergunta sobre o chamado 85"
(Esperando você, até responder). Tocar mostra na conversa o que ela escreveu e o que a equipe disse, e marca só aquele como
lido; Responder e "Ainda não resolveu" abrem a janela Reclamar ou sugerir. Recebido e em andamento não entram. O dono da
plataforma vê também os chamados que esperam a decisão dele: o resolvido é "Pronta para conferir", o que pede para começar é
Nova, e tocar abre o canal Chamados com ele em primeiro. Quem responde por uma área vê, além do que espera, o que ela mesma
decidiu ou adiou nos últimos 7 dias, só para ler: trazer de volta é do dono. Cada um recebe só o seu, na empresa da sessão.
Fonte: protótipo `prototipo-ui/cowork/Wagner/jana-unica-page.jsx` (`chamados()`).

**Regressão que defende:** abrir um chamado apagar o aviso dos outros, e quem responde ver decisão do dono, de outra área
ou de outra empresa.

## UC-JUNICA-88 — Configuração da Jana fica em Ajustes, não na faixa do alto
Status: 🧪 (`tests/js/jana-tela-unica-conectar-claude.test.tsx`, `UC-JUNICA-88 …`; a faixa em `UC-SHELL-38`)

**Aceite:** Em Ajustes, "Metas", "O que a Jana lembra", "Conectar meu Claude" e o Plano (com o Jana Pro) · E "Conectar meu
Claude" só aparece para quem abre aquela tela · E com o menu por ramo ligado, Memória, Metas, Conectar meu Claude, Jana Pro e
Decisões não são abas nem estão em "Mais" · E cada tela segue abrindo pelo endereço e pela busca.
Decisão [W] 2026-12-30: "isso não deve ser abas, isso é configuração"; "decisões é tarefas".

**Regressão que defende:** a faixa voltar a misturar configuração com o trabalho do dia, ou uma tela ficar sem porta ao sair dela.

## Limite de IA da empresa

Fonte única: `App\Contracts\Ia\LimiteDeIa` (implementação `LimiteDeIaDaJana`). Pedido [W] 2026-12-24: "Limite da ia deve ir
junto no rodapé do sidebar". O valor é o da franquia do Jana Pro (decisão [W] 2026-12-15). Testes: `LimiteDeIaTest`.

## UC-IALIM-01 — [T0] Uma conta só, por empresa e por mês
Status: 🧪 (`LimiteDeIaTest`, `UC-IALIM-01 …`)

**Aceite:** O uso é a soma das respostas da Jana nas conversas da empresa com os usos das outras funções com IA, desde o
dia 1º. Fala da pessoa, mês passado e outra empresa ficam fora. É a mesma conta do rodapé (UC-SB-24) e de Ajustes › Plano.

## UC-IALIM-02 — [T0] No limite, a função com IA não chama a IA e diz por quê
Status: 🧪 (`LimiteDeIaTest`, `UC-IALIM-02 …`)

**Aceite:** Dado a empresa no limite · Quando usa uma função com IA · Então a IA não é chamada e a tela diz "A sua empresa
chegou no limite de IA deste mês. A IA volta em 01/02; o resto do sistema funciona normalmente." A empresa vizinha segue. Na
virada do mês volta. Chamada que falha não gasta o limite.

## UC-IALIM-03 — Sem o Jana Pro, 100 respostas de IA por mês
Status: 🧪 (`LimiteDeIaTest`, `UC-IALIM-03 …`)

**Aceite:** Empresa sem o Jana Pro usa a IA até 100 respostas no mês (`copiloto.limite_ia.respostas_sem_pro`, decisão de [W] em
2026-12-24), roda a 100ª e para na seguinte. Se o valor for apagado, função nova com IA não roda e a tela diz que a empresa não
tem limite definido; a conversa da Jana segue como antes.

## UC-IALIM-04 — No limite, a conversa da Jana avisa e trava o campo
Status: 🧪 (`LimiteDeIaTest`, `UC-IALIM-04 …`)

**Aceite:** A tela única mostra "Limite de IA do mês atingido" e o campo fica travado; o painel e o app recebem a mesma
mensagem; o turno não é gravado. Vale a partir de `copiloto.limite_ia.para_conversa_desde` (01/01/2027), para ninguém ser pego
no meio de dezembro.

## UC-IALIM-05 — Toda chamada grava o gasto da empresa
Status: 🧪 (`LimiteDeIaTest`, `UC-IALIM-05 …`)

**Aceite:** Cada chamada de agente com empresa grava modelo, tokens e custo em `ai_usage_log`, sem contar uso. Com a conversa
parada, a chamada nem sai. Rotina da plataforma, sem empresa, passa.

## UC-IALIM-06 — O teto de gasto para a IA mesmo com resposta sobrando
Status: 🧪 (`LimiteDeIaTest`, `UC-IALIM-06 …`)

**Aceite:** Com `copiloto.limite_ia.gasto_maximo_brl` definido, a empresa que chega nele para. O cliente vê o anel cheio, não o
valor em reais. Sem o teto, só as respostas contam. O teto foi escolhido por [W] em 2026-12-24 e vale com ou sem o Pro.

**Regressão que defende:** função nova chamando IA paga sem limite, ou uma empresa gastando o limite da outra.

## UC-IALIM-09 — O agente que não diz a empresa conta o gasto para quem o usou
Status: 🧪 (`LimiteDeIaTest`, `UC-IALIM-09 …`)

**Aceite:** Toda IA chamada por `LimiteDeIa::usar()` soma o gasto da empresa que usou, mesmo quando o agente não guarda a empresa. O
teto em reais passa a valer também para as leituras da gráfica e da comunicação visual. Continua contando um uso só.

**Regressão que defende:** as leituras gravavam o uso sem o custo, e o teto de [W] nunca parava por elas.

## UC-IALIM-10 — [T0] A Jana nunca responde em branco, e resposta que falhou não gasta o limite
Status: 🧪 (`RespostaEmBrancoTest`, `UC-IALIM-10 …`)

**Aceite:** Dado que a IA aceita a pergunta e falha no meio, ou termina sem escrever nada · Quando a resposta acaba · Então a
conversa mostra "Não consigo responder agora: a IA que eu uso não está respondendo. Tente de novo daqui a pouco.", no lugar do
espaço vazio, na tela, no painel e no aplicativo · E o que já tinha chegado fica, com o aviso embaixo · E essa resposta não conta
no limite do mês, nem as que já estavam gravadas em branco ou só com aviso · E nada é apagado da conversa. Se a ferramenta já
montou um cartão ou um gráfico, ele é a resposta, e a Jana não manda tentar de novo. O gasto em reais segue contando.

**Regressão que defende:** três respostas vazias seguidas, sem aviso, e as três gastando o limite da empresa (visto em 2026-12-28).

## UC-IALIM-11 — [T0] O estado da resposta é gravado com ela
Status: 🧪 (`RespostaEmBrancoTest`, `UC-IALIM-11 …`)

**Aceite:** Dado uma resposta da Jana · Quando ela é gravada · Então fica anotado se respondeu ou falhou, por quem respondeu e não
pelo que o texto diz · E o uso do mês conta por essa anotação · E resposta que é só cartão ou gráfico conta como resposta · E as
gravadas antes da anotação seguem lidas como no UC-IALIM-10.

**Regressão que defende:** o texto de uma resposta decidir se ela conta.

## UC-IALIM-12 — [T0] Duas chamadas na última unidade: uma passa
Status: 🧪 (`LimiteDeIaTest`, `UC-IALIM-12 …`)

**Aceite:** Dado que falta uma resposta para o limite do mês · Quando duas chamadas chegam juntas · Então a primeira guarda a vaga
antes de chamar a IA e a segunda recebe o aviso do limite · E se a IA falhar a vaga volta · E a vaga de um processo derrubado
expira em 10 minutos · E a empresa vizinha não é afetada. Vale para as funções novas, a conversa na tela e o aplicativo.

**Regressão que defende:** o uso era contado só depois da resposta, e duas abas passavam juntas do limite.

## UC-JMETA-01 — [T0] A consulta de uma meta filtra pela empresa
Status: 🧪 (`ConsultaDaMetaFiltraEmpresaTest`, `SugestaoDonoTest`, `UC-JMETA-01 …`)

**Aceite:** A sugestão da conversa escolhe uma consulta do catálogo pelo nome; SQL que venha nela é ignorado · E consulta gravada
em que algum SELECT não filtra por `business_id = :business_id` é recusada na apuração, mesmo citando o bind.

**Regressão que defende:** bastava o texto `:business_id` aparecer, em qualquer lugar, para a consulta ser aceita.

## UC-JMETA-02 — Escolher ou rejeitar uma sugestão vale uma vez
Status: 🧪 (`SugestaoDonoTest`, `UC-JMETA-02 …`)

**Aceite:** Dois cliques em escolher abrem a mesma meta e criam uma só · E sugestão rejeitada não vira meta depois, nem a
escolhida pode ser rejeitada · E meta, período e fonte são gravados juntos ou nenhum é.

## UC-JMETA-03 — Rejeitar a sugestão tira a proposta da tela
Status: 🧪 (`SugestaoDonoTest`, `UC-JMETA-03 …`)

**Aceite:** Quem rejeita uma proposta pela conversa continua na mesma conversa, com a lista de propostas lida de novo, sem a
rejeitada · E pedir de novo não muda a hora da decisão · E quem chama a rota fora da tela segue recebendo `ok: true`.

**Regressão que defende:** a resposta em JSON abria a janela de erro do sistema, e a proposta continuava na tela como pendente.

## UC-JUNICA-97 — [T0] Vários títulos da decisão num botão só, com a lista ao lado
Status: 🧪 (`tests/js/jana-tela-unica-titulos.test.tsx`, os `UC-JUNICA-97 …`)

**Aceite:** Com um título, o botão abre o título (UC-JUNICA-16). Com dois ou mais de mesmo nome, há um botão só,
"Ver os N títulos", que abre ao lado uma aba com uma linha por título: número, "Vencimento" ou "Venceu em" com a data,
a parcela quando há, e o valor. Tocar numa linha abre aquele título na aba dele; a lista continua na dela. Cada linha é
lida pela porta da ficha (`/ia/unica/ficha/titulo/{id}`), que confere empresa e permissão: o que a pessoa não pode ver
não mostra número, data nem valor, e a lista só diz quantos não aparecem, com a resposta única das fichas. Lê dez por
vez. O que falhou avisa e deixa tentar de novo. A aba volta com as outras (UC-JUNICA-67) guardando os ids, nunca valor,
e fica fora da conferência de rascunho ao sair. Cliente, venda, produto e título que já vem com número (na resposta da
conversa) seguem com o botão deles. Vale na conversa e em Tarefas. Fonte: pedido do [W] em 2026-12-30.

**Regressão que defende:** a cobrança com sete parcelas iguais mostrar quatro botões "Título de R$ …" idênticos e
"Mais 3", sem dizer qual é qual; ou a lista mostrar título a quem não pode vê-lo.

## UC-JUNICA-101 — A decisão é um cartão: quem, quanto, a mensagem e a resposta
Status: 🧪 (`tests/js/jana-tela-unica-cartao.test.tsx`)

**Aceite:** A decisão fica dentro de uma caixa só, nesta ordem: o título à esquerda e o valor "em jogo" à direita (no
estreito, embaixo), os dias de atraso abaixo do título, para quem vai e a mensagem inteira como vai sair, os
botões com os registros ligados à direita, em tom de apoio, e "Ver detalhes". O cliente que já está no título vira "Ver
o cliente", sem repetir o nome. O valor em jogo aparece uma vez. "Depois desta, faltam N" é da fila e fica fora
da caixa. Um dia é "1 dia de atraso"; sem atraso, a linha não existe; recado não mostra valor nem atraso. Uma linha separa a resposta do que se decide. Nome gravado em caixa alta
aparece legível no título e no destinatário; o texto da mensagem não muda. Vale para o
dono e para quem responde por uma área. Fonte: pedido do [W] em 2026-12-31 ("melhorar o design dos cards").

**Regressão que defende:** os botões de consulta disputarem com Sim, Editar e Depois, ou o valor se perder no meio da
linha de apoio.

## UC-JUNICA-102 — O valor aparece uma vez só em cada tarefa
Status: 🧪 (`tests/js/jana-tela-unica-titulo-sem-valor.test.ts`)

**Aceite:** Quando a linha ou o cartão já mostra o valor ao lado, o título não repete o mesmo valor ("furo previsto a
partir de 20/12", "parado há 9 dias"). Fica no título o valor diferente do que está ao lado e o que a frase precisa
para fazer sentido ("R$ 300,00 de prejuízo em 3 vendas"). Onde não há valor ao lado, o título guarda o seu. "R$ 0,00"
não aparece. Os avisos por WhatsApp e pelo aplicativo não mudam. Fonte: pedido do [W] em 2027-01-02.

**Regressão que defende:** o mesmo valor escrito duas vezes na linha, ou uma frase quebrada por falta do número.

## Casos que vieram do Painel (2026-12-31)

O Painel (`/ia?classico=1`) saiu. Estes casos medem as metas ao lado da conversa, que continuam vivos, e guardam o número que tinham lá.

## UC-JUNICA-99 — O endereço do Painel antigo leva à tela única
Status: 🧪 (`MetasEAcoesDaJanaTest`)

**Aceite:** `/ia`, com ou sem `?classico=1`, redireciona para `/ia/unica`, que abre. Sem `jana.access` a resposta é 403 antes de redirecionar. Sem empresa na sessão, `/ia/unica` responde 404: as duas rotas apontando uma para a outra fariam um laço. Os números do Painel estão na Visão geral (`/home`), e "Números do negócio", em Metas, abre ela. Fonte: decisão do [W], "1 painel deve se juntar junto com visão geral ou morrer".

## UC-JPAIN-04 — O farol é do servidor, e "sem base para julgar" é cinza
Status: 🧪 (`FarolServerSideTest`)

**Aceite:** `ApuracaoService::farol()` decide a cor e a tela só lê o campo. Sem período, sem apuração, período que não começou ou de duração zero dão `cinza`, nunca vermelho.

## UC-JPAIN-06 — Meta sem apuração não vira zero
Status: 🧪 (`MetasEAcoesDaJanaTest`)

**Aceite:** O cartão mostra "Aguardando apuração…" e nenhum número no lugar.

## UC-JPAIN-07 — Série curta declara ausência em vez de desenhar zero
Status: 🧪 (`MetasEAcoesDaJanaTest`)

**Aceite:** Sem série, o cartão mostra "Sem histórico" e não desenha linha no zero.

## UC-JPAIN-11 — A meta abre ali mesmo, e a gaveta não projeta o futuro
Status: 🧪 (`MetasEAcoesDaJanaTest`)

**Aceite:** Tocar no cartão abre a gaveta da meta sem sair da conversa. "Situação" tem três números, todos do servidor (realizado, alvo e % do alvo), e a origem citada é `ApuracaoService::farol`.

## UC-JPAIN-21 — O cartão lê "<valor> de <alvo>" e "<pct>% do alvo"
Status: 🧪 (`janaMetaCardRodape.spec.tsx`)

**Aceite:** Com apuração, o valor vem seguido do alvo e o rodapé diz a porcentagem do alvo. Sem apuração, só "alvo <X>", nunca "0% do alvo". A projeção aparece à direita só quando o servidor manda.

## UC-JPAIN-22 — As metas chegam com origem, escopo, fonte e farol
Status: 🧪 (`MetasEAcoesDaJanaTest`)

**Aceite:** A parte `metas` de `/ia/unica`, que chega depois, traz `origem`, `business_id`, `fonte` (driver, cadência e configuração) e `farol` de cada meta da empresa da sessão.

## UC-JPAIN-23 — A gaveta mostra Identificação, Apurações gravadas e Fonte do número
Status: 🧪 (`MetasEAcoesDaJanaTest`)

**Aceite:** As três seções existem, a fonte é só leitura, e sem apuração o texto é "Nenhuma apuração ainda — a meta entra no farol depois do primeiro job.".

## UC-JPAIN-32 — A grade e o cartão de meta replicam a âncora
Status: 🧪 (`janaGradeMetasReplica.spec.tsx`)

**Aceite:** Grade por largura mínima (`Grid fit="sm" gap={2}`), cartão compacto e valor em mono 20/700, como `.jm-metas-grid` e `.jm-meta` em `prototipo-ui/cowork/Wagner/jana-merge.css`.

## UC-JPAIN-35 — A meta criada pela gaveta nasce com alvo, e não com meio alvo
Status: 🧪 (`MetaNasceComAlvoTest`)

**Aceite:** Com alvo e janela, nascem a meta e o período, na mesma empresa. Alvo sem janela, janela sem alvo ou fim antes do início são recusados e nada é criado. A gaveta trava o botão sem alvo.

## UC-JPAIN-36 — Link antigo de meta leva às Metas, e meta de outra empresa continua 404
Status: 🧪 (`MetasControllerBaselineTest`)

**Aceite:** Ver, editar e criar levam a `/ia/unica?lado=metas`; a fonte leva a `/ia`. A conferência da empresa vem antes do redirecionamento.

## UC-JPAIN-37 — A gaveta mostra as 12 apurações mais recentes, em ordem crescente
Status: 🧪 (`MetasControllerBaselineTest`)

**Aceite:** Com mais de 12 apurações, entram as 12 últimas, da mais antiga para a mais nova.
