---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — ComunicacaoVisual · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 90 |
| CU no SDD | 10 |
| Telas (.tsx) | 23 |
| Telas com `casos.md` | 23 |
| UC declarados | 634 |
| UC com teste que os cita | 634 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-COMVIS-085` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Guardar o material para a OS aprovada — **P1** |
| `US-COMVIS-086` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Metro real da bobina, dividido entre as OS — **P1** |
| `US-COMVIS-088` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Uma empresa não vê nem altera orçamento, OS e produção de ou |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-COMVIS-006 | `desconhecido` | Tabela tributária CNAE 1813-0/01 (CFOP/CSOSN/NCM padrão) — **P0** |
| US-COMVIS-009 | `desconhecido` | NFe automática a partir de boleto pago — **P0** (já entregue no núcleo) |
| US-COMVIS-010 | `desconhecido` | Provador de orçamento online (formulário web público) — **P2** |
| US-COMVIS-011 | `desconhecido` | Comissão por OS (vendedor + instalador) — **P1** |
| US-COMVIS-012 | `desconhecido` | DAM básico — cliente envia arquivo print-ready — **P2** |
| US-COMVIS-013 | `desconhecido` | Bulk update preço material via Jana — **P2** |
| US-COMVIS-014 | `desconhecido` | Dashboard "Larissa pergunta no chat às 22h" — **P2** |
| US-COMVIS-015 | `desconhecido` | Cadastro de máquina com tinta/CMYK consumption tracking — **P2** |
| US-COMVIS-016 | `desconhecido` | CT-e/MDF-e pra entrega — **P3** |
| US-COMVIS-017 | `desconhecido` | Importação massiva de clientes/produtos do legacy OfficeImpresso — **P0** |
| US-COMVIS-018 | `desconhecido` | Loja whitelabel pra catálogo público — **P3** |
| US-COMVIS-019 | `desconhecido` | Item do orçamento guarda o custo do material no dia (UC-FLX-33) — **P1** |
| US-COMVIS-024 | `desconhecido` | Funções da gráfica ligadas por empresa — **P1** |
| US-COMVIS-025 | `desconhecido` | Remarcar, cancelar e "não deu para instalar" — **P0** |
| US-COMVIS-026 | `desconhecido` | Cancelar a OS com a produção começada — **P0** |
| US-COMVIS-028 | `desconhecido` | Entrega em partes com etiqueta por volume — **P1** |
| US-COMVIS-029 | `desconhecido` | Pendências antes de instalar — **P1** |
| US-COMVIS-032 | `desconhecido` | Regras de preço da gráfica — **P0** |
| US-COMVIS-033 | `desconhecido` | Modelo de produto composto — **P1** |
| US-COMVIS-034 | `desconhecido` | Garantia por material — **P2** |
| US-COMVIS-035 | `desconhecido` | Esperar o cliente e contar alteração de arte — **P1** |
| US-COMVIS-036 | `desconhecido` | Retalho guardado — **P2** |
| US-COMVIS-037 | `desconhecido` | Peça do cliente — **P1** |
| US-COMVIS-038 | `desconhecido` | Conferir a arte antes de imprimir — **P1** |
| US-COMVIS-040 | `desconhecido` | Refugo, lote e números do mês — **P1** |
| US-COMVIS-041 | `desconhecido` | Compra somando as OS — **P1** |
| US-COMVIS-042 | `desconhecido` | Rota do dia — **P2** |
| US-COMVIS-043 | `desconhecido` | Combinado com o cliente — **P1** |
| US-COMVIS-044 | `desconhecido` | Duas aprovações no orçamento grande — **P1** |
| US-COMVIS-045 | `desconhecido` | Dado variável — **P2** |
| US-COMVIS-046 | `desconhecido` | Faturar por entrega — **P1** |
| US-COMVIS-047 | `desconhecido` | Manutenção segura a máquina — **P2** |
| US-COMVIS-048 | `desconhecido` | Laudo de qualidade — **P2** |
| US-COMVIS-049 | `desconhecido` | Link de andamento — **P1** |
| US-COMVIS-050 | `desconhecido` | Lucro por cliente, vendedor e tipo de trabalho — **P2** |
| US-COMVIS-051 | `desconhecido` | Meta da equipe e comissão do supervisor — **P2** |
| US-COMVIS-052 | `desconhecido` | Empenho do governo com saldo — **P2** |
| US-COMVIS-054 | `desconhecido` | Produzir em outra unidade — **P2** |
| US-COMVIS-055 | `desconhecido` | Limite do cliente no pedido — **P2** |
| US-COMVIS-056 | `desconhecido` | Ritmo da máquina aprendido — **P2** |
| US-COMVIS-057 | `desconhecido` | Avisos do dia — **P2** |
| US-COMVIS-058 | `desconhecido` | Juntar o mesmo material — **P2** |
| US-COMVIS-059 | `desconhecido` | Preço de trabalho parecido e texto de retorno — **P2** |
| US-COMVIS-060 | `desconhecido` | IA revisa o texto da arte — **P2** |
| US-COMVIS-061 | `desconhecido` | IA lê o pedido do cliente — **P2** |
| US-COMVIS-066 | `desconhecido` | Preço de letra caixa, estrutura, luminoso e veículo — **P0** |
| US-COMVIS-067 | `desconhecido` | Proposta com opções e o que fica por conta do cliente — **P1** |
| US-COMVIS-068 | `desconhecido` | Envelopamento de veículo — **P1** |
| US-COMVIS-081 | `desconhecido` | Sinal recebido e saldo a cobrar da OS — **P1** |
| US-COMVIS-082 | `desconhecido` | Arte aprovada e sinal pago antes de produzir — **P1** |
| US-COMVIS-083 | `desconhecido` | A OS tira do estoque o material que usou — **P1** |
| US-COMVIS-084 | `desconhecido` | Venda da OS por empresa, com comissão, parcelas e cancelamento — **P1** |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-CV-01 | Index | 🧪 aguarda veredito da lane |
| UC-CV-02 | Index | 🧪 aguarda veredito da lane |
| UC-CV-03 | Index | 🧪 aguarda veredito da lane |
| UC-CV-04 | Index | 🧪 aguarda veredito da lane |
| UC-CV-05 | Index | 🧪 aguarda veredito da lane |
| UC-CV-06 | Index | 🧪 aguarda veredito da lane |
| UC-CV-07 | Index | 🧪 aguarda veredito da lane |
| UC-CV-08 | Index | 🧪 aguarda veredito da lane |
| UC-CV-09 | Index | 🧪 aguarda veredito da lane |
| UC-CV-10 | Index | 🧪 aguarda veredito da lane |
| UC-CV-11 | Index | 🧪 aguarda veredito da lane |
| UC-CV-12 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVACB-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVACE-01 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACE-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVACE-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVACE-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVACEP-01 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-02 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-03 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-04 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-05 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-06 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-07 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-08 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-09 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-10 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-11 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-12 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-13 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-14 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-15 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVACEP-16 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVAG-01 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-02 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-03 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-04 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-05 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-06 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-07 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-08 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-09 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-10 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-11 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-12 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAG-13 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVAND-01 | AndamentoPublico | 🧪 aguarda veredito da lane |
| UC-CVAND-02 | AndamentoPublico | 🧪 aguarda veredito da lane |
| UC-CVAND-03 | AndamentoPublico | 🧪 aguarda veredito da lane |
| UC-CVAPT-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVAPT-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVAPT-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVAPT-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVAPT-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVAPT-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVARQ-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVATE-01 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-02 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-03 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-04 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-05 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-06 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-07 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-08 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-09 | Frota | 🧪 aguarda veredito da lane |
| UC-CVATE-10 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-11 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-12 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-13 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-14 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-15 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-16 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVATE-17 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVAUT-01 | Painel | 🧪 aguarda veredito da lane |
| UC-CVAUT-02 | Painel | 🧪 aguarda veredito da lane |
| UC-CVAUT-03 | Painel | 🧪 aguarda veredito da lane |
| UC-CVAUT-04 | Painel | 🧪 aguarda veredito da lane |
| UC-CVAUT-05 | Painel | 🧪 aguarda veredito da lane |
| UC-CVAUT-06 | Painel | 🧪 aguarda veredito da lane |
| UC-CVAUT-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVAUT-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVBOB-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBOB-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBOB-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBOB-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBOB-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBOB-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBOB-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBOB-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-10 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVBXA-11 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVCAT-01 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVCAT-02 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVCAT-03 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVCAT-04 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVCAT-05 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVCEL-01 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-02 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-03 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-04 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-05 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-06 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-07 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-08 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-09 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-10 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCEL-13 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVCLI-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVCLI-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVCLI-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVDIA-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVDIA-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVDIA-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVDIA-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVDIA-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVDIA-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVDIA-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVDIA-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVDIA-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVDIA-10 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVEMP-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVEMP-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVEMP-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVEMP-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVENV-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVENV-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVENV-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVENV-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVENV-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVENV-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVENV-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVENV-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVENV-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVENV-10 | Index | 🧪 aguarda veredito da lane |
| UC-CVENV-11 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFAC-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-10 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-11 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-12 | AceitePublico | 🧪 aguarda veredito da lane |
| UC-CVFAC-13 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-14 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-15 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-16 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-17 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-18 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAC-19 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVFAT-10 | Index | 🧪 aguarda veredito da lane |
| UC-CVFATP-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVFATP-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVFATP-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVFEC-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFEC-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFEC-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFEC-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFEC-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFEC-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFEC-07 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVFEC-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFEC-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFEC-10 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-07 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVFIC-08 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVFIC-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-10 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-11 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-12 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-13 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-14 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-15 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-16 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVFIC-17 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-18 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFIC-19 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVFPE-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFPE-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFPE-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFPE-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVFPE-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVGER-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVHIG-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVHIG-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVHIG-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVHIG-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVHIG-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVHIG-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVIA-01 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-02 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-03 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-04 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-05 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-06 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-07 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-08 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-09 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-10 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-11 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVIA-12 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVINST-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-10 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-11 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-12 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-13 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-14 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-15 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-16 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-17 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-18 | Index | 🧪 aguarda veredito da lane |
| UC-CVINST-19 | Index | 🧪 aguarda veredito da lane |
| UC-CVJOR-01 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVJOR-02 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVJOR-03 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVJOR-04 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVJOR-05 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVJOR-06 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVLIB-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVLIB-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVLIB-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVLIB-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVLIB-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVLIB-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVLIB-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMAN-01 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-02 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-03 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-04 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-05 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-06 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-07 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-08 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-09 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-10 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-11 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-12 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-13 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-14 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-15 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-16 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-17 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-18 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-19 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAN-20 | Manutencao | 🧪 aguarda veredito da lane |
| UC-CVMAT-01 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-02 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-03 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-04 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-05 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-06 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-07 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-08 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMAT-09 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMENU-01 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVMENU-02 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVMENU-03 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVMGR-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMGR-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMGR-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMGR-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMGR-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMGR-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMGR-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMRG-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVMRG-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVMUD-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-10 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-11 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-12 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-13 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-14 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVMUD-15 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-16 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-17 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-18 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-19 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-20 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-21 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-22 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-23 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-24 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-25 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-26 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-27 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-28 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-29 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVMUD-30 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVNUM-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVNUM-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-10 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-11 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-12 | Index | 🧪 aguarda veredito da lane |
| UC-CVOS-13 | Index | 🧪 aguarda veredito da lane |
| UC-CVOSF-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSF-10 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVOSL-01 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-02 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-03 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-04 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-05 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-06 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVOSL-07 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVPAC-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPAC-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPAC-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVPDF-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPDF-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPED-01 | PedidoPublico | 🧪 aguarda veredito da lane |
| UC-CVPED-02 | PedidoPublico | 🧪 aguarda veredito da lane |
| UC-CVPED-03 | PedidoPublico | 🧪 aguarda veredito da lane |
| UC-CVPED-04 | PedidoPublico | 🧪 aguarda veredito da lane |
| UC-CVPED-05 | PedidoPublico | 🧪 aguarda veredito da lane |
| UC-CVPNL-01 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-02 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-03 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-04 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-05 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-06 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-07 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-08 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-09 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-10 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-11 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-12 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-13 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-14 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-15 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-16 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-17 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-18 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-19 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-20 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-21 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-22 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-23 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-24 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPNL-25 | Painel | 🧪 aguarda veredito da lane |
| UC-CVPOS-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPOS-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPOS-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVPOS-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVPOS-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRC-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRC-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRC-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRC-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRC-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRZ-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRZ-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVPRZ-03 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVPRZ-04 | Ordens | 🧪 aguarda veredito da lane |
| UC-CVPRZ-05 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVPTO-01 | Pontos | 🧪 aguarda veredito da lane |
| UC-CVPTO-02 | Pontos | 🧪 aguarda veredito da lane |
| UC-CVPTO-03 | LinkPublico | 🧪 aguarda veredito da lane |
| UC-CVPTO-04 | Pontos | 🧪 aguarda veredito da lane |
| UC-CVPTO-05 | Pontos | 🧪 aguarda veredito da lane |
| UC-CVPTO-06 | Pontos | 🧪 aguarda veredito da lane |
| UC-CVPTO-07 | Pontos | 🧪 aguarda veredito da lane |
| UC-CVPTO-08 | Pontos | 🧪 aguarda veredito da lane |
| UC-CVPTO-09 | Pontos | 🧪 aguarda veredito da lane |
| UC-CVRED-01 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-02 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-03 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-04 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-05 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-06 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-07 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-08 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-09 | LinkPublico | 🧪 aguarda veredito da lane |
| UC-CVRED-10 | LinkPublico | 🧪 aguarda veredito da lane |
| UC-CVRED-11 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-12 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-13 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-14 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-15 | Rede | 🧪 aguarda veredito da lane |
| UC-CVRED-16 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-17 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-18 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-19 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-20 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-21 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVRED-22 | Campanha | 🧪 aguarda veredito da lane |
| UC-CVREG-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-10 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-11 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-12 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-13 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-14 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-15 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-16 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-17 | Index | 🧪 aguarda veredito da lane |
| UC-CVREG-21 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVREG-22 | Materiais | 🧪 aguarda veredito da lane |
| UC-CVREG-23 | Index | 🧪 aguarda veredito da lane |
| UC-CVRES-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVRES-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVRES-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVRES-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVRES-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVRES-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVRES-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVROB-01 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-02 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-03 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-04 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-05 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-06 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-07 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-08 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-09 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-10 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-11 | Robo | 🧪 aguarda veredito da lane |
| UC-CVROB-12 | Robo | 🧪 aguarda veredito da lane |
| UC-CVRUA-01 | Dia | 🧪 aguarda veredito da lane |
| UC-CVRUA-02 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-03 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-04 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-05 | Dia | 🧪 aguarda veredito da lane |
| UC-CVRUA-06 | Dia | 🧪 aguarda veredito da lane |
| UC-CVRUA-07 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-08 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-09 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-10 | Dia | 🧪 aguarda veredito da lane |
| UC-CVRUA-11 | ExtraPublico | 🧪 aguarda veredito da lane |
| UC-CVRUA-12 | Dia | 🧪 aguarda veredito da lane |
| UC-CVRUA-13 | Dia | 🧪 aguarda veredito da lane |
| UC-CVRUA-14 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-15 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-16 | Dia | 🧪 aguarda veredito da lane |
| UC-CVRUA-17 | ExtraPublico | 🧪 aguarda veredito da lane |
| UC-CVRUA-18 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVRUA-19 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-20 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-21 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-22 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-23 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-24 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-25 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-26 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVRUA-27 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-28 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-29 | Dia | 🧪 aguarda veredito da lane |
| UC-CVRUA-30 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVRUA-31 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-32 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-33 | Agenda | 🧪 aguarda veredito da lane |
| UC-CVRUA-34 | Instalacao | 🧪 aguarda veredito da lane |
| UC-CVRUA-35 | ExtraPublico | 🧪 aguarda veredito da lane |
| UC-CVSAL-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-07 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-08 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-09 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-10 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-11 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-12 | Index | 🧪 aguarda veredito da lane |
| UC-CVSAL-13 | Index | 🧪 aguarda veredito da lane |
| UC-CVSDO-01 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-02 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-03 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-04 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-05 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-06 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-07 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-10 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-11 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-12 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-13 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-14 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-15 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSDO-16 | Ordem | 🧪 aguarda veredito da lane |
| UC-CVSIM-01 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVSIM-02 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVSIM-03 | Atencao | 🧪 aguarda veredito da lane |
| UC-CVTER-01 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-02 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-03 | LinkPublico | 🧪 aguarda veredito da lane |
| UC-CVTER-04 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-05 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-06 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-07 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-08 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-09 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-10 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-11 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTER-12 | Terceirizados | 🧪 aguarda veredito da lane |
| UC-CVTIPO-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVTIPO-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVTIPO-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVTIPO-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVTIPO-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVVER-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVVER-02 | Index | 🧪 aguarda veredito da lane |
| UC-CVVER-03 | Index | 🧪 aguarda veredito da lane |
| UC-CVVER-04 | Index | 🧪 aguarda veredito da lane |
| UC-CVVER-05 | Index | 🧪 aguarda veredito da lane |
| UC-CVVER-06 | Index | 🧪 aguarda veredito da lane |
| UC-CVVIS-01 | Visitas | 🧪 aguarda veredito da lane |
| UC-CVVIS-02 | Visitas | 🧪 aguarda veredito da lane |
| UC-CVVIS-03 | Visitas | 🧪 aguarda veredito da lane |
| UC-CVVIS-04 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-05 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-06 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-07 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-08 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-09 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-10 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-11 | Visitas | 🧪 aguarda veredito da lane |
| UC-CVVIS-12 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-13 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-14 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-15 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-16 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-17 | Visitas | 🧪 aguarda veredito da lane |
| UC-CVVIS-18 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-19 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-20 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-21 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-22 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-23 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-24 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-25 | Visitas | 🧪 aguarda veredito da lane |
| UC-CVVIS-26 | Visita | 🧪 aguarda veredito da lane |
| UC-CVVIS-27 | Visita | 🧪 aguarda veredito da lane |
| UC-FLX-01 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-03 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-21 | Agenda | 🧪 aguarda veredito da lane |
| UC-JUNICA-32 | Ordem | 🧪 aguarda veredito da lane |
| UC-JUNICA-34 | Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-36 | Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-37 | Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-38 | Ordem | 🧪 aguarda veredito da lane |
| UC-MOTOR-300 | Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-308 | Index | 🧪 aguarda veredito da lane |
| UC-NFSEM-08 | Ordem | 🧪 aguarda veredito da lane |
| UC-PCV-25 | Agenda | 🧪 aguarda veredito da lane |
| UC-SHELL-09 | Ordem | 🧪 aguarda veredito da lane |
| UC-V443 | Materiais | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
