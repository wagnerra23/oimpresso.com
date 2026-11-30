---
id: requisitos-diagnosticofibro-spec
module: DiagnosticoFibro
version: "0.1.0"
last_updated: "2026-11-29"
owners: [W]
status: rascunho
status_nota: "US-DFIB-001 a 016 construídas (esqueleto do sistema de qualidade em qms/, gate advisory, módulo desligado por padrão, três modos com recusa, núcleo puro com casos de referência e fronteira testada, confirmação item a item, registro só-inclusão, assinatura do médico antes de qualquer saída, ficha técnica para o comitê de IA, aviso de apoio de software ao paciente e o Fisio sem o cálculo); 017 a fazer"
type: spec
scope: dispositivo médico (SaMD classe II) — apoio à verificação dos critérios ACR 2016 de fibromialgia
pii: false
anchor_format: "v1"
us_count: 17
us_list:
  - US-DFIB-001
  - US-DFIB-002
  - US-DFIB-003
  - US-DFIB-004
  - US-DFIB-005
  - US-DFIB-006
  - US-DFIB-007
  - US-DFIB-008
  - US-DFIB-009
  - US-DFIB-010
  - US-DFIB-011
  - US-DFIB-012
  - US-DFIB-013
  - US-DFIB-014
  - US-DFIB-015
  - US-DFIB-016
  - US-DFIB-017
related_adrs:
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0450-fisio-notificar-componente-clinico-classe-ii-anvisa
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# Especificação funcional — DiagnosticoFibro (apoio ao diagnóstico de fibromialgia)

> **Decisão:** [ADR 0458](../../decisions/0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado.md) — aceita por [W] em 2026-11-28.
> **Uso pretendido (fixo, ADR 0458 D2):** o software calcula WPI, SSS e a verificação dos critérios ACR 2016 (Wolfe et al., 2016) a partir de respostas a questionários e da confirmação item a item pelo médico, exibindo o cálculo completo. Não emite diagnóstico; a decisão diagnóstica é exclusiva do médico.
> **Convenção do ID:** `US-DFIB-NNN`. A ordem segue a ADR 0458 D14 (entregas 1 a 5) e depois as demais decisões. Cada US cabe num PR de até 300 linhas.
> **Testes:** Pest no tenant fictício 98, com 99 como segundo tenant nos testes de isolamento ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)); E2E (Playwright) onde o critério é de tela. Os nomes de teste abaixo são o contrato a criar; nenhum existe ainda.
> **Texto do produto:** "apoio à verificação dos critérios do ACR 2016; a decisão é do médico". Proibido "diagnostica", "detecta fibromialgia" ou equivalente (D2).

## 1. Personas

| Persona | Contexto | Acesso |
|---|---|---|
| **Médico com CRM ativo** | confere item a item, considera os diferenciais, decide e assina | login da clínica, `business_id` da sessão |
| **Paciente** | responde os questionários; recebe só o que o médico assinou e o aviso de apoio de software | nunca vê o resultado do cálculo |
| **Administrador da clínica** | liga o módulo dentro do modo permitido e lê a ficha técnica para o comitê de IA | permissões `dfib.*` da empresa |
| **Superadmin oimpresso** | libera o pacote e registra versão liberada, parecer do CEP e número da notificação | global |

## 2. User stories

### US-DFIB-001 · Esqueleto do sistema de qualidade em `qms/` — **P0**

**Implementado em:** `memory/requisitos/DiagnosticoFibro/qms/finalidade.md` · `memory/requisitos/DiagnosticoFibro/qms/plano-desenvolvimento-iec62304.md` · `memory/requisitos/DiagnosticoFibro/qms/plano-risco-iso14971.md` · `memory/requisitos/DiagnosticoFibro/qms/soup.md` · `memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-NNNN.md` · `Modules/DiagnosticoFibro/Config/config.php` (chave `uso_pretendido`) — D14 entrega 1; os três planos são pontos de entrada para os documentos numerados 02, 03/04 e 05 (sem segunda cópia); o modelo de CR é o qms/06 §3 com `##`

**Testado em:** `Modules/DiagnosticoFibro/Tests/Unit/DfibQmsEsqueletoTest.php`

> owner: — · priority: p0 · status: done · type: story · ADR 0458 D11, D14.1

