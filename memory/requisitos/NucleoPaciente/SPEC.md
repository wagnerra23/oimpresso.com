---
id: requisitos-nucleopaciente-spec
module: NucleoPaciente
version: "0.15.0"
last_updated: "2026-12-04"
owners: [W]
status: rascunho
status_nota: "US-NP-001 a 005 e 007 a 010 construídas (np_auditoria, contrato de adaptador, Baixar meu histórico em JSON e PDF, convite do destino, consentimento de envio no portal, job de transferência com np_envios/np_recebimentos, Condition e DocumentReference, caixa de entrada com np_recursos_fhir e Provenance, quem recebeu + revogar no portal); 006 a fazer"
type: spec
scope: transferência do histórico do paciente por consentimento, em HL7 FHIR R4
pii: false
anchor_format: "v1"
us_count: 16
us_list:
  - US-NP-001
  - US-NP-002
  - US-NP-003
  - US-NP-004
  - US-NP-005
  - US-NP-006
  - US-NP-007
  - US-NP-008
  - US-NP-009
  - US-NP-010
  - US-NP-011
  - US-NP-012
  - US-NP-013
  - US-NP-014
  - US-NP-015
  - US-NP-016
  - US-NP-017
  - US-NP-018
related_adrs:
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0474-clinica-do-profissional-indicada-pelo-paciente
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
  - 0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada
  - 0466-paciente-comum-no-nucleopaciente-emenda-0461
  - 0485-mapa-dos-modulos-da-plataforma-de-saude-emenda-0457
---

# Especificação funcional — NucleoPaciente (núcleo do paciente)

> **Decisão:** [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) — aceita por [W] em 2026-11-28.
> **Regra:** nunca consulta entre empresas; sempre cópia enviada por ordem do titular (ADR 0093, ADR 0457 D3).
> **Convenção do ID:** `US-NP-NNN`, uma por PR da D10, cada uma em até 300 linhas.
> **Testes:** Pest no tenant fictício 98, com 99 (e 100 na US-NP-007) nos testes de isolamento ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).

## 1. User stories

### US-NP-001 · Esqueleto do módulo, `np_auditoria` só de inclusão e contrato de adaptador — **P0**

**Implementado em:** `Modules/NucleoPaciente/module.json` · `Modules/NucleoPaciente/Http/Controllers/DataController.php` · `Modules/NucleoPaciente/Database/Migrations/2026_11_28_000001_create_np_auditoria.php` · `Modules/NucleoPaciente/Entities/Auditoria.php` · `Modules/NucleoPaciente/Contracts/AdaptadorFhir.php` · `Modules/NucleoPaciente/Support/ConferenciaRecurso.php` · verificado@1d3396a (2026-11-28) — D10 PR 1; sem rota de uso nem menu até a US-NP-002

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/NpAuditoriaTest.php` · `Modules/NucleoPaciente/Tests/Feature/AdaptadorFhirContratoTest.php`

> owner: — · priority: p0 · status: done · type: story · ADR 0459 D1, D2, D4, D9, D10

**Objetivo:** existir `Modules/NucleoPaciente` com pacote próprio desligado, a auditoria que não se apaga e o contrato que os módulos donos do dado implementam.

**DoD:**
- evento de auditoria da 98 não aparece na 99 e vice-versa, com âncora positiva;
- UPDATE e DELETE em `np_auditoria` recusados pelo model (`LogicException`) e pelo banco (trigger);
- recurso de adaptador com `resourceType` trocado, tipo fora da D4, sem `id` ou com chave interna é recusado;
- pacote `nucleopaciente_module` e permissão `np.access` sem concessão padrão.

### US-NP-002 · Adaptadores do Fisio e “Baixar meu histórico” em JSON — **P0**

**Implementado em:** `Modules/Fisio/Services/Fhir/PacienteFhir.php` · `Modules/Fisio/Services/Fhir/DorFhir.php` · `Modules/Fisio/Http/Controllers/PortalHistoricoController.php` · `Modules/NucleoPaciente/Support/MontadorBundle.php` · verificado@65f267b (2026-11-28) — D10 PR 2 com `Patient` + `Observation`; `Encounter` foi para a US-NP-003 (regra da D10, o PR passaria de 300 linhas)

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/HistoricoFisioDownloadTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-NP-001 · ADR 0459 D4, D7, D10 PR 2

**Objetivo:** o paciente baixa pelo portal o próprio histórico em `Bundle` FHIR (`Patient` + `Observation` da dor 0–10).

**Contrato de rota:** `GET /fisio/p/{token}/historico.json` (`fisio.portal.historico.json`). Mesmos portões do laudo: link válido, PIN aceito e teleatendimento vigente (sem PIN = 403), mais o pacote `nucleopaciente_module` ligado na empresa do token. Link adulterado, vencido ou revogado, paciente bloqueado ou pacote desligado = 404, sem conteúdo e sem auditoria. Empresa e paciente vêm só do token assinado.

**DoD:**
- JSON igual ao exemplo fixo (`Tests/Fixtures/historico-fisio-exemplo.json` do módulo); o arquivo só tem o paciente do link; outro link = vazio (404) ou só o paciente daquele link;
- download gravado em `np_auditoria` (`download`, ator `paciente`, tipos, contagem e `sha256` do arquivo; sem conteúdo clínico);
- `Patient` mínimo (nome, nascimento, CNS se houver; sem CPF, endereço ou telefone); `Observation` com LOINC 72514-3, conferido em 2026-11-28.
- Botão na tela do portal: entregue na US-NP-003 (UC-FPP-63).

### US-NP-003 · Adaptadores `Encounter`, `QuestionnaireResponse` + botão no portal — **P0**

**Implementado em:** `Modules/Fisio/Services/Fhir/AtendimentoFhir.php` · `Modules/Fisio/Services/Fhir/QuestionarioFhir.php` · `Modules/Fisio/Http/Controllers/PortalHistoricoController.php` · `Modules/Fisio/Http/Controllers/PortalController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.tsx` · verificado@e578f1e (2026-11-29) — D10 PR 3 em parte: `Condition`, `DocumentReference` e o PDF foram para a US-NP-010 (regra da D10, o PR passaria de 300 linhas)

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/HistoricoFisioDownloadTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-NP-002 · ADR 0459 D4, D7, D10 PR 3

**Objetivo:** pôr no pacote os atendimentos e os questionários e dar ao paciente o botão na tela do portal.

**DoD:**
- `Encounter` um por atendimento fechado em `fisio_records` (avaliação, evolução, telemonitoramento; sem rascunho, sem adendo), só tipo, presencial ou remoto (`AMB`/`VR`) e data, sem o corpo clínico nem quem atendeu;
- `QuestionnaireResponse` com as respostas como dadas e o `Questionnaire` por URL nossa (`https://oimpresso.com/fhir/Questionnaire/{instrumento}|{versão}`), sem escore nem subescala (D8);
- cartão "Seu histórico" no Hoje do portal só com o pacote do núcleo ligado, com o UC-FPP-63 no `Portal.casos.md`;
- JSON igual ao exemplo fixo atualizado, comparado sem depender da ordem das chaves; ids sem chave interna.

