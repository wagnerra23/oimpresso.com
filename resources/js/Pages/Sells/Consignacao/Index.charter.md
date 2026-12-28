---
page: /vendas/consignacoes
component: resources/js/Pages/Sells/Consignacao/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-14"
parent_module: Sells
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
alcance:
  rota: /vendas/consignacoes
  rota_nome: vendas.consignacoes.index
  permission: sell.view
  menu_hook: Vendas › Consignações (AdminSidebarMenu, só com VENDAS_CONSIGNACAO ligada)
tier: B
charter_version: 1
related_us: [US-SELL-066]
---

# Charter — Consignações (`/vendas/consignacoes`)

> Roteiro Devolução V3.2, onda 8 (Vendas › consignação). Toda gravação passa pelo serviço
> `App\Domain\Devolucao\Services\ConsignacaoDaVenda` (REGRA MESTRE). Atrás da chave
> `VENDAS_CONSIGNACAO` (+ `VENDAS_CONSIGNACAO_BIZ`) no servidor, ou "Consignação com revendedora" em Regras da loja (UC-VLOJ-812). Desligada nas duas, 404.

**Permissão:** sell.view (ver) · sell.create (remessa) · sell.delete (cancelar) · **Casos:** [Index.casos.md](Index.casos.md)

## Mission

Mandar mercadoria em consignação ao revendedor e saber, a qualquer hora, o que está em poder de cada um.

## Goals — Features (faz)

- G1 Remessa CS-0001…: revendedor, local de saída, rota, itens com quantidade e preço combinado; o estoque da loja baixa (ajuste de estoque de valor 0, com a referência da remessa).
- G2 Remessa sem nota por padrão; "com NF-e de remessa (5.917)" só fica guardado (a nota sai na etapa seguinte, depois do contador).
- G3 Lista com abas por estado (aberta, encerrada, cancelada, todas), KPIs (remessas abertas, em poder, valor em poder, acertado no mês) e gaveta com itens (saiu, já acertado, em poder) e acertos.
- G4 "Fazer acerto" (tela do acerto), "Cancelar acerto" com motivo e "Cancelar remessa" sem acerto (o estoque volta).
- G5 Condicional da loja (`/vendas/condicionais`, chave `condicional` da empresa, `tipo=condicional`): a mesma tela com textos de cliente, prazo, vendedora, aba e contador de vencidas, leitor na saída, comprovante para assinar (80 mm e A4) e lembrete para copiar ou abrir no WhatsApp. Liga sem a consignação e não abre a consignação.
- G6 Nota da condicional (chave `nota_da_condicional`, só na condicional): a gaveta mostra a nota da saída e a de cada acerto, em rascunho, o que falta e "Preparar nota"; a lista avisa a peça fora perto dos 60 dias do ICMS suspenso. Quem transmite é a pessoa, em Fiscal › Notas a transmitir.
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não emite a NF-e 5.917 nem o retorno 1.918/1.919 (etapa seguinte, com o contador).
- ❌ Não cria local de estoque por revendedor (decisão do Luiz: lista à parte).
- ❌ Não mexe em remessas de outra empresa nem de local não permitido (404).
- ❌ O ajuste de estoque da remessa não é excluído em Ajuste de estoque (`TravaDaConsignacao`): o caminho é cancelar a remessa.
- ❌ O lembrete da condicional não é enviado pelo sistema.
- ❌ A remessa não entra na FSM: o estado dela sai do que está em poder do revendedor.

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Decisões do Luiz (2026-12-14): handoff `HANDOFF-devolucao-v32-2026-12-02.md`, seção 24.
- Testes: `tests/Feature/Domain/Devolucao/ConsignacaoOnda8Test.php` · condicional: `tests/Feature/Domain/Loja/CondicionalTest.php` e `tests/js/condicional-da-loja.test.tsx`.
