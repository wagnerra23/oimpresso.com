---
id: modules-connector-resources-js-pages-api-documentacao-charter
page: /connector/documentacao
component: Modules/Connector/Resources/js/Pages/Api/Documentacao.tsx
related_prototype: prototipo-ui/cowork/Wagner/connector-api.jsx
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Connector
related_us: [US-CONN-013]
related_adrs: [93, 104]
tier: B
charter_version: 1
---

# Page Charter — /connector/documentacao (DRAFT)

> Casos: [`Documentacao.casos.md`](./Documentacao.casos.md).

## Mission

Quem vai ligar outro sistema ao oimpresso entende sozinho como entrar, o que cada chamada faz e o que ela responde.

## Goals

- Como entrar, com exemplo que se copia; limites, repetição segura, páginas, números, datas e erros.
- Cada chamada com explicação e campos em português, e exemplo de resposta quando há.
- A lista vem das rotas do sistema: chamada nova sem explicação derruba o teste.
- Arquivo OpenAPI para o Postman, com o mesmo conteúdo.

## Non-Goals

- ❌ Mostrar credencial, token ou dado da empresa.
- ❌ Executar chamada pela tela.
- ❌ Descrever a conversa com o programa instalado no cliente.
