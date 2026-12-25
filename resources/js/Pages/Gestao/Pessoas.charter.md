---
page: /gestao/pessoas
component: resources/js/Pages/Gestao/Pessoas.tsx
owner: wagner
status: draft
parent_module: Gestao
related_us: [US-ESS-016]
related_prototype: n/a (lista em abas pelos componentes de Gestão, TabelaDaGestao; segue o DS)
alcance:
  rota: /gestao/pessoas
  rota_nome: gestao.pessoas
  permission: user.view (todas) · responsável do setor (a equipe) · a própria ficha
  menu_hook: app/Http/Middleware/AdminSidebarMenu.php (item Gestão)
  pacote: n/a (função `pessoas` ligada em /gestao/funcoes)
tier: B
charter_version: 1
---

# Page Charter — Gestao/Pessoas (DRAFT)

> Contrato de teste: [`Pessoas.casos.md`](Pessoas.casos.md). Regra de valor e de acesso fica no serviço
> (`app/Services/Gestao/`); a tela só mostra.

## Mission

Juntar num lugar os registros da pessoa e o que o gestor precisa decidir sobre a equipe.

## Goals — Features (faz)

- Setores com responsável e substituto; o responsável vê só a equipe dele
- Documento com vencimento, leitura com aceite, treinamento, avaliação, cargo e salário com histórico
- Listas de entrada e saída, reembolso e adiantamento com níveis de aprovação
- Férias do ano, venda de até um terço e coletivas
- O responsável do setor aprova licença e ajuste de ponto da equipe na própria tela
- Salário aberto ou mudado no cadastro fica anotado, com o antes e o depois
- Vagas, pesquisa anônima, rotatividade e cópia dos dados pessoais
- Anota quem leu dado de outra pessoa
- PT-BR em todo rótulo e mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não mostra salário a quem não tem essentials.view_all_payroll
- ❌ Não mostra quem respondeu a pesquisa, nem resultado com menos de cinco respostas
- ❌ Não apaga ponto, folha nem registro de trabalho

## Automation Anti-hooks

- ❌ Nenhum agente pode tirar o `business_id` de uma consulta de `app/Services/Gestao/` (ADR 0093).
- ❌ Nenhum agente pode ligar esta função em empresa cliente: quem liga é quem configura a empresa.

## UX Targets

- Cabe em 1280px sem rolagem horizontal da página; tabela larga rola dentro do bloco.
