---
id: resources-js-pages-comunicacao-visual-pedido-publico-casos
casos: Pedido pela internet · /pedido-cv/{codigo}
irmaos: PedidoPublico.charter.md (lei) · PedidoPublico.tsx (código)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
por_que: quem pede preço fora do horário compra de quem responde primeiro.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — nasce com a tela; Pest (MySQL) e vitest passaram na máquina de desenvolvimento, o veredito vem do CI do PR."
---

# Casos de Uso & Aceite — Pedido pela internet (`/pedido-cv/{codigo}`)

> **Âncora:** SPEC [US-COMVIS-053](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md).

| UC | Caso | Prioridade | Teste | Status |
|---|---|---|---|---|
| UC-CVPED-01 | Preço na hora, do servidor | must `[V0]` `[T0]` | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVPED-02 | O pedido entra para conferir | must `[V0]` | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVPED-03 | Contra abuso | must | `GraficaGrandeContratoTest` | 🧪 |
| UC-CVPED-04 | A gráfica vê quem pediu | must `[T0]` | `GraficaGrandeContratoTest` · `cv-cliente-orcamento` | 🧪 |
| UC-CVPED-05 | O que é à parte e o resumo do pedido | should | `cv-grafica-grande` | 🧪 |

## UC-CVPED-01 · Preço na hora, do servidor · `must` `[V0]` `[T0]`

**Dado** o link da gráfica com a função ligada **Quando** o cliente escolhe o produto e as medidas **Então** vê o preço da calculadora do servidor; só aparecem os materiais que a empresa escolheu, sem custo. Código errado ou função desligada responde 404.
Teste: `GraficaGrandeContratoTest` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPED-02 · O pedido entra para conferir · `must` `[V0]`

**Dado** o preço na tela **Quando** o cliente envia nome e telefone **Então** nasce um orçamento em rascunho com o recado, e nada é produzido, vendido nem enviado. Se o preço mudou desde a tela, nada entra.
Teste: `GraficaGrandeContratoTest` · `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪

## UC-CVPED-03 · Contra abuso · `must`

**Dado** um robô que preenche o campo escondido **Quando** ele envia **Então** nada é gravado. Depois de 50 pedidos no dia a página pede para falar com a gráfica.
Teste: `GraficaGrandeContratoTest`.

Status: 🧪

### UC-CVPED-04 · A gráfica vê quem pediu · `must` `[T0]`

**Dado** um pedido que chegou pela internet **Quando** abro o orçamento **Então** vejo o nome, o telefone e o recado, com os botões de ligar, WhatsApp e "Cadastrar como cliente" já preenchido; se o telefone já é de um cliente da empresa, a tela oferece o cadastro dele. Salvar o orçamento não apaga quem pediu. Antes nada disso aparecia, e salvar apagava.
Teste: `GraficaGrandeContratoTest` · `tests/js/cv-cliente-orcamento.test.tsx`.

Status: 🧪

### UC-CVPED-05 · O que é à parte e o resumo do pedido · `should`

**Dado** a página do pedido **Então** ela diz que acabamento, criação da arte, entrega e instalação são à parte **Quando** envio **Então** vejo os itens, as medidas e o total que pedi, e posso fazer outro pedido.
Teste: `tests/js/cv-grafica-grande.test.tsx`.

Status: 🧪
