---
owner: W
last_validated: "2026-11-15"
slug: site-runbook-uniafibro
title: "Site — Runbook da página da Uniafibro (uniafibro.com.br) servida pelo app do oimpresso"
type: runbook
module: Site
status: ativo
date: 2026-11-12
related_adrs:
  - 0062-separacao-runtime-hostinger-ct100
---

# RUNBOOK — página da Uniafibro (`uniafibro.com.br`)

## 1. Por que existe

Decisão [W] 2026-11-12: a Uniafibro (União das Associações de Fibromiálgicos de Santa Catarina), que usa o
módulo Fisio, ganha uma página inicial em `uniafibro.com.br`, **hospedada no mesmo servidor e no
mesmo app Laravel do oimpresso.com** (Hostinger — INFRA.md §1), sem site separado nem WordPress.
O app Android do paciente (`com.oimpresso.fisio`) foi renomeado para "Uniafibro" no mesmo dia.

O portal do paciente **continua em `oimpresso.com/fisio/...`**: nenhuma rota do Fisio vai para o
domínio novo.

| Rota | Nome | O que faz |
|---|---|---|
| `GET uniafibro.com.br/` | `uniafibro.home` | página da associação (HTML estático `resources/uniafibro/home.html`) |
| `GET uniafibro.com.br/direitos` | `uniafibro.direitos` | índice de Seus Direitos + Guias Práticos, com busca `?q=` (§6) |
| `GET uniafibro.com.br/direitos/{slug}` | `uniafibro.direitos.pagina` | página gerada de `resources/uniafibro/direitos/{slug}.md` |
| `GET uniafibro.com.br/direitos/{slug}.pdf` | `uniafibro.direitos.pdf` | a mesma página em PDF (dompdf), `throttle:10,1` |
| `GET uniafibro.com.br/{caminho}` | `uniafibro.outros` | 302 para `https://uniafibro.com.br/` (não deixa abrir tela do ERP) |
| `GET www.uniafibro.com.br/{caminho?}` | `uniafibro.www` | 301 para `https://uniafibro.com.br/` |

As rotas ficam em `routes/web.php` **antes** do `/` sem domínio: o roteador devolve a primeira
rota registrada que casa.

## 2. Por que HTML estático (nem Inertia, nem Blade)

O `AppServiceProvider` fixa a raiz das URLs em `config('app.url')` (oimpresso.com). Numa página
Inertia servida em outro domínio, os scripts do Vite viriam de `https://oimpresso.com/build/...`,
outra origem, e o navegador bloquearia por CORS — é o mesmo motivo do 301 de `www.oimpresso.com`
no `.htaccess` raiz. Além disso, o layout Inertia é o shell do oimpresso (título, PWA), não a marca
da associação. A página é HTML + CSS inline, **sem JavaScript, sem analytics**, e o logo é servido
por caminho relativo (`/uniafibro/logo.png`), não por `asset()`. Não é Blade para não somar rota
nova na catraca da migração Blade→React (ADR 0277): o conteúdo não tem nada dinâmico.

## 3. O que o [W] precisa preencher

No próprio `resources/uniafibro/home.html`, marcado com `PREENCHER [W]`:

- **Quem somos** — o texto atual é provisório e neutro. Não acrescentar CNPJ, endereço, diretoria
  ou números sem confirmação.
- **Contato** — trocar o parágrafo marcado na seção Contato (hoje: "serão publicados em breve").
- **App** — está em teste interno na Play; o link entra só quando o app ficar público.

## 4. Hospedagem e DNS

- **hPanel**: `uniafibro.com.br` adicionado como domínio que aponta para o mesmo `public_html`
  do oimpresso.com (alias/parked), com SSL emitido pela Hostinger.
- **Registro.br** (DNS automático): `A` 148.135.133.115 e `AAAA` 2a02:4780:b:1918:0:3609:6c56:2
  para `@` e `www` — ou o que o hPanel indicar no momento.

## 5. Como validar

- Pest: `tests/Feature/Site/UniafibroSiteTest.php` (lane sqlite per-PR, `.github/ci-sqlite-pest.list`).
- Smoke pós-deploy:
  - `curl -sI https://uniafibro.com.br/ | head -1` → `200`
  - `curl -sI https://www.uniafibro.com.br/ | grep -i '^location'` → `https://uniafibro.com.br/`
  - `curl -sI https://oimpresso.com/login | head -1` → igual a antes (regressão do domínio principal).

