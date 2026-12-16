---
casos: Index — devoluções por causa · /vendas/devolucoes/por-causa
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o relatório soma valor de devolução por setor responsável; a soma, o período e o isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-10"
last_run_ci: "criado em 2026-12-10 (comparação com o mercado: relatório geral por causa): UC-DVCAU-01..06. Servidor em tests/Feature/Domain/Devolucao/DevolucaoPorCausaRelatorioTest.php (lane Domain · Pest, MySQL); tela em tests/js/devolucao-por-causa.test.tsx (Vitest)."
---

# Casos de Uso & Aceite — Index — devoluções por causa

> **Fonte:** comparação da devolução com o mercado (2026-12-09, "relatório geral por causa" parcial) + ADR 0465 (ocorrências) + a aba Rastro (UC-DVOC-32, total por causa de UMA ocorrência).
>
> **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoPorCausaRelatorioTest.php` — tenant 98 × vítima 99, `DatabaseTransactions`, conta à mão no cabeçalho. · tela: `tests/js/devolucao-por-causa.test.tsx` (Vitest).
> **Lane:** `Domain · Pest (MySQL)` — `.github/workflows/domain-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.
>
> **Conta à mão de base:** venda com P placas 10 × 100,00 · B banner 1 × 500,00 · K adesivo 4 × 25,00.
> DV-a: devolver 3 P (Produção) = 300,00 + abater 10% B (Comercial) = 50,00 · DV-b: devolver 1 K (Transporte) = 25,00 ·
> DV-c: devolver 2 P (Produção) = 200,00, confirmada sem receber · DV-d: devolver 1 P (Arte) = 100,00, cancelada.

## UC-DVCAU-01 · Somar as efetivadas por causa no mês `[V0]` `[must]`
- **Narrativa:** O gerente quer saber, no fim do mês, quanto devolveu e abateu e por culpa de qual setor. Abre "Por causa" na lista de devoluções e vê uma linha por causa, com quantas devoluções e o valor.
- **Aceite:** Dado DV-a e DV-b efetivadas no mês · Quando abre `/vendas/devolucoes/por-causa` (período padrão, o mês atual) · Então "Efetivadas" tem Produção 1 ocorrência, devolvido 300,00, valor 300,00 · Comercial 1, abatido 50,00, valor 50,00 · Transporte 1, devolvido 25,00 · Arte e Cliente 0 · total 2 ocorrências (DV-a conta uma vez, mesmo com duas causas), devolvido 325,00, abatido 50,00, valor 375,00 · Na tela, cada causa aparece com o valor formatado e a linha de total.
- **Teste:** `DevolucaoPorCausaRelatorioTest` — `UC-DVCAU-01`. · tela: `devolucao-por-causa.test.tsx` — `UC-DVCAU-01`.
- **Status: 🧪**

## UC-DVCAU-02 · Aguardando recebimento separado; canceladas fora `[V0]` `[must]`
- **Narrativa:** Uma devolução confirmada cuja mercadoria ainda não chegou não deve inflar o que já saiu do cliente; uma cancelada não conta.
- **Aceite:** Dado DV-c confirmada sem receber e DV-d cancelada · Quando abre o relatório do mês · Então "Aguardando recebimento" tem Produção 1, devolvido 200,00 (total 1, valor 200,00) · "Efetivadas" segue 2 ocorrências e 375,00 · Arte segue 0 nos dois grupos (DV-d não entra) · Na tela, o grupo sem nada mostra "Nada aguardando recebimento no período."
- **Teste:** `DevolucaoPorCausaRelatorioTest` — `UC-DVCAU-02`. · tela: `devolucao-por-causa.test.tsx` — `UC-DVCAU-02`.
- **Status: 🧪**

## UC-DVCAU-03 · Período e mês a mês `[V0]` `[must]`
- **Narrativa:** O gerente compara meses: escolhe De/Até e vê só o que caiu no período; com mais de um mês, a tabela "Mês a mês" mostra cada causa em cada mês.
- **Aceite:** Dado DV-b com a efetivação no mês passado · Quando abre o mês atual · Então Transporte 0 e total 1 ocorrência, 350,00 · Quando abre do dia 1 do mês passado ao fim do mês atual · Então Transporte volta (total 2, 375,00) e "Mês a mês" tem os dois meses: o passado com Transporte 25,00 (1), o atual com Produção 300,00 e Comercial 50,00 (total 1, 350,00) · Período invertido é desvirado; mais de 2 anos é cortado e `filtros.cortado` vem ligado · Na tela, "Ver" e "Este mês" pedem a rota com `inicio`/`fim`, e "Mês a mês" só aparece com mais de um mês.
- **Teste:** `DevolucaoPorCausaRelatorioTest` — `UC-DVCAU-03`. · tela: `devolucao-por-causa.test.tsx` — `UC-DVCAU-03`.
- **Status: 🧪**

## UC-DVCAU-04 · Isolamento por empresa `[T0]` `[must]`
- **Narrativa:** Uma empresa nunca vê no relatório devolução de outra, nem pelo filtro de local.
- **Aceite:** Dado uma devolução efetivada no tenant 99 (Produção, 40,00) no mesmo mês · Quando o 98 abre o relatório · Então os números do 98 são os do UC-DVCAU-01 (nada de 40,00) · Quando o 98 passa `local` = local do 99 · Então o filtro é ignorado (os números seguem os do 98) e o local do 99 não está na lista · O serviço chamado com a empresa 99 traz só os 40,00 dela.
- **Teste:** `DevolucaoPorCausaRelatorioTest` — `UC-DVCAU-04`.
- **Status: 🧪**

## UC-DVCAU-05 · Permissão e "só as minhas" `[T0]` `[must]`
- **Narrativa:** Quem não mexe com devolução não vê o relatório; quem só pode ver as próprias devoluções vê só as que registrou.
- **Aceite:** Dado um usuário sem `access_sell_return` nem `access_own_sell_return` · Quando abre o relatório · Então 403 · Dado um usuário com só `access_own_sell_return` · Quando abre · Então `so_as_minhas` vem ligado e as devoluções registradas por outro usuário não entram (efetivadas 0) · Abrir o relatório não grava nada (contagem de ocorrências e de lançamentos igual antes e depois).
- **Teste:** `DevolucaoPorCausaRelatorioTest` — `UC-DVCAU-05`.
- **Status: 🧪**

## UC-DVCAU-06 · Avisos e local na tela `[should]`
- **Narrativa:** A tela avisa quando o período foi cortado e quando a pessoa está vendo só as próprias devoluções; com mais de um local, mostra o filtro de local.
- **Aceite:** Dado `filtros.cortado` e `so_as_minhas` ligados · Então aparecem "O período foi limitado a 2 anos" e "Mostrando só as devoluções que você registrou" · Com um local só, o filtro de local não aparece; com dois, aparece · Com o local escolhido nos filtros, "Ver" manda `local` na rota.
- **Teste:** tela: `devolucao-por-causa.test.tsx` — `UC-DVCAU-06`.
- **Status: 🧪**
