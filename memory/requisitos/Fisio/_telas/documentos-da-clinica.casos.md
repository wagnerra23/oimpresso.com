---
id: requisitos-fisio-telas-documentos-da-clinica-casos
casos: Documentos da clínica — declaração de comparecimento, receituário, atestado, solicitação de exames, encaminhamento, modelos, folha de acompanhamento, assinatura ICP-Brasil e envio · fisio_issued_documents
irmaos: ../SPEC.md (US-FISIO-085..090) · ../../../../Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Show.casos.md (ficha) · ../../../../Modules/Fisio/Resources/js/Pages/Fisio/Recepcao/Comparecimento.casos.md (recepção) · ../../../../Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.casos.md (portal)
tecnica: Caso de uso = narrativa do profissional ou da recepção + critério de aceite verificável (Dado/Quando/Então)
por_que: documento que a clínica emite vale fora dela (empregador, convênio, outro profissional). Texto que muda depois da emissão, declaração de sessão que não houve, receituário com o que a norma não permite ou documento de saúde exposto na mensagem tiram o valor do papel e expõem o paciente.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "0 UC executado em MySQL nesta sessão (ADR 0358: MySQL só no CT 100/CI). Veredito: lane PHP / Pest (Verticais · MySQL). O Unit da assinatura roda local."
related_us: [US-FISIO-085, US-FISIO-086, US-FISIO-087, US-FISIO-088, US-FISIO-089, US-FISIO-090]
---

# Casos de Uso & Aceite — Documentos da clínica (US-FISIO-085..090)

