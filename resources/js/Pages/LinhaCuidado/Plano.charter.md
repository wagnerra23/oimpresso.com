---
page: /linha-cuidado/planos/{id}
component: resources/js/Pages/LinhaCuidado/Plano.tsx
owner: wagner
status: draft
parent_module: LinhaCuidado
related_prototype: prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html
alcance:
  rota: /linha-cuidado/planos/{id}
  rota_nome: linha-cuidado.plano        # name() da rota — é o que o guard procura
  permission: linhacuidado.access      # declarada em DataController::user_permissions
  menu_hook: n/a (abre pela lista de planos da Linha de cuidado — o id vai na URL)
  pacote: linhacuidado_module              # superadmin_package
tier: B
charter_version: 1
related_us: [US-LC-003, US-LC-004, US-LC-005, US-LC-006, US-LC-007, US-LC-009]
---

# Page Charter — LinhaCuidado/Plano (DRAFT · carimbado do PT-03)

> Nascida do Padrão de Tela **PT-03 Detalhe** via `criar-tela.mjs` (UI-0013 — herança
> de padrão, NÃO bespoke). Golden do arquétipo: [PT-03](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-03-Detalhe.md).
> Rota real: `/linha-cuidado/planos/{id}`, aberta pela lista. Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser o plano de cuidado compartilhado do paciente: a equipe por papel de conselho, o coordenador
do caso e as metas com dono e prazo, vistos pela equipe inteira (ADR 0461 D3 · US-LC-002/004).

## Goals — Features (faz)

- Equipe (FHIR CareTeam): profissional com papel → conselho (CRM, CREFITO, CRP, CRN, CREF, CRESS), registro e UF; paciente e cuidador também na equipe
- Um coordenador do caso, sempre profissional; quem tem `linhacuidado.editar` ou o coordenador monta a equipe
- Metas (FHIR Goal) com responsável, prazo e situação; o profissional cria e atualiza as dele
- Sair da equipe não apaga; quem tem meta aberta não sai antes de passá-la adiante
- Histórico de acesso ao caso (quem, o quê, quando) — sem conteúdo clínico
- Instrumentos comuns nos marcos basal, 4, 8 e 12 semanas (US-LC-003): só os com licença liberada, "escore calculado" e lembrete do marco vencido
- Gráfico único da evolução por marco (US-LC-005): FIQR, PGIC e EVA reescalados para 0–100% da própria escala, valor real na legenda; sem leitura de tendência
- Mural do caso (US-LC-007): mensagem da equipe no plano, com aviso fixo para não copiar registro sigiloso; não se altera nem se apaga
- Trilha de educação em dor (US-LC-009): lições curtas do config, progresso visível à equipe; o profissional marca a lição vista
- Linha do tempo da equipe (US-LC-006): só o resumo que o profissional publicou, depois do consentimento do paciente; registrar e revogar o consentimento é de quem gere a equipe
- Cartões no padrão premium do Fisio (rótulo caixa-alta 12px/600, borda e raio do DS, números mono tabulares)
- Peças do dossiê (US-ASSOC-023, perfil `paciente` do protótipo): faixa "O que é este dossiê", etapas do plano derivadas só de equipe, metas e situação, e o cartão "Cada profissão" com quem cuida e as metas abertas de cada uma
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Prontuário de profissão ou registro sigiloso — fica no módulo de cada profissão (ADR 0461 D4)
- ❌ Instrumentos comuns e gráfico de evolução — US-LC-003/005, próximo PR
- ❌ Evolução publicada pelos módulos e consentimento LGPD da equipe — US-LC-006
- ❌ Mural de discussão de caso — US-LC-007

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE)

## Refs

- Casos: [Plano.casos.md](Plano.casos.md) · Lista: [Index.charter.md](Index.charter.md)
- ADR 0461 (D3, D4, D5) · SPEC US-LC-002, US-LC-004
- Padrão de Tela: PT-03 Detalhe (KpiGrid + seções + histórico)
- Constituição UI v2: UI-0013
