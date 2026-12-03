---
id: modules-associacoes-pages-associacoes-entidade-casos
casos: Plataforma · Entidade · /associacoes/mapa/{id}
irmaos: Entidade.charter.md (lei) · Entidade.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: dado interno de uma entidade aberto a quem não é superadmin; empresa criada duas vezes; prazo do MROSC prometido antes da hora.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest (MySQL) rodar EntidadesDaPlataformaContratoTest e PrioridadeDaEntidadeTest."
related_us: [US-ASSOC-030]
---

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
