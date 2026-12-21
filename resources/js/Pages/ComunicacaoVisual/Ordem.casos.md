---
id: resources-js-pages-comunicacao-visual-ordem-casos
casos: Ficha da OS · /comunicacao-visual/ordens/{id}
irmaos: Ordem.charter.md (lei) · Ordem.tsx (código)
tecnica: Caso de uso = narrativa de quem produz na gráfica + critério de aceite verificável (Dado/Quando/Então)
por_que: a lista das OS dizia onde cada uma estava, mas nenhuma tela dizia o que produzir, e a API de apontamentos não tinha tela.
owner: wagner
last_run: "2026-12-21"
last_run_ci: "2026-12-14 — nasce com a tela (onda E, parte 1); os casos rodam na lane verticais-pest (MySQL) deste trabalho, OsFichaContratoTest. Sem MySQL local: verificado só php -l, bun build da tela e os guards do repo."
---

# Casos de Uso & Aceite — Ficha da OS (`/comunicacao-visual/ordens/{id}`)

> **Âncora:** onda E do gerente de gabinete ("telas da gráfica no ar", 2026-12-14). A lista das OS
> ([`Ordens.casos.md`](Ordens.casos.md)) mostrava número, cliente e etapa; as peças com medida, material e
> acabamento só existiam no banco, e o hub dizia "Apontamentos — em breve" com a API pronta desde o Sprint 1.

> **Valor:** a ficha não mostra preço. Apontar não muda a etapa nem o valor da OS.

| UC | Caso | Prioridade | Teste | Status |
|---|---|---|---|---|
| UC-CVOSF-01 | A ficha abre a OS desta empresa com peças, arquivo e instalação; a OS da 99 é 404 | must `[T0]` | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-02 | As peças trazem medida, material e o nome dos acabamentos, sem preço | must | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-03 | Quem só vê abre a ficha sem ações nem link do orçamento; sem permissão 403 | must | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-04 | Iniciar e finalizar a produção pela ficha aparece nela, com os m² produzidos | must | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-05 | A Agenda aberta pela ficha já vem com a OS escolhida; OS da 99 é ignorada | should `[T0]` | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-06 | A tela do instalador sabe a OS da instalação, para abrir a ficha | should `[T0]` | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-07 | OS faturada mostra a venda gerada, só se a venda for desta empresa | should `[T0]` | `OsFichaContratoTest` | 🧪 |

## UC-CVOSF-01 · A ficha abre a OS desta empresa com peças, arquivo e instalação; a OS da 99 é 404 · `must` `[T0]`

**Dado** uma OS da empresa 98 em produção, com uma peça, um arquivo e uma instalação agendada, e uma OS gêmea da
empresa 99 com o mesmo tipo de dado e um apontamento **Quando** o operador abre a ficha da OS da 98 **Então** vêm a
etapa Produção com o próximo passo Acabamento, o cliente, o orçamento, o arquivo e a instalação da 98, e nada da 99
(nem arquivo, nem instalação, nem apontamento). Abrir a OS da 99 dá 404.

Status: 🧪

## UC-CVOSF-02 · As peças trazem medida, material e o nome dos acabamentos, sem preço · `must`

**Dado** a peça "Faixa" de 3 × 1 m, 2 unidades, 6 m², em lona, com ilhós e bainha **Quando** a ficha abre **Então**
a peça mostra exatamente isso, e nenhum preço, subtotal ou valor de acabamento chega à tela.

Status: 🧪

## UC-CVOSF-03 · Quem só vê abre a ficha sem ações nem link do orçamento; sem permissão 403 · `must`

**Dado** um usuário só com `comvis.os.view` **Então** ele abre a ficha sem botão de etapa, sem agendar, sem apontar e
sem o link do orçamento (o número aparece sem link). O operador com `comvis.os.update_status` e
`comvis.apontamento.create` tem as ações. Sem permissão da CV, 403.

Status: 🧪

## UC-CVOSF-04 · Iniciar e finalizar a produção pela ficha aparece nela, com os m² produzidos · `must`

**Quando** o operador inicia a produção da peça na "Plotter 1" **Então** a ficha mostra o apontamento aberto dele
nesta OS. **Quando** ele finaliza com 6,5 m² **Então** a ficha lista o apontamento finalizado com 6,5 m² produzidos
de 6 m² orçados e o nome do operador, e não há mais apontamento aberto. A etapa e o valor da OS não mudam. Com um
apontamento aberto noutra OS, a tela não oferece iniciar e leva até a OS dele.

Status: 🧪

## UC-CVOSF-05 · A Agenda aberta pela ficha já vem com a OS escolhida; OS da 99 é ignorada · `should` `[T0]`

**Quando** o gerente clica "Agendar instalação" na ficha **Então** a Agenda abre com `?os={id}` e o formulário já
vem com a OS escolhida. Um `?os=` de OS da 99 (ou de OS encerrada) é ignorado: nada vem escolhido.

