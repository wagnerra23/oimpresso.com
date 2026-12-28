---
id: modules-fisio-pages-fisio-pacientes-show-casos
casos: Fisio · Ficha do paciente · /fisio/pacientes/{id}
irmaos: Show.charter.md (lei) · Show.tsx (tela)
tecnica: Caso de uso = narrativa do fisioterapeuta + critério de aceite verificável (Dado/Quando/Então)
por_que: a ficha é o prontuário legal (Res. COFFITO 414/2012, guarda de 20 anos pela Lei 13.787/2018) e o editor do programa que o paciente executa sozinho em casa. Editar evolução assinada, apagar paciente ou prescrever contra uma contraindicação sem aviso são falhas legais e clínicas.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — o trio nasce com a suíte TDD da F1 (antes do código). O veredito entra quando a lane MySQL rodar FisioProntuarioTest, FisioProgramaEditorTest, FisioPacienteCrudTest, FisioMultiTenantTest e FisioWhatsappJobTest."
related_us: [US-FISIO-009, US-FISIO-061, US-FISIO-073, US-FISIO-080, US-FISIO-081, US-FISIO-082, US-FISIO-083, US-FISIO-085, US-FISIO-086, US-FISIO-087, US-FISIO-088, US-FISIO-089, US-FISIO-090]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-FSO-06; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Fisio · Ficha do paciente (`/fisio/pacientes/{id}`)

> **Âncora:** ADR 0437 §4 a §8 e handoff F1 (T-05, T-06, T-09). Padrão Cockpit + Apps Vinculados: abas Evolução, Programa, Avaliação, Pacote e cobrança e Documentos, cada uma com URL própria (US-FISIO-070; antes: Evolução, Programa, Prontuário, Questionários). Os UCs não derivam do `.tsx`.
>
> **Laudo biopsicossocial (US-FISIO-060, 2026-11-11):** o cartão "Laudo biopsicossocial" da ficha tem contrato próprio em [`laudo-biopsicossocial.casos.md`](../../../../../../../memory/requisitos/Fisio/_telas/laudo-biopsicossocial.casos.md) (UC-FBP-01..15; a ficha em si é o UC-FBP-15). Revalidado em 2026-11-11: o cartão só acrescenta uma prop deferida própria (`laudos_bps`) e o catálogo da matriz; os UCs desta ficha não mudam.
>
> **Documentos da clínica (US-FISIO-085..090, 2026-12-01):** o cartão "Documentos da clínica" da aba Documentos tem contrato próprio em [`documentos-da-clinica.casos.md`](../../../../../../../memory/requisitos/Fisio/_telas/documentos-da-clinica.casos.md) (UC-FDC-01..11). A ficha só acrescenta props (`documento_clinica_opcoes`, e as deferidas `documentos_clinica`, `modelos_documento`, `sessoes_realizadas`); os UCs desta ficha não mudam.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FPS-01 | ficha e escritas de outra clínica: 404, nada muda | must | `FisioMultiTenantTest` |
| UC-FPS-02 | editar queixa, objetivos, meta e marcadores | should | `FisioPacienteCrudTest` |
| UC-FPS-03 | registro carimbado; campos mínimos da Res. 414 | must | `FisioProntuarioTest` |
| UC-FPS-04 | registro assinado não aceita UPDATE/DELETE | must | `FisioProntuarioTest` |
| UC-FPS-05 | correção só por adendo com `amends_id` | must | `FisioProntuarioTest` |
| UC-FPS-06 | criar programa com instrução de parada | must | `FisioProgramaEditorTest` |
| UC-FPS-07 | excluir = bloquear; nada clínico é apagado | must | `FisioPacienteCrudTest`, `FisioModuloContratoTest` |
| UC-FPS-08 | adicionar item com dose padrão; editar dose | must | `FisioProgramaEditorTest` |
| UC-FPS-09 | reordenar e remover item | must | `FisioProgramaEditorTest` |
| UC-FPS-10 | alerta de contraindicação avisa e registra a confirmação | must | `FisioProgramaEditorTest` |
| UC-FPS-11 | enviar o programa pelo WhatsApp (fila, idempotente) | must | `FisioWhatsappJobTest` |
| UC-FPS-12 | sem envio sem módulo, sem consentimento, bloqueado | must | `FisioWhatsappJobTest` |
| UC-FPS-36 | sem canal ativo no módulo Whatsapp: envio manual pelo `wa.me` | must | `FisioWhatsappJobTest` |
| UC-FPS-42 | botão "Enviar ao paciente" na aba Programa chama o envio e mostra a resposta (fila, já enviado hoje, `wa.me`) | must | `tests/js/fisio-enviar-programa.test.tsx` |
| UC-FPS-13 | questionário grava com a pontuação calculada no servidor | must | `FisioQuestionarioTest`, `PontuacaoQuestionarioTest` |
| UC-FPS-14 | bloqueado por licença, desconhecido ou incompleto é recusado | must | `FisioQuestionarioTest`, `PontuacaoQuestionarioTest` |
| UC-FPS-15 | questionário exige `fisio.editar`; outra clínica 404; bloqueado não recebe | must | `FisioQuestionarioTest` |
| UC-FPS-16 | histórico de questionários na ficha, deferido, só do paciente e da clínica | should | `FisioQuestionarioTest` |
| UC-FPS-39 | questionário de fibromialgia só aparece e só grava se liberado em `fisio.instrumentos_liberados` | must | `FisioQuestionarioTest` |
| UC-FPS-40 | FIQR, PGIC e sentar e levantar pontuados no servidor, com a versão do instrumento gravada | must | `FisioQuestionarioTest`, `PontuacaoQuestionarioTest` |
| UC-FPS-41 | ACR 2016 só registrado: sem soma, sem limiar e sem conclusão no Fisio (ADR 0458 D7 · emenda 0460) | must | `FisioQuestionarioTest`, `PontuacaoQuestionarioTest`, `FisioSemVereditoAcrTest`, `tests/js/fisio-questionarios-fibro.test.tsx` |
| UC-FPS-43 | pedir ao paciente pelo link só questionário com texto da versão BR conferido; um pedido aberto por instrumento | must | `FisioQuestionarioPedidoTest` |
| UC-FPS-44 | cancelar pedido ainda sem resposta (guardado com `cancelled_at`) | must | `FisioQuestionarioPedidoTest` |
| UC-FPS-45 | resumo do último resultado de cada questionário e de quem preencheu (paciente pelo link ou clínica) | should | `FisioQuestionarioPedidoTest` |
| UC-FPS-17 | paciente bloqueado: prontuário só aceita adendo | must | `FisioProntuarioTest` |
| UC-FPS-18 | paciente bloqueado: perfil clínico não aceita edição | must | `FisioPacienteCrudTest` |
| UC-FPS-30 | quem cadastra é o responsável; a ficha mostra o responsável | should | `FisioPacienteResponsavelTest` |
| UC-FPS-31 | transferir o paciente fica registrado (quem, de quem, para quem, quando) | must | `FisioPacienteResponsavelTest` |
| UC-FPS-32 | transferir exige `fisio.editar`; destino só da mesma empresa com acesso ao Fisio | must | `FisioPacienteResponsavelTest` |
| UC-FPS-19 | exportar o prontuário em PDF: todos os registros assinados, carimbados, em ordem cronológica | should | `FisioProntuarioPdfTest` |
| UC-FPS-20 | exportar exige `fisio.access` da mesma clínica; outra clínica 404; cada exportação fica no log de auditoria | must | `FisioProntuarioPdfTest` |
| UC-FAV-01 | avaliação em seções compõe os 6 campos da Res. 414; principal vazio é recusado | must | `tests/js/fisio-avaliacao-corpo.test.ts` |
| UC-FAV-02 | sinal de alerta marcado avisa e fica no exame, sem bloquear | should | `tests/js/fisio-avaliacao-corpo.test.ts` |
| UC-FLD-01 | laudo de evolução: síntese do que está assinado (diagnóstico, conduta, medidas, plano) | should | `FisioLaudoEvolucaoTest` |
| UC-FLD-02 | o laudo baixa em PDF e cada emissão fica no log de auditoria sem PII | must | `FisioLaudoEvolucaoTest` |
| UC-FLD-03 | laudo de outra clínica 404; sem `fisio.access` 403 | must | `FisioLaudoEvolucaoTest` |
| UC-FLD-04 | destinatário do laudo (médico ou convênio) sai no PDF e não vai ao log; texto longo recusado | should | `FisioLaudoEvolucaoTest` |
| UC-FLD-05 | laudo traz o acompanhamento em casa (dor do check-in e adesão, 30 dias, com período); sem dado, aviso | should | `FisioLaudoEvolucaoTest` |
| UC-FPS-21 | aba Evolução: dor e dias com exercício em 30 dias, só na visão do profissional | should | `FisioEvolucaoTest` |
| UC-FPS-33 | gerar link do portal: link e PIN uma vez, só hash no banco, link anterior morre | must | `FisioPortalLinkTest` |
| UC-FPS-34 | revogar o link do portal derruba o acesso e fica registrado | must | `FisioPortalLinkTest` |
| UC-FPS-35 | gerar/revogar exige `fisio.editar`; outra clínica 404; bloqueado não recebe link | must | `FisioPortalLinkTest` |
| UC-FSO-01 | dados sociais opcionais gravam; nascimento, município, UF e bairro vão para o contato | should | `FisioDadosSociaisTest` |
| UC-FSO-02 | cartão SUS com dígito errado e opção fora da lista são recusados | must | `FisioDadosSociaisTest` |
| UC-FSO-03 | gravar exige `fisio.editar`; outra clínica 404; bloqueado não muda | must | `FisioDadosSociaisTest` |
| UC-FSO-04 | dados sociais não vão ao portal nem à exportação da pesquisa | must | `FisioDadosSociaisTest` |
| UC-FSO-05 | listas junto, valores por prop deferida; log só com os nomes dos campos | should | `FisioDadosSociaisTest` |
| UC-FPS-46 | coluna do paciente (Evolução e Programa): último escore por questionário com o máximo, dor em casa, pacote, diário e histórico, do servidor; outra clínica 404 | should | `FisioFichaPremiumTest` |
| UC-FPS-47 | grade "Sessões em casa": o servidor diz o último dia da janela e quantos exercícios o programa tem (completo × parcial) | should | `FisioFichaPremiumTest`, `tests/js/fisio-evolucao-sessoes.test.tsx` |
| UC-FPS-48 | abas Evolução e Programa no padrão do protótipo sem perder contratos: "Enviar ao paciente" no cabeçalho, aviso de contraindicação intacto, nenhum escore lido como "melhorou" | must | `FisioFichaPremiumTest` |
| UC-FPS-49 | kit de fibromialgia: TSK atrás da licença, TC6 e TUG medidos pelo profissional, escore do servidor | must | `KitFibromialgiaTest`, `FisioKitFibromialgiaTest` |
| UC-FPS-50 | gráfico T0, T4 e T12 por instrumento na aba Avaliação; marco sem resposta fica vazio | should | `KitFibromialgiaTest`, `FisioKitFibromialgiaTest` |
| UC-FPS-51 | avaliação com prognóstico cinesiológico e qualificadores CIF do Brief ICF Core Set de dor generalizada | must | `CifDorGeneralizadaTest`, `FisioProntuarioCifTest`, `tests/js/fisio-avaliacao-corpo.test.ts` |
| UC-FPS-52 | seção do fisio no laudo conjunto lida pelo Model do dono (`Record::secaoDoLaudo`), só da empresa da sessão | must | `FisioProntuarioCifTest` |
| UC-FPS-53 | sugestão de progressão pela regra de dor, calculada no servidor | must | `RegraProgressaoTest`, `FisioProgressaoDorTest` |
| UC-FPS-54 | o fisio aprova ou recusa; a decisão fica registrada e não muda | must | `FisioProgressaoDorTest` |
| UC-FPS-55 | nenhuma referência à resolução de telessaúde revogada no módulo; telessaúde cita a 619/2025 | must | `Resolucao619Test` |
| UC-FPS-57 | a avaliação assinada mostra cada parte na sua linha | should | `fisio-relogio-da-clinica.test.tsx` |
| UC-FPS-56 | a ficha e a avaliação se completam; a tela mostra o CREFITO que assina | should | `FisioProntuarioTest` · `fisio-relogio-da-clinica.test.tsx` |

