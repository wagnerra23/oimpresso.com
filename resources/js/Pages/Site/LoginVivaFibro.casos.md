---
id: resources-js-pages-site-loginvivafibro-casos
casos: Entrada VivaFibro · /entrar/vivafibro
irmaos: LoginVivaFibro.charter.md (lei) · LoginVivaFibro.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação que vê a marca de outro sistema desconfia do produto que comprou.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane de Feature publicar o manifesto."
related_us: [US-ASSOC-017]
---

# Casos de Uso & Aceite — Entrada VivaFibro (`/entrar/vivafibro`)

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-VFLOG-01 | a entrada abre com a marca e guarda a marca na sessão | must | `VivaFibroEntradaTest` |
| UC-VFLOG-02 | o Entrar do site leva ao sistema em app.vivafibro.com.br | must | `VivaFibroEntradaTest` |
| UC-VFLOG-03 | em app.vivafibro.com.br o /login abre com a marca, mesmo sem sessão | must | `VivaFibroEntradaTest` |
| UC-VFLOG-04 | app.vivafibro.com.br abre direto o sistema, sem vitrine | should | `VivaFibroEntradaTest` |
| UC-VFLOG-05 | em app.vivafibro.com.br os links ficam no próprio endereço | must | `VivaFibroEntradaTest` |
| UC-VFMOD-01 | por app.vivafibro.com.br o menu mostra só os módulos da VivaFibro | must | `VivaFibroModulosPorDominioTest` |
| UC-VFMOD-02 | por oimpresso.com o mesmo usuário vê o menu inteiro | must | `VivaFibroModulosPorDominioTest` |
| UC-VFMOD-03 | por app.vivafibro.com.br módulo de fora não abre pelo endereço | must | `VivaFibroModulosPorDominioTest` |
| UC-VFMOD-04 | por app.vivafibro.com.br Vendas e Estoque também não abrem | must | `VivaFibroModulosPorDominioTest` |
| UC-VFMOD-05 | por oimpresso.com o mesmo usuário abre o módulo que some na VivaFibro | must | `VivaFibroModulosPorDominioTest` |
| UC-VFMOD-06 | o recorte só existe no endereço com a marca | should | `VivaFibroModulosPorDominioTest` |
| UC-VFMOD-07 | por app.vivafibro.com.br tela do sistema base fora da lista não abre nem aparece | must | `VivaFibroModulosPorDominioTest` |
| UC-VFMOD-08 | por app.vivafibro.com.br o aceite de cookies não é barrado | must | `VivaFibroModulosPorDominioTest` |

---

