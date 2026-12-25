---
id: modules-crm-pages-crm-vendasajustes-index-charter
page: /crm/vendas/ajustes
component: Modules/Crm/Resources/js/Pages/Crm/VendasAjustes/Index.tsx
related_prototype: n/a (herda PT-02 Form; configuração por assunto, mesma lista de liga e desliga de FuncoesDaGraficaCard)
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Crm
related_adrs: [93, 441]
related_us: [US-CRM-099, US-CRM-101, US-CRM-102, US-CRM-103, US-CRM-106, US-CRM-108, US-CRM-109, US-CRM-111]
alcance:
  rota: /crm/vendas/ajustes
  rota_nome: crm.vendas.ajustes.index
  permission: crm.vendas.gerir
  menu_hook: Modules/Crm/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: crm_module
tier: B
charter_version: 1
---

# Page Charter — /crm/vendas/ajustes (DRAFT · ajustes de venda)

> **Status:** draft. Nasce da lista de casos de venda e implantação da empresa de software (2026-12-24).
> Casos: [`Index.casos.md`](Index.casos.md) · SPEC: US-CRM-099, US-CRM-101, US-CRM-102, US-CRM-103, US-CRM-106, US-CRM-108, US-CRM-109, US-CRM-111. Vai a `live` com a imagem da tela aprovada por [W].

## Mission

Ligar só o que a empresa vai usar e deixar cada função do jeito dela.

## Goals — Features (faz)

- Todas as funções numa lista, com o que muda ao ligar. Nascem desligadas e valem para a empresa toda.
- O assunto de uma função desligada não aparece ao lado.
- Funis e etapas, quem recebe contato novo, prazo do primeiro retorno, equipes, metas, preços, desconto, mensagens, perguntas, regras, listas de tarefas e trilhas de treino.
- Importar planilha com origem, andamento, quem ficou de fora e desfazer.
- Formulário do site: criar, desligar e copiar o código para colar no site.

## Non-Goals — Features (NÃO faz)

- ❌ Mandar mensagem ao cliente por regra automática.
- ❌ Mudar proposta, contrato ou implantação que já existe quando o preço ou o modelo muda.

## UX Targets

- Cabe em 1280px sem rolar a página para o lado; no celular, uma coluna só.
- Todo campo tem rótulo; botão desativado diz o que falta; erro do servidor aparece no campo ou em aviso.
- Função desligada na empresa: a rota responde 404 e o item some do menu.

## Refs

- Peça de referência: `FuncoesDaGraficaCard.tsx` (lista de liga e desliga). Peças: `Crm/_components/CrmBlocos.tsx` e `Crm/_components/vendas.tsx`.
- Constituição UI v2: UI-0013.
