# Chamados: casos de uso do caminho completo

> Telas: `chamado-relatar.jsx` (botão "Reclamar ou sugerir") · `voz-do-cliente-page.jsx` (rota `voz`) · `forja-*.jsx` (rota `projects`, Equipe) · `jana-unica-page.jsx` (canal Chamados). Lista única: `window.CHAMADOS` (`data.jsx`).
> Fonte: pedidos [W] de 2026-12-22, ADR 0495 (relatar é de todos), ADR 0507 (Forja vira Chamados) e os casos do sistema vivo em `resources/js/Pages/VozDoCliente/Caixa.casos.md` (UC-VOZ) e `AppShellV2.casos.md` (UC-SHELL-05 a 08).
> Aqui é o **protótipo**. A coluna "No sistema" diz o que ainda falta levar.

## Quem usa
- **Quem usa o sistema** (qualquer empresa): relata e quer saber no que deu.
- **Quem cuida dos chamados:** lê, aceita, recusa e responde.
- **Equipe** (pessoas e o Claude): resolve.
- **Dono:** aprova na Jana o que vai para o ar.

## Quem usa o sistema

| Caso | O que a pessoa consegue | Aceite | No sistema |
|---|---|---|---|
| UC-CHAM-01 | Relatar sem sair da tela | De qualquer tela, o megafone no pé do menu, ao lado do anel de uso, abre a janela. Texto com menos de 5 letras não envia. Vão junto o nome da tela e a gravidade. A janela confirma com o número do chamado | UC-SHELL-05/06, sem o número |
| UC-CHAM-02 | Sugerir ou elogiar | A gravidade some. O chamado chega com o selo Sugestão ou Elogio. Elogio não vira trabalho: só recebe resposta | parcial, UC-VOZ-14 |
| UC-CHAM-03 | Não perder o que escreveu | Fechar a janela guarda o rascunho. Se o envio falha, o texto fica e o botão vira "Tentar de novo" | novo |
| UC-CHAM-04 | Não mandar duas vezes | O mesmo texto ainda em aberto mostra o chamado que já existe | R-VOZ-003 |
| UC-CHAM-05 | Acompanhar os próprios chamados | "Meus chamados" traz só os da pessoa, com Recebido, Estamos resolvendo ou o desfecho, sem o andamento interno | novo |
| UC-CHAM-06 | Saber que foi respondido | Aviso no canto e número no botão. Depois de ler, os dois somem | novo |
| UC-CHAM-07 | Dizer que ainda não resolveu | Pede o que ainda acontece. O chamado volta para a Entrada com essa explicação | novo |

## Quem cuida dos chamados

| Caso | O que a pessoa consegue | Aceite | No sistema |
|---|---|---|---|
| UC-CHAM-08 | Ver que chegou chamado novo | O menu mostra o número da Entrada, e ele muda na hora. O item da tela aberta fica visível no menu | parcial, UC-VOZ-18 |
| UC-CHAM-09 | Ler o relato inteiro sem perder a fila | O primeiro já vem aberto ao lado. Dá para filtrar por módulo e buscar | UC-VOZ-20, sem a busca |
| UC-CHAM-10 | Abrir a tela onde aconteceu | O botão leva à tela, que aparece pelo nome | UC-VOZ-20 |
| UC-CHAM-11 | Aceitar com pouco esforço | O título vem sugerido e pode mudar. Ele nunca copia o relato. O chamado vai para Em andamento e para a Equipe com o mesmo número | parcial, UC-VOZ-21 sem sugestão |
| UC-CHAM-12 | Fechar sem fazer | Exige a resposta e avisa que quem relatou vai receber. Relato sem nome avisa que ninguém recebe | parcial, UC-VOZ-24 |
| UC-CHAM-13 | Voltar atrás | Desfazer e Reabrir. Desfazer mexe só naquele chamado: o que chegou depois continua na fila | parcial, UC-VOZ-24 |
| UC-CHAM-14 | Não perder nada se falhar | Falha ao salvar mantém o que foi escrito e deixa tentar de novo | novo |

## Equipe

| Caso | O que a pessoa consegue | Aceite | No sistema |
|---|---|---|---|
| UC-CHAM-15 | Resolver sem trocar de tela | A tarefa mostra o relato, quem relatou e a tela. O relato é lido do chamado, não copiado | novo |
| UC-CHAM-16 | Ir da tarefa ao chamado e voltar | "Abrir o chamado" e "Ver na Equipe" levam ao mesmo número | UC-VOZ-21 |
| UC-CHAM-17 | Passar o trabalho para alguém | Trocar quem faz na Equipe muda também em Chamados | novo |

## Dono

| Caso | O que a pessoa consegue | Aceite | No sistema |
|---|---|---|---|
| UC-CHAM-18 | Decidir na Jana | "Decidir na Jana" abre o canal Chamados | novo |
| UC-CHAM-19 | Aprovar | "Sim, pôr no ar" conclui o chamado com a resposta | novo |
| UC-CHAM-20 | Pedir ajuste ou recusar | Ajuste devolve ao Claude, em Em andamento. Recusar conclui como "Não vamos fazer" | novo |

## Situações fora do normal

