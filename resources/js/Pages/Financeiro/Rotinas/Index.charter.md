---
page: /financeiro/rotinas
component: resources/js/Pages/Financeiro/Rotinas/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Financeiro
parent_capterra: memory/requisitos/Financeiro/CAPTERRA-INVENTARIO.md
related_adrs: [93, 94, 104]
related_us: [US-FIN-100, US-FIN-101]
related_prototype: n/a (reusa os componentes das telas do Financeiro)
tier: B
charter_version: 1
---

# Page Charter — /financeiro/rotinas

## Mission (1 frase)

Fazer o trabalho do financeiro que não é de todo dia (renegociar, reajustar, fechar o mês, pagar em lote, conferir) numa tela só, vendo o resultado antes de gravar.

---

## Goals — Features (faz)

- Lista só as rotinas ligadas na empresa e permitidas à pessoa, em dois grupos: **Fazer** e **Consultar**
- Abre a rotina pelo endereço (`?r=nome`), com os campos que o servidor mandou
- **Ver a prévia** mostra o quadro, o resumo e os avisos do servidor; **Confirmar e gravar** só aparece depois dela
- Mudou um campo, a prévia some
- A consulta mostra o resultado e não oferece gravar
- **Baixar planilha** com o que está na tela
- As últimas dez vezes da rotina, com quem fez e quando
- Na cobrança no cartão, **Páginas de pagamento** abre a página do Asaas de cada conta; enviar ao cliente é da pessoa

---

## Non-Goals — Features (NÃO faz)

- ❌ **NÃO calcula valor no navegador** — soma, divisão e percentual vêm do servidor
- ❌ **NÃO grava sem prévia** — a gravação refaz a prévia e para se os números mudaram
- ❌ **NÃO liga função** — quem liga é `financeiro:recursos`; desligada, a rotina responde 404
- ❌ **NÃO envia mensagem a cliente nem documento ao cartório**

---

## UX targets (mensuráveis)

- Achar a rotina em ≤ 10s: nome e uma frase em cada cartão
- Teclado: o foco vai para a prévia quando ela chega; erro é lido como alerta
- Em 1280px, quadro largo rola dentro do cartão, não a página

---

## Anti-hooks (sinais de drift)

- ⚠️ Rotina com tela própria "só um caso especial": o campo que falta entra em `CampoDaRotina`
- ⚠️ Conta feita no `.tsx`
- ⚠️ Rotina que grava sem passar por `RotinasDoFinanceiro::fazer`

---

## Test plan

`RotinasDoFinanceiroContratoTest`, `RotinasDaEmpresaGrandeContratoTest` (Pest, MySQL) e `tests/js/financeiro-rotinas.test.tsx` (Vitest).

## Refs

- [SPEC do Financeiro](../../../../../memory/requisitos/Financeiro/SPEC.md) — US-FIN-100 e US-FIN-101
- [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant Tier 0
