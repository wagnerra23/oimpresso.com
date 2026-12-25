---
id: modules-crm-pages-crm-implantacaopublica-index-casos
casos: Crm · Implantação para o cliente · /implantacao/{token}
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável
por_que: é a janela do cliente. Uma anotação interna que apareça aqui custa a relação.
owner: wagner
last_run: "2026-12-24"
last_run_nota: "2026-12-24: o trio nasce com a tela. Casos de servidor verdes em MySQL local; a tela desenhada com o que o servidor manda passa em tests/js/crm-vendas-telas.test.tsx."
related_us: [US-CRM-110]
---

# Casos de Uso & Aceite — Crm · Implantação para o cliente (`/implantacao/{token}`)

> **Âncora:** SPEC Crm US-CRM-110 e o [charter](Index.charter.md). Os UCs não derivam do `.tsx`.
> A tela em si (abre com dado real e vazia, sem erro grave de acessibilidade, botões mandam o pedido certo) é
> provada por `tests/js/crm-vendas-telas.test.tsx`, com o retrato conferido por UC-VDAJU-05.

---

## UC-VDIMP-06 · O cliente acompanha pelo link · `must`

O cliente acompanha pelo link, marca só as tarefas dele e nada interno aparece.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` — `UC-VDIMP-06 · o cliente acompanha pelo link, marca só as tarefas dele e nada interno aparece`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.
