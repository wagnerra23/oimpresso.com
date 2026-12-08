---
id: requisitos-juridico-lote-j2
module: Juridico
type: plano-de-execucao
version: "0.2.0"
last_updated: "2026-12-04"
owners: [W]
status: entregue
pii: false
related_adrs:
  - 0468-advpericia-juridico-para-escritorios-emenda-0461
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
  - 0093-multi-tenant-isolation-tier-0
---

# Lote J2 — AdvPerícia (Jurídico para escritórios): lotes e ondas

> **Entregue** (US-JURIDICO-013 a 021 `done` no [SPEC](SPEC.md)). Este arquivo é o plano como foi escrito. Os caminhos de tela
> abaixo (`Pages/Juridico/Escritorio/...`) não são os do código: as telas ficaram planas, `Pages/Juridico/Escritorio*.tsx`
> (ex.: `EscritorioCaso.tsx`), pelo motivo registrado na US-JURIDICO-013.

> Para executar: `coordenador-paralelo` com "coordene em paralelo o lote J2-A do Juridico conforme
> memory/requisitos/Juridico/LOTE-J2.md". Cada onda roda em worktree isolada (`isolation: "worktree"`).
> US e critérios de aceite: [SPEC.md](SPEC.md) seção 1A. Decisão: [ADR 0468](../../decisions/0468-advpericia-juridico-para-escritorios-emenda-0461.md).
> Protótipo de tela aprovado: canvas "AdvPerícia — identidade visual, landing page e protótipo" (telas Dossiê do caso e Importar pacote).

## Ordem

| Lote | Modo | US | Estimativa (IA-pair) | Portão para o próximo |
|---|---|---|---|---|
| J2-F | sequencial, 1 agente | 013 | 6h | PR mergeado; Pest verde; menu JURÍDICO aparece só com o pacote |
| J2-A | paralelo, 4 ondas | 014, 015, 016, 017 | 38h | 4 PRs mergeados; caso de ponta a ponta com histórico recebido e matriz |
| J2-B | paralelo, 3 ondas | 018, 019, 020 | 20h | dossiê em PDF gerado num caso real; plano cobrando em sandbox |
| J2-C | sequencial, 1 agente | 021 | 6h | isolamento 98 × 99 verde em todo o J2; piloto com 5 escritórios |

Total: 70h IA-pair. J1 pendente (007, 008, 011) não bloqueia o J2 e não entra nestas ondas.

## Restrições que valem para todas as ondas (Tier 0)

- multiempresa: toda Model de negócio com `business_id` e escopo global (ADR 0093); teste tenant 98 × 99 (ADR 0358);
- nenhuma leitura de tabela de outra empresa; histórico de cliente entra só pelo recebimento aceito do NucleoPaciente (ADR 0459);
- dado de saúde com cast `encrypted`; leitura, download e geração gravam em `jr_acessos`;
- saída de IA ou OCR é rascunho até o advogado aceitar (zona Amarela); rascunho nunca vai para o PDF;
- OAB: nenhuma vitrine, lista, ranking ou indicação de escritório; nenhum texto que prometa resultado; nada de valor ligado a caso;
- PT-BR no domínio; Inertia + React; DS oimpresso (`AppSidebar`, `PageHeader`, `TabBar`, `KpiCard`, `Widget`, `StatusBadge`);
- ZERO git ops nas ondas (sem commit, push, branch, stash); o parent consolida.

## J2-F — fundação (sequencial)

```yaml
lote: J2-F
us_relacionada: US-JURIDICO-013
area_permitida:
  - "Modules/Juridico/Database/Migrations/2026_12_*_j2_*"
  - "Modules/Juridico/Entities/"            # só Models novos do J2 e as colunas novas de Caso
  - "Modules/Juridico/Http/Controllers/DataController.php"
  - "Modules/Juridico/Services/JuridicoAcesso.php"
  - "Modules/Juridico/Providers/RouteServiceProvider.php"
  - "Modules/Juridico/Routes/escritorio/"
  - "app/Sidebar/SidebarGroup.php"
  - "resources/js/Components/cockpit/Sidebar.tsx"   # só o cabeçalho JURÍDICO em SIDEBAR_GROUPS
  - "resources/js/Components/cockpit/shared.ts"     # só SIDEBAR_GROUP_HUE.juridico = 115
  - "resources/js/Pages/Juridico/Escritorio/Caso.tsx"
  - "resources/js/Pages/Juridico/Escritorio/abas/"  # um arquivo vazio por aba
  - "Modules/Juridico/Tests/Feature/JuridicoEscritorioFundacaoTest.php"
comparar_nao_duplicar:
  - "Ler ADR 0462 e tests/Feature/Sidebar/GruposSaudeRedeSidebarTest.php — copiar o padrão de grupo declarado pelo DataController"
  - "Ler Modules/Juridico/Entities/Concerns/SoInclusao.php — usar em jr_dossies e jr_prova_quesito"
output_esperado:
  - "1 migration com jr_quesitos, jr_provas, jr_eventos_funcionais, jr_prova_quesito, jr_dossies e colunas origem/beneficio_alvo em jr_casos"
  - "pacote juridico_escritorio + grupo juridico no menu"
  - "5 arquivos de rota vazios incluídos + Caso.tsx com abas e componentes vazios"
  - "Pest: pacote desligado 403/sem menu; ligado = grupo JURÍDICO; modo associação inalterado"
esforco_estimado: "6h"
```

