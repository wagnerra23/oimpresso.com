---
id: resources-js-pages-loja-entradaxml-index-casos
casos: Entrada pelo XML da nota · /loja/entrada-xml
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: A nota do fornecedor vira compra sem ninguém digitar item por item, e sem entrar duas vezes.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Entrada pelo XML da nota

> Valor, estoque e separação entre empresas ficam em `tests/Feature/Domain/Loja/EntradaXmlTest.php`, UC-VLOJ-300 a 306. Aqui, o que é da tela.

## UC-ENTXML-01 · A linha só fica pronta quando a soma bate
- **Persona:** compradora
- **Aceite:** Dado uma linha de 12 peças · Quando distribui 11 ou 13 · Então lê quantas faltam ou passaram, e a linha não fica pronta
- **Teste:** `tests/js/loja-entrada-xml.test.tsx`
- **Regressão que defende:** compra com mais ou menos peças que a nota
- **Status: ⬜** (contrato nasce neste PR)

## UC-ENTXML-02 · Conferir e gerar
- **Persona:** compradora
- **Aceite:** Dado uma peça casada pelo código e outra nova · Quando preenche a grade e gera · Então tudo vai num pedido só, e o botão só abre com todas as linhas prontas
- **Teste:** `tests/js/loja-entrada-xml.test.tsx`
- **Regressão que defende:** meia nota lançada
- **Status: ⬜** (contrato nasce neste PR)

## UC-ENTXML-03 · Nota que não pode entrar
- **Persona:** compradora
- **Aceite:** Dado uma nota que não fecha a conta, ou usuário que não cadastra peça · Quando abre · Então lê o motivo e o botão fica parado
- **Teste:** `tests/js/loja-entrada-xml.test.tsx`
- **Regressão que defende:** erro só depois de preencher tudo
- **Status: ⬜** (contrato nasce neste PR)

## UC-ENTXML-04 · Nota já lançada por outro caminho
- **Persona:** compradora
- **Aceite:** Dado uma nota que já virou compra pela foto ou digitada · Quando gera pelo XML · Então a tela diz em qual compra ela está, nada é gravado, e só segue se a pessoa confirmar que é outra nota
- **Teste:** `tests/js/loja-entrada-xml.test.tsx`
- **Regressão que defende:** a mesma mercadoria entrar duas vezes
- **Status: ⬜** (contrato nasce neste PR)
