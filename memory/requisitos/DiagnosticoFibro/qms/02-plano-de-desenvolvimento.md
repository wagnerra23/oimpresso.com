# 02 — Plano de desenvolvimento de software (IEC 62304)

> Documento do sistema de qualidade · versão 0.1 · status: rascunho · dono: [W] · fonte: ADR 0458 (D3,
> D5, D7, D11) e sessão `2026-11-28-diagnostico-arquitetura-qms.md` (§4, §5, §8).

## 1. Escopo

Vale para o núcleo regulado: `Modules/DiagnosticoFibro/Core/` e
`Modules/DiagnosticoFibro/Resources/js/Regulado/`. O resto do módulo segue o processo normal do repo.

## 2. Classe de segurança de software

**B provisória; A defensável.** [A DEFINIR COM A CONSULTORIA]

- Perigo principal: resultado errado do critério. Falso positivo leva a rótulo indevido e a deixar de
  investigar outra doença; falso negativo atrasa o diagnóstico. Nenhum dos dois, sozinho, leva a morte ou
  lesão grave.
- Argumento para A: o médico revisa toda saída, com a conta à vista (controle externo).
- Por que trabalhar com B: o controle externo depende de o médico de fato revisar (viés de automação).
  Em B o plano exige arquitetura com interfaces, requisitos de software, verificação de unidade com
  critério de aceite, integração e sistema registrados, SOUP com requisitos, gestão de problemas e
  release com anomalias residuais listadas.

## 3. Ciclo de vida ligado ao processo do repo

| Atividade IEC 62304 | Onde acontece no repo | Evidência |
| --- | --- | --- |
| Planejamento | este documento | versão aprovada |
| Requisitos de produto | `memory/requisitos/DiagnosticoFibro/SPEC.md`, US `US-DFIB-*` | SPEC versionado |
| Requisitos de software | casos `UC-*` em `.casos.md`, ligados a `RQ-SW-DFIB-NNN` | gate `casos-gate` exige teste citando o UC |
| Arquitetura | `qms/arquitetura.md` (a criar) + teste de arquitetura que impede chamar o Core fora do adaptador | teste verde |
| Implementação e verificação de unidade | código do Core + testes Pest | JUnit do CI |
| Integração e sistema | testes de fluxo do módulo | JUnit do CI |
| Decisão de arquitetura | ADR em `memory/decisions/` | ADR aceita |
| Release | tag + versão do núcleo + lista de anomalias residuais | dossiê por versão (a criar) |
| Gestão de problemas | tasks MCP com tag `dfib-problema` | exportação por release |

Fluxo de uma mudança: **SPEC → casos.md → testes Pest no CI → ADR (se decisão de arquitetura) →
registro de mudança CR-DFIB (se tocar o núcleo)**.

Critérios de aceite da verificação de unidade e plano de verificação: [A DEFINIR COM A CONSULTORIA].

## 4. Gestão de configuração

- **Controle de versão:** git; branch protegido; todo merge por PR.
- **Itens de configuração:** código do núcleo, componente regulado, suíte de casos de referência,
  lista de SOUP (lockfiles), `Config/regulado.php` (versões liberadas), estes documentos.
- **Versão semântica do núcleo** (constante única `Core/VersaoNucleo.php::VERSAO`, lida também por `config('diagnosticofibro.versao_algoritmo')`):
  - **MAJOR** = mudança reportável (T3) — nova versão, verificação, validação e petição antes de liberar;
  - **MINOR** e **PATCH** = não reportáveis (T1, T2).
- Cada uso registra versão do núcleo e commit do git (D8), para reproduzir o resultado.
- Componente regulado congela tokens e componentes do design system em versão fixa (D3).
- Gate `dfib-dispositivo-gate` classifica todo PR (nasce advisory; required por decisão de [W]).

## 5. Código legado vindo do Fisio

O cálculo atual está em `Modules/Fisio/Services/Questionarios/PontuacaoQuestionario.php`, método
`acr2016()` (WPI, SSS, regiões, duração, critério), com o mapa de áreas em
`CatalogoQuestionarios::ACR2016_AREAS`. Foi escrito fora deste plano, logo é **software legado**
(D11.3; ADR 0450 §5). Tratamento:

1. Migrar para `Core/` sem mudar o comportamento; o Fisio fica só com o registro das respostas (D7).
2. Montar a suíte de casos de referência a partir do artigo do ACR 2016 e de casos de fronteira
   (WPI 3/4/6/7, SSS 4/5/8/9, áreas fora da dor generalizada, duração 0/1, entradas inválidas).
3. Documentar retroativamente: requisitos, arquitetura, análise de risco, com justificativa de uso.
4. Lacunas encontradas viram problemas registrados; correções seguem o envelope.

**Estado em 2026-11-28 (US-DFIB-007, [CR-DFIB-0001](mudancas/CR-DFIB-0001.md)):** o passo 1 foi feito
só do lado do núcleo: a regra foi copiada sem reinterpretação para `Core/CalculoAcr2016.php` e
`Core/AreasAcr2016.php`, e o `DfibCasosReferenciaTest` compara núcleo e Fisio caso a caso. Esse código
continua **software legado**: veio de fora deste plano e a migração não o torna desenvolvido sob ele.
A remoção do cálculo do Fisio é a US-DFIB-014. O passo 2 está feito (casos em
`Tests/Unit/casos-referencia-acr2016.php`, hash em `Core/CASOS-REFERENCIA.sha256`). O passo 3 (análise
de risco do código legado) fica **pendente**, com justificativa: o critério de probabilidade e
severidade do [plano de risco](03-plano-de-gestao-de-risco.md) ainda é [A DEFINIR COM A CONSULTORIA], e
avaliar antes dele seria inventar números; até lá o controle é o PERIGO-01 da análise (suíte de
referência com saída idêntica) e o núcleo não roda em modo produção (versões liberadas vazias).

**Estado em 2026-11-29 (US-DFIB-014, [ADR 0460](../../../decisions/0460-fisio-sem-veredito-acr2016-emenda-0437.md)):** o passo 1
fechou do lado do Fisio: `PontuacaoQuestionario::acr2016()` só valida e grava as 26 respostas, sem soma,
sem limiar e sem conclusão; o teste que comparava núcleo e Fisio caso a caso saiu junto (os casos FPS-41
seguem nos casos de referência). A fronteira do núcleo passou a ser testada (US-DFIB-008,
`DfibFronteiraNucleoTest`): só o adaptador `Services/DfibConfirmacao.php` chama `Core/`. O passo 3 segue
pendente pela mesma razão acima.

Nível de documentação retroativa aceito: [A DEFINIR COM A CONSULTORIA].

## 6. Manutenção

Mudanças após a liberação seguem o [envelope de mudanças](06-envelope-de-mudancas.md) e o
[plano de gestão de risco](03-plano-de-gestao-de-risco.md).

## 7. Responsáveis

Dono do processo: [W]. Responsável técnico: [A DEFINIR] (exigido antes do modo produção, D11.5).
