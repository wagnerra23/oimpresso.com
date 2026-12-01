---
id: requisitos-associacoes-spec
module: Associacoes
status: ativo
version: "1.1"
last_updated: "2026-12-01"
lifecycle: em-construcao
related_adrs:
  - "0451-associacoes-rede-uniafibro-area-de-membros"
  - "0093-multi-tenant-isolation-tier-0"
  - "0358-doutrina-de-teste-tenant-98-supersede-0101"
owner: [W]
---

# Especificação funcional — Associações

> Convenção do ID: `US-ASSOC-NNN`. A ordem segue as ondas da [ADR 0451](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md).

## User stories

### US-ASSOC-001 · Camada de dados da rede — **P0**

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_11_13_000001_create_assoc_tables.php` · `Modules/Associacoes/Entities/` · `Modules/Associacoes/Services/AssociacoesAcesso.php` · `Modules/Associacoes/Tests/Feature/AssociacoesEsquemaContratoTest.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesEsquemaContratoTest.php` · `Modules/Associacoes/Tests/Feature/AssociacoesAcessoContratoTest.php`

**DoD:** as cinco tabelas têm business_id com FK; a regra de acesso (`AssociacoesAcesso`) libera só com o pacote e `associacoes.access`, e o representante vê só a associação dele, a diretoria (`associacoes.rede`) vê a rede; os models filtram por empresa (98 não vê 99); a mesma pessoa não entra duas vezes na rede; consentimento não se apaga (banco e Model) e se revoga com `revoked_at`; documento não se apaga pelo Model.

### US-ASSOC-002 · Associações e documentos, com a pendência de 30 dias — **P0**

**Implementado em:** `Modules/Associacoes/Http/Controllers/AssociacoesController.php` · `Modules/Associacoes/Http/Controllers/DocumentosAssociacaoController.php` · `Modules/Associacoes/Services/PendenciaDiretoria.php` · `Modules/Associacoes/Services/DocumentosDaAssociacao.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Index.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesTelaContratoTest.php`

Cadastro e lista das associações-membro (nome, cidade, região, CNPJ, representante, situação) e dos documentos (estatuto, ata da diretoria, certidão). Mudança de diretoria abre pendência; sem ata nova em 30 dias, ela aparece como atrasada. O representante vê só a associação dele (D4).

**DoD:** a lista e a ficha passam por `AssociacoesAcesso::restringir()` (diretoria vê a rede, representante só a dele, 98 não vê 99); gravar exige `associacoes.editar`, e criar associação e trocar representantes exige também `associacoes.rede`; documento com arquivo no `Modules/Arquivos`, sai da lista com motivo e nunca se apaga; mudança de diretoria abre pendência, ata da diretoria enviada fecha, e passado `associacoes.prazo_ata_diretoria_dias` ela fica atrasada (cálculo único em `PendenciaDiretoria`, que o painel da onda 5 reusa). Casos: `Modules/Associacoes/Resources/js/Pages/Associacoes/Index.casos.md` (UC-ASSOC-00..07).

### US-ASSOC-003 · Associadas com consentimento — **P0**

> owner: wagner · priority: p0 · status: done · done_at: 2026-12-01 · type: story

**Implementado em:** `Modules/Associacoes/Http/Controllers/AssociadasController.php` · `Modules/Associacoes/Services/Consentimentos.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx` · `Modules/Associacoes/Routes/web.php` · teste `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`

Cadastro da associada pelo contato do núcleo (nome, celular, cidade; sem CPF), com consentimento explícito por finalidade e celular mascarado nas listas.

- Lista em `/associacoes/associadas` com filtro por associação e situação; o celular sai mascarado do servidor e o nome só aparece para a diretoria da rede se a associada aceitou `visivel_rede` (D5).
- Cadastro pelo contato do núcleo: busca no servidor ou contato novo pelo `ContactUtil`, sem duplicar celular na empresa.
- Aceite por finalidade no cadastro (`associada` obrigatório; `whatsapp` e `visivel_rede` opcionais), na versão de `config('associacoes.consentimento_versoes')`. O Service `Consentimentos` (conceder, revogar, vigente) é o mesmo que o app da onda 6 vai usar.
- Desligar guarda situação e data; nada se apaga.
- A lista mostra, por associada, as autorizações vigentes por finalidade (só sim/não). Quem edita retira uma autorização opcional (`whatsapp`, `visivel_rede`) a pedido da associada: `POST /associacoes/associadas/{id}/consentimentos/{finalidade}/revogar` grava `revoked_at` pelo mesmo `Consentimentos`; `associada` não se retira ali (é Desligar).
- Casos: `Associadas.casos.md` (UC-ASSOCI-00..08).

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`