> **Casa do contrato** (`memory/requisitos/<Mod>/_telas/`): o cartão nasce na aba Documentos da ficha,
> mas tem tabela, rotas e regras próprias, e a recepção usa as mesmas regras por outra tela.
>
> **Âncora:** Res. CFM 2.381/2024, art. 4º, III (declaração de comparecimento = documento do setor
> administrativo, sem afastamento) · Res. COFFITO 565/2022, art. 4º, parágrafo único, "d" (prescrever
> órteses, próteses e tecnologia assistiva) · Res. COFFITO 414/2012 (prontuário) · Lei 13.787/2018
> (guarda) · MP 2.200-2/2001, art. 10, § 1º (ICP-Brasil) · LGPD art. 11 · ADR 0437 §5 (o software não
> sugere conduta) · ADR 0093. Benchmark: Physitrack (folha de acompanhamento), iClinic e Clínica nas
> Nuvens (modelos com variáveis, reimpressão), Vedius/Kynesia (receituário e atestado do fisioterapeuta).
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Verticais · MySQL)` — **ADVISORY** (não está em
> `governance/required-checks-baseline.json`).
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Âncora | Teste |
|---|---|---|---|---|
| UC-FDC-01 | declaração de uma sessão: data, entrada e saída; só sessão que aconteceu | must | CFM 2.381/2024 art. 4º III | `FisioDocumentosClinicaTest` |
| UC-FDC-02 | declaração do período: lista as sessões; sem sessão ou mais de um ano, 422 | must | idem | `FisioDocumentosClinicaTest` |
| UC-FDC-03 | receituário com as categorias da norma e medicamento estruturado (via, dose, frequência, duração); CREFITO | must | COFFITO 565/2022 · Acórdão 735/2024 | `FisioDocumentosClinicaTest` |
| UC-FDC-04 | atestado (com afastamento opcional), solicitação de exames e encaminhamento | should | COFFITO 464/2016 · 414/2012 | `FisioDocumentosClinicaTest` |
| UC-FDC-05 | modelos da clínica com variáveis; emissão anterior não muda | should | iClinic (benchmark) | `FisioDocumentosClinicaTest` |
| UC-FDC-06 | emissão append-only; reimpressão igual; prontuário lista | must | COFFITO 414/2012 | `FisioDocumentosClinicaTest` |
| UC-FDC-07 | `[T0]` quem emite, quem lê, outra empresa, bloqueado | must | ADR 0093 | `FisioDocumentosClinicaTest` |
| UC-FDC-08 | folha de acompanhamento dias × exercícios | should | Physitrack (benchmark) | `FisioDocumentosClinicaTest` |
| UC-FDC-09 | envio pelo WhatsApp sem dizer o documento | must | LGPD art. 11 | `FisioDocumentosClinicaTest` |
| UC-FDC-10 | `[T0]` o paciente baixa só o próprio documento, com PIN | must | LGPD art. 11 | `FisioDocumentosClinicaTest` |
| UC-FDC-11 | assinatura PAdES AD-RB da ICP-Brasil com o A1 da empresa; sem A1, o PDF diz | must | MP 2.200-2/2001 · DOC-ICP-15.03 | `FisioDocumentosClinicaTest`, `AssinaturaPdfTest` |
| UC-FDC-12 | campos do modelo (texto, data, escolha) preenchidos na emissão | should | Clínica nas Nuvens (benchmark) | `FisioDocumentosClinicaTest`, `ModelosDeDocumentoCamposTest`, `FisioRecepcaoComparecimentoTest` |
| UC-FDC-13 | QR com conferência pública sem o paciente | must | LGPD art. 11 · validador ITI/CFM (benchmark) | `FisioDocumentosClinicaTest` |
| UC-FDC-14 | `[T0]` e-CPF do fisioterapeuta assina o que ele emite; o CPF não vai para o papel | must | MP 2.200-2/2001 · ADR 0093 | `FisioDocumentosClinicaTest`, `ModelosDeDocumentoCamposTest` |
| UC-FDC-15 | acompanhante na declaração; atestado com sessão e CID autorizado; TUSS no exame | should | LGPD art. 11, I · TUSS (ANS) | `FisioDocumentosClinicaTest`, `FisioRecepcaoComparecimentoTest` |
| UC-FDC-16 | `[T0]` modelos com nome, da clínica ou só do profissional | should | Clínica nas Nuvens (benchmark) · ADR 0093 | `FisioDocumentosClinicaTest` |
| UC-FDC-17 | `[T0]` sugestões tiradas do que a clínica já emitiu, sem paciente | could | Jane (benchmark) · ADR 0093 | `FisioDocumentosClinicaTest` |

## UC-FDC-01 · Declaração de comparecimento de uma sessão · `must`
- **Persona:** recepção ou fisioterapeuta; o paciente precisa justificar a ausência no trabalho.
- **Aceite:** Dado um atendimento da agenda com status `chegou`, `em_atendimento` ou `realizado` · Quando emito a declaração dessa sessão · Então o texto diz a data, a entrada (hora da chegada registrada ou, sem ela, o horário marcado) e a saída (fim do horário), o PDF diz que é declaração sem recomendação de afastamento (Res. CFM 2.381/2024, art. 4º, III), a emissão fica no prontuário com código SHA-256 e o `activity_log` ganha `documento_emitido` só com ids, tipo e origem. Sessão que faltou, futura ou de outro paciente → 422 e nada é gravado.
- **Regressão que defende:** declaração de sessão que não houve; horário inventado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-02 · Declaração do período · `must`
- **Aceite:** Dado um período (de, até — até hoje) · Quando emito · Então o texto diz o período e quantas sessões, e o PDF lista cada sessão realizada (data, entrada, saída) em ordem de data. Período sem sessão realizada → 422; período maior que um ano → 422.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-03 · Receituário fisioterapêutico, com medicamento · `must`
- **Persona:** fisioterapeuta prescrevendo órtese, bengala, orientação para casa ou medicamento.
- **Âncora:** Res. COFFITO 565/2022, art. 4º, parágrafo único, "d" — "prescrever, confeccionar e gerenciar órteses, próteses e tecnologia assistiva"; Acórdão COFFITO nº 735/2024 (medicamento), ligado por decisão [W] em 2026-12-02.
- **Aceite:** Cada item tem categoria (órtese, prótese, tecnologia assistiva, recurso terapêutico, orientação, medicamento), descrição e uso; medicamento é estruturado: via (lista fechada), dose, frequência e duração obrigatórias (422 sem elas ou com via fora da lista), quantidade e orientação opcionais, e sai no PDF como "Via oral · 1 comprimido · de 6 em 6 horas · por 3 dias", "Quantidade: …" e "Orientação: …". Emissão antiga só com posologia livre continua saindo como "Posologia: …". O PDF lista os itens numerados com a categoria e a linha de assinatura com o CREFITO, que é obrigatório. Com `fisio.receituario.medicamentos` desligado (`false` na config do módulo), a categoria some da tela e é recusada (422). O CFM contesta o acórdão (Lei 12.842/2013) e há o PL 3206/26: o software registra quem prescreveu.
- **Regressão que defende:** receita de medicamento sem via, dose, frequência ou duração; categoria que a clínica desligou voltando pela API.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-04 · Atestado, solicitação de exames e encaminhamento · `should`
- **Aceite:** Atestado: texto do modelo + observações + afastamento do ambiente de trabalho opcional (1 a 90 dias, com a data de início), que sai como "Recomendo o afastamento do ambiente de trabalho por N dias, a partir de …, para a eficácia do tratamento fisioterapêutico (Res. COFFITO 464/2016, art. 1º, \"b\")"; mais de 90 dias → 422. Solicitação de exames: lista de exames + indicação. Encaminhamento: "Para" e motivo, os dois obrigatórios (422 sem eles). Os três exigem o CREFITO e saem com a linha de assinatura. O sistema não escreve diagnóstico nem conduta: o conteúdo clínico é o que o profissional digita (ADR 0437 §5).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-05 · Modelos da clínica · `should`
- **Aceite:** A clínica edita o texto de cada tipo com as variáveis `{paciente}`, `{data}`, `{clinica}`, `{profissional}`, `{crefito}`, `{sessoes}`; a próxima emissão usa o texto novo; documento já emitido não muda; variável desconhecida fica no texto como está; "Voltar ao padrão" apaga o ajuste. Modelo é por empresa; tipo inexistente → 404; exige `fisio.editar`.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-06 · Emitido não muda; reimpressão igual · `must`
- **Aceite:** Alterar ou apagar a emissão falha no model e no banco (trigger). Reimprimir gera o PDF do mesmo `conteudo` e grava `documento_impresso` no `activity_log` a cada via. O prontuário exportado em PDF ganha a seção "Documentos emitidos" (nº, tipo, data, quem emitiu, código).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-07 · Quem emite e de quem `[T0]` · `must`
- **Aceite:** Emitir, enviar e editar modelo exigem `fisio.editar` (403 sem); ler e reimprimir exigem `fisio.access`. A 99 pedindo paciente ou documento da 98 → 404. Paciente bloqueado não recebe documento novo (422).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-08 · Folha de acompanhamento anexa ao programa · `should`
- **Âncora:** benchmark Physitrack (folha para marcar os dias, anexa ao programa impresso).
- **Aceite:** O PDF do programa ganha a página "Meu acompanhamento": exercícios nas linhas, dias a partir da impressão nas colunas (data e dia da semana; 14 por página; padrão 2 semanas, até 4 com `?semanas=`), e a linha "Dor (0 a 10)" em branco para o paciente preencher à mão. `?semanas=0` tira a página; fora de 0..4 é recusado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-09 · Avisar o paciente pelo WhatsApp · `must`
- **Aceite:** Com número ativo no módulo Whatsapp, "Enviar pelo WhatsApp" põe na fila (202): uma mensagem com o link do portal, sem dizer qual documento é, e o PIN em outra mensagem depois. Mesmo documento no mesmo dia → 409. Sem número ativo → dois `wa.me` (link, depois código). Sem consentimento de WhatsApp → 422.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-10 · O paciente baixa pelo portal `[T0]` · `must`
- **Aceite:** O portal lista os documentos emitidos para o paciente (só título e data) e baixa o PDF por `/fisio/p/{token}/documentos-clinica/{id}/pdf`, só com PIN aceito e teleatendimento vigente (403 sem PIN). Documento de outro paciente → 404.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-11 · Assinatura ICP-Brasil com o A1 da empresa · `must`
- **Âncora:** MP 2.200-2/2001, art. 10, § 1º; ISO 32000-1 §12.8 (campo de assinatura); DOC-ICP-15.03 e PA_PAdES_AD_RB v1.3 (OID 2.16.76.1.7.1.11.1.3).
- **Aceite:** Com o certificado A1 ativo e válido da empresa (o mesmo da NF-e/NFS-e, lido pelo Modules/NfeBrasil), o PDF recebe a assinatura PAdES (`/ETSI.CAdES.detached`) na Política AD-RB: atributos assinados contentType, messageDigest, signingCertificateV2 e sigPolicyId com o OID e o hash da PA v1.3, sem signing-time; `/ByteRange` cobre o arquivo inteiro menos o `/Contents`, a CMS confere com o conteúdo e não confere com um byte trocado, e o texto diz "Assinado digitalmente com certificado ICP-Brasil de …". Sem certificado, o PDF sai igual, sem campo de assinatura, e diz "sem assinatura digital". Certificado ilegível conta como sem certificado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php` · `Modules/Fisio/Tests/Unit/AssinaturaPdfTest.php`
- **Status: 🧪**

