---
casos: Gestao/Folha
irmaos: Folha.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Gestao/Folha

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Prova: `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (MySQL real, dados fictícios) e a abertura da tela em
> `tests/gestao-telas.test.tsx`.

---

## UC-FOLC-01 · Junta horas, extra, falta, férias, licença, comissão e verbas de cada pessoa
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-02 · Verba sem data repete todo mês; com data entra só no mês dela
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-03 · Adiantamento aprovado sai como desconto do mês
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-04 · A planilha abre no Excel com os números da tela, e baixar fica anotado
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-05 · Arquivo por rubrica usa o código do contador e lista o que ficou sem código
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-06 · Mês fechado fica como foi enviado, diz quem fechou e aponta quem mudou depois
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-07 · Custo da pessoa soma encargos informados e provisão, e o setor mostra o peso na receita
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-08 · Simular contratação e reajuste mostra o efeito sem gravar nada
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-09 · Faltas e licenças somam por setor, com o custo dos dias
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-10 · Quem saiu aparece no mês da saída e some no seguinte
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-11 · A folha final vira uma conta a pagar só, baixa quando é paga e some se a folha é apagada
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-12 · O resumo traz o saldo do banco de horas de cada pessoa
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-FOLC-13 · A provisão de férias e décimo terceiro entra no resultado só de quem trabalhou no mês, com a função ligada
- **Teste:** `tests/Feature/GestaoPessoas/FolhaDoContadorTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-10 · Pagar a folha toda de uma vez fecha o grupo, soma o total e não mistura a conta de cada um
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-13 · O resumo soma horas, faltas e saldo do banco por setor
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## Trilha do tempo
- 2026-12-24 · nasceu com a tela, a partir da lista de casos de gestão por porte.
