---
id: requisitos-juridico-spec
module: Juridico
version: "0.1.0"
last_updated: "2026-12-02"
owners: [W]
status: ativo
status_nota: "Lote J1 em construção: US-JURIDICO-001 a 006 entregues; 007, 008 e 011 planejadas (MVP todo); Premium backlog"
type: spec
scope: "Jurídico (ferramenta do advogado da associação)"
pii: false
us_count: 12
us_list:
  - US-JURIDICO-001
  - US-JURIDICO-002
  - US-JURIDICO-003
  - US-JURIDICO-004
  - US-JURIDICO-005
  - US-JURIDICO-006
  - US-JURIDICO-007
  - US-JURIDICO-008
  - US-JURIDICO-009
  - US-JURIDICO-010
  - US-JURIDICO-011
  - US-JURIDICO-012
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Jurídico (ferramenta do advogado da associação)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md).
> **Convenção do ID:** `US-JURIDICO-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358). Extrato do CNIS e certificados de teste fictícios.
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba Juridico.

**Regras da OAB que valem para toda US:** o sistema não aproxima advogado e cliente nem capta clientela (Lei 8.906/94 art. 1º II,
Provimento 205/2021, TED OAB/SP 2025); não tem vitrine, ranking, avaliação, preço nem "fale com um advogado"; quem escolhe é o
associado. Nenhum texto promete resultado.

**Critério de pronto do MVP:** o advogado recebe um dossiê autorizado, vê o simulador LC 142, exporta para a ferramenta de cálculo e
protocola com procuração assinada no sistema.

## 1. User stories — MVP (lote J1)

### US-JURIDICO-001 · Caixa de casos do advogado com o dossiê autorizado — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** `Modules/Juridico/Database/Migrations/2026_12_02_000100_create_juridico_tables.php` · `Modules/Juridico/Entities/Advogado.php` · `Modules/Juridico/Entities/Caso.php` · `Modules/Juridico/Services/JuridicoAcesso.php` · `Modules/Juridico/Services/DossieDoCaso.php` · `Modules/Juridico/Http/Controllers/CasosController.php` · `Modules/Juridico/Http/Controllers/DataController.php` · `Modules/Juridico/Http/Middleware/JuridicoLiberado.php` · `resources/js/Pages/Juridico/Index.tsx` · `resources/js/Pages/Juridico/CasoDoAssociado.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoEsquemaContratoTest.php` · `Modules/Juridico/Tests/Feature/JuridicoConsentimentoContratoTest.php` · `Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php`

**Objetivo:** o advogado vê só os casos que o associado autorizou para ele, com as partes do dossiê que foram liberadas.

**DoD:**
- perfil OAB (número e UF), cadastro simples, sem nota nem destaque;
- caso só abre para o advogado escolhido e com a autorização ativa (senão 404); nem superadmin nem carteira do LinhaCuidado;
- dossiê lido na hora do módulo dono: pedidos e documentos (Direitos), laudo conjunto concluído (ServicoSocial), CNIS (aqui);
- menu "Jurídico" no grupo REDE, pacote `juridico_module` desligado por padrão.

**Entregue:** caixa `/juridico` com o próximo prazo de cada caso e o perfil OAB; caso `/juridico/casos/{id}` com só as partes
liberadas. As partes do Direitos são lidas pelos Models dele e aparecem como indisponíveis se o módulo não estiver instalado.

**Casos:** `resources/js/Pages/Juridico/Index.casos.md` (UC-JUR-00..03) · `resources/js/Pages/Juridico/CasoDoAssociado.casos.md` (UC-JURC-01..02, 08).

### US-JURIDICO-002 · Autorização do associado, revogável, com registro de acesso — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** `Modules/Juridico/Entities/Autorizacao.php` · `Modules/Juridico/Entities/Acesso.php` · `Modules/Juridico/Services/Autorizacoes.php` · `Modules/Juridico/Services/RegistroDeAcesso.php` · `Modules/Juridico/Http/Controllers/AutorizacoesController.php` · `resources/js/Pages/Juridico/Autorizacoes.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoConsentimentoContratoTest.php` · `Modules/Juridico/Tests/Feature/JuridicoEsquemaContratoTest.php`

**Objetivo:** registrar a escolha do associado — o advogado, o que ele vê e para quê — e revogar quando ele pedir (LGPD art. 7º I,
8º §5º, 11 II a, 18 IX).

**DoD:**
- escopo parte por parte (pedidos, documentos, laudo conjunto, CNIS) e finalidade gravada;
- confirmação obrigatória de que a escolha é do próprio associado;
- lista de advogados em ordem alfabética, só nome e OAB;
- revogar corta o acesso na próxima requisição; autorização não se apaga e só muda para ser revogada (model e trigger);
- todo acesso e toda mudança em `jr_acessos`, só inclusão, sem conteúdo do dossiê.

**Entregue:** tela `/juridico/autorizacoes` para quem tem `juridico.autorizar` e o plano no alcance do LinhaCuidado. Ao registrar
nasce o caso; ao revogar o caso sai da caixa e dá 404. Mesmo advogado duas vezes exige revogar antes.

**Casos:** `resources/js/Pages/Juridico/Autorizacoes.casos.md` (UC-JURA-01..04) · `resources/js/Pages/Juridico/Index.casos.md` (UC-JUR-03).

### US-JURIDICO-003 · Procuração e contrato de honorários com assinatura ICP-Brasil — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** `Modules/Juridico/Services/ModelosJuridicos.php` · `Modules/Juridico/Services/AssinaturasDoCaso.php` · `Modules/Juridico/Entities/Documento.php` · `Modules/Juridico/Entities/Assinatura.php` · `Modules/Juridico/Http/Controllers/DocumentosController.php` · `resources/js/Pages/Juridico/CasoDoAssociado.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php` · `Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php`

**Objetivo:** gerar procuração e contrato e receber a assinatura ICP-Brasil de cada parte.

**DoD:**
- texto final e hash gravados; o texto baixado é exatamente o que se assina;
- .p7s conferido contra o texto, emissor ICP-Brasil e validade (a mesma conferência do ServicoSocial);
- contrato: obrigação de meio, sem garantia de resultado; associação fora do contrato e dos honorários; valor e forma de
  pagamento escritos pelas partes, sem preço sugerido.

**Entregue:** modelos versionados de procuração (assina o outorgante) e de contrato (outorgante e advogado). Documento e
assinatura só inclusão; corrigir é gerar de novo.

**Casos:** `resources/js/Pages/Juridico/CasoDoAssociado.casos.md` (UC-JURC-05..06).

### US-JURIDICO-004 · Leitura do CNIS e exportação para a ferramenta de cálculo — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** `Modules/Juridico/Services/Cnis/LeitorCnis.php` · `Modules/Juridico/Services/ExportacaoParaCalculo.php` · `Modules/Juridico/Entities/Cnis.php` · `Modules/Juridico/Http/Controllers/CnisController.php` · `resources/js/Pages/Juridico/CasoDoAssociado.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php` · `Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php`

**Objetivo:** montar vínculos e tempo a partir do extrato do CNIS e exportar o caso para Cálculo Jurídico ou Previdenciarista.

**DoD:**
- vínculos com origem, tipo de filiado, datas, última remuneração, indicadores e pendência; benefício fora da soma;
- tempo sem concomitância, aproximado (365/30); linha não reconhecida vai para conferência;
- pacote com o PDF do CNIS (entrada das duas ferramentas), a planilha dos vínculos e o resumo;
- nenhum valor de benefício, RMI ou salário de contribuição calculado ou exportado.

**Entregue:** o advogado cola o texto do extrato e anexa o PDF; cada leitura fica gravada (só inclusão). Exportação em .zip com
`cnis.pdf`, `vinculos.csv`, `resumo.json` e `LEIA-ME.txt` para cada destino. Layout da planilha [a conferir com cada parceiro].

**Casos:** `resources/js/Pages/Juridico/CasoDoAssociado.casos.md` (UC-JURC-03..04).

### US-JURIDICO-005 · Prazos processuais e administrativos — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** `Modules/Juridico/Services/CalculadoraDePrazo.php` · `Modules/Juridico/Entities/Prazo.php` · `Modules/Juridico/Http/Controllers/PrazosController.php` · `resources/js/Pages/Juridico/CasoDoAssociado.tsx` · `resources/js/Pages/Juridico/Index.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php` · `Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php` · `Modules/Juridico/Tests/Feature/JuridicoEsquemaContratoTest.php`

**Objetivo:** controlar prazos com o vencimento calculado no servidor.

**DoD:**
- processual em dias úteis (CPC 219/224), sem o recesso de 20/12 a 20/01 (CPC 220);
- administrativo em dias corridos, passando ao próximo dia útil (Lei 9.784/99 art. 66);
- feriados nacionais fixos e Sexta-feira Santa; feriado local e suspensão o advogado confere (aviso na tela);
- prazo só muda para ser cumprido; a caixa destaca o próximo prazo.

**Entregue:** como no DoD. Aviso ao associado pelo WhatsApp fica para a US-JURIDICO-007.

**Casos:** `resources/js/Pages/Juridico/CasoDoAssociado.casos.md` (UC-JURC-07).

### US-JURIDICO-006 · Simulador LC 142 do Direitos dentro do caso — **P1**

> owner: — · priority: p1 · status: done · done_at: 2026-12-02 · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** `Modules/Juridico/Services/SimulacaoDoCaso.php` · `Modules/Juridico/Http/Controllers/CasosController.php` · `resources/js/Pages/Juridico/CasoDoAssociado.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php` · `Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php`

**Objetivo:** o advogado vê no caso o resultado do simulador LC 142 (tempo que falta por grau e por idade) do Direitos.

**DoD:**
- lido pelo serviço do Direitos, depois do #11750 no main; sem duplicar a regra.

**Entregue:** o #11750 entrou no main durante o lote. O advogado marca os vínculos do CNIS com deficiência, o sexo e a idade; `SimulacaoDoCaso` transforma a união dos vínculos em meses com e sem deficiência (sem contar concomitância duas vezes) e chama `Modules\Direitos\Services\SimuladorLc142::simular`. Mostra os três graus; nada é gravado; nenhum valor de benefício.

**Casos:** `resources/js/Pages/Juridico/CasoDoAssociado.casos.md` (UC-JURC-09).

### US-JURIDICO-007 · Aviso de prazo ao associado — **P1**

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** avisar o associado de perícia, recurso e audiência pelo WhatsApp, se ele pedir.

**DoD:**
- sem conteúdo jurídico na mensagem; só data e o que levar.

### US-JURIDICO-008 · Relatório para a associação sem dado sensível — **P2**

> owner: — · priority: p2 · status: todo · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** casos abertos, deferidos e negados, agregados, sem nome nem dado de saúde.

**DoD:**
- nenhum dado identificável; nada do que o advogado escreve no caso.

### US-JURIDICO-011 · Autorização dada pelo próprio associado no app — **P1**

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** o associado escolhe o advogado, marca o que libera e revoga no app do paciente (Fisio), sem intermediário.

**DoD:**
- mesma regra de `Autorizacoes::conceder/revogar`; lista alfabética sem destaque; aviso de que pode levar o dossiê a quem quiser.

## 2. User stories — Premium

### US-JURIDICO-009 · API direta com o parceiro de cálculo — **P2**

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** enviar o caso direto para Cálculo Jurídico ou Previdenciarista, depois de confirmar que a API deles é aberta.

**DoD:**
- contrato com o parceiro; sem divisão de honorário nem indicação.

### US-JURIDICO-010 · Peças preenchidas com o dossiê — **P2**

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** requerimento, recurso ao CRPS e petição inicial pré-preenchidos, revisados pelo advogado.

**DoD:**
- o advogado revisa e assina; nada sai sem ele.

### US-JURIDICO-012 · Agenda integrada à da associação — **P3**

> owner: — · priority: p3 · status: backlog · type: story · fase: Premium · ADR 0461

**Implementado em:** _pendente_

**Objetivo:** prazos e perícias na agenda da associação, sem expor o conteúdo do caso.

**DoD:**
- só data e título genérico na agenda compartilhada.
