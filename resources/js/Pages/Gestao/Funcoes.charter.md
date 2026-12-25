---
page: /gestao/funcoes
component: resources/js/Pages/Gestao/Funcoes.tsx
owner: wagner
status: draft
parent_module: Gestao
related_us: [US-ESS-016]
related_prototype: n/a (lista de liga e desliga, como FuncoesDaGraficaCard; segue o DS)
alcance:
  rota: /gestao/funcoes
  rota_nome: gestao.funcoes
  permission: business_settings.access
  menu_hook: app/Http/Middleware/AdminSidebarMenu.php (item Gestão)
  pacote: n/a (sempre no ar)
tier: B
charter_version: 1
---

# Page Charter — Gestao/Funcoes (DRAFT)

> Contrato de teste: [`Funcoes.casos.md`](Funcoes.casos.md). Regra de valor e de acesso fica no serviço
> (`app/Services/Gestao/`); a tela só mostra.

## Mission

Quem configura a empresa liga e desliga cada função da gestão. Todas nascem desligadas.

## Goals — Features (faz)

- Mostra cada função com o que muda ao ligar
- Liga e desliga uma por vez; função desligada responde 404
- Cria acesso só de leitura para planilha e BI, com validade, e corta na hora
- Guarda até quanto o primeiro aprovador resolve
- PT-BR em todo rótulo e mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não liga nada sozinha, nem em outra empresa
- ❌ Não mostra a chave de um acesso duas vezes
- ❌ Não deixa sair salário, ponto nem ficha de pessoa

## Automation Anti-hooks

- ❌ Nenhum agente pode tirar o `business_id` de uma consulta de `app/Services/Gestao/` (ADR 0093).
- ❌ Nenhum agente pode ligar esta função em empresa cliente: quem liga é quem configura a empresa.

## UX Targets

- Cabe em 1280px sem rolagem horizontal da página; tabela larga rola dentro do bloco.
