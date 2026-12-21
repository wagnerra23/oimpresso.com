---
id: modules-captacao-pages-captacao-editais-charter
page: /captacao/editais
component: Modules/Captacao/Resources/js/Pages/Captacao/Editais.tsx
owner: wagner
status: draft
last_validated: "2026-12-18"
parent_module: Captacao
related_prototype: "n/a (herda PT-01 Lista; não há canvas da captação para esta tela — gerada ancorada no Design System)"
related_adrs: [93, 452, 504]
alcance:
  rota: /captacao/editais
  rota_nome: captacao.editais
  permission: superadmin
  menu_hook: Modules/Captacao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: captacao_module
tier: B
charter_version: 1
---

# Page Charter — /captacao/editais (DRAFT · catálogo comum de editais)

> Nasce na US-CAPT-013 (ADR 0504, onda 3), carimbada do PT-01 Lista por `criar-tela.mjs`.
> Casos: [`Editais.casos.md`](Editais.casos.md). Non-Goals e Anti-hooks além dos abaixo são de [W].

## Mission

A equipe da plataforma confere os editais que o robô achou nas páginas oficiais e só publica no catálogo comum o que é edital aberto para entidades.

## Goals — Features (faz)

- Fila "Para conferir" (padrão), Publicados e Recusados, com contagem; busca por título, órgão ou nº do edital — UC-EDITAI-01.
- Cada edital mostra prazo de inscrição, valor por projeto, de onde veio (robô e página, ou digitado) e o link do edital oficial.
- Conferir abre painel lateral com os campos que a Jana leu; publicar, recusar ou devolver à fila, guardando quem revisou e quando — UC-EDITAI-02.
- Edital digitado pela equipe entra publicado — UC-EDITAI-03.
- Painel "Páginas do robô": cadastrar página (endereço não repete), pausar e ver a última leitura e o último erro — UC-EDITAI-04.
- Só superadmin: o dono da empresa toma 403 e não vê a aba — UC-EDITAI-00, UC-EDITAI-05.

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar o catálogo para as empresas ou "Trazer para minhas fontes" — é a onda 4, na tela Fontes.
- ❌ Disparar a leitura do robô pela tela: a leitura é diária, pelo agendamento (`captacao:editais-ler`).
- ❌ Copiar editais de agregador privado (Alt Editais, Prosas) — ADR 0504 D5.
- ❌ Apagar edital ou página: recusar e pausar guardam o histórico e impedem que o robô traga de volta.

## UX Targets

- Cabe em 1280px sem scroll horizontal.
- Só tokens do Design System; datas e valores formatados em runtime.

## Refs

- ADR 0504 (D1, D3, D4) · ADR 0093 (exceção global) · PT-01 Lista · UI-0013 · molde: `Fontes.tsx`
