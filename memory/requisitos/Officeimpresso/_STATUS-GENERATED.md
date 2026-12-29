---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Officeimpresso · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 25 |
| CU no SDD | 9 |
| Telas (.tsx) | 6 |
| Telas com `casos.md` | 6 |
| UC declarados | 75 |
| UC com teste que os cita | 74 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `CU-OI-01` sem UC | caso de uso que o exercite — Desktop obtém token e o login entra no log |
| `CU-OI-02` sem UC | caso de uso que o exercite — Máquina nova se registra bloqueada |
| `CU-OI-03` sem UC | caso de uso que o exercite — Máquina liberada recebe autorização |
| `CU-OI-04` sem UC | caso de uso que o exercite — Body sem CNPJ resolve pelo HD |
| `CU-OI-05` sem UC | caso de uso que o exercite — Operador bloqueia ou libera máquina com motivo |
| `CU-OI-06` sem UC | caso de uso que o exercite — Empresa bloqueada recusa todas as máquinas |
| `CU-OI-07` sem UC | caso de uso que o exercite — Desktop consulta versão |
| `CU-OI-08` sem UC | caso de uso que o exercite — Toda chamada do desktop fica no log sem PII |
| `CU-OI-09` sem UC | caso de uso que o exercite — Importação Firebird de um cliente |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-OI-001 | `desconhecido` | — F2: Pest baseline do comportamento atual |
| US-OI-002 | `desconhecido` | — F2: action dual + feature flag `useV2OfficeimpressoLogs` |
| US-OI-003 | `desconhecido` | — F2: mapa de paridade Blade↔React |
| US-OI-004 | `desconhecido` | — F3: tela `Logs/Index` (Máquinas Cadastradas) em PT-01 |
| US-OI-005 | `desconhecido` | — F3: tela `Logs/Timeline` (acessos por máquina) em PT-07 |
| US-OI-006 | `desconhecido` | — F4: QA — os itens `alta` da paridade viram teste |
| US-OI-007 | `desconhecido` | — F5: cutover e sunset do Blade |
| US-OI-008 | `desconhecido` | — F2: baseline, payload seguro e flag da `Licencas/Index` |
| US-OI-009 | `desconhecido` | — F3: tela `Licencas/Index` (Computadores Cadastrados) em PT-01 |
| US-OI-010 | `desconhecido` | — F4: QA da `Licencas/Index` — os itens `alta` viram teste |
| US-OI-011 | `desconhecido` | — F2: baseline, payload seguro e flag da `Empresa/Show` |
| US-OI-012 | `desconhecido` | — F3: tela `Empresa/Show` (ficha + computadores) em PT-03 |
| US-OI-013 | `desconhecido` | — F4: QA da `Empresa/Show` — os itens `alta` viram teste |
| US-OI-014 | `desconhecido` | — F2: baseline, payload seguro e flag da `Empresas/Index` |
| US-OI-015 | `desconhecido` | — F3: tela `Empresas/Index` (Empresas Licenciadas) em PT-01 |
| US-OI-016 | `desconhecido` | — F4: QA da `Empresas/Index` — os itens `alta` viram teste |
| US-OI-017 | `desconhecido` | — F5: cutover das 3 telas da Onda 2 e sunset dos Blades |
| US-OI-018 | `desconhecido` | — Tela `Clientes/Index` (clients OAuth do desktop) |
| US-OI-019 | `desconhecido` | — Delegação da gestão de licenças ao suporte |
| US-OI-020 | `desconhecido` | — Comandos de operação do módulo |
| US-OI-021 | `desconhecido` | — Importação Firebird de um cliente (`officeimpresso:import`) |
| US-OI-022 | `desconhecido` | — `POST /api/officeimpresso/audit` (evento opt-in do desktop) |
| US-OI-023 | `desconhecido` | — Audit do desktop redige a metadata vinda do Delphi (LGPD D7.a) |
| US-OI-024 | `desconhecido` | — `Wave28FirebirdImporterTest` alinhado ao contrato novo e ao ambiente da CI |
| US-OI-025 | `desconhecido` | — Itens de venda: medir a carga antes, sem gravar |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-EMP-01 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-04 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-08 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-09 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-15 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-16 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-19 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-20 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-21 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-22 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-23 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-24 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-25 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-26 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-27 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-28 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-29 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-30 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMP-31 | Empresa/Show | 🧪 aguarda veredito da lane |
| UC-EMPS-01 | Empresas/Index | 🧪 aguarda veredito da lane |
| UC-EMPS-02 | Empresas/Index | 🧪 aguarda veredito da lane |
| UC-EMPS-04 | Empresas/Index | 🧪 aguarda veredito da lane |
| UC-EMPS-05 | Empresas/Index | 🧪 aguarda veredito da lane |
| UC-EMPS-10 | Empresas/Index | 🧪 aguarda veredito da lane |
| UC-EMPS-11 | Empresas/Index | 🧪 aguarda veredito da lane |
| UC-EMPS-12 | Empresas/Index | 🧪 aguarda veredito da lane |
| UC-EMPS-13 | Empresas/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-01 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-02 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-03 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-04 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-05 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-06 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-07 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-08 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-09 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-10 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-11 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-12 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-13 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-14 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-15 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-16 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-LOGS-17 | Logs/Index | 🧪 aguarda veredito da lane |
| UC-OICLI-01 | Clientes/Index | 🧪 aguarda veredito da lane |
| UC-OICLI-02 | Clientes/Index | 🧪 aguarda veredito da lane |
| UC-OICLI-03 | Clientes/Index | 🧪 aguarda veredito da lane |
| UC-OICLI-04 | Clientes/Index | 🧪 aguarda veredito da lane |
| UC-OICLI-05 | Clientes/Index | 🧪 aguarda veredito da lane |
| UC-OICLI-06 | Clientes/Index | 🧪 aguarda veredito da lane |
| UC-OICLI-07 | Clientes/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-01 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-02 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-03 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-04 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-05 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-06 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-07 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-08 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-09 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-10 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-11 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-12 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-13 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-14 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-15 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-OILIC-16 | Licencas/Index | 🧪 aguarda veredito da lane |
| UC-TL-01 | Logs/Timeline | 📝 sem_teste |
| UC-TL-02 | Logs/Timeline | 🧪 aguarda veredito da lane |
| UC-TL-05 | Logs/Timeline | 🧪 aguarda veredito da lane |
| UC-TL-06 | Logs/Timeline | 🧪 aguarda veredito da lane |
| UC-TL-07 | Logs/Timeline | 🧪 aguarda veredito da lane |
| UC-TL-08 | Logs/Timeline | 🧪 aguarda veredito da lane |
| UC-TL-09 | Logs/Timeline | 🧪 aguarda veredito da lane |
| UC-TL-10 | Logs/Timeline | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
