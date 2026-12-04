---
page: /juridico/casos/{id}
component: resources/js/Pages/Juridico/CasoDoAssociado.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: n/a (herda PT-03 Detalhe; segue o Padrão de Tela)
alcance:
  rota: /juridico/casos/{id}
  rota_nome: juridico.casos.show        # name() da rota — é o que o guard procura
  permission: juridico.access      # declarada em DataController::user_permissions
  menu_hook: n/a (abre pela caixa de casos do advogado — o id vai na URL)
  pacote: juridico_module              # superadmin_package
tier: B
related_us: [US-JURIDICO-001, US-JURIDICO-003, US-JURIDICO-004, US-JURIDICO-005, US-JURIDICO-007]
charter_version: 1
---

# Page Charter — Juridico/CasoDoAssociado (DRAFT · herda PT-03)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013), no mesmo molde do `TerapiaOcupacional/ProntuarioTo`.
> Golden do arquétipo: [PT-03](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-03-Detalhe.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser o caso do advogado: o dossiê que o associado liberou, o CNIS lido e pronto para a ferramenta de cálculo, a procuração e o
contrato assinados no ICP-Brasil e os prazos (ADR 0461 · US-JURIDICO-001/003/004/005).

## Goals — Features (faz)

- Mostra a autorização (finalidade, meio, data) e só as partes do dossiê liberadas, lidas do Direitos e do ServicoSocial
- Lê o texto do extrato do CNIS: vínculos, pendências, benefícios fora da soma e tempo sem concomitância (aproximado)
- Exporta o pacote para Cálculo Jurídico ou Previdenciarista (PDF do CNIS, planilha e resumo)
- Gera procuração e contrato; baixa o texto exato para assinar; confere o .p7s de cada parte
- Prazos processuais (dias úteis, com recesso) e administrativos (dias corridos), com vencimento do servidor
- Situação e tipo do caso
- Aviso de prazo à associada pelo WhatsApp, só se ela pediu: o advogado marca o prazo e o que levar; a mensagem leva só a data e o que levar (US-JURIDICO-007 · protótipo `prototipos/associacoes/EmpJuridicoPrazo.dc.html`)

## Non-Goals — Features (NÃO faz)

- ❌ Calcular valor do benefício, RMI, revisão ou atrasados — é da ferramenta de cálculo
- ❌ Prometer resultado ou sugerir valor de honorários
- ❌ Mostrar parte do dossiê que o associado não liberou

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [CasoDoAssociado.casos.md](CasoDoAssociado.casos.md) · Caixa: [Index.charter.md](Index.charter.md)
- ADR 0461 · SPEC US-JURIDICO-001/003/004/005/007
