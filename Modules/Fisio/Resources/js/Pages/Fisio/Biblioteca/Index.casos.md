---
id: modules-fisio-pages-fisio-biblioteca-index-casos
casos: Fisio · Biblioteca de exercícios · /fisio/biblioteca
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do fisioterapeuta + critério de aceite verificável (Dado/Quando/Então)
por_que: a biblioteca global é a mesma para todos e não pode ser alterada por um cliente; o exercício próprio de uma clínica é dado dela. Escopo errado ou esconde os globais de todo mundo ou vaza o próprio.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "_pendente_ — o trio nasce com a suíte TDD da F1 (antes do código). O veredito entra quando a lane MySQL rodar FisioBibliotecaTest."
related_us: [US-FISIO-072]
---

# Casos de Uso & Aceite — Fisio · Biblioteca (`/fisio/biblioteca`)

> **Âncora:** handoff F1 (T-04, T-06). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FBI-01 | global para todos; próprio só para o dono | must | `FisioBibliotecaTest` |
| UC-FBI-02 | criar exercício próprio | must | `FisioBibliotecaTest` |
| UC-FBI-03 | global não se edita; próprio alheio é 404 | must | `FisioBibliotecaTest` |
| UC-FBI-04 | filtro por região e busca | should | `FisioBibliotecaTest` |
| UC-FBI-05 | foto ou vídeo no exercício próprio, só a dona vê | must | `FisioBibliotecaMidiaTest` |
| UC-FBI-06 | tipo, tamanho e declaração validados no servidor | must | `FisioBibliotecaMidiaTest` |
| UC-FBI-07 | remover mídia mexe só na da clínica dona | must | `FisioBibliotecaMidiaTest` |
| UC-FBI-08 | favorito por profissional e empresa; global não muda | must | `FisioBibliotecaFavoritosTest` |
| UC-FBI-09 | filtros de posição, equipamento e "só favoritos" combinados, estado na URL | should | `FisioBibliotecaFavoritosTest` |
| UC-FBI-10 | exercício próprio aceita posição e equipamento da lista fechada | should | `FisioBibliotecaFavoritosTest` |
| UC-FBI-11 | biblioteca global vem com os 38 do lote L0, no vocabulário das listas fechadas | must | `BibliotecaL0Test` |
| UC-FBI-12 | texto da clínica com promessa clínica (ADR 0437 §5) é recusado ao salvar | must | `FisioLinguagemAnvisaTest` |
| UC-FBI-13 | cartão no padrão do protótipo (capa, dose compacta, etiquetas) e o "Entendi assim" da busca | could | `FisioPremiumVisualTest` |
| UC-FBI-14 | "Buscar do seu jeito": frase com região, posição ou material vira termos, e cada resultado diz por que apareceu | should | `FisioPremiumVisualTest`, `BuscaDoSeuJeitoTest` |

---

## UC-FBI-01 · O que cada clínica vê `[T0]` · `must`
- **Aceite:** Dado um exercício global (`business_id` nulo), um da 98 e um da 99 · Quando cada clínica abre a biblioteca · Então ambas veem o global e só o próprio — na tela e no Eloquent.
- **Regressão que defende:** escopo por business cru escondendo os globais; exercício próprio vazando.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaTest.php`
- **Status: 🧪**

## UC-FBI-02 · Exercício da clínica · `must`
- **Aceite:** Quando o fisioterapeuta cria um exercício · Então ele grava com o business da sessão e `is_custom`, e a outra clínica não o vê. Sem nome ou sem passos é recusado.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaTest.php`
- **Status: 🧪**

## UC-FBI-03 · Global é de todos, ninguém altera · `must`
- **Aceite:** Editar um global → 403; editar o próprio de outra clínica → 404; editar o próprio → ok. Os dois primeiros não mudam nada.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaTest.php`
- **Status: 🧪**

## UC-FBI-04 · Achar o exercício · `should`
- **Aceite:** Filtrar por região devolve só aquela região; buscar por parte do nome encontra.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaTest.php`
- **Status: 🧪**