**Objetivo:** ter no repositório, antes de qualquer código do núcleo, a finalidade de uso, o plano de desenvolvimento IEC 62304, o plano e a análise de risco ISO 14971 e a lista de SOUP, para o código nascer sob esse plano.

**DoD:**
- existem `qms/finalidade.md` (frase do D2 literal), `qms/plano-desenvolvimento-iec62304.md` (classe de segurança B, com A como alternativa a decidir pela consultoria), `qms/plano-risco-iso14971.md`, `qms/soup.md` e o diretório `qms/mudancas/` com o modelo `CR-DFIB-NNNN.md`;
- `DfibQmsEsqueletoTest` (Pest, arquitetura) reprova se algum desses arquivos faltar ou se `finalidade.md` divergir byte a byte da frase do D2 guardada em `config('diagnosticofibro.uso_pretendido')`.

### US-DFIB-002 · Gate `dfib-dispositivo-gate` em modo advisory — **P0**

**Implementado em:** `scripts/governance/dfib-classifica-pr.mjs` · `.github/workflows/dfib-dispositivo-gate.yml` · `scripts/governance/gates-registry.json` · verificado@fafe7ff (2026-11-28) — gate advisory; promoção a required é decisão [W] após morder

**Testado em:** `scripts/governance/dfib-classifica-pr.mjs` (`--selftest`, 6 casos, rodado pelo job `selftest` do workflow `dfib-dispositivo-gate`)

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-001 · ADR 0458 D5, D14.2

**Objetivo:** classificar todo PR que toca o núcleo (T1 a T4) antes do deploy e exigir suíte de referência verde e registro de mudança.

**DoD:**
- PR que altera `Modules/DiagnosticoFibro/Core/**`, `Modules/DiagnosticoFibro/Resources/js/Regulado/**` ou a lista de dependências visuais congeladas sem um `qms/mudancas/CR-DFIB-NNNN.md` novo sai vermelho no job; PR fora dessas áreas é T0 e sai verde;
- o registro de mudança sem os campos tipo (T1–T4), justificativa, resultado da suíte e revisão de risco sai vermelho;
- bite-test com fixture boa e ruim (`--selftest`) prova que morde; o job nasce advisory e não entra nos required (promoção é decisão [W] depois de morder).

### US-DFIB-003 · Módulo vazio com pacote próprio, desligado por padrão — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/module.json` · `Modules/DiagnosticoFibro/Http/Controllers/DataController.php` · `Modules/DiagnosticoFibro/Http/Middleware/DfibLiberado.php` · `Modules/DiagnosticoFibro/Routes/web.php` · `Modules/DiagnosticoFibro/Tests/Feature/DfibModuloVisibilidadeTest.php` · verificado@4f99289 (2026-11-28) — D14 entrega 3; o caso multi-tenant (`DfibMultiTenantTest` do DoD) está dentro do `DfibModuloVisibilidadeTest`; sem item de menu até a primeira tela

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibModuloVisibilidadeTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-001 · ADR 0458 D1, D4, D14.3

**Objetivo:** existir `Modules/DiagnosticoFibro` com pacote de superadmin próprio, separado do `fisio_module`, sem nada visível a quem não tem o pacote.

**DoD:**
- `DfibModuloVisibilidadeTest`: empresa sem o pacote `diagnosticofibro_module` não vê menu e recebe 404/403 nas rotas `dfib.*`; empresa com o pacote e modo desligado também não vê nada;
- permissões `dfib.*` sem concessão padrão; sem hardcode de `business_id` (passa `NoHardcodeBusinessIdInModulesTest`);
- `DfibMultiTenantTest`: dado da empresa 98 não aparece na 99.

### US-DFIB-004 · Três modos por empresa com recusa automática — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Services/DfibModos.php` · `Modules/DiagnosticoFibro/Entities/ModoTroca.php` · `Modules/DiagnosticoFibro/Database/Migrations/2026_11_28_000001_create_dfib_modo_trocas.php` · `Modules/DiagnosticoFibro/Tests/Feature/DfibModosTest.php` · verificado@4f99289 (2026-11-28) — D14 entrega 3; faixa verificada no payload da rota (o E2E `dfib-modo-pesquisa.spec` e o PDF chegam com a primeira tela); a recusa de plano cobrado é no lado da empresa (trocar para pesquisa com assinatura de preço > 0), o lado do superadmin (associar o pacote a plano com preço) fica pendente

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibModosTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-003 · ADR 0458 D4

