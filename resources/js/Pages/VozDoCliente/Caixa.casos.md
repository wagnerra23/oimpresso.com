---
id: resources-js-pages-vozdocliente-caixa-casos
casos: Chamados · /voz-do-cliente
irmaos: Caixa.charter.md (lei) · Caixa.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o relato carrega texto livre, autor e tela de origem — vazar de tenant ou abrir a quem não tria expõe pessoa identificada.
owner: wagner
last_run: "2026-12-31"
revalidacao_2026_12_22: "2026-12-22 (Chamados em três abas, ADR 0509): vitest e Pest verdes em banco MySQL de teste; veredito do CI pendente"
---

# Casos de Uso & Aceite — Chamados (Voz do Cliente · Caixa)

> Thread `modulos-faltantes/playbook/03`. Derivados do contrato do SPEC (US-INFRA-002, R-VOZ-001/005), do comportamento
> da Blade `caixa.blade.php` + `SinalController::index`, do caso proposto pelo [CC]
> (`cowork-inbox/modulos-faltantes/voz-do-cliente.casos.md`, UC-VOZ-01…12) e da decisão `PERM-VOZ` — não do `.tsx`.
> Teste: [`tests/Feature/VozDoCliente/CaixaContratoTest.php`](../../../../tests/Feature/VozDoCliente/CaixaContratoTest.php),
> `ConversaContratoTest.php` e `ReclamarContratoTest.php`, lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

---

## UC-VOZ-01 · Abrir a tela
- **Persona:** quem prioriza o produto.
- **Aceite:** Dado `vozdocliente.triar` · Quando faço
  `GET /voz-do-cliente` como o browser faz (`X-Inertia` **e** `X-Requested-With`) · Então renderiza Inertia
  **`VozDoCliente/Caixa`** na Entrada, com a `contagem` de cada aba e `sinais` adiado.
- **Status: 🧪**

## UC-VOZ-02 · A Blade saiu (F5 2026-10-27)
- **Aceite:** Dado o cutover · Quando abro a caixa, inclusive com `?legacy=1` · Então a resposta é a Page
  `VozDoCliente/Caixa`, e a view `vozdocliente::caixa` não existe mais.
- **Histórico:** até 2026-10-27 este caso dizia "flag desligada ou `?legacy=1` mantém a Blade".
- **Status: 🧪**

## UC-VOZ-03 · Três abas: Entrada, Em andamento e Concluídos
- **Aceite:** Dado chamados nas três situações · Quando abro cada aba · Então a lista traz só os daquela situação ·
  Situação desconhecida no endereço abre a Entrada.
- **Histórico:** até 2026-12-22 a tela abria em "Todos", com filtro por situação.
- **Status: 🧪**

## UC-VOZ-04 · Ordem da fila
- **Aceite:** Quando a Entrada abre · Então quem não consegue trabalhar vem primeiro, e depois quem espera há mais tempo. Nas outras abas, o mais novo primeiro.
- **Histórico:** até 2026-12-31 a Entrada vinha do mais novo ao mais velho, e o antigo podia ficar sem resposta.
- **Status: 🧪**

## UC-VOZ-07 · Relato anônimo
- **Aceite:** Dado um sinal sem `autor_nome` · Quando a lista carrega · Então o item vem com `autor` nulo (a tela mostra
  "—", nunca célula vazia).
- **Status: 🧪**

## UC-VOZ-12 · Papel sem acesso · `[T0]`
- **Aceite:** Dado um usuário do negócio sem `vozdocliente.triar` · Quando abre a caixa · Então 403; nenhum texto de relato na resposta.
- **Status: 🧪**

## UC-VOZ-13 · Só os relatos do meu negócio · `[T0]`
- **Aceite:** Dado um usuário com `vozdocliente.triar` que **não** é superadmin, um relato do meu negócio e um de outro
  negócio · Quando a caixa abre · Então `contagem` e `sinais` só contam e trazem o meu; o texto alheio não aparece na
  resposta, e `todas_empresas` é falso.
