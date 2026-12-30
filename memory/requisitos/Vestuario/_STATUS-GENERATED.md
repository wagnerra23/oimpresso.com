---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Vestuario · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 23 |
| CU no SDD | 8 |
| Telas (.tsx) | 2 |
| Telas com `casos.md` | 6 |
| UC declarados | 629 |
| UC com teste que os cita | 629 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-VEST-001` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Cadastro de produto com variações tamanho + cor `live` |
| `US-VEST-002` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Venda balcão (PDV) com leitor de código de barras `live` |
| `US-VEST-003` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Emissão de NFC-e modelo 65 a partir do POS `live (parcial —  |
| `US-VEST-004` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Histórico de vendas com filtros (cliente, período, vendedor) |
| `US-VEST-005` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Estoque por localização (matriz tamanho × cor × loja) `live` |
| `US-VEST-006` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Compra (purchase) com fornecedor + recebimento `live` |
| `US-VEST-007` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Conta a receber (boleto Asaas) e a pagar `live` |
| `US-VEST-008` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Múltiplos schemes de invoice convivendo (`2026/NNNN` + `17NN |
| `US-VEST-009` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Sidebar/topnav adaptado por monitor 1280px `live` |
| `US-VEST-033` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Casos da loja de roupa pequena, média e grande `p1` |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-VEST-022 | `todo` | Comissão de vendedor (% sobre venda + meta) `p1` |
| US-VEST-023 | `todo` | Liquidação por categoria/marca/estação (desconto em massa) `p1` |
| US-VEST-024 | `todo` | Programa fidelidade (R$ [redacted Tier 0] = 1 ponto) com resgate em desconto `p1 |
| US-VEST-025 | `todo` | Vale-presente / cartão presente (gift card) `p2` |
| US-VEST-026 | `todo` | Crediário próprio (layaway / parcelado loja) `p2` |
| US-VEST-027 | `todo` | Provador / fila / pré-venda (separação reserva 24h) `p3` |
| US-VEST-028 | `todo` | Vendas externas (sacoleira / venda direta) `p3` |
| US-VEST-029 | `todo` | Atributo "estação" (verão/inverno/meia-estação/atemporal) `p1` |
| US-VEST-030 | `todo` | Ecommerce (loja virtual / WhatsApp catálogo) `p3` |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-EST-50 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-PURCRE-16 | curva-de-compra (blade) | 🧪 aguarda veredito da lane |
| UC-VCUR-01 | curva-de-compra (blade) | 🧪 aguarda veredito da lane |
| UC-VCUR-02 | curva-de-compra (blade) | 🧪 aguarda veredito da lane |
| UC-VCUR-03 | curva-de-compra (blade) | 🧪 aguarda veredito da lane |
| UC-VCUR-04 | curva-de-compra (blade) | 🧪 aguarda veredito da lane |
| UC-VET-01 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-02 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-03 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-04 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-05 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-06 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-07 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-08 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-09 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-10 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-20 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-21 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-22 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-23 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-24 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-25 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VET-26 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-00 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-01 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-02 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-03 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-04 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-05 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-06 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-07 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-08 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-09 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-10 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-100 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-101 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-102 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-103 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-104 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-105 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-106 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-107 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-108 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-109 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-11 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-110 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-111 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-112 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-113 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-114 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-115 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-116 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-117 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-118 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-119 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-12 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-120 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-121 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-122 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-123 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-124 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-125 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-126 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-127 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-128 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-129 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-13 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-130 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-131 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-132 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-133 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-134 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-135 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-136 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-137 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-138 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-139 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-14 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-140 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-141 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-142 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-143 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-144 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-145 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-146 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-147 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-148 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-149 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-15 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-150 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-151 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-152 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-153 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-154 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-155 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-156 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-157 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-158 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-16 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-160 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-161 | Remarcacao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-162 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-163 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-164 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-165 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-166 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-167 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-168 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-169 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-17 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-170 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-171 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-175 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-176 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-177 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-178 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-18 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-19 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-20 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-200 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-201 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-202 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-203 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-204 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-205 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-206 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-207 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-208 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-209 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-21 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-210 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-211 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-212 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-213 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-214 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-215 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-216 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-217 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-218 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-219 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-22 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-220 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-221 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-222 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-223 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-224 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-225 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-226 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-227 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-228 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-229 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-23 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-230 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-231 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-232 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-233 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-234 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-235 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-236 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-237 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-238 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-239 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-24 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-240 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-241 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-242 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-243 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-244 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-25 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-26 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-27 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-28 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-29 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-30 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-300 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-301 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-302 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-303 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-304 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-305 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-306 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-31 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-310 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-311 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-312 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-313 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-314 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-315 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-316 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-317 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-318 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-32 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-320 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-321 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-322 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-325 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-326 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-327 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-328 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-329 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-33 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-330 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-331 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-332 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-333 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-335 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-336 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-337 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-338 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-34 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-340 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-341 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-35 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-350 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-351 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-352 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-353 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-354 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-355 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-356 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-357 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-358 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-359 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-36 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-360 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-361 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-362 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-363 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-364 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-365 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-366 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-367 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-368 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-369 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-37 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-370 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-371 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-372 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-373 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-374 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-375 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-376 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-377 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-378 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-379 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-38 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-380 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-381 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-382 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-40 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-400 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-401 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-402 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-403 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-405 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-406 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-407 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-408 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-409 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-41 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-410 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-411 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-412 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-413 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-415 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-416 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-417 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-418 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-419 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-42 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-420 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-421 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-422 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-425 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-426 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-427 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-428 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-43 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-430 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-431 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-432 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-435 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-436 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-437 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-438 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-439 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-44 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-440 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-441 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-442 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-443 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-445 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-446 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-447 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-45 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-450 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-451 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-452 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-453 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-454 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-455 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-456 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-457 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-458 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-459 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-46 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-460 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-461 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-462 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-463 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-464 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-465 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-466 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-467 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-468 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-469 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-47 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-470 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-471 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-472 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-473 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-474 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-475 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-476 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-477 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-478 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-479 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-48 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-480 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-481 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-482 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-49 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-50 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-500 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-501 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-502 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-503 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-504 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-505 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-51 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-510 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-511 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-512 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-513 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-514 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-52 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-520 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-521 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-522 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-523 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-524 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-525 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-526 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-53 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-530 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-531 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-532 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-533 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-534 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-535 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-536 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-537 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-538 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-539 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-54 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-540 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-541 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-542 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-543 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-544 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-545 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-546 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-547 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-548 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-549 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-55 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-550 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-56 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-560 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-561 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-562 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-563 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-564 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-565 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-566 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-567 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-568 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-569 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-57 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-570 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-571 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-572 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-573 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-574 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-575 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-576 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-577 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-578 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-579 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-580 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-581 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-590 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-591 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-592 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-593 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-594 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-595 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-596 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-597 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-598 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-599 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-60 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-600 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-601 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-602 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-603 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-604 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-605 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-606 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-607 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-608 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-609 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-61 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-610 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-611 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-612 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-613 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-614 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-615 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-616 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-617 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-62 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-620 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-621 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-622 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-623 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-624 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-625 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-626 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-627 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-628 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-629 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-63 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-630 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-631 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-632 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-633 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-634 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-635 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-636 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-637 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-638 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-639 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-64 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-640 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-641 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-642 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-643 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-644 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-645 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-65 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-650 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-651 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-652 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-653 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-654 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-655 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-656 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-657 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-658 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-659 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-66 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-660 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-661 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-662 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-663 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-664 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-665 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-666 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-667 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-67 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-670 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-671 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-672 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-673 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-674 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-675 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-676 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-677 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-678 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-679 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-68 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-680 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-681 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-682 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-683 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-684 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-685 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-686 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-687 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-688 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-689 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-69 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-690 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-691 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-692 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-693 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-694 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-695 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-696 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-697 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-698 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-699 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-70 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-700 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-701 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-702 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-703 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-704 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-705 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-706 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-71 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-710 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-711 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-712 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-713 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-714 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-715 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-716 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-717 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-718 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-719 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-72 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-720 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-721 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-722 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-723 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-724 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-725 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-73 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-730 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-731 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-732 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-733 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-734 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-735 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-736 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-737 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-738 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-739 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-74 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-740 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-741 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-742 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-743 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-744 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-750 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-751 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-752 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-753 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-754 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-755 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-756 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-757 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-758 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-759 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-760 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-761 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-762 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-770 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-771 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-772 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-773 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-774 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-775 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-776 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-777 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-778 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-779 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-780 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-781 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-782 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-783 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-784 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-785 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-786 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-787 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-788 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-789 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-790 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-791 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-792 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-793 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-794 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-795 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-796 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-797 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-798 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-799 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-800 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-801 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-802 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-803 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-804 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-805 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-806 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-807 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-808 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-809 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-810 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-811 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-812 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-813 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-814 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-820 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VLOJ-821 | regras-da-loja (blade) | 🧪 aguarda veredito da lane |
| UC-VPAC-01 | acesso-pacote (blade) | 🧪 aguarda veredito da lane |
| UC-VREM-01 | remarcacao (blade) | 🧪 aguarda veredito da lane |
| UC-VREM-02 | remarcacao (blade) | 🧪 aguarda veredito da lane |
| UC-VREM-03 | remarcacao (blade) | 🧪 aguarda veredito da lane |
| UC-VREM-04 | remarcacao (blade) | 🧪 aguarda veredito da lane |
| UC-VREM-05 | Remarcacao/Index | 🧪 aguarda veredito da lane |
| UC-VREM-06 | Remarcacao/Index | 🧪 aguarda veredito da lane |
| UC-VREM-07 | Remarcacao/Index | 🧪 aguarda veredito da lane |
| UC-VREM-08 | Remarcacao/Index | 🧪 aguarda veredito da lane |
| UC-VREM-09 | Remarcacao/Index | 🧪 aguarda veredito da lane |
| UC-VREM-10 | Remarcacao/Index | 🧪 aguarda veredito da lane |
| UC-VREM-11 | Remarcacao/Index | 🧪 aguarda veredito da lane |
| UC-VREM-12 | Remarcacao/Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
