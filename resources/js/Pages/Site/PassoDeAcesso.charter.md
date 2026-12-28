---
id: resources-js-pages-site-passo-de-acesso-charter
page: /acesso/confirmar
component: resources/js/Pages/Site/PassoDeAcesso.tsx
related_prototype: n/a (herda PT-02 Formulário; irmã de Site/Login)
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: User
related_us: [US-USER-005]
related_adrs: [93, 104]
tier: B
charter_version: 1
---

# Page Charter — /acesso/confirmar (DRAFT)

## Mission

O passo entre a senha certa e o sistema: digitar o código do segundo fator, configurá-lo pela primeira vez ou trocar a senha vencida.

## Goals

- Um passo por vez, com uma ação e "Sair".
- Aceitar código do aplicativo ou de reserva; cada um vale uma vez.
- Mostrar o QR e a chave só enquanto a pessoa configura.

## Non-Goals

- ❌ Abrir sem a senha já conferida.
- ❌ Dizer qual código estava certo ou quantas tentativas restam.
- ❌ Aparecer para a conta aberta pelo suporte.
