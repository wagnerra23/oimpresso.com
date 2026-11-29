# Sistema de qualidade — Apoio ao diagnóstico de fibromialgia

> Documento do sistema de qualidade · versão 0.1 · status: rascunho · dono: [W] · fonte: ADR 0458
> (D11 e D14.1). Ainda não aprovado. Nada aqui vale como documento controlado até a consultoria
> revisar e [W] aprovar.

## Para que serve esta pasta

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
[envelope de mudanças](06-envelope-de-mudancas.md).

## Índice

| Arquivo | Conteúdo | Estado |
| --- | --- | --- |
| [01-finalidade-de-uso.md](01-finalidade-de-uso.md) | uso pretendido (D2), usuários, população, limites | rascunho |
| [02-plano-de-desenvolvimento.md](02-plano-de-desenvolvimento.md) | plano IEC 62304, classe, configuração | rascunho |
| [03-plano-de-gestao-de-risco.md](03-plano-de-gestao-de-risco.md) | plano ISO 14971 | rascunho |
| [04-analise-de-risco.md](04-analise-de-risco.md) | tabela inicial de perigos | rascunho |
| [05-lista-soup.md](05-lista-soup.md) | software de terceiros do núcleo e da exibição | rascunho |
| [06-envelope-de-mudancas.md](06-envelope-de-mudancas.md) | T0–T4 e como classificar um PR | rascunho |
| [mudancas/CR-DFIB-TEMPLATE.md](mudancas/CR-DFIB-TEMPLATE.md) | modelo do registro de mudança | rascunho |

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
