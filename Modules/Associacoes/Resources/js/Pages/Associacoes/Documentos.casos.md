---
id: modules-associacoes-pages-associacoes-documentos-casos
casos: Associações · Documentos · /associacoes/documentos
irmaos: Documentos.charter.md (lei) · Documentos.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: documento vencido fecha edital; diretoria errada invalida a ata.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — nasce com o canvas aprovado (ADR 0470). O veredito entra quando a lane MySQL rodar AssociacoesGestaoTelasContratoTest."
related_us: [US-ASSOC-002, US-ASSOC-032, US-ASSOC-007, US-ASSOC-009]
---

# Casos de Uso & Aceite — Associações · Documentos (`/associacoes/documentos`)

> **Âncora:** ADR 0470 (D0: cada associação é uma empresa). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCD-00 | documentos e diretoria | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-01 | trocar diretoria pela ata [T0] | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-02 | regra da mensalidade | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-03 | aba Dossiê | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-04 | Painel da associação | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-05 | conta que recebe e gerar para novas | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCD-06 | vazio com próximo passo | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCD-07 | catálogo de tipos | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-ASSOCD-08 | conferência enviado → aceito/recusado com motivo [T0] | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-ASSOCD-09 | aviso 30 dias, versão nova e quem viu | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-ASSOCD-10 | tipo sensível vai ao núcleo do paciente | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-ASSOCD-11 | prontidão das 5 certidões por esfera | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-ASSOCD-12 | cadastros oficiais como processo | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-ASSOCD-13 | motivo no diálogo do DS e recusa do servidor visível | must | `tests/js/associacoes-falhas-visiveis.test.tsx` |

---

## UC-ASSOCD-00 · documentos e diretoria · `must`
- **Aceite:** Quando abre · Então traz a ficha da empresa, os documentos com validade e os cargos da diretoria; enviar documento volta para esta tela.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-01 · trocar diretoria pela ata [T0] · `must`
- **Aceite:** Quando troca a diretoria · Então grava nomes e cargos; a 99 não troca a da 98.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-02 · regra da mensalidade · `must`
- **Aceite:** Valor e dia (1 a 28) são salvos pelo Painel.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-03 · aba Dossiê · `must`
- **Aceite:** A aba Dossiê leva ao dossiê da ficha da empresa.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-04 · Painel da associação · `must`
- **Aceite:** O Painel (/associacoes) traz dados, diretoria, regra, KPIs, documentos e atalhos (canvas AssocFicha).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-05 · conta que recebe e gerar para novas · `must`
- **Aceite:** Dado contas do Financeiro na 98 e na 99 · Quando a 98 salva a regra da mensalidade no Painel · Então só aceita conta da própria empresa (a da 99 dá erro), grava "Gerar para novas associadas", e quem manda só valor e dia não mexe nas duas.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCD-05` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCD-06 · vazio com próximo passo · `must`
- **Aceite:** Sem documento · Então a tela abre vazia dizendo por onde começar (estatuto, ata, CNPJ, certidões) e, para quem edita, o botão Enviar documento.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCD-06` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCD-07 · catálogo de tipos · `must`
- **Aceite:** Dado o catálogo de tipos de documento · Então cada tipo diz quem envia (associação ou associada), a validade padrão, os formatos aceitos (PDF ou foto), a esfera das certidões e se é sensível (laudo, exame, receita).
- **Prioridade:** must · **US:** US-ASSOC-007
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-ASSOCD-07`.
- **Status: 🧪**

## UC-ASSOCD-08 · conferência com motivo visível a quem enviou `[T0]` · `must`
- **Aceite:** Dado um documento enviado por foto ou PDF, pela tela ou pelo link + PIN · Quando a associação confere · Então ele passa de enviado a em conferência e a aceito ou recusado; recusar exige motivo, e o motivo aparece para quem enviou na área dela. Quem só lê não confere; a 99 não acha o documento da 98.
- **Prioridade:** must · **US:** US-ASSOC-007
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-ASSOCD-08`.
- **Status: 🧪**

## UC-ASSOCD-09 · aviso de vencimento, versão nova e trilha de quem viu · `must`
- **Aceite:** Dado um documento com validade · Então ele aparece no aviso a partir de 30 dias antes de vencer; a versão nova substitui sem apagar a anterior (que continua guardada, fora da lista), e cada abertura do arquivo grava quem viu.
- **Prioridade:** must · **US:** US-ASSOC-007
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-ASSOCD-09`.
- **Status: 🧪**

## UC-ASSOCD-10 · tipo sensível vai ao núcleo do paciente · `must`
- **Aceite:** Dado um tipo marcado como sensível (laudo, exame, receita) · Quando alguém tenta enviar pela associação, na tela ou pelo link + PIN · Então o envio é recusado ali com o recado de que vai para o app de saúde da pessoa (núcleo do paciente), e nada é gravado no módulo.
- **Prioridade:** must · **US:** US-ASSOC-007
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-ASSOCD-10`.
- **Status: 🧪**

## UC-ASSOCD-11 · prontidão das 5 certidões por esfera · `must`
- **Aceite:** Dado as 5 certidões (Receita/PGFN, FGTS e trabalhista na federal; a estadual; a municipal) · Então a tela mostra a prontidão por esfera — certidões em dia e o tempo de CNPJ que a parceria daquela esfera pede (1 ano no município, 3 no estado e na União) — e fica verde só quando as 5 estão em dia; recusada ou vencida não conta.
- **Prioridade:** must · **US:** US-ASSOC-009
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-ASSOCD-11`.
- **Status: 🧪**

## UC-ASSOCD-12 · cadastros oficiais como processo · `must`
- **Aceite:** Dado os cadastros oficiais (SIGEF, Transferegov, conselho municipal, utilidade pública municipal e estadual) · Então cada um aparece com a situação (não começou, etapa atual, concluído) e o que falta, como um processo com etapas; os modelos prontos se instalam uma vez só e a 99 não vê os da 98.
- **Prioridade:** must · **US:** US-ASSOC-009
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-ASSOCD-12`.
- **Status: 🧪**

## UC-ASSOCD-13 · motivo no diálogo do DS e recusa do servidor visível · `must`
- **Aceite:** Dado um documento na lista · Quando alguém recusa ou tira da lista · Então o motivo é pedido no diálogo do Design System, o botão só libera com 3 letras ou mais, e a recusa do servidor aparece na tela.
- **Prioridade:** must · **US:** US-ASSOC-007
- **Teste:** `tests/js/associacoes-falhas-visiveis.test.tsx` — `UC-ASSOCD-13`.
- **Status: 🧪**

## Histórico

- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": UC-ASSOCD-13 novo (motivo no diálogo do DS, era `window.prompt`); bloco que não carrega mostra aviso com "Tentar de novo"; tabela rola no celular. Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
- 2026-12-04 · [CC] onda C (motor de documentos e de processos): os 6 bullets do backlog viraram UC-ASSOCD-07..12, com teste em `AssociacoesMotorDocumentosProcessosContratoTest`. UCs 00..06 revalidados: nenhum muda.
