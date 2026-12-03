# Relatório de impacto à proteção de dados (RIPD) — VivaFibro

Versão 2026-12-03 · rascunho para revisão jurídica ([E])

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
| Vazamento do banco de dados | Os textos dos registros da equipe listados no item 'Textos cifrados' do relatório de impacto ficam cifrados no banco. Chave fora do banco |
| Acesso indevido da equipe da plataforma | Todo acesso da equipe da plataforma aos dados de uma associação (entrar como, modo suporte, troca de senha) fica registrado; a equipe da plataforma vê, para dar suporte, o nome e o e-mail de quem usa o sistema; dados de associados e pacientes só pelo acesso registrado |
| Perda de dados | Cópia de segurança agendada todo dia, com alarme de falha; procedimento de restauração documentado; teste periódico em implantação |
| Dado refém por falta de pagamento | Nenhuma leitura ou exportação que a plataforma oferece é bloqueada |
| Dado de saúde em ferramenta de análise de terceiros | Empresa de associação, de clínica, com o módulo de fisioterapia ou com assinatura VivaFibro não carrega o Microsoft Clarity nem manda conversa ou áudio do WhatsApp a provedor de inteligência artificial |
| Profissional sem habilitação registrando | O registro de atendimento e a assinatura de documento clínico só para profissional com registro no conselho conferido. Na Fisioterapia, o programa de exercícios, o laudo biopsicossocial e os documentos emitidos exigem a permissão de edição e o CREFITO informado pelo profissional, ainda sem conferência. |

## 5. Risco residual

Ainda ficam em claro no banco (protegidos pela separação entre associações e pelo acesso restrito). Todo acesso da equipe da plataforma aos dados de uma associação (entrar como, modo suporte, troca de senha) fica registrado; a equipe da plataforma vê, para dar suporte, o nome e o e-mail de quem usa o sistema; dados de associados e pacientes só pelo acesso registrado. A lista vem do mesmo catálogo que o sistema confere contra o banco:

{{campos_em_claro}}

Textos clínicos gravados antes da cifra e protegidos por trava de imutabilidade do prontuário podem permanecer em texto puro no banco até decisão sobre a migração deles. O acesso ao banco é restrito à operação.

## 6. Revisão

Este relatório é revisado a cada mudança relevante no tratamento e, no mínimo, uma vez por ano.

## 7. Textos cifrados

Estes textos dos registros da equipe ficam cifrados no banco (a lista vem do mesmo catálogo que o sistema usa para cifrar):

{{campos_cifrados}}

Também ficam cifrados, por regra própria de cada módulo:

{{campos_cifrados_modulo}}