## UC-FDC-12 · Campos do modelo preenchidos na emissão · `should`
- **Persona:** clínica que quer perguntar algo a cada emissão (turno, retorno, acompanhante) sem reescrever o texto.
- **Âncora:** benchmark Clínica nas Nuvens ("textos dinâmicos interativos": texto, data, escolha).
- **Aceite:** No texto do modelo, `{{Rótulo}}` é campo de texto, `{{Rótulo|data}}` é data e `{{Rótulo|A;B}}` é escolha. A tela da ficha e a da recepção mostram os campos na ordem do texto; o mesmo rótulo repetido é um campo só. Emitir sem preencher, com data inválida ou opção fora da lista dá 422 em `campos.N` e nada é gravado; preenchido, o valor entra no texto (data em dd/mm/aaaa, chaves do valor removidas para não virar variável). Modelo com escolha de uma opção só ou com mais de 10 campos não salva (422).
- **Regressão que defende:** campo vazio saindo no papel como `{{Rótulo}}`; valor que vira variável.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php` · `Modules/Fisio/Tests/Unit/ModelosDeDocumentoCamposTest.php` · `Modules/Fisio/Tests/Feature/FisioRecepcaoComparecimentoTest.php`
- **Status: 🧪**

## UC-FDC-13 · Conferência pública pelo QR · `must`
- **Persona:** empregador, convênio ou farmácia que recebe o papel e quer saber se é verdadeiro.
- **Âncora:** LGPD art. 11 (dado de saúde só a quem precisa); benchmark validador ITI/CFM/CFF de receita e atestado.
- **Aceite:** O PDF traz um QR e o endereço `/fisio/conferir/{código}`, onde o código é o SHA-256 do conteúdo gravado. A página, sem login, mostra clínica, tipo, número, data e quem emitiu (com CREFITO) e o código; não mostra o paciente nem o texto. Código que não existe: 404 com "Nenhum documento com este código"; código fora do formato: 404. Cada conferência grava no activity_log só empresa e documento. A página não é indexada (`X-Robots-Tag: noindex`).
- **Regressão que defende:** nome do paciente ou texto clínico em página pública; documento falso "conferido".
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-14 · e-CPF do fisioterapeuta assina o que ele emite `[T0]` · `must`
- **Persona:** fisioterapeuta que quer o documento assinado em nome dele, não da clínica.
- **Âncora:** MP 2.200-2/2001, art. 10, § 1º; ADR 0093; benchmark iClinic (certificado do profissional).
- **Aceite:** Na aba Documentos, quem tem `fisio.editar` envia o .pfx do e-CPF A1 e a senha; o arquivo precisa abrir com a senha, ter chave e estar na validade (senão 422 e nada é gravado). Fica cifrado com a chave da aplicação, uma linha por empresa e usuário, e só serve na empresa em que foi enviado. Os documentos que essa pessoa emite saem assinados com ele; quem não enviou continua com o A1 da empresa. O nome do titular vai para o papel e para a tela sem o CPF do CN. Remover volta ao A1 da empresa. O log guarda só empresa e usuário. Sem `fisio.editar`: 403. A3 (token) e certificado em nuvem ficam fora (exigem contrato com o provedor).
- **Regressão que defende:** e-CPF de um profissional assinando documento de outro ou de outra empresa; CPF impresso no papel; senha em texto claro.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php` · `Modules/Fisio/Tests/Unit/ModelosDeDocumentoCamposTest.php`
- **Status: 🧪**

