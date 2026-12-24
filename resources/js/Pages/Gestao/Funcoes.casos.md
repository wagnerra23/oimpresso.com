---
casos: Gestao/Funcoes
irmaos: Funcoes.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-24"
---

# Casos de Uso & Aceite — Gestao/Funcoes

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Prova: `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (MySQL real, dados fictícios) e a abertura da tela em
> `tests/gestao-telas.test.tsx`.

---

## UC-COMI-01 · Desligada, a tela não existe; ligada, lista cada venda e o total é a soma das linhas
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-12 · A planilha ou o BI lê só o que o acesso permite, e para quando é cortado, vence ou a função é desligada
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-14 · O limite do primeiro aprovador é salvo por quem configura a empresa
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## Trilha do tempo
- 2026-12-24 · nasceu com a tela, a partir da lista de casos de gestão por porte.
