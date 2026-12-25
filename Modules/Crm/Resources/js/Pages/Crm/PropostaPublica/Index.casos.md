---
id: modules-crm-pages-crm-propostapublica-index-casos
casos: Crm · Proposta para o cliente · /proposta/{token}
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável
por_que: é o único ponto em que alguém de fora decide uma venda. O que ele vê e o que fica gravado não podem mudar sem querer.
owner: wagner
last_run: "2026-12-24"
last_run_nota: "2026-12-24: o trio nasce com a tela. Casos de servidor verdes em MySQL local; a tela desenhada com o que o servidor manda passa em tests/js/crm-vendas-telas.test.tsx."
related_us: [US-CRM-105]
---

# Casos de Uso & Aceite — Crm · Proposta para o cliente (`/proposta/{token}`)

> **Âncora:** SPEC Crm US-CRM-105 e o [charter](Index.charter.md). Os UCs não derivam do `.tsx`.
> A tela em si (abre com dado real e vazia, sem erro grave de acessibilidade, botões mandam o pedido certo) é
> provada por `tests/js/crm-vendas-telas.test.tsx`, com o retrato conferido por UC-VDAJU-05.

---

## UC-VDPRO-02 · O cliente aceita pelo link com nome e data · `must`

O cliente aceita pelo link com nome e data, e fica guardado o que ele viu; aceitar de novo não grava outro.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-02 · o cliente aceita pelo link com nome e data, e fica guardado o que ele viu; aceitar de novo não grava outro`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-03 · Depois da validade o cliente não aceita mais · `must`

Depois da validade o cliente não aceita mais.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-03 · depois da validade o cliente não aceita mais`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-05 · O cliente recusa e diz o motivo · `must`

O cliente recusa e diz o motivo.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-05 · o cliente recusa e diz o motivo`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-06 · Página e PDF do cliente abrem sem login · `must`

Página e PDF do cliente abrem sem login, sem dado interno; token errado é 404.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-06 · página e PDF do cliente abrem sem login, sem dado interno; token errado é 404`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-17 · A prévia do WhatsApp não é o cliente · `must`

A prévia que o WhatsApp monta não conta como o cliente abrindo.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDPRO-17 · a prévia que o WhatsApp monta não conta como o cliente abrindo`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-21 · Link de proposta que não vale mais · `must`

Negócio fechado, função desligada ou proposta cancelada: o cliente não aceita mais pelo link.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDPRO-21 · negócio fechado, função desligada ou proposta cancelada: o cliente não aceita mais pelo link`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.
