---
page: /gestao/painel
component: resources/js/Pages/Gestao/PainelDoDono.tsx
owner: wagner
status: draft
parent_module: Gestao
related_us: [US-ESS-016]
related_prototype: n/a (herda PT-04 Dashboard; segue o Padrão de Tela)
alcance:
  rota: /gestao/painel
  rota_nome: gestao.painel
  permission: por cartão (PainelDoDono::permitidos)
  menu_hook: app/Http/Middleware/AdminSidebarMenu.php (item Gestão)
  pacote: n/a (função `painel` ligada em /gestao/funcoes)
tier: B
charter_version: 1
---

# Page Charter — Gestao/PainelDoDono (DRAFT)

> Contrato de teste: [`PainelDoDono.casos.md`](PainelDoDono.casos.md). Regra de valor e de acesso fica no serviço
> (`app/Services/Gestao/`); a tela só mostra.

## Mission

Abrir o dia com o que espera a pessoa e como vai o mês.

## Goals — Features (faz)

- Uma lista só do que espera decisão
- Vendas contra os mesmos dias do mês anterior e a previsão pelo ritmo
- A receber, a pagar, o que mudou e os lançamentos que explicam
- Equipe hoje, marcação de ponto esquecida com a justificativa pronta
- Resumo da semana e do mês, sem IA
- Vendas e o que mudou no período escolhido, contra o anterior do mesmo tamanho
- Produção em aberto e em atraso de assistência, oficina e comunicação visual
- Cada pessoa escolhe e ordena os cartões que pode ver
- PT-BR em todo rótulo e mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não aprova nada
- ❌ Não mostra o motivo da licença de ninguém
- ❌ Não manda cartão sem permissão para o navegador

## Automation Anti-hooks

- ❌ Nenhum agente pode tirar o `business_id` de uma consulta de `app/Services/Gestao/` (ADR 0093).
- ❌ Nenhum agente pode ligar esta função em empresa cliente: quem liga é quem configura a empresa.

## UX Targets

- Cabe em 1280px sem rolagem horizontal da página; tabela larga rola dentro do bloco.
