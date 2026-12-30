---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Crm · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 42 |
| CU no SDD | 0 |
| Telas (.tsx) | 24 |
| Telas com `casos.md` | 24 |
| UC declarados | 293 |
| UC com teste que os cita | 291 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

_Nenhuma lacuna: toda tela tem caso **com UC**, todo CU é citado, e toda US **entregue** tem contrato._

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-CRM-001 | `desconhecido` | Migration estender `contacts` com colunas pipeline · **P0** · 2H |
| US-CRM-002 | `desconhecido` | `crm_motivos_perda` catálogo + seeder padrão · **P0** · 2H |
| US-CRM-003 | `desconhecido` | `crm_lead_interactions` timeline append-only + observers · **P0** · 4H |
| US-CRM-004 | `desconhecido` | `crm_lead_tags` + pivot · **P1** · 2H |
| US-CRM-010 | `desconhecido` | Listener `WhatsappMessageReceived` cria/resolve lead · **P0** · 4H |
| US-CRM-011 | `desconhecido` | `JanaIntencaoAgent` classifica intenção mensagem entrante · **P0** · 6H |
| US-CRM-012 | `desconhecido` | `CrmLeadFromWhatsappService.createOrUpdate` + round-robin · **P0** · 4H |
| US-CRM-013 | `desconhecido` | Auto-resposta template WhatsApp ao criar lead · **P1** · 2H |
| US-CRM-014 | `desconhecido` | Vincular `whatsapp_conversations.contact_id` ao Lead criado · **P0** · 2H |
| US-CRM-020 | `desconhecido` | `ConvertLeadToSaleService` cria Transaction + inicia FSM `quote_draft` · **P0**  |
| US-CRM-021 | `desconhecido` | UI kanban "Ganho" dispara ConvertLeadToSale + redireciona SaleSheet · **P0** · 4 |
| US-CRM-022 | `desconhecido` | UI kanban "Perdido" modal obrigatório motivo + data reabordagem · **P0** · 4H |
| US-CRM-023 | `desconhecido` | Cron `lead:reactivate-cold` reabre leads "perdido_timing" com data atingida · ** |
| US-CRM-030 | `desconhecido` | `crm_lead_scoring_log` + cron `lead:rescore` regras simples · **P1** · 6H |
| US-CRM-031 | `desconhecido` | SLA novo lead → alerta vendedor superior se sla_responder_em vencido · **P1** ·  |
| US-CRM-032 | `desconhecido` | Dashboard pipeline com forecast (sum valor_estimado per stage) · **P2** · 6H |
| US-CRM-040 | `desconhecido` | API REST pública `/api/v1/crm/leads` (token `business_uuid` + reCAPTCHA + rate-l |
| US-CRM-041 | `desconhecido` | Form embed JS oimpresso.com captura → POST API · **P2** · 4H |
| US-CRM-050 | `desconhecido` | `lgpd_consent_at` + opt-in/opt-out + endpoint direito esquecimento · **P0** · 6H |
| US-CRM-060 | `desconhecido` | MWART tela Lead Kanban (atual `crm::lead.index lead_view=kanban`) · **P1** · 12H |
| US-CRM-061 | `desconhecido` | MWART tela Lead Show (drawer cockpit pattern V2 ADR 0110) · **P2** · 12H |
| US-CRM-062 | `desconhecido` | MWART CrmDashboard com Recharts · **P2** · 10H |
| US-CRM-077 | `todo` | Pattern canon `officeimpresso_codigo` nos 3 importers de contacts (gap ADR 0200) |
| US-CRM-094 | `desconhecido` | Chamado de garantia com SLA — prazo por tipo, fila, responsável e alerta |
| US-CRM-096 | `desconhecido` | Captura de lead com origem e UTM — o lead entra no funil já com a origem |
| US-CRM-098 | `desconhecido` | Segmentação RFM — recência, frequência e valor por cliente |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-CAP-08 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CAP-09 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CAP-10 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-COS-52 | Portal/Painel/Index | 📝 sem_teste |
| UC-CRMACO-01 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-02 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-03 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-04 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-05 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-06 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-07 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-08 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-09 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-10 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-11 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-12 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-13 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-14 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-15 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-16 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-17 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-18 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-19 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-20 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-21 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-22 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-23 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-24 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-25 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMACO-26 | Acompanhamentos/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-01 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-02 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-03 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-04 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-05 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-06 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-07 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-08 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-09 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-10 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-11 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-12 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-13 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCAM-14 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCFG-01 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CRMCFG-02 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CRMCFG-03 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CRMCFG-04 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CRMCFG-05 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CRMCFG-06 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CRMCHA-01 | Chamadas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCHA-02 | Chamadas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCHA-03 | Chamadas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCHA-04 | Chamadas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCHA-05 | Chamadas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCHA-06 | Chamadas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCHA-07 | Chamadas/Index | 🧪 aguarda veredito da lane |
| UC-CRMCHA-08 | Chamadas/Index | 🧪 aguarda veredito da lane |
| UC-CRMFN-01 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CRMFN-02 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CRMFN-03 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CRMFN-04 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CRMFN-05 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CRMFN-06 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CRMFN-07 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CRMFN-08 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-01 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-02 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-03 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-04 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-05 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-06 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-07 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-08 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-09 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-10 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-11 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-12 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-13 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-14 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-15 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-16 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-17 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-18 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-19 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-20 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-21 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-22 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-23 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-24 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-25 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-26 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLD-27 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-CRMLOG-01 | Logins/Index | 🧪 aguarda veredito da lane |
| UC-CRMLOG-02 | Logins/Index | 🧪 aguarda veredito da lane |
| UC-CRMLOG-03 | Logins/Index | 🧪 aguarda veredito da lane |
| UC-CRMLOG-04 | Logins/Index | 🧪 aguarda veredito da lane |
| UC-CRMLOG-05 | Logins/Index | 🧪 aguarda veredito da lane |
| UC-CRMLOG-06 | Logins/Index | 🧪 aguarda veredito da lane |
| UC-CRMLOG-07 | Logins/Index | 🧪 aguarda veredito da lane |
| UC-CRMLOG-08 | Logins/Index | 🧪 aguarda veredito da lane |
| UC-CRMMKT-01 | Marketplace/Index | 🧪 aguarda veredito da lane |
| UC-CRMMKT-02 | Marketplace/Index | 🧪 aguarda veredito da lane |
| UC-CRMMKT-03 | Marketplace/Index | 🧪 aguarda veredito da lane |
| UC-CRMMKT-04 | Marketplace/Index | 🧪 aguarda veredito da lane |
| UC-CRMMKT-05 | Marketplace/Index | 🧪 aguarda veredito da lane |
| UC-CRMMKT-06 | Marketplace/Index | 🧪 aguarda veredito da lane |
| UC-CRMMKT-07 | Marketplace/Index | 🧪 aguarda veredito da lane |
| UC-CRMMOD-01 | ModeloProposta/Index | 🧪 aguarda veredito da lane |
| UC-CRMMOD-02 | ModeloProposta/Index | 🧪 aguarda veredito da lane |
| UC-CRMMOD-03 | ModeloProposta/Index | 🧪 aguarda veredito da lane |
| UC-CRMMOD-04 | ModeloProposta/Index | 🧪 aguarda veredito da lane |
| UC-CRMMOD-05 | ModeloProposta/Index | 🧪 aguarda veredito da lane |
| UC-CRMMOD-06 | ModeloProposta/Index | 🧪 aguarda veredito da lane |
| UC-CRMMOD-07 | ModeloProposta/Index | 🧪 aguarda veredito da lane |
| UC-CRMPAI-01 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPAI-02 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPAI-03 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPAI-04 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPAI-05 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPAI-06 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPAI-07 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPAI-08 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPED-01 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-CRMPED-02 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-CRMPED-03 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-CRMPED-04 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-CRMPED-05 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-CRMPED-06 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-CRMPED-07 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-CRMPED-08 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-CRMPO-01 | Portal/Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPO-02 | Portal/Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPO-03 | Portal/Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPO-04 | Portal/Perfil/Index | 🧪 aguarda veredito da lane |
| UC-CRMPO-05 | Portal/Perfil/Index | 🧪 aguarda veredito da lane |
| UC-CRMPO-17 | Portal/Painel/Index | 📝 sem_teste |
| UC-CRMPO-18 | Portal/Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPO-19 | Portal/Painel/Index | 🧪 aguarda veredito da lane |
| UC-CRMPO-20 | Portal/Perfil/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-01 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-02 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-03 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-04 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-05 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-06 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-07 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-08 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-09 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-10 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-11 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-12 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMPRO-13 | Propostas/Index | 🧪 aguarda veredito da lane |
| UC-CRMREL-01 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-CRMREL-02 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-CRMREL-03 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-CRMREL-04 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-CRMREL-05 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-CRMREL-06 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-CRMREL-07 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-SANEG-14 | Leads/Index | 🧪 aguarda veredito da lane |
| UC-VDAJU-01 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDAJU-02 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDAJU-03 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDAJU-04 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDAJU-05 | ImplantacaoPublica/Index | 🧪 aguarda veredito da lane |
| UC-VDAJU-06 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDAJU-07 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDAUT-01 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDAUT-02 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDAUT-03 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDCLI-01 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDCLI-02 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDCLI-03 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDCLI-04 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDCLI-05 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDCLI-06 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDCLI-07 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDCON-01 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-02 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-03 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-04 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-05 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-06 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-07 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-08 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-09 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-10 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-11 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-12 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-13 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-14 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-VDCON-15 | VendasAjustes/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-01 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-02 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-03 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-04 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-05 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-06 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-07 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-08 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-09 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-10 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-11 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-12 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDFEC-13 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDIMP-01 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-02 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-03 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-04 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-05 | Implantacoes/Index | 🧪 aguarda veredito da lane |
| UC-VDIMP-06 | ImplantacaoPublica/Index | 🧪 aguarda veredito da lane |
| UC-VDIMP-07 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-08 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-09 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-10 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-11 | Implantacoes/Index | 🧪 aguarda veredito da lane |
| UC-VDIMP-12 | Implantacoes/Index | 🧪 aguarda veredito da lane |
| UC-VDIMP-13 | Implantacoes/Index | 🧪 aguarda veredito da lane |
| UC-VDIMP-14 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-15 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-16 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-17 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-18 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDIMP-19 | Implantacoes/Ficha | 🧪 aguarda veredito da lane |
| UC-VDINT-01 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDINT-02 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDINT-03 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDINT-04 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDINT-05 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDINT-06 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-VDINT-07 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-VDJOR-01 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDMIG-01 | Migracao/Index | 🧪 aguarda veredito da lane |
| UC-VDMIG-02 | Migracao/Index | 🧪 aguarda veredito da lane |
| UC-VDMIG-03 | Migracao/Index | 🧪 aguarda veredito da lane |
| UC-VDMIG-04 | Migracao/Index | 🧪 aguarda veredito da lane |
| UC-VDMIG-05 | Migracao/Index | 🧪 aguarda veredito da lane |
| UC-VDMIG-06 | Migracao/Index | 🧪 aguarda veredito da lane |
| UC-VDMIG-07 | Migracao/Index | 🧪 aguarda veredito da lane |
| UC-VDMIG-08 | Migracao/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-01 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-02 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-03 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-04 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-05 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-06 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-07 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-08 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-09 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-10 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-11 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-12 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-13 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-14 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-15 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-16 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-17 | Funil/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-18 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-19 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDNEG-20 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-01 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-02 | PropostaPublica/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-03 | PropostaPublica/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-04 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-05 | PropostaPublica/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-06 | PropostaPublica/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-07 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-08 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-09 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-10 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-11 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-12 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-13 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-14 | Negocio/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-15 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-16 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-17 | PropostaPublica/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-18 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-19 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-20 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-21 | PropostaPublica/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-22 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-23 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-24 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDPRO-25 | Proposta/Index | 🧪 aguarda veredito da lane |
| UC-VDREL-01 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDREL-02 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDREL-03 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDREL-04 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDREL-05 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDREL-06 | Vendas/Index | 🧪 aguarda veredito da lane |
| UC-VDREL-07 | Vendas/Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
