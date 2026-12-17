---
id: modules-crm-pages-crm-configuracoes-index-casos
casos: Crm · Configurações · /crm/settings
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a opção "Ativar solicitação de pedido" liga o menu de pedido no portal do contato e o prefixo numera esses pedidos. Gravar no negócio errado, ou deixar quem não é dono mudar, altera o portal de outro cliente.
owner: wagner
last_run: "2026-12-14"
last_run_nota: "2026-12-14 onda F de usabilidade (só apresentação): cartão do CRM, prefixo desativado com motivo quando a solicitação está desligada, erro do prefixo ligado ao campo, aviso \"Configurações salvas\" e botão \"Atualizar configurações\". O POST e o que ele manda não mudaram. 2026-11-25 CRM-10/11: cabeçalho único do CRM (título, contexto, selo, Adicionar lead) e barra de abas — nenhum UC muda de comportamento; UCs relidos contra o diff."
last_run_ci: "_pendente_ — o trio nasce na thread Crm/15 (F3). O veredito por UC entra quando a lane verticais-pest rodar; até lá o Status é 🧪."
---

# Casos de Uso & Aceite — Crm · Configurações (`/crm/settings`)

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10558). Nada do
> comportamento coberto pelos UCs mudou. Lane `PHP / Pest (Verticais · MySQL)` disparada no branch, run
> [42224015385](https://github.com/wagnerra23/oimpresso.com/actions/runs/42224015385): `CrmConfiguracoesContratoTest` 5 testes, 25 asserções, 0 skipped (verde).

> **Âncora:** o [charter](Index.charter.md), o mapa de paridade
> `memory/requisitos/Crm/configuracoes-parity.md` (linhas altas 1–3) e o baseline da Blade
> `CrmConfiguracoesBaselineTest` (F2). Os UCs não derivam do `.tsx`.

---

## UC-CRMCFG-01 · Com a flag ligada, a tela abre em Inertia com o que está gravado · `must`

**Dado** a flag `useV2CrmConfiguracoes` ligada e o negócio com pedido ativo e prefixo `PFX-`
**Quando** o `Admin#` abre `/crm/settings`
**Então** recebe Inertia `Crm/Configuracoes/Index` com `ativar_pedido` verdadeiro e `prefixo` `PFX-`.

Status: 🧪

---

## UC-CRMCFG-02 · Quem não é Admin# não abre · `must`

**Dado** a flag ligada e um usuário do negócio sem o papel `Admin#`
**Quando** abre `/crm/settings`
**Então** recebe 403.

Status: 🧪

---

## UC-CRMCFG-03 · A gravação da tela nova vale só para o negócio da sessão · `must` `[T0]`

**Dado** que sou `Admin#` do meu negócio
**Quando** a tela posta em `/crm/update-settings` (com `X-Inertia`) um `business_id` de outro negócio
**Então** grava no meu negócio, o outro fica intacto e a resposta é redirect (o Inertia segue).

Status: 🧪

---

## UC-CRMCFG-04 · Desmarcar desliga · `must`

**Dado** o pedido ativo no meu negócio
**Quando** a tela posta só o prefixo (o checkbox desmarcado não manda o campo)
**Então** o pedido fica desligado.

Status: 🧪

---

## UC-CRMCFG-05 · F5: sem Blade, `?classico=1` redireciona para a tela React · `must`

**Dado** a flag desligada — ou a URL com `?classico=1`
**Quando** o `Admin#` abre `/crm/settings`
**Então** recebe Inertia `Crm/Configuracoes/Index`; com `?classico=1`, um 302 para `/crm/settings`.
**Por quê:** F5 de 2026-12-17 ([W]: *"não deixe telas duplicadas no sistema"): a Blade foi apagada. A view `crm::settings.index` não existe mais.

Status: 🧪

---

## UC-CRMCFG-06 · Prefixo desativado diz por quê · `should`

**Dado** a solicitação de pedido desligada
**Então** o campo do prefixo fica desativado e o texto ao lado diz "Ligue a solicitação de pedido para escolher o prefixo." (ligado ao campo por `aria-describedby`).

Status: 🧪 — `tests/js/crm-onda-f-usabilidade.test.tsx` verde no vitest local em 2026-12-14 (13/13); o veredito do CI entra no manifesto quando o job Frontend rodar no PR.