## J2-A — 4 ondas em paralelo

```yaml
- onda: 1
  nome: "Casos do escritório e painel do caso"
  us_relacionada: US-JURIDICO-014
  area_permitida:
    - "Modules/Juridico/Http/Controllers/Escritorio/CasosController.php"
    - "Modules/Juridico/Http/Requests/Escritorio/Caso*"
    - "Modules/Juridico/Services/Escritorio/PainelDoCaso.php"
    - "Modules/Juridico/Routes/escritorio/casos.php"
    - "resources/js/Pages/Juridico/Escritorio/Casos/"
    - "resources/js/Pages/Juridico/Escritorio/abas/VisaoGeral.tsx"
    - "Modules/Juridico/Tests/Feature/Escritorio/Casos*"
  area_proibida_overlap:
    - "Routes/escritorio/recebimento.php, provas.php, quesitos.php (ondas 2-4)"
    - "abas Provas, LinhaDoTempo, Quesitos (ondas 3-4)"
  comparar_nao_duplicar:
    - "Reusar CasosController e Pages/Juridico/Index.tsx do J1 (filtro por origem), não recriar a caixa"
    - "CNIS, simulador, procuração e prazos do J1 entram no caso por componente, sem copiar"
  output_esperado: ["CRUD do caso", "painel com 4 KpiCards", "Pest feature + isolamento 98×99"]
  esforco_estimado: "8h"

- onda: 2
  nome: "Receber histórico pelo NucleoPaciente"
  us_relacionada: US-JURIDICO-015
  area_permitida:
    - "Modules/Juridico/Services/Recebimento/"
    - "Modules/Juridico/Listeners/"
    - "Modules/Juridico/Http/Controllers/Escritorio/RecebimentoController.php"
    - "Modules/Juridico/Routes/escritorio/recebimento.php"
    - "resources/js/Pages/Juridico/Escritorio/ReceberHistorico.tsx"
    - "Modules/Juridico/Tests/Feature/Escritorio/Recebimento*"
  area_proibida_overlap:
    - "Modules/NucleoPaciente/ (só consumir contrato público: convite, evento de recebimento aceito)"
  comparar_nao_duplicar:
    - "Ler ADR 0459 D2-D4 e Modules/NucleoPaciente (ConviteController, RecebimentoController, Recebimento, RecursoFhir)"
    - "Se faltar gancho público para o materializador, PARAR e reportar ao parent (vira PR no NucleoPaciente, fora desta onda)"
  output_esperado: ["convite a partir do caso", "materializador FHIR → jr_eventos_funcionais/jr_provas", "Pest aceite/recusa/revogação"]
  esforco_estimado: "10h"

- onda: 3
  nome: "Provas, OCR e linha do tempo"
  us_relacionada: US-JURIDICO-016
  area_permitida:
    - "Modules/Juridico/Services/Provas/"
    - "Modules/Juridico/Jobs/LerProvaPorOcr.php"
    - "Modules/Juridico/Http/Controllers/Escritorio/ProvasController.php"
    - "Modules/Juridico/Routes/escritorio/provas.php"
    - "resources/js/Pages/Juridico/Escritorio/abas/Provas.tsx"
    - "resources/js/Pages/Juridico/Escritorio/abas/LinhaDoTempo.tsx"
    - "Modules/Juridico/Tests/Feature/Escritorio/Provas*"
  comparar_nao_duplicar:
    - "Ler o uso de Prism PHP no Jana/Copiloto e a fila existente antes de criar job novo"
    - "Ler Modules/Arquivos para armazenamento privado por empresa"
  output_esperado: ["upload + sha256", "OCR em fila como rascunho", "linha do tempo única", "Pest"]
  esforco_estimado: "10h"

- onda: 4
  nome: "Matriz prova × quesito"
  us_relacionada: US-JURIDICO-017
  area_permitida:
    - "Modules/Juridico/Services/Quesitos/"
    - "Modules/Juridico/Database/Seeders/QuesitosPericiaSeeder.php"
    - "Modules/Juridico/Http/Controllers/Escritorio/QuesitosController.php"
    - "Modules/Juridico/Routes/escritorio/quesitos.php"
    - "resources/js/Pages/Juridico/Escritorio/abas/Quesitos.tsx"
    - "Modules/Juridico/Tests/Feature/Escritorio/Quesitos*"
  comparar_nao_duplicar:
    - "Conferir a fonte da quesitação padronizada antes do seeder; marcar [a conferir] o que não confirmar"
  output_esperado: ["seeder versionado", "ligação com força", "sugestão IA rascunho + aceite", "completude por benefício", "Pest"]
  esforco_estimado: "10h"
```

