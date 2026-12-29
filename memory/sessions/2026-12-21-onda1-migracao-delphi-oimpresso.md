---
date: "2026-12-21"
topic: "Primeira onda de migração Delphi → oimpresso: pagantes dos últimos 3 meses em três grupos"
authors: ["W", "C"]
outcomes:
  - "114 clientes pagaram mensalidade à WR2 entre 21/09 e 21/12/2026"
  - "Grupo a (já tem empresa no oimpresso, sem NF-e/boleto pesado): 7 · grupo b (sem chamado, sem NF-e pesada): 2 · grupo c (esperar): 105"
  - "78 dos 105 do grupo c esperam porque o uso dos módulos não pôde ser medido: não há cópia do banco deles no servidor da WR2"
  - "Só 7 das 36 cópias de banco medidas estão em dia (última venda depois de 21/09/2026)"
---

# Primeira onda de migração Delphi → oimpresso — 21/12/2026

Continuação de [2026-12-20-analise-suporte-whatsapp-clientes-delphi.md](2026-12-20-analise-suporte-whatsapp-clientes-delphi.md).
Os rótulos são os mesmos daquela análise: C01 a C41 são os clientes que apareceram nas conversas, e a
partir de C42 vêm os pagantes que não apareceram. A lista com os nomes ficou fora do repositório.
Feito só com consultas: nada foi gravado em banco nem enviado a cliente.

## Resumo executivo

- 114 clientes pagaram mensalidade à WR2 nos últimos 3 meses: 7 vão no grupo a, 2 no grupo b e 105 esperam (grupo c).
- 78 dos que esperam não tiveram o uso medido, por falta de cópia do banco deles. São os próximos a medir, e podem aumentar os grupos a e b.
- Só 7 das 36 cópias medidas estão em dia. O uso dos grupos a e b precisa ser conferido com o cliente antes de marcar data.

## De onde veio cada coluna

| Coluna | Fonte |
|---|---|
| Pagante | banco Delphi da WR2: mensalidade (plano 1.2.1) recebida entre 21/09 e 21/12/2026 |
| Conversas 90d | canal 11 do oimpresso, com a mesma ligação por telefone e nome da análise de suporte |
| Empresa no oimpresso | CNPJ do cliente igual ao de uma empresa do oimpresso |
| NF-e, NFC-e, NFS-e, boleto, orçamento, estoque | cópia do banco do cliente no servidor da WR2: notas emitidas, títulos com nosso número, orçamentos e movimentos de estoque nos 90 dias que terminam na última venda da cópia |
| Cópia até | mês da última venda na cópia. Se for antes de 2026-09, o uso medido é o daquela época, não o de agora |

O banco da WR2 não registra qual módulo cada cliente usa, e o log de licença do oimpresso só mostra que o
programa abriu. O uso por módulo só sai do banco do próprio cliente. Há cópia para 42 clientes no servidor
da WR2, e 36 delas casaram com um pagante pelo CNPJ. Para os outros 78 pagantes, o uso não foi medido.

## Regras dos grupos

- **a** — já tem empresa no oimpresso e, nos 90 dias medidos, emitiu menos de 30 NF-e, menos de 30 boletos e nenhuma NFS-e.
- **b** — não tem empresa no oimpresso, não apareceu em nenhuma conversa e cumpre o mesmo limite de NF-e, boleto e NFS-e.
- **c** — o resto, com o motivo. NFS-e conta como pesada porque a emissão passou para o portal nacional (ver a análise de suporte).

O limite de 30 notas em 90 dias (uma nota a cada três dias) separa quem usa NF-e de vez em quando de quem fatura por ela.

## Contagem

| Grupo | Clientes | Cópia em dia | Com empresa no oimpresso | Sem conversa nos 90 dias |
|---|---:|---:|---:|---:|
| a | 7 | 1 | 7 | 5 |
| b | 2 | 0 | 0 | 2 |
| c | 105 | 6 | 46 | 77 |
| **Total** | **114** | **7** | **53** | **84** |

