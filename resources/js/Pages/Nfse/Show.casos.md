---
id: resources-js-pages-nfse-show-casos
casos: Detalhe da NFS-e · /nfse/{id}
irmaos: Show.charter.md (lei) · Show.tsx (código)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
related_us: [US-NFSE-006, US-NFSE-010]
last_run: "2026-12-31"
last_run_ci: "2026-12-31: PDF próprio da nota nacional (UC-NFSD-12). Anterior: revalidado em 2026-12-21 (moldura do Fiscal): com o Fiscal liberado a tela entra no FxShell (abas do Fiscal, aba NFS-e ativa), UC-NFSD-08 em NfseIndexTelaTest, verde no CT 100 tenant 98; nenhum aceite muda. Anterior: UC-NFSD-01..04 na lane sqlite do ci.yml; UC-NFSD-05/06 na lane nfse-pest (MySQL) — veredito pendente deste PR"
---

# Casos de Uso & Aceite — Detalhe da NFS-e (`/nfse/{id}`)

> **Âncora:** os UC derivam do [charter](Show.charter.md) e de
> [US-NFSE-006 / US-NFSE-010](../../../../memory/requisitos/NFSe/SPEC.md) — **nunca do `Show.tsx`**.

⚖️ **FORÇA DO VEREDITO — leia antes de confiar no status.** O teste que cita estes UC
([`NfseTelasContratoTest`](../../../../tests/Feature/Modules/NFSe/NfseTelasContratoTest.php)) roda na lane sqlite per-PR `PHP / Pest (Unit)` do `ci.yml`
(registrado em `.github/ci-sqlite-pest.list` neste mesmo PR — **registrar o arquivo no repo não é
a lane executá-lo**, §5 2026-08-02). É **DB-less de propósito**: a lane não migra o schema, então
nenhum caso toca tabela — isolamento Tier 0 é provado no SQL que o Eloquent monta, regra fiscal no
`Validator` com as rules reais do FormRequest, autorização no `authorize()` do FormRequest com um
usuário-dublê. Nenhum desses caminhos vira skip-as-pass. Os 10 arquivos de `Modules/NFSe/Tests/`
**não rodam em lane nenhuma** (medido 2026-09-30 por `test-lane-coverage.mjs --json`: 10 de 10
órfãos) — por isso nenhum UC daqui se apoia neles.

