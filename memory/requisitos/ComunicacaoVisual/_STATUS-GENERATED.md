---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — ComunicacaoVisual · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 23 |
| CU no SDD | 10 |
| Telas (.tsx) | 7 |
| Telas com `casos.md` | 7 |
| UC declarados | 190 |
| UC com teste que os cita | 190 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

_Nenhuma lacuna: toda tela tem caso **com UC**, todo CU é citado, e toda US **entregue** tem contrato._

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-COMVIS-006 | `desconhecido` | Tabela tributária CNAE 1813-0/01 (CFOP/CSOSN/NCM padrão) — **P0** |
| US-COMVIS-009 | `desconhecido` | NFe automática a partir de boleto pago — **P0** (já entregue no núcleo) |
| US-COMVIS-010 | `desconhecido` | Provador de orçamento online (formulário web público) — **P2** |
| US-COMVIS-011 | `desconhecido` | Comissão por OS (vendedor + instalador) — **P1** |
| US-COMVIS-012 | `desconhecido` | DAM básico — cliente envia arquivo print-ready — **P2** |
| US-COMVIS-013 | `desconhecido` | Bulk update preço material via Jana — **P2** |
| US-COMVIS-014 | `desconhecido` | Dashboard "Larissa pergunta no chat às 22h" — **P2** |
| US-COMVIS-015 | `desconhecido` | Cadastro de máquina com tinta/CMYK consumption tracking — **P2** |
| US-COMVIS-016 | `desconhecido` | CT-e/MDF-e pra entrega — **P3** |
| US-COMVIS-017 | `desconhecido` | Importação massiva de clientes/produtos do legacy OfficeImpresso — **P0** |
| US-COMVIS-018 | `desconhecido` | Loja whitelabel pra catálogo público — **P3** |
| US-COMVIS-019 | `desconhecido` | Item do orçamento guarda o custo do material no dia (UC-FLX-33) — **P1** |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-CV-01 | Index | 🧪 aguarda veredito da lane |
| UC-CV-02 | Index | 🧪 aguarda veredito da lane |
| UC-CV-03 | Index | 🧪 aguarda veredito da lane |
| UC-CV-04 | Index | 🧪 aguarda veredito da lane |
| UC-CV-05 | Index | 🧪 aguarda veredito da lane |
| UC-CV-06 | Index | 🧪 aguarda veredito da lane |
| UC-CV-07 | Index | 🧪 aguarda veredito da lane |
| UC-CV-08 | Index | 🧪 aguarda veredito da lane |
| UC-CV-09 | Index | 🧪 aguarda veredito da lane |
| UC-CV-10 | Index | 🧪 aguarda veredito da lane |
| UC-CV-11 | Index | 🧪 aguarda veredito da lane |
| UC-CV-12 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVACE-01 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACE-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVACE-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVACE-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVACEP-01 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-02 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-03 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-04 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-05 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-06 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-07 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-08 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVAG-01 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-02 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-03 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-04 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-05 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAPT-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVAPT-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVAPT-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVAPT-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVAPT-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVCAT-01 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVCAT-02 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVCAT-03 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVCAT-04 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVCEL-01 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-02 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-03 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-04 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-05 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-06 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-07 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-08 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-09 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-10 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCLI-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVCLI-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVCLI-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVEMP-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVEMP-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVEMP-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVEMP-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVFATP-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVFATP-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVFATP-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVGER-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVHIG-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVHIG-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVHIG-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-10 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-11 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-12 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-13 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-14 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-15 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-16 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-17 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-18 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-19 | Index | 🧪 aguarda veredito da lane |
| UC-CVMAT-01 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-02 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-03 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-04 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-05 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-06 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMENU-01 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVMENU-02 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVMRG-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVNUM-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-10 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-11 | Index | 🧪 aguarda veredito da lane |
| UC-CVOSF-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-10 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSL-01 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-02 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-03 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-04 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-05 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-06 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-07 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVPAC-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPAC-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPAC-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVPDF-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPDF-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPOS-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPOS-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPOS-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVPOS-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVPOS-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRC-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRC-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRC-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRC-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRZ-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRZ-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRZ-03 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVPRZ-04 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVPRZ-05 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVSAL-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVTIPO-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVTIPO-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVTIPO-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVTIPO-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVTIPO-05 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-01 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-03 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-21 | Agenda | 🧪 aguarda veredito da lane |
| UC-JUNICA-32 | Ordem | 🧪 aguarda veredito da lane |
| UC-JUNICA-34 | Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-36 | Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-37 | Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-38 | Ordem | 🧪 aguarda veredito da lane |
| UC-MOTOR-300 | Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-308 | Index | 🧪 aguarda veredito da lane |
| UC-NFSEM-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-PCV-25 | Agenda | 🧪 aguarda veredito da lane |
| UC-SHELL-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-V443 | Materiais | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
