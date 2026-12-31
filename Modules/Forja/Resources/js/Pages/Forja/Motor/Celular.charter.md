---
page_id: forja-motor-celular
page: /forja/motor/celular
component: Modules/Forja/Resources/js/Pages/Forja/Motor/Celular.tsx
owner: wagner
status: draft
last_validated: "2026-12-13"
parent_module: Forja
related_adrs: [93, 453, 496, 497]
related_us: [US-FORJA-013, US-FORJA-012, US-FORJA-014]
tier: B
charter_version: 2
---

# Page Charter: /forja/motor/celular (Decisões do dia no celular)

> **Status:** `draft`. Promover para `live` é ato de [W].
>
> **Origem:** motor fase 4. Pedido do dono: "Quero receber as cobranças do dia no WhatsApp e
> aprovar dali, em menos de 2 minutos." A tela do computador (`Index.charter.md`) continua sendo
> a completa; esta é o atalho do celular. [ADR 0496](../../../../../../../memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md)
> item 4 (a decisão é do dono) e [ADR 0497](../../../../../../../memory/decisions/0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440.md)
> (aprovação vale para o texto exato que o dono viu).

## Mission

Mostrar ao **dono da empresa**, no celular, as propostas do motor que esperam por ele, com a
mensagem exata de cada cobrança, e deixar aprovar, editar o texto, deixar para depois, recusar com motivo ou aprovar
todas as mensagens de uma vez, e desfazer a aprovação nos primeiros minutos, com botões grandes,
sem login longo e sem o menu do sistema.

## Non-Goals

- Não mostra caixa, relatório, conversa, regras do dono, conferência nem decididas: isso fica na
  tela do computador.
- Não liga nem desliga envio, não cria regra e não muda configuração.
- Não dá acesso a nenhuma outra tela do sistema: o link não é login.
- Não manda nada ao cliente por conta própria: o envio segue pelo `AcaoAoCliente`, com as chaves.

## Acesso (o link do celular)

- O aviso diário traz um link assinado (`URL::temporarySignedRoute`, rota `forja.motor.celular.entrar`)
  com a empresa e o usuário do dono no caminho e validade de `projectmgmt.motor.celular_link_horas`
  (padrão 12 h, de 1 a 24). Trocar empresa, usuário ou validade quebra a assinatura: 403. Vencido: 403.
- Abrir o link **não faz login**. A sessão ganha a permissão `forja_motor_celular`
  (`{business_id, user_id, expira_em}`), lida só pelas rotas desta tela (`LinkDoCelular`). Se o
  navegador estava logado com outro usuário ou outra empresa, a sessão antiga é encerrada antes.
- Toda rota desta tela confere de novo, em todo pedido, que a permissão está no prazo e que o
  usuário ainda é dono (`DonoDaEmpresa`: mesma empresa, ativo, login liberado, papel `Admin#<empresa>`).
  O dono já logado no sistema também abre a tela, com a mesma conferência.
- Sem acesso: 403 com a frase "Abra pelo link do aviso, ou entre no sistema como dono da empresa".

## Contrato de dados

| prop | origem | o que é |
|---|---|---|
| `cartoes` | `forja_motor_tarefas` status `proposta`, grupo `tratado`, da empresa da permissão | até 30, por nota; mesmo formato de `propostas` da tela do computador (`MotorController::cartao`), com `mensagem` montada agora (hash incluído) |
| `total` | idem | quantas propostas esperam o dono (pode ser maior que `cartoes`) |
| `envioLigado` | `ChaveDeEnvio::ligado` | chave do sistema E chave da empresa |
| `motivosRecusa` | `DecisaoDoDono::MOTIVOS` | `[{chave, rotulo}]` |
| `desfazer` | `MotorController::janelasDeDesfazer` (a mesma consulta da tela do computador), da empresa da permissão | aprovações ainda na janela de desfazer, `[{lote, ate, tarefas[{id, titulo, cliente}]}]`; um lote é um grupo só |

## Rotas

| método | rota | nome | o que faz |
|---|---|---|---|
| GET | `/forja/motor/celular/entrar/{business}/{user}` | `forja.motor.celular.entrar` | rota assinada do aviso: grava a permissão e redireciona (303) para a tela |
| GET | `/forja/motor/celular` | `forja.motor.celular` | a tela |
| POST | `/forja/motor/celular/{tarefa}/decidir` | `forja.motor.celular.decidir` | aprovar (`preparado_hash`, `mensagem` editada opcional), `parquear` ("Depois") ou recusar (`motivo_tipo` + `motivo`); erro em `errors.decisao` + `errors.tarefa`; tarefa de outra empresa: 404 |
| POST | `/forja/motor/celular/lote` | `forja.motor.celular.lote` | "Aprovar as N mensagens": `itens[{tarefa, preparado_hash, mensagem?}]`, até 50, cada item conferido sozinho; falhas em `errors.lote` |
| POST | `/forja/motor/celular/{tarefa}/desfazer` | `forja.motor.celular.desfazer` | onda B: desfaz a aprovação ainda na janela (`DecisaoDoDono::desfazer`, origem celular); o cartão volta para decidir; erro em `errors.desfazer` + `errors.tarefa`; tarefa de outra empresa: 404 |
| POST | `/forja/motor/celular/lote/{lote}/desfazer` | `forja.motor.celular.lote.desfazer` | onda B: desfaz o lote inteiro (`desfazerLote`, origem celular), só se todos ainda estão na janela; erro em `errors.desfazer` |

