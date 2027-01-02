---
casos: AppShellV2 — largura do sidebar (auto-rail responsivo)
irmaos: AppShellV2.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: o shell é a moldura de TODA tela — regressão aqui aparece em 144 telas de uma vez.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — `AppShellV2` · largura do sidebar

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
>
> ⚠️ **Fora do `casos-gate`.** Medido em 2026-09-02: o guard lista telas por
> `raizesDePages()` (só `resources/js/Pages/**`), então nenhum UC deste arquivo é
> cobrado pelo G-2. Quem defende estes 4 UCs é
> `tests/Browser/Shell/SidebarAutoRailTest.php`, que cita cada id no título do `it()`.
> Registro isto no arquivo para que ninguém leia a existência dele como cobertura de gate.

---

## UC-SHELL-01 · Numa tela estreita o sidebar já vem recolhido 🧪
- **Persona:** [W] no monitor de **1280px** — a largura em que o header da Forja quebrava
  os controles pra uma 2ª linha porque o conteúdo ficava espremido.
- **Aceite:** Dado um usuário **sem** escolha de sidebar gravada · Quando abre qualquer tela
  do shell numa viewport de largura **≤ 1280px** · Então o sidebar ocupa **56px**
  (`grid-template-columns` da `.cockpit` começa em `56px`) e `data-sidebar="rail"`.
- **Teste:** `tests/Browser/Shell/SidebarAutoRailTest.php` — `UC-SHELL-01`, 2 asserções
  (estado do React + coluna resolvida pelo browser).
- **Regressão que defende:** conteúdo espremido a 1280 — o pedido que originou a ADR UI-0030.

## UC-SHELL-02 · Numa tela larga o sidebar continua legível 🧪
- **Persona:** Eliana no desktop 1440 — quer o menu com rótulo, não só ícone.
- **Aceite:** Dado um usuário **sem** escolha gravada · Quando abre o shell numa viewport
  **> 1280px** · Então o sidebar ocupa **260px** e `data-sidebar="expanded"`.
- **Teste:** `tests/Browser/Shell/SidebarAutoRailTest.php` — `UC-SHELL-02`, 2 asserções.
- **Regressão que defende:** rail vazando pra telas largas (seria o inverso do pedido).

