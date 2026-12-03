---
id: pages-linhacuidado-dossie-casos
casos: Dossiê do paciente · /linha-cuidado/pacientes/{id}
irmaos: Dossie.charter.md (lei) · Dossie.tsx (tela)
tecnica: Caso de uso = narrativa da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: dossiê aberto por quem não está no caso é quebra de sigilo; pendência escondida (receita lida pela IA sem conferir, remédio não conferido) vira conduta errada; documento externo misturado com laudo conferido engana o médico (ADR 0467).
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — o LinhaCuidadoDossieContratoTest entrou na lane verticais-pest neste PR; o veredito sai no CI."
related_us: [US-LC-001, US-LC-005]
---

# Casos de Uso & Aceite — Dossiê do paciente (`/linha-cuidado/pacientes/{id}`)

> **Âncora:** ADR 0466 D5 e ADR 0471 (lote N3), ADR 0467 D1/D2 (origem dos dados) e ADR 0461 D4 (sigilo). Desenho
> aprovado no canvas "Dossiê do paciente". Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-DOS-01 | abre com 200 e as props do desenho (paciente, plano, agora, todo, documentos, remédios, ia desligada); abrir fica no log do plano | must | `LinhaCuidadoDossieContratoTest` |
| UC-DOS-02 | outra empresa → 404; profissional fora da equipe → 404; sem a permissão → 403 | must | `LinhaCuidadoDossieContratoTest` |
| UC-DOS-03 | "O que fazer agora" conta as transcrições da IA pendentes e o CPF faltando | must | `LinhaCuidadoDossieContratoTest` |
| UC-DOS-04 | documentos separados por categoria, todos como "manual" (não conferido), com o link do arquivo do Fisio | must | `LinhaCuidadoDossieContratoTest` |
| UC-DOS-05 | remédio tirado da lista vai para Histórico; fim no passado ou "SUSPENSO" vai para Suspensos | must | `LinhaCuidadoDossieContratoTest` |
| UC-DOS-06 | os pedidos do Direitos entram como seção do dossiê pelo contrato `SecaoDoDossie` (o LinhaCuidado não importa o Direitos) | must | `DireitosSecaoDoDossieContratoTest` |
| UC-DOS-07 | camada da associação: sem o aceite `dossie_saude`, Saúde e Documentos fechados e nada clínico sai; com o aceite, abrem | must | `DireitosSecaoDoDossieContratoTest` |
| UC-DOS-08 | a empresa 99 não vê paciente, plano nem pedidos da 98 em nenhuma camada | must | `DireitosSecaoDoDossieContratoTest` |
| UC-DOS-09 | um dossiê só: nenhum `use Modules\Direitos\...` no LinhaCuidado e nenhum `DossieDoPaciente` no Associacoes | must | `DossieDoPacienteTest` |

---

## UC-DOS-01 · Abrir o dossiê · `must`
- **Aceite:** Dado um paciente com plano ativo e quem tem a carteira · Quando abre `/linha-cuidado/pacientes/{id}` · Então 200, componente `LinhaCuidado/Dossie`, com o nome do paciente, o plano (início e equipe), o cartão de IA com `liberada = false` e o motivo "Disponível no modo pesquisa (ADR 0467)". O acesso grava `dossie_visto` no log do plano.
- **Teste:** `LinhaCuidadoDossieContratoTest` — `UC-DOS-01`.
- **Status: 🧪**

## UC-DOS-02 · Só quem vê o plano vê o dossiê · `must`
- **Aceite:** Dado um paciente da empresa 98 · Quando o usuário da 99 abre o dossiê dele · Então 404. Profissional da 98 sem a carteira e fora da equipe · 404; o da equipe · 200. Usuário sem `linhacuidado.access` · 403.
- **Teste:** `LinhaCuidadoDossieContratoTest` — `UC-DOS-02`.
- **Status: 🧪**

