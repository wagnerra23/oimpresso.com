---
id: requisitos-relatorios-sdd-grafica
module: Relatorios
status: proposto
version: "1.0.0"
last_updated: "2026-12-03"
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0436-os-por-item-producao-dona-da-os-do-pedido
related_us: [US-REL-003, US-REL-004, US-REL-005, US-REL-006]
fonte_desenho: prototipo-ui/cowork/Wagner/relatorios-data.jsx (ids cv_m2, cv_bobina, cv_lucro_os, cv_retrabalho)
---

# SDD — Relatórios do grupo Gráfica (v1.0)

> [W] decidiu que o grupo entra: *"onde já se viu um ERP de comunicação visual sem esses
> relatórios?"*. O charter do protótipo (`Relatorios/Index.charter.md` §Perguntas 1 e 2) deixava
> isso em aberto; esta decisão fecha a pergunta 1. As perguntas 2 e 3 (custo da hora de máquina e
> permissão) estão respondidas ou reabertas em §7.
>
> Os quatro relatórios **não existem no Blade** (`resources/views/report/*`) nem na tela Inertia
> atual. Este documento diz, para cada coluna e filtro do protótipo, **de onde o dado vem hoje** e
> **o que falta registrar**. Levantamento feito em `origin/main` em 2026-12-03, lendo migrations e
> serviços — não em banco. **Volume de dados em produção: NÃO MEDIDO** (ver §8).

## 1. Onde mora cada coisa (o mapa curto)

A OS da gráfica é a **OS por item do módulo Produção** (`pcp_ordens`, uma por linha da venda —
[ADR 0436](../../decisions/0436-os-por-item-producao-dona-da-os-do-pedido.md)). O mundo antigo da
Comunicação Visual (`comvis_os`, `cv_ordens_producao`, `cv_instalacoes`) é outro e **não** se liga
às `pcp_ordens`. Os relatórios leem do mundo `pcp_*`, com uma exceção declarada (instalação, D4).

| Tabela | O que guarda | Serve para |
|---|---|---|
| `pcp_postos` | máquina ou posto de pessoa (`tipo_custo`), `custo_hora`, `setor`, `veiculo` | máquina, custo-hora |
| `pcp_programacoes` | etapa da OS no posto; `user_id` = responsável | etapa, responsável |
| `pcp_apontamentos` | pares `inicio`/`fim`; `maquina_id`, `user_id`, `iniciado_por`, `custo_hora` copiado, `qtd_produzida`, `qtd_perdida`, **`m2_impresso`** (na linha `fim`) | m² produzido, horas, operador |
| `pcp_consumos` | baixa de material por OS e etapa, `custo` do lote (4 casas) | custo de material |
| `pcp_refugos` | refugo com `motivo` copiado, `quantidade` (peças), `user_id`, `retrabalho_programacao_id` | retrabalho |
| `pcp_eventos` tipo `retrabalho_aberto` | quem reprovou, motivo, etapa de origem e etapa nova | retrabalho, decisão |
| `pcp_ordens` | `custo_real` congelado na conclusão, `current_stage_id` | lucro por OS, etapa |
| `pcp_bobinas` | mídia (`comvis_materiais`), `largura_util_m`, `comprimento_m`, `variation_id` | sobra de bobina |
| `purchase_lines` | lote (`lot_number`), recebido, vendido, ajustado, usado → saldo | sobra de bobina |
| `pcp_turnos` | **um** turno por empresa (`business_id` único) | turno (insuficiente, D2) |

Serviços que já fazem a conta e **devem ser reusados, não reescritos** (regra "uma conta, um lugar",
docblock do `RefugoService`):

- `CustoRealService::daOs()` — custo = máquina + pessoa + material + terceiros, em centavos × segundos, sem float.
- `PrevistoRealizadoDaOrdem` — receita (qtd × preço da linha, sem imposto), orçado, realizado, margem, por OS e por venda.
- `CustoRealDaOsService::m2Impresso()` — Σ `m2_impresso` das linhas `fim` de uma OS, sem float.
- `RastreioDoRolo::doLote()` — saldo do lote = recebido − devolvido − vendido − ajustado − usado.

