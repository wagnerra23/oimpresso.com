---
id: requisitos-captacao-spec
module: Captacao
status: ativo
version: "1.1"
last_updated: "2026-12-01"
lifecycle: em-construcao
related_adrs:
  - "0452-captacao-projetos-de-captacao-de-recursos"
  - "0093-multi-tenant-isolation-tier-0"
  - "0358-doutrina-de-teste-tenant-98-supersede-0101"
owner: [W]
---

# Especificação funcional — Captação

> Convenção do ID: `US-CAPT-NNN`. A ordem segue as ondas da [ADR 0452](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md).

## User stories

### US-CAPT-001 · Camada de dados dos projetos de captação — **P0**

> owner: claude · priority: p0 · status: done · type: story

**Implementado em:** `Modules/Captacao/Database/Migrations/2026_11_14_000001_create_captacao_tables.php` · `Modules/Captacao/Entities/` · `Modules/Captacao/Services/CaptacaoAcesso.php`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoEsquemaContratoTest.php`

**DoD:** as quatro tabelas têm business_id com FK; os models filtram por empresa (98 não vê 99); um projeto aceita proponente sem CNPJ (grupo em formação) e líder que é contato do núcleo, com FK que recusa líder inexistente; aporte e comprovante não se apagam pelo Model e saem da lista com `removido_em` + motivo; a regra de acesso (`CaptacaoAcesso`) libera só com o pacote `captacao_module` e `captacao.access`.

### US-CAPT-002 · Fontes e projetos — **P0**

> owner: claude · priority: p0 · status: done · type: story

**Implementado em:** `Modules/Captacao/Http/Controllers/FontesController.php` · `Modules/Captacao/Http/Controllers/ProjetosController.php` · `Modules/Captacao/Http/Controllers/DataController.php` (menu "Captação") · `Modules/Captacao/Routes/web.php` · `Modules/Captacao/Resources/js/Pages/Captacao/Fontes.tsx` · `Modules/Captacao/Resources/js/Pages/Captacao/Projetos.tsx`

**Testado em:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php` (UC-CAPTF-00..04 e UC-CAPTP-00..07, lane verticais-pest)

Cadastro e lista das fontes (edital, lei de incentivo, **emenda parlamentar**, convênio SUS, fundo, doação PJ e PF, parceria, voluntariado) e dos projetos (título, objetivo, proponente com nome e CNPJ, líder, valores, período de execução), com mudança de situação de `ideia` a `encerrado`.

**DoD:** `/captacao/fontes` e `/captacao/projetos` no dropdown "Captação", com a mesma regra de acesso da rota; listas só da empresa da sessão (98 não vê 99; editar o de outra empresa responde 404); gravar exige `captacao.editar`; fonte não se apaga, é desativada; projeto nasce em `ideia` com a data, aceita grupo sem CNPJ e recusa CNPJ com dígito errado; líder só contato da mesma empresa (D8); a situação anda pela lista do D5 e grava a data da mudança; valores voltam como número e a tela formata a moeda em runtime.

**Emenda parlamentar como tipo de fonte:** já existia em `Fonte::TIPOS` e `Projeto::TIPOS` desde a onda 1 (coluna `tipo` é texto, sem enum no banco — ADR 0452 D4), então **nenhuma migration** foi necessária. A onda 2 só dá a ela rótulo e filtro na tela. O acompanhamento da emenda até o pagamento é a US-CAPT-006.

### US-CAPT-003 · Aportes — **P0**

**Implementado em:** _pendente_ — onda 3 da ADR 0452.

Registro dos recursos que entram em cada projeto (dinheiro, bens, serviços, horas de voluntário), com o total captado contra o aprovado. O cálculo de total segue a regra mestre de valor (dupla prova).

### US-CAPT-004 · Comprovantes e prestação de contas — **P1**

**Implementado em:** _pendente_ — onda 4 da ADR 0452.

Despesas com arquivo e rubrica, relatório de prestação de contas por projeto e alerta de prazo vencendo ou vencido.

### US-CAPT-005 · Integração com o Financeiro — **P2**

**Implementado em:** _pendente_ — onda 5 da ADR 0452, opcional e atrás de flag.

### US-CAPT-006 · Emendas parlamentares até o pagamento — **P1**

> owner: — · priority: p1 · status: planejada · type: story

**Implementado em:** _pendente_ — planejada em 2026-12-01; precisa de decisão [W] (aditivo à ADR 0452) antes de código.

As associações de fibromialgia (primeira: Uniafibro-SC / AGFESC) recebem recurso por emenda parlamentar estadual. A emenda tem ciclo próprio, que a fonte genérica não guarda:

- **Deputado** autor da emenda (nome e partido em texto; gabinete como contato do núcleo, opcional).
- **Indicação:** número e ano da emenda, data da indicação e objeto.
- **Beneficiária:** município ou entidade, com nome e CNPJ em texto (mesma regra do proponente, D3).
- **Valor** indicado e valor pago, em decimal; a tela formata em runtime.
- **Situação até o pagamento:** indicada → cadastrada no SIGEF/SC Transferências → em análise → com pendência → aprovada → empenhada → paga (ou cancelada), com a data de cada mudança.
- **Cadastro no SIGEF/SC Transferências:** número do cadastro e data; **pendências** apontadas pelo órgão, cada uma com descrição, prazo e data em que foi resolvida.
- Ligação opcional com o projeto de captação que a emenda financia e com a fonte `emenda_parlamentar`.

**Fora:** integração automática com o SIGEF/SC Transferências (o envio continua no sistema do Estado — ADR 0452, fora da decisão).

## Histórico

- 2026-11-14 · v1.0 — criado com a onda 1 da ADR 0452; US-CAPT-001 entregue (camada de dados), 002 a 005 planejadas.
- 2026-12-01 · v1.1 — US-CAPT-002 entregue (telas de fontes e projetos, onda 2); emenda parlamentar registrada como tipo de fonte (já existia na lista, sem migration); US-CAPT-006 (emendas até o pagamento) planejada.

## Referências

- [ADR 0452 — projetos de captação de recursos](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md)
- [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
- [ADR 0358 — doutrina de teste tenant 98](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)
- [SCOPE](SCOPE.md) · [BRIEFING](BRIEFING.md)