### US-NP-004 · Convite gerado pelo destino (`np_convites`) — **P0**

**Implementado em:** `Modules/NucleoPaciente/Database/Migrations/2026_11_29_000001_create_np_convites.php` · `Modules/NucleoPaciente/Entities/Convite.php` · `Modules/NucleoPaciente/Support/Convites.php` · `Modules/NucleoPaciente/Http/Controllers/ConviteController.php` · `Modules/NucleoPaciente/Routes/web.php` — D10 PR 4; o portal da origem passa a usar o código na tela da US-NP-005

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/NpConvitesTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-NP-001 · ADR 0459 D2, D3, D10 PR 4

**Objetivo:** o destino gera um código curto que o paciente leva ao portal da origem.

**Contrato de rota:** `POST /nucleo-paciente/convites` (`nucleopaciente.convites.store`, 201 com o código, mostrado uma vez só) e `POST /nucleo-paciente/convites/{id}/revogar` (`nucleopaciente.convites.revogar`). Sem login = 302 `/login` (401 em JSON); pacote `nucleopaciente_module` desligado = 404; sem `np.convite.criar` (nasce desligada) = 403; convite de outra empresa = 404; já usado ou revogado = 409.

**DoD:**
- só hash no banco (HMAC-SHA256 com a chave da aplicação); vence em 7 dias (`convite_validade_dias`); uso único;
- código adulterado, vencido, usado ou revogado = mesmo estado vazio (`null`); o destino vem só do código;
- criação, uso e revogação gravam `convite_criado`, `convite_usado` e `convite_revogado` em `np_auditoria` do destino;
- o banco recusa DELETE, troca de código, empresa ou validade, e desfazer uso ou revogação.

### US-NP-005 · Tela de consentimento de envio (`np_consentimentos`) + exportação como `Consent` — **P0**

**Implementado em:** `Modules/NucleoPaciente/Database/Migrations/2026_11_29_000002_create_np_consentimentos.php` · `Modules/NucleoPaciente/Entities/Consentimento.php` · `Modules/NucleoPaciente/Support/ConsentimentosEnvio.php` · `Modules/Fisio/Http/Controllers/PortalEnvioController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/EnvioHistorico.tsx` — D10 PR 5; grava só a autorização, o envio é a US-NP-007

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/NpConsentimentosTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-NP-004 · ADR 0459 D2, D5, D10 PR 5

