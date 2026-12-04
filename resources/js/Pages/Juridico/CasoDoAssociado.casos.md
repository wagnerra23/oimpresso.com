---
id: pages-juridico-casodoassociado-casos
casos: Jurídico · caso · /juridico/casos/{id}
irmaos: CasoDoAssociado.charter.md (lei) · CasoDoAssociado.tsx (tela)
tecnica: Caso de uso = narrativa do advogado da associação + critério de aceite verificável (Dado/Quando/Então)
por_que: parte do dossiê que o associado não liberou aparecendo é quebra de consentimento; valor de benefício calculado aqui é risco de erro caro e fora do escopo; assinatura que não confere com o texto invalida a procuração; prazo errado perde o direito do associado.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "pendente — lane verticais-pest (MySQL) do PR do lote J1"
related_us: [US-JURIDICO-001, US-JURIDICO-003, US-JURIDICO-004, US-JURIDICO-005, US-JURIDICO-006, US-JURIDICO-007]
---

# Casos de Uso & Aceite — Jurídico · caso (`/juridico/casos/{id}`)

> **Âncora:** ADR 0461, LGPD art. 7º I e 37, MP 2.200-2/2001, CPC arts. 219, 220 e 224, Lei 9.784/99 art. 66 e SPEC US-JURIDICO-001/003/004/005/007. Aviso ao associado no molde de lembrete de data ao cliente (Clio), sem conteúdo jurídico. Protótipo `prototipos/associacoes/EmpJuridicoPrazo.dc.html`. Padrão de tela PT-03 Detalhe. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-JURC-01 | o caso traz só as partes do dossiê liberadas | must | `JuridicoCasoContratoTest` |
| UC-JURC-02 | laudo conjunto concluído aparece quando liberado; o em andamento, não | must | `JuridicoCasoContratoTest` |
| UC-JURC-03 | ler o CNIS fictício grava vínculos, tempo e PDF; sem o CNIS liberado, 403 | must | `JuridicoCasoContratoTest` |
| UC-JURC-04 | exportação com PDF, planilha e resumo, sem valor de benefício | must | `JuridicoCasoContratoTest` |
| UC-JURC-05 | procuração com o perfil OAB; o texto baixado é o que se assina | must | `JuridicoCasoContratoTest` |
| UC-JURC-06 | .p7s conferido contra o texto; texto diferente, emissor fora da ICP ou papel errado, recusados | must | `JuridicoCasoContratoTest` |
| UC-JURC-07 | prazo processual em dias úteis com recesso, administrativo em dias corridos; cumprido | must | `JuridicoCasoContratoTest` |
| UC-JURC-08 | situação e tipo do caso mudam e ficam no registro | should | `JuridicoCasoContratoTest` |
| UC-JURC-09 | simulador LC 142 do Direitos sobre o CNIS do caso, sem contar concomitância duas vezes | must | `JuridicoCasoContratoTest` |
| UC-JURC-10 | advogado marca avisar o associado e o que levar; sem marcar, nada grava; texto longo recusado | must | `JuridicoAvisoDePrazoContratoTest` |
| UC-JURC-11 | com o pedido do associado, o aviso sai pela porta única com o texto fixo (data e o que levar), uma vez por marco | must | `JuridicoAvisoDePrazoContratoTest` |
| UC-JURC-12 | sem pedido, desligado, prazo não marcado, cumprido, revogado ou sem contrato: nada sai e o contrato não é chamado | must | `JuridicoAvisoDePrazoContratoTest` |
| UC-JURC-13 | véspera pelo comando `juridico:avisar-prazos`, idempotente, só para o prazo de amanhã | must | `JuridicoAvisoDePrazoContratoTest` |
| UC-JURC-14 | isolamento 98 × 99 no pedido e no comando por empresa | must | `JuridicoAvisoDePrazoContratoTest` |

---

## UC-JURC-01 · Só o que foi liberado · `must`
- **Aceite:** Dado o associado que liberou só o CNIS · Quando o advogado abre o caso · Então o dossiê tem uma parte só, `cnis`.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-01`.
- **Status: 🧪**

## UC-JURC-02 · Laudo conjunto concluído · `must`
- **Aceite:** Dado um laudo conjunto concluído e outro em andamento no plano, e a parte `laudo_conjunto` liberada · Quando o advogado abre o caso · Então só o concluído aparece, com a conclusão; o CNIS, não liberado, não aparece e não pode ser lido.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-02`.
- **Status: 🧪**

## UC-JURC-03 · Ler o CNIS · `must`
- **Aceite:** Dado o extrato fictício · Quando o advogado cola o texto e anexa o PDF · Então grava 5 vínculos, 11748 dias sem concomitância (214 de concomitância), o hash do texto e o PDF no disco privado, e registra `cnis_importado`. Texto sem vínculo · Então erro. Caso sem o CNIS liberado · Então 403 para ler e exportar.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-03`.
- **Status: 🧪**

## UC-JURC-04 · Exportar para a ferramenta de cálculo · `must`
- **Aceite:** Dado o CNIS lido · Quando o advogado exporta para Cálculo Jurídico e para Previdenciarista · Então cada .zip tem `cnis.pdf`, `vinculos.csv`, `resumo.json` e `LEIA-ME.txt` com o passo de importação do destino, e nenhum valor de benefício. Sem leitura · Então 404. Destino fora da lista · Então 404.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-04`.
- **Status: 🧪**

