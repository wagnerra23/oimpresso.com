---
id: resources-js-pages-essentials-documents-index-casos
casos: Essentials · Arquivos e Memos · /essentials/document
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-14"
---

# Casos de uso — /essentials/document · Arquivos e Memos

> **Status:** ✅ passa (provado no manifesto G-7) · 🧪 teste cita o UC, sem veredito ainda ·
> ⬜ não verificado · ❌ quebrou.

> Os UC derivam do **contrato** — [`Index.charter.md`](Index.charter.md) (lei) + o
> `DocumentController` real (`index` → `Inertia::render('Essentials/Documents/Index')`,
> `store`, `destroy`) — **nunca** do `.tsx` nem do protótipo (§5 2026-06-05). O `✅` vem do
> manifesto derivado do JUnit; **não se escreve à mão** (G-7).

> ⚖️ **Onde roda.** Teste: [`tests/Feature/Essentials/DocumentsIndexContratoTest.php`](../../../../../tests/Feature/Essentials/DocumentsIndexContratoTest.php),
> MySQL-only (pula no SQLite). Lane de PR: `PHP / Pest (Essentials · MySQL)`
> (`.github/workflows/essentials-pest.yml`) — o arquivo consta na allowlist dela (medido
> 2026-09-23, após o #7763). Pest local é proibido ([ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

---

> ℹ️ **2026-10-13 — o que mudou na tela NÃO foi comportamento.** O playbook essenciais (thread 03) acrescenta 1 atributo
> `data-contract` (`cabecalho` no `<header>` da Page (h1, subtítulo, Adicionar)) para o contrato `governance/design/contracts/essenciais-documentos.contract.json` e `essenciais-memorandos.contract.json`. Zero handler, zero dado, zero copy.
> Nenhum UC afirma âncora; revalidação por leitura, nenhum UC foi reexecutado.

## UC-EDOC-01 · A lista de memos mostra o meu e o compartilhado comigo, e mais nada `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** operador do business — abre a aba **Memos** e vê os avisos que escreveu e os que a equipe compartilhou com ele.
- **Aceite:** Dado um memo meu, um memo de colega compartilhado comigo (`essentials_document_shares`, `value_type=user`), um memo de colega **não** compartilhado e um memo **meu** gravado em **outro** `business_id` · Quando a tela pede a prop deferida `memos` · Então chegam o meu (`is_mine=true`) e o compartilhado (`is_mine=false`), e **não** chegam o não-compartilhado nem o de outro tenant.
- **Teste:** `tests/Feature/Essentials/DocumentsIndexContratoTest.php` — `UC-EDOC-01 · memos: …`
- **Regressão que defende:** vazamento cross-tenant (ADR 0093) e ACL de compartilhamento frouxa. O memo de outro tenant é de **minha** autoria de propósito: só o filtro de `business_id` o segura.

## UC-EDOC-02 · Criar memo grava no tenant da sessão e volta pra aba Memos `[must]`
Status: 🧪 sem veredito
- **Persona:** operador — escreve um aviso (título + corpo) pra equipe.
- **Aceite:** Dado a tela · Quando envio `POST /essentials/document` com `name` + `body` · Então responde redirect sem erro de validação, o `Location` leva `type=memos`, e existe **uma** linha em `essentials_documents` com `business_id` da sessão, `user_id` meu, `type=memos` e `description` = corpo.
- **Teste:** `tests/Feature/Essentials/DocumentsIndexContratoTest.php` — `UC-EDOC-02 · criar memo …`
- **Regressão que defende:** memo gravado sem tenant, ou redirect pra aba errada (o usuário "perde" o que acabou de criar).

## UC-EDOC-03 · Remover só apaga item próprio `[must]`
Status: 🧪 sem veredito
- **Persona:** operador — apaga um memo que escreveu; não consegue apagar o de um colega.
- **Aceite:** Dado um memo meu e um de colega no mesmo tenant · Quando envio `DELETE /essentials/document/{id}` para o do colega · Então a linha **continua**; e para o meu · Então a linha some.
- **Teste:** `tests/Feature/Essentials/DocumentsIndexContratoTest.php` — `UC-EDOC-03 · remover …`
- **Regressão que defende:** charter Non-Goal *"NÃO permite remover item de terceiro (só `is_mine`)"*. O backend recusa em silêncio (redirect sem apagar) — o caso fixa esse comportamento, não um 403 que o controller não emite.


## UC-EDOC-04 · Remover o item próprio apaga junto os compartilhamentos dele, só no tenant da sessão `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** operador — apaga um memo que tinha compartilhado com a equipe; o compartilhamento não pode sobreviver ao item.
- **Aceite:** Dado um memo meu no tenant da sessão com 2 compartilhamentos (`user` e `role`) e um memo **também de minha autoria** no tenant 99 com 1 compartilhamento · Quando envio `DELETE /essentials/document/{id}` para o do tenant 99 · Então ele e o compartilhamento dele **continuam**; e para o meu · Então o memo some **e** não sobra linha em `essentials_document_shares` com aquele `document_id`.
- **Teste:** `tests/Feature/Essentials/DocumentsIndexContratoTest.php` — `UC-EDOC-04 · remover o item próprio …`
- **Regressão que defende:** charter §Escopo *"apagando junto os compartilhamentos"*. Até 2026-09-23 o `destroy` apagava só o documento e deixava a linha de compartilhamento órfã (achado de leitura no #7763, provado por este teste). O memo do tenant 99 é de **minha** autoria de propósito: só o filtro de `business_id` do `destroy` o segura (ADR 0093).


## UC-EDOC-05 · A lista de arquivos mostra o tamanho de cada arquivo `[should]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** operador — antes de baixar, vê se o arquivo é a planilha de 2 KB ou o PDF de 40 MB.
- **Aceite:** Dado um arquivo meu com 2.048 bytes em `documents/` no disco, um registro meu cujo arquivo não existe mais no disco e um arquivo **de minha autoria** no tenant 99 · Quando a tela pede a prop deferida `documents` · Então o primeiro chega com `size_bytes = 2048`, o segundo com `size_bytes = null` (a coluna mostra "—", nunca "0 B"), o do tenant 99 não chega; e memorando vem sempre com `size_bytes = null`. A coluna **Tamanho** da aba Arquivos mostra o valor em B/KB/MB com vírgula decimal.
- **Teste:** `tests/Feature/Essentials/DocumentsIndexContratoTest.php` — `UC-EDOC-05 · arquivos: …` e `UC-EDOC-05 · memos …`; formato da coluna em `tests/js/essentials-documents-tamanho.test.tsx`
- **Regressão que defende:** tamanho fabricado (zero) para arquivo perdido, e leitura de disco fora de `documents/` (nome com `/` ou `..` devolve `null`, sem tocar o disco).


## UC-EDOC-06 · Só o dono altera o compartilhamento, e só com gente da própria empresa `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** operador — compartilha o próprio memo ou arquivo com colegas; um colega não pode se incluir no compartilhamento de um item que não é dele.
- **Aceite:** Dado um memo do usuário A no tenant da sessão · Quando A envia `PUT /essentials/document-share/{id}` com um colega da mesma empresa · Então o compartilhamento é gravado. Quando o colega B (sem papel de admin) envia o mesmo pedido ou abre `GET /essentials/document-share/{id}/edit` · Então recebe 403 e nada é gravado. Quando A envia um usuário ou um papel do tenant 99 · Então recebe 422 e ninguém é notificado.
- **Teste:** `tests/Feature/Essentials/DocumentShareDonoTest.php` — `UC-EDOC-06 · …` (3 casos)
- **Regressão que defende:** auditoria Essentials 2026-12-22 (A4). O `update` não conferia o dono: B punha o próprio id no share de A e o `download` liberava o arquivo. O `exists` de `user.*`/`role.*` não tinha escopo de empresa e notificava usuário de outro tenant (ADR 0093). O admin da empresa (`Admin#{biz}`) segue podendo alterar.

## UC-EDOC-07 · O corpo do memo só abre para o autor ou para quem recebeu o compartilhamento `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** operador — abre "Ver" num memo; o memo de um colega que não foi compartilhado com ele não pode ser lido trocando o id na URL.
- **Aceite:** Dado um memo do usuário A compartilhado com B · Quando A ou B pedem `GET /essentials/document/{id}` · Então recebem o corpo. Quando o colega C (sem compartilhamento e sem papel de admin) pede o mesmo id · Então recebe 403 sem o corpo. Quando pede o id de um memo de outro tenant · Então recebe 404.
- **Teste:** `tests/Feature/Essentials/DocumentoTarefaDonoTest.php` — `UC-EDOC-07 · …` (2 casos)
- **Regressão que defende:** auditoria Essentials 2026-12-22 (D4). O `show` só filtrava `business_id` e devolvia o memo de qualquer colega; o `download` já checava autor ou share. Os dois usam agora a mesma regra (`podeAcessar`).

## UC-EDOC-08 · Arquivo novo fica fora do webroot e só sai pelo download que confere o acesso `[must]` `[T0]`
Status: 🧪 sem veredito
- **Persona:** operador — envia RG, contrato ou CNH de funcionário; o arquivo não pode abrir por URL de `public/uploads` sem login.
- **Aceite:** Dado um usuário do tenant 98 · Quando envia um arquivo por `POST /essentials/document` · Então ele grava em `documents/` no disco `essentials_privado` (`storage/app/essentials-privado`) e **não** no `local` (`public/uploads`); o autor baixa pelo `download` e um colega sem compartilhamento recebe 403. Dado um arquivo antigo que ficou no `local` · Quando o autor baixa · Então recebe o conteúdo (fallback).
- **Teste:** `tests/Feature/Essentials/UploadPrivadoEssentialsTest.php` — `UC-EDOC-08 · …` (2 casos)
- **Regressão que defende:** auditoria Essentials 2026-12-22 (A5). O `uploadFile` gravava no disco `local`, cuja raiz é `public/uploads`: a checagem de dono do `download` era contornada pela URL direta. Os arquivos já existentes **não** foram movidos (decisão do [W]).

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Upload de arquivo (`type=document`) com MIME fora da whitelist é recusado (`StoreDocumentRequest`) — exige fixture de `UploadedFile` e storage fake.
- [BACKLOG] Download restrito a criador ou destinatário do share (`/essentials/document/download/{id}` → 403 pra terceiro).
- [BACKLOG] Compartilhar por **papel** (`value_type=role`) libera o item pra quem tem o papel.
