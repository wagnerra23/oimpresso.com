---
id: requisitos-medicina-spec
module: Medicina
version: "0.3.0"
last_updated: "2026-12-08"
owners: [W]
status: ativo
status_nota: "Lote 2 em construção: US-MED-001, 003, 004, 005 e 014 entregues; 002 (Memed), 006 e 007 planejadas (MVP todo); Premium backlog"
type: spec
scope: "Medicina (prontuário médico da linha de cuidado)"
pii: false
us_count: 14
us_list:
  - US-MED-001
  - US-MED-002
  - US-MED-003
  - US-MED-004
  - US-MED-005
  - US-MED-006
  - US-MED-007
  - US-MED-008
  - US-MED-009
  - US-MED-010
  - US-MED-011
  - US-MED-012
  - US-MED-013
  - US-MED-014
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
---

# Especificação funcional — Medicina (prontuário médico da linha de cuidado)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-MED-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba Medicina.

**Estado (2026-12-01):** US-MED-001, 003 e 005 entregues em `Modules/Medicina`; o resto do MVP segue planejado.

**Critério de pronto do MVP:** o médico atende, receita pela Memed, calcula o ACR 2016 e emite o laudo assinado que entra no laudo biopsicossocial.

## 1. User stories — MVP (lote 2, fase 1)

### US-MED-001 · Prontuário SOAP com CID-10, alergias e medicamentos em uso — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 2 · ADR 0461

**Implementado em:** `Modules/Medicina/Database/Migrations/2026_12_01_200001_create_medicina_tables.php` · `Modules/Medicina/Entities/Medico.php` · `Modules/Medicina/Entities/Registro.php` · `Modules/Medicina/Entities/Alergia.php` · `Modules/Medicina/Entities/Medicamento.php` · `Modules/Medicina/Http/Controllers/MedicinaController.php` · `Modules/Medicina/Http/Controllers/MedicosController.php` · `Modules/Medicina/Http/Controllers/ProntuarioController.php` · `Modules/Medicina/Http/Controllers/AlergiasMedicamentosController.php` · `Modules/Medicina/Config/config.php` (CID-10 favoritos) · `resources/js/Pages/Medicina/Index.tsx` · `resources/js/Pages/Medicina/Prontuario.tsx`

**Testado em:** `Modules/Medicina/Tests/Feature/MedicinaEsquemaContratoTest.php` · `Modules/Medicina/Tests/Feature/MedicinaIndexTelaContratoTest.php` · `Modules/Medicina/Tests/Feature/MedicinaProntuarioContratoTest.php`

**Objetivo:** o médico registra a consulta em SOAP, com CID-10 (M79.7 favorito), alergias e medicamentos em uso.

**DoD:**
- registro sem exclusão, com adendo;
- guarda de 20 anos (CFM 1.821/2007).

**Casos:** `resources/js/Pages/Medicina/Index.casos.md` (UC-MED-00..02) · `resources/js/Pages/Medicina/Prontuario.casos.md` (UC-MEDP-01, 02, 05).

**Nota de entrega:** o perfil do médico (CRM, UF, especialidade, RQE) é cadastrado pela gestão (`medicina.gerir`), nunca autodeclarado. O registro é só inclusão no Model e no banco (trigger); correção é adendo, que herda o sigilo da consulta. `guardar_ate` = data do registro + 20 anos. Alergia e medicamento não se apagam: ficam inativos/suspensos. O CID-10 aceita qualquer código bem formado; a config traz 13 favoritos da linha da fibromialgia, com M79.7 primeiro.

### US-MED-002 · Receita pela Memed embutida — **P0**

**Implementado em:** `Modules/Medicina/Http/Controllers/ReceitaController.php` · `Modules/Medicina/Contracts/PrescricaoEletronica.php` · `Modules/Medicina/Config/config.php` (`memed.habilitado`) · `Modules/Medicina/Routes/web.php` (`receitas.*`)

> owner: — · priority: p0 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** receitar pela Memed dentro do prontuário, sem prescritor próprio.

**DoD:**
- antes de integrar, confirmar se a Memed cobre a receita de controle especial pelo SNCR (RDC 1.000/2025) [a conferir];
- nenhum cálculo de dose no oimpresso.

**Plano (ponto de integração já no código, sem implementação):**
1. Confirmar com a Memed a cobertura do SNCR (controle especial) e o contrato comercial [a conferir].
2. Implementar um adaptador que cumpra `Modules/Medicina/Contracts/PrescricaoEletronica.php` (`iniciar` e `itensDaPrescricao`), com `business_id` explícito, e ligá-lo no provider atrás de `medicina.memed.habilitado`.
3. Botão "Receitar pela Memed" no prontuário embute o prescritor; ao concluir, os itens entram em `med_medicamentos` com `origem = memed` e `prescricao_externa_id` (as colunas já existem).
4. Teste de contrato com o adaptador falso: nenhum campo de dose é gravado ou calculado no oimpresso.

