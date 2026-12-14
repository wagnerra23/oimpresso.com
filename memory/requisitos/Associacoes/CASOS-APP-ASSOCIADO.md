---
id: requisitos-associacoes-casos-app-associado
module: Associacoes
status: proposto
last_updated: "2026-12-04"
owner: [W]
related_adrs:
  - "0457-plataforma-dor-cronica-associacao-associado-integracoes"
  - "0450-fisio-notificar-componente-clinico-classe-ii-anvisa"
  - "0447-fisio-camera-conta-repeticoes-no-aparelho"
  - "0483-aula-ao-vivo-em-grupo-paga-pela-associacao-emenda-0446"
  - "0484-app-associado-entender-a-dor-e-aviso-de-confianca"
  - "0486-grupos-e-aposentadoria-ajustes-normativos-emenda-0483-0484"
  - "0487-app-associado-remedios-receita-pela-foto-e-anvisa-exercicios"
  - "0485-mapa-dos-modulos-da-plataforma-de-saude-emenda-0457"
  - "0093-multi-tenant-isolation-tier-0"
---

# Casos de uso das telas do app do associado que ainda não existem

> Proposta para aprovação de [W] antes do código (regra: protótipo e caso de uso antes do código).
> O desenho é a página "App do associado" dos protótipos oficiais (fonte no git:
> `prototipo-ui/cowork/Wagner/prototipos/saude/AppAssociado.dc.html`). Conferido em 2026-12-04 contra o
> main: estas telas não existem na área do associado (`Associacoes/Public/Membro.tsx`). As que já existem
> têm casos próprios: PIN, Carteira e laudo (`Membro.casos.md`), Equipe de cuidado
> (`MeusProfissionais.casos.md`) e Minha aposentadoria (`MinhaAposentadoria.casos.md`).
>
> Quando uma tela for construída, os casos dela saem deste arquivo e vão para o `.casos.md` da tela, com o
> teste que os prova. Até lá, nenhum caso aqui conta como feito.

## Atualização de 04/12: o que o app do paciente do núcleo já entrega

