# Relatório de impacto à proteção de dados (RIPD) — VivaFibro

Versão 2026-12-02 · rascunho para revisão jurídica ([E])

## 1. Tratamento descrito

Organização do trabalho de associações de pessoas com fibromialgia: cadastro de associados, documentos, agenda, registros da equipe de cuidado (medicina, psicologia, nutrição, fisioterapia, educação física, terapia ocupacional e serviço social) e prestação de contas.

## 2. Natureza dos dados

Dados pessoais comuns e **dados pessoais sensíveis de saúde**. Não há tratamento de dados de crianças pela plataforma como finalidade.

## 3. Bases legais

- Dados comuns de associados: consentimento por finalidade, coletado pela associação.
- Dados de saúde: tutela da saúde por profissional habilitado (art. 11, II, f) e consentimento específico quando a associação quer ver indicadores de saúde.
- Dados de cobrança da associação: execução de contrato.

## 4. Riscos e medidas

| Risco | Medida |
| --- | --- |
| Uma associação ver dados de outra | Empresa separada por associação; isolamento testado a cada mudança de código |
| Vazamento do banco de dados | Textos clínicos cifrados em repouso; chave fora do banco |
| Acesso indevido da equipe da plataforma | Todo acesso a dados de outra empresa gera registro consultável |
| Perda de dados | Cópia de segurança diária com teste de restauração documentado |
| Dado refém por falta de pagamento | Leitura e exportação nunca são bloqueadas |
| Profissional sem habilitação registrando | Escrita clínica só para profissional com conselho conferido |

## 5. Risco residual

Textos clínicos gravados antes da cifra e protegidos por trava de imutabilidade do prontuário podem permanecer em texto puro no banco até decisão sobre a migração deles. O acesso ao banco é restrito à operação.

## 6. Revisão

Este relatório é revisado a cada mudança relevante no tratamento e, no mínimo, uma vez por ano.
