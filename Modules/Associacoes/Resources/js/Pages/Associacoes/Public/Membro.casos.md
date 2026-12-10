---
id: modules-associacoes-pages-associacoes-public-membro-casos
casos: Associacoes · Área da associada no app · /associacoes/m/{token}
irmaos: Membro.charter.md (lei) · Membro.tsx (tela) · precedente Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.casos.md
tecnica: Caso de uso = narrativa da associada + critério de aceite verificável (Dado/Quando/Então)
por_que: a rota é pública na internet e a associada é pessoa com fibromialgia (dado sensível, LGPD art. 11). Sem PIN e trava é força bruta; sem token assinado é vazamento entre empresas.
owner: wagner
last_run: "2026-12-08"
last_run_ci: "run 43899580137 (lane Verticais, 2026-11-16): UC-AMB-01..07 passaram, 7 de 7, depois do rounded-lg em Membro.tsx; o veredito por UC entra quando o manifesto da lane for regenerado."
related_us: [US-ASSOC-005, US-ASSOC-024, US-ASSOC-027, US-ASSOC-032, US-ASSOC-039, US-ASSOC-047, US-NP-018]
---

# Casos de Uso & Aceite — Associacoes · Área da associada (`/associacoes/m/{token}`)

> **Âncora:** ADR 0451 D4, D5 e D6. Padrão copiado do portal do paciente do Fisio (`Portal.casos.md`, UC-FPP-01..07). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMB-01 | sem o PIN do app, a tela leva ao app e não mostra dado | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-02 | outra empresa, adulterado, revogado ou link antigo da área: o mesmo estado vazio | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-03 | 5 PINs errados travam (a trava do app) | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-04 | PIN certo abre Meus dados e autorizações | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-05 | retirar autorização grava a data e não apaga; `associada` só pela associação | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-06 | gerar e revogar o link do app: só quem edita e alcança, nunca de outra empresa | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-07 | o link do app abre no site e o PIN funciona lá; o site segue igual | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-08 | a associada vê as 6 etapas da carteirinha, a atual e o recado | must | `PedidoDeCarteirinhaTest` |
| UC-AMB-09 | a associada autoriza pela área dela o que é opcional (ex.: mostrar a saúde à associação); a filiação não | must | `DossieDoPacienteTest` |
| UC-AMB-17 | vazios do portal | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-AMB-20 | "lembrar este aparelho" do app por 30 dias dispensa o PIN também nesta tela; só o hash no banco | must | `PortalLembrarAparelhoContratoTest` |
| UC-AMB-21 | aparelho lembrado cai com link revogado ou trocado, associada desligada, prazo vencido; cookie de outra associada ou empresa não abre | must | `PortalLembrarAparelhoContratoTest` |
| UC-AMB-22 | o link do app do paciente abre estas telas com o PIN do app; sem ele, volta ao app; não existe PIN próprio da área | must | `TelasDaAssociadaPeloAppContratoTest` |
| UC-AMB-40 | Meus exercícios mostra só o programa do fisioterapeuta; em dia ruim, a versão leve dele | must | `SaudeDoAppContratoTest` |
| UC-AMB-41 | documento pela foto em um toque; foto nova soma-se e a anterior continua | must | `SaudeDoAppContratoTest` |
| UC-AMB-42 | Meus remédios é só da pessoa: nem a ficha da clínica nem outro paciente vê | must | `SaudeDoAppContratoTest` |
| UC-AMB-43 | receita pela foto desligada por padrão; ligada, só entra o conferido item a item | must | `SaudeDoAppContratoTest` |
| UC-AMB-44 | valor do exame digitado ao lado da foto, sem faixa nem "alto/baixo" | must | `SaudeDoAppContratoTest` |
| UC-AMB-45 | relatório de 30 ou 90 dias em PDF só com contagens | must | `SaudeDoAppContratoTest` |
| UC-AMB-46 | Meu histórico: PDF, FHIR e envio por código, pelo mesmo link | must | `SaudeDoAppContratoTest` |
| UC-AMB-47 | Linha do tempo em ordem de data, só da pessoa | must | `SaudeDoAppContratoTest` |
| UC-AMB-48 | telas de saúde: sem PIN nada abre; token de outra empresa não chega ao documento (Tier 0) | must | `SaudeDoAppContratoTest` |

---