Motivos do grupo c: uso não medido, sem cópia do banco (78) · NF-e pesada (23) · NFS-e (1, além das que têm NF-e pesada) · conversa de suporte nos 90 dias sem empresa no oimpresso (2) · cópia sem nenhum movimento (1).
Dos 78 não medidos, 27 já têm empresa no oimpresso e 59 não tiveram conversa: são os próximos a medir.

## Antes de migrar quem está nos grupos a e b

Só uma das 9 cópias está em dia. Conferir o uso atual com o cliente antes de marcar a data. No grupo a,
C122, C32, C124 e C109 quase não emitem nota no Delphi e usam sobretudo orçamento e estoque, que o
oimpresso já cobre: são os mais simples de levar.

## Lista

### Grupo a — já tem empresa no oimpresso, sem NF-e/boleto pesado (7)

| Cliente | Empresa no oimpresso | Conversas 90d | Cópia até | NF-e | NFC-e | NFS-e | Boleto | Orçam. | Estoque |
|---|---|---:|---|---:|---:|---:|---:|---:|---:|
| C102 | sim | 0 | 2026-01 | 0 | 0 | 0 | 0 | 0 | 11 |
| C122 | sim | 0 | 2025-11 | 0 | 0 | 0 | 0 | 231 | 20312 |
| C79 | sim | 0 | 2026-08 | 0 | 0 | 0 | 0 | 0 | 1 |
| C32 | sim | 1 | 2026-11 | 0 | 0 | 0 | 0 | 2321 | 11548 |
| C124 | sim | 0 | 2026-08 | 3 | 0 | 0 | 0 | 0 | 1185 |
| C109 | sim | 0 | 2026-03 | 10 | 0 | 0 | 0 | 1 | 379 |
| C24 | sim | 1 | 2025-10 | 13 | 0 | 0 | 0 | 0 | 8 |

### Grupo b — pagante sem chamado, sem NF-e pesada (2)

| Cliente | Empresa no oimpresso | Conversas 90d | Cópia até | NF-e | NFC-e | NFS-e | Boleto | Orçam. | Estoque |
|---|---|---:|---|---:|---:|---:|---:|---:|---:|
| C76 | não | 0 | 2025-11 | 0 | 1 | 0 | 0 | 17 | 1183 |
| C116 | não | 0 | 2025-10 | 8 | 0 | 0 | 0 | 0 | 642 |

### Grupo c — esperar (105)

