---
id: modules-crm-pages-crm-campanhas-index-casos
casos: Crm · Campanhas · /crm/campaigns
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: campanhas carregam os destinatários de SMS e e-mail de um negócio. Errar o escopo mostra campanha de outro negócio ou de colega; errar o desvio Inertia × DataTables entrega JSON cru no lugar da tela; renderizar o corpo como HTML abre script gravado por quem cria a campanha.
owner: wagner
last_run: "2026-12-14"
last_run_nota: "2026-12-14 onda F de usabilidade (só apresentação): molde de Leads, coluna \"Ação\" do protótipo (ver, editar, ir à tela clássica), selos no tom do CRM, gaveta CrmGaveta, vazio que diz o próximo passo, carga adiada com \"Tentar de novo\". Nenhuma prop mudou; enviar e excluir seguem na tela clássica. 2026-11-26 a pilha do inventário (CRM-03 + CRM-10/11) entra junta no main; a tela só junta os imports dos dois lados (CrmCabecalho e useCockpit), nenhum UC muda — UCs relidos contra o diff. 2026-11-25 CRM-10/11: cabeçalho único do CRM (título, contexto, selo, Adicionar lead) e barra de abas — nenhum UC muda de comportamento; UCs relidos contra o diff. Também 2026-11-25 CRM-03: portais no .cockpit, nenhum UC muda. Antes: 2026-10-13 thread Crm/11 F3: trio nasce; os testes moram em Modules/Crm/Tests/Feature/CrmCampanhasContratoTest.php (lane verticais-pest)."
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
