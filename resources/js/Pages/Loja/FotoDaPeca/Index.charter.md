---
page: /loja/foto-da-peca
component: resources/js/Pages/Loja/FotoDaPeca/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Arrumar foto da peça (`/loja/foto-da-peca`)

> **Chave por empresa:** `foto_da_peca` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `product.update`.

## Mission

Deixar a foto da peça pronta para o site sem programa de edição.

## Regras

- R1 As contas da foto são feitas no aparelho da pessoa (`_components/foto.ts`); nada vai para serviço de fora.
- R2 A foto só muda no cadastro quando a pessoa aprova, vendo o antes e o depois.
- R3 A original nunca é apagada, e dá para voltar a ela.
- R4 Quando o fundo não é liso, ou a peça tem a cor dele, a tela diz que não ficou bom.
- R5 As contas gravadas são do servidor (`App\Services\Loja\FotoDaPeca`).

## Goals — Features (faz)

- Recorte com formato, aproximação e posição.
- Clareza automática ou na mão.
- Fundo branco para parede, lençol ou papel de uma cor só, com força ajustável.

## Non-Goals — Features (NÃO faz)

- ❌ Tirar fundo de piso, cabide, manequim ou pessoa: pediria serviço pago.
- ❌ Mudar o corpo ou o rosto de quem veste a peça.
- ❌ Foto de cada variação: só a foto principal da peça.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-579 a 581).
