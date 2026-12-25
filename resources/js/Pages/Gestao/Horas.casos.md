---
casos: Gestao/Horas
irmaos: Horas.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Gestao/Horas

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Prova: `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (MySQL real, dados fictícios) e a abertura da tela em
> `tests/gestao-telas.test.tsx`.

---

## UC-LCLI-12 · Cada um lança e apaga as próprias horas, o responsável vê as da equipe e o RH as de todos
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## Trilha do tempo
- 2026-12-24 · nasceu com a tela, a partir da lista de casos de gestão por porte.
