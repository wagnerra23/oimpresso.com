---
id: modules-associacoes-pages-associacoes-empresas-casos
casos: Associações · Empresas das associações · /associacoes/empresas
irmaos: Empresas.charter.md (lei) · Empresas.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: fibromialgia é dado de saúde (LGPD art. 11). Cada associação na sua empresa isola o prontuário; sem papel de rede (ADR 0469), só a plataforma vincula a empresa e só ela vê os números de todas.
owner: wagner
last_run: "2026-12-24"
related_us: [US-ASSOC-006, US-ASSOC-026]
---

# Casos de Uso & Aceite — Associações · Empresas das associações (`/associacoes/empresas`)

> **Âncora:** [ADR 0464](../../../../../../memory/decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md) D1/D2 (cada associação uma empresa, a ficha aponta a empresa), D6 (superadmin) e [ADR 0469](../../../../../../memory/decisions/0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464.md) D1/D4/D5 (sem papel de rede, sem adesão por código; só a plataforma vincula). Padrão PT-02. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCE-00 | "Empresas das associações" e "Painel da plataforma" só no menu do superadmin; a rota segue a mesma regra | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-01 | a adesão por código saiu: sem rota nem serviço | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-02 | o Admin da associação não abre a tela nem mexe em vínculo | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-03 | na empresa da associação, nada da plataforma nem de outra associação aparece | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-04 | só o superadmin vincula direto; a própria empresa da plataforma é recusada | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-05 | desfazer o vínculo não apaga associada | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-06 | um vínculo só (`empresa_id`, único) e um caminho só para criar a empresa | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-07 | o dossiê da plataforma não leva dado de associada nem dado clínico | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-08 | a plataforma vê, por associação, se o termo de operador foi aceito (só data e versão) | must | `AssociacoesEmpresasContratoTest` |

---

## UC-ASSOCE-00 · O superadmin chega na tela pelo menu
- **Persona:** a plataforma (superadmin fora da empresa de uma associação).
- **Aceite:** Dado o superadmin na empresa da plataforma · Quando abre o sistema · Então o dropdown "Associações" tem "Painel da plataforma" e "Empresas das associações", que abrem com 200. Quem não é superadmin (mesmo com `associacoes.editar`) não vê os itens e recebe 403 nas rotas.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-00`.
- **Status: 🧪**

## UC-ASSOCE-01 · Não existe mais adesão por código
- **Aceite:** Dado qualquer usuário · Quando tenta `POST /associacoes/empresas/aderir` ou `.../{id}/codigo` · Então 404: as rotas e os métodos `aderir`/`gerarCodigo` não existem (ADR 0469 D1). As colunas do código ficam no banco, vazias.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-01`.
- **Status: 🧪**

## UC-ASSOCE-02 · O Admin da associação não mexe em vínculo
- **Persona:** Admin da empresa da associação (o `Gate::before` dá tudo, menos `superadmin`).
- **Aceite:** Dado uma ficha sem empresa na plataforma · Quando o Admin da associação abre a tela, vincula ou desfaz · Então 403 nos três, e a ficha continua sem empresa.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-02`.
- **Status: 🧪**

## UC-ASSOCE-03 · Na empresa da associação, nada da plataforma aparece
- **Persona:** Admin da empresa da associação.
- **Aceite:** Dado a empresa vinculada · Quando abre as telas do módulo · Então `vePlataforma` é falso, o alcance é a empresa inteira (só a própria associação), e nenhuma ficha da plataforma ou de outra associação aparece. Controle: o superadmin na plataforma vê as duas fichas.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-03`.
- **Status: 🧪**

