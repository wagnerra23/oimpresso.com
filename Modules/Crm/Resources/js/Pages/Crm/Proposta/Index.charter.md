---
id: modules-crm-pages-crm-proposta-index-charter
page: /crm/negocios/{id}/proposta/{oferta?}
component: Modules/Crm/Resources/js/Pages/Crm/Proposta/Index.tsx
related_prototype: n/a (herda PT-02 Form)
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Crm
related_adrs: [93, 441]
related_us: [US-CRM-104, US-CRM-106]
alcance:
  rota: /crm/negocios/{id}/proposta/{oferta?}
  rota_nome: crm.ofertas.form
  permission: crm.funil.editar
  menu_hook: Modules/Crm/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: crm_module
tier: B
charter_version: 1
---

# Page Charter — /crm/negocios/{id}/proposta/{oferta?} (DRAFT · montar proposta)

> **Status:** draft. Nasce da lista de casos de venda e implantação da empresa de software (2026-12-24).
> Casos: [`Index.casos.md`](Index.casos.md) · SPEC: US-CRM-104, US-CRM-106. Vai a `live` com a imagem da tela aprovada por [W].

## Mission

Montar uma proposta certa em poucos minutos: itens da tabela, desconto dentro do limite e a conta à vista.

## Goals — Features (faz)

- Até três opções, com itens por mês e de uma vez, loja, horas e desconto por linha; "Repetir" copia a linha.
- A conta aparece enquanto se digita, com o mesmo arredondamento do servidor, que é quem grava.
- Com a tabela ligada, o preço vem dela e só o desconto muda. Desconto acima do limite avisa que espera aprovação.
- Quadro "Hoje e depois" para o cliente ver o que muda.
- Proposta que já foi ao cliente vira versão nova; a antiga fica como foi mandada.

## Non-Goals — Features (NÃO faz)

- ❌ Mandar a proposta: isso é na página do negócio, por quem vende.
- ❌ Calcular imposto ou emitir nota.

## UX Targets

- Cabe em 1280px sem rolar a página para o lado; no celular, uma coluna só.
- Todo campo tem rótulo; botão desativado diz o que falta; erro do servidor aparece no campo ou em aviso.
- Função desligada na empresa: a rota responde 404 e o item some do menu.

## Refs

- Padrão de Tela: PT-02 Form. Peças: `Crm/_components/CrmBlocos.tsx` e `Crm/_components/vendas.tsx`.
- Constituição UI v2: UI-0013.