---

## UC-FPS-01 · Ficha de outra clínica não abre `[T0]` · `must`
- **Persona:** invariante multi-tenant (ADR 0093).
- **Aceite:** Dado um paciente da empresa 98 · Quando um usuário da 99 abre, edita, bloqueia, registra evolução, mexe no programa ou envia pelo WhatsApp · Então tudo responde 404 e o registro da 98 fica intacto. Criar paciente com contact da 99 a partir da 98 é recusado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioMultiTenantTest.php`
- **Status: 🧪**

## UC-FPS-02 · Atualizar o perfil clínico · `should`
- **Aceite:** Quando o fisioterapeuta edita queixa, objetivos, sessões por semana e marcadores · Então os valores gravam com a mesma validação da criação.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacienteCrudTest.php`
- **Status: 🧪**

## UC-FPS-03 · Registro carimbado, com o mínimo da Res. 414 · `must`
- **Persona:** fisioterapeuta registrando avaliação ou evolução.
- **Aceite:** Quando assina um registro · Então ele grava `signed_by` (usuário logado), `signed_crefito` e `signed_at` (relógio do servidor) — nada disso vem do corpo. Sem CREFITO não assina. Avaliação sem queixa principal, história, exame físico, diagnóstico cinesiológico, objetivos ou plano de tratamento é recusada. `telemonitoramento` não é criável pela tela (só o portal gera).
- **Regressão que defende:** prontuário sem identificação do profissional; data retroativa forjada.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProntuarioTest.php`
- **Status: 🧪**

## UC-FAV-01 · Avaliação em seções `[must]`
- **Persona:** fisioterapeuta na primeira consulta.
- **Âncora:** protótipo `prototipo-ui/cowork/Wagner/prototipos/fisio/Avaliacao.dc.html` (ADR 0438) e UC-FPS-03 (campos mínimos da Res. COFFITO 414/2012).
- **Aceite:** Quando escolhe "Avaliação" na ficha · Então preenche em 4 seções (queixa e história; hábitos e antecedentes; exame físico-funcional com uma linha por teste; diagnóstico, prognóstico e plano) e a avaliação é gravada nos mesmos 6 campos de UC-FPS-03 — os complementos viram linhas dentro do campo, sem chave nova. Se o texto principal de um campo (história, plano, ao menos um teste no exame) estiver vazio, o campo vai vazio e o servidor recusa, mesmo com complementos. Assinada, não muda (UC-FPS-04).
- **Regressão que defende:** avaliação assinada sem o mínimo legal porque um complemento "encheu" o campo; chave nova no `body` que o PDF e o laudo não leem.
- **Teste:** `tests/js/fisio-avaliacao-corpo.test.ts` (composição) · gravação e 422 pelo `FisioProntuarioTest` (UC-FPS-03)
- **Status: 🧪**

## UC-FAV-02 · Triagem de sinais de alerta · `should`
- **Aceite:** Os 7 sinais da lista do protótipo aparecem como caixas de marcar. Marcado, a tela avisa e o exame registra "SIM para …"; nada é bloqueado e o software não sugere conduta (ADR 0437 §5). Sem marca, o exame registra "nenhum sinal marcado".
- **Teste:** `tests/js/fisio-avaliacao-corpo.test.ts`
- **Status: 🧪**

## UC-FPS-04 · Assinado não se edita `[must]`
- **Persona:** invariante legal.
- **Aceite:** Dado um registro assinado · Quando qualquer caminho tenta UPDATE ou DELETE (SQL direto, Eloquent, rota HTTP) · Então falha; a rota de edição não existe (405). A tabela mutável do paciente continua aceitando update (controle).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProntuarioTest.php`
- **Status: 🧪**