**Testado em:** `Modules/Medicina/Tests/Feature/MedicinaReceitaMemedContratoTest.php`

**Casos:** `resources/js/Pages/Medicina/Prontuario.casos.md` (UC-MEDP-18, UC-MEDP-19).

**Nota de entrega (2026-12-08):** entregue só o lado que não depende da Memed. As rotas `receitas.iniciar` e `receitas.store` respondem 404 enquanto `MEDICINA_MEMED_HABILITADO` for falso ou não houver adaptador ligado a `PrescricaoEletronica`. Com os dois, a receita concluída entra nos medicamentos em uso com `origem = memed` e o id externo, sem duplicar, só com nome e posologia como a Memed devolveu: nenhum campo de dose é lido ou calculado no oimpresso. O teste usa um adaptador falso. **Bloqueio registrado:** (1) confirmar com a Memed a cobertura da receita de controle especial pelo SNCR (RDC Anvisa 1.000/2025) e (2) o contrato comercial, que dá o token de parceiro. Sem isso não há adaptador real nem o botão que embute o prescritor no prontuário, que segue mostrando "em breve".

### US-MED-003 · Escores calculados com gráfico — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 2 · ADR 0461

**Implementado em:** `Modules/Medicina/Services/Questionarios.php` · `Modules/Medicina/Services/AvaliacaoAcrAssinada.php` · `Modules/Medicina/Entities/Escore.php` · `Modules/Medicina/Http/Controllers/EscoresController.php` · `Modules/Medicina/Config/config.php` (instrumentos) · `resources/js/Pages/Medicina/Prontuario.tsx`

**Testado em:** `Modules/Medicina/Tests/Unit/MedicinaQuestionariosTest.php` · `Modules/Medicina/Tests/Feature/MedicinaProntuarioContratoTest.php`

**Objetivo:** calcular PHQ-9, GAD-7 e ISI, mostrar WPI e SSS (ACR 2016) e mostrar a evolução.

**DoD:**
- a tela diz "escore calculado", nunca "diagnóstico" (RDC 657/2022);
- WPI e SSS vêm da avaliação assinada no núcleo regulado (ADR 0458 D7), pelo contrato `ForneceAvaliacaoAssinada`; o Medicina não soma o ACR 2016.

**Casos:** `resources/js/Pages/Medicina/Prontuario.casos.md` (UC-MEDP-06, 07).

**Nota de entrega (refinamento do SPEC, 2026-12-01):** a versão 0.1.0 pedia "WPI e SSS, FIQR, PHQ-9, GAD-7 e ISI" com "os instrumentos comuns vindos do LinhaCuidado". Medido no `main`: a soma do ACR 2016 só pode morar no núcleo regulado do DiagnosticoFibro (ADR 0458 D7), e os instrumentos comuns do LinhaCuidado (US-LC-003) ainda não existem. Por isso: PHQ-9, GAD-7 e ISI são calculados aqui (soma simples, sem faixa); WPI e SSS são lidos da avaliação assinada; o FIQR fica no LinhaCuidado (US-LC-003, licença [a conferir]); a publicação no plano da equipe virou a US-MED-014. O item 9 do PHQ-9 pontuado gera aviso "revise com o paciente", só para médico. Licença comercial do ISI [a conferir].

### US-MED-004 · Laudo médico da Lei 15.176 com ICP-Brasil — **P0**

**Implementado em:** `Modules/Medicina/Database/Migrations/2026_12_08_200001_create_med_documentos_table.php` · `Modules/Medicina/Entities/Documento.php` · `Modules/Medicina/Services/LaudoMedico.php` · `Modules/Medicina/Services/DocumentoAssinavel.php` · `Modules/Medicina/Services/SecaoMedicaDoLaudo.php` · `Modules/Medicina/Http/Controllers/DocumentosController.php` · `Modules/Medicina/Providers/MedicinaServiceProvider.php` · `resources/js/Pages/Medicina/_components/DocumentosMedicos.tsx`

> owner: — · priority: p0 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** emitir o laudo médico (CID, critérios, escores, limitações funcionais) assinado, que entra como seção do laudo biopsicossocial.

**DoD:**
- assinatura ICP-Brasil verificável no validador do ITI, com QR (CFM 2.299/2021);
- o ServicoSocial lê o laudo pelo Model deste módulo.

