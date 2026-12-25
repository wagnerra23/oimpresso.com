---
casos: Gestao/Comissao
irmaos: Comissao.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Gestao/Comissao

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Prova: `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (MySQL real, dados fictícios) e a abertura da tela em
> `tests/gestao-telas.test.tsx`.

---

## UC-COMI-01 · Desligada, a tela não existe; ligada, lista cada venda e o total é a soma das linhas
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-02 · Quem vende vê só a própria comissão, na tela e na planilha, e não fecha o mês
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-03 · Fechar grava o valor, gera uma conta a pagar por pessoa e repetir não duplica
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-04 · Depois de fechado o mês não muda; a devolução desconta no mês seguinte com o percentual pago
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-14 · Venda dividida e recebida no Financeiro dá a cada um a sua parte
- **Teste:** `Modules/Financeiro/Tests/Feature/ComissaoSobreORecebidoContratoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-15 · Devolução e aumento depois de fechar chegam também ao responsável e ao parceiro, uma vez
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-16 · Venda lançada depois de fechar ganha a faixa que o mês alcança com ela, e só no primeiro mês aberto
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-17 · Mensalidade devolvida depois de fechar desconta, e a baixada depois paga
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-18 · Por dinheiro recebido, o pagamento lançado tarde com data do mês fechado também paga
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-05 · Venda lançada com data de mês fechado entra no mês aberto, uma vez
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-06 · Regra do produto e da categoria vencem o percentual da pessoa, em porcentagem ou valor por unidade
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-07 · Quem passa da faixa ganha o percentual maior sobre o mês
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-08 · Na mesma venda ganham quem vendeu, o responsável do setor e o parceiro que indicou
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-09 · Contestação vai para outra pessoa, a resposta tem motivo e o ajuste entra na conta
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-10 · Por dinheiro recebido, a mensalidade paga gera comissão no mês em que entrou
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-11 · A empresa vizinha não aparece, nem na regra nem no ajuste
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-12 · Com a venda dividida, a soma das partes fecha no centavo com a venda inteira
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-13 · Mensalidade paga dá comissão a quem tem regra para o cliente, no mês em que ele pagou
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-COMI-19 · A divisão da loja vale na comissão do mês e no relatório, e vence a da oficina na mesma venda
- **Teste:** `tests/Feature/GestaoPessoas/ComissaoDoMesTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-07 · Venda cancelada deixa de dar comissão
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## Trilha do tempo
- 2026-12-24 · nasceu com a tela, a partir da lista de casos de gestão por porte.
