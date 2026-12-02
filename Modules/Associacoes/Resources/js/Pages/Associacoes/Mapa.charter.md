---
id: modules-associacoes-pages-associacoes-mapa-charter
page: /associacoes/mapa
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.tsx
related_prototype: "n/a (prévia aprovada pelo [W] em 2026-12-02: dossie-agfesc.png)"
owner: wagner
status: draft
last_validated: "2026-12-02"
parent_module: Associacoes
related_adrs: [93, 451, 463]
alcance:
  rota: /associacoes/mapa
  rota_nome: associacoes.mapa
  permission: superadmin
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/mapa (DRAFT · mapeamento nacional e tarefas)

> Nasce do pedido do [W] em 2026-12-02 ("gerente de associações na parte admin, privado"). Casos: [`Mapa.casos.md`](Mapa.casos.md).

## Mission

Manter o mapeamento nacional de associações e grupos e as tarefas da rede, que vieram do artifact Gerente de Associações.

## Goals — Features (faz)

- Lista por UF com busca, liderança e situação do contato
- Tarefas por destino, marcar feito, concluídas no arquivo
- Importar o export (JSON) do Gerente

## Non-Goals — Features (NÃO faz)

- Não publica nada no site
- Não guarda o arquivo importado

## UX Targets

- PT-BR em todo label; nenhum dado pessoal de associada (ADR 0451 D5).
- Leitura em uma tela; abas em vez de páginas separadas.

## Refs

- `Modules/Associacoes/Http/Controllers/DossieController.php`, `RedePrivadaController.php`
- `Modules/Associacoes/Services/BibliotecaDeLeis.php`, `ImportarGerente.php`
