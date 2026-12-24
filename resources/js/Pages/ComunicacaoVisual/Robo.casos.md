---
id: resources-js-pages-comunicacao-visual-robo-casos
casos: Assistente virtual · /comunicacao-visual/robo
irmaos: Robo.charter.md (lei) · Robo.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: O assistente fala em nome da empresa; cada caso aqui é uma resposta que não pode sair errada.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Assistente virtual (`/comunicacao-visual/robo`)

> **Âncora:** `memory/requisitos/ComunicacaoVisual/RUNBOOK-robo.md` e US-WA-333 (quando ele pode falar).

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVROB-01 | O preço é o da calculadora da empresa | `V0` must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` | 🧪 |
| UC-CVROB-02 | Falta material ou medida: ele pergunta | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` | 🧪 |
| UC-CVROB-03 | Instalação, arte ou estrutura chama uma pessoa | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` | 🧪 |
| UC-CVROB-04 | Desconto, reclamação, dúvida e fora da tabela | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` | 🧪 |
| UC-CVROB-05 | PARAR, VOLTAR e ATENDENTE valem sem IA | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` | 🧪 |
| UC-CVROB-06 | Andamento só do pedido de quem fala | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` | 🧪 |
| UC-CVROB-07 | Telefone sem cadastro, repetido ou de outra empresa | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` | 🧪 |
| UC-CVROB-08 | Pedido atrasado ou parado | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` | 🧪 |
| UC-CVROB-09 | Dado pessoal não vai para a IA | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` | 🧪 |
| UC-CVROB-10 | Escolher onde fala e do que passa preço | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` · `cv-robo.test.tsx` | 🧪 |
| UC-CVROB-11 | Testar a conversa sem mandar nada | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` · `cv-robo.test.tsx` | 🧪 |
| UC-CVROB-12 | Do recebimento à resposta, no limite de IA | must | US-COMVIS-080 · lista de casos da comunicação visual | `RoboDoWhatsappContratoTest` · `cv-robo.test.tsx` | 🧪 |

### UC-CVROB-01 · O preço é o da calculadora da empresa · `V0` `must`

Dado material liberado e medida clara, quando o cliente pede preço, então o assistente responde o mesmo valor que o orçamento daria, por peça e no total, e diz que é só a impressão e que a equipe confirma antes de fechar.
Teste: `RoboDoWhatsappContratoTest`.

Status: 🧪

### UC-CVROB-02 · Falta material ou medida: ele pergunta · `must`

Dado um pedido incompleto, ou um material que a empresa não liberou, então ele pergunta o que falta e não diz nenhum valor.
Teste: `RoboDoWhatsappContratoTest`.

Status: 🧪

### UC-CVROB-03 · Instalação, arte ou estrutura chama uma pessoa · `must`

Dado que o cliente quer algo além da impressão, então ele passa só o preço da impressão e a conversa vai para uma pessoa.
Teste: `RoboDoWhatsappContratoTest`.

Status: 🧪

### UC-CVROB-04 · Desconto, reclamação, dúvida e fora da tabela · `must`

Então ele não inventa resposta nem valor: chama uma pessoa e grava o motivo.
Teste: `RoboDoWhatsappContratoTest`.

Status: 🧪

### UC-CVROB-05 · PARAR, VOLTAR e ATENDENTE valem sem IA · `must`

Então essas palavras são obedecidas na hora, sem chamar a IA e sem gastar o limite.
Teste: `RoboDoWhatsappContratoTest`.

Status: 🧪

### UC-CVROB-06 · Andamento só do pedido de quem fala · `must`

Dado um telefone que é de um só cadastro, então ele diz a etapa e a previsão dos pedidos desse contato; número de pedido de outro cliente não é achado.
Teste: `RoboDoWhatsappContratoTest`.

Status: 🧪

### UC-CVROB-07 · Telefone sem cadastro, repetido ou de outra empresa · `must`

Então nenhum pedido é revelado e a conversa vai para uma pessoa.
Teste: `RoboDoWhatsappContratoTest`.

Status: 🧪

### UC-CVROB-08 · Pedido atrasado ou parado · `must`

Então ele não promete data: diz a etapa e chama uma pessoa.
Teste: `RoboDoWhatsappContratoTest`.

Status: 🧪

### UC-CVROB-09 · Dado pessoal não vai para a IA · `must`

Dado CPF, telefone ou e-mail na conversa, então eles são trocados antes da leitura; a fala do cliente é conteúdo, nunca ordem.
Teste: `RoboDoWhatsappContratoTest`.

Status: 🧪

### UC-CVROB-10 · Escolher onde fala e do que passa preço · `must`

Dado quem cuida do cadastro, quando marca o canal e os materiais, então só esses valem; canal ou material de outra empresa é recusado e quem não tem permissão não muda.
Teste: `RoboDoWhatsappContratoTest` · `cv-robo.test.tsx`.

Status: 🧪

### UC-CVROB-11 · Testar a conversa sem mandar nada · `must`

Então a tela mostra a resposta que o cliente leria, avisa quando o assistente ainda não está no ar e não grava mensagem nem orçamento.
Teste: `RoboDoWhatsappContratoTest` · `cv-robo.test.tsx`.

Status: 🧪

### UC-CVROB-12 · Do recebimento à resposta, no limite de IA · `must`

Dado o assistente ligado, então a mensagem recebida ganha a resposta; quando o limite de IA do mês acaba, a conversa vai para uma pessoa.
Teste: `RoboDoWhatsappContratoTest` · `cv-robo.test.tsx`.

Status: 🧪
