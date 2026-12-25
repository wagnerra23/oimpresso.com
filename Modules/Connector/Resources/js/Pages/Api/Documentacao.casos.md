---
id: modules-connector-resources-js-pages-api-documentacao-casos
casos: Documentação da API · /connector/documentacao
irmaos: Documentacao.charter.md (lei) · Documentacao.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: sem ela, cada integração começa com um pedido de ajuda e termina em tentativa e erro.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Documentação da API

> Testes: [`DocumentacaoDaApiContratoTest.php`](../../../../../Tests/Feature/DocumentacaoDaApiContratoTest.php) e `tests/js/connector-documentacao.test.tsx`.

## UC-CONN-51 · A documentação cobre todas as chamadas · `must`

**Dado** a API como está no ar **Quando** o administrador da empresa abre a documentação **Então** vê toda chamada de integração
com explicação e campos em português, procura por palavra e abre os detalhes. Chamada ou campo novo sem explicação derruba o teste.

Status: 🧪

## UC-CONN-52 · O arquivo para o Postman · `should`

**Dado** a mesma documentação **Quando** a pessoa baixa o arquivo **Então** recebe um OpenAPI 3 com as mesmas chamadas, campos e
respostas, sem credencial nem dado da empresa.

Status: 🧪

## UC-CONN-53 · Só o administrador abre · `must` `[T0]`

**Dado** uma pessoa da equipe que não é administradora **Quando** abre a tela ou baixa o arquivo **Então** recebe 403.

Status: 🧪
