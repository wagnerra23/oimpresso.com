---
id: modules-captacao-pages-captacao-projeto-casos
casos: Captação · Projeto · /captacao/projetos/{id}
irmaos: Projeto.charter.md (lei) · Projeto.tsx (tela)
tecnica: Caso de uso = narrativa de quem toca o projeto + critério de aceite verificável (Dado/Quando/Então)
por_que: edital perdido por prazo, documento exigido esquecido e etapa sem dono são o que derruba projeto de associação pequena; etapa ou documento de uma empresa aparecendo em outra é dano Tier 0.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — o trio nasce junto com o backend da ADR 0470. O veredito entra quando a lane MySQL rodar CaptacaoGestaoProjetoContratoTest."
related_us: [US-CAPT-009, US-CAPT-010, US-CAPT-011]
---

# Casos de Uso & Aceite — Captação · Projeto (`/captacao/projetos/{id}`)

> **Âncora:** ADR 0470 (gestão dos projetos), ADR 0452 D2 (Tier 0) e D8 (contato da mesma empresa). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CAPTG-00 | página do projeto: situação, valores, prazos e caminho da prestação | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-01 | etapa criada, editada, concluída e reaberta | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-02 | reordenar exige todas as etapas do projeto, uma vez cada | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-03 | responsável da etapa é contato da mesma empresa | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-04 | exigência do edital com documento anexado e atendida | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-05 | progresso = etapas concluídas + exigências atendidas | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-06 | empresa 99 não abre nem altera projeto, etapa ou exigência da 98 | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-07 | gravar exige `captacao.editar` | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-08 | próximo prazo = etapa aberta mais cedo; vencido é urgente | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-09 | "Gerar pelo modelo": declaração do art. 39 em PDF atende a exigência | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-10 | a 99 não gera nem abre a declaração da 98; gerar exige `captacao.editar` | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTG-11 | rubrica de tecnologia com o valor da tabela aprovada × meses | must | `RubricaTecnologiaE1ContratoTest` |
| UC-CAPTG-12 | nenhum valor fora da tabela; plano e duração só da lista; rubrica marcada por coluna (item comum com a descrição dela → 422); proposta recalcula | must | `RubricaTecnologiaE1ContratoTest` |
| UC-CAPTG-13 | só quem edita inclui e vê a prévia (403); outra empresa → 404 | must | `RubricaTecnologiaE1ContratoTest` |
| UC-CAPTG-14 | painel "Anexar documento à exigência": trocar de exigência, gerar pelo modelo ou enviar arquivo, marcar atendida; anexo só na escolhida `[T0]` | must | `CaptacaoGestaoProjetoContratoTest` |

---

