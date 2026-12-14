---
id: modules-associacoes-pages-associacoes-public-cadastro-casos
casos: Associações · Cadastro pelo link · /associacoes/entrar/{codigo}
irmaos: Cadastro.charter.md (lei) · Cadastro.tsx (tela) · Modules/Associacoes/Services/CadastroPeloLink.php (regra)
tecnica: Caso de uso = narrativa da pessoa + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação cresce no evento, na fila do posto e no grupo de WhatsApp. Se o cadastro passar de 30 segundos ou pedir o mesmo dado duas vezes, a pessoa desiste.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — CadastroPeloLinkE1ContratoTest entra na lane verticais-pest (MySQL) neste PR."
related_us: [US-ASSOC-034]
---

# Casos de Uso & Aceite — Associações · Cadastro pelo link (`/associacoes/entrar/{codigo}`)

> **Âncora:** plano "Comercialização" · E1-01 (cadastro ≤ 30 s com aceites) e E1-02 (nenhum dado pedido duas vezes). ADR 0478.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ACAD-01 | o link abre no celular, sem login, com os aceites da config | must | `CadastroPeloLinkE1ContratoTest`, `e2e/vivafibro-e1-encantar.spec.ts` |
| UC-ACAD-02 | número novo: nenhum contato antes do PIN — só o pedido pendente cifrado; contato, associada e aceites nascem na confirmação com o PIN; link + PIN só pelo WhatsApp | must | `CadastroPeloLinkE1ContratoTest` |
| UC-ACAD-03 | sem o 1º aceite, nome sem sobrenome ou celular sem DDD: nada é gravado | must | `CadastroPeloLinkE1ContratoTest` |
| UC-ACAD-04 | código ruim, associação parada ou sem pacote: mesmo estado vazio, POST 404 | must | `CadastroPeloLinkE1ContratoTest` |
| UC-ACAD-05 | mesma pessoa pelo celular não vira duas fichas; resposta idêntica à de celular novo; nada vaza; número novo: 5/hora por IP e 100/dia por associação (ao estourar, a associação fica sabendo) | must | `CadastroPeloLinkE1ContratoTest` |
| UC-ACAD-06 | ficha existente só vira associada com a confirmação por PIN; celular comparado como número nacional; dois pedidos do mesmo número confirmados: um contato, uma associada (lock do número), o outro pedido deixa de valer | must | `CadastroPeloLinkE1ContratoTest` |

## UC-ACAD-01 · Abrir pelo QR, no celular `[T0]` · `must`

- **Dado** o link (ou QR) de uma associação ativa de empresa com o pacote ligado,
- **Quando** a pessoa abre no celular, sem login, pelo endereço que a página copia (o site da rede, `vivafibro.com.br`),
- **Então** vê uma tela só com nome, celular, cidade e os aceites da config, e termina em até 30 s (E2E com cronômetro).
- **Status:** 🧪

## UC-ACAD-02 · Cadastrar · `must`

- **Dado** o formulário preenchido com o primeiro aceite marcado e um celular sem ficha,
- **Quando** envia,
- **Então** a tela só diz "Recebemos, {primeiro nome}! Você vai receber uma mensagem no WhatsApp deste número para continuar" — sem PIN e sem link (nem nas props). Nenhum contato nasce: nome, cidade e celular ficam cifrados num pedido pendente, e o número recebe pelo `EnviaConviteWhatsappSigiloso` (envio para quem ainda não é contato) o link `/associacoes/confirmar/{token}` + PIN (a conversa gravada guarda "PIN ••••"). O contato (com o nome e a cidade do pedido confirmado), a associada ativa e os aceites (canal `link`) nascem só quando a dona do número confirma com o PIN e marca os aceites; número novo também tem limite de 5 por hora por IP e 100 por dia por associação (estourou: o mesmo "Recebemos", nada enviado); na 3ª trava do PIN o pedido deixa de valer — o mesmo fluxo da ficha que já existia (UC-ACAD-06); aí o acesso à área chega no WhatsApp. Sem canal de WhatsApp, o pedido fica pendente e a associação cadastra pela tela de associadas.
- **Status:** 🧪

## UC-ACAD-03 · Erro diz o que fazer · `must`

- **Dado** sem o primeiro aceite, nome sem sobrenome ou celular sem DDD,
- **Quando** envia,
- **Então** o erro aparece no campo e nada é gravado.
- **Status:** 🧪

## UC-ACAD-04 · Link ruim é sempre o mesmo `[T0]` · `must`

- **Dado** código inexistente, associação parada ou empresa sem o pacote,
- **Quando** abre ou envia,
- **Então** vê o mesmo estado vazio e o POST responde 404 sem gravar.
- **Status:** 🧪

## UC-ACAD-05 · Uma pessoa, uma ficha `[T0]` · `must`

- **Dado** alguém que já tem ficha com aquele celular (associada ou não),
- **Quando** qualquer pessoa cadastra aquele celular,
- **Então** o POST só valida e enfileira (`ProcessarCadastroPeloLink`) — o mesmo job, status, destino, flash, props e custo de um celular novo: "Recebemos…", sem PIN, sem link, sem nome da ficha nem "você já faz parte". Não nasce segunda ficha nem segunda associada. O acesso (link + PIN) vai pelo WhatsApp do número **da ficha**, que prova a posse, e a conversa gravada guarda "PIN ••••". Por empresa + número: 1 emissão a cada 10 min e 3 por dia; link vivo emitido há menos de 10 min não é reemitido nem revogado. Sem canal, nenhum link novo é emitido e o antigo continua valendo.
- **Status:** 🧪

## UC-ACAD-06 · Ficha que já existe só entra com o PIN · `must`

- **Dado** uma ficha com campos já preenchidos,
- **Quando** o cadastro pelo link traz os mesmos campos,
- **Então** a tela diz só "Recebemos" (como no UC-ACAD-05) e, antes da prova de posse, **nada muda**: nenhuma associada, nenhum aceite, nenhum campo da ficha. Fica um pedido pendente (`assoc_cadastros_pendentes`, 48 h) e o WhatsApp **da ficha** recebe o link `/associacoes/confirmar/{token}` + PIN. Quando a dona do número abre, marca os aceites e digita o PIN certo (5 erros travam 30 min), a associada nasce sobre a **mesma** ficha com os aceites dela (canal `link`) e o acesso à área chega no WhatsApp. O celular é comparado como número nacional (sem DDI 55, com ou sem o nono dígito), e associação, clínica e direitos leem a mesma ficha.
- **Status:** 🧪
