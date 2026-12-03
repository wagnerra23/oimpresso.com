---
id: modules-associacoes-pages-associacoes-entidade-charter
page: /associacoes/mapa/{id}
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Entidade.tsx
related_prototype: "n/a (canvas aprovado por [W] em 2026-12-02 no artifact Associação: quadros PlatEntidadeFicha, PlatEntidadePesquisa e PlatEntidadeAtivar — fora do prototipo-ui)"
owner: wagner
related_us: [US-ASSOC-030]
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_adrs: [93, 358, 463, 464, 469, 472]
alcance:
  rota: /associacoes/mapa/{id}
  rota_nome: associacoes.mapa.entidade
  permission: superadmin
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/mapa/{id} (DRAFT · ficha da entidade)

> Nasce na ADR 0477 (canvas aprovado). Abas em rotas próprias: `/pesquisa`, `/documentos`, `/contatos`, `/ativar` (a do Dossiê é tela própria). Casos: [`Entidade.casos.md`](Entidade.casos.md).

## Mission

Dar ao administrador da plataforma tudo o que se sabe de uma entidade mapeada, registrar a pesquisa e o contato, e transformá-la em cliente quando for a hora.

## Goals — Features (faz)

- Dados editáveis (CNPJ, abertura, cidade, liderança, tipo, fonte, homens), último contato e próximo passo, oportunidades anotadas, histórico — UC-ENT-02, UC-ENT-03.
- A conta da prioridade item por item, posição na fila, descartar / "não contatar" / voltar à fila — UC-ENT-05.
- Pesquisa de nível: checklist de 9 itens do nível 1 (mais níveis 2 e 3), resultado "Nível N · X de 9", data da pesquisa e alcance pelo MROSC ("Estado e União a partir de dd/mm/aaaa") — UC-ENT-04.
- Documentos por link (nome, tipo, validade) — UC-ENT-03.
- Ativar como cliente: confirmação antes, empresa criada pelo `EmpresaDaAssociacao` (caminho único), ficha e anotações copiadas, idempotente — UC-ENT-06, UC-ENT-07.
- Só o superadmin; entidade de outra empresa responde 404 — UC-ENT-00, UC-ENT-01.
- Migração do Gerente (`associacoes:completar-dossies`, simulação por padrão): `interno` legado no formato da ficha sem apagar o legado, fichas de associação ligadas ao mapa, relatório de leis — UC-ENT-08, UC-ENT-09, UC-ENT-10, UC-ENT-11; import da pesquisa com próximo passo e presidente/contato — UC-ENT-12.

## Non-Goals — Features (NÃO faz)

- ❌ Upload de arquivo (documento é link; o Modules/Arquivos só tem padrão para a associação já cadastrada).
- ❌ Enviar o e-mail de convite (a presidente entra pelo "Esqueci minha senha").
- ❌ O Dossiê da entidade (tela própria, outra US).

## UX Targets

- Cabe em 1280px sem scroll horizontal; abas pelo `PageHeaderTabs`; breadcrumb Plataforma › Entidades › entidade. Só tokens do Design System; nota ≥ 9,75 contra o canvas.
- PT-BR em todo label; dado interno nunca vai para o site.

## Refs

- `Modules/Associacoes/Http/Controllers/RedePrivadaController.php`
- `Modules/Associacoes/Services/EntidadesDaPlataforma.php`, `PesquisaDeNivel.php`, `AlcanceMrosc.php`, `AtivarEntidade.php`, `EmpresaDaAssociacao.php`, `CompletarDossies.php`
- `Modules/Associacoes/Console/CompletarDossiesCommand.php`
- ADR 0477 · ADR 0464 · ADR 0469
