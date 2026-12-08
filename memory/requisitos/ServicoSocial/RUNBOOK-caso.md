---
title: "RUNBOOK — ServicoSocial · caso do assistente social (US-SS-001/002/004/005)"
module: ServicoSocial
tela: ServicoSocial/Caso
owner: W
status: rascunho
last_validated: "2026-12-08"
preconditions:
  - "pacote servicosocial_module e o do LinhaCuidado ligados na empresa"
  - "usuário com servicosocial.access, perfil CRESS ativo e papel assistente_social na equipe do plano"
  - "plano de cuidado do paciente no alcance do usuário (regra do LinhaCuidado)"
steps:
  - "abrir o caso (GET servico-social.caso)"
  - "gravar registro sigiloso (POST servico-social.sigiloso.store)"
  - "criar, salvar e assinar estudo ou parecer social (POST servico-social.documentos.store, PUT servico-social.documentos.update, POST servico-social.documentos.assinar)"
  - "marcar o checklist de direitos e encaminhar à rede (POST servico-social.encaminhamentos.store)"
  - "atualizar a situação e o retorno do encaminhamento (POST servico-social.encaminhamentos.situacao)"
  - "registrar a ficha socioeconômica da folha resumo do CadÚnico (POST servico-social.ficha.store)"
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# RUNBOOK — caso do assistente social

Tela nova (sem Blade legado): nasce Inertia em `resources/js/Pages/ServicoSocial/Caso.tsx`, dentro do
AppShellV2. Charter e casos ao lado do `.tsx`. Só o assistente social do caso escreve; o gestor não abre
(Res. CFESS 556/2009). As regras do checklist são do Modules/Direitos (`ChecklistDireitos`, versionado):
o ServicoSocial só encaminha.

## Rotas

| Rota | Método | Nome | Resposta |
|---|---|---|---|
| `/servico-social/casos/{plano}` | GET | `servico-social.caso` | página |
| `/servico-social/casos/{plano}/sigiloso` | POST | `servico-social.sigiloso.store` | volta |
| `/servico-social/casos/{plano}/documentos` | POST | `servico-social.documentos.store` | volta |
| `/servico-social/documentos/{id}` | PUT | `servico-social.documentos.update` | volta |
| `/servico-social/documentos/{id}/assinatura` | POST | `servico-social.documentos.assinar` | volta |
| `/servico-social/casos/{plano}/encaminhamentos` | POST | `servico-social.encaminhamentos.store` | volta; regra que não se aplica = erro `direito` |
| `/servico-social/casos/{plano}/ficha` | POST | `servico-social.ficha.store` | volta; valor fora das listas ou data futura = erro no campo |
| `/servico-social/encaminhamentos/{id}/situacao` | POST | `servico-social.encaminhamentos.situacao` | volta; caminho fora da ordem = erro `situacao`; encerrar sem retorno = erro `retorno` |

Sem login: 302 /login. Pacote desligado: 404. Plano fora do alcance ou de outra empresa: 404. Sem perfil CRESS
ou fora do caso: 403.

## Smoke manual (biz=1, nunca biz=4)

1. Com um plano de teste e um assistente social com CRESS, abrir o caso.
2. Marcar no checklist "laudo = Sim" e "avaliação = Não": aparece "Pedir a avaliação biopsicossocial" com destino UBS. Encaminhar.
3. Mudar a situação para "Atendido" com o retorno: o encaminhamento encerra e a auditoria tem `encaminhamento_atualizado`.
