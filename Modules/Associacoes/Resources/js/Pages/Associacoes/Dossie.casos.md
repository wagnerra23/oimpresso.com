---
id: modules-associacoes-pages-associacoes-dossie-casos
casos: Dossiê da associação · /associacoes/{id}/dossie
irmaos: Dossie.charter.md (lei) · Dossie.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: dado interno da rede vazando para associação ou para o site; lei errada no dossiê de uma associação.
owner: wagner
last_run: "2026-12-06"
last_run_ci: "_pendente_ — veredito quando a lane Pest (Unit) publicar o manifesto."
related_us: [US-ASSOC-032]
---

# Casos de Uso & Aceite — Dossiê da associação (`/associacoes/{id}/dossie`)

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-DOSSIE-01 | prazos do MROSC pelo tempo de CNPJ (Município 1, DF 2, Estado e União 3) | must | `DossieDaRedeTest` |
| UC-DOSSIE-02 | preço do plano pela faixa de associados ativos | must | `CobrancaVivaFibroTest` |
| UC-ASSOCX-00 | retrato da gestão no visual aprovado [T0] | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCX-01 | MROSC pela Lei 13.019, art. 33, V, a | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCX-02 | alcance do dossiê [T0] | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCX-03 | dados do Gerente de Associações no dossiê (superadmin) | must | `CompletarDossiesContratoTest` |
| UC-ASSOCX-04 | associação vê só liderança, oportunidades e pesquisa do Gerente [T0] | must | `CompletarDossiesContratoTest` |

---

## UC-DOSSIE-01 · prazos do MROSC pelo tempo de CNPJ · `must`
- **Aceite:** Dado uma associação fundada em 12/03/2024 · Quando o dossiê é aberto em 02/12/2026 · Então Município (1 ano) e Distrito Federal (2 anos) aparecem liberados e Estado e União (3 anos, Lei 13.019 art. 33, V, a) a partir de 12/03/2027; sem data de fundação, nenhum prazo é liberado. Corrigido em 2026-12-03 (US-ASSOC-032): o Estado estava com 2 anos.
- **Teste:** `DossieDaRedeTest` — `UC-DOSSIE-01`.
- **Status: 🧪**

## UC-DOSSIE-02 · Preço do plano pela faixa de associados ativos · `must`
- **Aceite:** Dado uma associação na primeira faixa de associados ativos (limites em config/vivafibro.php) · Quando o administrador vê o plano e a cobrança · Então o valor da Associação e da Premium é o da faixa (ver config/vivafibro.php), por faixa de associados ativos; no anual, com desconto (multiplicador em config/vivafibro.php); acima da última faixa, sob consulta.
- **Teste:** `CobrancaVivaFibroTest` — `UC-DOSSIE-02`.
- **Status: 🧪**

## UC-ASSOCX-00 · retrato da gestão no visual aprovado [T0] · `must`
- **Aceite:** Dado uma associação Premium com associada, diretoria e assembleia convocada · Quando abre o dossiê · Então vêm cabeçalho com etiquetas, faixa "Para que serve" e os seis blocos (Prontidão, Documentos e diretoria, Projetos e emendas, Finanças, Assembleias, Leis), cada um com a origem do dado, montados com o `Dossie` comum (US-ASSOC-023); o bloco Finanças lê o Financeiro da empresa da sessão e nada da 99 entra.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCX-00` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCX-01 · MROSC pela Lei 13.019, art. 33, V, a · `must`
- **Aceite:** Dado uma associação fundada em 12/03/2024 · Quando o dossiê é aberto em 02/12/2026 · Então Município (1 ano) e Distrito Federal (2 anos) aparecem liberados e Estado e União (3 anos) a partir de 12/03/2027. Corrige o Estado, que estava com 2 anos. A data que conta é a **abertura do CNPJ**: com a ficha ligada a uma linha do mapeamento que tem a abertura (Receita), vale ela, e não a fundação gravada na ficha (ex.: fundada em 05/09/2023, CNPJ aberto em 12/03/2024 → Estado a partir de 12/03/2027, e a etiqueta diz "CNPJ desde 03/2024"); sem abertura no mapa, vale a data da ficha. A Prontidão usa a mesma data.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCX-01` (US-ASSOC-032); abertura do mapa × fundação em `CompletarDossiesContratoTest.php` — `UC-ASSOCX-01`.
- **Status: 🧪**

## UC-ASSOCX-02 · alcance do dossiê [T0] · `must`
- **Aceite:** A empresa 99 não abre o dossiê da 98 (404); associação sem plano Premium não abre o dela (403).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCX-02` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCX-03 · dados do Gerente de Associações no dossiê · `must`
- **Aceite:** Dado a ficha da plataforma ligada a uma linha do mapeamento (`assoc_mapa.associacao_id`) · Quando o superadmin abre o dossiê dela · Então `gerente.blocos` traz Liderança, Oportunidades mapeadas, Pesquisa de nível, Contatos e Anotações internas, cada um com "origem: Gerente de Associações (plataforma)", e o link para a ficha da entidade. Ficha sem linha ligada: `gerente` = null.
- **Teste:** `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php` — `UC-ASSOCX-03` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCX-04 · a associação vê só o que é dela [T0] · `must`
- **Aceite:** Dado a associação Premium na empresa dela (99), com a ficha da plataforma (98) vinculada à 99 e ligada ao mapa · Quando a diretoria abre o dossiê · Então vêm só Liderança, Oportunidades e Pesquisa; nenhum texto de `obs`/`obsContato`, decisão, pontos de prioridade nem histórico de contatos sai no JSON, e não há link para a ficha da plataforma. Ativada sem compartilhar o diagnóstico, a pesquisa também some. Oportunidade com "não divulgar" no texto (sem acento nem caixa) não sai: fica só "1 oportunidade reservada, veja com a plataforma" (o superadmin vê o texto). A seção inteira do Gerente não sai na impressão ("Baixar PDF (A4)" vai a financiadores). Outra empresa (sem vínculo) não recebe nada do mapa.
- **Teste:** `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php` — `UC-ASSOCX-04` (US-ASSOC-032).
- **Status: 🧪**
