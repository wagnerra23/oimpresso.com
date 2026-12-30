---
last_validated: "2026-12-24"
slug: runbook-comunicacao-visual-depois-e-rede
title: "RUNBOOK — manutenção, rede de lojas, pontos, terceirizados e atenção do dia"
type: runbook
module: ComunicacaoVisual
page: /comunicacao-visual/atencao
component: resources/js/Pages/ComunicacaoVisual/Atencao.tsx
status: rascunho
updated_at: 2026-12-30
version: 0.1
owner: W
---

# RUNBOOK — depois da entrega, campanhas e a manhã

> Telas novas, sem Blade anterior: [`Manutencao`](../../../resources/js/Pages/ComunicacaoVisual/Manutencao.charter.md),
> [`Rede`](../../../resources/js/Pages/ComunicacaoVisual/Rede.charter.md),
> [`Campanha`](../../../resources/js/Pages/ComunicacaoVisual/Campanha.charter.md),
> [`Pontos`](../../../resources/js/Pages/ComunicacaoVisual/Pontos.charter.md),
> [`Terceirizados`](../../../resources/js/Pages/ComunicacaoVisual/Terceirizados.charter.md),
> [`Atencao`](../../../resources/js/Pages/ComunicacaoVisual/Atencao.charter.md),
> [`Frota`](../../../resources/js/Pages/ComunicacaoVisual/Frota.charter.md) e
> [`LinkPublico`](../../../resources/js/Pages/ComunicacaoVisual/LinkPublico.charter.md). SPEC: US-COMVIS-069 a 079.

## 1. Ligar e desligar

Chaves `manutencao`, `rede_de_lojas`, `pontos_instalados`, `terceirizados`, `portfolio`, `atencao_do_dia`,
`simular_arte` e `ia_da_rua`, em Materiais ou pelo comando `comunicacao-visual:funcoes`. Já vêm ligadas em quem tem o
pacote e nunca escolheu (US-COMVIS-089). Desligada, tudo responde 404,
inclusive o link que já foi mandado. A garantia por parte só é fixada nas entregas feitas depois de ligar.

Na atenção do dia, cada aviso segue também a chave da função dele. O terceiro atrasado, o terceiro que ameaça a
instalação e a espera pelo terceiro na sugestão de dia pedem `terceiros`; o serviço a mais sem resposta pede
`equipe_de_rua` e `extras_no_local`; pendência, treinamento, terceirizado, contrato, chamado, ponto instalado, dano e
saldo pedem a deles. Desligou com algo em aberto: o aviso some da tela, do sino e da resposta da Jana, porque a tela de
dar baixa some junto, e o registro fica; ligando de novo, o aviso volta pelo mesmo registro (UC-CVATE-14..17). É a
regra de [`RUNBOOK-ordens.md`](RUNBOOK-ordens.md) §3: desligar volta ao comportamento de antes, sem apagar dado.
Conferir o que ficou: `select * from comvis_terceiros where business_id = ? and situacao = 'enviado'` e
`select * from comvis_extras where business_id = ? and situacao = 'esperando'`.

## 2. A rotina da manhã

`comunicacao-visual:manha`, todo dia às 6h50, só nas empresas com a função ligada: cria a visita dos contratos e põe uma
frase no sino de quem tem `comvis.os.update_status`. Rodar de novo no mesmo dia não repete. Nada vai a cliente.

## 3. IA

Toda chamada passa por `App\Contracts\Ia\LimiteDeIa` com o nome `comvis.<leitura>`; quando é de uma campanha, termina em
`:c<id>`, e é daí que sai o gasto por campanha. Empresa sem limite definido não chama a IA. O agente é
`Modules/Jana/Ai/Agents/LeitorDaRuaAgent` e só lê: comparar com o cadastro, descartar coluna que não existe e barrar
medida estimada na produção é código.

## 4. Verificação

- Pest: `ManutencaoContratoTest`, `RedeDeLojasContratoTest`, `PontosETerceirizadosContratoTest`,
  `AtencaoDoDiaContratoTest` e `IaDaRuaContratoTest` (tenant 98 × 99, MySQL, IA simulada). Os avisos que dependem de
  outra função estão em UC-CVATE-14..17: liga, cria pela rota, vê o aviso, desliga e ele some, liga e ele volta.
- vitest: `tests/js/cv-rede-e-atencao.test.tsx`.