## UC-FPS-05 · Corrigir é acrescentar · `must`
- **Aceite:** Quando o fisioterapeuta corrige um registro · Então nasce um `adendo` com `amends_id` para o original, carimbado com a própria hora; o original fica igual e a linha do tempo mostra os dois. Adendo sem `amends_id`, ou apontando registro de outro paciente ou de outra clínica, é recusado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProntuarioTest.php`
- **Status: 🧪**

## UC-FPS-06 · Montar o programa · `must`
- **Aceite:** Quando o fisioterapeuta cria um programa · Então ele nasce ativo, `origin=manual`, `created_by` da sessão, limiar de dor padrão 7, e exige a instrução de parada escrita pelo profissional (é o único texto que o paciente vê em dia de dor alta). Novo programa ativo encerra o anterior.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProgramaEditorTest.php`
- **Status: 🧪**

## UC-FPS-07 · Excluir paciente é bloquear `[must]`
- **Persona:** invariante legal (Lei 13.787/2018, guarda de 20 anos).
- **Aceite:** Quando o fisioterapeuta "exclui" um paciente · Então só `blocked_at` é preenchido; paciente, prontuário, programas e check-ins ficam. Ele sai da lista de ativos, a ficha segue legível, o portal fecha. Excluir de novo não muda nada. Nenhum código do módulo usa `forceDelete` ou `truncate`.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacienteCrudTest.php` · `Modules/Fisio/Tests/Feature/FisioModuloContratoTest.php`
- **Status: 🧪**

## UC-FPS-08 · Adicionar exercício e ajustar a dose · `must`
- **Aceite:** Adicionar herda séries, repetições, sustentação e vezes por dia do exercício e vai para o fim · editar dose valida limites e não mexe em outro item · exercício próprio de outra clínica não entra.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProgramaEditorTest.php`
- **Status: 🧪**

## UC-FPS-09 · Reordenar e remover · `must`
- **Aceite:** Reordenar grava exatamente a ordem pedida; lista com item de outro programa ou incompleta é recusada e nada muda · remover recompacta as posições e não apaga check-in antigo que citou o item.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProgramaEditorTest.php`
- **Status: 🧪**

## UC-FPS-10 · Aviso de contraindicação · `must`
- **Persona:** fisioterapeuta prescrevendo para paciente com prótese de quadril.
- **Aceite:** Dado um paciente com marcador de condição · Quando adiciona exercício cujo `contraindication_flags` cruza com o marcador · Então recebe aviso (409 `contraindicacao` com as flags) e nada é gravado; confirmando, o item grava com quem e quando confirmou e quais flags. Sem cruzamento, entra direto sem confirmação. Aviso, não bloqueio — a conduta é do profissional. A tela pede a justificativa escrita (`contraindication_justification`), e a confirmação vira um registro novo no prontuário (append-only); o paciente não vê o aviso.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProgramaEditorTest.php`
- **Status: 🧪**

## UC-FPS-11 · Enviar pelo WhatsApp · `must`
- **Aceite:** "Enviar" enfileira o job (202) com business e programa, sem enviar no request · o job manda link e PIN em duas mensagens pelo número de saída padrão do módulo `Whatsapp` (reuso, ADR 0437 §13.1), o PIN depois do link e nunca junto, e o link abre o portal · rodar duas vezes no mesmo dia não manda duas vezes nem emite link novo (emitir revoga o anterior).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioWhatsappJobTest.php`
- **Status: 🧪**

## UC-FPS-12 · Quando não enviar · `must`
- **Aceite:** Nenhuma mensagem para business sem o módulo, programa de outra clínica, paciente sem consentimento de WhatsApp (revogado, nunca dado ou de versão antiga), paciente bloqueado, sem telefone ou com opt-out de WhatsApp no contato.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioWhatsappJobTest.php`
- **Status: 🧪**

## UC-FPS-36 · Sem canal, o profissional envia do próprio WhatsApp · `must`
- **Persona:** fisioterapeuta de clínica que não conectou número no módulo Whatsapp (ou cujo canal caiu).
- **Aceite:** Dado que a empresa não tem número de saída ativo no módulo `Whatsapp` · Quando o profissional clica em "Enviar pelo WhatsApp" · Então nada é enfileirado e a resposta traz dois links `wa.me` para o celular do paciente — o do portal e, separado, o do código de acesso — para ele enviar do aparelho dele (ADR 0437 §13.1 (f)). As mesmas guardas do envio automático valem: sem consentimento de WhatsApp, 422 e nenhum link emitido; programa de outra clínica, 404.
- **Regressão que defende:** mensagem automática saindo sem canal; link do portal emitido (revogando o anterior) para quem não consentiu.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioWhatsappJobTest.php`
- **Status: 🧪**

## UC-FPS-42 · Botão "Enviar ao paciente" na aba Programa · `must`
- **Persona:** fisioterapeuta que acabou de montar o programa e quer que o paciente receba no celular.
- **Fonte:** protótipo `prototipo-ui/cowork/Wagner/prototipos/fisio/Prescricao.dc.html` (cabeçalho da aba Programa, "Enviar ao paciente"); contrato da rota em UC-FPS-11, UC-FPS-12 e UC-FPS-36.
- **Aceite:** Dado um programa ativo e quem tem `fisio.editar` · Quando clica em "Enviar ao paciente" · Então a tela chama `POST /fisio/programas/{id}/enviar` e mostra a resposta: 202 "enviado para a fila"; 409 "já foi enviado hoje" (não diz que enviou); 200 manual, os dois links `wa.me`, o do link antes do do código, que o profissional abre do próprio aparelho; 422, o motivo e nenhum link. Sem `fisio.editar` o botão não aparece (a rota responde 403, UC-FPS-11).
- **Regressão que defende:** rota de envio sem botão em tela nenhuma (auditoria 2026-11-05, d6); 2º clique do dia lido como sucesso.
- **Teste:** `tests/js/fisio-enviar-programa.test.tsx` (tela) · `Modules/Fisio/Tests/Feature/FisioWhatsappJobTest.php` (rota)
- **Status: 🧪**

## UC-FPS-13 · Questionário pontuado pelo servidor · `must`
- **Persona:** fisioterapeuta aplicando EVA, Roland-Morris, PSFS, LEFS ou SPADI (ADR 0437 §8).
- **Aceite:** Quando registra as respostas de um questionário de uso livre · Então a resposta grava com `business_id` da sessão, a data/hora do servidor e a pontuação calculada pela regra publicada do instrumento (RMDQ = nº de "sim"; PSFS = média das atividades; LEFS = soma; SPADI = dor ÷50, incapacidade ÷80, total ÷130). `score` vindo do corpo é ignorado. O sistema mostra o número, não uma interpretação (SaMD, ADR 0437 §5).
- **Fonte:** estrutura de cada instrumento conforme as referências no catálogo (`CatalogoQuestionarios`). Enunciados da versão brasileira validada **pendentes** de conferência pela responsável técnica — a tela pede a transcrição pelo número do item.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php` · `Modules/Fisio/Tests/Unit/PontuacaoQuestionarioTest.php`
- **Status: 🧪**

