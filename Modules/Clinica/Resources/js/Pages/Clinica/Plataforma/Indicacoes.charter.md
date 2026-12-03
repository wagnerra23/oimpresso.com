---
id: modules-clinica-pages-clinica-plataforma-indicacoes-charter
page: /clinica-plataforma/indicacoes
component: Modules/Clinica/Resources/js/Pages/Clinica/Plataforma/Indicacoes.tsx
related_prototype: "n/a — tela nova do PR C4"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Clinica
related_adrs: [474]
tier: B
charter_version: 1
---

# Page Charter — Indicações da plataforma (DRAFT)

> Nasce no PR C4 (US-CLIN-006). Casos: [`Indicacoes.casos.md`](Indicacoes.casos.md).

## Mission

A plataforma acompanha se a indicação pelo paciente funciona: convites, aceites e clínicas ativas.

## Goals — Features (faz)

- Convites enviados, aceitos (com a taxa), em aberto e vencidos; clínicas, ativas em 30 dias, por origem
- Autorizações vigentes e interesse no plano de gestão; série das últimas 8 semanas
- PR U2: entra no hub da plataforma, com as 6 abas (Painel · Clientes · Indicações · Leis e mapa · Acessos · Suporte)

## Non-Goals — Features (NÃO faz)

- Nenhum nome de paciente, de profissional ou de clínica; nenhum dado clínico
- Só o administrador do sistema abre