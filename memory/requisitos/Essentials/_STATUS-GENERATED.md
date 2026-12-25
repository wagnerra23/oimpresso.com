---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Essentials · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 17 |
| CU no SDD | 0 |
| Telas (.tsx) | 17 |
| Telas com `casos.md` | 17 |
| UC declarados | 93 |
| UC com teste que os cita | 93 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

_Nenhuma lacuna: toda tela tem caso **com UC**, todo CU é citado, e toda US **entregue** tem contrato._

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-ESSE-001 | `desconhecido` | [TODO — título] |
| US-ESS-001 | `desconhecido` | Listar tarefas (Todo) por business |
| US-ESS-002 | `desconhecido` | Criar tarefa Todo |
| US-ESS-003 | `desconhecido` | Editar tarefa (status/priority) |
| US-ESS-004 | `desconhecido` | Deletar tarefa |
| US-ESS-005 | `desconhecido` | Solicitação de Leave (ausência) |
| US-ESS-006 | `desconhecido` | Aprovar/Rejeitar Leave |
| US-ESS-007 | `desconhecido` | Compartilhar documentos via DocumentShare |
| US-ESS-008 | `desconhecido` | Calendário Reminder |
| US-ESS-009 | `desconhecido` | Module install/uninstall por business |
| US-ESS-010 | `desconhecido` | Isolamento multi-tenant Tier 0 IRREVOGÁVEL ([ADR 0093](../../decisions/0093-mult |
| US-ESS-011 | `desconhecido` | Metas de venda por colaborador (tela Inertia) |
| US-ESS-012 | `desconhecido` | Mural de mensagens internas por localidade |
| US-ESS-013 | `desconhecido` | Base de conhecimento interna com busca |
| US-ESS-014 | `desconhecido` | Configurações do módulo por business (admin) |
| US-ESS-015 | `desconhecido` | Folha CLT: modelo de verba (rubrica, vigência, competência, item) |
| US-ESS-016 | `desconhecido` | Gestão da empresa: comissão, metas, pessoas, resumo para o contador, lucro por c |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-EDOC-01 | Documents/Index | 🧪 aguarda veredito da lane |
| UC-EDOC-02 | Documents/Index | 🧪 aguarda veredito da lane |
| UC-EDOC-03 | Documents/Index | 🧪 aguarda veredito da lane |
| UC-EDOC-04 | Documents/Index | 🧪 aguarda veredito da lane |
| UC-EDOC-05 | Documents/Index | 🧪 aguarda veredito da lane |
| UC-EDOC-06 | Documents/Index | 🧪 aguarda veredito da lane |
| UC-EHOL-01 | Holidays/Index | 🧪 aguarda veredito da lane |
| UC-EHOL-02 | Holidays/Index | 🧪 aguarda veredito da lane |
| UC-EHOL-03 | Holidays/Index | 🧪 aguarda veredito da lane |
| UC-EHOL-04 | Holidays/Index | 🧪 aguarda veredito da lane |
| UC-EHOL-05 | Holidays/Index | 🧪 aguarda veredito da lane |
| UC-EHOL-06 | Holidays/Index | 🧪 aguarda veredito da lane |
| UC-EKB-01 | Knowledge/Index | 🧪 aguarda veredito da lane |
| UC-EKB-02 | Knowledge/Index | 🧪 aguarda veredito da lane |
| UC-EKBC-01 | Knowledge/Create | 🧪 aguarda veredito da lane |
| UC-EKBC-02 | Knowledge/Create | 🧪 aguarda veredito da lane |
| UC-EKBE-01 | Knowledge/Edit | 🧪 aguarda veredito da lane |
| UC-EKBE-02 | Knowledge/Edit | 🧪 aguarda veredito da lane |
| UC-EKBS-01 | Knowledge/Show | 🧪 aguarda veredito da lane |
| UC-EKBS-02 | Knowledge/Show | 🧪 aguarda veredito da lane |
| UC-EKBS-03 | Knowledge/Show | 🧪 aguarda veredito da lane |
| UC-EMSG-01 | Messages/Index | 🧪 aguarda veredito da lane |
| UC-EMSG-02 | Messages/Index | 🧪 aguarda veredito da lane |
| UC-EMSG-03 | Messages/Index | 🧪 aguarda veredito da lane |
| UC-EMSG-04 | Messages/Index | 🧪 aguarda veredito da lane |
| UC-EREM-01 | Reminders/Index | 🧪 aguarda veredito da lane |
| UC-EREM-02 | Reminders/Index | 🧪 aguarda veredito da lane |
| UC-EREM-03 | Reminders/Index | 🧪 aguarda veredito da lane |
| UC-EREM-04 | Reminders/Index | 🧪 aguarda veredito da lane |
| UC-EREM-05 | Reminders/Index | 🧪 aguarda veredito da lane |
| UC-EREM-06 | Reminders/Index | 🧪 aguarda veredito da lane |
| UC-ESET-01 | Settings/Index | 🧪 aguarda veredito da lane |
| UC-ESET-02 | Settings/Index | 🧪 aguarda veredito da lane |
| UC-ESET-03 | Settings/Index | 🧪 aguarda veredito da lane |
| UC-ESET-04 | Settings/Index | 🧪 aguarda veredito da lane |
| UC-ETDC-01 | Todo/Create | 🧪 aguarda veredito da lane |
| UC-ETDC-02 | Todo/Create | 🧪 aguarda veredito da lane |
| UC-ETDC-03 | Todo/Create | 🧪 aguarda veredito da lane |
| UC-ETDC-04 | Todo/Create | 🧪 aguarda veredito da lane |
| UC-ETDE-01 | Todo/Edit | 🧪 aguarda veredito da lane |
| UC-ETDE-02 | Todo/Edit | 🧪 aguarda veredito da lane |
| UC-ETDS-01 | Todo/Show | 🧪 aguarda veredito da lane |
| UC-ETDS-02 | Todo/Show | 🧪 aguarda veredito da lane |
| UC-ETDS-03 | Todo/Show | 🧪 aguarda veredito da lane |
| UC-ETDS-04 | Todo/Show | 🧪 aguarda veredito da lane |
| UC-ETODO-01 | Todo/Index | 🧪 aguarda veredito da lane |
| UC-ETODO-02 | Todo/Index | 🧪 aguarda veredito da lane |
| UC-ETODO-03 | Todo/Index | 🧪 aguarda veredito da lane |
| UC-ETODO-04 | Todo/Index | 🧪 aguarda veredito da lane |
| UC-ETODO-05 | Todo/Index | 🧪 aguarda veredito da lane |
| UC-GPES-01 | Settings/Index | 🧪 aguarda veredito da lane |
| UC-GPES-13 | Settings/Index | 🧪 aguarda veredito da lane |
| UC-HRM-02 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-03 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-05 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-09 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-15 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-18 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-19 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-23 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-30 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-31 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-32 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-33 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-34 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-35 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-HRM-36 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-METAS-01 | Metas | 🧪 aguarda veredito da lane |
| UC-METAS-02 | Metas | 🧪 aguarda veredito da lane |
| UC-METAS-03 | Metas | 🧪 aguarda veredito da lane |
| UC-METAS-04 | Metas | 🧪 aguarda veredito da lane |
| UC-METAS-05 | Metas | 🧪 aguarda veredito da lane |
| UC-METAS-06 | Metas | 🧪 aguarda veredito da lane |
| UC-METAS-07 | Metas | 🧪 aguarda veredito da lane |
| UC-METAS-08 | Metas | 🧪 aguarda veredito da lane |
| UC-PAINEL-00 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-01 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-02 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-03 | Painel | 🧪 aguarda veredito da lane |
| UC-TIPOS-00 | Tipos | 🧪 stub (não executa) |
| UC-TIPOS-01 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-02 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-03 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-04 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-05 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-06 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-07 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-08 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-09 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-10 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-11 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-12 | Tipos | 🧪 aguarda veredito da lane |
| UC-TIPOS-13 | Tipos | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