## UC-FPS-14 · Só os de uso livre, e completos · `must`
- **Aceite:** ODI, NDI, KOOS, QuickDASH/DASH e WOMAC (bloqueados por licença) e códigos desconhecidos respondem 422 em `instrumento`. Item faltando, a mais ou fora da faixa responde 422 no campo do item. Nada grava. Sem rateio de item faltante enquanto a regra de cada manual não for conferida.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php` · `Modules/Fisio/Tests/Unit/PontuacaoQuestionarioTest.php`
- **Status: 🧪**

## UC-FPS-15 · Quem pode registrar `[T0]` · `must`
- **Aceite:** Sem `fisio.editar` responde 403. Paciente de outra clínica responde 404 e nada grava lá. Paciente bloqueado não recebe questionário novo (422).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php`
- **Status: 🧪**

## UC-FPS-16 · Histórico na ficha · `should`
- **Aceite:** A ficha recebe o catálogo (com referências, sem os bloqueados) e o histórico como prop deferida, mais recente primeiro, só do paciente aberto e da clínica da sessão.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php`
- **Status: 🧪**

## UC-FPS-39 · Fibromialgia só com a licença · `must`
- **Âncora:** ADR 0437 §8 (sem licença confirmada, não entra) · etapa 07 §4.1 e P-03.
- **Aceite:** Dado `acr2016`, `fiqr`, `pgic` ou `sentar_levantar_30s` fora de `fisio.instrumentos_liberados` · Quando a ficha abre ou alguém envia resposta · Então o catálogo não traz o instrumento e o envio responde 422 em `instrumento`; nada grava. Liberado um só, só ele aparece e grava. Produção nasce com a lista vazia; local, staging e testes, com os quatro.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php`
- **Status: 🧪**

## UC-FPS-40 · Pontuação dos instrumentos de fibromialgia, com a versão · `must`
- **Âncora:** FIQR (Bennett et al. 2009; FIQR-Br, Lupi et al. 2017): função = soma 1–9 ÷ 3, impacto = soma 10–11, sintomas = soma 12–21 ÷ 2, total = soma (0 a 100). PGIC: categoria 1 a 7. Sentar e levantar em 30 s (Jones, Rikli & Beam 1999): nº de repetições, registrado pelo profissional.
- **Aceite:** O servidor calcula o escore e os domínios; item faltando, a mais ou fora da faixa responde 422 no campo. A versão do instrumento vem do catálogo (nunca do corpo) e fica em `instrument_version` e em `answers.versao_instrumento`, para o estudo não misturar versões.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php` · `Modules/Fisio/Tests/Unit/PontuacaoQuestionarioTest.php`
- **Status: 🧪**

## UC-FPS-41 · ACR 2016 só registrado, sem veredito · `must`
- **Âncora:** ADR 0458 D7 (verificar o critério a partir das respostas é SaMD classe II e mora só no `Modules/DiagnosticoFibro`) · [ADR 0460](../../../../../../../memory/decisions/0460-fisio-sem-veredito-acr2016-emenda-0437.md) (nova linha da ADR 0437 §5) · US-DFIB-014. Até 2026-11-29 este UC calculava WPI, SSS e os critérios como informação; o cálculo saiu do Fisio e foi para o núcleo do módulo (US-DFIB-007), onde os mesmos casos de fronteira seguem nos casos de referência.
- **Aceite:** O Fisio valida e grava as 26 respostas (faixa de cada item; item faltando, a mais ou fora da faixa responde 422 no campo) com a versão do instrumento, e nada mais: `score` nulo e `detalhe` vazio. A ficha não mostra "Critérios ACR 2016", WPI nem SSS, e o payload dos questionários não traz esses campos, nem para resposta gravada antes da mudança. Em produção o instrumento segue fora de `fisio.instrumentos_liberados` (UC-FPS-39).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioSemVereditoAcrTest.php` · `Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php` · `Modules/Fisio/Tests/Unit/PontuacaoQuestionarioTest.php` · `tests/js/fisio-questionarios-fibro.test.tsx` (a ficha mostra "respostas registradas, sem pontuação")
- **Status: 🧪**

## UC-FPS-43 · Pedir ao paciente que responda pelo link · `must`
- **Âncora:** protótipo `PacienteQuestionario.dc.html` · ADR 0437 §8 (texto literal da versão brasileira validada).
- **Aceite:** Na aba Avaliação, com `fisio.editar`, o fisioterapeuta escolhe um questionário e toca "Pedir pelo link". Só aparecem os que a clínica usa e cujo texto da versão BR ela colou e confirmou em Questionários (`CatalogoQuestionarios::prontoParaPaciente`); sem nenhum, a tela aponta para Questionários. Pedir de novo o mesmo instrumento devolve o pedido aberto (200), sem duplicar. Instrumento sem texto confirmado, que a clínica não usa, bloqueado ou desconhecido: 422 em `instrumento`. Sem `fisio.editar`: 403; paciente de outra empresa: 404.
- **Regressão que defende:** enunciado não conferido chegando ao paciente; pedido em paciente de outra clínica.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php`
- **Status: 🧪**

## UC-FPS-44 · Cancelar o pedido · `must`
- **Aceite:** Pedido ainda sem resposta pode ser cancelado na ficha; some da ficha e do portal e fica guardado com `cancelled_at` (não é apagado). Cancelar de novo ou pedido de outra empresa: 404.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php`
- **Status: 🧪**

## UC-FPS-45 · Resumo dos questionários na avaliação · `should`
- **Âncora:** protótipo `Avaliacao.dc.html` (bloco "Questionários iniciais").
- **Aceite:** O topo da seção mostra o último resultado de cada questionário pontuado (número / máximo), a data e quem preencheu ("Pelo paciente, no link" ou "Na clínica"); o histórico marca as respostas que vieram do portal. Nenhuma leitura do número ("melhorou", faixa de gravidade) — ADR 0437 §5.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php` (o payload traz `origem`, do mais novo para o mais velho)
- **Status: 🧪**

## UC-FPS-46 · Coluna do paciente nas abas Evolução e Programa · `should`
- **Âncora:** protótipos `Evolucao.dc.html` (coluna "Diário · Financeiro · Histórico") e `Prescricao.dc.html` (coluna "Paciente · Avaliação · Financeiro · Histórico"); ADR 0437 §4 e §5.
- **Aceite:** Dado um paciente com questionários, check-ins, pacote e registros assinados · Quando a ficha carrega a aba Evolução ou Programa (prop deferida `coluna`) · Então vêm o último escore de cada questionário pontuado (sigla, número, máximo do catálogo, diferença para a resposta anterior do mesmo instrumento — sem leitura de "melhorou"; ACR 2016 fora), a primeira e a última dor do check-in em 30 dias, o pacote ativo (título, usadas/total, situação — sem valor), os últimos recados do check-in e o histórico (registros assinados, programas, pacotes, questionários) do mais novo ao mais velho. Ficha de outra clínica responde 404.
- **Regressão que defende:** coluna calculando na tela; escore lido como juízo clínico; dado de outra clínica na coluna.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFichaPremiumTest.php`
- **Status: 🧪**

## UC-FPS-47 · Sessões em casa, completo e parcial · `should`
- **Âncora:** protótipo `Evolucao.dc.html` (bloco "Sessões em casa"); UC-FPS-21 (a mesma janela de 30 dias).
- **Aceite:** Dado um programa ativo e check-ins · Quando a aba Evolução carrega · Então `evolucao` traz o último dia da janela no fuso da clínica (`ate`) e quantos exercícios o programa ativo tem (`itens_programa`, nulo sem programa); a tela desenha os 30 dias — completo quando o paciente fez todos, parcial quando fez parte, vazio sem registro — e marca o dia com sinal de alerta.
- **Regressão que defende:** dia sem check-in sumindo da grade; "completo" sem saber o tamanho do programa; janela pelo relógio do navegador.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFichaPremiumTest.php`
- **Status: 🧪**

## UC-FPS-48 · Forma do protótipo sem perder contrato · `must`
- **Âncora:** US-FISIO-070 (abas e contratos da ficha) e UC-FPS-10 (aviso de contraindicação); protótipo `Prescricao.dc.html` ("Enviar ao paciente" como ação primária do cabeçalho).
- **Aceite:** A ficha mantém `fisio-ficha-aba-{aba}`, `fisio-prontuario` e o header do Fisio; o editor mantém o aviso de contraindicação com justificativa (`confirmar_contraindicacao`), item, adicionar, protocolos, novo programa e a folha A4; "Enviar ao paciente" vive no cabeçalho da aba Programa; a aba Evolução não escreve juízo sobre escore.
- **Regressão que defende:** redesenho apagando o aviso de contraindicação ou um contrato que outra tela/teste usa.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFichaPremiumTest.php`
- **Status: 🧪**

