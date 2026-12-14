---
date: "2026-12-14"
hour: "09:50 BRT"
topic: "Agendador de produção rodava só em minutos alternados: causa, conserto e lista do que não rodou"
authors: ["C"]
related_adrs: ["0062-separacao-runtime-hostinger-ct100"]
---
# Agendador rodava só em minutos alternados

## TL;DR

Os workers de fila seguravam a trava do cron e o agendador só rodava em minutos alternados. Backup, cobrança, financeiro e fiscal perderam dias. O conserto solta a trava; a recuperação e o vigia vêm em PR separado.

## Causa, com medida

O cron do hPanel chama o `schedule:run` todo minuto, dentro de `flock -w 1`. Os workers em segundo plano herdavam a trava e viviam até 55 segundos, então a chamada do minuto seguinte desistia. Às 12:31:05 UTC não havia `schedule:run` vivo e 24 processos de fila seguravam a trava; ela só soltou às 12:31:47. Na amostra das 12:29 às 12:43 UTC o cron foi chamado em todos os minutos e o `schedule:run` só rodou nos pares.

Desde quando: a série `channel_health_snapshots` começa em 19/06/2026 já abaixo do normal (cerca de 185 rodadas por dia de 288), caiu para cerca de 150 em setembro e está na metade exata desde mais ou menos 08/10. Antes de 19/06 não há medida.

Receita completa: [deploy-recovery-patterns §13](../reference/deploy-recovery-patterns.md).

## Rotinas que deixaram de rodar (14/11 a 14/12)

Método: para cada dia, o horário marcado cai ou não num minuto em que o agendador rodou (pela paridade da série de 5 em 5 minutos). Conferido contra o log do backup: 12 de 12 dias bateram. É reconstrução, não registro direto, salvo no backup.

| Rotina | Horário | Rodou | Última vez | Dias seguidos perdidos |
|---|---|---|---|---|
| `backup:run` | 01:30 | 12 de 31 | 12/12 | 2 (e 11 seguidos de 18 a 28/11) |
| `backup:monitor` | 09:00 | 9 de 31 | 10/12 | 4 |
| `fiscal:cert-health-check` | 06:30 | 6 de 31 | 08/12 | 6 |
| `nfebrasil:dist-dfe-puxar` | 06:15 | 26 de 31 | quase todo dia | 0 |
| `financeiro:regua-cobranca` | 09:00 | 9 de 31 | 10/12 | 4 |
| `pos:autoSendPaymentReminder` | 08:00 | 9 de 31 | 08/12 | 6 |
| `rb:generate-invoices` | 03:00 | 8 de 31 | 14/12 | 0 |
| `paymentgateway:emit-trial-expired` | 08:00 | 9 de 31 | 08/12 | 6 |
| `pos:generateSubscriptionInvoices` | 23:30 | 13 de 30 | 13/12 | 0 |
| `paymentgateway:inter-importar-recebimentos` e extrato bancário | 07:00 | 6 de 31 | 03/12 | 11 |
| `forja:motor:ciclo` | 05:30 | 5 de 31 | 04/12 | 10 |
| `forja:motor:resumo` | 06:00 | 6 de 31 | 08/12 | 6 |
| Saúde das tarefas, cálculo de dados do Jurídico, saúde do Superadmin | 06:20 | 5 de 31 | 08/12 | 6 |
| Requisição por estoque mínimo, smoke de vendas, arquivos | 06:30 | 6 de 31 | 08/12 | 6 |
| Lembretes da Fisio | 08:30 | 12 de 31 | 10/12 | 4 |
| Lembretes de direitos e prazos do Jurídico | 09:00 | 9 de 31 | 10/12 | 4 |
| Avisos das Associações | 09:10 | 11 de 31 | 10/12 | 4 |
| Pesquisa de entrega e régua de relacionamento | 10:00 | 11 de 30 | 13/12 | 0 |
| Vencimento de créditos de devolução | 02:10 | 9 de 31 | 14/12 | 0 |
| WooCommerce (primeira rodada do dia) | 01:00 | 13 de 31 | 12/12 | 2 |
| Ciclo diário da governança | 06:50 | 5 de 31 | 03/12 | 11 |
| Semanais de domingo (06:00, 06:30 e 07:00) | domingo | 0 de 5 | nenhuma no período | 5 semanas |

`rb:cobrar-pix-automatico` (06:00) está desligada. `nfe:health` (06:07) e `jana:profile-distill` (04:50) não são medíveis por este método.

## O que muda depois do merge

As rotinas que enviam ou cobram (régua de cobrança, lembrete de pagamento, geração de faturas, lembretes) passam a rodar todo dia, e não em cerca de um terço dos dias. O [W] precisa saber disso antes de mergear.

## Pendente

- Backup: com o ok do [W], rodado à mão em 14/12 às 10:14 BRT; código 0 e arquivo íntegro. Segue sem cópia fora da Hostinger (DR-01 da auditoria de DR).
- Conferir em produção depois do deploy: cerca de 288 linhas por dia em `channel_health_snapshots`.
- Fora do escopo: `brief:generate` falha por falta de crédito na OpenAI; `jana:health-check`, `system-audit`, `governance:audit` e `seed-adrs` saem com código 1.