**Objetivo:** o paciente escolhe destino, finalidade, tipos de dado, período e validade.

**Contrato de rota:** `GET /fisio/p/{token}/envio` (`fisio.portal.envio.show`) e `POST /fisio/p/{token}/envio` (`fisio.portal.envio.store`, 201). Mesmos portões do "Baixar meu histórico": sem PIN aceito = 403; link inválido ou pacote `nucleopaciente_module` desligado = 404. Código inexistente, vencido, revogado ou da própria empresa = 422 com a mesma mensagem. Empresa e paciente vêm só do token; o destino só do código (`Convites::resolver()`, que não gasta o código — o uso único é do job).

**DoD:**
- trigger recusa DELETE; revogar preenche `revoked_at` e fica como prova;
- versão do texto mostrado vem da config (`consentimento_texto_versao`), e o `sha256` do texto é gravado;
- `Consent` FHIR R4 com `provision.class` = `Patient` + tipos, `dataPeriod`, `purpose`, sem chave interna;
- `consentimento_dado` em `np_auditoria` da origem.

**Ficou de fora (anotado):** finalidade "cópia pessoal" — é o "Baixar meu histórico" (D7), sem convite; tipos `Condition`/`DocumentReference` entram na tela quando os adaptadores da US-NP-010 existirem (a tela só oferece o que já tem adaptador); IP e user agent não são gravados (a ADR não pede; minimização).

### US-NP-006 · Texto de revogação e de guarda antes de confirmar — **P1**

