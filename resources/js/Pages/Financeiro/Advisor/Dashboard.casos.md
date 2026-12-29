---
id: resources-js-pages-financeiro-advisor-dashboard-casos
casos: Portal do contador · /advisor/dashboard
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-29"
---

# Casos de uso — /advisor/dashboard

> **Status:** ✅ passa (prova no manifesto) · 🧪 prova existe mas o `it()` ainda **não cita o id** (G-2 — corrigir no mesmo PR) · ⬜ sem prova · ❌ quebrou.
>
> Redigido pelo [CC] em 2026-08-17 a partir do charter da tela + do protótipo Cowork. Regra G-2 ([ADR 0264]) respeitada: comportamento **sem teste** fica em **[BACKLOG] sem id** — `UC-*` órfão quebra o `casos-gate`.

Charter em **draft** (Onda 31 · US-FIN-037). Portal isolado, **read-only**, guard `web-advisor`.

## UC-ADVD-01 — Ver só os clientes que concederam acesso
Status: 🧪 (`Advisor/AdvisorRotasContratoTest`)
Quando o contador entra · Então vê no grid apenas os businesses com grant ATIVO (`revoked_at` nulo), com data da concessão e escopo.

## UC-ADVD-02 — Falta de consentimento LGPD é inequívoca
Status: 🧪 (`Modules/Financeiro/Tests/Feature/CasosDeUsoSemProvaContratoTest.php` — `has_consent` por cliente · `tests/js/financeiro-casos-de-uso-sem-prova.test.tsx` — selo por cartão e contagem dos pendentes)
Cliente sem consentimento aparece com badge de pendência e os KPIs de topo contam quantos estão pendentes.

## UC-ADVD-03 — Entrar no cliente é read-only forçado
Status: ❌ o middleware `AdvisorViewScope` não está montado em rota nenhuma (medido 2026-11-09). O link hoje manda o contador para o login do ERP, sem mostrar dado, e `AdvisorRotasContratoTest` fixa esse estado. Montar é decisão [W].
O link leva a `/financeiro/{unificado,relatorios}?advisor_view=1&business_id=X` e qualquer tentativa de mutação é barrada pelo middleware.

## UC-ADVD-04 — Grant revogado desaparece na hora
Status: 🧪 (`Advisor/AdvisorRotasContratoTest`)
Revogado no lado do cliente · Então o card sai do grid e a URL do cliente deixa de responder.

## UC-ADVD-05 — Sem números cross-client
Status: 🧪 (`Modules/Financeiro/Tests/Feature/CasosDeUsoSemProvaContratoTest.php` — com título nas duas empresas, nem os valores nem a soma chegam ao portal, e a lista de campos do cartão é fechada)
O portal nunca soma receita/saldo de clientes diferentes num mesmo número.

## Trilha do tempo
- 2026-08-17 · [CC] criado no espelho Cowork (leva 4).

[ADR 0264]: ../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
- 2026-12-13 · [CC] revalidado (bump `last_run`) — onda 2 de usabilidade, só apresentação: busca por nome acima de 6 clientes, cartão sem visão liberada explica o que pedir, código de indicação visível no celular, Sair com estado. Props e links iguais.
- 2026-12-24 · [CC] US-FIN-102: com a função `portal_do_contador` ligada na empresa, o cartão leva a `/advisor/cliente/{empresa}` (UC-ADVC-01). Desligada, a tela não muda.
- 2026-12-29 · [L+C] revalidado (bump `last_run`): a mudança de 2026-12-25 na tela é o link "Resultado do mês", já descrito acima. UC-ADVD-02 e UC-ADVD-05 saem do backlog com teste.
