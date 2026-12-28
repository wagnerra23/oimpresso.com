---
module: OficinaAuto
purpose: "Vertical de oficina de REPARO de veículo (CNAE 4520-0/01) — OS própria (service_orders) com FSM canônica, vistoria DVI, aprovação pública do cliente por WhatsApp e PIN, e faturamento automático em Transaction (os_ref SO-). Schema veículo+placa, distinto do Repair genérico (serial_no+device)."
migracao_ui: "concluido — 0 Blade servido"
contains:
  - "DataController"
  - "InstallController"
  - "ProducaoOficinaController"
  - "Public/AprovacaoOsController — endpoint público SEM auth pra cliente aprovar/rejeitar OS via link WhatsApp + PIN (US-OFICINA-014). Token HMAC carrega business_id assinado. Throttle:30,1 + lockout 5 tentativas PIN."
  - "ServiceOrderController — CRUD + printInvoice (Gap 3 US-OFICINA-037 · GET /ordens-servico/{order}/print AJAX-only · A4 nota-fiscal-like papel-balcão Martinho sub-vertical 4 CNAE 4520 · ADR 0194)."
  - "ServiceOrderItemController — CRUD HTTP de items lançados na OS (peça/mão-obra/serviço terceiro). Wave 1.3 US-OFICINA-027 — alimenta drawer ServiceOrderRichSheet seção PEÇAS & MÃO DE OBRA + Observer ::computeFinalTotal."
  - "AprovacoesController — aba Aprovações (US-OFICINA-041): lista só-leitura dos orçamentos à espera do cliente; aprovar, recusar e reenviar seguem nas rotas da própria OS."
  - "DviInspectionController — CRUD HTTP de items DVI (Vistoria Digital · semáforo ok/atenção/crítico). Wave 3 US-OFICINA-035 — wedge competitivo vs RepairShopr/mHelpDesk."
  - "ServiceOrderPhotoController — CRUD HTTP das fotos do laudo OS-level (Fotos & Laudo · F3 OS-V2-1). Anexo polimórfico da própria ServiceOrder via HasArquivos (distinto da foto POR item DVI em OaInspectionItem). Alimenta o drawer ServiceOrderRichSheet + seção 'Fotos da vistoria' no print A4."
  - "ServiceOrderAssinaturaController — POST /ordens-servico/{order}/assinatura: assinatura do cliente na entrega (US-OFICINA-048 · UC-FLX-22). PNG ≤ 200 KB no Arquivos, anexado a oficina_os_assinaturas (não à OS). Exigência por empresa via common_settings, desligada por padrão."
  - "VehicleController"
  - "AgendaController — aba Agenda (US-OFICINA-049): entradas marcadas na tabela oficina_agendamentos, a mesma do app das lojas."
  - "PecaCompativelController — GET/POST /ordens-servico/{order}/pecas-compativeis: peças que servem no veículo da OS, por marca/modelo em texto (US-AUTO-008). Atrás de OFICINA_CATALOGO_PECAS_ENABLED, desligada = 404."
  - "Recursos/RecursoController — base das rotas das funções ligadas por empresa (RecursosDaOficina, `oficinaauto:recursos`). Tudo nasce desligado: rota responde 404."
  - "Recursos/OsRecursosController — ações sobre a OS: reabrir, encerrar, aprovar no balcão, desconto, retorno, etapa, seguradora, frota, unidade e link."
  - "Recursos/ItemRecursosController — ficha do item: origem, custo, prazo, garantia, mecânico, tempo, casco e defeito."
  - "Recursos/GestaoOficinaController — listas, relatórios e ajustes: avisos da abertura, serviços prontos, encomendas, lotação, produtividade, frota e unidades."
  - "Recursos/FuncoesPorEmpresaController — tela da plataforma `/oficina-auto/funcoes` (só superadmin): liga e desliga as funções por empresa e recusa a que travaria OS em andamento (AntesDeLigar)."
  - "Public/AcompanhamentoController — links assinados (HMAC, 60 dias) para o cliente acompanhar a OS e para o gestor ver a frota dele. SEM login; a empresa vem da assinatura."
  - "Automacao/AutomacaoController — função `automacao`, sem IA: mensagens prontas, resumo do dia, fora do normal, manutenção prevista, horários livres e pedidos de horário."
  - "Automacao/AssistenteController — função `ia`: devolve sugestão para a pessoa conferir (ditado, serviços, causas, vistoria, foto, textos, pergunta e resumo da frota). Não grava na OS."
  - "ServiceOrderFsmActionController (app/Http/Controllers — shared FSM canon, espelha SaleFsmActionController)"
not_contains:
  - "Kanban shared infra → Modules/Repair (consumido opcionalmente)"
  - "Conhecimento canônico (ADRs, sessions) → Modules/KB"
  - "Núcleo transactions/contacts → UltimatePOS core"
  - "Transporte WhatsApp (envio, driver, fallback Meta, anti-ban) → Modules/Whatsapp — este módulo só DISPARA (EnviarLinkAprovacaoWhatsappJob); a entrega é de lá"
  - "Agrupar títulos numa fatura → Modules/Financeiro (AgrupamentoDeTitulos): a fatura do mês da frota só escolhe as OS e pede; quem grava título é de lá"
  - "Cotação de preço com fornecedores → Modules/Compras (CotacaoDeCompra): a OS só manda as peças"