## J2-B — 3 ondas em paralelo (depois do J2-A)

```yaml
- onda: 5
  nome: "Lacunas e próximas ações"
  us_relacionada: US-JURIDICO-018
  area_permitida: ["Modules/Juridico/Services/Lacunas/", "resources/js/Pages/Juridico/Escritorio/abas/ProximasAcoes.tsx", "Modules/Juridico/Tests/Feature/Escritorio/Lacunas*"]
  esforco_estimado: "6h"
- onda: 6
  nome: "Dossiê da perícia em PDF"
  us_relacionada: US-JURIDICO-019
  area_permitida: ["Modules/Juridico/Services/Dossie/", "Modules/Juridico/Routes/escritorio/dossie.php", "Modules/Juridico/Resources/views/pdf/", "Modules/Juridico/Tests/Feature/Escritorio/Dossie*"]
  comparar_nao_duplicar: ["Reusar DossieDoCaso do J1 e o gerador de PDF já usado no NucleoPaciente (US-NP-010)"]
  esforco_estimado: "8h"
- onda: 7
  nome: "Plano AdvPerícia e cobrança"
  us_relacionada: US-JURIDICO-020
  area_permitida: ["Modules/Juridico/Http/Controllers/DataController.php (só superadmin_package)", "database/seeders/ do plano", "Modules/Juridico/Tests/Feature/Escritorio/Plano*"]
  comparar_nao_duplicar: ["Usar Superadmin + RecurringBilling como os outros módulos pagos; nada de cobrança nova"]
  esforco_estimado: "6h"
```

## J2-C — fechamento (sequencial)

US-JURIDICO-021: varredura 98 × 99 em todo o J2, `jr_acessos` completo, encerramento do caso e checklist do piloto. 6h.

## Próximas etapas — casos de uso e testes (2026-12-04)

> Pedido de [W] em 2026-12-04: "quais casos de uso devem ser criados para validar as próximas etapas? quais testes?
> procure e compare com os melhores". Parte do quadro "O que já foi aplicado" do canvas de protótipos (main `3700ee1`):
> 9 telas parciais e 7 só no protótipo. Cada etapa abaixo diz os casos de uso (UC) que provam que ela está pronta e o
> teste que defende cada um. Regra do projeto: o UC só ganha id quando tem teste que o cite; antes disso fica como
> `[BACKLOG]` no `.casos.md` da tela.

### Como os melhores validam o mesmo tipo de funcionalidade

| Funcionalidade | Referência | O que eles garantem | O que vira caso de uso aqui |
|---|---|---|---|
| Aviso de prazo ao cliente | Clio Manage (lembretes de data por texto, mais de um lembrete, registro de quem mudou a data) | lembrete em mais de um momento; a data vem da regra, a pessoa confere | dois marcos (no registro e na véspera), cada um uma vez só; só data e o que levar |
| Relatório agregado sem identificar ninguém | CMS e órgãos de saúde dos EUA (supressão de célula pequena, limite entre 5 e 11; supressão complementar) | nenhuma contagem pequena publicada; nenhuma célula deduzível por subtração | contagem de 1 a 4 vira "menos de 5" e a segunda menor da linha também some |
| Consentimento dado e revogado pelo próprio titular | HL7 FHIR Consent Management e Flexpa (autosserviço, revogação imediata, auditoria de quem registrou) | o titular vê todas as autorizações e revoga sozinho; vale na hora; a auditoria diz se foi ele ou um intermediário | revogar pelo app corta o acesso na próxima requisição; o registro marca o paciente como autor |
| Sugestão de IA em processo jurídico | Clio (eventos sugeridos pela IA ficam como rascunho até o advogado confirmar) | a IA não decide; cada sugestão mostra a fonte | saída de IA é rascunho, aponta a prova de origem e nunca entra no PDF sem aceite |

Onde o oimpresso já está igual ou acima: isolamento entre empresas testado em toda tela (98 × 99), registro de
acesso só-inclusão e regra da OAB (nenhuma vitrine ou ranking) presa em teste. Onde estava abaixo: não avisava o
cliente, não tinha relatório agregado com supressão e o titular não revogava sozinho — o #11936 fecha os três.

### Lote J1 restante (US-007, 008, 011) — entregue no #11936

