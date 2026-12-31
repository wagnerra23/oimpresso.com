---
id: resources-js-pages-comunicacao-visual-atencao-casos
casos: Atenção do dia · /comunicacao-visual/atencao
irmaos: Atencao.charter.md (lei) · Atencao.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: quem descobre às 9h que a peça não está pronta já mandou a equipe.
owner: wagner
last_run: "2026-12-30"
last_run_ci: "2026-12-24 — conserto dos casos reprovados na avaliação independente; veredito vem do CI do PR. ---- 2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Atenção do dia (`/comunicacao-visual/atencao`)

> **Âncora:** SPEC US-COMVIS-077 a 079. As leituras com IA (UC-CVIA) ficam nas telas de cada trabalho e são contratadas aqui, porque compartilham limite e regra.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVATE-01 | A manhã, só com o que está gravado | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVATE-02 | Instalação ameaçada | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-03 | O que vence | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-04 | Terceiro atrasado | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-05 | Lembrete da véspera | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVATE-06 | Sugerir dia e equipe | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-07 | Resumo no sino | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-08 | Várias equipes, um responsável | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-10 | Perguntar em português | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-11 | Nada de outra empresa | must `[T0]` | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-14 | Terceiro atrasado só avisa com a função ligada | must `[T0]` | US-COMVIS-077/US-COMVIS-027 · pedido do [W] em 2026-12-30 | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-15 | Terceiro só ameaça a instalação com a função ligada | must `[T0]` | US-COMVIS-077/US-COMVIS-027 · pedido do [W] em 2026-12-30 | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-16 | Serviço a mais só avisa com a função ligada | must `[T0]` | US-COMVIS-077/US-COMVIS-065 · pedido do [W] em 2026-12-30 | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVATE-17 | A sugestão só espera o terceiro com a função ligada | must `[T0]` | US-COMVIS-077/US-COMVIS-027 · achado no mesmo conserto, em 2026-12-30 | `AtencaoDoDiaContratoTest` | 🧪 |
| UC-CVIA-01 | Medida pela foto | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVIA-02 | Estimativa não vai para a produção | must `[V0]` | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` | 🧪 |
| UC-CVIA-03 | A arte bate com o cadastro | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` | 🧪 |
| UC-CVIA-04 | Áudio vira relatório | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` | 🧪 |
| UC-CVIA-05 | Foto da instalação contra a arte | should | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` | 🧪 |
| UC-CVIA-06 | Foto da loja contra o padrão | should | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` | 🧪 |
| UC-CVIA-07 | A IA acha as colunas | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` | 🧪 |
| UC-CVIA-08 | Placas do edital | should | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVIA-09 | No limite a IA não é chamada | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVIA-10 | Gasto por pessoa e por campanha | must `[T0]` | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` | 🧪 |
| UC-CVIA-11 | Orçamento falado | must | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `IaDaRuaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVIA-12 | A falha da IA diz o que fazer | should | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · demonstração de 25/12/2026 | `IaDaRuaContratoTest` | 🧪 |
| UC-CVSIM-01 | Simular a arte na foto | should | US-COMVIS-077/US-COMVIS-078/US-COMVIS-079 · lista de casos da comunicação visual | `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |

### UC-CVATE-01 · A manhã, só com o que está gravado · `must`

**Dado** nada marcado **Então** a tela diz que está vazia. Com instalações e atrasos, eles aparecem com o que fazer.
Teste: `AtencaoDoDiaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVATE-02 · Instalação ameaçada · `must`

**Dado** uma instalação amanhã e a OS em produção, parada ou esperando terceiro **Então** aparece com a causa; com folga, não aparece. O terceiro só entra na causa com a função "Serviço de terceiro" ligada (UC-CVATE-15).
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-03 · O que vence · `must`

**Dado** licença, treinamento, documento de terceirizado, contrato ou peça no fim da vida útil **Então** cada um avisa antes, uma linha só.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-04 · Terceiro atrasado · `must`

**Dado** a função "Serviço de terceiro" ligada e a data prometida vencida **Então** aparece com os dias de atraso e o texto de cobrança pronto. Com a função desligada, não aparece (UC-CVATE-14).
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-05 · Lembrete da véspera · `must`

