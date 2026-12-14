-- Reconciliação SÓ-LEITURA das pontes entre módulos (auditoria 2026-12-11).
-- Conta órfãos, duplicados, divergência e vazamento entre empresas, por business_id.
-- Só SELECT. Nenhum valor em R$ sai daqui: só contagens.
-- Rodar no staging do CT 100 (oimpresso_staging). Em produção, só com aprovação [W] e
-- conexão somente-leitura.
-- Relatório: memory/sessions/2026-12-11-auditoria-integridade-pontes-entre-modulos.md

-- P1 · título duplicado para a mesma origem (UNIQUE uk_titulo_origem é inerte com parcela NULL)
SELECT 'P1_titulo_duplicado' AS chk, business_id, origem, COUNT(*) AS grupos
FROM (
  SELECT business_id, origem, origem_id
  FROM fin_titulos
  WHERE deleted_at IS NULL AND parcela_numero IS NULL AND origem IN ('venda','compra','caixa')
  GROUP BY business_id, origem, origem_id HAVING COUNT(*) > 1
) d GROUP BY business_id, origem;

-- P2 · venda/compra final sem título (só empresas que já usam o Financeiro)
SELECT 'P2_sem_titulo' AS chk, t.business_id, t.type, COUNT(*) AS n
FROM transactions t
WHERE t.type IN ('sell','purchase')
  AND ((t.type='sell' AND t.status='final') OR (t.type='purchase' AND t.status='received'))
  AND t.business_id IN (SELECT DISTINCT business_id FROM fin_titulos)
  AND t.created_at >= (SELECT MIN(created_at) FROM fin_titulos f WHERE f.business_id = t.business_id)
  AND NOT EXISTS (SELECT 1 FROM fin_titulos f WHERE f.business_id=t.business_id
                  AND f.origem = IF(t.type='sell','venda','compra') AND f.origem_id=t.id AND f.deleted_at IS NULL)
GROUP BY t.business_id, t.type;

-- P3 · valor do título diverge do total da venda/compra (título ativo, não cancelado)
SELECT 'P3_valor_diverge' AS chk, f.business_id, f.origem, COUNT(*) AS n
FROM fin_titulos f
JOIN transactions t ON t.id=f.origem_id AND t.business_id=f.business_id
WHERE f.deleted_at IS NULL AND f.origem IN ('venda','compra') AND f.parcela_numero IS NULL
  AND f.status <> 'cancelado' AND t.status NOT IN ('cancelled','draft')
  AND ROUND(f.valor_total,2) <> ROUND(t.final_total,2)
GROUP BY f.business_id, f.origem;

-- P4 · pagamento da venda/compra sem baixa no título (órfão do TransactionPaymentObserver)
SELECT 'P4_pagamento_sem_baixa' AS chk, tp.business_id, COUNT(*) AS n
FROM transaction_payments tp
JOIN fin_titulos f ON f.business_id=tp.business_id AND f.origem_id=tp.transaction_id
  AND f.origem IN ('venda','compra') AND f.deleted_at IS NULL
WHERE tp.amount > 0
  AND NOT EXISTS (SELECT 1 FROM fin_titulo_baixas b WHERE b.transaction_payment_id=tp.id)
GROUP BY tp.business_id;

-- P5 · título com baixa pela cobrança E pelo pagamento da venda (dupla contagem possível)
SELECT 'P5_baixa_dupla_via' AS chk, b.business_id, COUNT(DISTINCT b.titulo_id) AS titulos
FROM fin_titulo_baixas b
WHERE b.cobranca_id IS NOT NULL AND b.estorno_de_id IS NULL
  AND EXISTS (SELECT 1 FROM fin_titulo_baixas b2 WHERE b2.titulo_id=b.titulo_id
              AND b2.transaction_payment_id IS NOT NULL AND b2.estorno_de_id IS NULL)
GROUP BY b.business_id;

-- P6 · cobrança paga de título sem nenhuma baixa (baixa perdida no caminho CNAB)
SELECT 'P6_cobranca_paga_sem_baixa' AS chk, c.business_id, COUNT(*) AS n
FROM cobrancas c
WHERE c.status='paga' AND c.origem_type='fin_titulo'
  AND NOT EXISTS (SELECT 1 FROM fin_titulo_baixas b WHERE b.cobranca_id=c.id)
  AND NOT EXISTS (SELECT 1 FROM fin_pagamentos_sem_destino p WHERE p.cobranca_id=c.id)
