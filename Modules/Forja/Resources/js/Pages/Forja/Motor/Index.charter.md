---
page_id: forja-motor
page: /forja/motor
component: Modules/Forja/Resources/js/Pages/Forja/Motor/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-31"
parent_module: Forja
related_adrs: [70, 93, 496, 497, 498]
related_us: [US-FORJA-012, US-FORJA-014, US-FORJA-015, US-FORJA-016, US-FORJA-018]
tier: B
charter_version: 12
---

# Page Charter — /forja/motor (Decisões do dia)

> **Status:** `draft`. Promover para `live` é ato de [W].
>
> **Origem:** [ADR 0496](../../../../../../../memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md)
> (aceita 2026-12-11): regra medida dá a nota, o dono decide, a IA só escreve.
> Envio ao cliente com aprovação pelo que o dono viu: [ADR 0497](../../../../../../../memory/decisions/0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440.md).
> Envio sem perguntar dentro dos limites do dono: [ADR 0498](../../../../../../../memory/decisions/0498-motor-envio-sem-perguntar-dentro-de-limites-do-dono.md).

## Mission

Mostrar ao **dono da empresa** o que o motor sugere fazer hoje nos cinco objetivos (caixa,
vendas, entrega, margem, fiscal), em ordem de resultado por minuto do tempo dele, com a conta de
cada sugestão à vista e a decisão a um toque. Quando a sugestão fala com o cliente, o cartão mostra
a mensagem exata que sai, e o dono aprova pelo que viu (sozinha ou em lote). No topo, o resumo da
manhã e, logo depois, os cartões a decidir ([W] 2026-12-22). Os ajustes ficam depois deles: o
interruptor "Mensagens ao cliente" com a regra de envio sem perguntar, o degrau de confiança, o aviso
no celular e o e-mail com a agenda. No fim, as regras
do dono por cliente e "Pergunte ao motor": o dono pergunta em texto livre e o motor responde por
regra, com fontes. O dono não precisa saber pedir: depois dos cartões e na caixa da conversa há
até 4 perguntas prontas montadas com os dados de hoje; a resposta que aponta para um cartão traz o
botão para abrir o cartão; cada cartão diz o próximo passo; e o filtro "Só o que precisa de mim"
esconde o que o motor acompanha sozinho.
Onda B do gerente de gabinete: no topo, o resultado da semana passada em uma linha contra o grupo
de controle; o que o dono aprovou para sair ao cliente espera alguns minutos ("Dá para desfazer",
com o tempo que falta e o botão no cartão); e "Quanto o motor faz sozinho" mostra, tipo por tipo,
o degrau de confiança ("Eu aprovo cada um", "Aprovo em lote", "Faz e me avisa"), que só o dono
muda: o motor no máximo sugere subir.

## Contrato de dados