## UC-FDC-15 · Acompanhante, sessão e CID no atestado, código TUSS · `should`
- **Persona:** recepção ou fisioterapeuta que precisa do papel completo para empregador e convênio.
- **Âncora:** LGPD art. 11, I (dado de saúde com consentimento específico e destacado); TUSS da ANS (código de procedimento).
- **Aceite:** A declaração aceita o nome do acompanhante (ficha e recepção) e o PDF diz "Acompanhante durante o atendimento: …". O atestado aceita uma sessão realizada (sai "Atendimento em dd/mm/aaaa, das … às …"; sessão que faltou ou de outro paciente → 422) e o CID-10, que só sai com a autorização do paciente marcada (sem ela, 422 em `cid_autorizado`; CID fora do formato, 422) e com a frase "incluído com a autorização expressa do paciente". Sem CID o atestado não fala de CID. Cada exame aceita o código TUSS de 8 dígitos (outro formato, 422), que sai ao lado do nome.
- **Regressão que defende:** diagnóstico no atestado sem autorização; atestado de sessão que não aconteceu.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php` · `Modules/Fisio/Tests/Feature/FisioRecepcaoComparecimentoTest.php`
- **Status: 🧪**

## UC-FDC-16 · Modelos com nome `[T0]` · `should`
- **Persona:** clínica com mais de um texto por tipo (atestado de retorno, de repouso) e fisioterapeuta com o próprio texto.
- **Âncora:** benchmark Clínica nas Nuvens (modelos por profissional); ADR 0093.
- **Aceite:** Além do principal, cada tipo aceita até 20 modelos com nome; "só meu" deixa o modelo visível só a quem criou. Na emissão, a ficha deixa escolher o modelo; o texto e os campos vêm dele. Modelo de outro tipo, "só meu" de outro profissional ou de outra empresa → 422 em `modelo_id`; editar ou apagar modelo de outro → 404. Apagar o modelo não muda documento já emitido. Nome e texto obrigatórios; os campos seguem as regras do UC-FDC-12.
- **Regressão que defende:** modelo de um profissional aparecendo para outro; modelo de outra empresa usado na emissão.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## UC-FDC-17 · Sugestões do que a clínica já usou `[T0]` · `could`
- **Persona:** fisioterapeuta que repete órteses, exames e destinos.
- **Âncora:** benchmark Jane (agenda de contatos na carta); ADR 0093.
- **Aceite:** A ficha recebe, deferido, até 50 destinos de encaminhamento, 50 itens de receituário e 50 exames que a própria empresa já emitiu (mais recentes primeiro, sem repetir), e a tela os oferece como sugestão nos campos. Nada é guardado à parte; não vai nome de paciente; a outra empresa não aparece.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php`
- **Status: 🧪**