**Implementado em:** _pendente_ — parcial em 2026-12-08. Feito: o texto de revogação e guarda antes de "Li e autorizo" (`Modules/NucleoPaciente/Config/config.php`, `consentimento_texto` versão `np-envio-v2`, mostrado em `Modules/Fisio/Resources/js/Pages/Fisio/Public/EnvioHistorico.tsx`). Falta: o prazo de guarda por tipo de destino, [a conferir] com a consultoria LGPD (ADR 0459 D6); até lá o texto fala da guarda do destino sem número

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/NpTextoRevogacaoTest.php` (UC-FEH-10)

> owner: — · priority: p1 · status: doing · type: story · blocked_by: US-NP-005 · ADR 0459 D6, D10 PR 6

**Objetivo:** a tela diz, antes do envio, que revogar só vale para os próximos envios e qual a guarda do destino.

**DoD:**
- texto aparece antes de confirmar;
- prazo de guarda por tipo de destino conferido com a consultoria LGPD antes do PR [a conferir].

### US-NP-007 · Job `TransferenciaPorConsentimento` + `np_envios` + `np_recebimentos` — **P0**

**Implementado em:** `Modules/NucleoPaciente/Jobs/TransferenciaPorConsentimento.php` · `Modules/NucleoPaciente/Database/Migrations/2026_11_29_400001_create_np_envios.php` · `Modules/NucleoPaciente/Database/Migrations/2026_11_29_400002_create_np_recebimentos.php` · `Modules/NucleoPaciente/Entities/Envio.php` · `Modules/NucleoPaciente/Entities/Recebimento.php` · `Modules/NucleoPaciente/Support/Convites.php` · `Modules/Fisio/Http/Controllers/PortalEnvioController.php` — D10 PR 7; o recebimento fica pendente, aceitar e recusar é a US-NP-008

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/NpTransferenciaTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-NP-005 · ADR 0459 D3, D9, D10 PR 7

**Objetivo:** único ponto que escreve em duas empresas, com o destino vindo só do convite assinado.

**Como funciona:** o portal grava o consentimento e põe o job na fila só com ids (empresa de origem, consentimento e as classes dos adaptadores do Fisio; o núcleo não importa o Fisio). Numa transação, o job relê o consentimento na origem e o convite; revogado, vencido, já enviado ("uma vez"), convite inválido ou paciente indisponível = nada sai e `envio_bloqueado` (com o motivo) na auditoria da origem. Senão gasta o convite (uso único, no primeiro envio), monta o `Bundle` só com `Patient` + os tipos e o período do consentimento e grava `np_envios` + `envio` na origem e `np_recebimentos` (pendente) + `recebimento` no destino, com o mesmo `sha256`.

**DoD:**
- teste cross-tenant da D9 inteiro (98 × 99 × 100, cada negativo com âncora positiva);
- revogado antes do job = nada sai, e a auditoria da origem registra.

**Ficou de fora (anotado):** cifragem do JSON em repouso (D2, a conferir); quem dispara os envios seguintes do consentimento contínuo (hoje só o do consentimento); `Provenance` (US-NP-008).

### US-NP-008 · Caixa de entrada no destino: aceitar, recusar e materializar — **P0**

**Implementado em:** `Modules/NucleoPaciente/Database/Migrations/2026_11_30_100001_create_np_recursos_fhir.php` · `Modules/NucleoPaciente/Entities/RecursoFhir.php` · `Modules/NucleoPaciente/Support/CaixaEntrada.php` · `Modules/NucleoPaciente/Http/Controllers/RecebimentoController.php` · `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Recebimentos/Index.tsx` — D10 PR 8; permissão `np.recebimento.decidir`, sem item de menu

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-NP-007 · ADR 0459 D2, D10 PR 8

**Objetivo:** o destino aceita ou recusa cada pacote e vincula a um paciente local.

**Como funciona:** a caixa lista só os pendentes da empresa da sessão (origem, tipos, a pessoa do `Patient`). Aceitar exige escolher um contato da própria empresa (outro = 404; nada é casado sozinho); numa transação, com o recebimento travado e ainda pendente, recalcula o sha256 do pacote; divergente = recusa com `recusa`/`pacote_adulterado` na auditoria. Senão grava cada recurso do Bundle em `np_recursos_fhir` (paciente local, `envio_uuid` e empresa de origem, sha256 do pacote; mesmo recurso da mesma origem = versão nova) e um `Provenance` (alvos, origem, quando, sha256), marca o recebimento aceito e audita `aceite`. Recusar só registra a decisão e audita `recusa`.

**DoD:**
- recusado não materializa em `np_recursos_fhir`;
- aceito guarda `sha256` igual ao do envio e gera `Provenance`.

**Contrato de rota:** `GET /nucleo-paciente/recebimentos` (página, lista deferida), `GET /nucleo-paciente/recebimentos/pacientes?q=` (JSON id + nome), `POST /nucleo-paciente/recebimentos/{id}/aceitar` e `.../recusar`. Sem login 302 /login; pacote `nucleopaciente_module` desligado 404; sem `np.recebimento.decidir` 403; recebimento ou paciente de outra empresa 404; já decidido 409.

**Ficou de fora (anotado):** cifragem do JSON em repouso (D2, a conferir); item de menu (decisão [W]); `DocumentReference` no `Modules/Arquivos` do destino (D4).

### US-NP-009 · “Quem recebeu meus dados” no portal + revogar — **P1**

**Implementado em:** `Modules/NucleoPaciente/Support/RevogacaoConsentimento.php` · `Modules/Fisio/Http/Controllers/PortalEnvioController.php` · `Modules/Fisio/Routes/web.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/EnvioHistorico.tsx` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/QuemRecebeu.tsx` — D10 PR 9; lista e revogação na mesma tela do envio (UC-FEH-06..09)

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/NpRevogacaoTest.php`

> owner: — · priority: p1 · status: done · type: story · blocked_by: US-NP-007 · ADR 0459 D6, D9, D10 PR 9

**Objetivo:** o paciente vê quem recebeu o quê e revoga.

**Contrato de rota:** a lista é a prop adiada `autorizacoes` de `GET /fisio/p/{token}/envio` (`fisio.portal.envio.show`); revogar é `POST /fisio/p/{token}/envio/{consentimento}/revogar` (`fisio.portal.envio.revogar`, 200). Mesmos portões das irmãs: sem PIN aceito = 403; link adulterado ou pacote `nucleopaciente_module` desligado = 404; autorização de outro paciente ou de outra empresa = 404, sem gravar. Empresa e paciente vêm só do token.

**DoD:**
- lista só eventos do próprio paciente (autorizações, com destino, tipos, período, data e a situação de cada pacote no destino);
- revogar cancela os pacotes pendentes ainda não aceitos (`np_recebimentos` pendente → `cancelado`, no destino do consentimento, numa transação com a mesma trava do job); o já aceito e o de outro paciente não mudam;
- `consentimento_revogado` em `np_auditoria` da origem; revogar de novo não grava outra vez;
- a tela diz que revogar vale só para os próximos envios.

**Ficou de fora (anotado):** auditoria do cancelamento no destino (o recebimento guarda `decidido_em`; a caixa de entrada é a US-NP-008); motivo da revogação.

### US-NP-010 · Adaptadores `Condition`, `DocumentReference` + PDF legível — **P0**

**Implementado em:** `Modules/Fisio/Services/Fhir/DiagnosticoFhir.php` · `Modules/Fisio/Services/Fhir/DocumentoFhir.php` · `Modules/NucleoPaciente/Support/HistoricoLegivel.php` · `Modules/Fisio/Http/Controllers/PortalHistoricoController.php` · `Modules/Fisio/Resources/views/pdf/historico.blade.php` · `Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.tsx` — D10 PR 3 (resto); limite do binário em `nucleopaciente.documento_max_kb`

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/HistoricoFisioPdfTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-NP-003 · ADR 0459 D4, D7, D10 PR 3

**Objetivo:** completar os tipos de dado da D5 e entregar a cópia legível em PDF (o resto do PR 3 da D10).

**DoD:**
- `Condition` só com fonte registrada por profissional ou informada pelo paciente;
- `DocumentReference` de exames, receitas e laudo biopsicossocial; limite de tamanho do binário [a conferir];
- PDF com os mesmos itens do JSON, com botão ao lado do JSON no cartão "Seu histórico".

**Contrato de rota:** `GET /fisio/p/{token}/historico.pdf` (`fisio.portal.historico.pdf`). Mesmos portões do JSON: sem PIN aceito = 403; link adulterado, vencido ou revogado, paciente bloqueado ou pacote `nucleopaciente_module` desligado = 404, sem auditoria. Grava `download` em `np_auditoria` com `formato` `pdf_legivel`, tipos, contagem, `sha256` do PDF e `itens_sha256` das linhas (as mesmas que o JSON gera).

**Como ficou:** `Condition` só do CID escrito na identificação do laudo biopsicossocial finalizado e vigente (o corrigido e o rascunho ficam fora; sem CID, nenhuma); `DocumentReference` dos documentos no prontuário (não tirados da lista; pendente e recusado do portal ficam fora) e do PDF do laudo vigente, com o binário em base64 até o limite — acima, o item vai com o tamanho e o aviso de pedir à clínica.

**Decisões abertas para [W]:** (1) limite do binário: `documento_max_kb` = 2048 por arquivo, default conservador desta entrega [a conferir]; (2) o "diagnóstico informado" dos dados sociais (`fisio_patient_social.diagnostico_cid`) seria a fonte "informado pelo paciente", mas a US-FISIO-061 diz que esse dado não vai ao portal — ficou fora até [W] decidir; (3) `Condition` e `DocumentReference` ainda não entram em `tipos_envio` da tela de envio: dependem do job da US-NP-007.

### US-NP-011 · Compartilhamento autorizado pelo paciente, profissional por profissional — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0474 D2..D5 (emenda à 0459 D3) · PR C4

**Implementado em:** `Modules/NucleoPaciente/Database/Migrations/2026_12_03_500001_create_np_compartilhamentos.php` · `Modules/NucleoPaciente/Support/ConvitesProfissionais.php` · `Modules/NucleoPaciente/Support/Compartilhamentos.php` · `Modules/NucleoPaciente/Support/LeituraCompartilhada.php` · `Modules/NucleoPaciente/Contracts/FonteDoPaciente.php` · verificado@99cf2da (2026-12-03)

**Testado em:** `Modules/Clinica/Tests/Feature/ClinicaConviteContratoTest.php` · `Modules/Clinica/Tests/Feature/ClinicaCompartilhamentoContratoTest.php`

**Objetivo:** o paciente convida o profissional dele e decide o que ele vê, sem copiar banco entre empresas.

**DoD:**
- convite do paciente com link de 48 caracteres, só o sha256 no banco, uso único, 7 dias, contato só mascarado; WhatsApp pelo contrato `EnviaConviteWhatsapp` ou e-mail;
- `np_compartilhamentos` na empresa do paciente, destino fixo (trigger), 4 permissões, muda e revoga na hora; revogado não volta;
- `LeituraCompartilhada` é o único ponto em que a clínica lê a empresa do paciente: relê a autorização a cada leitura, pede ao dono pelo `FonteDoPaciente` (FHIR `Task` e `DocumentReference` sem binário) e audita `leitura_compartilhada` nas duas pontas;
- `np_contribuicoes` guarda só o fato do atendimento (data, profissão, título), só com `escrever_plano`; só inclusão (trigger + model).

### US-NP-012 · Prontuário portátil: exportar e importar FHIR e PDF com autoria e assinatura (PR E1) — **P0**

> owner: wagner · priority: p0 · status: done · type: story · fase: Encantar e vender · ADR 0478

**Implementado em:** `Modules/NucleoPaciente/Support/ProntuarioPortatil.php` · `Modules/NucleoPaciente/Contracts/FonteDeAutoria.php` · `Modules/NucleoPaciente/Entities/Importacao.php` · `Modules/NucleoPaciente/Database/Migrations/2026_12_03_100001_create_np_importacoes.php` · `Modules/Fisio/Services/Fhir/AutoriaFhir.php`

**Testado em:** `Modules/Fisio/Tests/Feature/FisioJornadaE1ContratoTest.php` (UC-FPO-01..05)

**Objetivo:** `ProntuarioPortatil` exporta o bundle com Provenance e assinatura por recurso (contrato `FonteDeAutoria`) e importa FHIR/PDF de outro sistema em `np_importacoes`, guardado como chegou.

**DoD:**
- Auditoria `importacao` em `np_auditoria`, sem conteúdo clínico.
- Tela no Fisio: `Fisio/Prontuario/Portabilidade` (UC-FPO-01..05).

### US-NP-013 · Paciente comum no núcleo: `np_pacientes`, cópia do Fisio com o mesmo id e porta única (lote N2) — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0466 itens 1-4 · ADR 0485 D6

**Implementado em:** `Modules/NucleoPaciente/Database/Migrations/2026_12_04_000001_create_np_pacientes.php` · `Modules/NucleoPaciente/Entities/Paciente.php` · `Modules/Fisio/Database/Migrations/2026_12_04_000002_copia_pacientes_para_o_nucleo.php` · `Modules/Fisio/Entities/Patient.php` · `Modules/LinhaCuidado/Services/PacientesDaLinha.php`

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/PacienteComumN2ContratoTest.php` (UC-NP2-01..05)