| Cliente | Empresa no oimpresso | Conversas 90d | Cópia até | NF-e | NFC-e | NFS-e | Boleto | Orçam. | Estoque | Motivo de esperar |
|---|---|---:|---|---:|---:|---:|---:|---:|---:|---|
| C52 | sim | 0 | 2026-10 | 0 | 0 | 1252 | 0 | 0 | 9311 | usa NFS-e |
| C29 | sim | 1 | 2026-12 | 0 | 0 | 0 | 0 | 0 | 0 | cópia do banco sem movimento nos 90 dias: conferir qual banco o cliente usa |
| C33 | não | 1 | 2026-04 | 4 | 0 | 0 | 0 | 219 | 2517 | 1 conversa(s) de suporte nos 90 dias |
| C08 | não | 1 | 2025-10 | 20 | 0 | 0 | 0 | 127 | 1032 | 1 conversa(s) de suporte nos 90 dias |
| C125 | não | 0 | 2025-10 | 33 | 0 | 0 | 0 | 7 | 64 | usa NF-e (33 notas) |
| C121 | sim | 0 | 2025-10 | 41 | 0 | 0 | 0 | 0 | 1565 | usa NF-e (41 notas) |
| C97 | não | 0 | 2025-10 | 41 | 0 | 0 | 0 | 6 | 9 | usa NF-e (41 notas) |
| C92 | sim | 0 | 2026-05 | 46 | 0 | 0 | 0 | 80 | 923 | usa NF-e (46 notas) |
| C88 | sim | 0 | 2026-07 | 48 | 1 | 212 | 57 | 0 | 415 | usa NF-e (48 notas), boleto (57 títulos), NFS-e |
| C38 | sim | 1 | 2026-07 | 49 | 0 | 4 | 21 | 0 | 697 | usa NF-e (49 notas), NFS-e; 1 conversa(s) de suporte nos 90 dias |
| C83 | não | 0 | 2026-04 | 58 | 0 | 0 | 0 | 16 | 110 | usa NF-e (58 notas) |
| C35 | não | 1 | 2025-10 | 61 | 0 | 0 | 0 | 0 | 229 | usa NF-e (61 notas); 1 conversa(s) de suporte nos 90 dias |
| C30 | não | 1 | 2025-10 | 62 | 0 | 0 | 0 | 0 | 373 | usa NF-e (62 notas); 1 conversa(s) de suporte nos 90 dias |
| C111 | sim | 0 | 2025-10 | 70 | 0 | 0 | 0 | 0 | 1 | usa NF-e (70 notas) |
| C17 | sim | 1 | 2025-10 | 80 | 0 | 0 | 1 | 73 | 1903 | usa NF-e (80 notas); 1 conversa(s) de suporte nos 90 dias |
| C03 | sim | 1 | 2026-05 | 95 | 10 | 0 | 0 | 76 | 612 | usa NF-e (95 notas); 1 conversa(s) de suporte nos 90 dias |
| C58 | sim | 0 | 2025-10 | 103 | 0 | 27 | 0 | 126 | 2073 | usa NF-e (103 notas), NFS-e |
| C53 | não | 0 | 2025-10 | 114 | 0 | 0 | 0 | 0 | 8757 | usa NF-e (114 notas) |
| C60 | sim | 0 | 2026-10 | 126 | 0 | 0 | 100 | 0 | 1522 | usa NF-e (126 notas), boleto (100 títulos) |
| C108 | sim | 0 | 2026-03 | 159 | 0 | 215 | 0 | 259 | 2595 | usa NF-e (159 notas), NFS-e |
| C13 | sim | 1 | 2026-03 | 188 | 0 | 0 | 0 | 43 | 955 | usa NF-e (188 notas); 1 conversa(s) de suporte nos 90 dias |
| C112 | sim | 0 | 2025-10 | 234 | 0 | 0 | 0 | 137 | 3339 | usa NF-e (234 notas) |
| C72 | sim | 0 | 2026-10 | 255 | 0 | 0 | 96 | 0 | 1047 | usa NF-e (255 notas), boleto (96 títulos) |
| C70 | sim | 0 | 2026-11 | 332 | 39 | 1805 | 0 | 2 | 5141 | usa NF-e (332 notas), NFS-e |
| C67 | sim | 0 | 2026-11 | 509 | 0 | 0 | 0 | 0 | 0 | usa NF-e (509 notas) |
| C65 | sim | 0 | 2026-03 | 517 | 0 | 0 | 311 | 47 | 1332 | usa NF-e (517 notas), boleto (311 títulos) |
| C51 | sim | 0 | 2026-05 | 937 | 0 | 0 | 1060 | 138 | 7682 | usa NF-e (937 notas), boleto (1060 títulos) |
| C100 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C101 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C103 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C104 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C105 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C106 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C107 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C110 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C113 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C114 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C115 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C117 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C118 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C119 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C120 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C123 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C42 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C43 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C44 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C45 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C46 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C47 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C48 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C49 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C50 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C54 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C55 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C56 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C57 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C59 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C61 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C62 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C63 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C64 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C66 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C68 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C69 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C71 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C73 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C74 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C75 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C77 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C78 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C80 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C81 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C82 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C84 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C85 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C86 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C87 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C89 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C90 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C91 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C93 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C94 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C95 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C96 | não | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C98 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C99 | sim | 0 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C02 | sim | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C06 | sim | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C10 | sim | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C14 | sim | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C18 | sim | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C19 | não | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C20 | não | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C21 | não | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C23 | não | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C26 | não | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C28 | não | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C34 | sim | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C39 | sim | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C40 | não | 1 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C07 | não | 2 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C09 | sim | 2 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C11 | não | 2 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C12 | não | 2 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
| C15 | sim | 2 | sem cópia | — | — | — | — | — | — | uso não medido (sem cópia do banco) |
