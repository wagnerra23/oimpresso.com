---
title: "RUNBOOK — Venda e implantação por empresa (/crm/negocios, /crm/vendas, /crm/implantacoes, /crm/migracao)"
module: Crm
tela: Crm/VendasAjustes/Index
owner: W
status: ativo
last_validated: "2026-12-24"
related_adrs:
  - '0441-funil-de-vendas-sai-da-depreciacao-emenda-0301'
  - '0093-multi-tenant-isolation-tier-0'
  - '0358-doutrina-de-teste-tenant-98-supersede-0101'
---

# RUNBOOK — Venda e implantação por empresa

> US-CRM-099 a US-CRM-113. Tudo nasce desligado: publicar não muda a tela de ninguém.

## 1. Telas

| Rota | Tela | Função que abre | Permissão |
|---|---|---|---|
| `/crm/funil` | `Crm/Funil/Index` | sempre | `crm.funil.ver` |
| `/crm/negocios/{id}` | `Crm/Negocio/Index` | `negocio_completo` | `crm.funil.ver` |
| `/crm/negocios/{id}/proposta` | `Crm/Proposta/Index` | `proposta_com_itens` | `crm.funil.editar` |
| `/proposta/{token}` | `Crm/PropostaPublica/Index` | `proposta_com_itens` | sem login |
| `/crm/vendas` | `Crm/Vendas/Index` | `negocio_completo` | `crm.funil.ver` |
| `/crm/vendas/ajustes` | `Crm/VendasAjustes/Index` | sempre | `crm.vendas.gerir` |
| `/crm/implantacoes` | `Crm/Implantacoes/Index` e `Ficha` | `implantacao` | `crm.implantacao.ver` |
| `/implantacao/{token}` | `Crm/ImplantacaoPublica/Index` | `link_da_implantacao` | sem login |
| `/crm/migracao` | `Crm/Migracao/Index` | `fila_de_migracao` | operadora, `crm.implantacao.editar` e acesso às licenças |

## 2. Ligar para uma empresa

1. Módulo CRM no pacote da empresa (`crm_module`).
2. No papel de quem gerencia, a permissão `crm.vendas.gerir`. Para a equipe, `crm.funil.ver`, `crm.funil.editar`, `crm.implantacao.ver` e `crm.implantacao.editar`.
3. Em `/crm/vendas/ajustes`, ligar uma função de cada vez. Ordem que faz sentido: negócio completo, proposta com itens, fechamento, implantação.
4. Conferir pelo servidor, sem mudar nada: `php artisan crm:vendas-funcoes --business={id}`. Com `--ligar=` ou `--desligar=`, o comando mostra o estado anterior antes de mudar.

## 3. Voltar atrás

Desligar a função na mesma tela. A rota volta a responder 404 e a tela antiga fica como era; nada gravado se perde. A mensalidade já criada continua, porque é cobrança: encerrar na tela de cobrança recorrente.

## 4. Rotinas

- `crm:cuidar-dos-clientes` (07:30): cliente em risco vira contato para o responsável. Não fala com o cliente e não faz nada onde a função está desligada.
- `crm:esquecer-contatos`: mostra quem seria esquecido. Só apaga com `--valendo` e `CRM_RETENTION_ENABLED`.
- `superadmin:assinaturas-em-dobro`: conta empresas com mais de uma assinatura viva. Só lê.

## 5. Testes

- `Modules/Crm/Tests/Feature/Vendas/*` na lane `verticais-pest` (MySQL, empresas 98 e 99).
- `tests/js/crm-vendas-telas.test.tsx`: as telas com o que o servidor manda. Mudou um campo de propósito? `VD_RETRATO=1 vendor/bin/pest Modules/Crm/Tests/Feature/Vendas/TelasTest.php` refaz `tests/js/apoio/crm-vendas.json`.

## 6. Pegadinhas

- A conta da proposta é do servidor; a da tela é só para mostrar. As duas arredondam por linha.
- A mensalidade nasce sem plano, com o valor aceito: com plano, a fatura cobraria o preço do plano.
- O token do cliente não fica gravado, só o resumo. Perdeu o link, gera outro e o antigo para de valer.
- O retrato da proposta é texto, não JSON do banco: o MySQL reordena JSON e o resumo deixaria de bater.