## UC-DOS-03 · O que fazer agora · `must`
- **Aceite:** Dado duas transcrições da IA pendentes (e uma conferida) e o contato sem CPF · Quando abre o dossiê · Então "agora" traz `transcricoes` com total 2 ("2 receitas para conferir", link para Documentos do Fisio) e `cpf`.
- **Teste:** `LinhaCuidadoDossieContratoTest` — `UC-DOS-03`.
- **Status: 🧪**

## UC-DOS-04 · Documentos por categoria · `must`
- **Aceite:** Dado dois exames laboratoriais, um laudo, um atestado e uma receita (e um tirado da lista) · Quando abre · Então as categorias contam Laboratório 2, Laudos e atestados 2, Receitas 1, Exames de imagem 0; o tirado da lista não aparece; todo documento tem origem `manual` e `url` `/fisio/documentos/{id}/arquivo`.
- **Teste:** `LinhaCuidadoDossieContratoTest` — `UC-DOS-04`.
- **Status: 🧪**

## UC-DOS-05 · Remédios em três grupos · `must`
- **Aceite:** Dado um remédio em uso conferido, um com frequência "SUSPENSO", um com fim no passado e um tirado da lista · Quando abre · Então Em uso tem 1 (origem `equipe`), Suspensos 2, Histórico 1 (com o motivo).
- **Teste:** `LinhaCuidadoDossieContratoTest` — `UC-DOS-05`.
- **Status: 🧪**

## UC-DOS-06 · Direitos é uma seção do dossiê · `must`
- **Aceite:** Dado o Direitos liberado (pacote, o do LinhaCuidado e `direitos.access`) e um pedido do paciente · Quando abre `/linha-cuidado/pacientes/{id}` · Então `direitos.pedidos` traz o pedido com `url` `/meus-direitos/planos/{plano}`, e a seção vem do `SecaoDireitosDoDossie` registrado em `linhacuidado.dossie_secoes` (ADR 0485 D2). Sem o Direitos liberado, `direitos` é null (UC-DOS-01).
- **Teste:** `DireitosSecaoDoDossieContratoTest` — `UC-DOS-06`.
- **Status: 🧪**

## UC-DOS-07 · Camada da associação · `must`
- **Aceite:** Dado o mesmo paciente · Quando a ficha do associado pede a camada da associação sem o aceite `dossie_saude` · Então Saúde e Documentos voltam `liberado = false`, motivo `sem_autorizacao`, sem plano nem itens, e o bloco de saúde é null; a seção de Direitos continua, pela regra do Direitos; nada é gravado no log. Com o aceite, Saúde abre com o plano e o acesso grava `dossie_visto` (ADR 0463 D6).
- **Teste:** `DireitosSecaoDoDossieContratoTest` — `UC-DOS-07`.
- **Status: 🧪**

## UC-DOS-08 · Isolamento nas duas camadas · `must`
- **Aceite:** Dado um paciente da 98 com pedido · Quando o usuário da 99 pede a seção, a camada da associação ou a tela · Então seção vazia, Saúde fechada sem plano, nenhum pedido e 404 na tela (ADR 0093).
- **Teste:** `DireitosSecaoDoDossieContratoTest` — `UC-DOS-08`.
- **Status: 🧪**

## UC-DOS-09 · Um dossiê só · `must`
- **Aceite:** Nenhum arquivo do LinhaCuidado importa o Direitos, e o Associacoes não tem mais serviço DossieDoPaciente próprio (ADR 0485 D2).
- **Teste:** `DossieDoPacienteTest` — `UC-DOS-09`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Direitos: pedido "preparando" aparece em "O que fazer agora" (a seção e a prop null já estão em UC-DOS-06 e UC-DOS-01).
- **[BACKLOG]** Laudo `medico_crm` quando a Medicina publicar registro assinado (ADR 0467 D2).

## Trilha do tempo
- 2026-12-02 · [CC] carimbado por criar-tela.mjs e preenchido com o desenho aprovado (lote N3 da ADR 0466). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-03 · [CC] ADR 0485 D2: dossiê único — seção de Direitos pelo contrato `SecaoDoDossie` e camada da associação no mesmo serviço; UC-DOS-06..09.