## UC-FBI-05 · Foto ou vídeo do exercício da clínica `[T0]` · `must`
- **Aceite:** Dado um exercício próprio da 98, um da 99 e um global · Quando a 98 anexa uma foto (jpg/png/webp) ou um vídeo mp4 ao próprio · Então o arquivo fica no backbone `Modules/Arquivos` sob `biz-98/`, ligado ao exercício, aparece na grade e no formulário da 98, e a rota da mídia responde 200 para a 98 e 404 para a 99. Anexar ao global → 403; ao próprio da 99 → 404; nada é gravado. Anexar de novo troca a mídia (a anterior sai).
- **Regressão que defende:** mídia de uma clínica legível por outra; clínica alterando a biblioteca global.
- **LGPD (ADR 0437, Res. COFFITO 424/2013):** a mídia é do EXERCÍCIO, nunca do paciente — não há vínculo com paciente e o envio exige a declaração de que a mídia não mostra paciente.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaMidiaTest.php`
- **Status: 🧪**

## UC-FBI-06 · Limites validados no servidor · `must`
- **Aceite:** Arquivo de outro tipo (ex.: gif, pdf), foto acima do limite de foto, vídeo acima do limite de vídeo ou envio sem a declaração → 422 com mensagem em português; nada é gravado. Sem `fisio.editar` → 403.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaMidiaTest.php`
- **Status: 🧪**

## UC-FBI-07 · Remover a mídia · `must`
- **Aceite:** A 98 remove a mídia do próprio exercício → o vínculo sai (exclusão reversível do backbone, a purga é da retenção) e a rota da mídia passa a 404. A 99 tentando remover a mídia da 98 → 404 e nada muda.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaMidiaTest.php`
- **Status: 🧪**

## UC-FBI-08 · Favoritos do profissional `[T0]` · `must`
- **Aceite:** Dado um exercício global, um da 98 e um da 99 · Quando o profissional da 98 marca a estrela · Então o favorito grava na tabela `fisio_exercise_favorites` com a empresa e o usuário da sessão (o que vier no corpo é ignorado), o exercício global fica idêntico, e a grade mostra a estrela marcada só para ele. Outro usuário da 98 tem a própria lista; a 99 não vê nenhum favorito da 98 e recebe 404 ao favoritar o próprio da 98. Favoritar de novo não duplica (o banco recusa duplicata); desfavoritar remove. "Só favoritos" mostra só os do usuário. Favoritar exige só `fisio.access`.
- **Regressão que defende:** favorito de um profissional aparecendo para o colega ou para outra clínica; clínica alterando o exercício global ao favoritar.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaFavoritosTest.php`
- **Status: 🧪**

## UC-FBI-09 · Filtros de posição e equipamento · `should`
- **Aceite:** Filtrar por posição ou por equipamento devolve só os exercícios com aquele valor; os filtros combinam entre si e com região, busca e "só favoritos". As opções são as listas fechadas de `config('fisio.biblioteca.*')` (`etapas/01-biblioteca.md` §3.3); valor fora da lista na URL é ignorado (a lista fica igual à sem filtro e o estado volta vazio). O estado do filtro fica na query string (`pose`, `equipment`, `fav`, `region`, `q`).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaFavoritosTest.php`
- **Status: 🧪**

## UC-FBI-10 · Posição e equipamento no exercício da clínica · `should`
- **Aceite:** Criar ou editar exercício próprio grava posição e equipamentos da lista fechada; valor fora da lista ou "Nenhum" combinado com outro equipamento → 422; lista vazia de equipamento volta a "não informado". Exercício global segue não editável (403).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioBibliotecaFavoritosTest.php`
- **Status: 🧪**


## UC-FBI-11 · A biblioteca global já vem pronta · `must`
- **Persona:** fisioterapeuta que abre a biblioteca pela primeira vez.
- **Aceite:** O deploy semeia 38 exercícios globais (lote L0, aprovado pela responsável técnica, Dra. Djenane Detroz, CREFITO 18.341-F, em 2026-10-19), sem duplicar e sem tocar em exercício de clínica. Cada um tem passos, dose e vezes por dia; posição e equipamento vêm das listas fechadas de `config('fisio.biblioteca')` (senão somem dos filtros) e as contraindicações vêm de `Patient::CONDITION_FLAGS` (senão o aviso ao prescrever nunca dispara). Nenhum texto promete tratar, curar, corrigir postura, prevenir lesão ou diagnosticar (ADR 0437 §5).
- **Teste:** `Modules/Fisio/Tests/Unit/BibliotecaL0Test.php`
- **Status: 🧪**

