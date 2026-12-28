---
id: resources-js-pages-sellreturn-presente-casos
casos: Troca de presente · /vendas/troca-de-presente
irmaos: Presente.charter.md (lei) · Presente.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: é aqui que a loja pode estragar o presente contando o preço; o que a tela mostra não pode mudar num ajuste visual.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Troca de presente

> O valor do vale, o estoque e a separação entre empresas ficam em UC-VLOJ-215 a 219 (`tests/Feature/Domain/Loja/TrocaDePresenteTest.php`). Aqui, o que é da tela.

## UC-TROCP-01 · Ler o cupom, escolher a peça e dar o vale
- **Persona:** vendedora na troca
- **Aceite:** Dado um cupom válido · Quando lê, escolhe a peça até o que pode voltar e diz quem trouxe · Então só aí o vale é dado, no nome dessa pessoa
- **Teste:** `tests/js/sellreturn-presente.test.tsx`
- **Regressão que defende:** vale dado antes de saber para quem
- **Status: ⬜** (contrato nasce neste PR)

## UC-TROCP-02 · Código errado
- **Persona:** vendedora na troca
- **Aceite:** Dado um código que não existe · Quando busca · Então lê o motivo e os outros passos não abrem
- **Teste:** `tests/js/sellreturn-presente.test.tsx`
- **Regressão que defende:** tela vazia sem explicação
- **Status: ⬜** (contrato nasce neste PR)

## UC-TROCP-03 · Imprimir o cupom de presente
- **Persona:** vendedora no caixa
- **Aceite:** Dado a chave ligada · Quando abre o menu Imprimir da venda · Então há "Cupom de presente"; desligada, o menu é o de antes
- **Teste:** `tests/js/sellreturn-presente.test.tsx`
- **Regressão que defende:** item de menu que leva a uma tela que não existe
- **Status: ⬜** (contrato nasce neste PR)
