---
id: modules-associacoes-pages-associacoes-public-membro-casos
casos: Associacoes · Área da associada no app · /associacoes/m/{token}
irmaos: Membro.charter.md (lei) · Membro.tsx (tela) · precedente Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.casos.md
tecnica: Caso de uso = narrativa da associada + critério de aceite verificável (Dado/Quando/Então)
por_que: a rota é pública na internet e a associada é pessoa com fibromialgia (dado sensível, LGPD art. 11). Sem PIN e trava é força bruta; sem token assinado é vazamento entre empresas.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "run 43899580137 (lane Verticais, 2026-11-16): UC-AMB-01..07 passaram, 7 de 7, depois do rounded-lg em Membro.tsx; o veredito por UC entra quando o manifesto da lane for regenerado."
related_us: [US-ASSOC-005, US-ASSOC-027, US-ASSOC-032]
---

# Casos de Uso & Aceite — Associacoes · Área da associada (`/associacoes/m/{token}`)

> **Âncora:** ADR 0451 D4, D5 e D6. Padrão copiado do portal do paciente do Fisio (`Portal.casos.md`, UC-FPP-01..07). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMB-01 | link válido pede PIN e não mostra dado | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-02 | outra empresa, adulterado ou revogado: o mesmo estado vazio | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-03 | 5 PINs errados travam | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-04 | PIN certo abre Meus dados e autorizações | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-05 | retirar autorização grava a data e não apaga; `associada` só pela associação | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-06 | gerar e revogar o link: só quem edita e alcança, nunca de outra empresa | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-07 | o link abre no site da Uniafibro e o PIN funciona lá; o site segue igual | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-08 | a associada vê as 6 etapas da carteirinha, a atual e o recado | must | `PedidoDeCarteirinhaTest` |
| UC-AMB-09 | a associada autoriza pela área dela o que é opcional (ex.: mostrar a saúde à associação); a filiação não | must | `DossieDoPacienteTest` |
| UC-AMB-17 | vazios do portal | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-AMB-20 | "lembrar este aparelho" por 30 dias dispensa o PIN; só o hash no banco; sem marcar nada é gravado | must | `PortalLembrarAparelhoContratoTest` |
| UC-AMB-21 | aparelho lembrado cai com link revogado ou trocado, associada desligada, prazo vencido; cookie de outra associada ou empresa não abre | must | `PortalLembrarAparelhoContratoTest` |
| UC-AMB-22 | o link do app do paciente abre estas telas com o PIN do app; sem ele, volta ao app; o PIN da área não vale para ele | must | `TelasDaAssociadaPeloAppContratoTest` |

---

