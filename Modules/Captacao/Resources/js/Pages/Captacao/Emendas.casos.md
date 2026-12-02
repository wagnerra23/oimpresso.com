---
id: modules-captacao-pages-captacao-emendas-casos
casos: Captação · Emendas parlamentares · /captacao/emendas
irmaos: Emendas.charter.md (lei) · Emendas.tsx (tela)
tecnica: Caso de uso = narrativa de quem acompanha a emenda + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação perde emenda indicada por não acompanhar o cadastro e as pendências no SIGEF/SC Transferências dentro do prazo; e emenda de uma empresa aparecendo em outra é vazamento Tier 0.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — o trio nasce junto com o código do lote C2. O veredito entra quando a lane verticais-pest (MySQL) rodar CaptacaoEmendasContratoTest."
related_us: [US-CAPT-006, US-CAPT-008]
---

# Casos de Uso & Aceite — Captação · Emendas parlamentares (`/captacao/emendas`)

> **Âncora:** ADR 0452 D1 (acesso), D2 (Tier 0), D3 (beneficiária em texto, como o proponente) e a decisão [W] de 2026-12-01 registrada no SPEC (US-CAPT-006). Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CAPTE-00 | item "Emendas parlamentares" no menu, mesma regra da rota | must | `CaptacaoEmendasContratoTest` |
| UC-CAPTE-01 | cadastro na empresa da sessão, nascendo indicada; nº único por ano | must | `CaptacaoEmendasContratoTest` |
| UC-CAPTE-02 | CNPJ, tipo de beneficiária, valor e projeto validados | must | `CaptacaoEmendasContratoTest` |
| UC-CAPTE-03 | situação até o pagamento, com SIGEF e valor pago | must | `CaptacaoEmendasContratoTest` |
| UC-CAPTE-04 | pendências do SIGEF com prazo, resolvidas sem apagar | must | `CaptacaoEmendasContratoTest` |
| UC-CAPTE-05 | 99 não vê nem mexe em emenda ou pendência da 98 | must | `CaptacaoEmendasContratoTest` |
| UC-CAPTE-06 | gravar exige `captacao.editar` | must | `CaptacaoEmendasContratoTest` |
| UC-CAPTE-07 | filtro por projeto e por fonte, só da empresa da sessão | must | `CaptacaoFontesProjetosContratoTest` |

---

## UC-CAPTE-00 · Chegar à tela pelo menu `[T0]` · `must`
- **Persona:** presidente da associação abrindo o sistema.
- **Aceite:** Dado usuário com `captacao.access` numa empresa com o pacote `captacao_module` · Quando o menu é montado · Então o dropdown "Captação" tem o item que leva a `/captacao/emendas`. Sem o pacote, o item some e a rota responde 403.
- **Regressão que defende:** tela que responde 200 e ninguém alcança.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php`
- **Status: 🧪**

## UC-CAPTE-01 · Cadastrar a emenda indicada `[T0]` · `must`
- **Persona:** voluntária que recebeu do gabinete o aviso da indicação.
- **Aceite:** Dado deputado, número, ano, beneficiária (entidade sem CNPJ aceita) e valor indicado · Quando cadastra · Então a emenda nasce `indicada` com a data de hoje, na empresa da sessão — nunca na vinda do request, e sem aceitar situação mandada pelo formulário — e aparece na lista com o valor como número. O mesmo número no mesmo ano é recusado; em outro ano é aceito.
- **Regressão que defende:** emenda gravada em outra empresa; emenda em dobro.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php`
- **Status: 🧪**

## UC-CAPTE-02 · Validação do cadastro · `must`
- **Persona:** quem cadastra.
- **Aceite:** Dado CNPJ com dígito errado, tipo de beneficiária fora de município/entidade, valor indicado zero ou projeto de outra empresa · Quando cadastra · Então o servidor recusa no campo. Município com CNPJ válido é aceito e o CNPJ fica gravado.
- **Regressão que defende:** cadastro no SIGEF travado por CNPJ errado; emenda ligada a projeto de outra empresa.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php`
- **Status: 🧪**

## UC-CAPTE-03 · Situação até o pagamento · `must`
- **Persona:** diretoria acompanhando a emenda no SIGEF/SC Transferências.
- **Aceite:** Dado uma emenda indicada · Quando muda para "cadastrada no SIGEF" sem o número do cadastro · Então é recusado; com o número e a data, grava os dois e a data da mudança. Repetir a mesma situação não mexe na data. "Paga" sem valor pago é recusada; com o valor, grava. Situação fora da lista é recusada.
- **Regressão que defende:** emenda dada como paga sem o valor que entrou; cadastro no SIGEF sem número para conferir.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php`
- **Status: 🧪**

## UC-CAPTE-04 · Pendências do SIGEF com prazo · `must`
- **Persona:** quem responde ao órgão.
- **Aceite:** Dado uma emenda em análise · Quando registra uma pendência sem descrição · Então é recusada; com descrição e prazo · Então a pendência aparece na lista com o prazo e a emenda passa a "com pendência" com a data de hoje. Marcar como resolvida grava a data; marcar de novo não mexe; apagar pelo Model lança erro. Fora da fase de cadastro ou análise, a pendência é registrada sem mudar a situação.
- **Regressão que defende:** prazo de pendência perdido; histórico do que o órgão pediu sumindo.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php`
- **Status: 🧪**

## UC-CAPTE-05 · Isolamento entre empresas `[T0]` · `must`
- **Persona:** usuário de outra empresa com o mesmo módulo.
- **Aceite:** Dado uma emenda da 98 com uma pendência · Quando a 99 abre a lista, edita, muda a situação, registra ou resolve pendência · Então a emenda não aparece e tudo responde 404 sem mudar nada — inclusive resolver a pendência da 98 pela URL de uma emenda da própria 99.
- **Regressão que defende:** vazamento Tier 0 (ADR 0093).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php`
- **Status: 🧪**

## UC-CAPTE-06 · Gravar exige permissão de edição · `must`
- **Persona:** membro da diretoria só com leitura.
- **Aceite:** Dado `captacao.access` sem `captacao.editar` · Quando abre a lista ou tenta cadastrar, editar, mudar a situação, registrar ou resolver pendência · Então vê a lista e cada ação responde 403.
- **Regressão que defende:** quem só consulta mudando a situação da emenda.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php`
- **Status: 🧪**

## UC-CAPTE-07 · Emendas do projeto e da fonte `[T0]` · `must`
- **Persona:** quem chega pelo link do projeto ou da fonte.
- **Aceite:** Dado emendas ligadas a dois projetos · Quando abre `/captacao/emendas?projeto=` ou `?fonte=` · Então vê só as daquele projeto ou fonte, com o filtro visível e removível. Id de outra empresa não filtra nada.
- **Regressão que defende:** link do projeto abrindo a lista inteira; filtro revelando dado de outra empresa.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Histórico de cada mudança de situação (hoje fica a data da última) — US-CAPT-007 (planejada).
- **[BACKLOG]** Gabinete do deputado como contato do núcleo — US-CAPT-007.
- **[BACKLOG]** Emenda paga virar aporte do projeto ligado — US-CAPT-007.
- **[BACKLOG]** Alerta de prazo de pendência e de prestação de contas fora desta tela — US-CAPT-007.

## Trilha do tempo
- 2026-12-01 · [CC] trio carimbado por `criar-tela.mjs` e preenchido com o recorte da US-CAPT-006 (lote C2).
- 2026-12-02 · [CC] US-CAPT-008: tela ligada às outras da Captação (links e filtros por projeto/fonte).
