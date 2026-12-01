---
page: /sell-return/add/{venda}
component: resources/js/Pages/SellReturn/Add.tsx
owner: wagner
status: draft
last_validated: "2026-10-05"
parent_module: Sells
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
runbook: memory/requisitos/Sells/RUNBOOK-sell-return-add.md
alcance:
  rota: /sell-return/add/{id}
  rota_nome: n/a (Route::get do núcleo em routes/web.php sem ->name literal)
  permission: n/a (permissão do núcleo access_sell_return / access_own_sell_return, checada no corpo de SellReturnController@add; não vem de DataController::user_permissions)
  menu_hook: n/a (a tela é aberta pela venda — Sells/Index e a lista de devoluções —, não pelo menu)
tier: B
charter_version: 1
related_us: [US-SELL-066]
---

# Charter — Devolução de venda · registro (`/sell-return/add/{venda}`)

> Texto revisado em `prototipo-ui/cowork/Wagner/cowork-inbox/venda-menu/Devolucao.charter.md`
> (2026-08-22). A lista é `Index.charter.md` (PR 1); esta é o **registro** (PR 2), que grava
> **valor** e **estoque** — REGRA MESTRE de `memory/proibicoes.md`.

**Fonte legado:** `sell_return/add.blade.php` · **Permissão:** `access_sell_return · access_own_sell_return`
**Grava por:** `POST /sell-return` → `SellReturnController@store` (o mesmo do form Blade; não muda).

## Missão

Devolver item de uma venda: quanto volta pro estoque e quanto vira saldo a pagar ao cliente.

## Regras

- R1 A devolução é por LINHA: quantidade devolvida nunca maior que a vendida. A tela trava no
  teto; o servidor recusa o excesso mesmo assim (`SellReturnExceedsSold`, CU-DEV-08).
- R2 O total devolvido é o somatório das linhas, com o desconto e o imposto da venda — a tela
  mostra antes de salvar, com a mesma conta que o servidor faz ao gravar.
- R5 A tela envia os campos como o form Blade envia (texto no formato da empresa) e não
  recalcula nada no servidor: a regra de cálculo é a de `TransactionUtil::addSellReturn`.
- R6 Venda de outra empresa não abre (404) e não pode ser devolvida pelo POST (ADR 0093).
- R7 Pagamento ao cliente ([W] 2026-10-26): "Pagar depois" (padrão, como hoje) ou "Vale-troca". O vale só existe para cliente cadastrado — o Cliente padrão é de todos. O `store()` segue intacto: o vale é pedido depois de salvar, pela venda (`POST /sell-return/vale-troca-da-venda/{venda}`).

- R8 Efeito no Financeiro antes de salvar (#10249, [W] 2026-11-03): a tela mostra quanto a devolução abate do
  título a receber da venda e quanto vira crédito do cliente, lendo `POST /sell-return/previa-financeira/{venda}`
  (só leitura; a conta é a do servidor). Com vale-troca, diz que o vale não abate (UC-SRADD-09).
- R9 NF-e de devolução (onda 1 do protótipo Devolução V3.2, 2026-11-23): com a devolução salva, a flag
  `nfebrasil.devolucao_pela_venda` ligada e a permissão `fiscal.nfe.acoes`, a seção "NF-e de devolução"
  diz quantos itens a nota declara (só o saldo ainda não declarado) ou por que não dá, e o botão chama
  `POST /fiscal/acoes/venda-devolucao/{devolucao}/nfe`. A seção fica fora do formulário e não emite ao
  salvar: a segunda devolução substitui a primeira (CU-DEV-03) e a NF-e não volta atrás (UC-SRADD-10..12).

- R10 Layout do protótipo Devolução V3.2, venda sem nota ([W] 2026-11-24): o operador digita o que **volta agora**
  (teto = vendida − já devolvida); o post ao `store()` continua acumulado e idêntico (`acumuladoTxt()`).
  Sem nada voltando, o botão fica desabilitado e a prévia financeira some. O botão diz "Devolver ao estoque"
  (o protótipo diz "Estornar", mas devolução nunca é "estorno" — `memory/dominio/vendas.md`). O depósito de
  entrada é o local da venda, só exibido: escolher outro e o motivo por item são a onda 2 (RUNBOOK §6).
  Efeito colateral declarado: esta tela não REDUZ mais uma devolução já salva nem salva só desconto/número.

## Fora desta tela (do texto revisado, não implementado)

- R3 Motivo em texto livre no histórico: o `store()` não grava motivo — exigiria mudar a escrita.
- R4 Aviso de item feito sob medida: o produto não guarda essa informação.

## Non-goals

- ❌ Não estornar pagamento aqui (é do Financeiro). **Vale-troca não é estorno** ([W] 2026-10-26): ao salvar, a tela pode pagar o cliente com vale-troca — o que falta pagar da devolução vira saldo de Adiantamento do cliente (US-VEST-021). Nada sai do caixa.
- ❌ Não mudar `store()` nem `addSellReturn()` — esta tela só troca a forma, não a regra.
- ❌ Não usar o termo "estorno" para devolução (`memory/dominio/vendas.md`).

## UX Targets

- Cabe em 1280px sem rolagem horizontal.
- PT-BR em todo rótulo.

## Refs

- Casos: [`Add.casos.md`](./Add.casos.md) · Domínio: `memory/requisitos/Sells/CASOS-USO-DEVOLUCAO.md`
- Runbook: `memory/requisitos/Sells/RUNBOOK-sell-return-add.md`
