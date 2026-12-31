---
casos: Sidebar — menu do shell (corpo, topo, rodapé, modos)
irmaos: Sidebar.charter.md (lei) · ../../Layouts/AppShellV2.casos.md (largura/auto-rail)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: a sidebar aparece em TODA tela — regressão aqui atinge o ERP inteiro de uma vez.
owner: wagner
last_run: "2026-12-29"
revalidacao_2026_12_22: "2026-12-22 (Chamados): vitest do sidebar e da caixa 87/87; Pest no CI"
---

# Casos de Uso & Aceite — `Sidebar`

> **Status:** ✅ teste existe e passou na medição de 2026-09-25 · 🧪 teste cita o UC e passa ·
> ⬜ sem teste que prove · ⏳ pendente (thread do playbook ainda não entregue).
>
> ⚠️ **Fora do `casos-gate`.** O guard lista telas por `raizesDePages()`, e este arquivo mora em
> `Components/cockpit/`, então nenhum UC daqui é cobrado pelo G-2. Os testes abaixo **não citam
> os ids** (nasceram antes deste arquivo). ✅ quer dizer: rodei o teste nomeado e ele passou. Não
> quer dizer que um gate o exija.
>
> **Medição de 2026-09-25:** `npx vitest run` nas 9 specs da sidebar → **49/49** com o #7962
> aplicado (sem ele, 43/49: o rodapé montado fora do Inertia quebrava 6 casos, regressão do
> #7960). ⚠️ **Nenhuma lane de CI roda essas specs** (`git grep` em `.github/` e `package.json`
> = 0). Hoje, só quem roda à mão enxerga uma regressão aqui.

---

## Corpo

### UC-SB-01 · Grupos na ordem canon, PLATAFORMA por último e fechado ✅
- **Aceite:** Dado o menu montado · Então os grupos seguem a ordem de `SIDEBAR_GROUPS`,
  PLATAFORMA vem depois de SISTEMA, sem hue, e nasce fechado (os canon nascem abertos).
- **Teste:** `tests/js/sidebar-plataforma-forja.test.tsx` (6 casos).

### UC-SB-02 · "Visão geral" fica no topo, fora dos grupos ⬜
- **Aceite:** a entry de landing (`group: landing`) não cai em grupo nenhum e aponta pra
  `/home` (era `/dashboard-legacy` até 2026-10-29, hoje redirect).
- **Teste:** `tests/Feature/Sidebar/VisaoGeralLandingTest.php` (Pest, lane sqlite). Prova o
  **contrato** do adapter, não o render. Não rodei aqui (PHP só no CI/CT 100).

### UC-SB-03 · O usuário vê onde está ✅
- **Aceite:** Dado que a rota atual está num grupo fechado no localStorage · Quando a tela abre ·
  Então o grupo abre sozinho **sem gravar** a preferência, e só o item ativo leva
  `aria-current`. Na sub-tela, o ghost leva `aria-current` e o pai não duplica.
- **Teste:** `tests/js/sidebar-item-ativo.test.tsx` (5 casos, com controle negativo).

### UC-SB-04 · Sub-telas com teto, sem esconder a ativa ✅
- **Aceite:** Dado um item com mais de 5 sub-telas e a ativa além da 5ª · Então a ativa aparece
  na 5ª vaga sem clique; "mais N" abre tudo e "mostrar menos" volta ao teto.
- **Teste:** `tests/js/sidebar-ghosts-teto.test.tsx` (4 casos).

### UC-SB-05 · Atalho de 2 teclas `G X` ✅
- **Aceite:** o item com atalho declarado mostra a dica no slot `.sb-item-end`. Colisão
  (dois itens com o mesmo atalho) não mostra dica em nenhum dos dois.
- **Teste:** `tests/js/sidebar-atalho-render.test.tsx` (render da dica). O formato do atalho
  é travado em `tests/Feature/Sidebar/SidebarMenuItemContractTest.php`. A navegação por
  teclado (`useSidebarShortcut`, janela de 1,5 s) **não** tem teste de comportamento ⬜.

### UC-SB-06 · Sub-tela com ícone próprio ⏳
- **Aceite:** ghost com `icon` declarado mostra o ícone; sem `icon`, a linha fica sem ícone.
- **Pendente:** thread 14 do playbook.

