---
id: modules-crm-pages-crm-funil-index-casos
casos: Crm · Funil de vendas · /crm/funil
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do vendedor + critério de aceite verificável (Dado/Quando/Então)
por_que: o funil mostra valores de negócio e clientes. Errar o escopo vaza negócio de outra empresa; errar a etapa final deixa um ganho voltar a aberto e distorce a previsão.
owner: wagner
last_run: "2026-12-30"
last_run_nota: "2026-12-30: a planilha segue a busca e o responsável da tela (UC-VDNEG-21); os outros casos foram relidos contra o diff e não mudam. 2026-12-24: soma e quantidade da coluna vêm do banco; o casco do sistema (menu) faltava e entrou; com funções ligadas, funis próprios, motivo da perda, vários de uma vez, planilha e WhatsApp. UCs 01 a 06 relidos contra o diff; o 06 passa a somar a etapa inteira, não só os cartões à mostra. 2026-12-14 onda F-backend: busca e filtro por responsável no servidor; KPIs seguem do funil inteiro (UC-CRMFN-06). 2026-12-14 onda F de usabilidade (só apresentação): mover recusado avisa e recarrega o quadro, erros do Novo negócio ligados ao campo, \"Criar negócio\" desativado diz o que falta, carga adiada com \"Tentar de novo\". Valor e conta não mudaram; UCs relidos contra o diff, nenhum muda. 2026-11-25 CRM-10/11: cabeçalho único do CRM (título, contexto, selo, Adicionar lead) e barra de abas — nenhum UC muda de comportamento; UCs relidos contra o diff. 2026-11-25 CRM-03: gavetas, janelas e menus montam no .cockpit (prop container) — nenhum UC muda de comportamento; UCs relidos contra o diff."
---

<!-- REVALIDAÇÃO 2026-12-28 (G-6): mudou margens da ficha, nomes de etapa por extenso e leitura do cartão fechado (UC-VDNEG-17 a 19). Os testes da área (Vendas, em MySQL local, e crm-vendas-telas.test.tsx) foram reexecutados e passam; os outros casos não mudam de texto. -->