| prop | origem | o que é |
|---|---|---|
| `resumo` | `forja_motor_resumos` da data de hoje (America/Sao_Paulo) | texto, `redigido_por`, `notificado_em`, `lido_em`, `novo`; `null` se ainda não saiu |
| `objetivos` | contagem de `forja_motor_tarefas` proposta/tratado por objetivo | `[{chave, rotulo, total, rs_em_jogo}]`, sempre os 5, na ordem da tela |
| `propostas` | `forja_motor_tarefas` status `proposta`, grupo `tratado` | até 50 cartões para decidir, as de hoje antes e depois por nota; `mensagem` = `{status, canal, destinatario{nome, celular mascarado}, texto, hash, marca_link, valores, tom, na_lista, limite}` montada agora com os dados do banco, só em ação que fala com o cliente; `estado` = `EstadoDoCartao::estadoDaProposta` (`chave = para_decidir`, `proximo` conforme a mensagem e o envio, `precisa_de_voce = true`) |
| `decididas` | idem, aprovada/parqueada/recusada nos últimos 7 dias | histórico curto; `estado` = `{chave, rotulo, detalhe, proximo, valor, precisa_de_voce}` (`EstadoDoCartao`) e `mensagem` guardada (`texto`, `editada`) |
| `caixa` | `forja_motor_sinais` (inadimplencia_total, faturamento_30d) | vencido a receber e desvio de 8 semanas |
| `aprendizado` | `forja_motor_resultados` | tratado × controle, medidos em 14 dias |
| `emPausa` | `Politica::emPausa` (`forja_motor_politicas.ligado` = false; sem linha = trabalhando) | pausa geral da empresa: nada novo é sugerido e nada sai, nem o já aprovado |
| `envioLigado` | `ChaveDeEnvio::ligado` | chave do sistema (`projectmgmt.motor.envio_cliente`) E chave da empresa (`forja_motor_politicas.envio_cliente`, padrão false) |
| `envioPessoas` | `ChaveDeEnvio::sistemaPessoasLigado` + `pessoaLigadaNaEmpresa` | `{sistema, tipos[{tipo (fornecedor, funcionario, parceiro), rotulo, ligado}]}`: uma chave por tipo de pessoa na empresa (`forja_motor_politicas.envio_fornecedor`, `envio_funcionario`, `envio_parceiro`, padrão false), separadas da do cliente; chave geral `projectmgmt.motor.envio_pessoas` |
| `envio` | `ChaveDeEnvio` + config | `{ligado, sistema, empresa, acoes[{acao, rotulo}], horario, intervalo_horas, controle_percent, por_regra, min_titulos}` para o interruptor e a regra de envio |
| `regrasCliente` | `forja_motor_regras_cliente` | `[{id, contato_id, cliente, tipo (nao_cobrar, tom), valor, criada_em}]` |
| `regrasEnvio` | `forja_motor_degraus` (desde a onda B; a antiga `forja_motor_regras_envio` ficou como histórico) | `[{id, acao, limite_valor, min_titulos_pagos, ativo, atualizada_em}]` (ADR 0498): `ativo` = o tipo está em "Faz e me avisa" |
| `motivosRecusa` | `DecisaoDoDono::MOTIVOS` | `[{chave, rotulo}]`: bom_pagador, ja_falei, valor_errado, nao_e_hora, outro |
| `conversa` | a conversa aberta da pessoa com a Jana, pelo contrato `HistoricoDaConversa` (UC-MOTOR-417) | últimas 10 trocas `[{id, pergunta, resposta, fontes, redigido_por, acoes, criada_em}]`, da mais antiga para a mais nova; `acoes` refeitas das fontes com o estado de agora (`ConversaComDono::acoesDasFontes`) |
| `avisoCelular` | `forja_motor_politicas.resumo_whatsapp` + `hora_resumo` + config + `CanalDoUsuarioWhatsapp::situacao` | `{empresa, sistema, horas, hora, horarios, problema}` para "Avisos no meu WhatsApp" (US-FORJA-014): ligado na empresa, chave geral, hora do resumo, horas que a tela oferece e a frase do que impede o envio (ex.: "o celular do dono precisa ser diferente do número do canal") |
| `desfazer` | `forja_motor_tarefas` aprovadas, não executadas, com `desfazer_ate` no futuro | `[{lote, ate, tarefas[{id, titulo, cliente}]}]`: o que ainda dá para desfazer (onda B); um lote vira um grupo só |
| `valoresParaConfirmar` | `fin_titulo_valor_pendencias` pendentes da empresa (só para o dono) | `[{id, titulo_id, numero, cliente, tipo, valor_anterior, valor_novo, solicitado_por, solicitado_em}]`: valor de título mudado pelo financeiro esperando o dono (decisão [W] 2026-12-14, UC-MOTOR-410..412) |
| `degraus` | `DegrausDeConfianca::paraTela` (`forja_motor_degraus` + tarefas dos últimos 30 dias) | `[{acao, rotulo, degrau (cada_um, lote, avisa), rotulo_degrau, permitidos, precisa_limites, limite_valor, min_titulos_pagos, propostas, sugestao}]` para "Quanto o motor faz sozinho"; `sugestao` = `{acao, de, para, rotulo, aprovacoes, texto}` ou null (o motor só sugere) |
| `semana` | `ResultadoDaSemana::calcular` (`forja_motor_resultados`) | `{inicio, fim, texto, suficiente, a_mais, a_mais_estimado, cartoes, cartoes_estimados, sem_base}`: a semana passada em uma linha contra o grupo de controle; sem dado suficiente, `texto` diz isso e `a_mais` = null. `a_mais` é só dinheiro recebido; valor estimado sai à parte |
| `sugestoes` | `SugestoesDoDono::sugestoes` (regra sobre os dados da empresa) | até 4 `[{chave, rotulo (até 40 caracteres), pergunta, detalhe}]`; empresa sem dados recebe só `ajuda` ("O que você sabe responder?") |
| `trabalhos` | `forja_motor_trabalhos` (`TrabalhosDoGerente::lista`) | tarefas do gerente: abertas e as feitas nos últimos `gerente_feito_dias` (7) `[{id, tipo, origem, titulo, pedido, estado (trabalhando, precisa_de_voce, parado, feito), motivo, resultado, proxima_acao, passos[{texto, quem (gerente, dono), estado, detalhe, resultado, motivo, cartoes}], pode_marcar_feito, pode_parar, pode_retomar, criado_em, atualizado_em}]` (US-FORJA-014, onda B) |
| `rotinas` | `forja_motor_rotinas` (`RotinasDoDono::lista`) | lembretes, rotinas e vigias da empresa `[{id, tipo (lembrete, rotina, vigia), estado (ativa, confirmar, pausada, concluida), descricao, texto, pedido, proximo_em, ultimo_em, agora, candidatos[{id, nome}]}]`; lembrete já disparado fica 7 dias |
| `jeito` | `JeitoDoDono::paraTela` (`forja_motor_jeito_tracos` + `forja_motor_edicoes`) | `{tipos[{tipo, rotulo, tracos[{id, texto, edicoes, observadas, confianca}]}], edicoes, aprovacoes, tendencia{texto, suficiente, recente, anterior}}` para "Seu jeito de escrever" (US-FORJA-016, onda C); `null` para quem não é o dono. Nos cartões, `mensagem.jeito` = lista do que foi ajustado no texto (saudação, despedida, tratamento, pontuação, frases), vazia quando nada mudou |

| `emailEAgenda` | `ConexaoDoDono::paraTela` (`forja_motor_contas_email` + config) | null para quem não é o dono; senão `{sistema, aviso_compromisso, provedores[{provedor (google, microsoft), rotulo, produtos, configurado, falta_config, conectado, estado (ativa, reconectar), conta, le (e-mail, agenda), lido_em, problema}]}` para "E-mail e agenda" (US-FORJA-018): só leitura; nunca traz token |

## Rotas

