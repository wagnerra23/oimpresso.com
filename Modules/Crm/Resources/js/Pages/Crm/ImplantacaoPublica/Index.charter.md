---
id: modules-crm-pages-crm-implantacaopublica-index-charter
page: /implantacao/{token}
component: Modules/Crm/Resources/js/Pages/Crm/ImplantacaoPublica/Index.tsx
related_prototype: n/a (herda PT-03 Detalhe; página pública fora do casco, como ComunicacaoVisual/AceitePublico)
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Crm
related_adrs: [93, 441]
related_us: [US-CRM-110]
alcance:
  rota: /implantacao/{token}
  rota_nome: crm.implantacao.publica.mostrar
tier: B
charter_version: 1
---

# Page Charter — /implantacao/{token} (DRAFT · implantação para o cliente)

> **Status:** draft. Nasce da lista de casos de venda e implantação da empresa de software (2026-12-24).
> Casos: [`Index.casos.md`](Index.casos.md) · SPEC: US-CRM-110. Vai a `live` com a imagem da tela aprovada por [W].

## Mission

Mostrar ao cliente em que pé está e o que depende dele, sem ligar para perguntar.

## Goals — Features (faz)

- Andamento, prazo e as tarefas por fase.
- As que são dele vêm em cima, com um botão; marcar pede o nome.
- No fim, ele confirma o encerramento.

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar horas, valores, riscos, satisfação ou anotação da equipe.
- ❌ Deixar marcar tarefa que é da equipe.

## UX Targets

- Cabe em 1280px sem rolar a página para o lado; no celular, uma coluna só.
- Todo campo tem rótulo; botão desativado diz o que falta; erro do servidor aparece no campo ou em aviso.
- Função desligada na empresa: a rota responde 404 e o item some do menu.

## Refs

- Padrão de Tela: página pública fora do casco; segue ComunicacaoVisual/AceitePublico. Peças: `Crm/_components/CrmBlocos.tsx` e `Crm/_components/vendas.tsx`.
- Constituição UI v2: UI-0013.