- **Histórico:** até 2026-12-11 valia também para o superadmin; a UC-VOZ-15 abriu a exceção.
- **Status: 🧪**

## UC-VOZ-14 · A caixa mostra a tela e o tipo do relato
- **Aceite:** Dado um relato enviado pelo botão "Reclamar ou sugerir" do shell (UC-SHELL-06 em
  `resources/js/Layouts/AppShellV2.casos.md`) · Quando a lista carrega · Então o item traz `tela` (o
  `data-screen-label`) e `tipo` além de `onde` · O chamado aberto mostra a tela acima da URL, e sugestão/elogio
  ganham selo na fila. Relatos antigos chegam com os dois nulos.
- **Teste:** `tests/Feature/VozDoCliente/ReclamarContratoTest.php` — `UC-VOZ-14`.
- **Status: 🧪**

## UC-VOZ-15 · Superadmin vê a caixa de todas as empresas
- **Persona:** Wagner (superadmin), priorizando o produto.
- **Aceite:** Dado um superadmin logado no meu negócio, um relato do meu negócio e um de outro negócio · Quando a caixa
  abre · Então `todas_empresas` é verdadeiro, `contagem` conta os dois, e `sinais` traz os dois, cada um com `empresa`
  (o nome do negócio do relato) · A fila e o chamado aberto mostram a empresa.
- **Fonte:** decisão [W] 2026-12-11, "juntar empresas".
- **Status: 🧪**

## UC-VOZ-18 · Chamados tem item próprio no menu, com o número dos que esperam triagem
- **Persona:** Wagner (superadmin), lendo o que chegou pelo botão "Reclamar ou sugerir".
- **Aceite:** Dado um superadmin · Quando abre o grupo PLATAFORMA · Então vê "Chamados" abaixo de Clientes, que leva a
  `/voz-do-cliente`, com o total pendente de todas as empresas ao lado, sem submenu · O item não se repete em SISTEMA. Quem só tem
  `vozdocliente.triar` vê "Chamados" em SISTEMA, e o número conta só a empresa dele. Com zero, não há número. A tela se
  chama "Chamados" nos dois casos.
- **Teste:** `tests/js/voz-chamados-titulo.test.tsx` (tela), `tests/Feature/VozDoCliente/CaixaContratoTest.php` (número)
  e `UC-VOZ-18` em `CaixaContratoTest.php` (menu e contagem por empresa).
- **Fonte:** pedido [W] 2026-12-22, "Voz do cliente é Chamados" · "Pode trocar". Nome: ADR 0495.
- **Status: 🧪**

## UC-VOZ-19 · O topo diz o que está esperando
- **Aceite:** Dado pendentes de idades diferentes · Quando a tela abre · Então o subtítulo diz há quanto tempo o mais
  antigo espera, e cada aba mostra o seu número · Sem pendente e com chamado em andamento, diz que tudo já foi aceito.
- **Teste:** `UC-VOZ-19` em `CaixaContratoTest.php` e em `tests/js/voz-caixa-fila.test.tsx`.
- **Status: 🧪**

## UC-VOZ-20 · Ler o chamado inteiro sem perder a fila
- **Aceite:** Dada a fila · Quando a tela abre · Então o primeiro chamado já está aberto ao lado · Quando clico em outro ·
  Então ele abre no lugar, e a fila continua · "Abrir esta tela" só é link para caminho deste site.