Status: 🧪

## UC-CVOSF-06 · A tela do instalador sabe a OS da instalação, para abrir a ficha · `should` `[T0]`

**Dado** uma instalação agendada pela OS **Quando** o instalador abre a instalação **Então** ela traz o id da OS e a
tela oferece "Ver a OS: peças, medidas e arte". A instalação da 99 continua não encontrada.

Status: 🧪

## UC-CVOSF-07 · OS faturada mostra a venda gerada, só se a venda for desta empresa · `should` `[T0]`

**Dado** a OS ligada a uma venda da empresa **Então** a ficha mostra o número da venda com link para ela. Se a
ligação apontar para uma venda de outra empresa (linha corrompida), a ficha não mostra venda nenhuma.

Status: 🧪

## UC-CVOSF-08 · A OS abre ao lado da conversa da Jana, sem o menu e cabendo em 576px · `must`

**Quando** a ficha abre pelo link da Jana
(`/comunicacao-visual/ordens/{id}`) com `lado=1`, num quadro de 576px **Então** não há o menu do sistema (moldura
`lado`, UC-SHELL-09), nenhum elemento passa da largura do quadro e não há rolagem lateral; sem erro de JS e sem falha
crítica ou séria de acessibilidade. É a mesma rota, o mesmo controlador e as mesmas ações da ficha inteira
(UC-JUNICA-32). Teste: `tests/Browser/ComunicacaoVisual/ComunicacaoVisualTelasBrowserTest.php`, os dois
`UC-CVOSF-08 …`; na falha, o teste lista o que vazou.

Status: ⬜

## UC-CVOSF-09 · A etapa que a Jana preencheu espera a pessoa salvar na ficha · `should` `[T0]`

**Dado** que a Jana preencheu pela conversa a próxima etapa da OS (UC-JUNICA-34) **Quando** a pessoa abre a ficha
**Então** vê "A Jana preencheu, falta você salvar" com a etapa de → para. **Salvar** é o mesmo avançar etapa da tela,
com o id do rascunho; o servidor confere de novo permissão e etapa. **Descartar** fecha o rascunho e a OS fica como
estava. Se a OS mudou depois que a Jana preencheu, o aviso diz isso, mostra a etapa de agora e só oferece
Descartar; se um colega salvou com a ficha já aberta, o Salvar volta "mudou" e a ficha recarrega (UC-JUNICA-37).
Acima do Salvar, o aviso diz que a OS não volta de etapa depois de salva (UC-JUNICA-38).

Status: 🧪 (`tests/js/cv-ordem-rascunho-jana.test.tsx` e `OsRascunhoDaJanaTest`)

## UC-CVOSF-10 · Da OS entregue à prévia da NFS-e · `should` `[T0]`

**Dado** uma OS entregue que já virou venda **Quando** quem emite nota (`nfse.emit`) toca em "Emitir NFS-e" **Então** abre
a emissão com o cliente, a descrição e o valor da parte de serviço da venda (`/nfse/emitir?transaction_id=…&separada=1`,
UC-NFSEM-08); a ficha só leva até lá, quem emite é a tela do NFSe. Sem a permissão ou antes de entregar o botão não
aparece; entregue e ainda sem venda, a ficha diz que a NFS-e sai depois que a OS virar venda. OS de outra empresa é 404.
Teste: `tests/js/cv-ordem-nfse.test.tsx` · `OsFichaContratoTest` (`UC-CVOSF-10 …`) ·
`e2e/usabilidade-tarefas/tarefas2-producao.spec.ts` (T26).

Status: 🧪

## Backlog — prosa honesta, sem id

- `[BACKLOG]` Imprimir a ficha da OS para a produção (folha de produção em PDF), no mesmo padrão do PDF do orçamento.
- `[BACKLOG]` Concluir a instalação avançar a OS sozinha (lacuna B4, segunda metade; já no backlog da lista).

## Trilha do tempo
- 2026-12-14 · [CC] nasce na onda E (telas da gráfica no ar, parte 1): ficha, apontamento pela tela e Agenda com a OS escolhida.
- 2026-12-15 · [CC] UC-CVOSF-08: a ficha ao lado da conversa da Jana, medida a 576px (etapa 3 do RUNBOOK-tela-unica §8).
- 2026-12-15 · [CC] UC-CVOSF-09: o rascunho da Jana aparece na ficha com Salvar e Descartar.
- 2026-12-15 · [CC] UC-CVOSF-09: o Salvar sobre OS que um colega mudou não grava e mostra a etapa de agora (UC-JUNICA-37).
- 2026-12-15 · [CC] UC-CVOSF-09: o aviso diz antes do Salvar que a etapa não tem volta (UC-JUNICA-38).
- 2026-12-21 · [CC] UC-CVOSF-10: "Emitir NFS-e" na ficha entregue, da régua de usabilidade (T26).
