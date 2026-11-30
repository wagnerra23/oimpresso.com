---
id: requisitos-fisio-telas-laudo-biopsicossocial-casos
casos: Laudo de avaliação biopsicossocial para fibromialgia — modelo SES-SC (Deliberação 500/CIB/2026) · fisio_laudos_bps + fisio_laudos_bps_equipe
irmaos: ../SPEC.md (US-FISIO-060) · ../protocolos/11-fibromialgia.md · ../../../../Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Show.casos.md (UC-FLD-01..03, o laudo de evolução, outro documento)
tecnica: Caso de uso = narrativa do profissional + critério de aceite verificável (Dado/Quando/Então)
por_que: o laudo vai para a Atenção Primária e a FCEE decidirem a equiparação à pessoa com deficiência. Pontuação errada, laudo alterado depois de assinado ou conclusão preenchida pelo software tiram o valor do documento.
owner: wagner
last_run: "2026-11-11"
last_run_ci: "0 UC executado em MySQL nesta sessão (ADR 0358: MySQL só no CT 100/CI). Veredito: lane PHP / Pest (Verticais · MySQL)."
related_us: [US-FISIO-060, US-DFIB-017]
---

# Casos de Uso & Aceite — Laudo biopsicossocial (US-FISIO-060)

> **Casa do contrato** (`memory/requisitos/<Mod>/_telas/`): o laudo nasce na ficha do paciente,
> mas é documento próprio, com tabelas próprias. O `Show.casos.md` segue dono da ficha.
>
> **Âncora:** Lei 15.176/2025 (art. 1º-C da Lei 14.705/2023) · em SC, o modelo aprovado pela
> Deliberação 500/CIB/2026 da SES-SC (Nota Técnica Conjunta SES/FCEE nº 001/2026), versão 1.0 de
> 26/10/2026: identificação, matriz IFBr-M/CIF com 8 domínios e 30 itens, fatores contextuais,
> conclusão da equipe e equipe multiprofissional (mínimo de dois profissionais de áreas distintas,
> um deles médico) · ADI 5033647-81.2025.8.24.0000 (sem reconhecimento automático pelo CID) ·
> ADR 0437 §5 (o software não conclui).
>
> **Fluxo oficial:** em SC o laudo é emitido pela Atenção Primária do município (art. 2º da
> deliberação) e a carteira segue o fluxo da FCEE (art. 3º). O Fisio gera o laudo no layout oficial
> com o que a clínica avaliou; ele não emite a carteira.
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Verticais · MySQL)` — **ADVISORY** (não está em
> `governance/required-checks-baseline.json`).
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Âncora | Teste |
|---|---|---|---|---|
| UC-FBP-01 | matriz com os 8 domínios e 30 itens do modelo; total = soma do menor valor de cada domínio | must | US-FISIO-060 | `MatrizIfbrmTest` |
| UC-FBP-02 | laudo finalizado e sua equipe não mudam; correção é laudo novo | must | US-FISIO-060 | `FisioLaudoBpsEsquemaTest` |
| UC-FBP-03 | a empresa 99 não vê o laudo da 98 | must | US-FISIO-060 | `FisioLaudoBpsEsquemaTest` |
| UC-FBP-04 | preencher grava só o que veio; matriz validada e pontuada; Sim/Não como booleano | must | US-FISIO-060 | `FisioLaudoBpsEscritaTest` |
| UC-FBP-05 | equipe: fisioterapeuta da clínica com nome e CREFITO do servidor; profissional de fora com nome, área e registro | must | US-FISIO-060 | `FisioLaudoBpsEscritaTest` |
| UC-FBP-06 | finalizar exige 30 itens, conclusão respondida, local e data, e dois profissionais de áreas distintas com médico | must | US-FISIO-060 | `FisioLaudoBpsEscritaTest` |
| UC-FBP-07 | nova versão copia formulário e equipe para rascunho que aponta o original | must | US-FISIO-060 | `FisioLaudoBpsEscritaTest` |
| UC-FBP-08 | sem `fisio.editar` 403; outra empresa 404; paciente bloqueado sem laudo novo | must | US-FISIO-060 | `FisioLaudoBpsEscritaTest` |
| UC-FBP-09 | o sistema não marca a conclusão, mesmo com pontuação abaixo de 500 | must | US-FISIO-060 | `FisioLaudoBpsEscritaTest` |
| UC-FBP-10 | apoio da fisioterapia: dor de 30 e 90 dias, crises, adesão e questionários com período e fonte | must | US-FISIO-060 | `FisioLaudoBpsApoioTest` |
| UC-FBP-11 | sem dado suficiente: nenhum número, aviso no lugar | must | US-FISIO-060 | `FisioLaudoBpsApoioTest` |
| UC-FBP-12 | o texto de apoio não conclui; leitura com `fisio.access`; outra empresa 404 | must | US-FISIO-060 | `FisioLaudoBpsApoioTest` |
| UC-FBP-13 | o PDF segue o formulário SES-SC; rascunho sai como documento de apoio; vazio sai em branco | must | US-FISIO-060 | `FisioLaudoBpsPdfTest` |
| UC-FBP-14 | cada PDF grava uma linha no `activity_log` só com ids; outra empresa 404 sem log | must | US-FISIO-060 | `FisioLaudoBpsPdfTest` |
| UC-FBP-15 | a ficha recebe o catálogo da matriz e os laudos deferidos com pontuação e equipe; a 99 não vê | must | US-FISIO-060 | `FisioLaudoBpsTelaTest` |
| UC-FBP-16 | o paciente baixa no portal só o próprio laudo finalizado e vigente; rascunho, laudo corrigido, outra empresa e sem PIN ficam de fora; o download vai ao `activity_log` com origem `portal` | must | US-FISIO-060 | `FisioLaudoBpsPdfTest` |
| UC-FBP-17 | só avaliação ASSINADA pelo médico sugere critério, escores e origem; registrada sem assinatura não aparece | must | US-DFIB-017 | `DfibLaudoBiopsicossocialTest` |
| UC-FBP-18 | confirmar leva a data, o critério e os escores; matriz IFBr-M e conclusão ficam vazias e editáveis pela equipe; sem `fisio.editar` 403 | must | US-DFIB-017 | `DfibLaudoBiopsicossocialTest` |
| UC-FBP-19 | laudo finalizado não recebe sugestão | must | US-DFIB-017 | `DfibLaudoBiopsicossocialTest` |
| UC-FBP-20 | a avaliação da 98 não aparece para a 99; com o módulo de apoio desligado nada sai | must | US-DFIB-017 | `DfibLaudoBiopsicossocialTest` |
| UC-FBP-21 | os escores ficam no rascunho da equipe; o documento do laudo (PDF da clínica e do portal) leva só a data | must | US-DFIB-017 | `DfibLaudoBiopsicossocialTest` |

- [BACKLOG] conferência em staging com print de um laudo gerado com paciente de teste.

---

## UC-FBP-01 · Matriz IFBr-M e pontuação `[must]`
- **Persona:** fisioterapeuta pontuando a matriz.
- **Aceite:** Dada a matriz do modelo (8 domínios, 30 itens, valores 100/75/50/25) · Quando os 30
  itens estão pontuados · Então o total é a soma do menor valor de cada domínio: todos 100 dá 800,
  todos 25 dá 200, quatro domínios em 25 e quatro em 100 dá 500. Faltando item, não há total e o
  sistema aponta quais faltam. Item fora do modelo ou valor fora da escala é recusado.
- **Âncora:** texto do formulário: "somatória da linha de menor valor dentro de cada um dos itens de 1 a 8".
- **Regressão que defende:** total calculado por média ou soma dos itens, que muda o resultado da perícia.
- **Teste:** `Modules/Fisio/Tests/Unit/MatrizIfbrmTest.php`
- **Status: 🧪**

## UC-FBP-02 · Laudo finalizado não muda `[must]`
- **Aceite:** Dado um laudo em rascunho · Então o formulário e a equipe aceitam alteração. Depois de
  finalizado (`finalizado_em`), UPDATE e DELETE no laudo e INSERT, UPDATE e DELETE na equipe dele
  são recusados pelo banco (trigger), e o model lança `DadoClinicoImutavelException`. Correção é
  laudo novo com `amends_id` apontando o anterior.
- **Regressão que defende:** laudo alterado depois de entregue à Atenção Primária.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsEsquemaTest.php`
- **Status: 🧪**