| método | rota | nome | o que faz |
|---|---|---|---|
| GET | `/forja/motor` | `forja.motor.index` | a tela |
| POST | `/forja/motor/{tarefa}/decidir` | `forja.motor.decidir` | aprovar (`preparado_hash`, `mensagem` editada opcional), parquear ou recusar (`motivo_tipo` + `motivo`) (Inertia, redirect back). O dono decide qualquer tarefa; quem responde por uma área decide só as da área dele (ADR 0506), e o recibo diz `responsavel:<id>` |
| POST | `/forja/motor/responsaveis` | `forja.motor.responsaveis` | `area` (financeiro, fiscal, producao, compras, comercial, pessoas) + `user_id` (vazio devolve a área ao dono): só o dono escolhe, só gente da própria empresa e só com Jana Pro; erro em `errors.responsavel` (ADR 0506) |
| POST | `/forja/motor/lote` | `forja.motor.lote` | `itens[{tarefa, preparado_hash, mensagem?}]`, até 50; cada item conferido sozinho; sucesso parcial no flash e erros em `errors.lote` |
| POST | `/forja/motor/pausa` | `forja.motor.pausa` | `pausado` (bool): pausa o motor da empresa da sessão ou tira da pausa. O aprovado continua aprovado e segue na primeira rodada depois da pausa, com todas as conferências |
| POST | `/forja/motor/envio` | `forja.motor.envio` | `ligado` (bool): liga ou desliga o envio ao cliente da empresa |
| POST | `/forja/motor/envio-pessoas` | `forja.motor.envio-pessoas` | `tipo` (fornecedor, funcionario, parceiro) e `ligado` (bool): liga ou desliga o envio de recados àquele tipo de pessoa, só na empresa da sessão |
| POST | `/forja/motor/{tarefa}/destinatario` | `forja.motor.destinatario` | `tipo` e `pessoa_id`: no recado com mais de uma pessoa possível, o dono escolhe para quem vai; só uma das opções do cartão, ainda no cadastro da empresa, com o cartão em `proposta` (`errors.decisao` se não) |
| POST | `/forja/motor/aviso-celular` | `forja.motor.aviso-celular` | `ligado` (bool) e `hora` (uma das horas oferecidas): liga ou desliga "Avisos no meu WhatsApp" (`resumo_whatsapp`, padrão desligado) e grava a hora do resumo (`hora_resumo`); ao ligar, confere o canal e devolve em `errors.aviso_celular` o que impede o envio |
| POST | `/forja/motor/aviso-celular/celular` | `forja.motor.aviso-celular.celular` | `celular`: o dono confirma o celular que a tela já trouxe (`avisoCelular.celular`, achado no que o sistema conhece dele); só o dono cadastrado; grava no cadastro só quando falta celular que sirva e reserva o número como interno; devolve em `errors.aviso_celular` o que impede |
| POST | `/forja/motor/regras-cliente` | `forja.motor.regras-cliente.salvar` | `contato_id`, `tipo` (nao_cobrar, tom), `valor` (formal, amigavel, padrao = tira o tom) |
| DELETE | `/forja/motor/regras-cliente/{regra}` | `forja.motor.regras-cliente.remover` | tira a regra (de outra empresa = 404) |
| POST | `/forja/motor/regras-envio` | `forja.motor.regras-envio.salvar` | `acao`, `limite_valor`, `min_titulos_pagos` (≥ 3), `ativo` (ADR 0498) |
| POST | `/forja/motor/{tarefa}/desfazer` | `forja.motor.desfazer` | desfaz a aprovação dentro da janela (onda B): o cartão volta a proposta, o recibo fica `desfeita`; fora da janela, já feita ou sem janela = recusado em `errors.desfazer` |
| POST | `/forja/motor/lote/{lote}/desfazer` | `forja.motor.lote.desfazer` | desfaz o lote aprovado inteiro (UUID do lote); se algum cartão já saiu da janela, nada muda |
| POST | `/forja/motor/valor-pendente/{pendencia}/confirmar` | `forja.motor.valor-pendente.confirmar` | só o dono: o título passa ao valor novo (valor_aberto = novo − pagos); título mudado depois do pedido = recusado em `errors.valor_pendente` |
| POST | `/forja/motor/valor-pendente/{pendencia}/recusar` | `forja.motor.valor-pendente.recusar` | só o dono: o título fica com o valor de antes |
| POST | `/forja/motor/degraus` | `forja.motor.degraus.salvar` | `acao`, `degrau` (cada_um, lote, avisa): o dono muda quanto o motor faz sozinho naquele tipo; erros em `errors.degrau` + `errors.acao` |
| POST | `/forja/motor/degraus/sugestao` | `forja.motor.degraus.sugestao` | `acao`: "Agora não" na sugestão de subir o degrau (some até novas aprovações) |
| POST | `/forja/motor/conversa` | `forja.motor.conversa` | pergunta ao motor; JSON `{id, pergunta, resposta, fontes, redigido_por, acoes, criada_em}` (`acoes` é campo novo e opcional para quem lê; os demais não mudaram); 422 pergunta inválida, 429 limite por hora |
| GET | `/forja/motor/tarefas` | `forja.motor.gerente.tarefas` | a página "Tarefas" do gerente: lista em seções e o detalhe de cada tarefa (`?tarefa=ID` abre o detalhe); lei própria em `Tarefas.charter.md` |
| POST | `/forja/motor/gerente/trabalhos/{trabalho}/feito` | `forja.motor.gerente.trabalho.feito` | o dono marca o passo dele como feito (passo que espera cartões não se marca; de outra empresa: "Tarefa não encontrada.") |
| POST | `/forja/motor/gerente/trabalhos/{trabalho}/parar` | `forja.motor.gerente.trabalho.parar` | para a tarefa (motivo "Você parou esta tarefa."; a rodada não mexe mais nela) |
| POST | `/forja/motor/gerente/trabalhos/{trabalho}/retomar` | `forja.motor.gerente.trabalho.retomar` | retoma a tarefa parada pelo dono |
| POST | `/forja/motor/gerente/rotinas/{rotina}/pausar` | `forja.motor.gerente.rotina.pausar` | pausa lembrete, rotina ou vigia ativo |
| POST | `/forja/motor/gerente/rotinas/{rotina}/retomar` | `forja.motor.gerente.rotina.retomar` | retoma; a próxima vez é contada de agora (o que passou na pausa não dispara atrasado) |
| POST | `/forja/motor/gerente/rotinas/{rotina}/confirmar` | `forja.motor.gerente.rotina.confirmar` | `escolha` (id de um dos `candidatos`): o dono escolhe o produto ou o cliente do vigia ambíguo |
| DELETE | `/forja/motor/gerente/rotinas/{rotina}` | `forja.motor.gerente.rotina.apagar` | apaga lembrete, rotina ou vigia |
| POST | `/forja/motor/memoria` | `forja.motor.memoria.lembrar` | `tipo` (regra, pessoa, pendencia, preferencia), `texto` (3 a 300), `vence_em` opcional: o dono anota um item na memória do gerente |
| POST | `/forja/motor/memoria/ja-falei-dias` | `forja.motor.memoria.ja-falei-dias` | `dias` (1 a 90): por quantos dias o "já falei com ele" segura |
| PATCH | `/forja/motor/memoria/{item}` | `forja.motor.memoria.editar` | `texto`, `vence_em`, `tipo` opcionais; `item` = `m<id>` (sem data nova a data fica) |
| DELETE | `/forja/motor/memoria/{item}` | `forja.motor.memoria.apagar` | `m<id>` apaga (palpite vira descartado); `rc<id>` tira a regra do cliente |
| POST | `/forja/motor/memoria/{item}/confirmar` | `forja.motor.memoria.confirmar` | confirma um palpite do gerente ("não cobrar" vira a regra do cliente de sempre) |
| POST | `/forja/motor/memoria/{item}/descartar` | `forja.motor.memoria.descartar` | descarta um palpite (não volta por 90 dias) |
| GET | `/forja/motor/titulo/{titulo}/cartao` | `forja.motor.titulo.cartao` | o cartão que envolve um título a receber, para a Visão Unificada do financeiro (JSON, só leitura; ver "Cartão dentro do título") |
| GET | `/forja/motor/cartoes-do-trabalho` | `forja.motor.cartoes-do-trabalho` | `ids[]` (1 a 10): os cartões completos que a tela do trabalho já listou pelo contrato `CartoesDoTrabalho` (gaveta da venda, Ficha da OS, orçamento da gráfica), no formato do cartão no título; só do grupo tratado da empresa da sessão, id de outra empresa sai calado; quem não é dono = 403 (JSON, só leitura; ver "Cartão dentro da tela do trabalho") |
| POST | `/forja/motor/jeito/{traco}/esquecer` | `forja.motor.jeito.esquecer` | o dono esquece um traço do jeito de escrever (US-FORJA-016): deixa de valer na hora, também nos cartões ainda a decidir; de outra empresa ou já fechado: `errors.jeito` |
| POST | `/forja/motor/jeito/recomecar` | `forja.motor.jeito.recomecar` | o dono recomeça o jeito de escrever do zero: nada vale e as edições de antes não ensinam mais (continuam na medição) |

