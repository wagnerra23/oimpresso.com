---
id: modules-associacoes-pages-associacoes-dossie-charter
page: /associacoes/{id}/dossie
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.tsx
related_prototype: "n/a (canvas aprovado por [W] no artifact Associação: quadro AssocDossie, US-ASSOC-032 — fora do prototipo-ui; prévia anterior: dossie-agfesc.png)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_adrs: [93, 451, 463, 470, 477]
related_us: [US-ASSOC-032]
alcance:
  rota: /associacoes/{id}/dossie
  rota_nome: associacoes.dossie
  permission: associacoes.access
  menu_hook: n/a (abre pela ficha da associação — o id vai na URL)
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/{id}/dossie (DRAFT · dossiê privado da associação)

> Nasce do pedido do [W] em 2026-12-02 ("gerente de associações na parte admin, privado"). Casos: [`Dossie.casos.md`](Dossie.casos.md).

## Mission

Mostrar numa tela tudo o que a rede sabe de uma associação: leis que valem para ela, verbas que já pode pedir, documentos, projetos e emendas, e a parte interna.

## Goals — Features (faz)

- Aba Retrato (canvas AssocDossie): cabeçalho com etiquetas (situação, CNPJ desde, documentos faltando, certidões a vencer), faixa "Para que serve" e seis blocos com a origem do dado — Prontidão, Documentos e diretoria, Projetos e emendas, Finanças da associação, Assembleias, Leis — feitos com o `Dossie` comum (US-ASSOC-023) — UC-ASSOCX-00
- "Baixar PDF (A4)" pela impressão do navegador, com os mesmos blocos
- Abas de detalhe: Leis, Verbas possíveis, Documentos e certidões, Projetos e emendas, Interno
- Prazos do MROSC (Lei 13.019, art. 33, V, a: Município 1 ano, DF 2, Estado e União 3) e prontidão das oportunidades — UC-ASSOCX-01
- Plano da associação (sem plano, Associação, Premium) definido pelo administrador
- Administrador do sistema abre todas; associação Premium abre só a dela; Interno só o administrador
- "Do Gerente de Associações": com a ficha ligada ao mapeamento da plataforma, blocos de liderança, oportunidades e pesquisa de nível (todos) e contatos e anotações internas (só superadmin), com a origem "Gerente de Associações (plataforma)" — UC-ASSOCX-03, UC-ASSOCX-04

## Non-Goals — Features (NÃO faz)

- Não edita documentos (ficam na ficha)
- Não mostra associadas nem dado de saúde (só a contagem de ativas)
- Não mostra à associação prioridade, decisão, histórico de contatos nem observações internas da plataforma (`obs`/`obsContato`)
- Não compartilha com parceiro por link (o botão do canvas fica para quando existir link público do dossiê)

## UX Targets

- PT-BR em todo label; nenhum dado pessoal de associada (ADR 0451 D5).
- Leitura em uma tela; abas em vez de páginas separadas.

## Refs

- `Modules/Associacoes/Http/Controllers/DossieController.php`, `RedePrivadaController.php`
- `Modules/Associacoes/Services/BibliotecaDeLeis.php`, `ImportarGerente.php`, `GerenteNoDossie.php`

## Alcance — notas

- Permissão: a rota passa pelo AssociacoesLiberado (associacoes.access); o DossieController ainda exige superadmin ou associação com plano premium (abort 403).
