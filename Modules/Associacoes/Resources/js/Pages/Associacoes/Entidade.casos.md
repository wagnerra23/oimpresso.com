---
id: modules-associacoes-pages-associacoes-entidade-casos
casos: Plataforma · Entidade · /associacoes/mapa/{id}
irmaos: Entidade.charter.md (lei) · Entidade.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: dado interno de uma entidade aberto a quem não é superadmin; empresa criada duas vezes; prazo do MROSC prometido antes da hora.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest (MySQL) rodar EntidadesDaPlataformaContratoTest, PrioridadeDaEntidadeTest e CompletarDossiesContratoTest."
related_us: [US-ASSOC-030]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-ENT-13; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Plataforma · Entidade (`/associacoes/mapa/{id}`)

> **Âncora:** ADR 0477. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ENT-00 | só o superadmin abre e grava | must | `EntidadesDaPlataformaContratoTest` |
| UC-ENT-01 | entidade de outra empresa → 404 | must | `EntidadesDaPlataformaContratoTest` |
| UC-ENT-02 | contato registrado sobe a prioridade | must | `EntidadesDaPlataformaContratoTest` |
| UC-ENT-03 | próximo passo, oportunidades e documentos no `interno` | must | `EntidadesDaPlataformaContratoTest` |
| UC-ENT-04 | pesquisa de nível e alcance pelo MROSC | must | `EntidadesDaPlataformaContratoTest` · `PrioridadeDaEntidadeTest` |
| UC-ENT-05 | descartar / não contatar / voltar à fila | must | `EntidadesDaPlataformaContratoTest` |
| UC-ENT-06 | ativar como cliente com confirmação, idempotente | must | `EntidadesDaPlataformaContratoTest` |
| UC-ENT-07 | um caminho só para criar a empresa | must | `EntidadesDaPlataformaContratoTest` |
| UC-ENT-08 | `interno` do Gerente no formato novo, sem apagar o legado, idempotente | must | `CompletarDossiesContratoTest` |
| UC-ENT-09 | fichas de associação ligadas ao mapa por CNPJ ou sigla+UF | must | `CompletarDossiesContratoTest` |
| UC-ENT-10 | relatório de leis por entidade e UFs/cidades sem lei | should | `CompletarDossiesContratoTest` |
| UC-ENT-11 | comando simula por padrão e grava só com `--aplicar` | must | `CompletarDossiesContratoTest` |
| UC-ENT-12 | import da pesquisa aceita próximo passo e presidente/contato | should | `CompletarDossiesContratoTest` |

---

## UC-ENT-00 · só o superadmin abre e grava · `must`
- **Aceite:** Quem edita associações mas não é superadmin recebe 403 em todas as abas e ações; o superadmin abre Dados, Pesquisa, Documentos, Contatos e Ativação.
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php`
- **Status: 🧪**

## UC-ENT-01 · entidade de outra empresa → 404 · `must`
- **Aceite:** Dado uma entidade da 99 · Quando o superadmin na 98 abre ou grava · Então 404 e nada muda.
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php`
- **Status: 🧪**

## UC-ENT-02 · contato registrado sobe a prioridade · `must`
- **Aceite:** Registrar "respondeu" grava `{data, canal, texto, resultado}` em `interno.contatos`, o próximo passo em `proxPasso` e a entidade SC vai de 4 para 8 pontos; data no futuro é recusada.
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php`
- **Status: 🧪**

## UC-ENT-03 · próximo passo, oportunidades e documentos · `must`
- **Aceite:** Oportunidade grava `{titulo, detalhe, situacao}`; documento grava `{tipo, nome, em, validade, url}` e exige link completo; tirar remove da lista.
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php`
- **Status: 🧪**

## UC-ENT-04 · pesquisa de nível e alcance pelo MROSC · `must`
- **Aceite:** 5 dos 9 itens do nível 1 = "Nível 0 · faltam 4 para o 1"; os 9 = nível 1; nível 3 sem o 2 não vale. Grava `interno.pesquisa = {data, nivel, itens}`. MROSC (Lei 13.019, art. 33, V, a): Município 1 ano, DF 2, Estados e União 3; CNPJ de 04/01/2024 mostra "Estado e União a partir de 04/01/2027"; só o mês conhecido conta do último dia.
- **Teste:** `EntidadesDaPlataformaContratoTest` · `PrioridadeDaEntidadeTest`
- **Status: 🧪**