## 6. Seus Direitos e Guias Práticos (`/direitos`)

Decisão [W] 2026-11-14: conteúdo em Markdown versionado, renderizado no servidor, sem Blade, sem
JavaScript e sem banco. A home continua estática; `/direitos` é o hub, a um clique dela (botão do
topo e item destacado no menu).

- **Onde fica o texto:** `resources/uniafibro/direitos/<slug>.md`. O frontmatter obrigatório está
  em `resources/uniafibro/direitos/_LEIA-ME.md` (arquivo com `_` nunca vira página).
- **Quem renderiza:** `App\Http\Controllers\UniafibroConteudoController` +
  `App\Support\Uniafibro\Conteudo` (CommonMark com `html_input=strip`) +
  `App\Support\Uniafibro\Layout` (moldura HTML, aviso legal, menu). CSS em
  `public/uniafibro/direitos.css`.
- **Aviso legal:** `Layout::AVISO`, versão `Layout::AVISO_VERSAO`. Cada `.md` declara a versão
  com que foi revisado; o teste reprova página com versão diferente.
- **Fonte ajustável:** rádio A / A+ / A++ com `:has()` (18, 20 e 23px). Sem cookie e sem
  JavaScript, a escolha não fica salva entre páginas.
- **Contatos (WhatsApp e e-mail):** `config('uniafibro.contatos')`, com dois slots, `wagner` e
  `giselli`, lidos de `UNIAFIBRO_WAGNER_WHATSAPP`, `UNIAFIBRO_WAGNER_EMAIL`,
  `UNIAFIBRO_GISELLI_WHATSAPP` e `UNIAFIBRO_GISELLI_EMAIL`. Decisão [W] 2026-11-15: *"preenche
  depois"*, então ficam vazios. Slot vazio não aparece; com os dois vazios, nem o botão flutuante
  nem o bloco "Contato" do rodapé são renderizados. A chave do slot é interna: o site não mostra
  nome de pessoa. A home é arquivo estático e não lê config: quando houver contato, ele entra no
  `home.html` à mão.
- **Portal da Associada:** fora do menu até existir a onda 6 da ADR 0451.
- **Revisão do texto:** escrito a partir de fonte oficial (Planalto, INSS, Alesc, FCEE, TJSC),
  com link em cada ponto. Jurisprudência nova só com o [W]. Cada mudança de texto atualiza
  `updated_at`.
- **Teste:** `tests/Feature/Site/UniafibroDireitosTest.php` (lane sqlite), com páginas de exemplo
  em `tests/fixtures/uniafibro-direitos/`.
- **Smoke pós-deploy:** `curl -sI https://uniafibro.com.br/direitos | head -1` → `200`, e o mesmo
  para cada `/direitos/<slug>` e `/direitos/<slug>.pdf`.

## 7. Biblioteca de leis, A rede e Notícias e agenda

Decisão [W] 2026-11-30 (aprovou a prévia): o site reúne as leis e as ações de todas as associações.
O conteúdo vem depois das próprias associações; por enquanto fica versionado em
`resources/uniafibro/rede.php` e é renderizado por `App\Http\Controllers\UniafibroRedeController`
(sem banco, sem JavaScript, mesmo CSS `public/uniafibro/direitos.css`).

| Rota | Nome | O que mostra |
|---|---|---|
| `GET /direitos/leis` | `uniafibro.leis` | leis federais, estadual e cartões das cidades da rede |
| `GET /direitos/leis/{cidade}` | `uniafibro.leis.cidade` | leis de uma cidade (cidade desconhecida → 302 para a biblioteca) |
| `GET /rede` | `uniafibro.rede` | as associações da rede |
| `GET /rede/{associacao}` | `uniafibro.rede.associacao` | encontros, notícias e leis da região de uma associação |
| `GET /noticias` | `uniafibro.noticias` | agenda (só datas futuras) e notícias de todas |
| `GET /oportunidades` | `uniafibro.oportunidades` | caminhos de recurso (Lei 13.019/2014) e agenda anual; dados em `resources/uniafibro/oportunidades.php`, a mesma fonte da prontidão do painel |

