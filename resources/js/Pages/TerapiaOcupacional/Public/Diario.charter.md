---
page: /terapia-ocupacional/p/{token}
component: resources/js/Pages/TerapiaOcupacional/Public/Diario.tsx
owner: wagner
status: draft
parent_module: TerapiaOcupacional
related_prototype: n/a (segue a moldura do portal do paciente do Fisio, mobile-first)
alcance:
  rota: /terapia-ocupacional/p/{token}
  rota_nome: terapiaocupacional.portal.show
  permission: n/a (pública, sem login — o link e o PIN são os do portal do Fisio)
  pacote: terapiaocupacional_module
tier: B
related_us: [US-TO-004, US-TO-005]
charter_version: 1
---

# Page Charter — TerapiaOcupacional/Public/Diario (DRAFT · app do paciente)

> Aberta pelo cartão "Diário de energia e dor" do app do paciente (`/paciente/{token}` ou o portal do Fisio), com o mesmo token,
> PIN e consentimento. Moldura mobile-first do portal, fora do AppShellV2. Sobe de `draft` → `live` com
> screenshot aprovado por Wagner.

## Mission

Ser a tela da terapia ocupacional no app do paciente: aceitar (ou revogar) o termo de telessaúde da
Res. COFFITO nº 619/2025 e lançar o diário de pacing — energia e dor de 0 a 10 e blocos de atividade por
período do dia, contra a cota combinada com a TO (ADR 0461 · US-TO-004/005).

## Goals — Features (faz)

- Termo de telessaúde com texto, versão e hash; aceite ou revogação com nome e papel (paciente ou representante legal)
- Diário só depois do termo aceito cobrindo a telessaúde assíncrona
- Lançamento de hoje ou de ontem por período (manhã, tarde, noite); corrigir o mesmo período substitui
- Cota combinada e os últimos 7 dias (blocos, energia, dor)
- Alvos de toque de 44px, PT-BR em todo texto, tokens do DS

## Non-Goals — Features (NÃO faz)

- ❌ Diagnóstico, pontuação ou conselho clínico novo — o alerta de pico seguido de queda vai para a TO
- ❌ Mostrar algo antes do PIN e do consentimento do portal
- ❌ Assinatura ICP-Brasil do paciente

## UX Targets

- Cabe em 360px sem scroll horizontal

## Refs

- Casos: [Diario.casos.md](Diario.casos.md) · Portal do Fisio: `Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.tsx`
- ADR 0461 (D5) · Res. COFFITO nº 619/2025 · SPEC US-TO-004, US-TO-005