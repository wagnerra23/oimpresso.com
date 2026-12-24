---
page: /gestao/folha
component: resources/js/Pages/Gestao/Folha.tsx
owner: wagner
status: draft
parent_module: Gestao
related_us: [US-ESS-016]
related_prototype: n/a (herda PT-04 Dashboard; segue o Padrão de Tela)
alcance:
  rota: /gestao/folha
  rota_nome: gestao.folha
  permission: essentials.view_all_payroll
  menu_hook: app/Http/Middleware/AdminSidebarMenu.php (item Gestão)
  pacote: n/a (função `folha` ligada em /gestao/funcoes)
tier: B
charter_version: 1
---

# Page Charter — Gestao/Folha (DRAFT)

> Contrato de teste: [`Folha.casos.md`](Folha.casos.md). Regra de valor e de acesso fica no serviço
> (`app/Services/Gestao/`); a tela só mostra.

## Mission

Entregar ao contador o mês de cada pessoa pronto, e ao dono o custo de pessoal.

## Goals — Features (faz)

- Horas, extra, falta, férias, licença, comissão, verbas e adiantamento por pessoa
- Planilha completa e arquivo por rubrica com o código do contador
- Fecha o mês como foi enviado e aponta quem mudou depois
- Custo por pessoa e setor, com encargos informados; simulação que não grava
- PT-BR em todo rótulo e mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não calcula INSS, IRRF, FGTS nem gera holerite
- ❌ Não inventa encargo: sem o percentual do contador, conta zero e avisa

## Automation Anti-hooks

- ❌ Nenhum agente pode tirar o `business_id` de uma consulta de `app/Services/Gestao/` (ADR 0093).
- ❌ Nenhum agente pode ligar esta função em empresa cliente: quem liga é quem configura a empresa.

## UX Targets

- Cabe em 1280px sem rolagem horizontal da página; tabela larga rola dentro do bloco.