## UC-CAPTG-00 · Abrir o projeto · `must`
- **Persona:** líder do projeto abrindo pela lista.
- **Aceite:** Dado um projeto da empresa · Quando abre `/captacao/projetos/{id}` · Então vê situação, valores, instrumento do MROSC, prazo de inscrição (do projeto ou, sem ele, da fonte) e o link da prestação de contas filtrada. A aba vem da URL (`?aba=`), com "etapas" quando não reconhece.
- **Regressão que defende:** projeto sem lugar para ser tocado; link de prestação perdido.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php` · tela: `tests/js/captacao-etapa-responsavel.test.tsx`
- **Status: 🧪**

## UC-CAPTG-01 · Cronograma: criar, editar, concluir e reabrir · `must`
- **Persona:** líder montando o cronograma.
- **Aceite:** Dado o projeto · Quando inclui uma etapa com responsável e prazo · Então ela nasce na empresa do projeto (nunca a do request), no fim da ordem. Editar troca título e prazo e mantém o responsável (só sai com "Trocar"); concluir grava hoje; reabrir limpa. Título vazio é recusado.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTG-02 · Reordenar etapas · `must`
- **Aceite:** Dado duas etapas · Quando envia a nova ordem com as duas · Então a ordem é gravada. Lista incompleta ou com etapa de outro projeto é recusada e nada muda.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTG-03 · Responsável da mesma empresa `[T0]` · `must`
- **Aceite:** Dado um contato da empresa 99 · Quando a 98 o indica como responsável · Então o servidor recusa e a etapa não nasce.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTG-04 · Exigências do edital · `must`
- **Persona:** quem junta os documentos da inscrição.
- **Aceite:** Dado o checklist · Quando inclui "Estatuto registrado" e anexa o PDF · Então a exigência fica atendida e o documento abre por rota própria (`nosniff`). Desmarcar volta a pendente. Arquivo que não é PDF nem foto é recusado.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTG-05 · Progresso · `must`
- **Aceite:** Dado 1 etapa concluída e 2 exigências pendentes · Quando abre · Então o progresso é 33%. Sem etapa nem exigência, não há progresso (vazio, não 0%).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTG-06 · Isolamento entre empresas `[T0]` · `must`
- **Aceite:** Dado projeto, etapa e exigência da empresa 98 · Quando a 99 abre ou altera qualquer um deles (inclusive pela URL de um projeto dela) · Então responde 404 e nada muda no banco.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTG-07 · Permissão de edição · `must`
- **Aceite:** Dado usuário só com `captacao.access` · Quando abre · Então vê a página com `pode_editar` falso, e incluir etapa ou exigência responde 403.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTG-08 · Próximo prazo · `must`
- **Aceite:** Dado uma etapa concluída com prazo amanhã e uma aberta vencida há 2 dias · Quando abre · Então o próximo prazo é a etapa vencida (−2 dias, urgente); a concluída não conta.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTG-09 · Declaração do art. 39 pelo modelo · `must`
- **Aceite:** Dado projeto com exigência do edital · Quando "Ver o modelo" · Então abre o PDF (DomPDF) da declaração do art. 39 da Lei 13.019 com nome, CNPJ e diretoria da associação. Quando "Gerar e anexar" · Então o PDF vira o documento da exigência e ela fica atendida.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTG-10 · Alcance da declaração `[T0]` · `must`
- **Aceite:** A empresa 99 não gera nem abre a declaração do projeto da 98 (404); quem só tem `captacao.access` não gera (403).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## Trilha do tempo
- 2026-12-02 · [CC] trio criado com o backend da ADR 0470 (gestão dos projetos). Layout da tela aguarda o protótipo aprovado por [W].
- 2026-12-02 · [CC] canvas aprovado (CaptProjeto/CaptExigencias/CaptAnexar) implementado; UC-CAPTG-09..10 (art. 39).

## UC-CAPTG-11 · Rubrica de tecnologia pela tabela · `must`

- **Dado** um projeto da associação e a tabela de preços aprovada,
- **Quando** quem edita escolhe plano e duração e inclui,
- **Então** a rubrica entra no plano de trabalho com mensal × meses da tabela e associados ativos de hoje; a prévia faz a mesma conta.
- **Status:** 🧪

## UC-CAPTG-12 · Nenhum valor fora da tabela · `must`

- **Dado** um corpo com valor, plano inventado ou duração fora da lista,
- **Quando** é enviado,
- **Então** o valor do corpo é ignorado e plano ou duração inválidos são recusados. A rubrica é marcada
  por coluna própria (`captacao_plano_itens.origem = rubrica_tecnologia`, com plano e meses), nunca
  pela descrição: o item comum do plano de trabalho com a descrição "Rubrica de tecnologia…" é
  recusado (422), e a proposta em PDF recalcula o valor pela tabela aprovada (se o item gravado
  diverge, usa o recalculado e avisa).
- **Status:** 🧪

## UC-CAPTG-13 · Só quem edita, só a sua empresa `[T0]` · `must`

- **Dado** um usuário sem `captacao.editar` ou de outra empresa,
- **Quando** tenta incluir ou ver a prévia,
- **Então** recebe 403 (sem permissão) ou 404 (outra empresa).
- **Status:** 🧪

## UC-CAPTG-14 · Anexar documento à exigência `[T0]` · `must`
- **Aceite:** Dado um edital com várias exigências · Quando a equipe abre "Anexar" numa delas · Então o painel (canvas CaptAnexar) lista todas com a situação e troca de exigência sem fechar; na declaração do art. 39 escolhe "Gerar pelo modelo" ou "Enviar arquivo pronto"; nas demais envia o arquivo; "Marcar como atendida" atende sem arquivo. O anexo vai só para a exigência escolhida (as outras não mudam) e a 99 recebe 404 ao anexar na exigência da 98.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php` — `UC-CAPTG-14`.
- **Status: 🧪**