**Objetivo:** guardar por empresa o modo (desligado, pesquisa, produção) junto com a versão do algoritmo, e recusar a troca quando faltar condição.

**DoD:** (`DfibModosTest`)
- padrão desligado; ir para pesquisa sem número do parecer do CEP ou sem protocolo é recusado com mensagem em PT-BR;
- ir para produção sem versão liberada no sistema de qualidade ou sem número da notificação na Anvisa é recusado; versão não liberada é recusada mesmo com notificação;
- em modo pesquisa a faixa "USO INVESTIGACIONAL" aparece em toda tela do módulo e no PDF (E2E `dfib-modo-pesquisa.spec`);
- em modo pesquisa o pacote não pode estar em plano cobrado: associar o pacote a plano com preço é recusado;
- cada troca de modo grava quem, quando, versão e condição apresentada, em tabela só de inclusão.

### US-DFIB-005 · Só médico com CRM ativo, no login da clínica — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Http/Middleware/DfibMedico.php` · `Modules/DiagnosticoFibro/Services/Crm/VerificaCrm.php` · `Modules/DiagnosticoFibro/Services/Crm/CrmDeclaradoManual.php` · `Modules/DiagnosticoFibro/Http/Controllers/MedicoController.php` · `Modules/DiagnosticoFibro/Entities/CrmDeclaracao.php` · `Modules/DiagnosticoFibro/Entities/Encerramento.php` · `Modules/DiagnosticoFibro/Database/Migrations/2026_11_29_000003_create_dfib_crm_declaracoes_e_encerramentos.php` · `Modules/DiagnosticoFibro/Http/Controllers/ConfirmacaoController.php` · `Modules/DiagnosticoFibro/Routes/web.php` · verificado@e578f1e (2026-11-29) — o médico é quem tem CRM ativo declarado pela clínica na empresa da sessão (driver manual: número, UF, situação, data da conferência no conselho e responsável; a última declaração vale, só inclusão); a permissão `dfib.confirmar` saiu e entrou `dfib.credenciar` para declarar o CRM; a consulta automática ao CFM fica pendente (nenhum driver chama serviço externo); o módulo não tem item de menu (abre pela avaliação), então "não ver o menu" vale por construção; encerrar sem usar o cálculo grava em `dfib_encerramentos` (só inclusão) e fecha a avaliação para conclusão

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAcessoMedicoTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-003 · ADR 0458 D2, D12

**Objetivo:** o módulo só aparece para usuário identificado como médico com CRM ativo, dentro do login da clínica que tem o módulo ligado, e respeita o direito do médico de não usar.

**DoD:** (`DfibAcessoMedicoTest`)
- usuário sem CRM cadastrado, com CRM inativo ou de outra empresa não vê o menu e recebe 403 nas rotas;
- médico com CRM ativo vê o módulo só na empresa da sessão;
- o médico pode encerrar a avaliação sem usar o cálculo, e isso fica registrado sem bloquear o atendimento.

### US-DFIB-006 · Núcleo puro com contrato de entrada e saída versionado — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Core/CalculoAcr2016.php` · `Modules/DiagnosticoFibro/Core/ResultadoAcr2016.php` · `Modules/DiagnosticoFibro/Core/EntradaInvalida.php` · `Modules/DiagnosticoFibro/Core/VersaoNucleo.php` · `Modules/DiagnosticoFibro/Config/config.php` · verificado@84a50ac (2026-11-28) — D14 entrega 4; versão `0.1.0` (não liberada; `1.0.0` fica para a notificação); a tela e o PDF leem a constante quando existirem (US-DFIB-009/012)

