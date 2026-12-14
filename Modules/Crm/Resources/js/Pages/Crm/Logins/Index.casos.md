---
id: modules-crm-pages-crm-logins-index-casos
casos: Crm · Login de contatos · /crm/all-contacts-login
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela lista credenciais de acesso ao portal do contato. Errar o escopo expõe login de outro negócio ou da equipe; errar as props vaza hash de senha para o browser.
owner: wagner
last_run: "2026-12-14"
last_run_nota: "2026-12-14 onda F-backend: editar o login numa gaveta com rota JSON (UC-CRMLOG-07/08). 2026-12-14 onda F de usabilidade (só apresentação): molde de Leads (filtros recolhíveis com contador, cartão \"x de y\", busca na barra, Confortável/Compacto), vazio com \"Limpar filtros\", carga adiada com \"Tentar de novo\". Nenhuma prop, rota ou consulta mudou. 2026-11-25 CRM-10/11: cabeçalho único do CRM (título, contexto, selo, Adicionar lead) e barra de abas — nenhum UC muda de comportamento; UCs relidos contra o diff. 2026-11-25 CRM-03: gavetas, janelas e menus montam no .cockpit (prop container) — nenhum UC muda de comportamento; UCs relidos contra o diff."
last_run_ci: "_pendente_ — o trio nasce na thread Crm/16. O veredito por UC entra no manifesto quando a lane verticais-pest rodar; até lá o Status é 🧪."
---

# Casos de Uso & Aceite — Crm · Login de contatos (`/crm/all-contacts-login`)

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10558). Nada do
> comportamento coberto pelos UCs mudou. Lane `PHP / Pest (Verticais · MySQL)` disparada no branch, run
> [42224015385](https://github.com/wagnerra23/oimpresso.com/actions/runs/42224015385): `CrmLoginsContratoTest` 5 testes, 29 asserções, 0 skipped (verde).

> **Âncora:** o [charter](Index.charter.md) (Goals e Anti-hooks), a permissão que a Blade já exigia
> (`crm.access_contact_login`) e a D3 de [W] (portal do contato no escopo). Os UCs não derivam do `.tsx`.

---

## UC-CRMLOG-01 · Com a flag, a lista responde em Inertia; sem ela, a Blade · `must`

**Dado** que tenho `crm.access_contact_login`
**Quando** abro `/crm/all-contacts-login` com a flag `useV2CrmLogins` ligada
**Então** recebo Inertia `Crm/Logins/Index` — e com a flag desligada, ou com `?classico=1`,
recebo a view `crm::contact_login.all_contacts_login`.

Status: 🧪

---

## UC-CRMLOG-02 · Só logins de contato do meu negócio · `must` `[T0]`

**Dado** um login de contato no meu negócio, outro no negócio vizinho e um usuário da equipe
**Quando** abro a lista
**Então** vejo só o login de contato do meu negócio.

Status: 🧪

---

## UC-CRMLOG-03 · A senha nunca chega à tela · `must` `[T0]`

**Dado** um login de contato com senha gravada
**Quando** a tela pede a lista
**Então** nenhuma linha traz `password` nem `remember_token`.

Status: 🧪

---

## UC-CRMLOG-04 · Sem a permissão de login de contatos é barrado · `must`

**Dado** que não tenho `crm.access_contact_login`
**Quando** abro `/crm/all-contacts-login`
**Então** recebo 403.

Status: 🧪

---

## UC-CRMLOG-05 · Filtro por contato e busca por nome ou usuário · `should`

**Dado** logins de dois contatos do meu negócio
**Quando** filtro por um contato, ou busco pelo usuário do outro
**Então** a lista mostra só o login correspondente.

Status: 🧪

---

## UC-CRMLOG-06 · Lista vazia diz o próximo passo · `should`

**Dado** filtros ligados (contato e/ou busca) e nenhum login
**Quando** a lista volta vazia
**Então** a tela diz quantos filtros estão ligados e oferece "Limpar filtros", que volta à mesma rota sem eles ·
**Sem** filtro, o vazio explica que nenhum contato tem login e manda usar "Adicionar".

Status: 🧪 — `tests/js/crm-onda-f-usabilidade.test.tsx` verde no vitest local em 2026-12-14 (13/13); o veredito do CI entra no manifesto quando o job Frontend rodar no PR.

---

## UC-CRMLOG-07 · Editar o login numa gaveta, sem sair da lista · `must` `[T0]`

**Dado** um login de contato do meu negócio e outro do negócio vizinho
**Quando** clico em "Editar login" na linha e salvo a gaveta
**Então** a gaveta abre com os dados do login (sem senha nem token) lidos de `GET /crm/contact-login/{id}/dados`,
grava por `PATCH` na mesma rota e a lista recarrega · senha só muda se eu digitar uma nova (com confirmação) ·
comissão não aparece na gaveta (percentual de comissão segue no modal da Blade) ·
**e** o login do vizinho, ou um usuário da equipe, devolve 404 e não muda.

Status: 🧪 — onda F-backend 2026-12-14; `CrmLoginsContratoTest` (lane Verticais) dá o veredito no CI.

---

## UC-CRMLOG-08 · A gaveta respeita a permissão e valida o que grava · `must`

**Dado** que não tenho `crm.access_contact_login`
**Quando** peço ou gravo a gaveta
**Então** recebo 403 · **e**, com a permissão, nome vazio ou usuário curto devolvem 422 com o erro ligado ao campo.

Status: 🧪 — onda F-backend 2026-12-14; `CrmLoginsContratoTest`.