O #11936 fecha o J1 (e as US-010 e 012). Os casos de uso dele estão nos `.casos.md` das telas (`CasoDoAssociado`,
`Relatorio`, `Public/MeuAdvogado`). Comparado com a tabela de referência acima, falta só um ajuste, a fazer depois
do merge dele:

| Etapa | Ajuste | Por quê | Teste |
|---|---|---|---|
| US-JURIDICO-008 · relatório | limite publicável de 3 para 5 (`juridico.relatorio_minimo`) e supressão complementar: se a linha tem total publicado e só uma célula escondida, a segunda menor também some | com uma célula só escondida e o total publicado, ela sai por subtração; 5 é o piso usado nos relatórios públicos de saúde | estender `JuridicoRelatorioContratoTest`: linha com uma célula de 1 a 4 esconde também a segunda menor |
| US-JURIDICO-007 · aviso de prazo | segundo aviso na véspera, além do aviso ao registrar | a referência (Clio) manda mais de um lembrete | estender o teste do aviso: véspera sai uma vez, prazo cumprido não sai |

**Feito em 2026-12-04.** O mínimo passou a 5 (UC-JURR-05). A supressão complementar já estava no código entregue: o
relatório não publica total por linha, e o total da coluna some quando alguma linha dela foi protegida — não há
subtração que revele a célula, então a "segunda menor" não precisou sumir. O aviso sai 2 dias antes e na véspera
("Perícia amanhã, 11/12/2026"), um por antecedência (`jr_avisos_prazo.dias_antes`, UC-JURP-08).

### Parciais do J2 — casos que faltam para fechar

| Etapa | Casos de uso a criar | Teste |
|---|---|---|
| US-JURIDICO-020 · plano e cobrança | planos cadastrados aparecem com preço fixo e nunca ligados a caso · 30 dias grátis contados do cadastro · fim do teste sem pagamento bloqueia criar caso e mantém leitura · cobrança só pelo RecurringBilling | estender `GestaoContratoTest` |
| US-JURIDICO-021 · encerramento do caso | encerrar exige motivo e grava em `jr_acessos` · caso encerrado não aceita prova nova nem dossiê novo · histórico recebido fica legível pelo prazo de guarda · varredura 98 × 99 em todas as rotas do escritório | estender `GestaoContratoTest` + teste de rotas por nome |

### Só no protótipo — US e casos a criar

| Tela | US proposta | Casos de uso | Teste |
|---|---|---|---|
| Lote 4 · Caminhos (entrevista, doenças associadas, tese) | US-JURIDICO-022 | entrevista guiada grava respostas no caso · doença associada sugerida pela IA fica rascunho com a fonte · tese escolhida pelo advogado, nunca pela IA · nenhum texto promete resultado | `CaminhosContratoTest` |
| Lote 4 · Pedido ao médico por objetivo | US-JURIDICO-023 | modelo por objetivo (descrição funcional, limitação, tempo) · advogado revisa antes de enviar · texto não orienta o médico sobre o que concluir · envio registrado | `PedidoAoMedicoContratoTest` (reusa o lint de texto das lacunas) |
| Lote 4 · Leitura do laudo pericial | US-JURIDICO-024 | OCR do laudo vira rascunho · cada quesito respondido aponta o trecho · divergência com a prova do caso é sinalizada, nunca corrigida sozinha | `LaudoPericialContratoTest` |
| App do paciente · pedido do advogado | US-JURIDICO-025 | pedido da lacuna (US-018) aparece no app do paciente certo · paciente responde com documento e ele entra como prova do caso · outro paciente nunca vê | `PedidoNoAppContratoTest` |
| VivaFibro · Dossiê da perícia (paciente) | US-JURIDICO-026 | paciente monta e envia o histórico ao escritório escolhido por ele (NucleoPaciente, ADR 0459) · lista de escritórios sem ranking · envio revogável | teste no NucleoPaciente |
| Landing page AdvPerícia | sem US (site comercial) | texto sem promessa de resultado e sem captação de cliente (OAB) | lint de texto no build do site |

### Fora do Jurídico (dono de cada uma)

| Tela | Dono | Caso de uso que fecha |
|---|---|---|
| Relatório para avaliação médica | LinhaCuidado (ADR 0467 etapa 2) | sugestão da IA impressa só depois do aceite do profissional; nenhum CID inferido sem fonte |
| Jana da associação · Atendimento WhatsApp | Jana · Whatsapp | respostas só com dados da empresa da sessão; nenhum dado de saúde fora do consentimento |
| Financeiro, Cobrança recorrente, Usuários, Configurações | núcleo | comparação de tela pelo protocolo D1–D8 (`comparar-design-prod`) com o protótipo |
| Mensalidades no celular | Associacoes | E2E em 390 px: lote de cobrança aberto e confirmado sem rolagem horizontal |
