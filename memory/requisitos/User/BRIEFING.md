---
id: requisitos-user-briefing
module: User
status: parcial
status_nota: "telas de usuário no núcleo (ManageUserController, UserController), sem módulo próprio"
updated_at: "2026-12-30"
owner: W
related_adrs:
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0093-multi-tenant-isolation-tier-0'
lifecycle: ativo
---

# BRIEFING — User (usuários do ERP)

> Porta do núcleo de usuários. Não há módulo próprio: o código mora em `app/`.

- **Usuários** (`/users`, `App\Http\Controllers\ManageUserController`): lista, cadastro, edição, ficha e
  exclusão dos usuários do negócio. A tela React serve todas as
  empresas desde 2026-12-01; o passo a passo da migração está em [`RUNBOOK-usuarios.md`](RUNBOOK-usuarios.md).
- **Meu perfil** (`/perfil`, `App\Http\Controllers\UserController`): já em React. A paridade campo a
  campo com a Blade está em [`perfil-parity.md`](perfil-parity.md).
- **Comissionados** são usuários com `is_cmmsn_agnt = 1` e têm tela própria (`Comissionados/Index`).
- **Tier 0:** toda consulta filtra pelo `business_id` da sessão. Função, contato e local escolhidos no
  formulário têm de ser do mesmo negócio ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)).

## Acesso (2026-12-24)

As sete histórias, com o código e o teste de cada uma, estão no [SPEC](SPEC.md).

- **Pessoas por planilha** e **link para criar a senha** (vale 7 dias e serve uma vez).
- **Funções prontas** e cópia de função em `/roles`.
- **Segurança** (`/seguranca`): senha, segundo fator, horário, rede, conta sem uso, aparelhos conectados, entradas, quem pode o quê e suporte. Cada regra nasce desligada; empresa sem regra segue como antes.
- **Para todos:** senha nova pede 8 caracteres (a que já existe continua valendo) e mudança de acesso vai para a Auditoria.
- **Vínculo quebrado:** `php artisan acesso:vinculo-quebrado <empresa>` mostra função e permissão gravadas com o tipo errado; só grava com `--aplicar`.
- **Falta:** ver as telas novas num navegador depois do deploy.
