---
title: "RUNBOOK — Direitos · dossiê de direitos (US-DIREITOS-003/004/006/007/009)"
module: Direitos
tela: Direitos/Dossie
owner: W
status: rascunho
last_validated: "2026-12-08"
preconditions:
  - "pacote direitos_module e o do LinhaCuidado ligados na empresa"
  - "usuário com direitos.access e o plano de cuidado do paciente no alcance dele (regra do LinhaCuidado)"
steps:
  - "abrir o dossiê (GET direitos.dossie)"
  - "abrir um pedido (POST direitos.pedidos.store) e mudar a situação (POST direitos.pedidos.situacao)"
  - "gerar documento pelo gerador (GET/POST direitos.documentos.create/store)"
  - "exportar o PDF com a autorização do paciente no app (GET direitos.dossie.exportar)"
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0488-associado-entra-pelo-app-do-paciente-um-link-so
---

# RUNBOOK — dossiê de direitos

Tela nova (sem Blade legado): nasce Inertia em `resources/js/Pages/Direitos/Dossie.tsx`, dentro do AppShellV2.
Charter e casos ao lado do `.tsx`. O Dossiê do paciente é do LinhaCuidado (ADR 0485 D2); aqui fica a área de
trabalho dos direitos: pedidos com linha do tempo, gerador, simulador e a exportação.

## Rotas

| Rota | Método | Nome | Resposta |
|---|---|---|---|
| `/meus-direitos/planos/{id}` | GET | `direitos.dossie` | página |
| `/meus-direitos/planos/{id}/pedidos` | POST | `direitos.pedidos.store` | volta |
| `/meus-direitos/pedidos/{id}/situacao` | POST | `direitos.pedidos.situacao` | volta; fora do caminho = erro `situacao` |
| `/meus-direitos/planos/{id}/exportar` | GET | `direitos.dossie.exportar` | PDF com a autorização vigente; sem ela volta com erro `exportar` |

Sem login: 302 /login. Pacote desligado ou sem permissão: 403/404 pelo `DireitosLiberado`. Plano fora do alcance
ou de outra empresa: 404.

## Smoke manual (biz=1, nunca biz=4)

1. Abrir o dossiê de um plano de teste: o botão "Exportar PDF" aparece desligado, com a frase de como autorizar.
2. No app do paciente de teste, ligar "Levar o meu dossiê de direitos para fora do sistema" em Autorizações.
3. Recarregar o dossiê e baixar o PDF: só pedidos, linha do tempo, documentos e o aviso educativo; a auditoria do núcleo tem `download`.
