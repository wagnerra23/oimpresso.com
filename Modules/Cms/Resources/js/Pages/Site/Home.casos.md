---
casos: Cms · Site/Home — landing pública (`/`)
irmaos: Home.charter.md (lei) · Home.tsx (código) · Modules/Cms/Tests/Feature/SitePublicoContratoTest.php (defesa)
tecnica: Caso de uso = o que o visitante sem conta precisa receber + critério de aceite verificável (Dado/Quando/Então)
por_que: é a primeira impressão do produto; abrir sem login e trazer o conteúdo do CMS é o contrato, e o shell não pode esperar as seções
owner: wagner
last_run: "2026-12-23"
---

# Casos de Uso & Aceite — Site/Home (`/`)

> **Fonte dos UC:** SPEC Cms **US-CMS-001** (acceptance: `GET /` 200 sem auth, `Site/Home` com
> `testimonials`/`page`/`faqs`/`statistics`) + [charter](Home.charter.md) (Goals: as 4 seções via
> `Inertia::defer`; Non-Goal: não exige login). **Não** o `.tsx`.
> **Status:** ✅ passa · 🧪 teste cita o UC, veredito pendente da lane · ⬜ não verificado · ❌ quebrou.
> Teste: `Modules/Cms/Tests/Feature/SitePublicoContratoTest.php`, lane `verticais-pest` (MySQL).

## UC-SHOME-01 · Abre sem login · `must`
- **Persona:** visitante/prospect sem conta.
- **Fonte:** US-CMS-001 (`GET /` retorna 200 sem auth) · charter Non-Goal "não exige login".
- **Aceite:** Dado um visitante sem sessão · Quando abre `/` · Então recebe 200 com a tela `Site/Home`, sem ir ao login.
- **Status:** 🧪

## UC-SHOME-04 · A Jana apresentada como funcionária virtual · `must`
- **Fonte:** pedido do [W] em 2026-12-22 · `memory/requisitos/Cms/TEXTOS-DE-VENDA.md` §3.4 (tarefas T16 e T18).
- **Aceite:** Dado um visitante sem sessão · Quando abre a página inicial · Então a seção da Jana diz o mesmo que o texto de venda e leva a `/c/page/Jana` · E essa página abre sem login · E página "Jana" editada no painel não é sobrescrita.
- **Teste:** `Modules/Cms/Tests/Feature/CmsPaginaDaJanaTest.php`.
- **Status:** 🧪

## UC-SHOME-02 · Seções do CMS diferidas · `must`
- **Fonte:** US-CMS-001 (props `testimonials`, `page`, `faqs`, `statistics`) · charter Goals ("cada seção CMS vem via `Inertia::defer` per-key e hidrata em segundo turno").
- **Aceite:** Dado a primeira visita · Quando a página chega · Então as 4 seções estão declaradas como diferidas (o shell pinta sem esperá-las) · E quando o navegador pede essas 4 seções · Então as 4 chegam.
- **Status:** 🧪

## UC-SHOME-05 · Texto despublicado não aparece, e a página continua abrindo · `must`
- **Fonte:** pedido do [W] em 2026-12-23 (início e contato respeitam o "publicada" do painel).
- **Aceite:** Dado o texto do início ou do contato despublicado no painel · Quando o visitante abre `/`, `/old` ou `/c/contact-us` · Então recebe 200, sem aquele texto: `/` e o contato mostram o texto padrão da tela, e `/old` fica sem título e sem parágrafo no topo · E o formulário de contato aparece e envia · E com o texto publicado nada muda.
- **Teste:** `Modules/Cms/Tests/Feature/InicioContatoPublicadoTest.php`.
- **Status:** 🧪

## UC-SHOME-03 · Sem texto de exemplo nem promessa sem prova · `must`
- **Fonte:** `memory/requisitos/Cms/TEXTOS-DE-VENDA.md` §0 (regras 1 a 4 e 7) · tabela comercial aprovada por [W] em 2026-12-21.
- **Aceite:** Dado o cadastro ainda com o texto de exemplo do instalador · Quando a atualização roda · Então depoimentos de exemplo ficam desativados, perguntas e contato passam ao português · E o que foi editado no painel fica intocado · E nenhum componente do site traz valor redigido, teste grátis ou depoimento inventado.
- **Teste:** `Modules/Cms/Tests/Feature/CmsSiteSemTextoDeExemploTest.php`.
- **Status:** 🧪

## UC-SHOME-06 · Rastreio só com aceite de cookies · `must`
- **Fonte:** decisão do [W] em 2026-12-22 ("só com aceite de cookies") · ADR 0191 (aviso e cookie de consentimento). Vale para as 4 telas públicas do Cms, a página de contato e as versões `/old`.
- **Aceite:** Dado Analytics, Pixel ou JavaScript livre configurados em Detalhes do site · Quando o visitante ainda não respondeu ou recusou · Então nenhum código sai · E quando aceitou só análise, sai só o Analytics; só marketing, só o Pixel; as duas, também o JavaScript livre · E sem nada configurado não há aviso · E as telas do ERP e o login nunca recebem os códigos.
- **Teste:** `Modules/Cms/Tests/Feature/RastreioComAceiteTest.php` · `tests/js/site-aviso-de-cookies.test.tsx`.
- **Status:** 🧪
