---
slug: 0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464
number: 469
title: "Associações: sem papel de rede; a plataforma vê só o agregado; detalhe só entrando na empresa, com registro"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: null
quarter: 2026-Q4
tags: [associacoes, linha-de-cuidado, lgpd, multi-tenant, privacidade, plataforma, fibromialgia, vivafibro]
supersedes: []
supersedes_partially:
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
superseded_by: []
related:
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0451-associacoes-rede-uniafibro-area-de-membros
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
  - 0305-modo-suporte-cross-tenant-exceto-operador
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "uma federação de associações pedir de novo para ver as associadas dela — volta como ADR nova, com contrato de operador entre a federação e cada associação"
  - "o painel da plataforma precisar de número que exija ler tabela clínica de outra empresa"
  - "a ANPD ou o contrato de operador exigirem que o agregado seja publicado pela associação, e não lido pela plataforma"
---

# ADR 0469 · Sem papel de rede; a plataforma vê só o agregado

> **Status `aceito`.** Decisão de [W] em 2026-12-02, 16h53 (lote T2 da plataforma VivaFibro). O merge é o ato.
> Emenda a [ADR 0464](0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md) (D2, D3, D4 e D5) e
> cita a [0451](0451-associacoes-rede-uniafibro-area-de-membros.md) (rede Uniafibro), a
> [0461](0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) (linha de cuidado) e a
> [0463](0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos.md) (D1/D2). A ADR 0464 D1
> (cada associação é uma empresa) e D6 (superadmin entra para suporte) seguem valendo sem mudança.

## Contexto

