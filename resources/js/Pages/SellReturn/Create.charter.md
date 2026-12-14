---
page: /sell-return/create
component: resources/js/Pages/SellReturn/Create.tsx
owner: wagner
status: draft
last_validated: "2026-12-14"
parent_module: Sells
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
runbook: memory/requisitos/Sells/RUNBOOK-sell-return-create.md
alcance:
  rota: /sell-return/create
  rota_nome: n/a (Route::resource do núcleo em routes/web.php — o nome sell-return.create é implícito, sem ->name literal)
  permission: n/a (permissão do núcleo access_sell_return / access_own_sell_return, checada no corpo de SellReturnController@create)
  menu_hook: n/a (sem item de menu próprio; abre pelo botão "+ Nova devolução" de SellReturn/Index)
tier: B
charter_version: 1
related_us: [US-SELL-066]
---

# Charter — Nova devolução · origem (`/sell-return/create`)

> Etapa 1 do protótipo Devolução V3.2 ("Origem da devolução", modo venda). O registro da
> devolução segue no registro das ocorrências, `SellReturn/Ocorrencias/Registrar`
> ([Registrar.charter.md](Ocorrencias/Registrar.charter.md)), desde o passo 4 da ADR 0465.

**Permissão:** `access_sell_return · access_own_sell_return` · **Casos:** [Create.casos.md](Create.casos.md)

## Mission

Escolher a venda finalizada que está voltando, sem sair da área de devoluções.

## Goals — Features (faz)

- G1 Lista as vendas finalizadas da empresa, nos locais permitidos ao usuário, a mais recente primeiro.
- G2 Filtra por nota: Todas · Com NF-e · Sem nota.
- G3 Busca por cliente, número da venda ou número da nota.
- G4 "Usar esta venda" abre o registro das ocorrências `/vendas/devolucoes/venda/{venda}` por visita
  Inertia; venda que já tem devolução também pode ser escolhida (ADR 0465, onda 1 passo 4).
- G5 Um clique na linha escolhe a venda e soma o valor dela no totalizador "Fechamento fiscal"; dá
  para escolher várias vendas do MESMO cliente (pedido [W] 2026-11-24). Cada venda vira uma
  devolução própria: o registro abre uma de cada vez, pela `?fila=`. O total mostrado é a soma das
  vendas (o teto); o valor final sai dos itens no registro.
- G6 (onda 9, chave `DEVOLUCAO_DESVIOS`) "Não é devolução?" no pé da seção 1: garantia com troca de peça e as
  remessas e retornos (conserto, industrialização, demonstração, comodato/locação, consignação com nota) com os
  CFOPs, trocando o corpo da seção 1 e a lateral; "Abrir" leva só à tela que existe e que a pessoa pode abrir
  (OS de reparo, cobrança recorrente, Vendas › Consignações). Textos e destinos vêm do servidor (`DesviosDaDevolucao`).
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não grava devolução, não calcula valor e não mexe em estoque — isso é do registro (`store()`).
- ❌ Não faz o acerto da consignação aqui: o filtro "Consignação" (só com a flag `VENDAS_CONSIGNACAO` ligada) lista as remessas abertas e leva à tela de acerto em Vendas › Consignações.
- ❌ O painel "Não é devolução?" não grava nada, não emite nota e não mexe em estoque nem em valor: só explica e encaminha.
- ❌ Não abre processo que ainda não existe (garantia, industrialização, demonstração): o botão vem cinza com o aviso.

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE)

## Refs

- Padrão de Tela: PT-01 Lista (DataTable + PageHeader + filtros)
- RUNBOOK: [RUNBOOK-sell-return-create.md](../../../../memory/requisitos/Sells/RUNBOOK-sell-return-create.md)
- ADR 0093 (multi-tenant)
