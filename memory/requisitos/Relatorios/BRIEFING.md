---
module: Relatorios
status: parcial
status_nota: "relatórios do ReportController migrando um por PR para Inertia atrás de ?tela=nova; a Blade segue padrão até a F5 ([W])"
updated_at: "2026-12-14"
owner: W
related_adrs:
  - '0093-multi-tenant-isolation-tier-0'
  - '0104-processo-mwart-canonico-unico-caminho'
---

# BRIEFING — Relatórios · 🟡 PARCIAL

> **O que é:** os relatórios gerais (`/reports/*`, `App\Http\Controllers\ReportController`) — não é módulo nWidart.
> Não confundir com `/financeiro/relatorios` nem `/ponto/relatorios`, que são de outros módulos.

**Estado:** migração Blade → Inertia em curso (thread `sistema/playbook/07`, decisão D2 de [W]: uma tela com
grupos, como o protótipo `relatorios-page.jsx`). Cada relatório migrado:

- responde a Page `Relatorios/<Nome>/Index` só com `?tela=nova`; sem o parâmetro, a Blade de sempre;
- lê a **mesma** consulta/endpoint da Blade — a tela não calcula valor;
- tem um `RUNBOOK-<relatorio>.md` nesta pasta + charter e casos ao lado da Page + teste em
  `tests/Feature/Relatorios/` (valor por dois ou três caminhos e isolamento 98 × 99).

**Quais já migraram:** a lista viva são os `RUNBOOK-*.md` desta pasta e as Pages em `resources/js/Pages/Relatorios/`.

**Ligação com a consulta de produto (CV3, 2026-11-16):** o relatório de Lotes aceita `?product_id=` e mostra a
etiqueta "Produto: nome" (UC-RLT-07). A aba Lotes do painel do produto (UC-PIDX-49) abre o relatório assim
filtrado e lê o saldo pela mesma consulta, que mora em `App\Services\Estoque\ConsultaDeLotes`: o relatório e o
painel chamam a mesma classe.

**Usabilidade (onda F, 2026-12-14 — só apresentação):** filtros com o rótulo do DS e a barra de período
Dia/Semana/Mês (trabalho da Maiara, #11955, incorporado). Em todas as telas com tabela: a tabela esmaece e fica
`aria-busy` enquanto o servidor responde; falha mostra o erro com "Tentar de novo" (repete a mesma consulta); o
vazio diz o próximo passo; o período só consulta com a data completa. Impostos e Lucro bruto por… mostram as
abas à vista; as três leituras de vendas por produto se ligam por uma barra que leva os filtros. Peças em
`resources/js/Pages/Relatorios/_shared/` (`useCarregando`, `EstadoDaConsulta`, `VariantesVendas`); teste em
`tests/js/relatorios-usabilidade-onda-f.test.tsx`.

**Falta:** o hub com os grupos e os demais relatórios; a F5 (Blade sai) de cada um é decisão [W].
