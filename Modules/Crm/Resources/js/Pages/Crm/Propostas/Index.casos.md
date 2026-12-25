---
id: modules-crm-pages-crm-propostas-index-casos
casos: Crm · Propostas · /crm/proposals
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a lista de propostas mostra e-mails comerciais enviados a contatos (assunto, corpo, cc, bcc, anexos). Errar o escopo vaza proposta de outro negócio ou de colega; errar o desvio Inertia × DataTables entrega JSON cru no lugar da tela.
owner: wagner
last_run: "2026-12-24"
last_run_nota: "2026-12-24: envio sem permissão, sem e-mail configurado e em dobro (só servidor). 2026-12-14 onda F-backend: reenviar a proposta da gaveta (UC-CRMPRO-09). 2026-12-14 onda F de usabilidade (só apresentação): molde de Leads (cartão com contador, busca na barra, Confortável/Compacto), gaveta CrmGaveta com \"Cópia\"/\"Cópia oculta\", vazio que diz o próximo passo, carga adiada com \"Tentar de novo\". Nenhuma prop mudou. 2026-11-25 CRM-10/11: cabeçalho único do CRM (título, contexto, selo, Adicionar lead) e barra de abas — nenhum UC muda de comportamento; UCs relidos contra o diff. 2026-11-25 CRM-03: gavetas, janelas e menus montam no .cockpit (prop container) — nenhum UC muda de comportamento; UCs relidos contra o diff."
last_run_ci: "_pendente_ — o trio nasce na thread Crm/14 (F3). O veredito por UC entra quando a lane verticais-pest rodar; até lá o Status é 🧪."
---

# Casos de Uso & Aceite — Crm · Propostas (`/crm/proposals`)

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10558). Nada do
> comportamento coberto pelos UCs mudou. Lane `PHP / Pest (Verticais · MySQL)` disparada no branch, run
> [42224015385](https://github.com/wagnerra23/oimpresso.com/actions/runs/42224015385): `CrmPropostasContratoTest` 7 testes, 45 asserções, 0 skipped (verde).

> **Âncora:** o [charter](Index.charter.md), o mapa de paridade
> `memory/requisitos/Crm/propostas-parity.md` (linhas altas 1–3) e o baseline da Blade
> `CrmPropostasBaselineTest` (F2). Os UCs não derivam do `.tsx`.

---

## UC-CRMPRO-01 · Com a flag ligada, a lista responde em Inertia · `must`

**Dado** a flag `useV2CrmPropostas` ligada para o meu negócio
**Quando** abro `/crm/proposals`
**Então** recebo Inertia `Crm/Propostas/Index`, não a view `crm::proposal.index`.

Status: 🧪

---

## UC-CRMPRO-02 · Visita Inertia não vira JSON do DataTables · `must`

**Dado** que o browser manda `X-Inertia` e `X-Requested-With` juntos
**Quando** a tela pede a lista
**Então** recebe a prop `propostas` — e um ajax **sem** `X-Inertia` (o da tela clássica) continua
recebendo o JSON do DataTables.

Status: 🧪

---

## UC-CRMPRO-03 · Proposta de outro negócio não aparece nem abre · `must` `[T0]`

**Dado** uma proposta no meu negócio e outra em outro negócio
**Quando** abro a lista e peço o detalhe da do outro negócio pelo id
**Então** vejo só a minha na lista e o drawer não abre (`proposta` nulo).

Status: 🧪

---

## UC-CRMPRO-04 · Quem não é Admin# vê só as que enviou, na lista e no drawer · `must`

**Dado** que não sou `Admin#` do negócio
**Quando** abro a lista e peço o detalhe de uma proposta enviada pelo colega
**Então** vejo só as minhas e o drawer da do colega não abre — e o `Admin#` vê a do colega.

Status: 🧪

---

## UC-CRMPRO-05 · Mandar só com modelo e permissão · `should`

**Dado** um negócio sem modelo de proposta, ou um usuário sem `crm.access_proposal`
**Quando** abro a lista
**Então** `pode_enviar` é falso — e fica verdadeiro com modelo cadastrado **e** a permissão.

Status: 🧪

---

## UC-CRMPRO-06 · O drawer mostra o corpo como texto, nunca HTML · `must`

**Dado** uma proposta cujo corpo tem marcação HTML (incluindo `<script>`)
**Quando** abro o detalhe
**Então** o `corpo` chega sem nenhuma tag, com o texto dos parágrafos.

Status: 🧪

---

## UC-CRMPRO-07 · Flag desligada ou `?classico=1` seguem na Blade · `must`

**Dado** a flag desligada (default) — ou ligada com `?classico=1`
**Quando** abro `/crm/proposals`
**Então** recebo a view `crm::proposal.index`.

Status: 🧪

---

## UC-CRMPRO-08 · Sem proposta, o vazio diz o próximo passo · `should`

**Dado** nenhuma proposta enviada e permissão de mandar
**Então** o vazio diz "Use Mandar para enviar a primeira a partir do modelo."

Status: 🧪 — `tests/js/crm-onda-f-usabilidade.test.tsx` verde no vitest local em 2026-12-14 (13/13); o veredito do CI entra no manifesto quando o job Frontend rodar no PR.

---

## UC-CRMPRO-09 · Reenviar a proposta pela gaveta · `must` `[T0]`

**Dado** uma proposta minha (ou, sendo Admin#, de qualquer colega) no meu negócio
**Quando** abro a gaveta e clico em "Reenviar proposta"
**Então** a tela chama `POST /crm/proposals/{id}/reenviar`, que notifica de novo o contato da proposta pelo mesmo canal
do envio original (`SendProposalNotification`) e a gaveta avisa "Proposta reenviada para …" · sem `crm.access_proposal`,
403 (e o botão não aparece) · proposta de outro negócio, ou do colega para quem não é Admin#, devolve 404 e ninguém é notificado · sem e-mail da empresa configurado, 422 com o aviso de onde configurar
(em vez de erro 500), e nada é enviado.

Status: 🧪 — onda F-backend 2026-12-14; `CrmPropostasContratoTest` com `Notification::fake()` (nada sai a contato real).

---

## UC-CRMPRO-10 · E-mail não configurado · `must`

E-mail não configurado: a proposta não fica gravada como enviada e a tela diz por quê.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaPorEmailTest.php` — `UC-CRMPRO-10 · e-mail não configurado: a proposta não fica gravada como enviada e a tela diz por quê`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMPRO-11 · Sem a permissão de proposta não grava nem envia, na empresa que ligou · `must`

Com "Só cria contato e manda proposta quem tem a permissão" ligado, sem crm.access_proposal não grava nem envia.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaPorEmailTest.php` — `UC-CRMPRO-11 · na empresa que ligou, sem crm.access_proposal não grava nem envia`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMPRO-13 · Sem ligar a permissão, a proposta sai como antes · `must`

Sem ligar a permissão, quem já mandava proposta continua mandando.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaPorEmailTest.php` — `UC-CRMPRO-13 · sem ligar a permissão, quem já mandava proposta continua mandando`.

Status: 🧪 — verde em MySQL local em 2026-12-25; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMPRO-12 · Dois cliques gravam e mandam uma proposta só · `must`

Dois cliques gravam e mandam uma proposta só.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaPorEmailTest.php` — `UC-CRMPRO-12 · dois cliques gravam e mandam uma proposta só`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.
