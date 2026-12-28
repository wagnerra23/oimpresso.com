---
page: /gestao/comissao
component: resources/js/Pages/Gestao/Comissao.tsx
owner: wagner
status: draft
parent_module: Gestao
related_us: [US-ESS-016]
related_prototype: n/a (herda PT-04 Dashboard; segue o Padrão de Tela)
alcance:
  rota: /gestao/comissao
  rota_nome: gestao.comissao
  permission: "sales_representative.view (todos) · commission_agent.manage (fechar e regras) · sem permissão: a própria"
  menu_hook: app/Http/Middleware/AdminSidebarMenu.php (item Gestão)
  pacote: n/a (função `comissao` ligada em /gestao/funcoes)
tier: B
charter_version: 1
---

# Page Charter — Gestao/Comissao (DRAFT)

> Contrato de teste: [`Comissao.casos.md`](Comissao.casos.md). Regra de valor e de acesso fica no serviço
> (`app/Services/Gestao/`); a tela só mostra.

## Mission

Mostrar de onde sai a comissão de cada pessoa, venda a venda, e fechar o mês sem o valor mudar depois.

## Goals — Features (faz)

- Lista cada venda, com base, porcentagem e comissão; a soma das linhas é o total
- Fecha o mês e gera uma conta a pagar por pessoa, uma vez só
- Desconta no mês seguinte a devolução de venda já fechada
- Regras por produto, categoria, faixa, responsável de setor e parceiro
- Contestação e ajuste com motivo
- PT-BR em todo rótulo e mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não altera comissão de mês já fechado
- ❌ Não muda o relatório antigo de comissão
- ❌ Não paga: a conta a pagar segue o caminho normal

## Automation Anti-hooks

- ❌ Nenhum agente pode tirar o `business_id` de uma consulta de `app/Services/Gestao/` (ADR 0093).
- ❌ Nenhum agente pode ligar esta função em empresa cliente: quem liga é quem configura a empresa.

## UX Targets

- Cabe em 1280px sem rolagem horizontal da página; tabela larga rola dentro do bloco.