- **Teste:** `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** pedido [W] 2026-12-22, redesenho da tela de Chamados.
- **Status: 🧪**

## UC-VOZ-17 · Outro módulo abre chamado pelo contrato, na empresa certa
- **Persona:** o WhatsApp ou o formulário por link abrindo chamado de um cliente (ADR 0495).
- **Aceite:** Dado o contrato `AbrirChamado` chamado com a empresa do cliente, mesmo numa sessão de outra empresa ·
  Então o chamado é gravado na empresa recebida, com o canal, o texto literal e situação pendente · O mesmo texto na
  mesma empresa devolve o mesmo chamado; em outra empresa é outro · A caixa da empresa da sessão não o mostra ·
  Canal, tipo ou empresa inválidos são recusados.
- **Teste:** `tests/Feature/VozDoCliente/ReclamarContratoTest.php` — `UC-VOZ-17`.
- **Fonte:** ADR 0495 (decisão [W] 2026-12-11, "não misture os módulos"), US-VOZDOCLIENTE-004.
- **Status: 🧪**

## UC-VOZ-21 · Aceitar põe o chamado para andar com o mesmo número
- **Persona:** Wagner (superadmin) ou quem tria os chamados da empresa.
- **Aceite:** Dado um chamado pendente · Quando aceito com um título · Então nasce a tarefa `CHAM-<número do chamado>`:
  liberada quando aceita o superadmin, esperando a decisão dele na Jana quando aceita outra pessoa · Vai para a equipe, a
  não ser que se marque que o Claude tenta primeiro · A tarefa leva número, tela e título, nunca o relato, o nome ou
  a empresa · A tela diz com quem está, e só diz
  "está resolvendo" depois que alguém começou; antes, "Na fila" · Dois cliques não criam duas tarefas · Se a gravação falha, a janela continua
  aberta com o que foi escrito.
- **Teste:** `UC-VOZ-21` em `CaixaContratoTest.php` e em `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** ADR 0507 e ADR 0509.
- **Status: 🧪**

## UC-VOZ-22 · Recusado volta com o motivo
- **Aceite:** Dado um chamado aceito · Quando o trabalho é recusado ou cancelado · Então o chamado volta a pendente, com
  o motivo no histórico · Aceito de novo, ganha `CHAM-<número>-2`, e o trabalho antigo não mexe mais nele.
- **Status: 🧪**

## UC-VOZ-23 · Concluído fecha, retomado volta a andar
- **Aceite:** Quando o trabalho é concluído · Então o chamado fecha · Quando é retomado · Então volta a andar · Tarefa
  `CHAM` criada por fora não mexe em chamado que nunca foi aceito.
- **Status: 🧪**

## UC-VOZ-24 · Concluir com resposta, fechar sem fazer e reabrir
- **Aceite:** Dado um chamado · Quando concluo sem resposta, ou fecho sem motivo da lista · Então é recusado e a tela diz
  o que falta · Com motivo e resposta, fecha, e os dois ficam no histórico · Duplicado pede qual é o outro chamado ·
  Fechado reabre como pendente.
- **Teste:** `UC-VOZ-24` em `CaixaContratoTest.php` e em `tests/js/voz-caixa-fila.test.tsx`.
- **Status: 🧪**

## UC-VOZ-25 · Ninguém age onde não pode · `[T0]`
- **Aceite:** Aceitar, fechar ou reabrir chamado de outra empresa dá 404; sem `vozdocliente.triar`, 403 · Nada muda e
  nenhum trabalho é criado.
- **Status: 🧪**

