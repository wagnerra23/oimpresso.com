---
id: resources-js-pages-comunicacao-visual-ordens-casos
casos: Ordens de serviço · /comunicacao-visual/ordens
irmaos: Ordens.charter.md (lei) · Ordens.tsx (código)
tecnica: Caso de uso = narrativa do gerente da gráfica + critério de aceite verificável (Dado/Quando/Então)
por_que: a OS da CV nascia em "arte" e nada a avançava; ficava aberta para sempre e não havia onde vê-las fora do quadro do PCP.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-14 — onda E parte 1: o número da OS virou link para a ficha (Ordem.casos.md UC-CVOSF-01) e o menu passou a aparecer para quem só cuida do catálogo ou só muda a etapa (UC-CVMENU-02); os casos rodam na lane verticais-pest (OsFichaContratoTest). Os outros UCs não foram rodados nesta data. ---- 2026-12-07 — a tela ganhou o filtro Atrasadas, a ordem pelo prazo e o selo Atrasada (UC-CVPRZ-03/04); rodam na lane verticais-pest (PrazoPrometidoContratoTest) e no vitest cv-prazo deste PR; os outros UCs não foram rodados nesta data. ---- 2026-12-06 — nasce com a tela; vitest local tests/js/cv-ordens-materiais.test.tsx 5 passed (UC-CVOSL-03..05). Os casos de API rodam na lane verticais-pest deste PR (OrdensCvContratoTest)."
---

# Casos de Uso & Aceite — Ordens de serviço (`/comunicacao-visual/ordens`)

> **Âncora:** auditoria de uso de 2026-12-06 ([BRIEFING](../../../../memory/requisitos/ComunicacaoVisual/BRIEFING.md),
> lacuna B4 e I1): *"A etapa da OS (`status_etapa`) nasce `arte` e nada a avança"*, *"Não há estado entregue nem
> concluída que alguém grave"*, *"Não existe lista das OS da CV"*, *"A Agenda não tem link no menu"*.

