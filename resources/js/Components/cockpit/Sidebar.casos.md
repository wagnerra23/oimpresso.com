---
casos: Sidebar — menu do shell (corpo, topo, rodapé, modos)
irmaos: Sidebar.charter.md (lei) · ../../Layouts/AppShellV2.casos.md (largura/auto-rail)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: a sidebar aparece em TODA tela — regressão aqui atinge o ERP inteiro de uma vez.
owner: wagner
last_run: "2026-12-31"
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

O menu do meio é o menu por ramo: casos em [`AppShellV2.casos.md`](../../Layouts/AppShellV2.casos.md), UC-SHELL-18 a 26 e 38.

> **Retirados em 2026-12-31** ([ADR 0517](../../../../memory/decisions/0517-menu-anterior-sai-do-codigo-emenda-0515.md)), com o menu anterior: UC-SB-01 a 07, 14, 15,
> 17, o segundo UC-SB-21 (dois itens do mesmo grupo), 22 e 25. Os abaixo ficam pelo que o servidor garante; o desenho é do menu por ramo.

### UC-SB-16 · A plataforma diz a área de cada tela 🧪
- **Aceite:** Dado o item "Super Admin" no menu do servidor · Então cada tela dele declara a área a que pertence, e as áreas são só as combinadas.
- **Teste:** `Modules/Superadmin/Tests/Feature/SuperadminDashboardContratoTest.php`.

### UC-SB-18 · Saúde e Associação só aparecem com o pacote do módulo ativo 🧪
- **Aceite:** Dado uma empresa sem nenhum pacote de Saúde ou Associação · Então nenhum item é publicado e o grupo não aparece. Dado o pacote
  ativo e a permissão · Então o item é publicado no grupo declarado.
- **Origem:** lote S1, [W] 2026-12-01 · ADR 0462 e 0461.
- **Teste:** `tests/Feature/Sidebar/GruposSaudeRedeSidebarTest.php`.

### UC-SB-19 · Profissional sem a permissão do módulo não vê o item 🧪
- **Aceite:** Dado o pacote ativo e um usuário sem a permissão daquele módulo · Então o módulo não publica item nenhum.
- **Teste:** o mesmo arquivo do UC-SB-18 (casos `UC-SB-19`).

### UC-SB-20 · O grupo vem do DataController, não do React 🧪
- **Aceite:** Fisio declara `'group' => 'saude'`; Associações e Captação declaram `'group' => 'rede'` · E todo grupo declarado existe no menu
  (`config/menu_novo.php`), com Saúde logo abaixo de Comercial.
- **Teste:** `tests/Feature/Sidebar/DepartamentoDoModuloSidebarTest.php` e `tests/Feature/Sidebar/GruposSaudeRedeSidebarTest.php`.

### UC-SB-23 · [T0] A Jana mostra quantas decisões esperam o dono 🧪
- **Aceite:** Dado o dono com decisões esperando · Então o servidor manda a mesma conta de "Para decidir" da tela. Quem não é dono, ou está na
  sessão de outra empresa, não recebe número. Sem o motor, ou com erro na conta, o menu abre sem número.
- **Teste:** `Modules/Forja/Tests/Feature/Motor/ContadorDaJanaNoMenuTest.php`.

### UC-SB-26 · O Restaurante tem grupo próprio no menu 🧪
- **Aceite:** Dado o pacote do Restaurante · Então Mesas, Reservas, Cozinha, Pedidos e Modificadores são itens do grupo dele, cada um só se está
  ligado e se a pessoa pode abrir. Sem o pacote, nenhum.
- **Origem:** pedido [W] 2026-12-22.
- **Teste:** `Modules/Restaurante/Tests/Feature/RestauranteAcessoContratoTest.php`.

### UC-SB-27 · O menu da oficina conhece todas as telas do módulo 🧪
- **Aceite:** Dado o módulo da oficina · Então ele declara `rotas` com os endereços do módulo inteiro, e elas chegam à tela.
- **Teste:** `tests/Feature/Sidebar/OficinaMenuAtivoTest.php`.

## Rail e modos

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

### UC-SB-28 · A documentação só aparece para quem pode abrir 🧪
- **Aceite:** Dado o menu da conta · Então "Documentação" aparece só para quem tem o nível Interno, e
  "Casos de uso por tela" só para quem tem a permissão dela, que é outra. Sem resposta do servidor
  (`shell.documentacao`), nenhum dos dois aparece.
- **Muda:** até 2026-12-29 os dois links apareciam para todo login de toda empresa.
- **Teste:** `tests/js/sidebar-configuracoes-sistema.test.tsx` (lane `cockpit-sidebar-jsdom-gate`).
