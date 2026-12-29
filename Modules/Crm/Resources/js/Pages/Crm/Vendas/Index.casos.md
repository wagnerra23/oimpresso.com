---
id: modules-crm-pages-crm-vendas-index-casos
casos: Crm · Meu dia e números de venda · /crm/vendas
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável
por_que: meta, comissão e previsão são cobradas de gente. Número errado ou de outro vendedor quebra a confiança na tela.
owner: wagner
last_run: "2026-12-28"
last_run_nota: "2026-12-24: o trio nasce com a tela. Casos de servidor verdes em MySQL local; a tela desenhada com o que o servidor manda passa em tests/js/crm-vendas-telas.test.tsx."
related_us: [US-CRM-102, US-CRM-108, US-CRM-113]
---

<!-- REVALIDAÇÃO 2026-12-28 (G-6): mudou o título da lista de parados e a sugestão depois do aceite (UC-VDPRO-25). Os testes da área (Vendas, em MySQL local, e crm-vendas-telas.test.tsx) foram reexecutados e passam; os outros casos não mudam de texto. -->

# Casos de Uso & Aceite — Crm · Meu dia e números de venda (`/crm/vendas`)

> **Âncora:** SPEC Crm US-CRM-102, US-CRM-108, US-CRM-113 e o [charter](Index.charter.md). Os UCs não derivam do `.tsx`.
> A tela em si (abre com dado real e vazia, sem erro grave de acessibilidade, botões mandam o pedido certo) é
> provada por `tests/js/crm-vendas-telas.test.tsx`, com o retrato conferido por UC-VDAJU-05.

---

## UC-VDREL-01 · Motivos de perda por período · `must`

Motivos de perda por período, etapa e vendedor.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` — `UC-VDREL-01 · motivos de perda por período, etapa e vendedor`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDREL-02 · Conversão e tempo médio em cada etapa · `must`

Conversão e tempo médio em cada etapa.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` — `UC-VDREL-02 · conversão e tempo médio em cada etapa`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDREL-03 · Meta por vendedor e equipe · `must`

Meta por vendedor e equipe, quanto falta, previsão e comissão.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` — `UC-VDREL-03 · meta por vendedor e equipe, quanto falta, previsão e comissão`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDREL-04 · De onde vêm os ganhos e o tempo até o primeiro retorno por vendedor · `must`

De onde vêm os ganhos e o tempo até o primeiro retorno por vendedor.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` — `UC-VDREL-04 · de onde vêm os ganhos e o tempo até o primeiro retorno por vendedor`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDREL-05 · Chance de fechar pelo histórico da própria empresa · `must`

Chance de fechar pelo histórico da própria empresa, e nada com poucos casos.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` — `UC-VDREL-05 · chance de fechar pelo histórico da própria empresa, e nada com poucos casos`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDREL-06 · Renovação avisada 60 dias antes do aniversário da mensalidade · `must`

Renovação avisada 60 dias antes do aniversário da mensalidade, só da minha empresa.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` — `UC-VDREL-06 · renovação avisada 60 dias antes do aniversário da mensalidade, só da minha empresa`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-12 · Proposta vencendo ou nunca aberta aparece para retorno · `must`

Proposta vencendo ou nunca aberta aparece para retorno.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-12 · proposta vencendo ou nunca aberta aparece para retorno`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-06 · Parado além do prazo da etapa e negócio sem próxima tarefa aparecem em destaque · `must`

Parado além do prazo da etapa e negócio sem próxima tarefa aparecem em destaque.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-06 · parado além do prazo da etapa e negócio sem próxima tarefa aparecem em destaque`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-09 · Indicação fica gravada e a soma por quem indicou aparece no relatório · `must`

Indicação fica gravada e a soma por quem indicou aparece no relatório.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-09 · indicação fica gravada e a soma por quem indicou aparece no relatório`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDINT-01 · Integração faz o que a tela faz · `must`

Outro sistema cria, lê, corrige e move o negócio, com as mesmas regras da tela.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/IntegracaoTest.php` — `UC-VDINT-01 · outro sistema cria, lê, corrige e move o negócio, com as mesmas regras da tela`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDINT-02 · Integração respeita permissão, função e visão · `must`

Sem permissão 403, função desligada 404, e o vendedor só alcança os seus.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/IntegracaoTest.php` — `UC-VDINT-02 · sem permissão 403, função desligada 404, e o vendedor só alcança os seus`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDINT-03 · Integração não atravessa empresa · `must` [T0]

O token de uma empresa não lê, não muda e não usa cliente da outra [T0].

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/IntegracaoTest.php` — `UC-VDINT-03 · o token de uma empresa não lê, não muda e não usa cliente da outra [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDINT-04 · Tarefas por integração · `must`

Tarefas do negócio e da implantação por integração.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/IntegracaoTest.php` — `UC-VDINT-04 · tarefas do negócio e da implantação por integração`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDINT-05 · Proposta, contrato e implantação por integração · `must`

Proposta, contrato e ficha da implantação por integração, com as recusas da tela.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/IntegracaoTest.php` — `UC-VDINT-05 · proposta, contrato e ficha da implantação por integração, com as recusas da tela`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDREL-07 · Ganho conta no dia em que fechou · `must`

Quem chegou no mês passado e fechou hoje conta nos ganhos por origem e por indicação.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDREL-07 · quem chegou no mês passado e fechou hoje conta nos ganhos por origem e por indicação`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.