## UC-ASSOCE-04 · Superadmin vincula direto (suporte)
- **Aceite:** Dado uma ficha sem empresa · Quando o superadmin informa o número da empresa · Então vincula; quem não é superadmin recebe 403; a própria empresa da plataforma é recusada com mensagem; uma empresa é de uma associação só.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-04`.
- **Status: 🧪**

## UC-ASSOCE-05 · Desfazer o vínculo não apaga nada
- **Aceite:** Dado uma associação vinculada com associadas na empresa dela · Quando o superadmin desfaz o vínculo (a tela pede confirmação no diálogo antes de chamar o servidor) · Então a ficha da plataforma volta a "sem empresa própria" e as associadas continuam na empresa da associação.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-05`.
- **Status: 🧪**

## UC-ASSOCE-06 · Um vínculo, um caminho para criar a empresa
- **Persona:** administrador do sistema.
- **Aceite:** Dado a ficha da associação na plataforma · Quando o administrador cria a empresa dela pelo dossiê (`EmpresaDaAssociacao::criar`, do #11766) · Então o vínculo é gravado por `VinculoDaAssociacao` (o mesmo do vínculo direto): `empresa_id` preenchido, `vinculada_em` com data e a ficha própria na empresa nova; não existe outra coluna de vínculo, e `empresa_id` é único (a mesma empresa não entra em duas fichas).
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-06`.
- **Status: 🧪**

## UC-ASSOCE-07 · O dossiê da plataforma é dado da associação, não da associada
- **Aceite:** Dado o dossiê privado (#11766) · Quando o administrador ou a associação Premium abre · Então aparecem só dados da associação (ficha, leis, MROSC, documentos, projetos, emendas, notas internas e mapa); nenhuma consulta a associada, contato de associada ou tabela clínica (ADR 0464 D4).
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-07`.
- **Status: 🧪**

## UC-ASSOCE-08 · Termo de operador: a plataforma vê só a situação
- **Persona:** a plataforma (superadmin fora da empresa de uma associação).
- **Aceite:** Dado uma associação com empresa própria · Quando a associação aceita o termo de operador na empresa dela (`/associacoes/contrato-operador`) · Então a tela de empresas mostra "Termo de operador aceito em dd/mm/aaaa" para aquela ficha; sem aceite, "a associação ainda não aceitou"; com versão nova, "versão nova esperando o aceite". A plataforma vê só data e versão, nunca aceita em nome da associação (US-ASSOC-006 · ADR 0463 D1 · ADR 0469 D1).
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-08`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- _(o seletor de empresa para o profissional que atende duas associações já existe: US-LC-016 · ADR 0472, `Modules/LinhaCuidado/Services/Profissional/EmpresasDoProfissional.php`, provado em `Modules/LinhaCuidado/Tests/Feature/ProfissionalVariasAssociacoesContratoTest.php`. Fica lá, não aqui.)_
- _(o termo de operador saiu do backlog em 2026-12-04: UC-ASSOCE-08 aqui e o aceite em `ContratoOperador.casos.md`.)_
- **[BACKLOG]** Texto definitivo do termo de operador, depois da revisão jurídica (hoje é MINUTA que só repete as ADRs 0463 D1 e 0469).

## Trilha do tempo
- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": bloco que não carrega mostra aviso com "Tentar de novo". Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-02 · [CC] nasce no lote T1 (ADR 0464), carimbada do PT-02 por `criar-tela.mjs`; UCs derivados da ADR, não do `.tsx`.
- 2026-12-02 · [CC] rebase sobre o #11766: vínculo unificado em `empresa_id`; UC-ASSOCE-06 (um caminho só) e UC-ASSOCE-07 (dossiê sem dado de associada).
- 2026-12-02 · [CC] lote T2 (ADR 0469, sem papel de rede): saem a adesão por código e o lado "rede"; a tela é só do superadmin. UC-ASSOCE-01/02 reescritos (código removido; Admin da associação sem acesso), 00/03/04/05 ajustados.
- 2026-12-04 · [CC] onda D: UC-ASSOCE-08 (situação do termo de operador por associação); o seletor de empresa já é do LinhaCuidado (US-LC-016).