# Casos de Uso & Aceite — Crm · Funil de vendas (`/crm/funil`)

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10558). Nada do
> comportamento coberto pelos UCs mudou. Lane `PHP / Pest (Verticais · MySQL)` disparada no branch, run
> [42224015385](https://github.com/wagnerra23/oimpresso.com/actions/runs/42224015385): `CrmFunilContratoTest` 5 testes, 53 asserções, 0 skipped (verde).

> **Âncora:** SPEC Crm US-CRM-092 (critérios 1-6), [ADR 0441](../../../../../../../memory/decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md)
> e o [charter](Index.charter.md). Os UCs não derivam do `.tsx`.

---

## UC-CRMFN-01 · Só quem tem permissão abre o funil · `must`

**Dado** um usuário sem `crm.funil.ver` · **Quando** abre `/crm/funil` · **Então** recebe 403; e **Dado**
`crm.funil.ver` · **Então** recebe Inertia `Crm/Funil/Index` com as 6 etapas, sem poder editar.

- **Teste:** `Modules/Crm/Tests/Feature/CrmFunilContratoTest.php` — `UC-CRMFN-01 · sem permissão o funil é 403; com crm.funil.ver abre as 6 etapas`.

Status: 🧪 — CT 100 MySQL 2026-10-26: 5 passed (53 assertions) no arquivo.

---

## UC-CRMFN-02 · Só os negócios da minha empresa · `must` [T0]

**Dado** negócios na minha empresa e na outra · **Quando** a lista carrega · **Então** só aparecem os
meus, com título, etapa, valor e cliente.

- **Teste:** mesmo arquivo — `UC-CRMFN-02 · lista os negócios da própria empresa, nunca os da outra [T0]`.

Status: 🧪

---

## UC-CRMFN-03 · Criar negócio · `must`

**Dado** `crm.funil.editar` · **Quando** crio um negócio com cliente do cadastro e valor · **Então** ele
nasce em Lead, comigo como responsável, valor com 2 casas; cliente de outra empresa ou valor negativo
são recusados; sem `crm.funil.editar`, 403.

- **Teste:** mesmo arquivo — `UC-CRMFN-03 · criar negócio exige crm.funil.editar, nasce em Lead e recusa cliente de outra empresa`.

Status: 🧪

---

## UC-CRMFN-04 · Mover de etapa · `must` [T0]

**Dado** um negócio meu · **Quando** arrasto ou escolho outra etapa · **Então** a etapa muda e a
transição fica gravada; Ganho e Perdido são finais (não voltam); negócio de outra empresa dá 404.

- **Teste:** mesmo arquivo — `UC-CRMFN-04 · mover de etapa grava a transição; ganho não volta; negócio de outra empresa dá 404 [T0]`.

Status: 🧪

---

## UC-CRMFN-05 · Indicadores do funil · `should`

**Dado** negócios em várias etapas · **Quando** o resumo carrega · **Então** a soma por etapa e a previsão
do mês contam só os negócios da minha empresa.

- **Teste:** mesmo arquivo — `UC-CRMFN-05 · o resumo soma por etapa e prevê o fechamento do mês só com negócios da empresa`.

Status: 🧪

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** O item "Funil" aparece no menu do CRM só para quem tem `crm.funil.ver` (E2E de alcance).
- **[BACKLOG]** Soltar em Ganho/Perdido abre a confirmação antes de gravar (E2E do quadro).

## Trilha do tempo
- 2026-10-26 · [C] trio nascido com a tela (US-CRM-092 · ADR 0441).

---

## UC-CRMFN-06 · Buscar e filtrar o funil por responsável · `should` [T0]

**Dado** negócios de dois responsáveis da minha empresa (e um negócio parecido na empresa vizinha)
**Quando** busco por título ou cliente, ou escolho um responsável
**Então** a tela pede `?q=` / `?responsavel=` e o servidor devolve só os negócios que batem, só desta empresa ·
o total de cada coluna é a soma dos cartões que a coluna mostra (fórmula de antes, sobre o recorte) ·
os indicadores do topo (Em aberto, Ganhos, Previsão do mês) seguem do funil inteiro e a tela avisa isso ·
as opções de responsável são só pessoas desta empresa · responsável inválido é ignorado · sem `crm.funil.ver`, 403.

Status: 🧪 — onda F-backend 2026-12-14; `CrmFunilContratoTest` (lane Verticais). Mexe em soma exibida (coluna): ver tabela antes→depois no PR.

---

## UC-CRMFN-07 · Com mais de 100 negócios na etapa · `must`

Com mais de 100 negócios na etapa, a soma da coluna vem do banco e bate com o topo.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-CRMFN-07 · com mais de 100 negócios na etapa, a soma da coluna vem do banco e bate com o topo`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMFN-08 · Repetir a etapa não grava passagem falsa · `must`

Repetir a etapa não grava passagem falsa, e quem mudou fica gravado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-CRMFN-08 · repetir a etapa não grava passagem falsa, e quem mudou fica gravado`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-09 · Vendedor vê só os seus · `must`

Vendedor vê só os seus, gerente de equipe vê a equipe, quem gerencia vendas vê todos.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-09 · vendedor vê só os seus, gerente de equipe vê a equipe, quem gerencia vendas vê todos`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-10 · Passar tudo de quem saiu para outro · `must`

Passar tudo de quem saiu para outro, com as tarefas abertas; fechado não muda.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-10 · passar tudo de quem saiu para outro, com as tarefas abertas; fechado não muda`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-11 · Mudança em massa passa pelas mesmas regras e diz quem ficou · `must`

Mudança em massa passa pelas mesmas regras e diz quem ficou.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-11 · mudança em massa passa pelas mesmas regras e diz quem ficou`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-12 · Exporta o funil em planilha · `must`

Exporta o funil em planilha, com acento, e texto perigoso não vira fórmula.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-12 · exporta o funil em planilha, com acento, e texto perigoso não vira fórmula`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-04 · Conversa do WhatsApp vira negócio com o contato certo · `must` [T0]

Conversa do WhatsApp vira negócio com o contato certo, e o segundo clique abre o mesmo; a da vizinha dá 404.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-04 · conversa do WhatsApp vira negócio com o contato certo, e o segundo clique abre o mesmo; a da vizinha dá 404 [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CAP-08 · O mesmo formulário enviado duas vezes fica um negócio só · `must`

O mesmo formulário enviado duas vezes fica um negócio só, e a mensagem nova entra nele.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-CAP-08 · o mesmo formulário enviado duas vezes fica um negócio só, e a mensagem nova entra nele`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CAP-09 · Reconhece quem já está no cadastro com o telefone escrito de outro jeito · `must` [T0]

Reconhece quem já está no cadastro com o telefone escrito de outro jeito, mesmo como lead, e nunca o da vizinha.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-CAP-09 · reconhece quem já está no cadastro com o telefone escrito de outro jeito, mesmo como lead, e nunca o da vizinha [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-14 · Endereço torto não derruba a tela · `must`

Endereço com lista no lugar de texto abre a tela em vez de dar erro.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDCON-14 · endereço com lista no lugar de texto abre a tela em vez de dar erro`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDINT-06 · A integração faz o que a tela faz · `must`

O que a tela faz a integração faz: painel, história, anotação, conversas, planilha, ajustes e migração, sempre em JSON. Também a tabela de preços com o número do item, o endereço do formulário, a lista importada e desfeita e o contrato assinado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/IntegracaoTest.php` — `UC-VDINT-06 · o que a tela faz a integração faz: painel, história, anotação, conversas, planilha, ajustes e migração, sempre em JSON`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDINT-07 · Chamada repetida da integração · `must`

Chamada repetida com nao_repetir devolve o contato e o negócio que já existem.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/IntegracaoTest.php` — `UC-VDINT-07 · chamada repetida com nao_repetir devolve o contato e o negócio que já existem`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-21 · A planilha segue a busca e o responsável da tela · `must` [T0]

**Dado** o quadro com uma busca, um responsável ou os dois
**Quando** clico em "Baixar planilha"
**Então** o arquivo traz os mesmos negócios que o quadro, só desta empresa · sem filtro, traz todos · responsável inválido é ignorado nos dois.

- **Teste (servidor):** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-21 · a planilha traz os mesmos negócios que o quadro com a busca e o responsável da tela [T0]`.
- **Teste (tela):** `tests/js/crm-vendas-telas.test.tsx` — `a planilha leva a busca, o responsável e o funil que estão na tela`.

Status: 🧪 — o veredito do CI entra no manifesto quando a lane rodar no PR.
