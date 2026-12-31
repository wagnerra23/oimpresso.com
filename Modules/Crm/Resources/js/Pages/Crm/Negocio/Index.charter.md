---
id: modules-crm-pages-crm-negocio-index-charter
page: /crm/negocios/{id}
component: Modules/Crm/Resources/js/Pages/Crm/Negocio/Index.tsx
related_prototype: n/a (herda PT-03 Detalhe)
owner: wagner
status: draft
last_validated: "2026-12-28"
parent_module: Crm
related_adrs: [93, 441]
related_us: [US-CRM-100, US-CRM-103, US-CRM-104, US-CRM-107, US-CRM-108]
alcance:
  rota: /crm/negocios/{id}
  rota_nome: crm.negocios.show
  permission: crm.funil.ver
  menu_hook: Modules/Crm/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: crm_module
tier: B
charter_version: 2
---

# Page Charter — /crm/negocios/{id} (DRAFT · negócio)

> **Status:** draft. Nasce da lista de casos de venda e implantação da empresa de software (2026-12-24).
> Casos: [`Index.casos.md`](Index.casos.md) · SPEC: US-CRM-100, US-CRM-103, US-CRM-104, US-CRM-107, US-CRM-108. Vai a `live` com a imagem da tela aprovada por [W].

## Mission

Dar a quem vende, numa página só, tudo o que precisa para o próximo contato: o que falta fazer, a proposta, o que já aconteceu e com quem falar.

## Goals — Features (faz)

- Etapas do funil no topo; perder pede o motivo, ganhar com contrato pergunta o que foi prometido e um engano pode ser reaberto com motivo.
- Tarefas abertas em cima, da mais atrasada à mais longe; as feitas ficam recolhidas.
- Propostas com situação, valores por mês e uma vez, aberturas do cliente, PDF e o texto com link para copiar.
- Contrato do negócio ganho, com o prometido, o PDF para assinar e a mensalidade criada só quando alguém pede e escolhe o dia.
- Dados, perguntas do ramo, pessoas da negociação, nota de interesse com o porquê e texto pronto para copiar.
- História com quem mudou e quando.
- Anotação livre na história, e mudança com antes e depois.
- Propostas aceitas somam no contrato; proposta aberta pode ser cancelada.
- Aceite dado fora do link é registrado pela equipe, com quem aceitou, por onde e quem registrou.
- Antes de ganhar, a janela mostra o contrato que vai nascer ou o que falta; proposta em aberto não deixa ganhar pelo valor confirmado.

## Non-Goals — Features (NÃO faz)

- ❌ Mandar mensagem, e-mail ou cobrança sozinha: o vendedor copia e manda.
- ❌ Assinatura eletrônica: o PDF sai para assinar no serviço que a empresa usar.
- ❌ Mudar item ou valor do contrato por aqui: o acréscimo vem de outro negócio ganho.

## UX Targets

- Cabe em 1280px sem rolar a página para o lado; no celular, uma coluna só.
- Todo campo tem rótulo; botão desativado diz o que falta; erro do servidor aparece no campo ou em aviso.
- Função desligada na empresa: a rota responde 404 e o item some do menu.

## Refs

- Padrão de Tela: PT-03 Detalhe. Peças: `Crm/_components/CrmBlocos.tsx` e `Crm/_components/vendas.tsx`.
- Constituição UI v2: UI-0013.
