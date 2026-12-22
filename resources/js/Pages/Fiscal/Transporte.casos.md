---
casos: Fiscal/Transporte — MDF-e e CT-e em rascunho (atrás de flag)
irmaos: Transporte.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-21"
related_us: [US-FISCAL-029]
---

# Casos de Uso & Aceite — Fiscal/Transporte

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Regra das notas e dos rascunhos: `Modules/NfeBrasil/Tests/Feature/TransporteRascunhoTest.php` (UC-FTX-01..04).
> Tela: `Modules/Fiscal/Tests/Feature/TransporteControllerTest.php` (UC-FTX-10..15). MySQL, tenant 98, vizinho 99.

---

## UC-FTX-01 · Só entram as NF-e que pedem MDF-e
- **Persona:** quem expede a entrega da gráfica (US-COMVIS-016).
- **Aceite:** Dado NF-e da empresa · Quando lista as candidatas · Então só aparecem modelo 55 autorizadas nos
  últimos 30 dias, com destino fora do município de saída e sem MDF-e aberto; a NF-e de outra empresa nunca aparece.
- **Status: 🧪**

## UC-FTX-02 · MDF-e nasce em rascunho e prende as notas
- **Aceite:** Dado uma nota candidata · Quando grava o MDF-e · Então ele fica em rascunho, sem número, e a nota sai
  da lista de candidatas; cancelado, ela volta.
- **Status: 🧪**

## UC-FTX-03 · Nota alheia ou já presa não entra
- **Aceite:** Dado nota de outra empresa, ou já em MDF-e aberto, ou nenhuma nota · Quando grava · Então erro e nada é gravado.
- **Status: 🧪**

## UC-FTX-04 · CT-e só com contatos da empresa
- **Aceite:** Dado remetente e destinatário da empresa · Quando grava o CT-e · Então fica em rascunho, sem número;
  com contato de outra empresa, erro.
- **Status: 🧪**

## UC-FTX-10 · Flag desligada esconde a tela
- **Aceite:** Dado a flag `useV2FiscalTransporte` desligada para a empresa · Quando abre `/fiscal/transporte` ou grava · Então 404.
- **Regressão que defende:** documento de transporte aparecendo antes de a empresa ser ligada.
- **Status: 🧪**

## UC-FTX-11 · Sem permissão não entra nem grava
- **Aceite:** Sem `fiscal.access` · 403 na tela. Com `fiscal.access` e sem `fiscal.nfe.acoes` · 403 ao gravar e nada gravado.
- **Status: 🧪**

## UC-FTX-12 · A tela lista só a empresa da sessão
- **Aceite:** Dado nota na empresa 98 e na 99 · Quando a 98 abre a tela (mesmo com `business_id=99` na query) · Então
  as listas vêm adiadas e só com a 98.
- **Status: 🧪**

## UC-FTX-13 · Gravar o MDF-e pela tela
- **Aceite:** Dado nota candidata · Quando envia o formulário (com `business_id` de outra empresa no corpo) · Então o
  rascunho é gravado na empresa da sessão com a nota.
- **Status: 🧪**

## UC-FTX-14 · Formulário do MDF-e recusa o que não serve
- **Aceite:** nota de outra empresa, placa fora do padrão ou peso com vírgula · erro no campo e nada gravado.
- **Status: 🧪**

## UC-FTX-15 · Gravar o CT-e pela tela
- **Aceite:** contatos da empresa · rascunho com o valor digitado (`1500.00`); destinatário de outra empresa · erro.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Chego na tela pela barra do Fiscal, só com a flag ligada (PR da aba).
- **[BACKLOG]** Transmitir em homologação, encerrar, cancelar e incluir condutor (fatia de emissão, ADR 0444 §4).

## Trilha do tempo
- 2026-12-21 · [C] fatia 1: lista e rascunho, protótipo `fiscal-transporte.jsx` já no git.