## UC-FBP-03 · Isolamento entre clínicas `[must]`
- **Aceite:** Dado um laudo da empresa 98 · Quando um usuário da 99 consulta laudos e equipe ·
  Então não acha nada; o usuário da 98 acha.
- **Regressão que defende:** dado de saúde de uma clínica aparecendo para outra (ADR 0093).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsEsquemaTest.php`
- **Status: 🧪**

## UC-FBP-04 · Preencher o formulário `[must]`
- **Persona:** fisioterapeuta ou equipe preenchendo o laudo.
- **Aceite:** Cada envio grava só os blocos que vieram (identificação, matriz, fatores, conclusão,
  local, data); o resto fica. A matriz aceita só itens do modelo e valores 100/75/50/25; item
  enviado vazio sai da matriz; a resposta traz a pontuação (por domínio, o que falta e o total).
  As perguntas da conclusão chegam do formulário como "1"/"0" e são gravadas como Sim/Não.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsEscritaTest.php`
- **Status: 🧪**

## UC-FBP-05 · Equipe `[must]`
- **Aceite:** O fisioterapeuta da clínica entra com assinatura `sistema` só na área
  Fisioterapia/TO; nome é o do usuário e registro é o CREFITO do perfil, ignorando o que vier no
  corpo. Profissional de fora entra com `externa`, área, nome e registro obrigatórios; o PDF reserva
  espaço para a assinatura e o carimbo dele. Enquanto o laudo é rascunho, dá para tirar alguém.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsEscritaTest.php`
- **Status: 🧪**

## UC-FBP-06 · Finalizar `[must]`
- **Aceite:** Finalizar recusa, dizendo o motivo, quando falta item da matriz, quando alguma das três
  perguntas da conclusão está sem resposta, quando falta local ou data, e quando a equipe não tem
  dois profissionais de áreas distintas com um médico (dois médicos não bastam; fisioterapia e
  enfermagem sem médico não bastam). Com tudo certo, grava quem finalizou e quando, e devolve o
  total. Depois disso, preencher, mexer na equipe e finalizar de novo são recusados.
- **Âncora:** modelo SES-SC: "mínimo de dois profissionais de áreas distintas, sendo um deles o médico"; "Local e data: (obrigatório)".
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsEscritaTest.php`
- **Status: 🧪**

