---
page: /associacoes
component: resources/js/Pages/Associacoes/Painel.tsx
owner: wagner
status: draft
parent_module: Associacoes
related_prototype: n/a (herda PT-04 Dashboard; segue o Padrão de Tela)
alcance:
  rota: /associacoes
  rota_nome: associacoes.painel        # name() da rota — é o que o guard procura
  permission: associacoes.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module              # superadmin_package
tier: B
charter_version: 2
related_us: [US-ASSOC-024]
---

# Page Charter — Associacoes/Painel (DRAFT · carimbado do PT-04)

> Nascida do Padrão de Tela **PT-04 Dashboard** via `criar-tela.mjs` (UI-0013 — herança
> de padrão, NÃO bespoke). Golden do arquétipo: [PT-04](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-04-Dashboard.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Dar à associação a foto dela em uma tela (associadas ativas, planos, o que falta de documentação) e à
plataforma (superadmin, ADR 0469) a foto de todas as associações só em números — sem nome de pessoa e sem
dado clínico (ADR 0451 onda 5 · US-ASSOC-004 · US-ASSOC-026).

## Goals — Features (faz)

- Associações por situação (ativa · em adesão · desligada), cidades e associadas ativas (total e por associação)
- Pendências de documentação: sem estatuto, sem ata da diretoria, certidão vencida, diretoria
  que mudou sem ata nova (no prazo × atrasada após `associacoes.prazo_ata_diretoria_dias`, D7)
- Dois alcances (ADR 0469): `/associacoes` = a própria empresa (na da plataforma, o representante só a dele);
  `/associacoes/plataforma` = só superadmin fora da empresa de uma associação, com plano associacao/premium,
  módulos ligados na assinatura e pendências por associação
- Cada associação é uma empresa (ADR 0464): associadas ativas e planos de cuidado ativos por associação chegam pelo
  `AgregadoDaPlataforma`, o único leitor entre empresas; associação sem empresa própria aparece marcada
- Prontidão por associação ([W] 2026-11-30): o que já pode pedir, o que falta e a partir de quando
  cumpre o tempo de CNPJ (Lei 13.019/2014, arts. 33 e 34), lendo o catálogo único
  `resources/uniafibro/oportunidades.php` — a mesma fonte da página pública /oportunidades
- Toda prop que consulta é `Inertia::defer`
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar dado pessoal de associada (nome, telefone, contato) — só números e nomes de associação (ADR 0451 D5).
  Sem exceção desde a ADR 0469: não há mais lista de nomes "da rede" nem aceite `visivel_rede`
- ❌ Deixar usuário de associação (mesmo o Admin) abrir o painel da plataforma — só superadmin (ADR 0469 D1/D4)
- ❌ Ler dado clínico de qualquer associação — do plano de cuidado, só a contagem (ADR 0464 D4)
- ❌ Bloquear a associação com ata atrasada — o atraso avisa, não bloqueia (ADR 0451 D7)
- ❌ Cadastrar ou editar associação/documento — isso é a tela da onda 3
- ❌ Publicar a prontidão no site ou comparar associações em ranking — a prontidão é só do painel

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE)

## Refs

- Casos: [Painel.casos.md](Painel.casos.md) · RUNBOOK: [RUNBOOK-painel.md](../../../../memory/requisitos/Associacoes/RUNBOOK-painel.md)
- ADR 0451 (D4, D5, D7) · ADR 0464 · ADR 0469 · SPEC US-ASSOC-004 · US-ASSOC-026
- Padrão de Tela: PT-04 Dashboard (KpiGrid + KpiCard)
- Constituição UI v2: UI-0013