**Testado em:** `Modules/DiagnosticoFibro/Tests/Unit/DfibNucleoContratoTest.php` · `Modules/DiagnosticoFibro/Tests/Unit/DfibNucleoPurezaTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-002 · ADR 0458 D3, D5

**Objetivo:** o dispositivo ser só `Modules/DiagnosticoFibro/Core/`: PHP puro, sem banco nem sessão, que recebe respostas confirmadas e devolve WPI, SSS, regiões, duração e critério atendido, com versão semântica.

**DoD:**
- `DfibNucleoContratoTest` (Pest unit): entrada inválida (item faltando, valor fora da faixa) lança exceção de contrato; saída traz a versão do núcleo e todos os campos do contrato;
- a versão segue SemVer (MAJOR = mudança reportável; MINOR/PATCH = não reportável) e está numa constante única lida pela tela, pelo PDF e pelo registro;
- `DfibNucleoPurezaTest` (arquitetura): nenhum arquivo de `Core/` usa `DB`, `Eloquent`, `session()`, `request()`, `auth()` nem facades do Laravel.

### US-DFIB-007 · Cálculo migrado do Fisio e suíte de casos de referência — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Core/CalculoAcr2016.php` · `Modules/DiagnosticoFibro/Core/AreasAcr2016.php` · `Modules/DiagnosticoFibro/Core/CASOS-REFERENCIA.sha256` · `Modules/DiagnosticoFibro/Tests/Unit/casos-referencia-acr2016.php` · `memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-0001.md` · verificado@84a50ac (2026-11-28) — D14 entrega 4; casos só do artigo ACR 2016 (os do estudo de validação entram por registro de mudança); a comparação caso a caso com o cálculo do Fisio valeu até a US-DFIB-014, que removeu o cálculo de lá (os casos FPS-41 seguem nos casos de referência); legado marcado no plano de desenvolvimento do sistema de qualidade, §5

**Testado em:** `Modules/DiagnosticoFibro/Tests/Unit/DfibCasosReferenciaTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-006 · ADR 0458 D5, D7, D11

**Objetivo:** levar para o núcleo o cálculo de WPI, SSS e critério ACR 2016 que hoje está no Fisio, com cada versão numerada e testada contra casos de referência congelados.

**DoD:**
- `DfibCasosReferenciaTest`: casos com resultado esperado tirados do artigo ACR 2016 e, depois, do estudo de validação; todos com saída idêntica; inclui as fronteiras dos dois caminhos de limiar, a regra de dor generalizada sem mandíbula, tórax e abdome, e a duração de 3 meses;
- os casos que o Fisio cobre hoje no `PontuacaoQuestionarioTest` (UC-FPS-41) passam no núcleo com o mesmo resultado;
- o arquivo de casos tem hash registrado; mudar um caso exige registro de mudança (o gate da US-DFIB-002 reprova sem ele);
- o código vindo do Fisio é marcado como software legado no `qms/`, com a análise de risco pendente justificada.

### US-DFIB-008 · Teste de arquitetura da fronteira do núcleo — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Tests/Unit/DfibFronteiraNucleoTest.php` · `Modules/DiagnosticoFibro/Services/DfibConfirmacao.php` · `Modules/DiagnosticoFibro/Http/Controllers/ConfirmacaoController.php` · `Modules/DiagnosticoFibro/Config/config.php` · verificado@e578f1e (2026-11-29) — adaptador declarado: o DfibConfirmacao (reexporta `ITENS` e `VERSAO_NUCLEO` para o controller e a config, que antes citavam o núcleo direto); além dele só o próprio núcleo e os testes unitários dele; varre cada arquivo PHP do repositório fora de vendor/node_modules/storage e pastas ocultas, sem comentários; fora do alcance, declarado: nome de classe montado por concatenação

**Testado em:** `Modules/DiagnosticoFibro/Tests/Unit/DfibFronteiraNucleoTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-006 · ADR 0458 D3

**Objetivo:** garantir que nenhum código fora do adaptador do módulo chame o núcleo, para que mudança fora dele nunca seja mudança do dispositivo.

**DoD:** (`DfibFronteiraNucleoTest`)
- referência a classe de `Modules\DiagnosticoFibro\Core` em qualquer arquivo fora do adaptador declarado (incluindo `Modules/Fisio`, `Modules/Jana` e `app/`) reprova;
- controle positivo: fixture com uma chamada indevida faz o teste falhar; o adaptador real passa.

### US-DFIB-009 · Componente regulado que mostra a conta inteira — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Resources/js/Regulado/ConfirmacaoItens.tsx` · `Modules/DiagnosticoFibro/Resources/js/Regulado/DEPENDENCIAS-CONGELADAS.txt` · `Modules/DiagnosticoFibro/Http/Controllers/ConfirmacaoController.php` · `Modules/DiagnosticoFibro/Config/config.php` · `memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-0003.md` · verificado@c917458 (2026-11-29) — conta inteira e limites no componente regulado (CR-DFIB-0003, T2, núcleo segue `0.1.0`); cada valor vem da entrada que o núcleo recebeu (`conta.entrada`); o render é provado em jsdom (`dfib-conta-inteira.spec.tsx`, caso de referência congelado) e o E2E com o app inteiro fica para o smoke da tela; tokens e estilos entram na lista sem derivar de import (o teste confere que existem)

