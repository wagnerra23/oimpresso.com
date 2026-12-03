---
id: resources-js-pages-site-cadastrovivafibro-charter
page: /cadastro/vivafibro
component: resources/js/Pages/Site/CadastroVivaFibro.tsx
related_prototype: "n/a — mesma pele da entrada VivaFibro (LoginVivaFibro, prévia aprovada em 2026-12-02); tela nova do PR C1"
owner: wagner
status: draft
last_validated: "2026-12-02"
parent_module: Associacoes
related_adrs: [464, 476, 473]
tier: B
charter_version: 1
---

# Page Charter — /cadastro/vivafibro (DRAFT · a associação cria a conta sozinha)

> Nasce no PR C1 (aba "Comercialização" do plano). Casos: [`CadastroVivaFibro.casos.md`](CadastroVivaFibro.casos.md).

## Mission

A associação cria a própria conta na VivaFibro, com teste grátis (prazo em config/vivafibro.php) e sem cartão, sem passar pelo administrador.

## Goals — Features (faz)

- Dados da associação (nome, CNPJ, cidade, UF) e de quem administra (nome, e-mail, usuário, senha)
- Escolha do plano e do ciclo para depois do teste; preços e faixas vêm do servidor (`config/vivafibro.php`)
- Aceite obrigatório de termos de uso, política de privacidade e contrato de operador de dados, com link para cada um e para o RIPD
- Ao concluir, volta para a entrada VivaFibro com o aviso de que o teste começou

## Non-Goals — Features (NÃO faz)

- Não pede cartão nem dado de pagamento (o pagamento é Pix ou boleto depois do teste)
- Não mostra preço escrito no código da tela: só o que a config manda
- Não mostra a marca oimpresso

## UX Targets

- PT-BR; mesma pele e acessibilidade da entrada VivaFibro (contraste AA; alvo de toque de 44 px ou mais)
- Erro de campo ao lado do campo; cadastro repetido explica o que fazer

## Refs

- `Modules/Associacoes/Http/Controllers/CadastroVivaFibroController.php`
- `Modules/Associacoes/Services/CadastroVivaFibro.php`
- `public/uniafibro/cadastro-vivafibro.css` (sobre `login-vivafibro.css`)
