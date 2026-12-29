---
id: modules-crm-pages-crm-campanhas-index-casos
casos: Crm · Campanhas · /crm/campaigns
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: campanhas carregam os destinatários de SMS e e-mail de um negócio. Errar o escopo mostra campanha de outro negócio ou de colega; errar o desvio Inertia × DataTables entrega JSON cru no lugar da tela; renderizar o corpo como HTML abre script gravado por quem cria a campanha.
owner: wagner
last_run: "2026-12-24"
last_run_nota: "2026-12-24: quem pediu para não receber fica fora do envio (só servidor). 2026-12-14 onda F-backend: excluir e enviar com confirmação, ordenar por situação (UC-CRMCAM-09/10/11). 2026-12-14 onda F de usabilidade (só apresentação): molde de Leads, coluna \"Ação\" do protótipo (ver, editar, ir à tela clássica), selos no tom do CRM, gaveta CrmGaveta, vazio que diz o próximo passo, carga adiada com \"Tentar de novo\". Nenhuma prop mudou; enviar e excluir seguem na tela clássica. 2026-11-26 a pilha do inventário (CRM-03 + CRM-10/11) entra junta no main; a tela só junta os imports dos dois lados (CrmCabecalho e useCockpit), nenhum UC muda — UCs relidos contra o diff. 2026-11-25 CRM-10/11: cabeçalho único do CRM (título, contexto, selo, Adicionar lead) e barra de abas — nenhum UC muda de comportamento; UCs relidos contra o diff. Também 2026-11-25 CRM-03: portais no .cockpit, nenhum UC muda. Antes: 2026-10-13 thread Crm/11 F3: trio nasce; os testes moram em Modules/Crm/Tests/Feature/CrmCampanhasContratoTest.php (lane verticais-pest)."
last_run_ci: "_pendente_ — o veredito por UC entra no manifesto quando a lane verticais-pest rodar; até lá o Status é 🧪."
---

