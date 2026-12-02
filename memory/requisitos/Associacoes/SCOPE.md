---
module: Associacoes
purpose: "Rede de associações (primeira: Uniafibro-SC, associações de pessoas com fibromialgia de SC): cadastro das associações-membro e da documentação delas, das associadas com consentimento LGPD por finalidade, e visão consolidada da rede. Desde a ADR 0464 (2026-12-02) cada associação é uma empresa própria e a federação é outra empresa, que vê só o agregado (números e nome de quem aceitou visivel_rede)."
migracao_ui: "n/a — módulo novo, nasce Inertia (sem Blade)"
contains:
  - "DataController"
  - "InstallController"
  - "AssociacoesAcesso + AssociacoesLiberado — regra única de acesso: pacote, associacoes.access e alcance por associação (rede inteira com associacoes.rede; senão só onde é representante em assoc_representantes) — ADR 0451 D4"
  - "Associações-membro (assoc_associacoes) e documentos delas que não se apagam (assoc_documentos) — US-ASSOC-001"
  - "AssociacoesController — lista PT-01 e ficha das associações, representantes e mudança de diretoria (US-ASSOC-002)"
  - "DocumentosAssociacaoController + DocumentosDaAssociacao — documentos com arquivo no Arquivos, tirar da lista com motivo (US-ASSOC-002)"
  - "PendenciaDiretoria — cálculo único da pendência de ata da diretoria (em dia, pendente, atrasada) — ADR 0451 D7"
  - "Associadas como contacts do núcleo, sem CPF (assoc_associadas) e consentimento LGPD por finalidade que o banco não deixa apagar (assoc_consentimentos) — US-ASSOC-001"
  - "AssociadasController — lista de associadas com celular mascarado, cadastro pelo contato do núcleo, desligamento e retirar autorização opcional (onda 4) — US-ASSOC-003"
  - "Consentimentos — conceder, revogar e vigente por finalidade e versão da config; usado pelo cadastro e pelo app da onda 6 — US-ASSOC-003"
  - "PainelDaRedeController + PendenciasDaRede — painel da rede em /associacoes: números por situação, cidades, associadas ativas e pendências de documentação, no alcance D4 — US-ASSOC-004"
  - "PortalLinkController + PortalAssociadaService — a diretoria gera e revoga o link + PIN da área da associada (só os hashes ficam no banco) — US-ASSOC-005"
  - "VinculoDaAssociacao + EmpresasDaRedeController — ficha da federação aponta a empresa da associação (empresa_id, único; só este serviço grava), adesão por código, superadmin vincula direto; tela /associacoes/empresas — ADR 0464, US-ASSOC-006"
  - "EmpresaDaAssociacao — único caminho para criar a empresa da associação (dossiê e demonstração), termina no VinculoDaAssociacao — #11766, ADR 0463 D1 / 0464 D3"
  - "AgregadoDaRede — ÚNICO leitor entre empresas: associadas ativas e planos ativos por associação-membro e nome só com visivel_rede, celular mascarado; nada clínico — ADR 0464 D4"
  - "DemoRedeCommand (associacoes:demo-rede) — federação + 2 associações fictícias, cada uma uma empresa; recusa em produção — lote T1"
  - "PortalAssociadaController — área da associada por link + PIN, no site uniafibro.com.br e no endereço do app: ver os dados e revogar consentimento — ADR 0451 D6, US-ASSOC-005"
  - "CadastroVivaFibro + CadastroVivaFibroController — a associação cria a conta sozinha em /cadastro/vivafibro: ficha na empresa vendedora, empresa pelo EmpresaDaAssociacao, aceites versionados (vivafibro_aceites) e assinatura em teste — ADR 0471, US-ASSOC-028"
  - "CobrancaVivaFibro::virarCiclo + VivaFibroCicloCommand (vivafibro:ciclo, 02:30) — fim do teste vira cobrança pré-paga e a faixa é conferida antes de faturar; preços só via App\\Services\\VivaFibro\\Planos — ADR 0471"
  - "EmitirNfseDaMensalidadeVivaFibro — InvoicePaid de assinatura VivaFibro despacha a NFS-e (uma por fatura) — ADR 0471"
not_contains:
  - "Prontuário, laudo e programa de exercícios → Modules/Fisio e módulos da linha de cuidado (ADR 0461), sempre na empresa da associação; a rede nunca lê (só a contagem de planos pelo AgregadoDaRede)"
  - "Empresa que não é de associação (federação, clínica, outra vertical) → cadastro do superadmin (/superadmin/business/create)"
  - "Site público uniafibro.com.br → resources/uniafibro + routes/web.php (HTML estático, sem banco); só a área da associada (/associacoes/m/{token}) é rota do módulo nesse domínio"
  - "Arquivo do documento (estatuto, ata, certidão) → Modules/Arquivos (chamado, não duplicado)"
  - "Mensalidade, repasse de dinheiro, eleição e votação → fora (ADR 0451 §Fora desta decisão)"
depends_on:
  - Arquivos
owner: wagner
status: em construção
url_prefixes:
  - /associacoes/install (instalação 1-clique)
  - /cadastro/vivafibro (cadastro público da associação, visitante — US-ASSOC-028)
  - /associacoes/lista (lista e ficha das associações, documentos — US-ASSOC-002)
  - /associacoes/associadas (associadas e consentimentos — US-ASSOC-003)
  - /associacoes (painel da rede — onda 5, US-ASSOC-004)
  - /associacoes/empresas (empresa de cada associação, adesão por código — lote T1, US-ASSOC-006)
  - /associacoes/m/{token} (área da associada por link + PIN, no app e em uniafibro.com.br — onda 6, US-ASSOC-005)
---

# Modules/Associacoes

## Por que existe

[W] pediu em 2026-11-12 a área de membros da Uniafibro-SC: associações-membro, associadas e a
visão da rede. A [ADR 0451](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md)
fixou o modelo (uma empresa só) e as decisões D1–D7. A [ADR 0463](../../decisions/0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos.md)
e a [ADR 0464](../../decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md) trocaram a
D1: cada associação é uma empresa (controladora LGPD dos seus associados) e a rede vê só o agregado.

## Fronteira

O módulo é dono do cadastro da rede. Arquivo pertence ao `Modules/Arquivos`; dado clínico fica
nos módulos da linha de cuidado, na empresa da associação. Entre empresas, só o `AgregadoDaRede` lê,
e só contagem e nome com aceite (ADR 0464 D4).

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0451](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md) · [ADR 0464](../../decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md) · [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