**Testado em:** `tests/js/dfib-conta-inteira.spec.tsx` · `Modules/DiagnosticoFibro/Tests/Unit/DfibLinguagemTest.php` · `Modules/DiagnosticoFibro/Tests/Unit/DfibDependenciasCongeladasTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-007 · ADR 0458 D2, D3, D9

**Objetivo:** um único componente de exibição em `Resources/js/Regulado/` mostra cada item, cada soma, cada limiar e a conclusão do critério, com versão do cálculo e limites conhecidos, e congela suas dependências visuais.

**DoD:**
- E2E `dfib-conta-inteira.spec`: para um caso de referência, a tela mostra as 19 regiões do WPI com o valor confirmado, as parcelas do SSS, os limiares aplicados, a duração e a versão do núcleo; nenhum número aparece sem a origem;
- a tela mostra os limites do critério medidos na literatura (D9) e o texto "apoio à verificação dos critérios do ACR 2016; a decisão é do médico";
- `DfibLinguagemTest`: os textos do módulo não contêm "diagnostica", "detecta fibromialgia" nem os equivalentes listados em `config('diagnosticofibro.termos_proibidos')`;
- as dependências visuais do componente (tokens e componentes do design system) estão listadas com versão fixa; `DfibDependenciasCongeladasTest` reprova se a lista divergir do que o componente importa.

### US-DFIB-010 · Tela de confirmação item a item — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Resources/js/Regulado/ConfirmacaoItens.tsx` · `Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.tsx` · `Modules/DiagnosticoFibro/Http/Controllers/ConfirmacaoController.php` · `Modules/DiagnosticoFibro/Services/DfibConfirmacao.php` · `memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-0002.md` · verificado@d42febd (2026-11-28) — D14 entrega 5; controles de confirmação no componente regulado (CR-DFIB-0002, T2, usabilidade somativa pendente antes de produção); o acesso é do médico com CRM ativo declarado na empresa (US-DFIB-005); a conclusão já exige os diferenciais da lista (parte da US-DFIB-011, sem a assinatura da US-DFIB-012); conta mínima, a conta inteira é a US-DFIB-009; o E2E `dfib-confirmacao.spec` fica para o smoke da tela

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibConfirmacaoTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-009, US-DFIB-005 · ADR 0458 D2, D14.5

**Objetivo:** o questionário do paciente só pré-preenche; o médico confirma ou corrige cada item antes de o cálculo valer.

**DoD:**
- `DfibConfirmacaoTest`: o núcleo não recebe item não confirmado; com um único item pendente o resultado não é calculado e a tela diz qual falta;
- item corrigido pelo médico grava valor do paciente e valor confirmado, os dois;
- E2E `dfib-confirmacao.spec`: o médico percorre os itens, corrige um, e o resultado só aparece depois do último confirmado.

### US-DFIB-011 · Registro dos diagnósticos diferenciais considerados — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Services/DfibConfirmacao.php` · `Modules/DiagnosticoFibro/Config/config.php` · `Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.tsx` · verificado@c917458 (2026-11-29) — a lista vem do config e cada item exige conclusão (excluído/não excluído); o registro guarda conclusão, rótulo vigente e o texto livre de outros (até 2000 caracteres); enquanto a US-DFIB-012 não existe, "assinar" é registrar a conclusão; o campo de outros e os controles ficam no componente regulado, sem mudança nele

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibDiferenciaisTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-010 · ADR 0458 D2

**Objetivo:** antes de assinar, o médico registra se considerou os diferenciais (artrite reumatoide, lúpus, hipotireoidismo e outros).

**DoD:** (`DfibDiferenciaisTest`)
- assinar sem marcar a lista de diferenciais é recusado; a lista vem de `config('diagnosticofibro.diferenciais')` com campo livre para outros;
- o registro guarda quais foram considerados e com que conclusão, junto com a avaliação assinada.

