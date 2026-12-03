---
id: modules-associacoes-pages-associacoes-entidadedossie-charter
page: /associacoes/mapa/{id}/dossie
component: Modules/Associacoes/Resources/js/Pages/Associacoes/EntidadeDossie.tsx
owner: wagner
related_us: [US-ASSOC-031]
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_prototype: "n/a (protótipo aprovado por [W] no canvas da plataforma: quadro PlatEntidadeDossie, no padrão do AssocDossie — fora do prototipo-ui)"
related_adrs: [93, 469, 470, 472]
alcance:
  rota: /associacoes/mapa/{id}/dossie
  rota_nome: associacoes.mapa.dossie
  permission: superadmin
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/mapa/{id}/dossie (DRAFT · dossiê da entidade)

> Nasce na US-ASSOC-031 (protótipo PlatEntidadeDossie). Casos: [`EntidadeDossie.casos.md`](EntidadeDossie.casos.md). A pesquisa de nível é guardada pela ADR 0477; esta tela só lê.

## Mission

Dar à plataforma, antes da entidade virar cliente, o argumento da conversa: o que ela já pode pedir com os documentos que tem, o que falta, e as leis que valem para ela — no mesmo Dossiê das associações.

## Goals — Features (faz)

- Cabeçalho do dossiê comum (`DossieCabecalho`) com etiquetas: situação na Receita, CNPJ desde, último contato, cliente ou não — UC-ENTDOS-00.
- Seis blocos (`DossieCartao`), cada um com a origem do dado: Prontidão, Documentos e liderança, Oportunidades mapeadas, Pesquisa de nível, Contatos, Leis que se aplicam — UC-ENTDOS-00, 02..06.
- Prontidão pelo catálogo de oportunidades e pelos prazos do MROSC (Lei 13.019/2014, art. 33, V, a: 1 ano Municípios, 2 DF, 3 Estados e União), com "a partir de dd/mm/aaaa" — UC-ENTDOS-02.
- "Levar para a conversa" copia um resumo em texto; "Baixar PDF (A4)" gera os mesmos blocos em DomPDF — UC-ENTDOS-07.
- Só o superadmin, só a linha do mapeamento da empresa da sessão — UC-ENTDOS-00, 01.
- Quando a entidade já é cliente (ficha com o mesmo CNPJ), aponta para o dossiê da associação.

## Non-Goals — Features (NÃO faz)

- ❌ Editar a entidade, os documentos, os contatos ou a pesquisa (ficam na ficha do mapeamento).
- ❌ Guardar a pesquisa de nível (ADR 0477, outra tela).
- ❌ Mostrar associadas ou dado de saúde.

## UX Targets

- Mesmo componente e estilo dos dossiês do paciente e da associação (`@/Components/shared/Dossie`); dois blocos por linha a partir de `lg`, um no celular.
- Bloco sem dado diz o próximo passo, nunca some nem quebra. Só tokens do Design System; layout só por primitivos (ADR 0253).

## Refs

- `Modules/Associacoes/Services/DossieDaEntidade.php` · `Modules/Associacoes/Http/Controllers/EntidadeDossieController.php` · `Modules/Associacoes/Resources/views/pdf/dossie-entidade.blade.php`
- ADR 0093 · ADR 0469 · ADR 0470 · ADR 0477
