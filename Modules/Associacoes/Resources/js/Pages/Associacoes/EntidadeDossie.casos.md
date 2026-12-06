---
id: modules-associacoes-pages-associacoes-entidadedossie-casos
casos: Associações · Dossiê da entidade · /associacoes/mapa/{id}/dossie
irmaos: EntidadeDossie.charter.md (lei) · EntidadeDossie.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: o dossiê é o argumento da conversa com a entidade; prazo do MROSC errado promete verba que ela ainda não pode pedir, e o mapeamento é dado interno da plataforma que não pode vazar para outra empresa.
owner: wagner
last_run: "2026-12-06"
last_run_ci: "_pendente_ — nasce com a US-ASSOC-031. O veredito entra quando a lane MySQL rodar AssociacoesDossieDaEntidadeContratoTest."
related_us: [US-ASSOC-031]
related_adrs: [93, 469, 470, 472]
---

# Casos de Uso & Aceite — Associações · Dossiê da entidade (`/associacoes/mapa/{id}/dossie`)

> **Âncora:** US-ASSOC-031 e o protótipo PlatEntidadeDossie. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ENTDOS-00 | só superadmin; 6 blocos com origem | must | `AssociacoesDossieDaEntidadeContratoTest` |
| UC-ENTDOS-01 | entidade de outra empresa → 404 [T0] | must | `AssociacoesDossieDaEntidadeContratoTest` |
| UC-ENTDOS-02 | prontidão e prazos do MROSC | must | `AssociacoesDossieDaEntidadeContratoTest` |
| UC-ENTDOS-03 | JSON faltando não derruba | must | `AssociacoesDossieDaEntidadeContratoTest` |
| UC-ENTDOS-04 | contagem das oportunidades = itens reais | must | `AssociacoesDossieDaEntidadeContratoTest` |
| UC-ENTDOS-05 | pesquisa de nível salva (ou vazio) | must | `AssociacoesDossieDaEntidadeContratoTest` |
| UC-ENTDOS-06 | contatos, próximo passo e leis | should | `AssociacoesDossieDaEntidadeContratoTest` |
| UC-ENTDOS-07 | PDF A4 com os mesmos blocos | must | `AssociacoesDossieDaEntidadeContratoTest` |

---

## UC-ENTDOS-00 · só o superadmin abre; 6 blocos com a origem · `must`
- **Aceite:** Dado uma entidade no mapeamento da plataforma · Quando quem não é superadmin abre a tela ou o PDF · Então recebe 403; e o superadmin vê Prontidão, Documentos e liderança, Oportunidades mapeadas, Pesquisa de nível, Contatos e Leis que se aplicam, nessa ordem, cada bloco com "origem: …".
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php`
- **Status: 🧪**

## UC-ENTDOS-01 · entidade de outra empresa responde 404 · `must` · [T0]
- **Aceite:** Dado uma linha do mapeamento da 99 · Quando o superadmin na sessão da 98 abre o dossiê ou o PDF dela · Então responde 404.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php`
- **Status: 🧪**

## UC-ENTDOS-02 · prontidão pelos documentos anexados e pelos prazos do MROSC · `must`
- **Aceite:** Dado CNPJ aberto em 04/01/2024, estatuto e ata anexados · Quando o dossiê é montado em 02/12/2026 · Então Municípios e DF já podem e Estados e União "a partir de 04/01/2027"; acordo de cooperação e conselhos aparecem prontos e o resto mostra o que falta. No DF o prazo de 1 ano vira 2; abertura só com mês conta do mês seguinte; sem abertura, nenhum prazo é liberado ("sem data do CNPJ").
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php`
- **Status: 🧪**

## UC-ENTDOS-03 · JSON faltando ou quebrado não derruba o dossiê · `must`
- **Aceite:** Dado `publico`/`interno` nulos, vazios ou com JSON inválido · Quando o dossiê é montado · Então os 6 blocos saem, os sem dado vazios com o próximo passo, e a etiqueta "Não é cliente" aparece.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php`
- **Status: 🧪**

## UC-ENTDOS-04 · a contagem das oportunidades é a dos itens anotados · `must`
- **Aceite:** Dado 3 oportunidades anotadas e uma sem título · Quando o dossiê é montado · Então o bloco mostra 3 linhas e "3 anotadas por você".
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php`
- **Status: 🧪**

## UC-ENTDOS-05 · pesquisa de nível lida do que foi salvo · `must`
- **Aceite:** Dado duas pesquisas salvas em `interno.pesquisa` · Quando o dossiê é montado · Então vale a mais recente, com "x de y itens" por nível, a data e o nível; sem pesquisa salva, o bloco fica vazio e manda fazer a pesquisa na ficha.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php`
- **Status: 🧪**

## UC-ENTDOS-06 · contatos, próximo passo e leis · `should`
- **Aceite:** Dado contatos registrados · Quando o dossiê é montado · Então aparecem do mais recente para o mais antigo, com o próximo passo e a etiqueta "Respondeu em dd/mm"; os campos antigos do Gerente também servem. As leis trazem as federais, o estado e a cidade (ou "a levantar na biblioteca") e sempre a Lei 13.019 (MROSC).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php`
- **Status: 🧪**

## UC-ENTDOS-07 · PDF A4 com os mesmos blocos · `must`
- **Aceite:** Dado o superadmin no dossiê · Quando clica em "Baixar PDF (A4)" · Então baixa um PDF A4 montado da mesma saída do serviço (os mesmos blocos da tela).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php`
- **Status: 🧪**
