---
id: requisitos-superadmin-dashboard-gap
tela: superadmin/Dashboard/Index (/superadmin)
prototipo: prototipo-ui/cowork/Wagner/superadmin-page.jsx
tela_viva: Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx
gerado_em: 2026-12-22
---

# GAP-SPEC — superadmin/Dashboard/Index

> **Reescrito em 2026-12-22:** [W] aprovou o desenho novo no protótipo e a tela viva recebeu, no mesmo PR, os blocos que têm dado (faixa de números, tendência, cadastros recentes). A tabela anterior está no histórico do git. "Paridade" abaixo é leitura de código mais conferência visual dos dois lados, não medição com sonda; a comparação medida de [`Dashboard-visual-comparison.md`](Dashboard-visual-comparison.md) é de 2026-11-16 e descreve os cards antigos.

> Charter: `Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.charter.md` (Non-Goals/Anti-hooks respeitados, nunca reabertos).

**Veredito:** paridade nos quatro blocos do contrato · só no protótipo os blocos sem query (`UC-SADASH-05`) · **2 itens a decidir**, os mesmos de antes (contagens no subtítulo; colunas extras dos cadastros).

| Parte | Estado no vivo | Ação |
|---|---|---|
| PageHeader — título | Mesmo título nos dois lados | Nada — paridade |
| PageHeader — subtítulo com contagens (negócios · pacotes ativos) | Subtítulo fixo "Visão geral da plataforma"; nenhuma contagem no cabeçalho | **Decidir.** O protótipo conta negócios e pacotes ativos no subtítulo; o vivo não. Construir ou rejeitar por escrito. |
| PageHeader — ações "Comunicador" / "Ver negócios" | Sem botões no cabeçalho; as abas do módulo levam às duas telas | Nada — mock/harness do protótipo (os botões trocam a view via `window.__selectRoute`) |
| Segmented de período + nota da janela (`superadmin.dashboard.periodo`) | 4 botões com `aria-pressed`, troca por partial reload, janela vinda do servidor | Nada — vivo à frente (janela real; no protótipo a data é fixa) |
| KPI "Novas assinaturas" | Célula da faixa única, nota "soma do valor contratado na janela" | Nada — paridade (a dívida de FONTE deste número está no charter §Pendências, REGRA MESTRE) |
| KPI "Novos cadastros" | Célula da faixa única | Nada — paridade |
| KPI "Sem assinatura" | Nota em cor de atenção só acima de zero | Nada — paridade |
| KPI "Receita recorrente (MRR)" | Nota conta ativas e canceladas em 30 dias, explica o zero e denuncia fonte indisponível | Nada — vivo à frente (o protótipo não simula fonte indisponível) |
| Bloco "Trial vira assinatura" (funil) | Não renderizado | Nada — Non-Goal do charter (Anti-hook "Não inventa número que o banco não tem" · `UC-SADASH-05`) |
| Bloco "Churn" (taxa + motivos) | Não renderizado; o total de canceladas aparece na nota do MRR | Nada — Non-Goal do charter (Anti-hook "Não inventa número que o banco não tem" · `UC-SADASH-05`) |
| Bloco "Receita por pacote" | Não renderizado | Nada — Non-Goal do charter (Anti-hook "Não inventa número que o banco não tem" · `UC-SADASH-05`) |
| Fila "Vencendo ou vencido" (com Cobrar / Converter / Ver assinatura) | Não existe na tela | Nada — decisão já registrada (RUNBOOK-dashboard §1, onda SA-O1b; charter §Pendências) |
| Tendência mensal (`superadmin.dashboard.tendencia`) | Barras com mês em português, último mês destacado, valor do último mês no cabeçalho; mês zerado sem barra | Nada — paridade (a dívida de FONTE das barras está no charter §Pendências, REGRA MESTRE) |
| Bloco "O que fazer primeiro" | Não existe na tela; a tendência ocupa a largura toda | Nada — mock/harness do protótipo (itens fixos; depende do funil e da fila, RUNBOOK-dashboard §1) |
| Cadastros recentes — tabela (`superadmin.dashboard.recentes`) | 5 linhas: negócio com número, situação em etiqueta, data | Nada — paridade |
| Cadastros recentes — colunas Dono · Pacote · MRR · cidade | O servidor manda só `id/nome/criado/assinatura` | **Decidir.** O protótipo desenha Dono, Pacote, MRR e cidade; o vivo não tem o dado. Construir ou rejeitar por escrito. |
| Cadastros recentes — header ("Ver todos" × contagem) | Link "Ver todos" para `/superadmin/business` | Nada — paridade |
| Estado carregando (KPIs · tendência · recentes) | Skeleton em cada bloco sob `<Deferred>` | Nada — vivo à frente (o protótipo não simula carga nesta vista) |
| Estado vazio (tendência · recentes) | Texto próprio nos dois blocos; série toda em zero dita no cabeçalho do gráfico | Nada — vivo à frente (o protótipo não tem vazio nesta vista) |

## Recibos de ausência
- `grep -nE 'negócios ·|pacotes ativos|description=.*MRR' Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx` → 0   (subtítulo sem contagens)
- `grep -nE 'Comunicador|Ver negócios|__selectRoute' Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx` → 0   (sem botões de ação no header)
- `grep -nE 'contra o mês|\+[0-9]' Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx` → 0   (sem variação % fixa no MRR)
- `grep -nE 'Trial vira|FUNIL|Funil|>[^<]*funil' Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx` → 0   (sem bloco funil; "funil" só no comentário :12)
- `grep -nE 'Churn|CHURN|>[^<]*churn' Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx` → 0   (sem bloco churn; "churn" só no comentário :12)
- `grep -nE 'Receita por pacote|receitaPorPacote|sa-rpp' Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx` → 0   (sem bloco receita por pacote)
- `grep -nE 'Vencendo|vencid|atraso|Cobrar|Converter' Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx` → 0   (sem fila de vencimento)
- `grep -nE 'fazer primeiro|sa-pend' Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx` → 0   (sem bloco "O que fazer primeiro")
- `grep -nE 'Dono|dono|cidade|>Pacote<|n\.pacote|n\.mrr' Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx` → 0   (recentes sem Dono/Pacote/MRR/cidade)
