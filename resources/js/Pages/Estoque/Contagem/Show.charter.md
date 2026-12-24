---
page: /estoque/contagens/{contagem}
component: resources/js/Pages/Estoque/Contagem/Show.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Estoque
related_prototype: n/a (herda PT-03 Detalhe; segue o Padrão de Tela)
alcance:
  rota: /estoque/contagens/{contagem}
  rota_nome: estoque.contagens.show
  permission: estoque.contar ou estoque.aprovar_contagem
  menu_hook: n/a (abre pela lista)
tier: A
charter_version: 1
related_us: [US-ESTOQUE-002]
---

# Charter — Uma contagem (`/estoque/contagens/{contagem}`)

> Toda gravação passa pelo `ContagemDaLoja` e pelo `ContagemInventarioService` (REGRA MESTRE: só `aprovar` mexe no saldo).

**Permissão:** estoque.contar · estoque.aprovar_contagem · **Casos:** [Show.casos.md](Show.casos.md)

## Mission

Contar com o leitor e só depois, com outra pessoa conferindo, acertar o saldo.

## Goals — Features (faz)

- G1 Campo que recebe o leitor: código + Enter soma uma peça; quantidade opcional para contar em lote. Peça de fora do setor e código desconhecido são recusados na hora.
- G2 Leitura sem rede fica guardada e é reenviada com a mesma chave (não soma duas vezes).
- G3 Corrigir o número digitado; contar a peça do zero (congela o saldo da nova leitura).
- G4 Lista do que falta contar e "contar como zero", com confirmação.
- G5 Fechada: falta e sobra por peça, com custo para quem vê custo; mandar recontar as marcadas; aprovar.
- G6 Leitora de RFID (chave `inventario_rfid`): cola ou envia a lista, cada etiqueta conta uma vez, e as desconhecidas se ligam à peça ali mesmo (UC-VLOJ-566 a 568).
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Não mostra o saldo do sistema a quem conta: o servidor não manda.
- ❌ Quem contou não aprova, salvo o administrador da empresa.
- ❌ Não ajusta peça que ninguém leu, nem peça que outra contagem ajustou depois de contada aqui.

## UX Targets

- O campo do leitor começa com o foco e volta a ele depois de cada leitura
- Cabe em 1280px sem scroll horizontal e funciona no celular

## Refs

- Testes: `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php` · `tests/js/contagem-de-estoque.test.tsx`.