## UC-AMB-01 · O link abre o PIN, não o cadastro · `must`
- **Persona:** associada que recebeu o link da associação.
- **Aceite:** Dado um link válido · Quando é aberto · Então a tela pede o PIN e não traz nome, associação nem autorizações. No banco, só hash do token e do PIN.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-02 · Link ruim é sempre o mesmo link ruim · `must`
- **Aceite:** Token de empresa sem o pacote, com assinatura adulterada para apontar outra empresa, ou substituído por um link mais novo · Então a tela mostra o mesmo estado vazio (`link_invalido`), sem dizer qual condição quebrou, e o PIN responde 404.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-03 · PIN errado trava · `must`
- **Aceite:** Dadas 4 tentativas erradas · Então cada uma diz quantas restam · Quando a 5ª erra · Então o acesso trava por 30 min e nem o PIN certo entra até a trava acabar.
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
- **Aceite:** Quem edita e alcança a associada recebe link e PIN uma vez · Associada de outra empresa responde 404 · Sem `associacoes.editar` responde 403 e nada é emitido · Revogar preenche `revogado_em` e não apaga.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-07 · O link abre no site da Uniafibro · `must`
- **Persona:** associada que recebe o link pelo WhatsApp e abre no celular.
- **Âncora:** ADR 0451 D6 (emenda de 2026-11-14 — [W]: *"Eu quero no site uniafibro.com.br"*).
- **Aceite:** O link gerado começa por `https://uniafibro.com.br/associacoes/m/` · Dado o link, Quando aberto em `uniafibro.com.br`, Então pede o PIN, e o PIN certo abre Meus dados · Outro caminho do site continua voltando ao início (a tela do ERP não abre no domínio da rede) · A página inicial do site segue respondendo.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- _(o "Lembrar este aparelho" saiu do backlog em 2026-12-04: UC-AMB-20 e UC-AMB-21.)_
- **[BACKLOG]** Dado o associado no Hoje · Quando marca a dor do dia · Então o registro fica salvo em até 30 segundos, sem pergunta obrigatória além da dor (US-ASSOC-039).
- **[BACKLOG]** Dado o associado que quer contar mais · Quando abre as perguntas opcionais · Então elas vêm uma por vez, cada uma pode ser pulada, e pular não deixa aviso nem marca de falta (US-ASSOC-039).
- **[BACKLOG]** Dado um dia de crise · Quando toca em "Estou em crise" · Então o dia fica marcado em um toque, sem formulário, e a tela mostra só o essencial para aquele dia (US-ASSOC-039).
- **[BACKLOG]** Dado pendências da associação (mensalidade, documento) · Quando o associado abre o Hoje · Então elas aparecem num aviso abaixo do diário, nunca no lugar dele (US-ASSOC-039).
- **[BACKLOG]** Dado um programa prescrito pelo fisioterapeuta · Quando o associado abre Meus exercícios · Então vê os exercícios do programa e, em dia ruim, uma versão leve do mesmo programa (US-ASSOC-040).
- **[BACKLOG]** Dado a câmera ligada num exercício · Então ela só conta as repetições, no próprio aparelho, e nada monta nem corrige o treino (US-ASSOC-040).
- **[BACKLOG]** Dado um documento em papel · Quando o associado tira a foto e escolhe o tipo · Então o documento fica guardado em um toque, e uma foto nova nunca apaga a anterior (US-ASSOC-041).
- **[BACKLOG]** Dado a lista Meus remédios · Quando o associado acrescenta um remédio · Então ele aparece na lista da própria pessoa, com nome e como toma, e a associação não vê (US-ASSOC-041).
- **[BACKLOG]** Dado uma receita fotografada · Quando a leitura pela foto estiver ligada · Então cada remédio lido aparece para a pessoa conferir item a item antes de entrar na lista; até a consultoria confirmar, essa leitura fica desligada (US-ASSOC-041).
- **[BACKLOG]** Dado a foto de um exame · Quando o associado digita o valor · Então o valor fica ao lado da foto, marcado "digitado por você", sem faixa de referência nem dizer se está alto ou baixo (US-ASSOC-042).
- **[BACKLOG]** Dado o diário preenchido · Quando o associado pede o relatório de 30 ou 90 dias · Então sai um PDF só com contagens (dias de crise, dor média, dias com ajuda), sem interpretação (US-ASSOC-043).
- **[BACKLOG]** Dado o meu histórico · Quando o associado pede a cópia ou escolhe uma clínica pelo código · Então baixa o histórico em PDF e FHIR, ou envia só para aquela clínica (US-ASSOC-043).
- **[BACKLOG]** Dado o que a pessoa registrou · Quando abre a Linha do tempo pelo Relatório · Então vê, em ordem de data, diário, crises, documentos e consultas, só dela (US-ASSOC-043).
- _(exames com desconto, pesquisa e aulas em grupo saíram do backlog em 2026-12-04: UC-AMB-60..64, no fim deste arquivo.)_
- **[BACKLOG]** Dado a aula ao vivo (vídeo) · Quando o associado entra · Então a câmera dele chega só à fisioterapeuta pelo token do vídeo, o microfone começa desligado, e cada presente ganha um registro próprio no prontuário (US-ASSOC-046 · ADR 0483 D2/D3 · ADR 0486 D1). A regra de turma e de inscrição já está em UC-AMB-63; o vídeo ao vivo é outro lote.
- **[BACKLOG]** Dado o app do associado · Então a barra tem 5 destinos — Hoje, Exercícios, Documentos, Relatório e Carteira — e nada com cara de sistema (US-ASSOC-047).
- **[BACKLOG]** Dado a Minha conta · Quando o associado abre · Então acha ali a mensalidade, a próxima assembleia e os direitos (US-ASSOC-047).
- **[BACKLOG]** Dado os lembretes do diário e do remédio · Então chegam só para quem ligou cada um, e desligar vale na hora (US-ASSOC-047).
- **[BACKLOG]** Dado um pedido de laudo · Quando a associada preenche a folha-resumo pela área dela · Então ela responde os 11 campos do manual e baixa o PDF de uma página para levar ao médico (US-ASSOC-013).
- **[BACKLOG]** Dado a finalidade escolhida na folha-resumo (INSS, carro, CNH, BPC, passe livre…) · Então a tela mostra o lembrete do que aquele avaliador procura, e o resumo de 2 a 4 semanas do diário entra sozinho na folha (US-ASSOC-013).
- **[BACKLOG]** Dado um link antigo `/associacoes/m/{token}` válido · Quando a pessoa abre · Então vai para o app `/paciente/{token}` da mesma pessoa; link inválido segue mostrando "link inválido" (US-NP-018 passo c).
- **[BACKLOG]** Dado as autorizações da associação · Quando o associado abre as autorizações no app · Então elas estão na mesma tela das outras, cada uma separada e com liga e desliga próprio (US-NP-018 passo d).

## Histórico