**Objetivo:** o paciente comum passa a ser do NucleoPaciente. `np_pacientes` (empresa, contato, situação, responsável, bloqueio) com um paciente por contato na empresa. Cada linha de `fisio_patients` é copiada com o mesmo id, sem apagar nada; a ficha do Fisio passa a nascer com o id do paciente do núcleo e guarda `paciente_id`. LinhaCuidado, Medicina, ServicoSocial e Associações leem o paciente pelo Model do núcleo.

**DoD:**
- Cópia idempotente, com contagem por empresa no log da migration (`[N2] empresa X: fisio=N nucleo=M`).
- Bloquear a ficha do Fisio bloqueia o paciente do núcleo.
- Clínica sem o Fisio tem paciente.
- Tier 0: a empresa 98 não vê paciente da 99 pelo núcleo nem pela porta do LinhaCuidado.
- Fora: a casca do app do paciente (ADR 0485 D4) e a tela de Pacientes no núcleo (ADR 0466 item 5).

### US-NP-014 · App do paciente, etapa 1: link + PIN, aparelhos, sessão e cartões no núcleo (ADR 0485 D4) — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0485 D4 · depende da US-NP-013

**Implementado em:** `Modules/NucleoPaciente/Services/Portal/AcessoDoPortal.php` · `Modules/NucleoPaciente/Services/Portal/AparelhosDoPortal.php` · `Modules/NucleoPaciente/Services/Portal/SessaoDoPortal.php` · `Modules/NucleoPaciente/Services/Portal/ExtensoesDoPortal.php` · `Modules/NucleoPaciente/Contracts/CartaoDoPortal.php` · `Modules/NucleoPaciente/Entities/PortalToken.php`

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/AppDoPacienteD4ContratoTest.php` (UC-NPP-01..05)

**Objetivo:** o motor do app do paciente passa a ser do núcleo: o link com PIN e trava, o "lembrar este aparelho", a sessão e o contrato dos cartões de outros módulos. O paciente do núcleo recebe link mesmo sem ficha do Fisio. O Fisio vira cliente desse motor, sem mudar o que o paciente vê: mesmos links, mesmas tabelas, mesma URL e o mesmo pacote liberando o app (`nucleopaciente.portal.pacotes`).

**DoD:**
- Link emitido pelo núcleo ou pelo Fisio é o mesmo link (um vivo por paciente); os links já enviados seguem valendo.
- O cartão da terapia ocupacional entra pelo contrato do núcleo.
- Tier 0: token de uma empresa não resolve paciente de outra.
- Fora (etapa 2, US própria no próximo PR): rotas e telas do app no núcleo com endereço próprio e redirecionamento do `/fisio/p/{token}`, consentimentos e agenda.

### US-NP-015 · App do paciente, etapa 2: endereço próprio `/paciente/{token}`, consentimentos e agenda no núcleo (ADR 0485 D4) — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0485 D4 · depende da US-NP-014

**Implementado em:** `Modules/NucleoPaciente/Http/Controllers/App/AppDoPacienteController.php` · `Modules/NucleoPaciente/Services/Portal/ConsentimentosDoApp.php` · `Modules/NucleoPaciente/Services/Portal/AgendaDoApp.php` · `Modules/NucleoPaciente/Contracts/FonteDeAgendaDoPortal.php` · `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/App.tsx`

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/AppDoPacienteContratoTest.php` (UC-NPA-01..08)

