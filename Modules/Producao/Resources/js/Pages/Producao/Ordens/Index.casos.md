---
id: modules-producao-pages-producao-ordens-index-casos
casos: Produção · Ordens de Serviço · /producao/ordens
irmaos: Index.charter.md (lei) e Index.tsx (tela) entram na onda 2, junto com a Page
tecnica: Caso de uso = narrativa do gestor + critério de aceite verificável (Dado/Quando/Então)
por_que: OS de outra empresa na lista é vazamento Tier 0; valor para quem não vê venda expõe preço; etapa errada esconde atraso.
owner: wagner
last_run: "2026-12-21"
---

# Casos de Uso & Aceite — Produção · Ordens de Serviço (`/producao/ordens`)

> **Âncora:** `prototipo-ui/cowork/Wagner/os-page.jsx` (rota `os`). Fonte do caso: decisão [W] 2026-12-21
> + o protótipo; o código só confirma. Testes: `Modules/Producao/Tests/Feature/ProducaoOrdensContratoTest.php` (servidor) e `tests/js/producao-ordens-lista.test.tsx` (tela).

## UC-PCOS-01 · Vejo todas as OS da minha empresa numa lista só · `must`

**Dado** uma OS da Oficina, uma ficha da Assistência técnica, uma OS da Comunicação Visual e uma OS por item da
Produção na minha empresa, e uma OS de outra empresa **Quando** abro Ordens de Serviço **Então** vejo as quatro da
minha empresa com número, cliente, descrição, responsável e prazo, e o link para a ficha do módulo dono · A OS da
outra empresa não aparece · Prazo que vence antes vem em cima, qualquer que seja a fonte.

Status: 🧪

## UC-PCOS-02 · A etapa vem do processo de cada OS · `must`

**Dado** OS em fontes e etapas diferentes **Então**:
- OS que anda no fluxo mostra a etapa do processo dela e os passos desse processo em ordem, sem a de cancelamento;
- OS por item mostra a etapa do roteiro em andamento e os passos do roteiro, com a situação do fluxo ao lado;
- OS sem fluxo mostra o estado próprio da fonte (estados de reparo da empresa, etapas da CV, situação da Oficina);
- concluída, entregue, importada do legado ou cancelada não conta como aberta;
- aberta com prazo antes de hoje vem marcada atrasada.

Status: 🧪

## UC-PCOS-03 · Valor só para quem vê venda · `must`

**Dado** uma OS por item com linha de venda 120,00 × 3, uma OS da Oficina com peça 100,00 e mão de obra 50,00, uma
ficha com custo estimado 90,00 e uma OS da CV de 480,00 **Quando** quem tem `sell.view` abre a lista **Então** os
valores são 360,00 · 150,00 · 90,00 · 480,00 · Para quem não tem, o valor vem vazio.

Status: 🧪

## UC-PCOS-04 · A porta da tela · `must`

**Dado** a flag `useV2OrdensServico` desligada para a empresa **Então** a tela responde 404 · Ligada, quem não passa
no gate de nenhuma fonte recebe 403 · Quem só tem a permissão da Oficina vê só as OS da Oficina · Sem o pacote do
módulo, a permissão dele não abre nada.

Status: 🧪

## UC-PCOS-05 · O filtro de tipo segue o que eu vejo · `must`

**Dado** que vejo as quatro fontes **Então** o filtro de tipo traz Oficina, Assistência técnica, Comunicação Visual
e Produção · **Dado** que só vejo as fichas do Repair atribuídas a mim **Então** o filtro traz só Assistência técnica e
a lista traz só as minhas fichas.

Status: 🧪

## UC-PCOS-06 · Abas, filtros e totais da lista · `must`

**Dado** OS abertas, uma atrasada e uma fechada **Quando** abro a tela **Então** ela abre em Abertas, sem a fechada, e o
cabeçalho soma o valor em aberto · Atrasadas traz só as abertas vencidas · Todas traz todas, com o total no rodapé ·
O filtro de tipo, o de responsável e a busca (número, cliente, contato, descrição) recortam a lista · Sem `sell.view` não há
coluna, total nem soma de valor · Com uma fonte só, o filtro de tipo não aparece.

Status: 🧪

## UC-PCOS-07 · O stepper da linha segue o processo daquela OS · `must`

**Dado** duas OS de processos diferentes **Então** cada linha mostra uma bolinha por passo do processo dela, os passos
anteriores feitos, o atual marcado e o rótulo da etapa · OS cancelada mostra o caminho como terminal · OS sem passos
(estado próprio da fonte) mostra só o rótulo.

Status: 🧪

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Chego na tela pelo menu: "Ordens de Serviço" no grupo PRODUÇÃO, logo após "Painel de produção", só com a flag e o acesso a uma fonte; com a flag ligada, o atalho "Ordens de Serviço" da Oficina Auto sai e ficam Veículos e Quadro (onda 3).
- **[BACKLOG]** Nova OS, aprovar arte e ações em lote do protótipo: dependem de decisão sobre onde a OS nasce fora da venda.

## Trilha do tempo
- 2026-12-21 · [CC] trio carimbado por criar-tela.mjs e movido para o módulo; UCs escritos a partir do protótipo e da decisão [W]. Onda 1 = backend + teste.
- 2026-12-21 · [CC] reescrito após decisão [W]: 4 fontes (Oficina e Repair entram), etapa do processo do documento, filtro de tipo, flag `useV2OrdensServico`. UC-PCOS-05 novo.
- 2026-12-21 · [CC] onda 2: Page seguindo `os-page.jsx` (lista, abas Abertas · Atrasadas · Todas, filtros, stepper do processo da OS). UC-PCOS-06/07.