### US-DFIB-012 · Nada vai ao prontuário nem ao paciente sem assinatura do médico — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Services/DfibAssinatura.php` · `Modules/DiagnosticoFibro/Entities/Assinatura.php` · `Modules/DiagnosticoFibro/Database/Migrations/2026_11_29_300001_create_dfib_assinaturas.php` · `app/Contracts/Prontuario/RecebeAvaliacaoAssinada.php` · `Modules/DiagnosticoFibro/Http/Controllers/ConfirmacaoController.php` · `Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.tsx` · verificado@2efd837 (2026-11-29) — assina só o médico que registrou a conclusão, com confirmação explícita e CRM ativo; a assinatura é só inclusão (`dfib_assinaturas`, trigger + model) e guarda nome, CRM, hash do documento e o resultado da entrega; a saída para o prontuário é o contrato do núcleo `RecebeAvaliacaoAssinada` (o regulado não importa outro módulo); nenhum módulo o implementa ainda (ligar o prontuário do Fisio é decisão [W]), então hoje a assinatura vale e grava `sem_prontuario`; o módulo não tem rota pública, e-mail, notificação nem PDF; a assinatura digital ICP-Brasil fica fora (assinatura = ato registrado do médico logado)

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAssinaturaTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-011 · ADR 0458 D2, D6

**Objetivo:** o resultado só sai do módulo depois que o médico assina, e nunca é mostrado ao paciente.

**DoD:** (`DfibAssinaturaTest`)
- sem assinatura, nenhuma escrita em prontuário (Fisio ou outro) e nenhuma mensagem, PDF ou tela para o paciente;
- depois da assinatura, o prontuário recebe a decisão do médico e o cálculo como anexo, com nome e CRM;
- nenhuma rota ou payload acessível ao paciente contém o resultado do critério (inclui o portal do paciente).

### US-DFIB-013 · Registro auditável de sugestão × decisão, sem apagar — **P0**

**Implementado em:** `Modules/DiagnosticoFibro/Database/Migrations/2026_11_28_000002_create_dfib_avaliacoes_e_registros.php` · `Modules/DiagnosticoFibro/Entities/Registro.php` · `Modules/DiagnosticoFibro/Entities/Avaliacao.php` · `Modules/DiagnosticoFibro/Entities/SoInclusao.php` · `Modules/DiagnosticoFibro/Services/DfibConfirmacao.php` · verificado@d42febd (2026-11-28) — D14 entrega 5; um registro por avaliação (único), com hash sha256 dos 26 valores confirmados, saída e versão do núcleo, commit (config diagnosticofibro.commit_sha ou o HEAD do git), modo vigente, itens paciente × confirmado, diferenciais e decisão; o paciente entra só por `contact_id` (D8); relatório de discordâncias por versão em `dfib.discordancias`, só superadmin

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibRegistroAuditavelTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-010 · ADR 0458 D8, D14.5

**Objetivo:** a cada uso, guardar hash da entrada, saída, versão do núcleo, commit do git, decisão do médico e, se ele discordar, o motivo obrigatório, para a tecnovigilância.

**DoD:** (`DfibRegistroAuditavelTest`)
- tabela com `business_id` indexado; trigger recusa UPDATE e DELETE; nenhum `forceDelete`;
- discordância sem motivo é recusada;
- isolamento 98×99;
- relatório de discordâncias por versão do núcleo disponível ao superadmin, sem dado identificável do paciente.

### US-DFIB-014 · Cálculo ACR 2016 desligado no Fisio — **P0**

**Implementado em:** `Modules/Fisio/Services/Questionarios/PontuacaoQuestionario.php` · `Modules/Fisio/Services/Questionarios/CatalogoQuestionarios.php` · `Modules/Fisio/Http/Controllers/PacientesController.php` · `Modules/Fisio/Resources/js/Pages/Fisio/_components/Questionarios.tsx` · `memory/decisions/0460-fisio-sem-veredito-acr2016-emenda-0437.md` · `Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Show.casos.md` · verificado@e578f1e (2026-11-29) — o Fisio grava só as 26 respostas (`score` nulo, `detalhe` vazio) e a ficha tira escore e detalhe do ACR 2016 até de resposta antiga; a conta só existe no núcleo, chamada só pelo adaptador (US-DFIB-008) atrás do modo da empresa; emenda da 0437 §5 pela ADR 0460 (ADR aceita é só-inclusão); o teste de paridade com o Fisio saiu do `DfibCasosReferenciaTest`; levar as respostas do Fisio para a conferência no módulo é passo à parte, sem US; laudos e exportação do estudo do Fisio leem o `score` gravado e mostram a soma antiga só em resposta gravada antes desta US (fora de produção)