## UC-VOZ-26 · Meus chamados
- **Aceite:** Dado que relatei · Quando abro "Meus chamados" no botão da barra · Então vejo só os meus, na empresa em que estou, sem o andamento interno da equipe.
- **Teste:** `UC-VOZ-26` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-27 · A resposta chega a quem relatou
- **Aceite:** Quando o chamado é concluído · Então quem relatou recebe a resposta no sistema, com aviso no botão, e o aviso some depois de lido.
- **Teste:** `UC-VOZ-27` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-28 · "Ainda não resolveu"
- **Aceite:** Dado um chamado concluído · Quando quem relatou diz que não resolveu, com a explicação · Então ele volta para a Entrada com ela à vista.
- **Teste:** `UC-VOZ-28` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-29 · Perguntar e responder
- **Aceite:** Quando a equipe pergunta · Então a pessoa recebe e responde no mesmo lugar, e o chamado não muda de aba · Enquanto espera a pessoa, não se pergunta de novo · Relato sem usuário não oferece Perguntar.
- **Teste:** `UC-VOZ-29` em `ConversaContratoTest.php` e `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-30 · Repetidos recebem a mesma resposta
- **Aceite:** Dados chamados iguais ligados a um original · Quando o original termina · Então todos recebem a resposta.
- **Teste:** `UC-VOZ-30` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-31 · A resposta de uma empresa não vai para outra · `[T0]`
- **Aceite:** Dado um repetido de outra empresa · Quando quem só cuida da própria empresa conclui · Então a outra recebe o texto padrão, nunca o que ele escreveu.
- **Teste:** `UC-VOZ-31` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-32 · Fotos e o número do pedido
- **Aceite:** Quando relato com fotos ou de dentro de um pedido · Então eles vão junto, e a foto só abre para quem pode ler o chamado.
- **Teste:** `UC-VOZ-32` em `ConversaContratoTest.php` e `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-33 · Módulo certo e elogio
- **Aceite:** Quando aceito trocando o módulo · Então o chamado e a tarefa ficam com o certo · Elogio não vira tarefa: só recebe resposta.
- **Teste:** `UC-VOZ-33` em `ConversaContratoTest.php` e `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-34 · Concluir e desfazer mexem na tarefa junto
- **Aceite:** Quando concluo · Então a tarefa conclui junto · Desfazer o aceite só vale antes de alguém começar.
- **Teste:** `UC-VOZ-34` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-35 · A Equipe lê o relato pela tarefa · `[T0]`
- **Aceite:** Dada uma tarefa que nasceu de um chamado · Quando toco em "Ver relato" na Equipe · Então leio o texto ao vivo, com a permissão do chamado; sem ela, 403 · Nada é copiado para a tarefa.
- **Teste:** `UC-VOZ-35` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-36 · Decidir no canal Chamados da Jana
- **Aceite:** Dado um chamado pronto · Quando o superadmin aprova · Então ele conclui e quem relatou recebe exatamente o texto mostrado no cartão · Pedir ajuste devolve a quem fazia; recusar avisa quem relatou; os dois exigem o motivo · Aprovar não publica nada · O cartão traz o que era, o que muda, os testes, o risco e o link do PR, que quem resolveu informa pelo `tasks-update` (campo `entrega`).
- **Teste:** `UC-VOZ-36` em `ConversaContratoTest.php`, `TasksEntregaTest.php` e `tests/js/jana-canal-chamados.test.tsx`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-37 · Relatar duas vezes
- **Aceite:** Dado um chamado aberto · Quando a mesma pessoa manda o mesmo texto · Então é o mesmo chamado · Depois de concluído, abre outro.
- **Teste:** `UC-VOZ-37` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-38 · Fila longa
- **Aceite:** Então a fila mostra 20 por vez, filtra por módulo e busca · O link que traz o número abre aquele chamado na aba certa.
- **Teste:** `UC-VOZ-38` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-39 · O canal Chamados é só do superadmin · `[T0]`
- **Aceite:** Então só o superadmin vê o canal na Jana, e deixa de ver quando deixa de ser · Quem já tinha um assunto com esse nome fica com o dela.
- **Teste:** `UC-VOZ-39` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-40 · A parte técnica está em Manutenção
- **Aceite:** Então saúde do sistema, MCP, integrador, acesso ao MCP e sessões aparecem em Manutenção, só para quem abre cada tela.
- **Teste:** `UC-VOZ-40` em `ConversaContratoTest.php`.
- **Fonte:** ADR 0509 ([W] 2026-12-22, "Pode levar").
- **Status: 🧪**

## UC-VOZ-41 · Prazo do chamado pela gravidade
- **Aceite:** Dado a empresa que ligou o prazo no Painel do atendimento · Então o chamado da Entrada mostra até quando responder, pela gravidade, e marca o que passou · Sem ligar, ou sem horas para aquela gravidade, nada muda.
- **Teste:** `UC-VOZ-41` em `CaixaContratoTest.php` e em `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** US-WA-335 (revisão do atendimento de 2026-12-24).
- **Status: 🧪**

