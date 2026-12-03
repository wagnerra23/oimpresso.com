---
id: modules-captacao-pages-captacao-prestacao-charter
page: /captacao/prestacao
component: Modules/Captacao/Resources/js/Pages/Captacao/Prestacao.tsx
owner: wagner
status: live
last_validated: "2026-12-02"
smoke: "2026-12-02 — render prod OK (Chrome MCP, sessão WR2 Sistemas, https://oimpresso.com/captacao/prestacao): cabeçalho 'Prestação de contas', filtro de projeto, alertas deferidos carregados ('Nenhuma prestação de contas com prazo perto ou vencido') e estado vazio 'Cadastre um projeto antes de prestar contas.'; 0 erro no console. Deploy 46763474755: migration 2026_12_01_000002 DONE. Sem sessão = 302 -> login. Tela aprovada por [W] em 2026-12-02."
parent_module: Captacao
related_prototype: "n/a (herda PT-01 Lista; não há canvas Cowork da captação — gerada ancorada no Design System)"
related_adrs: [93, 358, 452]
alcance:
  rota: /captacao/prestacao
  rota_nome: captacao.prestacao
  permission: captacao.access
  menu_hook: Modules/Captacao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: captacao_module
tier: B
charter_version: 1
---

# Page Charter — /captacao/prestacao (LIVE · prestação de contas dos projetos)

> Nasce na US-CAPT-004 (ADR 0452, onda 4), no molde do PT-01 Lista de `criar-tela.mjs`.
> Casos: [`Prestacao.casos.md`](Prestacao.casos.md). Non-Goals e Anti-hooks além dos abaixo são de [W].

## Mission

Prestar contas de cada projeto como o MROSC (Lei 13.019/2014) pede: plano de trabalho, despesa com nota, comprovante e item do plano, resultado de cada meta e os dois relatórios em PDF, sem perder o prazo.

## Goals — Features (faz)

- Plano de trabalho do projeto: itens numerados com meta e valor previsto — UC-CAPTC-01.
- Resultado alcançado de cada meta, para o relatório de execução do objeto — UC-CAPTC-01, UC-CAPTC-08.
- Despesa só com nota, comprovante (arquivo no Arquivos) e item do plano, paga dentro do período de execução — UC-CAPTC-02.
- Previsto, executado e saldo por item, contra o dinheiro recebido; dupla prova — UC-CAPTC-06.
- Prazo do projeto ou 90 dias do fim da execução; alerta perto e atrasado; entrega para o alerta — UC-CAPTC-07.
- Relatório de execução do objeto e relatório de execução financeira em PDF — UC-CAPTC-08.
- Retirar despesa ou item com motivo em vez de apagar — UC-CAPTC-05.
- Tudo só da empresa da sessão; gravar exige `captacao.editar` — UC-CAPTC-03, UC-CAPTC-04.

## Non-Goals — Features (NÃO faz)

- ❌ Enviar a prestação de contas ao sistema do órgão (Transferegov, SIGEF, Salic) — ADR 0452, fora da decisão.
- ❌ Despesa virar título a pagar no Financeiro — o Financeiro ainda não tem porta pública para isso.
- ❌ Presença ligada à meta e painel do gabinete — US-ASSOC-011, no Modules/Associacoes.
- ❌ Apagar despesa, item do plano ou comprovante.

## UX Targets

- Cabe em 1280px sem scroll horizontal.
- Só tokens do Design System; valores e datas formatados em runtime.

## Refs

- ADR 0452 (D4, D6, D7) · PT-01 Lista · UI-0013 · molde: `Modules/Captacao/Resources/js/Pages/Captacao/Aportes.tsx`