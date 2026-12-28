---
id: requisitos-connector-briefing
module: Connector
status: producao
updated_at: "2026-12-22"
owner: W
related_adrs:
  - 0019-officeimpresso-delphi-nao-autentica
  - 0021-officeimpresso-contrato-api-delphi
  - 0093-multi-tenant-isolation-tier-0
---

# BRIEFING — Modules/Connector

> **1 página executiva** · Owner: [F] Felipe + [W] Wagner · estado do código em 2026-12-22

## O que é

A **API REST externa** do oimpresso, sob `/connector/api/*`. É por ela que o desktop Delphi (WR Comercial) registra máquina, recebe autorização e consulta versão, e que um sistema de fora lê cadastros e lança vendas com um token. O app das lojas não passa por aqui: tem rotas próprias ([contrato](../AppMobile/API-CONTRATO-v1.md)).

## Por que importa

O desktop em campo não é recompilado. Se o contrato mudar, o licenciamento quebra nos clientes que ainda não migraram. Entre 23/04 e 30/09/2026 o log de produção registrou 27.392 chamadas do desktop, de 62 empresas, todas com o mesmo usuário central (medição do [#8358](https://github.com/wagnerra23/oimpresso.com/pull/8358)).

## O que tem hoje

- **API com token Passport.** A lista de endpoints vive na aba Documentação do painel; o código está em `Modules/Connector/Routes/api.php`. Nas rotas de cadastro e operação, a empresa vem do usuário do token; nas do Delphi, do CNPJ ou do HD enviados.
- **Painel do superadmin** em `/connector/client` (Inertia `Api/Index`), com quatro abas: Clients, Documentação, Saúde e Módulo. Mostra quem usa cada credencial; excluir uma credencial revoga os tokens dela.
- **Segredo OAuth com hash.** O segredo aparece uma vez, na criação, e não pode ser lido depois.
- **Trava na rota de máquina.** `salvar-equipamento/{business_id}` só grava para o dono da empresa ou para o usuário central configurado.
- **Verificação diária** `php artisan connector:health`, às 06:15 BRT, com histórico de 14 dias na aba Saúde.
- **Webhook de saída (US-CONN-021, parcial).** A venda finalizada avisa os destinos da empresa com corpo assinado (HMAC-SHA256) e até 5 tentativas. O envio sai sempre pela fila `database`, depois do commit: destino fora do ar ou fila parada não derruba a venda. Falta tela ou API para cadastrar o destino, e a venda criada por `POST /connector/api/sell` ainda não dispara o aviso.
- **Log das chamadas** em `licenca_log`, pelo middleware `log.delphi`, que pertence ao Officeimpresso. Chamada recusada por token não chega a ele.
- **Testes** na lane `.github/workflows/connector-pest.yml`.

## Lacunas

| Prioridade | Lacuna | Efeito |
|---|---|---|
| **P0** | OpenAPI: o gerador está configurado para não chamar endpoint nem usar dado real, mas nada foi gerado. Falta decidir quem pode ler (US-CONN-013) | integrador e suporte dependem da aba Documentação e do código |
| **P1** | Limite por usuário, não por empresa. O grupo `api` aplica 60 por minuto, abaixo dos 120 declarados nas rotas, e o desktop usa um usuário só | uma empresa com defeito pode consumir a cota de todas |
| **P1** | Três casos do contrato Delphi e `MultiTenantIsolationTest.php` ficam fora da lane; o motivo está no comentário do workflow | regressão nesses pontos não aparece no PR |
| **P2** | Webhook: cadastro de destino e venda criada pela API | o aviso só serve a quem for cadastrado direto no banco |
| **P3** | Biblioteca Delphi oficial | quem integra escreve o próprio parser |

## O que diferencia

O contrato Delphi permite migrar um cliente do OfficeImpresso aos poucos, com desktop e web funcionando ao mesmo tempo. Em 2026-05, na comparação feita para este documento, Bling, Tiny e Omie tinham API REST documentada e nenhum atendia desktop legado; o levantamento não foi refeito.

## Decisões que valem aqui

- [ADR 0019](../../decisions/0019-officeimpresso-delphi-nao-autentica.md): login do desktop
- [ADR 0021](../../decisions/0021-officeimpresso-contrato-api-delphi.md): contrato da API Delphi
- [ADR 0062](../../decisions/0062-separacao-runtime-hostinger-ct100.md): Hostinger e CT 100 separados
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md): isolamento por empresa
- [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md): testes nos tenants 98 e 99

A nota de rubrica que ficava neste documento saiu: a rubrica foi aposentada pela [ADR 0399](../../decisions/0399-aposentar-rubrica-module-grade-gate-e-baseline.md).

## Onde continuar

[README](README.md) · [SPEC](SPEC.md) · [CHARTER da API](CHARTER-rest-api-external.md) · [SUPERFICIE](SUPERFICIE.md) (gerado) · [CHANGELOG](CHANGELOG.md) · [SDD do licenciamento Delphi](../Officeimpresso/SDD-licenciamento-delphi-v1.0.md)
