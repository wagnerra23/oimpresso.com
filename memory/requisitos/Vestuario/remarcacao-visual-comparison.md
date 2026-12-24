---
tela: Vestuario/Remarcacao/Index
url: /vestuario/remarcacao
prototipo: prototipo-ui/cowork/Wagner/vestuario-remarcacao-page.jsx
medido_em: "2026-12-22"
sonda: scripts/design/design-diff.mjs --probe
---

# Remarcação por coleção — protótipo × tela

Primeira medição desta tela.

## Como foi medido (2026-12-22)

- **Tela:** app efêmero do CI, tenant fictício 98, com `remarcacao.enabled` ligado só ali
  ([run 51086321437](https://github.com/wagnerra23/oimpresso.com/actions/runs/51086321437), branch `claude/vestuario-l7-medir-nao-mergear`, que não vai para o main).
- **Produção:** a tela segue **desligada** (`/vestuario/remarcacao` respondeu 404 na empresa 1). Nada foi
  ligado nem medido lá.
- **Protótipo:** o HTML da tela servido sozinho. No shell ele fica numa shadow root, que a sonda não lê.
- **Nos dois:** mesma sonda, janela de 1280 px, claro e escuro, duas leituras com a tela parada.
- **Ressalva:** o comparador marca o lado do protótipo como **NÃO MEDI** no eixo cor, porque ele não define
  `--pos` e `--neg`. Os números abaixo são os lidos; as linhas de cor vêm da leitura direta do estilo.

## Medido

| Dim | Item | Tela | Protótipo | Veredito |
|---|---|---|---|---|
| D2 | rolagem horizontal a 1280 | não tem | não tem | IGUAL |
| D4 | título | 22px/600 | 20px/700 | diferente: a tela usa o cabeçalho padrão do sistema |
| D4 | cabeçalho das 6 colunas da prévia | peso 700 | peso 500 | **Corrigir** |
| D6 | coluna Diferença | cor do texto | verde ao baixar, âmbar ao subir | **Corrigir** |
| D6 | botão roxo no escuro | L 0,70 | L 0,55 | diferente: a tela usa o roxo do tema escuro; o protótipo não tem |
| — | títulos dos cartões | 14px/600, normal | 13px/700, maiúsculas | diferente |
| — | campos | 30px | 36px | diferente: a tela usa o campo padrão |
| — | botão Ver prévia ao lado do campo | 36 × 30px | 36 × 36px | desalinhado 6px na tela |
| — | "Percentual" selecionado | fundo branco | fundo e texto roxos | diferente: a tela usa o seletor padrão |
| D7 | espaço entre cartões | 16px | 14px | diferente |

## Capacidades

| Item | Tela | Protótipo | Veredito |
|---|---|---|---|
| Filtro → prévia → confirmar com nome → gravar | sim | sim | igual |
| Antes riscado, Depois em negrito | sim | sim | igual |
| Conflitos no histórico | "revertida" | "revertida · 3 conflitos" | **falta na tela**: a contagem só sai no aviso momentâneo |
| Etiquetas por linha do histórico | sim | não | a tela está à frente |
| Reverter | pede confirmação e mostra o resultado | só um `alert` | a tela está à frente (falta trocar o `window.confirm` pelo diálogo do sistema) |
| Imprimir etiquetas | baixa o PDF | leva à tela de Etiquetas | diferente: sem ZPL por aqui |
| Banner "Remarcação gravada" ao abrir | não | aparece antes de gravar | erro do **protótipo** |

## Funcionamento conferido no app do CI

Prévia de 6 variações com −30%, gravação, histórico e reversão, nos dois temas. As 6 linhas da prévia
bateram com a conta do protótipo para os mesmos preços fictícios.

**axe:** nenhum crítico ou sério. `empty-table-header` (leve) na coluna de ações do histórico e
`landmark-banner-is-top-level` (moderado), do cabeçalho compartilhado.

**Não medido:** produção (desligada), largura de celular, lote acima de 500 peças, reversão com conflito.
