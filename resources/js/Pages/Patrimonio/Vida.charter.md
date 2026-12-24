---
id: resources-js-pages-patrimonio-vida-charter
page: /asset/vida
component: resources/js/Pages/Patrimonio/Vida.tsx
related_us: [US-ASSET-010, US-ASSET-012]
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: AssetManagement
related_adrs: [93, 104, 394]
tier: B
charter_version: 1
---

# Page Charter: /asset/vida (DRAFT)

## Mission
Acompanhar o bem depois de comprado: manutenção no prazo, mudança de filial, baixa e a prova de que ele ainda está lá.

## Goals (faz)
- Baixar por venda, perda, descarte ou doação, com o resultado sobre o valor residual gerencial, e desfazer.
- Mudar de filial guardando de onde e para onde.
- Lançar manutenção com custo e planejar a próxima por dias, horas ou quilômetros, com aviso de vencida ou perto.
- Imprimir etiqueta com código de barras e conferir os bens com o leitor, por filial.

## Non-Goals (não faz)
- Não lança no financeiro nem na contabilidade: o resultado da baixa é gerencial.
- Não muda o cadastro quando o bem é achado em outra filial: avisa, e a pessoa decide.
- Não baixa o que está com alguém: precisa ser devolvido antes.

## Permissões e chave
`asset.view` vê e confere; `asset.update` muda; valor só com `view_purchase_price`. Só as filiais do usuário. Desligada por empresa: regra `vida_do_bem` (`php artisan suprimentos:regras`).
