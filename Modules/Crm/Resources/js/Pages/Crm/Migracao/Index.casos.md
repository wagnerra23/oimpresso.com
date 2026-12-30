---
id: modules-crm-pages-crm-migracao-index-casos
casos: Crm · Fila de migração · /crm/migracao
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável
por_que: uma virada errada para a loja do cliente. A tela existe para ninguém pular a conferência.
owner: wagner
last_run: "2026-12-30"
last_run_nota: "2026-12-30: o responsável passa a vir pelo número (UC-VDMIG-09); os outros casos foram relidos contra o diff e não mudam. 2026-12-24: o trio nasce com a tela. Casos de servidor verdes em MySQL local; a tela desenhada com o que o servidor manda passa em tests/js/crm-vendas-telas.test.tsx."
related_us: [US-CRM-112]
---

# Casos de Uso & Aceite — Crm · Fila de migração (`/crm/migracao`)

> **Âncora:** SPEC Crm US-CRM-112 e o [charter](Index.charter.md). Os UCs não derivam do `.tsx`.
> A tela em si (abre com dado real e vazia, sem erro grave de acessibilidade, botões mandam o pedido certo) é
> provada por `tests/js/crm-vendas-telas.test.tsx`, com o retrato conferido por UC-VDAJU-05.

---

## UC-VDMIG-01 · A fila só existe para a operadora e para quem é dela com acesso às licenças · `must` [T0]

A fila só existe para a operadora e para quem é dela com acesso às licenças.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDMIG-01 · a fila só existe para a operadora e para quem é dela com acesso às licenças [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDMIG-02 · Quem usa o programa instalado entra na fila uma vez · `must`

Quem usa o programa instalado entra na fila uma vez, em ordem de onda, prioridade e uso.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDMIG-02 · quem usa o programa instalado entra na fila uma vez, em ordem de onda, prioridade e uso`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDMIG-03 · Simulada só com os totais batendo · `must`

Simulada só com os totais batendo, e não dá para pular passo.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDMIG-03 · simulada só com os totais batendo, e não dá para pular passo`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDMIG-04 · Ondas · `must`

Ondas: a semana tem limite de viradas.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDMIG-04 · ondas: a semana tem limite de viradas`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDMIG-05 · Dia da virada · `must`

Dia da virada: aponta o que ficou do lado errado e o que entrou nos dois, e só confirma limpo e depois de 30 dias.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDMIG-05 · dia da virada: aponta o que ficou do lado errado e o que entrou nos dois, e só confirma limpo e depois de 30 dias`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDMIG-06 · Voltar atrás exige o programa antigo liberado · `must`

Voltar atrás exige o programa antigo liberado, diz o que refazer e para as próximas viradas até liberar.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDMIG-06 · voltar atrás exige o programa antigo liberado, diz o que refazer e para as próximas viradas até liberar`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDMIG-07 · Painel · `must`

Painel: quantos faltam, prontos, virados e desistentes.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDMIG-07 · painel: quantos faltam, prontos, virados e desistentes`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDMIG-08 · Prazo de rodar os dois juntos · `must`

Enquanto os dois rodam juntos a venda do antigo é aceita; depois do prazo ela é apontada, e antes dele não se confirma.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDMIG-08 · enquanto os dois rodam juntos a venda do antigo é aceita; depois do prazo ela é apontada, e antes dele não se confirma`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDMIG-09 · Organizar a fila não troca nem apaga o responsável · `must`

**Dado** um cliente da fila com responsável de nome composto, com o primeiro nome igual ao de outra pessoa, ou que já saiu da equipe
**Quando** mudo só a onda ou a prioridade e salvo
**Então** o responsável continua o mesmo; quem saiu da equipe aparece como "(fora da equipe)".

- **Teste (servidor):** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` — `UC-VDMIG-09 · a fila diz quem é o responsável pelo número, e salvar sem mudar nada mantém o registro inteiro`.
- **Teste (tela):** `tests/js/crm-vendas-telas.test.tsx` — `salvar a onda não troca nem apaga o responsável`.

Status: 🧪 — o veredito do CI entra no manifesto quando a lane rodar no PR.