**Testado em:** `Modules/Fisio/Tests/Feature/FisioSemVereditoAcrTest.php`

> owner: — · priority: p0 · status: done · type: story · blocked_by: US-DFIB-007 · ADR 0458 D7

**Objetivo:** o Fisio, em produção, fica só com o registro das respostas: sem soma, sem limiar e sem conclusão (UC-FPS-41 desligado no Fisio).

**DoD:**
- `FisioSemVereditoAcrTest`: em produção, a tela de questionários do Fisio não mostra "Critérios ACR 2016" nem WPI/SSS somados; o payload não traz esses campos;
- o cálculo do Fisio é removido e as chamadas passam pelo adaptador do módulo, só quando o módulo está ligado na empresa;
- no mesmo PR: emenda da ADR 0437 §5 (nova linha) e atualização do UC-FPS-41 no `Show.casos.md` do Fisio.

### US-DFIB-015 · Aviso ao paciente de que houve apoio de software — **P1**

**Implementado em:** `Modules/DiagnosticoFibro/Config/config.php` · `Modules/DiagnosticoFibro/Services/DfibAssinatura.php` · `app/Contracts/Prontuario/RecebeAvaliacaoAssinada.php` · verificado@2d72c33 (2026-11-29) — texto na chave `aviso_paciente` da config; hoje nenhum documento chega ao paciente: o módulo só entrega ao prontuário pelo contrato; o aviso vai nesse documento em campo próprio (`aviso_paciente`), fora do anexo técnico, e o contrato manda quem materializar algo ao paciente usar só esse texto; sem algarismo, sem palavra de escore, limiar ou conclusão; nenhum envio ao paciente (e-mail, WhatsApp, PDF) foi criado

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAvisoPacienteTest.php`

> owner: — · priority: p1 · status: done · type: story · blocked_by: US-DFIB-012 · ADR 0458 D12

**Objetivo:** o paciente é informado de que a avaliação teve apoio de software, sem receber o resultado do cálculo.

**DoD:** (`DfibAvisoPacienteTest`)
- todo documento entregue ao paciente sobre avaliação que usou o módulo traz o aviso de `config('diagnosticofibro.aviso_paciente')`;
- o aviso não contém escore, limiar nem conclusão do critério.

### US-DFIB-016 · Ficha técnica para o comitê de IA da clínica (CFM 2.454) — **P1**

**Implementado em:** `Modules/DiagnosticoFibro/Services/DfibFichaTecnica.php` · `Modules/DiagnosticoFibro/Http/Controllers/FichaTecnicaController.php` · `Modules/DiagnosticoFibro/Routes/web.php` · `Modules/DiagnosticoFibro/Http/Controllers/DataController.php` · `Modules/DiagnosticoFibro/Config/config.php` · `Modules/DiagnosticoFibro/Resources/js/Regulado/limites-criterio.json` · `memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-0005.md` · verificado@2efd837 (2026-11-29) — rota `dfib.ficha_tecnica` atrás do DfibLiberado (desligado 404, sem `dfib.access` 403) e só para o administrador da empresa da sessão (403); PDF pelo dompdf já instalado, montado de HTML sem Blade; a frase do D2 e os dados de entrada vêm da config, a versão da constante do adaptador e os limites do JSON do componente regulado, a mesma fonte que a tela importa (CR-DFIB-0005, T1); o link fica num item de menu só para o administrador com o módulo ligado

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibFichaTecnicaTest.php`

> owner: — · priority: p1 · status: done · type: story · blocked_by: US-DFIB-009 · ADR 0458 D12

**Objetivo:** a clínica baixa uma ficha técnica com finalidade, versão do núcleo, limites e dados usados, para o comitê de IA e a avaliação de risco que a Resolução CFM 2.454/2026 pede à instituição.

