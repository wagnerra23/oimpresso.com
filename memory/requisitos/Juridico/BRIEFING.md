---
id: requisitos-juridico-briefing
module: Juridico
status: ativo
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia). Lote J1 em construção: US-JURIDICO-001 a 005 no código."
updated_at: "2026-12-02"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Jurídico (advogado da associação)

## O que é

A ferramenta do advogado contratado pela associação. Ele recebe o dossiê que o associado autorizou, lê o CNIS, monta a
procuração e o contrato com assinatura ICP-Brasil, exporta o caso para a ferramenta de cálculo que já usa e acompanha os prazos.
A regra que manda no desenho é da OAB: a plataforma não aproxima advogado e cliente — o associado escolhe e autoriza.

## Estado

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md).
- **Especificação:** [SPEC](SPEC.md), US-JURIDICO-001 a US-JURIDICO-012.
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** `Modules/Juridico` (pacote `juridico_module`, desligado por padrão; depende do pacote do LinhaCuidado). Permissões
  `juridico.access` (advogado) e `juridico.autorizar` (equipe que registra a escolha do associado). Telas `/juridico` (caixa de
  casos), `/juridico/casos/{id}` (o caso) e `/juridico/autorizacoes`, menu "Jurídico" no grupo REDE (ADR 0180 · ADR 0462).
- **Roadmap:** lote J1. Depende de: LinhaCuidado, Direitos (dossiê), ServicoSocial (laudo conjunto e ICP-Brasil).

## Critério de pronto do MVP

O advogado recebe um dossiê autorizado, exporta o CNIS para a ferramenta de cálculo e protocola com procuração assinada no sistema.
(O simulador LC 142 do Direitos no caso fica para a US-JURIDICO-006.)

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