# Casos de Uso & Aceite — Crm · Campanhas (`/crm/campaigns`)

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10558). Nada do
> comportamento coberto pelos UCs mudou. Lane `PHP / Pest (Verticais · MySQL)` disparada no branch, run
> [42224015385](https://github.com/wagnerra23/oimpresso.com/actions/runs/42224015385): `CrmCampanhasContratoTest` 7 testes, 36 asserções, 0 skipped (verde).

> **Âncora:** o [charter](Index.charter.md), o `memory/requisitos/Crm/RUNBOOK-campanhas.md` (§2-6) e a
> paridade `campanhas-parity.md` (linhas 1-15). Os UCs não derivam do `.tsx`.

---

## UC-CRMCAM-01 · A flag decide entre a Blade e a tela React · `must`

**Dado** que tenho `crm.access_all_campaigns`
**Quando** abro `/crm/campaigns` com a flag `useV2CrmCampanhas` desligada
**Então** recebo a view `crm::campaign.index` **E** com a flag ligada recebo Inertia `Crm/Campanhas/Index`.

Status: 🧪

---

## UC-CRMCAM-02 · Visita Inertia não vira JSON do DataTables · `must`

**Dado** que o browser manda `X-Inertia` e `X-Requested-With` juntos
**Quando** a tela pede a lista
**Então** recebe a prop `campanhas` — e um ajax **sem** `X-Inertia` (o da tela clássica) continua
recebendo o JSON do DataTables.

Status: 🧪

---

## UC-CRMCAM-03 · Campanha de outro negócio não aparece · `must` `[T0]`

**Dado** uma campanha no meu negócio e outra em outro negócio
**Quando** abro a lista
**Então** vejo a minha e não vejo a do outro negócio.

Status: 🧪

---

## UC-CRMCAM-04 · Quem só vê as próprias vê só as que criou · `must`

**Dado** que tenho só `crm.access_own_campaigns`
**Quando** abro a lista
**Então** vejo as campanhas criadas por mim e não as do colega.

Status: 🧪

---

## UC-CRMCAM-05 · Tipo e busca recortam a lista · `should`

**Dado** uma campanha de SMS e outra de e-mail
**Quando** filtro por SMS, ou busco pelo nome da de e-mail
**Então** a lista traz só a que corresponde.

Status: 🧪

---

## UC-CRMCAM-06 · O drawer abre a própria campanha, com o corpo em texto · `must` `[T0]`

**Dado** uma campanha minha cujo corpo tem HTML e outra de outro negócio
**Quando** abro `?campanha=ID` de cada uma
**Então** a minha chega com nome, quantidade de contatos e o corpo sem marcação **E** a do outro
negócio não abre (`null`).

Status: 🧪

---

## UC-CRMCAM-07 · `?classico=1` mantém a tela antiga, onde se cria, edita, exclui e envia · `must`

**Dado** a flag ligada
**Quando** abro `/crm/campaigns?classico=1`
**Então** recebo a view `crm::campaign.index`, que segue hospedando a escrita e o envio.

Status: 🧪

---

## UC-CRMCAM-08 · Cada campanha tem a coluna "Ação" e o vazio orienta · `should`

**Dado** uma campanha na lista
**Então** a linha tem o menu "Ações de <nome>" (ver campanha, editar se não enviada, excluir ou enviar na tela clássica) ·
**E** sem campanha e sem filtro, o vazio manda usar "Adicionar" para montar a primeira.

Status: 🧪 — `tests/js/crm-onda-f-usabilidade.test.tsx` verde no vitest local em 2026-12-14 (13/13); o veredito do CI entra no manifesto quando o job Frontend rodar no PR.

---

## UC-CRMCAM-09 · Excluir a campanha pela própria tela · `must` `[T0]`

**Dado** uma campanha do meu negócio e outra do vizinho
**Quando** escolho "Excluir" no menu da linha (ou na gaveta) e confirmo
**Então** a campanha some da lista (mesmo `DELETE /crm/campaigns/{id}` da Blade, com o escopo de sempre:
negócio da sessão e "só as minhas" para quem só vê as próprias) · **e** a do vizinho não é apagada · sem permissão de campanha, 403.

Status: 🧪 — onda F-backend 2026-12-14; `CrmCampanhasContratoTest` (lane Verticais).

---

## UC-CRMCAM-10 · Enviar a campanha pela própria tela, pelo canal de sempre · `must` `[T0]`

**Dado** uma campanha não enviada com contatos do meu negócio (e um id de contato do vizinho perdido na lista)
**Quando** escolho "Enviar" e confirmo
**Então** a tela chama `POST /crm/campaigns/{id}/enviar` (CSRF; o GET antigo fica só para a Blade), que usa o mesmo envio
de sempre (e-mail pela `SendCampaignNotification`, SMS pelo `NotificationUtil`) só para contato do meu negócio e marca a
campanha como enviada · campanha já enviada não sai de novo (422) · a do vizinho, ou a do colega para quem só vê as próprias, dá 404.

Status: 🧪 — onda F-backend 2026-12-14; `CrmCampanhasContratoTest` com `Notification::fake()` (nada sai a contato real).

---

## UC-CRMCAM-11 · Ordenar por situação em todas as páginas · `should`

**Dado** campanhas enviadas e rascunhos em várias páginas
**Quando** clico em "Situação" (ordem crescente: rascunhos primeiro; decrescente: enviadas primeiro)
**Então** a ordem vem do servidor (`?ordem=situacao&direcao=asc|desc`, whitelist; valor fora dela é ignorado),
a paginação preserva filtros e ordem, e o desempate é a mais recente primeiro.

Status: 🧪 — onda F-backend 2026-12-14; `CrmCampanhasContratoTest`.

---

## UC-CRMCAM-12 · Quem pediu para não receber fica fora da campanha · `must`

Quem pediu para não receber fica fora da campanha.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-CRMCAM-12 · quem pediu para não receber fica fora da campanha`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMCAM-13 · Marcar na ficha que não quer receber · `must`

A ficha do cliente marca que ele não quer receber, e a campanha o deixa de fora.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-CRMCAM-13 · a ficha do cliente marca que ele não quer receber, e a campanha o deixa de fora`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMCAM-14 · A campanha sai pela conta de e-mail da empresa · `must`

**Dado** uma empresa com conta de e-mail própria configurada
**Quando** envio uma campanha de e-mail
**Então** ela sai por essa conta e com o remetente da empresa, como a proposta. Empresa sem conta própria, ou que escolheu a do sistema, segue pela do sistema.

- **Teste:** `Modules/Crm/Tests/Feature/CrmCampanhasContratoTest.php` — `UC-CRMCAM-14`.

Status: 🧪 — 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.
