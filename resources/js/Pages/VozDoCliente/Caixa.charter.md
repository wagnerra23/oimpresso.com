---
id: resources-js-pages-vozdocliente-caixa-charter
page: /voz-do-cliente
component: resources/js/Pages/VozDoCliente/Caixa.tsx
related_prototype: prototipo-ui/cowork/Wagner/voz-do-cliente-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-22"
parent_module: VozDoCliente
related_adrs: [93, 104, 105, 358, 495, 507]
tier: C
charter_version: 3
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

## Mission

Deixar quem cuida do produto ver, num lugar só, o que as pessoas relataram de dentro do sistema — com a tela em que
aconteceu — e decidir à mão o que é aceito e o que é fechado.

## Persona-alvo

Wagner (escritório, 1440px) lendo a caixa pra priorizar. Larissa e Eliana **produzem** relato, não consomem esta tela.

## Goals

- Fila à esquerda (texto, empresa, quem, idade, selos) e chamado aberto à direita, com o texto inteiro em destaque e
  empresa, quem, quando, tipo, gravidade, canal e tela. Pendente primeiro, mais novo primeiro.
- O topo diz quantos esperam, há quanto tempo espera o mais antigo e quantos pendentes são de gravidade alta.
- Filtro por situação com contagem (Todos / Pendentes / Aceitos / Fechados).
- Frescor visível: data e idade do relato.
- Aceitar (vira o trabalho de mesmo número), fechar com motivo e reabrir, com o histórico no chamado.
- O aceito diz em que aba está e acompanha o trabalho: recusado volta com o motivo, concluído fecha.

## Non-Goals

- ❌ Cada relato é um chamado (ADR 0495), mas esta tela ainda não promete SLA nem responde quem relatou: a resposta
  entra com a US-VOZDOCLIENTE-007.
- ❌ NÃO notifica ninguém — nem ao aceitar, nem ao fechar.
- ❌ NÃO leva o relato, o nome ou a empresa para o trabalho, que toda a equipe vê.
- ❌ NÃO edita nem apaga o texto do relato (é registro do que a pessoa disse).
- ❌ NÃO cruza tenants para quem tem só `vozdocliente.triar` (`business_id` da sessão, Tier 0). **Exceção:** o
  superadmin vê a caixa única de todas as empresas, com a coluna Empresa — decisão [W] 2026-12-11 ("juntar
  empresas"), UC-VOZ-15.
- ❌ NÃO expõe a caixa a quem não tem `vozdocliente.triar` (texto + autor + tela = pessoa identificada, LGPD Art. 7º).

## Automation hooks

- Classifica a gravidade auto-declarada (0–4) em Alta / Média / Baixa pelo limiar `vozdocliente.severidade_que_exige_triagem`
  (padrão 3): `≥ limiar` Alta · `limiar − 1` Média · abaixo Baixa · sem valor "—".
- Marca com selo o chamado de gravidade alta e atenua o texto do fechado.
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
- Copy do vazio: "Nenhum chamado ainda."
- Estados: cheia · filtrada-vazia · vazia · carregando.

## Pendências antes de `status: live`

- [ ] [W] aprova Non-Goals + Anti-hooks.
- [ ] Screenshot da Page com a flag ligada (biz=1) + smoke de produção.
- [ ] Uma lista só de Entrada: hoje "Dos clientes" (esta) e "Da equipe" (`/forja/triagem`) são duas telas.