Grupo `forja/motor/celular` com `web` e `throttle:60,1`, **sem** `auth` (de propósito); a rota de
entrada tem `signed`. Controller: `CelularController` (estende o `MotorController` só para montar o
cartão do mesmo jeito).

## Regras

- Empresa = a da permissão da sessão (ou `session('user.business_id')` do dono logado), nunca do
  pedido. Toda consulta repete `business_id` e roda com a empresa no contexto (ADR 0453).
- Aprovar passa pela `DecisaoDoDono` de sempre: o hash do texto visto tem de bater com a mensagem
  montada agora, senão "A mensagem mudou desde que você viu. Confira de novo." O recibo em
  `jana_acao_aprovacoes` grava `contexto.origem = celular`; a recusa grava `explicacao.recusa.origem`.
- "Aprovar as N mensagens" só leva cartões com mensagem pronta, cada um com o texto que está na tela;
  pede uma segunda confirmação com a soma em jogo. Ação sem mensagem se aprova uma a uma.
- Uma coluna, cabe em 375 px, botões de 48 a 56 px de altura, texto de 16 px, sem tabela.
- Texto da tela em português simples, sem termo técnico e sem travessão.

## Aviso ao dono (`AvisoAoDonoNoCelular`, comando `forja:motor:aviso-celular`)

Desde a US-FORJA-014 ("Avisos no meu WhatsApp", na tela do computador):

- Resumo da manhã: na hora escolhida (`forja_motor_politicas.hora_resumo`, padrão 06:00) no fuso da
  empresa (`business.time_zone`), até 3 horas depois, uma vez por dia, só com proposta pendente.
  Texto: "Bom dia! Resumo do motor de hoje. Primeiro: <cartão>. Você tem N cobranças para aprovar
  hoje, total R$ X" + os códigos dos primeiros cartões + link novo + "Para aprovar por aqui, responda
  o código do cartão. Cobrança e pagamento só pelo link."
- Check-in: de 3 em 3 horas entre 9h e 22h (fuso da empresa), só com cartão urgente (`aviso = imediato`)
  ainda não avisado (`forja_motor_tarefas.avisada_dono_em`); o mesmo cartão nunca é avisado duas vezes.
- Resposta (`CodigoDoCartao` + `RespostaDoDonoNoWhatsapp`): do número reservado para o dono, o código
  curto do cartão ("ABC4") aprova aquele cartão pela mesma `DecisaoDoDono` (hash do texto visto, recibo
  com origem `whatsapp`), uma vez, por `codigo_whatsapp_minutos` (padrão 30); "desfaz ABC4" desfaz na
  janela de desfazer. Texto do cartão mudou = recusado. Cobrança e pagamento nunca por código: a resposta
  manda o link. "resumo" devolve o resumo do dia; pergunta vai para a conversa com o motor; o resto
  devolve um link novo (no máximo um a cada 2 min, 30 por dia). 5 códigos errados seguidos = 15 min só
  pelo link. Esta tela mostra o código em cada cartão ("Responda ABC4 no WhatsApp para aprovar").
- Destinatário: o dono cadastrado (`business.owner_id`), conferido como dono. Usuário interno, nunca cliente.
- Ligado só por empresa: `forja_motor_politicas.resumo_whatsapp` (padrão false). A chave geral
  `projectmgmt.motor.aviso_dono_celular` vem `true` e só serve para desligar todas numa emergência.
- Uma linha por aviso em `forja_motor_avisos_dono` (`tipo` resumo, checkin ou resposta + `janela`),
  gravada antes do envio.
- Canal: contrato `App\Contracts\Atendimento\AvisaUsuarioWhatsapp`, implementado pelo módulo Whatsapp
  (`AvisoAoDonoPeloNotificador`, modo sigiloso). Sem o módulo, o padrão só registra no log.
  Celular do dono igual ao número do canal: não sai e a tela diz "o celular do dono precisa ser
  diferente do número do canal". O celular do dono sai da caixa de entrada e do robô de menu.
- O link é credencial: vai só no texto entregue ao canal. Log e banco guardam o texto com o marcador
  `[link da tela do celular]` e os números (quantas, total, resultado).
- Agendamento: `forja-motor-aviso-celular`, a cada 15 min, só em live.

## Estados

- **Vazio:** "Tudo decidido por hoje. Quando o motor tiver algo novo, você recebe outro aviso."
- **Com cartões:** um cartão por proposta, e a barra fixa "Aprovar as N mensagens" quando há 2 ou mais prontas.
- **Depois de decidir:** a tela volta sem o cartão decidido e com a frase do resultado no topo.
- **Acabou de aprovar (onda B):** no topo, cada aprovação ainda na janela de desfazer (um cartão ou
  o lote) com "Aprovada: dá para desfazer até HH:MM" (hora de Brasília) e um botão grande Desfazer
  (ou "Desfazer o lote") com o tempo que falta. A contagem roda no aparelho, sem pedir nada ao
  servidor. Quando o tempo acaba, o botão some e a linha diz "O tempo para desfazer acabou. A ação
  segue na próxima rodada." Desfazer devolve o cartão para a lista desta tela, com a frase do resultado.
- **Erro:** no próprio cartão (`role="alert"`) ou no topo, para o lote.