## Rail e modos

### UC-SB-07 · No rail, o grupo se reconhece pelo ícone e mostra onde estou ✅
- **Aceite:** o botão do grupo usa o ícone do **grupo**; o grupo que contém a tela atual fica
  `.active`; a dica é camada fixa no hover/foco e some quando o flyout abre.
- **Teste:** `tests/js/sidebar-rail.test.tsx` (5 casos).

### UC-SB-08 · Largura automática e escolha manual 🧪
- Coberto em `../../Layouts/AppShellV2.casos.md` (UC-SHELL-01..04,
  `tests/Browser/Shell/SidebarAutoRailTest.php`). Não duplicado aqui.

### UC-SB-09 · Modo oculto tem volta ⬜
- **Aceite:** no modo `hidden`, a alça "Mostrar sidebar" aparece e devolve o menu.
- **Sem teste de comportamento.** Entregue pela thread 04. A copy é travada no contrato de tela
  (`sb-alcas`), que não prova o clique.

## Topo

### UC-SB-10 · Seletor de empresa anuncia menu e estado ✅
- **Aceite:** o botão se nomeia pela empresa atual, `aria-expanded` alterna, cada empresa é
  `menuitemradio`, e só a ativa fica `aria-checked`.
- **Teste:** `tests/sidebarMenuSemantics.spec.tsx` (bloco "seletor de empresa", 7 casos).

### UC-SB-21 · Profissional em várias associações troca de empresa pelo seletor 🧪
- **Aceite:** Dado um profissional vinculado a outra associação (ADR 0472 · US-LC-016) · Quando abre o
  seletor de empresa · Então vê a associação dele e as que o convidaram; escolher outra faz POST na
  troca dela (`trocaUrl`) e a empresa ativa passa a decidir tudo. A ativa só fecha o menu. Item sem
  `trocaUrl` (superadmin) segue com o aviso da Fase 4.
- **Teste:** `tests/sidebarTrocaEmpresaProfissional.spec.tsx` (caso `UC-SB-21`); o servidor em
  `Modules/LinhaCuidado/Tests/Feature/ProfissionalVariasAssociacoesContratoTest.php` (C3-01).

## Rodapé (menu da conta)

### UC-SB-11 · Sair pede confirmação ✅
- **Aceite:** Sair é um botão, não link. Clicar abre a pergunta inline (Encerrar · Cancelar);
  Cancelar e clique fora não encerram.
- **Teste:** `tests/sidebarSair.spec.tsx` (4 casos). ⚠️ Esteve vermelho no `main` entre o
  #7960 e o #7962.

### UC-SB-12 · Aparência, modo de trabalho e Buscar tela ✅
- **Aceite:** Aparência tem 2 opções (Escuro primeiro), e o ✓ segue a escolha mesmo com a prop
  velha. O trigger do modo mostra o valor atual. "Buscar tela" dispara o ⌘K da paleta e fecha o
  menu. O atalho morto `⌘/` não aparece.
- **Teste:** `tests/sidebarAparencia.spec.tsx` (7 casos).

### UC-SB-13 · Presença clicável e persistida ✅
- **Aceite:** 4 estados na ordem do protótipo. O trigger mostra o atual, e clicar grava em
  `users.ui_presence` por `POST /user/preferences/presence`. Valor fora do enum dá 422.