- 2026-11-13 · [CC] criado com a onda 6 da ADR 0451 (US-ASSOC-005).
- 2026-11-15 · [W+C] UC-AMB-07: a área abre também em `uniafibro.com.br` (emenda D6 da ADR 0451).
- 2026-12-01 · [CC] lote A2: o botão "Área" da tela de associadas gera e revoga o link (UC-ASSOCI-09 em `Associadas.casos.md`); US-ASSOC-005 fechada.
- 2026-12-04 · [CC] "Minha aposentadoria pela Carteira" passa de UC-AMB-20 a UC-AMB-23: o #11938 usou o mesmo número que o "lembrar este aparelho" (#11944, que entrou antes e fica com o 20).
- 2026-12-04 · [CC] onda 1 de usabilidade: UC-AMB-20/21 — "lembrar este aparelho" (o backlog virou caso com teste). Textos da área: siglas por extenso na 1ª vez, "boleto" no lugar de "2ª via", "Reunião da associação" no lugar de "Assembleia ordinária". UCs 01..19 revalidados: nenhum muda.
- 2026-12-02 · [CC] PR C2 (US-ASSOC-027): UC-AMB-10..16 — carteirinha digital com QR conferível, laudo da equipe, direitos, documentos, autorizações com efeito imediato e avisos por WhatsApp só com aceite. UCs 01..09 revalidados: nenhum muda.
- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
- 2026-12-04 · [CC] onda D: UC-AMB-60..64 — exames com desconto (sem "plano de saúde"), caminho pelo SUS, pesquisa opcional e retirável, aulas em grupo do Premium (até 6, avaliação antes, mensalidade em aberto não tira a vaga). O vídeo ao vivo ficou em backlog.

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
- **Aceite:** Dado o PIN certo com "Lembrar este aparelho" marcado · Então o servidor grava em `assoc_portal_devices` só o sha256 de um segredo aleatório, amarrado à linha do link e ao business do token, válido por `config('associacoes.portal.lembrar_aparelho_dias')` (30, o mesmo prazo do app do paciente), e devolve o segredo num cookie httpOnly cifrado. Num aparelho sem sessão, esse cookie abre direto a área. Sem cookie, com cookie forjado ou passado o prazo, o PIN volta. Sem marcar, nada é gravado.
- **Teste:** `Modules/Associacoes/Tests/Feature/PortalLembrarAparelhoContratoTest.php` — `UC-AMB-20`.
- **Status: 🧪**

## UC-AMB-21 · O aparelho lembrado cai quando deve `[T0]` · `must`
- **Aceite:** A associação revogar o link, ou gerar outro, revoga os aparelhos daquele link (`revoked_at`) e o link antigo cai no estado vazio. Desligar a associada revoga os aparelhos dela e o link não abre mais. O cookie de um link não abre o link de outra associada da mesma empresa, nem o de outra empresa.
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
| UC-AMB-18 | U2-01 | só a barra do app: 5 destinos | must | `e2e/u2/usabilidade-u2.spec.ts` |
| UC-AMB-19 | U2-03 | carteirinha em 1 toque, laudo em até 2 | must | `e2e/u2/usabilidade-u2.spec.ts` |
| UC-AMB-23 | US-ASSOC-038 | "Minha aposentadoria" a 1 toque da Carteira, com o mesmo PIN | must | `AssociadoAposentadoriaContratoTest` |

## UC-AMB-10 · Entro com link e PIN, e a trava protege · `must`
- **Persona:** associado com o link e o PIN que a associação mandou.
- **Aceite:** Sem PIN, a área não traz nenhum bloco · 4 PINs errados dizem quantas tentativas restam · o 5º trava por 30 minutos e nem o PIN certo entra · passados os 30 minutos, o PIN certo abre a área.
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
- **Aceite:** Dado o associado depois do PIN · Quando o app abre · Então começa pelo "Hoje" e tem a barra inferior Hoje · Meu laudo · Meus direitos · Documentos · Carteirinha, sem menu lateral de sistema; o avatar leva à "Minha conta".
- **Status: 🧪**

## UC-AMB-19 · Acho o que preciso sem cansar · `must`
- **Aceite:** Dado o associado no celular · Quando toca "Carteirinha" · Então a carteirinha com o QR está na tela (1 toque); quando toca "Meu laudo", a etapa está na tela (no máximo 2 toques).
- **Status: 🧪**

## UC-AMB-23 · Minha aposentadoria pela Carteira · `must`
- **Aceite:** Dado o associado depois do PIN · Quando toca "Minha aposentadoria" na Carteira · Então abre a conta da LC 142 com o mesmo PIN, sem pedir de novo; sem o PIN, volta para a tela do PIN.
- **Status: 🧪**

## UC-AMB-22 · Entro pelo app de saúde e chego à minha associação `[T0]` · `must`

- **Dado** que a associada recebeu o link do app do paciente (ADR 0488, um link só) e digitou o PIN lá, **quando** toca numa linha do cartão da associação, **então** esta tela abre com os dados dela e um "Voltar ao início" que leva ao app.
- Sem o PIN do app, a tela leva ao app do paciente e não mostra nada. O PIN da área não vale para esse link.
- Quem é só paciente (não associada) e a empresa sem o pacote da associação veem "link inválido". O link da área segue igual.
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