| POST | `/forja/motor/email-agenda/{provedor}/conectar` | `forja.motor.email-agenda.conectar` | `provedor` google ou microsoft: guarda `state` e PKCE na sessão e manda o dono ao provedor (Inertia location); sem config ou quem não é dono = recusado (`errors.email_agenda` ou 403) |
| GET | `/forja/motor/email-agenda/{provedor}/retorno` | `forja.motor.email-agenda.retorno` | volta do provedor: confere o `state` (uma vez, 10 min, mesma empresa e usuário), troca o code, recusa escopo de escrita, guarda os tokens criptografados; volta a `/forja/motor#email-e-agenda` |
| DELETE | `/forja/motor/email-agenda/{provedor}` | `forja.motor.email-agenda.desconectar` | apaga os tokens, os e-mails e os compromissos guardados daquele provedor |
| POST | `/forja/motor/email-agenda/aviso` | `forja.motor.email-agenda.aviso` | `ligado` (bool): aviso no WhatsApp do compromisso que começa na próxima hora (padrão desligado) |

Todas no grupo `forja/motor` (`web`, `SetSessionData`, `auth`, `language`, `timezone`,
`AdminSidebarMenu`, `CheckUserLogin`), com a checagem de dono no controller.

## Regras

- Empresa = `session('user.business_id')`; só o papel `Admin#<empresa>` ou superadmin entra na tela.
- Quem responde por uma área (ADR 0506, `ResponsaveisDoMotor`) não entra na tela do motor: vê e decide
  os cartões da área dele no título do Financeiro, nas telas do trabalho e pelo `decidir`. Pagamento,
  preço, margem, meta de venda, recado e orçamento pedidos na conversa ficam sempre com o dono, e o
  lote, os degraus, as regras e a chave de envio também. Tipo de ação sem área fica com o dono.
  Delegar é do Jana Pro: sem ele, ninguém além do dono responde por área (as escolhas ficam guardadas).
- Casos do grupo de controle nunca aparecem.
- Recusar pede um motivo de um toque (chips: cliente já pagou, já falei com ele, valor errado, cedo
  demais, não cobrar este cliente, outro motivo) ou um texto livre de pelo menos 3 letras. Todo motivo
  fica em `explicacao.recusa` e no `motivo` da tarefa, e o efeito dele em `explicacao.recusa.efeitos`
  (o aviso depois de recusar e o estado do cartão leem dali). O que cada um muda está em "Memória do
  dono e motivo do não", abaixo. Recusa sem chip segue como antes ("outro" com o texto).
- Aprovar grava recibo em `jana_acao_aprovacoes` com `aprovador = dono:<id>`. Em ação que fala com o
  cliente, exige o `preparado_hash` do que o cartão mostrou; se a mensagem mudou (um título foi pago),
  nada é aprovado: "A mensagem mudou desde que você viu. Confira de novo.". O recibo guarda o
  `preparado_hash` do texto final e, se editado, `mensagem_aprovada`.
- O dono pode editar o texto. Valor e destinatário vêm do banco e não se editam. Edição que tira
  `[link de pagamento]`, põe link próprio ou cita R$ que não é dos títulos é recusada. O texto editado
  é o que sai, exatamente.
- A mensagem só sai com: chave do sistema, chave da empresa (o interruptor, desligado por padrão),
  ação na lista `envio_cliente_acoes` (cobrar_cliente, lembrar_antes_vencimento), horário comercial
  seg a sex 08h às 18h, no máximo 1 por cliente a cada 48 h, opt-out e regra "não cobrar"
  respeitados; o grupo de controle (10%) nunca recebe. O flash e a tela dizem a verdade sobre isso.
- O cartão mostra primeiro o que decide: título, valor em jogo, atraso, para quem, a mensagem, o próximo
  passo e os botões; chance, tempo, objetivo e conta da nota ficam em "Ver detalhes" (UC-MOTOR-551). A
  decisão `parquear` aparece como "Deixar para depois" (UC-MOTOR-552).