## 2. Matriz coluna × fonte

Legenda: ✅ existe e já é calculado · 🟡 existe o dado, falta a conta ou a regra · ❌ não é registrado.

### 2.1 m² produzido vs vendido (`cv_m2`)

| Coluna / filtro do protótipo | Fonte hoje | |
|---|---|---|
| Data | `pcp_apontamentos.momento` da linha `fim` | ✅ |
| Máquina | `pcp_apontamentos.maquina_id` → `pcp_postos.nome` (posto `tipo_custo = maquina`) | ✅ |
| Operador | `user_id` (posto pessoa) ou `iniciado_por` (posto máquina) | ✅ |
| OP | `pcp_apontamentos.os_id` (`os_tipo = pcp_ordem`) | ✅ |
| m² produzidos | Σ `m2_impresso` das linhas `fim` | ✅ — mas só se o operador informou (campo opcional) |
| m² de perda | `qtd_perdida` está em **unidade da OS**, não em m² | 🟡 converter ou registrar `m2_perdido` |
| m² vendidos | **sem fonte única**: a linha da venda não tem largura × altura | ❌ ver D1 |
| Receita | `PrevistoRealizadoDaOrdem` (por OS) | ✅ por OS; por apontamento exige rateio |
| Turno (filtro) | `pcp_turnos` tem **um** turno por empresa | ❌ ver D2 |

### 2.2 Sobra de bobina por lote (`cv_bobina`)

| Coluna / filtro | Fonte hoje | |
|---|---|---|
| Nº do lote, Material, Marca, Local | `purchase_lines.lot_number`, `products`, `brands`, `transactions.location_id` | ✅ |
| Largura (cm) | `pcp_bobinas.largura_util_m` pela `variation_id` | ✅ só para bobina com `variation_id` preenchido (coluna nasceu em 2026-11-17) |
| Metros iniciais | `purchase_lines.quantity` se a unidade do produto é metro linear; senão `pcp_bobinas.comprimento_m` | 🟡 depende da unidade cadastrada |
| Sobra (m) | saldo do `RastreioDoRolo` | ✅ |
| Sobra % | saldo / inicial | ✅ conta simples |
| Valor da sobra | saldo × custo unitário do lote (`purchase_lines.purchase_price`) | 🟡 conta nova de VALOR (Tier 0) |
| Aproveitável | **nenhum limite cadastrado** | ❌ ver D3 |
| Categoria, Marca, Ver estoque (filtros) | `products.category_id`, `brand_id`, saldo > 0 | ✅ |

### 2.3 Lucro por OS (`cv_lucro_os`)

| Coluna / filtro | Fonte hoje | |
|---|---|---|
| OS, Cliente, Entrega, Etapa | `pcp_ordens`, `transactions.contact_id`, `pcp_ordens.pronta_em`, `current_stage_id` | ✅ |
| m² | Σ `m2_impresso` da OS | ✅ (opcional no apontamento) |
| Receita | `PrevistoRealizadoDaOrdem.receita` | ✅ |
| Material | `CustoRealService.material` | ✅ |
| Hora de máquina | `CustoRealService.maquina` | ✅ (custo-hora copiado no início do apontamento) |
| **Hora de pessoa** | `CustoRealService.pessoa` | ✅ — **o protótipo não tem essa coluna**; sem ela o lucro não fecha |
| Instalação | instalação mora em `cv_instalacoes` (mundo `comvis_os`), **sem coluna de custo** | ❌ ver D4 |
| Lucro, Margem | `PrevistoRealizadoDaOrdem` | ✅ (OS aberta = parcial "em andamento") |

### 2.4 Retrabalho (`cv_retrabalho`)

