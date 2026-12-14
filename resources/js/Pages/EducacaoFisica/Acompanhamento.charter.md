---
page: /educacao-fisica/planos/{id}
component: resources/js/Pages/EducacaoFisica/Acompanhamento.tsx
owner: wagner
status: draft
parent_module: EducacaoFisica
related_prototype: prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html
related_runbook: memory/requisitos/EducacaoFisica/RUNBOOK-acompanhamento.md
alcance:
  rota: /educacao-fisica/planos/{id}
  rota_nome: educacaofisica.acompanhamento        # name() da rota — é o que o guard procura
  permission: educacaofisica.access      # declarada em DataController::user_permissions
  menu_hook: n/a (abre pelo plano de cuidado do paciente — o id vai na URL)
  pacote: educacaofisica_module              # superadmin_package
tier: B
related_us: [US-EF-001, US-EF-002, US-EF-003]
charter_version: 1
---

# Page Charter — EducacaoFisica/Acompanhamento (DRAFT · herda PT-03)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013), no mesmo molde do `Nutricao/Prontuario`.
> Golden do arquétipo: [PT-03](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-03-Detalhe.md).
> Rota real: `/educacao-fisica/planos/{id}`, aberta pela lista. Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser o acompanhamento do exercício para a vida toda depois da alta da fisio: receber a passagem com o
encaminhamento, assinar o plano individual com o termo da Res. CONFEF 542/2024 e ajustar a dose pela dor
de 24 h e pelo Borg, por regra explícita (ADR 0461 · US-EF-001/002/003).

## Goals — Features (faz)

- Passagem da fisio: resumo de alta (pré-preenchido da última avaliação assinada do Fisio), restrições e encaminhamento anexado
- Plano individual assinado com o conselho do autor (CREF; CREFITO só no pilates) e o termo aceito; a distância vale 30 dias
- Histórico de planos: mudar é assinar um novo, o anterior fica
- Ajuste de dose: sugestão da regra (dor 24 h ≤ base + 2 e Borg no alvo → +10%; piorou → volta um nível), aprovada ou recusada com registro
- Dor do app do Fisio (hoje ou ontem) sugerida como dor de 24 h
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Prescrever sem encaminhamento guardado
- ❌ IA no ajuste de dose — a regra é explícita e versionada
- ❌ Editar ou apagar plano assinado, passagem ou ajuste
- ❌ Bateria de testes (TC6, sentar-levantar, TUG) e turmas — US-EF-004/005, próximos PRs

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Acompanhamento.casos.md](Acompanhamento.casos.md) · Lista: [Index.charter.md](Index.charter.md)
- ADR 0461 (D4, D5) · Res. CONFEF 542/2024 · SPEC US-EF-001, US-EF-002, US-EF-003
