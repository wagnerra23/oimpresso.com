---
id: modules-producao-pages-producao-pessoas-index-casos
casos: Produção · Pessoas · /producao/pessoas
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do gestor + critério de aceite verificável (Dado/Quando/Então)
por_que: pôr alguém em dois trabalhos na mesma hora, ou uma etapa antes da anterior, para a fábrica; programar a OS de outra empresa é vazamento Tier 0.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Produção · Pessoas (`/producao/pessoas`)

> **Âncora:** UC-PCV-55 e UC-PCV-59 do protótipo da Produção (PR #13829), aprovados por [W] em 2026-12-31. Os UCs não derivam
> do `.tsx`. Testes: `Modules/Producao/Tests/Feature/ProducaoDistribuirSemanaContratoTest.php` e `tests/js/producao-pessoas.test.tsx`.

## UC-PCPES-01 · A prévia propõe quem faz e quando, sem gravar · `must`

**Dado** etapas sem dia **Quando** o gestor toca "Distribuir a semana" **Então** vê, para os próximos 5 dias úteis, a pessoa, o
dia, a hora e o motivo de cada etapa · primeiro a OS que vence antes · só quem está marcado no posto (ou já responde pela
etapa) · ninguém e nenhuma máquina com dois trabalhos na mesma hora · nada fora do horário da pessoa, em feriado, folga ou
ausência · nenhuma etapa antes da anterior · material a caminho empurra para o dia seguinte à chegada · arte sem aprovação,
sinal não pago e falta de material sem compra ficam em "Ficam sem dia", com o motivo · o que já tem dia não muda · instalação
não entra. **Nada é gravado.**

Status: 🧪 — o veredito entra quando a lane MySQL (verticais-pest) rodar.

## UC-PCPES-02 · Trocar a pessoa ou tirar a etapa refaz a prévia · `must`

**Dado** a prévia aberta **Quando** o gestor escolhe outra pessoa **Então** só aparecem as que fazem aquela etapa, e o motivo
vira "Escolha sua" · a escolha que passa do prazo é aceita, com aviso · **Quando** tira uma etapa **Então** ela vai para "Ficam
sem dia" com "Pôr de volta", e as seguintes da mesma OS também ficam sem dia.

Status: 🧪

## UC-PCPES-03 · Confirmar grava uma vez só e recusa o que mudou · `must`

**Dado** a prévia **Quando** o gestor confirma **Então** cada etapa ganha pessoa, horário e um registro em `pcp_eventos`, e a
pessoa recebe o aviso no app · confirmar duas vezes programa uma só · se outra pessoa programou, moveu ou começou a etapa no
meio, só ela é recusada, com o número da OS e o motivo · a situação da OS não muda · etapa de outra empresa → 404 e nada é
gravado · sem `producao.etapa.mover` → 403.

Status: 🧪

## UC-PCPES-04 · Desfazer volta ao que era · `must`

**Dado** uma distribuição confirmada **Quando** toca "Desfazer" **Então** cada etapa volta à pessoa e ao horário de antes, e
volta a contar como sem dia · a que já começou ou foi movida depois fica como está, e a tela diz qual · desfazer duas vezes não
muda nada na segunda · distribuição de outra empresa → 404.

Status: 🧪

## UC-PCPES-05 · A semana de cada um · `must`

**Então** cada pessoa tem uma linha, com o que está programado por dia e as horas livres contra o horário dela · dois trabalhos
ao mesmo tempo contam uma vez · a ausência aparece como "Ausente", sem o motivo · quem não coordena vê só a própria linha ·
trabalho de outra loja ocupa a hora sem dizer o cliente · nada de outra empresa aparece.

Status: 🧪

## UC-PCPES-06 · Horário e setor de quem foge do turno · `must`

**Dado** uma pessoa que trabalha das 8h às 12h **Quando** o gestor salva o horário dela **Então** a distribuição respeita ·
limpar o horário volta ao turno da empresa · fim antes do início é recusado com a mensagem no campo · pessoa de outra empresa →
404 · pedido sem o setor não apaga o setor, e pedido com meio horário é recusado · o setor serve de desempate: entre dois que podem fazer, no mesmo dia, vai quem é do setor.

Status: 🧪

## Trilha do tempo
- 2026-12-31 · [W+C] A tela nasce com "Distribuir a semana" (US-PCP-036).