GROUP BY c.business_id;

-- P7 · pagamento automático da cobrança lançado duas vezes na venda
SELECT 'P7_pg_cob_duplicado' AS chk, business_id, COUNT(*) AS grupos
FROM (SELECT business_id, transaction_no FROM transaction_payments
      WHERE transaction_no LIKE 'PG-COB-%' GROUP BY business_id, transaction_no HAVING COUNT(*)>1) d
GROUP BY business_id;

-- P8 · reserva de estoque ativa duplicada (corrida no ReservarEstoque, sem UNIQUE)
SELECT 'P8_reserva_duplicada' AS chk, business_id, COUNT(*) AS grupos
FROM (SELECT business_id, transaction_id, variation_id, location_id FROM stock_reservations
      WHERE status='active' AND transaction_id IS NOT NULL
      GROUP BY business_id, transaction_id, variation_id, location_id HAVING COUNT(*)>1) d
GROUP BY business_id;

-- P9 · reserva ativa em venda cancelada, ou vencida (job de expiração não agendado)
SELECT 'P9_reserva_presa' AS chk, r.business_id,
       SUM(t.status='cancelled') AS em_venda_cancelada,
       SUM(r.expires_at IS NOT NULL AND r.expires_at < NOW()) AS vencidas
FROM stock_reservations r
LEFT JOIN transactions t ON t.id=r.transaction_id
WHERE r.status='active'
GROUP BY r.business_id;

-- P10 · venda cancelada com título ainda aberto
SELECT 'P10_cancelada_titulo_aberto' AS chk, t.business_id, COUNT(*) AS n
FROM transactions t
JOIN fin_titulos f ON f.business_id=t.business_id AND f.origem='venda' AND f.origem_id=t.id AND f.deleted_at IS NULL
WHERE t.type='sell' AND t.status='cancelled' AND f.status NOT IN ('cancelado','quitado')
GROUP BY t.business_id;

-- P11 · NF-e cujo transaction_id não é venda da empresa (inclui fatura recorrente, que reusa a coluna)
SELECT 'P11_nfe_sem_venda' AS chk, n.business_id, COUNT(*) AS n,
       SUM(EXISTS (SELECT 1 FROM rb_invoices i WHERE i.id=n.transaction_id AND i.business_id=n.business_id)) AS bate_com_fatura
FROM nfe_emissoes n
WHERE n.transaction_id IS NOT NULL AND n.deleted_at IS NULL
  AND NOT EXISTS (SELECT 1 FROM transactions t WHERE t.id=n.transaction_id AND t.business_id=n.business_id AND t.type='sell')
GROUP BY n.business_id;

-- P12 · Tier 0: registro de um lado com business_id diferente do outro lado
SELECT 'P12_cross_tenant' AS chk, 'titulo_x_transacao' AS ponte, COUNT(*) AS n
FROM fin_titulos f JOIN transactions t ON t.id=f.origem_id
WHERE f.origem IN ('venda','compra') AND f.business_id<>t.business_id
UNION ALL
SELECT 'P12_cross_tenant','baixa_x_titulo', COUNT(*) FROM fin_titulo_baixas b JOIN fin_titulos f ON f.id=b.titulo_id WHERE b.business_id<>f.business_id
UNION ALL
SELECT 'P12_cross_tenant','baixa_x_pagamento', COUNT(*) FROM fin_titulo_baixas b JOIN transaction_payments tp ON tp.id=b.transaction_payment_id WHERE b.business_id<>tp.business_id
UNION ALL
SELECT 'P12_cross_tenant','baixa_x_cobranca', COUNT(*) FROM fin_titulo_baixas b JOIN cobrancas c ON c.id=b.cobranca_id WHERE b.business_id<>c.business_id
UNION ALL
SELECT 'P12_cross_tenant','reserva_x_venda', COUNT(*) FROM stock_reservations r JOIN transactions t ON t.id=r.transaction_id WHERE r.business_id<>t.business_id
UNION ALL
SELECT 'P12_cross_tenant','documento_x_venda', COUNT(*) FROM transaction_documents d JOIN transactions t ON t.id=d.transaction_id WHERE d.business_id<>t.business_id;