## UC-FBP-07 · Nova versão `[must]`
- **Aceite:** Só laudo finalizado abre nova versão; ela nasce em rascunho, com o formulário e a
  equipe copiados e `amends_id` no original, que fica intacto.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsEscritaTest.php`
- **Status: 🧪**

## UC-FBP-08 · Permissão e isolamento `[must]`
- **Aceite:** Sem `fisio.editar`, criar e preencher dão 403. Usuário da 99 recebe 404 em tudo do
  laudo da 98 e nada entra nele. Paciente bloqueado (Lei 13.787/2018) não recebe laudo novo.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsEscritaTest.php`
- **Status: 🧪**

## UC-FBP-09 · O sistema não conclui `[must]`
- **Aceite:** Com a matriz inteira em 25 (total 200, abaixo dos 500 do formulário), o laudo continua
  sem nenhuma resposta na conclusão: só a equipe marca as três perguntas.
- **Âncora:** ADI 5033647-81.2025.8.24.0000 (citada na Deliberação 500/CIB/2026) · ADR 0437 §5.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsEscritaTest.php`
- **Status: 🧪**

## UC-FBP-10 · Apoio da fisioterapia `[must]`
- **Persona:** fisioterapeuta preparando a descrição dos impedimentos e a pontuação da matriz.
- **Aceite:** Pedido o apoio · Então vêm, para 30 e 90 dias contados de hoje para trás, média (uma
  casa), mínima e máxima da dor do check-in (0 a 10) e os dias de crise; a adesão dos últimos 30
  dias (dias com exercício feito ÷ meta semanal × 30 ÷ 7, teto 100); e cada questionário com
  o nome do catálogo, pontuação e data — inclusive os de fibromialgia da etapa 07 (ACR 2016, FIQR,
  PGIC, sentar e levantar em 30 s). Cada número cita período e fonte. Nada é gravado: o profissional decide o que usar.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsApoioTest.php`
