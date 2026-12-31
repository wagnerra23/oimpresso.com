---
id: resources-js-pages-vozdocliente-caixa-charter
page: /voz-do-cliente
component: resources/js/Pages/VozDoCliente/Caixa.tsx
related_prototype: prototipo-ui/cowork/Wagner/voz-do-cliente-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-31"
parent_module: VozDoCliente
related_adrs: [93, 104, 105, 358, 495, 507, 508]
tier: C
charter_version: 4
related_runbook: memory/requisitos/VozDoCliente/RUNBOOK-caixa.md
related_us: [US-INFRA-002, US-VOZDOCLIENTE-009]
---

# Page Charter — /voz-do-cliente

> **Status:** draft. Thread `modulos-faltantes/playbook/03` (executa também `telas-soltas/playbook/05`). Proposto pelo
> [CC] em `cowork-inbox/modulos-faltantes/voz-do-cliente.charter.md`; este é o charter ao lado do `.tsx`.
> **Non-Goals e Anti-hooks abaixo são os do [CC] — [W] ainda não aprovou** (a skill `charter-write` não infere esses dois).
> `GET /voz-do-cliente` serve só esta Page desde o F5 de 2026-10-27; até então era dual (flag
> `useV2VozDoClienteCaixa` + Blade `vozdocliente::caixa`, removidas no F5). Casos: [`Caixa.casos.md`](./Caixa.casos.md).

> **v2, 2026-12-22 ([W]: "redesign da tela de Chamados"; o acesso é o item da PLATAFORMA, UC-VOZ-18):** a tela passa a se
> chamar **Chamados** (ADR 0495) e troca a tabela de 7 colunas e os 4 KPIs por fila + chamado aberto.

> **v3, 2026-12-22 (ADR 0507, [W]: "o Modulo Forja vai se tornar Chamados"):** esta tela é a aba **Entrada** do módulo
> Chamados. O topo tem as abas do caminho do chamado, as mesmas das telas da equipe, e o chamado ganha ações.

> **v4, 2026-12-22 (ADR 0509, [W]: "acho que precisa separar melhor os assuntos"):** a tela é só dos chamados, em três
> abas: **Entrada**, **Em andamento** e **Concluídos**. O trabalho da equipe foi para Equipe, a parte técnica para
> Manutenção e a decisão do dono para o canal Chamados da Jana. Quem relatou passa a receber resposta.

## Mission

Deixar quem cuida do produto ver, num lugar só, o que as pessoas relataram de dentro do sistema — com a tela em que
aconteceu — e decidir à mão o que é aceito e o que é fechado.

## Persona-alvo

Wagner (escritório, 1440px) lendo a caixa pra priorizar. Larissa e Eliana **produzem** relato, não consomem esta tela.

## Goals

- Três abas com número. Fila à esquerda (texto, empresa, quem, idade, selos) e chamado aberto à direita, com o texto
  inteiro, as fotos, a tela, o pedido e a conversa com quem relatou. Na Entrada, quem não consegue trabalhar vem primeiro.
- O topo diz há quanto tempo espera o mais antigo.
- Filtro por módulo e busca quando a fila é longa; 20 por vez.
- Aceitar (vira a tarefa de mesmo número), perguntar, concluir com resposta, fechar sem fazer e reabrir, com Desfazer.
- O aceito diz com quem está (Claude, uma pessoa, a equipe ou a decisão na Jana) e se já começou ou está na fila.

## Non-Goals

- ❌ Esta tela ainda não promete prazo (SLA) a quem relatou.
- ❌ NÃO avisa por e-mail nem SMS: a resposta chega dentro do sistema, em "Meus chamados". Exceção: o chamado aberto numa
  conversa de WhatsApp recebe a pergunta e a resposta nela, só na empresa que ligou o aviso (UC-VOZ-43, [W] 2026-12-31).
- ❌ NÃO leva o relato, o nome ou a empresa para o trabalho, que toda a equipe vê.
- ❌ NÃO edita nem apaga o texto do relato (é registro do que a pessoa disse).
- ❌ NÃO cruza tenants para quem tem só `vozdocliente.triar` (`business_id` da sessão, Tier 0). **Exceção:** o
  superadmin vê a caixa única de todas as empresas, com a coluna Empresa — decisão [W] 2026-12-11 ("juntar
  empresas"), UC-VOZ-15.
- ❌ NÃO expõe a caixa a quem não tem `vozdocliente.triar` (texto + autor + tela = pessoa identificada, LGPD Art. 7º).

## Automation hooks

- "Abrir esta tela" só vira link quando `url_vista` é caminho deste site; endereço de fora ou `javascript:` fica em texto.

## Anti-hooks

- ❌ NÃO cria US por severidade nem por volume de relatos parecidos.
- ❌ NÃO escala nem reordena backlog sozinho.
- ❌ NÃO deduplica relato na tela (a dedup de reenvio idêntico é do `store`; duplicado parecido é decisão de quem tria).

## Acesso

O superadmin chega pelo item "Chamados" da PLATAFORMA, abaixo de Clientes; quem só tria, pelo item no grupo SISTEMA.
Os dois mostram quantos esperam triagem (UC-VOZ-18, [W] 2026-12-22).

`vozdocliente.triar` ou `superadmin` — decisão `PERM-VOZ` ([W] 07/10, D1 de telas-soltas). Sem isso, 403 do servidor,
antes de a flag ser avaliada.

## UX targets

- Cabe em 1280px sem rolagem horizontal. Abaixo de `lg`, mostra a fila **ou** o chamado, com "Voltar para a fila".
- Copy do vazio: "Nenhum chamado esperando."
- Estados: cheia · filtrada-vazia · vazia · carregando.

## Pendências antes de `status: live`

- [ ] [W] aprova Non-Goals + Anti-hooks.
- [ ] Screenshot da Page com a flag ligada (biz=1) + smoke de produção.