A ADR 0485 D4 decidiu **um app do paciente só**, no NucleoPaciente, em que cada módulo põe o seu cartão, e
"o portal da associada e o da TO viram cartões". As etapas 1, 2 e 3 entraram em 04/12 (#11932, #11937,
#11939). Por isso as telas de saúde deste documento não são feitas de novo na área do associado: entram
como cartões e telas desse app.

| O que o app do associado precisa | Já existe no app do núcleo (`/paciente/{token}`) | Falta |
|---|---|---|
| Link, PIN, aparelho lembrado | ✅ US-NP-014 (UC-NPP-01..05) | Decidir qual link o associado recebe |
| Consentimentos, liga e desliga | ✅ US-NP-015 (UC-NPA-03, 06) | Ligar as autorizações da associação (UC-AMB-05, 09) ao mesmo lugar |
| Próximas consultas de todas as agendas | ✅ US-NP-015, só leitura | Usar na Linha do tempo (UC-AALIN-02) |
| Cartões de cada módulo | ✅ Fisioterapia e diário de pacing da TO | Cartão da associação (Carteira, mensalidade, aposentadoria) |
| Diário do dia e dia de crise | ⚠️ Check-in e "estou em crise" no cartão da Fisio, só para quem tem ficha; diário de energia e dor da TO | Diário do Hoje para todo associado (UC-AAHOJE, UC-AACRISE) |
| Programa de exercícios | ⚠️ No cartão da Fisio, só com fisioterapeuta | Nada novo, só o caminho pelo app |
| Baixar e enviar o histórico | ⚠️ No portal do Fisio (US-NP-002, 003, 009, 010) | No endereço novo: etapa 3 restante (US-NP-015 "Fora") |
| App instalável | ⚠️ Só o portal do Fisio | No endereço novo: etapa 3 restante |

**Decidido em 04/12 ([W], ADR 0488): um link só.** O associado recebe o link do app do paciente
(`/paciente/{token}`), a área da associação vira cartão e o link antigo `/associacoes/m/{token}` leva ao
novo. É a etapa 4 do app (US-NP-018). As telas de saúde deste documento entram depois dela, como cartões
e telas do app do núcleo.

**Pode andar sem essa decisão** (só na área do associado): a barra e a Minha conta (US-ASSOC-047), Exames
com desconto (044), Pesquisa da associação (045) e a tela do Plano da associação (parte de 046).

## Regras que valem para todas as telas

- **Entrada:** só com link e PIN, ou aparelho lembrado por 30 dias (UC-AMB-01, 03, 20, 21). Sem isso, nada
  aparece.
- **Separação por associação:** um associado nunca vê dado de outra associação nem de outra pessoa
  (ADR 0093). Todo caso abaixo tem a variante "token de uma empresa com o associado de outra → link
  inválido".
- **As telas de saúde são do app do paciente do núcleo** (ADR 0485 D4), como cartões e telas dele, e
  reaproveitam o que a Fisio já faz (diário, crise, programa de exercícios, histórico, envio a outra
  clínica). O dado de saúde mora no núcleo do paciente, não na associação.
- **A associação não vê saúde.** Diário, remédios, exames e relatório são da pessoa. A associação só vê o
  que a pessoa autorizar ("Saúde à associação" na Minha conta), e só somado na pesquisa.
- **O app não interpreta.** Não diz se a dor melhorou, se a dose está certa, se o exame está alto ou baixo,
  nem recomenda conduta (ADR 0437 §5 e 0450).
- **Celular primeiro:** letra de 16 px ou mais, botões de 44 px ou mais, uma pergunta por vez, nada some
  sozinho, nada pune quem falta.

---

## 1. Hoje: o diário do dia (protótipo: tela `hoje`)

Reaproveita o check-in do portal da Fisio (UC-FPP-08, 09, 11, 25, 30 a 32).

- **UC-AAHOJE-01 · Registrar o dia em até 30 segundos.** Dado o associado entrou, quando toca na dor de 0 a
  10, então o dia fica registrado; só a dor é obrigatória.
- **UC-AAHOJE-02 · Corrigir no mesmo dia.** Dado já registrou hoje, quando muda a dor, então o registro de
  hoje é trocado, sem criar outro.
- **UC-AAHOJE-03 · Mandar de novo não duplica.** Dado a internet caiu e o app reenviou, quando o servidor
  recebe o mesmo registro com a mesma chave, então grava uma vez só.
- **UC-AAHOJE-04 · Sem punir quem falta.** Dado ficou dias sem registrar, quando abre o Hoje, então não vê
  sequência perdida, ranking nem cobrança.
- **UC-AAHOJE-05 · A associação não vê o diário.** Dado a pessoa não autorizou "Saúde à associação",
  quando a associação abre a ficha dela, então não há nenhum dado do diário.
- **UC-AAHOJE-06 · Pendências da associação continuam no Hoje.** Dado há mensalidade em aberto ou
  documento faltando, quando abre o Hoje, então aparece um aviso curto com o caminho para a Minha conta ou
  Documentos, abaixo do diário.

## 2. Hoje · mais: perguntas opcionais (tela `mais`)

- **UC-AAMAIS-01 · Uma pergunta por vez.** Dado registrou a dor, quando toca em "Responder mais", então vê
  uma pergunta por vez (sono, cansaço, humor, o que ajudou), cada uma pulável.
- **UC-AAMAIS-02 · O que foi marcado fica salvo.** Dado respondeu duas de quatro e fechou o app, quando
  volta, então as duas estão salvas.
- **UC-AAMAIS-03 · Só da lista.** Dado uma resposta fora das opções chega ao servidor, então é recusada e
  nada é gravado.

## 3. Dia de crise (tela `crise`)

Reaproveita "Hoje estou em crise" do portal da Fisio (UC-FPP-24). "Avisar alguém de confiança" (ADR 0484)
**fica fora por enquanto** (ADR 0487 item 7).

- **UC-AACRISE-01 · Crise em um toque.** Dado está no Hoje, quando toca em "Estou em crise", então o dia é
  marcado como crise sem pedir mais nada.
- **UC-AACRISE-02 · O que fazer agora, sem diagnóstico.** Dado marcou crise, quando a tela abre, então vê
  o que a equipe combinou para dia de crise (se houver) e o caminho de urgência: SAMU 192 e CVV 188.
- **UC-AACRISE-03 · A equipe fica sabendo só se autorizado.** Dado deu à equipe a permissão "Diário e
  remédios", quando marca crise, então o profissional vê o aviso; sem a permissão, ninguém vê.

## 4. Meus exercícios (tela `exercicios`)

Reaproveita o programa prescrito do portal da Fisio (UC-FPP-12, 14 a 19, 33). Sem IA que monte ou corrija
o treino até a notificação à Anvisa valer (ADR 0487 item 5).

- **UC-AAEXE-01 · Só o que o fisioterapeuta passou.** Dado há programa ativo, quando abre Exercícios, então
  vê os exercícios do dia, com vídeo e séries, do jeito que o profissional prescreveu.
- **UC-AAEXE-02 · Versão leve em dia ruim.** Dado registrou dor alta ou crise hoje, quando abre
  Exercícios, então aparece a versão leve que o profissional deixou; sem ela, só "fale com o
  fisioterapeuta", sem o app inventar.
- **UC-AAEXE-03 · Sem programa.** Dado não tem fisioterapeuta na equipe, quando abre Exercícios, então vê
  como convidar um profissional ou, se a associação tem Premium, a aula em grupo.
- **UC-AAEXE-04 · A câmera só conta.** Dado ligou "Contar com a câmera", quando faz o exercício, então o
  app conta repetições no aparelho e não diz se a forma está certa; nenhuma imagem sai do celular.
- **UC-AAEXE-05 · Sinal de alerta vai ao profissional.** Dado marcou dor forte, tontura ou falta de ar no
  exercício, quando salva, então o aviso vai ao fisioterapeuta e a tela diz "pare e avise", sem trocar o
  exercício sozinha.

## 5. Aulas e grupos (tela `grupos`, plano Premium)

Regras das ADRs 0483 e 0486. "Entender a dor" fica fora por enquanto (ADR 0487 item 7).

- **UC-AAGRP-01 · Só com Premium.** Dado a associação não tem Premium, quando o associado abre o app,
  então o cartão e a tela de aulas não aparecem, sem cadeado nem "assine".
- **UC-AAGRP-02 · Avaliação antes da primeira aula.** Dado nunca fez a avaliação, quando tenta entrar na
  aula, então vê que precisa da avaliação e o caminho para marcá-la.
- **UC-AAGRP-03 · Até 6 por aula.** Dado a aula tem 6 inscritos, quando o sétimo tenta, então vê "turma
  cheia" e a próxima data.
- **UC-AAGRP-04 · Mensalidade em aberto não tira a vaga.** Dado a mensalidade está atrasada, quando entra
  na aula, então entra normalmente.
- **UC-AAGRP-05 · Câmera vista só pela fisioterapeuta.** Dado está na aula, então os outros associados não
  veem a câmera dele; só a fisioterapeuta vê.
- **UC-AAGRP-06 · Um registro por presente.** Dado a aula terminou, então cada presente ganha um registro
  no próprio prontuário, e nenhum vê o do outro.

## 6. Linha do tempo (tela `linha`, abre pelo Relatório)

- **UC-AALIN-01 · Só o que a pessoa registrou ou enviou.** Dado tem diário, documentos e consultas que ela
  anotou, quando abre a Linha do tempo, então vê tudo em ordem de data.
- **UC-AALIN-02 · Consultas das clínicas só se autorizar.** Dado uma clínica tem consultas dela, quando não
  autorizou, então elas não aparecem; autorizou, aparecem marcadas com o nome da clínica.
- **UC-AALIN-03 · Anotar consulta em 3 toques.** Dado vai a um médico fora da rede, quando toca em
  "Consulta", então registra data, especialidade e uma nota curta.

## 7. Documentos e Meus remédios (tela `documentos`)

Hoje a área do associado só mostra os documentos que a associação pede (UC-AMB-17). Falta o envio pela
pessoa e os remédios (ADR 0487).

- **UC-AADOC-01 · Foto em um toque.** Dado abriu Documentos, quando toca em "Tirar foto", então a câmera
  abre, e depois um toque diz o tipo (exame, receita, laudo, atestado, CIPF, outro); a data vem com hoje.
- **UC-AADOC-02 · Nada se apaga.** Dado quer tirar um documento da lista, quando toca em tirar, então o
  app pede o motivo, esconde da lista e guarda o arquivo e o motivo.
- **UC-AADOC-03 · Só a pessoa vê.** Dado enviou um documento, então a associação e a equipe só veem com a
  autorização correspondente.
- **UC-AAREM-01 · A lista dos remédios.** Dado abre Meus remédios, então vê nome, dose escrita e desde
  quando, e pode adicionar, mudar e parar um remédio; o app não diz se a dose está certa.
- **UC-AAREM-02 · Ler a receita pela foto.** Dado toca em "Ler a receita", quando tira a foto, então o app
  mostra o que leu (nome, dose, como tomar) e cada item só entra depois que a pessoa confere; entra marcado
  "lido da foto, conferido por você", com a foto guardada junto.
- **UC-AAREM-03 · Leitura errada não entra sozinha.** Dado a leitura veio errada, quando a pessoa corrige
  ou descarta, então só fica o que ela confirmou.
- **UC-AAREM-04 · Ligar o leitor só depois da consultoria.** Dado a consultoria regulatória ainda não
  confirmou que a leitura fica fora do dispositivo médico, então o botão "Ler a receita" fica desligado
  para o associado (só "Digitar" e "Tirar foto" como documento).

## 8. Resultado do exame (tela `exame`)

- **UC-AAEXA-01 · Digitar o valor ao lado da foto.** Dado enviou a foto de um exame, quando toca em
  "Digitar resultado", então informa nome do exame, valor e unidade; fica marcado "digitado por você".
- **UC-AAEXA-02 · O app não interpreta.** Dado digitou um valor, então o app não mostra faixa de
  referência, cor, "alto" ou "baixo".
- **UC-AAEXA-03 · Corrigir sem perder.** Dado errou o valor, quando corrige, então o valor novo fica e o
  antigo continua no histórico de alterações.

## 9. Relatório para a consulta e meu histórico (tela `relatorio`)

Reaproveita "Baixar meu histórico" (UC-FPP-63, 64) e o envio a outra clínica (UC-FEH-01 a 09).

- **UC-AAREL-01 · PDF de 30 ou 90 dias.** Dado escolhe o período, quando toca em "Gerar", então baixa um
  PDF só com contagens (dias com dor 7 ou mais, dias de crise, consultas, documentos, remédios em uso), sem
  "melhorou" ou "piorou".
- **UC-AAREL-02 · Meu histórico inteiro.** Dado toca em "Baixar meu histórico", então baixa em PDF e no
  padrão FHIR.
- **UC-AAREL-03 · Enviar a uma clínica com código.** Dado a clínica deu um código, quando o associado
  autoriza, então o histórico vai para ela, e ele vê em "Quem recebeu meus dados" e pode parar quando
  quiser.

## 10. Exames com desconto (tela `descontos`)

Pesquisa de 2026-12-04: a ANS diz que cartão de desconto não é plano de saúde e que vendê-lo como plano é
propaganda enganosa (cartilha ANS 2025).

- **UC-AADES-01 · Só onde vale.** Dado a associação cadastrou parceiros, quando o associado abre, então vê
  parceiro, exame, preço com desconto e como usar (mostrar a Carteira).
- **UC-AADES-02 · Nunca "plano".** Então a tela diz "não é plano de saúde: você paga o parceiro direto,
  com desconto" e nenhuma palavra fala em cobertura.
- **UC-AADES-03 · Coleta em grupo.** Dado há uma coleta em grupo marcada, quando o associado toca, então
  vê data e local e confirma presença.
- **UC-AADES-04 · Caminho pelo SUS.** Então a tela mostra como pedir o mesmo exame pelo SUS.
- **UC-AADES-05 · Sem parceiro.** Dado a associação não tem parceiros, então o cartão não aparece no app.

## 11. Pesquisa da associação (tela `pesquisa`)

Diferente da pesquisa por estudo da Fisio (UC-FPP-56 a 62), que fica onde está.

- **UC-AAPESQ-01 · Responder é opcional.** Dado a associação abriu uma pesquisa, quando o associado
  responde ou pula, então nada muda no resto do app.
- **UC-AAPESQ-02 · A associação só vê somado.** Dado 12 responderam, quando a associação abre o
  resultado, então vê totais, sem nome; grupo com menos de 5 respostas não aparece.
- **UC-AAPESQ-03 · A pessoa vê o que respondeu e pode retirar.** Dado respondeu, quando retira, então a
  resposta sai do total.

## 12. Minha conta: o que falta (tela `conta`)

Dados e autorizações já existem (UC-AMB-04, 05, 09, 13, 14).

- **UC-AACONTA-01 · Mensalidade, assembleia e direitos na conta.** Então saem da barra e ficam na Minha
  conta.
- **UC-AACONTA-02 · Lembrete do diário.** Dado ligou, quando chega a hora escolhida, então vem o WhatsApp;
  se já registrou o dia, não vem; "PARAR" desliga.
- **UC-AACONTA-03 · Lembrete de remédio só para quem ligar.** Dado nunca ligou, então nada é enviado.
  Dado ligou e escolheu os horários, então vem "Hora do remédio que você marcou", sem nome nem dose;
  "PARAR" desliga; o app não conta quem não tomou.
- **UC-AACONTA-04 · Escolho a hora do lembrete.** Dado ligou um lembrete, quando escolhe o horário na lista
  (de meia em meia hora, de 07:00 a 21:30), então o lembrete vem a partir desse horário, uma vez por dia; sem
  escolha, vale o horário da config. Teste: UC-AMB-77 em `Public/Membro.casos.md`.

## 13. Equipe de cuidado: a 5ª permissão (tela `equipe`)

A tela existe (UC-AMPROF-01 a 06).

- **UC-AAEQ-01 · "Diário e remédios", desligada.** Dado convidou um profissional, então a permissão
  "Diário e remédios" vem desligada; só a pessoa liga.
- **UC-AAEQ-02 · Desligar vale na hora.** Dado desligou, então o profissional deixa de ver o diário e os
  remédios no mesmo instante.

## 14. A barra (todas as telas)

- **UC-AABARRA-01 · Cinco destinos.** Então a barra é Hoje · Exercícios · Documentos · Relatório · Carteira,
  com letra de 15 px; hoje o app real mostra Hoje · Meu laudo · Meus direitos · Documentos · Carteirinha.
- **UC-AABARRA-02 · Meu laudo e Meus direitos não somem.** Então o laudo fica dentro da Carteira e os
  direitos na Minha conta.

## 15. Plano Premium no computador da associação (tela `AssocPlano`)

- **UC-AAPLANO-01 · A associação vê o que o Premium dá.** Dado a associação está no plano base, quando abre
  Plano, então vê o que muda no app dos associados (aulas em grupo) e o preço.
- **UC-AAPLANO-02 · Só a associação contrata.** Então nenhuma tela do associado mostra preço ou oferta.

## Fontes da pesquisa

- ANS, cartilha "Cartões de desconto" (2025): https://www.gov.br/ans/pt-br/arquivos/assuntos/consumidor/caminho-do-consumidor/cartilha_cartes_de_desconto_2025.pdf
- CFM sobre o alerta da ANS: https://portal.cfm.org.br/noticias/cartoes-de-desconto-alerta-da-ans-agencia-nacional-de-saude-suplementar/
- LGPD, dado de saúde como dado sensível (art. 5º, II, e art. 11).
- Casos já existentes no repositório: `Fisio/Public/Portal.casos.md`, `Fisio/Public/EnvioHistorico.casos.md`,
  `Associacoes/Public/Membro.casos.md`, `MeusProfissionais.casos.md`, `MinhaAposentadoria.casos.md`.
