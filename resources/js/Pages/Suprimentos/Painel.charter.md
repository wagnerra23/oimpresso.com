---
id: resources-js-pages-suprimentos-painel-charter
page: /suprimentos/{grupo}/{assunto}
component: resources/js/Pages/Suprimentos/Painel.tsx
related_prototype: n/a (herda PT-01 Lista; sem desenho próprio no protótipo)
related_us: [US-ESTOQUE-012, US-ESTOQUE-080]
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Estoque
related_adrs: [93, 104]
tier: B
charter_version: 1
---

# Page Charter: /suprimentos/{grupo}/{assunto} (DRAFT)

## Mission
Um lugar só, com a mesma cara, para os controles que a empresa média e a grande precisam em compras, depósito, planejamento, custo e fabricação.

## Goals (faz)
- Mostrar a lista do assunto, com busca, planilha e a ação de cada linha.
- Abrir o formulário numa janela, com os campos que o servidor manda.
- Mostrar no menu só o que a empresa ligou e a pessoa pode ver.
- No celular, trocar a tabela por blocos.

## Non-Goals (não faz)
- Não calcula nada: toda conta vem do servidor.
- Não liga nem desliga controle: isso é da tela `/suprimentos/regras`, por empresa.
- Não manda mensagem a fornecedor nem a cliente.

## Permissões e chave
Cada assunto diz a permissão de ver e a de mudar (`Assunto`), nas filiais do usuário. Custo só para quem tem `view_purchase_price`. Todos nascem desligados, em `RegrasDeSuprimentos`.

Fechar o mês (`custos/fechamento`, US-ESTOQUE-080): `estoque.fechar_mes` fecha e `estoque.reabrir_mes` reabre; uma não dá a outra, e nenhuma entra sozinha nos papéis.
