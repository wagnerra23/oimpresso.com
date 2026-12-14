---
page_id: forja-motor-conferencia
page: /forja/motor/conferencia
component: Modules/Forja/Resources/js/Pages/Forja/Motor/Conferencia.tsx
owner: wagner
status: draft
last_validated: "2026-12-12"
parent_module: Forja
related_adrs: [93, 496, 497]
tier: B
charter_version: 1
---

# Page Charter: /forja/motor/conferencia (Conferir cobranças)

> **Status:** `draft`. Promover para `live` é ato de [W].
>
> **Origem:** motor fase 4. O primeiro cliente do piloto tem cobranças erradas no financeiro;
> antes de o motor sugerir qualquer cobrança, o dono precisa ver e mandar arrumar os títulos
> suspeitos. [ADR 0496](../../../../../../../memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md)
> item 2 (regra medida) e [ADR 0497](../../../../../../../memory/decisions/0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440.md)
> item 2 (valor e destinatário saem do banco: se o banco está errado, não se cobra).

## Mission

Mostrar ao **dono da empresa** os títulos a receber em aberto que parecem errados, agrupados por
motivo, cada um com a explicação em palavras simples, para quem cuida do financeiro arrumar. O
motor não cobra nenhum título desta lista. Quando o título está certo, o dono diz "Está certo"
(nota opcional) e aquele motivo some daquele título.

## Non-Goals

- Não corrige nada no financeiro: a correção é feita na Visão Unificada (link em cada linha).
- Não baixa, não cancela, não junta títulos e não manda mensagem a ninguém.
- Não usa IA: os motivos e os números saem do banco, por regra (`ConferenciaDeCobrancas`).

## Contrato de dados

| prop | origem | o que é |
|---|---|---|
| `titulos` | `fin_titulos` receber, aberto/parcial, sem apagados, com algum motivo ainda não conferido | `[{id, numero, cliente_id, cliente, vencimento, valor_total, valor_aberto, status, href, motivos: [{motivo, rotulo, explicacao}]}]` |
| `totais` | idem | sempre os 7 motivos, na ordem da tela: `[{motivo, rotulo, quantidade, valor}]` (valor = soma do aberto) |
| `geral` | idem | `{quantidade, valor}`: cada título conta uma vez, mesmo com vários motivos |
| `conferidos` | `forja_motor_conferencias` | quantos pares título + motivo abertos já foram marcados como certos |
| `hoje` | relógio de America/Sao_Paulo | data usada nas contas de dias |

`href` abre o título na Visão Unificada: `/financeiro/unificado?busca=<número>&data_campo=vencimento&data_inicio=<venc>&data_fim=<venc>`
(o mesmo formato de `PagamentosSemDestinoAbertos`). Título sem número fica sem link.

## Motivos (regra, `ConferenciaDeCobrancas`)

| código | rótulo na tela | quando acende |
|---|---|---|
| `baixas_cobrem_valor` | Pagamentos já cobrem o valor | soma líquida das baixas (estorno entra negativo) ≥ `valor_total`, e o título segue aberto |
| `baixa_maior_que_valor` | Pagamento maior que o título | uma baixa válida (sem estorno nem baixa estornada) > `valor_total` |
| `possivel_duplicado` | Pode estar repetido | mesmo cliente (id, ou o nome digitado no avulso), mesmo `valor_total`, vencimentos a até 3 dias, os dois abertos |
| `valor_zero_ou_negativo` | Valor zero ou negativo | `valor_total` ≤ 0 ou `valor_aberto` < 0 |
| `vencimento_fora_do_normal` | Vencimento fora do normal | vence mais de 2 anos à frente, antes da `emissao` ou antes da data da venda (`transactions.transaction_date` quando `origem = venda`) |
| `vencido_ha_mais_de_um_ano` | Vencido há mais de um ano | vencimento há mais de 365 dias e ainda aberto |
| `sem_celular` | Cliente sem celular | título sem cliente cadastrado, cliente não achado ou `contacts.mobile` com menos de 10 dígitos (o campo que o envio usa) |

Tabela ou coluna ausente desliga só o motivo que depende dela (empresa sem o Financeiro: lista vazia).
A data de cadastro do cliente não entra: cadastro importado tem data de importação, não de relação.

## Rotas

| método | rota | nome | o que faz |
|---|---|---|---|
| GET | `/forja/motor/conferencia` | `forja.motor.conferencia` | a tela |
| POST | `/forja/motor/conferencia/{titulo}` | `forja.motor.conferencia.marcar` | `{motivo, nota?}`: marca o par título + motivo como certo (Inertia, redirect back); erro em `errors.conferencia` |

No grupo `forja/motor` (`web`, `SetSessionData`, `auth`, `language`, `timezone`,
`AdminSidebarMenu`, `CheckUserLogin`), com a checagem de dono no controller (`ConferenciaController`).

## Regras

- Empresa = `session('user.business_id')`; só o papel `Admin#<empresa>` ou superadmin entra.
  O serviço filtra `business_id` em toda tabela lida, inclusive nos joins de `contacts` e `transactions`.
- **O motor não cobra título suspeito.** `CobrancaVencidosFonte` e `AtrasoPrevistoFonte` pedem
  `idsBloqueados()` uma vez por ciclo, tiram esses títulos do grupo do cliente e refazem a conta
  (contador `conferencia_suspeitos`). O sinal `inadimplencia_total` segue com o total bruto.
  Os motivos que bloqueiam vêm de `projectmgmt.motor.conferencia_bloqueia` (padrão: todos os 7).
- "Está certo" grava em `forja_motor_conferencias` (um par título + motivo por empresa, com quem
  conferiu e a nota de até 500 caracteres). Só vale para título desta empresa que hoje está na
  conferência por esse motivo; título de outra empresa ou motivo que não acende é recusado.
- Marcar um motivo não esconde os outros motivos do mesmo título.
- Texto da tela em português simples, sem termo técnico e sem travessão.

## Estados

- **Vazio:** "Nenhuma cobrança suspeita." com a frase de que o sistema pode sugerir as cobranças.
- **Com suspeitos:** cartão do total, um atalho por motivo (quantidade e R$) e um grupo por motivo.
- **Erro ao marcar:** mensagem em `role="alert"` no topo.
