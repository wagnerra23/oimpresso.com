---
id: resources-js-pages-comunicacao-visual-campanha-casos
casos: Campanha em rede de lojas · /comunicacao-visual/rede/{id}
irmaos: Campanha.charter.md (lei) · Campanha.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: loja que falhou calada só aparece no dia da inauguração.
owner: wagner
last_run: "2026-12-30"
last_run_ci: "2026-12-24 — conserto dos casos reprovados na avaliação independente; veredito vem do CI do PR. ---- 2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Campanha em rede de lojas (`/comunicacao-visual/rede/{id}`)

> **Âncora:** SPEC US-COMVIS-073 e 074.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVRED-01 | A planilha é lida sem gravar | must | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVRED-02 | Erro por linha | must | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVRED-03 | Cada loja vira a sua OS | must `[V0]` | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVRED-04 | Uma loja não trava as outras | must | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVRED-05 | Loja piloto | must | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVRED-06 | Trocar a arte ou cancelar | must | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVRED-07 | Medir todas com o mesmo roteiro | must | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVRED-08 | Ondas por região | must | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVRED-11 | Volumes e relatório final | should | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVRED-12 | Faturar as concluídas | must `[V0]` | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVRED-13 | Quando termina, pelo ritmo real | should | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVRED-14 | Nada de outra empresa | must `[T0]` | US-COMVIS-073/US-COMVIS-074 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |

### UC-CVRED-01 · A planilha é lida sem gravar · `must`

**Quando** mando a planilha **Então** as colunas são achadas pelo título, eu posso trocar, e nada é gravado.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-02 · Erro por linha · `must`

**Dado** uma linha sem material **Quando** confiro **Então** ela volta com o número da linha; gravar sem ela é decisão da pessoa.
Teste: `RedeDeLojasContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVRED-03 · Cada loja vira a sua OS · `must` `[V0]`

**Quando** libero **Então** cada loja ganha a OS com a medida dela e o preço da calculadora; o modelo preenche os itens.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-04 · Uma loja não trava as outras · `must`

**Dado** uma loja com problema **Quando** libero dez **Então** nove vão e a outra volta com o motivo.
Teste: `RedeDeLojasContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVRED-05 · Loja piloto · `must`

**Dado** uma piloto **Quando** ela ainda não foi aprovada **Então** as outras não são liberadas.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-06 · Trocar a arte ou cancelar · `must`

**Quando** troco a arte **Então** só as lojas não impressas recebem a nova, e a tela diz quais ficaram.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-07 · Medir todas com o mesmo roteiro · `must`

**Quando** marco as visitas **Então** cada loja ganha a sua, uma depois da outra, e as medidas entram nos itens dela.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-08 · Ondas por região · `must`

**Quando** peço a sugestão **Então** vejo as lojas juntas por região e cidade, em dia útil; agendada, a instalação leva o endereço da loja.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-11 · Volumes e relatório final · `should`

**Quando** peço **Então** saem em PDF a etiqueta com o destino e o relatório com as fotos de cada loja.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-12 · Faturar as concluídas · `must` `[V0]`

**Dado** só a venda da OS ligada **Então** nada cobra por loja: nem o botão, nem concluir ou cancelar a OS da loja. Com a chave própria ligada, só as concluídas viram venda; as outras dizem por quê. Desde 2026-12-30 a chave própria nasce ligada em quem tem o pacote (US-COMVIS-089); só o administrador liga ou desliga.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-13 · Quando termina, pelo ritmo real · `should`

**Dado** quantas lojas saíram por dia útil **Então** a tela diz quando termina e avisa se passa do prazo.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-14 · Nada de outra empresa · `must` `[T0]`

**Quando** uso campanha, loja ou material da empresa 99 **Então** 404 ou recusa.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

## Depois da avaliação (24/12)

### UC-CVRED-16 · A sequência cabe na jornada · `must`

**Dado** a onda agendada em sequência **Quando** o dia acaba **Então** continua no próximo dia útil, com o tempo de ir de uma loja à outra; sem madrugada nem fim de semana, a não ser que eu peça.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-17 · Retirada no fim da campanha · `must`

**Dado** a onda instalada **Quando** marco a retirada **Então** cada loja instalada ganha o dia da retirada, a que não foi instalada é recusada, e a loja continua contada como instalada.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

## Depois do percurso de 24/12

### UC-CVRED-18 · Nova loja sem planilha · `must` `[V0]`

**Quando** cadastro uma loja na tela **Então** ela entra com o modelo, com itens próprios ou para medir depois, com o mesmo preço que teria pela planilha; nome repetido na campanha é recusado.
Teste: `RedeDeLojasContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVRED-19 · O modelo de planilha volta inteiro · `must`

**Quando** baixo o modelo, preencho e envio **Então** todas as colunas são reconhecidas e as lojas de exemplo não entram.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVRED-20 · Trocar a arte guarda o arquivo · `must`

**Quando** troco a arte **Então** a tela diz antes quais lojas recebem a versão nova, pede confirmação e guarda o arquivo da versão; ele não vira a foto padrão da campanha.
Teste: `RedeDeLojasContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVRED-21 · Sem loja, sem link · `should`

**Dada** a campanha sem nenhuma loja **Então** ela não oferece link do cliente, etiqueta nem relatório, e mostra os dois caminhos de cadastrar. O modelo de loja só se salva com as medidas.
Teste: `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVRED-22 · Medida pronta não é loja parada · `should`

**Dada** a loja com itens e medidas **Então** ela diz "Falta liberar", e não que falta medida. A OS que nasce dela aparece na lista de OS com o nome da loja. Trocar a arte só anda com o arquivo da versão nova.
Teste: `RedeDeLojasContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪
