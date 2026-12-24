---
id: resources-js-pages-comunicacao-visual-visitas-charter
page: /comunicacao-visual/visitas
component: resources/js/Pages/ComunicacaoVisual/Visitas.tsx
runbook: memory/requisitos/ComunicacaoVisual/RUNBOOK-campo.md
related_us: [US-COMVIS-062]
related_prototype: prototipo-ui/cowork/Wagner/producao-cv-campo.jsx
status: draft
---

# Charter — Pages/ComunicacaoVisual/Visitas.tsx

## Persona-alvo

Coordenador que marca as visitas de medição e cobra o orçamento de quem já foi medido. Monitor 1280px.

## Objetivo desta página

1. **O que está parado** — visita que não deu e visita feita sem orçamento, em cima.
2. **A semana** — por dia, com hora, técnico, cliente e endereço.
3. **Marcar** — cliente, tipo de trabalho, técnico, dia e hora; a API recusa o choque de horário.

Contrato comportamental: [`Visitas.casos.md`](Visitas.casos.md).

## Fora desta versão

Arrastar visita entre dias. O aviso ao cliente não sai sozinho.
