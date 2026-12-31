---
id: requisitos-comunicacao-visual-casos-reais-extreme
module: ComunicacaoVisual
doc_type: casos_piloto
status: draft
last_review: 2026-12-21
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

## O que falta para a Extreme começar (2026-12-21)

A tela está pronta: cadastro de materiais, orçamento por m² na Venda V3, PDF, envio pelo WhatsApp do vendedor, venda e OS (US-SELL-087, prova na
empresa de teste 98). O que falta é dado, configuração e decisão. Nada abaixo foi feito em empresa real.

### 1. Dados que saem do Delphi

| # | Dado | Como entra | Situação |
|---|---|---|---|
| D1 | Clientes | `scripts/legacy-migration/` (contatos com `legacy_id`) | importador pronto; falta o dry-run no banco da Extreme |
| D2 | Produtos, tipo, unidade, preço e tabelas | `import-produtos.py`, `import-produto-tipos.py`, `import-tabelas-preco.py` | importadores prontos; o UC-MIG-01 está decidido: o tipo de origem do Delphi não é guardado (#12549) |
| D3 | Materiais: preço por m², mínimo por peça, perda, bobina, emenda | **não há importador** | o Catálogo pronto traz 10 materiais comuns: conferir preço e regra com os dela; o que faltar sai da lista de produtos vendidos por m² nos últimos 12 meses |
| D4 | Acabamentos e como cada um é cobrado | **não há importador** | o Catálogo pronto traz 8: conferir preço e cobrança (metro, unidade, m² ou fixo) |
| D5 | Máquinas e etapas | `VENDA_PRODUTO_CENTRO_TRABALHO` mostra quais centros são usados | virar postos e roteiros da Produção, à mão |
| D6 | Saldo de estoque em m² | `import-estoque.py` | contagem física no dia da virada; conferir se o Delphi guarda em m² ou em rolo |
| D7 | Títulos em aberto e vendas antigas | `import-financeiro.py`, `import-vendas.py` | importadores prontos; quanto do histórico trazer é decisão |

Antes de D1 a D7: acesso ao banco Firebird da Extreme (cópia recente) e um dry-run com a contagem de cada tabela.

### 2. Configuração da empresa

1. Criar a empresa e ligar no pacote: `comunicacao_visual_module` e `producao_module`.
2. Em Comunicação Visual › Materiais, **Montar catálogo pronto**: cria a unidade m², os materiais, os acabamentos e os produtos já ligados. Os preços são sugestão e precisam ser os da gráfica. Produto criado ali não controla estoque; se a gráfica controla, use os produtos do D2.
3. Material fora do catálogo: cadastrar e ligar ao **Produto da venda**, em m². Sem a ligação, a linha segue o preço do produto, sem mínimo nem perda.
4. Escolher o modelo de fluxo **gráfica** em Sistema › Fluxos e regras. Sem isso a venda aprovada não abre as OS sozinha (fica o botão na venda).
5. Cadastrar postos e roteiros e marcar um roteiro padrão. OS sem roteiro fica sem etapas.
6. Perfis: `comvis.material.manage` para quem mexe em preço; `sell.create`/`direct_sell.access` para o balcão; `producao.access` para a produção.
7. Casas decimais: 3 na quantidade (UC-V425).
8. Local de venda, série e certificado A1, para quando for emitir nota.

### 3. Decisões do [W]

| # | Decisão | Recomendação |
|---|---|---|
| W1 | A Extreme aceitou ser piloto? Não há registro de pedido dela | falar com ela antes de qualquer carga |
| W2 | Balcão pela Venda V3 ou pela calculadora da Comunicação Visual | Venda V3, porque já gera venda, OS, estoque e título; a calculadora fica para orçamento com instalação e aceite por link |
| W3 | Estoque baixa a área cobrada (com perda e mínimo) ou a área física | manter a cobrada: é a regra atual da V3 e cobre a sobra da bobina; no mínimo por peça ela baixa mais do que se usa |
| W4 | Quanto do histórico trazer | clientes, produtos e títulos em aberto; vendas antigas depois |
| W5 | Tipo de origem do Delphi no produto (#12549) | decidido em 2026-12-29: não guardar (#12549) |
| W6 | Data da virada e tempo com os dois sistemas ligados | começar por um vendedor e um tipo de serviço, 2 semanas em paralelo |
| W7 | Nota do trabalho impresso: NF-e, NFS-e ou as duas | decidido em 2026-12-28: vale o que ela já emite no Delphi (`extract-nfse.py` e `extract-regras-fiscais.py`); falta ler o banco dela |
