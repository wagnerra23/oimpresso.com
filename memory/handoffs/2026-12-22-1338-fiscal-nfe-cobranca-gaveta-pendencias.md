---
date: "2026-12-22"
time: "13:38 BRT"
slug: fiscal-nfe-cobranca-gaveta-pendencias
tldr: "Tela /fiscal/nfe: situação de nota cancelada/inutilizada (#12920), botões Eventos e Enviar p/ contabilidade (#12753) e 'hoje' nas vendas (#12850) estão no main. A seção Cobrança da gaveta (#12972) está aberta, esperando a aprovação do [W] (toca Modules/Financeiro). Faltam os smokes em produção e as tarefas de follow-up abaixo."
decided_by: [F]
cycle: null
prs: [12972, 12920, 12753, 12850]
us: []                    # casos da tela: UC-FNFE-03, UC-FNFE-94, UC-FNFE-95, UC-FNFE-96, UC-SIDX-17
next_steps:
  - "#12972 (Cobrança na gaveta): esperar a aprovação do [W]; o Auto-fix está ligado. Não mergear sem o OK do usuário"
  - "Smoke em produção, só leitura, biz=1: inutilizadas sem 'ação' e total batendo com o topo (#12920); 'Abrir a venda' abrindo na aba Fiscal; Eventos e Enviar p/ contabilidade (#12753) sem disparar o e-mail ao contador"
  - "Depois do deploy do #12972: conferir número, vencimento e valor da Cobrança contra o Financeiro"
  - "Os 11 PRs do 'hoje' em UTC (#12921 a #12931) estão FECHADOS sem merge; conferir quem fechou e por quê antes de qualquer coisa"
related_adrs: ["0130-handoff-append-only-mcp-first", "0435-fluxos-por-modelo-porte-atividade"]
---

# Handoff 2026-12-22 13:38 BRT — /fiscal/nfe: Cobrança na gaveta aberta, smokes pendentes

## TL;DR

O que estava pendente na lista de NF-e e na gaveta foi para o main, menos a seção **Cobrança** ([#12972](https://github.com/wagnerra23/oimpresso.com/pull/12972)), que espera a aprovação do [W] porque o contrato `CobrancaDasVendas` (Modules/Financeiro) passou a devolver o `vencimento`. Nada foi conferido em produção depois desses merges.

## O que entrou nesta sessão

| PR | Estado | Conteúdo |
|---|---|---|
| [#12920](https://github.com/wagnerra23/oimpresso.com/pull/12920) | no main | nota cancelada/inutilizada mostra a própria situação (lista e gaveta), "ação" segue `STATUS_REQUER_ACAO`; "Abrir a venda" da Jana sugere abre na aba Fiscal (`/sells?open=ID&aba=fiscal`) |
| [#12753](https://github.com/wagnerra23/oimpresso.com/pull/12753) | no main | botões Eventos e Enviar p/ contabilidade (UC-FNFE-94) |
| [#12850](https://github.com/wagnerra23/oimpresso.com/pull/12850) | no main | "hoje" no fuso do Brasil nas telas de Vendas |
| [#12972](https://github.com/wagnerra23/oimpresso.com/pull/12972) | **aberto** | seção Cobrança na gaveta (UC-FNFE-96), entre Itens e Eventos SEFAZ, pelo contrato `CobrancaDasVendas`; quem não vê contas a receber lê só "restrita" |

Checks do #12972 que falham e **não são do PR**: E2E U2-01 (o #12958 fez `/plataforma/clientes` redirecionar para `/superadmin/business`; os PRs abertos #12976, #12978 e #12979 já mexem nesse teste). Os testes do Financeiro (`Onda9ResumirMesTest`, `DrawerCoworkV21CanonAlignTest`) foram corrigidos no PR com a mesma mudança do #12968, que já entrou no main.

## Pendências da tela /fiscal/nfe

Inventário: `memory/requisitos/Fiscal/nfe-visual-comparison.md`.

- **Coluna Prazo**: não comparada. A biz=1 não tinha nota com prazo aberto; precisa de nota emitida nas últimas 24 h.
- **Gaveta, seção Etapa**: bloqueada. A NF-e não tem etapas no sistema (ADR 0435).
- **Gaveta, Arquivos · E-mails**: não há registro de e-mail por nota; baixar XML/DANFE pela gaveta é Non-Goal do charter.

## Tarefas propostas (cartões no app, ninguém iniciou)

- "Situação certa das notas no painel /fiscal": `NotasUnifiedService` manda só o `cstat`, então no Cockpit a cancelada sai como autorizada e 709/716/781 não entram em "Pra resolver hoje". Reaproveitar `sefazPill`/`notaRecusada`/`situacaoFinal` de `fiscal-helpers.ts`.
- "Pôr no CI 4 testes da Comunicação Visual".
- Suspeita, não testada: editar uma OS na Oficina adianta as horas em 3h (cartão aberto pela sessão do "hoje").

Não pedidos ainda: `NotaDrawerV2` (Cockpit) usa o dicionário antigo de códigos; causa do 781 em nota modelo 55; T19/T20 do E2E falham no main.

## Cuidados para quem continuar

- Worktrees desta sessão: `.claude/worktrees/fiscal-jana`, `fiscal-cobranca`, `handoff-fiscal` (e `fiscal-contabil`, livre). Todas têm junction `node_modules`. **Remover a junction antes de `git worktree remove`** (proibições, pegadinha da junction).
- PRs em `.github/` ou `Modules/Financeiro|NfeBrasil/` pedem aprovação de wagnerra23 (CODEOWNERS).
- O BRL scan acusa valor literal até em teste: montar o esperado com `brl()`.
- Testes de tela entram no CI só se o arquivo estiver listado no workflow; preferir arquivo que já roda.

## Estado MCP no momento do fechamento

O servidor MCP `oimpresso` recusou a autenticação (HTTP 401) nesta sessão: `cycles-active`, `my-work`, `sessions-recent` e `decisions-search` não rodaram. Estado dos PRs lido pelo `gh` às 13:38 BRT.
