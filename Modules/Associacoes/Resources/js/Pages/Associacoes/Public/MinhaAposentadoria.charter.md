---
id: modules-associacoes-pages-associacoes-public-minhaaposentadoria-charter
page: /associacoes/m/{token}/aposentadoria
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MinhaAposentadoria.tsx
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/saude/AppAssociado.dc.html (telas aposentadoria e aposSemCnis)"
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: Associacoes
related_adrs: [486, 451]
tier: A
charter_version: 1
---

# Page Charter — Minha aposentadoria (DRAFT)

> Nasce com a US-ASSOC-038. Casos: [`MinhaAposentadoria.casos.md`](MinhaAposentadoria.casos.md).

## Mission

O associado com deficiência vê quanto tempo falta para se aposentar pela LC 142, sem precisar de ninguém para fazer a conta.

## Goals — Features (faz)

- Pede o extrato do CNIS em PDF, com os 3 passos do Meu INSS, e lê os vínculos no servidor
- Pergunta mulher ou homem, data de nascimento e desde quando tem a deficiência (mês e ano)
- Mostra o tempo registrado, com e sem deficiência, e quanto falta nos 3 graus e pela idade, com o selo "Estimativa"
- Deixa trocar o extrato, alterar a data e apagar tudo

## Non-Goals — Features (NÃO faz)

- Nada sem o PIN (volta para a tela do PIN)
- Não calcula valor de benefício nem diz o grau (é da avaliação do INSS)
- Não guarda o PDF; a associação não vê esta conta
- Conversão entre graus diferentes fica com o advogado (ADR 0486 D3.4)

## UX Targets

- Celular primeiro: 390 px sem rolagem lateral, alvos de 44 px, letra de 16 px
