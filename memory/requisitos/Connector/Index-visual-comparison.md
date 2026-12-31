---
id: requisitos-connector-index-visual-comparison
title: "Comparação design × produção — Connector/Api/Index"
module: Connector
tela: Api/Index
owner: W
status: rascunho
last_validated: "2026-12-28"
---

# Comparação design × produção — painel da API (`/connector/client`)

> **Fonte:** `prototipo-ui/cowork/Wagner/connector-page.jsx`, `connector-api.jsx`, `connector-webhooks.jsx` e `connector-page.css`
> ([ADR 0438](../../decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md)).
> **Medida, não olhada:** a mesma sonda (`scripts/design/design-diff-lote.mjs`) nos dois lados, nas 5 abas, claro e escuro, com
> três credenciais e dois destinos fictícios. Papéis em [`Api--Index.json`](../../../governance/design/targets/roles/Api--Index.json).
> **Antes:** execução [52315297335](https://github.com/wagnerra23/oimpresso.com/actions/runs/52315297335), sobre o PR #13543.
> **Depois:** execução [52328257081](https://github.com/wagnerra23/oimpresso.com/actions/runs/52328257081), com os consertos deste lote
> (a intermediária, [52320403757](https://github.com/wagnerra23/oimpresso.com/actions/runs/52320403757), deu 1 · 2 · 4 · 0 · 0).

## Resultado

| Aba | Divergências antes (claro / escuro) | Depois (claro / escuro) |
|---|---|---|
| API clients | 13 / 13 | 0 / 0 |
| Webhooks | 10 / 10 | 1 / 1 (etiqueta do Design System) |
| Documentação | 10 / 10 | 1 / 1 (nomes técnicos das rotas) |
| Saúde | 0 / 0 | 0 / 0 |
| Módulo | 0 / 0 | 0 / 0 |

Conta só `DIVERGE (bug)`. O respiro do topo (24px × 14px) aparece nas 5 abas como "a classificar" e está na dívida abaixo.

O canário pegou: o alinhamento de "Tokens 24 h" (direita no app, esquerda no desenho), já conhecido pela leitura, saiu na sonda.

## Forma: era defeito da tela, consertado

| Item | App, antes | Protótipo | Onde |
|---|---|---|---|
| Cabeçalho das tabelas | 12px · 700 · sem caixa alta · 0px | 11px · 600 · maiúsculas · 0,44px | 3 abas com tabela |
| Texto da célula | 14px ou 12px | 13px | 3 abas com tabela |
| Nome do client | 14px | 12,5px, peso 500 | API clients |
| Linha "por … · redirecionamento" | 12px, sem mono | 11px, mono | API clients |
| "não é exibível" | texto solto | pílula com borda, 10,5px | API clients |
| "Tokens 24 h" | alinhado à direita | à esquerda | API clients |
| Método da rota | texto mono 12px | selo colorido 10,5px (leitura e escrita com cor própria) | Documentação |
| Rota, controller e observação | 12px | 13px (o CSS pede 11,5px, mas a regra da tabela vence) | Documentação |
| Botão de menu da linha | cor do texto | cor suave | API clients e Webhooks |
| Endereço do destino | 12px mono | 13px mono | Webhooks |
| Moldura da tabela | sem moldura | borda, cantos e cabeçalho com fundo (lido no CSS, a sonda não mede moldura) | 3 abas com tabela |

A moldura também dá rolagem própria à tabela em tela estreita.

## Rótulo e estado: era defeito da tela, consertado

| Item | App, antes | Protótipo |
|---|---|---|
| Alcance escrito no topo | "superadmin · cross-tenant" em 4 abas, inclusive na lista, que é só do negócio | "este negócio" na lista, "todos os negócios" em Saúde e Módulo, nada em Documentação |
| Exclusão que o servidor não confirma | só um aviso que some | aviso fixo com "Tentar de novo" (`falha-excluir`, UC-CONN-60) |
| Copiar | não dizia se copiou | confirma ou avisa que não deu (UC-CONN-60) |
| Tecla `n` com uma janela aberta | abria "Criar API client" por cima | não abre |

## Forma: dívida que fica

| Item | App | Protótipo | Por que não mudou aqui |
|---|---|---|---|
| Respiro do topo (D7) | 24px | 14px | vem do `PageHeader` compartilhado; mudar aqui desalinha as outras telas |
| Título | muda por aba ("Conector — webhooks") | "Conector (API)" em todas | DÍVIDA A FECHAR: o contrato da tela e o título lido por leitor de tela mudam juntos |
| Letra das etiquetas de situação | 12px | 11,5px | é o `Badge` do Design System, usado no sistema todo |
| Letra do botão principal e borda | `oklch(0.984 …)` · borda neutra | branco · borda roxa | é o `Button` do Design System; o fundo é igual |

## Protótipo atrasado (o app está certo)

| Item | App | Protótipo |
|---|---|---|
| "Trocar sem parar", "O que ela pode", uso em 30 dias | existem | não existem |
| Webhooks: filtro dos não entregues, "Enviar de novo" | existem | não existem |
| Atalho para a documentação de quem integra | existe | não existe |
| Endpoints | 135, lidos das rotas | 44, escritos à mão |
| Saúde com números e série | lê a rotina diária | "Não medido aqui" |
| Botões do Módulo | levam à confirmação do instalador | levam à tela Módulos |

`docs-catalogo` aparece com 13 nomes técnicos (`business_id`, `licenca_id`): são parâmetros de rota e campos que o integrador
precisa escrever igual. É dado, não rótulo.

## Só no protótipo

- **"Onde o módulo aparece"** (aba Módulo): espera decisão do [W]. Registrado, não implementado.
- **"Estado da tela"**: seletor para ver os cenários no desenho. O próprio CSS diz que não vai para a tela viva.
- **Carregando, erro de leitura e sem permissão**: a página chega pronta do servidor; quem não pode recebe 403.

## O que não foi medido

- D1 (rede): por leitura, trocar de aba usa `history.replaceState` e não chama o servidor. Não foi medido no navegador.
- D3 (ícones) e D5 (rodapé): sem medida; a tela não tem rodapé de somatório.
- `oficina-fila.css` não carregou no lado do protótipo (folha de outra tela). A sonda marca a ressalva em cor e espaço desse lado.
