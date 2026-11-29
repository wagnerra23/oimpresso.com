# 03 — Plano de gestão de risco (ISO 14971)

> Documento do sistema de qualidade · versão 0.1 · status: rascunho · dono: [W] · fonte: ADR 0458 (D2,
> D5, D8, D9, D11).

## 1. Escopo

Todo o ciclo de vida do núcleo regulado (`Core/` + `Resources/js/Regulado/`) e do uso dele pelo médico,
desde o modo pesquisa até o modo produção e a vigilância pós-mercado. A IA da etapa 2 (D10) tem plano
próprio.

## 2. Responsabilidades

| Papel | Quem |
| --- | --- |
| Dono do plano e aceitação do risco residual | [W] |
| Revisão clínica dos perigos | reumatologista do estudo (D9) — [A DEFINIR] |
| Revisão regulatória | consultoria — [A DEFINIR COM A CONSULTORIA] |
| Execução da análise | time de desenvolvimento |

## 3. Critério de aceitabilidade de risco

**[A DEFINIR COM A CONSULTORIA]**: escalas de probabilidade e severidade, matriz e regra de aceitação.

Princípio já decidido: o risco deve ser reduzido tanto quanto possível com controles de projeto antes de
recorrer a avisos. Severidade de referência: a fibromialgia em si não é grave; o perigo é atribuir à
fibromialgia uma dor que é outra doença.

## 4. Processo

1. **Identificar perigos** a partir do uso pretendido (01), das falhas de software, do uso indevido e
   dos limites científicos do critério.
2. **Estimar** probabilidade e severidade de cada situação perigosa.
3. **Avaliar** contra o critério da seção 3.
4. **Controlar**, nesta ordem: segurança por projeto (núcleo puro, confirmação item a item, recusa de
   modo sem condição); medida de proteção (teste de arquitetura, suíte de referência, gate de CI);
   informação (tela, instruções de uso).
5. **Verificar** cada controle: todo controle aponta para um requisito de software e um teste.
6. **Avaliar o risco residual** individual e geral; [W] aceita ou não.
7. **Relatório de risco** por versão liberada (a criar).

A análise inicial está em [04-analise-de-risco.md](04-analise-de-risco.md); o formato estruturado
(`PERIGO-NN → causa → controle → RQ-SW-*`) vai para `qms/risco/analise.yml` quando houver código.

## 5. Revisão

- **A cada mudança T1–T4** (envelope, 06): o registro CR-DFIB responde "algum perigo mudou? algum
  controle foi afetado?". T1/T2 sem impacto anotam isso; T3/T4 refazem a análise do que mudou.
- **A cada versão liberada:** relatório de risco atualizado.
- **Com dados de pós-mercado:** taxa e motivo de discordância do médico (D8), reclamações e
  tecnovigilância alimentam a análise. Limiar que dispara revisão: [A DEFINIR COM A CONSULTORIA].
- **Com o estudo de validação (D9):** os números medidos substituem os de literatura nos limites.

## 6. Entradas de informação de produção

Registro auditável (D8): hash da entrada, saída, versão do núcleo, commit, decisão do médico e motivo da
discordância. Base legal para uso desses dados como fabricante: [A DEFINIR COM A CONSULTORIA].
