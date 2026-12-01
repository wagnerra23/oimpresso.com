---
slug: 0462-associacoes-cada-associacao-uma-empresa-documentos-e-processos
number: 462
title: "Associações: cada associação é uma empresa, controladora dos dados das associadas; motor único de documentos e motor de processos para a associação e a associada"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-01"
module: null
quarter: 2026-Q4
tags: [associacoes, documentos, processos, lgpd, multi-tenant, cipf, captacao, fibromialgia]
supersedes: []
supersedes_partially:
  - 0451-associacoes-rede-uniafibro-area-de-membros
superseded_by: []
related:
  - 0451-associacoes-rede-uniafibro-area-de-membros
  - 0452-captacao-projetos-de-captacao-de-recursos
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "uma rede pedir painel com dados nominais de associadas de várias associações"
  - "a FCEE assinar termo de integração com o Argus"
  - "o estatuto de alguma associação exigir CPF da associada"
---

# ADR 0462 · Associações: cada associação é uma empresa; documentos e processos

> **Status `aceito`.** Pedido de [W] em 2026-12-01: plano do sistema "para aceitar os documentos e
> gerenciar os processos da associação e dos associados". Aprovado por [W] no mesmo dia, textual:
> *"Perfeito"*. O merge é o ato.

## Contexto

Em 2026-12-01 a Uniafibro mudou o estatuto e [W] deixou a diretoria. O site `uniafibro.com.br` (domínio
de [W]) passou a ser a vitrine da plataforma, e não de uma entidade (PR #11709). A ADR 0451 D1 ("a
Uniafibro é uma empresa só, com as associações dentro") partia de uma rede única dona dos dados; ela não
existe mais, e a ADR 0457 já diz que o software é produto da oimpresso, usado por qualquer associação.

## Decisão

1. **D1 — Cada associação é uma empresa (business).** Ela é a controladora dos dados das próprias
   associadas; a oimpresso é operadora, com contrato de operador. Substitui a D1 da ADR 0451. A D4
   (diretoria e representantes) passa a valer dentro de cada empresa.
2. **D2 — Visão de rede só por adesão.** Uma rede (federação, consórcio, a própria plataforma) vê números
   agregados das associações que autorizarem, nunca dado nominal de associada. Nenhuma consulta entre
   empresas (ADR 0093): a associação publica o agregado; a rede lê o publicado. É o selo da ADR 0457 D11.
3. **D3 — Motor único de documentos**, para associação e associada:
   - catálogo de tipos (estatuto, ata, certidões, CNPJ, comprovante, laudo, exame, RG), cada um com quem
     envia, validade padrão, formatos e se é dado sensível;
   - situação: `enviado` → `em_conferencia` → `aceito` | `recusado` (recusa sempre com motivo visível a
     quem enviou);
   - validade com aviso 30 dias antes; versão nova substitui sem apagar; hash do arquivo e trilha de quem
     viu; arquivo guardado pelo `Modules/Arquivos`;
   - **dado sensível (laudo, CID, exame) não fica no módulo da associação**: fica no NucleoPaciente
     (ADR 0459). A associação vê só a situação ("laudo conferido") e abre o documento só com autorização
     do titular. Mantém a D5 da ADR 0451.
4. **D4 — Motor de processos.** Processo = modelo com etapas, checklist de documentos exigidos,
   responsável e prazo; cada pedido aberto é uma instância com linha do tempo. Processo novo é cadastro,
   não código. O sistema avisa e não bloqueia (como a D7 da ADR 0451).
5. **D5 — Processos da associação:** entrada na plataforma (CNPJ conferido, estatuto, ata, representante,
   contrato de operador); diretoria e mandato (ata em 30 dias, aviso de fim de mandato); documentos em dia
   (5 certidões e prontidão por esfera pelo tempo de CNPJ); cadastros oficiais (SIGEF, Transferegov,
   conselhos, utilidade pública); do recurso à prestação de contas (emenda → plano → parceria → execução →
   prestação, no `Modules/Captacao`); atividades com presença e relatório mensal; página pública no site
   com revisão antes de publicar.
6. **D6 — Processos da associada:** filiação com consentimento por finalidade (link + PIN, já existe);
   carteirinha e laudo (dossiê com checklist, agendamento na UBS, laudo conjunto em seções no
   ServicoSocial, saída no modelo da Deliberação 500/CIB/2026; lançamento no Argus feito pela pessoa da
   associação, sem integração até haver termo com a FCEE, ADR 0457 D5); pedidos de direitos (IPVA/ICMS,
   CNH, INSS, passe, cota) com checklist e modelo; atualização, renovação e desligamento. Mensalidade por
   Pix fica para depois (RecurringBilling).
7. **D7 — Associada sem senha:** sempre link + PIN.

## Ondas (até 300 linhas cada)

1. Esta ADR e as US-ASSOC-006 a 012 no SPEC.
2. Motor de documentos + entrada da associação + documentos em dia (meta: 5 associações com prontidão verde).
3. Motor de processos + filiação + carteirinha e laudo sem Argus (meta: 1 carteirinha do pedido à emissão).
4. Do recurso à prestação de contas, piloto com a emenda de Capivari (meta: 1 prestação aprovada).
5. Pedidos de direitos + atividades e presença (meta: relatório mensal sem digitação).
6. Integrações (Argus, RNDS, SIGEF) conforme cada termo.

## Migração

A empresa "Uniafibro" criada pela ADR 0451, se tiver associações cadastradas, vira a empresa da primeira
associação ou é desmembrada uma empresa por associação, com os documentos e consentimentos levados junto.
Nada se apaga.

## Alternativas consideradas

- **Manter uma empresa só, de rede.** Exige um dono da rede que não existe mais e põe dado de associada sob
  quem não é a associação dela. Recusada.
- **Um módulo de processos por tipo de pedido.** Repete checklist, prazo e anexo em cada tela. Recusada em
  favor de um motor só.

## Consequências

Qualquer associação entra sozinha, sem depender de federação; a visão de rede depende de adesão; a
migração dos dados de teste da empresa Uniafibro precisa de uma onda própria antes de uso real.