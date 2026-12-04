---
page: /servico-social/laudos/{id}
component: resources/js/Pages/ServicoSocial/Laudo.tsx
owner: wagner
status: draft
parent_module: ServicoSocial
related_prototype: n/a (herda PT-03 Detalhe; segue o Padrão de Tela)
alcance:
  rota: /servico-social/laudos/{id}
  rota_nome: servico-social.laudo        # name() da rota — é o que o guard procura
  permission: servicosocial.access      # declarada em DataController::user_permissions
  menu_hook: n/a (abre pela lista de laudos do Serviço social — o id vai na URL)
  pacote: servicosocial_module              # superadmin_package
tier: B
related_us: [US-SS-003, US-SS-010]
related_adrs: [461, 478]
charter_version: 1
---

# Page Charter — ServicoSocial/Laudo (DRAFT · herda o PT-03)

> Padrão de Tela **PT-03 Detalhe** (UI-0013). Golden do arquétipo:
> [PT-03](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-03-Detalhe.md).
> Rota real: `/servico-social/laudos/{id}`, aberta pela lista. Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser o laudo biopsicossocial conjunto em seções (Res. CFESS 557/2009): uma seção por profissão,
escrita e assinada com ICP-Brasil só pelo seu profissional, e a conclusão conjunta da equipe com a
assinatura de todas as profissões (ADR 0461 · US-SS-003).

## Goals — Features (faz)

- Seções de médico, assistente social, psicólogo, fisioterapeuta e TO; cada uma editável só por quem tem o papel na equipe do plano
- Seção assinada trava para todos; o hash SHA-256 do documento assinado fica visível
- Seção do módulo que já existe (Fisio) traz o resumo lido do Model do dono; as outras são texto livre até Medicina/Psicologia/TO entrarem
- Conclusão conjunta: abre com todas as seções assinadas, três perguntas Sim/Não marcadas pela equipe e o texto; fecha com todas as assinaturas
- Assinatura ICP-Brasil: baixa o documento exato, assina no assinador do profissional e envia o .p7s
- Aviso fixo: subsídio técnico, nunca certificação da deficiência
- Histórico de acesso e assinatura do laudo
- Cartões no padrão premium do Fisio (rótulo caixa-alta 12px/600, tokens do DS, números mono tabulares)
- Rascunho da Jana na seção só com a autorização `rascunho_ia` do paciente e provedor sem treino; nada vai à IA sem ela — UC-SSL-07 (ADR 0478 · US-SS-010)
- Linguagem do rascunho sem "diagnóstico" nem promessa de cura (também com prefixo, pronome e acento decomposto); sobrou termo proibido, o rascunho não é gravado — UC-SSL-08
- Texto da Jana marcado ("rascunho · não é laudo", fontes citadas) e a seção não assina antes do "Revisei"; descartar tira o texto da IA da seção — UC-SSL-09
- "Onde o laudo está": estado de cada seção e da conclusão — UC-SSL-10
- "Seu laudo ficou pronto" no WhatsApp quando a última assina, uma vez só (reservado antes de enviar) — UC-SSL-11

## Non-Goals — Features (NÃO faz)

- ❌ Calcular a conclusão — o software não marca Sim/Não
- ❌ Dossiê em PDF para FCEE/INSS/Defensoria — US-SS-008 (Premium)
- ❌ Substituir o laudo SES-SC do Fisio de imediato — os dois convivem até a US-FISIO-084

## Anti-hooks

- ⛔ A IA nunca assina: assinar é sempre o ICP-Brasil do profissional da seção (UC-SSL-09).
- ⛔ Texto da Jana não assina sem o "Revisei" do profissional; descartar não fura isso (UC-SSL-09).
- ⛔ Nunca "diagnóstico" nem promessa de cura no texto da IA (UC-SSL-08).

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Laudo.casos.md](Laudo.casos.md) · Lista: [Index.charter.md](Index.charter.md)
- ADR 0461 · ADR 0478 · SPEC US-SS-003, US-SS-010 · Res. CFESS 557/2009
