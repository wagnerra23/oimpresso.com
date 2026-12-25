---
id: modules-captacao-pages-captacao-editais-casos
casos: Captação · Catálogo de editais · /captacao/editais
irmaos: Editais.charter.md (lei) · Editais.tsx (tela)
tecnica: Caso de uso = narrativa de quem confere + critério de aceite verificável (Dado/Quando/Então)
por_que: o robô lê páginas oficiais com IA; sem conferência humana, notícia ou compra pública viraria "edital" para todas as entidades. E a tela mexe em tabela sem business_id, então só a plataforma entra.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar CaptacaoCatalogoEditaisContratoTest."
related_us: [US-CAPT-013]
---

# Casos de Uso & Aceite — Captação · Catálogo de editais (`/captacao/editais`)

> **Âncora:** ADR 0504 D1 (catálogo comum), D3 (campos e situação) e D4 (robô e fila). Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-EDITAI-00 | aba "Catálogo de editais" só para superadmin | must | `CaptacaoCatalogoEditaisContratoTest` |
| UC-EDITAI-01 | a fila mostra só a situação escolhida | must | `CaptacaoCatalogoEditaisContratoTest` |
| UC-EDITAI-02 | conferir corrige, publica ou recusa e guarda quem revisou | must | `CaptacaoCatalogoEditaisContratoTest` |
| UC-EDITAI-03 | edital digitado entra publicado | must | `CaptacaoCatalogoEditaisContratoTest` |
| UC-EDITAI-04 | página nova não repete endereço; pausar para de ler | must | `CaptacaoCatalogoEditaisContratoTest` |
| UC-EDITAI-05 | dono da empresa toma 403 em ler e gravar | must | `CaptacaoCatalogoEditaisContratoTest` |

---

## UC-EDITAI-00 · Chegar à tela pelo menu `[T0]` · `must`
- **Persona:** equipe da plataforma (superadmin) numa empresa com o pacote Captação.
- **Aceite:** Dado superadmin · Quando o menu é montado · Então o item "Captação" tem a aba "Catálogo de editais" que leva a `/captacao/editais`. Dado o dono da empresa (sem superadmin) · Então a aba não existe.
- **Regressão que defende:** tela da plataforma aparecendo para empresa e levando a 403.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoCatalogoEditaisContratoTest.php`
- **Status: 🧪**

## UC-EDITAI-01 · Ver a fila para conferir `must`
- **Persona:** equipe da plataforma abrindo a tela de manhã.
- **Aceite:** Dado um edital pendente e um publicado · Quando abre a tela sem filtro · Então vê só o pendente, com a contagem por situação; com `situacao=publicado`, só o publicado.
- **Regressão que defende:** edital ainda não conferido misturado com o publicado.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoCatalogoEditaisContratoTest.php`
- **Status: 🧪**

## UC-EDITAI-02 · Conferir e publicar ou recusar `[T0]` · `must`
- **Persona:** equipe da plataforma com o edital oficial aberto ao lado.
- **Aceite:** Dado edital pendente lido pelo robô · Quando corrige o título e publica · Então fica publicado, com o título corrigido, `revisado_por` e `revisado_em`. Quando recusa · Então fica recusado (a releitura do robô não o traz de volta — `CaptacaoRoboEditaisContratoTest`).
- **Regressão que defende:** publicar sem registro de quem conferiu; situação fora da lista.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoCatalogoEditaisContratoTest.php`
- **Status: 🧪**

## UC-EDITAI-03 · Digitar um edital `must`
- **Persona:** equipe da plataforma que achou um edital fora das páginas do robô.
- **Aceite:** Dado o formulário com título e link · Quando salva · Então o edital entra publicado, com origem "manual". Sem título · Então recusa com mensagem.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoCatalogoEditaisContratoTest.php`
- **Status: 🧪**

## UC-EDITAI-04 · Manter as páginas do robô `must`
- **Persona:** equipe da plataforma ampliando o que o robô lê.
- **Aceite:** Dado uma página cadastrada · Quando cadastra o mesmo endereço de novo · Então recusa ("já está na lista") e não duplica. Endereço sem http(s) é recusado. Quando pausa · Então `ativa` fica falso e o robô deixa de ler.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoCatalogoEditaisContratoTest.php`
- **Status: 🧪**

## UC-EDITAI-05 · Dono da empresa não entra `[T0]` · `must`
- **Persona:** dono de uma associação com o pacote Captação.
- **Aceite:** Dado usuário com `captacao.access` e `captacao.editar`, sem superadmin · Quando abre `/captacao/editais`, publica um edital ou cadastra página · Então recebe 403 e nada muda.
- **Regressão que defende:** empresa publicando no catálogo que todas as outras veem.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoCatalogoEditaisContratoTest.php`
- **Status: 🧪**

## Trilha do tempo
- 2026-12-18 · [CC] carimbado por criar-tela.mjs e preenchido com a US-CAPT-013 (ADR 0504 onda 3).
