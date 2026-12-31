---
id: requisitos-jana-telaunica-visual-comparison
slug: jana-telaunica-visual-comparison
title: "Jana/TelaUnica — protótipo × tela viva, por vista"
type: visual-comparison
module: Jana
status: draft
target_page: resources/js/Pages/Jana/TelaUnica.tsx
target_charter: resources/js/Pages/Jana/TelaUnica.charter.md
visual_source: prototipo-ui/cowork/Wagner/jana-unica-page.jsx
---

# Jana numa tela só (`/ia/unica`): protótipo × tela viva

- **Data:** 2026-12-16, revisto em 2026-12-18 · **âncora:** `prototipo-ui/cowork/Wagner/jana-unica-page.jsx`, a Jana dentro do sistema (rota `jana-unica` do `oimpresso.com.html`). É o `related_prototype` do charter desde o #12622 (decisão [W] 2026-12-17, reconfirmada em 2026-12-18), conferido por `node scripts/design/ancora.mjs Jana/TelaUnica`.
- **A tela mora dentro da âncora desde 2026-12-18**: o `jana-tela-unica.html` foi apagado por decisão [W] e o conteúdo dele virou a string `window.JANA_TELA_UNICA_HTML`, escrita a partir da linha 1 do `jana-unica-page.jsx`, então "linha N" do protótipo é a linha N da âncora. **Os números entre parênteses da tabela são do HTML de 2026-12-16.** Até a linha 327 eles continuam valendo; depois dela, as edições de 2026-12-17 e as melhorias de 2026-12-18 deslocaram o conteúdo. Ao medir uma linha, procure o trecho pelo texto, não pelo número. Exceção: a divisa (linha 28), já conferida no arquivo novo.
- **Método da primeira versão: leitura do protótipo e do código, sem medição.** As conferências medidas de 2026-12-18 estão no fim do documento; a tabela de vistas abaixo segue sendo leitura. A sonda (`design-diff.mjs --probe` nos dois renders) não rodou porque a tela viva precisa do app autenticado, que não sobe neste ambiente. Os vereditos são, portanto, **provisórios**: `feito` = a capacidade existe no código; não afirma forma igual. **Atualização de 2026-12-19:** isso vale só para a tabela de vistas. As seções "Conferido em produção" e "Onda 4", no fim, são medidas com a sonda nos dois renders e valem como medida.
- **Copy adaptada de propósito não é ausência** (§5 2026-07-15): onde o código renomeou, a linha diz.

