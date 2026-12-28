---
page: /vendas/devolucoes/venda/{venda}
component: resources/js/Pages/SellReturn/Ocorrencias/Registrar.tsx
owner: wagner
status: draft
last_validated: "2026-12-21"
parent_module: Sells
related_prototype: prototipo-ui/cowork/Wagner/devolucao-v3-2.html
alcance:
  rota: /vendas/devolucoes/venda/{venda}
  rota_nome: vendas.devolucoes.registrar
  permission: access_sell_return
  menu_hook: n/a (abre pela lista, pela escolha da venda, pelas ações da venda e por /sell-return/add/{venda}, que redireciona)
tier: B
charter_version: 2
related_us: [US-SELL-066]
---

# Charter — Ocorrência de devolução de venda · registro (`/vendas/devolucoes/venda/{venda}`)

> ADR 0465 (`memory/decisions/0465-devolucao-varias-ocorrencias-por-venda-acumulado-unico.md`), onda 1,
> passo 3: cada devolução de venda é uma **ocorrência** (DV-0001…), e o acumulado continua no
> `quantity_returned` e no `sell_return` da venda. Toda gravação passa pelo serviço
> `App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda` (REGRA MESTRE).

**Permissão:** access_sell_return · access_own_sell_return · **Casos:** [Registrar.casos.md](Registrar.casos.md)

## Mission

Registrar o que volta de uma venda sem passar do saldo de cada item, com motivo e depósito por item.

## Goals — Features (faz)

- G1 Por linha: saldo (vendido − já voltou − reservado) e "já voltou N na DV-x" / "N reservado na DV-x".
- G2 Quantidade por item, até o saldo; fração só quando a unidade aceita.
- G3 Motivo por item (os 6 códigos de `DevolucaoOcorrenciaItem::MOTIVOS`) e depósito por item (locais permitidos ou Perdas); o motivo sugere o depósito da empresa.
- G4 Rascunho salvo no servidor, com o mesmo DV-xxxx a cada salvamento; `?rascunho=` retoma.
- G5 Concluir: com a mercadoria na mão confirma e recebe num passo; sem ela, fica aguardando o recebimento e reserva o saldo.
- G6 Prévia do total (itens − desconto + imposto da venda); o total que vale é o do servidor.
- G6a Vale-troca com "Abrir a venda da troca": leva o cliente para a venda que o servidor indica (`troca.venda_url`: balcão com caixa aberto, senão `/sells/create`; sem poder vender, a opção não aparece) (UC-DVREG-23).
- G7 `?fila=` segue para a próxima venda escolhida na origem.
- G8 Prévia financeira pelo servidor (passo 4; vinha do registro antigo): quanto abate do título da venda e quanto vira crédito do cliente, com aviso se o total do servidor divergir do da tela.
- G9 O que fazer com o valor (onda 3, `EscolhaFinanceira`; opções e bloqueios do servidor `FinanceiroDaDevolucao::situacao`): abater as parcelas em aberto da última para a primeira (a sobra vira crédito; bloqueado com o caixa fechado = venda fora do prazo de edição), crédito do cliente com validade (meses da empresa), vale-troca (não vence), parcela de devolução a pagar (forma e vencimento), estorno na adquirente (só venda no cartão, com a autorização) e cobrar normalmente (só venda sem nota). Crédito e vale não para o Cliente padrão. Substitui o "Pagar depois / Vale-troca" do passo 4.
- G10 Desconto da venda (2026-12-23, UC-DVREG-29): a devolução devolve o valor pago. O desconto geral da venda vem sugerido em % (o fixo vira o percentual do subtotal); a tela avisa e mostra o valor pago e o preço das peças; desconto menor pede o motivo, gravado na ocorrência (`DescontoDaVendaNaDevolucao`, que também recusa no servidor). Percentual gravado fora de 0–100% avisa e não trava. Não mexe no saldo: a quantidade de cada item segue limitada ao saldo (G1/G2); "devolver mais que o valor pago" é só o valor por unidade, entre o valor pago e o preço da peça, nunca acima dele.
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não decide valor: a conta e a conferência do saldo são do servidor, com as linhas da venda travadas.
- ❌ Resoluções refazer/abater/não entra (onda 4) ficam fora; a NF-e de devolução sai ao concluir com a mercadoria (opção "Emitir a NF-e de devolução ao concluir") ou depois, pela gaveta; falha da nota não desfaz a devolução.

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Protótipo: `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (modo venda)
- ADR 0465 (ocorrências) · ADR 0093 (multi-tenant)

## Alcance — notas

- Permissão: access_sell_return ou access_own_sell_return (DevolucaoVendaController).
