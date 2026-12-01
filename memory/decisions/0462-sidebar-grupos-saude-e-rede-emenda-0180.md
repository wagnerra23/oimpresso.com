---
slug: 0462-sidebar-grupos-saude-e-rede-emenda-0180
number: 462
title: "Sidebar ganha os grupos SAÚDE e REDE logo após COMERCIAL, declarados pelo DataController de cada módulo (emenda à ADR 0180)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-01"
module: null
quarter: 2026-Q4
tags: [sidebar, cockpit, grupos, saude, rede, fisio, associacoes, captacao, linha-de-cuidado]
supersedes: []
supersedes_partially: []
superseded_by: []
amends:
  - 0180-sidebar-v3-5-grupos-ghosts-header
related:
  - 0180-sidebar-v3-5-grupos-ghosts-header
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0437-modulo-fisio-vertical-fisioterapia
pii: false
review_triggers:
  - "um terceiro grupo de vertical for pedido (rever se a regra vira 'grupo por vertical' geral)"
  - "a Equipe clínica ganhar tela própria de coordenação (definir o módulo dono da entrada)"
---

# ADR 0462 — Grupos SAÚDE e REDE no sidebar (emenda à ADR 0180)

> **Status `aceito`.** Decidida por [W] em 2026-12-01 (lote S1, prévia aprovada).

## Contexto

A ADR 0180 fixou os grupos do sidebar e a regra de [W] de 2026-05-19: **o DataController declara
`group`, o frontend não hardcoda menu**. Com a linha de cuidado multiprofissional (ADR 0461) e os
módulos de rede (Associações, Captação), os itens de saúde e de rede estavam espalhados: Fisio em
COMERCIAL ([W] 2026-10-19) e Associações/Captação no fallback MAIS.

## Decisão

1. Dois grupos novos, **logo após COMERCIAL**, na ordem `saude` → `rede`:
   - **SAÚDE**: Linha de cuidado (entrada de todos; subitens Painel da equipe, Pacientes, Planos e
     metas, Laudos conjuntos, quando o módulo LinhaCuidado estiver no main), Fisio (sai de
     COMERCIAL) e, para a coordenação, **Equipe clínica**, que agrupa os módulos de profissão
     (Medicina, Psicologia, Nutricao, EducacaoFisica, TerapiaOcupacional, ServicoSocial) conforme
     forem existindo. Cada profissional vê só o módulo do seu conselho/permissão.
   - **REDE**: Associações, Captação (Projetos e fontes, Emendas, Prestação de contas, os que
     existirem), Direitos e Jurídico quando existirem. Jurídico só para quem tem a permissão de
     advogado.
2. **Quem decide o grupo é o DataController** de cada módulo (`'group' => 'saude' | 'rede'` nos
   atributos do item ou do dropdown). `App\Sidebar\SidebarGroup` ganha `Saude` e `Rede`;
   `SIDEBAR_GROUPS` no `Sidebar.tsx` só declara o cabeçalho, a ordem e o fallback por rótulo para
   módulo que ainda não declara `group`.
3. **Visibilidade = pacote + permissão**, decididos no `modifyAdminMenu` com a mesma regra da rota
   (`FisioAcesso`, `AssociacoesAcesso`, `CaptacaoAcesso`...). Sem item visível, o grupo não aparece
   (`hasVisibleItem`). O React não cria entrada.
4. LinhaCuidado (PR #11706) entra quando estiver no main, declarando `'group' => 'saude'`; até lá o
   rótulo "Linha de cuidado" já cai em SAÚDE pelo fallback.

## Consequências

- Fisio muda de COMERCIAL para SAÚDE para todas as empresas com o pacote.
- Cores dos cabeçalhos nos vãos livres do círculo (`SIDEBAR_GROUP_HUE`): saude 340, rede 115.
- Testes: `tests/Feature/Sidebar/GruposSaudeRedeSidebarTest.php` (Pest, pacote e permissão reais do
  módulo) e `tests/js/sidebar-saude-rede.test.tsx` (render). Casos UC-SB-18..20 em
  `resources/js/Components/cockpit/Sidebar.casos.md`.