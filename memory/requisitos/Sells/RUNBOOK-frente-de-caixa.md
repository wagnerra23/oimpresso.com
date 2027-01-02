---
slug: sells-runbook-frente-de-caixa
title: "Sells — Runbook da frente de caixa /pos/create"
type: runbook
module: Sells
tela: Sells/Pos/FrenteDeCaixa
status: ativo
owner: W
last_validated: "2027-01-02"
date: 2027-01-02
preconditions:
  - "Regra da loja frente_de_caixa ligada na empresa (desligada por padrão)"
  - "Permissão sell.create e uma loja liberada para a pessoa"
  - "Sessão com user.business_id (Tier 0, ADR 0093)"
steps:
  - "Ler o charter e o casos.md da tela"
  - "Abrir o protótipo prototipo-ui/cowork/Wagner/pdv-frente-de-caixa.html"
  - "Mudar conta só em carrinho.ts, com a prova por dois caminhos"
  - "Gravar sempre pelo POST /pos"
related_adrs: [0093-multi-tenant-isolation-tier-0, 0104-processo-mwart-canonico-unico-caminho, 0358-doutrina-de-teste-tenant-98-supersede-0101]
---

# RUNBOOK — Frente de caixa (`/pos/create`)

> **Tela:** `resources/js/Pages/Sells/Pos/FrenteDeCaixa.tsx` · charter [`FrenteDeCaixa.charter.md`](../../../resources/js/Pages/Sells/Pos/FrenteDeCaixa.charter.md) · casos [`FrenteDeCaixa.casos.md`](../../../resources/js/Pages/Sells/Pos/FrenteDeCaixa.casos.md)
> **Rota:** `GET /pos/create` → `SellPosController@create`, quando `App\Services\Loja\FrenteDeCaixa::abre` diz que sim.
> **Protótipo:** `prototipo-ui/cowork/Wagner/pdv-frente-de-caixa.html`
> **Inventário visual:** [`frente-de-caixa-visual-comparison.md`](frente-de-caixa-visual-comparison.md)

## 1. Objetivo

Devolver ao balcão uma tela de caixa: fotos das peças, carrinho sempre à vista, recebimento sem sair da tela e a próxima venda começando sozinha. A tela antiga (Blade) saiu em 2026-12-17; o que ela fazia está comparado no charter.

## 2. Quando abre

| Situação | Abre |
|---|---|
| Regra desligada | Venda completa (`Sells/Create`), como hoje |
| Regra ligada, `/pos/create` sem parâmetro | Frente de caixa |
| Regra ligada, link com parâmetro (reparo, cliente ou produto já escolhido, `completa=1`) | Venda completa |
| Empresa com ICMS-ST na venda | Venda completa, porque a frente não mostra esse valor |

## 3. De onde vem cada coisa

| O quê | Dono |
|---|---|
| Gravação | `POST /pos` (`SellPosController@store`), com `origem_tela=frente_de_caixa` |
| Produtos, caixa, vendas recentes, cliente e suspensas | `/loja/frente-de-caixa/*` (`FrenteDeCaixaController`) |
| Preço | Tabela do cliente, senão a do grupo, senão a da loja. Grupo com percentual muda o preço de loja. A promoção vem por cima |
| Limite, desconto, preço mínimo, estoque e turno | As conferências de sempre do `store` |
| Campanha e cupom | `POST /sells/descontos-da-loja` |
| Pix confirmado | `/loja/pix-no-caixa` (chave `pix_confirmado_no_caixa`) |
| Troca | `/vendas/devolucoes/venda/{id}/pecas`, `/previa` e `/concluir` |
| Receber dívida | `ReceberDividaDialog`, o da ficha do cliente |
| Fechar o caixa | `POST /cash-register/close-register`. Com conferência por forma, abre a tela de fechamento |

## 4. Cuidados

1. **Conta em centavos.** Tudo em `_components/frente/carrinho.ts`. O servidor confere de novo.
2. **O troco não vai para o servidor.** O pagamento em dinheiro segue já sem o troco.
3. **Uma venda, uma gravação.** Cada venda leva `envio_uuid`; salvar de novo a mesma venda devolve a que já foi gravada.
4. **Suspender não é vender.** O carrinho fica em `loja_vendas_suspensas`, sem estoque, caixa nem nota. Ao retomar, o preço é lido de novo.
5. **A troca grava na hora.** A peça devolvida vira crédito do cliente cadastrado e o crédito entra na venda nova. Sem cliente cadastrado, ou com a venda ainda não paga, a tela leva à devolução completa.

## 5. Ligar e desligar

- Ligar: Regras da loja, grupo "Venda e caixa", "Frente de caixa".
- Desligar: a mesma tela. Com venda suspensa esperando, o painel avisa quantas são.
- Conferir antes de ligar para um cliente: uma venda em dinheiro com troco, uma a prazo, uma suspensa e retomada, e o caixa do dia.

## 6. Verificação

- `tests/Feature/Domain/Loja/FrenteDeCaixaTest.php` (MySQL, empresa 98 contra a 99)
- `tests/js/sells-frente-de-caixa.test.tsx`
- `npx tsc --noEmit`, `npm run lint:baseline:check`, `npm run casos:check`
