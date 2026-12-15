---
id: resources-js-pages-jana-telaunica-casos
casos: Jana numa tela só · decisão na conversa · Tarefas e Ajustes ao lado · /ia/unica
irmaos: TelaUnica.charter.md (lei) · memory/requisitos/Jana/RUNBOOK-tela-unica.md (plano)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-15"
---

# Casos de uso — /ia/unica (a Jana numa tela só)

> **Status:** ✅ passa (provado por teste) · 🧪 em teste · ⬜ não verificado · ❌ quebrou.

> Derivados do `RUNBOOK-tela-unica.md` (§2, §4 etapa 2, §5) e do protótipo `jana-tela-unica.html`.

## UC-JUNICA-01 — A chave da empresa decide por onde a Jana abre
Status: 🧪 (`TelaUnicaTest`)

**Aceite:** Com `useV2JanaTelaUnica` desligada (padrão), `/ia/unica` volta ao Painel. Ligada, `/ia` leva à
tela única, e `/ia?classico=1` abre o Painel antigo.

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

**Aceite:** A tela começa só com a conversa, e o botão Tarefas diz quantas decisões esperam. Metas não tem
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
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx`)

**Aceite:** "Com você" traz decisões, valores para confirmar e o que só a pessoa pode fazer, com o que é de hoje
primeiro. "Com a Jana" traz o que ela está fazendo, com as etapas. Terminadas, decididas, lembretes e resultados
ficam recolhidos. Tarefa que só espera cartões não conta duas vezes. "Aprovar várias" abre a lista completa.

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
link para a tela do Financeiro. A conversa continua no lugar; "Voltar" traz o painel que estava aberto. Só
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

**Aceite:** No histórico, a busca acha a conversa pelo título, na hora, e pelo que a pessoa ou a Jana escreveram, a
partir de duas letras, mostrando o trecho em volta da palavra. Só acha conversas da própria pessoa na própria
empresa; a colega da mesma empresa não acha as dela. Mensagem de sistema não conta. Sem resposta do servidor, fica a
busca pelo título.

## UC-JUNICA-22 — [T0] A agenda de hoje do dono aparece em Tarefas
Status: 🧪 (`tests/js/jana-tela-unica.test.tsx` e `AgendaNaTelaUnicaTest`)

**Aceite:** Com a agenda do Google ou do Outlook conectada pelo dono em /forja/motor, Tarefas mostra "Agenda e
rotinas" com os compromissos de hoje (hora, título, até quando, "O dia todo") antes das rotinas. Compromisso que cruza
com outro aparece marcado, e a seção já abre. Sem agenda conectada, a seção segue "Lembretes e rotinas" e não aparece
agenda nenhuma. Só leitura: mudar compromisso é na própria agenda. Quem não é dono não recebe a agenda.

## UC-JUNICA-25 — A faixa avisa quando a IA não está respondendo
Status: 🧪 (`TelaUnicaTest` e `tests/js/jana-tela-unica.test.tsx`)

**Aceite:** Enquanto o monitor da IA (`MonitorDaIa`) diz que ela está fora, a tela mostra logo abaixo da barra uma
faixa de aviso: "A Jana não consegue responder agora", desde quando (hoje, ontem ou a data, com a hora) e o motivo em
palavras simples (falta de crédito, chave recusada ou fora do ar). Aparece para todos que usam a tela, dono ou não:
é o estado da conta da IA e não leva dado da empresa. Com a IA respondendo, a prop vem `null` e não há faixa. A faixa
some sozinha na próxima abertura da tela depois que a IA volta; a tela não recarrega sozinha para isso.

**Regressão que defende:** 10/12 a 14/12/2026, a IA ficou sem crédito e a conversa só falhava, sem ninguém na tela
saber por quê.

## UC-JUNICA-23 — [T0] Orçamento pela conversa só grava depois do sim
Status: 🧪 (`OrcamentoPelaConversaTest`)

**Aceite:** Com a chave `useJanaOrcamentoPelaConversa`, o dono pede no chat ("orçamento pro João Silva: 2 banners
de lona 3x1,5m com ilhós", "quanto fica 10m² de adesivo vinil pra Gráfica Alfa?") e a Jana mostra um cartão com
cliente, itens, medidas, m² e valor. O valor sai do `OrcamentoCalculator` da Comunicação visual, nunca da IA. Nada
é gravado até o Sim; o Sim grava o orçamento em rascunho com o mesmo valor do cartão. Depois e Não não gravam. Se o
preço do cadastro mudou entre o cartão e o Sim, o sim é recusado e nada é gravado. Cliente com homônimo, material não
achado ou item sem medida vira pergunta, sem cartão. Chave desligada, quem não é dono ou pacote da Comunicação visual
inativo: sem cartão. Nada é enviado ao cliente.

**Regressão que defende:** a IA inventar preço, gravar sem o sim, gravar valor diferente do mostrado, usar cliente,
material ou preço de outra empresa, ou uma mensagem sair para o cliente.

## UC-JUNICA-24 — [T0] O registro de que a Jana fala abre ao lado
Status: 🧪 (`RegistrosCitadosTest`, `MotorGerenteTarefasTest`, `tests/js/jana-tela-unica.test.tsx` e `tests/js/jana-chat-registros-da-resposta.test.tsx`)

**Aceite:** Com a chave `useJanaTelasAoLadoNaConversa`, quando as ferramentas do turno devolvem registros (cliente,
produto, OS, orçamento, título), a resposta mostra "Abrir ao lado" com até 8 botões, com o título da ficha. Clicar
abre a ficha ao lado sem tirar a conversa. Os registros vêm só do resultado das ferramentas, nunca do texto da IA, e
cada um é conferido pela mesma porta da ficha: tipo desconhecido, id inexistente, outra empresa ou sem permissão
ficam de fora, sem dizer por quê. Chave desligada: nenhum botão, e o fim da resposta não leva `ligadas`. Até três
registros abertos em abas: abrir de novo leva à aba existente, a quarta fecha a mais antiga, o X fecha a aba à vista e
mostra a vizinha, e a barra só aparece com duas ou mais.

Quem cita é a ferramenta: a resposta do motor traz o cliente e os maiores títulos da lista de vencidos, e de cada
cartão citado os registros que ele usou (OS, título, venda, cliente, produto), os mesmos do cartão na tela
(`MotorGerenteTarefasTest`).

**Regressão que defende:** um botão vindo de número inventado pela IA, ou de registro de outra empresa.

## UC-JUNICA-26 — [T0] O orçamento da gráfica abre ao lado
Status: 🧪 (`OrcamentoGraficaAoLadoTest` e `tests/js/jana-tela-unica.test.tsx`)

**Aceite:** O orçamento da Comunicação visual abre ao lado com cliente, itens, m², valor, data, validade e situação,
e o link `/comunicacao-visual?orcamento={id}`. Abre para quem vê ou cria orçamento (ou superadmin), com o pacote ativo.
Outra empresa, apagado, só permissão de OS, sem permissão ou sem pacote: a mesma resposta.

**Regressão que defende:** orçamento ou cliente vazando entre empresas, ou permissão mais frouxa que a da tela do orçamento.

---

> **UC-JUNICA-27 a 37: telas ao lado de verdade** (decisão de [W] em 2026-12-15, papéis no `RUNBOOK-tela-unica.md` §7).
> A pessoa pede, a Jana encontra e abre a **mesma tela do sistema** ao lado; a pessoa ou a Jana modificam ali. A Jana
> preenche o formulário e espera a pessoa **Salvar**, como o Claude Code mostra a mudança e espera o aceite. Ainda
> não construídos: ⬜ até cada etapa do §8 entrar com o teste.

## UC-JUNICA-27 — [T0] Pedir no chat abre a tela do registro ao lado
Status: ⬜

**Aceite:** A pessoa pede ("abre o orçamento do João", "mostra a OS 123") e a Jana encontra o registro pela busca do
módulo dono e abre a tela dele ao lado da conversa, no modo lateral, sem o menu do sistema. Mais de um registro
possível: a Jana pergunta qual, com a lista curta. Registro que a pessoa não pode ver, de outra empresa ou inexistente:
"não encontrei", sem dizer qual motivo. Abrir não muda nada.

**Regressão que defende:** abrir registro de outra empresa, ou a Jana "adivinhar" um registro quando havia dúvida.

## UC-JUNICA-28 — A tela ao lado é a mesma tela do sistema
Status: ⬜

**Aceite:** A lateral mostra a tela real do módulo (a mesma rota, o mesmo controlador, as mesmas funções), cabendo
em cerca de 45% de uma tela de 1280px. Não existe uma segunda tela nem um resumo com outras regras. O que não cabe
ao lado (relatório largo, impressão) tem "Abrir a tela inteira". O teste que a tela já tem roda também no modo lateral.

**Regressão que defende:** duas telas para o mesmo registro, com funções e regras que se separam com o tempo.

## UC-JUNICA-29 — [T0] A pessoa edita ao lado e a conversa sabe o que mudou
Status: ⬜

**Aceite:** A pessoa muda um campo na tela ao lado e salva. A gravação é a da tela (mesma validação, mesma
permissão, mesma auditoria). Depois de salvar, a tela recarrega e a conversa recebe uma linha curta do que mudou
("Prazo da OS 123: 18/12 → 20/12"), que a Jana usa na próxima resposta.

**Regressão que defende:** a conversa falar do registro com o dado de antes de a pessoa salvar.

## UC-JUNICA-30 — [T0] A Jana preenche o formulário e espera a pessoa salvar
Status: ⬜

**Aceite:** A pessoa pede uma mudança ("muda o prazo da OS 123 para sexta", "põe 10% de desconto no orçamento do
João"). A Jana abre a tela ao lado com o formulário já preenchido, cada campo alterado marcado com o valor de antes e
o novo, e uma linha dizendo o que ela mudou. **Nada é gravado** até a pessoa tocar em **Salvar**. **Descartar** volta
tudo ao que estava. A pessoa pode ajustar o rascunho à mão antes de salvar. Trocar de conversa ou fechar a aba com
rascunho aberto pergunta antes.

**Regressão que defende:** a IA gravar sozinha, ou a pessoa salvar sem ver o que a IA mudou.

## UC-JUNICA-31 — [T0] A Jana só preenche o que a pessoa pode mudar
Status: ⬜

**Aceite:** O rascunho passa pela mesma regra da tela para a pessoa da sessão: campo que ela não pode editar não é
preenchido, e a Jana diz que esse ela não pode mudar. Registro de outra empresa nunca abre. A permissão é conferida
no servidor ao preencher e de novo ao salvar.

**Regressão que defende:** a IA servir de atalho para mudar o que a pessoa não pode.

## UC-JUNICA-32 — [T0] Valor e estoque: o módulo calcula, a IA não
Status: ⬜

**Aceite:** Em mudança que mexe em valor ou estoque, a Jana preenche só as entradas (item, quantidade, medida,
desconto); total, preço, imposto e saldo são calculados pelo módulo antes de aparecer na tela, com o antes → depois.
Salvar grava exatamente o que foi mostrado. Se o cadastro mudou entre mostrar e salvar, a tela avisa, recalcula e
pede para salvar de novo. Envio a cliente nunca sai do salvar sem dizer isso no botão.

**Regressão que defende:** valor inventado pela IA, ou gravado diferente do que a pessoa viu (regra mestre de valor e estoque).

## UC-JUNICA-33 — Outro mudou o registro enquanto o rascunho esperava
Status: ⬜

**Aceite:** Se outra pessoa salvou o mesmo registro depois que a Jana preencheu, Salvar não sobrescreve: a tela mostra
o que mudou e pede para refazer o rascunho sobre o registro novo.

**Regressão que defende:** apagar sem aviso a mudança de um colega.

## UC-JUNICA-34 — Desfazer depois de salvar, onde o módulo permite
Status: ⬜

**Aceite:** Logo depois de salvar, a conversa oferece "Desfazer" quando o módulo sabe voltar (como a mensagem hoje,
5 min). Onde não há volta (nota emitida, mensagem enviada), o botão Salvar diz isso antes.

**Regressão que defende:** a pessoa achar que pode voltar atrás em algo que não tem volta.

## UC-JUNICA-35 — O cartão fica para o que não tem tela
Status: ⬜

**Aceite:** Cobrança, recado, ação em lote e trabalho em segundo plano continuam no cartão de decisão (UC-JUNICA-11 e
15). Mudança num registro que tem tela ao lado é sempre o formulário (UC-JUNICA-30). O orçamento pela conversa
(UC-JUNICA-23) passa a abrir a calculadora da Comunicação visual preenchida quando ela couber ao lado.

**Regressão que defende:** dois jeitos de confirmar a mesma mudança.

## UC-JUNICA-36 — Telas abertas em abas, guardadas por conversa
Status: ⬜

**Aceite:** Até três telas abertas, em abas (UC-JUNICA-24). Cada conversa guarda as dela: trocar de conversa mostra as
abas daquela e a que estava ativa; aba com rascunho não salvo fica marcada.

**Regressão que defende:** perder o rascunho ou a tela aberta ao trocar de conversa.

## UC-JUNICA-37 — No celular a tela cobre a conversa
Status: ⬜

**Aceite:** Estreito, a tela ao lado abre por cima da conversa, que continua viva por baixo; "Voltar à conversa" não
perde o rascunho.

**Regressão que defende:** a tela espremida ao lado da conversa num celular.
