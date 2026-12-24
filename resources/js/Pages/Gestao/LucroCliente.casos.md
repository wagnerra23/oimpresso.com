---
casos: Gestao/LucroCliente
irmaos: LucroCliente.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-24"
---

# Casos de Uso & Aceite — Gestao/LucroCliente

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Prova: `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (MySQL real, dados fictícios) e a abertura da tela em
> `tests/gestao-telas.test.tsx`.

---

## UC-LCLI-01 · A receita do cliente desconta devolução e desconto, e a tela só abre com a permissão
- **Teste:** `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-02 · Horas e custo direto saem do lucro, e o cliente no prejuízo aparece marcado
- **Teste:** `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-03 · Mensalidade entra na receita uma vez, fora a cancelada
- **Teste:** `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-04 · Mostra quanto da receita vem dos maiores e quais clientes fazem 80% do lucro
- **Teste:** `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-05 · Um cliente mês a mês mostra o reajuste do contrato, e contrato novo não é reajuste
- **Teste:** `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-06 · Lucro por vendedor soma as vendas de cada um
- **Teste:** `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-07 · Cliente e custo da empresa vizinha não entram
- **Teste:** `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-08 · A planilha traz os mesmos números da tela
- **Teste:** `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-09 · As horas anotadas no atendimento também entram no custo do cliente
- **Teste:** `tests/Feature/GestaoPessoas/LucroPorClienteTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-10 · Quem vê o lucro e não vê a folha não recebe o custo da hora, na tela, na planilha nem na conversa
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-11 · Lucro por cliente mostra só as vendas das lojas que a pessoa pode ver
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-LCLI-13 · Lista no lugar da data é recusada com aviso, e não com erro do sistema
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## Trilha do tempo
- 2026-12-24 · nasceu com a tela, a partir da lista de casos de gestão por porte.
