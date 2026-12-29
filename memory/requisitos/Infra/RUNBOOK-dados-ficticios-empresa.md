---
title: "RUNBOOK — Dados fictícios para teste na empresa 1 (depois da mudança para a 247)"
owner: W
status: rascunho
last_validated: "2026-12-28"
validado_ponta_a_ponta: false
related_adrs: [0093-multi-tenant-isolation-tier-0, 0358-doutrina-de-teste-tenant-98-supersede-0101]
---

# RUNBOOK — Dados fictícios para teste na empresa 1

> **Nunca rodou em produção.** Testado só com as empresas fictícias 98 e 99. A empresa 1 segue recusada até a
> mudança 1 → 247 (`empresa:migrar`) estar gravada no banco.

`php artisan empresa:dados-ficticios {empresa}` cria uma carga única: clientes, fornecedores, produtos com estoque,
vendas pagas e a receber, ordens de serviço e contas a pagar. Sem `--gravar` só mostra o que faria.

## Quando a empresa é aceita

- É a empresa de teste (`app.test_business_id`) e não está em `app.protected_business_ids`; **ou**
- existe mudança gravada **a partir** dela, não desfeita, e nada de antes da mudança sobrou nela.

Mesmo aceita, a carga para se algo puder sair de verdade: NF-e ou NFS-e em produção, emissão automática ligada,
credencial de banco em produção, canal de atendimento ativo, régua de cobrança ou envio ao emitir ligado. A trava só
olha na hora da carga. Religar um desses depois faz um teste virar nota ou cobrança real.

## No dia

1. Gravar a mudança 1 → 247 e fazer o que o próprio `empresa:migrar` avisa sobre `OPERATOR_BUSINESS_ID` e
   `SUPPORT_EXCLUDED_BUSINESS_IDS`.
2. Deixar um usuário ativo na empresa 1.
3. Rodar a prévia e resolver cada linha "Impede": `php artisan empresa:dados-ficticios 1`
4. Gravar: `php artisan empresa:dados-ficticios 1 --gravar=1`

## Como reconhecer e apagar

- Nomes começam com `[TESTE]`; os códigos começam com `DADO-TESTE-`. Nenhum contato tem documento ou e-mail, e o
  telefone é `(00) 00000-0000`.
- Prévia: `php artisan empresa:dados-ficticios 1 --limpar`. Apagar: a mesma linha com `--gravar=1`.
- Se algo criado à mão usa um registro fictício, a limpeza para sem apagar nada e diz a tabela.
- Ficam na empresa: loja, unidade, modelos de recibo, "Consumidor final" e situações de OS.

⚠️ **Limpe antes de desfazer a mudança** (`empresa:migrar --voltar`). Desfeita a mudança, a empresa 1 volta a ter dado
real e este comando passa a recusar também a limpeza.

## Provas

`tests/Feature/Domain/DadosFicticios/DadosFicticiosCommandTest.php` (lane `domain-pest`): trava, isolamento, total da
venda e estoque por duas contas, título igual ao que o Financeiro gera, limpeza.
