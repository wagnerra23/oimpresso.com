---
date: "2026-12-22"
time: "11:29 BRT"
slug: venda-v3-entregador-parcelas-pendencias
tldr: "Venda V3: entregador (#12874), categoria no F3 (#12697) e plano de parcelas (#12891) estão no main. Falta o smoke em produção (biz=1, dois temas), a decisão do [L] sobre GTIN/EAN no cadastro e a limpeza da máquina."
decided_by: [L, W]
cycle: null
prs: [12874, 12697, 12891, 12885]
us: []
next_steps:
  - "Smoke em produção, biz=1 e nunca biz=4, temas claro e escuro, de tudo o que entrou na V3"
  - "[L] decide GTIN/EAN e código de fábrica no cadastro; depois tirar o botão 'Procurar na lista'"
  - "Tirar a parte das parcelas da mensagem enviada à Maiara (já está no #12891)"
  - "Limpar a máquina: atalho do launch.json, worktree v3-igualar, pastas vazias e refs/tmp/main-*"
---

# 2026-12-22 11:29 BRT — Venda V3: entregador e parcelas no main, pendências

## Estado MCP no momento do fechamento

Não consultado: o servidor MCP do oimpresso recusou o token nesta sessão (HTTP 401). Cycle, tasks e ADRs do intervalo não foram conferidos nem alterados. O estado dos PRs foi conferido pelo `gh` em 2026-12-22.

## O que aconteceu

Sessão do [L], dono da tela `/sells/create-v3` segundo o charter. Começou com a triagem protótipo × produção (`prototipo-ui/cowork/Wagner/venda-v3.jsx` × `resources/js/Pages/Sells/CreateV3.tsx`) e seguiu pela fila de ligações, com um PR por operação.

- **#12874** (mergeado em 2026-12-21): o entregador escolhido na entrega grava em `delivery_person` da venda, só usuário da própria empresa (UC-V435). Usuário que saiu da lista continua aparecendo na edição como "Usuário fora da lista".
- **#12697** (mergeado em 2026-12-21): o F3 mostra a categoria do cadastro (UC-V426). A outra sessão resolveu o conflito antes do meu envio; o meu foi descartado.
- **#12891** (outra sessão, mergeado em 2026-12-22): o plano de parcelas grava um título por parcela, com forma e conta de destino (UC-V436, tabela `sell_parcelas`). A revisão do [L] achou um caso em que o cliente ficava devendo a mais (pagar a 2ª parcela no Financeiro e depois a 1ª pela venda); a outra sessão corrigiu e a conta foi refeita à mão contra o código novo. Esta sessão só enviou resoluções de conflito em arquivo gerado (`_STATUS-GENERATED.md` de Sells e de Officeimpresso, `SUPERFICIE.md` do Financeiro), sem código.
- **#12885** (mergeado em 2026-12-21): consertou o T19 (Reparo) e o T20 (Financeiro) do E2E, que falhavam no main e deixavam vermelhos os PRs da V3.

## Persistência

Git, pelos quatro PRs acima. Nenhum dado de produção foi alterado por esta sessão.

## Para retomar

1. Smoke em produção (biz=1, nunca biz=4), temas claro e escuro: entregador gravando; categoria no F3; venda a prazo em 3 parcelas gerando os títulos no Financeiro com forma e conta; pagamento depois da venda abatendo as parcelas na ordem. Medir, não olhar.
2. GTIN/EAN e código de fábrica no cadastro: decisão do [L]. Depois dela, tirar o "Procurar na lista" e manter só o "Consultar produto" (F3).
3. Garantia (Lançar): adiada pelo [L]. Só começar se ele pedir.
4. A NF-e ler os dados de transporte da venda: trabalho fiscal, separado da V3.
5. Limpeza da máquina do [L]:
   - tirar o atalho `v3-igualar-preview` de `.claude/launch.json` do checkout principal;
   - remover o worktree `.claude/worktrees/v3-igualar` (preview na pasta `.harness/`), apagando antes a junction `node_modules` pelo PowerShell e conferindo que o `node_modules` do checkout principal continua cheio;
   - apagar as pastas vazias de worktree `fix-12713`, `fix-12697`, `fix-12697b`, `fix-12735`, `fix-12728`, `fix-12728b`, `fix-12799`, `fix-12799b`, `fix-12749` (se existir) e `fix-12891c`;
   - apagar os refs `refs/tmp/main-*`.

Regras que valem para a próxima sessão: o [L] vê a tela no preview local antes de o PR ser aberto; um PR por operação; valor e estoque pedem dupla prova, antes e depois e aprovação do [W]; não editar `Create.tsx`, `SellPosController@create` nem componente compartilhado com o Create. A máquina do [L] estava com o processador em 100%: vitest com `--maxWorkers=2`.

## Lição

Antes de construir uma ligação pedida, procurar PR aberto de outra sessão no mesmo assunto. O "conta de destino e tipo de pagamento das parcelas" já estava no #12891, e a revisão dele rendeu mais do que construir de novo.
