---
id: modules-crm-pages-crm-propostapublica-index-charter
page: /proposta/{token}
component: Modules/Crm/Resources/js/Pages/Crm/PropostaPublica/Index.tsx
related_prototype: n/a (herda PT-03 Detalhe; página pública fora do casco, como ComunicacaoVisual/AceitePublico)
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Crm
related_adrs: [93, 441]
related_us: [US-CRM-105]
alcance:
  rota: /proposta/{token}
  rota_nome: crm.proposta.publica.mostrar
tier: B
charter_version: 1
---

# Page Charter — /proposta/{token} (DRAFT · proposta para o cliente)

> **Status:** draft. Nasce da lista de casos de venda e implantação da empresa de software (2026-12-24).
> Casos: [`Index.casos.md`](Index.casos.md) · SPEC: US-CRM-105. Vai a `live` com a imagem da tela aprovada por [W].

## Mission

Deixar o cliente entender o que vai pagar e responder pelo celular, sem criar conta.

## Goals — Features (faz)

- Separa o que é todo mês do que é uma vez só, com o desconto já incluído à vista.
- Aceitar pede nome e a marca de que leu; recusar pede o motivo.
- Guarda o retrato do que ele viu, a data, o IP e o navegador.
- Vencida, substituída ou respondida: diz por quê e não mostra os botões.
- PDF para guardar ou mostrar a quem decide junto.

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar custo, margem, aprovação interna ou anotação.
- ❌ Fazer login ou cadastro.
- ❌ Valer como assinatura digital com certificado: é aceite com registro.

## UX Targets

- Cabe em 1280px sem rolar a página para o lado; no celular, uma coluna só.
- Todo campo tem rótulo; botão desativado diz o que falta; erro do servidor aparece no campo ou em aviso.
- Função desligada na empresa: a rota responde 404 e o item some do menu.

## Refs

- Padrão de Tela: página pública fora do casco; segue ComunicacaoVisual/AceitePublico. Peças: `Crm/_components/CrmBlocos.tsx` e `Crm/_components/vendas.tsx`.
- Constituição UI v2: UI-0013.
