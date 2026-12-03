---
id: modules-captacao-pages-captacao-projeto-charter
page: /captacao/projetos/{id}
component: Modules/Captacao/Resources/js/Pages/Captacao/Projeto.tsx
owner: wagner
related_us: [US-CAPT-009, US-CAPT-010, US-CAPT-011]
status: draft
last_validated: "2026-12-02"
parent_module: Captacao
related_prototype: "n/a (canvas aprovado por [W] em 2026-12-02 no artifact Associação: quadros CaptProjeto, CaptExigencias e CaptAnexar — fora do prototipo-ui)"
related_adrs: [93, 358, 452, 470, 478]
alcance:
  rota: /captacao/projetos/{id}
  rota_nome: captacao.projetos.show
  permission: captacao.access
  menu_hook: Modules/Captacao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: captacao_module
tier: B
charter_version: 1
---

# Page Charter — /captacao/projetos/{id} (DRAFT · gestão do projeto)

> Nasce na ADR 0470 (gestão dos projetos dentro da Captação). Casos: [`Projeto.casos.md`](Projeto.casos.md).
> Non-Goals e Anti-hooks além dos abaixo são de [W].

## Mission

Tocar um projeto de captação do edital à prestação de contas: o que falta fazer, até quando, quem faz e quais documentos o edital pede.

## Goals — Features (faz)

- Cabeçalho com situação, valores, instrumento do MROSC e as datas que importam (inscrição, execução, prestação) — UC-CAPTG-00.
- Barra de progresso: etapas concluídas + exigências atendidas sobre o total — UC-CAPTG-05.
- Próximo prazo, urgente até 7 dias ou vencido — UC-CAPTG-08.
- Aba Etapas: cronograma com responsável (contato da empresa), prazo, concluir/reabrir e reordenar — UC-CAPTG-01, UC-CAPTG-02, UC-CAPTG-03.
- Aba Exigências: checklist do edital, obrigatória ou não, com documento anexado (Modules/Arquivos) — UC-CAPTG-04.
- Painel "Anexar documento à exigência" (canvas CaptAnexar): lista das exigências para trocar sem fechar, "Gerar pelo modelo" (art. 39) ou "Enviar arquivo pronto", "Marcar como atendida" — UC-CAPTG-14.
- Aba Prestação: leva à prestação de contas já filtrada pelo projeto — UC-CAPTG-00.
- Tecnologia paga pelo edital: rubrica com o valor só da tabela aprovada × meses, proposta em PDF; se já está no plano de trabalho, a tela mostra e não oferece incluir de novo — UC-CAPTG-11 (ADR 0478 · US-CAPT-010).
- Nenhum valor fora da tabela: rubrica marcada por coluna própria; o item comum do plano de trabalho é recusado se a descrição, reduzida às letras (NFKC, sem acento, homóglifos cirílicos/gregos/armênios, "ı", dígitos e "|" no lugar de letras, I e l como a mesma letra), contiver "rubrica de tecnologia" ou citar "VivaFibro"; a proposta recalcula — UC-CAPTG-12.
- Prévia e inclusão só para quem edita (403); projeto de outra empresa 404 — UC-CAPTG-13.
- Só a empresa da sessão; gravar exige `captacao.editar` — UC-CAPTG-06, UC-CAPTG-07.
- Breadcrumb de volta para a lista de projetos.

## Non-Goals — Features (NÃO faz)

- ❌ Refazer a prestação de contas aqui (a tela `/captacao/prestacao` continua a dona).
- ❌ Apagar etapa ou exigência (fora do escopo desta onda).
- ❌ Tarefas com usuário do sistema: o responsável é contato, como o líder.

## UX Targets

- Cabe em 1280px sem scroll horizontal. Só tokens do Design System; abas pelo componente compartilhado.

## Refs

- ADR 0452 · ADR 0470 · molde: `Prestacao.tsx`