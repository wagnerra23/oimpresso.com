---
id: resources-js-pages-loja-listadavez-index-casos
casos: Lista da vez · /loja/lista-da-vez
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: a fila mexe com o ganho de cada vendedora; a ordem que a tela mostra tem de ser a que o servidor guarda.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Lista da vez

> A ordem, a conversão e a separação entre empresas ficam em UC-VLOJ-231 a 234 (`tests/Feature/Domain/Loja/ListaDaVezTest.php`). Aqui, o que é da tela.

## UC-VEZ-01 · De quem é a vez
- **Persona:** vendedora no balcão
- **Aceite:** Dado a fila do dia · Quando olha · Então só a primeira tem "Atender"; as outras, "A cliente pediu"; se o servidor recusa, o motivo aparece e a fila é lida de novo
- **Teste:** `tests/js/loja-lista-da-vez.test.tsx`
- **Regressão que defende:** fila velha na tela de um segundo aparelho
- **Status: ⬜** (contrato nasce neste PR)

## UC-VEZ-02 · Terminar com a venda
- **Persona:** vendedora
- **Aceite:** Dado o atendimento aberto · Quando termina · Então a última venda dela é a primeira da lista, e sem escolher nada o botão fica parado
- **Teste:** `tests/js/loja-lista-da-vez.test.tsx`
- **Regressão que defende:** atendimento ligado à venda da colega por engano
- **Status: ⬜** (contrato nasce neste PR)

## UC-VEZ-03 · Terminar sem venda
- **Persona:** vendedora
- **Aceite:** Dado que não vendeu · Quando marca "Não tinha o tamanho" · Então pode dizer a peça e o tamanho; nos outros motivos esses campos não aparecem
- **Teste:** `tests/js/loja-lista-da-vez.test.tsx`
- **Regressão que defende:** formulário comprido que ninguém preenche
- **Status: ⬜** (contrato nasce neste PR)

## UC-VEZ-04 · O resultado é de quem administra
- **Persona:** gerente
- **Aceite:** Dado o período com atendimentos · Quando a gerente abre · Então vê conversão, vendedoras, motivos e o que faltou; a vendedora não vê nada disso
- **Teste:** `tests/js/loja-lista-da-vez.test.tsx`
- **Regressão que defende:** resultado da colega exposto no balcão
- **Status: ⬜** (contrato nasce neste PR)

- 2026-12-25 · [W+C] defeitos do percurso da loja de roupa, casos UC-VLOJ em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`. **UC-VLOJ-722**: ao terminar, só as vendas desta loja lançadas depois que o atendimento começou; venda sem número é legível.