A 0464 (lote T1, PR #11772) pôs cada associação na sua empresa e deu à federação (Uniafibro-SC) um papel de
"rede": uma empresa que enxerga as associações que aderiram, por código de adesão, com a permissão
`associacoes.rede` e o nome das associadas que aceitaram `visivel_rede`.

Na mesma tarde [W] decidiu que esse papel não existe. A federação não é usuária da plataforma com visão sobre
as associações: cada associação é a controladora LGPD dos seus associados, e quem opera o sistema para todas é
a **plataforma** (o oimpresso, o superadmin). A plataforma é **operadora** de cada associação. Ninguém além dela
precisa ver o conjunto, e ela só precisa de números.

Conferido em produção em 2026-12-02 (só leitura): nenhuma linha em `assoc_*` além do que a demonstração cria;
um plano de cuidado de teste ("Paciente Teste Demo"). Nada a migrar.

## Decisão

1. **D1 — Não existe papel de rede.** Sai a permissão `associacoes.rede` (do `user_permissions` e da regra
   `AssociacoesAcesso`), sai a adesão por código (`/associacoes/empresas/aderir` e `.../codigo`) e sai o
   aceite `visivel_rede`. Criar e vincular a empresa de uma associação é só do superadmin: pelo dossiê
   (`EmpresaDaAssociacao::criar`, caminho único da 0464) ou pelo número da empresa na tela
   `/associacoes/empresas`, ambos terminando em `VinculoDaAssociacao`.
2. **D2 — A plataforma vê só o agregado.** O "Painel da plataforma" (`/associacoes/plataforma`, só
   superadmin fora da empresa de uma associação) mostra, por associação: associados ativos, planos de cuidado
   ativos, uso dos módulos (quais pacotes da linha a assinatura dela liga), pendências de documentação e o
   plano (associação/premium). **Sem nome de pessoa e sem dado clínico.** O único leitor entre empresas é o
   `AgregadoDaPlataforma` (o `AgregadoDaRede` renomeado): lê só `assoc_associacoes`, `assoc_associadas` e a
   CONTAGEM de `lc_planos`; `contacts` e `assoc_consentimentos` saíram da lista. O uso dos módulos vem da
   assinatura (`ModuleUtil`), sem ler tabela de nenhum módulo. Um teste lê o código do serviço para provar.
3. **D3 — Detalhe só entrando na empresa, com registro.** Para suporte, o superadmin entra na empresa da
   associação pelo mecanismo que já existe (Modo Suporte, [ADR 0305](0305-modo-suporte-cross-tenant-exceto-operador.md),
   que grava a entrada em `support_access_logs`). Lá dentro, toda abertura de dado clínico já vai para o
   registro de acesso do módulo (`RegistroDeAcesso` do LinhaCuidado e da Psicologia, `RegistroDeAcessoMedico`
   da Medicina) com o `user_id`; esta ADR acrescenta a marca `suporte_plataforma: true` nessas linhas quando
   quem abriu é superadmin cadastrado em outra empresa (`App\Support\Plataforma\AcessoDaPlataforma`), para o
   registro dizer sozinho que o acesso não foi da equipe da associação. Nota privada de psicologia e de
   psiquiatria continua ilegível até para o superadmin (nada aqui muda isso).
4. **D4 — Cada associação vê só os seus dados.** Já é assim pelo Tier 0 (escopo de empresa, ADR 0093). Dentro
   da empresa da associação, quem tem `associacoes.access` vê a empresa inteira, que é só a própria
   associação. O Admin de uma associação não vê outra associação nem o painel da plataforma: o
   `Gate::before` do papel `Admin#{empresa}` libera tudo **menos** `superadmin`.
5. **D5 — A empresa da plataforma guarda as fichas.** A empresa onde o superadmin cadastra as associações
   (antes "a federação") continua guardando a ficha de cada associação, os documentos, a diretoria e o dossiê
   privado (biblioteca de leis e mapeamento do #11766, só superadmin). Ali, quem não é superadmin só vê a
   associação de que é representante (`assoc_representantes`), e não vê associada de outra associação.
6. **D6 — Consentimento `visivel_rede` deixa de ser pedido, sem apagar nada.** Sai da config de finalidades,
   do cadastro de associadas, da lista de autorizações e do portal da associada. Os aceites já gravados ficam
   na tabela (`assoc_consentimentos` é append-only, são prova); só param de ser pedidos e de ter efeito.
7. **D7 — Sidebar.** O grupo de key `rede` (ADR 0462) passa a ter o rótulo **ASSOCIAÇÃO**: Associações,
   Captação, Direitos e Jurídico são o trabalho da própria associação, não de uma rede. A key fica `rede` para
   não mexer nos DataControllers nem nos testes que a declaram. O item "Painel da plataforma" (e Empresas das
   associações, Biblioteca de leis, Mapeamento) só aparece para o superadmin fora da empresa de uma associação.

## Por que não manter a rede com contrato de operador

Daria à federação acesso a dado pessoal de associadas de outras controladoras, e exigiria um contrato de
operador entre a federação e cada associação, mais o aceite `visivel_rede` de cada associada. O ganho (a
federação ver nomes) não paga o custo nem o risco; a plataforma já entrega à federação o que ela precisa
publicar (números), e a associação que quiser compartilhar algo compartilha por fora do sistema.

## Consequências

- `PainelDaRedeController` vira `PainelController` com dois alcances: `/associacoes` (painel da associação,
  só a própria empresa) e `/associacoes/plataforma` (só superadmin). `PendenciasDaRede` e `ProntidaoDaRede`
  mantêm o nome: leem só a empresa da sessão (a da associação ou a da plataforma), nunca outra.
- `EmpresasDaRedeController` mantém o nome e perde a adesão por código; a tela é só do superadmin.
- As colunas `adesao_codigo_hash` e `adesao_expira_em` ficam no banco (vazias); nenhuma migration apaga.
- `associacoes:demo-rede` cria "plataforma + 2 associações" (o nome do comando ficou o mesmo).
- O teste de isolamento do LinhaCuidado entre associações (PR #11773) continua valendo: nada aqui abre dado de
  uma empresa para outra.
- `CobrancaVivaFibro` conta associados pela faixa de preço pelo mesmo `AgregadoDaPlataforma`.

## Alternativa recusada

- **Manter `associacoes.rede` só para o superadmin.** Seria a mesma coisa que `superadmin` com outro nome, e
  deixaria a porta aberta para alguém dar a permissão a um papel de empresa. Recusada: o papel some.
