---
title: "RUNBOOK — Associacoes/Painel (painel da associação e da plataforma, US-ASSOC-004 · US-ASSOC-020)"
module: Associacoes
tela: Associacoes/Painel
owner: W
status: ativo
last_validated: "2026-12-02"
preconditions:
  - "Pacote associacoes_module na empresa + permissão associacoes.access no papel"
  - "Migrations do Modules/Associacoes aplicadas (onda 2)"
steps:
  - "Abrir /associacoes pelo menu Associações → Painel (associação) ou /associacoes/plataforma (superadmin → Painel da plataforma)"
  - "Conferir os 4 KPIs e as duas listas (associadas por associação, pendências)"
  - "Conferir o alcance: a associação vê só a própria empresa; só o superadmin abre o painel da plataforma, sem nome de pessoa"
related_adrs:
  - 0451-associacoes-rede-uniafibro-area-de-membros
  - 0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# RUNBOOK — Associacoes/Painel

Tela nova (não é migração de Blade): nasce do PT-04 Dashboard por `criar-tela.mjs`. Não há
protótipo Cowork da rede; a forma vem do arquétipo PT-04 e do Design System
(`related_prototype: n/a` no charter).

## O que a tela mostra

| Bloco | Prop (todas `Inertia::defer`) | Fonte |
|---|---|---|
| Associações por situação, cidades, associadas ativas, planos, Premium, nº de pendências | `kpis` | `PainelController::kpis` |
| Por associação (nome, cidade, ativas, planos; na plataforma também plano, módulos ligados e pendências) | `associadasPorAssociacao` | `PainelController::porAssociacao` → `AgregadoDaPlataforma` |
| Pendências de documentação | `pendencias` | `Services/PendenciasDaRede::calcular` |

Só números e nomes de associação. Nenhum dado pessoal de associada nem dado clínico sai do controller
(ADR 0451 D5 · ADR 0469). `/associacoes` é o painel da associação; `/associacoes/plataforma` é o da
plataforma, só superadmin fora da empresa de uma associação (o superadmin em `/associacoes` é levado para lá).

## Regras de pendência (`PendenciasDaRede`)

Por associação que não está desligada; documento removido (`removido_em`) não conta:

- **Sem estatuto** — nenhum `estatuto` na lista.
- **Sem ata da diretoria** — nenhuma `ata_diretoria` na lista.
- **Certidão vencida** — tem `certidao` e nenhuma com validade vazia ou ≥ hoje.
- **Diretoria mudou** — `diretoria_mudou_em` preenchido e nenhuma ata da diretoria enviada
  nesse dia ou depois. No prazo até `config('associacoes.prazo_ata_diretoria_dias')` (30) dias;
  depois, **atrasada** (D7: avisa, não bloqueia).

A onda 3 escreve a mesma regra para a tela de associações; unificar num dono só depois do merge.

## Alcance (D4)

`AssociacoesAcesso` (ADR 0469, sem papel de rede): na empresa de uma associação, ela inteira; na
empresa da plataforma, o superadmin vê todas e os demais só as associações em `assoc_representantes`. Toda consulta do painel passa por
`restringir()` (contagens) ou `associacoesVisiveis()` (pendências), além do `business_id`.

## Testes

`Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php` e `AgregadoDaPlataformaContratoTest.php` (lane `verticais-pest`,
MySQL): números não vazam entre empresas (98 × 99) nem entre associações para o representante;
pendência da diretoria fica atrasada depois do prazo.

## Smoke manual

Na empresa de uma associação, usuário com `associacoes.access`: o painel mostra só aquela associação, e
`/associacoes/plataforma` dá 403 (mesmo para o Admin dela). Superadmin na empresa da plataforma: o
Painel da plataforma mostra todas, só números.