## UC-FPS-49 · Kit de fibromialgia com escore do servidor · `must`
- **Âncora:** US-FISIO-080 · ADR 0461 · ADR 0437 §5 e §8.
- **Aceite:** Dado o paciente na aba Avaliação · Quando o fisioterapeuta registra TSK, TC6 ou TUG · Então o servidor calcula o escore (TSK-17 com os itens 4, 8, 12 e 16 invertidos, 17 a 68; TC6 em metros inteiros; TUG em segundos com uma casa) e ignora `score` do corpo. A TSK só aceita resposta se estiver em `fisio.instrumentos_liberados` (licença a conferir); sem isso, 422 e nada grava. TC6 e TUG não têm texto de questionário. O FIQR do kit é o único FIQR.
- **Regressão que defende:** instrumento sem licença liberado em produção; escore vindo do navegador; FIQR duplicado.
- **Teste:** `Modules/Fisio/Tests/Unit/KitFibromialgiaTest.php` · `Modules/Fisio/Tests/Feature/FisioKitFibromialgiaTest.php`
- **Status: 🧪**

## UC-FPS-50 · Gráfico T0, T4 e T12 · `should`
- **Âncora:** US-FISIO-080.
- **Aceite:** A aba Avaliação recebe `kit_fibromialgia` (prop deferida) com FIQR, TSK, PSFS, END, TC6, sentar e levantar e TUG; para cada um, T0 = primeira resposta, T4 = mais perto de 28 dias (21 a 35), T12 = mais perto de 84 dias (70 a 98). Sem resposta na janela, o marco é vazio. A tela desenha só número; nada de "melhorou".
- **Teste:** `Modules/Fisio/Tests/Unit/KitFibromialgiaTest.php` · `Modules/Fisio/Tests/Feature/FisioKitFibromialgiaTest.php`
- **Status: 🧪**

## UC-FPS-51 · Avaliação com prognóstico e CIF · `must`
- **Âncora:** US-FISIO-081 · Res. COFFITO 414/2012 · Brief ICF Core Set de dor generalizada (Cieza et al. 2004).
- **Aceite:** Dada a avaliação em seções · Quando o fisioterapeuta marca qualificadores CIF e escreve o prognóstico · Então o registro assinado guarda `prognostico_cinesiologico`, `cif` (lista de `{codigo, qualificador}`) e `cif_versao`. Categoria fora do core set, repetida ou qualificador inválido (facilitador só em fator ambiental) = 422 e nada grava. O PDF e a linha do tempo mostram o CIF legível.
- **Teste:** `Modules/Fisio/Tests/Unit/CifDorGeneralizadaTest.php` · `Modules/Fisio/Tests/Feature/FisioProntuarioCifTest.php` · `tests/js/fisio-avaliacao-corpo.test.ts`
- **Status: 🧪**

## UC-FPS-52 · Seção do fisio no laudo conjunto `[T0]` · `must`
- **Âncora:** US-FISIO-081 · ADR 0461 (acesso entre módulos só pelo Model do dono).
- **Aceite:** `Record::secaoDoLaudo($paciente)` devolve diagnóstico, prognóstico, CIF, CREFITO e data da ÚLTIMA avaliação assinada; paciente de outra empresa devolve null (escopo da sessão).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProntuarioCifTest.php`
- **Status: 🧪**

## UC-FPS-53 · Progressão sugerida pela regra de dor · `must`
- **Âncora:** US-FISIO-082 · ADR 0461 ("start low, go slow").
- **Aceite:** Dado o check-in de hoje ou de ontem · Quando a dor está 2 pontos ou mais acima da média dos 7 dias anteriores · Então a aba Programa mostra "Reduzir a carga". Quando a dor ficou estável (amplitude ≤ 1, 3+ check-ins em cada uma das 2 semanas) · Então mostra "Aumentar a duração (~10%)". Sem check-in recente, nada. Depois de um aumento aprovado, a estabilidade conta de novo.
- **Teste:** `Modules/Fisio/Tests/Unit/RegraProgressaoTest.php` · `Modules/Fisio/Tests/Feature/FisioProgressaoDorTest.php`
- **Status: 🧪**

## UC-FPS-54 · O fisio aprova ou recusa, e fica registrado `[T0]` · `must`
- **Âncora:** US-FISIO-082 · ADR 0437 §5 (o software sugere, o profissional decide).
- **Aceite:** "Aprovar" ou "Recusar" grava em `fisio_progression_decisions` a regra, a evidência recalculada no servidor, o programa ativo, quem e quando; `business_id`, `decided_by` e evidência do corpo são ignorados. Regra diferente da sugestão de agora = 422. Sem `fisio.editar` = 403; outra empresa = 404. A mesma evidência não volta a sugerir. Decisão não se altera nem se apaga (model e trigger).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProgressaoDorTest.php`
- **Status: 🧪**

## UC-FPS-56 · A ficha e a avaliação se completam · `should`
- **Aceite:** Quando a pessoa abre a avaliação · Então a queixa e os objetivos da ficha já vêm escritos, e a tela mostra o CREFITO do cadastro dela (é ele que assina, UC-FPS-03); sem CREFITO, leva a cadastrar. Quando a avaliação é assinada e a ficha está sem queixa ou sem objetivos · Então eles entram na ficha. O que já está escrito na ficha não muda, e a evolução não mexe nela. "Editar" abre com o que está na ficha naquele momento e grava só o que a pessoa mudou.
- **Regressão que defende:** escrever a mesma queixa duas vezes; campo de CREFITO que se digitava e o sistema ignorava; objetivo assinado que não aparecia em "Objetivos".
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProntuarioTest.php` · `tests/js/fisio-relogio-da-clinica.test.tsx`
- **Status: 🧪**

## UC-FPS-57 · A avaliação assinada mostra cada parte na sua linha · `should`
- **Aceite:** Dado uma avaliação assinada com história, dor, exame e triagem · Quando a pessoa lê o prontuário · Então cada parte aparece na sua linha, como foi escrita.
- **Regressão que defende:** textos colados numa linha só ("Piora à noite. Dor agora (0–10): 6 Pior dor…").
- **Teste:** `tests/js/fisio-relogio-da-clinica.test.tsx`
- **Status: 🧪**

## UC-FPS-55 · Telessaúde só pela Res. COFFITO 619/2025 · `must`
- **Âncora:** US-FISIO-083 · Res. COFFITO 619/2025 (revogou a resolução de telessaúde anterior, de 2020).
- **Aceite:** Nenhum arquivo do `Modules/Fisio` cita a resolução revogada (a guarda procura o número dela); o prontuário cita a 619/2025.
- **Teste:** `Modules/Fisio/Tests/Unit/Resolucao619Test.php`
- **Status: 🧪**

## UC-FPS-17 · Bloqueado: o prontuário só recebe correção · `must`
- **Persona:** invariante legal (Lei 13.787/2018 — "excluir" é bloquear; ADR 0437 §4 — registro corrigido por adendo, nunca sobrescrito).
- **Aceite:** Dado um paciente bloqueado · Quando o fisioterapeuta tenta assinar avaliação ou evolução nova · Então responde 422 em `kind` e nada grava. Adendo apontando registro do próprio paciente continua aceito (corrigir o que está guardado segue possível).
- **Regressão que defende:** atendimento novo registrado em ficha que a clínica "excluiu".
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProntuarioTest.php`
- **Status: 🧪**