## UC-ENT-05 · descartar / não contatar / voltar à fila · `must`
- **Aceite:** "Não contatar" tira da fila (sem posição); "Voltar para a fila" devolve.
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php`
- **Status: 🧪**

## UC-ENT-06 · ativar como cliente, idempotente · `must`
- **Aceite:** Sem confirmação nada é criado. Confirmado: cria a ficha na plataforma (CNPJ, plano, notas "Vinda das Entidades da plataforma"), chama `EmpresaDaAssociacao::criar` uma vez, marca `ativada_em` e a entidade sai da fila como cliente. Ativar de novo não cria nada.
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php`
- **Status: 🧪**

## UC-ENT-07 · um caminho só para criar a empresa · `must`
- **Aceite:** `AtivarEntidade` chama `EmpresaDaAssociacao::criar`, nunca `createNewBusiness`, e não grava `empresa_id` (só o `VinculoDaAssociacao` grava).
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php`
- **Status: 🧪**

## UC-ENT-08 · `interno` do Gerente no formato novo, sem apagar o legado · `must`
- **Aceite:** Dado uma entidade com `dataContato`, `canal`, `obsContato`, `contato` = "respondeu", `recursos`, `utilPublica` = "municipal", `sigef` = "pré-cadastro" e `temHomens` · Quando `associacoes:completar-dossies --aplicar` roda · Então `contatos` ganha 1 item `{data ISO, canal whatsapp, resultado respondeu, por 'gerente (importado)'}`, `oportunidades` ganha "Recursos em andamento" (em_andamento), `pesquisa` ganha `utilidade_publica = mun` e `cadastro_estadual = pre` (sem itens: segue "a avaliar"), `publico.homens` = true, e todas as chaves legadas continuam lá. Rodar de novo não duplica nada. "A contatar" não vira histórico.
- **Teste:** `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php` — `UC-ENT-08`
- **Status: 🧪**

## UC-ENT-09 · fichas ligadas ao mapa · `must`
- **Aceite:** Ficha com CNPJ casa pelos dígitos; ficha sem CNPJ casa por sigla + UF entre as linhas sem CNPJ; ficha sem par é relatada ("sem CNPJ e a sigla+UF não está no mapa"); linha já ligada a outra ficha não é tocada (conflito). Só grava `associacao_id` vazio. Nada da empresa 99 é lido nem gravado.
- **Teste:** `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php` — `UC-ENT-09`
- **Status: 🧪**

## UC-ENT-10 · relatório de leis · `should`
- **Aceite:** Para cada entidade, conta as leis da Biblioteca: federais todas, estaduais da UF dela, municipais da cidade (pelo slug); sem UF não há estadual. Lista as UFs sem lei estadual e as cidades sem lei municipal, com quantas entidades cada.
- **Teste:** `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php` — `UC-ENT-10`
- **Status: 🧪**

## UC-ENT-11 · simula por padrão · `must`
- **Aceite:** `associacoes:completar-dossies --business=<plataforma>` sem `--aplicar` imprime o relatório e não grava; com `--aplicar` grava numa transação; em produção pede confirmação; a segunda rodada diz "Nada a gravar".
- **Teste:** `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php` — `UC-ENT-11`
- **Status: 🧪**

## UC-ENT-12 · import da pesquisa: próximo passo e presidente/contato · `should`
- **Aceite:** Cabeçalho "Próximo passo" (ou `proxPasso`) grava `interno.proxPasso`; "Presidente / contato" grava `interno.lider`; "Sobe no MROSC em" e "Alcance pelo MROSC" são ignorados (são calculados).
- **Teste:** `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php` — `UC-ENT-12`
- **Status: 🧪**

## UC-ENT-13 · Depois das 21h, contato e pesquisa usam a data de hoje `[must]`
- **Persona:** quem registra o contato à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando registro o contato ou salvo a pesquisa sem data · Então a data enviada é 20/12.
- **Teste:** `tests/js/associacoes-hoje-no-fuso-do-brasil.test.tsx` — `UC-ENT-13` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## Histórico

- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": tabela de documentos rola no celular, cabeçalhos com `scope` e erros anunciados. Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
