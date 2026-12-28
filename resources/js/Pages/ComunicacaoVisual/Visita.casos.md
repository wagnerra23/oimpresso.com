---
id: resources-js-pages-comunicacao-visual-visita-casos
casos: Visita técnica no celular · /comunicacao-visual/visitas/{id}
irmaos: Visita.charter.md (lei) · Visita.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: medida errada vira peça refeita; mudança de preço sem antes e depois vira briga com o cliente.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — conserto dos casos reprovados na avaliação independente; veredito vem do CI do PR. ---- 2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Visita técnica no celular (`/comunicacao-visual/visitas/{id}`)

> **Âncora:** SPEC US-COMVIS-062 e 063.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVVIS-04 | Perguntas por tipo de trabalho | must | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-05 | Medida corrigida guarda a antiga | must | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-06 | As medidas viram orçamento | must `[V0]` | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-07 | Medida diferente refaz o preço | must `[V0]` | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-08 | Pedido já aceito vira outra versão | must | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-09 | Taxa da visita abatida | must `[V0]` | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-10 | Foto com cotas | must | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-12 | Nada de outra empresa | must `[T0]` | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-13 | Responder com número brasileiro | must | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `tests/js/cv-visita-e-rua.test.tsx` | 🧪 |
| UC-CVVIS-14 | Conferir uma peça do orçamento | must | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `tests/js/cv-visita-e-rua.test.tsx` | 🧪 |
| UC-CVVIS-15 | Antes e depois na tela | must | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `tests/js/cv-visita-e-rua.test.tsx` | 🧪 |
| UC-CVVIS-16 | Cota em fração da foto | should | US-COMVIS-062/US-COMVIS-063 · lista de casos da comunicação visual | `tests/js/cv-visita-e-rua.test.tsx` | 🧪 |

### UC-CVVIS-04 · Perguntas por tipo de trabalho · `must`

**Dado** uma visita de fachada **Quando** o técnico tenta concluir com pergunta ou medida faltando **Então** a tela diz o que falta; completo, conclui.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-05 · Medida corrigida guarda a antiga · `must`

**Quando** a medida muda **Então** a anterior continua à vista, com quem mediu e quando.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-06 · As medidas viram orçamento · `must` `[V0]`

**Dado** duas medidas com material **Quando** mando para orçamento **Então** ele nasce com as peças, ao preço do cadastro, sem digitar.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-07 · Medida diferente refaz o preço · `must` `[V0]`

**Dado** um orçamento aberto **Quando** a medida do local é outra **Então** vejo o antes e o depois; confirmado, o preço combinado por m² vale na nova área e o link antigo do cliente fecha.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-08 · Pedido já aceito vira outra versão · `must`

**Dado** um pedido aceito **Quando** a medida muda **Então** nasce uma versão nova e a OS só muda com novo aceite.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-09 · Taxa da visita abatida · `must` `[V0]`

**Dado** a taxa paga **Quando** o orçamento nasce **Então** ela é abatida uma vez só e nunca passa do total.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-10 · Foto com cotas · `must`

**Quando** o técnico toca dois pontos e escreve a cota **Então** ela fica guardada em cima da foto, sem mudar o arquivo.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-12 · Nada de outra empresa · `must` `[T0]`

**Dado** uma visita da empresa 99 **Quando** abro, meço ou peço a foto **Então** 404; quem só tem `comvis.campo` abre as visitas dele e nenhuma outra.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-13 · Responder com número brasileiro · `must`

**Quando** respondo 2,5 **Então** a API recebe 2.5 e a tela diz quantas perguntas faltam.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

### UC-CVVIS-14 · Conferir uma peça do orçamento · `must`

**Quando** escolho a peça e digito a medida **Então** ela vai com a peça certa, e a corrigida mostra a de antes.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

### UC-CVVIS-15 · Antes e depois na tela · `must`

**Quando** peço para mudar o orçamento **Então** vejo o valor de antes e o de depois antes de confirmar; a recusa aparece.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

### UC-CVVIS-16 · Cota em fração da foto · `should`

**Quando** marco dois pontos **Então** a posição vai em fração, e serve em qualquer tamanho de tela.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

## Depois da avaliação (24/12)

### UC-CVVIS-18 · Medida nova refaz o abatimento da taxa · `must` `[V0]`

**Dado** a taxa da visita abatida **Quando** as medidas mudam **Então** o abatimento é refeito sobre o total novo, nunca passa dele, e o desconto do vendedor continua.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-19 · Desconto maior que o total novo · `must` `[V0]`

**Dado** um desconto do vendedor maior que o total das medidas novas **Quando** aplico **Então** é recusado e nada muda.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-20 · O endereço leva número e bairro · `must`

**Dado** um cliente com número e bairro no cadastro **Quando** marco a visita ou abro o dia da equipe **Então** o endereço (e o mapa) traz a porta certa, sem repetir o número que já esteja na rua, e o número da OS continua sendo o da OS.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

## Depois do percurso de 24/12

### UC-CVVIS-21 · Medida lançada a mais sai com o motivo · `must` `[V0]`

**Dado** uma medida que não vale **Quando** retiro e escrevo o porquê **Então** ela não vai ao orçamento e fica no histórico com quem tirou; medida que já está no orçamento não se retira.
Teste: `VisitaTecnicaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVVIS-22 · A faixa da rua não vira complemento · `must`

**Dado** um CEP cujo complemento é só a faixa da rua ("até 477/478", "lado ímpar") **Quando** busco o CEP ou traço a rota de quem já tem a faixa no cadastro **Então** ela não entra no endereço; complemento de verdade, como bloco e sala, fica.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-23 · A taxa recebida diz como veio · `must` `[V0]`

**Quando** marco a taxa como recebida **Então** escolho a forma, e ficam a forma, quem marcou e quando, uma vez só; o abatimento no orçamento segue o mesmo.
Teste: `VisitaTecnicaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVVIS-26 · A taxa recebida entra no Financeiro do dia · `must` `[V0]` `[T0]`

**Quando** marco a taxa como recebida **Então** ela aparece no Financeiro de hoje, uma vez só, com a forma escolhida, e a tela avisa para não lançar de novo. **Quando** foi engano **Então** desfaço e ela sai de lá, com o rastro, enquanto não foi abatida no orçamento. Como o orçamento já desconta a taxa, a venda nunca a conta de novo.
Teste: `VisitaTecnicaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVVIS-27 · Visita cancelada com a taxa recebida · `must` `[V0]`

**Dado** a taxa recebida e a visita cancelada **Quando** registro que devolvi **Então** ela sai do Financeiro, com o rastro, e a visita guarda que foi devolvida. Cancelar não devolve sozinho, e na visita cancelada a taxa que ninguém pagou aparece como não cobrada.
Teste: `VisitaTecnicaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVVIS-24 · A visita se lê depois de feita · `must`

**Quando** salvo as respostas **Então** a tela confirma. **Dada** a visita concluída **Então** quem monta o orçamento lê as respostas em texto. Há o caminho de volta para a semana da visita.
Teste: `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪
