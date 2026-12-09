---
page: /nutricao/planos/{id}
component: resources/js/Pages/Nutricao/Prontuario.tsx
owner: wagner
status: draft
parent_module: Nutricao
related_prototype: prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html
related_runbook: memory/requisitos/Nutricao/RUNBOOK-prontuario.md
alcance:
  rota: /nutricao/planos/{id}
  rota_nome: nutricao.prontuario        # name() da rota — é o que o guard procura
  permission: nutricao.access      # declarada em DataController::user_permissions
  menu_hook: n/a (abre pelo plano de cuidado do paciente — o id vai na URL)
  pacote: nutricao_module              # superadmin_package
tier: B
related_us: [US-NUT-001, US-NUT-002, US-NUT-005]
charter_version: 1
---

# Page Charter — Nutricao/Prontuario (DRAFT · herda PT-03)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013), no mesmo molde do `LinhaCuidado/Plano`.
> Golden do arquétipo: [PT-03](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-03-Detalhe.md).
> Rota real: `/nutricao/planos/{id}`, aberta pela lista. Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser o prontuário do nutricionista na linha de cuidado da fibromialgia: anamnese, diagnóstico
nutricional, conduta e evolução da Res. CFN 594/2017, sem exclusão, e a antropometria com gráfico
(ADR 0461 D4 · US-NUT-001/002/005).

## Goals — Features (faz)

- Prontuário em 4 partes (anamnese, diagnóstico nutricional, conduta, evolução), com autor e CRN gravados
- Registro sem exclusão nem alteração: corrigir é retificar, e o original fica
- Antropometria por data (peso, altura, cintura); IMC calculado no servidor com a faixa da OMS; gráfico do peso
- Só nutricionista da equipe com perfil CRN completo escreve; sem CRN, só lê
- Na associação com linha de cuidado, o CRN precisa estar conferido na consulta pública (ADR 0472 · US-LC-017); sem conferência, só lê
- Assinar o registro com ICP-Brasil (ADR 0472 · US-LC-018): só o autor; baixa o documento exato, envia o .p7s do assinador A1/A3; selo de assinado (versão) ou de assinatura invalidada por registro
- Cartões no padrão premium do Fisio (rótulo caixa-alta 12px/600, borda e raio do DS, números mono tabulares)
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Plano alimentar calculado com a TACO e recordatório 24h — US-NUT-003 (termos de reuso da TACO a conferir)
- ❌ Diário alimentar no app do paciente cruzado com a dor — US-NUT-004
- ❌ Termo de telenutrição e prescrição de suplementos com ICP-Brasil — US-NUT-006
- ❌ Mostrar o prontuário à equipe — só o que o nutricionista publicar no LinhaCuidado (US-LC-006)

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Prontuario.casos.md](Prontuario.casos.md) · Lista: [Index.charter.md](Index.charter.md)
- ADR 0461 (D4, D5) · ADR 0472 (D4, D7) · Res. CFN 594/2017 · Res. CFM 1.821/2007 · SPEC US-NUT-001, US-NUT-002, US-NUT-005, US-LC-017, US-LC-018