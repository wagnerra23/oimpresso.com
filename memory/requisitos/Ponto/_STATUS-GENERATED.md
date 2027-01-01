---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Ponto · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 26 |
| CU no SDD | 21 |
| Telas (.tsx) | 25 |
| Telas com `casos.md` | 25 |
| UC declarados | 198 |
| UC com teste que os cita | 198 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `CU-PONTO-15` sem UC | caso de uso que o exercite — Registrar a marcação no REP-P com NSR e hash, sem coletar imagem |
| `CU-PONTO-16` sem UC | caso de uso que o exercite — Apurar o dia aplicando as regras da CLT com o parâmetro da empresa |
| `CU-PONTO-17` sem UC | caso de uso que o exercite — Fechar a competência sem reabrir e sem tocar a marcação |
| `CU-PONTO-18` sem UC | caso de uso que o exercite — Mostrar as violações CLT da competência citando a lei e os números |
| `CU-PONTO-19` sem UC | caso de uso que o exercite — Registrar a ciência do espelho de mês fechado, uma vez e sem alteração |
| `CU-PONTO-20` sem UC | caso de uso que o exercite — Gerar AFD, AEJ e a exportação da folha só com o dado legal presente |
| `CU-PONTO-21` sem UC | caso de uso que o exercite — Avisar férias vencidas antes do pagamento em dobro |
| `US-PONTO-005` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Apuracao automatica de jornada (Art. 66 + 71 CLT) |
| `US-PONTO-023` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — A conta do dia certa: falta, noite, folga, tolerância, 12x36 |
| `US-PONTO-024` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Ponto batido sem internet sobe depois e vai para o gestor |
| `US-PONTO-025` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Regra de ponto por loja |
| `US-PONTO-026` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Conta nova do dia, prazo do banco de horas e aprovação por o |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-PONTO-006 | `backlog` | Geracao AFD legacy pra fiscalizacao MTE (REP-A INMETRO) |
| US-PONTO-010 | `backlog` | Comprovante PDF QR Code (Anexo I §5.5 Portaria 671) |
| US-PONTO-014 | `todo` | Lane required de Ponto vira arvore-menos-quarentena |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-01 | Escalas/Form | 🧪 aguarda veredito da lane |
| UC-02 | BancoHoras/Index | 🧪 aguarda veredito da lane |
| UC-APUR-29 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-30 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-31 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-32 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-33 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-34 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-35 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-36 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-37 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-38 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-APUR-39 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-BHIDX-01 | BancoHoras/Index | 🧪 aguarda veredito da lane |
| UC-BHIDX-02 | BancoHoras/Index | 🧪 aguarda veredito da lane |
| UC-BHIDX-03 | BancoHoras/Index | 🧪 aguarda veredito da lane |
| UC-BHIDX-04 | BancoHoras/Index | 🧪 aguarda veredito da lane |
| UC-BHIDX-05 | BancoHoras/Index | 🧪 aguarda veredito da lane |
| UC-BHSHOW-01 | BancoHoras/Show | 🧪 aguarda veredito da lane |
| UC-BHSHOW-02 | BancoHoras/Show | 🧪 aguarda veredito da lane |
| UC-BHSHOW-03 | BancoHoras/Show | 🧪 aguarda veredito da lane |
| UC-BHSHOW-04 | BancoHoras/Show | 🧪 aguarda veredito da lane |
| UC-BHSHOW-05 | BancoHoras/Show | 🧪 aguarda veredito da lane |
| UC-BHSHOW-06 | BancoHoras/Show | 🧪 aguarda veredito da lane |
| UC-CFGIDX-01 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CFGIDX-02 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CFGIDX-03 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CFGIDX-04 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CFGIDX-05 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CFGIDX-06 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CFGIDX-07 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-CFGREP-01 | Configuracoes/Reps | 🧪 aguarda veredito da lane |
| UC-CFGREP-02 | Configuracoes/Reps | 🧪 aguarda veredito da lane |
| UC-CFGREP-03 | Configuracoes/Reps | 🧪 aguarda veredito da lane |
| UC-CFGREP-04 | Configuracoes/Reps | 🧪 aguarda veredito da lane |
| UC-CFGREP-05 | Configuracoes/Reps | 🧪 aguarda veredito da lane |
| UC-COLEDT-01 | Colaboradores/Edit | 🧪 aguarda veredito da lane |
| UC-COLEDT-02 | Colaboradores/Edit | 🧪 aguarda veredito da lane |
| UC-COLEDT-03 | Colaboradores/Edit | 🧪 aguarda veredito da lane |
| UC-COLEDT-04 | Colaboradores/Edit | 🧪 aguarda veredito da lane |
| UC-COLIDX-01 | Colaboradores/Index | 🧪 aguarda veredito da lane |
| UC-COLIDX-02 | Colaboradores/Index | 🧪 aguarda veredito da lane |
| UC-COLIDX-03 | Colaboradores/Index | 🧪 aguarda veredito da lane |
| UC-COLIDX-04 | Colaboradores/Index | 🧪 aguarda veredito da lane |
| UC-COLIDX-05 | Colaboradores/Index | 🧪 aguarda veredito da lane |
| UC-COLIDX-06 | Colaboradores/Index | 🧪 aguarda veredito da lane |
| UC-CONF-01 | Conformidade | 🧪 aguarda veredito da lane |
| UC-CONF-02 | Conformidade | 🧪 aguarda veredito da lane |
| UC-CONF-03 | Conformidade | 🧪 aguarda veredito da lane |
| UC-CONF-04 | Conformidade | 🧪 aguarda veredito da lane |
| UC-CONF-05 | Conformidade | 🧪 aguarda veredito da lane |
| UC-CONF-06 | Conformidade | 🧪 aguarda veredito da lane |
| UC-CONF-07 | Conformidade | 🧪 aguarda veredito da lane |
| UC-CONF-08 | Conformidade | 🧪 aguarda veredito da lane |
| UC-CONF-09 | Conformidade | 🧪 aguarda veredito da lane |
| UC-CONF-10 | Conformidade | 🧪 aguarda veredito da lane |
| UC-ESCF-01 | Escalas/Form | 🧪 aguarda veredito da lane |
| UC-ESCF-02 | Escalas/Form | 🧪 aguarda veredito da lane |
| UC-ESCF-03 | Escalas/Form | 🧪 aguarda veredito da lane |
| UC-ESCF-04 | Escalas/Form | 🧪 aguarda veredito da lane |
| UC-ESCF-05 | Escalas/Form | 🧪 aguarda veredito da lane |
| UC-ESCF-06 | Escalas/Form | 🧪 aguarda veredito da lane |
| UC-ESCIDX-01 | Escalas/Index | 🧪 aguarda veredito da lane |
| UC-ESCIDX-02 | Escalas/Index | 🧪 aguarda veredito da lane |
| UC-ESCIDX-03 | Escalas/Index | 🧪 aguarda veredito da lane |
| UC-ESCIDX-04 | Escalas/Index | 🧪 aguarda veredito da lane |
| UC-ESCIDX-05 | Escalas/Index | 🧪 aguarda veredito da lane |
| UC-ESCIDX-06 | Escalas/Index | 🧪 aguarda veredito da lane |
| UC-ESCIDX-07 | Escalas/Index | 🧪 aguarda veredito da lane |
| UC-ESPIDX-01 | Espelho/Index | 🧪 aguarda veredito da lane |
| UC-ESPIDX-02 | Espelho/Index | 🧪 aguarda veredito da lane |
| UC-ESPIDX-03 | Espelho/Index | 🧪 aguarda veredito da lane |
| UC-ESPIDX-04 | Espelho/Index | 🧪 aguarda veredito da lane |
| UC-ESPIDX-05 | Espelho/Index | 🧪 aguarda veredito da lane |
| UC-ESPIDX-06 | Espelho/Index | 🧪 aguarda veredito da lane |
| UC-ESPSH-01 | Espelho/Show | 🧪 aguarda veredito da lane |
| UC-ESPSH-02 | Espelho/Show | 🧪 aguarda veredito da lane |
| UC-ESPSH-03 | Espelho/Show | 🧪 aguarda veredito da lane |
| UC-ESPSH-04 | Espelho/Show | 🧪 aguarda veredito da lane |
| UC-ESPSH-05 | Espelho/Show | 🧪 aguarda veredito da lane |
| UC-ESPSH-06 | Espelho/Show | 🧪 aguarda veredito da lane |
| UC-EXCL-01 | Publico/Exclusao | 🧪 aguarda veredito da lane |
| UC-EXCL-02 | Publico/Exclusao | 🧪 aguarda veredito da lane |
| UC-EXCL-03 | Publico/Exclusao | 🧪 aguarda veredito da lane |
| UC-EXCL-04 | Publico/Exclusao | 🧪 aguarda veredito da lane |
| UC-IMPCRE-01 | Importacoes/Create | 🧪 aguarda veredito da lane |
| UC-IMPCRE-02 | Importacoes/Create | 🧪 aguarda veredito da lane |
| UC-IMPCRE-03 | Importacoes/Create | 🧪 aguarda veredito da lane |
| UC-IMPCRE-04 | Importacoes/Create | 🧪 aguarda veredito da lane |
| UC-IMPCRE-05 | Importacoes/Create | 🧪 aguarda veredito da lane |
| UC-IMPIDX-01 | Importacoes/Index | 🧪 aguarda veredito da lane |
| UC-IMPIDX-02 | Importacoes/Index | 🧪 aguarda veredito da lane |
| UC-IMPIDX-03 | Importacoes/Index | 🧪 aguarda veredito da lane |
| UC-IMPIDX-04 | Importacoes/Index | 🧪 aguarda veredito da lane |
| UC-IMPSH-01 | Importacoes/Show | 🧪 aguarda veredito da lane |
| UC-IMPSH-02 | Importacoes/Show | 🧪 aguarda veredito da lane |
| UC-IMPSH-03 | Importacoes/Show | 🧪 aguarda veredito da lane |
| UC-IMPSH-04 | Importacoes/Show | 🧪 aguarda veredito da lane |
| UC-IMPSH-05 | Importacoes/Show | 🧪 aguarda veredito da lane |
| UC-IMPSH-06 | Importacoes/Show | 🧪 aguarda veredito da lane |
| UC-IMPSH-07 | Importacoes/Show | 🧪 aguarda veredito da lane |
| UC-INTCRE-01 | Intercorrencias/Create | 🧪 aguarda veredito da lane |
| UC-INTCRE-02 | Intercorrencias/Create | 🧪 aguarda veredito da lane |
| UC-INTCRE-03 | Intercorrencias/Create | 🧪 aguarda veredito da lane |
| UC-INTCRE-04 | Intercorrencias/Create | 🧪 aguarda veredito da lane |
| UC-INTCRE-05 | Intercorrencias/Create | 🧪 aguarda veredito da lane |
| UC-INTCRE-06 | Intercorrencias/Create | 🧪 aguarda veredito da lane |
| UC-INTEDT-01 | Intercorrencias/Edit | 🧪 aguarda veredito da lane |
| UC-INTEDT-02 | Intercorrencias/Edit | 🧪 aguarda veredito da lane |
| UC-INTEDT-03 | Intercorrencias/Edit | 🧪 aguarda veredito da lane |
| UC-INTEDT-04 | Intercorrencias/Edit | 🧪 aguarda veredito da lane |
| UC-INTIDX-01 | Intercorrencias/Index | 🧪 aguarda veredito da lane |
| UC-INTIDX-02 | Intercorrencias/Index | 🧪 aguarda veredito da lane |
| UC-INTIDX-03 | Intercorrencias/Index | 🧪 aguarda veredito da lane |
| UC-INTIDX-04 | Intercorrencias/Index | 🧪 aguarda veredito da lane |
| UC-INTIDX-05 | Intercorrencias/Index | 🧪 aguarda veredito da lane |
| UC-INTSH-01 | Intercorrencias/Show | 🧪 aguarda veredito da lane |
| UC-INTSH-02 | Intercorrencias/Show | 🧪 aguarda veredito da lane |
| UC-INTSH-03 | Intercorrencias/Show | 🧪 aguarda veredito da lane |
| UC-PAINEL-01 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-PAINEL-02 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-PAINEL-03 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-PAINEL-04 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-PAINEL-05 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-PAINEL-06 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-PAINEL-07 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-PAINEL-08 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-PAINEL-09 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-01 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-02 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-03 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-04 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-05 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-06 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-07 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-08 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-09 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PAPR-10 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-PCPNL-01 | Espelho/Index | 🧪 aguarda veredito da lane |
| UC-PRIV-01 | Publico/Privacidade | 🧪 aguarda veredito da lane |
| UC-PRIV-02 | Publico/Privacidade | 🧪 aguarda veredito da lane |
| UC-PRIV-03 | Publico/Privacidade | 🧪 aguarda veredito da lane |
| UC-PRIV-04 | Publico/Privacidade | 🧪 aguarda veredito da lane |
| UC-PTF-01 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-PTF-02 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-PTF-03 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-PTF-04 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-PTF-05 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-PTF-06 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-PTF-07 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-PTF-08 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-PTF-09 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-01 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-02 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-03 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-04 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-05 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-06 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-07 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-08 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-09 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-10 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-11 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-12 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-13 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-14 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-15 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-16 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-17 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-RELIDX-18 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-REPP-00 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-01 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-02 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-03 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-04 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-05 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-06 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-07 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-08 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-09 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-10 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-11 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-12 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-13 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-14 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-15 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-16 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-17 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-18 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-19 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-20 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-21 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-22 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-23 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-24 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-25 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-26 | Mobile/Index | 🧪 aguarda veredito da lane |
| UC-REPP-27 | Mobile/Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
