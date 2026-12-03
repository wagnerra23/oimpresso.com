---
page: /terapia-ocupacional/planos
component: resources/js/Pages/TerapiaOcupacional/ProntuarioTo.tsx
owner: wagner
status: draft
parent_module: TerapiaOcupacional
related_prototype: prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html
alcance:
  rota: /terapia-ocupacional/planos
  rota_nome: terapiaocupacional.prontuario        # name() da rota — é o que o guard procura
  permission: terapiaocupacional.access      # declarada em DataController::user_permissions
  menu_hook: Modules/TerapiaOcupacional/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: terapiaocupacional_module              # superadmin_package
tier: B
related_us: [US-TO-001, US-TO-002, US-TO-003]
charter_version: 1
---

# Page Charter — TerapiaOcupacional/ProntuarioTo (DRAFT · herda PT-03)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013), no mesmo molde do `Nutricao/Prontuario`.
> Golden do arquétipo: [PT-03](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-03-Detalhe.md).
> Rota real: `/terapia-ocupacional/planos/{id}`, aberta pela lista. Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser o prontuário da terapeuta ocupacional na linha de cuidado da fibromialgia: perfil ocupacional,
diagnóstico e prognóstico terapêutico-ocupacional e evolução da Res. COFFITO 415/2012, assinados e sem
exclusão; os instrumentos funcionais com gráfico; e a evidência funcional que pré-preenche a seção da TO no
laudo conjunto, com os códigos CIF e a série histórica (ADR 0461 · US-TO-001/002/003).

## Goals — Features (faz)

- Prontuário em 4 partes, cada registro assinado (hash do conteúdo + CREFITO do autor) e com a guarda de 5 anos datada
- Registro sem exclusão nem alteração: corrigir é retificar, e o original fica
- WHODAS 2.0 (12 e 36), Barthel e Lawton transcritos por código de item, pontuados no servidor; gráfico por data
- Prévia da seção funcional do laudo: autocuidado, trabalho e locomoção, com série e códigos CIF
- Só TO da equipe com perfil CREFITO completo escreve e aplica; sem CREFITO, só lê
- Cartões no padrão premium do Fisio (rótulo caixa-alta 12px/600, borda e raio do DS, números mono tabulares)
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Enunciado dos itens — a TO aplica o formulário impresso da versão brasileira validada
- ❌ COPM e MIF (licença) — US-TO-006
- ❌ Qualificador CIF, cálculo da deficiência ou IFBr-M oficial — a TO fornece evidência; a equipe conclui
- ❌ Diário de pacing no app do paciente — US-TO-004; termo de telessaúde — US-TO-005
- ❌ Mostrar o prontuário à equipe — só a evidência funcional vai para o laudo conjunto

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [ProntuarioTo.casos.md](ProntuarioTo.casos.md) · Lista: [Index.charter.md](Index.charter.md)
- ADR 0461 (D4, D5) · Res. COFFITO 415/2012 · SPEC US-TO-001, US-TO-002, US-TO-003