Regras de conteúdo (cabeçalho do `rede.php`): lei só "em vigor" com link do site oficial; sem link
é "em verificação". Associação só com dado público. Notícia e evento só com aprovação [W], sem
nome ou foto de pessoa sem autorização assinada. O texto explicativo das leis continua nas páginas
de Direitos (campo `guia`), sem duplicar.

Menu: 10 itens ("A rede" abre `/rede`, "Notícias" abre `/noticias`); o menu de celular vale até
1259px. Próximo passo: painel para cada associação enviar e a Uniafibro aprovar.

Pest: `tests/Feature/Site/UniafibroRedeTest.php` (lane sqlite per-PR).

Página da associação ([W] 2026-11-30, "pode ter todos"): os blocos Como participar, O que oferece e
o contato aparecem sempre ("ainda não informado" quando vazios); Notícias, Conquistas, Parceiros,
Diretoria (só cargos), Transparência e Como ajudar só aparecem preenchidos. Cidades atendidas vêm
do mapa `cidades` do `rede.php`.

## 8. Domínio principal vivafibro.com.br (desde 2026-12-01)

Decisão [W] 2026-12-01: o site passa a responder em `vivafibro.com.br`. O domínio fica em
`config('uniafibro.dominio')` (env `SITE_DOMINIO`, padrão `vivafibro.com.br`); os de
`config('uniafibro.redirecionar')` (`www.vivafibro.com.br`, `uniafibro.com.br`, `www.uniafibro.com.br`)
respondem **301 para o mesmo caminho e query** no principal, então links antigos (inclusive o link + PIN
da associada) continuam funcionando. Links novos da área da associada saem com
`https://vivafibro.com.br/associacoes/m/` (`Modules/Associacoes/Config/config.php`).

**Ordem obrigatória do deploy:** primeiro o `vivafibro.com.br` precisa abrir com SSL (hPanel: domínio
adicionado/estacionado no mesmo site do oimpresso.com + SSL emitido; Registro.br: DNS com `A` de `@` e
`www` iguais aos do `uniafibro.com.br`); só depois mesclar o PR do domínio, senão o 301 do
`uniafibro.com.br` aponta para um endereço que ainda não abre.

Smoke pós-deploy:
- `curl -sI https://vivafibro.com.br/ | head -1` → `200`
- `curl -sI https://uniafibro.com.br/rede | grep -i '^location'` → `https://vivafibro.com.br/rede`
- `curl -sI https://www.vivafibro.com.br/ | grep -i '^location'` → `https://vivafibro.com.br/`

## 9. Sistema com a marca em app.vivafibro.com.br (desde 2026-12-08)

Decisão [W] 2026-12-08: a associação entra e trabalha em `app.vivafibro.com.br`. Antes o Entrar levava a
`oimpresso.com/entrar/vivafibro` e, depois do login, a barra do navegador mostrava oimpresso.com.

- **Mesmo app, mesmos módulos.** O domínio decide só a marca da pele: `config('uniafibro.apps')` e
  `app/Support/Uniafibro/MarcaDoApp.php`. Os módulos seguem vindo do pacote da empresa e das permissões.
- **oimpresso.com não muda.** `oimpresso.com/entrar/vivafibro` continua funcionando.
- **Hospedagem (feita pela API da Hostinger em 2026-12-08):** `app.vivafibro.com.br` estacionado no site
  `oimpresso.com` (`POST /api/hosting/v1/accounts/u906587222/websites/oimpresso.com/parked-domains`, campo
  `parked_domain`). O estacionamento criou sozinho o DNS `app` (ALIAS para a CDN, igual ao oimpresso.com);
  criar `A`/`AAAA` à mão em cima dá erro 422. O SSL vitalício foi pedido pela própria Hostinger
  (`GET .../websites/app.vivafibro.com.br/ssl/status`).
- **Sessão:** `SESSION_DOMAIN` vazio no `.env`, então cada endereço tem o seu login. Quem usa oimpresso.com e
  app.vivafibro.com.br entra nos dois.
- Casos: `resources/js/Pages/Site/LoginVivaFibro.casos.md` (UC-VFLOG-02 a 05).

Smoke pós-deploy:
- `curl -sI https://app.vivafibro.com.br/ | grep -i '^location'` → termina em `/login`
- `curl -s https://app.vivafibro.com.br/login | grep -o 'Site/LoginVivaFibro'` → encontra
- `curl -sI https://oimpresso.com/login | head -1` → `200` (regressão do principal)
