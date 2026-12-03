---
id: requisitos-relatorios-spec
module: Relatorios
status: ativo
version: "0.1.0"
owner: wagner
last_updated: "2026-10-26"
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
---

# SPEC — Relatórios (`/reports/*`)

> Os relatórios gerais do núcleo (`App\Http\Controllers\ReportController`). A migração de cada
> relatório para Inertia segue os `RUNBOOK-*.md` desta pasta; este SPEC registra o que é **novo**.

## User Stories

### US-REL-001 · Relatório montável pelo usuário, salvo e enviado por agenda

> owner: — · priority: p2 · estimate: 24h · status: todo · type: epic
> blocked_by: —

**Implementado em:** _pendente_ — planejada (lacunas 2026-10-25); hoje só existem os relatórios prontos do `ReportController`

Origem: levantamento de lacunas 2026-10-25 (P2 Plataforma — relatório montável, salvo e agendado).
- O usuário escolhe a fonte (vendas, compras, estoque, contas), as colunas, os filtros e o agrupamento, vê o resultado e salva com um nome.
- O relatório salvo é da empresa (`business_id`) e respeita as permissões de quem abre: coluna de custo só aparece para quem vê custo.
- Agenda opcional (diária, semanal, mensal) que manda o arquivo por e-mail para usuários da própria empresa; o job leva `business_id` no construtor.
- Os números batem com o relatório pronto equivalente no mesmo período (prova por dois caminhos — regra mestre de valor).
- Teste 98 × 99: relatório salvo da 98 não abre nem roda na 99.
- Antes do código: [W] escolhe as fontes da primeira versão.

### US-REL-002 · Os relatórios prontos do núcleo abrem em React pelo menu

> owner: wagner · priority: p2 · estimate: 16h · status: doing · type: story
> blocked_by: —

**Implementado em:** _pendente_ — em andamento: cutover pelo menu de Despesas, Grupos de clientes e Mesas (2026-10-27, telas em resources/js/Pages/Relatorios/); as demais telas de Relatórios ainda abrem a Blade

Origem: migração Blade → React do núcleo (ADR 0104), regra de cutover D1 [W] 2026-10-07 (*por tela, React vira padrão, Blade só com `?classico=1`*).
- Cada relatório pronto do `ReportController` que já tem tela em `Relatorios/` abre a tela React pelo menu; a Blade fica em `?classico=1` até o canário, e depois sai.
- Antes do cutover, a tela cobre o que a Blade faz (o §4 de cada `RUNBOOK-*.md` lista o que falta).
- Os números da tela são os da Blade, provados por dois caminhos no teste de cada tela (regra mestre de valor).
- Teste 98 × 99 em cada tela: nada do outro negócio aparece.

### US-REL-003 · Lucro por OS no grupo Gráfica

> owner: wagner · priority: p1 · estimate: 8h · status: doing · type: story
> blocked_by: —

**Implementado em:** `Modules/Producao/Services/LucroPorOs.php`, `Modules/Producao/Http/Controllers/RelatorioLucroPorOsController.php`, `Modules/Producao/Resources/js/Pages/Producao/LucroPorOs/Index.tsx` — decisões D4, D6 e D7 aprovadas em 2026-12-03; falta o smoke em produção

Origem: [W] 2026-12-03, grupo Gráfica entra (protótipo `cv_lucro_os`).
- Uma linha por OS do Produção: receita, material, hora de máquina, hora de pessoa, instalação, lucro e margem.
- Os números são os de `PrevistoRealizadoDaOrdem` e `CustoRealService` para a mesma OS (prova por dois caminhos).
- Teste 98 × 99.

**Aceite:**
- Receita, custo e margem de cada OS iguais aos da Ficha da OS; lucro = receita − custo; as colunas somam o custo (UC-LOS-01).
- Instalação = horas em posto do setor "Instalação", tirada de máquina e de pessoa sem mudar o total (UC-LOS-02).
- OS cancelada fora; OS aberta com o custo de hoje; custo congelado que não bate com as colunas aparece como "não confere" (UC-LOS-03).
- Sem `producao.desempenho.ver` = 403; OS da empresa 99 não aparece para a 98 (UC-LOS-04).
- Smoke em produção medido contra o protótipo (pendente).

**Testado em:** [`ProducaoRelatorioLucroPorOsContratoTest.php`](../../../Modules/Producao/Tests/Feature/ProducaoRelatorioLucroPorOsContratoTest.php)

### US-REL-004 · Retrabalho no grupo Gráfica

> owner: wagner · priority: p1 · estimate: 8h · status: todo · type: story
> blocked_by: decisões D5 e D6 do SDD-relatorios-grafica-v1.0

**Implementado em:** _pendente_ — levantamento em [SDD-relatorios-grafica-v1.0.md](SDD-relatorios-grafica-v1.0.md) §2.4

Origem: [W] 2026-12-03 (protótipo `cv_retrabalho`).
- Toda reprovação que abriu etapa nova: etapa de origem, motivo, quem fez a etapa, quem reprovou, custo de refazer.
- Custo do retrabalho é conta nova de valor: dupla prova e antes/depois antes do merge.
- Teste 98 × 99.

### US-REL-005 · Sobra de bobina por lote no grupo Gráfica

> owner: wagner · priority: p2 · estimate: 6h · status: todo · type: story
> blocked_by: decisões D3 e D6 do SDD-relatorios-grafica-v1.0

**Implementado em:** _pendente_ — levantamento em [SDD-relatorios-grafica-v1.0.md](SDD-relatorios-grafica-v1.0.md) §2.2

Origem: [W] 2026-12-03 (protótipo `cv_bobina`).
- Um lote por linha, só de mídia cadastrada como bobina: metros iniciais, sobra, % e valor da sobra.
- O saldo é o mesmo do `RastreioDoRolo` para o lote.
- Teste 98 × 99.

### US-REL-006 · m² produzido vs vendido no grupo Gráfica

> owner: wagner · priority: p2 · estimate: 8h · status: todo · type: story
> blocked_by: decisões D1 e D2 do SDD-relatorios-grafica-v1.0

**Implementado em:** _pendente_ — levantamento em [SDD-relatorios-grafica-v1.0.md](SDD-relatorios-grafica-v1.0.md) §2.1

Origem: [W] 2026-12-03 (protótipo `cv_m2`).
- m² que saiu da máquina (apontamento) contra o m² vendido, por máquina e operador, com a perda no meio.
- Apontamento sem m² informado aparece como "—" e é contado à parte, nunca como zero.
- Teste 98 × 99.
