---
id: resources-js-pages-plataforma-painel-charter
page: /plataforma
component: resources/js/Pages/Plataforma/Painel.tsx
related_prototype: "n/a — padrão \"Navegação e usabilidade para todos\" da aba Comercialização (PR U2)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Plataforma
related_adrs: [469, 474]
tier: B
charter_version: 1
---

# Page Charter — Painel da plataforma (DRAFT)

> Nasce no PR U2 (US-SUPER-013). Casos: [`Painel.casos.md`](Painel.casos.md).

## Mission

O superadmin vê, só em números, como a plataforma está: clientes por tipo, uso e crescimento.

## Goals — Features (faz)

- Empresas por tipo (associações, clínicas, outras), associados ativos, uso das clínicas em 30 dias
- Empresas novas por semana
- As 6 abas da plataforma: Painel · Clientes · Indicações · Leis e mapa · Acessos · Suporte

## Non-Goals — Features (NÃO faz)

> Vêm das REGRAS que [W] escreveu no pedido do PR U2 (recepção sem dado clínico, plataforma só agregado, nenhum preço inventado).

- Nenhum nome de paciente, nenhum dado clínico (ADR 0469)
- Não abre para quem não é superadmin, nem por URL

## UX Targets

- Computador; axe sem violação séria nos dois temas