**Dependência (2026-12-01, superada em 2026-12-08):** a assinatura e os documentos do Fisio (lote G, PR #11696) ainda não estavam no `main`. A assinatura passou a ser a do LinhaCuidado (US-LC-018).

**Testado em:** `Modules/Medicina/Tests/Feature/MedicinaLaudoContratoTest.php`

**Casos:** `resources/js/Pages/Medicina/Prontuario.casos.md` (UC-MEDP-11, UC-MEDP-12, UC-MEDP-13).

**Nota de entrega (2026-12-08):** o laudo (CID-10, critérios, foto dos escores do prontuário e do WPI/SSS da avaliação assinada, limitações funcionais) vira um documento em `med_documentos`, só inclusão no Model e no banco, e é assinado pelo serviço único de assinatura do LinhaCuidado (`medicina-documento`, ADR 0472), só pelo médico que emitiu. A dependência antiga dos documentos do Fisio (lote G) caiu: a assinatura ICP-Brasil é a da US-LC-018, já em `main`. O laudo conjunto do ServicoSocial lê a seção do médico pelo contrato `FonteDaSecao` (`SecaoMedicaDoLaudo`), registrado pelo provider da Medicina sem editar o ServicoSocial. **Bloqueio registrado:** a verificação no validador do ITI depende do .p7s do médico (A1/A3) e da cadeia ICP configurada em produção (`LC_ICP_CADEIA`); o QR do documento é a US-MED-007.

### US-MED-005 · Permissões: só CRM escreve e nota de psiquiatria restrita — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 2 · ADR 0461

**Implementado em:** `Modules/Medicina/Services/MedicinaAcesso.php` · `Modules/Medicina/Services/RegistroDeAcessoMedico.php` · `Modules/Medicina/Entities/Acesso.php` · `Modules/Medicina/Http/Middleware/MedicinaLiberado.php` · `Modules/Medicina/Http/Controllers/DataController.php` · `Modules/Medicina/Http/Controllers/ProntuarioController.php`

**Testado em:** `Modules/Medicina/Tests/Feature/MedicinaProntuarioContratoTest.php` · `Modules/Medicina/Tests/Feature/MedicinaIndexTelaContratoTest.php` · `Modules/Medicina/Tests/Feature/MedicinaEsquemaContratoTest.php`

**Objetivo:** garantir que só médico escreve no prontuário e que nota de psiquiatria fica restrita a médicos.

**DoD:**
- fisio e demais papéis não leem nota de psiquiatria (teste de acesso);
- todo acesso ao prontuário fica em log.

**Casos:** `resources/js/Pages/Medicina/Prontuario.casos.md` (UC-MEDP-03, 04, 08) · `resources/js/Pages/Medicina/Index.casos.md` (UC-MED-00, 02).

**Nota de entrega:** escreve só o médico com perfil ativo que está na equipe do plano no papel `medico` (papel do LinhaCuidado, lido por `LinhaCuidadoAcesso::membroDoUsuario()`). Lê o prontuário o médico com perfil ativo ou quem tem `medicina.ler`; a nota de psiquiatria, o adendo dela e o aviso do item 9 do PHQ-9 só aparecem para médico. O fisioterapeuta da equipe não abre o prontuário médico (403). O item da DoD 0.1.0 "publica no LinhaCuidado só o resumo que o médico liberar" passou para a US-MED-014, porque depende da US-LC-006.

### US-MED-006 · Kit de exames de diagnóstico diferencial e encaminhamento interno — **P1**

**Implementado em:** `Modules/Medicina/Config/config.php` · `Modules/Medicina/Http/Controllers/DocumentosController.php` · `Modules/Medicina/Entities/Documento.php` · `resources/js/Pages/Medicina/_components/DocumentosMedicos.tsx`

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** pedir o kit de exames (hemograma, VHS/PCR, TSH, CPK, FAN, vitamina D, B12, ferritina) e encaminhar para a equipe.

**DoD:**
- pedido de exames e encaminhamento assinados com ICP-Brasil.

**Dependência:** reaproveita os documentos e a assinatura do Fisio (lote G, PR #11696 — aberto em 2026-12-01, fora do `main`).

**Testado em:** `Modules/Medicina/Tests/Feature/MedicinaExamesEncaminhamentoContratoTest.php`

**Casos:** `resources/js/Pages/Medicina/Prontuario.casos.md` (UC-MEDP-14, UC-MEDP-15).

**Nota de entrega (2026-12-08):** o pedido de exames aceita só itens do kit do config (`medicina.kit_exames`) e o encaminhamento só vai a profissional ativo da equipe deste plano. Os dois viram documentos em `med_documentos` (tipos `exames` e `encaminhamento`) e se assinam pelo mesmo alvo do laudo (`medicina-documento`, ADR 0472). O sistema não interpreta resultado de exame nem sugere hipótese (ADR 0461 D8). A dependência antiga do lote G do Fisio caiu: a assinatura é a da US-LC-018, já em `main`.

### US-MED-007 · Atestado e documentos com QR do ITI — **P1**

**Implementado em:** `Modules/Medicina/Http/Controllers/DocumentosController.php` (`atestado`) · `Modules/Medicina/Http/Controllers/VerificacaoController.php` · `Modules/Medicina/Routes/web.php` (`medicina.verificar`) · `resources/js/Pages/Medicina/_components/DocumentosMedicos.tsx`

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** emitir atestado e pedido de exames com ICP-Brasil e QR do ITI.

**DoD:**
- QR do ITI em todo documento médico.

**Dependência:** a mesma da US-MED-006 (documentos do Fisio, lote G).

**Testado em:** `Modules/Medicina/Tests/Feature/MedicinaAtestadoVerificacaoContratoTest.php`

**Casos:** `resources/js/Pages/Medicina/Prontuario.casos.md` (UC-MEDP-16, UC-MEDP-17).

**Nota de entrega (2026-12-08):** o atestado (afastamento com dias, ou comparecimento) vira documento em `med_documentos` e se assina pelo alvo `medicina-documento`; o CID só entra com a autorização expressa do paciente (CFM Res. 1.658/2002, art. 5º). Todo documento médico (laudo, exames, encaminhamento, atestado) ganha um QR que aponta para `GET /medicina/verificar/{código}`, rota pública com limite por IP que devolve só tipo, data, CRM e situação da assinatura, sem paciente, CID ou texto. **Bloqueio registrado:** o QR no padrão do validador do ITI (validar.iti.gov.br lendo o documento assinado pelo QR) exige o documento em PDF com assinatura PAdES e a cadeia ICP de produção (`LC_ICP_CADEIA`); hoje a assinatura é o .p7s destacado da US-LC-018. A tela pública de verificação (em vez do JSON) fica para quando houver charter próprio.

### US-MED-014 · Publicar no plano da equipe o resumo e os escores que o médico liberar — **P1**

**Implementado em:** `Modules/Medicina/Http/Controllers/PublicacaoController.php` · `Modules/Medicina/Http/Controllers/ProntuarioController.php` (`publicar`) · `resources/js/Pages/Medicina/_components/PublicarNaEquipe.tsx` · porta do LinhaCuidado `Modules/LinhaCuidado/Services/Evolucao/PublicacaoNaLinha.php`

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** o médico escolhe o que sai do prontuário para a equipe (resumo e último escore) e publica no LinhaCuidado.

**DoD:**
- nada é publicado automaticamente (ADR 0461 D4);
- a publicação usa o Model do LinhaCuidado (evolução publicada, US-LC-006) e fica no log;
- nota de psiquiatria nunca é publicável.

**Dependência:** US-LC-006 (evolução publicada) e US-LC-003 (instrumentos comuns) do LinhaCuidado, entregues na mesma pilha de PRs (#12081, #12076). Nasceu do refinamento da US-MED-003 e da US-MED-005 em 2026-12-01.

## 2. User stories — Premium

**Testado em:** `Modules/Medicina/Tests/Feature/MedicinaPublicacaoNaEquipeContratoTest.php`

**Casos:** `resources/js/Pages/Medicina/Prontuario.casos.md` (UC-MEDP-09, UC-MEDP-10).

**Nota de entrega (2026-12-08):** o médico escreve o resumo e marca os escores (PHQ-9, GAD-7, ISI deste paciente) que vão junto; a publicação passa pela porta `PublicacaoNaLinha` do LinhaCuidado (US-LC-006), que exige o consentimento do paciente, e grava `publicado_na_linha` no log da Medicina. Nada é publicado sozinho e nenhum registro do prontuário é copiado, então a nota de psiquiatria não tem como sair. O FIQR e o gráfico comum da equipe são do LinhaCuidado (US-LC-003/005).

### US-MED-008 · Painel longitudinal da equipe — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** mostrar ao médico FIQR, sono, humor, adesão e dor ao longo do tempo.

**DoD:**
- dados vêm do LinhaCuidado e dos módulos donos pelo Model.

### US-MED-009 · Telemedicina — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** atender a distância conforme a CFM 2.314/2022.

**DoD:**
- termo e registro conforme a resolução.

### US-MED-010 · Nota escrita por IA como rascunho — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** a IA propõe a nota da consulta e o médico revisa.

**DoD:**
- sempre rascunho; nada vai ao prontuário sem o médico aceitar.

### US-MED-011 · Alerta de baixa adesão ao exercício — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** avisar o médico quando o paciente para de fazer o exercício prescrito.

**DoD:**
- regra explícita sobre o check-in do app do Fisio.

### US-MED-012 · Relatório de desfechos para operadoras — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** gerar relatório de desfecho por paciente para operadoras.

**DoD:**
- só com consentimento do paciente.

### US-MED-013 · Integração RNDS/FHIR — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** enviar o atendimento médico à RNDS (fase 3).

**DoD:**
- depende da US do LinhaCuidado de envio à RNDS.

