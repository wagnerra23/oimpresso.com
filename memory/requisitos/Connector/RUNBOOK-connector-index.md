---
slug: connector-runbook-index
title: "Connector — Runbook da tela Conector (API)"
type: runbook
module: Connector
tela: Api/Index
owner: W
status: ativo
last_validated: "2026-12-22"
related_adrs:
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0180-sidebar-v3-5-grupos-ghosts-header'
  - '0093-multi-tenant-isolation-tier-0'
---

# RUNBOOK — Conector (API)

> **Estado:** migração Blade → Inertia concluída em 2026-10-05 (§12). Conferido contra o código em 2026-12-22, sem abrir a tela.
> **Fonte de design:** `prototipo-ui/cowork/Wagner/connector-page.jsx`
> O plano F1 de 2026-08-24 (flag, `connector:enable-v2`, mapa de paridade, Blade como fallback) não foi o caminho seguido e nada disso chegou a existir. O texto dele está no histórico do git deste arquivo.

## Estado final esperado

`/connector/client` abre `Modules/Connector/Resources/js/Pages/Api/Index.tsx` com os clients OAuth da empresa da sessão. Não há flag nem versão Blade.

## 1. Objetivo

Emitir credencial para um sistema externo, ver quem está usando e cortar o acesso. O contrato da tela está em [`Index.charter.md`](../../../Modules/Connector/Resources/js/Pages/Api/Index.charter.md) e em [`Index.casos.md`](../../../Modules/Connector/Resources/js/Pages/Api/Index.casos.md).

| Aba | Endereço | De onde vem o dado |
|---|---|---|
| Clients | `/connector/client` | `oauth_clients` dos usuários da empresa |
| Documentação | `?aba=docs` | rotas registradas, lidas na hora |
| Saúde | `?aba=saude` | histórico gravado pelo `connector:health` |
| Módulo | `?aba=modulo` | `config/config.php` e migrations do módulo |

## 2. Pré-condições

| # | Condição | Se faltar |
|---|---|---|
| 1 | Usuário `superadmin` | 403 |
| 2 | Módulo Connector instalado em `/modulos` | o item não aparece no menu |
| 3 | `APP_ENV` diferente de `demo` | aviso no lugar da lista; não emite credencial |

## 3. Passo a passo

**Emitir credencial**
1. Clique em **Criar API client** (ou tecle `N`) e dê um nome que identifique o sistema.
2. Copie o segredo na hora. O banco guarda só o hash e nenhuma tela mostra o valor de novo.
3. Entregue `client_id`, segredo e um usuário da empresa a quem integra. O token sai em `POST /oauth/token`.

**Cortar o acesso**
1. No menu da linha, veja quem usa a credencial.
2. Exclua. A confirmação cita quem perde o acesso; os tokens emitidos com ela são revogados na mesma transação.

**Segredo perdido ou vazado:** emita outra credencial, troque no sistema externo e só então exclua a antiga. Não existe rotação de segredo.

**Conferir a saúde:** `php artisan connector:health --detail`. O agendamento roda às 06:15 BRT com `--notify`.

## 4. Tokens CSS

Tokens semânticos do Design System, sem bundle próprio e sem cor crua.

## 5. Estados visuais

| Estado | Quando | O que aparece |
|---|---|---|
| lista | há clients | tabela de clients |
| vazio | empresa sem client | "Nenhuma credencial emitida ainda" |
| busca sem resultado | filtro não casa | "Nenhum client casa com" o termo |
| credencial nova | logo após criar | bloco com o segredo, uma única vez |
| demonstração | `APP_ENV=demo` | "Desligado na demonstração" |
| sem permissão | não é `superadmin` | 403 |

## 6. Responsividade

Alvo de 1280px sem rolagem horizontal, com o menu lateral aberto.

## 7. Atalhos

`N` abre a criação na aba Clients. ⌘K é global.

## 8. Contrato do componente

As props são montadas em `ClientController::index` e tipadas em `Api/Index.tsx`: `clients`, `is_demo`, `endpoints_count`, `endpoints`, `modulo`, `saude` e `credencial`. O layout é `AppShellV2`. As abas ficam em `_components/ConnectorAbas.tsx` e o drawer de uso em `_components/QuemUsa.tsx`.

## 9. Conferência antes de mergear mudança na tela

- [ ] `Index.casos.md` atualizado e casos citados por teste
- [ ] `ApiClientsPanelTest.php` e `ClientControllerBaselineTest.php` verdes na lane `connector-pest.yml`
- [ ] nenhuma rota devolve o segredo
- [ ] screenshot da tela depois do deploy

## 10. Pegadinhas

1. **Empresa do client.** `oauth_clients` não tem `business_id`; o filtro vem do JOIN com `users`. Sem ele, uma empresa vê o client de outra ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)).
2. **Client sem dono não aparece.** O mesmo JOIN esconde da lista o client com `user_id` nulo.
3. **Segredo só no flash.** `connector_credencial` vale para uma requisição. Recarregar a página perde o valor.
4. **`create`, `show` e `edit` redirecionam** para a lista. Criar é um diálogo na própria tela.
5. **O segredo com hash não atrapalha o desktop.** Ele manda o texto puro e o Passport confere contra o hash.

## 11. ADR de origem

- [ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md) — processo MWART canônico
- [ADR 0180](../../decisions/0180-sidebar-v3-5-grupos-ghosts-header.md) — sidebar v3 (item + ghosts)
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — multi-tenant Tier 0
- [CHARTER-rest-api-external.md](CHARTER-rest-api-external.md) — contrato do módulo

## 12. Registro da F5 — 2026-10-05

- A tela saiu pela trilha do playbook Connector (threads 01–06), não pela flag desta F1: desde a
  thread 04 (2026-10-01, #8354) `ClientController::index` responde **só** Inertia `Api/Index`,
  sem fallback. A Blade `clients/index.blade.php` ficou sem nenhuma rota que a renderizasse a
  partir daí.
- [W] aprovou o screenshot em produção ([W2]) em 2026-10-05, depois do ajuste de espaçamento
  (#8677). Na thread 06 saíram a Blade, `layouts/master.blade.php`, o `app.scss` vazio, o
  `ConnectorController` (4 views fantasma) e a rota `GET /connector/api`.
- O item do DoD "Blade removido só após 30d sem incidente" pressupunha a Blade como fallback atrás
  de flag. Esse fallback nunca existiu nesta trilha, então a espera de 30d não protegia nada; a
  remoção foi decidida pelo [W] no [W2].
