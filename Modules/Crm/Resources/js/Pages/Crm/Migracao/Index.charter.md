---
id: modules-crm-pages-crm-migracao-index-charter
page: /crm/migracao
component: Modules/Crm/Resources/js/Pages/Crm/Migracao/Index.tsx
related_prototype: n/a (herda PT-01 Lista)
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Crm
related_adrs: [93, 441]
related_us: [US-CRM-112]
alcance:
  rota: /crm/migracao
  rota_nome: crm.migracao.index
  permission: crm.implantacao.editar + acesso às licenças, na empresa operadora
  menu_hook: Modules/Crm/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: crm_module
tier: B
charter_version: 1
---

# Page Charter — /crm/migracao (DRAFT · fila de migração)

> **Status:** draft. Nasce da lista de casos de venda e implantação da empresa de software (2026-12-24).
> Casos: [`Index.casos.md`](Index.casos.md) · SPEC: US-CRM-112. Vai a `live` com a imagem da tela aprovada por [W].

## Mission

Levar quem usa o programa instalado para o sistema online em ondas, sem perder nem repetir lançamento.

## Goals — Features (faz)

- Fila com onda, prioridade, máquinas e último uso; limite de viradas por semana.
- Passo a passo que não pula: preparar, simular com totais iguais, marcar, virar, confirmar depois de 30 dias.
- Conferência do que ficou do lado errado ou entrou nos dois.
- Voltar atrás exige o programa antigo liberado e para as próximas viradas até alguém liberar.
- Na simulação, o lado novo vem contado do sistema; até o fim do prazo de rodar os dois juntos, venda do antigo é aceita.

## Non-Goals — Features (NÃO faz)

- ❌ Copiar dados: isso é da ferramenta de importação.
- ❌ Avisar o cliente.
- ❌ Funcionar em empresa que não opera o sistema.

## UX Targets

- Cabe em 1280px sem rolar a página para o lado; no celular, uma coluna só.
- Todo campo tem rótulo; botão desativado diz o que falta; erro do servidor aparece no campo ou em aviso.
- Função desligada na empresa: a rota responde 404 e o item some do menu.

## Refs

- Padrão de Tela: PT-01 Lista. Peças: `Crm/_components/CrmBlocos.tsx` e `Crm/_components/vendas.tsx`.
- Constituição UI v2: UI-0013.