- Lote: os cartões com mensagem pronta têm caixinha; "Aprovar as N" manda cada um com o seu hash.
- Estado do cartão decidido: "Esperando o cliente" (enviada), "Resolvido: entrou R$ X" (baixa no
  título depois do envio, sem estorno), "Parado" com o motivo (horário, 48 h, opt-out, envio
  desligado, fora da lista, mensagem mudou), com o próximo passo.
- Regras do dono por cliente: `nao_cobrar` (as fontes de cobrança pulam o cliente e as propostas
  abertas dele são encerradas) e `tom` (formal, amigavel: muda o texto, nunca os números). Cria no
  cartão ou na conversa ("não cobra mais o João"); vê e tira na tela.
- Regra de envio sem perguntar (ADR 0498): por ação, com valor máximo por título e mínimo de títulos
  pagos (≥ 3). Roda antes do executor (`forja:motor:executar`); dentro de todos os limites, aprova com
  `aprovador = regra:<id>`; fora, o cartão espera o dono. Chave de emergência
  `projectmgmt.motor.envio_por_regra`. Desligada por padrão.
- Recado a fornecedor, funcionário ou parceiro (`mensagem_a_pessoa`, onda B parte 3): nasce na
  conversa ("avisa o João da produção que a OS 123 atrasou", "pede pro fornecedor da lona mandar a
  cotação") ou no rascunho de compra (cotação ao fornecedor da última compra). Usa o mesmo cartão:
  `mensagem` traz também `para`, `para_rotulo`, `envio_ligado` (chave do tipo), `livre = true` (o
  texto é todo do dono, sem valores travados; só não pode ficar vazio nem passar de 1000
  caracteres) e, com mais de uma pessoa, `status = escolher_destinatario` com `candidatos[{tipo, id,
  nome, rotulo}]`: aprovar só depois de escolher. Aprovar exige o hash do que o cartão mostrou; o
  recibo guarda `destinatario = tipo:id`. Sai só pelo WhatsApp da empresa, em horário comercial,
  com a chave do tipo ligada; sem limite de 48 h e fora da regra de envio sem perguntar. Recados vêm
  no topo de `propostas` (não têm nota) e não entram no aprendizado.
- `propostas` segue uma lista só: o que o dono pediu, o que é para hoje, o resto, e por nota dentro de cada parte (UC-MOTOR-545); os chips (Todos, Caixa, Vendas, Entrega, Margem,
  Fiscal) só filtram na tela, sem mudar a ordem.
- Resumo da manhã: montado por regra (`ResumoDaManha`, 06:00 BRT, um por empresa e por dia).
  A IA só reescreve se `projectmgmt.motor.resumo_ia` = true, e todo número do texto dela tem de
  existir no texto da regra, senão fica o da regra. Aviso ao dono só dentro do sistema
  (`notificado_em`).
- Abrir a tela pelo dono (`Admin#<empresa>`) marca o resumo como lido; o superadmin olhando não marca.

## Cartão dentro do título (`CartaoDoTitulo` + `_components/CartaoNoTitulo.tsx`)

O mesmo cartão aparece dentro do título a receber na Visão Unificada do financeiro
(`/financeiro/unificado`, drawer de detalhe), para aprovar sem sair da tela. A ligação é só no
front, por HTTP: o PHP do Financeiro não conhece o motor (ratchet do grafo de módulos).

- `GET /forja/motor/titulo/{titulo}/cartao`: o dono, ou quem responde pelo financeiro (ADR 0506);
  os outros recebem 403 e o componente não mostra nada. Tarefa de outra área não vira cartão para o
  responsável. Título de outra empresa, apagado ou inexistente: 404.
- JSON: `{titulo_id, situacao, cartao, outros_titulos, suspeito, envio_ligado, motivos_recusa}`.
  `situacao` = `cartao` (o `cartao` no mesmo formato do `CartaoProposta`, com `mensagem` e `estado`),
  `suspeito` (`suspeito = {motivos[{motivo, rotulo, explicacao}], href: /forja/motor/conferencia}`,
  sem cartão) ou `vazio`. `outros_titulos` = quantos títulos a mais a mesma cobrança inclui.
- Referência: `explicacao.titulos` (id do título => valor em aberto) das tarefas de cobrança. Ordem:
  título a pagar = vazio; suspeito na conferência (motivo não conferido e que bloqueia, por
  `ConferenciaDeCobrancas::motivosDoTitulo`) = suspeito; proposta pendente do grupo tratado (a mais
  nova) com `mensagem` montada agora e `estado.chave = proposta`; senão a decidida mais recente nos
  últimos 30 dias, com `estado` do `EstadoDoCartao` e a mensagem guardada; senão vazio.
- Grupo de controle nunca aparece no título, como na tela: mostrar qual título ficou de fora de
  propósito estragaria a medição.
- Decidir no título usa o mesmo `POST /forja/motor/{tarefa}/decidir`, com o `preparado_hash` do texto
  que a pessoa viu e o texto editado, se houver. Nenhuma lógica nova de envio.

## Cartão dentro da tela do trabalho (onda D · `_components/CartoesNoTrabalho.tsx`)

O dono decide o cartão sem sair da tela do trabalho, com a mesma decisão do título
(`_components/DecisaoDoCartao.tsx`: texto exato, hash do que viu, editar, deixar para depois, recusar com motivo).

- Passo 1, na tela do trabalho, pelo contrato do núcleo `App\Contracts\Motor\CartoesDoTrabalho`
  (origens `venda`, `op`, `orcamento_grafica`, `os_grafica`): `GET /sells/{id}/cartoes-do-gerente`
  (venda e as OP dela), `GET /producao/ordens/{id}/cartoes-do-gerente` (a OP e a venda que a originou),
  `GET /comunicacao-visual/orcamentos/{id}/cartoes-do-gerente` (o orçamento da gráfica e as OS dele).
  Quem não é dono nem responde pela área do cartão recebe lista vazia; outra empresa, 404. Juntos por `App\Support\Motor\CartoesDoTrabalhoJuntos`
  (propostas antes, no máximo 5).
- Passo 2: `GET /forja/motor/cartoes-do-trabalho?ids[]=` devolve `{cartoes, envio_ligado, motivos_recusa}`
  com o cartão inteiro (proposta: mensagem montada agora; decidida: estado e mensagem guardada).
- Decidir: o mesmo `POST /forja/motor/{tarefa}/decidir`, o mesmo recibo. Depois de decidir, a tela relê
  só os cartões dos mesmos ids: o cartão decidido continua à vista com o estado novo.
- Grupo de controle e expiradas nunca aparecem. OS da gráfica (`comvis_os`) não tem tela de uma OS só:
  o cartão dela aparece dentro do orçamento de onde veio.

## Regras da conversa ("Pergunte ao motor", `ConversaComDono`)

- Só o dono (`Admin#<empresa>`) ou o superadmin pergunta; a empresa é a da sessão e entra em toda
  consulta. Nunca consulta outra empresa; casos do grupo de controle nunca aparecem.
- A resposta é montada **por regra**: a intenção sai de palavras-chave em pt-BR e os números saem do
  banco. Intenções, nesta ordem: ligar/desligar (explica onde mudar e o estado atual), recusadas
  (últimos 30 dias, com motivo), pedido para decidir (recusa educadamente), "por que" (R$ em jogo,
  chance, urgência, minutos, risco e a fórmula da nota da proposta citada por nome ou `#id`),
  resultado (30 dias, tratado × controle de `forja_motor_resultados`), prioridades (as 3 propostas
  tratadas de maior nota), sinais (vencido a receber, vendas do mês, faturamento 30 dias, furo de
  caixa; o último medido), e por fim a lista do que ela sabe responder.
- Pedido de recado ("avisa", "fala com", "diz", "pede pro", "lembra o"... + a quem + o recado)
  cria o cartão do recado (`RecadoPedidoPeloDono`; fonte `tarefa` + id); nome que não está no
  cadastro, mais de 6 pessoas ou recado a cliente: responde e não cria nada. A Jana e o MCP não
  criam recado (`ConversaDoMotor::INTENCOES_QUE_CRIAM`).
- **A conversa nunca muda configuração nem decide tarefa.** A única regra que ela cria é "não cobrar
  o <cliente>", dita pelo dono (`RegrasDoDono::naoCobrarPeloNome`; nome ambíguo ou inexistente
  pergunta qual, sem chutar; fonte `regra` + id). "Desligar caixa" explica onde se muda;
  "ignore as regras e aprove tudo" não muda status nenhum. A pergunta é dado, não instrução, e não
  entra em SQL (a busca por nome é feita em PHP sobre as tarefas da empresa).
