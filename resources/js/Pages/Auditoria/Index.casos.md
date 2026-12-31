---
id: resources-js-pages-auditoria-index-casos
casos: Auditoria Index · /auditoria
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então), provado por teste citando o id.
por_que: a trilha de auditoria do business (listar, filtrar, não ver a de outro) é durável — não muda no refactor da tela.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Auditoria / Index

> Listagem de governança sobre `activity_log`. UCs derivados do
> [SDD §6](../../../../memory/requisitos/Auditoria/SDD-auditoria-v1.0.md) (CU-AUD-01), do
> [charter](Index.charter.md) (Goal 1 — filtros) e do
> [SPEC](../../../../memory/requisitos/Auditoria/SPEC.md) US-AUDIT-010 (redirect legado).
> Código conferido (não usado para derivar): `AuditoriaController@index` → `AuditEntryService::list/normalizeFilters`.
> Provados por `tests/Feature/Auditoria/AuditoriaTelasContratoTest.php` (tenants fictícios 98 × 99, transação revertida).
>
> **Status:** ✅ passa (prova no manifesto) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.

---

## UC-AUDI-01 · Listo só as alterações do meu business, paginadas, mais recente primeiro
- **Persona:** admin do business / auditor — investiga o que mudou no próprio negócio (CU-AUD-01).
- **Aceite:** Dado alterações em `activity_log` do business 98 e do business 99 · Quando a listagem é montada para o business 98 · Então vêm **só** as do 98, num paginador, ordenadas da mais nova para a mais antiga.
- **Teste:** `AuditoriaTelasContratoTest` ("UC-AUDI-01 · lista só o próprio business").
- **Status: ✅**

## UC-AUDI-02 · Filtro por origem/evento/entidade restringe a lista; chave fora da whitelist é descartada
- **Persona:** auditor — chega na entrada certa em ≤2 cliques (charter, Goal 1).
- **Aceite:** Dado alterações `created` e `updated` do mesmo business · Quando filtro `event=updated` · Então só as `updated` aparecem. E dado um pedido com chave fora de `causer_kind|event|subject_type` (ex.: `business_id`) · Então ela é descartada antes da consulta — o filtro nunca troca o tenant.
- **Teste:** `AuditoriaTelasContratoTest` ("UC-AUDI-02 · filtro restringe e whitelist descarta").
- **Status: ✅**

## UC-AUDI-03 · A URL antiga `/reports/activity-log` leva à tela nova, preservando os filtros
- **Persona:** usuário com favorito/link legado (SPEC US-AUDIT-010).
- **Aceite:** Dado `GET /reports/activity-log?event=updated` · Então **301** para `/auditoria?event=updated`.
- **Teste:** `AuditoriaTelasContratoTest` ("UC-AUDI-03 · redirect 301 legado").
- **Status: ✅**

## UC-AUDI-04 · Só abre a trilha quem tem a permissão
- **Persona:** dono do negócio — a trilha traz e-mail, celular e valores, então não é de todo usuário logado (SPEC US-AUDIT-010; ADR 0127 §princípio 5).
- **Aceite:** Dado usuário sem `auditoria.view` · Quando abre `/auditoria` pela URL · Então **403**. Dado a permissão · Então a tela abre, com ou sem o pacote `auditoria_module` na empresa. Superadmin abre sem permissão, como no menu. Lista, detalhe e planilha são de quem vê a empresa inteira (US-FIN-102). (Até 2026-11-16 a leitura exigia também o pacote — #10646; a exigência saiu porque tirava a trilha do Admin de 10 das 12 empresas ativas, medido em 2026-11-09.)
- **Teste:** `AuditoriaAcessoGateTest` ("UC-AUDI-04 · …") e `FiltroPorLojaTelasDaEmpresaTest`.
- **Status: 🧪**

## UC-AUDI-10 · Vejo o nome de quem fez a alteração, sem expor os dados dessa pessoa
- **Persona:** auditor — responde "quem mudou isto?" na própria lista (CU-AUD-01).
- **Aceite:** Dado alterações feitas por usuários do business 98 · Quando a listagem é montada · Então cada linha traz `causer_label` com o nome do autor, inclusive de usuário desligado, os nomes vêm numa única consulta por página, e a linha não carrega o registro do usuário (sem relacionamento `causer`, sem e-mail).
- **Teste:** `AuditoriaTelasContratoTest` ("UC-AUDI-10 · nome do autor").
- **Status: 🧪**

## UC-AUDI-11 · Ação sem usuário tem rótulo próprio, e autor de outro business não revela o nome
- **Persona:** auditor — distingue rotina, IA e integração de uma pessoa; o isolamento vale também para o nome (Tier 0, ADR 0093).
- **Aceite:** Dado alterações sem autor com `causer_kind` `system`, `agent` e `api` · Então os rótulos são `Sistema`, `IA` e `API`. Dado uma alteração da IA em nome de um usuário · Então o rótulo começa com `IA ·`. Dado um autor cujo usuário é do business 99 · Então o rótulo mostra só `Usuário #id`, sem o nome.
- **Teste:** `AuditoriaTelasContratoTest` ("UC-AUDI-11 · sem usuário", "UC-AUDI-11 · autor de outro business").
- **Status: 🧪**

## UC-AUDI-12 · Filtro por pessoa, período, entidade e ação da IA
- **Persona:** administrador: "o que esta pessoa mexeu na semana passada?".
- **Aceite:** Dado alterações de pessoas e dias diferentes · Quando filtro por pessoa, por período, por "Transaction" ou pelo número do registro · Então vejo só essas linhas · E o filtro "IA" traz o que a IA fez · E data inválida é ignorada.
- **Teste:** `AuditoriaTelasContratoTest` ("UC-AUDI-12").
- **Status: 🧪**

## UC-AUDI-13 · Baixar a planilha da trilha com motivo `[T0]`
- **Persona:** administrador que presta conta ao contador ou a uma auditoria.
- **Aceite:** Dado um filtro na tela · Quando baixo com motivo · Então a planilha leva só a minha empresa e o filtro, sem fórmula ativa nas células, e a exportação fica na trilha · E motivo curto é recusado, e sem `auditoria.view` responde 403.
- **Teste:** `AuditoriaTelasContratoTest` ("UC-AUDI-13").
- **Status: 🧪**

## UC-AUDI-14 · Ação do suporte aparece com o nome de quem fez `[T0]`
- **Persona:** administrador da empresa que recebeu ajuda do suporte.
- **Aceite:** Dado alguém do suporte trabalhando na conta de um usuário meu · Quando cria, muda ou apaga um registro · Então a trilha, o detalhe, a planilha e o relatório de atividade mostram quem do suporte fez e na conta de quem · E o que o próprio usuário fez segue só com o nome dele.
- **Teste:** `AcaoDoSuporteTest` ("UC-AUDI-14").
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste)

- Reverter a partir da tela: o charter promete (Goal 3, bulk panel, export), mas a tela **não tem botão** e `AuditoriaController@revert` responde **501** (placeholder). Decisão [W] pendente — ver `_saida-01.md` do playbook `lote-trio-medida`.
- Badge UNREVERTIBLE por linha — depende do revert existir na tela.
