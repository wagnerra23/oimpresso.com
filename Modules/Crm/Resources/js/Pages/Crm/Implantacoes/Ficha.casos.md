---
id: modules-crm-pages-crm-implantacoes-ficha-casos
casos: Crm · Ficha da implantação · /crm/implantacoes/{id}
irmaos: Ficha.charter.md (lei) · Ficha.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável
por_que: é onde se vê se o cliente vai ficar. Prazo errado, treino sem registro ou risco sem dono viram cancelamento.
owner: wagner
last_run: "2026-12-25"
last_run_nota: "2026-12-24: o trio nasce com a tela. Casos de servidor verdes em MySQL local; a tela desenhada com o que o servidor manda passa em tests/js/crm-vendas-telas.test.tsx."
related_us: [US-CRM-109, US-CRM-110, US-CRM-111]
---

# Casos de Uso & Aceite — Crm · Ficha da implantação (`/crm/implantacoes/{id}`)

> **Âncora:** SPEC Crm US-CRM-109, US-CRM-110, US-CRM-111 e o [charter](Ficha.charter.md). Os UCs não derivam do `.tsx`.
> A tela em si (abre com dado real e vazia, sem erro grave de acessibilidade, botões mandam o pedido certo) é
> provada por `tests/js/crm-vendas-telas.test.tsx`, com o retrato conferido por UC-VDAJU-05.

---

## UC-VDIMP-01 · Modelo por ramo com fases · `must`

Modelo por ramo com fases, prazos e donos; círculo e tarefa sem anterior são recusados.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-01 · modelo por ramo com fases, prazos e donos; círculo e tarefa sem anterior são recusados`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-02 · Prazos em dias úteis seguem a dependência e se refazem quando o início muda · `must`

Prazos em dias úteis seguem a dependência e se refazem quando o início muda.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-02 · prazos em dias úteis seguem a dependência e se refazem quando o início muda`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-03 · Tarefa que depende de outra só abre quando a anterior termina · `must`

Tarefa que depende de outra só abre quando a anterior termina; desfazer respeita a ordem.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-03 · tarefa que depende de outra só abre quando a anterior termina; desfazer respeita a ordem`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-04 · Pausa por culpa do cliente empurra o prazo e não conta como atraso · `must`

Pausa por culpa do cliente empurra o prazo e não conta como atraso; pausa da equipe não empurra.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-04 · pausa por culpa do cliente empurra o prazo e não conta como atraso; pausa da equipe não empurra`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-07 · Horas gastas contra as vendidas e o lucro da implantação · `must`

Horas gastas contra as vendidas e o lucro da implantação.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-07 · horas gastas contra as vendidas e o lucro da implantação`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-08 · Treinamento por função com quem participou · `must`

Treinamento por função com quem participou.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-08 · treinamento por função com quem participou`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-09 · Risco tem dono e prazo · `must`

Risco tem dono e prazo, e risco aberto segura o encerramento.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-09 · risco tem dono e prazo, e risco aberto segura o encerramento`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-10 · Aceite por fase guarda quem aprovou · `must`

Aceite por fase guarda quem aprovou, só com a fase pronta, e uma vez.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-10 · aceite por fase guarda quem aprovou, só com a fase pronta, e uma vez`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCLI-01 · Começou a usar · `must`

Começou a usar: contatos de 7, 30, 60 e 90 dias e reunião a cada três meses ficam marcados, sem cair no fim de semana.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDCLI-01 · começou a usar: contatos de 7, 30, 60 e 90 dias e reunião a cada três meses ficam marcados, sem cair no fim de semana`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCLI-02 · Satisfação de 0 a 10 com comentário · `must`

Satisfação de 0 a 10 com comentário.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDCLI-02 · satisfação de 0 a 10 com comentário`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCLI-03 · Dias úteis · `must`

Dias úteis.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDCLI-03 · dias úteis`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCLI-04 · Quem parou de usar aparece em risco · `must`

Quem parou de usar aparece em risco, com o porquê, e a carga antiga não conta como uso.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDCLI-04 · quem parou de usar aparece em risco, com o porquê, e a carga antiga não conta como uso`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCLI-05 · Cliente em risco vira um contato para o responsável · `must`

Cliente em risco vira um contato para o responsável, uma vez, e o comando não faz nada com a função desligada.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDCLI-05 · cliente em risco vira um contato para o responsável, uma vez, e o comando não faz nada com a função desligada`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCLI-06 · Tempo da venda ao primeiro uso real · `must`

Tempo da venda ao primeiro uso real, e só gente da operadora liga a implantação à empresa.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDCLI-06 · tempo da venda ao primeiro uso real, e só gente da operadora liga a implantação à empresa`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCLI-07 · Pedido de saída com motivo e retenção · `must`

Pedido de saída guarda o motivo, o que foi oferecido e como terminou.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDCLI-07 · pedido de saída guarda o motivo, o que foi oferecido e como terminou`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-14 · Aula gravada com perguntas comuns · `must`

Aula gravada com perguntas comuns aparece para a equipe e para o cliente no link.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-14 · aula gravada com perguntas comuns aparece para a equipe e para o cliente no link`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-15 · Passagem para o suporte · `must`

Com o aceite, o cliente passa para o suporte com o que foi prometido e quem foi treinado; sem ninguém escolhido, fica com quem implantou.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-15 · com o aceite, o cliente passa para o suporte com o que foi prometido e quem foi treinado; sem ninguém escolhido, fica com quem implantou`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-16 · Clique duplo em Nova implantação · `must`

Clique duplo em Nova implantação abre a mesma; outro início é outra.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDIMP-16 · clique duplo em Nova implantação abre a mesma; outro início é outra`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-17 · Aceite de fase não se forja · `must`

Aceite de fase não se forja nem sobrevive a tarefa reaberta.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDIMP-17 · aceite de fase não se forja nem sobrevive a tarefa reaberta`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-18 · Feriado da empresa · `must`

Feriado cadastrado no RH da empresa não conta como dia útil.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDIMP-18 · feriado cadastrado no RH da empresa não conta como dia útil`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-19 · Hora de amanhã e custo não informado · `must`

Hora trabalhada num dia que ainda não chegou é recusada. Sem o custo da hora em Ajustes de venda, a ficha não mostra custo nem sobra: diz onde informar.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDIMP-19 · hora trabalhada não é de amanhã, e sem o custo da hora a conta diz que não sabe`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.