**DoD:** a lista e o cadastro passam por `AssociacoesAcesso::restringir()` (diretoria vê a rede, representante só a associação dele, 98 não vê 99); o celular sai mascarado do servidor e o nome só aparece para a diretoria com o aceite `visivel_rede`; sem o aceite `associada` o cadastro é recusado, e a versão gravada vem da config, nunca do request; gravar e desligar exigem `associacoes.editar`; desligar guarda situação e data, e consentimento não se apaga, só se revoga; a lista mostra as autorizações por finalidade e retirar uma opcional exige `associacoes.editar` e o alcance D4 (`associada` só sai por Desligar). Casos: `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.casos.md` (UC-ASSOCI-00..08).

### US-ASSOC-004 · Painel da rede — **P1**

**Implementado em:** `Modules/Associacoes/Http/Controllers/PainelDaRedeController.php` · `Modules/Associacoes/Services/PendenciasDaRede.php` · `resources/js/Pages/Associacoes/Painel.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php`

**DoD:** `/associacoes` (menu Associações → Painel, PT-04) mostra associações por situação, cidades, associadas ativas (total e por associação) e as pendências de documentação: sem estatuto, sem ata da diretoria, certidão vencida, e diretoria que mudou sem ata nova (no prazo até `associacoes.prazo_ata_diretoria_dias`, depois atrasada). Só números e nomes de associação, nenhum dado pessoal de associada (D5). A diretoria vê a rede; o representante vê só os números da associação dele (D4); nada vaza entre empresas (98 × 99). Props com `Inertia::defer`.

Quantas associações, cidades e associadas ativas, e as pendências de documentação.

### US-ASSOC-005 · Área da associada no site da Uniafibro e no app — **P1**

**Implementado em:** `Modules/Associacoes/Services/PortalAssociadaService.php`, `Modules/Associacoes/Http/Controllers/PortalAssociadaController.php`, `Modules/Associacoes/Http/Controllers/PortalLinkController.php`, `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`

**DoD:** link válido pede o PIN e não entrega dado antes dele; link de outra empresa, adulterado ou substituído é o mesmo estado vazio; 5 PINs errados travam por 30 min; PIN certo mostra nome, associação, situação, data de entrada e as autorizações; retirar autorização grava `revoked_at` sem apagar e `associada` não se retira pelo app; gerar e revogar o link exige `associacoes.editar` e alcance D4, nunca de outra empresa (98 × 99); o link gerado abre em `uniafibro.com.br`, onde o PIN funciona e o resto do site continua igual.

Link + PIN no padrão do portal do Fisio. O link abre em `uniafibro.com.br` (rota de domínio em `routes/web.php`, emenda D6 de 2026-11-14), e a mesma área segue no domínio que o app da Play já abre. A associada vê o próprio cadastro e os consentimentos, e pode revogar.

- Rota pública `/associacoes/m/{token}` (sem login, throttle): PIN → "Meus dados" (nome, associação, situação, data de entrada) → autorizações com "Retirar". Retirar grava `revoked_at`; `associada` só a associação encerra.
- Gerar/revogar: `POST|DELETE /associacoes/associadas/{id}/portal` (`associacoes.editar` + alcance D4). O botão entra na tela de associadas da onda 4.
- Token HMAC com o business assinado, PIN de 4 dígitos com trava de 5 erros / 30 min, só hashes em `assoc_portal_tokens`. "Lembrar este aparelho" ainda não existe.
- Abre dentro do app só depois de o TWA da Play aceitar `/associacoes/m/` no intent-filter (hoje só `/fisio/p/`); até lá abre no navegador.
- Casos: `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md` (UC-AMB-01..06) · Teste: `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`.

## Histórico

- 2026-11-13 · v1.0 — criado com a onda 2 da ADR 0451; US-ASSOC-001 entregue (camada de dados), 002 a 005 planejadas.
- 2026-12-01 · v1.1 — US-ASSOC-003 fechada (lote A1): autorizações por finalidade na lista e retirar autorização opcional pela tela (UC-ASSOCI-08); status done.

## Referências

- [ADR 0451 — área de membros da rede Uniafibro](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md)
- [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
- [ADR 0358 — doutrina de teste tenant 98](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)
- [SCOPE](SCOPE.md) · [BRIEFING](BRIEFING.md)