| Coluna / filtro | Fonte hoje | |
|---|---|---|
| OS, Data, Cliente | `pcp_eventos` tipo `retrabalho_aberto` (+ `pcp_ordens`, venda) | ✅ |
| Etapa em que voltou | `dados.origem_programacao_id` → `pcp_programacoes.nome` | ✅ |
| Motivo | `dados.motivo` (nome copiado do cadastro `pcp_motivos`) | ✅ |
| Responsável / "de quem foi a decisão" | `pcp_eventos.user_id` = quem reprovou; `pcp_programacoes.user_id` da etapa de origem = quem fez a etapa | 🟡 são duas pessoas; ver D5 |
| Máquina (filtro) | `pcp_eventos.posto_id` | ✅ |
| m² refugados | `pcp_refugos.quantidade` está em peças | 🟡 Σ `m2_impresso` da etapa nova, ou converter |
| Custo do retrabalho | horas da etapa nova (`retrabalho_programacao_id`) × custo-hora + material reposto (`pcp_consumos` com chave `refugo:…`) | 🟡 conta nova de VALOR; a identificação do material reposto é por **prefixo da chave**, frágil |
| Observação | não há campo livre no refugo | ❌ (pode ficar fora) |
| "Sobre total de OS" (KPI) | contagem de `pcp_ordens` do período | ✅ |

## 5. Fluxo (o que cada relatório faz)

Todos seguem a anatomia já usada nos 17 relatórios com tabela: barra de período (`PeriodBar`) →
filtros (`Select`) → KPIs derivados das linhas → `DataGrid` com rodapé de total → `Pagination`.
Números em IBM Plex Mono. Escopo sempre `business_id` da sessão, filtrado explicitamente em cada
join (as tabelas `pcp_*` não têm global scope em todas as entidades).

1. O usuário abre `/reports/<relatorio>` a partir do grupo Gráfica do índice.
2. Escolhe período e filtros; a consulta é feita no servidor, paginada.
3. Os KPIs do topo são **somas das mesmas linhas** do período, não constantes (regra já seguida pelos outros relatórios).
4. Ações de linha levam à OS (`/producao/ordens/{id}`), ao produto ou ao contato.
5. Coluna de valor (custo, lucro, margem, valor da sobra) só aparece com a permissão de ver custo (D6).

## 6. Casos de uso

- **CU-REL-GRAF-01 · m² por máquina no período.** Dado apontamentos `fim` com `m2_impresso` em duas máquinas da empresa 98, o relatório lista uma linha por apontamento e o KPI "m² produzidos" é a soma deles; apontamentos da empresa 99 não aparecem.
- **CU-REL-GRAF-02 · Apontamento sem m² informado.** Linha `fim` com `m2_impresso` nulo aparece com m² "—" e **não** soma zero escondido: o rodapé diz quantas linhas ficaram sem medida.
- **CU-REL-GRAF-03 · Sobra de um rolo.** Lote de 50 m recebido, 38 m usados em OS → sobra 12 m, 24 %; valor = 12 × custo unitário do lote. Bate com o `RastreioDoRolo` do mesmo lote.
- **CU-REL-GRAF-04 · Rolo sem cadastro de bobina.** Lote de material sem `pcp_bobinas.variation_id` não entra no relatório (não é bobina conhecida) — o topo diz quantos lotes ficaram fora por isso.
- **CU-REL-GRAF-05 · Lucro de OS concluída.** Receita, material, máquina e pessoa iguais aos de `PrevistoRealizadoDaOrdem::daOrdem()` para a mesma OS; lucro = receita − custo; margem com 2 casas, meio para cima.
- **CU-REL-GRAF-06 · OS em andamento.** OS não concluída aparece com custo parcial marcado "em andamento"; OS cancelada não entra na soma.
- **CU-REL-GRAF-07 · Retrabalho com custo.** Reprovação que abriu etapa nova: a linha mostra a etapa de origem, o motivo, quem reprovou, e o custo = horas da etapa nova × custo-hora copiado + material reposto.
- **CU-REL-GRAF-08 · Refugo sem retrabalho.** Refugo apontado sem mandar a OS de volta **não** é retrabalho (é perda) e não entra neste relatório — entra na perda do CU-REL-GRAF-01 (decisão D5).
- **CU-REL-GRAF-09 · Isolamento.** Em todos os quatro, dado da empresa 99 nunca aparece para a 98, inclusive pelos joins com `pcp_postos`, `purchase_lines` e `users`.