## UC-AMB-01 · Sem o PIN, a tela não mostra nada · `must`
- **Persona:** associada que recebeu o link da associação (o link do app do paciente, ADR 0488).
- **Aceite:** Dado um link válido do app sem o PIN digitado · Quando a pessoa abre esta tela · Então ela é levada ao app do paciente (`/paciente/{token}`), que pede o PIN, e nada de nome, associação ou autorizações sai. No banco, só hash do token e do PIN.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-02 · Link ruim é sempre o mesmo link ruim · `must`
- **Aceite:** Token de empresa sem o pacote, com assinatura adulterada para apontar outra empresa, substituído por um link mais novo, ou do link antigo da área (que saiu em 2026-12-05) · Então a tela mostra o mesmo estado vazio (`link_invalido`), sem dizer qual condição quebrou, e o PIN responde 404. Não existe mais `POST /associacoes/m/{token}/pin`.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-03 · PIN errado trava · `must`
- **Aceite:** Dadas 4 tentativas erradas no PIN do app · Então cada uma diz quantas restam · Quando a 5ª erra · Então o acesso trava por 30 min, nem o PIN certo entra até a trava acabar, e esta tela continua levando ao app sem mostrar nada.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-04 · Meus dados · `must`
- **Aceite:** Dado o PIN certo · Então a tela mostra nome, associação, situação, data de entrada e cada autorização (autorizada ou não), e marca `associada` como não revogável. Desde a ADR 0469 as autorizações são só `associada` e `whatsapp`: "nome visível para a rede" não é mais oferecido.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-05 · Retirar autorização · `must`
- **Aceite:** Sem PIN, retirar responde 403 · Com PIN, retirar `whatsapp` grava `revoked_at` e a linha continua no banco · Retirar `associada` responde 422 e nada muda · Finalidade desconhecida responde 404. Um aceite `visivel_rede` gravado antes da ADR 0469 fica na tabela (é prova), não aparece e não se retira pelo portal (404).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-06 · A associação gera e revoga o link · `must`
- **Persona:** diretoria ou representante com `associacoes.editar`.
- **Aceite:** Quem edita e alcança a associada recebe uma vez o link do app (`/paciente/{token}`) e o PIN · Associada de outra empresa responde 404 · Sem `associacoes.editar` responde 403 e nada é emitido · Revogar preenche a data de revogação do link do app e não apaga a linha.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-07 · O link abre no site da Uniafibro · `must`
- **Persona:** associada que recebe o link pelo WhatsApp e abre no celular.
- **Âncora:** ADR 0451 D6 (emenda de 2026-11-14 — [W]: *"Eu quero no site uniafibro.com.br"*).
- **Aceite:** O link gerado começa por `{associacoes.portal.url_base}/paciente/` (o site, `https://vivafibro.com.br`) · Dado o link, Quando o PIN é digitado no site, Então a área abre ali com Meus dados · Outro caminho do site continua voltando ao início (a tela do ERP não abre no domínio da rede) · A página inicial do site segue respondendo.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-40 · Meus exercícios: o programa do fisioterapeuta e a versão leve em dia ruim · `must`
- **Aceite:** Dado um programa prescrito pelo fisioterapeuta · Quando o associado abre Meus exercícios · Então vê os exercícios do programa (nome, passos, dose, cuidados) e, em dia ruim (crise ou dor alta registradas hoje, ou "Hoje está difícil"), a versão leve que o profissional escreveu; sem ela, só "fale com o fisioterapeuta". Sem fisioterapeuta, a tela abre sem programa e o app não inventa exercício.
- **Prioridade:** must · **US:** US-ASSOC-040 · **Tela:** `/paciente/{token}/saude/*` (NucleoPaciente, ADR 0488 D2)
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` — `UC-AMB-40 · Meus exercícios mostra o programa do fisioterapeuta e, em dia ruim, a versão leve dele`
- **Status: 🧪**

## UC-AMB-41 · Documento pela foto em um toque; nada se apaga · `must`
- **Aceite:** Dado um documento em papel · Quando o associado tira a foto e escolhe o tipo · Então o documento fica guardado na empresa e no paciente do link, com o arquivo no Modules/Arquivos; uma foto nova do mesmo documento é uma linha nova que aponta a anterior, e a anterior continua guardada e visível como "foto anterior". O model recusa apagar.
- **Prioridade:** must · **US:** US-ASSOC-041 · **Tela:** `/paciente/{token}/saude/*` (NucleoPaciente, ADR 0488 D2)
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` — `UC-AMB-41 · documento pela foto em um toque; foto nova soma-se e a anterior continua guardada`
- **Status: 🧪**

## UC-AMB-42 · Meus remédios só da pessoa · `must`
- **Aceite:** Dado a lista Meus remédios · Quando o associado acrescenta um remédio · Então ele aparece na lista da própria pessoa, com nome e como toma; a lista da clínica (ficha do Fisio, vista pela equipe da empresa — onde a associação trabalha) não recebe o remédio, e outro paciente da mesma empresa não o vê.
- **Prioridade:** must · **US:** US-ASSOC-041 · **Tela:** `/paciente/{token}/saude/*` (NucleoPaciente, ADR 0488 D2)
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` — `UC-AMB-42 · remédio acrescentado aparece só na lista da própria pessoa; nem a ficha da clínica nem outro paciente vê`
- **Status: 🧪**

## UC-AMB-43 · Receita pela foto: desligada até a consultoria; ligada, só o conferido · `must`
- **Aceite:** Dado uma receita fotografada · Quando a leitura pela foto está desligada (padrão, `nucleopaciente.saude.receita_pela_foto = false`, ADR 0487 item 3) · Então o botão não aparece e as rotas respondem 404. Quando está ligada · Então os itens lidos voltam para a pessoa conferir um a um; item sem "conferi" não entra e nada é gravado; o conferido entra marcado "lido da foto", ligado à foto. Sem leitor configurado, nada é inventado: a conferência abre vazia.
- **Prioridade:** must · **US:** US-ASSOC-041 · **Tela:** `/paciente/{token}/saude/*` (NucleoPaciente, ADR 0488 D2)
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` — `UC-AMB-43 · receita pela foto desligada por padrão; ligada, só entra o que a pessoa conferiu`
- **Status: 🧪**

## UC-AMB-44 · Valor do exame digitado, sem interpretação · `must`
- **Aceite:** Dado a foto de um exame · Quando o associado digita nome, valor e unidade · Então o valor fica ao lado da foto, marcado "digitado por você", sem faixa de referência e sem dizer se está alto ou baixo. Digitar de novo, ou em documento que não é exame, é recusado (409) e nada muda.
- **Prioridade:** must · **US:** US-ASSOC-042 · **Tela:** `/paciente/{token}/saude/*` (NucleoPaciente, ADR 0488 D2)
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` — `UC-AMB-44 · valor do exame digitado fica ao lado da foto, marcado como digitado por você, sem faixa de referência`
- **Status: 🧪**

## UC-AMB-45 · Relatório de 30 ou 90 dias, só contagens · `must`
- **Aceite:** Dado o diário preenchido · Quando o associado pede o relatório de 30 ou 90 dias · Então baixa um PDF só com contagens (dias com registro, dias de crise, dor média, dias com dor 7 ou mais, dias com ajuda, documentos e remédios), sem "melhorou" ou "piorou"; o download grava `download` em np_auditoria, sem conteúdo clínico. Outro período é recusado. "Dias com ajuda" sai "não perguntado no diário" enquanto nenhum diário perguntar.
- **Prioridade:** must · **US:** US-ASSOC-043 · **Tela:** `/paciente/{token}/saude/*` (NucleoPaciente, ADR 0488 D2)
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` — `UC-AMB-45 · relatório de 30 ou 90 dias em PDF só com contagens do diário`
- **Status: 🧪**

## UC-AMB-46 · Meu histórico em PDF e FHIR, e envio por código · `must`
- **Aceite:** Dado o meu histórico · Quando o associado abre o Relatório · Então tem os links para baixar em PDF, em FHIR e para enviar a uma clínica pelo código (as telas do portal da Fisio, UC-FPP-63/64 e UC-FEH, com o mesmo link e o mesmo PIN). Sem ficha ou com o pacote do núcleo desligado, a seção some sem dizer por quê.
- **Prioridade:** must · **US:** US-ASSOC-043 · **Tela:** `/paciente/{token}/saude/*` (NucleoPaciente, ADR 0488 D2)
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` — `UC-AMB-46 · Meu histórico leva ao PDF, ao FHIR e ao envio por código do mesmo link; sem histórico, nada`
- **Status: 🧪**

## UC-AMB-47 · Linha do tempo só da pessoa · `must`
- **Aceite:** Dado o que a pessoa registrou · Quando abre a Linha do tempo pelo Relatório · Então vê, do mais recente para o mais antigo, diário, crises, documentos e as próximas consultas, só dela; o documento de outra pessoa da mesma empresa não aparece.
- **Prioridade:** must · **US:** US-ASSOC-043 · **Tela:** `/paciente/{token}/saude/*` (NucleoPaciente, ADR 0488 D2)
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` — `UC-AMB-47 · Linha do tempo em ordem de data, só com o que é da própria pessoa`
- **Status: 🧪**

## UC-AMB-48 · Telas de saúde: sem PIN nada abre e nada atravessa empresa `[T0]` · `must`
- **Aceite:** Dado link válido sem PIN · Então a tela volta ao app e a ação responde 403 sem gravar; link inválido responde 404; o token de outra empresa não abre, não digita nem soma foto a documento da 98 (404) e vê a própria lista vazia (ADR 0093).
- **Prioridade:** must · **US:** US-ASSOC-041 · US-ASSOC-043 · **Tela:** `/paciente/{token}/saude/*` (NucleoPaciente, ADR 0488 D2)
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` — `UC-AMB-48 · Tier 0 — sem PIN nada abre, link inválido não diz nada e o token da 99 não chega à foto da 98`
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- _(o "Lembrar este aparelho" saiu do backlog em 2026-12-04: UC-AMB-20 e UC-AMB-21.)_
- **[BACKLOG]** Dado a câmera ligada num exercício · Então ela só conta as repetições, no próprio aparelho, e nada monta nem corrige o treino (US-ASSOC-040).
- _(exames com desconto, pesquisa e aulas em grupo saíram do backlog em 2026-12-04: UC-AMB-60..64, no fim deste arquivo.)_
- **[BACKLOG]** Dado a aula ao vivo (vídeo) · Quando o associado entra · Então a câmera dele chega só à fisioterapeuta pelo token do vídeo, o microfone começa desligado, e cada presente ganha um registro próprio no prontuário (US-ASSOC-046 · ADR 0483 D2/D3 · ADR 0486 D1). A regra de turma e de inscrição já está em UC-AMB-63; o vídeo ao vivo é outro lote.
- **[BACKLOG]** Dado um pedido de laudo · Quando a associada preenche a folha-resumo pela área dela · Então ela responde os 11 campos do manual e baixa o PDF de uma página para levar ao médico (US-ASSOC-013).
- **[BACKLOG]** Dado a finalidade escolhida na folha-resumo (INSS, carro, CNH, BPC, passe livre…) · Então a tela mostra o lembrete do que aquele avaliador procura, e o resumo de 2 a 4 semanas do diário entra sozinho na folha (US-ASSOC-013).

## Onda A · o Hoje do associado no app do paciente (ADR 0488)

> O associado entra pelo app `/paciente/{token}`; o diário é da pessoa no núcleo (`np_diario`) e vale para quem não tem clínica nem associação. A associação nunca lê o diário.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMB-24 | dor do dia num toque; trocar no mesmo dia e reenviar não duplicam; Tier 0 | must | `HojeDoAssociadoNoAppContratoTest` |
| UC-AMB-25 | perguntas opcionais uma por vez, só da lista; pular não grava | must | `HojeDoAssociadoNoAppContratoTest` |
| UC-AMB-26 | "Estou em crise" num toque, com SAMU 192 e CVV 188 | must | `HojeDoAssociadoNoAppContratoTest` |
| UC-AMB-27 | pendências da associação à parte do diário | must | `HojeDoAssociadoNoAppContratoTest` |
| UC-AMB-28 | barra de 5 destinos só para associado | must | `HojeDoAssociadoNoAppContratoTest` |
| UC-AMB-29 | Minha conta com mensalidade, assembleia e direitos | must | `HojeDoAssociadoNoAppContratoTest` |
| UC-AMB-30 | lembretes só para quem ligou; desligar vale na hora | must | `HojeDoAssociadoNoAppContratoTest` |
| UC-AMB-77 | cada lembrete no horário que a pessoa escolheu; horário fora da lista recusado | must | `HojeDoAssociadoNoAppContratoTest` |
| UC-AMB-31 | link antigo leva ao app da mesma pessoa, com o mesmo PIN | must | `HojeDoAssociadoNoAppContratoTest` |
| UC-AMB-32 | autorizações da associação na tela de autorizações do app | must | `HojeDoAssociadoNoAppContratoTest` |

## UC-AMB-24 · Marco a dor do dia em 30 segundos `[T0]` · `must`
- **Dado** o associado no Hoje do app, com o PIN e o tratamento autorizados · **Quando** toca na dor de 0 a 10 · **Então** o dia fica registrado na hora, sem outra pergunta obrigatória; tocar em outra dor no mesmo dia troca o registro, sem criar outro; o reenvio com a mesma chave não grava de novo. Vale também para quem não tem clínica nem associação.
- Sem PIN ou sem o tratamento autorizado, nada é gravado; token adulterado para outra empresa responde 404. A tela e o cartão da associação não trazem nada do diário.
- **Prioridade:** P1 · **US:** US-ASSOC-039
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-24`.
- **Status: 🧪**

## UC-AMB-25 · Conto mais só se quiser · `must`
- **Dado** a dor do dia registrada · **Quando** toca em "Responder mais (opcional)" · **Então** vê uma pergunta por vez (sono, cansaço, humor, o que ajudou), cada uma com "Pular"; pular não grava nada nem deixa marca. Resposta fora da lista é recusada e nada muda. Fechou e voltou: as respostas dadas continuam lá. Sem sequência, ranking ou cobrança.
- **Prioridade:** P1 · **US:** US-ASSOC-039
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-25`.
- **Status: 🧪**

## UC-AMB-26 · Dia de crise em um toque · `must`
- **Dado** o Hoje · **Quando** toca em "Estou em crise" · **Então** o dia fica marcado como crise sem formulário (a dor pode vir depois), e a tela mostra só o essencial: o recado para pegar leve e o caminho de urgência (SAMU 192, CVV 188), sem diagnóstico. Tocar de novo não cria outro dia.
- **Prioridade:** P1 · **US:** US-ASSOC-039
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-26`.
- **Status: 🧪**

## UC-AMB-27 · Pendências da associação abaixo do diário · `must`
- **Dado** mensalidade em aberto ou documento faltando · **Quando** abre o Hoje · **Então** aparece um aviso curto com o caminho para a Minha conta ou os Documentos, separado do diário (o diário vem primeiro e continua esperando a dor). Quem não é associado não tem aviso.
- **Prioridade:** P1 · **US:** US-ASSOC-039
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-27`.
- **Status: 🧪**

## UC-AMB-28 · A barra do associado tem 5 destinos · `must`
- **Dado** o associado no app · **Então** a barra é Hoje · Exercícios · Documentos · Relatório · Carteira. Exercícios, Documentos e Relatório abrem as telas de saúde do app (`/paciente/{token}/saude/*`, UC-AMB-40..47); Carteira abre a área da associação. Quem não é associado não tem barra.
- **Prioridade:** P1 · **US:** US-ASSOC-047
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-28`.
- **Status: 🧪**

## UC-AMB-29 · Minha conta: mensalidade, assembleia e direitos · `must`
- **Dado** o associado no app · **Quando** abre a Minha conta · **Então** acha o cartão da associação com a mensalidade, a próxima assembleia marcada para o portal e os direitos, junto dos lembretes e das autorizações.
- **Prioridade:** P1 · **US:** US-ASSOC-047
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-29`.
- **Status: 🧪**

## UC-AMB-30 · Lembretes só para quem ligou · `must`
- **Dado** os lembretes do diário e do remédio · **Então** quem nunca ligou não recebe nada; quem ligou recebe um por dia pelo WhatsApp da empresa ("Hora do remédio que você marcou", sem nome nem dose); quem já marcou o dia não recebe o do diário; desligar vale no envio seguinte. Tipo fora da lista é recusado. Com `nucleopaciente.lembretes.ligado` falso (padrão) nada sai.
- **Prioridade:** P1 · **US:** US-ASSOC-047
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-30`.
- **Status: 🧪**

## UC-AMB-77 · O lembrete chega no horário que eu escolhi · `must`
- **Dado** um lembrete ligado (diário ou remédio) · **Quando** a pessoa escolhe o horário na lista (de meia em meia hora, de 07:00 a 21:30) · **Então** o lembrete sai a partir desse horário, uma vez por dia; antes dele nada sai. Sem escolha, vale o horário da config (`nucleopaciente.lembretes.horario`). Horário fora da lista é recusado (422) e nada muda; desligar e ligar de novo mantém o horário escolhido. A varredura `nucleopaciente:lembretes` roda de meia em meia hora. Fecha a falta da US-ASSOC-047 ("escolher o horário do lembrete") e o UC-AACONTA-04.
- **Prioridade:** P1 · **US:** US-ASSOC-047
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-77`.
- **Status: 🧪**

## UC-AMB-31 · O link antigo da área não abre mais nada `[T0]` · `must`
- **Dado** um token do link antigo da área (`associacoes-portal|`) · **Quando** a pessoa abre `/associacoes/m/{token}` · **Então** vê "link inválido", sem PIN próprio (`POST /associacoes/m/{token}/pin` não existe) e sem criar paciente. A mesma pessoa entra pelo link do app. Quem já tem link vivo do app (da clínica) continua entrando, e o token antigo não derruba esse link. Decisão [W] 2026-12-05: "pode remover o link antigo, ninguém vai usar mais" (antes o passo c levava o link antigo ao app).
- **Prioridade:** P0 · **US:** US-NP-018 (passo c)
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-31`.
- **Status: 🧪**

## UC-AMB-32 · Autorizações da associação na mesma tela do app · `must`
- **Dado** o associado no app · **Quando** abre as autorizações · **Então** vê as da associação (fazer parte, WhatsApp, saúde à associação) na mesma tela das do app, cada uma com liga e desliga próprio; desligar grava a data da retirada e a linha fica; a filiação só a associação encerra (422). Quem não é associado não vê nenhuma.
- **Prioridade:** P0 · **US:** US-NP-018 (passo d)
- **Teste:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` — `UC-AMB-32`.
- **Status: 🧪**

## Histórico

- 2026-11-13 · [CC] criado com a onda 6 da ADR 0451 (US-ASSOC-005).
- 2026-11-15 · [W+C] UC-AMB-07: a área abre também em `uniafibro.com.br` (emenda D6 da ADR 0451).
- 2026-12-01 · [CC] lote A2: o botão "Área" da tela de associadas gera e revoga o link (UC-ASSOCI-09 em `Associadas.casos.md`); US-ASSOC-005 fechada.
- 2026-12-04 · [CC] "Minha aposentadoria pela Carteira" passa de UC-AMB-20 a UC-AMB-23: o #11938 usou o mesmo número que o "lembrar este aparelho" (#11944, que entrou antes e fica com o 20).
- 2026-12-04 · [CC] onda 1 de usabilidade: UC-AMB-20/21 — "lembrar este aparelho" (o backlog virou caso com teste). Textos da área: siglas por extenso na 1ª vez, "boleto" no lugar de "2ª via", "Reunião da associação" no lugar de "Assembleia ordinária". UCs 01..19 revalidados: nenhum muda.
- 2026-12-02 · [CC] PR C2 (US-ASSOC-027): UC-AMB-10..16 — carteirinha digital com QR conferível, laudo da equipe, direitos, documentos, autorizações com efeito imediato e avisos por WhatsApp só com aceite. UCs 01..09 revalidados: nenhum muda.
- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
- 2026-12-04 · [CC] onda D: UC-AMB-60..64 — exames com desconto (sem "plano de saúde"), caminho pelo SUS, pesquisa opcional e retirável, aulas em grupo do Premium (até 6, avaliação antes, mensalidade em aberto não tira a vaga). O vídeo ao vivo ficou em backlog.
- 2026-12-04 · [CC] onda B (US-ASSOC-040 a 043): UC-AMB-40..48 — telas de saúde do app do paciente em `/paciente/{token}/saude/*` (NucleoPaciente), com o teste `SaudeDoAppContratoTest`. Os ids começam em 40 para não colidir com a onda A, que trabalha os bullets da US-ASSOC-039 e 047 no mesmo arquivo. A câmera que conta repetições segue backlog (não há contador).
- 2026-12-05 · [CC] link antigo da área removido ([W]: "pode remover o link antigo, ninguém vai usar mais"): UC-AMB-01/02/03/06/07/20/21/22/31 reescritos para o link do app; a trava e o "lembrar aparelho" passam a ser os do app. Saiu o teste "cookie de outra associada ou de outra empresa não abre este link" (UC-AMB-21): o isolamento agora é do app (UC-FPP-22).
- 2026-12-05 · [CC] fluxo do associado: a Carteira usa a barra do app (sem o segundo "Hoje"), as telas de saúde ganham a barra, o laudo vira aviso no Hoje e atalho na Carteira. UC-AMB-18 e 19 reescritos; UC-AMB-28 confirmado.
- 2026-12-05 · [CC] onda A (ADR 0488): UC-AMB-24..32 — diário do dia, perguntas opcionais, crise, pendências, barra de 5 destinos, Minha conta, lembretes, link antigo levando ao app e autorizações da associação no app. Saíram 9 bullets do backlog. UCs 01..23 revalidados: nenhum muda.

## UC-AMB-08 · Acompanho a minha carteirinha · `must`
- **Aceite:** Dado o PIN certo e um pedido na etapa 4 · Quando abro a minha área · Então vejo "Etapa 4 de 6", as três primeiras feitas com a data, a 4 marcada "agora" com a dica e o recado da associação.
- **Teste:** `PedidoDeCarteirinhaTest` — `UC-AMB-08`.
- **Status: 🧪**

## UC-AMB-09 · Autorizo pela minha área · `must`
- **Aceite:** Dado o PIN certo e "Mostrar minha saúde à associação" não autorizado · Quando toco em Autorizar · Então aparece "Autorizado em" com a data de hoje e o botão "Retirar autorização"; "Fazer parte da associação" não tem botão de autorizar nem de retirar.
- **Teste:** `DossieDoPacienteTest` — `UC-AMB-09`.
- **Status: 🧪**

## UC-AMB-20 · Não preciso digitar o PIN toda vez · `must`
- **Âncora:** ADR 0451 D6 (mesmo padrão do portal do paciente, UC-FPP-22) · auditoria de usabilidade 2026-12-04, problema 9.
- **Aceite:** Desde 2026-12-05 o "lembrar este aparelho" é o do app do paciente (UC-FPP-22): o PIN certo com a caixa marcada grava só o hash de um segredo em `fisio_portal_devices` e devolve o cookie httpOnly. Num aparelho sem sessão, o app abre sem o PIN, e esta tela abre na mesma sessão. Sem cookie, com cookie forjado ou passado o prazo, o PIN volta.
- **Teste:** `Modules/Associacoes/Tests/Feature/PortalLembrarAparelhoContratoTest.php` — `UC-AMB-20`.
- **Status: 🧪**

## UC-AMB-21 · O aparelho lembrado cai quando deve `[T0]` · `must`
- **Aceite:** A associação revogar o link do app, ou gerar outro, derruba o aparelho lembrado e o link anterior cai no estado vazio. Desligar a associada fecha esta tela, mesmo no aparelho lembrado. O isolamento do cookie entre pessoas e empresas é o do app (UC-FPP-22, `FisioPortalAparelhoTest`).
- **Teste:** `Modules/Associacoes/Tests/Feature/PortalLembrarAparelhoContratoTest.php` — `UC-AMB-21`.
- **Status: 🧪**

## UC-AMB-17 · vazios do portal · `must`
- **Aceite:** Sem mensalidade lançada e sem assembleia no portal · Então a associada vê os dois blocos dizendo por que estão vazios e o que aparece depois.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-AMB-17` (US-ASSOC-032).
- **Status: 🧪**

> **2026-12-03 · PR C4 (ADR 0474):** a área ganhou o atalho "Meus profissionais" (`data-contract=assoc-membro-profissionais`), que leva à tela irmã `MeusProfissionais` — casos em [MeusProfissionais.casos.md](MeusProfissionais.casos.md) (UC-AMPROF-01..06). Nenhum UC desta tela mudou.

## C2 · Portal do associado (US-ASSOC-027)

> Lista fechada C2-01..C2-07 da aba "Comercialização" do plano. Cada teste cita o C2 e o UC no nome.

| UC | C2 | O que defende | Peso | Teste |
|---|---|---|---|---|
| UC-AMB-10 | C2-01 | link + PIN; 5 erros travam 30 min e a trava acaba sozinha | must | `AssociadoPortalC2ContratoTest` |
| UC-AMB-11 | C2-02 | carteirinha só com os dados dele; QR confere na associação | must | `AssociadoPortalC2ContratoTest` |
| UC-AMB-12 | C2-03 | laudo nas 6 etapas reflete a equipe, sem nota privada | must | `AssociadoPortalC2ContratoTest` |
| UC-AMB-13 | C2-04 | retirar autorização tira o acesso na hora | must | `AssociadoPortalC2ContratoTest` |
| UC-AMB-14 | C2-05 | WhatsApp só com aceite, pelo Modules/Whatsapp | must | `AssociadoPortalC2ContratoTest` |
| UC-AMB-15 | C2-06 | link de um não abre o de outro nem de outra empresa | must | `AssociadoPortalC2ContratoTest` |
| UC-AMB-16 | C2-07 | E2E no celular: carteirinha, etapa e revogar | must | `e2e/portal-associada/associado-c2.spec.ts` |
| UC-AMB-18 | U2-01 | uma barra só em todo o app: 5 destinos | must | `e2e/u2/usabilidade-u2.spec.ts` |
| UC-AMB-19 | U2-03 | carteirinha em 1 toque, laudo em até 2 | must | `e2e/u2/usabilidade-u2.spec.ts` |
| UC-AMB-23 | US-ASSOC-038 | "Minha aposentadoria" a 1 toque da Carteira, com o mesmo PIN | must | `AssociadoAposentadoriaContratoTest` |

## UC-AMB-10 · Entro com link e PIN, e a trava protege · `must`
- **Persona:** associado com o link e o PIN que a associação mandou.
- **Aceite:** Sem o PIN do app, a área leva ao app e não traz nenhum bloco · 4 PINs errados no app dizem quantas tentativas restam · o 5º trava por 30 minutos e nem o PIN certo entra · passados os 30 minutos, o PIN certo abre a área.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php` — `C2-01 · UC-AMB-10`.
- **Status: 🧪**

## UC-AMB-11 · Mostro a carteirinha no celular e a associação confere · `must`
- **Aceite:** Depois do PIN, "Carteirinha digital" mostra nome, associação, número, desde quando e o QR, só do próprio associado · o QR abre `/associacoes/carteirinha/{codigo}`: de fora diz "Carteirinha confere" com a associação e as iniciais, sem o nome completo; logada na empresa da associação, mostra o nome e "Conferida pela associação" · código adulterado ou associado desligado: 404 "não confere".
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php` — `C2-02 · UC-AMB-11`.
- **Status: 🧪**

## UC-AMB-12 · Acompanho o laudo sem ver o que é da equipe · `must`
- **Aceite:** A associação marca a etapa 4 com recado · Então a área mostra as 6 etapas, a 4 com a data e o recado, e os documentos como entregues · com um laudo conjunto em andamento, "Laudo da equipe" mostra a situação e quais profissões assinaram · nenhum texto de seção, conclusão, `dados_modulo` ou nota privada de profissão sai do servidor.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php` — `C2-03 · UC-AMB-12`.
- **Status: 🧪**

## UC-AMB-13 · Retiro a autorização e vale na hora · `must`
- **Aceite:** Com "Mostrar minha saúde à associação" autorizado, o dossiê da associação traz o bloco de saúde · o associado retira pela área · no request seguinte o dossiê da associação vem com `saude` nulo e sem as chaves `cid`, `dor` e `laudo` · autorizado de novo, volta na hora.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php` — `C2-04 · UC-AMB-13`.
- **Status: 🧪**

## UC-AMB-14 · Recebo avisos no WhatsApp só se eu aceitar · `must`
- **Aceite:** Sem o aceite `whatsapp`, etapa nova, consulta e prazo do Direitos não chamam o WhatsApp · com o aceite, a etapa nova sai uma vez pelo contrato do Modules/Whatsapp, para o contato dele na empresa dele; repetir a etapa não repete o aviso · nenhum texto promete cura ou resultado · com `associacoes.avisos.ligado` falso nada sai.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php` — `C2-05 · UC-AMB-14`.
- **Status: 🧪**

## UC-AMB-15 · O meu link é só meu · `must`
- **Aceite:** Entrar com o PIN de A não abre o link de B (pede o PIN de B; retirar autorização de B dá 403) · a área de A não traz o nome de B · token forjado apontando B com a assinatura de A: link inválido · link e carteirinha de outra empresa (sem o pacote) não abrem nem conferem · carteirinha de A com o id trocado para B não confere.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php` — `C2-06 · UC-AMB-15`.
- **Status: 🧪**

## UC-AMB-16 · Faço tudo pelo celular · `must`
- **Aceite:** No celular (Pixel 5), o associado digita o PIN, vê "Carteirinha digital" com o QR e "Etapa 3 de 6" com o recado, sem rolagem lateral; retira "Mostrar minha saúde à associação", vê "Não autorizado" e só essa linha fica com `revoked_at` no banco; o código do QR confere.
- **Teste:** `e2e/portal-associada/associado-c2.spec.ts` — `C2-07 · UC-AMB-16`.
- **Status: 🧪**

## UC-AMB-18 · O app tem 5 destinos, nada de sistema · `must`
- **Aceite:** Dado o associado depois do PIN · Quando o app abre · Então começa pelo "Hoje" do app e a mesma barra inferior aparece no Hoje, nas telas de saúde e na Carteira: Hoje · Exercícios · Documentos · Relatório · Carteira, com a aba atual marcada; sem menu lateral de sistema e sem um segundo "Hoje" dentro da área da associação.
- **Status: 🧪**

## UC-AMB-19 · Acho o que preciso sem cansar · `must`
- **Aceite:** Dado o associado no celular · Quando toca "Carteira" · Então a carteirinha com o QR está na tela (1 toque); o laudo chega pelo atalho "Meu laudo" da Carteira ou pelo aviso "Meu laudo" do Hoje (no máximo 2 toques).
- **Status: 🧪**

## UC-AMB-23 · Minha aposentadoria pela Carteira · `must`
- **Aceite:** Dado o associado depois do PIN · Quando toca "Minha aposentadoria" na Carteira · Então abre a conta da LC 142 com o mesmo PIN, sem pedir de novo; sem o PIN, volta para a tela do PIN.
- **Status: 🧪**

## UC-AMB-22 · Entro pelo app de saúde e chego à minha associação `[T0]` · `must`

- **Dado** que a associada recebeu o link do app do paciente (ADR 0488, um link só) e digitou o PIN lá, **quando** toca numa linha do cartão da associação, **então** esta tela abre com os dados dela e a barra do app; o "Hoje" da barra leva de volta ao app.
- Sem o PIN do app, a tela leva ao app do paciente e não mostra nada. Não existe PIN próprio da área.
- Quem é só paciente (não associada) e a empresa sem o pacote da associação veem "link inválido". O link antigo da área também (saiu em 2026-12-05).
- **Teste:** `Modules/Associacoes/Tests/Feature/TelasDaAssociadaPeloAppContratoTest.php` — `UC-AMB-22`.
- **Status: 🧪**

## UC-AMB-50 · Registro onde o meu pedido travou, e isso nunca é público `[T0]` · `must`

- **Dado** um pedido negado, **quando** a associada registra pela área dela (link + PIN, em "Meus documentos e pedidos") onde travou — órgão, cidade, etapa, o que disseram e a foto da negativa —, **então** o registro fica na área dela, a foto entra pelo motor de documentos e nada vai para página pública.
- Sem o PIN não se registra nada (403); a associada de outra empresa não vê o registro. A associação vê só os números por órgão e etapa (UC-ASSOCR-05).
- **Prioridade:** must · **US:** US-ASSOC-014 · onda C (2026-12-04), troca o bullet do backlog.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-AMB-50`.
- **Status: 🧪**

## Onda D · exames com desconto, pesquisa e aulas em grupo (US-ASSOC-044/045/046)

Telas em `/associacoes/m/{token}/descontos`, `/pesquisas` e `/aulas` (trio próprio em `DaAssociacao.casos.md`), com o mesmo link + PIN.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMB-60 | descontos: parceiro, preço e coleta em grupo; "plano de saúde" em lugar nenhum; sem parceiro a tela não existe | must | `AssociadoExtrasDoAppContratoTest` |
| UC-AMB-61 | exame que o SUS faz mostra o caminho pelo SUS | must | `AssociadoExtrasDoAppContratoTest` |
| UC-AMB-62 | pesquisa opcional, a pessoa vê a dela e retira | must | `AssociadoExtrasDoAppContratoTest` |
| UC-AMB-63 | aulas só no Premium, avaliação antes da 1ª, turma de até 6, sem ver os outros | must | `AssociadoExtrasDoAppContratoTest` |
| UC-AMB-64 | mensalidade em aberto não tira a vaga; nunca oferta de compra | must | `AssociadoExtrasDoAppContratoTest` |

## UC-AMB-60 · Vejo os exames com desconto, sem confusão com plano · `must`
- **Aceite:** Dado parceiros ativos cadastrados pela associação · Quando o associado abre Exames com desconto · Então vê o exame, o parceiro, o preço com desconto, como usar e a coleta em grupo (data e local); a expressão "plano de saúde" e a palavra "cobertura" não aparecem em lugar nenhum da tela. Sem parceiro ativo, a tela responde 404 e o cartão não aparece no app.
- **US:** US-ASSOC-044.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` — `UC-AMB-60`.
- **Status: 🧪**

## UC-AMB-61 · O caminho pelo SUS · `must`
- **Aceite:** Dado um exame marcado como feito também pelo SUS · Então a linha mostra o caminho pelo SUS (o texto da associação ou, sem ele, "peça na UBS…"); exame que o SUS não faz não mostra nada.
- **US:** US-ASSOC-044.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` — `UC-AMB-61`.
- **Status: 🧪**

## UC-AMB-62 · Respondo a pesquisa se quiser, e posso retirar · `must`
- **Aceite:** Dado uma pesquisa aberta pela associação · Quando o associado não responde, nada é gravado · Quando responde, vê a resposta dele marcada e pode trocar · Quando retira, a resposta sai do banco e do total. Resposta fora das opções → 422.
- **US:** US-ASSOC-045.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` — `UC-AMB-62`.
- **Status: 🧪**

## UC-AMB-63 · Aula em grupo do Premium · `must`
- **Aceite:** Dado a associação sem Premium · Então a tela de aulas responde 404, sem cadeado nem "assine" · Dado o Premium · Quando o associado sem avaliação tenta entrar · Então recebe o recado da avaliação e não entra · Com a avaliação, entra; com 6 inscritos, o sétimo vê "Turma cheia." e a próxima data. A tela mostra só as vagas livres e se ELE está inscrito — nunca quem são os outros; a regra da câmera (vista só pela fisioterapeuta) fica exposta como contrato para o lote do vídeo.
- **US:** US-ASSOC-046 · ADR 0483 D2 · ADR 0486 D1.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` — `UC-AMB-63`.
- **Status: 🧪**

## UC-AMB-64 · A mensalidade em aberto não tira a vaga · `must`
- **Aceite:** Dado o associado avaliado numa associação Premium · Quando se inscreve · Então entra, sem a inscrição consultar mensalidade (ADR 0483 D4.3); a tela diz que a aula já está incluída na mensalidade da associação e não traz preço, "comprar" nem "assine".
- **US:** US-ASSOC-046.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` — `UC-AMB-64`.
- **Status: 🧪**

## Voucher dos parceiros (US-ASSOC-048)

Na tela de descontos (`/associacoes/m/{token}/descontos`, trio em `DaAssociacao.casos.md`), com o mesmo link + PIN. Âncora: o pedido do [W] de 2026-12-08 ("o associado solicita e o sistema libera"), com a regra combinada: desconto sai na hora, gratuidade passa pela associação.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMB-65 | desconto: voucher liberado na hora, 30 dias, abre para imprimir com QR, não duplica | must | `AssociadoVoucherContratoTest` |
| UC-AMB-66 | parceiro com aprovação: pedido espera a associação; recusa mostra o motivo | must | `AssociadoVoucherContratoTest` |
| UC-AMB-67 | mensalidade atrasada: o voucher não sai | must | `AssociadoVoucherContratoTest` |
| UC-AMB-68 | o parceiro confere pelo QR vendo só as iniciais | must | `AssociadoVoucherContratoTest` |
| UC-AMB-69 | o associado vê o código de uso; depois do atendimento vê "Usado" (US-ASSOC-049) | must | `AssociadoVoucherUsoContratoTest` |
| UC-AMB-70 | o parceiro marca o uso pelo QR com o código do associado; uma vez só; 10 erros travam (US-ASSOC-049) | must | `AssociadoVoucherUsoContratoTest` |

## UC-AMB-65 · Peço o voucher e imprimo · `must`
- **Aceite:** Dado um parceiro de desconto ativo · Quando o associado toca em "Pedir voucher" · Então o voucher sai liberado na hora, vale 30 dias e aparece em "Meus vouchers"; pedir de novo devolve o mesmo voucher, sem criar outro. "Abrir para imprimir" mostra o serviço, o preço com desconto, o código e o QR da conferência, sem "plano de saúde" nem "cobertura".
- **US:** US-ASSOC-048.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherContratoTest.php` — `UC-AMB-65`.
- **Status: 🧪**

## UC-AMB-66 · Gratuidade passa pela associação · `must`
- **Aceite:** Dado um parceiro marcado para aprovação · Quando o associado pede · Então o pedido fica "Esperando a associação aprovar", sem validade e sem página de impressão (volta para a lista). Recusar exige motivo; recusado, o associado vê o motivo no app e o pedido não pode mais ser aprovado.
- **US:** US-ASSOC-048.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherContratoTest.php` — `UC-AMB-66`.
- **Status: 🧪**

## UC-AMB-67 · Mensalidade atrasada não pede voucher · `must`
- **Aceite:** Dado a mensalidade do associado vencida e não paga · Quando pede o voucher · Então 422 com "A sua mensalidade está atrasada. Fale com a associação…" e nada é gravado. Associação que não cobra mensalidade não bloqueia.
- **US:** US-ASSOC-048.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherContratoTest.php` — `UC-AMB-67`.
- **Status: 🧪**

## UC-AMB-68 · O parceiro confere pelo QR · `must`
- **Aceite:** Dado um voucher liberado · Quando o parceiro abre o endereço do QR, sem login · Então vê "Voucher válido.", a associação, o serviço, o valor, a validade, as iniciais e o número da carteirinha, nunca o nome completo nem dado de saúde (`noindex`, `no-store`). Código inexistente ou associado desligado → 404 "não confere".
- **US:** US-ASSOC-048.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherContratoTest.php` — `UC-AMB-68`.
- **Status: 🧪**

## UC-AMB-69 · Vejo o código de uso e depois "Usado" · `must`
- **Aceite:** Dado um voucher liberado · Quando o associado abre "Meus vouchers" ou o voucher impresso · Então vê o código de uso de 6 números, para informar ao parceiro no atendimento. Depois que o parceiro marca o uso, o voucher aparece como "Usado em dd/mm/aaaa", sem o código e sem "Abrir para imprimir"; pedir de novo gera outro voucher.
- **US:** US-ASSOC-049.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherUsoContratoTest.php` — `UC-AMB-69`.
- **Status: 🧪**

## UC-AMB-70 · O parceiro marca o uso pelo QR · `must`
- **Aceite:** Dado um voucher liberado · Quando o parceiro, sem login, digita na página do QR o código de uso que o associado informou · Então vê "Uso registrado" e o voucher passa a "Voucher já usado em dd/mm/aaaa". Código errado: 422 "Código de uso não confere", nada muda e conta uma tentativa; com 10 erradas a página não aceita mais e manda falar com a associação. O mesmo voucher não é marcado duas vezes. A página nunca mostra o código de uso.
- **US:** US-ASSOC-049.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherUsoContratoTest.php` — `UC-AMB-70`.
- **Status: 🧪**

## UC-AMB-71 · Descontos agrupados por parceiro · `must`
- **Aceite:** Dado vários parceiros, cada um com consultas e exames · Quando o associado abre "Descontos com parceiros" · Então vê um título por parceiro e, embaixo, os serviços dele (consultas antes dos exames, em ordem alfabética), nunca o mesmo parceiro espalhado pela lista. Serviço inativo não aparece.
- **US:** US-ASSOC-051.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoDescontosPorParceiroContratoTest.php` — `UC-AMB-71`.
- **Status: 🧪**

## UC-AMB-78 · Procurar exame ou consulta nos descontos · `must`
- **Aceite:** Dado um parceiro com centenas de serviços · Quando o associado digita no campo "Procurar exame ou consulta" · Então a lista mostra só os serviços que batem, ainda agrupados por parceiro. Acento e maiúscula não importam, a busca casa pelo começo de cada palavra e exige todas as palavras, e entende as siglas da clínica (ressonância acha RM, ultrassom acha US, raio x acha RX, tomografia acha TC). Sem resultado, aparece "Nada encontrado".
- **US:** US-ASSOC-051.
- **Teste:** `tests/js/associacoes-busca-descontos.test.ts` — `UC-AMB-78`.
- **Status: 🧪**

## Pagar a mensalidade (falta da US-ASSOC-024)

No bloco "Minha mensalidade" da área (`/associacoes/m/{token}`), com o mesmo link + PIN. Âncora: a falta registrada na US-ASSOC-024 ("o link PIX do portal") e o link de pagamento do Financeiro (US-FIN-081), que passou a existir. A área não calcula valor: a página do Financeiro cobra o saldo do título como está gravado.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMB-75 | com mensalidade em aberto, "Pagar a mensalidade" gera o link do Financeiro para o título dele e leva à página de Pix ou boleto | must | `AssociadoPagarMensalidadeContratoTest` |
| UC-AMB-76 | sem PIN, com o pagamento on-line desligado, sem nada em aberto ou de outra empresa: nenhum link | must | `AssociadoPagarMensalidadeContratoTest` |

## UC-AMB-75 · Pago a mensalidade pelo app · `must`
- **Aceite:** Dado uma mensalidade em aberto e o pagamento on-line ligado no Financeiro (`financeiro.link_pagamento.enabled`) · Quando o associado toca em "Pagar a mensalidade (Pix ou boleto)" · Então sai um link de pagamento do título em aberto mais antigo dele, na empresa do token, e o app abre a página pública do Financeiro (`/pagar/{token}`) com o saldo do título como está gravado. Tocar de novo fecha o link anterior: só um vale por título.
- **US:** US-ASSOC-024.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoPagarMensalidadeContratoTest.php` — `UC-AMB-75`.
- **Status: 🧪**

## UC-AMB-76 · Sem condição, nenhum link · `must`
- **Aceite:** Dado o associado sem o PIN → 403. Dado o pagamento on-line desligado → o botão não aparece (fica "Para pegar o boleto, fale com a associação.") e a rota responde 404. Dado nada em aberto → sem botão e 404. Dado o link de uma empresa sem o pacote (99) → 404. Em nenhum caso um link de pagamento é gravado.
- **US:** US-ASSOC-024.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoPagarMensalidadeContratoTest.php` — `UC-AMB-76`.
- **Status: 🧪**