## UC-VFLOG-01 · Entro pela marca VivaFibro · `must`
- **Aceite:** Dado um visitante sem sessão · Quando abre `/entrar/vivafibro` · Então vê a tela `Site/LoginVivaFibro` e a sessão guarda `marca=vivafibro`.
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-01`.
- **Status: 🧪**

## UC-VFLOG-02 · O site leva à entrada certa · `must`
- **Aceite:** Dado o site vivafibro.com.br · Quando a pessoa clica em Entrar (topo ou menu do celular) · Então vai para `https://app.vivafibro.com.br/login`, nunca para oimpresso.com. _(Até 2026-12-08 ia para `oimpresso.com/entrar/vivafibro`; o endereço segue funcionando.)_
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-02`.
- **Status: 🧪**

## UC-VFLOG-03 · Saio e volto com a marca · `must`
- **Aceite:** Dado um visitante sem sessão (como quem acabou de sair, porque o logout limpa a sessão) · Quando abre `https://app.vivafibro.com.br/login` · Então vê `Site/LoginVivaFibro` com a marca VivaFibro; em `oimpresso.com/login` segue o login do sistema.
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-03`.
- **Status: 🧪**

## UC-VFLOG-04 · O endereço do sistema não tem vitrine · `should`
- **Aceite:** Dado um visitante sem sessão · Quando abre `https://app.vivafibro.com.br/` · Então vai para `/login` (a vitrine é o vivafibro.com.br).
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-04`.
- **Status: 🧪**

## UC-VFLOG-05 · Depois de entrar continuo em app.vivafibro.com.br · `must`
- **Aceite:** Dada uma requisição em `app.vivafibro.com.br` · Quando o sistema monta links, assets e redirects · Então a raiz é `https://app.vivafibro.com.br`, não `oimpresso.com`. _(Até 2026-12-08 os módulos não mudavam por endereço; desde o pedido [W] de 2026-12-08 o endereço com a marca recorta os módulos — UC-VFMOD-01..06.)_
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-05`.
- **Status: 🧪**

## UC-VFMOD-01 · Pela VivaFibro vejo só saúde e associação · `must`
- **Aceite:** Dado um usuário de empresa com módulos de saúde e de outras áreas no pacote · Quando o menu é montado em `app.vivafibro.com.br` · Então aparecem só os módulos de `config/uniafibro.php` `recortes.vivafibro.modulos` e as telas do sistema que não são do ERP (ex.: Usuários); somem os outros módulos (ex.: Vestuário), Vendas, Estoque, Fiscal e a Visão geral, inclusive nas abas. Pedido [W] 2026-12-08.
- **Teste:** `VivaFibroModulosPorDominioTest` — `UC-VFMOD-01`.
- **Status: 🧪**

## UC-VFMOD-02 · Por oimpresso.com o menu não muda · `must`
- **Aceite:** Dado o mesmo usuário · Quando o menu é montado em `oimpresso.com` · Então vê o menu inteiro, como antes.
- **Teste:** `VivaFibroModulosPorDominioTest` — `UC-VFMOD-02`.
- **Status: 🧪**

## UC-VFMOD-03 · Módulo de fora não abre pelo endereço · `must`
- **Aceite:** Dado o mesmo usuário em `app.vivafibro.com.br` · Quando abre o endereço de um módulo fora do recorte · Então volta para `/linha-cuidado` com aviso (JSON recebe 404); o de um módulo do recorte abre.
- **Teste:** `VivaFibroModulosPorDominioTest` — `UC-VFMOD-03`.
- **Status: 🧪**

## UC-VFMOD-04 · Vendas e Estoque também não abrem · `must`
- **Aceite:** Dado o mesmo usuário em `app.vivafibro.com.br` · Quando abre `/sells` ou `/products` · Então volta para o início com aviso (JSON 404); `/home` leva ao início sem aviso. A lista do ERP é a do espaço da associação (`config/espacos.php`).
- **Teste:** `VivaFibroModulosPorDominioTest` — `UC-VFMOD-04`.
- **Status: 🧪**

## UC-VFMOD-05 · Por oimpresso.com o módulo abre · `must`
- **Aceite:** Dado o mesmo usuário · Quando abre em `oimpresso.com` o módulo que some na VivaFibro · Então abre normalmente.
- **Teste:** `VivaFibroModulosPorDominioTest` — `UC-VFMOD-05`.
- **Status: 🧪**

## UC-VFMOD-06 · O recorte só existe no endereço com a marca · `should`
- **Aceite:** Dado o endereço da requisição · Quando é `app.vivafibro.com.br` (qualquer caixa) · Então há recorte; em `oimpresso.com`, `vivafibro.com.br` (site) ou sem endereço, não.
- **Teste:** `VivaFibroModulosPorDominioTest` — `UC-VFMOD-06`.
- **Status: 🧪**

## UC-VFMOD-07 · Tela do sistema base fora da lista também some · `must`
- **Aceite:** Dado o mesmo usuário em `app.vivafibro.com.br` · Quando o menu é montado ou ele abre uma tela do sistema base que não é módulo (ex.: Remessas, Atualizar preço, Reservas, Cozinha) · Então ela não aparece e, aberta pelo endereço, volta ao início com aviso; ficam só as de `recortes.vivafibro.sistema` (Usuários, Papéis, empresa, perfil, plataforma, suporte). Chamada JSON de componente não é barrada por essa lista. _(Medido em produção 2026-12-08: sem a lista, essas telas vazavam no menu da WR2.)_
- **Teste:** `VivaFibroModulosPorDominioTest` — `UC-VFMOD-07`.
- **Status: 🧪**

## UC-VFMOD-08 · Aceitar cookies funciona pela VivaFibro · `must`
- **Aceite:** Dado o mesmo usuário em `app.vivafibro.com.br` · Quando aceita os cookies (`POST /api/consent`, controller do núcleo) · Então o aceite é gravado (204). Rota do núcleo não herda o dono do trecho do endereço (`api` também tem rotas de módulos fora da VivaFibro). _(Medido em produção 2026-12-08: o #12111 respondia 404 e o banner mostrava erro.)_
- **Teste:** `VivaFibroModulosPorDominioTest` — `UC-VFMOD-08`.
- **Status: 🧪**

## UC-VFMOD-09 · Confirmar o acesso funciona pela VivaFibro · `must`
- **Aceite:** Dado quem usa segundo fator ou tem a senha vencida, em `app.vivafibro.com.br` · Quando entra · Então a tela de confirmação abre, a pessoa confirma e chega ao sistema; Meu perfil e Segurança também abrem por lá.
- **Teste:** `SegurancaDaEmpresaTest` — `UC-VFMOD-09`.
- **Status: 🧪**

## UC-VFMOD-10 · Mensalidade vencida não impede confirmar o acesso · `must`
- **Aceite:** Dada a associação em somente leitura e a senha da pessoa vencida · Quando ela troca a senha · Então entra e chega ao prontuário; o resto da escrita segue parado com o aviso.
- **Teste:** `VivaFibroVendaContratoTest` — `UC-VFMOD-10`.
- **Status: 🧪**