## UC-SHELL-03 · A escolha do usuário manda, em qualquer largura 🧪
- **Persona:** qualquer pessoa que recolheu/expandiu o sidebar de propósito (alça ou `⌘\`).
- **Aceite:** Dado que o usuário escolheu explicitamente um modo (gravado em
  `oimpresso.sb.mode`) · Quando a janela muda de largura, inclusive cruzando 1280 · Então o
  modo escolhido **permanece** — a largura não o sobrescreve.
- **Teste:** `tests/Browser/Shell/SidebarAutoRailTest.php` — `UC-SHELL-03`, 3 asserções
  (pré-condição + estado + coluna após estreitar).
- **Regressão que defende:** o automático "roubar" a preferência do usuário — que é o defeito
  simétrico e mais irritante do que não ter automático nenhum.

## UC-SHELL-04 · Sem escolha, o shell acompanha a janela ao vivo 🧪
- **Persona:** [W] plugando/desplugando o monitor externo no meio do expediente.
- **Aceite:** Dado um usuário **sem** escolha gravada · Quando a viewport passa de 1440 → 1280
  → 1440 **sem recarregar** · Então o sidebar vai 260px → 56px → 260px.
- **Teste:** `tests/Browser/Shell/SidebarAutoRailTest.php` — `UC-SHELL-04`, 3 asserções.
- **Regressão que defende:** decidir só no mount (é o que o protótipo faz) e deixar o shell no
  modo errado até um F5 — delta deliberado vs a fonte, registrado na ADR UI-0030 §Delta.

---

## Botão "Reclamar ou sugerir" (ADR 0105 · Voz do Cliente)

> Origem: [W] avaliou a usabilidade com nota 5,5 e disse "não sei nem como reclamar" (2026-12-02).
> O VozDoCliente já gravava sinais (`POST /voz-do-cliente/sinal`) e tinha a caixa de triagem, mas
> nenhuma tela oferecia o botão. Componente: `resources/js/Components/shared/ReclamarOuSugerir.tsx`.
> Testes: `tests/Feature/VozDoCliente/ReclamarContratoTest.php` (lane `acessos-pest.yml`, MySQL) e
> `tests/js/shell-reclamar-ou-sugerir.test.tsx` (Vitest).

## UC-SHELL-05 · O botão aparece para todo usuário logado 🧪
- **Persona:** qualquer pessoa que usa o sistema, de qualquer empresa.
- **Aceite:** Dada a prop compartilhada `shell.voz_do_cliente` · Então ela é verdadeira para todo usuário logado com
  empresa na sessão, sem depender de pacote nem de permissão (ADR 0495, US-VOZDOCLIENTE-005) · Só é falsa sem empresa
  ou com o módulo desinstalado (sem a rota `voz-do-cliente.sinal.store`) · O botão é um megafone no rodapé da barra
  lateral, ao lado do anel de uso da IA, em toda tela (na barra recolhida, em cima do avatar), com o nome na dica e para o
  leitor de tela, e o número de novidades em cima · Com a barra lateral escondida (desktop), vira um
  ícone flutuante no canto inferior **esquerdo** · Nunca flutua no canto inferior direito, onde ficam as ações da tela.
- **Teste:** `ReclamarContratoTest` — `UC-SHELL-05`; `shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-05`.
- **Regressão que defende:** cliente sem caminho para reclamar. Até 2026-12-11 o botão dependia de pacote e de
  permissão, e em produção nenhuma empresa o via.
- **Histórico:** até 2026-12-31 era uma linha "Reclamar ou sugerir" acima do usuário; virou megafone a pedido de [W].
- **Histórico:** até 2026-12-11 o botão ficava à direita da topbar e, nas telas sem topbar, flutuava no canto
  inferior direito — em cima das opções da venda (ROTA LIVRE reclamou). Foi fixado na barra lateral.
- **Histórico:** antes de 2026-12-11 o aceite exigia `vozdocliente_module` no pacote e `vozdocliente.reportar`;
  decisão [W] ("o cliente vai poder abrir um chamado de suporte sempre") tirou os dois portões.

## UC-SHELL-06 · O relato leva a tela junto, sem a pessoa digitar 🧪
- **Aceite:** Quando abro "Reclamar ou sugerir", escolho Problema / Sugestão / Elogio, escrevo o que
  aconteceu (obrigatório, 5+ caracteres) e, se for problema, quanto atrapalha (opcional, 1–4) · Então o envio
  manda `tipo`, `texto`, `severidade`, `url_vista` (a URL atual) e `tela` (o `data-screen-label` da tela) · E
  o servidor grava no negócio da SESSÃO, com o autor, ignorando qualquer `business_id` do corpo · E aparece o
  aviso "Recebido. É o chamado <número>. A resposta aparece aqui." · Clicar duas vezes não vira duas linhas · E
  antes de enviar a janela avisa que vão junto o primeiro nome de quem envia e a tela, sem a busca do endereço.
- **Teste:** `ReclamarContratoTest` — `UC-SHELL-06`; `shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-06`.

## UC-SHELL-07 · O relato de uma empresa não aparece para outra · `[T0]` 🧪
- **Aceite:** Dado um relato enviado pela empresa A · Quando alguém da empresa B consulta os sinais ou abre a
  caixa · Então o relato não aparece.
- **Teste:** `ReclamarContratoTest` — `UC-SHELL-07`.

## UC-SHELL-08 · Portões do envio 🧪
- **Aceite:** Sem login: não grava (302 para o login) · Logado, mesmo sem nenhuma permissão: grava (ADR 0495;
  até 2026-12-11 era 403 sem `vozdocliente.reportar`) · Tipo fora de
  problema/sugestão/elogio, texto curto ou tela com mais de 120 caracteres: 422 e nada gravado · Sessão sem
  empresa: 403 e nada gravado, e o diálogo diz que a sessão não está ligada a uma empresa (não fala de permissão,
  que o envio não exige).
- **Teste:** `ReclamarContratoTest` — `UC-SHELL-08`; `shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-08`.
- **Histórico:** até 2026-12-22 o 403 aparecia como "Seu usuário não tem permissão para enviar relatos", resto do
  portão de permissão removido em 2026-12-11.

## UC-SHELL-13 · De uma tela para outra, o menu fica no lugar 🧪
- **Persona:** quem confere as notas no Fiscal e passa de NF-e para NFS-e, SPED e eventos.
- **Aceite:** Dado uma tela do Fiscal aberta e rolada · Quando a pessoa vai para outra tela, por aba,
  atalho ou link · Então o menu lateral **continua montado** e a tela nova **começa do topo**. Filtro,
  aba interna e paginação da mesma tela mantêm a rolagem.
- **Teste:** `tests/js/shell-layout-persistente.test.tsx` — `UC-SHELL-13`. Lista as pastas já migradas;
  tela nova numa delas entra sozinha.
- **Regressão que defende:** tela que monta `<AppShellV2>` dentro do próprio JSX. O menu é refeito a
  cada troca de página e perde o que estava aberto. O certo é `Page.layout`.

## UC-SHELL-09 · A mesma tela ao lado da conversa, sem o menu 🧪
- **Persona:** dono da empresa na tela única da Jana, pedindo "abre a venda 123" e querendo a tela
  da venda ao lado da conversa, com as mesmas funções da tela inteira.
- **Aceite:** Quando a
  tela é aberta com `?lado=1` (e, nas navegações seguintes dentro do quadro, com o cabeçalho
  `X-Moldura: lado`) · Então é a **mesma rota e o mesmo status**, sem a barra lateral, a barra de cima,
  o painel de apps, os botões flutuantes e a busca geral. A resposta só pode ser emoldurada pelo
  próprio sistema (`frame-ancestors 'self'`). Sem a chave, ou sem empresa na sessão, a tela vem com
  o menu, como sempre. Quem não tem permissão continua recusado: a moldura não troca o status.
- **Teste:** `tests/js/shell-moldura-ao-lado.test.tsx` (layout e cabeçalho das navegações) e
  `tests/Feature/Shell/MolduraAoLadoTest.php` (chave por empresa, cabeçalho de emoldurar, pelo middleware) — `UC-SHELL-09`.
- **Regressão que defende:** uma segunda tela "resumo" para o lado da conversa, com funções e regras
  que se separam da tela inteira; ou a tela sem menu podendo ser emoldurada por outro site.

## UC-SHELL-10 · O menu troca só a página filha 🧪
- **Persona:** quem trabalha o dia inteiro pulando de uma tela para outra.
- **Aceite:** Quando clico num link do menu lateral, da trilha ou das abas da barra de cima, ou uso o
  atalho `G X` · Então a tela nova abre sem recarregar o navegador: o menu e o topo continuam montados,
  o menu da conta fecha, o grupo da tela nova abre e a tela começa do topo · E Ctrl/Cmd/Shift + clique,
  botão do meio, `target`, `download`, `#aba`, outro domínio, Sair e "entrar como" seguem com o navegador.
- **Teste:** `tests/js/shell-navegacao.test.tsx` — `UC-SHELL-10`.
- **Limite:** o menu só continua montado entre telas que usam o AppShellV2 em `Page.layout`. Tela que
  põe o AppShellV2 dentro do próprio JSX remonta o menu, ainda sem recarregar o navegador.

## UC-SHELL-11 · Tela antiga abre igual a antes 🧪
- **Aceite:** Dado um destino que responde Blade, JSON, erro ou redireciona para outro domínio · Quando
  clico nele no menu · Então ele abre com carga completa, nunca na caixa de erro do Inertia · E, se
  respondeu bem, o próximo clique na mesma aba do navegador vai direto · E, se a tela passa a abrir em
  React, volta a trocar só a página filha · E no 503 do deploy a tela atual fica onde está.
- **Teste:** `tests/js/shell-navegacao.test.tsx` — `UC-SHELL-11`.
- **Regressão que defende:** lista fixa de rotas React no código. O mesmo controller responde Blade ou
  React conforme a chave da empresa.

## UC-SHELL-12 · O estilo de uma tela não muda a seguinte 🧪
- **Aceite:** Ao sair de `/producao/ordens` pelo menu a carga é completa, porque o CSS dela tem classes
  sem escopo (`.os-btn`) que ficariam na página.
- **Teste:** `tests/js/shell-navegacao.test.tsx` — `UC-SHELL-12`.

## UC-SHELL-14 · Fotos no relato 🧪
- **Aceite:** Quando relato · Então posso juntar fotos escolhendo, colando ou arrastando · A que não serve é recusada com
  o motivo, sem perder o texto.
- **Teste:** `tests/js/shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-14`; servidor em `UC-VOZ-32`.

## UC-SHELL-15 · Nada do que foi escrito se perde 🧪
- **Aceite:** Quando fecho a janela no meio ou o envio falha · Então o texto continua lá quando abro de novo.
- **Teste:** `tests/js/shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-15`.

## UC-SHELL-16 · A resposta chega no botão 🧪
- **Aceite:** Quando a equipe responde · Então o botão avisa, e "Meus chamados" abre com a novidade à frente.
- **Teste:** `tests/js/shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-16`; servidor em `UC-VOZ-27`.

## UC-SHELL-17 · Conversar e dizer que não resolveu 🧪
- **Aceite:** Quando a equipe pergunta · Então respondo ali mesmo · Quando não resolveu · Então explico e o chamado volta.
- **Teste:** `tests/js/shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-17`; servidor em `UC-VOZ-28` e `UC-VOZ-29`.

## UC-SHELL-18 · Um menu só, em toda empresa 🧪
- **Aceite:** Dado qualquer empresa, com ou sem algo gravado nas chaves antigas (`menu_por_ramo`, `menu_anterior`) · Quando abro uma tela ·
  Então o menu, as abas e a busca são os mesmos, e nada oferece outro · E a escolha que ficou no navegador não vale mais · E pelo endereço com a
  marca (app.vivafibro.com.br) o menu é esse, só com as telas do recorte dela · E o cliente no portal e o contador não recebem menu nenhum da empresa.
- **Teste:** `tests/js/menu-por-ramo.test.tsx` e `tests/Feature/Menu/MenuPorRamoContratoTest.php` — `UC-SHELL-18`.

## UC-SHELL-19 · Nenhuma tela se perde na troca de menu 🧪
- **Aceite:** Todo endereço que o menu de hoje mostra a uma pessoa está no menu por ramo dela, uma vez só. O que a config não
  lista entra ao lado dos irmãos, com o ícone dela e na ordem da config (a Saúde logo abaixo do Comercial).
- **Teste:** `tests/Feature/Menu/MenuPorRamoContratoTest.php` — `UC-SHELL-19`.

## UC-SHELL-20 · O menu só mostra o que a pessoa abre · `[T0]` 🧪
- **Aceite:** Dado um perfil restrito · Quando o menu e a busca são montados · Então nenhuma tela deles responde 403 ou 404 ·
  E tela que o menu de hoje não publica só entra com o módulo provado e a permissão da rota · E o caminho de um módulo não prova a
  tela de outro: quem vende sem a Assistência não vê "Nova OS" dela.
- **Teste:** `tests/Feature/Menu/MenuPorRamoContratoTest.php` — `UC-SHELL-20`.
- **Regressão que defende:** o menu novo virar um segundo lugar que decide acesso. Quem decide é a rota.

## UC-SHELL-21 · Tela antiga abre a atual 🧪
- **Aceite:** Dado uma empresa no menu por ramo · Quando abro uma tela antiga ou repetida · Então vou para a atual, com a consulta do
  endereço · E quem não tem a atual no menu, ou pede a clássica (`?classico=1` ou `?legacy=1`), fica na antiga· E a
  lista de artigos do Essenciais, que saiu do menu, abre a `/kb`.
- **Teste:** `tests/Feature/Menu/MenuPorRamoContratoTest.php` — `UC-SHELL-21`.

## UC-SHELL-22 · Um lugar no lado, as telas dele no alto 🧪
- **Aceite:** Quando abro uma tela · Então um só lugar fica marcado no lado, e a barra no alto traz até 7 abas dele, só as que
  cabem inteiras, com o resto em "Mais" · E um clique na aba abre a tela uma vez só, sem recarregar · E o título do alto
  fala o lugar e a aba ("Banco · Contas bancárias") e começa sempre no mesmo ponto da tela, com os blocos de baixo na mesma linha (24px; 16px no celular) · E a busca fica à vista quando o
  menu rola · E as abas que a tela já desenhava não se repetem, nem a barra que a tela antiga do módulo trazia · E o grupo que fecho continua fechado ·
  E a ficha aberta a partir de uma tela marca a tela de onde ela veio (o negócio é do Funil) · E o lugar aberto nunca fica escondido
  embaixo da seta de rolar.
- **Teste:** `tests/js/menu-por-ramo.test.tsx`, `tests/js/abas-repetidas-dos-modulos.test.tsx` e `tests/Feature/Menu/MenuPorRamoContratoTest.php` — `UC-SHELL-22`.

## UC-SHELL-43 · O Fiscal por assunto 🧪
- **Aceite:** Dado o módulo Fiscal · Quando abro qualquer tela dele · Então a barra no alto traz até quatro assuntos (Notas emitidas,
  Notas recebidas, Fechamento do mês e Configuração), sem "Mais", e a segunda linha traz as telas do assunto aberto · E só aparece a
  tela que a pessoa já podia abrir · E as abas que Notas recebidas e Certificado desenhavam na própria tela não se repetem · E os
  endereços não mudam ([W] 2027-01-01).
- **Teste:** `tests/Feature/Menu/MenuPorRamoContratoTest.php` e `tests/js/fiscal-menu-por-assunto.test.tsx` — `UC-SHELL-43`.

## UC-SHELL-23 · Buscar tela ou ação 🧪
- **Aceite:** Quando aperto Ctrl K e digito um nome, novo ou antigo, com ou sem acento, hífen ou plural, ou a sigla ("nfe", "OS") · Então a tela ou a ação aparece com o
  caminho dela, e Enter abre. O nome inteiro vem primeiro, depois a palavra que a tela lista ("comissão", "troca"), depois um pedaço de nome; o relatório vem depois da tela em que se trabalha. Antes de digitar, aparecem as últimas telas que abri e as ações de criar. Tela com busca própria (Vendas, Produtos) responde ao Ctrl K com a dela, nunca com as duas. No espaço da associação e da clínica, Ctrl K segue buscando pessoas.
- **E** as palavras do dia a dia levam à tela: faixa, lona, fechar caixa, troco, receber, fiado, imprimir ([W] 2027-01-01). Quando nada aparece, a busca diz a quem pedir o acesso.
- **Teste:** `tests/js/menu-por-ramo.test.tsx` e `tests/Feature/Menu/MenuPorRamoContratoTest.php` — `UC-SHELL-23`.

> **UC-SHELL-24 retirado em 2026-12-31** ([ADR 0517](../../../memory/decisions/0517-menu-anterior-sai-do-codigo-emenda-0515.md)): devolver a empresa ao
> menu anterior. O menu anterior saiu do código; o botão e a rota dele também (UC-SHELL-18 prova que a rota não existe).

## UC-SHELL-45 · Acesso negado em português 🧪
- **Aceite:** Quando abro uma tela que meu usuário não pode ver · Então a página diz isso em português, diz a quem pedir o acesso e leva ao início ou de volta · E o motivo escrito por quem negou aparece; o texto de fábrica em inglês, não.
- **E** quem abre um link sem ter usuário (cliente, paciente) lê que o link não vale mais e que peça outro a quem enviou; nada de usuário, administrador ou botão para dentro do sistema.
- **Teste:** `tests/Feature/Menu/AcessoNegadoEmPortuguesTest.php` — `UC-SHELL-45`.

## UC-SHELL-44 · O que espera a pessoa no Fiscal 🧪
- **Aceite:** Dado uma nota recusada ou uma nota recebida sem manifestação · Quando abro qualquer tela do Fiscal · Então a aba das notas
  e a das notas recebidas trazem em vermelho quantas são · E o número é o mesmo da tela dona (recusadas de qualquer data; recebidas em
  "Aguardando ciência") · E só conta a empresa aberta e o que a pessoa pode abrir · E sem nada esperando não há número · E fora do
  Fiscal nada é consultado ([W] 2027-01-01).
- **Teste:** `Modules/Fiscal/Tests/Feature/NotasEsperandoNoMenuTest.php` e `tests/js/fiscal-numero-no-menu.test.tsx` — `UC-SHELL-44`.

## UC-SHELL-25 · Barra fixa no celular 🧪
- **Aceite:** Dado uma tela de até 768px · Então uma barra no alto traz o menu, o nome da empresa e a busca, no lugar do
  botão flutuante · E a ação principal é o botão que a tela já tem, sem um segundo na barra · E os botões do
  cabeçalho têm 44px de toque e ficam à esquerda, embaixo do título · E na gaveta fica aberto um grupo por vez ·
  E Esc fecha a gaveta e devolve o foco ao botão que a abriu · E a faixa do acesso de suporte não cobre a gaveta.
- **Teste:** `tests/js/menu-por-ramo.test.tsx` — `UC-SHELL-25`.

## UC-SHELL-26 · A tela antiga abre com o menu por ramo 🧪
- **Aceite:** Quando abro uma tela que ainda é antiga (Relatórios, Impostos) · Então o menu,
  as abas do lugar e a busca são os mesmos das telas novas, com a empresa no alto e a pessoa no pé · E as cores dos botões e os números da Jana e do Atendimento
  são os mesmos das telas novas · E o cabeçalho antigo vira uma faixa com o título da tela e só o que o menu não tem · E sem JavaScript, ou se o
  arquivo do menu não carregar ou faltar no build, fica no lugar dele a lista de links dos mesmos lugares, com a saída.
- **Teste:** `tests/js/menu-por-ramo.test.tsx` e `tests/Feature/Menu/MenuPorRamoContratoTest.php` — `UC-SHELL-26`.

---

## UC-SHELL-38 · Configuração não é aba do lugar 🧪
- **Aceite:** Dado uma tela marcada `fora` em `config/menu_novo.php` · Então ela não é aba nem está em "Mais" · E a busca a acha, o
  lugar dela fica marcado no lado e o endereço abre como antes · E a faixa some quando sobra uma aba só. Na Jana fica só a Conversa,
  sem faixa: Painel, Alertas e Ações abrem pela busca e pelo endereço; a mesa da equipe fica na Equipe, só para quem a rota deixa entrar. E tarefa tem um lugar só no menu,
  as Tarefas da Jana: a lista, os lembretes, as mensagens e os documentos do Essenciais saíram do RH ([W] 2026-12-31).
- **Teste:** `tests/js/menu-por-ramo.test.tsx` e `tests/Feature/Menu/MenuPorRamoContratoTest.php` — `UC-SHELL-38`.

## UC-SHELL-41 · A lista do menu sai mais rápido e responde igual · `[T0]` 🧪
- **Quando** abro qualquer tela,
- **Então** o servidor lê as pastas dos módulos uma vez por pedido e acha cada permissão pelo nome, e o menu tem os mesmos itens de antes. Permissão dada, tirada ou apagada vale na pergunta seguinte, e a de uma pessoa não passa para outra.
- **Teste:** `tests/Feature/Menu/ListaDoMenuRapidaTest.php` — `UC-SHELL-41`.
- **Regressão que defende:** ganhar tempo guardando a resposta de "esta pessoa pode". Só o catálogo fica guardado, nunca a resposta.

## UC-SHELL-42 · O aviso aparece também quando a página abre pelo endereço 🧪
- **Quando** abro uma página pelo endereço, com F5 ou depois de um redirecionamento de página inteira, e o servidor deixou um aviso,
- **Então** o aviso aparece no alto, uma vez, como na troca de tela dentro do sistema.
- **Teste:** `tests/js/aviso-da-abertura.test.tsx` — `UC-SHELL-42`.
- **Regressão que defende:** o aviso era dado antes de o componente que o desenha estar montado e se perdia. A venda fora do prazo de edição voltava para a lista sem dizer o motivo (visto em produção em 2027-01-01).

## [BACKLOG] — prosa honesta, sem id (viram UC quando ganharem teste)

- O 3º modo `hidden` (`⌘⇧\`) foi portado em 2026-09-11 (#7209; até então este item dizia que
  produção não o portava). Comportamento no código: é escolha manual, fica gravado em
  `oimpresso.sb.mode` e o listener de largura não o sobrescreve. Falta teste que prove isso
  numa tela estreita, e falta caso para o clique na alça de reabrir.
- Mobile (≤768px): o drawer abre sempre expandido. Não há caso escrito para a transição
  1280 → 768 → 1280.

## UC-SHELL-27 · O sino mostra o que a pessoa ainda não leu 🧪
- **Dado** que as rotinas do sistema gravaram notificações para mim (tabela `notifications` do Laravel),
- **Então** toda tela mostra o sino (posição em UC-SHELL-35) com o número das não lidas, e a lista abre da mais nova para a mais antiga, com texto, quando e link; só as minhas, nunca as de um colega ou de outra empresa.
- **Teste:** `tests/Feature/Shell/SinoContratoTest.php` e `tests/js/shell-sino.test.tsx` — `UC-SHELL-27`.

## UC-SHELL-28 · Marcar todas como lidas 🧪
- **Quando** eu clico em "Marcar todas como lidas",
- **Então** o número zera e só as minhas notificações mudam; as que já estavam lidas mantêm a data, e clicar de novo não muda nada.
- **Teste:** `tests/Feature/Shell/SinoContratoTest.php` e `tests/js/shell-sino.test.tsx` — `UC-SHELL-28`.

## UC-SHELL-29 · Quem não entrou não lê o sino · `[T0]` 🧪
- **Então** as rotas `/sino` e `/sino/lidas` recusam o pedido sem sessão, e nada é marcado.
- **Teste:** `tests/Feature/Shell/SinoContratoTest.php` — `UC-SHELL-29`.

## UC-SHELL-30 · O número se atualiza sem recarregar a tela 🧪
- **Dado** a aba visível,
- **Então** o sino confere o número a cada minuto e na hora em que o layout dispara `sino:atualizar`; com a aba em segundo plano ele não pede nada.
- **Teste:** `tests/js/shell-sino.test.tsx` — `UC-SHELL-30`.

## UC-SHELL-31 · Sem conexão o sino não some nem inventa 🧪
- **Quando** a lista não carrega,
- **Então** aparece "Não foi possível carregar. Tente de novo." e o número fica como estava.
- **Teste:** `tests/js/shell-sino.test.tsx` — `UC-SHELL-31`.

## UC-SHELL-32 · Uma conexão de tempo real por aba · `[T0]` 🧪
- **Dado** que entrei no sistema, em qualquer tela,
- **Então** o layout abre uma única conexão de tempo real e a mantém ao trocar de tela; o token lista o meu canal pessoal e só os canais de atendimento liberados para mim, nunca os de outra empresa. Sem sessão, sem empresa ou com o tempo real desligado não há token, e as telas seguem conferindo sozinhas.
- **Teste:** `Modules/Whatsapp/Tests/Feature/TempoRealDoLayoutTest.php` e `tests/js/tempo-real.test.tsx` — `UC-SHELL-32`.

## UC-SHELL-33 · O sino fica sabendo na hora 🧪
- **Quando** o sistema grava uma notificação para mim,
- **Então** o meu sino confere o número na hora, sem esperar o minuto; o aviso não leva o texto e só chega no meu canal. Se o tempo real falhar, a notificação é gravada do mesmo jeito.
- **Teste:** `Modules/Whatsapp/Tests/Feature/TempoRealDoLayoutTest.php` e `tests/js/tempo-real.test.tsx` — `UC-SHELL-33`.

## UC-SHELL-34 · A contagem de não lidas do menu se atualiza fora da Caixa 🧪
- **Dado** que estou em outra tela, com a aba visível, e chega ou sai mensagem num canal que eu atendo,
- **Então** a contagem do Atendimento no menu se atualiza com um único pedido, mesmo com várias mensagens seguidas. Na Caixa o layout não repete o pedido que ela já faz.
- **Teste:** `tests/js/tempo-real.test.tsx` — `UC-SHELL-34`.

## UC-SHELL-35 · O sino fica no topo da barra lateral 🧪
- **Então** o sino é um ícone com o número, ao lado do nome da empresa; na barra recolhida fica logo abaixo dele, e no celular com o menu por ramo vai para a barra fixa do alto, ao lado da busca. Não há mais sino no pé da barra.
- **Por quê:** no pé ele virava só um ícone no fim da tela em monitor de até 1280px; decisão [W] 2026-12-30 depois de pesquisa (Notion e Attio põem no topo da barra lateral).
- **Teste:** `tests/js/shell-sino.test.tsx` — `UC-SHELL-35`.

## UC-SHELL-36 · Clicar num aviso marca só ele · `[T0]` 🧪
- **Quando** eu clico num aviso não lido,
- **Então** só ele vira lido e o número cai em um; o id de um aviso de outra pessoa não marca nada.
- **Teste:** `tests/Feature/Shell/SinoContratoTest.php` e `tests/js/shell-sino.test.tsx` — `UC-SHELL-36`.

## UC-SHELL-37 · O número é o que a lista mostra, e abrir não apaga 🧪
- **Então** o número conta só os avisos que a lista sabe mostrar; a lista vem de 20 em 20, com "Ver mais antigas"; e abrir o sino, o novo ou o das telas antigas, não marca nada como lido. No sino antigo quem marca é "Marcar todas como lidas".
- **Teste:** `tests/Feature/Shell/SinoContratoTest.php` e `tests/js/shell-sino.test.tsx` — `UC-SHELL-37`.

## UC-SHELL-39 · O menu só desce quando muda · `[T0]` 🧪
- **Dado** que já abri uma tela, **quando** vou para outra e o meu menu continua igual,
- **Então** a resposta não traz de novo o menu, o menu por ramo nem as abas, e a tela nova os mostra do mesmo jeito. Se mudou a empresa, a pessoa, uma permissão, um módulo ou a contagem de pendentes, a parte que mudou vem inteira no clique seguinte.
- **Como:** a chave é a impressão do conteúdo que o servidor acabou de montar (`App\Support\Shell\PropUmaVez`). Não há prazo nem lista do que invalida.
- **Teste:** `tests/Feature/Menu/MenuUmaVezContratoTest.php` e `tests/js/shell-adiantar.test.tsx` — `UC-SHELL-39`.
- **Regressão que defende:** menu de uma empresa ou permissão antiga ficando na tela por causa de cache.

## UC-SHELL-40 · A tela começa a vir antes do clique 🧪
- **Quando** o mouse para num item do menu, da trilha ou das abas do lugar (120 ms),
- **Então** a tela é pedida, uma por vez, e o clique usa o que já veio ou o pedido que já saiu. Vale por 5 segundos e deixa de valer se algo for gravado. Se a pessoa clica num item e logo vai para outro, abre só o último.
- **E** o mouse não pergunta sobre o que está sem salvar, não mostra erro, não conta como uso da tela e não gasta o aviso de "salvo".
- **Limite:** a Jana (`/ia`) e o Atendimento (`/atendimento`) gravam ao abrir e só abrem no clique. No toque nada é adiantado. O contador de acessos por rota do servidor conta a tela adiantada.
- **Teste:** `tests/js/shell-adiantar.test.tsx` e `tests/Feature/Menu/MenuUmaVezContratoTest.php` — `UC-SHELL-40`.
