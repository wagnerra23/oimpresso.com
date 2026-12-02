---
id: modules-fisio-pages-fisio-recepcao-comparecimento-charter
page: /fisio/recepcao
component: Modules/Fisio/Resources/js/Pages/Fisio/Recepcao/Comparecimento.tsx
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/fisio/DocumentosClinica.dc.html"
owner: wagner
status: draft
last_validated: "2026-12-01"
parent_module: Fisio
related_adrs: [93, 358, 437]
alcance:
  rota: /fisio/recepcao
  rota_nome: fisio.recepcao.index
  permission: fisio.recepcao
  menu_hook: Modules/Fisio/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: fisio_module
tier: B
charter_version: 1
---

# Page Charter — /fisio/recepcao (DRAFT · declaração de comparecimento pela recepção)

> Nasce na US-FISIO-085 (lote G, 2026-12-01). Padrão de Tela PT-01 Lista (busca + lista + ação por linha). Casos: [`Comparecimento.casos.md`](Comparecimento.casos.md). Regras do documento: [`documentos-da-clinica.casos.md`](../../../../../../../memory/requisitos/Fisio/_telas/documentos-da-clinica.casos.md).
> Non-Goals e Anti-hooks além dos abaixo são de [W] — não se inferem aqui.

## Mission

Deixar a recepção emitir e reimprimir a declaração de comparecimento (documento do setor administrativo, Res. CFM 2.381/2024, art. 4º, III) sem acesso clínico: só nome do paciente, data e horário das sessões.

## Goals — Features (faz)

- Buscar o paciente pelo nome (2 letras ou mais; até 20; sem bloqueado) — UC-FRC-02.
- Ver as sessões realizadas dos últimos 120 dias e emitir a declaração de uma sessão ou de um período — UC-FRC-03.
- Reimprimir as declarações já emitidas — UC-FRC-04.
- Entrar pelo menu com a permissão `fisio.recepcao`, sem `fisio.access` — UC-FRC-01, UC-FRC-05.

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar queixa, prontuário, programa, documento clínico ou qualquer dado de saúde além de data e horário da sessão.
- ❌ Emitir receituário, atestado, solicitação de exames ou encaminhamento (são do fisioterapeuta, na ficha).

## Refs

- ADR 0437 · `memory/requisitos/Fisio/SPEC.md` US-FISIO-085 · Res. CFM 2.381/2024 art. 4º III · UI-0013 PT-01