## UC-FPS-18 · Bloqueado: o perfil clínico fica só leitura · `must`
- **Persona:** invariante legal (Lei 13.787/2018; mesma regra que já vale para questionário em UC-FPS-15).
- **Aceite:** Dado um paciente bloqueado · Quando o fisioterapeuta envia edição de queixa, meta ou marcadores · Então responde com erro em `main_complaint` e os valores guardados não mudam.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacienteCrudTest.php`
- **Status: 🧪**

## UC-FPS-30 · Responsável desde o cadastro · `should`
- **Persona:** fisioterapeuta que cadastra o paciente.
- **Aceite:** Quando um paciente é cadastrado · Então o responsável é o usuário logado; `responsible_user_id` vindo do corpo é ignorado. A ficha mostra o nome do responsável. Pacientes cadastrados antes da coluna existir ficam "sem responsável" até alguém transferir — o banco não guardava quem cadastrou, então nada é inventado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacienteResponsavelTest.php`
- **Status: 🧪**

## UC-FPS-31 · Transferir o paciente, com registro · `must`
- **Persona:** fisioterapeuta que passa o paciente a um colega da clínica.
- **Aceite:** Quando transfere para outro profissional da empresa · Então o responsável muda e nasce uma linha no `activity_log` com quem fez, de quem, para quem e a hora do servidor, no `business_id` do paciente. Transferir de novo acrescenta outra linha; a anterior não muda. A ficha mostra o histórico, mais recente primeiro.
- **Regressão que defende:** troca de responsável sem rastro.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacienteResponsavelTest.php`
- **Status: 🧪**

## UC-FPS-32 · Quem transfere e para quem `[T0]` · `must`
- **Persona:** invariante multi-tenant (ADR 0093) e de permissão.
- **Aceite:** Sem `fisio.editar` responde 403 · destino de outra empresa, sem acesso ao Fisio, inativo ou inexistente responde 422 em `para_user_id` · paciente de outra empresa responde 404 · paciente bloqueado responde 422. Em todos, o responsável e o histórico ficam como estavam.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacienteResponsavelTest.php`
- **Status: 🧪**

## UC-FPS-19 · Exportar o prontuário em PDF · `should`
- **Persona:** fisioterapeuta que precisa entregar o prontuário (paciente, outro profissional, perícia).
- **Aceite:** Quando clica "Exportar prontuário (PDF)" na ficha · Então recebe um PDF com a identificação do paciente (nome e telefone do contato), o perfil clínico e **todos** os registros assinados do paciente — avaliação, evolução, telemonitoramento e adendo (este apontando o registro que corrige) — do mais antigo para o mais novo, cada um com nome de quem assinou, CREFITO, data e hora. Cabeçalho com o nome, o documento, o endereço e o contato da própria clínica (do cadastro da empresa e da primeira unidade ativa — nunca de outra empresa); rodapé com a empresa, a data de emissão e "Página X de Y". Registro sem assinatura não entra. Paciente bloqueado também exporta (a guarda continua).
- **Regressão que defende:** prontuário entregue incompleto ou sem o carimbo de cada registro.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProntuarioPdfTest.php`
- **Status: 🧪**

## UC-FPS-20 · Quem exporta e o rastro da exportação `[T0]` · `must`
- **Persona:** invariante LGPD (art. 11 — dado de saúde) e multi-tenant (ADR 0093).
- **Aceite:** Sem `fisio.access` responde 403. Paciente de outra clínica responde 404 e nada é registrado. Cada exportação grava uma linha no `activity_log` (`log_name=fisio`, evento `prontuario_exportado`) com o paciente como sujeito, o usuário como autor, a clínica da sessão e a quantidade de registros — sem nome, telefone nem conteúdo clínico nas propriedades.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioProntuarioPdfTest.php`
- **Status: 🧪**

## UC-FLD-01 · Laudo de evolução para quem encaminhou · `should`
- **Persona:** fisioterapeuta que precisa mandar ao médico ou ao convênio como o paciente evoluiu.
- **Âncora:** protótipo `prototipo-ui/cowork/Wagner/prototipos/fisio/Laudo.dc.html` (ADR 0438) e Res. COFFITO 414/2012 (o laudo sai do prontuário).
- **Aceite:** Quando clica "Laudo de evolução (PDF)" na ficha · Então recebe uma página com empresa, data de emissão, paciente, período (do primeiro registro assinado até hoje), contagem de avaliações, evoluções e telemonitoramentos, o diagnóstico e o plano da última avaliação assinada, a conduta da última evolução assinada, a primeira e a mais recente pontuação de cada questionário, os exercícios do programa ativo e uma linha de assinatura com o nome de quem emitiu e o CREFITO que ele usou nos registros. Registro sem assinatura não entra. O sistema não interpreta medida nem escreve prognóstico.
- **Regressão que defende:** laudo com texto que ninguém assinou; o software escrevendo leitura clínica.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoEvolucaoTest.php`
- **Status: 🧪**

## UC-FLD-02 · O rastro do laudo `[T0]` · `must`
- **Aceite:** A rota devolve `application/pdf` para download e cada emissão grava uma linha `laudo_exportado` no `activity_log`, com o autor e a clínica, sem nome do paciente nem conteúdo clínico nas propriedades.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoEvolucaoTest.php`
- **Status: 🧪**

## UC-FLD-03 · Quem emite o laudo `[T0]` · `must`
- **Aceite:** A 99 pedindo o laudo de paciente da 98 → 404; usuário sem `fisio.access` → 403; nos dois casos nada é registrado. A 99 tira o laudo do próprio paciente.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoEvolucaoTest.php`
- **Status: 🧪**

## UC-FLD-04 · Para quem vai o laudo · `should`
- **Persona:** fisioterapeuta mandando o laudo ao ortopedista ou ao convênio.
- **Âncora:** protótipo `Laudo.dc.html` (campo "Destinatário: [MÉDICO OU CONVÊNIO]") e aviso do rodapé ("compartilhar só com o destinatário indicado").
- **Aceite:** Dado o cartão "Laudo de evolução" na aba Documentos · Quando digito o destinatário e baixo o PDF · Então o nome sai na linha "Destinatário" do laudo (sem espaços nas pontas; em branco, a linha fica vazia para preencher à mão) · E a linha `laudo_exportado` do `activity_log` não leva o destinatário. Destinatário com mais de 120 caracteres é recusado (422) e nada é registrado.
- **Regressão que defende:** nome de terceiro no log de auditoria; laudo sem destinatário quando a clínica sabe para quem vai.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoEvolucaoTest.php`
- **Status: 🧪**

## UC-FLD-05 · O que o paciente fez em casa · `should`
- **Âncora:** protótipo `Laudo.dc.html` (linha "Adesão ao programa em casa"); mesmo cálculo do apoio ao laudo biopsicossocial (UC-FBP-10).
- **Aceite:** Dado um paciente com programa ativo e check-ins nos últimos 30 dias · Quando o laudo é montado · Então a seção "Acompanhamento em casa" mostra a dor referida no check-in (média, mínima, máxima e dias com registro) e a adesão (dias com exercício ÷ meta semanal), cada uma com o período · Com menos de 7 registros de dor ou sem programa ativo, o número não sai e entra o aviso. Check-in de outra empresa não conta. O sistema não interpreta a medida.
- **Regressão que defende:** número estimado sem dado suficiente; laudo omitindo o que o paciente registrou no portal.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoEvolucaoTest.php`
- **Status: 🧪**

## UC-FPS-37 · Folha para imprimir do programa · `should`
- **Persona:** fisioterapeuta atendendo paciente que prefere papel na geladeira (muitos idosos).
- **Aceite:** Dado um programa com exercícios · Quando clica "Imprimir folha" no editor de programa · Então recebe um PDF A4 em letra grande com o nome do paciente, a instrução de parada, a versão de crise e cada exercício na ordem do programa: nome, dose por extenso (séries, repetições, tempo segurando, vezes ao dia), passos, observação e cuidados; a foto própria do exercício vai embutida, e exercício com vídeo aponta o portal. Cada folha grava uma linha no `activity_log` (`programa_impresso`) só com ids e a quantidade de itens.
- **Regressão que defende:** paciente sem celular ficando sem o programa; dose ambígua no papel ("3×12").
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFolhaProgramaTest.php`
- **Status: 🧪**

