---
id: modules-fisio-pages-fisio-prontuario-portabilidade-charter
page: /fisio/prontuario/{id}
component: Modules/Fisio/Resources/js/Pages/Fisio/Prontuario/Portabilidade.tsx
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
related_us: [US-FISIO-100, US-NP-012]
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Fisio
related_adrs: [93, 466, 478]
alcance:
  rota: /fisio/prontuario/{id}
  rota_nome: fisio.prontuario.show
  permission: fisio.access
  pacote: fisio_module + nucleopaciente_module
tier: B
charter_version: 2
---

# Page Charter — /fisio/prontuario/{id} (prontuário que vai e volta)

> E1-09 · ADR 0478. Casos: [`Portabilidade.casos.md`](Portabilidade.casos.md).

## Mission

O profissional usa o VivaFibro junto com o sistema que já tem: leva o prontuário em FHIR ou PDF e traz o que tem lá, sem perder quem escreveu nem quem assinou.

## Goals — Features (faz)

- Exportar em FHIR R4 (JSON) com Provenance e assinatura de cada atendimento — UC-FPO-01.
- Exportar em PDF legível com quem assinou, conselho, data e sha256 — UC-FPO-02.
- Outra empresa não exporta (404) — UC-FPO-03.
- Importar FHIR ou PDF: guardado como chegou, com autoria de quem escreveu — UC-FPO-04.
- Baixar o importado igual ao que entrou (mesmo sha256) — UC-FPO-05.

## Non-Goals — Features (NÃO faz)

- Não mistura o importado no prontuário assinado daqui.

## Anti-hooks

- ⛔ O importado nunca vira assinado por quem importou.
- ⛔ Toda exportação e importação fica em `np_auditoria`, sem conteúdo clínico.

## Refs

- ADR 0478 · `Modules/NucleoPaciente/Support/ProntuarioPortatil.php` · `Modules/Fisio/Services/Fhir/AutoriaFhir.php`

## Alcance — notas

- Permissão: exportar e baixar com fisio.access; importar exige fisio.editar (checado no controller).
