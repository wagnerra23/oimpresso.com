---
tela: Vestuario/Etiquetas/Index
url: /vestuario/etiquetas
prototipo: prototipo-ui/cowork/Wagner/vestuario-page.jsx
medido_em: "2026-12-22"
sonda: scripts/design/design-diff.mjs --probe
---

# Etiquetas — protótipo × tela

> Limite da fonte: o charter declara este protótipo como **porte reverso da própria tela**
> (`bundle_source`, com `related_prototype: n/a`). Conformidade com ele mede coerência com um retrato
> da tela, não aprovação de design.

## Como foi medido (2026-12-22)

- **Tela:** app efêmero do CI, tenant fictício 98, uma peça no lote ([run 51086321437](https://github.com/wagnerra23/oimpresso.com/actions/runs/51086321437), branch de
  medição `claude/vestuario-l7-medir-nao-mergear`, que não vai para o main).
- **Protótipo:** `oimpresso.com.html`, rota `vest-etiquetas`.
- **Nos dois:** mesma sonda, janela de 1280 px, claro e escuro, duas leituras com a tela parada.
- **Produção:** aberta no mesmo dia como superadmin, na empresa 1, com o lote vazio. Só leitura.
- Substitui a medição de 2026-09-18 (temas diferentes, antes do cabeçalho atual).

**Veredito do comparador:** 1 `DIVERGE (bug)`, igual nos dois temas. O menu lateral não foi medido.

## Medido

| Dim | Item | Tela | Protótipo | Veredito |
|---|---|---|---|---|
| D2 · D4 · D6 | rolagem horizontal, título (22px/600), roxo do botão | — | — | IGUAL |
| D9 | nome técnico `vestuario_settings` | visível, no título do cartão | visível, dentro de `<code>` | **Corrigir.** O comparador só acusa a tela, mas os dois mostram nome de tabela a quem usa |
| D7 | margem lateral dos cartões | 16px | 24px | diferente: os cartões não alinham com o título, que está a 24px |
| D7 | altura do cartão de configuração | 124px | 48px (uma linha) | diferente: a tela gasta mais que o dobro |
| — | botões Baixar ZPL e PDF | rodapé do lote, 36px | cabeçalho, 30px | diferente |

## Só no protótipo

| Item | Situação |
|---|---|
| Prévia da etiqueta | fora: VEST-D2 (2026-10-07) decidiu não construir |
| Coluna EAN-13 | fora: o código impresso é o `sub_sku`, visível em SKU |
| Produto ID digitado | a tela está à frente: busca por nome ou SKU |
| Tamanho em lista fechada (PP a XGG) | a tela está à frente: vem da variação, aceita numeração |
| Conta "itens × cópias = etiquetas" no subtítulo | a tela mostra o total em cada botão |
| Aviso de item sem nome | falta. Peso menor desde a busca, que preenche o nome |
| Medida em mm (≈ 50×30) | falta. A tela só diz dots |

## Defeitos achados na medição

| # | Defeito | Onde |
|---|---|---|
| 1 | "Lote (0 **items**)": o plural sai em inglês. Visto em produção | `Etiquetas/Index.tsx`, título do lote |
| 2 | `vestuario_settings` no título do cartão | `Etiquetas/Index.tsx` |
| 3 | axe **crítico** `aria-valid-attr-value`: a busca aponta para uma lista que só existe depois de 2 letras | `_components/BuscaVariacao.tsx`, `CommandList` condicional |
| 4 | O rodapé diz que o PDF "abre direto no navegador", mas ele é baixado | `Etiquetas/Index.tsx` |

O axe também acusa `landmark-banner-is-top-level` (moderado) nas duas telas do módulo: vem do cabeçalho compartilhado.

## Funcionamento conferido

- Lote de 1 etiqueta no app do CI: ZPL 200 (começa em `^XA`) e PDF 200 (`%PDF-`). Impressão em papel **não** foi conferida.
- **Não medido:** largura de celular, leitor de tela, lote grande.

## Sobreposição com o Produto

`/labels/show` (`Produto/Etiquetas/Index`) também imprime etiqueta, com modelos e prévia da folha. Esta
tela tem a mais o ZPL e os campos cor e coleção. Manter as duas ou juntar é decisão [W].