**DoD:** (`DfibFichaTecnicaTest`)
- o PDF traz a frase do D2, a versão do núcleo em uso na empresa, o modo, os limites do D9 e a lista de dados de entrada;
- a versão na ficha é a mesma da constante do núcleo; só administrador da empresa baixa.

### US-DFIB-017 · Pré-preenchimento do laudo biopsicossocial sem pontuar IFBr-M — **P2**

**Implementado em:** `app/Contracts/Prontuario/ForneceAvaliacaoAssinada.php` · `Modules/DiagnosticoFibro/Services/DfibAvaliacaoParaLaudo.php` · `Modules/DiagnosticoFibro/Providers/DiagnosticoFibroServiceProvider.php` · `Modules/Fisio/Http/Controllers/LaudoBiopsicossocialController.php` · `Modules/Fisio/Routes/web.php` · `Modules/Fisio/Resources/js/Pages/Fisio/_components/LaudoBiopsicossocial.tsx` · `memory/requisitos/Fisio/_telas/laudo-biopsicossocial.casos.md` · verificado@2d72c33 (2026-11-29) — o módulo expõe a avaliação assinada mais recente do contato pelo contrato do núcleo `ForneceAvaliacaoAssinada` (nenhum dos dois módulos importa o outro); o laudo do Fisio a mostra só no rascunho, com a origem (versão do núcleo, data da assinatura, médico e CRM), e o profissional confirma; a data vai ao campo do diagnóstico quando a avaliação atende e o médico concordou, e critério e escores ficam em `apoio_diagnostico`, fora do PDF (que é o mesmo do portal); matriz IFBr-M e conclusão não são tocadas; módulo desligado na empresa = sem sugestão

**Testado em:** `Modules/DiagnosticoFibro/Tests/Feature/DfibLaudoBiopsicossocialTest.php`

> owner: — · priority: p2 · status: done · type: story · blocked_by: US-DFIB-012 · ADR 0458 D13

**Objetivo:** o módulo pode pré-preencher no laudo (Lei 15.176/2025) o critério, a data e os escores de uma avaliação assinada, sem pontuar a matriz IFBr-M nem marcar a conclusão.

**DoD:** (`DfibLaudoBiopsicossocialTest`)
- só avaliação assinada pré-preenche;
- os campos da matriz IFBr-M e da conclusão ficam vazios e editáveis só pela equipe multiprofissional.

## 3. Fora desta especificação

Venda ou anúncio antes da notificação; IA de sugestão diagnóstica (D10, produto separado); outras doenças e crianças; preço do módulo. Dependem de terceiros: consulta de enquadramento, parecer do CEP, AFE e notificação.

## Histórico

- 2026-11-28 — criação a partir da ADR 0458 (17 US, todas a fazer).
- 2026-11-28 — US-DFIB-003 e 004: módulo vazio com pacote próprio e os três modos por empresa com recusa automática.
- 2026-11-28 — US-DFIB-010 e 013: confirmação item a item no componente regulado (CR-DFIB-0002) e registro auditável só-inclusão.
- 2026-11-29 — US-DFIB-016: ficha técnica em PDF para o comitê de IA, só para o administrador; limites do critério numa fonte única no componente regulado (CR-DFIB-0005).
- 2026-11-29 — US-DFIB-012: assinatura do médico só-inclusão; a saída vai só ao prontuário, pelo contrato `RecebeAvaliacaoAssinada`.
- 2026-11-29 — US-DFIB-015: aviso ao paciente de que houve apoio de software, no documento assinado em campo próprio (`aviso_paciente`), sem o resultado.
- 2026-11-29 — US-DFIB-017: avaliação assinada sugerida ao rascunho do laudo biopsicossocial do Fisio pelo contrato `ForneceAvaliacaoAssinada`, sem tocar matriz IFBr-M nem conclusão.

## Referências

- [ADR 0458](../../decisions/0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado.md) — decisão do módulo.
- [ADR 0450](../../decisions/0450-fisio-notificar-componente-clinico-classe-ii-anvisa.md) — componente clínico do Fisio.
- [ADR 0437](../../decisions/0437-modulo-fisio-vertical-fisioterapia.md) — módulo Fisio.
- Wolfe F. et al. 2016. *Semin Arthritis Rheum* 46:319–329.