## UC-VOZ-42 · Avisar só com a correção no ar
- **Aceite:** Dado um chamado com PR na entrega · Quando ele é aprovado · Então a tarefa termina, o chamado fica em "Aprovado, espera entrar no ar" e quem relatou ainda não é avisado · Quando o merge daquele PR está no código que roda em produção (conferido a cada 10 minutos) · Então o chamado conclui e a pessoa recebe a resposta aprovada, uma vez só · PR desfeito por "Revert", ou servidor que não sabe dizer o que está no ar, não avisa ninguém · A equipe ainda pode concluir à mão · Sem PR, aprovar conclui na hora, como antes.
- **Teste:** `UC-VOZ-42` em `ConversaContratoTest.php` e `tests/js/jana-canal-chamados.test.tsx`.
- **Fonte:** [W] 2026-12-31, "pode corrigir o cartão e o aviso antes da hora".
- **Status: 🧪**

## UC-VOZ-43 · Pergunta e resposta pelo WhatsApp
- **Aceite:** Dado um chamado aberto pela conversa do WhatsApp, na empresa que ligou o aviso do chamado · Quando a equipe pergunta · Então a pergunta sai naquela conversa e o que o cliente responder entra no chamado, com o que vier nos 10 minutos seguintes · Se a mensagem não sai, nada fica marcado e a tela diz · Só a primeira conversa ligada ao chamado é perguntada.
- **Teste:** `UC-VOZ-43` em `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` e em `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** [W] 2026-12-31, "Pode corrigir todas".
- **Status: 🧪**

## UC-VOZ-44 · Aceitar já entrega a uma pessoa
- **Aceite:** Quando aceito mandando para a equipe · Então escolho quem faz, e a tarefa nasce com esse dono · Quem tria na empresa cliente não vê os nomes da equipe.
- **Teste:** `UC-VOZ-44` em `ConversaContratoTest.php` e em `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** [W] 2026-12-31, "Pode corrigir todas".
- **Status: 🧪**

## UC-VOZ-45 · Do chamado às Novidades
- **Aceite:** Dado um chamado resolvido em PR, com a linha das Novidades escrita na entrega · Quando a correção já está no ar e chega a segunda-feira · Então as linhas da semana esperam o sim do dono no canal Chamados da Jana, em "Novo" e "Corrigido" · Ele acerta o texto e publica, ou não publica · Só depois os clientes leem, com as Novidades ligadas para a empresa · Quem pediu acha "Ver nas Novidades" em Meus chamados · Sem a linha (dúvida, elogio, mudança interna), nada vai para lá.
- **Teste:** `UC-VOZ-45` em `tests/js/jana-canal-chamados.test.tsx`, `tests/js/jana-tela-unica-lista.test.tsx` e `tests/js/shell-reclamar-ou-sugerir.test.tsx`; o servidor em `DesenvolvimentoVersoesTest.php` (UC-DEV-176 a UC-DEV-178).
- **Fonte:** [W] 2026-12-31, "pode construir a ligação dos chamados com o changelog".
- **Status: 🧪**

## Sem teste ainda

- [BACKLOG] A tela inteira no navegador, do relato à resposta (E2E).

## Anti-regressão

- Nenhum caminho de escrita sobre o texto do relato.
- A caixa não dispara e-mail, SMS, WhatsApp nem webhook.
- Sem `localStorage` de filtro (a tela abre sempre na Entrada).