| # | Vista do protótipo (linha no HTML) | Tela viva | Veredito | UC |
|---|---|---|---|---|
| 1 | Barra de cima: conversas, assunto, estado, Tarefas · Prontos · Ajustes, abas (341, 450-452) | `TelaUnica.tsx` | feito: Artefatos (era Prontos) entre Tarefas e Ajustes, só para o dono (conferido no código em 2026-12-18) | 06, 08, 23, 54 |
| 2 | Faixa "IA fora", campo travado (342, 352, 500-501) | `FaixaIaFora.tsx`, `AssistantUiChat` `semResposta` | feito | 25 |
| 3 | Histórico, busca, grupos (456-465) | `ConvSidePanel` | feito | 21, 24 |
| 4 | Assuntos: novo, memória, apagar, selo na bolha (429-436, 491-495) | `AssuntosNaLista`, `TopoDoAssunto`, `AssistantUiChat` `SeloDoAssunto` | feito em 2026-12-17 (selo: `Badge` secondary na bolha da pessoa, no lugar do link `.lk.de`; não medido) | 55, 56, 63 |
| 5 | Abertura curta (474) | `DecisaoNaConversa` | feito, sem "Ouvir" (voz, etapa 7) | 11 |
| 6 | Decisão como mensagem, Sim/Editar/Depois, "faltam N" (476-487) | `DecisaoNaConversa`, `QuemRecebe` | parcial: no recado com mais de uma pessoa, "WhatsApp para [Quem recebe ⌄]" como no protótipo (2026-12-18, era link + lista). A cobrança segue com um contato só: o envio ao cliente vai pelo `mobile` do cadastro (contrato `AvisaClienteCobrancaWhatsapp`), e as pessoas de contato do cliente (aba Pessoas, usuários com `crm_contact_id`) ainda não entram no motor | 11, 15, 46 |
| 7 | Ctrl+Enter no Sim (486, 710) | `DecisaoNaConversa` | feito no #12577 | 42 |
| 8 | Depois / Não com motivo (485) | `DecisaoNaConversa`, `MotivoDoNao` | feito: o protótipo passou a ter o prazo da tela viva, "Daqui a uma semana" (2026-12-18) | 11 |
| 9 | Registro ✓ com Desfazer e "Usar outro contato" (488-490) | `Desfazer`, `FalhasDeEnvio` | feito em 2026-12-18: a mensagem aprovada que não saiu volta à conversa com o motivo e o que fazer, e no recado com outra pessoa "Usar outro contato" fica no registro e devolve a decisão à fila. Fora: a falha que a fila do WhatsApp aceitou e não entregou ("este número não tem WhatsApp" do protótipo) não volta ao motor | 46, 79 |
| 10 | Aprender depois do sim: "escrever sempre assim", "fazer sozinha" (604-611) | `DecisaoNaConversa` (`DepoisDoSim`) | feito: o protótipo passou a informar o que aprende, como a tela viva (por empresa e tipo, não por cliente), em 2026-12-18; "fazer sozinha" = sugestão de degrau | 47 |
| 11 | Fila calma (477) | `DecisaoNaConversa` | feito | 12 |
| 12 | "Terminei uma tarefa. Ver" (500, 630-636) | `AvisoDeTermino` | feito | 14 |
| 13 | Campo: menu "+" com 6 ações, microfone (497, 500-501) | `VozEMaisDoCampo` | parcial: o "+" tem foto de nota (só para quem lança conta a pagar, #12700), orçamento, lembrete e pedir tarefa (abre Tarefas no campo de pedir); relatório e regra não existem ainda (charter). Orçamento põe "Faça um orçamento de " no campo em vez de mandar o banner 3 x 1 m de exemplo. Desenho do menu igual ao `.faz` (2026-12-18, [W] "igualar ao protótipo"): da largura do campo, 2 colunas, ícone de 20px na cor de destaque em coluna de 34px, raio 12px e a sombra do protótipo, abrindo 4px acima dos chips. Medido no protótipo a 1280 (760px, colunas de 371px, item de 53px); na tela, a conferir no smoke | 51, 52, 65 |
| 14 | Dica dentro do campo até a pessoa falar, com Tab (681 a 687; era a linha das perguntas prontas, que saíram do protótipo) | `AssistantUiChat` (compacto), `DicaDoCampo` | feito em 2026-12-31, medido no fim do documento | 41, 57 |
| 15 | "A Jana é uma IA e pode errar" (501, 179) | `AssistantUiChat` (compacto) | feito no #12577 | 41 |
| 16 | Resposta com atalho ao painel, gráfico na mensagem (410-416, 491) | registros da resposta, `GraficoNaConversa` | feito: o gráfico vem dentro da resposta (#12664) pelo `CaixaNaConversaTool`. Lido em 2026-12-18 na âncora e no HTML de 2026-12-16, o protótipo só desenha gráfico na conversa nesta resposta (`RESP` `/caixa\|semana/` → `grafico()`); metas, agenda, cobrança e atrasos respondem com texto ou lista, e "Vendas de dezembro" (`NOVO.rel`) é tabela em Artefatos. Nenhuma outra resposta ganha gráfico, porque o protótipo não mostra outra. O outro `grafico()` é o do painel Metas (linha 24), onde a tela viva abre o caixa por um atalho | 20, 29, 31, 63, 74 |
| 17 | Pausa: faixa e "pare" na conversa (499, 546, 620) | `PainelAoLado`, `PausaNaConversa` | feito: a pausa aparece na conversa com "Voltar a trabalhar" (#12595, UC-JUNICA-53; conferido no código em 2026-12-18) | 07, 08 |
| 18 | Tarefas: Com você, Com a Jana, agenda, rotinas (520-531) | `TarefasDaJana` | feito ("Você deixou para depois" no #12580; pedir tarefa no painel no #12581; Avisos da Jana no #12586; Sugestões da Jana no #12594) | 13, 22, 43, 44, 45, 52 |
| 19 | Detalhe da tarefa: ao vivo, Orientar, Assumir (532) | `TarefasDaJana`, `TarefaAoVivo`, `OrientarEAssumir` | feito: ao vivo só no trabalho longo (único que lê dados); Orientar e Assumir fora dele | 48 |
| 20 | Detalhe da decisão ao lado (533-537) | `<details>` na conversa, `TelasLigadas` | diferente de propósito (charter proíbe a decisão como aba); desde 2026-12-30, vários títulos ficam num botão "Ver os N títulos" com a lista ao lado. O protótipo não põe botão de título no cartão: diferença mostrada ao [W], que mandou fazer (UC-JUNICA-97) | 26 |
| 21 | Tela ligada / ficha (538) | `FichaAoLado`, `MolduraDoLado` | feito | 16-20, 30, 32 |
| 22 | Aprovar várias (540) | `DecisoesDoDia` | feito | 13 |
| 23 | Prontos e arquivos (541-542, 471) | `ArtefatosDaJana` | feito: lista com "Novo", Corrigir e versões, Pedir uma mudança, arquivo vira aba, o que a Jana monta na conversa entra ali, e o aviso "Terminei" abre o arquivo (#12635, #12639, #12641, #12672, #12663) | 54, 60, 61, 62, 66, 68 |
| 24 | Metas e caixa (543-544) | `PainelAoLado` | feito | 06, 20 |
| 25 | Ajustes: pausa, metas, o que faz sozinha, avisos, regras, jeito, memória, conexões (545-565) | `PainelAoLado` | feito pelo motor | 09, 10 |
| 26 | Ajustes › Plano / Jana Pro: uso do mês, "Conhecer o Jana Pro" (547-558) e o painel `pro()` (517-521) | `PlanoDaJana` | feito: o protótipo passou a ter o Plano da tela viva em 2026-12-18: franquia do servidor (`copiloto.pro_franquia`) com uso contra ela, comparativo dentro de Ajustes (o painel `pro()` saiu), sem "Testar 14 dias grátis", "Comprar mais" e "Ver equipe" | 49 |
| 27 | Abas, até 3 (204-221, 572-577) | `AbasDoLado` | feito | 23 |
| 28 | Divisa arrastável e guardada (186-195, 746-758) | `DivisaDoLado`, `divisa.ts` | dívida fechada em 2026-12-17 (ver § abaixo); forma em produção ainda por medir depois do deploy | — |
| 29 | Estreito: painel cobre, menu de um ícone (299-327, 519) | `TelaUnica.tsx` | feito | 08, 40 |
| 30 | Teclado: Esc fecha, foco volta (454, 708) | `TelaUnica.tsx` | feito | 24 |
| 31 | Voz (581-595) | `BotaoDeVoz` (ditado do navegador, Web Speech API) | feito: fala vai ao campo, a pausa envia, a resposta é lida; sem ditado no navegador, sem microfone. Sem "Ouvir" na abertura (linha 5) | 51 |
| 32 | Comandos no chat: "lembre que…", limite sozinha, pare/volte (612-624) | `comandosDoCampo.ts` (pare, volte, aprovar escrito); "lembre que…", lembrete, tarefa e o limite sozinha pela Jana → motor (`DegrausDeConfianca`) | parcial: comando e resposta viram mensagens na conversa (2026-12-18), sem guardar no servidor. "Pode cobrar até N sem me perguntar" pronto no servidor em 2026-12-18: o motor grava o degrau "Faz e me avisa" com o limite por título, responde o que passou a valer e como desfazer, só para o dono e só na empresa dele. O item "Criar uma regra" do "+" segue fora até [W] liberar no charter | 50, 78 |

## O que a tela viva tinha e o protótipo não mostrava

Atalhos Alt+Shift (UC-27), resumo da manhã recolhido, "Voltar à decisão" (UC-12), "Tela" e "Voltar à conversa" no celular (UC-40), rascunho da Jana com o Salvar na tela ao lado (UC-28, 32-39), ajustes dos módulos (UC-09, 10). Desde 2026-12-18 o protótipo desenha todas elas (decisão [W]: "primeiro corrija o protótipo com as melhorias"). O rascunho aparece no pedido novo de lona (Compras › Pedidos), e os módulos são dois de exemplo: Vendas, simples, e Produção, que mexe em estoque e pede "Sim, mudar".

## Divisa: medida em 2026-12-17 e corrigida

Medida com o `getBoundingClientRect` e o `getComputedStyle` nos dois lados, janela de 2560 px, tema escuro, produção biz=1 contra o protótipo servido do git. O lado do protótipo é a Jana dentro do sistema, `oimpresso.com.html` ("Oimpresso ERP — Chat", rota `jana-unica`, que monta o `jana-tela-unica.html` via `jana-unica-page.jsx`), como o [W] pediu em 2026-12-17: nela a área da conversa e do painel tem 2.300 px a partir de x=260, igual à produção. O HTML solto dá a mesma lista (500) e o mesmo registro (820), com 64 px a mais de área por causa do menu dele:

| Medida | Protótipo | Produção antes |
|---|---|---|
| Painel de lista (Tarefas) | 500 px (`clamp(300px,32%,500px)`) | 45% por padrão, 1.473 px com a medida guardada (64%) |
| Painel de registro (e decisão aberta ao lado) | 820 px (`min(50%,820px,100% - 360px)`) | a mesma porcentagem |
| Tela ligada | tudo menos 360 px de conversa (lido no JS, linha 751 da âncora; não medido) | a mesma porcentagem |
| Medida guardada | uma para tela ligada, outra para o resto | uma para tudo |
| Divisa | faixa de 13 px, pílula 4×36 px em `--text-dim`, 64 px e roxa no hover/foco/arraste, cursor `col-resize` | linha de 4 px na altura toda + caixa 12×24 com ícone, cursor `auto` |
| Fundo do painel | `--surface` (oklch .30) com borda de 1 px | transparente, sem borda |

Causa: a tela usava o `ResizablePanelGroup` do DS com tamanhos em porcentagem, e esta linha marcava "feito" sem medir. A correção troca pela divisa do protótipo (`DivisaDoLado` + `divisa.ts`, larguras por conteúdo, chaves `oimpresso.jana.divisa` e `oimpresso.jana.divisa.tela`) e põe o painel em `bg-card` com borda. Teste: `tests/js/jana-tela-unica-divisa.test.tsx`, com os números tirados do protótipo.

## Conversa e barra: design-diff em 2026-12-18

Sonda canônica do `scripts/design/design-diff.mjs` (a mesma nos dois lados), janela de 1280 × 800, tema escuro, produção biz=1 contra o protótipo servido do git (`oimpresso.com.html`, rota `jana-unica`, histórico fechado). O protótipo fica num shadow root: a sonda rodou com o `document` trocado por um que procura primeiro dentro dele. Papéis marcados com `data-dd` pelo texto de cada elemento. Veredito da máquina: 1 `DIVERGE (bug)` (título) e o resto `a classificar`; a classificação abaixo é a forma, e o protótipo manda nela (UI-0029).

| Elemento | Protótipo | Produção antes | Onda |
|---|---|---|---|
| Coluna da conversa | 760 px no centro (`.in{max-width:760px;margin:0 auto}`) | alinhada à esquerda, mensagens até 672 px | 1 |
| Campo | 760 × 46, padding 4, raio 12, sem sombra, texto 15 px | 988 × 58, padding 8, com sombra, texto 14 px | 1 |
| Fala da Jana | 15 px / 22,5 | 14 px / 20 | 1 |
| Avatar J | 24 px, raio 6, fundo de destaque cheio | 32 px redondo, destaque a 10% | 1 |
| Título da decisão | 18 px, 600, −0,01em | 16 px, 600 | 1 |
| Botões da decisão | 38 px, raio 8, 13,5 px; o primário em 600 | 36 px, raio 6, 14 px, 500 | 1 |
| Botões Tarefas, Artefatos, Ajustes | raio 8, 13,5 px | raio 12, 14 px | 2 |
| Ícones da barra e do campo | traço 1,8 | traço 2 | 2 |
| Item atual do menu (Jana) | fundo de destaque, texto claro, 500 | sem marca nenhuma | 3 |
| Cabeçalho de grupo do menu | 26 px, ícone com traço 1,6 | 27,75 px, traço 2 | 3 |

**Conferido em produção em 2026-12-18**, depois do deploy de #12754, #12755, #12757 e #12758 (mesma sonda, 1280 × 800, tema escuro): campo 760 × 46 em x=390 como no protótipo, raio 12, padding 4, sem sombra, texto 15 px · fala 15 px / 22,5 · avatar 24 px raio 6 em roxo cheio · título 18 px, −0,18 px · "Sim, mandar" 38 px, raio 8, 13,5 px, 600 · Tarefas raio 8, 13,5 px · barra sem borda · atalho Jana com `aria-current` e um só item marcado · contador do menu sem opacidade · anel sem `title` e com o cartão de uso ao passar o mouse. Com um título aberto: a aba fica na barra, as abas vão a 58%, o estado vira só a bolinha, tocar na aba leva o foco a `#jana-lado-conteudo` e "Esconder o painel" esconde, deixando a aba para reabrir. Resta 7 px: a fala começa em x=417 na produção e 424 no protótipo (a barra de rolagem da conversa desloca o centro); não corrigido. _(Fechado no #12763: ver a conferência seguinte, fala em x=424.)_

**Conferido de novo em 2026-12-18**, depois do deploy de #12763 e #12764 (mesma sonda, 1280 × 800, escuro): a fala começa em x=424, como no protótipo (a calha da rolagem ficou estável nos dois lados); ícones da barra e do campo com traço 1,8; o plano no rodapé do menu passou a `--sb-text` (o E2E de 1440 px passou 5/5 no axe, run 50351414818). As perguntas prontas não aparecem depois que a pessoa fala, como no protótipo.

Fora desta tela, só registrado: o texto principal sai de famílias de token diferentes (protótipo `--color-foreground` 0.965 · 240, produção o `--text` do cockpit 0.94 · 90), e o mesmo vale para a tinta do botão primário. É decisão do Design System, não da Jana.

**Foco do campo, calculado pelos tokens em 2026-12-19** (não é sonda: conversão OKLCH → sRGB dos valores de `resources/css/tokens/_generated-inertia-*.css`). O foco troca a borda de 1 px de `--color-border` para `--color-primary` (`focus-within:border-primary`). Contraste da borda de foco contra o que está ao lado: escuro 4,85:1 contra o `--color-card` do campo e 5,53:1 contra o `--color-background`; claro 5,15:1 e 5,15:1. Contra a própria borda de repouso: 4,18:1 (escuro) e 4,07:1 (claro). Passa o 3:1 do WCAG 1.4.11 nos dois temas, então não muda. A espessura de 1 px só falharia no 2.4.13 (AAA), que não é a meta. O protótipo faz o mesmo (`.campo:focus-within{border-color:var(--accent)}`).

Não medido ainda: comportamento e rede (D1), qual ícone é cada um (D3).

**Onda 4, medida em 2026-12-18** (janela de 2560 nos dois lados, tema escuro; produção biz=1 pelo Chrome, protótipo servido de `prototipo-ui/` com o CSS do DS carregado):

| Item | Protótipo | Produção | Resultado |
|---|---|---|---|
| Perguntas prontas no meio da conversa | somem depois que a pessoa fala (`falou`; clique num chip → 0 chips) | somem com mensagem da pessoa (`!hasUserMessage`) | igual; a linha anterior desta tabela estava errada |
| Resumo da manhã | `summary` com 46 px, borda de 1 px em cima e sem triângulo, herdados da regra genérica `details summary` (dos Ajustes), embora o comentário diga "como na tela viva" | 18,75 px, 12,5 px, roxo, com triângulo | o vazamento foi corrigido no protótipo (`.resumo summary` volta a `list-item`, sem altura mínima nem borda); agora 18,75 px, 12,5 px, triângulo |
| Fala até o resumo | 4 px (`.resumo{margin-top:4px}`) | 8 px (`gap-2` da `Fala`) | produção com `-mt-1`, 4 px |
| Os "7 px" da fala | fala 34 px à direita do campo | fala 34 px à direita do campo | sem diferença a 2560; a 1280 já fechado pelo #12763 (fala em x=424 nos dois, conferido no #12770) |

Sobra pequena, não corrigida: o `summary` mede 104 px no protótipo e 117 px na produção.

**Lista de assuntos, medida em 2026-12-30** (sonda do `design-diff.mjs`, 1280 × 800, escuro, lista aberta, 20 papéis presentes nos dois lados, duas leituras com 1,2 s de intervalo). De um lado o protótipo servido do git (`origin/claude/jana-financas-sem-perguntas`, `c112d34521`) com o CSS do Design System; do outro a `TelaUnica` do PR com o CSS do app, montada **fora do menu do ERP** e com dados fictícios. Não é medida de produção: falta conferir depois do deploy.

| Elemento | Protótipo | Tela | Resultado |
|---|---|---|---|
| Lista | 248 × 754, padding 8, borda direita de 1 px, fundo `--surface` | igual | igual |
| Busca | 189 × 34, raio 8 | era 193 e raio 12 | corrigido, igual |
| Botões do filtro e do + | 28 e 34 px, raio 8 | raio 6 | corrigido, igual |
| Dia | padding 10 × 8 × 3, 12,5 px, 500 | igual | igual |
| Linha | 32 px de altura, padding 4 × 8, raio 8 | raio 12 | corrigido, igual |
| Título | `--fs-4`, 600 na nova, apagado na adiada e na concluída | igual | igual |
| Marca de estado | centro a 25 px da borda; ícone de 17 px, bolinha de 8,4 px pintados | 15 e 9,2 px, em outra posição com a rolagem | corrigido: 17 e 8,2 px, mesma posição |
| Traço dos ícones | 1,8 | 2 | corrigido, igual |
| Cores dos estados e da importância | `--warn`, `--pos`, `--neg` e os matizes 195, 250 e 340 | variantes mais apagadas | corrigido, igual (também na legenda do filtro) |
| Divisa | 7 px, da altura da lista | igual | igual |

Fica diferente, de propósito ou fora desta tela: a tinta do texto (0,965 · 240 no protótipo, 0,94 · 90 na tela) é a família de token já registrada acima, decisão do Design System; fonte e padding dos dois botões da busca não aparecem, porque eles só têm ícone. A lista cede largura antes de a conversa ficar com menos de 420 px, como no protótipo; com o painel aberto a tela reserva 660 px, e o protótipo só 420.

**Dica dentro do campo, medida em 2026-12-31** (sonda do `design-diff.mjs`, duas leituras com 1 s de intervalo, escuro, 1280 × 800 e 375 × 812 com toque). De um lado o protótipo do git no shell (`oimpresso.com.html`, rota `jana-unica`); do outro o `JanaAssistantUiChat` do PR com o CSS do app, montado **fora do menu do ERP**. Não é medida de produção; a conferência depois do deploy está no fim deste bloco. A sonda avisou `NÃO MEDI` para `oficina-fila.css`, folha vazia do shell do protótipo que não entra na shadow root da Jana.

| Elemento | Protótipo | Tela | Resultado |
|---|---|---|---|
| Perguntas acima do campo | não há | não há | igual |
| Texto da dica em Tudo | "Como está o caixa da semana?" | igual | igual |
| Botão da dica, computador | "Tab", 38,2 × 24, raio 6, 12,5 px, borda de 1 px, margem de 4 px | igual | igual |
| Botão da dica, celular | "Usar", 49,9 × 40, 13,5 px | era 12,5 px | corrigido, igual |
| Campo vazio, computador | 760 × 46, texto de 36 px de altura | igual | igual |
| Tab com a dica | preenche, foco fica no campo, cursor no fim (28), nada enviado | igual | igual |
| Segundo Tab | o foco sai do campo (Enviar) | o foco sai do campo (microfone, que o navegador da medida não deu ao protótipo) | igual |
| Apagar o texto | a dica volta | igual | igual |
| Shift+Tab | vai para o "+" | igual | igual |
| Dica maior que o campo | uma linha, com reticências | era cortada sem reticências | corrigido, igual |
| Cor da dica | cinza padrão do navegador, `rgb(117,117,117)` | `--muted-foreground`, 0,74 · 240 | diferente: a tela fica com o token do sistema, que se lê melhor no escuro |

Já eram diferentes antes desta mudança, e ficam: aviso da IA com 11 px (12,5 no protótipo); ícones de 16 px (18); no celular, campo de 343 × 50 com texto de 15 px (351 × 52 e 16 px). Depois do Tab no celular a tela mostra a frase inteira em duas linhas (57 px), porque o campo dela cresce com o texto; o do protótipo tem uma linha só.

Conferida em produção em 2026-12-31, depois do deploy do #13815 (Chrome do [W], escuro, nada enviado). No computador, o primeiro Tab preenche a dica com o cursor no fim (28), o segundo leva o foco ao microfone, e apagar o texto traz a dica de volta. Em 375 px (a própria página numa moldura de 375 de largura, não um aparelho de verdade), o botão diz "Usar", 49,9 × 40 e 13,5 px, como no protótipo; o toque preenche e mantém o foco, sem rolagem lateral. Dicas dos assuntos: Produção, Vendas e Chamados mostram a sua; Cobrança e Contas e notas ficam sem dica. Teclado virtual e leitor de tela não foram conferidos em aparelho.

**Cartão da decisão, 2026-12-31** (pedido [W]: "melhorar o design dos cards"). Protótipo e tela mudaram juntos: caixa de 1 px, raio 12 e padding 16; título e valor no alto, 18 px; quem recebe em linha própria acima da mensagem, com divisa de 1 px; mensagem em `--fs-4`; registros à direita dos botões (só na tela: o protótipo os mostra em Ver detalhes); "faltam N" fora da caixa. Conferido só por foto do componente com dados fictícios (1000 px claro e escuro, 375 px escuro, sem rolagem lateral). Não medido com a sonda nem em produção.

## Para fechar este inventário

Cada linha vira `igual` / `diferente` só com a sonda nos dois renders (skill `comparar-design-prod`). Até lá, "igualado" não pode ser afirmado.