- **Status: 🧪**

## UC-FBP-11 · Sem dado, sem número `[must]`
- **Aceite:** Com menos de 7 dias de dor na janela, a média não é calculada e entra um aviso com a
  contagem. Sem programa ativo, a adesão não é calculada. Sem questionário, aviso.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsApoioTest.php`
- **Status: 🧪**

## UC-FBP-12 · O apoio não conclui `[must]`
- **Aceite:** Mesmo com dor alta todos os dias, o texto não usa "deficiência", "incapacidade",
  "grave", "severa" nem "invalidez". Quem só tem `fisio.access` lê o apoio; a outra empresa recebe 404.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsApoioTest.php`
- **Status: 🧪**

## UC-FBP-13 · PDF no layout oficial `[must]`
- **Persona:** paciente levando o laudo à unidade de saúde.
- **Aceite:** O PDF traz, na ordem do modelo SES-SC: identificação, matriz com as 30 linhas e as
  colunas 100/75/50/25, o menor valor de cada domínio e a pontuação total calculada, fatores
  contextuais, conclusão da equipe, as cinco áreas da equipe e local e data. O que não foi preenchido
  sai em branco, inclusive a conclusão; área sem profissional sai com a linha para preencher.
  Laudo em rascunho traz o aviso "Documento de apoio, não finalizado". O rodapé cita a deliberação e
  diz que a emissão do laudo cabe à APS e a da carteira, à FCEE.
  Revisão de 2026-11-11 (impresso profissional): cabeçalho com a clínica da sessão (nome, CNPJ,
  cidade e telefone da primeira unidade, nunca de outra empresa), número do laudo, situação e data
  de emissão; as seis seções numeradas na ordem do modelo (1 identificação · 2 matriz · 3 fatores
  contextuais · 4 conclusão · 5 equipe · 6 local e data); quadro com o menor valor de cada domínio
  e o total; equipe em tabela com área, nome, registro e linha de assinatura e carimbo; rodapé que
  diz que a conclusão e a decisão são da equipe e do fluxo oficial, e "Laudo nº N · Página X de Y"
  em todas as páginas.
  Base comum (2026-11-11, depois do #10782): o laudo usa o cabeçalho, o rodapé e a numeração dos
  outros impressos do Fisio (pdf/_base, IdentidadeClinica, ImpressoPdf). O cabeçalho traz a clínica
  com documento, endereço e contato da unidade ativa e, à direita, "Laudo nº N · rascunho" ou
  "finalizado em …"; o rodapé repete a clínica e um aviso curto, com "Página X de Y" em todas as
  páginas. O texto completo sobre a deliberação e o fluxo da APS e da FCEE fica no fim do documento.
- **Âncora:** Deliberação 500/CIB/2026, arts. 1º a 3º; modelo versão 1.0 de 26/10/2026.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsPdfTest.php`
- **Status: 🧪**

## UC-FBP-14 · Rastro da geração `[must]`
- **Aceite:** Cada PDF grava `laudo_bps_exportado` no `activity_log` com empresa, paciente, laudo,
  se está finalizado e o total — sem nome nem texto clínico. Quem só tem `fisio.access` gera o PDF.
  A outra empresa recebe 404 e nada é registrado.
- **Âncora:** LGPD art. 11 · mesmo rastro do laudo de evolução (UC-FLD-02).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsPdfTest.php`
- **Status: 🧪**

## UC-FBP-15 · O laudo na ficha do paciente `[must]`
- **Persona:** fisioterapeuta na ficha do paciente.
- **Aceite:** A ficha recebe o catálogo da matriz (8 domínios, 30 itens) junto da página e os laudos
  por prop deferida (grupo próprio), o mais recente primeiro, com formulário, pontuação e equipe. O
  cartão "Laudo biopsicossocial" (`Fisio/_components/LaudoBiopsicossocial.tsx`, protótipo
  `LaudoBiopsicossocial.dc.html`) mostra o aviso de que a emissão é da Atenção Primária e a carteira
  segue o fluxo da FCEE; numera as seções como o PDF (1 a 6); mostra a pontuação de cada domínio e
  o total enquanto a matriz é marcada, pela mesma regra do serviço (menor valor de cada domínio, sem
  total com item faltando); lista o que falta para finalizar (as quatro regras do UC-FBP-06) e só
  habilita "Finalizar" com as quatro cumpridas, salvando antes o que estiver pendente; abre um
  domínio da matriz por vez com 100/75/50/25; mostra o apoio da
  fisioterapia; deixa a conclusão sem resposta até a equipe marcar; monta a equipe; salva, finaliza,
  baixa o PDF e abre nova versão de laudo finalizado. Usuário da outra empresa recebe 404 na ficha.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsTelaTest.php`
- **Status: 🧪**

## UC-FBP-16 · O paciente baixa o próprio laudo no portal `[must]`
- **Persona:** paciente com fibromialgia que precisa levar o laudo à unidade de saúde para pedir a
  carteira (pedido do [W] em 2026-11-12).
- **Aceite:** Dado o portal aberto (PIN e teleatendimento) · Quando o laudo do paciente ainda é
  rascunho · Então o portal não lista nada e o download dá 404 · Quando a clínica finaliza ·
  Então o portal mostra o cartão "Seu laudo biopsicossocial" com a data e o botão de baixar, e o
  PDF é o mesmo da ficha (`Cache-Control: no-store`), com uma linha no `activity_log` só com ids e
  `origem: portal` · Quando a clínica abre e finaliza uma correção · Então só a versão nova
  aparece, a corrigida dá 404, e o rascunho da correção nunca aparece · E o portal de um paciente
  da 99 não lista nem baixa o laudo da 98; link sem PIN dá 403. O cartão diz que a carteira segue o
  fluxo da FCEE, sem prometer resultado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLaudoBpsPdfTest.php`
- **Status: 🧪**

## UC-FBP-17 · Só avaliação assinada sugere `[must]`
- **Âncora:** ADR 0458 D13 · US-DFIB-017 · Lei 15.176/2025.
- **Aceite:** Dado o paciente com avaliação de fibromialgia registrada pelo médico e ainda não
  assinada · Quando a equipe pede a sugestão no rascunho · Então não vem nada e usar é recusado ·
  Quando o médico assina · Então vem o critério (ACR 2016), se atende na verificação e a decisão do
  médico, WPI e SSS, a versão do núcleo, a data da assinatura e o médico com CRM. Nada da matriz
  IFBr-M nem da conclusão vem junto.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibLaudoBiopsicossocialTest.php`
- **Status: 🧪**

## UC-FBP-18 · O profissional confirma; matriz e conclusão ficam com a equipe `[must]`
- **Aceite:** Usar exige marcar "Conferi a avaliação assinada" e `fisio.editar` (sem ela, 403).
  Confirmado, a data vai ao campo "Diagnóstico — laudo ACR 2016 (data)" quando a avaliação atende e
  o médico concordou, e critério, escores e origem ficam em `apoio_diagnostico` com quem confirmou.
  A matriz IFBr-M e a conclusão continuam vazias e a equipe as preenche pelo caminho de sempre.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibLaudoBiopsicossocialTest.php`
- **Status: 🧪**

## UC-FBP-19 · Laudo finalizado não recebe sugestão `[must]`
- **Aceite:** Com o laudo finalizado, a sugestão vem vazia e usar é recusado; o laudo não muda.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibLaudoBiopsicossocialTest.php`
- **Status: 🧪**

## UC-FBP-20 · Isolamento e módulo desligado `[must]`
- **Aceite:** A avaliação assinada da 98 aparece para a 98 e não para a 99 (contrato e rota, que dá
  404 no laudo alheio). Na 99, com o módulo de apoio desligado, o laudo dela não recebe sugestão.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibLaudoBiopsicossocialTest.php`
- **Status: 🧪**

## UC-FBP-21 · O escore não vai ao paciente `[must]`
- **Âncora:** ADR 0458 D6 (o resultado do critério não é mostrado ao paciente).
- **Aceite:** Depois de usar a sugestão, o rascunho guarda os escores, mas o documento do laudo — o
  mesmo PDF que a clínica baixa e o portal entrega — não traz `apoio_diagnostico`, WPI nem SSS; leva
  só a data do diagnóstico, campo do modelo SES-SC.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibLaudoBiopsicossocialTest.php`
- **Status: 🧪**