**Quando** há visita ou instalação amanhã **Então** o texto vem pronto, com hora, endereço e o que o cliente providencia; quem manda é a pessoa.
Teste: `AtencaoDoDiaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVATE-06 · Sugerir dia e equipe · `must`

**Quando** peço **Então** vêm até três opções com o motivo, sem choque, respeitando terceiro, documento e treinamento, cada um com a função dele ligada (UC-CVATE-17); nada é agendado.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-07 · Resumo no sino · `must`

**Dado** a função ligada **Quando** a rotina das 6h50 roda duas vezes **Então** cada pessoa que cuida das OS recebe um aviso só.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-08 · Várias equipes, um responsável · `must`

**Dado** uma OS com duas equipes **Quando** escolho o responsável **Então** vale para todas; a filial é de cada uma.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-10 · Perguntar em português · `must`

**Quando** pergunto à Jana o que tem para instalar, o que atrasou ou onde está o pedido **Então** ela responde com os dados da tela, com a permissão da pessoa.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-11 · Nada de outra empresa · `must` `[T0]`

**Então** nada da empresa 99 aparece na tela, na sugestão ou na conversa.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVIA-01 · Medida pela foto · `must`

**Dado** uma foto e um objeto de tamanho conhecido **Quando** peço **Então** vem a medida estimada, com a confiança; sem régua não há estimativa.
Teste: `IaDaRuaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVIA-02 · Estimativa não vai para a produção · `must` `[V0]`

**Dado** uma peça com medida estimada **Quando** aprovo o orçamento **Então** é recusado até alguém medir no local.
Teste: `IaDaRuaContratoTest`.

Status: 🧪

### UC-CVIA-03 · A arte bate com o cadastro · `must`

**Quando** o telefone, o nome ou o endereço escrito é outro **Então** a tela diz qual; a IA só copia o texto e o sistema compara.
Teste: `IaDaRuaContratoTest`.

Status: 🧪

### UC-CVIA-04 · Áudio vira relatório · `must`

**Quando** o técnico fala ou escreve **Então** vêm resumo, medidas e pendências para ele conferir; nada é gravado sozinho.
Teste: `IaDaRuaContratoTest`.

Status: 🧪

### UC-CVIA-05 · Foto da instalação contra a arte · `should`

**Então** a resposta é parece igual, parece diferente (e em quê) ou não deu para comparar.
Teste: `IaDaRuaContratoTest`.

Status: 🧪

### UC-CVIA-06 · Foto da loja contra o padrão · `should`

**Dado** a foto padrão da campanha **Quando** confiro a loja **Então** o parecer fica nela, para a pessoa olhar.
Teste: `IaDaRuaContratoTest`.

Status: 🧪

### UC-CVIA-07 · A IA acha as colunas · `must`

**Quando** a IA responde coluna ou campo que não existe **Então** é descartado antes de aparecer.
Teste: `IaDaRuaContratoTest`.

Status: 🧪

### UC-CVIA-08 · Placas do edital · `should`

**Quando** mando o PDF **Então** vem a lista para conferir; só vira ponto o que a pessoa guardar.
Teste: `IaDaRuaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVIA-09 · No limite a IA não é chamada · `must`

**Dado** o limite da empresa atingido, ou nenhum limite definido **Quando** peço **Então** a IA nem é chamada e a tela diz por quê; se ela falha, não conta.
Teste: `IaDaRuaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVIA-10 · Gasto por pessoa e por campanha · `must` `[T0]`

**Então** quem cuida do cadastro vê quantas respostas cada pessoa e cada campanha usou, só desta empresa.
Teste: `IaDaRuaContratoTest`.

Status: 🧪

### UC-CVIA-11 · Orçamento falado · `must`

**Quando** gravo o pedido **Então** ele aparece escrito para eu conferir e preenche as peças da calculadora; nada é gravado sozinho.
Teste: `IaDaRuaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVIA-12 · A falha da IA diz o que fazer · `should`

**Dado** que a leitura com IA falhou **Então** a tela diz para esperar, se a IA está fora (429, 401, 5xx, sem conexão), ou para trocar o arquivo, se ela recusou este pedido (400); o código vai junto para o suporte, o texto do provedor não aparece, nada muda e o uso não conta.
Teste: `IaDaRuaContratoTest`.

Status: 🧪

### UC-CVSIM-01 · Simular a arte na foto · `should`

**Quando** puxo os quatro cantos **Então** a arte acompanha a perspectiva; a imagem sai com o aviso de que é simulação.
Teste: `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