## Trilha do tempo
- 2026-12-02 · Pedido [W] "nota acima de 9,75": UC-FDC-15 (acompanhante, sessão e CID autorizado no atestado, TUSS), UC-FDC-16 (modelos com nome) e UC-FDC-17 (sugestões); recepção avisa pelo WhatsApp (UC-FRC-03). E-mail ficou fora: não há consentimento de e-mail no Fisio.
- 2026-12-02 · Grade contra o mercado (iClinic, Clínica nas Nuvens, Jane, Physitrack, Memed) e decisão [W] "pode fazer": UC-FDC-12 (campos do modelo), UC-FDC-13 (QR e conferência pública), UC-FDC-14 (e-CPF do fisioterapeuta); UC-FDC-03 passa a medicamento estruturado. UC-FDC-01..11 revalidados.
- 2026-12-02 · Decisões [W] ("resolva e ligue o medicamento, tudo ligado"): medicamento no receituário ligado com posologia obrigatória (UC-FDC-03); atestado com afastamento opcional pela Res. COFFITO 464/2016 (UC-FDC-04); assinatura passa a PAdES AD-RB da ICP-Brasil (UC-FDC-11); aba Recepção para toda a clínica (UC-FRC-05).
- 2026-12-01 · Lote G (US-FISIO-085..090) — contrato nasce com o código e os testes: UC-FDC-01..11.
