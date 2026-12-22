---
casos: AppShellV2 — largura do sidebar (auto-rail responsivo)
irmaos: AppShellV2.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: o shell é a moldura de TODA tela — regressão aqui aparece em 144 telas de uma vez.
owner: wagner
last_run: "2026-09-02"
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
  ou com o módulo desinstalado (sem a rota `voz-do-cliente.sinal.store`) · O botão fica fixo no pé da barra lateral,
  acima do usuário, em toda tela (na barra recolhida, só o ícone) · Com a barra lateral escondida (desktop), vira um
  ícone flutuante no canto inferior **esquerdo** · Nunca flutua no canto inferior direito, onde ficam as ações da tela.
- **Teste:** `ReclamarContratoTest` — `UC-SHELL-05`; `shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-05`.
- **Regressão que defende:** cliente sem caminho para reclamar. Até 2026-12-11 o botão dependia de pacote e de
  permissão, e em produção nenhuma empresa o via.
- **Histórico:** até 2026-12-11 o botão ficava à direita da topbar e, nas telas sem topbar, flutuava no canto
  inferior direito — em cima das opções da venda (ROTA LIVRE reclamou). Foi fixado na barra lateral.
- **Histórico:** antes de 2026-12-11 o aceite exigia `vozdocliente_module` no pacote e `vozdocliente.reportar`;
  decisão [W] ("o cliente vai poder abrir um chamado de suporte sempre") tirou os dois portões.

## UC-SHELL-06 · O relato leva a tela junto, sem a pessoa digitar 🧪
- **Aceite:** Quando abro "Reclamar ou sugerir", escolho Problema / Sugestão / Elogio, escrevo o que
  aconteceu (obrigatório, 5+ caracteres) e, se for problema, quanto atrapalha (opcional, 1–4) · Então o envio
  manda `tipo`, `texto`, `severidade`, `url_vista` (a URL atual) e `tela` (o `data-screen-label` da tela) · E
  o servidor grava no negócio da SESSÃO, com o autor, ignorando qualquer `business_id` do corpo · E aparece o
  aviso "Recebido. É o chamado <número>. A resposta aparece aqui." · Clicar duas vezes não vira duas linhas.
- **Teste:** `ReclamarContratoTest` — `UC-SHELL-06`; `shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-06`.

## UC-SHELL-07 · O relato de uma empresa não aparece para outra · `[T0]` 🧪
- **Aceite:** Dado um relato enviado pela empresa A · Quando alguém da empresa B consulta os sinais ou abre a
  caixa · Então o relato não aparece.
- **Teste:** `ReclamarContratoTest` — `UC-SHELL-07`.

## UC-SHELL-08 · Portões do envio 🧪
- **Aceite:** Sem login: não grava (302 para o login) · Logado, mesmo sem nenhuma permissão: grava (ADR 0495;
  até 2026-12-11 era 403 sem `vozdocliente.reportar`) · Tipo fora de
  problema/sugestão/elogio, texto curto ou tela com mais de 120 caracteres: 422 e nada gravado.
- **Teste:** `ReclamarContratoTest` — `UC-SHELL-08`.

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

## UC-SHELL-10 · Fotos no relato 🧪
- **Aceite:** Quando relato · Então posso juntar fotos escolhendo, colando ou arrastando · A que não serve é recusada com
  o motivo, sem perder o texto.
- **Teste:** `tests/js/shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-10`; servidor em `UC-VOZ-32`.

## UC-SHELL-11 · Nada do que foi escrito se perde 🧪
- **Aceite:** Quando fecho a janela no meio ou o envio falha · Então o texto continua lá quando abro de novo.
- **Teste:** `tests/js/shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-11`.

## UC-SHELL-12 · A resposta chega no botão 🧪
- **Aceite:** Quando a equipe responde · Então o botão avisa, e "Meus chamados" abre com a novidade à frente.
- **Teste:** `tests/js/shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-12`; servidor em `UC-VOZ-27`.

## UC-SHELL-13 · Conversar e dizer que não resolveu 🧪
- **Aceite:** Quando a equipe pergunta · Então respondo ali mesmo · Quando não resolveu · Então explico e o chamado volta.
- **Teste:** `tests/js/shell-reclamar-ou-sugerir.test.tsx` — `UC-SHELL-13`; servidor em `UC-VOZ-28` e `UC-VOZ-29`.

---

## [BACKLOG] — prosa honesta, sem id (viram UC quando ganharem teste)

- O 3º modo `hidden` (`⌘⇧\`) foi portado em 2026-09-11 (#7209; até então este item dizia que
  produção não o portava). Comportamento no código: é escolha manual, fica gravado em
  `oimpresso.sb.mode` e o listener de largura não o sobrescreve. Falta teste que prove isso
  numa tela estreita, e falta caso para o clique na alça de reabrir.
- Mobile (≤768px): o drawer abre sempre expandido. Não há caso escrito para a transição
  1280 → 768 → 1280.
