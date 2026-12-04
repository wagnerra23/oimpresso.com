---
id: requisitos-juridico-spec
module: Juridico
version: "0.2.0"
last_updated: "2026-12-04"
owners: [W]
status: ativo
status_nota: "Lote J1 entregue: US-JURIDICO-001 a 008 e 011; Premium backlog; lote J2 (AdvPerícia) entregue: 013 a 021 (020 e 021 parciais); lote J2-D proposto: 022 a 026"
type: spec
scope: "Jurídico (ferramenta do advogado da associação)"
pii: false
us_count: 26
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
  - US-JURIDICO-013
  - US-JURIDICO-014
  - US-JURIDICO-015
  - US-JURIDICO-016
  - US-JURIDICO-017
  - US-JURIDICO-018
  - US-JURIDICO-019
  - US-JURIDICO-020
  - US-JURIDICO-021
related_adrs:
  - 0468-advpericia-juridico-para-escritorios-emenda-0461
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

> owner: — · priority: p1 · status: done · done_at: 2026-12-04 · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** `Modules/Juridico/Services/AvisoDePrazo.php` · `Modules/Juridico/Console/AvisarPrazosCommand.php` · `Modules/Juridico/Entities/AvisoPrazo.php` · `Modules/Juridico/Http/Controllers/PrazosController.php` · `Modules/Juridico/Http/Controllers/AutorizacoesController.php` · `resources/js/Pages/Juridico/CasoDoAssociado.tsx` · `resources/js/Pages/Juridico/Autorizacoes.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoAvisoDePrazoContratoTest.php`

**Objetivo:** avisar o associado de perícia, recurso e audiência pelo WhatsApp, se ele pedir.

**DoD:**
- sem conteúdo jurídico na mensagem; só data e o que levar.

**Entregue:** o advogado marca no prazo "avisar" e "o que levar"; o aviso só sai se o associado pediu (a equipe registra o
pedido na autorização, com registro de acesso) e com `juridico.avisos.ligado` (desligado por padrão — ligar é decisão [W]).
Envio pelo contrato do núcleo `AvisaClienteWhatsapp`; um aviso por prazo e marco (`registro` e `vespera`, comando diário
`juridico:avisar-prazos` às 09:00 BRT). Texto fixo: "Olá, <primeiro nome>. Aqui é a <associação>. Você tem um compromisso
no dia <data>. Leve: <o que levar>. Dúvidas, fale com o seu advogado."

**Casos:** `resources/js/Pages/Juridico/CasoDoAssociado.casos.md` (UC-JURC-10..14).

### US-JURIDICO-008 · Relatório para a associação sem dado sensível — **P2**

> owner: — · priority: p2 · status: done · done_at: 2026-12-04 · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** `Modules/Juridico/Services/RelatorioParaAssociacao.php` · `Modules/Juridico/Http/Controllers/RelatorioController.php` · `Modules/Juridico/Database/Migrations/2026_12_04_000100_add_resultado_to_jr_casos.php` · `resources/js/Pages/Juridico/Relatorio.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoRelatorioContratoTest.php`

**Casos:** `resources/js/Pages/Juridico/Relatorio.casos.md` (UC-JURREL-00..05).

**Objetivo:** casos abertos, deferidos e negados, agregados, sem nome nem dado de saúde.

**Como ficou:** o advogado informa o resultado (deferido · negado · sem resultado) ao encerrar o caso (`jr_casos.resultado`, só no caso encerrado). O relatório conta os casos da associação por tipo × Abertos/Deferidos/Negados/Encerrados sem resultado/Total, por ano de abertura; contagem de 1 a 4 sai "menos de 5" e, quando só uma célula da linha foi suprimida, a segunda menor é ocultada. Permissão `juridico.relatorio`; o CSV sai do mesmo array e grava `relatorio_exportado` em `jr_acessos`.

**DoD:**
- nenhum dado identificável; nada do que o advogado escreve no caso.

### US-JURIDICO-011 · Autorização dada pelo próprio associado no app — **P1**

> owner: — · priority: p1 · status: done · done_at: 2026-12-04 · type: story · fase: MVP · lote: J1 · ADR 0461

