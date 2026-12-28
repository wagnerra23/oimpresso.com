---
id: modules-associacoes-pages-associacoes-mapa-casos
casos: Plataforma · Entidades · /associacoes/mapa
irmaos: Mapa.charter.md (lei) · Mapa.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: dado interno vazando para associação ou para o site; fila de contato errada (entidade que não é candidata no topo, pontos trocados); import apagando o trabalho da plataforma.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest (MySQL) rodar EntidadesDaPlataformaContratoTest e PrioridadeDaEntidadeTest."
related_us: [US-ASSOC-015, US-ASSOC-030]
---

# Casos de Uso & Aceite — Plataforma · Entidades (`/associacoes/mapa`)

> **Âncora:** ADR 0477. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-MAPA-01 | dado interno fica separado do público | must | `DossieDaRedeTest` |
| UC-MAPA-02 | a conta da prioridade, item por item | must | `PrioridadeDaEntidadeTest` |
| UC-MAPA-03 | quem fica fora da fila | must | `PrioridadeDaEntidadeTest` |
| UC-MAPA-04 | lista ordenada, só da empresa da plataforma | must | `EntidadesDaPlataformaContratoTest` |
| UC-MAPA-05 | import do Gerente não apaga o trabalho da plataforma | must | `EntidadesDaPlataformaContratoTest` |
| UC-MAPA-06 | import da pesquisa: dry-run por padrão, casa por CNPJ ou nome | must | `EntidadesDaPlataformaContratoTest` |

---

## UC-MAPA-01 · dado interno fica separado do público · `must`
- **Aceite:** Dado uma entidade do Gerente com liderança no interno · Quando importada · Então a liderança fica só em `interno`, o público não a contém e a abertura vem da Receita quando faltar.
- **Teste:** `DossieDaRedeTest` — `UC-MAPA-01`.
- **Status: 🧪**

## UC-MAPA-02 · a conta da prioridade, item por item · `must`
- **Aceite:** Dado a entidade do canvas (MG, CNPJ de 04/01/2024, respondeu, liderança, homens, verificada) · Quando calculada em 03/12/2026 · Então soma 10 pontos (0 + 4 + 2 + 1 + 1 + 1 + 1); SC vale 4, PR/RS 2; CNPJ incompleto não conta; "não respondeu" vale como mensagem enviada (+1).
- **Teste:** `Modules/Associacoes/Tests/Feature/PrioridadeDaEntidadeTest.php` — `UC-MAPA-02`.
- **Status: 🧪**

## UC-MAPA-03 · quem fica fora da fila · `must`
- **Aceite:** Grupo informal, núcleo, federação, ficha já na plataforma, cliente, CNPJ baixado, descartada e "não contatar" ficam fora, sem posição; tipo vazio conta como associação. A posição é só da fila, por pontos e depois nome.
- **Teste:** `Modules/Associacoes/Tests/Feature/PrioridadeDaEntidadeTest.php` — `UC-MAPA-03`.
- **Status: 🧪**

## UC-MAPA-04 · lista ordenada, só da empresa da plataforma · `must`
- **Aceite:** Dado entidades na 98 e uma na 99 · Quando o superadmin abre `/associacoes/mapa` na 98 · Então vê só as da 98, a AFIBROVACO com 10 pontos antes da SC com 4, o núcleo e a já na plataforma no fim sem posição, e o alcance "Município".
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php` — `UC-MAPA-04`.
- **Status: 🧪**

## UC-MAPA-05 · import do Gerente não apaga o trabalho da plataforma · `must`
- **Aceite:** Dado um próximo passo anotado pela plataforma · Quando o export do Gerente é importado de novo · Então `proxPasso` (e contatos, oportunidades, documentos, pesquisa, cliente) seguem no `interno`, e a liderança nova entra.
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php` — `UC-MAPA-05`.
- **Status: 🧪**

## UC-MAPA-06 · import da pesquisa: dry-run por padrão · `must`
- **Aceite:** `associacoes:importar-pesquisa-sc arquivo.csv` sem `--aplicar` não grava nada; com `--aplicar` atualiza por CNPJ (sem trocar o nome) e por nome, cria a que não existe e nunca grava em outra empresa.
- **Teste:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php` — `UC-MAPA-06`.
- **Status: 🧪**

## Histórico

- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": KPIs de filtro no `KpiCard` do DS; ordem e aba com nome para leitor de tela. Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