- **Teste:** `tests/Feature/Sidebar/presenca.spec.tsx` (render, 4 casos ✅ medidos) +
  `tests/Feature/Sidebar/PresencaPreferenciaTest.php` (rota, lane sqlite, verde no CI do #7960).

### UC-SB-14 · Ordem dos itens dentro do grupo segue o protótipo 🧪
- **Aceite:** Dado um grupo que declara `ordem` em `SIDEBAR_GROUPS` · Então os itens dele aparecem
  nessa sequência, e os que não estão na lista vêm depois, na ordem em que chegaram. Grupo sem
  `ordem` fica exatamente como o menu entregou.
- **Âncora:** `prototipo-ui/cowork/Wagner/data.jsx`, grupo RH: `ponto` → `hrm` → `essenciais`
  (ADR UI-0029).
- **Por que no frontend:** o `shell.menu` chega na ordem de registro dos módulos; o `->order(N)`
  dos DataControllers não passa pelo `LegacyMenuAdapter` (`getItems()`). Medido em produção
  (biz=1) em 2026-09-29: com `order(86)` no Ponto, ele seguia depois de HRM (23) e Essenciais (24)
  na posição 37 do menu. Usar `items` como ordem mexeria em COMERCIAL e SISTEMA (simulado).
- **Teste:** `tests/js/sidebar-ordem-grupo.test.tsx` (render, 2 casos, na lane
  `cockpit-sidebar-jsdom-gate`). Mordida medida: sem a `ordem` do RH o caso do RH fica vermelho e o
  controle (COMERCIAL) segue verde.

### UC-SB-15 · Item com sub-itens abre dentro do sidebar 🧪
- **Aceite:** Dado um item de módulo que publica sub-itens (`Menu::dropdown` no DataController —
  Ponto, Fisio, Essenciais…) · Quando o usuário clica nele · Então os sub-itens aparecem logo abaixo,
  dentro do corpo do grupo, nas mesmas linhas `sb-ghost` das sub-telas do Financeiro, sem popover
  lateral. Clicar de novo fecha. Na rota de um sub-item, grupo e item já abrem e só o sub-item leva
  `aria-current`. Quando dois sub-itens (ou duas sub-telas) casam por prefixo — `/fisio` e
  `/fisio/agenda` em `/fisio/agenda` —, só o de caminho mais longo leva `aria-current` (medido em
  produção em 2026-11-06: os dois saíam marcados).
- **Origem:** pedido [W] 2026-11-06 ("todos como o Financeiro"). Até aqui abria o popover-2
  `.sb-item-popover` (UI-0011, 2026-05-05). ⚠️ O protótipo (`prototipo-ui/cowork/Wagner/sidebar.jsx`,
  `ItemCascade`) ainda desenha a cascata lateral: a mudança precisa nascer também no Cowork.
- **Atalhos (ghosts) de item com sub-itens:** quando o item também publica `ghosts` (Vendas,
  Conector, Jana, Atendimento), eles aparecem logo depois dos sub-itens enquanto a cascata está
  aberta — que abre sozinha na rota de um sub-item. Medido em produção (biz=1, `/sells`) em
  2026-11-16: 16 atalhos (Catálogo QR, WooCommerce…) estavam no `shell.menu` e em nenhum lugar do
  DOM. A condição é a cascata aberta, não `item.href`: pai de dropdown chega sem `href`
  (`LegacyMenuAdapter::convertItem`). Protótipo: `MenuGroup` em `sidebar.jsx` põe a `GhostList`
  depois da cascata.
- **Rota de um atalho:** na rota de um ghost a cascata também abre sozinha, e filhos e ghosts
  dividem um único `aria-current` (o de caminho mais longo; empate com um filho fica no filho).
  Medido em produção (biz=1) em 2026-11-17: em `/product-catalogue/catalogue-qr` o Vendas ficava
  fechado e nada levava `aria-current`, porque a cascata só abria por filho.
- **Teste:** `tests/js/sidebar-filhos-inline.test.tsx` (render, 8 casos, lane
  `cockpit-sidebar-jsdom-gate`).

### UC-SB-16 · PLATAFORMA tem 7 itens, com "Visão geral" em primeiro e sem submenu 🧪
- **Aceite:** Dado um usuário com o item "Super Admin" no menu · Quando abre PLATAFORMA · Então vê, nesta
  ordem, *Visão geral*, *Clientes*, *Chamados*, *Office Impresso*, *Site*, *Associações e clínicas* e
  *Manutenção*. *Forja* saiu em 2026-12-22: as telas dela são abas de *Chamados* (ADR 0507). *Chamados* mostra ao lado quantos esperam triagem, e nada quando é zero. Nenhum item abre linhas embaixo: as telas irmãs são abas dentro da tela. O item fica marcado em
  qualquer tela dele, e só ele. Sem o item "Super Admin" no menu, os itens de admin seguem na cascata do
  avatar, como antes.
- **Origem:** pedidos [W] 2026-12-22 ("o submenu Super admin não preciso mais?" · "Visão geral deve ir para
  primeiro item" · organização em 7 itens aprovada no mesmo dia · "Pode trocar", Chamados como item próprio abaixo de Clientes). O item "Plataforma" saiu: os números dele
  estão na Visão geral. Mecanismo: `abrirSuperadmin` (`shared.ts`) junta as telas por `ghosts[].area`,
  declarada no `DataController` do Superadmin; as abas são o `SuperadminTabs`.
- **Teste:** `tests/js/sidebar-superadmin-plataforma.test.tsx` (lane `cockpit-sidebar-jsdom-gate`).

### UC-SB-17 · Sub-item da tela aberta aparece marcado 🧪
- **Aceite:** Dado um item aberto na sidebar com sub-itens (filhos ou sub-telas) · Quando a tela
  aberta é um dos sub-itens · Então ele aparece com o fundo do item ativo, texto claro e barra de
  acento à esquerda; os outros sub-itens ficam num bloco levemente mais claro, com trilho fino à
  esquerda, abaixo do pai.
- **Origem:** pedido [W] 2026-11-19 ("por que só no Fiscal o submenu fica selecionado [...] dar uma
  diferença de cor de fundo nos sub itens"). Causa medida: o sub-item ativo só recebia
  `aria-current="page"`, sem regra de cor; os itens do Fiscal são itens de verdade (`.active`).
  O protótipo já marca a sub-tela ativa (`ItemRow` põe `.active` no ghost). O bloco de fundo dos
  sub-itens é pedido [W] ainda não desenhado no Cowork.
- **Grupo só com dropdown:** um grupo cujo único item tem filhos e nenhum link próprio deixava de
  aparecer (`hasVisibleItem` exigia `href`). Agora conta o filho com link.
- **Teste:** `tests/js/sidebar-subitem-ativo.test.tsx` (2 casos: `aria-current` no sub-item certo
  e a regra no `cockpit.css`; o jsdom não aplica CSS). Cor computada medida em produção com as
  regras injetadas em 2026-11-19: ativo `oklch(0.34 0.05 295)` com barra `oklch(0.62 0.15 295)`,
  demais `oklch(0.28 0.035 295 / 0.35)`.

### UC-SB-18 · SAÚDE e ASSOCIAÇÃO só aparecem com o pacote do módulo ativo 🧪
- **Aceite:** Dado uma empresa sem nenhum pacote de Saúde/Rede · Então os cabeçalhos SAÚDE e ASSOCIAÇÃO (chave `rede`; rótulo ASSOCIAÇÃO desde a ADR 0469)
  não aparecem. Dado o pacote do Fisio (ou Associações/Captação) ativo e a permissão do usuário ·
  Então o item é publicado e o grupo aparece **logo após COMERCIAL**, na ordem SAÚDE → ASSOCIAÇÃO.
- **Origem:** lote S1, [W] 2026-12-01 (prévia aprovada) · ADR 0462 (emenda à ADR 0180), ADR 0461.
- **Teste:** `tests/Feature/Sidebar/GruposSaudeRedeSidebarTest.php` (Pest, lane sqlite: roda o
  `modifyAdminMenu` real com a regra de acesso real do módulo) e `tests/js/sidebar-saude-rede.test.tsx`
  (render, lane `cockpit-sidebar-jsdom-gate`). Medido em 2026-12-01: 20/20 Pest e 6/6 vitest.

### UC-SB-19 · Profissional sem a permissão do módulo não vê o item 🧪
- **Aceite:** Dado o pacote ativo e um usuário sem a permissão daquele módulo (ex.: tem só a de
  outro módulo da vertical) · Então o módulo não publica item nenhum e o React não inventa entrada.
  Cada profissional vê só o módulo do seu conselho; Jurídico só para quem tem a permissão de advogado.
- **Teste:** os mesmos dois arquivos do UC-SB-18 (casos `UC-SB-19`).

### UC-SB-20 · O grupo vem do DataController, não do React 🧪
- **Rótulo (ADR 0469, [W] 2026-12-02):** o grupo de key `rede` aparece como **ASSOCIAÇÃO** — não
  existe mais papel de "rede"; a key segue `rede` para não mexer nos DataControllers. Nos UC-SB-18 e
  UC-SB-19 acima, onde se lê REDE, leia ASSOCIAÇÃO.
- **Aceite:** Fisio declara `'group' => 'saude'` (saiu de COMERCIAL); Associações e Captação declaram
  `'group' => 'rede'` no dropdown. O `SIDEBAR_GROUPS` só tem cabeçalho, ordem e fallback por rótulo:
  "Linha de cuidado" (PR #11706, ainda sem `group`) já cai em SAÚDE, antes do Fisio.
- **Teste:** `tests/Feature/Sidebar/DepartamentoDoModuloSidebarTest.php`,
  `tests/Feature/Sidebar/GruposSaudeRedeSidebarTest.php` e `tests/js/sidebar-saude-rede.test.tsx`.

### UC-SB-21 · Dois itens do mesmo grupo nunca ficam ativos juntos ⬜
  - **Aceite:** Dado um grupo com `/linha-cuidado` e `/linha-cuidado/profissionais` · Quando a tela
    aberta é `/linha-cuidado/profissionais` · Então só **Profissionais** fica ativo; **Linha de cuidado**
    volta ao normal. Entre irmãos que casam por prefixo, vence o caminho mais longo (`hrefMaisEspecifico`),
    como já acontecia entre filhos e sub-telas (UC-SB-17).
  - **Origem:** revisão da esteira em produção 2026-12-03 (PR #11838, C3): os dois itens de SAÚDE
    apareciam marcados na tela Profissionais.
  - **Teste:** ⬜ sem spec; conferir na tela em produção depois do deploy.

### UC-SB-22 · O atalho se chama Jana, e quem não tem a Jana ainda acha "Decisões do dia" 🧪
- **Aceite:** Dado o menu com a Jana (item do grupo `ia` com abas) e "Decisões do dia" (grupo `ia`, sem
  abas) · Então o topo mostra **Jana** uma vez, e "Decisões do dia" não aparece solta, porque é uma aba
  da Jana. Dado o dono de uma empresa sem a Jana · Então "Decisões do dia" aparece no topo e leva a
  `/forja/motor`. Vale nos dois modos, aberto e recolhido.
- **Origem:** pedido [W] 2026-12-14 ("quero deixar tudo na mesma tela com fácil uso"). Medido em
  produção no mesmo dia: nenhum link do menu levava ao Gerente.
- **Teste:** `tests/js/sidebar-jana-decisoes.test.tsx` (lane `cockpit-sidebar-jsdom-gate`).

### UC-SB-23 · [T0] A Jana mostra quantas decisões esperam o dono 🧪
- **Aceite:** Dado o dono com 3 decisões esperando · Então o atalho Jana mostra 3 no menu aberto e uma
  bolinha no recolhido. É a mesma conta de "Para decidir" na tela. Quem não é dono, ou está na sessão de
  outra empresa, não vê número. Sem o motor, ou com erro na conta, o menu abre sem número.
- **Muda:** antes o número da Jana contava avisos internos da equipe, que ela não mostra.
- **Teste:** `tests/js/sidebar-jana-decisoes.test.tsx` e
  `Modules/Forja/Tests/Feature/Motor/ContadorDaJanaNoMenuTest.php`.

### UC-SB-24 · [T0] O rodapé é uma linha, e o anel mostra quanto a empresa usou de IA 🧪
- **Aceite:** Dado a empresa com limite de IA (o do Jana Pro) · Então o rodapé tem uma linha só: avatar, nome, seta,
  o megafone de "Reclamar ou sugerir" (UC-SHELL-05) e um anel. O plano e o número não aparecem escritos ali: ficam no
  cartão do anel e em Ajustes da Jana. O cargo segue no menu da conta. O anel enche com o uso do mês contra o limite. A conta é uma só, a do servidor (UC-IALIM-01): conversa da Jana e as outras
  funções com IA. Abaixo de 90% o anel tem a cor da Jana, a partir de 90% fica laranja, e no limite fica vermelho e cheio.
  Ao passar o mouse ou focar o anel abre um cartão, como o de limites de uso do Claude: "Uso da IA · Jana Pro" com
  "Ver tudo →", "Mensal · respostas da IA" com a porcentagem, a barra na cor do anel e "7 de 1.000 · reinicia 1 jan"; no
  limite, também "A IA parou até 1 jan. O resto do sistema funciona normalmente."; Esc fecha. O nome do anel para o leitor
  de tela segue "Respostas da IA: 7 de 1.000 neste mês" ([W] 2026-12-18, "pode copiar").
  Tocar no anel abre Ajustes da Jana, onde está o Plano, também no celular. Menu recolhido: o anel e o megafone ficam em cima do avatar e
  o cartão abre ao lado. Empresa sem limite definido: sem anel. Sem a Jana, o cargo ao lado do nome. A conta fica
  guardada 5 minutos por empresa (uma empresa nunca lê a de outra) e é refeita quando uma função com IA é usada.
- **Origem:** pedido [W] 2026-12-17 (opção A da prévia "Menu: plano e anel de uso da Jana") e [W] 2026-12-24 ("Limite da ia
  deve ir junto no rodapé do sidebar").
- **Muda em 2026-12-24:** a linha com o número à vista, o anel no menu recolhido e o aviso no limite.
- **Muda em 2026-12-31:** saem do rodapé "Jana Pro" e "IA: 6 de 1.000", entra o megafone ao lado do anel e o rodapé fica
  compacto (pedido [W]: "pode Tirar Jana Pro e 6 de 1.000, e colocar um megafone ao lado do circulo").
- **Teste:** `tests/js/sidebar-anel-uso.test.tsx` (lane `cockpit-sidebar-jsdom-gate`) e
  `Modules/Jana/Tests/Feature/TelaUnicaTest.php` (UC-SB-24, empresas 98 e 99).

### UC-SB-25 · Na tela única da Jana, o atalho Jana é o item atual 🧪
- **Aceite:** Dado `/ia/unica` · Então o atalho Jana do topo fica com a marca de item atual
  (`aria-current="page"`, fundo de ativo) e é o único item marcado no menu. Nas outras telas `/ia/...`
  quem marca é o item do grupo da Jana, como antes.
- **Origem:** design-diff protótipo × produção, 2026-12-18 (pedido [W] "Sim e pode fazer"): o protótipo
  `sidebar.jsx` marca o chat; a produção não marcava nada em `/ia/unica`.
- **Teste:** `tests/js/sidebar-jana-decisoes.test.tsx` (lane `cockpit-sidebar-jsdom-gate`).

### UC-SB-26 · O Restaurante tem grupo próprio no menu 🧪
- **Aceite:** Dado a empresa com o pacote do Restaurante · Então o menu mostra o grupo RESTAURANTE, depois
  de COMERCIAL e das outras verticais, com Mesas, Reservas, Cozinha, Pedidos e Modificadores. Cada item só
  aparece se está ligado em "Recursos do negócio" e se a pessoa pode abrir a tela. Sem o pacote, o grupo não existe.
- **Muda:** antes era um item só, "Restaurante", dentro de MAIS, e as abas das telas não apareciam.
- **Origem:** pedido [W] 2026-12-22, "o Restaurante deve criar um grupo para essa vertical".
- **Teste:** `tests/js/sidebar-restaurante.test.tsx` (lane `cockpit-sidebar-jsdom-gate`) e
  `Modules/Restaurante/Tests/Feature/RestauranteAcessoContratoTest.php`.

### UC-SB-27 · A oficina fica marcada no menu em todas as abas 🧪
- **Aceite:** Dado qualquer tela da oficina (Pátio, uma OS, Aprovações, Agenda, Veículos) · Então "Oficina Auto"
  fica ativo, com as sub-telas abertas, e só a aba atual leva a marca de página. O módulo declara `rotas`
  no `DataController` e o `LegacyMenuAdapter` repassa.
- **Origem:** produção, 2026-12-23: o item aponta para o Pátio e se apagava nas outras abas.
- **Teste:** `tests/Feature/Sidebar/OficinaMenuAtivoTest.php` (lane sqlite) e
  `tests/js/sidebar-item-ativo.test.tsx` (lane `cockpit-sidebar-jsdom-gate`).

### UC-SB-28 · A documentação só aparece para quem pode abrir 🧪
- **Aceite:** Dado o menu da conta · Então "Documentação" aparece só para quem tem o nível Interno, e
  "Casos de uso por tela" só para quem tem a permissão dela, que é outra. Sem resposta do servidor
  (`shell.documentacao`), nenhum dos dois aparece.
- **Muda:** até 2026-12-29 os dois links apareciam para todo login de toda empresa.
- **Teste:** `tests/js/sidebar-configuracoes-sistema.test.tsx` (lane `cockpit-sidebar-jsdom-gate`).