**Objetivo:** o app do paciente ganha endereço no núcleo, `/paciente/{token}`, para qualquer paciente, com ou sem ficha no Fisio. Entra com o mesmo link e PIN; o consentimento de teleatendimento é do núcleo (mesma tabela, os aceites já dados seguem valendo); o início junta os cartões de cada módulo (a Fisioterapia vira cartão), as próximas consultas de todas as agendas (Fisio e recepção da Clínica, pelo contrato `FonteDeAgendaDoPortal`) e as autorizações do paciente. `/fisio/p/{token}` de quem não tem ficha leva para o app do núcleo.

**DoD:**
- Nada do paciente antes do PIN e do consentimento de teleatendimento (decidido no servidor).
- Consentimento dado no app vale no Fisio e vice-versa; revogar desliga nos dois.
- Consultas só leitura; marcar e cancelar seguem na agenda do módulo dono.
- Tier 0: token de uma empresa não abre paciente de outra; PIN de um link não destrava outro.
- Fora (etapa 3): portal da associada e tela da TO como cartões do app; histórico (baixar/enviar) e app instalável no endereço novo; o paciente com ficha no Fisio continua entrando por `/fisio/p/{token}`.

### US-NP-016 · App do paciente, etapa 3: a tela da TO pelos portões do núcleo, para quem não tem ficha no Fisio (ADR 0485 D4) — **P1**

