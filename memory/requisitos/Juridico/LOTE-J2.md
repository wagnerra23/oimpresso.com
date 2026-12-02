---
id: requisitos-juridico-lote-j2
module: Juridico
type: plano-de-execucao
version: "0.1.0"
last_updated: "2026-12-02"
owners: [W]
status: planejado
pii: false
related_adrs:
  - 0468-advpericia-juridico-para-escritorios-emenda-0461
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
  - 0093-multi-tenant-isolation-tier-0
---

# Lote J2 — AdvPerícia (Jurídico para escritórios): lotes e ondas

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