**Implementado em:** `Modules/Juridico/Services/Autorizacoes.php` · `Modules/Juridico/Services/RegistroDeAcesso.php` · `Modules/Juridico/Services/Portal/AppDoAssociado.php` · `Modules/Juridico/Services/Portal/CartaoAutorizarAdvogado.php` · `Modules/Juridico/Http/Controllers/AppAutorizarController.php` · `Modules/Juridico/Database/Migrations/2026_12_04_000300_jr_autorizacoes_pelo_associado.php` · `resources/js/Pages/Juridico/AppAutorizar.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoAutorizacaoPeloAppContratoTest.php`

**Objetivo:** o associado escolhe o advogado, marca o que libera e revoga no app do paciente, sem intermediário.

**DoD:**
- mesma regra de `Autorizacoes::conceder/revogar`; lista alfabética sem destaque; aviso de que pode levar o dossiê a quem quiser.

**Entregue:** cartão "Meu advogado" no app do paciente do NucleoPaciente (contrato `CartaoDoPortal`, ADR 0485 D4), que
leva a `/juridico/p/{token}` com os mesmos portões do app (link, PIN, consentimento) e o pacote do Juridico. O associado vê
quem pode ver o seu caso e cancela; escolhe entre os advogados ativos da associação, em ordem alfabética e só com nome e
OAB, e marca o que cada um vê. A regra de concessão é a mesma da equipe (método único `validarEscolha`); a concessão grava
`meio = app` e nenhum usuário, a revogação grava `revogada_pelo_associado`, e `jr_acessos` registra `ator = associado` (a
equipe passa a gravar `ator = equipe`). A tela da equipe não oferece o meio `app`.

**Casos:** `resources/js/Pages/Juridico/AppAutorizar.casos.md` (UC-JURAPP-00..06).

## 1A. User stories — Lote J2: AdvPerícia, o Jurídico para escritórios

> **Decisão:** [ADR 0468](../../decisions/0468-advpericia-juridico-para-escritorios-emenda-0461.md). **Plano de execução em lotes e ondas:** [LOTE-J2.md](LOTE-J2.md).
> **AdvPerícia** é o nome comercial; o módulo técnico continua `Juridico`. No J1 o advogado atende dentro da associação; no J2 o
> **escritório é a própria empresa** (`business_id` do escritório) e recebe o histórico do cliente **só** pelo envio do
> NucleoPaciente (ADR 0459), nunca por consulta a outra empresa.
> **Regras da OAB:** as mesmas do J1. A WR vende só software, por mensalidade fixa; o sistema não indica, não lista e não ranqueia
> escritórios; quem escolhe para onde o histórico vai é o paciente.
> **Critério de pronto do J2:** um escritório piloto recebe o histórico de um cliente, liga as provas aos quesitos, vê as lacunas,
> gera o dossiê da perícia em PDF e paga a mensalidade sem ajuda da WR.

### US-JURIDICO-013 · Escritório como empresa própria: pacote AdvPerícia, grupo JURÍDICO e tabelas do J2 — **P0**

> owner: — · sprint: J2 · priority: p0 · estimate: 6h · status: done · type: story · fase: J2 · lote: J2-F · ADR 0468
> blocked_by: —