| Caso | O que acontece | Aceite | No sistema |
|---|---|---|---|
| UC-CHAM-21 | Sem permissão | Nenhum relato aparece. Quem só consulta não vê os botões de decidir | UC-VOZ-12/25 |
| UC-CHAM-22 | Vazio, carregando ou erro | Cada um tem a própria tela. No erro, "Tentar de novo" funciona | parcial |
| UC-CHAM-23 | Muitos chamados | A fila mostra 20 por vez, com "Mostrar mais" | novo |
| UC-CHAM-24 | Celular | Dá para relatar, ler e aceitar em 375 px sem rolar para o lado | novo |
| UC-CHAM-25 | Só teclado | Abrir, preencher e fechar a janela. O foco volta ao botão | novo |

## Erros comuns que a tela resolve

Fonte: o que o suporte já viu no projeto (`memory/research/2026-05-prospeccao/03-concorrentes-alfa-visua-calcgraf-reviews.md`, "Top 10 dores": suporte lento e sem retorno, sistema que calcula errado) e as faltas achadas no percurso de 2026-12-22.

| Caso | Erro comum | Como a tela resolve | No sistema |
|---|---|---|---|
| UC-CHAM-26 | Relato vago ("não funciona") | A equipe usa Perguntar. A pessoa recebe aviso e responde em Meus chamados. O chamado não anda para trás | novo |
| UC-CHAM-27 | Várias pessoas relatam o mesmo problema | Duplicado pede qual chamado é igual. Quando o original termina, todos recebem a mesma resposta | novo |
| UC-CHAM-28 | O urgente fica no meio da fila | "Não consigo trabalhar" vai para o começo da Entrada | novo |
| UC-CHAM-29 | Falta mostrar o que aconteceu | Até 3 fotos ou imagens coladas, e o número do pedido, OS ou nota. Arquivo errado ou grande é recusado sem perder o texto | novo |
| UC-CHAM-30 | Era dúvida, não defeito | "Era uma dúvida" responde e fecha, sem virar trabalho | novo |
| UC-CHAM-31 | O relato veio no módulo errado | Ao aceitar, dá para trocar o módulo. A Equipe já recebe certo | novo |

Os outros erros comuns já estão acima: mandar duas vezes (04), perder o que escreveu (03 e 14), ficar sem retorno (06), resolver errado (07) e clicar sem querer (13).

## Situações da comunicação visual

Cada linha é um relato de exemplo feito no protótipo e levado até o desfecho. Nenhum dado é de cliente.
Fonte: `memory/requisitos/ComunicacaoVisual/CASOS-REAIS-EXTREME.md` (CR-EXT), `memory/dominio/producao.md` e os casos UC-FLX. "Estimado" = situação típica do setor, ainda sem relato de cliente.

| Id | Situação | De onde relata | O que deve acontecer | Fonte |
|---|---|---|---|---|
| CV-01 | A conta do m² não bate com a da pessoa | Orçamento | Dúvida: explicar o mínimo por peça e a perda | CR-EXT-03 |
| CV-02 | Digitou 300 em vez de 3,00 e o preço explodiu | Orçamento | Sugestão aceita: avisar medida fora do comum | estimado |
| CV-03 | Lona maior que a bobina saiu sem cobrar a emenda | Orçamento | Problema aceito, urgente | CR-EXT-02 |
| CV-04 | O cliente não consegue abrir o link para aprovar a arte | Produção | Pergunta: quando o link foi mandado? Ele vale 7 dias | producao.md, aprovação da arte |
| CV-05 | A arte foi recusada e a OS seguiu para a impressão | Produção | Problema aceito, urgente, com o número da OS | producao.md, decisão da arte |
| CV-06 | O QR da OS não lê e a máquina está parada | Produção | Vai para o começo da fila | UC-FLX-09 |
| CV-07 | A cor saiu diferente da tela | Produção | Não é defeito do sistema: responder onde registrar o refugo | producao.md, motivo de refugo |
| CV-08 | O rolo de lona ficou com saldo negativo | Estoque | Problema aceito | UC-FLX-18 |
| CV-09 | A agenda recusou a equipe de instalação | Comunicação visual | Dúvida: a equipe já tem serviço naquele horário | CR-EXT-05 |
| CV-10 | O instalador está sem internet e a foto da obra não sobe | Celular | Falha ao enviar guarda o texto e a foto, e tenta de novo | UC-FLX-22 |
| CV-11 | Placa com instalação saiu em uma nota só | Fiscal | Problema aceito: são duas notas, a da placa e a do serviço | CR-EXT-11 |
| CV-12 | O prazo prometido não aparece na OS | Produção | Aceito e concluído; a pessoa recebe a resposta | CR-EXT-08 |
| CV-13 | Três pessoas relatam que o link da arte caiu | Produção | Dois viram repetidos, e os três recebem a resposta | estimado |
| CV-14 | "Não funciona", sem mais nada | Vendas | Pergunta, resposta e só então aceite | estimado |
| CV-15 | O ilhós voltou a sair errado depois de resolvido | Orçamento | "Ainda não resolveu" devolve o chamado com a explicação | CR-EXT-01 |

## Como foi testado
2026-12-22: os 31 casos (UC-CHAM) e as 15 situações (CV) rodaram no protótipo, num navegador real (Edge, por Playwright), com cliques e digitação, em 1280, 1440 e 375 px. É prova do **protótipo**: no sistema, cada caso marcado "novo" ou "parcial" precisa do teste próprio (Pest no tenant 98 e vitest).

## Fora daqui
- Aviso por WhatsApp ou e-mail: não existe. A resposta fica dentro do sistema.
- A empresa de quem relata só vê os próprios chamados; a separação entre empresas é provada no sistema (UC-VOZ-13, UC-SHELL-07), não no protótipo.
