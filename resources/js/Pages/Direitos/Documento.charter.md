---
page: /meus-direitos/planos/{id}/documentos/{modelo}
component: resources/js/Pages/Direitos/Documento.tsx
owner: wagner
status: draft
parent_module: Direitos
related_prototype: n/a (formulário em duas colunas; segue o Padrão de Tela)
alcance:
  rota: /meus-direitos/planos/{id}/documentos/{modelo}
  rota_nome: direitos.documentos.create    # name() da rota — é o que o guard procura
  permission: direitos.access
  menu_hook: Modules/Direitos/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: direitos_module
tier: B
related_us: [US-DIREITOS-004]
charter_version: 1
---

# Page Charter — Direitos/Documento (DRAFT)

> Sobe de `draft` → `live` com screenshot aprovado por Wagner. A mesma tela mostra o documento gerado
> (`/meus-direitos/documentos/{id}`, rota `direitos.documentos.show`).

## Mission

Gerar o documento do pedido já preenchido com o que o sistema sabe e ensinar a preencher o resto: cada campo
com a instrução e o exemplo CERTO × ERRADO lado a lado, e no fim o que anexar e onde entregar (ADR 0461 · US-DIREITOS-004).

## Goals — Features (faz)

- Sete modelos: requerimento de avaliação à UBS, requerimento da CIPF (FCEE), declaração de composição familiar e renda (BPC), procuração para o INSS, pedido de horário especial (servidor), roteiro para a perícia e relatório do segurado à perícia
- Nome do paciente e data pré-preenchidos; campo obrigatório vazio volta com erro ao lado da instrução
- Documento gerado com o aviso educativo no fim, pronto para imprimir; corrigir é gerar de novo (o anterior fica)
- Pode ser ligado a um pedido do dossiê

## Non-Goals — Features (NÃO faz)

- ❌ Laudo médico, atestado ou relatório para a CNH — são do profissional (Medicina, US-DIREITOS-011)
- ❌ Petição ou recurso — são do advogado
- ❌ Substituir o formulário oficial do órgão quando ele existir

## UX Targets

- Duas colunas a partir de 1024px; uma coluna no celular
- Impressão sem cabeçalho, avisos de tela nem cartões de entrega

## Refs

- Casos: [Documento.casos.md](Documento.casos.md)
- ADR 0461 · SPEC US-DIREITOS-004
