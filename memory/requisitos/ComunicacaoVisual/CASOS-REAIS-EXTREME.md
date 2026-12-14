---
id: requisitos-comunicacao-visual-casos-reais-extreme
module: ComunicacaoVisual
doc_type: casos_piloto
status: draft
last_review: 2026-12-07
owner: [W]
related_adrs: [0093, 0105, 0358]
related_docs:
  - QUALIFICACAO-PILOTO-2026-05-16.md
  - PLANO-MIGRACAO-6-SAUDAVEIS.md
  - BRIEFING.md
  - ../../research/clientes-legacy-officeimpresso/03-extreme-grafica/01-perfil.md
---

# Casos reais do piloto Extreme (CR-EXT-*)

> **Para quê:** a Extreme é a 1ª do ranking de piloto ([QUALIFICACAO-PILOTO](QUALIFICACAO-PILOTO-2026-05-16.md), score 19/25).
> Estes são os pedidos que ela faz no balcão, escritos como cenários de ponta a ponta e executados
> como teste em [`Modules/ComunicacaoVisual/Tests/Feature/CasosReaisExtremeTest.php`](../../../Modules/ComunicacaoVisual/Tests/Feature/CasosReaisExtremeTest.php)
> sobre uma **gráfica fictícia** ([`GraficaExtremeFicticiaSeeder`](../../../Modules/ComunicacaoVisual/Database/Seeders/GraficaExtremeFicticiaSeeder.php)).
>
> **LGPD e valores:** nenhum nome, documento, telefone ou endereço de cliente final; nenhum valor da
> Extreme. Todos os preços abaixo e no seeder são **fictícios e redondos**, escolhidos para a conta à
> mão fechar. Testes no tenant fictício 98, isolamento contra o 99 (ADR 0358). Nunca a empresa 4.

## De onde vem cada dado (e o que é estimado)

| Dado | Fonte | Real ou estimado |
|---|---|---|
| Gráfica industrial, PCP por máquina (Roland / Mimaki / HP Latex), 705 vendas/mês | [perfil 03-extreme](../../research/clientes-legacy-officeimpresso/03-extreme-grafica/01-perfil.md) §2-3 | real (contagem do banco legado) |
| 74% das vendas com 1 item, 25% com 2 a 5 | [_ANALISE-CROSS-CLIENTE](../../research/clientes-legacy-officeimpresso/_ANALISE-CROSS-CLIENTE.md) §3.5 | real |
| Prazo prometido formal ("Dt. Prometido") em 91% das vendas; faturamento datado em 93% | perfil §3 | real |
| Sem contrato recorrente (venda avulsa por OS); um cliente concentra metade da receita; inadimplência moderada | [financeiro 03-extreme](../../research/clientes-legacy-officeimpresso/03-extreme-grafica/03-financeiro-2026-05-11.md) flags | real (só as flags, sem valores) |
| Linha de produtos com letreiro/LED | registro do cliente ([QUALIFICACAO](QUALIFICACAO-PILOTO-2026-05-16.md) "nome sugere LED") | **estimado** |
| Tipos de serviço (banner em lona, adesivo impresso, recorte, placa ACM com instalação em altura) | agente [`comunicacao-visual-expert`](../../../.claude/agents/comunicacao-visual-expert.md) §processos | **estimado** — o legado não guarda o tipo do serviço por categoria |
| Medidas, quantidades, acabamentos (bainha, ilhós a cada 50 cm, emenda na bobina de 1,60 m, mínimo por peça, perda) | agente de domínio + regras do `OrcamentoCalculator` | **estimado** |
| Preços de material, acabamento, instalação e hora de máquina | — | **fictício** |

Pendente para virar "real": abrir o banco da Extreme com a skill `officeimpresso-financial-snapshot`
e listar os produtos mais vendidos por centro de trabalho (`VENDA_PRODUTO_CENTRO_TRABALHO`), sem
copiar nomes nem valores para o git.

## Catálogo da gráfica fictícia (seeder)

Materiais: lona frontlight 440g (bobina 1,60 m, solda 10/m) · lona backlight 510g (bobina 3,20 m) ·
vinil adesivo impresso (mínimo 0,25 m² por peça, perda 10%) · vinil de recorte · ACM 3mm (mínimo 0,50 m²).
Acabamentos: bainha (por metro) · ilhós (por unidade) · recorte (por m²) · aplicação (por m²) · estrutura (fixo).
Tipos de instalação: fachada em altura (NR-35, checklist EPI/ancoragem/permissão de trabalho) · vitrine no térreo.
Máquinas (postos do PCP, se o `Modules/Producao` estiver presente): eco-solvente, latex, plotter de recorte, router CNC.
Idempotente por empresa; recusa a empresa 4; em produção só com `autorizadoEmProducao: true` (ordem do [W]).