## 7. Decisões que são do [W] (antes de criar tabela ou mudar conta)

> **Aprovadas em 2026-12-03:** as sete recomendações abaixo valem como decididas (resposta "sim" às
> sete perguntas, repassada pela Maiara). Onde a lista diz "Recomendação", leia "Decisão".

- **D1 · m² vendido vem de onde?** Opções: (a) quantidade da linha da venda quando o produto é vendido em m²; (b) `pcp_arranjo_os.area_m2` (só existe se a OS passou pelo aproveitamento de mídia); (c) gravar largura × altura na linha da venda (tabela/coluna nova). Recomendação: **(a)**, com o relatório dizendo quantas OS ficaram sem m² vendido.
- **D2 · Turno.** O sistema tem um turno só por empresa. Para filtrar por turno é preciso cadastrar turnos (tabela nova) **ou** derivar o turno pela hora do apontamento. Recomendação: **tirar o filtro de turno na primeira versão** e reabrir quando houver dois turnos de verdade.
- **D3 · Quando uma sobra é aproveitável?** Nada no cadastro diz. Opções: limite fixo em metros, limite por material em `pcp_bobinas` (coluna nova), ou tirar a coluna. Recomendação: coluna nova `sobra_minima_m` em `pcp_bobinas`, vazia = coluna "—".
- **D4 · Instalação.** Instalação de hoje está no mundo `comvis_os`, sem custo, e não liga à OS por item. Opções: (a) contar como instalação as horas apontadas em postos do setor "Instalação" (a conta já está dentro de máquina/pessoa, só separa a coluna); (b) esperar o lançamento de terceiros (parâmetro `terceiros` do `CustoRealService`, thread 19). Recomendação: **(a)**.
- **D5 · O que é "retrabalho" e quem "decidiu".** Recomendação: retrabalho = reprovação que abriu etapa nova (`pcp_eventos` `retrabalho_aberto`); a coluna "Responsável" mostra **quem fez a etapa de origem** e uma segunda coluna "Reprovado por" mostra quem reprovou.
- **D6 · Permissão.** Recomendação: o grupo Gráfica abre com `relatorios.view`; colunas de custo, lucro, margem e valor da sobra só com a permissão de ver custo que a Produção já usa (`producao.desempenho.ver`).
- **D7 · Coluna "Hora de pessoa" no Lucro por OS.** O protótipo não tem; sem ela lucro ≠ receita − colunas. Recomendação: **acrescentar** a coluna (vale o dado sobre o protótipo).

## 8. O que NÃO foi medido

- **Quanto dado existe em produção** nas tabelas `pcp_*` e em `pcp_bobinas.variation_id` — a consulta só-leitura ao banco de produção não foi autorizada nesta sessão. Sem esse número, a ordem das ondas em §9 é pela **prontidão do código**, não pelo volume real.
- Se o `m2_impresso` é preenchido na prática pelos operadores (campo opcional).

## 9. Ondas propostas (um relatório por PR)

| Onda | Relatório | Depende de | Conta nova de valor? |
|---|---|---|---|
| 1 | Lucro por OS | D4, D6, D7 | Não — reusa `PrevistoRealizadoDaOrdem` e `CustoRealService` |
| 2 | Retrabalho | D5, D6 | Sim — custo da etapa nova (dupla prova + antes/depois) |
| 3 | Sobra de bobina | D3 (coluna nova se aprovada), D6 | Sim — saldo × custo do lote |
| 4 | m² produzido vs vendido | D1, D2 | Não para m²; receita por apontamento exige rateio (decidir) |

Cada onda: Controller fino no `ReportController` ou módulo Relatórios, serviço de leitura no
Produção (dono das tabelas `pcp_*`), Page com `DataGrid`, `.casos.md` citando os CU acima,
teste de contrato 98 × 99 na lane `PHP / Pest (Acessos · MySQL)`, smoke em produção medido
contra o protótipo.
