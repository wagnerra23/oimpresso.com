---
id: modules-connector-resources-js-pages-api-avisos-charter
page: /connector/avisos
component: Modules/Connector/Resources/js/Pages/Api/Avisos.tsx
related_prototype: prototipo-ui/cowork/Wagner/connector-webhooks.jsx
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Connector
related_us: [US-CONN-021]
related_adrs: [93, 104]
tier: B
charter_version: 1
---

# Page Charter — /connector/avisos (DRAFT)

> Casos: [`Avisos.casos.md`](./Avisos.casos.md). Reusa a aba Webhooks de [`Index.charter.md`](./Index.charter.md), sem cópia.

## Mission

O administrador da empresa cadastra o programa dela que precisa saber na hora o que aconteceu aqui: venda, mensalidade ou auditoria.

## Goals

- Só os destinos e os avisos da empresa ativa.
- Cadastrar, ver o segredo uma vez, desativar e ver os 20 últimos avisos com o resultado.
- Abre só com a regra `avisos_proprios`, que a plataforma libera por empresa. Nasce desligada.

## Non-Goals

- ❌ Mostrar ou mudar credencial da API: isso é do painel da plataforma.
- ❌ Mandar nome, telefone ou documento de cliente no aviso.
- ❌ Editar destino ou trocar o segredo: desativa e cadastra outro.