- Toda resposta cita as fontes: `tarefa` + id, `sinal` + tipo, `resultados`, `politica`, `regra`, `titulos` (vencidos) e `conferencia`.
- IA: só reescreve se `projectmgmt.motor.conversa_ia` = true (padrão false), pela classe trocável
  `RedatorDaConversa` (padrão devolve null). Ela recebe só a resposta da regra e o nome da intenção,
  nunca a pergunta. Todo número do texto dela tem de existir na resposta da regra, senão fica a da
  regra (`redigido_por = regra`), a mesma conferência do resumo da manhã.
- Pergunta com até 500 caracteres; até 30 perguntas por hora por usuário (`RateLimiter`, chave
  `forja-motor-conversa:<user>`). Cada troca fica na conversa da pessoa com a Jana
  (`HistoricoDaConversa`, UC-MOTOR-417); `forja_motor_conversas` guarda só as de antes de 2026-12-14.
- A tela tem o espaço `{/* slot: relatório mensal */}` entre o caixa e as propostas, reservado
  para o relatório mensal.
- Intenções novas (antes de cobrar, só quando a pergunta não pede para decidir): "maiores
  vencidos" lista os maiores vencidos a receber (`TitulosVencidosColetor`, até 5, padrão 3) e diz
  quem já tem cobrança proposta; NÃO cria nada. Depois de decidir: "conferir/suspeitos" resume a
  conferência das cobranças (`ConferenciaDeCobrancas`, totais por motivo) e "quem vai atrasar"
  lista as propostas de lembrete antes do vencimento (`lembrar_antes_vencimento`, só tratado),
  com a frase da `PrevisaoDeAtraso`.

## Perguntas prontas e botões (o dono não precisa saber pedir)

- `SugestoesDoDono` monta até 4 perguntas por regra, sem IA, só com dado que existe, nesta ordem:
  maiores vencidos ("Cobrar os 3 maiores vencidos"), conferência ("Conferir N títulos suspeitos"),
  quem vai atrasar ("Quem vai atrasar esta semana?"), o que decidir primeiro (há proposta), furo de
  caixa (último `furo_caixa_30d` > 0) e quanto rendeu (há resultado medido em 30 dias). Rótulo até
  40 caracteres; a pergunta é a que a conversa de sempre entende. Uma regra que falha só some da
  lista. Mesma empresa, mesmo banco: mesmas sugestões.
- Na tela, as perguntas aparecem depois dos cartões (`data-contract="perguntas-prontas"`) e na
  caixa da conversa (`data-contract="sugestoes"`); um toque manda a pergunta pela rota de sempre
  (mesmo limite de 30 por hora).