> **Valor:** avançar a etapa não muda o valor da OS. Marcar **entregue** é o que fatura (B1, #12020): com a flag
> `comunicacao-visual.faturamento.ligado` ligada, a OS vira UMA venda do core com o total do orçamento (UC-CVOSL-06);
> desligada (padrão), só conclui (UC-CVOSL-07).

| UC | Caso | Prioridade | Teste | Status |
|---|---|---|---|---|
| UC-CVOSL-01 | A lista abre as OS em aberto desta empresa; filtrar por etapa traz as entregues | must `[T0]` | `OrdensCvContratoTest` | 🧪 |
| UC-CVOSL-02 | Avança uma etapa por vez da arte até entregue, gravando a data da entrega | must | `OrdensCvContratoTest` | 🧪 |
| UC-CVOSL-03 | Pronta para entrega pode ir direto a entregue, sem instalação | must | `OrdensCvContratoTest` · `cv-ordens-materiais.test.tsx` | 🧪 |
| UC-CVOSL-04 | Pular, voltar, mexer em entregue e OS da 99 são recusados sem gravar | must `[T0]` | `OrdensCvContratoTest` · `cv-ordens-materiais.test.tsx` | 🧪 |
| UC-CVOSL-05 | Quem só vê abre a lista sem botão; sem permissão 403 | must | `OrdensCvContratoTest` · `cv-ordens-materiais.test.tsx` | 🧪 |
| UC-CVOSL-06 | Marcar entregue pela tela com faturamento ligado gera UMA venda com o total do orçamento | must `[V0]` | `OsConcluidaPelaTelaViraVendaTest` | 🧪 |
| UC-CVOSL-07 | Com o faturamento desligado, marcar entregue só conclui a OS | must `[V0]` | `OsConcluidaPelaTelaViraVendaTest` | 🧪 |
| UC-CVMENU-01 | As abas do módulo seguem a permissão (Orçamento, Ordens, Agenda, Materiais) | should | `OrdensCvContratoTest` | 🧪 |
| UC-CVMENU-02 | Quem só cuida do catálogo ou só muda a etapa tem aba e item no menu, que leva à primeira aba | should | `OsFichaContratoTest` | 🧪 |
| UC-CVPRZ-03 | "Atrasadas" traz só as OS em aberto com o prazo passado, desta empresa, as mais atrasadas primeiro | must `[T0]` | `PrazoPrometidoContratoTest` · `cv-prazo.test.tsx` | 🧪 |
| UC-CVPRZ-04 | Ordenar pelo prazo põe o que vence antes em cima e quem não tem prazo no fim | should | `PrazoPrometidoContratoTest` · `cv-prazo.test.tsx` | 🧪 |
| UC-CVJOR-01 | Jornada: da calculadora ao aceite sem senha, e a OS nasce com as medidas | must `[V0]` | `JornadaGraficaComunicacaoVisualTest` | ⬜ |
| UC-CVJOR-02 | Jornada: etapas, agenda sem horário repetido, instalação só fecha com foto e assinatura | must | `JornadaGraficaComunicacaoVisualTest` | ⬜ |
| UC-CVJOR-03 | Jornada: OS entregue, venda lançada à mão, título e baixa | must `[V0]` | `JornadaGraficaComunicacaoVisualTest` | ⬜ |
| UC-CVJOR-04 | Jornada: a empresa vizinha não vê nem mexe no orçamento, na OS e na instalação | must `[T0]` | `JornadaGraficaComunicacaoVisualTest` | ⬜ |

## UC-CVOSL-01 · A lista abre as OS em aberto desta empresa; filtrar por etapa traz as entregues · `must` `[T0]`

**Dado** OS da empresa em arte, pronta para entrega e entregue, e uma OS da empresa 99 **Quando** o gerente abre
a lista **Então** vêm a de arte e a pronta para entrega (com os próximos passos `instalacao` e `concluida`), sem a
entregue e sem a da 99. Filtrando "Entregue", vem a entregue.

Status: 🧪

## UC-CVOSL-02 · Avança uma etapa por vez da arte até entregue, gravando a data da entrega · `must`

**Quando** o operador com `comvis.os.update_status` leva a OS por produção, acabamento, pronta para entrega,
instalação e entregue **Então** cada passo volta 200; no fim a etapa é `concluida` (mostrada como Entregue),
`data_conclusao` é hoje e o valor da OS é o mesmo.

Status: 🧪

## UC-CVOSL-03 · Pronta para entrega pode ir direto a entregue, sem instalação · `must`

**Dado** uma OS pronta para entrega **Quando** o operador clica "Marcar entregue" **Então** ela fica entregue e
sem próximos passos.

Status: 🧪

## UC-CVOSL-04 · Pular, voltar, mexer em entregue e OS da 99 são recusados sem gravar · `must` `[T0]`

**Quando** pedem para pular de arte para entrega, voltar etapa, mudar uma OS entregue ou cancelar por aqui
**Então** 422 dizendo o próximo passo certo; OS da empresa 99 é 404. Nada muda. A tela mostra a recusa e não
recarrega a lista.

Status: 🧪

## UC-CVOSL-05 · Quem só vê abre a lista sem botão; sem permissão 403 · `must`

**Dado** um usuário só com `comvis.os.view` **Então** abre a lista sem botões e avançar dá 403; sem permissão
nenhuma da CV, a lista dá 403.

Status: 🧪

## UC-CVOSL-06 · Marcar entregue pela tela com faturamento ligado gera UMA venda com o total do orçamento · `must` `[V0]`

**Dado** uma OS aprovada de um orçamento de 750,00 e o faturamento ligado **Quando** o operador a leva pela tela de
produção a pronta para entrega e marca entregue **Então** nasce uma venda do core com `final_total` 750,00 (o
`total` gravado no orçamento e a conta à mão) e a OS guarda o vínculo; antes de entregue não há venda, e uma 2ª
tentativa em entregue é recusada (422) sem criar outra venda.

Status: 🧪

## UC-CVOSL-07 · Com o faturamento desligado, marcar entregue só conclui a OS · `must` `[V0]`

**Dado** a flag de faturamento desligada (padrão) **Quando** a OS é levada até entregue pela tela **Então** fica
concluída com a data da entrega e nenhuma venda nasce.

Status: 🧪

## UC-CVMENU-01 · As abas do módulo seguem a permissão · `should`

**Quando** o menu monta o item Comunicação Visual **Então** as abas são Orçamento, Ordens de serviço, Agenda de
instalação e Materiais e acabamentos, cada uma só para quem passa no gate da tela dela: quem vê OS tem Ordens e
Agenda; quem cuida do catálogo tem Materiais.

Status: 🧪

## UC-CVMENU-02 · Quem só cuida do catálogo ou só muda a etapa tem aba e item no menu · `should`

**Dado** um usuário só com `comvis.material.manage` **Então** a única aba dele é Materiais e acabamentos, e o item
Comunicação Visual do menu leva direto a ela. **Dado** um só com `comvis.os.update_status` **Então** as abas são Ordens
e Agenda, e o item leva às Ordens. Sem permissão da CV, nenhuma aba e nenhum item. Até 2026-12-14 o item só aparecia
para quem via orçamento ou OS, e esses dois ficavam sem caminho no menu para a tela que podiam abrir.

Status: 🧪

## UC-CVPRZ-03 · "Atrasadas" traz só as OS em aberto com o prazo passado, desta empresa, as mais atrasadas primeiro · `must` `[T0]`

> **Âncora:** CR-EXT-08 ([CASOS-REAIS-EXTREME](../../../../memory/requisitos/ComunicacaoVisual/CASOS-REAIS-EXTREME.md))
> e SPEC US-COMVIS-003 ("saber onde cada OS está + prazo"). O prazo nasce no orçamento (Index.casos.md UC-CVPRZ-01/02).

**Dado** hoje 07/12/2026 e OS desta empresa com prazo 01/12 (produção), 05/12 (arte), 07/12, sem prazo e uma
entregue com prazo 01/12, e uma OS da 99 com prazo 01/12 **Quando** o gerente clica "Atrasadas" **Então** vêm
só a de 01/12 e a de 05/12, nessa ordem; a contagem do botão conta as atrasadas. Na lista, a OS em aberto com
prazo passado mostra o selo "Atrasada".

Status: 🧪

## UC-CVPRZ-04 · Ordenar pelo prazo põe o que vence antes em cima e quem não tem prazo no fim · `should`

**Quando** o gerente clica "Prazo mais perto primeiro" **Então** as OS vêm pelo prazo, da que vence antes para
a de depois, e as sem prazo no fim. Sem pedir, a lista continua com a mais nova em cima.

Status: 🧪

## UC-CVJOR-01 · Jornada: da calculadora ao aceite sem senha, e a OS nasce com as medidas · `must` `[V0]`

**Dado** uma gráfica fictícia com lona, vinil, bainha e ilhós cadastrados pela tela de Materiais, e um vendedor só com as
permissões de orçamento **Quando** ele confere uma lona de 5 × 3 m com bainha e 32 ilhós, salva, abre o PDF e gera o link, e
o cliente aceita sem estar logado **Então** o total é 880,00 (750 + 48 + 32 + 50 da emenda) na calculadora, no banco, na página
do cliente e na OS; a OS nasce uma vez só, em arte, com prazo, medidas, material e acabamentos com a quantidade (32 ilhós). 50 adesivos de 30 × 20 cm dão
962,50 (mínimo por peça e perda), não 210,00. A produção não cria orçamento nem vê o valor; o vendedor não muda etapa.

Teste: `tests/Feature/Sells/JornadaGraficaComunicacaoVisualTest.php` (`UC-CVJOR-01 …`)

Status: ⬜ — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-CVJOR-02 · Jornada: etapas, agenda sem horário repetido, instalação só fecha com foto e assinatura · `must`

**Dado** duas OS aceitas pelo link **Quando** a produção leva uma da arte à instalação, um clique por etapa, e agenda as duas
para a mesma pessoa **Então** o horário que se sobrepõe é recusado dizendo em qual OS ela está e nada grava; o horário encostado
passa. A instalação só conclui com foto antes, foto depois e assinatura, e aí sai o protocolo em PDF. Concluir a instalação ainda
não entrega a OS (backlog abaixo): "Marcar entregue" é outro clique.

Teste: `tests/Feature/Sells/JornadaGraficaComunicacaoVisualTest.php` (`UC-CVJOR-02 …`)

Status: ⬜ — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-CVJOR-03 · Jornada: OS entregue, venda lançada à mão, título e baixa · `must` `[V0]`

**Dado** o faturamento automático desligado, como vem **Quando** a OS de 880,00 é entregue **Então** nenhuma venda nem título
nasce. O caixa lança a venda à mão pelo mesmo valor: nasce um título a receber de 880,00; a baixa é recusada sem conta bancária e
passa com a conta criada só com o nome, sem dados de boleto. Título quitado, venda paga, uma baixa só.
Quem não é do Financeiro recebe 403 e a empresa vizinha 404. Título vencido em mês anterior aparece em "Só atrasados".
**Lacunas provadas:** a OS não fica ligada à venda lançada à mão, e a lona usada não sai do estoque.

Teste: `tests/Feature/Sells/JornadaGraficaComunicacaoVisualTest.php` (`UC-CVJOR-03 …`)

Status: ⬜ — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-CVJOR-04 · Jornada: a empresa vizinha não vê nem mexe no orçamento, na OS e na instalação · `must` `[T0]`

**Dado** a empresa 99 com o mesmo módulo e um usuário com todas as permissões dele **Quando** ele tenta ler, mudar, imprimir,
mandar ou aprovar o orçamento, abrir ou avançar a OS, agendar, abrir ou concluir a instalação da 98 **Então** tudo é 404, nada
muda no banco, e as listas dele (orçamentos, materiais, ordens, agenda) não trazem nada da 98.

Teste: `tests/Feature/Sells/JornadaGraficaComunicacaoVisualTest.php` (`UC-CVJOR-04 …`)

Status: ⬜ — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-CVJOR-05 · Com instalação em aberto a OS não é entregue `[V0]` `[must]`
- **Fonte:** defeito achado pela jornada de demonstração de 24/12/2026, a pedido de [W].
- **Aceite:** Dado uma OS com instalação marcada e sem comprovante · Quando clico em "Marcar entregue" · Então é recusado e a mensagem pede as fotos e a assinatura; com a instalação concluída ou cancelada, entrega.
- **Teste:** `tests/Feature/Sells/JornadaGraficaComunicacaoVisualTest.php` — `UC-CVJOR-05`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-CVJOR-06 · Instalação não se marca em data passada `[must]`
- **Fonte:** decisão de [W] em 24/12/2026, textual: *"Fazer as quatro"*.
- **Aceite:** Dado uma OS pronta para instalar · Quando marco para ontem · Então é recusado com a mensagem para escolher hoje ou um dia à frente, e nada é gravado; para hoje, mesmo num horário que já passou, marca.
- **Teste:** `tests/Feature/Sells/JornadaGraficaComunicacaoVisualTest.php` — `UC-CVJOR-06`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

### UC-CVMUD-14 · A peça pronta que ninguém busca aparece com os dias de espera · `should`

**Dado** duas OS na etapa Entrega e a função "entregas" ligada **Quando** abro o filtro Pronta para entrega **Então** a que espera há mais tempo vem primeiro, com "Esperando há N dias" e a prateleira. Desligada, a lista é a de antes.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVFIC-16 · No celular cada OS é um cartão · `should`

**Dado** a tela com menos de 768 px **Então** cada OS vira um cartão com número, cliente, prazo, etapa e botão, sem rolar de lado.
Teste: `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-19 · A lista só oferece o passo que a OS aceita · `must`

**Dada** a OS na etapa Instalação **Quando** ninguém foi marcado **Então** o destaque é "Agendar instalação" e "Marcar entregue" fica discreto; com ida por concluir, o destaque é "Ver a instalação" e "Marcar entregue" nem aparece, porque seria recusado; com a ida concluída, entregar volta ao destaque. **Dada** a OS que já estava em Arte quando "Só produzir com arte e sinal" foi ligada **Então** a lista diz o que falta e leva à ficha. Duas lojas com o mesmo nome levam o código.
Teste: `OrdensCvContratoTest` · `OsDaCalculadoraContratoTest` · `RedeDeLojasContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

## Backlog — prosa honesta, sem id

- `[BACKLOG]` **Concluir a instalação avançar a OS sozinha** (hoje é o botão) — lacuna B4, segunda metade.

## Trilha do tempo
- 2026-12-06 · [CC] carimbado por criar-tela.mjs e preenchido com os casos da auditoria de uso (B4, I1).
- 2026-12-07 · UC-CVOSL-06/07: a conclusão pela tela chega ao faturamento (B1+B4), uma vez; lane verticais-pest.
- 2026-12-07 · [CC] prazo prometido: filtro Atrasadas e ordem pelo prazo (UC-CVPRZ-03/04, CR-EXT-08).
- 2026-12-14 · [CC] onda E: o número abre a ficha da OS (Ordem.casos.md) e o menu segue as abas (UC-CVMENU-02).
- 2026-12-24 · [CC] UC-CVJOR-01..04: a jornada inteira da gráfica pela Comunicação Visual, por HTTP, da calculadora à baixa.
