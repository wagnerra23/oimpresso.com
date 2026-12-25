---
id: requisitos-juridico-briefing
module: Juridico
status: em-construcao
status_nota: "Lote J1 (advogado da associação, ADR 0461) e lote J2 (AdvPerícia para escritórios, ADR 0468) no código; ver SPEC."
updated_at: "2026-12-24"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0468-advpericia-juridico-para-escritorios-emenda-0461
---

# BRIEFING — Jurídico (advogado da associação)

## O que é

A ferramenta do advogado contratado pela associação. Ele recebe o dossiê que o associado autorizou, lê o CNIS, monta a
procuração e o contrato com assinatura ICP-Brasil, exporta o caso para a ferramenta de cálculo que já usa e acompanha os prazos.
A regra que manda no desenho é da OAB: a plataforma não aproxima advogado e cliente — o associado escolhe e autoriza.

## Estado

- **US-JURIDICO-030 (2026-12-24):** a gestão do escritório (`/juridico/escritorio/gestao`) cobre partes, conflito, processo, publicações, andamento, honorários, dinheiro do cliente, peças com versão, equipe, unidades e links do cliente, desligados por empresa. A consulta ao tribunal só roda com `DATAJUD_CHAVE`.
- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md).
- **Especificação:** [SPEC](SPEC.md), US-JURIDICO-001 a US-JURIDICO-012.
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/Juridico` (pacote `juridico_module`, desligado por padrão; depende do pacote do LinhaCuidado). Permissões
  `juridico.access` (advogado) e `juridico.autorizar` (equipe que registra a escolha do associado). Telas `/juridico` (caixa de
  casos), `/juridico/casos/{id}` (o caso) e `/juridico/autorizacoes`, menu "Jurídico" no grupo REDE (ADR 0180 · ADR 0462).
- **Roadmap:** lote J1. Depende de: LinhaCuidado, Direitos (dossiê), ServicoSocial (laudo conjunto e ICP-Brasil).

## Lote J2 — AdvPerícia (escritórios)

- **Decisão:** [ADR 0468](../../decisions/0468-advpericia-juridico-para-escritorios-emenda-0461.md) (`status: proposto`, ratificação
  pendente com [W]). **Especificação:** [SPEC](SPEC.md) US-JURIDICO-013 a 021. **Plano:** [LOTE-J2](LOTE-J2.md).
- **O que é:** o Jurídico vendido a escritório de advocacia como empresa própria (pacote `juridico_escritorio`), fora da associação.
- **Código:** rotas em `/juridico/escritorio` (`Modules/Juridico/Routes/escritorio/`), telas `Pages/Juridico/Escritorio*.tsx`:
  casos e o caso (abas Visão geral, Provas, Matriz, Lacunas, Linha do tempo, Dossiê), prova com leitura por OCR e conferência do
  advogado, matriz prova × quesito com sugestão da IA em rascunho, pedido de documento para as lacunas, dossiê em PDF
  versionado, receber histórico do cliente por consentimento, plano, equipe e registro de acesso.
- **Ligados por decisão [W] em 2026-12-03:** OCR das provas e sugestão da IA na matriz, só com provedor que não treina com o
  conteúdo (`juridico.ocr.provedores_sem_treino`). A leitura roda na fila própria `juridico-ocr`.
- **Fim do teste ou da assinatura:** o escritório fica só leitura (US-JURIDICO-020). O caso pode ser encerrado com um resultado e
  exportado num .zip; encerrar não apaga nada (US-JURIDICO-021).

## Critério de pronto do MVP

O advogado recebe um dossiê autorizado, vê o simulador LC 142 (do Direitos, sobre o CNIS do caso), exporta para a ferramenta de
cálculo e protocola com procuração assinada no sistema.

## Normas

Lei 8.906/94 (art. 1º II), Provimento 205/2021 da OAB, Código de Ética e Disciplina da OAB, LGPD (art. 7º I, 8º §5º, 11 II a,
18 IX e 37), MP 2.200-2/2001 (ICP-Brasil), CPC arts. 219, 220 e 224, Lei 9.784/99 art. 66.

## Riscos e pendências [a conferir]

- Validar o desenho com a OAB/SC antes de lançar.
- Layout da planilha de exportação com cada parceiro (Cálculo Jurídico, Previdenciarista); hoje o pacote leva o PDF do CNIS,
  que as duas ferramentas importam, e a planilha para conferência.
- Leitor do CNIS testado com extrato fictício no formato de linha do Meu INSS; extrato real com colunas quebradas cai em
  "linhas não lidas" para conferência.
- A autorização é registrada pela equipe com o termo do associado; a autorização pelo próprio associado no app é a US-JURIDICO-011.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas"
(https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba Juridico (subaba de Módulos), pesquisa de 2026-12-02.