Tenant fictício **98** ([ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).
Nunca biz=4.

**Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC, veredito pendente da lane ·
⬜ não verificado · ❌ quebrou. Este PR **não executou teste** (CT 100/CI — ADR 0062).

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-NFSD-01 | O id da URL só resolve nota do business da sessão | must `[T0]` | charter Non-Goals (*"NÃO acessa nota de outro tenant"*) · ADR 0093 | `NfseTelasContratoTest` | 🧪 |
| UC-NFSD-02 | Cancelar exige motivo de 15 a 255 caracteres | must | charter Non-Goals (*"NÃO cancela sem motivo"*) · US-NFSE-006 | `NfseTelasContratoTest` | 🧪 |
| UC-NFSD-03 | Só quem tem `nfse.cancel` cancela, e só por POST | must `[T0]` | charter (*"Gates … `nfse.cancel`"*) · Anti-hooks | `NfseTelasContratoTest` | 🧪 |
| UC-NFSD-04 | Emitida, cancelada e erro têm rótulo e cor distintos | should | charter Goals (*"`StatusBadge`"*) · UX targets | `NfseTelasContratoTest` | 🧪 |
| UC-NFSD-05 | Nota cancelada mostra quando foi cancelada | should | charter Goals (pós-emissão) · US-NFSE-006 | `NfseShowTelaTest` | 🧪 |
| UC-NFSD-06 | O detalhe diz o ambiente do provedor da empresa | should | charter Mission (*"resolve o destino de uma nota"*) · ADR 0093 | `NfseShowTelaTest` | 🧪 |
| UC-NFSD-08 | Detalhe e emissão entram na moldura do Fiscal (abas, aba NFS-e ativa) só com o Fiscal liberado | must | `Index.charter.md` Mission 2026-12-21 · protótipo `fiscal-page.jsx` (FxShell) | `NfseIndexTelaTest` | 🧪 |
| UC-NFSD-09 | Na 1ª requisição depois do login, nota de outra empresa não abre, não baixa e não cancela | must `[T0]` | charter Non-Goals (*"NÃO acessa nota de outro tenant"*) · ADR 0093 | `NfseShowTelaTest` | 🧪 |
| UC-NFSD-10 | Trocar a nota por outra: a nova cita a antiga e a antiga só é cancelada com a nova autorizada | must `[T0]` | leiaute nacional, grupo `subst` · US-NFSE-006 | `NfseSubstituicaoTest` | 🧪 |
| UC-NFSD-11 | Nova recusada não derruba a antiga; a troca exige função, permissão e valor que caiba na venda | must `[T0]` | US-NFSE-006 · ADR 0093 | `NfseSubstituicaoTest` | 🧪 |
| UC-NFSD-12 | A nota nacional tem PDF nosso, no modelo oficial, com o que está no XML | must `[T0]` `[fiscal]` | NT SE/CGNFS-e 008/2026 | `DanfseTest` | 🧪 |

## UC-NFSD-01 · O id da URL só resolve nota do business da sessão · `must` `[T0]`

- **Aceite:** Dado o operador do business 98 abrindo `/nfse/12345` · Quando o route-model-binding
  resolve a nota · Então a consulta exige `id = 12345` **e** `business_id = 98` — nota de outro
  business não é encontrada (404), em vez de exibida.
- **Teste:** `NfseTelasContratoTest` — *"UC-NFSD-01 · o id da URL so resolve nota do business da sessao"*.
- **Regressão que defende:** `show()`, `cancelar()` e `pdf()` recebem a nota só por binding — sem
  o scope, qualquer id de outro tenant abriria, cancelaria ou baixaria.
- **Status: 🧪**

## UC-NFSD-02 · Cancelar exige motivo de 15 a 255 caracteres · `must`

- **Aceite:** Dado motivo ausente, com 14 ou com 256 caracteres · Então o cancelamento é recusado;
  com 15 e com 255 · Então passa.
- **Teste:** `NfseTelasContratoTest` — *"UC-NFSD-02 · cancelar exige motivo entre 15 e 255 caracteres"*.
- **Status: 🧪**

## UC-NFSD-03 · Só quem tem `nfse.cancel` cancela, e só por POST · `must` `[T0]`

- **Aceite:** Dado request sem usuário ou com só `nfse.view` · Então o cancelamento é recusado; com
  `nfse.cancel` · Então é aceito. A rota `nfse.cancelar` é só `POST` e passa por `auth`.
- **Teste:** `NfseTelasContratoTest` — *"UC-NFSD-03 · so quem tem a permissao nfse.cancel cancela…"*.
- **Status: 🧪**

## UC-NFSD-04 · Emitida, cancelada e erro têm rótulo e cor distintos · `should`

- **Aceite:** Dado uma nota `emitida`, uma `cancelada` e uma `erro` · Então cada uma tem rótulo
  próprio e as três cores são diferentes.
- **Teste:** `NfseTelasContratoTest` — *"UC-NFSD-04 · emitida, cancelada e erro tem rotulo e cor distintos"*.
- **Status: 🧪**

## UC-NFSD-05 · Nota cancelada mostra quando foi cancelada · `should`

- **Aceite:** Dado uma nota cancelada e uma emitida do business 98 com o mesmo `updated_at` ·
  Quando o detalhe abre · Então a cancelada traz `cancelada_em` (`DD/MM/AAAA HH:MM`) e a emitida
  traz `null`.
- **Fonte:** cancelada é terminal; depois da troca de status nada grava na linha, então o
  `updated_at` é o momento do cancelamento. O **motivo** não é guardado em coluna nenhuma — mostrá-lo
  depende do evento de cancelamento (lote 2, PR 2.4).
- **Teste:** `NfseShowTelaTest` — *"UC-NFSD-05 · nota cancelada mostra quando foi cancelada; emitida nao"* (lane `nfse-pest`, MySQL).
- **Status: 🧪**

## UC-NFSD-06 · O detalhe diz o ambiente do provedor da empresa · `should`

- **Persona:** operador do business 98; o business 99, em produção, como contraparte.
- **Aceite:** Dado o provedor do 98 em homologação e o do 99 em produção · Quando o detalhe de uma
  nota do 98 abre · Então `ambiente` é `homologacao`; trocar o 98 para produção troca o valor.
- **Limite declarado:** a nota não grava o ambiente em que saiu (`xml_envio` nunca é preenchido).
  A tela mostra o configurado **hoje** e diz isso no rótulo.
- **Teste:** `NfseShowTelaTest` — *"UC-NFSD-06 · o detalhe diz o ambiente do provedor da empresa da nota"*.
- **Status: 🧪**

## UC-NFSD-07 · Nota ainda sem resposta da prefeitura mostra o que a prefeitura disse · `must`

- **Persona:** operador do business 98.
- **Aceite:** Dado uma NFS-e em processamento com `erro_mensagem` gravada · Quando o detalhe abre · Então a tela
  diz "A prefeitura ainda não confirmou esta nota." e mostra a mensagem (auditoria 2026-12-11, A15: antes só
  aparecia o selo "processando"). Sem mensagem, nada a mais aparece.
- **Teste:** `fiscal-onda-e-telas.test.tsx` — *"UC-NFSD-07 · …"* (vitest, ci.yml).
- **Status: 🧪**

## UC-NFSD-08 · Detalhe e emissão entram na moldura do Fiscal só com o Fiscal liberado · `must`

- **Persona:** operador do business 98 com `nfse.view`, `nfse.emit` e `fiscal.nfse.view`.
- **Aceite:** Dado o pacote Fiscal ativo · Quando abre `/nfse/{id}` ou `/nfse/emitir` · Então a página recebe
  `abasFiscal = true` e desenha o FxShell (cabeçalho e barra de abas do Fiscal, aba NFS-e ativa). Com o pacote
  inativo, `abasFiscal = false` e a tela fica com o PageHeader canon (as abas dariam 403).
- **Teste:** `NfseIndexTelaTest` — *"UC-NFSD-08 · o detalhe e a emissao entram na moldura do Fiscal so com o Fiscal liberado"*
  (mede a prop; o desenho do FxShell é o mesmo componente das abas do Fiscal).
- **Status: 🧪** verde no CT 100 (tenant 98, 2026-12-21); a lane que roda este arquivo não publica no manifesto do casos-gate. Vale também para `Emitir.tsx`.

## UC-NFSD-09 · Na 1ª requisição depois do login, nota de outra empresa não abre · `must` `[T0]`

- **Persona:** usuário de uma empresa que acabou de entrar (ou voltou pelo "lembrar de mim") com o endereço da
  nota de outra empresa.
- **Aceite:** Dado a sessão ainda sem empresa · Quando abre `/nfse/{id}`, `/xml` ou `/pdf`, ou envia o cancelamento,
  de nota de outra empresa · Então 404 e a nota não muda. A nota da própria empresa abre na mesma condição.
- **Regressão que defende:** a rota resolve a nota antes do `SetSessionData`; sem empresa na sessão o escopo não
  filtrava e a nota (tomador, valor, XML) abria com 200. O UC-NFSD-01 não via: ele parte da sessão já preenchida.
- **Teste:** `NfseShowTelaTest` — *"[T0] UC-NFSD-09 · …"* (lane `nfse-pest`) e
  `e2e/usabilidade-tarefas/tarefas2-producao.spec.ts` — *"QA T26 · isolamento · 1ª requisição…"*.
- **Status: 🧪**

## UC-NFSD-10 · Trocar a nota por outra · `must` `[T0]`

- **Aceite:** Dado uma NFS-e emitida e a função `substituir_nfse` ligada · Quando se informa o valor e a descrição certos e o
  motivo · Então sai uma DPS com o grupo `subst`, válida no esquema oficial, para o mesmo cliente, mês e cidade do serviço; a antiga
  vira cancelada só quando a nova é autorizada, e um segundo pedido não emite outra.
- **Teste:** `NfseSubstituicaoTest` — *"UC-NFSD-10 · …"* (lane `nfse-pest`).
- **Status: 🧪**

## UC-NFSD-11 · A troca que não dá certo não muda nada · `must` `[T0]`

- **Aceite:** Dado a nova recusada pela prefeitura · Então a antiga continua emitida. Motivo curto, falta de `nfse.cancel`, valor acima do
  total da venda ou função desligada · Então nada é enviado.
- **Teste:** `NfseSubstituicaoTest` — *"UC-NFSD-11 · …"* (lane `nfse-pest`).
- **Status: 🧪**

## UC-NFSD-12 · A nota nacional tem PDF nosso, no modelo oficial `must` `[T0]` `[fiscal]`

- **Dado** uma NFS-e nacional autorizada, sem PDF devolvido pela Receita
- **Quando** abro ou mando o PDF
- **Então** sai uma página com o que está no XML autorizado, na ordem e com as palavras da nota técnica, com o QR Code; a cancelada sai marcada. Sem XML autorizado não há PDF, e a nota de outra empresa não abre
- **Por quê:** NT SE/CGNFS-e 008/2026: quem imprime o DANFSe é o sistema do emitente
- **Teste:** `Modules/NFSe/Tests/Feature/DanfseTest.php`
- **Status:** 🧪 local, 2026-12-31

## Fora do contrato por enquanto

- `[BACKLOG]` cancelamento mantém o registro (status `cancelada`, sem `forceDelete` — charter
  Anti-hooks) — exige banco + provider; entra com a lane NFSe MySQL.
- `[BACKLOG]` reemitir só quando `status === 'erro'` — decisão de cliente (`Show.tsx`).
- `[BACKLOG]` observação, **não corrigida aqui**: o filtro da lista aceita `autorizada`,
  `pendente` e `rejeitada`, mas `statusLabel()` não tem rótulo para eles (cai no valor cru). Fica
  registrado; se é defeito ou dado que nunca ocorre é decisão do dono do módulo.
