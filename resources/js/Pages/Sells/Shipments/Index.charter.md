---
id: resources-js-pages-sells-shipments-index-charter
page: /shipments
component: resources/js/Pages/Sells/Shipments/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/venda-blade.jsx — função TelaRemessas, rota venda-remessas (alvo medido em governance/design/targets/vendas--remessas--index.*)
related_runbook: memory/requisitos/Sells/RUNBOOK-shipments.md
related_us: [US-SELL-085]
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Sells
related_adrs: [93, 104]
tier: B
charter_version: 1
---

# Page Charter — Remessas (`/shipments`)

> Texto revisado em `prototipo-ui/cowork/Wagner/cowork-inbox/venda-menu/Remessas.charter.md`
> (Cowork, 2026-08-22), trazido pra cá na thread 02 do playbook venda-menu (2026-10-01).
> **Fonte legado:** `sell/shipments.blade.php` · **Permissão:** `access_shipping · access_own_shipping · access_commission_agent_shipping`
> **Padrão de Tela:** PT-01 Lista + drawer PT-02 de edição (o modal Blade de status vira Sheet lateral).

## Mission

Fila de entrega: quem leva, em que status e com qual documento. É a tela do entregador e de quem monta o romaneio.

## Regras

- R1 Status de envio e entregador pertencem à **transação** — editar aqui atualiza a venda, não cria documento novo. A escrita segue em `PUT /sells/update-shipping/{id}`; nenhuma rota nova.
- R2 Filtros do blade: local, cliente, período, usuário, status de pagamento, status de envio, entregador e, com o módulo `service_staff`, atendente.
- R6 A gaveta grava só o que a pessoa mudou; anexo entra e sai na hora, sem passar pelo Salvar.
- R5 O filtro Cliente **busca no servidor** conforme a pessoa digita (`GET /shipments/clientes?q=`, mesma permissão da tela, só id e nome, até 20) — a tela nunca recebe a lista inteira de clientes. Com a lista inteira no Select, o navegador ficava travado (2026-12-18, produção: 12.880 clientes, 19,7 s de thread presa).
- R3 Romaneio imprime sem preço (`packing_slip`); nota de entrega imprime com assinatura (`delivery_note`).
- R4 Campos personalizados de remessa (`custom_labels.shipping.custom_field_1..5`) aparecem só quando o negócio os nomeia.

## Goals — Features (faz)

- Lista paginada no servidor a partir do mesmo DataTables do Blade (`GET /sells?only_shipments=true`), com os filtros de R2 e busca por fatura ou cliente.
- Ações por linha: Editar remessa (drawer), Imprimir romaneio, nota de entrega e recibo (com `print_invoice`), Baixar documento da venda, Ver venda (com permissão de ver venda).
- Drawer de edição com status de envio, entregador, entregue a, detalhes de envio, endereço de entrega, campos personalizados (R4), observação da alteração, anexos e histórico. A Lista do POS usa o mesmo drawer em "Editar envio".
- PT-BR em todo label/placeholder/mensagem.

## Non-Goals — Features (NÃO faz)

- ❌ Não criar entrega avulsa sem venda.
- ❌ Não abrir modal full-screen para detalhe — detalhe/edição é drawer lateral.

## UX Targets

- Cabe em 1280px; a tabela rola na horizontal dentro do card quando o negócio nomeia campos personalizados.
- Célula sem dado mostra "—", nunca vazio mudo.

## Como liga

Por empresa, pela flag `useV2VendasRemessas`, desligada por padrão; a empresa 1 segue ligada pela env (C2). `?classico=1` abre a Blade.

## Fora desta versão (declarado, segue no Blade/`Sells/Show`)

- Enviar aviso ao cliente pela linha: manda mensagem, e fica dentro da venda.
- Excluir anexo pede `product.update`, a permissão que a rota antiga já exigia.

## Refs

- Casos: [`Index.casos.md`](./Index.casos.md) · RUNBOOK: [`RUNBOOK-shipments.md`](../../../../../memory/requisitos/Sells/RUNBOOK-shipments.md)
- Padrão de Tela: PT-01 Lista · PT-02 Form/Drawer · Constituição UI v2 (UI-0013)
