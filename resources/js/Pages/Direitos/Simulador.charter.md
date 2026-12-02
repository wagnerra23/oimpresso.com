---
page: /meus-direitos/simulador
component: resources/js/Pages/Direitos/Simulador.tsx
owner: wagner
status: draft
parent_module: Direitos
related_prototype: n/a (formulário + resultado; segue o Padrão de Tela)
alcance:
  rota: /meus-direitos/simulador
  rota_nome: direitos.simulador            # name() da rota — é o que o guard procura
  permission: direitos.access
  menu_hook: Modules/Direitos/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: direitos_module
tier: B
related_us: [US-DIREITOS-005]
charter_version: 1
---

# Page Charter — Direitos/Simulador (DRAFT)

> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Mostrar quanto tempo de contribuição falta para a aposentadoria da pessoa com deficiência (LC 142/2013) nos
três graus e no caminho por idade, a partir dos períodos do CNIS. É conta de tempo, não parecer (ADR 0461 · US-DIREITOS-005).

## Goals — Features (faz)

- Períodos em meses, com e sem deficiência; o sem deficiência entra convertido pelo fator do grau (Decreto 3.048/1999, art. 70-E)
- Grave, moderada e leve lado a lado, com o que falta em anos e meses; por idade, com 15 anos de contribuição com deficiência
- A conta é do servidor (`SimuladorLc142`); nada é guardado

## Non-Goals — Features (NÃO faz)

- ❌ Valor do benefício (é do advogado, módulo Juridico)
- ❌ Definir o grau (é da avaliação do INSS)
- ❌ Conversão entre graus diferentes de deficiência

## UX Targets

- Duas colunas a partir de 1024px; resultado anunciado (aria-live)

## Refs

- Casos: [Simulador.casos.md](Simulador.casos.md)
- ADR 0461 · SPEC US-DIREITOS-005
