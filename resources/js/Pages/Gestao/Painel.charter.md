---
page: /clinica/gestao · /fisio/gestao · /associacoes/gestao · /captacao/gestao · /juridico/escritorio/gestao
component: resources/js/Pages/Gestao/Painel.tsx
owner: wagner
status: draft
parent_module: Core
related_us: [US-ASSOC-060, US-ASSOC-061, US-ASSOC-062, US-CAPT-020, US-CLIN-010, US-CLIN-011, US-CLIN-012, US-CLIN-013, US-FISIO-120, US-JURIDICO-030, US-NUT-013]
charter_version: 1
tier: A
alcance:
  rota: /clinica/gestao
  rota_nome: clinica.gestao.painel
  permission: a de cada rota (o servidor só manda as ações que a pessoa pode fazer)
---

# Page Charter: Gestao/Painel (DRAFT · herda PT-01 e PT-02)

## Mission

Uma tela só para as funções de gestão que cada empresa liga: a clínica, a associação e o escritório de advocacia usam a mesma tabela, o mesmo filtro, o mesmo formulário, o mesmo vazio e o mesmo erro no campo. O servidor monta com `App\Support\Telas\TelaDeGestao`.

## Goals (faz)

- Números, filtros, tabelas com página, quadro por etapa, formulários e textos prontos para copiar
- Ação que apaga, corta acesso ou não volta pede confirmação e diz o que vai acontecer
- Erro de regra aparece no formulário, em português, e o que a pessoa digitou continua lá
- No celular a tabela vira cartões; o quadro rola de lado; tudo funciona pelo teclado
- Texto para cliente, paciente ou associado sai pronto para copiar: a tela não envia

## Non-Goals (não faz)

- ❌ Mostrar função desligada: a rota responde 404
- ❌ Decidir permissão no navegador: a ação que a pessoa não pode fazer não chega à tela
- ❌ Conteúdo clínico, conduta ou dose

## Anti-hooks

- ❌ Regra de negócio no `.tsx`: a tela só desenha o que o servidor manda
- ❌ Cartão, tabela ou selo próprio: usa os componentes do sistema

## Refs

- UI-0013 · ADR 0093 · ADR 0104 · Lei 13.787/2018 · LGPD arts. 18 e 19