## UC-FPS-38 · O que a folha NÃO leva, e o link do portal `[T0]` · `must`
- **Persona:** invariante LGPD (art. 11 — dado de saúde), multi-tenant (ADR 0093) e o link do portal do paciente (UC-FPS-33).
- **Aceite:** A folha não leva queixa, objetivos, marcadores de condição, prontuário nem dor. Imprimir não emite nem revoga link: a folha sai sem QR (o banco guarda só o hash do token) e diz em texto como acompanhar pelo celular; o link vivo segue válido. Sem `fisio.access` responde 403; programa de outra clínica responde 404; nos dois, nada é registrado.
- **Regressão que defende:** papel de geladeira expondo dado clínico; imprimir derrubando em silêncio o link que o paciente já usa.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFolhaProgramaTest.php`
- **Status: 🧪**

## UC-FPS-21 · Evolução do paciente na ficha · `should`
- **Persona:** fisioterapeuta abrindo a ficha.
- **Aceite:** Dado check-ins do paciente · Quando a ficha carrega a aba Evolução (props deferidas `evolucao` e `serie_dor`) · Então vêm os registros dos últimos 30 dias em ordem de data, com dor, nº de exercícios feitos e sinal de alerta, a adesão 7d do mesmo cálculo do painel (nula sem programa ativo) e a série de dor só com o que tem dor informada. Ficha de outra clínica responde 404.
- **Regressão que defende:** série de dor de outra clínica ou fora da janela; dor ausente virando 0 no gráfico. O portal não recebe a série (UC-FPP-20, ADR 0437 §5).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioEvolucaoTest.php`
- **Status: 🧪**

## UC-FPS-33 · Gerar o link do portal `[must]`
- **Persona:** fisioterapeuta na ficha, entregando o acesso ao paciente.
- **Aceite:** Dado um paciente ativo · Quando a fisioterapeuta gera o link · Então a resposta traz a URL, o PIN de 4 dígitos e a validade (30 dias) UMA vez; o banco guarda só o hash do token e do PIN, no business do paciente; gerar de novo revoga o anterior; cada emissão vai ao `activity_log` com quem e quando, sem token nem PIN.
- **Regressão que defende:** PIN recuperável depois de gerado; dois links vivos para o mesmo paciente.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPortalLinkTest.php`
- **Status: 🧪**

## UC-FPS-34 · Revogar o link · `must`
- **Aceite:** Revogar derruba o link vivo (o paciente cai no estado vazio); a linha fica com `revoked_at` e a revogação vai ao `activity_log`.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPortalLinkTest.php`
- **Status: 🧪**

## UC-FPS-35 · Quem gera e para quem `[T0]` · `must`
- **Aceite:** Sem `fisio.editar` → 403; paciente de outra clínica → 404; paciente bloqueado → 422 `paciente_bloqueado`. Em todos, nada é gravado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPortalLinkTest.php`
- **Status: 🧪**

## UC-FSO-01 · Dados sociais, todos opcionais · `should`
- **Persona:** recepção ou fisioterapeuta da associação, no cadastro ou numa sessão.
- **Aceite:** Dado um paciente ativo · Quando a seção "Dados sociais" é salva vazia, nada é exigido e nada é gravado · Quando salva com nascimento, município, UF e bairro, eles vão para o **contato** (`dob`, `city`, `state`, `neighborhood`), sem cópia no Fisio · os demais (sexo, gênero, raça/cor IBGE, CNS, renda em salários mínimos, NIS/CadÚnico, situação de trabalho, escolaridade, diagnóstico informado com CID, quem e quando, tempo de sintomas, comorbidades, como chegou, carteira CIPF) vão para `fisio_patient_social` no business do paciente. "Prefiro não informar" é resposta; limpar um campo grava nulo sem apagar a linha.
- **Âncora:** pedido [W] 2026-11-11 (dados sociais opcionais no cadastro); ADR 0437 §7.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDadosSociaisTest.php`
- **Status: 🧪**

## UC-FSO-02 · Cartão SUS com dígito verificador · `must`
- **Aceite:** CNS com 15 números e dígito certo (definitivo 1/2, provisório 7/8/9) grava só os números, aceitando espaço e ponto; dígito errado, tamanho errado ou opção fora das listas fechadas → erro no campo e nada gravado. Nascimento no futuro é recusado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDadosSociaisTest.php`
- **Status: 🧪**

## UC-FSO-03 · Quem grava e de quem `[T0]` · `must`
- **Aceite:** Sem `fisio.editar` → 403; paciente de outra clínica → 404 (a ficha também); paciente bloqueado → erro e nada muda, nem no contato.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDadosSociaisTest.php`
- **Status: 🧪**

## UC-FSO-04 · Dado sensível fica na ficha `[T0]` · `must`
- **Aceite:** Com os dados sociais preenchidos, as props do portal do paciente e os quatro CSV da exportação da pesquisa não trazem CNS, situação de trabalho, CID, município nem nascimento (LGPD art. 11; pedido [W] 2026-11-11).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDadosSociaisTest.php`
- **Status: 🧪**

## UC-FSO-05 · Seção recolhida na ficha · `should`
- **Aceite:** As listas fechadas (`opcoes_sociais`) vão junto com a página; os valores (`dados_sociais`) chegam por prop deferida em grupo próprio. A seção abre recolhida, explica a finalidade e é editável só por quem tem `fisio.editar`. Cada gravação deixa uma linha no `activity_log` com os NOMES dos campos alterados, nunca os valores.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDadosSociaisTest.php`
- **Status: 🧪**

## UC-FSO-06 · Depois das 21h, o afastamento do atestado parte de hoje `[must]`
- **Persona:** o fisioterapeuta que emite o atestado à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando emito o atestado com afastamento · Então o início sugerido e enviado é 20/12.
- **Teste:** `tests/js/fisio-hoje-no-fuso-do-brasil.test.tsx` — `UC-FSO-06` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog (prosa honesta — vira UC quando ganhar teste que o cite)

- `[BACKLOG]` Render do gráfico de dor na aba Evolução — os dados têm teste (UC-FPS-21); o desenho no navegador, não.
- `[BACKLOG]` Protocolos-modelo: aplicar ao programa (`origin=protocolo`), copiar o modelo global para a clínica e editar só a cópia (modelo global = 403), salvar o programa como protocolo — rotas existem desde a US-FISIO-006 (`ProtocolosController`, `ProgramasController::aplicarProtocolo`), ainda sem teste que as cite; o seed dos protocolos 1–11 aguarda a revisão clínica da responsável técnica.
- `[BACKLOG]` Justificativa da contraindicação gravada no item e no prontuário: implementada na US-FISIO-006, sem asserção na suíte (o `FisioProgramaEditorTest` cobre 409 e quem/quando/quais).
- `[BACKLOG]` Enunciados literais da versão brasileira validada de EVA, RMDQ, PSFS, LEFS e SPADI na tela do questionário (aguarda conferência da responsável técnica contra a publicação).

