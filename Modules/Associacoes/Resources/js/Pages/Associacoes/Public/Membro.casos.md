---
id: modules-associacoes-pages-associacoes-public-membro-casos
casos: Associacoes · Área da associada no app · /associacoes/m/{token}
irmaos: Membro.charter.md (lei) · Membro.tsx (tela) · precedente Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.casos.md
tecnica: Caso de uso = narrativa da associada + critério de aceite verificável (Dado/Quando/Então)
por_que: a rota é pública na internet e a associada é pessoa com fibromialgia (dado sensível, LGPD art. 11). Sem PIN e trava é força bruta; sem token assinado é vazamento entre empresas.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "run 43899580137 (lane Verticais, 2026-11-16): UC-AMB-01..07 passaram, 7 de 7, depois do rounded-lg em Membro.tsx; o veredito por UC entra quando o manifesto da lane for regenerado."
related_us: [US-ASSOC-005, US-ASSOC-027, US-ASSOC-032, US-ASSOC-038]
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
| UC-AMB-22 | a associação gera o link do app do paciente; o app abre direto, com o cartão da associação | must | `AssociadaPeloAppContratoTest` |
| UC-AMB-23 | a área abre com o token do app: sem o PIN do app volta ao app | must | `AssociadaPeloAppContratoTest` |
| UC-AMB-24 | o link antigo segue abrindo até o novo ser gerado | must | `AssociadaPeloAppContratoTest` |
| UC-AMB-25 | Tier 0: token de outra empresa e quem não é associada não abrem a área | must | `AssociadaPeloAppContratoTest` |
| UC-AMB-07 | o link abre no site da Uniafibro e o PIN funciona lá; o site segue igual | must | `AssociacoesPortalMembroContratoTest` |
| UC-AMB-08 | a associada vê as 6 etapas da carteirinha, a atual e o recado | must | `PedidoDeCarteirinhaTest` |
| UC-AMB-09 | a associada autoriza pela área dela o que é opcional (ex.: mostrar a saúde à associação); a filiação não | must | `DossieDoPacienteTest` |
| UC-AMB-17 | vazios do portal | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-AMB-20 | "lembrar este aparelho" por 30 dias dispensa o PIN; só o hash no banco; sem marcar nada é gravado | must | `PortalLembrarAparelhoContratoTest` |
| UC-AMB-21 | aparelho lembrado cai com link revogado ou trocado, associada desligada, prazo vencido; cookie de outra associada ou empresa não abre | must | `PortalLembrarAparelhoContratoTest` |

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
- **Aceite:** Quem edita e alcança a associada recebe link (o do app do paciente, `/paciente/…`, desde a US-ASSOC-038) e PIN uma vez · Associada de outra empresa responde 404 · Sem `associacoes.editar` responde 403 e nada é emitido · Revogar preenche `revogado_em` e não apaga.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-07 · O link abre no site da Uniafibro · `must`
- **Persona:** associada que recebe o link pelo WhatsApp e abre no celular.
- **Âncora:** ADR 0451 D6 (emenda de 2026-11-14 — [W]: *"Eu quero no site uniafibro.com.br"*).
- **Aceite:** O link gerado começa por `https://uniafibro.com.br/paciente/` (desde a US-ASSOC-038; os antigos `/associacoes/m/` seguem abrindo) · Dado o link, Quando aberto em `uniafibro.com.br`, Então pede o PIN, e o PIN certo abre Meus dados · Outro caminho do site continua voltando ao início (a tela do ERP não abre no domínio da rede) · A página inicial do site segue respondendo.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`
- **Status: 🧪**

## UC-AMB-22 · Recebo um link só, o do app · `must`
- **Persona:** associada que também é paciente da rede; diretoria que gera o acesso.
- **Âncora:** ADR 0485 D4 (etapa 4) · US-ASSOC-038 · decisão [W] 2026-12-04.
- **Aceite:** Quando a diretoria gera o acesso, Então o link é `/paciente/{token}` (do NucleoPaciente) e nenhum link antigo é emitido · Antes do PIN, nada aparece · Com o PIN, na empresa que só tem o pacote da associação, o início abre sem o termo de teleatendimento e mostra o cartão "Minha associação", que leva a `/associacoes/m/{mesmo token}` (UC-NPA-09).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadaPeloAppContratoTest.php`
- **Status: 🧪**

## UC-AMB-23 · A minha área abre pelo app · `must`
- **Aceite:** Dado o token do app, Quando abro `/associacoes/m/{token}` sem ter digitado o PIN do app, Então volto para `/paciente/{token}` · Depois do PIN do app, Então vejo Meus dados · O PIN da área antiga não vale para o token do app.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadaPeloAppContratoTest.php`
- **Status: 🧪**

## UC-AMB-24 · O link antigo ainda funciona · `must`
- **Aceite:** Um link antigo da associação, ainda vivo, abre com o PIN dele · Quando a diretoria gera o link novo, Então o antigo deixa de abrir (um link vivo por pessoa).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadaPeloAppContratoTest.php`
- **Status: 🧪**

## UC-AMB-25 · Só eu abro a minha área `[T0]` · `must`
- **Aceite:** O link do app da empresa 99 (sem o pacote) não abre o app nem a área · Paciente da 98 que não é associada abre o app sem o cartão, e `/associacoes/m/{token}` é link inválido · Associada desligada deixa de abrir a área com o mesmo token.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadaPeloAppContratoTest.php`
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- _(o "Lembrar este aparelho" saiu do backlog em 2026-12-04: UC-AMB-20 e UC-AMB-21.)_

## Histórico

- 2026-11-13 · [CC] criado com a onda 6 da ADR 0451 (US-ASSOC-005).
- 2026-11-15 · [W+C] UC-AMB-07: a área abre também em `uniafibro.com.br` (emenda D6 da ADR 0451).
- 2026-12-01 · [CC] lote A2: o botão "Área" da tela de associadas gera e revoga o link (UC-ASSOCI-09 em `Associadas.casos.md`); US-ASSOC-005 fechada.
- 2026-12-04 · [CC] onda 1 de usabilidade: UC-AMB-20/21 — "lembrar este aparelho" (o backlog virou caso com teste). Textos da área: siglas por extenso na 1ª vez, "boleto" no lugar de "2ª via", "Reunião da associação" no lugar de "Assembleia ordinária". UCs 01..19 revalidados: nenhum muda.
- 2026-12-04 · [CC] US-ASSOC-038 (ADR 0485 D4, etapa 4): UC-AMB-22..25 — um link só, o do app do paciente; UC-AMB-06 e 07 passam a dizer `/paciente/`. Demais revalidados.
- 2026-12-02 · [CC] PR C2 (US-ASSOC-027): UC-AMB-10..16 — carteirinha digital com QR conferível, laudo da equipe, direitos, documentos, autorizações com efeito imediato e avisos por WhatsApp só com aceite. UCs 01..09 revalidados: nenhum muda.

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
