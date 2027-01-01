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

**Itens de servidor da onda F (onda F-backend, 2026-12-14 — PR draft, valor espera o [W]):** Pagamentos de venda e de
compra ganharam o **total do período** acima da tabela (prop deferida: a mesma consulta somada em todas as páginas; o
rodapé "Total desta página" não mudou), o número da venda/compra como link (`/sells/{id}`, `/purchases/{id}`), ordem por
coluna no servidor (whitelist `pago_em`/`valor`) e **Exportar CSV** (mesma URL com `formato=csv`, mesmos filtros e
permissão, `;` e UTF-8 com BOM, valor como a tela). Estoque: busca por nome ou SKU (`q`) e ordem por SKU/produto, no
servidor. Despesas, Grupos de clientes e Mesas: **participação** de cada linha no total do período (Mesas com o total do
período deferido, porque pagina). Validade: dias até vencer contados no servidor no fuso do negócio, com selo "vencido há
N dias" / "vence hoje" / "vence em N dias". Caixa: a linha abre o detalhe do caixa (`/cash-register/{id}`) em outra aba,
só com `view_cash_register`. Peças em `app/Http/Controllers/Relatorios/ApoioDaTelaNova.php` (ordem, CSV, participação) e
`resources/js/Pages/Relatorios/_shared/Relatorios*.tsx`; testes nos `*ReportPageTest.php` de cada tela (UCs novos) e em
`tests/js/relatorios-onda-f-backend.test.tsx`.

**Sem link para a versão antiga (2027-01-01, [W]):** "Abrir a versão clássica" saiu de todos os relatórios, e "Fechar caixa"
abre a contagem na tela nova. A Blade ainda responde a `?classico=1` digitado, até a F5 de cada um.

**Filtros (2027-01-01, [W]):** uma data só também filtra ("De" é dali em diante, "Até" é até ali). Cliente, contato e
fornecedor têm busca e montam só 50 opções por vez (`_shared/SeletorComBusca`); use-o em lista grande.

**Falta:** o hub com os grupos e os demais relatórios; a F5 (Blade sai) de cada um é decisão [W].
