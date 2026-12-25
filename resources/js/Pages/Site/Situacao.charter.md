---
id: resources-js-pages-site-situacao-charter
page: /situacao
component: resources/js/Pages/Site/Situacao.tsx
related_prototype: n/a (herda PT-02; irmã de Site/PassoDeAcesso)
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Site
related_us: [US-USER-005]
related_adrs: [93, 104]
tier: B
charter_version: 1
---

# Page Charter — /situacao (DRAFT)

> Casos: [`Situacao.casos.md`](./Situacao.casos.md). Serviço: `App\Services\SituacaoDoSistema`.

## Mission

Qualquer pessoa descobre, sem entrar, se o sistema está funcionando e desde quando não está.

## Goals

- O que responde agora: sistema, banco, tarefas automáticas e fila.
- Avisos que a equipe publica, com começo e fim, e a faixa dentro do sistema enquanto estão abertos.
- Últimos 30 dias, pela contagem de um batimento por minuto.
- Para a equipe da plataforma, no fim da página: publicar aviso, ver o último ensaio da cópia e mudar as regras que valem para o sistema inteiro.

## Non-Goals

- ❌ Mostrar nome de cliente, endereço de servidor, versão ou mensagem de erro.
- ❌ Dizer que um dia sem contagem foi parada.
- ❌ Avisar quando o servidor inteiro caiu: a página mora nele.