> owner: wagner · priority: p1 · status: done · type: story · ADR 0485 D4 · depende da US-NP-015

**Implementado em:** `Modules/TerapiaOcupacional/Services/Portal/PortalDaTo.php` · `Modules/TerapiaOcupacional/Services/Pacing/DiarioDePacing.php` · `Modules/TerapiaOcupacional/Http/Controllers/PortalPacienteController.php`

**Testado em:** `Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalAppPacienteContratoTest.php` (UC-TOD-06)

**Objetivo:** depois da etapa 2, o cartão do diário de pacing aparecia no app do núcleo também para paciente sem ficha no Fisio, mas a tela da TO conferia o link pelo Fisio e respondia "link inválido". A tela da TO passa a usar os portões do núcleo (link, PIN, consentimento de teleatendimento) e o "voltar" leva ao início do app.

**DoD:**
- Paciente só da TO entra pelo app do núcleo, vê o cartão e abre o diário.
- Sem ficha no Fisio, o aviso de pico seguido de queda fica registrado como `sem_ficha` (o envio do WhatsApp é do Fisio).
- Portões iguais para quem tem ficha (UC-TOD-01..05 seguem verdes).
- Fora: área da associada como cartão do app — ela tem link e PIN próprios (`/associacoes/m/{token}`), e juntar exige decidir qual link a associada recebe.

### US-NP-017 · Lista "Pacientes" da SAÚDE: o cadastro único, de todas as profissões, com o alcance do Dossiê (ADR 0466 item 5) — **P1**

> owner: wagner · priority: p1 · status: done · type: story · ADR 0466 item 5 · ADR 0485 D1 · depende da US-NP-013

**Implementado em:** `Modules/NucleoPaciente/Http/Controllers/PacientesController.php` · `Modules/NucleoPaciente/Contracts/AlcanceDosPacientes.php` · `Modules/LinhaCuidado/Services/AlcanceDaLinha.php` · `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Pacientes/Index.tsx`

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/ListaDePacientesContratoTest.php` (UC-NPL-00..04)

**Objetivo:** o item "Pacientes" da SAÚDE abria a lista do Fisio, que só mostra quem tem ficha de fisioterapia. Passa a abrir `/pacientes`, a lista do cadastro único (`np_pacientes`), em que cada linha abre o Dossiê.

**DoD:**
- Quem vê quem é a regra do Dossiê, entregue pelo contrato `AlcanceDosPacientes` (o LinhaCuidado implementa): com `linhacuidado.carteira` todos da empresa; sem ela, só os pacientes dos planos em que a pessoa está na equipe. Sem o contrato ou fora do alcance, 404.
- Filtro por situação (ativos, bloqueados, todos) e busca pelo nome; lista deferida, 25 por página.
- Sem a Linha de cuidado ligada, o menu segue abrindo a lista do Fisio.
- Fora: cadastrar paciente (fica na lista de cada profissão) e busca por CPF ou celular.

### US-NP-018 · App do paciente, etapa 4: o associado entra pelo app, com um link só, e a associação vira cartão (ADR 0488) — **P0**

> owner: wagner · priority: p0 · status: planned · type: story · ADR 0488 · ADR 0485 D4 · depende da US-NP-016

**Objetivo:** o associado recebe só o link do app do paciente (`/paciente/{token}`); a área da associação
vira um cartão (Carteira e laudo, mensalidade, assembleia, direitos, Minha aposentadoria, Meus
profissionais) e as telas dela passam pelos portões do núcleo. O link antigo `/associacoes/m/{token}` leva
ao novo.

**DoD:**
- Passo a: associada vira paciente do núcleo pela porta única e o link sai do núcleo; quem já tinha PIN da
  área do associado continua entrando (teste prova).
- Passo b: cartão da associação pelo `CartaoDoPortal`; telas da associada pelos portões do núcleo
  (UC-AMB-01, 03, 20, 21 provados por eles).
- Passo c: `/associacoes/m/{token}` válido leva a `/paciente/{token}` da mesma pessoa; inválido segue
  "link inválido".
- Passo d: as autorizações da associação na mesma tela de autorizações do app, cada uma separada.
- Tier 0: token de uma empresa não abre associada nem paciente de outra.

**Implementado em (passos c e d):** `Modules/Associacoes/Services/Portal/PortaDaAssociada.php` · `Modules/Associacoes/Http/Controllers/PortalLinkController.php` · `Modules/Associacoes/Services/LinkDoAppDaAssociada.php` · `Modules/NucleoPaciente/Contracts/AutorizacoesDoPortal.php` · `Modules/Associacoes/Services/Portal/AutorizacoesDaAssociacao.php` · teste `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` (UC-AMB-32). O passo c nasceu em 2026-12-05 como redirecionamento do link antigo ao app (`LinkAntigoParaOApp`, ligado em produção pelo #11998) e, no mesmo dia, virou remoção por decisão [W] ("pode remover o link antigo, ninguém vai usar mais"): o link antigo da área, com PIN próprio, deixou de abrir (cai em "link inválido"), "Gerar link" e o cadastro pelo QR entregam só o link do app, e o redirecionamento saiu. As telas `/associacoes/m/{token}` continuam, abertas pelo link do app (o cartão da associação as usa). Nenhum dado foi apagado.

**Testado em:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` (UC-AMB-32) · `Modules/Associacoes/Tests/Feature/TelasDaAssociadaPeloAppContratoTest.php` (UC-AMB-22)