**Implementado em:** `Modules/Juridico/Database/Migrations/2026_12_03_000100_create_juridico_escritorio_tables.php`,
`Modules/Juridico/Entities/{Quesito,Prova,EventoFuncional,ProvaQuesito,Dossie}.php`, `Modules/Juridico/Services/JuridicoAcesso.php`
(`PACOTE_ESCRITORIO`, `escritorioAtivo`, `casosDoEscritorio`), `Modules/Juridico/Http/Controllers/DataController.php` (`menuDoEscritorio`),
`Modules/Juridico/Http/Controllers/EscritorioController.php`, `Modules/Juridico/Routes/escritorio/*.php`,
`resources/js/Pages/Juridico/Escritorio.tsx` e `resources/js/Pages/Juridico/EscritorioCaso.tsx` (o gerador de tela só aceita
`<Mod>/<Tela>`, por isso não ficou em `Escritorio/Caso.tsx`) · teste `Modules/Juridico/Tests/Feature/JuridicoEscritorioContratoTest.php`.
Grupo `juridico` no menu: `app/Sidebar/SidebarGroup.php`, `resources/js/Components/cockpit/Sidebar.tsx` e `shared.ts` (hue 115).
**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoEscritorioContratoTest.php`

**Objetivo:** preparar a base que as ondas do J2 usam, num PR único e sequencial (zona de serialização).

**DoD:**
- pacote `juridico_escritorio` no Superadmin (`DataController::superadmin_package`), desligado por padrão; `JuridicoAcesso` aceita
  o modo escritório sem mudar o modo associação do J1;
- menu: com o pacote de escritório, o `DataController` declara `'group' => 'juridico'`; no modo associação segue `'rede'`
  (ADR 0462). `SidebarGroup::Juridico`, cabeçalho JURÍDICO logo após COMERCIAL, hue 115 (o mesmo de REDE: os dois nunca aparecem
  na mesma empresa). Itens: Casos, Receber histórico, Quesitos, Prazos;
- **uma** migration com as tabelas novas: `jr_quesitos` (global, versionada), `jr_provas`, `jr_eventos_funcionais`,
  `jr_prova_quesito`, `jr_dossies`; todas as de negócio com `business_id` indexado + FK e escopo global (ADR 0093); campos de saúde
  com cast `encrypted`; `jr_dossies` e `jr_prova_quesito` só inclusão (`SoInclusao`);
- coluna `jr_casos.origem` (`associacao` | `escritorio`) e `jr_casos.beneficio_alvo`;
- rotas do J2 em arquivos próprios por onda (`Routes/escritorio/casos.php`, `recebimento.php`, `provas.php`, `quesitos.php`,
  `dossie.php`), já incluídos pelo `RouteServiceProvider`, vazios; tela `Pages/Juridico/Escritorio/Caso.tsx` com as abas e um
  componente vazio por aba, para cada onda tocar só o seu;
- Pest: pacote desligado = 403 e sem menu; pacote ligado = grupo JURÍDICO; modo associação inalterado.

### US-JURIDICO-014 · Casos do escritório: cadastro, caixa e painel do caso — **P0**

> owner: — · sprint: J2 · priority: p0 · estimate: 8h · status: done · type: story · fase: J2 · lote: J2-A · onda: 1 · ADR 0468
> blocked_by: US-JURIDICO-013

**Implementado em:** `Modules/Juridico/Http/Controllers/EscritorioController.php` (`store`, próximo prazo, painel),
`Modules/Juridico/Services/PainelDoCaso.php`, `Modules/Juridico/Services/AcoesDoCaso.php`, `Modules/Juridico/Services/JuridicoAcesso.php`
(`casoDeTrabalhoOuFalha`), `resources/js/Pages/Juridico/Escritorio.tsx`, `resources/js/Pages/Juridico/EscritorioCaso.tsx`,
`resources/js/Pages/Juridico/_components/AcoesDoCaso.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/JuridicoEscritorioContratoTest.php` (UC-ESCRIT-03/04, UC-ESCAS-03/04)

**Objetivo:** o escritório abre o caso do cliente e acompanha tudo numa tela só.

**DoD:**
- cliente = `contact` do escritório; benefício alvo entre auxílio por incapacidade temporária, aposentadoria por incapacidade
  permanente, aposentadoria da pessoa com deficiência (LC 142) e BPC; responsável; status;
- caixa `/juridico` lista casos do escritório com o próximo prazo (reaproveita `Index` do J1, filtrando por `origem`);
- painel do caso: completude do dossiê, lacunas, registros funcionais e próxima perícia (dados das outras ondas entram pelos
  componentes das abas; sem dado, mostra vazio com a ação certa);
- CNIS, simulador LC 142, procuração, contrato e prazos do J1 funcionam no caso do escritório sem cópia de código.

### US-JURIDICO-015 · Receber o histórico do cliente pelo NucleoPaciente — **P0**

> owner: — · sprint: J2 · priority: p0 · estimate: 10h · status: done · done_at: 2026-12-03 · type: story · fase: J2 · lote: J2-A · onda: 2 · ADR 0468, 0459
> blocked_by: US-JURIDICO-013

**Implementado em:** `Modules/Juridico/Services/Recebimento/MaterializadorDoRecebimento.php` · `Modules/Juridico/Services/Recebimento/RecebimentosDoCaso.php` · `Modules/Juridico/Services/Recebimento/ResumoDoPacote.php` · `Modules/Juridico/Listeners/MaterializarRecebimentoAceito.php` · `Modules/Juridico/Http/Controllers/EscritorioRecebimentoController.php` · `resources/js/Pages/Juridico/EscritorioImportar.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/Escritorio/RecebimentoHistoricoContratoTest.php`

**Objetivo:** o escritório recebe diário de dor e função, escalas e documentos que o próprio cliente decidiu enviar.

**DoD:**
- o escritório gera o convite do NucleoPaciente (US-NP-004) a partir do caso; o cliente consente e envia no portal (US-NP-005/007);
- o recebimento chega pendente na caixa do NucleoPaciente (US-NP-008); ao aceitar, um materializador do Juridico grava em
  `jr_eventos_funcionais` e `jr_provas` com `origem = nucleopaciente` e o id do recebimento;
- nenhuma leitura de tabela de outra empresa; recusar não grava nada; revogação do cliente bloqueia novos envios e o que já
  entrou segue com o escritório, como controlador (texto já exigido pela US-NP-006);
- tela "Receber histórico" com o caso pré-selecionado e o resumo do que chegou (período, registros, documentos).

### US-JURIDICO-016 · Provas do escritório: upload, leitura por OCR e linha do tempo — **P0**

> owner: — · sprint: J2 · priority: p0 · estimate: 10h · status: done · done_at: 2026-12-03 · type: story · fase: J2 · lote: J2-A · onda: 3 · ADR 0468
> blocked_by: US-JURIDICO-013

**Implementado em:** `Modules/Juridico/Services/Provas/LeituraDaProva.php` · `Modules/Juridico/Services/Provas/LeitorDeProvaAgent.php` · `Modules/Juridico/Jobs/LerProvaPorOcr.php` · `Modules/Juridico/Http/Controllers/EscritorioProvasController.php` · `resources/js/Pages/Juridico/EscritorioProva.tsx` · `resources/js/Pages/Juridico/_components/LinhaDoTempo.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/Escritorio/ProvasOcrContratoTest.php`

**Objetivo:** juntar laudos, exames, receitas e atestados do escritório às provas que vieram do cliente, numa linha do tempo.

**DoD:**
- upload com tipo, data do documento e sha256; arquivo em armazenamento privado da empresa;
- OCR em fila (até 10 páginas em 2 minutos); texto e classificação sugerida ficam como **rascunho** até o advogado aceitar
  (zona Amarela, via Prism PHP);
- linha do tempo única: provas do escritório + eventos e documentos recebidos (US-JURIDICO-015), em ordem de data;
- toda leitura e download grava em `jr_acessos`.

### US-JURIDICO-017 · Matriz prova × quesito da perícia — **P0**

> owner: — · sprint: J2 · priority: p0 · estimate: 10h · status: done · done_at: 2026-12-03 · type: story · fase: J2 · lote: J2-A · onda: 4 · ADR 0468
> blocked_by: US-JURIDICO-013

**Implementado em:** `Modules/Juridico/Services/Quesitos/SugestoesDaMatriz.php` · `Modules/Juridico/Services/Quesitos/CompletudePorBeneficio.php` · `Modules/Juridico/Services/Quesitos/CatalogoDeQuesitos.php` · `Modules/Juridico/Http/Controllers/EscritorioQuesitosController.php` · `resources/js/Pages/Juridico/EscritorioQuesitos.tsx` · `resources/js/Pages/Juridico/_components/MatrizDoCaso.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/Escritorio/QuesitosContratoTest.php`

**Objetivo:** mostrar, quesito por quesito, que prova responde e onde está a lacuna.

**DoD:**
- `jr_quesitos` com seeder da quesitação padronizada das perícias previdenciárias [a conferir: Recomendação Conjunta
  CNJ/AGU/MTPS nº 1/2015 e atualizações]; mudança vira versão nova, nunca edição;
- ligação prova → quesito com força `forte` | `parcial`; quesito sem ligação = `lacuna`;
- sugestão de ligação por IA é rascunho marcado até o advogado aceitar; o aceite grava quem e quando (só inclusão);
- quesitos que valem para cada benefício alvo; completude do dossiê = quesitos com prova forte ÷ quesitos do benefício.

### US-JURIDICO-018 · Lacunas e próximas ações — **P1**

> owner: — · sprint: J2 · priority: p1 · estimate: 6h · status: done · done_at: 2026-12-03 · type: story · fase: J2 · lote: J2-B · onda: 5 · ADR 0468
> blocked_by: US-JURIDICO-017

**Implementado em:** `Modules/Juridico/Services/Lacunas/LacunasDoCaso.php` · `Modules/Juridico/Services/Lacunas/ModelosDeSolicitacao.php` · `Modules/Juridico/Services/Lacunas/PedidoDaLacuna.php` · `resources/js/Pages/Juridico/_components/LacunasDoCaso.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/Escritorio/LacunasContratoTest.php`

**Objetivo:** dizer ao advogado o que pedir para fechar cada lacuna antes da perícia.

**DoD:**
- cada lacuna gera uma ação com modelo de solicitação (laudo com descrição funcional ao médico, relatório ao fisioterapeuta,
  ao psicólogo) que o advogado revisa e envia;
- nenhum texto promete resultado nem orienta o profissional sobre o que concluir;
- ação feita some da lista quando a prova nova é ligada ao quesito.

### US-JURIDICO-019 · Dossiê da perícia em PDF — **P0**

> owner: — · sprint: J2 · priority: p0 · estimate: 8h · status: done · done_at: 2026-12-03 · type: story · fase: J2 · lote: J2-B · onda: 6 · ADR 0468
> blocked_by: US-JURIDICO-016, US-JURIDICO-017

**Implementado em:** `Modules/Juridico/Services/Dossie/MontadorDoDossie.php` · `Modules/Juridico/Services/Dossie/GeradorDoDossie.php` · `Modules/Juridico/Http/Controllers/EscritorioDossieController.php` · `Modules/Juridico/Resources/views/pdf/dossie.blade.php` · `resources/js/Pages/Juridico/EscritorioDossie.tsx`

**Testado em:** `Modules/Juridico/Tests/Feature/Escritorio/DossieContratoTest.php`

**Objetivo:** um PDF que o advogado junta ao processo e leva para a perícia.

**DoD:**
- sumário do caso, linha do tempo, índice de provas com sha256, matriz prova × quesito e anexos na ordem do índice;
- cada geração grava `jr_dossies` (só inclusão) com hash do PDF; gerar de novo cria versão nova;
- só entra prova aceita pelo advogado; rascunho de IA nunca sai no PDF.

### US-JURIDICO-020 · Assinatura AdvPerícia: plano, 30 dias grátis e cobrança — **P1**

> owner: — · sprint: J2 · priority: p1 · estimate: 6h · status: done · done_at: 2026-12-03 · type: story · fase: J2 · lote: J2-B · onda: 7 · ADR 0468
> blocked_by: US-JURIDICO-013

**Implementado em:** `Modules/Juridico/Http/Controllers/EscritorioGestaoController.php` · `resources/js/Pages/Juridico/EscritorioPlano.tsx` · `resources/js/Pages/Juridico/EscritorioEquipe.tsx` (parcial — ver casos.md da tela)

**Testado em:** `Modules/Juridico/Tests/Feature/Escritorio/GestaoContratoTest.php`

**Objetivo:** o escritório assina e paga sozinho.

**DoD:**
- planos no Superadmin com o pacote `juridico_escritorio`; 30 dias grátis; mensalidade fixa por cobrança recorrente existente;
- nenhum valor ligado a caso, êxito ou honorário; nenhum repasse;
- fim do teste sem pagamento = leitura apenas, nada é apagado.

### US-JURIDICO-021 · Isolamento, auditoria e encerramento do caso do escritório — **P0**

> owner: — · sprint: J2 · priority: p0 · estimate: 6h · status: done · done_at: 2026-12-03 · type: story · fase: J2 · lote: J2-C · ADR 0468, 0093
> blocked_by: US-JURIDICO-014, US-JURIDICO-015, US-JURIDICO-016, US-JURIDICO-017, US-JURIDICO-019

**Implementado em:** `Modules/Juridico/Http/Controllers/EscritorioGestaoController.php` · `resources/js/Pages/Juridico/EscritorioAuditoria.tsx` (parcial — ver casos.md da tela)

**Testado em:** `Modules/Juridico/Tests/Feature/Escritorio/GestaoContratoTest.php`

**Objetivo:** fechar o J2 com as garantias da LGPD testadas antes do piloto.

**DoD:**
- Pest tenant 98 × 99 em toda rota e serviço do J2 (escritório A nunca vê dado do B);
- toda leitura de prova, evento, matriz e dossiê grava em `jr_acessos`;
- encerrar o caso: exporta o caso completo para o escritório e marca para descarte conforme o prazo de guarda que o escritório
  definir; o registro de acesso não se apaga;
- checklist do piloto com 5 escritórios.

### US-JURIDICO-022 · Caminhos: entrevista, doenças associadas e tese — **P1**

> owner: — · priority: p1 · status: todo · type: story · fase: J2 · lote: J2-D · ADR 0468

**Implementado em:** _pendente_

**Objetivo:** o advogado conduz a entrevista do cliente e escolhe a tese; a IA só sugere doenças associadas, com a fonte.

**DoD:**
- respostas da entrevista gravadas no caso; sugestão da IA é rascunho com a prova de origem e só entra com aceite;
- a tese é escolhida pelo advogado; nenhum texto promete resultado.

**Protótipo:** `prototipo-ui/cowork/Wagner/prototipos/advpericia/Caminhos.dc.html`. **Casos e testes:** [LOTE-J2.md](LOTE-J2.md) §Próximas etapas.

### US-JURIDICO-023 · Pedido ao médico por objetivo — **P1**

> owner: — · priority: p1 · status: todo · type: story · fase: J2 · lote: J2-D · ADR 0468

**Implementado em:** _pendente_

**Objetivo:** gerar o pedido ao médico pelo objetivo da prova (descrição funcional, limitação, tempo), revisado pelo advogado.

**DoD:**
- o texto não orienta o médico sobre o que concluir (mesmo lint das lacunas, US-JURIDICO-018); envio registrado em `jr_acessos`.

**Protótipo:** `prototipo-ui/cowork/Wagner/prototipos/advpericia/PedidoMedico.dc.html`.

### US-JURIDICO-024 · Leitura do laudo pericial — **P1**

> owner: — · priority: p1 · status: todo · type: story · fase: J2 · lote: J2-D · ADR 0468

**Implementado em:** _pendente_

**Objetivo:** ler o laudo da perícia, ligar cada resposta ao quesito e mostrar onde ela diverge da prova do caso.

**DoD:**
- OCR vira rascunho; cada resposta aponta o trecho do laudo; divergência é sinalizada e nunca corrigida sem o advogado.

**Protótipo:** `prototipo-ui/cowork/Wagner/prototipos/advpericia/LaudoPericial.dc.html`.

### US-JURIDICO-025 · Pedido do advogado no app do paciente — **P1**

> owner: — · priority: p1 · status: todo · type: story · fase: J2 · lote: J2-D · ADR 0468, 0459

**Implementado em:** _pendente_

**Objetivo:** o pedido de uma lacuna (US-JURIDICO-018) chega ao app do paciente, que responde com o documento.

**DoD:**
- só o paciente do caso vê o pedido; o documento enviado entra como prova do caso e registra o acesso.

### US-JURIDICO-026 · Dossiê da perícia montado pelo paciente — **P2**

> owner: — · priority: p2 · status: todo · type: story · fase: J2 · lote: J2-D · ADR 0468, 0459

**Implementado em:** _pendente_

**Objetivo:** o paciente monta o histórico e envia ao escritório que ele escolheu, pelo NucleoPaciente.

**DoD:**
- escolha do escritório sem lista ranqueada; envio revogável; nenhuma leitura de outra empresa.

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