trust_required: L2
owner: wagner
permission_prefix: oficina_auto.*
charter_adr: 0137
related_adrs:
  - 0121-oimpresso-modular-especializado-por-vertical
  - 0137-modules-oficinaauto-qualificada
  - 0093-multi-tenant-isolation-tier-0
  - 0129-state-machine-canonica-fsm-rbac
url_prefixes:
  - /oficina-auto/*
  - /aprovar-os/* (aprovacao publica por token, sem auth)
  - /acompanhar-os/* (andamento da OS por link assinado, sem auth)
  - /pedir-horario/* (pedido de horario por link assinado, sem auth)
  - /frota/* (pagina da frota por link assinado, sem auth)
drift_alerts: []
---

# Modules/OficinaAuto — vertical oficinas automotivas BR

> ADR mãe: [0137](../../decisions/0137-modules-oficinaauto-qualificada.md) (amends [0121](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md) §P7)
> SPEC: [memory/requisitos/OficinaAuto/SPEC.md](../../requisitos/OficinaAuto/SPEC.md)
> Charter: [memory/requisitos/OficinaAuto/OficinaAuto.charter.md](../../requisitos/OficinaAuto/OficinaAuto.charter.md)
> **Status: piloto LIVE** (Martinho desde 2026-05-13, ADR 0171) — estado atual no [BRIEFING](BRIEFING.md). _Até 2026-11-05 esta linha dizia "🟡 em construção (V0) — Vargas + Martinho"; Vargas não virou cliente (SPEC US-OFICINA-007)._
> CNAEs: 4520-0/01 (mecânica geral) · 2212-9/00 (recapagem). _O 4581-4/00 (locação de caçamba) saiu: locação foi erradicada do domínio (ADR 0265)._
> Concorrentes: Ultracar, Oficina Integrada, Onmotor, Manager Full

## Superfície HTTP fora dos prefixos declarados (medido 2026-11-05)

O `url_prefixes` cobre só as rotas do módulo. Há superfície do domínio da Oficina em outros donos:

- API do app mobile: `routes/api/app/oficina.php` (OS, veículos, placa, agenda de revisão) e
  `routes/api/app/os-arquivos.php`; contrato em `memory/requisitos/AppMobile/API-CONTRATO-v1.md`.
- Abrir OS a partir da venda: `POST /sells/{id}/create-os` (`routes/web.php`, `SellController@createOs`).
- Ações FSM da OS: `app/Http/Controllers/ServiceOrderFsmActionController.php` (rotas no módulo).

## Estado V0 (Sprint 1 — US-OFICINA-001) — histórico, 2026-05

Scaffold completo nWidart com:

- **8 peças canônicas** (RUNBOOK-criar-modulo): module.json, composer.json, Config, ServiceProvider + RouteServiceProvider, DataController, InstallController, Routes/web.php
- **2 migrations:** `vehicles` (multi-placa nullable — Vargas case) + `service_orders` (FK vehicle + transaction nullable)
- **2 Eloquent Models** com global scope multi-tenant Tier 0 (ADR 0093)
- **2 Controllers CRUD** (Inertia render — VehicleController + ServiceOrderController)
- **8 Pages Inertia** (Index/Create/Show/Edit × Vehicles + ServiceOrders) com AppShellV2
- **3 Pest tests** (Vehicle CRUD + multi-tenant isolation + ServiceOrder CRUD)
- **9 permissões Spatie** (access + 4 vehicle.* + 4 service_order.*)
- **Sidebar entry** "Oficina Auto" dropdown (Veículos + Ordens de Serviço)

## Sprint 2+ — backlog de 2026-05 (histórico)

> **2026-11-05:** as 4 US abaixo estão `done` no SPEC. O estado vivo das US é derivado:
> `node scripts/governance/requisitos-status.mjs OficinaAuto` (`_STATUS-GENERATED.md`).

| US | Descrição | Estado |
|---|---|---|
| **US-OFICINA-001** | Scaffold V0 (este PR) | em curso |
| **US-OFICINA-002** | Importer Firebird `EQUIPAMENTO_VEICULO` → `vehicles` (Martinho 91 vehs) | backlog |
| **US-OFICINA-003** | FSM canônica OS (3 estados Simples + 5 estados Complexa) — ADR 0129 | backlog |
| **US-OFICINA-004** | UI Kanban OS Vargas — multi-item + multi-mecânico | backlog V1 |

## Não-goals (V0, 2026-05 — os três primeiros já foram entregues)

- ❌ NÃO implementar FSM antes de US-OFICINA-003 (status string livre na V0)
- ❌ NÃO implementar importer Firebird antes de US-OFICINA-002
- ❌ NÃO implementar Kanban antes de US-OFICINA-004 (V1)
- ❌ NÃO substituir núcleo UltimatePOS (transactions/contacts continuam canônicos)
- ❌ NÃO duplicar Modules/Repair shared infra — OficinaAuto usa vocabulário/schema próprio (placa+veículo) onde Repair usa schema neutro (serial_no+device)
