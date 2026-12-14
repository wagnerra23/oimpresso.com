---
id: requisitos-direitos-spec
module: Direitos
version: "0.1.0"
last_updated: "2026-12-08"
owners: [W]
status: ativo
status_nota: "Lote D1: US-DIREITOS-001 a 009 entregues (MVP); Premium backlog"
type: spec
scope: "Direitos da pessoa com fibromialgia (guia, checklist, dossiê, gerador, simulador LC 142, prazos)"
pii: false
us_count: 12
us_list:
  - US-DIREITOS-001
  - US-DIREITOS-002
  - US-DIREITOS-003
  - US-DIREITOS-004
  - US-DIREITOS-005
  - US-DIREITOS-006
  - US-DIREITOS-007
  - US-DIREITOS-008
  - US-DIREITOS-009
  - US-DIREITOS-010
  - US-DIREITOS-011
  - US-DIREITOS-012
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Direitos (paciente e associação)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md).
> **Convenção do ID:** `US-DIREITOS-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba Módulos › Direitos.
> **Regra de todo texto:** caráter educativo; nunca parecer jurídico nem promessa de resultado (Lei 8.906/1994, art. 1º, II).

**Critério de pronto do MVP:** uma associada gera o requerimento da carteira FCEE e o guia do pedido no INSS já preenchidos, com o dossiê anexado, sem ajuda.

## 1. User stories — gratuito (lote D1)

### US-DIREITOS-001 · Guia "Meus direitos com fibromialgia" — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: D1 · ADR 0461

**Implementado em:** `Modules/Direitos/Services/GuiaDireitos.php` · `Modules/Direitos/Http/Controllers/GuiaController.php` · `Modules/Direitos/Routes/web.php` · `resources/js/Pages/Direitos/Public/Guia.tsx`

**Testado em:** `Modules/Direitos/Tests/Feature/DireitosGuiaChecklistContratoTest.php`

**Objetivo:** explicar de graça, a qualquer pessoa, o que mudou com a Lei 15.176/2025, a Lei 14.705/2023, os 3 caminhos no INSS (benefício por incapacidade, LC 142 e BPC/LOAS), identificação, isenções e prioridade.

**DoD:**
- página pública, sem login e sem pacote;
- diz que o IFBr-M não tem decreto regulamentador e que CID isolado não basta (TJSC);
- base legal em cada seção; aviso educativo; nenhum valor em reais.

**Entregue:** 7 seções versionadas (`GuiaDireitos::VERSAO`), cada uma com resumo, pontos, base legal e cuidado; links para as leis da cidade e os modelos do site da Uniafibro.

**Casos:** `resources/js/Pages/Direitos/Public/Guia.casos.md` (UC-DRG-01..02).

### US-DIREITOS-002 · Checklist de direitos sem dado guardado — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: D1 · ADR 0461

**Implementado em:** `Modules/Direitos/Services/ChecklistDireitos.php` · `resources/js/Pages/Direitos/_components/checklist.ts` · `resources/js/Pages/Direitos/Public/Guia.tsx`

**Testado em:** `Modules/Direitos/Tests/Feature/DireitosGuiaChecklistContratoTest.php`

**Objetivo:** perguntas de sim/não que mostram quais direitos podem se aplicar, com o próximo passo e os documentos.

**DoD:**
- regra explícita e versionada (`ChecklistDireitos::VERSAO`);
- respostas ficam no navegador, nada é enviado;
- o resultado diz "pode se aplicar", nunca "você tem direito".

**Entregue:** 10 perguntas e 9 caminhos (avaliação, CIPF, prioridade, benefício por incapacidade, LC 142, BPC, isenção do veículo, horário especial, passe livre). O ServicoSocial (US-SS-004) usa este catálogo para os encaminhamentos.

**Casos:** `resources/js/Pages/Direitos/Public/Guia.casos.md` (UC-DRG-03).

## 2. User stories — premium (lote D1)

### US-DIREITOS-003 · Dossiê do paciente, pacote e menu — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: D1 · ADR 0461

**Implementado em:** `Modules/Direitos/Http/Controllers/DossieController.php` · `Modules/Direitos/Services/SecaoDireitosDoDossie.php` (pedidos e prazos como seção do Dossiê do paciente, ADR 0485 D2) · `Modules/Direitos/Services/DireitosAcesso.php` · `Modules/Direitos/Services/LaudosDoDossie.php` · `Modules/Direitos/Http/Controllers/DataController.php` · `Modules/Direitos/Http/Middleware/DireitosLiberado.php` · `resources/js/Pages/Direitos/Index.tsx` · `resources/js/Pages/Direitos/Dossie.tsx`

**Testado em:** `Modules/Direitos/Tests/Feature/DireitosMenuContratoTest.php` · `Modules/Direitos/Tests/Feature/DireitosDossieTelaContratoTest.php`

**Objetivo:** reunir por paciente o laudo conjunto, os pedidos e os documentos.

**DoD:**
- pacote `direitos_module` desligado por padrão; depende do pacote do LinhaCuidado;
- alcance de planos do LinhaCuidado; 98 × 99 isolados;
- laudo conjunto lido do ServicoSocial, sem cópia;
- menu "Direitos" no grupo REDE (ADR 0180/0462).

**Entregue:** lista dos dossiês com os próximos prazos; dossiê com laudo (situação e link), pedidos, documentos e atalhos. Empresa da rede sem o premium vê o menu levando ao guia gratuito.

**Casos:** `resources/js/Pages/Direitos/Index.casos.md` (UC-DR-00..02) · `resources/js/Pages/Direitos/Dossie.casos.md` (UC-DRD-01).

### US-DIREITOS-004 · Gerador de documentos com instrução campo a campo — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: D1 · ADR 0461

**Implementado em:** `Modules/Direitos/Services/ModelosDeDocumento.php` · `Modules/Direitos/Http/Controllers/DocumentosController.php` · `Modules/Direitos/Entities/Documento.php` · `Modules/Direitos/Database/Migrations/2026_12_02_000001_create_direitos_tables.php` · `resources/js/Pages/Direitos/Documento.tsx`

**Testado em:** `Modules/Direitos/Tests/Feature/DireitosGuiaChecklistContratoTest.php` · `Modules/Direitos/Tests/Feature/DireitosDossieTelaContratoTest.php` · `Modules/Direitos/Tests/Feature/DireitosEsquemaContratoTest.php`

**Objetivo:** gerar requerimentos, declarações e o roteiro para a perícia, com instrução de preenchimento e exemplo CERTO × ERRADO lado a lado.

**DoD:**
- cada campo com instrução, exemplo certo e errado;
- lista do que anexar e onde entregar;
- texto final com o aviso educativo; documento só-inclusão.

**Entregue:** 6 modelos (requerimento de avaliação à UBS, requerimento da CIPF, declaração de composição familiar e renda, procuração para o INSS, horário especial do servidor, roteiro para a perícia). Nome do paciente e data pré-preenchidos.

**Casos:** `resources/js/Pages/Direitos/Documento.casos.md` (UC-DRDOC-01..03).

### US-DIREITOS-005 · Simulador da LC 142 (só tempo) — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: D1 · ADR 0461

**Implementado em:** `Modules/Direitos/Services/SimuladorLc142.php` · `Modules/Direitos/Http/Controllers/SimuladorController.php` · `resources/js/Pages/Direitos/Simulador.tsx`

**Testado em:** `Modules/Direitos/Tests/Feature/DireitosSimuladorLc142ContratoTest.php` · `Modules/Direitos/Tests/Feature/DireitosDossieTelaContratoTest.php`

**Objetivo:** contar quanto falta pelos requisitos da LC 142/2013 a partir dos períodos do CNIS.

**DoD:**
- só tempo de contribuição; nunca valor de benefício;
- mostra os 3 graus (quem define o grau é a perícia) e o caminho por idade;
- nada é guardado.

**Entregue:** grave 25/20, moderada 29/24, leve 33/28 anos (H/M); por idade 60/55 com 15 anos com deficiência. Período sem deficiência convertido pelo fator do Decreto 3.048/1999, art. 70-E, arredondado para baixo; não entra no caminho por idade. Fatores e leitura pós-EC 103/2019 [a conferir].

**Casos:** `resources/js/Pages/Direitos/Simulador.casos.md` (UC-DRS-01..02).

### US-DIREITOS-006 · Pedidos e prazos — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: D1 · ADR 0461

**Implementado em:** `Modules/Direitos/Services/AcompanhamentoDePedido.php` · `Modules/Direitos/Http/Controllers/PedidosController.php` · `Modules/Direitos/Entities/Pedido.php` · `Modules/Direitos/Entities/Evento.php` · `Modules/Direitos/Config/config.php` · `resources/js/Pages/Direitos/Dossie.tsx` · `resources/js/Pages/Direitos/Index.tsx`

**Testado em:** `Modules/Direitos/Tests/Feature/DireitosPedidosContratoTest.php` · `Modules/Direitos/Tests/Feature/DireitosEsquemaContratoTest.php`

**Objetivo:** cada pedido vira um cartão com situação (preparando, protocolado, perícia marcada, decidido, recurso).

**DoD:**
- situação só anda pelo caminho previsto; protocolo obrigatório;
- prazo de recurso do INSS (30 dias, Decreto 3.048/1999, art. 305, §1º) como referência — a carta manda;
- histórico só-inclusão.

**Entregue:** cartões com linha do tempo; próximos prazos na lista.

**Casos:** `resources/js/Pages/Direitos/Dossie.casos.md` (UC-DRD-03, UC-DRD-05) · `resources/js/Pages/Direitos/Index.casos.md` (UC-DR-03).

### US-DIREITOS-007 · Avisos pelo WhatsApp — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: D1 · ADR 0461

**Implementado em:** `Modules/Direitos/Services/AcompanhamentoDePedido.php` · `Modules/LinhaCuidado/Services/PacientesDaLinha.php` (`contato`)

**Testado em:** `Modules/Direitos/Tests/Feature/DireitosPedidosContratoTest.php`

**Objetivo:** avisar a data da perícia e o que levar, e o prazo de recurso quando o pedido é negado, com o aviso de procurar advogado.

**DoD:**
- envio pelo Modules/Whatsapp, via contrato `AvisaClienteWhatsapp`; nenhum envio em teste;
- só quando o paciente pediu; motivo registrado quando não sai.

**Entregue:** avisos de perícia marcada, deferimento e indeferimento (com prazo e orientação de advogado ou Defensoria).

**Casos:** `resources/js/Pages/Direitos/Dossie.casos.md` (UC-DRD-04..06).

## 3. User stories — planejadas

### US-DIREITOS-008 · Lembretes agendados de perícia e prazo — **P1**

**Implementado em:** `Modules/Direitos/Services/LembretesDePedido.php` · `Modules/Direitos/Console/LembretesCommand.php` · `Modules/Direitos/Services/AcompanhamentoDePedido.php` (`avisarLembrete`) · `Modules/Direitos/Providers/DireitosServiceProvider.php` (agenda) · `Modules/Direitos/Config/config.php` (`lembretes`)

**Testado em:** `Modules/Direitos/Tests/Feature/DireitosLembretesContratoTest.php`

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: D1 · ADR 0461

**Objetivo:** lembrar 2 dias antes da perícia e 5 dias antes do fim do prazo de recurso.

**DoD:**
- comando agendado com `--simular`;
- mesmo contrato do WhatsApp e mesmo opt-in do pedido.

**Entregue:** comando `direitos:lembretes` (diário às 09:00, só em `live`), uma empresa por vez e só com o pacote do Direitos e o do LinhaCuidado. Os dias antes ficam em `direitos.lembretes`. O evento de aviso guarda a chave do lembrete (`pericia:<data>` ou `recurso:<data>`), então o mesmo lembrete não sai duas vezes e a perícia remarcada ganha lembrete novo. `--simular` lista sem mandar nem registrar; `--data` troca o dia de referência.

**Casos:** `resources/js/Pages/Direitos/Dossie.casos.md` (UC-DRD-07..08).

### US-DIREITOS-009 · Exportar o dossiê com consentimento — **P1**

**Implementado em:** `Modules/Direitos/Services/ExportacaoDoDossie.php` · `Modules/Direitos/Services/Portal/AutorizacaoDoDossie.php` · `Modules/Direitos/Http/Controllers/DossieController.php` (`exportar`) · `Modules/Direitos/Resources/views/pdf/dossie.blade.php` · `Modules/Direitos/Providers/DireitosServiceProvider.php` (registro em `nucleopaciente.portal_autorizacoes`) · `resources/js/Pages/Direitos/Dossie.tsx`

**Testado em:** `Modules/Direitos/Tests/Feature/DireitosExportacaoContratoTest.php`

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: D1 · ADR 0461

**Objetivo:** o dossiê é da pessoa; só sai do sistema com a autorização dela, registrada.

**DoD:**
- consentimento pelo NucleoPaciente; sem tabela de consentimento própria.

**Entregue:** a pessoa liga "Levar o meu dossiê de direitos para fora do sistema" na tela de autorizações do app (contrato `AutorizacoesDoPortal` do NucleoPaciente, origem `direitos`). O aceite fica no `ConsentimentoDoApp` do núcleo (finalidade `direitos_exportar_dossie`, versão em `direitos.exportacao.versao`, canal `app`). Com ele vigente, o dossiê ganha o botão "Exportar PDF": só pedidos, linha do tempo, documentos gerados e o aviso educativo — o laudo e o resto do Dossiê do paciente são dos donos. Cada saída grava `download` na auditoria do núcleo. Retirar no app vale na hora.

**Casos:** `resources/js/Pages/Direitos/Dossie.casos.md` (UC-DRD-09..10).

### US-DIREITOS-010 · Leis por cidade e onde ser atendido — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** ler as leis por cidade e a rede de atendimento do Gerente de Associações.

### US-DIREITOS-011 · Documentos da Medicina no gerador — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** laudo médico da Lei 15.176, atestado do símbolo PcD e relatório para a CNH, preenchidos pelo médico no módulo Medicina e anexados ao dossiê.

### US-DIREITOS-012 · Diário de dor para a perícia — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** juntar o check-in de dor e o diário de pacing do app do paciente num resumo para a perícia.
