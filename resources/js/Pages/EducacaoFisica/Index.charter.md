---
page: /educacao-fisica
component: resources/js/Pages/EducacaoFisica/Index.tsx
owner: wagner
status: draft
parent_module: EducacaoFisica
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /educacao-fisica
  rota_nome: educacaofisica.index        # name() da rota — é o que o guard procura
  permission: educacaofisica.access      # declarada em DataController::user_permissions
  menu_hook: Modules/EducacaoFisica/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: educacaofisica_module              # superadmin_package
tier: B
related_us: [US-EF-001, US-EF-002, US-EF-003]
charter_version: 1
---

# Page Charter — EducacaoFisica/Index (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013 — herança de padrão, NÃO bespoke), no mesmo
> molde do `Nutricao/Index`. Golden do arquétipo: [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser a porta do educador físico: os pacientes da linha de cuidado em que ele prescreve o exercício,
com a passagem da fisio (recebida ou aguardando), a modalidade e a dose em vigor (ADR 0461 · US-EF-001/002/003).

## Goals — Features (faz)

- Lista só os planos em que o usuário é educador físico, ou fisioterapeuta (pilates), ativo na equipe
- Passagem da fisio recebida ou aguardando; modalidade; minutos por sessão e nível em vigor
- Validade do plano a distância e aviso de vencido
- Busca pelo nome do paciente
- Menu "Educação física" no grupo SAÚDE (ADR 0462), com pacote e permissão
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Criar plano de cuidado ou incluir profissional — é do LinhaCuidado
- ❌ Gestão de academia (catraca, contratos) — fora do módulo (SCOPE)
- ❌ Turmas, check-in por QR Code e bateria de testes — US-EF-004/005, próximos PRs

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Index.casos.md](Index.casos.md) · Acompanhamento: [Acompanhamento.charter.md](Acompanhamento.charter.md)
- ADR 0461 (D4, D5) · ADR 0462 (grupo SAÚDE) · SPEC US-EF-001, US-EF-002, US-EF-003