## Cenários

Caminho completo de cada pedido: **orçamento → aceite pelo link → OS → etapas → agenda/instalação → entrega → faturamento NF-e/NFS-e → cobrança.**
PR 1 = `claude/cv-bloqueadores-uso` (catálogo pela tela, cliente na calculadora, fechar OS) ·
PR 2 = `claude/cv-faturamento-os` (OS → venda com NF-e e NFS-e, atrás de flag) · PR 3 = `claude/extreme-pronta`
(prazo prometido, produtos do faturamento, checklist de ligar; o seed e os casos entraram no #12022).

| Id | Pedido no balcão | Medidas / material / acabamento | Resultado esperado (conta à mão) | Depende de |
|---|---|---|---|---|
| CR-EXT-00 | "Monta o cadastro da gráfica" | catálogo acima | 5 materiais, 5 acabamentos, 2 tipos de instalação; rodar de novo não duplica; 99 não recebe nada | PR 3 (seed); tela de materiais = PR 1 |
| CR-EXT-01 | "Banner de promoção 3×1 com ilhós" | lona 440g 3,00×1,00, bainha no perímetro, 16 ilhós | 150,00 + bainha 24,00 + ilhós 16,00 = **190,00** | roda agora |
| CR-EXT-02 | "Banner de fachada 5×3" | lona 440g 5,00×3,00, bainha, 32 ilhós | 750,00 + 48,00 + 32,00 + 1 emenda de 5 m (50,00) = **880,00** | roda agora |
| CR-EXT-03 | "50 adesivos 30×20 cm" | vinil impresso, peça abaixo do mínimo | 0,25 m² × 1,10 × 50 = 13,75 m² → **962,50**; área física 3,00 m² | roda agora |
| CR-EXT-04 | "Adesivo recortado na vitrine" | vinil de recorte 2,00×0,80, recorte + aplicação | 96,00 + 24,00 + 32,00 = **152,00** | roda agora |
| CR-EXT-05 | "Placa de fachada em ACM, instalada no alto" | ACM 4,00×1,00, estrutura, instalação 600 | **1.700,00**; aceite pelo link cria a OS em `arte`; equipe de 2 + veículo agendada; mesma equipe na mesma manhã é recusada; 99 não agenda a OS da 98 | roda agora |
| CR-EXT-06 | Pedido do cliente recorrente com 3 itens | banner 3×1, vitrine 2×0,80, placa ACM 1,00×0,50, entrega 50 | 190 + 152 + 100 + 50 = **492,00**; OS com os 3 itens na ordem | roda agora |
| CR-EXT-07 | "Troca para lona backlight" pelo link | ajuste → refazer → aceitar | volta a rascunho, sem OS; refeito com backlight = **240,00**; link antigo não decide mais | roda agora |
| CR-EXT-08 | "Preciso para dia 14" | prazo prometido no orçamento → OS | OS com `data_prazo`; o orçamento de 400,00 continua 400,00 | roda agora (PR 3, UC-CVPRZ-01/02) |
| CR-EXT-09 | Orçamento com o cliente cadastrado | cliente da 98; cliente da 99 | cliente da 99 → 422; da 98 grava e o aceite cria a OS | roda agora pela API; campo na calculadora = PR 1 |
| CR-EXT-10 | "Instalou, fecha a OS" | conclusão da instalação | OS sai das abertas (`concluida`) | **skip**: conclusão pelo fluxo de etapas, de outra sessão (o PR 1 fecha por botão, não ao concluir a instalação) |
| CR-EXT-11 | "Fatura a placa instalada" | placa = NF-e (mercadoria) · instalação = NFS-e (LC 116 item 24.01) | venda do core de 1.400,00: linha do produto de material 800,00 + linha do produto de serviço 600,00, natureza fiscal dos dois **pendente** do contador | roda agora (PR 3), com a OS concluída por fixture |
| CR-EXT-12 | "Cobra o cliente recorrente" | venda faturada | venda de 150,00 a receber do cliente e título a receber no Financeiro | roda agora (PR 3), com a OS concluída por fixture |

## Como usar no piloto real

1. Rodar os testes: lane MySQL `verticais-pest`. Desde o PR 3 (2026-12-07) só o CR-EXT-10 fica `skip`, à espera da conclusão da OS pelo fluxo de etapas. CR-EXT-11/12 põem a OS em `concluida` por fixture e provam só o faturamento.
2. Ambiente de demonstração (staging): `GraficaExtremeFicticiaSeeder::run(<biz de staging>)`.
3. Empresa real do piloto: só por ordem do [W], com `autorizadoEmProducao: true`, e depois a gráfica ajusta os preços pela tela de materiais (PR 1).
