---
slug: 0501-jana-modulo-nucleo-todo-modulo-se-conecta
number: 501
title: "A Jana é o módulo núcleo: todo módulo se conecta a ela por um contrato só"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-14"
module: jana
quarter: 2026-Q4
tags: [jana, nucleo, contrato, configuracoes, motor-de-decisao]
supersedes: []
supersedes_partially:
  - "0500-motor-de-decisao-muda-da-forja-para-a-jana"
superseded_by: []
related:
  - "0500-motor-de-decisao-muda-da-forja-para-a-jana"
  - "0499-gerente-de-gabinete-jana-cerebro-unico-whatsapp-do-dono-mcp"
  - "0496-motor-de-decisao-regra-medida-ia-so-escreve"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "Módulo novo criado sem conexão com a Jana"
  - "Segundo caminho de configuração central criado fora da Jana"
---

# ADR 0501 — A Jana é o módulo núcleo

## Contexto

A ADR 0500 deixou o motor na Forja até o fim do plano da tela única. Em 2026-12-14 o [W] decidiu, textual:
*"Esse é o módulo central do sistema. Não divida com forja. Todos os módulos vão ter configurações e ser
gerenciado por esse módulo, integração forte como módulo de núcleo. Os outros módulos devem se conectar com
ele."*

Hoje cada módulo tem a sua tela de configurações, com endereço e jeito próprios, e nenhuma porta comum. Já
existe uma ligação padronizada: sete módulos entregam sinais ao motor por `SinaisDoModulo`, sem um importar
o outro. O padrão novo copia esse desenho.

## Decisão

1. **A Jana é núcleo.** Está sempre ligada na instalação; o que cada empresa usa segue o pacote e a permissão.
2. **Todo módulo se conecta à Jana** por contratos em `app/Contracts`, com etiqueta no ServiceProvider dele.
   Nenhum módulo importa `Modules\Jana`, e a Jana não importa módulo nenhum.
3. **As configurações de todos os módulos são gerenciadas pela Jana** por `App\Contracts\Jana\ModuloConectado`.
   A Jana mostra, confere, pede o sim quando mexe em dinheiro, preço ou estoque, e registra quem mudou.
   Quem guarda é o módulo, no mesmo lugar de hoje, com a mesma permissão.
4. **Módulo novo nasce conectado.** Os que faltam estão numa lista que só diminui, conferida por teste.
5. **O motor sai da Forja agora**, sem esperar a etapa 8 (muda o item 2 da ADR 0500). O resto da 0500 fica:
   só mudança de pasta, sem mudar comportamento, e as tabelas `forja_motor_*` mantêm o nome.

## Consequências

**Positivas:** um lugar para configurar tudo; um padrão para quem escreve módulo; desligar um módulo não
quebra a Jana; toda mudança feita por ela tem registro.

**Negativas / Trade-offs:** 47 módulos ainda a conectar, um por vez; durante a mudança a tela antiga de cada
módulo continua existindo; defeito na Jana passa a pesar no sistema inteiro, por isso um módulo quebrado é
isolado e não derruba os outros.

## Alternativas descartadas

- **Uma tabela única de configurações na Jana.** Teria de copiar o que cada módulo já guarda, e as duas
  cópias discordariam.
- **A Jana chamar cada módulo direto.** Desligar um módulo quebraria o núcleo.