## UC-FBI-12 · Texto da clínica sem promessa clínica `[T0]` · `must`
- **Persona:** fisioterapeuta que escreve o exercício próprio, um protocolo ou as instruções do programa.
- **Aceite:** Dado um texto com um dos termos proibidos da ADR 0437 §5 ("diagnostica", "trata", "corrige postura", "previne lesão" — sem maiúscula, sem acento, por palavra inteira), quando a clínica salva exercício próprio (criar/editar), protocolo (editar ou salvar do programa) ou instruções do programa (instrução de parada, versão de crise, observação do exercício), então a resposta é 422, nada é gravado e a mensagem em PT-BR diz qual termo foi barrado e que a decisão clínica é do profissional (Anvisa, RDC 657/2022). Texto limpo grava ("tratamento" passa). A lista mora em `config('fisio.linguagem_anvisa.termos_proibidos')`, cópia literal da ADR. Outra empresa recebe 404 antes do lint.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLinguagemAnvisaTest.php`
- **Status: 🧪**

## UC-FBI-13 · O cartão do protótipo · `could`
- **Persona:** fisioterapeuta procurando exercício na grade.
- **Aceite:** Cada cartão mostra a capa (mídia da clínica ou o ícone), o nome, a dose compacta em mono ("3×8 · 5s") e as etiquetas de região, objetivo e material; "Da clínica" na capa do exercício próprio; os passos ficam em "Como fazer", recolhidos. A busca do seu jeito mostra a faixa "Entendi assim" com os termos lidos. Os contratos `fisio-biblioteca-grade` e `fisio-biblioteca-facetas` continuam.
- **Fonte:** `prototipo-ui/cowork/Wagner/prototipos/fisio/Biblioteca.dc.html` e `BuscaBiblioteca.dc.html`.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPremiumVisualTest.php`
- **Status: 🧪**

## UC-FBI-14 · Buscar do seu jeito · `should`
- **Persona:** fisioterapeuta que lembra do exercício pela posição e pelo material, não pelo nome.
- **Aceite:** Dada uma frase com mais de uma palavra que cita região, posição ou material ("glúteo médio deitado de lado sem material") · Quando busca · Então a tela mostra "Entendi assim" (texto, posição, material, região, do vocabulário fechado de `config('fisio.biblioteca')`) e a lista ordenada por quantos termos batem, depois nome, cada um com "Apareceu porque". Exercício que não bate termo nenhum fica de fora. Frase só de texto segue a busca de sempre por nome e outros nomes (UC-FBI-04). Regra pura, sem modelo de linguagem; só descreve exercícios, não escolhe o que o paciente deve fazer (ADR 0437 §5).
- **Regressão que defende:** busca que "adivinha" sem mostrar o que entendeu; sugerir exercício para paciente.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPremiumVisualTest.php` · `Modules/Fisio/Tests/Unit/BuscaDoSeuJeitoTest.php`
- **Status: 🧪**

---

## Backlog (prosa honesta — vira UC quando ganhar teste que o cite)

- `[BACKLOG]` Protocolos-modelo na grade.
- `[BACKLOG]` Duração máxima do vídeo: hoje o limite é de tamanho; medir duração exigiria ferramenta nova (ffprobe), que pede ADR.
- `[BACKLOG]` Mídia do exercício no portal do paciente (US-FISIO-007).

## Trilha do tempo
- 2026-12-01 · US-FISIO-072 — cartão do protótipo (UC-FBI-13) e "Buscar do seu jeito" (UC-FBI-14). Revalidados UC-FBI-04 (frase só de texto segue a busca por nome) e UC-FBI-08..09 (favorito e filtros na mesma barra). Demais UCs inalterados.
- 2026-11-30 · US-FISIO-070 — tela no padrão de navegação do Fisio (cabeçalho com as abas do módulo ou da ficha, ADR 0418). Casos revalidados: nenhum UC muda de comportamento.
- 2026-10-17 · suíte TDD da F1 — casos nascem antes da tela e do código.
- 2026-10-18 · US-FISIO-004 — `BibliotecaController`, tela e lane Verticais com `FisioBibliotecaTest`. Busca por texto na F1 aceita por [W] em 2026-10-18 (ADR 0437 §14 nº 3). Status segue 🧪 até o veredito da lane.
- 2026-10-18 · foto e vídeo no exercício próprio (comparativo Physitrack) — UC-FBI-05..07, `FisioBibliotecaMidiaTest`. Usa o backbone `Modules/Arquivos` (ADR 0123/0214).
- 2026-10-18 · favoritos e filtros de posição e equipamento (comparativo Physitrack) — UC-FBI-08..10, `FisioBibliotecaFavoritosTest`. Posição passa a ser lista fechada no cadastro.
- 2026-10-19 · etapa 01 B-06 — lint de linguagem Anvisa ao salvar exercício próprio, protocolo e instruções do programa (UC-FBI-12, `FisioLinguagemAnvisaTest`).
- 2026-11-04 · Lote 1 (canvas Prescreve Pro, ADR 0438) — ajuste só de forma: região em chips (mesmo parâmetro `region`), grade de 4 colunas, mídia no topo do card, tipo e região pelo nome. UCs inalterados.