## 2. Fora desta especificação

RNDS, Argus, pesquisa e exportação sem identificação, servidor FHIR externo, casamento automático de pacientes entre empresas e qualquer interpretação de dado (ADR 0459 "Fora desta decisão").

## Histórico

- 2026-11-28 — criação a partir da ADR 0459 D10 (9 US); US-NP-001 construída.
- 2026-11-28 — US-NP-002 construída com `Patient` + `Observation`; `Encounter` e o botão na tela passaram para a US-NP-003.
- 2026-11-29 — US-NP-003 construída com `Encounter`, `QuestionnaireResponse` e o botão no portal; `Condition`, `DocumentReference` e o PDF passaram para a US-NP-010.
- 2026-11-29 — US-NP-004 construída: `np_convites`, rotas de gerar e revogar (JSON) e o serviço que a origem e o job usam para conferir e consumir o código.
- 2026-11-29 — US-NP-005 construída: `np_consentimentos`, tela de consentimento no portal do Fisio e exportação como `Consent`; nada é enviado ainda (US-NP-007).
- 2026-11-29 — US-NP-007 construída: job `TransferenciaPorConsentimento`, `np_envios` (origem, só inclusão) e `np_recebimentos` (destino, pendente); o portal põe o job na fila ao gravar o consentimento.
- 2026-11-29 — US-NP-010 construída: `Condition` (CID do laudo biopsicossocial vigente), `DocumentReference` (prontuário + laudo, binário até `documento_max_kb`) e o PDF legível ao lado do JSON (UC-FPP-64).
- 2026-11-30 — US-NP-008 construída: caixa de entrada do destino (aceitar vinculando a paciente local, recusar), `np_recursos_fhir` só de inclusão e `Provenance` no aceite.
- 2026-12-03 · v0.8.0 — US-NP-011 (PR C4 · ADR 0474): convite do paciente ao profissional, compartilhamento por profissional com 4 permissões, leitura autorizada na hora e escrita do fato no plano.
- 2026-12-03 · v0.9.0 — US-NP-012 (PR E1 · ADR 0478): prontuário portátil — exportar com Provenance e assinatura, importar FHIR/PDF como chegou (`np_importacoes`).
- 2026-12-04 · v0.10.0 — US-NP-013 (lote N2 · ADR 0466 · ADR 0485 D6): `np_pacientes`, cópia de `fisio_patients` com o mesmo id e porta única pelo Model do núcleo.
- 2026-12-04 · v0.11.0 — US-NP-014 (ADR 0485 D4, etapa 1): link + PIN, aparelhos, sessão e cartões do app do paciente passam ao núcleo; o Fisio vira cliente.
- 2026-12-04 · v0.12.0 — US-NP-015 (ADR 0485 D4, etapa 2): `/paciente/{token}` no núcleo, consentimentos e agenda pelo contrato; Fisioterapia vira cartão.
- 2026-12-04 · v0.13.0 — US-NP-016 (ADR 0485 D4, etapa 3): tela da TO pelos portões do núcleo.
- 2026-12-04 · v0.14.0 — US-NP-017 (ADR 0466 item 5): lista `/pacientes` do cadastro único, com o alcance do Dossiê pelo contrato `AlcanceDosPacientes`.
- 2026-12-04 · v0.15.0 — US-NP-018 (ADR 0488): etapa 4 do app do paciente — o associado entra pelo app com um link só e a associação vira cartão. Planejada; nasceu como US-NP-017 no PR #11957 e foi renumerada porque o número foi usado pela lista de Pacientes (#11946).
