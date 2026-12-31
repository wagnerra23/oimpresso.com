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
charter_version: 2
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

Mostrar ao **dono da empresa** e a **quem cuida do financeiro** os títulos a receber em aberto que
parecem errados, agrupados por motivo, cada um com a explicação em palavras simples, para o
financeiro arrumar. O motor não cobra nenhum título desta lista. Arrumado o dado, o título sai da
lista sozinho e volta para a cobrança no próximo ciclo. Quando o título está certo do jeito que
está, só o dono diz "Está certo" (nota opcional) e aquele motivo some daquele título.

> **v2 (2026-12-14) · simulação do financeiro na empresa 98:** a tela abria só para o dono, e o
> financeiro não tinha como arrumar nada a partir dela. Agora o financeiro entra com a permissão que
> já abre os títulos a receber, grava o celular do cliente na própria linha e vai ao título certo na
> Visão Unificada para valor, vencimento e título repetido. "Está certo" seguiu só do dono.

## Non-Goals

- Não muda valor em dinheiro nem vencimento aqui: isso é feito na Visão Unificada (link em cada
  linha), que tem as travas do valor. A única escrita desta tela fora da conferência é o celular do
  cliente (`contacts.mobile`).
- Não baixa, não cancela, não junta títulos e não manda mensagem a ninguém.
- Não usa IA: os motivos e os números saem do banco, por regra (`ConferenciaDeCobrancas`).

## Contrato de dados

| prop | origem | o que é |
|---|---|---|
| `titulos` | `fin_titulos` receber, aberto/parcial, sem apagados, com algum motivo ainda não conferido | `[{id, numero, cliente_id, cliente, vencimento, valor_total, valor_aberto, status, href, celular_editavel, motivos: [{motivo, rotulo, explicacao}]}]` |
| `totais` | idem | sempre os 7 motivos, na ordem da tela: `[{motivo, rotulo, quantidade, valor}]` (valor = soma do aberto) |
| `geral` | idem | `{quantidade, valor}`: cada título conta uma vez, mesmo com vários motivos |
| `conferidos` | `forja_motor_conferencias` | quantos pares título + motivo abertos já foram marcados como certos |
| `hoje` | relógio de America/Sao_Paulo | data usada nas contas de dias |
| `pode` | papel e permissões de quem abriu | `{papel: 'dono'\|'financeiro', marcar_certo, editar_celular, corrigir_no_financeiro}`: a tela só mostra o que funciona |

`href` abre o título na Visão Unificada com os filtros que ela lê (`UnificadoController::parseFilters`):
`/financeiro/unificado?lente=receber&busca=<número>&data_campo=vencimento&data_inicio=<venc>&data_fim=<venc>`.
Título sem número ganha o mesmo link sem `busca` (o dia do vencimento na aba A receber). Toda linha tem link.

`celular_editavel` = o título tem cliente cadastrado nesta empresa. Só nesse caso a linha
"Cliente sem celular" mostra o campo de celular; título sem cliente se arruma no financeiro.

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
| POST | `/forja/motor/conferencia/{titulo}` | `forja.motor.conferencia.marcar` | `{motivo, nota?}`: só o dono; marca o par título + motivo como certo (Inertia, redirect back); erro em `errors.conferencia` |
| POST | `/forja/motor/conferencia/{titulo}/celular` | `forja.motor.conferencia.celular` | `{celular}`: grava o celular do cliente do título em `contacts.mobile` (Inertia, redirect back); erro em `errors.celular` |

No grupo `forja/motor` (`web`, `SetSessionData`, `auth`, `language`, `timezone`,
`AdminSidebarMenu`, `CheckUserLogin`), com a checagem de quem entra no controller (`ConferenciaController`).

O conserto de valor, vencimento e título repetido usa as rotas da Visão Unificada, não desta tela:
`PUT /financeiro/unificado/{id}` (gaveta Editar) e `POST /financeiro/unificado/bulk` com `action=cancelar`.

## Quem faz o quê

| ação | dono (`Admin#<empresa>`) ou superadmin | financeiro |
|---|---|---|
| achar a tela | pelo motor ("Decisões do dia") e pelo menu | pelo menu: "Conferir cobranças" no grupo Finanças (`DataController::menuConferirCobrancas` da Forja, mesmas permissões de abrir; UC-MOTOR-395) |
| abrir a tela | sim | com `financeiro.contas_receber.view` ou `financeiro.dashboard.view` (as permissões que já abrem os títulos a receber na Visão Unificada), para quem vê todas as contas da empresa (US-FIN-102) |
| gravar o celular do cliente na linha | sim | com `customer.update` (a mesma de editar cliente) |
| arrumar valor, vencimento, título repetido | sim | na Visão Unificada, que pede `financeiro.dashboard.view` para editar e cancelar |
| "Está certo" | sim | não: é a decisão de cobrar o título do jeito que está |

Sem nenhuma das permissões de ver: 403. A tela do financeiro mostra o aviso "O que você pode fazer
aqui" com o que vale para ele, e em vez de "Está certo" a frase de que só o dono libera a cobrança.

## Regras

- Empresa = `session('user.business_id')`; quem entra está em "Quem faz o quê". Nenhuma empresa fixa
  no código. O serviço filtra `business_id` em toda tabela lida e na gravação do celular, inclusive
  nos joins de `contacts` e `transactions`: título de outra empresa, ou cliente que não é desta
  empresa, é recusado e nada é gravado.
- **Nada fica guardado sobre o conserto:** a lista é recalculada a cada leitura. Título arrumado
  (valor, vencimento, repetido cancelado, celular gravado) sai da lista na próxima leitura e sai de
  `idsBloqueados()`, então a cobrança do motor o leva no próximo ciclo.
- Celular: celular brasileiro com DDD (10 ou 11 dígitos, com ou sem pontuação, DDI 55 e zero de
  operadora aceitos pela normalização de `App\Services\Pessoa\CelularDoContato`); telefone fixo é
  recusado. Grava só os dígitos, sempre com o nono dígito. Vale para todos os títulos do cliente.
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
- **Financeiro:** aviso "O que você pode fazer aqui" abaixo do cabeçalho; a navegação volta ao
  financeiro (não às decisões do dono, que ele não abre). O link da linha diz "Arrumar no financeiro"
  para quem edita lançamentos e "Ver no financeiro" para quem só vê.
- **Erro no celular:** mensagem em `role="alert"` na própria linha.
