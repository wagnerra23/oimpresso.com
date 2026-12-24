---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — RecurringBilling · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 39 |
| CU no SDD | 18 |
| Telas (.tsx) | 6 |
| Telas com `casos.md` | 6 |
| UC declarados | 95 |
| UC com teste que os cita | 95 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `CU-RB-09` sem UC | caso de uso que o exercite — Emitir NFe automaticamente ao receber o pagamento |
| `CU-RB-13` sem UC | caso de uso que o exercite — Ler saldo e extrato do Inter PJ |
| `CU-RB-15` sem UC | caso de uso que o exercite — Ativar gateway em assinaturas de cobrança dormente |
| `CU-RB-16` sem UC | caso de uso que o exercite — Cobrar por Pix Automático (US-RB-020/021) |
| `CU-RB-17` sem UC | caso de uso que o exercite — Salvar o cartão pago na página do gateway (US-RB-011) |
| `CU-RB-18` sem UC | caso de uso que o exercite — Marcar a fatura paga a partir da cobrança do PaymentGateway (US-RB-057 |
| `US-RB-041` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Test de retry idempotente do ProcessAsaasWebhookJob |
| `US-RB-043` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — [Epic] Models Subscription/Plan/Invoice/ChargeAttempt + migr |
| `US-RB-045` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Inter PJ — saldo via Banking API v2 (Fase 1 OF direto) |
| `US-RB-046` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Inter PJ — extrato sync diário + tela /financeiro/extrato (F |
| `US-RB-047` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Inter PJ — PIX cob imediata + webhook receiver (Fase 3) |
| `US-RB-048` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — RUNBOOK operacional antes do Inter PJ Banking API ir pra pro |
| `US-RB-051` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Inter PJ — webhook PIX receiver (CYCLE-06 G1 wiring Martinho |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-RB-001 | `desconhecido` | Cadastrar plano de assinatura |
| US-RB-002 | `desconhecido` | Criar contrato (subscription) |
| US-RB-003 | `desconhecido` | Gerar faturas em ciclo (job) |
| US-RB-004 | `desconhecido` | Cobrar fatura (charge attempt) |
| US-RB-005 | `desconhecido` | Cancelar contrato |
| US-RB-006 | `desconhecido` | Proração em upgrade/downgrade mid-cycle |
| US-RB-010 | `desconhecido` | Cadastrar credencial de gateway |
| US-RB-011 | `desconhecido` | Salvar cartão tokenizado de cliente |
| US-RB-012 | `desconhecido` | Receber webhook de gateway |
| US-RB-013 | `desconhecido` | Smart retry em soft decline |
| US-RB-020 | `desconhecido` | Solicitar autorização Pix Automático |
| US-RB-021 | `desconhecido` | Cobrar via Pix Automático autorizado |
| US-RB-030 | `desconhecido` | Configurar régua de inadimplência |
| US-RB-031 | `desconhecido` | Disparar régua quando cobrança falha |
| US-RB-040 | `desconhecido` | Cobertura Pest dos 3 drivers de boleto (Inter/C6/Asaas) |
| US-RB-042 | `desconhecido` | Completar cancelar() C6/Asaas + UI Cancelar título + audit log |
| US-RB-044 | `desconhecido` | Listener InvoicePaid em NfeBrasil — emissão automática NFe55 + DANFE + e-mail |
| US-RB-049 | `desconhecido` | Permissions UI: plans.manage, contracts.manage, webhooks.view (US-RB-001..005) |
| US-RB-050 | `desconhecido` | Inter PJ — PIX cobrança imediata (CYCLE-06 G1 wiring Martinho) |
| US-RB-052 | `todo` | Ativar gateway nas 109 assinaturas com gateway=NULL (cobranças dormentes) |
| US-RB-055 | `todo` | Aplicar recalibração de pricing (setup · trial · anual) — 3 ajustes |
| US-RB-056 | `todo` | Unificar as 3 implementações de "próximo vencimento" (NoOverflow/EN vs Overflow/ |
| US-RB-057 | `desconhecido` | Cobrança paga pelo PaymentGateway marca a fatura da assinatura como paga e dispa |
| US-RB-058 | `desconhecido` | Fatura recorrente da empresa cliente vira título a receber no Financeiro |
| US-RB-066 | `desconhecido` | Mensalidade recebida fora do banco (dinheiro, Pix direto) marca a fatura paga |
| US-RB-059 | `desconhecido` | Preferência de canal de envio da cobrança no cliente |
| US-RB-060 | `desconhecido` | Enviar a cobrança ao emitir a fatura |
| US-RB-061 | `desconhecido` | Fallback de canal e histórico de envio da fatura |
| US-RB-062 | `desconhecido` | Reenviar 2ª via ao cliente pelo drawer da fatura |
| US-RB-063 | `desconhecido` | Mandar a cobrança em aberto pela conversa do WhatsApp |
| US-RB-064 | `desconhecido` | Trocar a forma de pagamento da assinatura (boleto ↔ Pix) |
| US-RB-065 | `desconhecido` | Lembrete antes e no dia do vencimento |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-ASSOC-05 | Index | 🧪 aguarda veredito da lane |
| UC-CRREG-24 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-83 | Index | 🧪 aguarda veredito da lane |
| UC-RBCC-01 | Index | 🧪 aguarda veredito da lane |
| UC-RBCC-02 | Index | 🧪 aguarda veredito da lane |
| UC-RBCC-03 | Index | 🧪 aguarda veredito da lane |
| UC-RBCC-04 | Index | 🧪 aguarda veredito da lane |
| UC-RBCC-05 | Index | 🧪 aguarda veredito da lane |
| UC-RBCC-06 | Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-01 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-02 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-03 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-04 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-05 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-06 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-07 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-08 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-09 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-10 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-11 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBCFG-12 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-01 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-02 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-03 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-04 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-05 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-06 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-07 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-08 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-09 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-10 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-11 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-12 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-13 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-14 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-15 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-16 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-17 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-18 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-19 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-20 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-21 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-22 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-23 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-24 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-25 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-26 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-27 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-28 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-29 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-30 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBPA-01 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-02 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-03 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-04 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-05 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-06 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-07 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-08 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-09 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-10 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-11 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-12 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-13 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-14 | Index | 🧪 aguarda veredito da lane |
| UC-RBPA-15 | Configuracoes/Index | 🧪 aguarda veredito da lane |
| UC-RBPLN-01 | Planos/Index | 🧪 aguarda veredito da lane |
| UC-RBPLN-02 | Planos/Index | 🧪 aguarda veredito da lane |
| UC-RBPLN-03 | Planos/Index | 🧪 aguarda veredito da lane |
| UC-RBPNC-01 | Planos/Create | 🧪 aguarda veredito da lane |
| UC-RBPNC-02 | Planos/Create | 🧪 aguarda veredito da lane |
| UC-RBPNC-03 | Planos/Create | 🧪 aguarda veredito da lane |
| UC-RBPNE-01 | Planos/Edit | 🧪 aguarda veredito da lane |
| UC-RBPNE-02 | Planos/Edit | 🧪 aguarda veredito da lane |
| UC-RBPNE-03 | Planos/Edit | 🧪 aguarda veredito da lane |
| UC-RBSUB-01 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-02 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-03 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-04 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-05 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-06 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-07 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-08 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-09 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-10 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-11 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-12 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-13 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-14 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-15 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-16 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-17 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-18 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-19 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-20 | Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
