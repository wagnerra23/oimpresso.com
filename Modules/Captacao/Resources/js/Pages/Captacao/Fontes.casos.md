---
id: modules-captacao-pages-captacao-fontes-casos
casos: Captação · Fontes de recurso · /captacao/fontes
irmaos: Fontes.charter.md (lei) · Fontes.tsx (tela)
tecnica: Caso de uso = narrativa de quem cadastra + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação perde edital e emenda por não saber o que está aberto e até quando; e fonte de uma empresa aparecendo em outra é vazamento Tier 0.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — o trio nasce junto com o código da onda 2. O veredito entra quando a lane verticais-pest (MySQL) rodar CaptacaoFontesProjetosContratoTest."
related_us: [US-CAPT-002, US-CAPT-008, US-CAPT-009]
---

# Casos de Uso & Aceite — Captação · Fontes de recurso (`/captacao/fontes`)

> **Âncora:** ADR 0452 D1 (acesso), D2 (Tier 0) e D4 (dados). Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CAPTF-00 | item "Fontes de recurso" no menu, mesma regra da rota | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTF-01 | cadastro de fonte (inclusive emenda parlamentar) na empresa da sessão | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTF-02 | empresa 99 não vê nem edita fonte da 98; nome único por empresa | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTF-03 | gravar exige `captacao.editar` | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTF-04 | tipo fora da lista recusado; desativar não apaga | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTF-05 | a fonte mostra projetos, aportes e emendas ligados a ela | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTF-06 | fonte do tipo chamamento público (MROSC) | must | `CaptacaoGestaoProjetoContratoTest` |

---

## UC-CAPTF-00 · Chegar à tela pelo menu `[T0]` · `must`
- **Persona:** diretoria da associação abrindo o sistema.
- **Aceite:** Dado usuário com `captacao.access` numa empresa com o pacote `captacao_module` · Quando o menu é montado · Então o dropdown "Captação" tem o item que leva a `/captacao/fontes`. Sem o pacote, o item some e a rota responde 403.
- **Regressão que defende:** tela que responde 200 e ninguém alcança.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTF-01 · Cadastrar uma fonte `[T0]` · `must`
- **Persona:** voluntária da associação registrando a emenda que o deputado indicou.
- **Aceite:** Dado tipo `emenda_parlamentar`, nome, órgão e prazo · Quando cadastra · Então a fonte nasce ativa na empresa da sessão — nunca na empresa vinda do request — e aparece na lista filtrada pelo tipo.
- **Regressão que defende:** fonte gravada em outra empresa; emenda parlamentar sem lugar no catálogo.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTF-02 · Isolamento entre empresas `[T0]` · `must`
- **Persona:** usuário de outra empresa com o mesmo módulo.
- **Aceite:** Dado uma fonte da empresa 98 · Quando um usuário da 99 abre a lista ou tenta editá-la · Então ela não aparece e a edição responde 404 sem mudar nada. O mesmo nome pode existir na 99; repetido dentro da mesma empresa é recusado.
- **Regressão que defende:** vazamento Tier 0 (ADR 0093).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTF-03 · Gravar exige permissão de edição · `must`
- **Persona:** membro da diretoria só com leitura.
- **Aceite:** Dado `captacao.access` sem `captacao.editar` · Quando abre a lista, tenta cadastrar ou editar · Então vê a lista e as duas ações respondem 403.
- **Regressão que defende:** quem só consulta alterando o catálogo.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTF-04 · Lista fechada de tipos e fonte que não se apaga · `must`
- **Persona:** quem cadastra.
- **Aceite:** Dado um tipo fora de `Fonte::TIPOS` · Quando cadastra · Então o servidor recusa no campo. Dado uma fonte · Quando é desativada · Então continua no banco, marcada como inativa.
- **Regressão que defende:** aporte da onda 3 apontando para fonte apagada.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTF-05 · O que está ligado à fonte · `must`
- **Persona:** diretoria conferindo o que saiu de cada edital ou emenda.
- **Aceite:** Dado uma fonte com um projeto, um aporte na lista, um aporte retirado e duas emendas · Quando a lista carrega · Então a fonte mostra 1 projeto, 1 aporte e 2 emendas, com link para os projetos e as emendas daquela fonte.
- **Regressão que defende:** fonte que não diz para que serviu; contar aporte retirado.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

---

## UC-CAPTF-06 · Fonte do tipo chamamento público (MROSC) · `must`
- **Persona:** quem cadastra o edital de chamamento público da prefeitura.
- **Aceite:** Dado o tipo "Chamamento público (MROSC)" · Quando cadastra a fonte · Então grava com esse tipo.
- **Regressão que defende:** chamamento cadastrado como "outro" e sumindo dos filtros.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Escolher a fonte `emenda_parlamentar` já ligada à emenda acompanhada em `/captacao/emendas` (US-CAPT-006 entregue; ligação automática na US-CAPT-007).
- **[BACKLOG]** Aviso de prazo de inscrição perto do fim também no painel, não só na lista.

## Trilha do tempo
- 2026-12-02 · [CC] ADR 0470: tipo chamamento público (MROSC) — UC-CAPTF-06.
- 2026-12-01 · [CC] trio carimbado por `criar-tela.mjs` e preenchido com a onda 2 da ADR 0452 (US-CAPT-002).
- 2026-12-02 · [CC] US-CAPT-008: tela ligada às outras da Captação (links e filtros por projeto/fonte).