## Depois da avaliação (24/12)

### UC-CVATE-12 · Instalada e ainda aberta · `should`

**Dado** tudo instalado desde ontem **Quando** a OS continua aberta **Então** aparece o aviso para concluir; com outra ida marcada, não.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSIM-02 · Simular pela tela até salvar · `must`

**Dado** a foto e a arte escolhidas **Quando** puxo os cantos e salvo **Então** a imagem sai com a arte no lugar e o aviso de simulação.
Teste: `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVFIC-07 · Entregue com saldo, e o valor nos avisos de dinheiro · `must` `[V0]`

**Dado** a OS entregue nos últimos 60 dias e ainda com saldo **Então** ela aparece na atenção do dia. Este aviso e o de devolver ou cobrar dizem o valor só para quem vê orçamento.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVFIC-08 · Chamado, serviço a mais e dano · `should` `[T0]`

**Dado** a função de cada assunto ligada (o serviço a mais pede "Equipe de rua" e "Serviço a mais no local": UC-CVATE-16) **Então** aparecem o chamado que vence até amanhã, o serviço a mais sem resposta do cliente e o dano sem acerto; nada da vizinha.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVATE-13 · Instalada em parte · `should`

**Dada** a ida que terminou com "uma parte foi instalada" **Então** o aviso diz o que falta e pede para marcar o dia, em vez de dizer que a instalação não foi concluída.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVSIM-03 · A foto da visita serve para simular · `should`

**Dada** a visita com fotos **Quando** abro a simulação **Então** uso uma delas num toque, sem procurar o arquivo.
Teste: `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

## Função desligada não avisa (US-COMVIS-077, 027 e 065)

> Origem: pedido do [W] em 2026-12-30. A gráfica liga a função, usa e desliga com algo em aberto. A rota que daria baixa responde 404 com a função desligada, e o aviso lia o registro no banco: ficava no painel e no sino até a OS ser encerrada. Agora cada aviso segue a chave da função dele na empresa. O registro fica, e ligar de novo traz o aviso de volta. Nenhum valor nem estoque muda: só o que a tela avisa. É a regra do `RUNBOOK-ordens.md` §3: desligar volta ao comportamento de antes, sem apagar dado.

### UC-CVATE-14 · Terceiro atrasado só avisa com a função ligada · `must` `[T0]`

**Dado** um corte a laser que o terceiro prometeu para anteontem e a função "Serviço de terceiro" desligada depois disso **Quando** abro a atenção do dia **Então** o atraso não aparece na tela nem no resumo do sino; registrar a volta responde 404 e o serviço continua como enviado. Ligada de novo, o mesmo serviço volta a avisar até a volta ser registrada. Com a função ligada nada muda, e a chave de outra empresa não conta.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-15 · Terceiro só ameaça a instalação com a função ligada · `must` `[T0]`

**Dado** uma instalação marcada, um serviço da OS ainda no terceiro e a função "Serviço de terceiro" desligada depois disso **Quando** abro a atenção do dia **Então** o terceiro não entra na causa da ameaça; a instalação que a produção ameaça continua aparecendo. Ligada de novo, o mesmo serviço volta a ameaçar até ser recebido. Com a função ligada nada muda, e a chave de outra empresa não conta.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-16 · Serviço a mais só avisa com a função ligada · `must` `[T0]`

**Dado** um serviço a mais esperando o sim do cliente e a função "Serviço a mais no local" desligada depois disso **Quando** abro a atenção do dia **Então** o aviso não aparece, mesmo com a "Equipe de rua" ligada; pedir outro link e cancelar respondem 404 e o pedido continua esperando. Ligada de novo, o mesmo pedido volta a avisar até a resposta ou o cancelamento. Com as duas funções ligadas nada muda, e a chave de outra empresa não conta.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪

### UC-CVATE-17 · A sugestão só espera o terceiro com a função ligada · `must` `[T0]`

**Dado** um serviço da OS no terceiro, prometido para sexta, e a função "Serviço de terceiro" desligada depois disso **Quando** peço a sugestão de dia e equipe **Então** ela começa amanhã e não cita o terceiro. Ligada de novo, volta a começar depois do dia prometido, até o serviço ser recebido. Com a função ligada nada muda, e a chave de outra empresa não conta.
Teste: `AtencaoDoDiaContratoTest`.

Status: 🧪
