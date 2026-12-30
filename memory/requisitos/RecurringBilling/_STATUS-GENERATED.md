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
| US no SPEC | 50 |
| CU no SDD | 18 |
| Telas (.tsx) | 8 |
| Telas com `casos.md` | 8 |
| UC declarados | 233 |
| UC com teste que os cita | 233 |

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
| US-RB-070 | `desconhecido` | Cancelar o contrato e mudar o preço do plano sem surpresa para quem já é cliente |
| US-RB-071 | `desconhecido` | Pagou, desbloqueou: a licença bloqueada por atraso volta com o pagamento |
| US-RB-075 | `desconhecido` | A licença do sistema: teste com os módulos e renovação pelo pagamento |
| US-RB-076 | `desconhecido` | Aviso automático de contrato e fatura para outro sistema |
| US-RB-078 | `desconhecido` | As seis regras da mensalidade, para o que nascer daqui em diante |
| US-RB-079 | `desconhecido` | O que a avaliação independente reprovou na mensalidade |
| US-RB-086 | `desconhecido` | O mesmo cliente não é cobrado pelo contrato e pelo fim do teste |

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
| UC-RBCTR-01 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-02 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-03 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-04 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-05 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-06 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-07 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-08 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-09 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-10 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-11 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-12 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-13 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-14 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-15 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-16 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-17 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-18 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-19 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-20 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-21 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-22 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-23 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-24 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-25 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-26 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-27 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-28 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-29 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-30 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-31 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-32 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-33 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-34 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-35 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-36 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-37 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-38 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-39 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-40 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-41 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-42 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-43 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-44 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-45 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-46 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-47 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-48 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-49 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-50 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-51 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-52 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-53 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-54 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-55 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-57 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-58 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-59 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-60 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-61 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-62 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-63 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-64 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-65 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-66 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-67 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-68 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-69 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-70 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-71 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-72 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-73 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-74 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-75 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-76 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-77 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-78 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-79 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-80 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-81 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-82 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-83 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-84 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-85 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-86 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-87 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-88 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-89 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-90 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-91 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-92 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-93 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBCTR-94 | Contratos/Index | 🧪 aguarda veredito da lane |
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
| UC-RBFAT-31 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-32 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-33 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-34 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-35 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-36 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-37 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-38 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-39 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-40 | Faturas/Index | 🧪 aguarda veredito da lane |
| UC-RBFAT-41 | Faturas/Index | 🧪 aguarda veredito da lane |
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
| UC-RBPA-16 | Index | 🧪 aguarda veredito da lane |
| UC-RBPLN-01 | Planos/Index | 🧪 aguarda veredito da lane |
| UC-RBPLN-02 | Planos/Index | 🧪 aguarda veredito da lane |
| UC-RBPLN-03 | Planos/Index | 🧪 aguarda veredito da lane |
| UC-RBPLN-04 | Planos/Index | 🧪 aguarda veredito da lane |
| UC-RBPNC-01 | Planos/Create | 🧪 aguarda veredito da lane |
| UC-RBPNC-02 | Planos/Create | 🧪 aguarda veredito da lane |
| UC-RBPNC-03 | Planos/Create | 🧪 aguarda veredito da lane |
| UC-RBPNE-01 | Planos/Edit | 🧪 aguarda veredito da lane |
| UC-RBPNE-02 | Planos/Edit | 🧪 aguarda veredito da lane |
| UC-RBPNE-03 | Planos/Edit | 🧪 aguarda veredito da lane |
| UC-RBPNE-04 | Planos/Edit | 🧪 aguarda veredito da lane |
| UC-RBPNE-05 | Planos/Edit | 🧪 aguarda veredito da lane |
| UC-RBPOR-01 | Portal/Index | 🧪 aguarda veredito da lane |
| UC-RBPOR-02 | Portal/Index | 🧪 aguarda veredito da lane |
| UC-RBPOR-03 | Portal/Index | 🧪 aguarda veredito da lane |
| UC-RBPOR-04 | Portal/Index | 🧪 aguarda veredito da lane |
| UC-RBPOR-05 | Portal/Index | 🧪 aguarda veredito da lane |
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
| UC-RBSUB-21 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-22 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-23 | Contratos/Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-24 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-25 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-26 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-27 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-28 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-29 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-30 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-31 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-32 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-33 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-34 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-35 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-36 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-37 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-38 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-39 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-40 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-41 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-42 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-43 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-44 | Index | 🧪 aguarda veredito da lane |
| UC-RBSUB-45 | Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
