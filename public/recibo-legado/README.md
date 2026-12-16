# CSS do recibo de venda (legado)

Estes três arquivos são os estilos do recibo impresso pela lista de vendas
(`resources/js/Lib/printSaleReceipt.ts`). São CSS pré-compilados do UltimatePOS
(Bootstrap 3, `.print_section`, `.invoice`, utilitários `tw-*`) e **não têm fonte no repositório**.

| Arquivo | Copiado de (produção, 2026-12-15) | sha256 (16 primeiros) |
|---|---|---|
| `app.css` | `/css/app.css` | `14164df0707e41f5` |
| `init.css` | `/css/init.css` | `5042bd2f9a99a54d` |
| `tailwind-app.css` | `/css/tailwind/app.css` | `8088a2b3e907c0a8` |

Por que ficam aqui: `public/css/` é gitignored e nenhum build gera esses três arquivos. Eles
existiam só no servidor da Hostinger, sobra de build antigo. O recibo dependia de um arquivo
fora do git, e no CI ele dava 404.

A pasta tem a mesma profundidade de `public/css/`, então `url(../fonts/…)` e `url(../img/…)`
dentro dos arquivos resolvem para os mesmos endereços de antes. Não mova para uma subpasta.

As telas Blade antigas ainda carregam `/css/app.css` e `/css/tailwind/app.css` do servidor.
Elas não usam estes arquivos.
