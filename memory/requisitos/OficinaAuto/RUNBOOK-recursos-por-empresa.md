---
id: requisitos-oficina-auto-runbook-recursos-por-empresa
title: "RUNBOOK — Funções da oficina ligadas por empresa"
module: OficinaAuto
owner: W
status: ativo
last_validated: "2026-12-24"
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
  - "0265-oficina-reparo-erradica-locacao"
preconditions:
  - "Migração 2026_12_24_150000 aplicada"
  - "Prévia da tela mostrada ao Wagner e aprovada antes de ligar"
steps:
  - "Ver o que está ligado: php artisan oficinaauto:recursos {empresa}"
  - "Ligar: php artisan oficinaauto:recursos {empresa} --ligar=controle --ligar=venda"
  - "Desligar: mesma chamada com --desligar"
---

# RUNBOOK — Funções da oficina ligadas por empresa

Pedido do Wagner em 2026-12-24: casos de uso de oficina pequena, média e grande. Toda função nova nasce
**desligada**. A empresa que não ligar nada segue pelo código de sempre, sem tabela, rota ou aviso novo.

| Função | O que muda |
|---|---|
| `controle` | Cancelar, reabrir, encerrar cobrando o que foi feito e excluir OS com venda, título e estoque certos. Placa antiga e Mercosul, km menor, dívida do cliente, edição simultânea |
| `venda` | A venda da OS leva as peças em linha. O total é o mesmo de antes |
| `orcamento` | Serviço pronto, aprovação de parte, recusados, aprovação no balcão, desconto com limite, material de consumo |
| `pecas` | Peça separada na aprovação e quando a encomenda chega, solta ao cancelar ou excluir a OS, falta, encomenda, terceiro, casco, compra, cotação, margem e lucro |
| `casco_fornecedor` | Casco devolvido ao fornecedor em partes, crédito a receber e casco recusado como custo da OS. Precisa de `pecas`; casco marcado como devolvido antes de ligar fica encerrado |
| `entrega` | Conta paga ou liberação do gerente, qualidade, teste de rua, dano, resíduo, carro parado, aviso de pronto |
| `garantia` | Prazo por item e retorno ligado à OS original |
| `equipe` | Mecânico por serviço, tempo, comissão, escala, agenda por box. Quem não tem `oficinaauto.valores.view` deixa de ver preço |
| `cobranca` | Seguradora com franquia, complemento e glosa; cobrança por etapa |
| `frota` | Contrato, limite e gestor que aprova, pedido, planos, custo por carro, fatura do mês, página da frota |
| `unidades` | OS por unidade: quem só trabalha numa delas só vê as OS dela |
| `acompanhamento` | Link do cliente e conversa do WhatsApp presa à OS |

## Regras que não mudam

- `service_orders` e `oficina_service_order_items` não ganharam coluna: o que é novo mora em `oficina_os_fichas` e `oficina_os_item_fichas`.
- A comissão é só controle: não lança pagamento.
- Nenhuma mensagem sai sozinha. O aviso de pronto é no clique; a pesquisa depende do ajuste `pesquisa` e do comando com `--pesquisar`.
- A peça que chega é separada só para OS aberta e aprovada, até o saldo livre. Vale para "Peça chegou" e para a compra ligada que dá entrada depois (UC-OSH-46), também quando quem recebe a compra é de outra unidade (UC-OSH-49).
- A separação começa pelo local da OS e completa nos outros. `reservado_qtd` é o total, `reservado_local` o primeiro local e `reservado_outros` o que veio dos demais: leia sempre por `FichaDaOs::separado()` (UC-OSH-48).
- OS cancelada não separa, nem pelo link que o cliente já tinha (UC-OSH-47). Peça cobrada numa etapa já saiu do estoque e fica fora da separação e da falta (UC-OSH-51).
- Item cobrado numa etapa não muda: a diferença entra como outro item.
- Reabrir mantém o complemento da seguradora; a glosa é repetida na nova conclusão.
- Concluir ou cancelar a OS para o relógio de quem esqueceu ligado.
- Cliente com prazo no cadastro leva o carro sem liberação do gerente.
- Histórico de outro sistema: `oficina:trazer-historico --business=N --planilha=arquivo.csv` confere; com `--commit`, grava. Traz cliente, carro e OS, e não cria venda.
- Venda com dinheiro recebido ou nota emitida não é desfeita: a mensagem diz o que resolver antes.

## Desfazer

Desligar a função devolve o comportamento de antes na hora. Peça separada continua presa à OS e é solta quando a OS conclui ou o item sai.
O `down()` da migração apaga as tabelas novas.
