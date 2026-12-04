---
id: modules-nucleopaciente-pages-nucleopaciente-public-app-charter
page: /paciente/{token}
component: Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/App.tsx
related_prototype: "n/a (casca do portal do Fisio já aprovada: prototipo-ui/cowork/Wagner/prototipos/fisio/PacienteAcesso.dc.html; Entrada e cartões são os mesmos componentes)"
related_us: [US-NP-015]
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: NucleoPaciente
related_adrs: [93, 358, 437, 466, 485]
alcance:
  rota: /paciente/{token}
  rota_nome: nucleopaciente.app.show
  permission: n/a (pública, sem login — link + PIN gerados pela clínica)
  menu_hook: n/a (página pública do paciente; abre pelo link que a clínica envia)
  pacote: fisio_module
tier: B
charter_version: 1
---

# Page Charter — /paciente/{token} (DRAFT · app do paciente no núcleo)

> Nasce na US-NP-015 (ADR 0485 D4, etapa 2). Casos: [`App.casos.md`](App.casos.md).
> Entrada (PIN e autorizações) e cartões são os componentes compartilhados
> `@/Components/shared/AppPacienteEntrada` e `@/Components/shared/AppPacienteCartoes`, os mesmos do portal do Fisio.
> Non-Goals e Anti-hooks além dos abaixo são de [W] — não se inferem aqui.

## Mission

Dar ao paciente um só app, de qualquer profissão: entrar com o link e o PIN da clínica, autorizar o
acompanhamento à distância e ver num lugar só os cuidados liberados, as próximas consultas e as próprias
autorizações.

## Goals — Features (faz)

- PIN em teclado grande, "lembrar este aparelho" e trava de 5 tentativas (mesmo motor do Fisio).
- Consentimento de teleatendimento antes de qualquer dado; opcionais separados.
- Início: cartões de cada módulo (Fisioterapia, TO…), próximas consultas de todas as agendas (só leitura) e
  as autorizações, que o paciente liga e desliga.
- `/fisio/p/{token}` de paciente sem ficha no Fisio leva para cá.

## Non-Goals — Features (NÃO faz)

- ❌ Marcar, remarcar ou cancelar consulta: é na agenda do módulo dono (o cartão ou o link da consulta leva lá).
- ❌ Mostrar dado clínico de uma profissão na tela comum: cada cartão abre a tela do dono.
- ❌ Pesquisa por estudo: continua no portal do Fisio, que é quem tem estudo.

## Automation Anti-hooks

- ❌ Nada do paciente (nome, consultas, cartões) antes do PIN e do consentimento de teleatendimento — a decisão é do servidor.
- ❌ O business nunca vem de parâmetro: viaja assinado no token.
