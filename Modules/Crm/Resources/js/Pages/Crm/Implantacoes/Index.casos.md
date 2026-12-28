---
id: modules-crm-pages-crm-implantacoes-index-casos
casos: Crm · Implantações · /crm/implantacoes
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável
por_que: atraso contado contra a equipe quando a espera é do cliente esconde onde está o problema.
owner: wagner
last_run: "2026-12-28"
last_run_nota: "2026-12-24: o trio nasce com a tela. Casos de servidor verdes em MySQL local; a tela desenhada com o que o servidor manda passa em tests/js/crm-vendas-telas.test.tsx."
related_us: [US-CRM-109]
---

<!-- REVALIDAÇÃO 2026-12-28 (G-6): mudou hora em dia futuro recusada e sobra só com o custo da hora cadastrado (UC-VDIMP-19). Os testes da área (Vendas, em MySQL local, e crm-vendas-telas.test.tsx) foram reexecutados e passam; os outros casos não mudam de texto. -->

# Casos de Uso & Aceite — Crm · Implantações (`/crm/implantacoes`)

> **Âncora:** SPEC Crm US-CRM-109 e o [charter](Index.charter.md). Os UCs não derivam do `.tsx`.
> A tela em si (abre com dado real e vazia, sem erro grave de acessibilidade, botões mandam o pedido certo) é
> provada por `tests/js/crm-vendas-telas.test.tsx`, com o retrato conferido por UC-VDAJU-05.

---

## UC-VDIMP-05 · Quadro mostra todas · `must`

Quadro mostra todas, de quem é a vez e o atraso; o do cliente não conta contra a equipe.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-05 · quadro mostra todas, de quem é a vez e o atraso; o do cliente não conta contra a equipe`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-11 · Mês cheio avisa antes de aceitar mais uma implantação · `must`

Mês cheio avisa antes de aceitar mais uma implantação.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-11 · mês cheio avisa antes de aceitar mais uma implantação`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-12 · Rede · `must`

Rede: um projeto com várias empresas.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-12 · rede: um projeto com várias empresas`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDIMP-13 · Quem só vê não mexe · `must` [T0]

Quem só vê não mexe, e implantação de outra empresa dá 404 em tudo.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-13 · quem só vê não mexe, e implantação de outra empresa dá 404 em tudo [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.