## Trilha do tempo
- 2026-12-25 · UC-FPS-57 novo, com teste escrito junto: só a quebra de linha na leitura do registro. Demais UCs: nenhum muda.
- 2026-12-25 · volta na clínica de demonstração — UC-FPS-56, com teste escrito junto; o campo "CREFITO de quem assina" vira texto (o servidor já usava só o do cadastro, UC-FPS-03) e a hora mostrada passa a ser a da clínica (UC-FAG-10). Demais UCs revalidados: nenhum muda.
- 2026-12-01 · Lote G (US-FISIO-085..090) — aba Documentos ganha o cartão "Documentos da clínica" (`_components/DocumentosDaClinica.tsx`): emitir declaração de comparecimento, receituário, atestado, solicitação de exames e encaminhamento, reimprimir, avisar pelo WhatsApp e editar os modelos; contrato em `_telas/documentos-da-clinica.casos.md` (UC-FDC-01..11). A folha do programa ganha a folha de acompanhamento (UC-FDC-08) e o prontuário exportado lista os documentos emitidos (UC-FDC-06), sem mudar UC-FPS-19/37/38. Contratos da ficha preservados (US-FISIO-070): `PacientesController::show` mexeu só no braço `documentos`. Demais UCs revalidados: nenhum muda.
- 2026-12-01 · Lote D (US-FISIO-060/063) — aba Documentos ganha o cartão "Laudo de evolução" com destinatário (`_components/LaudoEvolucaoCard.tsx`) e o laudo ganha o acompanhamento em casa: UC-FLD-04..05, com teste escrito junto. Exames e receitas: o que o paciente mandou pelo portal fica num bloco próprio acima da lista e o botão passa a "Recusar", como no protótipo (UC-FER-19 sem mudança de comportamento). Demais UCs revalidados: nenhum muda.
- 2026-11-30 · US-FISIO-070 — tela no padrão de navegação do Fisio (cabeçalho com as abas do módulo ou da ficha, ADR 0418). Casos revalidados: nenhum UC muda de comportamento.
- 2026-11-23 · auditoria d6 — a rota `fisio.programas.enviar` não tinha botão em tela nenhuma. Botão "Enviar ao paciente" (`_components/EnviarPrograma.tsx`, no `EditorPrograma.tsx`) vira UC-FPS-42, com teste escrito junto; o Non-Goal do charter que excluía o envio caiu (era anterior à US-FISIO-009).
- 2026-11-11 · US-FISIO-061 — seção "Dados sociais" na ficha (`_components/DadosSociais.tsx`, `DadosSociaisController`, tabela `fisio_patient_social`) vira UC-FSO-01..05, com teste escrito junto. Prefixo próprio (FSO) para não colidir com os UC-FPS de outras sessões na mesma ficha.
- 2026-11-04 · Lote 2 — avaliação em seções do protótipo (`_components/AvaliacaoEstruturada.tsx`) vira UC-FAV-01..02; mesmo POST e mesmos 6 campos da Res. 414, sem migration.
- 2026-11-11 · Base visual comum dos impressos (`pdf/_base`, `IdentidadeClinica`, `ImpressoPdf`): prontuário, laudo de evolução e folha do programa passam a ter o mesmo cabeçalho da clínica e o mesmo rodapé com "Página X de Y". UC-FPS-19 ganha o cabeçalho no aceite e um caso 98 contra 99; o conteúdo dos três não muda.
- 2026-11-04 · Lote 2 — laudo de evolução em PDF (2º documento, ao lado do prontuário) vira UC-FLD-01..03; botão no mesmo componente da exportação.
- 2026-10-19 · B-12 (etapa 01-biblioteca) — folha A4 do programa para imprimir vira UC-FPS-37..38 (`FolhaProgramaController` + `Services/FolhaPrograma.php`, botão no `EditorPrograma.tsx`), com teste escrito junto. Sem QR, para não revogar o link vivo do paciente.
- 2026-10-18 · US-FISIO-007a — link do portal gerado na ficha (`_components/LinkPortal.tsx`, `PortalLinkController`) vira UC-FPS-33..35, com teste escrito junto.
- 2026-10-19 · US-FISIO-009 — envio do link e lembrete pelo módulo `Whatsapp` existente (sem canal próprio do Fisio, decisão [W]); UC-FPS-11/12 detalhados e UC-FPS-36 (envio manual `wa.me` sem canal ativo) nasce com o teste.
- 2026-10-18 · responsável pelo paciente — cadastro grava o responsável, ficha mostra e transfere com registro no `activity_log` (UC-FPS-30..32).
- 2026-10-18 · exportação do prontuário em PDF vira UC-FPS-19..20 (rota e controller próprios; o PDF do programa fica para depois da US-FISIO-006).
- 2026-10-18 · US-FISIO-005 — paciente bloqueado vira só leitura no servidor: prontuário aceita só adendo (UC-FPS-17) e perfil não aceita edição (UC-FPS-18).
- 2026-10-18 · US-FISIO-011 — questionários de uso livre viram UC-FPS-13..16 (estrutura e pontuação; enunciados pendentes).
- 2026-10-17 · suíte TDD da F1 — casos nascem antes da tela e do código; prontuário, bloqueio e contraindicação entram pela atualização de escopo do mesmo dia.
- 2026-10-18 · US-FISIO-006 — aba Programa na ficha (`_components/EditorPrograma.tsx`) para UC-FPS-06, 08, 09 e 10; UCs inalterados. Veredito: lane Verticais.
- 2026-10-18 · US-FISIO-010 — aba Evolução (componente `_components/EvolucaoPaciente.tsx`) vira UC-FPS-21, com teste escrito junto da tela.
- 2026-10-18 · US-FISIO-005 — a tela `.tsx` nasce (#9546) para os casos UC-FPS-02..05 e 07; os UCs não mudaram e seguem derivados do HANDOFF F1, não do `.tsx`. Veredito: lane Verticais.
- 2026-11-04 · Lote 1 (canvas Prescreve Pro, ADR 0438) — ajuste só de forma: números da evolução em caixa (rótulo caixa-alta, valor mono) e relato do portal com rótulos legíveis. UCs inalterados.
- 2026-12-01 · Onda 2, lote E2 (US-FISIO-073) — abas Evolução e Programa no padrão premium do protótipo (`Evolucao.dc.html`, `Prescricao.dc.html`): coluna do paciente à direita (UC-FPS-46), grade "Sessões em casa" (UC-FPS-47), caso clínico + objetivos à esquerda do programa e "Enviar ao paciente" no cabeçalho (UC-FPS-48). UC-FPS-02, 06..10, 21 e 42 revalidados sem mudança de regra; o perfil clínico segue visível em todas as abas (na coluna; na aba Programa, à esquerda).
- 2026-12-01 · Onda 1, lote B (US-FISIO-011) — aba Avaliação: pedir questionário ao paciente pelo link (UC-FPS-43..44), resumo do último resultado e origem da resposta (UC-FPS-45), link para o catálogo `/fisio/questionarios`. UC-FPS-13..16 revalidados sem mudança de regra.
- 2026-12-01 · Lote 6 da linha de cuidado da fibromialgia (ADR 0461; US-FISIO-080..083) — kit de avaliação com gráfico T0/T4/T12 na aba Avaliação (UC-FPS-49..50), avaliação com prognóstico e CIF do Brief ICF Core Set de dor generalizada e seção do fisio no laudo conjunto (UC-FPS-51..52), progressão pela regra de dor aprovada pelo fisio na aba Programa (UC-FPS-53..54) e guarda da Res. 619/2025 (UC-FPS-55). Os UCs anteriores não mudam: a avaliação continua com os 6 campos da Res. 414 e as abas mantêm os contratos.
- 2026-12-02 · Lote N3 da ADR 0466 — link "Dossiê" para /linha-cuidado/pacientes/{id}, só quando o LinhaCuidado está liberado (prop `dossie`). Só navegação: UCs revalidados sem mudança de regra.
