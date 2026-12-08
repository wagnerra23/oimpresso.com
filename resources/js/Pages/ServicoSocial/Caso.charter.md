---
page: /servico-social/casos/{plano}
component: resources/js/Pages/ServicoSocial/Caso.tsx
owner: wagner
status: draft
parent_module: ServicoSocial
related_prototype: prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html
alcance:
  rota: /servico-social/casos/{plano}
  rota_nome: servico-social.caso        # name() da rota — é o que o guard procura
  permission: servicosocial.access      # declarada em DataController::user_permissions
  menu_hook: n/a (abre pelo plano de cuidado do paciente — o id vai na URL)
  pacote: servicosocial_module              # superadmin_package
tier: B
related_us: [US-SS-001, US-SS-002, US-SS-004, US-SS-005]
charter_version: 1
---

# Page Charter — ServicoSocial/Caso (DRAFT · herda o PT-03)

> Padrão de Tela **PT-03 Detalhe** (UI-0013). Golden do arquétipo:
> [PT-03](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-03-Detalhe.md).
> Rota real: `/servico-social/casos/{plano}`, aberta pela tela inicial. Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser o caso do assistente social: o compartimento sigiloso (Res. CFESS 556/2009), visível só a
assistentes sociais com perfil CRESS ativo, e o estudo social e o parecer social no modelo CFESS,
assinados com ICP-Brasil (ADR 0461 · US-SS-001/002).

## Goals — Features (faz)

- Registros sigilosos por tipo (anotação, entrevista, visita, contato), cifrados, sem exclusão
- Quem é só custodiante (recebeu por transferência) lê só os registros que guarda
- Lacrados no desligamento não aparecem para ninguém
- Estudo social e parecer social: campos do modelo CFESS, rascunho, assinatura ICP-Brasil e trava
- Toda abertura e toda tentativa negada na auditoria
- Checklist de direitos com as regras do Modules/Direitos (versionadas) e encaminhamento à rede com situação e retorno (US-SS-004)
- Ficha socioeconômica compatível com o CadÚnico, digitada da folha resumo, só inclusão e com aviso de CadÚnico vencido (US-SS-005)
- Cartões no padrão premium do Fisio (tokens do DS)

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar o sigiloso ao gestor, ao superadmin ou a outro conselho
- ❌ Publicar para a equipe — o que sai para a equipe é a seção do laudo conjunto
- ❌ Catálogo de direitos próprio — as regras são do Modules/Direitos; aqui só se encaminha
- ❌ Dizer que a pessoa "tem direito" — o resultado é "pode se aplicar"
- ❌ Integração automática com o CadÚnico — não há API; a ficha é digitada da folha resumo

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Caso.casos.md](Caso.casos.md) · Lista: [Index.charter.md](Index.charter.md)
- ADR 0461 · SPEC US-SS-001, US-SS-002, US-SS-004, US-SS-005 · Res. CFESS 556/2009 · RUNBOOK: [RUNBOOK-caso.md](../../../../memory/requisitos/ServicoSocial/RUNBOOK-caso.md)
