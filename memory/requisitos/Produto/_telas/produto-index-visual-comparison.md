---
id: requisitos-produto-telas-produto-index-visual-comparison
slug: inventory-produto-index-visual-comparison
title: "Produto — Comparativo visual da tela Lista de produtos"
type: visual-comparison
module: Inventory
status: approved
date: 2026-05-15
# canon_reference: o path abaixo foi removido em 2026-05-20, 1070e3759b7
canon_reference: prototipo-ui/prototipos/produto-cockpit/produto-cockpit-page.jsx _(removido em 2026-05-20, 1070e3759b7)_
blade_source: resources/views/product/index.blade.php
inertia_target: resources/js/Pages/Produto/Index.tsx
approved_by: pending_wagner_screenshot_approval
generated_retroactively: false
pattern_reuse: true
# blueprint_cowork: o path abaixo foi removido em 2026-05-20, 1070e3759b7
blueprint_cowork: prototipo-ui/prototipos/produto-cockpit/ _(removido em 2026-05-20, 1070e3759b7)_
---

# Comparativo visual — Lista de produtos (`/products`)

> ## ⚠️ 2026-10-11 — a tela foi refeita; a âncora agora é `prototipo-ui/cowork/Felipe/produto-blade.jsx` (vista `lista`)
>
> O texto abaixo desta seção descreve a v2 de **cards** (âncora `produto-cockpit`, removida em
> 2026-05-20) e fica como histórico. A lista atual segue o charter v3 (#9118): dados #9119, tela
> #9124, menu ligado #9125, indicadores #9127, aba de estoque #9129, painel de detalhe #9131/#9132.
>
> **Medição 2026-10-11** — `scripts/design/design-diff.mjs`, a MESMA sonda nos dois lados, tema
> escuro, 1593px: produção `https://oimpresso.com/products` (biz 1) × espelho
> `cowork/Felipe/oimpresso.com.html` rota `prod-lista`. Papéis: KPI = filhos de `produto-kpis`,
> título = `h1`, filtros = `.pb-fld` de `produto-filtros`, linha = 1ª de `produto-tabela`.
>
> | Medida | Produção | Protótipo | Veredito |
> |---|---|---|---|
> | KPI: quantidade, alinhamento, cor, valor 22px | iguais | iguais | IGUAL |
> | Cor do botão principal | igual | igual | IGUAL |
> | Preço de compra / de venda | mono 12px | normal 13px | **corrigido** (sem mono) |
> | Botão "Ações" da linha | 14px | 12px | **corrigido** (12px) |
> | Título | 22px / 600 | 19px / 700 | mantido — decisão [W] D-PH-0923 (h1 600 em todas as telas, `PageHeader`) |
> | Linhas da área de filtros | 3 | 2 | não é defeito — a empresa medida tem 2 filtros de módulo (Modelo do dispositivo, WooCommerce) que também existem na lista Blade |
> | Coluna Imagem | imagem padrão | marcador "IMG" | lido em 2026-10-11 como dado; **reclassificado como defeito por [F] em 2026-10-14 e corrigido** (UC-PIDX-22: o servidor manda `null` quando não há foto, e a tela mostra o "IMG") |
> | Coluna Categoria | 1 linha | 2 linhas | não é defeito — a 1ª linha medida não tem categoria; a subcategoria aparece quando existe |
> | Larguras declaradas (`<col>`), checkbox como botão | sim | não | produção à frente, não é defeito |
>
> Não medido NAQUELA rodada: toolbar, abas e rodapé da lista (a sonda cobria KPI, título, filtros e a
> 1ª linha da tabela). Foram medidos em 2026-10-12 — tabela logo abaixo. O painel de detalhe foi
> medido em 2026-10-11 (noite, horário de Brasília) — seção seguinte.
>
> ### Funções da lista — medido em 2026-10-12 (produção biz 1, pelo DOM e por clique)
>
> Inventário tirado do protótipo (`TelaLista`, `ListaProdutos`, `MenuColunas`, modais e `PaletaProduto`)
> e conferido na tela em produção **pelo que a tela faz**, não pelo rótulo.
>
> | Item do protótipo | Produção em 2026-10-12 | Veredito |
> |---|---|---|
> | Cabeçalho: contexto, "Atualizado", Baixar Excel, Novo produto | presentes | IGUAL |
> | Filtros (7 + "Não para venda"), recolher, chips "Filtrando por", "Limpar tudo" | presentes (+ 2 filtros de módulo) | IGUAL na presença — **o chip não foi medido**. Em 2026-11-24 (produção, `/products?type=variable`, escuro) o chip era o `Badge` cinza do app: fundo `oklch(0.235)` quase da cor da faixa, texto branco 12px, sem borda, 22px, "Tipo: Variável" numa linha; o DS pede fundo `accent 12%`, texto na cor de destaque 11,5px, borda `accent 32%`, 24px, rótulo em negrito e valor separado. **Defeito — corrigido em 2026-11-25** no `FilterChip` compartilhado (`shared/PageFilters`), com rótulo e valor separados na lista |
> | Abas com contagem, busca com atalho `/`, atalho `n`, densidade, menu de colunas | presentes | IGUAL |
> | Coluna "Campo personalizado" | aparece quando a empresa deu nome ao campo (até 7) | não é defeito — dado |
> | Ordenar clicando no cabeçalho | cabeçalho era texto puro; o clique não fazia nada | **defeito — corrigido** (UC-PIDX-13) |
> | Arrastar a borda da coluna para redimensionar | não existia em 2026-10-12 (larguras fixas); **feito em 2026-10-13** (UC-PIDX-16), com a regra do `DataGrid` do DS (alça 7px, piso 48px, Ação e Imagem fixas, sem alça na última) | feito |
> | Botão "Cadastro rápido" | não existia em 2026-10-12; **entrou em 2026-10-12** (UC-PIDX-14), com "Gerenciar estoque" e locais (2+) a mais que o protótipo, por decisão [F] | feito |
> | Menu da linha: 13 ações | 10 presentes em 2026-10-12; **11 em 2026-10-13**, com "Dados fiscais (NCM/CFOP)" (UC-PIDX-17, abre o painel na aba Fiscal) | "Transferir entre locais" **entrou em 2026-11-24** (UC-PIDX-52): abre a transferência de estoque com o produto como "Adicionar", antes da requisição (US-ESTOQUE-001); "Usar em uma OS" saiu por decisão [F] 2026-10-11 |
> | Estoque inicial em janela | abria a página de estoque inicial em 2026-10-12; **virou janela em 2026-10-13** (UC-PIDX-15), com tudo o que a tela Blade tem (variações, várias linhas, data, observação, segunda unidade) | feito |
> | Barra de seleção (6 ações + limpar), com confirmação | presente (+ WooCommerce Sync) | IGUAL |
> | Lista vazia, destaque de inativo e de estoque baixo, "Exportar filtrados" | presentes | IGUAL |
> | `Ctrl+K` com as telas do módulo e ir a um produto | `Ctrl+K` abria a busca geral de tarefas até 2026-11-24; **feito em 2026-11-24** (UC-PIDX-51): telas do grupo Produtos do menu lateral (com a permissão de cada uma) e busca de produto por nome/SKU | feito; Vitest com o `AppShellV2` real, não medido na tela |
> | Indicadores "Abaixo do alerta" e "Inativos" clicáveis (item 2.1, no protótipo desde 2026-11-03) | eram leitura até 2026-11-03; **feito em 2026-11-03** (UC-PIDX-35), com o tile de filtro do DS nos dois e as outras duas placas de leitura | feito, lido no código, não medido na tela |
> | Saldo de cada cor e tamanho na lista (D7, no protótipo desde 2026-11-04) | só "N variações" na célula Produto até 2026-11-04; **feito em 2026-11-04** (UC-PIDX-37): "N variações" sob o saldo abre o painel com cada variação, SKU, saldo e total, no gesto do saldo por local do catálogo | feito; protótipo conferido no navegador, tela lida no código e no Vitest |
> | Separado para vendas e livre na coluna Estoque (D5 · CV4, no protótipo desde 2026-11-04) | não existia até 2026-11-04; **feito em 2026-11-04** (UC-PIDX-38): duas linhas curtas abaixo do saldo, "N separados" e "N livres", porque a frase inteira não cabe na coluna; a frase vai no title | feito; protótipo conferido no navegador, tela lida no código e no Vitest |
> | Saldo em rolos e m² (CV2, no protótipo desde 2026-11-04) | não existia até 2026-11-04; **feito em 2026-11-04** (UC-PIDX-39): "N × Rolo + resto" abaixo do saldo, pela subunidade cadastrada | feito; protótipo conferido no navegador, tela lida no código e no Vitest |
> | Quantos kits dá para vender, no painel do kit (no protótipo desde 2026-11-04) | não existia até 2026-11-04; **feito em 2026-11-04** (UC-PIDX-40): tabela por local com kits e o componente que limita, na aba Composição | feito; protótipo conferido no navegador, tela lida no código e no Vitest |
> | Giro de 90 dias e últimas compras, na aba Estoque do painel (no protótipo desde 2026-11-05) | não existia até 2026-11-05; **feito em 2026-11-05** (UC-PIDX-41): linha "Vendido nos últimos 90 dias" e tabela "Últimas compras" | feito; tela lida no código e no Vitest |
> | Filtro "Falta NCM", só para quem emite nota (no protótipo desde 2026-11-06) | não existia até 2026-11-06; **feito em 2026-11-06** (UC-PIDX-42): caixa nos filtros, chip "Falta NCM" e o card de Saúde fiscal abrindo a lista filtrada | feito; tela lida no código e no Vitest |
> | "Informar NCM" na barra de selecionados (no protótipo desde 2026-11-06) | não existia até 2026-11-06; **feito em 2026-11-06** (UC-PIDX-43): diálogo com o NCM, confirmar só com 8 dígitos | feito; tela lida no código e no Vitest |
> | Filtro "Uso" (Para vender, Material, Serviço) (no protótipo desde 2026-11-06) | não existia até 2026-11-06; **feito em 2026-11-06** (UC-PIDX-44): campo "Uso" nos filtros e chip "Uso: …" | feito; tela lida no código e no Vitest |
> | "Excluídos" na Situação e "Restaurar" no menu da linha (no protótipo desde 2026-11-06) | não existia até 2026-11-06; **feito em 2026-11-06** (UC-PIDX-45): excluir guarda o produto, "Restaurar" o devolve | feito; tela lida no código e no Vitest |
> | Aviso "Você veio de… / Voltar e usar" | não existia até 2026-11-24; **feito em 2026-11-24** (UC-PIDX-53): aviso na lista, com volta levando o produto escolhido (painel aberto ou um marcado). Nenhuma tela manda para cá ainda — Nova venda, Orçamento e OS entram cada uma no seu PR | feito na lista; sem origem ligada, não aparece |
> | Aba Relatório: linhas por página (10/25/50/100) | fixo em 25 até 2026-10-13; **feito em 2026-10-13** (UC-PIDX-18) com as opções da lista Blade (25 … 1000, Todos), mantendo Anterior/Próxima | feito, com opções diferentes de propósito |
> | Aba Relatório: lucro potencial em verde | cor comum do texto até 2026-10-13; **feito em 2026-10-13** (UC-PIDX-18): verde se positivo, vermelho se negativo, total sem cor | feito |
> | Aba Relatório: a busca da lista filtra o relatório | não filtra | de propósito — a aba Blade também não usava a busca (UC-PIDX-08) |
> | Lista inteira na grade, sem páginas | paginada no servidor, com "Mostrar N por página" | produção à frente |
>
> Lição da medição: o 1º clique na caixa de seleção foi simulado por script e a barra não apareceu;
> com clique de verdade ela aparece completa. Clique simulado em componente Radix não é medida.
>
> ### Painel de detalhe — medido em 2026-10-11 (mesma sonda nos dois lados, tema escuro, 1593px)
>
> Produção `https://oimpresso.com/products?ver=1817` (biz 1) × espelho `cowork/Felipe/oimpresso.com.html`
> rota `prod-lista`, `DetalheDrawer`. A sonda lê caixa, tipografia e cor **computadas** de cada papel
> (raiz, selos, título, subtítulo, fechar, abas, corpo, campos, imagem, rodapé) — nunca classe.
>
> **Causa da maioria das diferenças (medida, não deduzida):** o `<Sheet>` abre num portal no `<body>`,
> fora do `.cockpit`. Dentro do painel `--text`, `--text-mute`, `--border`, `--accent`, `--surface` e
> `--font-sans` vinham **vazios** (`getComputedStyle(...).getPropertyValue`), enquanto na lista, dentro do
> `.cockpit`, todos resolvem. Conserto: o painel passa a montar **dentro do `.cockpit`** (prop
> `container` do `Sheet`), e os tokens da fundação chegam sozinhos — nenhum é redefinido.
>
> A 1ª tentativa foi um CSS à parte repondo os tokens no painel (o padrão legado do Financeiro,
> `fin-cowork.css` Onda 22b). O `foundation-guard` reprovou, com razão: token só se define na
> fundação (ADR UI-0013). Medido em produção antes de trocar: movendo o painel aberto para dentro
> do `.cockpit`, a posição e o tamanho ficam idênticos (773, 0, 820×863), a fonte vira IBM Plex,
> `--text`/`--border` resolvem, e o fundo escurecido segue cobrindo o menu lateral.
>
> | Medida | Produção antes | Protótipo | Depois do conserto |
> |---|---|---|---|
> | Fonte | `ui-sans-serif` | IBM Plex Sans | IBM Plex Sans |
> | Cor do texto | `oklch(0.965 0.004 240)` | `oklch(0.94 0.005 90)` | igual ao protótipo |
> | Rótulo dos campos | cor cheia do texto | `oklch(0.67 0.005 90)` | igual ao protótipo |
> | Selo do tipo | sem fundo, sem cor | fundo `oklch(0.33 0.09 295)`, texto `oklch(0.7 0.15 295)` | igual ao protótipo |
> | Fundo do painel | `oklch(0.26 0.006 240)` | `oklch(0.30 0.008 240)` | igual ao protótipo |
> | Borda acima do rodapé | cor do texto (branca) | `oklch(0.34 0.008 240)` | igual ao protótipo |
> | Linha das tabelas | sem borda | 1px `oklch(0.31 0.008 240)` | igual ao protótipo |
> | Aba ativa | traço na cor do texto, sem fundo | traço `oklch(0.7 0.15 295)`, fundo `oklch(0.33 0.09 295 / 0.5)` | igual ao protótipo |
> | Faixa das abas | sem fundo, sem linha | fundo `oklch(0.26 0.006 240)`, linha 1px | igual ao protótipo |
> | Cabeçalho | um bloco de 110 | faixa de selos + fechar (57) e bloco do título (76) | estrutura do protótipo |
> | Subtítulo | 14px | 12,5px | 12,5px |
> | Fechar | 44×44, cor cheia | 28×28, raio 6, esmaecido | 28×28, raio 6, esmaecido |
> | Rodapé | botões à esquerda, 32 de altura, 14px | à direita, 30 de altura, 12,5px | à direita, 30, 12,5px |
> | Títulos de seção nas abas | não havia (só `caption` oculto) | 11px / 700, maiúsculas, esmaecido | iguais ao protótipo |
> | Caixa da imagem sem foto | não aparecia | moldura 168 com texto | moldura 168 com "Sem imagem" |
> | Variação de produto único | "DUMMY" | "Padrão" | "Padrão" |
> | Largura, grade de 3 colunas, vãos, tamanho dos campos, ordem das abas | iguais | iguais | IGUAL |
>
> **As colunas "Depois" de fonte, cor do texto, rótulo, selo, borda do rodapé e aba ativa foram
> medidas** em produção com o painel movido para dentro do `.cockpit` (só no navegador da medição).
> As medidas da moldura (faixa do topo, fechar, subtítulo, faixa das abas, rodapé à direita) são
> classes novas na tela e **só se confirmam depois do deploy**. O mecanismo (montar dentro do
> `.cockpit`), os títulos, "Sem imagem" e "Padrão" estão no teste de componente
> `tests/js/produto-painel-detalhe.test.tsx`.
>
> **Ficam diferentes do protótipo, de propósito ou por dado:**
> - Texto das abas: a aba ativa usa a cor de texto do `PageHeaderTabs` (`oklch(0.965 0.004 240)`), que é o
>   componente das abas do app inteiro; mudar ali muda todas as telas. Não é decisão desta tela.
> - Texto do botão principal: escuro em produção, branco no protótipo — é o `Button` do Design System.
> - (2026-10-14) A caixa "Sem imagem" não aparecia em produção para produto sem foto: o servidor mandava a imagem genérica `/img/default.png`. Corrigido no UC-PIDX-22 (`imagem = null`).
> - Texto da caixa sem foto: "Sem imagem" (o protótipo traz a dica de envio "1:1, até 5 MB", que num
>   painel só de leitura afirmaria algo que a tela não faz).
> - Aba Fiscal: a produção mostra as colunas fiscais reais do cadastro (CFOP dentro/fora, CST…); o
>   protótipo tem um conjunto menor e um botão "Abrir no módulo Fiscal". Em 2026-10-13 entrou o
>   "Tipo de imposto na venda" (UC-PIDX-19). **2026-10-15 (UC-PIDX-25), pedido de [F]: os três itens abaixo
>   entraram**, sem inventar o que não existe — a origem aparece como o valor que a nota usa (`0 —
>   Nacional`, fixo nas duas emissões) com o aviso de que é o mesmo para todos; o texto de ajuda é o
>   do protótipo, corrigido onde ele afirmava o que a emissão não faz; e "Abrir no módulo Fiscal"
>   leva à Tributação do NfeBrasil com o produto no simulador (UC-NFTR-29), só para quem tem o
>   módulo Fiscal no pacote e a permissão (a 1ª versão checava o pacote do NfeBrasil e não aparecia;
>   corrigido no mesmo dia). O registro abaixo fica como era em 2026-10-13. **Não feitos, com motivo medido:** "Origem da
>   mercadoria" (o campo não existe no cadastro nem no banco), "Abrir no módulo Fiscal" (não há
>   tela fiscal por produto) e o texto de ajuda (o do protótipo chama de serviço todo produto sem
>   NCM, o que é falso para cadastro incompleto).
> - Aba Estoque: o protótipo tem 3 indicadores (estoque atual, valor pelo custo, valor pela venda) e
>   um botão "Transferir" por linha. Os **indicadores entraram em 2026-10-12** (UC-PIDX-12): a soma das
>   linhas do relatório de estoque do produto, feita no servidor. A legenda do custo é "pelo preço pago
>   nas compras" (o protótipo diz "preço de compra padrão", que não é a conta do relatório). O
>   "Transferir" segue **não feito**: vira a requisição de transferência combinada com [F] em 2026-10-11.
> - "Gerar OP" no rodapé de composição: **não feito** (medido em 2026-10-13). A Fabricação produz por
>   receita de uma variação (`MfgRecipe`); composição não é receita, e não há tela de destino para
>   "nova OP a partir da composição".
> - Aba Composição e imagens — **entraram em 2026-10-14** (UC-PIDX-20): a linha "Total líquido" e o
>   preço de venda da composição do protótipo, e o que a janela "Ver" da Blade mostrava e o painel
>   não: as colunas de preço de cada item e as imagens das variações. As colunas da Blade ficam numa
>   tabela à parte ("Preços dos itens") e as imagens numa seção abaixo: medido em produção, a tabela
>   com todas as colunas teria 973 px num painel de 779 px. O preço da composição sai sem e com
>   imposto (o protótipo mostra sem, a Blade com).
> - Produto que não controla estoque — **entrou em 2026-10-14** (UC-PIDX-21): a aba Estoque aparece
>   com o aviso, como no protótipo (antes a aba sumia). O texto fica só em "Este produto não gerencia
>   estoque.": o protótipo traz o nome da coluna (`enable_stock = 0`) e afirma que serviços e
>   composições entram assim, o que não vale para composição com estoque ligado no cadastro.
>
> ### Painel de detalhe — 2ª medição, 2026-10-14 (todas as abas, mesma sonda nos dois lados)
>
> Tema escuro, 1593px. Protótipo `cowork/Felipe/oimpresso.com.html` rota `prod-lista`, produto
> "Adesivo de recorte — vinil colorido" × produção biz 1, produto "Broca" (os dois variáveis, com
> estoque, ativos). `produto-blade.jsx` do espelho conferido igual ao do Cowork vivo antes de medir.
> A sonda acha cada papel pelo texto (as classes diferem) e lê o estilo calculado de topo, abas,
> títulos, campos, cartões, tabelas, botões e rodapé, em cada aba.
>
> **Corrigido (grupo A, mesmo dia):**
>
> | # | Onde | Protótipo | Produção antes |
> |---|---|---|---|
> | A1 | Altura de linha do painel | 1,45 | 1,5 (cada linha 0,5–1px mais alta) |
> | A2 | Títulos de seção | altura de linha 1,2 (13px) | 1,5 (17px) |
> | A3 | Faixa das abas | 39px | 36px |
> | A4 | "Abrir histórico de estoque" | 26px de altura, 11,5px | 32px, 14px |
> | A5 | Aba Estoque: tabela → texto → botão | 10px e 16px | 12px e 12px |
>
> Medido antes de publicar, aplicando as cinco mudanças no painel aberto em produção (só no navegador
> da medição) e rodando a sonda de novo: as cinco diferenças somem e as posições da aba Estoque
> batem com o protótipo (faixa 133–172, tabela→texto 10px, texto→botão 16px, botão 26px).
>
> **Ficam, por vir de componente usado no app inteiro (decisão [W]/[F], não desta tela):** contador
> da aba (fundo e altura — `PageHeaderTabs`), texto do botão principal (branco no protótipo),
> fundo dos botões de contorno (sólido × translúcido) e cor do texto do "Fechar" (cinza × normal) —
> `Button` do Design System.
>
> **Botões do rodapé — ajustados só neste painel em 2026-10-14 (decisão [F]):** o texto do "Editar
> produto" passa a branco (`rgb(255,255,255)`, `text-white`), o fundo de "Comprar", "Preços por grupo" e
> "Imprimir" passa a sólido (`var(--surface)` = `oklch(0.3 0.008 240)`) e o texto do "Fechar" a
> esmaecido (`var(--text-dim)` = `oklch(0.72 0.005 90)`), com os estados de passar o mouse do
> protótipo (`.os-btn`). O `Button` do DS não muda. Medido em produção antes de publicar, aplicando os
> mesmos valores por estilo inline no painel aberto. ⚠️ Lição da medição: com a aba do navegador em
> segundo plano a `transition-all` do botão não avança, e o estilo calculado devolve o valor antigo
> por segundos — desligue a transição no elemento antes de ler.
>
> **Abas — ajustadas só neste painel em 2026-10-14 (decisão [F]):** texto da aba ativa
> `var(--text)` = `oklch(0.94 0.005 90)` (era `oklch(0.965 0.004 240)`), das inativas `var(--text-dim)`
> = `oklch(0.72 0.005 90)` (era `oklch(0.74 0.008 240)`) e fundo do contador inativo `var(--border-2)` =
> `oklch(0.31 0.008 240)` (era `oklch(0.23 0.006 240)`), como no `.cli-moduletopnav-tab` do protótipo.
> O fundo do contador vem de estilo inline do `PageHeaderTabs`, que classe não vence; por isso o
> componente ganhou a opção `tone="prototype"`, que só este painel liga — sem ela, todas as outras
> telas seguem com as cores do DS (casos no `pageHeaderTabsFidelity.spec.tsx`, com controle).
>
> **3ª medição, 2026-10-15 (tema escuro, produto variável com 4 variações, mesma sonda):** depois dos
> dois ajustes acima, botões, abas, contadores (ativo e inativo), rótulos, valores, selo do tipo,
> caixa "Sem imagem", tabelas e cartões da aba Estoque batem com o protótipo. Sobrou uma diferença:
> o **corpo do painel** (a área com os dados, entre a faixa das abas e o rodapé) não tinha fundo
> próprio e herdava o `--surface` = `oklch(0.3 0.008 240)` do cabeçalho; no protótipo ele é
> `--bg-2` = `oklch(0.23 0.006 240)`, e é isso que destaca os cartões e a caixa "Sem imagem". Corrigido
> com `bg-[var(--bg-2)]` no corpo (nenhuma regra fora de `@layer` pinta esse elemento — conferido no
> navegador). Ficam como estão, por serem mínimos: o fundo escurecido atrás do painel (preto a 50% em
> produção, `oklch(0.15 0 0 / 0.45)` no protótipo) e a sombra do painel.
>
> **2026-10-15 — linha entre a faixa do código e o título ([F]):** no protótipo a faixa do código +
> selo + fechar é a do `Drawer` do DS, com `border-bottom: 1px solid var(--border)` (medido no espelho,
> PRD-0009: faixa 57px com borda `oklch(0.34 0.008 240)`, título logo em seguida). Em produção a
> faixa (`TOPO` em `PainelDetalhe.tsx`) não tinha borda e compensava com 15px embaixo. Corrigido:
> 14px + borda de 1px, mesma altura de 57px. A medição de 2026-10-11 registrou a estrutura
> ("faixa de selos + fechar (57) e bloco do título (76)") mas não a borda.
>
> **De propósito ou por dado:** "Transferir" por local (espera a requisição de transferência);
> campos da aba Fiscal; coluna "Variação" no estoque de produto variável; Prateleira sem cadastro
> mostra o aviso, como a Blade, em vez de uma linha por local com "—"; e diferenças de conteúdo
> (subtítulo, foto, grupos de preço, nome longo de variação). As abas do protótipo usam a fonte Arial
> porque os botões dele não herdam a fonte do sistema — defeito do protótipo, não copiado.
> **Não medido:** aba Composição em produção (a empresa de teste não tem produto composto), tema
> claro, estados de passar o mouse e de foco.
>
> ### 2026-10-26 — decisões do [F] na âncora: o protótipo mudou, a produção ainda não
>
> O [F] comentou a âncora (`prototipo-ui/cowork/Felipe/produto-blade.jsx`) e, na conversa do mesmo
> dia, fechou a regra do imposto: aparece por relevância, não por permissão. O protótipo mudou no PR
> #9925. A produção foi **lida no código** do `main` em 3886121, não medida na tela.
>
> | Item | Protótipo depois do #9925 | Produção em 2026-10-26 | O que falta |
> |---|---|---|---|
> | "Comprar" (menu Ações e rodapé do painel) | não existe | aparecia com `purchase.create` (`AcoesProduto.tsx:74`, `PainelDetalhe.tsx:710`) | **feito** junto com o UC-PIDX-11 reescrito |
> | "Gerar OP" (rodapé do painel) | não existe | nunca existiu | nada; a pendência registrada em 2026-10-13, acima, deixa de existir |
> | Preço de venda na lista | com o imposto do produto, como a produção (o protótipo mostrava sem) | com imposto (`ProductController.php:408`, `sell_price_inc_tax`) | nada |
> | Aba Dados | "Preço de venda" primeiro; com imposto, também o preço sem imposto, o imposto aplicável e a frase de que o preço já o inclui | sem preço; "Imposto aplicável" e "Tipo de imposto na venda" sempre (`PainelDetalhe.tsx:386-387`) | **feito** com o UC-PIDX-19 reescrito |
> | Tabelas de Variações e Composição | sem imposto, uma coluna de preço; com imposto, "sem imposto" e "com imposto" | sempre as duas colunas, com "(excl.)" e "(incl.)" (`PainelDetalhe.tsx:436-440,507-508,546-549`) | rótulos **feitos** junto com o UC-PIDX-11; coluna única **feita** com o UC-PIDX-19 (decide pelos valores: uma coluna quando sem e com imposto são iguais) |
> | Aba Fiscal e "Dados fiscais (NCM/CFOP)" do menu | só em empresa que emite nota; a aba começa dizendo se o produto está pronto para nota | sempre (`PainelDetalhe.tsx:314`, `AcoesProduto.tsx:77`) | **feito** (UC-PIDX-17 e 25): o servidor manda `contexto.emite_nota`, com o mesmo teste de pacote do botão "Abrir no módulo Fiscal" |
> | Coluna e filtro Imposto da lista | só se a empresa tem alíquota; a coluna nasce desligada | sempre (`colunas.tsx:213`, `FiltrosLista.tsx:85`) | **feito** (UC-PIDX-34) |
> | Coluna Imposto nos dois exports | segue a coluna; Compra e Venda com imposto, como a grade | "Imposto" sempre (`ProductController.php:1086`; `app/Exports/ProductsExport.php`) | CSV **feito** (UC-PIDX-34); o "Baixar Excel" é o arquivo de reimportação da Blade, e mexer nele é decisão à parte |
>
> Sem conflito com o Non-Goal "Função a menos que a lista Blade": nada do que a Blade mostra deixa de
> existir na tela nova. **Descartado no mesmo dia:** esconder o imposto por permissão
> (`fiscal.access`), que chegou a ir para o protótipo neste PR. Escondia de quem vende um dado que a
> nota imprime, e deixava a tela nova mostrar menos que a Blade.
>
> **Medido no protótipo** (Playwright, 1440px, Tweaks "papel", "empresa emite nota" e "empresa tem
> alíquota"), produto "Vinil adesivo brilho" (ICMS 18% sobre o preço sem imposto):
> - Administrador e Balcão veem o mesmo: o preço de venda com os 18% somados, igual na lista, no CSV
>   e na aba Dados; na aba Dados também o "Preço sem imposto" e "Imposto aplicável ICMS 18% ·
>   exclusivo"; tabela de Variações com as duas colunas; aba Fiscal com "Pronto para nota".
> - Produto sem imposto ("Ilhós metálico nº 12"): só "Preço de venda" na aba Dados e uma coluna de
>   preço na tabela.
> - Empresa que não emite nota: sem aba Fiscal e sem "Dados fiscais" no menu.
> - Empresa sem alíquota: sem filtro e sem opção de coluna Imposto (11 opções no menu, não 12), CSV
>   sem a coluna, preços iguais ao sem imposto.
> - Serviço sem NCM ("Instalação em fachada"): "Sem NCM — a nota sai com o NCM padrão da empresa".
> - 0 erro no console nos quatro cenários.
>
> ### 2026-11-23 — 3ª medição da gaveta e das peças flutuantes da lista ([F] pediu "verifica se todas as gavetas e design estão de acordo")
>
> Mesma sonda nos dois lados (`design-diff.mjs --probe`), tema escuro, 1440px. Produção
> `https://oimpresso.com/products` (empresa 1, papel Operacional), produto variável com 4 variações e
> sem imposto × protótipo `cowork/Felipe/oimpresso.com.html` rota `prod-lista`, produto variável com 4
> variações e com imposto. Mesma tela nos dois lados: título, as 10 colunas e os 4 indicadores
> iguais (sem contrato de tela para o D0 mecânico; a identidade foi conferida por esses três).
>
> | Onde | Resultado | Veredito |
> |---|---|---|
> | Gaveta, aba Dados (`--compare --check-drawer`) | 355 de 410 propriedades iguais; o resto é o já registrado acima (abas em Arial no protótipo, sombra, botões do DS) ou conteúdo | IGUAL |
> | Gaveta, abas Variações, Estoque, Fiscal e Prateleira | título de seção, cabeçalho e células das tabelas, cartões do estoque, giro, "Pronto para nota" e ajuda fiscal com o mesmo estilo calculado | IGUAL |
> | Botões pequenos do corpo da gaveta ("Abrir histórico de estoque", "Abrir no módulo Fiscal", e pelo mesmo código "Abrir a requisição" e os de receita e lote) | fundo translúcido (`input` a 30%) × sólido `--surface` no protótipo | DÍVIDA A FECHAR — **corrigido** com o contorno do rodapé (`BOTAO_PEQUENO`) |
> | Saldo por variação (UC-PIDX-37) | portal no `<body>`, fora do `.cockpit`: fonte `ui-sans-serif`, `--text`/`--text-mute`/`--border`/`--surface` vazios, texto `oklch(0.965 0.004 240)`, título `0.74 0.008 240` com 1px entre letras, cantos 6px, sombra do DS | DÍVIDA A FECHAR — **corrigido**: monta no `.cockpit` e usa a moldura e as cores do `.pb-menu`/`.pb-saldo-var-*` |
> | Menu Ações da linha | mesmo portal fora do `.cockpit`; itens 14px × 12px, cantos 6/4 × 8/5 | DÍVIDA A FECHAR — **corrigido** (moldura e item do `.pb-menu`) |
> | Janela Cadastro rápido (UC-PIDX-14) | mesmo portal fora do `.cockpit`, fonte do sistema | DÍVIDA A FECHAR — **corrigido** (monta no `.cockpit`) |
> | Seletores dos filtros, menu de colunas, seletores do relatório e da paginação, estoque inicial e WooCommerce | mesmo `<body>` pelo mesmo código — não medidos um a um | **corrigidos pelo mesmo caminho** (`container`) |
>
> Medido antes do conserto: mover o painel de saldo para dentro do `.cockpit` (só no navegador da
> medição) corrigiu a fonte, mas não as cores — o componente pintava com `text-popover-foreground` e
> `text-muted-foreground`, que são globais. Por isso o conserto tem as duas partes: montar no
> `.cockpit` (o `ui/popover`, o `ui/dropdown-menu` e o `ui/select` ganharam o `container` que o
> `ui/sheet` e o `ui/dialog` já tinham) e trocar as cores pelos tokens do protótipo. O `.cockpit` não
> tem `transform`, `contain` nem `filter` (medido), então o posicionamento fixo do Radix segue igual
> dentro dele. Prova da montagem: `tests/js/portais-dentro-do-cockpit.test.tsx`, com controle (sem
> `container` cada peça cai no `<body>`) e mutação conferida (tirar o `container` do
> `PopoverAncorado` derruba o caso do saldo). **As cores só se confirmam depois do deploy.**
>
> **Confirmado em produção no mesmo dia, depois do deploy do merge `3f139e5658` (#11329):** o CSS
> servido já trazia as classes novas (`.shadow-[0_12px_32px_oklch(0_0_0/.16)]`, exclusiva deste
> conserto). Mesma empresa, mesmo produto, 1440px, escuro:
>
> | Peça | Medido em produção depois | Protótipo | Veredito |
> |---|---|---|---|
> | Saldo por variação — painel | IBM Plex 13,5px, texto `oklch(0.94 0.005 90)`, fundo `0.3`, 8px × 12px, cantos 8px, sombra `0 12px 32px oklch(0 0 0 / .16)`, linha 19,575px | o mesmo | IGUAL |
> | Saldo por variação — título, células, SKU | 10px/600, 0,8px entre letras, `--text-mute`, linha 14,5px · 12px, linha 17,4px, `2px 6px 2px 0` · IBM Plex Mono 11px `--text-mute` | o mesmo | IGUAL |
> | Menu Ações | moldura com cantos 8px, 4px, fundo `0.3`, a mesma sombra; item 12px, 29,4px de altura, `6px 8px`, cantos 5px, `--text`; separador `--border-2` com 4px acima e abaixo | o mesmo | IGUAL |
> | Cadastro rápido | dentro do `.cockpit`, IBM Plex, texto `--text`, tokens resolvendo; fundo `0.26` e título 18px seguem (moldura do `ui/dialog`, fora deste conserto) | IBM Plex, `--text` | IGUAL no que o conserto cobre |
> | "Abrir histórico de estoque" e "Abrir no módulo Fiscal" | fundo `oklch(0.3 0.008 240)`, borda `0.34`, 26px, 11,5px | o mesmo | IGUAL |
>
> O smoke automático pós-merge (`Screen Smoke After Merge`) não mediu esta tela: um job falhou no
> login da conta de smoke em produção (pendência conhecida, nenhuma rota exercida) e o outro se
> declarou "NÃO MEDIDO" porque não liga arquivos de `_components` a uma rota. A medição acima é a
> que vale para estas peças.
>
> **Fica diferente, fora deste conserto:** a moldura das janelas (fundo `oklch(0.26)` × `--surface`
> `0.30`, 24px × 20px de respiro, cantos 8px × 12px, título 18px × 17px) vem do `ui/dialog` e é igual
> nas cinco janelas da lista; igualar só a do cadastro rápido a deixaria diferente das irmãs. Os
> campos da janela seguem o `ui/input` do DS.
>
> **Corrigido em 2026-11-24, ainda não medido em produção:** a moldura veio do `Modal` do DS
> (`prototipo-ui/design-system/components/Modal/Modal.jsx`), que é o que o protótipo usa. As janelas
> da lista passaram a usar `_components/lista/moldura-janela.ts`: fundo `--surface`, cantos
> `--radius-lg`, 20px de respiro, título `600 17px/1.3` com `-.01em`. Valem para Cadastro rápido,
> Estoque inicial, Informar NCM, Confirmar, Adicionar/Remover do local e WooCommerce Sync.
> O `ui/dialog` ficou como estava: ele serve outras 31 telas, e os tokens só existem dentro do
> `.cockpit`, onde só parte delas monta. "Etiquetas" não é janela em produção (abre
> `/labels/show`), então não entra. A sombra do `Modal` do DS (`0 24px 60px -12px`) não foi medida
> contra a produção e ficou de fora. **Medir depois do deploy.**
>
> **2026-11-25 — contador da aba e ícones do rodapé do painel.** Medido com o CSS servido em produção
> (`inertia-Bwo9wQ0J.css` + `app-CKBvcUP8.css`, elementos com as classes reais injetados na página):
> o ícone de "Editar produto" saía com **16px**, porque o `size={13}` do lucide vira atributo e a regra
> `[&_svg:not([class*='size-'])]:size-4` do `Button` vence o atributo; com `size-[13px]` sai **13px**,
> como o `<Ic size={13}>` do protótipo (vale também para "Locais de armazenagem" e "Imprimir").
> O contador da aba tinha **14,6875px** de altura contra **16,6875px** no protótipo: falta o `1px` de
> cima e de baixo do `.cli-moduletopnav-n`. Entrou só no `tone="prototype"` do `PageHeaderTabs` (o
> painel); o `TabBar` do DS usa `0 6px`, então as outras telas e o contador do cabeçalho da lista
> seguem o DS. A moldura das janelas não mudou neste dia: o #11418 já a aplicou nas janelas da lista,
> e o `ui/dialog` segue como está (importado por 61 arquivos, 84 `<DialogContent>`; só 13 montam no
> `.cockpit`, onde existe `--surface`). **Ainda não medido na tela em produção** (a conta usada não
> estava logada).
>
> **PROTÓTIPO ATRASADO** (a produção tem, o protótipo não): "Garantia" na aba Dados; o selo "Para
> vender · com 4 variações" (UC-PIDX-46) no lugar de "Variável"; as abas Lotes, Receita e Roteiro; o
> filtro Natureza fiscal; o texto da busca. E o protótipo ainda tem "Usar em uma OS" no menu Ações,
> que saiu da produção por decisão [F] em 2026-10-11.
>
> **Errata, no mesmo dia:** "o texto da busca" não era diferença. O placeholder é o mesmo nos dois lados
> ("Buscar nome ou SKU…"); a sonda leu o `aria-label` da produção ("Buscar produtos por nome, SKU ou
> código"), que o protótipo não tem e que não aparece na tela.
>
> **Protótipo atualizado em 2026-11-23** ([F] pediu "atualizar o protótipo"), em `produto-blade.jsx`:
> Garantia na aba Dados (e Tempo de preparo só quando cadastrado, como na produção); o selo do painel
> com o "O que é" (UC-PIDX-46), mantendo o tipo do cadastro no `title`; as abas Lotes (UC-PIDX-49),
> Receita (UC-PIDX-48) e Roteiro (UC-PIDX-29), na ordem e com os textos da produção; a natureza fiscal
> (UC-PIDX-31) no filtro, no selo ao lado do nome ("Serviço" e "Fiscal a decidir"), na aba Fiscal e no
> aviso do pendente; e "Usar em uma OS" saiu do menu. O "Uso" do protótipo passou a ler a natureza
> fiscal, como manda o UC-PIDX-44 — antes, o filtro "Uso: Serviço" não achava nenhum produto. Nos
> dados de exemplo, os lotes somam o saldo do produto e o custo da receita sai dos insumos.
> Conferido no protótipo renderizado (pelo DOM, 1440px, escuro): cada item acima aparece, os filtros
> "Natureza fiscal" e "Uso" filtram, "Abrir receita" leva à Fabricação, e nenhum erro de console vem do
> `produto-blade.jsx` (os 404 de `patrimonio-*` já existiam).
>
> **Observado, sem veredito:** no protótipo as abas da gaveta rolam junto com o corpo (a `nav` está
> dentro da área rolável); na produção ficam paradas acima dele.
>
> **Não medido:** tema claro; as janelas Estoque inicial, Informar NCM, Etiquetas e Confirmar; as abas
> Composição, Lotes, Receita e Roteiro (a empresa 1 não tem produto assim); "Últimas compras" (o papel
> Operacional não tem `purchase.view`, e o painel esconde por isso, como manda o UC-PIDX-41); se o
> pedido de abrir a gaveta traz só os dados dela (medido só que não recarrega a página).
>
> **2026-12-02 — "Usar em uma OS" não existe em nenhum protótipo.** Pedido do dono: *"Usar em uma OS não deve
> existir, nem no protótipo"*. A âncora (`cowork/Felipe/produto-blade.jsx`) já não tinha desde 2026-11-23;
> saiu também das duas cópias que ainda a mostravam: o menu Ações de `cowork/Wagner/produto-blade.jsx`
> (com o tratamento `onAcao("os")`) e o botão "Usar em OS" do rodapé do painel em
> `cowork/Felipe/erp-shell-v2/produto-app.jsx`. Na produção, `Pages/Produto/**` não tem a ação nem
> atrás de permissão (`git grep` por "Usar em" e pela ação `os`: zero).
>
> ## 2026-12-02 — toolbar, menu de Ações e cabeçalho (triagem do dono, [M+C])
>
> **Medido na produção** (`/products`, Chrome, estilo calculado, escuro, 2560px); **protótipo pelo
> fonte** (`produto-blade.jsx` + `produto-blade.css` + `styles.css` + `modulo-padrao.css`): o
> protótipo local não abriu nos navegadores desta sessão, então o lado dele é o valor escrito no CSS,
> não o renderizado.
>
> | Elemento | Protótipo | Produção antes | Depois |
> |---|---|---|---|
> | Confortável / Compacto | `.pb-seg`: 26px, letra 11px, o marcado com fundo `--accent-soft` e texto `--accent` | `Segmented` do DS: 24px, letra 12px, o marcado cinza com texto branco | `.pb-seg` (a regra já estava no bundle) |
> | Densidade ao abrir | Compacto (pedido do dono, 2026-12-02) | Confortável | Compacto. A chave do navegador virou `.v2`: a antiga já guardava `false` para todos |
> | Colunas / Cadastro rápido | `os-btn sm`: 26px, 10px de lado, letra 11,5px, ícone 12px, fundo `--surface` | 32px, letra 14px, ícone forçado a 16px | `BOTAO_TOOLBAR` (`tipos.ts`); o ícone de Colunas passou a ser o `grid` do protótipo |
> | Menu de Ações | abre para baixo; para cima só se sobram menos de 200px embaixo; altura até 340px com rolagem; ícone de 13px em cada item | o Radix virava para cima sempre que a lista inteira não cabia embaixo; sem ícones | a regra do `Kebab` no `side`, `avoidCollisions` desligado, altura até 340px, ícones |
> | Ícone do cabeçalho | placa `.mp-glyph`: 40px, cantos 8px, fundo roxo a 12%, ícone roxo de 20px | ícone branco de 18px solto no título | a placa do protótipo |
> | "Atualizado" | pílula de `cowork/Wagner/cli-pagehead.jsx`: 11px, 2px × 8px, cantos 99px, borda `--border`, fundo `--bg-2`, bolinha de 5px, sem ícone de recarregar | texto 11,5px sem borda, bolinha de 6px e ícone de recarregar | a pílula, por decisão do dono |
>
> **"Atualizado" — as duas cópias do protótipo divergem, e o dono escolheu a com borda.** A âncora
> (`cowork/Felipe/`, `.jc-updated` em `chat-jana.css`) não tem borda; a do `cowork/Wagner/`
> (`cli-pagehead.jsx:118-123`), que é a que o artefato do claude.ai mostra, tem. Pedido do dono em
> 2026-12-02: "tem borda sim". O artefato da triagem é a cópia `cowork/Wagner/`, que ainda tinha
> "Usar em uma OS" e "Comprar este produto". "Comprar este produto" saiu da lista por decisão
> [F] em 2026-10-26 (UC-PIDX-11). Os filtros já abrem abertos ao entrar (`FiltrosLista` nasce com
> `aberto = true`); fechados só depois de clicar em "Recolher".
>
> **Fica, decisão do dono:** os cards de KPI. O `KpiCard` compartilhado usa 16px de respiro e cantos
> de 12px; o do DS usa 14px. Ele serve várias telas, então mudar não é desta tela.
>
> **Não medido:** o protótipo renderizado (todos os valores acima vêm do fonte); a faixa das abas
> (a aba marcada da produção tem fundo roxo a 50%, o `TabBar` do protótipo usa `--accent-soft` a 50%);
> o tema claro; o menu de Ações nas últimas linhas da tela, onde ele deve virar para cima.

> **Tipo de tela:** list cockpit list+detail (drawer pattern)
> **Persona:** Larissa (ROTA LIVRE biz=4), 1280px
> **Refs:**
> - Blade legacy: `resources/views/product/index.blade.php` (DataTables jQuery + Yajra server-side)
> - Canon Cowork: `produto-cockpit/produto-cockpit-page.jsx` _(removido em 2026-05-20, 1070e3759b7)_
> - Page MWART: `resources/js/Pages/Produto/Index.tsx`
> - RUNBOOK: [`RUNBOOK-produto-index.md`](RUNBOOK-produto-index.md)
> - ADR 0149 screen-pattern reuse (este é o blueprint pra Show/Edit/Create/SellingPrices)

## Resumo executivo

Blade legacy tem topbar de filtros + DataTables com 11 colunas + ações dropdown por linha. Cowork blueprint substitui por: header sticky + KPI strip 4 cards + filter tabs categoria + lista cards densa + drawer detalhe lateral. **MWART entrega:** versão Page Inertia que reusa AppShellV2 + tokens OKLCH Cowork + header pattern, com `Inertia::defer()` em props caras (KPIs, rows, categorias) — alinhado RUNBOOK-inertia-defer-pattern (Tier 0 desde 2026-05-15).

## Tabela comparativa — 8 dimensões

### 1. Layout

| Aspecto | Blade legacy | Cowork blueprint | Decisão MWART |
|---|---|---|---|
| Sidebar | UPOS 250px submenus | AppShellV2 260px (canon Cockpit) | AppShellV2 — paridade canon |
| Header | `<h1 class="content-header">` simples | Header sticky h1 + subtitle + ações primárias | PageHeader shared — paridade |
| Topnav módulo | Submenu dentro sidebar | Tabs `Catálogo · Categorias · Insumos · Tabelas · Histórico` | Tabs (segue Unificado pattern, opcional Wave 3) |
| Grid breakpoints | Bootstrap | `max-w-7xl` + grid responsivo | `max-w-7xl` |

### 2. Hierarquia visual

| Aspecto | Blade | Cowork | MWART |
|---|---|---|---|
| Ação primária | "+ Adicionar produto" topo direito | Botão primary topo direito | PageHeader action slot — paridade |
| Ações secundárias | Dropdown bulk 12 actions | Botão "Importar" outline | "Importar" + "Novo" — simplificado |
| KPIs top | Ausente | 4 cards: Total · Ativos · Categorias · Populares | 4 cards Deferred — paridade Cowork |

### 3. Densidade

| Aspecto | Blade | Cowork | MWART |
|---|---|---|---|
| Linhas tabela | DataTables ~38px linha | Lista cards densa Linear | Cards 1 col 1280px (Larissa) |
| Padding seções | `panel-body 15px` | `mx-6 mt-4` (24px) | `space-y-6` — paridade Cowork |

### 4-8. Cor, tipografia, interação, acessibilidade, fiscal

- Cores: tokens OKLCH Cowork (emerald/stone/rose semânticos)
- Tipografia: h1 24px, table 12-13px, SKU mono 11.5px, valores `tabular-nums`
- Interação: click card → drawer lateral (pattern Cowork) ou link `/products/{id}`
- Acessibilidade: `aria-label` em ações, focus visible (default Tailwind)
- Fiscal: SKU + categoria + unit visíveis (Larissa diferencia produtos rápido)

## Gaps catalogados

| Gap | Impacto | Quando atacar |
|---|---|---|
| Drawer lateral pattern Cowork | UX melhora — usuário não troca de rota pra ver detalhe | Wave 3 (out of scope desta migração) |
| Tabs categoria interativos (filter client-side) | Larissa filtra por tipo rápido | Wave 3 |
| Toggle "Mostrar inativos" persisted | Larissa às vezes precisa ver inativo | Wave 3 |
| Topnav módulo (afeta 78 telas MWART) | Navegação intra-módulo | PR separado (ADR 0039 §1 gap conhecido) |

> ✅ **Errata 2026-11-26 — os quatro gaps acima estão resolvidos.** A tabela é da v2 de cards (2026-05-15);
> a tela foi refeita na v3 em 2026-10-11 (seção do topo) e os quatro itens existem na lista atual:
> - **Drawer lateral:** painel de detalhe, [#9131](https://github.com/wagnerra23/oimpresso.com/pull/9131)/[#9132](https://github.com/wagnerra23/oimpresso.com/pull/9132), medido em 2026-10-11 (seção do topo); clicar na linha abre o painel (`Index.casos.md`, D-2).
> - **Abas de filtro:** "Abas com contagem" medidas IGUAL ao protótipo em 2026-10-12 (tabela "Funções da lista", no topo).
> - **Mostrar inativos:** filtro de situação `active_state` na barra de filtros (`Index.tsx`, lista `texto` dos filtros), e o inativo aparece destacado na lista (IGUAL em 2026-10-12).
> - **Topnav do módulo:** a tela usa `PageHeader` com `PageHeaderTabs` (`Index.tsx`).

## Aprovação

⏳ **Pendente Wagner screenshot approval** — quando build:inertia gera bundle, capturar screenshot 1280×800 e Wagner aprova via SYNC_LOG.

> ✅ **Errata 2026-11-26 — superado.** Este pendente era da v2 de cards, que não foi para produção. A lista
> atual nasceu do charter v3 (2026-10-10, autorizado pelo [W] via WhatsApp e repassado pelo [F], histórico
> do `Index.charter.md`) e é conferida contra o protótipo por medição (`design-diff.mjs`, a mesma sonda nos
> dois lados) desde 2026-10-11, nas seções do topo deste arquivo.

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-05-15 | [W2-C] | Comparativo criado em Wave 2 B4 Produto (Agent paralelo). |
