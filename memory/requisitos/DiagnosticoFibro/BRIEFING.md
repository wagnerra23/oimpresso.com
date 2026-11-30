---
id: requisitos-diagnosticofibro-briefing
module: DiagnosticoFibro
status: em-construcao
status_nota: "ADR 0458 aceita em 2026-11-28; módulo com três modos por empresa (US-DFIB-003/004), núcleo puro (006/007) e confirmação item a item com registro só-inclusão (010/013). Sem assinatura nem prontuário (012)."
updated_at: "2026-11-28"
---

# BRIEFING — Apoio ao diagnóstico de fibromialgia

## O que é

Módulo separado que, no login do médico, calcula os critérios do ACR 2016 para fibromialgia a partir de
questionários confirmados item a item pelo médico e mostra a conta inteira. A decisão diagnóstica é do
médico. É dispositivo médico (SaMD, classe II provável) com notificação própria na Anvisa; o resto da
plataforma da ADR 0457 não é.

## Estado

- **Decisão:** [ADR 0458](../../decisions/0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado.md), D1–D14.
- **Especificação:** [SPEC](SPEC.md), US-DFIB-001 a 017; 003, 004, 005, 006, 007, 010 e 013 feitas.
- **Código:** `Modules/DiagnosticoFibro` vazio (US-DFIB-003/004): pacote `diagnosticofibro_module`, permissão
  `dfib.access`, modo por empresa em `dfib_modo_trocas` (só inclusão) e recusa automática. O cálculo está
  hoje no Fisio, desligado em produção, e migra para o núcleo deste módulo (ADR 0458 D7).
- **Confirmação (US-DFIB-010/013):** tela `DiagnosticoFibro/Confirmacao`; o médico (CRM ativo declarado
  pela clínica na empresa, US-DFIB-005; pode encerrar sem usar o cálculo) confirma os 26 itens no componente regulado, vê a conta do núcleo,
  conclui os diferenciais e concorda ou discorda (com motivo). Cada uso vira uma linha em `dfib_registros`
  (só inclusão) com hash da entrada, saída, versão, commit e modo. Registro de mudança CR-DFIB-0002 (T2),
  usabilidade somativa pendente antes de produção.
- **Modos por empresa:** desligado (padrão), pesquisa (CEP, gratuito, "uso investigacional"),
  produção (após a notificação na Anvisa).

## O que depende de [W]

- Consultoria regulatória e consulta de enquadramento à Anvisa (pergunta 6 do pedido de integração).
- Parceiro do estudo de validação com reumatologista; parecer do CEP.
- Licenças dos questionários.

## Sistema de qualidade (pasta `qms/`)

Guarda a documentação do dispositivo médico (SaMD) do módulo `DiagnosticoFibro`: finalidade, plano de
desenvolvimento (IEC 62304), gestão de risco (ISO 14971), lista de SOUP e envelope de mudanças. É a
entrega D14.1 da ADR 0458 e o passo 2 da ordem do D11.

## Regra principal

**O núcleo regulado é só:**

- `Modules/DiagnosticoFibro/Core/` (PHP puro, sem banco e sem sessão, contrato de entrada e saída
  versionado);
- `Modules/DiagnosticoFibro/Resources/js/Regulado/` (componente único que mostra a conta inteira, com
  dependências visuais congeladas).

Tudo o mais (telas de navegação, integrações, relatórios, Fisio, Núcleo do paciente, ERP) fica fora do
dispositivo e muda livremente (ADR 0458 D3). Qualquer PR que toque o núcleo segue o
[envelope de mudanças](qms/06-envelope-de-mudancas.md).

## Índice

| Arquivo | Conteúdo | Estado |
| --- | --- | --- |
| [01-finalidade-de-uso.md](qms/01-finalidade-de-uso.md) | uso pretendido (D2), usuários, população, limites | rascunho |
| [02-plano-de-desenvolvimento.md](qms/02-plano-de-desenvolvimento.md) | plano IEC 62304, classe, configuração | rascunho |
| [03-plano-de-gestao-de-risco.md](qms/03-plano-de-gestao-de-risco.md) | plano ISO 14971 | rascunho |
| [04-analise-de-risco.md](qms/04-analise-de-risco.md) | tabela inicial de perigos | rascunho |
| [05-lista-soup.md](qms/05-lista-soup.md) | software de terceiros do núcleo e da exibição | rascunho |
| [06-envelope-de-mudancas.md](qms/06-envelope-de-mudancas.md) | T0–T4 e como classificar um PR | rascunho |

Nomes fixados pela US-DFIB-001: [finalidade.md](qms/finalidade.md) (a frase do D2, igual byte a byte a `config('diagnosticofibro.uso_pretendido')`), [plano-desenvolvimento-iec62304.md](qms/plano-desenvolvimento-iec62304.md), [plano-risco-iso14971.md](qms/plano-risco-iso14971.md) e [soup.md](qms/soup.md) (pontos de entrada para 02, 03/04 e 05) e o modelo [mudancas/CR-DFIB-NNNN.md](qms/mudancas/CR-DFIB-NNNN.md) (igual ao 06 §3). O `DfibQmsEsqueletoTest` reprova se algum faltar ou divergir.

## O que falta

Pela ordem do D11 e pelo que a ADR exige antes de cada modo:

- **Antes de tudo:** consultoria regulatória e consulta de enquadramento à Anvisa. [A DEFINIR COM A
  CONSULTORIA]
- **Antes do modo pesquisa** (D11.4): plano IEC 62304 e análise de risco aprovados, brochura do
  investigador, controle de versão do núcleo (`Core/VERSION`), suíte `DfibCasosReferenciaTest`.
- **Antes do modo produção** (D11.5): AFE, responsável técnico e sistema de qualidade da RDC 665
  completo (procedimentos de empresa: controle de documentos, CAPA, reclamações, tecnovigilância,
  auditoria interna, fornecedores — não moram nesta pasta).
- Documentos ainda não criados: arquitetura com interfaces, requisitos de software (`RQ-SW-DFIB-*`),
  plano de verificação, plano de validação clínica (D9, STARD 2015), arquivo de usabilidade
  (IEC 62366-1), instruções de uso (rotulagem), plano de vigilância pós-mercado (D8).
- O código do núcleo ainda não existe: o cálculo está em
  `Modules/Fisio/Services/Questionarios/PontuacaoQuestionario.php` (`acr2016()`) e migra pelo D7.

## Convenções

- Cada documento tem cabeçalho com versão, status, dono e fonte.
- Documento controlado precisa de versão e aprovação; quando sair de rascunho, ganha frontmatter
  `versao`, `aprovado_por`, `aprovado_em`.
- `[A DEFINIR COM A CONSULTORIA]` marca o que depende dela. Número de norma ou de artigo só entra se
  já estiver na ADR 0458 ou nas pesquisas de 2026-11-28.
- Sem valores em dinheiro nesta pasta.