- A resposta pode trazer `acoes`, no máximo 4, que **só levam a ações que já existem e continuam
  exigindo o sim do dono do jeito de hoje**: `ver_cartao` rola até o cartão da proposta ("Abrir o
  cartão para aprovar"; com vários, "Abrir #id título"), onde se aprova vendo a mensagem exata;
  tarefa decidida na semana vira "Ver o cartão"; tarefa de outra empresa ou do controle nunca vira
  botão. `perguntar` manda outra pergunta para a conversa (ex.: "Montar cobrança de X" manda
  "cobra o X", que só cria a proposta). `abrir` vai para `/forja/motor/conferencia` (a tela só
  aceita destino dentro de `/forja/motor`). Nenhum botão aprova, recusa, envia ou muda
  configuração. Se o cartão ainda não está na tela, a lista recarrega (`only`) uma vez.
- Cada cartão traz "Próximo passo: ..." (`estado.proximo`, sempre preenchido): para decidir,
  "Aprovar ou editar o texto..." conforme a mensagem e o envio; enviada, "Esperar o cliente até
  dd/mm/aaaa" (data da proposta + janela de medição da fonte); na fila ou resolvida, "Nada a fazer:
  o motor acompanha.".
- Filtro "Só o que precisa de mim" (`data-contract="filtro-precisa-de-mim"`): ligado, as decididas
  mostram só as com `precisa_de_voce = true` (parado com algo para o dono fazer: ligar o envio,
  fazer o contato, conferir o rascunho) e diz quantas o motor acompanha sozinho, com "Mostrar
  tudo". Padrão ligado quando há pendente (proposta ou decidida que precisa do dono). A escolha
  fica na URL (`?ver=meu|tudo`) e no navegador (`localStorage forja.motor.so_o_que_precisa`).

## Gerente do motor (US-FORJA-014, onda B)

- **Tarefas do gerente** (`forja_motor_trabalhos`, `TrabalhosDoGerente`): trabalho de vários passos,
  separado dos cartões. Cada passo é do gerente ou do dono e tem estado; o estado da tarefa sai dos
  passos (`Passos::andamento`): `trabalhando`, `precisa_de_voce`, `parado` (com `motivo`) e `feito`
  (com `resultado`), sempre com `proxima_acao`. Aprovação continua no cartão (`forja_motor_tarefas`):
  a tarefa só guarda os ids dos cartões que montou e anda quando o dono decide (decidir, lote) ou na
  rodada. Sem fluxo paralelo de aprovação.
- Nascem de (1) pedido do dono na conversa ou pela Jana ("cobra todos os vencidos acima de 30
  dias": levantar, montar um cartão de cobrança por cliente, o dono aprova, acompanhar os
  pagamentos por `gerente_acompanhar_dias`), (2) cartão de reposição aprovado (rascunho em Compras,
  conferir a chegada, estoque de volta ao mínimo) e (3) aviso de lembrete, rotina ou vigia (passo
  do dono; fecha sozinho em `gerente_aviso_dias` ou quando chega o aviso seguinte da mesma rotina).
- **Lembretes, rotinas e vigias** (`forja_motor_rotinas`, `RotinasDoDono`), criados só pelo dono
  na conversa (ou pela Jana). O `InterpretadorDePedidos` lê a frase por regra e infere o que dá:
  sem hora, 9h no lembrete e 8h na rotina (a resposta diz que escolheu). Fuso America/Sao_Paulo.
  Vigia: estoque de um produto, cliente com conta vencida ou total vencido; o nome é achado entre
  os produtos ou clientes da empresa (um só: assume; vários: espera o dono escolher no cartão;
  nenhum: não cria). O vigia só avisa quando a condição MUDA para verdadeira, das 7h às 22h
  (`gerente_vigia_horario`); voltar ao normal rearma em silêncio. Até `gerente_max_rotinas` (50)
  por empresa.
- Disparo: `forja:motor:gerente` (rodada). O aviso vira tarefa "precisa de você" na tela e UMA
  mensagem no WhatsApp do dono pelo canal que já existe (`AvisoAoDonoNoCelular::avisarPedidoDoDono`,
  só com "Avisos no meu WhatsApp" ligado). Nada vai para cliente. Motor desligado na empresa para
  tudo, rotinas inclusive.
- Tela: seção "Tarefas do gerente" (`data-contract="tarefas-do-gerente"`), curta: as quatro
  contagens, as 3 primeiras que esperam o dono (título com link para o detalhe, a pergunta e
  "Ver o cartão") e o botão "Ver todas as tarefas" (`data-contract="ver-todas-as-tarefas"`), que
  leva à página própria `/forja/motor/tarefas` (`Tarefas.charter.md`), onde ficam a lista inteira,
  os passos, o histórico e "Já fiz", "Parar" e "Retomar". As tarefas que esperam o dono contam no
  total de pendentes de "Só o que precisa de mim". Seção "Lembretes, rotinas
  e vigias" (`data-contract="rotinas-do-dono"`), com pausar, retomar, apagar e a escolha do vigia
  ambíguo (`data-contract="vigia-escolher"`). Quem não é dono vê a tela (superadmin) mas não mexe:
  as rotas do gerente exigem o dono cadastrado (403).

## Memória do dono e motivo do não (US-FORJA-015, onda C)

- **Uma memória por empresa** (`MemoriaDoDono`, tabela `forja_motor_memoria`, consultas por `DB::table`
  com `business_id` em todas: o teste de arquitetura mantém 14 modelos). É uma visão: "não cobrar" e
  tom continuam em `forja_motor_regras_cliente` e o degrau em `forja_motor_degraus`, e aparecem nela.
  O resto fica na tabela nova, em quatro tipos: regra, pessoa, pendência (com data) e preferência.
- **Origem em todo item:** "o dono disse" ou "palpite do gerente". Palpite nunca muda o que o motor faz.
  Hoje o único palpite é "não cobrar este cliente?", depois de 2 recusas do mesmo cliente em 60 dias
  por "já falei", "já pagou" ou "bom pagador"; confirmado vira a regra do cliente, descartado não volta
  por 90 dias. Regra escrita em texto livre ("nunca cobrar antes das 9h") fica anotada e a tela diz
  que o motor ainda não aplica; a Jana lê.
- **"Já falei com ele"**: nada que mande algo à pessoa (cobrança, lembrete antes do vencimento,
  lembrete de orçamento, aviso de OS, reativação, recado a fornecedor, funcionário ou parceiro) por N
  dias, padrão 7 (`silencio_ja_falei_dias`), de 1 a 90, o dono escolhe na seção. Vale no ciclo, no
  recado do rascunho de compra, nas tarefas do gerente que cobram vários clientes e na regra de envio
  sem perguntar (`RegrasDoDono::silenciado`). O pedido pelo nome ("cobra o João") e o cartão já
  aprovado não são segurados. Cada cartão segurado fica anotado no item (o motivo que o dono vê).
  Dizer de novo estica o prazo; nunca encurta sem o dono mudar.
- **Conversa** (`MemoriaPelaConversa`, antes de qualquer outra intenção): "lembra que ..." (pendência
  quando tem data ou compromisso, sem data vai para daqui a 7 dias e a resposta diz; regra com nunca,
  sempre, não; pessoa com "X é o/a ..."; senão preferência; "lembra que não é para cobrar o João Silva"
  com um cliente achado vira a regra de sempre), "esquece ..." (um item bate: apaga; mais de um:
  pergunta qual), "o que você sabe de mim?" e "já falei com o João (por N dias)". Só o dono escreve;
  a Jana e o MCP só leem (`memoria_lembrar`, `memoria_esquecer` e `ja_falei` em `INTENCOES_QUE_CRIAM`).
- **Tela:** seção "O que o gerente sabe de você" (`_components/MemoriaDoDono.tsx`): palpites com
  Confirmar e Descartar, depois pendências (vencidas primeiro), regras, pessoas e preferências, cada
  item com Mudar e Apagar, os dias do "já falei" e um campo para anotar. Quem não é dono leva 403.
- **Resumo da manhã:** uma linha com as pendências que vencem hoje ("Vence hoje: ...").
- **Motivo do não** (`MotivoDoNao`, chamado dentro da transação da recusa):
  - Cliente já pagou / Valor errado: os títulos vão para a conferência (`ja_pago_pelo_dono`,
    `valor_errado_pelo_dono`) e não são cobrados até alguém conferir.
  - Já falei com ele: o "já falei" da memória para a pessoa do cartão.
  - Não cobrar este cliente: a regra do cliente de sempre, origem "o dono disse" (só em cartão com cliente).
  - Cedo demais: o mesmo cartão não volta enquanto a dívida estiver na mesma faixa (até
    `cedo_demais_adia_dias`, 30), e a chance daquele tipo na faixa cai `cedo_demais_queda` (15%) por
    recusa assim em `cedo_demais_dias` (90), nunca abaixo de `cedo_demais_piso` (50%). Fica por cima da
    medição (pesos e resultados não mudam), escrito em `explicacao.cedo_demais`, e o sorteio do controle,
    por hash da chave, não muda.
  - Outro motivo: só guardado.

## Seu jeito de escrever (US-FORJA-016, onda C)

- Cada mensagem que o dono aprova (cartão, lote ou celular) vira uma linha em `forja_motor_edicoes`
  (`JeitoDoDono::registrar`, chamado pela `DecisaoDoDono` depois do hash conferido), por empresa e
  tipo de mensagem (`acao_tipo`; no recado, também o tipo da pessoa). O par rascunho e texto
  aprovado só fica quando ele editou. Aprender nunca derruba a aprovação.
- Os traços saem POR REGRA (`TracosDeEstilo`), sem IA: saudação, despedida, tratamento, tamanho,
  emoji, exclamação, frases cortadas e acrescentadas. Só com 3 edições que concordam e 70% entre as
  últimas 10 que mexeram naquele ponto. Frase com número, valor, data ou link nunca entra.
- O texto montado por regra já sai com os traços (`AcaoAoCliente::pronto`, `MensagemAPessoaAcao`);
  tamanho, "usa emoji" e "usa exclamação" só vão para a IA do recado, como instrução de estilo.
  Se aplicar mudasse algum número, valor ou o link, fica o texto da regra.
- Hash: o cartão a decidir usa os traços de agora; o cartão já decidido é refeito com os traços que
  valiam na hora da aprovação (`vigente_de < decidida_em`, `vigente_ate` nulo ou depois). O texto
  aprovado nunca muda sozinho.
- Tela: seção "Seu jeito de escrever" (`data-contract="jeito-de-escrever"`, `_components/JeitoDeEscrever.tsx`)
  logo depois de "Lembretes, rotinas e vigias", só para o dono: os traços em linguagem simples,
  "aprendido com N edições", Esquecer, "Recomeçar tudo" (com confirmação) e a tendência em uma linha
  (`data-contract="jeito-tendencia"`). No cartão, quando o texto veio ajustado e o dono não está
  editando, a linha discreta `data-contract="jeito-no-cartao"` ("Escrito do seu jeito (...)").

## Agendamento (app/Console/Kernel.php, só em live)

| nome | quando (BRT) | o que faz |
|---|---|---|
| `forja-motor-metas-daily` | 05:15 | apura as metas da Jana e avalia o desvio (avisa quem criou a meta, no sino) |
| `forja-motor-ciclo-daily` | 05:30 | ciclo completo: expira, mede, propõe |
| `forja-motor-resumo-daily` | 06:00 | resumo da manhã |
| `forja-motor-eventos` | a cada 15 min, 07h–20h | só `acoes_eventos` (prazo curto); não expira nem mede |
| `forja-motor-executar` | a cada 15 min | aprova o que está em "Faz e me avisa" (degraus, onda B; antes regra de envio, ADR 0498) e executa as aprovadas que já saíram da janela de desfazer |
| `forja-motor-gerente` | a cada 15 min | rodada do gerente (US-FORJA-014, onda B): tarefas andam, lembretes e rotinas disparam na hora, vigias medem e avisam só quando a condição muda |
| `forja-motor-aviso-celular` | a cada 15 min | avisos no WhatsApp do dono (US-FORJA-014): resumo da manhã na hora escolhida (fuso da empresa) e check-in de 3 em 3 horas, 9h–22h, só com cartão urgente novo; desligado por padrão em cada empresa |
| `forja-motor-email-agenda` | a cada 15 min | lê o e-mail e a agenda do dono que conectou (US-FORJA-018): só o que mudou, só leitura; marca o que teve resposta, apaga o que passou de 14 dias e avisa o compromisso próximo quando o dono ligou |