## UC-JURC-05 · Procuração gerada · `must`
- **Aceite:** Dado o perfil OAB do advogado · Quando gera a procuração · Então o texto traz a OAB, o hash é o do texto e o download devolve exatamente o texto. Contrato sem campo obrigatório · Então erro no campo.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-05`.
- **Status: 🧪**

## UC-JURC-06 · Assinatura ICP-Brasil · `must`
- **Aceite:** Dado a procuração · Quando chega um .p7s de outro texto, de emissor fora da ICP-Brasil ou do papel `advogado` (que não assina procuração) · Então é recusado. Quando chega o .p7s do outorgante sobre o texto exato · Então é gravado com o hash do documento e a tela mostra assinado; um segundo do mesmo papel é recusado.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-06`.
- **Status: 🧪**

## UC-JURC-07 · Prazos · `must`
- **Aceite:** Dado uma intimação em 04/12/2026 com 15 dias úteis e uma ciência em 02/12/2026 com 30 dias corridos · Quando o advogado inclui os prazos · Então vencem em 27/01/2027 (recesso de 20/12 a 20/01) e 04/01/2027 (01/01 é feriado, depois fim de semana). Marcar cumprido grava a data; a caixa mostra o próximo prazo aberto. Tipo fora da lista · Então erro.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-07`.
- **Status: 🧪**

## UC-JURC-08 · Situação do caso · `should`
- **Aceite:** Dado o caso novo · Quando o advogado muda tipo e situação · Então grava e registra `caso_alterado` com os campos. Situação fora da lista · Então erro.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-08`.
- **Status: 🧪**

## UC-JURC-09 · Simulador LC 142 · `must`
- **Aceite:** Dado o caso com o CNIS liberado · Quando o advogado simula antes de ler o CNIS · Então aviso para ler antes. Lido o CNIS fictício, com o vínculo 4 marcado como com deficiência, sexo F e 50 anos · Então 264 meses com e 126 sem deficiência, grau grave com 348 meses apurados, pelo simulador do Direitos. Sem pedir · Então nada é simulado. Sexo inválido · Então erro na tela.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-09`.
- **Status: 🧪**

## UC-JURC-10 · Advogado marca o aviso · `must`
- **Aceite:** Dado o caso da associação · Quando o advogado inclui um prazo marcando "Avisar a associada pelo WhatsApp" e "O que levar" · Então o prazo grava `avisar_associado` e `o_que_levar`, com o vencimento do servidor. Sem marcar · Então nada disso grava. O que levar com mais de 160 caracteres · Então erro no campo.
- **Teste:** `JuridicoAvisoDePrazoContratoTest` — `UC-JURC-10`.
- **Status: 🧪**

## UC-JURC-11 · Aviso pela porta única, só com o pedido · `must`
- **Aceite:** Dado que a equipe registrou o pedido do associado (fica no registro de acessos) · Quando o advogado inclui o prazo marcado · Então sai um aviso pelo contrato `AvisaClienteWhatsapp`, para o contato do associado e com a empresa explícita, com o texto exato "Olá, <primeiro nome>. Aqui é a <associação>. Você tem um compromisso no dia <dd/mm/aaaa>. Leve: <o que levar>. Dúvidas, fale com o seu advogado." — sem a descrição, o tipo ou o número do processo. O mesmo prazo e marco não sai duas vezes. Cancelar o pedido grava e fica no registro.
- **Teste:** `JuridicoAvisoDePrazoContratoTest` — `UC-JURC-11`.
- **Status: 🧪**

## UC-JURC-12 · Barrado sem chamar o contrato · `must`
- **Aceite:** Dado um prazo marcado · Quando falta o pedido do associado, a chave `juridico.avisos.ligado` está desligada, o prazo não foi marcado, está cumprido, a autorização foi revogada ou o contrato do WhatsApp não está ligado · Então nada sai e o contrato não é chamado. Sem o que levar · Então a linha "Leve:" não entra.
- **Teste:** `JuridicoAvisoDePrazoContratoTest` — `UC-JURC-12`.
- **Status: 🧪**

## UC-JURC-13 · Véspera pelo comando · `must`
- **Aceite:** Dado um prazo marcado que vence em 27/01/2027 e outro em outra data · Quando `juridico:avisar-prazos` roda em 26/01/2027 · Então sai um aviso só do primeiro, com a data e o que levar. Rodar de novo · Então não repete.
- **Teste:** `JuridicoAvisoDePrazoContratoTest` — `UC-JURC-13`.
- **Status: 🧪**

## UC-JURC-14 · Isolamento 98 × 99 · `must`
- **Aceite:** Dado o caso da empresa 98 · Quando a equipe da 99 tenta registrar o pedido na autorização da 98 · Então 404 e nada muda. Quando o comando roda só para a 99 · Então o prazo da 98 não é avisado; rodando para a 98 · Então sai, com a empresa 98 no contrato.
- **Teste:** `JuridicoAvisoDePrazoContratoTest` — `UC-JURC-14`.
- **Status: 🧪**

---

## Trilha do tempo
- 2026-12-02 · [CC] criado com as US-JURIDICO-001/003/004/005 (lote J1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-02 · [CC] UC-JURC-09 (US-JURIDICO-006) depois do Direitos (#11750) no main.
- 2026-12-04 · [W+C] UC-JURC-10..14 (US-JURIDICO-007) substituem o [BACKLOG] do aviso de prazo.
