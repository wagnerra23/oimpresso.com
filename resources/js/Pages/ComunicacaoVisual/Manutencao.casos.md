---
id: resources-js-pages-comunicacao-visual-manutencao-casos
casos: Manutenção e contratos · /comunicacao-visual/manutencao
irmaos: Manutencao.charter.md (lei) · Manutencao.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: volta na garantia que ninguém registra come a margem do pedido; serviço de contrato sem conferência vira fatura contestada.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — conserto dos casos reprovados na avaliação independente; veredito vem do CI do PR. ---- 2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Manutenção e contratos (`/comunicacao-visual/manutencao`)

> **Âncora:** SPEC US-COMVIS-069 a 071. Só com a função "manutencao" ligada.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVMAN-01 | Cada parte com a sua garantia | must | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-02 | Defeito na garantia volta sem cobrar | must `[V0]` | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-03 | Fora da garantia vira orçamento | must `[V0]` | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-04 | Chamado com prazo | must | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-05 | O contrato gera a visita do período | must | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-06 | Os serviços do mês são conferidos antes de faturar | must `[V0]` | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVMAN-07 | Lista contestada volta | must | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-08 | O preço vale pela data do serviço | must `[V0]` | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-09 | Portfólio com o sim do cliente | must | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-10 | Desligada não existe | must | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-11 | Nada de outra empresa | must `[T0]` | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |
| UC-CVMAN-12 | Quem só vê não mexe nem vê contrato | must | US-COMVIS-069/US-COMVIS-070/US-COMVIS-071 · lista de casos da comunicação visual | `ManutencaoContratoTest` | 🧪 |

### UC-CVMAN-01 · Cada parte com a sua garantia · `must`

**Dado** LED com 12 meses e adesivo com 6 **Quando** a OS é entregue **Então** cada prazo fica fixado naquele dia; mudar a regra depois não muda o que já foi entregue.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-02 · Defeito na garantia volta sem cobrar · `must` `[V0]`

**Dado** uma parte na garantia **Quando** agendo a ida **Então** o cliente não paga nada e o custo da volta soma no pedido original.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-03 · Fora da garantia vira orçamento · `must` `[V0]`

**Dado** o prazo vencido **Quando** peço o orçamento **Então** ele nasce com o preço do contrato, se houver, ou o que a pessoa digitar.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-04 · Chamado com prazo · `must`

**Dado** o prazo do contrato em horas **Quando** passa **Então** o chamado aparece como estourado, em cima.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-05 · O contrato gera a visita do período · `must`

**Quando** chega o mês da visita **Então** nasce um chamado de rotina, uma vez só.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-06 · Os serviços do mês são conferidos antes de faturar · `must` `[V0]`

**Dado** a lista do mês **Quando** o cliente ainda não conferiu pelo link **Então** faturar é recusado; conferida, vira um orçamento só.
Teste: `ManutencaoContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVMAN-07 · Lista contestada volta · `must`

**Quando** o cliente diz que algo está diferente **Então** a lista reabre para corrigir e mandar outra.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-08 · O preço vale pela data do serviço · `must` `[V0]`

**Dado** a tabela que muda no dia 15 **Quando** meço o mês **Então** cada serviço usa o preço do dia em que foi feito.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-09 · Portfólio com o sim do cliente · `must`

**Dado** uma obra concluída **Quando** o cliente não respondeu **Então** as fotos não aparecem no portfólio; autorizadas, aparecem.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-10 · Desligada não existe · `must`

**Dado** a função desligada **Então** a tela, a API e o link respondem 404.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-11 · Nada de outra empresa · `must` `[T0]`

**Quando** uso chamado, contrato, medição ou OS da empresa 99 **Então** 404.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-12 · Quem só vê não mexe nem vê contrato · `must`

**Dado** só `comvis.os.view` **Então** não abre chamado e não recebe valor de contrato.
Teste: `ManutencaoContratoTest`.

Status: 🧪

## Depois da avaliação (24/12)

### UC-CVMAN-13 · Visita inclusa não trava o mês · `must` `[V0]`

**Dado** a visita que o contrato gera, ou um serviço de valor zero **Quando** fecho o mês **Então** ele entra incluso e o mês fecha.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVMAN-14 · Mensalidade com reajuste · `must` `[V0]`

**Dado** o contrato com mensalidade **Quando** fecho o mês **Então** ela entra uma vez, com o valor que vale naquela data; mês que não terminou é recusado.
Teste: `ManutencaoContratoTest`.

Status: 🧪
