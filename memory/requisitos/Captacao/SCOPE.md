---
module: Captacao
purpose: "Projetos de captação de recursos de ONGs e associações (primeira: Uniafibro-SC e associações-membro): fontes (edital, lei de incentivo, fundo, doação, parceria, voluntariado), projetos com proponente, aportes recebidos e comprovantes de despesa para prestação de contas. Decidido pela ADR 0452 em 2026-11-14."
migracao_ui: "n/a — módulo novo, nasce Inertia (sem Blade)"
contains:
  - "DataController"
  - "InstallController"
  - "CaptacaoAcesso + CaptacaoLiberado — regra única de acesso: pacote captacao_module e permissão captacao.access — ADR 0452 D1"
  - "Fontes de recurso (captacao_fontes) e projetos com proponente em texto (captacao_projetos) — US-CAPT-001"
  - "Aportes de dinheiro, bens, serviços ou horas de voluntário (captacao_aportes) e comprovantes de despesa (captacao_comprovantes), que não se apagam — US-CAPT-001"
  - "FontesController — lista PT-01 e cadastro das fontes de recurso, inclusive emenda parlamentar; desativa, não apaga (onda 2) — US-CAPT-002"
  - "ProjetosController — lista PT-01 e cadastro dos projetos com proponente em texto, líder do núcleo da mesma empresa e mudança de situação do D5 (onda 2) — US-CAPT-002"
  - "AportesController — lista PT-01 dos aportes, lançamento com doador do núcleo da mesma empresa, retirada com motivo e total captado contra o aprovado (onda 3) — US-CAPT-003"
  - "EmendasController + Emenda/EmendaPendencia — emendas parlamentares até o pagamento: deputado, indicação, beneficiária em texto, valores, situação, cadastro e pendências no SIGEF/SC Transferências (captacao_emendas, captacao_emenda_pendencias) — US-CAPT-006"
not_contains:
  - "Título a receber e despesa no caixa → Modules/Financeiro (integração opcional na onda 5 da ADR 0452)"
  - "Cadastro da rede de associações e das associadas → Modules/Associacoes (sem FK: o proponente é texto)"
  - "Arquivo do comprovante → Modules/Arquivos (chamado, não duplicado)"
  - "Recibo de doação dedutível, emissão fiscal e cadastro de voluntário → fora (ADR 0452 §Fora desta decisão)"
  - "Envio ao SIGEF/SC Transferências → sistema do Estado (o módulo só acompanha o cadastro e as pendências)"
depends_on:
  - Arquivos
db_tables_owned:
  - captacao_fontes
  - captacao_projetos
  - captacao_aportes
  - captacao_comprovantes
  - captacao_emendas
  - captacao_emenda_pendencias
db_tables_consumed:
  # Líder do projeto e doador do aporte (D3/D8): leitura pelo Model do dono, `App\Contact` (núcleo),
  # sempre filtrada pela empresa da sessão; a validação `exists` confere o business_id. Nenhum outro
  # módulo é tocado.
  - contacts
owner: wagner
status: em construção
url_prefixes:
  - /captacao/install (instalação 1-clique)
  - /captacao/fontes (fontes de recurso — onda 2, US-CAPT-002)
  - /captacao/projetos (projetos de captação e mudança de situação — onda 2, US-CAPT-002)
  - /captacao/aportes (aportes e total captado contra o aprovado — onda 3, US-CAPT-003)
  - /captacao/emendas (emendas parlamentares até o pagamento, com pendências no SIGEF — US-CAPT-006)
---

# Modules/Captacao

## Por que existe

[W] pediu em 2026-11-14 a gestão dos projetos de captação da Uniafibro-SC e das associações-membro.
A [ADR 0452](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md) fixou as decisões D1–D8.

## Fronteira

O módulo é dono do ciclo do projeto: fonte → projeto → aporte → comprovante. Dinheiro no caixa é do
`Modules/Financeiro`; arquivo é do `Modules/Arquivos`; cadastro da rede é do `Modules/Associacoes`.

**Acesso a dado de fora:** só o contato do núcleo (líder do projeto e doador do aporte), lido pelo
Model do dono `App\Contact` e filtrado pela empresa da sessão. O módulo não lê tabela de outro módulo.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0452](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md) · [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
