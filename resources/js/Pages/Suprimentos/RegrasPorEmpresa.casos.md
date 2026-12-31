---
casos: Regras de compra e estoque por empresa · /suprimentos/regras
irmaos: RegrasPorEmpresa.charter.md (lei) · RegrasPorEmpresa.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: ligar uma regra muda o trabalho de uma empresa inteira; quem liga precisa saber antes quem perde algo.
owner: wagner
last_run: "2026-12-29"
last_run_ci: "trio nasce neste PR; veredito pendente da lane PHP / Pest (Estoque · MySQL)"
---

# Casos de Uso & Aceite: Regras por empresa

> **Fonte:** [US-ESTOQUE-015](../../../../memory/requisitos/Estoque/SPEC.md). **Status:** ✅ passa · 🧪 com teste, sem veredito da lane · ⬜ não verificado · ❌ quebrou.

## UC-SUPRI-57 · Só quem cuida da plataforma liga, e só na empresa escolhida `[must]`
- **Aceite:** Dado o dono da empresa · Quando abre a tela ou manda ligar · Então é recusado. Dado quem cuida da plataforma · Quando liga ou desliga · Então muda só naquela empresa, vale na hora e fica registrado quem mudou, quando e o que era antes.
- **Teste:** `tests/Feature/Estoque/RegrasPorEmpresaTest.php` + `tests/js/suprimentos-regras.test.tsx`
- **Status: 🧪**

## UC-SUPRI-58 · Ninguém deixa de ver o custo de surpresa `[must]`
- **Aceite:** Dado alguém que lançou compra, pedido, devolução, estoque inicial, transferência, ajuste ou cotação nos últimos 90 dias sem a permissão de ver preço de compra · Então a regra que esconde o custo não liga, nem pelo comando, e diz quem é · Quando a pessoa recebe a permissão · Então a regra liga.
- **Teste:** `tests/Feature/Estoque/RegrasPorEmpresaTest.php`
- **Status: 🧪**

## UC-SUPRI-59 · A regra que guarda um número pede o número
- **Aceite:** Dado o mês fechado, a conferência ou a recontagem · Quando ligo sem preencher, ou com data que não existe · Então é recusado. O câmbio avisa quando a empresa não compra em outra moeda.
- **Teste:** `tests/Feature/Estoque/RegrasPorEmpresaTest.php` + `tests/js/suprimentos-regras.test.tsx`
- **Status: 🧪**

## UC-SUPRI-60 · Segurar a mercadoria até conferir pede a conferência ligada `[should]`
- **Aceite:** Dado a conferência no recebimento desligada · Quando ligo a trava da mercadoria · Então é recusado e a tela diz o que ligar antes. Com a trava ligada, a conferência não se desliga.
- **Teste:** `tests/Feature/Estoque/RegrasPorEmpresaTest.php`
- **Status: 🧪**

## UC-SUPRI-262 · Ligar em todas as empresas só o que é tela ou aviso `[must]`
- **Aceite:** Dado as empresas ativas · Quando a plataforma manda ligar as telas em todas · Então a simulação mostra o antes e o depois sem gravar, cada empresa ativa ganha as telas, o que ela já usava fica igual e rodar de novo não muda nada. Regra que recusa, prende ou muda custo não é aceita nesse modo.
- **Teste:** `tests/Feature/Estoque/RegrasPorEmpresaTest.php`
- **Status: 🧪**
