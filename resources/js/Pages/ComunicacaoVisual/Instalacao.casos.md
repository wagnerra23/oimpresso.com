---
id: resources-js-pages-comunicacao-visual-instalacao-casos
casos: Instalação no celular · /comunicacao-visual/instalacoes/{id}
irmaos: Instalacao.charter.md (lei) · Instalacao.tsx (código)
tecnica: Caso de uso = narrativa do instalador + critério de aceite verificável (Dado/Quando/Então)
por_que: o instalador só deixa o comprovante se a tela abrir a instalação certa e se a foto recusada não parecer enviada; instalação ou cliente de outra empresa na tela é vazamento.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — a tela ganhou as abas do módulo no topo (Vitest tests/js/cv-instalacao.test.tsx, 7 casos, verde local). ---- 2026-12-24 — aviso no lugar do erro 500; veredito vem do CI do PR. ---- 2026-12-24 — conserto dos casos reprovados na avaliação independente; veredito vem do CI do PR. ---- 2026-12-24 — funções da equipe de rua, desligadas por empresa (UC-CVRUA-02..04, 07..09, 14 e 15); os outros UCs seguem como estavam. ---- 2026-12-14 — onda E parte 1: a tela ganhou o link 'Ver a OS' para a ficha da OS (Ordem.casos.md UC-CVOSF-06, OsFichaContratoTest na lane verticais-pest). Os outros UCs não foram rodados nesta data. ---- 2026-11-21 — UC-CVCEL-01..03 e 07..09 viram ✅: verdict pass no manifesto publicado (scripts/casos-test-results.json); GH run 44573304458 (verticais-pest, PR #11256) também os passou. UC-CVCEL-04..06 e 10 (vitest, tests/js/cv-instalacao.test.tsx) passam no CI mas ainda não estão no manifesto, então seguem 🧪. ---- 2026-11-18 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Instalação no celular (`/comunicacao-visual/instalacoes/{id}`)

> **Âncora:** SPEC [US-COMVIS-007](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md) — "Comprovante
> instalação: foto + assinatura digital" — e o UC-PCV-25 do protótipo da Produção. A regra do que o
> comprovante aceita é da API e está em [`Index.casos.md`](Index.casos.md) UC-CVINST-11..14; aqui fica só o
> que é da tela.

> Sem impacto em valor ou estoque.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVCEL-01 | A tela mostra OS, cliente, endereço, horário, equipe e o que o comprovante já tem | must | US-COMVIS-007 · UC-PCV-25 | `InstalacaoTelaContratoTest` | ✅ |
| UC-CVCEL-02 | Instalação de outra empresa é não encontrada | must `[T0]` | US-COMVIS-007 | `InstalacaoTelaContratoTest` | ✅ |
| UC-CVCEL-03 | Sem permissão não abre; quem só vê abre sem poder registrar | must | US-COMVIS-007 | `InstalacaoTelaContratoTest` | ✅ |
| UC-CVCEL-04 | A foto vai para a API; enviada recarrega o comprovante, recusada aparece no alerta | must | US-COMVIS-007 · UC-PCV-25 | `cv-instalacao.test.tsx` | 🧪 |
| UC-CVCEL-05 | A assinatura só sai com desenho, nome e aceite do cliente, e vai para a API com os três | must | US-COMVIS-007 · UC-PCV-25 | `cv-instalacao.test.tsx` | 🧪 |
| UC-CVCEL-06 | Concluir só libera com os três itens; concluída não oferece mais nada | must | US-COMVIS-007 · UC-PCV-25 | `cv-instalacao.test.tsx` | 🧪 |
| UC-CVCEL-07 | O protocolo traz OS, cliente, endereço, horários, equipe, as duas fotos e a assinatura com o aceite | must | US-COMVIS-007 · UC-PCV-25 | `InstalacaoProtocoloContratoTest` | ✅ |
| UC-CVCEL-08 | Instalação ainda não concluída não tem protocolo | must | US-COMVIS-007 · UC-PCV-25 | `InstalacaoProtocoloContratoTest` | ✅ |
| UC-CVCEL-09 | Concluída devolve o PDF; outra empresa é não encontrada; sem permissão 403 | must `[T0]` | US-COMVIS-007 · UC-PCV-25 | `InstalacaoProtocoloContratoTest` | ✅ |
| UC-CVCEL-10 | Concluída oferece "Baixar protocolo (PDF)"; aberta não oferece | must | US-COMVIS-007 · UC-PCV-25 | `cv-instalacao.test.tsx` | 🧪 |

## UC-CVCEL-01 · A tela mostra OS, cliente, endereço, horário, equipe e o que o comprovante já tem · `must`

**Dado** uma instalação agendada de 19/11/2026 09:00 a 11:00, de uma OS cujo orçamento é de um cliente com
endereço, e a foto antes já enviada **Quando** o instalador abre a instalação **Então** a tela traz a OS, o
nome e o endereço do cliente com número e bairro, o horário, a equipe, foto antes marcada, foto depois e assinatura pendentes.

Status: ✅ — verde no manifesto publicado (`scripts/casos-test-results.json`, verdict pass).

## UC-CVCEL-02 · Instalação de outra empresa é não encontrada · `must` `[T0]`

**Quando** o instalador abre o endereço de uma instalação da empresa 99 **Então** 404, e nada dela aparece.
Controle: a da própria empresa abre.

Status: ✅ — verde no manifesto publicado (`scripts/casos-test-results.json`, verdict pass).

## UC-CVCEL-03 · Sem permissão não abre; quem só vê abre sem poder registrar · `must`

**Quando** quem não tem permissão da CV abre a instalação **Então** 403. Com `comvis.os.view` abre e não pode
registrar; com `comvis.os.update_status` pode registrar.

Status: ✅ — verde no manifesto publicado (`scripts/casos-test-results.json`, verdict pass).

## UC-CVCEL-04 · A foto vai para a API; enviada recarrega o comprovante, recusada aparece no alerta · `must`

**Quando** o instalador escolhe a foto antes **Então** ela vai para `POST …/instalacoes/{id}/fotos` com o tipo
`foto_antes`; com 201 a tela recarrega só o comprovante. Com 422 "A instalação está concluída e não recebe mais
comprovante." aparece o alerta "Não gravado" com essa mensagem e nada recarrega.

Status: 🧪

## UC-CVCEL-05 · A assinatura só sai com desenho, nome e aceite do cliente, e vai para a API com os três · `must`

**Dado** as duas fotos enviadas e a assinatura pendente **Quando** o cliente assina no quadro **Então**
"Salvar assinatura" continua travado até o instalador escrever o nome de quem assinou e marcar o aceite do
cliente. Salvando, vai para `POST …/instalacoes/{id}/assinatura` o PNG, o nome sem espaços nas pontas e
`consentimento: true`; com 201 a tela recarrega só o comprovante. Com a assinatura já colhida o quadro some.

Status: 🧪

## UC-CVCEL-06 · Concluir só libera com os três itens; concluída não oferece mais nada · `must`

**Dado** só a foto antes **Então** "Concluir instalação" está travado e a tela diz que libera com foto antes,
foto depois e assinatura. **Dado** os três **Quando** o instalador conclui **Então** vai para
`POST …/instalacoes/{id}/concluir` e, com 200, a tela recarrega o comprovante e a instalação. Concluída, não há
botão de foto nem de concluir, e aparece "Instalação concluída".

Status: 🧪

## UC-CVCEL-07 · O protocolo traz OS, cliente, endereço, horários, equipe, as duas fotos e a assinatura com o aceite · `must`

**Dado** uma instalação agendada de 19/11/2026 09:00 a 11:00, com foto antes, foto depois e a assinatura de
"Marta Ribeiro", concluída às 11:10 **Quando** o protocolo é gerado **Então** ele traz a empresa, a OS, o nome
e o endereço do cliente, "19/11/2026 09:00 às 11:00", a conclusão "19/11/2026 11:10", a equipe, o veículo, as
duas fotos e a assinatura como imagem, "Assinado por Marta Ribeiro" e a hora em que o cliente aceitou guardar
a assinatura. As imagens vão dentro do PDF; o PDF não busca nada na rede.

Status: ✅ — verde no manifesto publicado (`scripts/casos-test-results.json`, verdict pass).

## UC-CVCEL-08 · Instalação ainda não concluída não tem protocolo · `must`

**Dado** os três comprovantes gravados mas a instalação ainda não concluída **Quando** alguém pede o protocolo
**Então** 422 "O protocolo sai depois de concluir a instalação."

Status: ✅ — verde no manifesto publicado (`scripts/casos-test-results.json`, verdict pass).

## UC-CVCEL-09 · Concluída devolve o PDF; outra empresa é não encontrada; sem permissão 403 · `must` `[T0]`

**Quando** quem tem `comvis.os.view` pede o protocolo da instalação concluída **Então** recebe o PDF
(`application/pdf`, começa com `%PDF-`). O protocolo de uma instalação da empresa 99 dá 404, e quem não tem
permissão da CV recebe 403.

Status: ✅ — verde no manifesto publicado (`scripts/casos-test-results.json`, verdict pass).

## UC-CVCEL-10 · Concluída oferece "Baixar protocolo (PDF)"; aberta não oferece · `must`

**Dado** uma instalação concluída **Quando** alguém abre a tela **Então** o aviso "Instalação concluída" traz o
link "Baixar protocolo (PDF)" para `/comunicacao-visual/instalacoes/{id}/protocolo`, abrindo em outra aba. Com a
instalação aberta o link não aparece (o protocolo só existe depois de concluir — UC-CVCEL-08).

Status: 🧪

## Equipe de rua no local (US-COMVIS-064 e 065)

### UC-CVRUA-02 · Chegada e saída viram custo · `must` `[V0]`

**Dado** duas idas **Quando** registro chegada e saída **Então** os minutos somam e entram no custo real da OS.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-03 · Segurança e carga antes de começar · `must`

**Dado** a lista de segurança em aberto **Quando** registro a chegada **Então** é recusado dizendo o que falta.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-04 · Análise de risco do dia · `must`

**Dado** uma instalação que exige análise de risco **Quando** só existe a de ontem **Então** não começa; assinada hoje, começa.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-07 · Dano no local · `must` `[V0]`

**Quando** registro o dano com foto, responsável, custo e acerto **Então** só o da gráfica pesa no custo da OS.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-08 · Diário de obra · `should`

**Quando** registro o dia **Então** ficam equipe, clima, avanço e foto.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-09 · Material gasto no local · `must` `[V0]`

**Quando** registro o que foi gasto **Então** o estoque baixa ao custo do lote e entra no custo da OS.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-14 · Sem internet · `must`

**Dado** o celular sem sinal **Quando** tiro a foto **Então** ela fica na fila e sobe sozinha; se a API recusar, sai da fila e aparece.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

### UC-CVRUA-15 · No local, na ordem do trabalho · `must`

**Quando** o instalador abre **Então** registra chegada, análise de risco e serviço a mais, e recebe o link do cliente.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

## Depois da avaliação (24/12)

### UC-CVCEL-13 · O que instalar, sem preço · `must`

**Dado** o instalador que não abre a ficha da OS **Quando** abre a instalação **Então** vê peças, medidas, material, observação e arte, sem preço e sem atalho que daria 403.
Teste: `InstalacaoTelaContratoTest` · `tests/js/cv-instalacao.test.tsx`.

Status: 🧪

### UC-CVRUA-19 · Baixa por engano volta ao estoque · `must` `[V0]`

**Dado** material baixado por engano **Quando** desfaço **Então** a quantidade volta ao mesmo lote e ao saldo, e o custo sai da OS; desfazer de novo é recusado.
Teste: `EquipeDeRuaContratoTest` · `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

### UC-CVRUA-20 · Saída esquecida · `must`

**Dado** a chegada de outro dia sem saída **Quando** registro a saída **Então** pede a hora; concluir usa a hora do último comprovante, e nenhuma ida passa de 16 horas.
Teste: `EquipeDeRuaContratoTest` · `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

### UC-CVRUA-21 · Ida perdida também custa · `must` `[V0]`

**Dado** a equipe que foi e não instalou **Quando** registro que não deu **Então** o tempo no local, ou o informado, entra no custo da OS.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-22 · Dois cliques e dado inválido · `must`

**Quando** o banco recusa por concorrência ou por dado inválido **Então** a resposta é um aviso (409 ou 422), não erro 500.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-23 · Sessão vencida não perde a foto · `must`

**Dado** a foto na fila **Quando** o servidor responde 401, 419, 429 ou 5xx **Então** ela fica no aparelho e, se foi a sessão, a tela oferece entrar de novo; recusa definitiva sai da fila e aparece.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

## Segunda avaliação (24/12)

### UC-CVRUA-24 · Lista no lugar da data · `must`

**Quando** a chamada manda uma lista onde vai uma data ou uma busca **Então** volta um aviso (422), não erro 500.
Teste: `ManutencaoContratoTest`.

Status: 🧪

## Depois do percurso de 24/12

### UC-CVRUA-25 · Quem está no local confere e libera a chegada · `must`

**Dado** a OS com item de segurança ou carga sem conferir **Quando** o instalador abre a instalação **Então** ele vê a lista, marca ali mesmo e a chegada libera; ficam o nome e a hora de quem conferiu. Documento e material continuam sendo conferidos na ficha da OS, e quem não está na equipe daquela instalação não marca.
Teste: `EquipeDeRuaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVRUA-27 · O link do serviço a mais não se perde · `must` `[V0]`

**Dado** o serviço a mais que espera o sim **Quando** o link se perdeu ou venceu **Então** a pessoa gera outro, que se copia ou se abre no WhatsApp, e o antigo deixa de abrir; pedido cancelado não é cobrado e a página do cliente diz que foi cancelado. Pedido já respondido não muda.
Teste: `EquipeDeRuaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVRUA-28 · Material não achado e dano acertado na tela · `should`

**Quando** procuro um material que não existe **Então** a tela diz que não achou. **Dado** um dano registrado **Quando** quem coordena marca como acertado e escreve o combinado **Então** ele sai do aberto, mesmo com a obra já concluída; quem é só da rua não vê o botão.
Teste: `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVRUA-31 · De onde saiu o material · `must` `[T0]`

**Dada** a empresa com mais de uma unidade **Quando** escolho o material gasto **Então** a tela pergunta de onde saiu, com o saldo de cada uma, e já traz a unidade da OS ou a que tem mais saldo. A quantidade diz a unidade de medida. Com uma unidade só, nada se pergunta.
Teste: `EquipeDeRuaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVRUA-32 · Cada ida confere a sua segurança · `must`

**Dada** a OS com duas idas **Quando** uma equipe confere o item de segurança **Então** ele continua pendente para a outra. Remarcar pede a conferência de novo. O que quem coordena marca na ficha da OS vale para todas as idas.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-34 · A baixa gravada diz quanto e de onde · `should`

**Quando** o material gasto é gravado **Então** a linha mostra a quantidade com vírgula e unidade de medida e, com mais de uma unidade da empresa, de qual saiu.
Teste: `EquipeDeRuaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪
