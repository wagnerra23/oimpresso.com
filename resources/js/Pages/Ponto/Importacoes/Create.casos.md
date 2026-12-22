---
id: resources-js-pages-ponto-importacoes-create-casos
casos: Enviar arquivo AFD/AFDT do relógio · /ponto/importacoes/novo
irmaos: Create.charter.md (lei) · SDD-espelho-e-jornada-v1.0.md §5.3 F7 + §6.4 (contrato)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é o único caminho de entrada de marcação vinda de REP-A — e reimportar o mesmo arquivo duas vezes duplicaria jornada.
owner: wagner
last_run: "2026-12-14"
last_run_ci: "69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

# Casos de Uso & Aceite — Enviar arquivo AFD/AFDT

> **Âncora:** `CU-PONTO-10` (§6.4) do
> [SDD](../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md) + **US-PONTO-002**
> (*"importação idempotente"*) · **Portaria MTP 671/2021 Anexo I** (rastreabilidade) ·
> [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) (storage
> segregado por tenant). Fonte 4 (Delphi) **ausente** — SDD §0.1.
>
> 🔗 **Não duplica as telas irmãs.** `Importacoes/Show.casos.md` cobre a **não-duplicação de
> marcação** (`UC-IMPSH-01`) e a **dedup escopada** (`UC-IMPSH-02`); `Importacoes/Index.casos.md`
> cobre a **lista**. Aqui entra o que é do **envio**: o que o operador vê ao reenviar, e onde o
> arquivo é guardado.
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Ponto · MySQL)` — **advisory**: fica vermelha
> visível, não bloqueia merge (SDD §8.1).
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-IMPCRE-01 | Reenviar arquivo já importado é recusado identificando o original | must | `CU-PONTO-10` + US-PONTO-002 | `ImportacaoCreateContratoTest` | ✅ verde na lane |
| UC-IMPCRE-02 | O arquivo enviado fica guardado em área do meu empregador | must `[T0]` | Portaria 671 Anexo I + ADR 0093 | `ImportacaoCreateContratoTest` | ✅ verde na lane |
| UC-IMPCRE-03 | Arrastar e soltar entrega o arquivo ao mesmo campo, e o envio travado diz o motivo | should | gap do scorecard (drag-and-drop) + PRE-MERGE-UI (botão travado com motivo) | `ponto-usabilidade-onda-f.test.tsx` | 🧪 teste cita o UC, sem veredito |
| UC-IMPCRE-04 | O AFD enviado vai para disco privado e só quem importa AFD baixa o original | must `[T0]` | LGPD Art. 46 + ADR 0093 + `CU-PONTO-12` | `ImportacaoCreateContratoTest` | ⬜ nasce no lote 0.5 (2026-12-22) |
| UC-IMPCRE-05 | Os AFD antigos saem da pasta pública por comando com dry-run e idempotente | must | LGPD Art. 46 | `ImportacaoCreateContratoTest` | ⬜ nasce no lote 0.5 (2026-12-22) |

**[BACKLOG]:**

- `[BACKLOG]` Recusa de arquivo com extensão/tamanho inválidos (`ImportacaoAfdRequest`:
  `mimes:txt,csv`, `max` de `pontowr2.afd.max_filesize_mb`). É contrato de validação de formulário
  — vira UC quando [W] confirmar que a lista de formatos aceitos é parte do contrato de negócio e
  não configuração ajustável.
- `[BACKLOG]` O processamento em si (`ProcessarImportacaoAfdJob`) — o job recebe `$businessId` no
  construtor conforme ADR 0093 (fila não tem `session()`). Testar o job é caso de **serviço**, não
  de tela; pertence a um `*ServiceTest`, não a este trio.

---

## UC-IMPCRE-01 · Reenviar arquivo já importado é recusado identificando o original · `must`

- **Persona:** RH que não lembra se já subiu o arquivo do relógio deste mês. Reenviar por engano
  é o erro mais provável desta tela — e duplicar marcação corrompe a apuração de todo o período.
- **Aceite:** Dado um arquivo já importado no meu business · Quando envio o **mesmo** arquivo de
  novo · Então o envio é **recusado** e a mensagem identifica a importação original.
- **Teste:** `Modules/Ponto/Tests/Feature/ImportacaoCreateContratoTest.php` — `UC-IMPCRE-01`.
- **Contrato:** `CU-PONTO-10` (SDD §6.4, *"importar o mesmo arquivo 2× não duplica marcação"*) ·
  US-PONTO-002 (*"importação idempotente"*) · F7 (§5.3, dedup por `sha256` **antes** de gravar).
- **Complementa, não duplica, o `UC-IMPSH-01`:** aquele prova o **efeito** (não duplicou
  marcação); este prova o **feedback ao operador** (foi recusado, e ele consegue achar a
  importação original). São coisas diferentes: uma dedup silenciosa que aceita o upload e não faz
  nada passaria no primeiro e falharia neste — e é justamente o comportamento que deixa o RH sem
  saber se entrou.
- **Regressão que defende:** a dedup roda **antes** do `store()` do arquivo. Inverter a ordem
  (gravar primeiro, deduplicar depois) deixa lixo no disco a cada reenvio, e o operador continua
  sem resposta clara.
- **Nota de escrita:** o assert é *"não é sucesso + a contagem não subiu"*, não um status HTTP
  cravado — trocar o `back()->withErrors` por outro mecanismo de recusa é correção legítima.
- **Status: 🧪 sem veredito.**

---

## UC-IMPCRE-02 · O arquivo enviado fica guardado em área do meu empregador · `must` `[T0]`

- **Persona:** auditor do MTE pedindo o arquivo original que originou as marcações. A Portaria
  exige poder apresentá-lo — e apresentá-lo **sem** entregar junto o de outro empregador.
- **Aceite:** Dado que envio um arquivo válido · Quando a importação é registrada · Então o
  caminho gravado aponta para a área do **meu** business.
- **Teste:** `ImportacaoCreateContratoTest.php` — `UC-IMPCRE-02`.
- **Contrato:** F7 (§5.3, *"`store()` em `local` sob `ponto/importacoes/{businessId}` — storage
  segregado por tenant"*; desde 2026-12-22 o disco é o privado, ver `UC-IMPCRE-04`, e a subpasta por
  empregador continua) · Portaria MTP 671/2021 Anexo I (rastreabilidade) ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** o isolamento de **arquivo** é a única camada Tier 0 do módulo que
  **não** é defendida por global scope — é uma string de path montada à mão no controller. Trocar
  `"ponto/importacoes/{$businessId}"` por um diretório único (uma "simplificação" plausível num
  refactor) põe arquivos de todos os empregadores na mesma pasta, e a rota
  `GET /ponto/importacoes/{id}/original` passa a servir de lá. Nenhum scope Eloquent pega isso.
- **Nota de escrita:** o assert verifica que o caminho **contém o id do meu business**, não a
  string literal inteira — reorganizar a árvore de storage é legítimo; misturar tenants não é.
- **Status: 🧪 sem veredito.**

- 2026-12-12 · revalidado na onda de usabilidade do Ponto (PR claude/ux-ponto): mudanças só de apresentação (header canon, rótulos acessíveis, confirmação no DS, feedback de erro no campo). Nenhum UC muda de aceite nem de status.

---

## UC-IMPCRE-04 · O AFD enviado vai para disco privado e só quem importa AFD baixa o original · `must` `[T0]`

- **Persona:** o RH que importa o AFD do relógio; o auditor que pede o arquivo original. O AFD traz
  CPF, PIS e as batidas de todos os colaboradores.
- **Aceite:** Dado que envio um AFD · Quando a importação é registrada · Então o arquivo fica no disco
  privado do Ponto (`Importacao::discoPrivado()`, fora do webroot) e nada vai para `public/uploads`;
  quem tem `ponto.importacoes.manage` baixa o arquivo íntegro pela rota
  `GET /ponto/importacoes/{id}/original`; quem só acessa o Ponto abre o detalhe (200) e recebe 403 no
  download; o AFD de **outro** empregador responde 404.
- **Teste:** `ImportacaoCreateContratoTest.php` — os dois `UC-IMPCRE-04`.
- **Contrato:** LGPD Art. 46 (segurança do dado pessoal) · ADR 0093 · `CU-PONTO-12` (404 para id alheio).
- **Regressão que defende:** o disco `local` deste app aponta para `public_path('uploads')`
  (`config/filesystems.php`), que o webserver serve sem login. Até 2026-12-22 o `store()` gravava lá.
  O caso confere a raiz do disco **antes** do `Storage::fake`.
- **Status: ⬜** — veredito pendente da lane.

## UC-IMPCRE-05 · Os AFD antigos saem da pasta pública por comando com dry-run e idempotente · `must`

- **Persona:** o [W], antes de rodar em produção.
- **Aceite:** Dado um AFD antigo em `public/uploads` · Quando rodo `ponto:afd-mover-privado --dry-run`
  · Então ele é listado e nada muda; sem `--dry-run`, vai para o disco privado com o mesmo conteúdo e
  sai do público; rodar de novo não tem o que mover. O caminho gravado na importação não muda.
- **Teste:** `ImportacaoCreateContratoTest.php` — `UC-IMPCRE-05`.
- **Status: ⬜** — veredito pendente da lane. Em produção só depois de o [W] ver o dry-run.

## UC-IMPCRE-03 · Arrastar e soltar entrega o arquivo ao mesmo campo, e o envio travado diz o motivo · `should`

- **Aceite:** Dado a tela de nova importação · Quando solto um arquivo na área do campo · Então ele preenche o mesmo campo `arquivo` do envio de sempre; sem arquivo escolhido, a tela escreve "Escolha o arquivo para liberar o envio." ao lado do botão travado.
- **Teste:** [`tests/js/ponto-usabilidade-onda-f.test.tsx`](../../../../../tests/js/ponto-usabilidade-onda-f.test.tsx) — `UC-IMPCRE-03`.
- **Âncora:** gap do scorecard (drag-and-drop) + PRE-MERGE-UI (botão travado com motivo).
- **Só apresentação:** nenhuma prop, rota ou endpoint novo.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

- 2026-12-14 · revalidado na onda F de usabilidade do Ponto (PR claude/admiring-brahmagupta-n35u12-ponto): só apresentação — arrastar e soltar, motivo do envio travado, texto do "Como funciona" sem jargão. Nenhuma regra de marcação, banco de horas, apuração ou fechamento mudou; nenhum UC antigo muda de aceite nem de status.
