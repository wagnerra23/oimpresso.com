---
id: modules-associacoes-pages-associacoes-empresas-casos
casos: Associações · Empresas das associações · /associacoes/empresas
irmaos: Empresas.charter.md (lei) · Empresas.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: fibromialgia é dado de saúde (LGPD art. 11). Se duas associações dividem uma empresa, o prontuário de uma aparece para a outra; a adesão por código é o que põe cada associação na sua empresa e deixa a rede só com o número.
owner: wagner
last_run: "2026-12-02"
related_us: [US-ASSOC-006]
---

# Casos de Uso & Aceite — Associações · Empresas das associações (`/associacoes/empresas`)

> **Âncora:** [ADR 0464](../../../../../../memory/decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md) D2 (ficha aponta a empresa), D3 (adesão por código), D5 (`associacoes.rede` só na federação), D6 (superadmin). Padrão PT-02. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCE-00 | item "Empresas das associações" no menu, mesma regra da rota | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-01 | rede gera código; o banco guarda só o hash | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-02 | associação adere com o código; ficha própria criada; código vale uma vez | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-03 | na empresa da associação `associacoes.rede` não abre nada da federação | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-04 | só o superadmin vincula direto pelo número da empresa | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-05 | desfazer o vínculo não apaga associada | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-06 | um vínculo só (`empresa_id`, único) e um caminho só para criar a empresa | must | `AssociacoesEmpresasContratoTest` |
| UC-ASSOCE-07 | o dossiê da rede não leva dado de associada nem dado clínico | must | `AssociacoesEmpresasContratoTest` |

---

## UC-ASSOCE-00 · Chego na tela pelo menu
- **Persona:** diretoria da rede ou quem administra a empresa da associação.
- **Aceite:** Dado usuário com `associacoes.access` e empresa com o pacote · Quando abre o sistema · Então o dropdown "Associações" tem "Empresas das associações", que leva a `/associacoes/empresas`.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-00`.
- **Status: 🧪**

## UC-ASSOCE-01 · A rede gera o código de adesão
- **Persona:** diretoria da rede (`associacoes.rede` + `associacoes.editar`), na empresa da federação.
- **Aceite:** Dado uma associação-membro sem empresa · Quando gera o código · Então recebe o código uma vez, com validade de 7 dias, e o banco guarda só o sha256 (o código em claro não está em coluna nenhuma). Sem `associacoes.rede`: 403.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-01`.
- **Status: 🧪**

## UC-ASSOCE-02 · A associação entra na rede com o código
- **Persona:** quem administra a empresa da associação (`associacoes.editar`).
- **Aceite:** Dado o código gerado pela rede · Quando digita na empresa dela · Então a ficha da federação passa a apontar para a empresa da associação, a empresa da associação ganha a ficha dela (mesmo nome e cidade) e o mesmo código não serve de novo; código vencido ou errado é recusado com mensagem.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-02`.
- **Status: 🧪**

## UC-ASSOCE-03 · Na empresa da associação, "rede" não abre a federação
- **Persona:** Admin da empresa da associação (o `Gate::before` dá todas as permissões).
- **Aceite:** Dado a empresa que aderiu · Quando abre as telas do módulo · Então `veARede` é falso, o papel da tela é `associacao`, e nenhuma ficha, associada ou número da federação ou de outra associação aparece.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-03`.
- **Status: 🧪**

## UC-ASSOCE-04 · Superadmin vincula direto (suporte)
- **Aceite:** Dado uma ficha sem empresa · Quando o superadmin informa o número da empresa · Então vincula; a diretoria sem `superadmin` recebe 403; a própria empresa da rede é recusada.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-04`.
- **Status: 🧪**

## UC-ASSOCE-05 · Desfazer o vínculo não apaga nada
- **Aceite:** Dado uma associação vinculada com associadas na empresa dela · Quando a rede desfaz o vínculo · Então a ficha da federação volta a "sem empresa própria" e as associadas continuam na empresa da associação.
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-05`.
- **Status: 🧪**

## UC-ASSOCE-06 · Um vínculo, um caminho para criar a empresa
- **Persona:** administrador do sistema.
- **Aceite:** Dado a ficha da associação na federação · Quando o administrador cria a empresa dela pelo dossiê (`EmpresaDaAssociacao::criar`, do #11766) · Então o vínculo é gravado por `VinculoDaAssociacao` (o mesmo da adesão por código): `empresa_id` preenchido, `vinculada_em` com data e a ficha própria na empresa nova; não existe outra coluna de vínculo, e `empresa_id` é único (a mesma empresa não entra em duas fichas).
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-06`.
- **Status: 🧪**

## UC-ASSOCE-07 · O dossiê da rede é dado da associação, não da associada
- **Aceite:** Dado o dossiê privado da rede (#11766) · Quando o administrador ou a associação Premium abre · Então aparecem só dados da associação (ficha, leis, MROSC, documentos, projetos, emendas, notas internas e mapa); nenhuma consulta a associada, contato de associada ou tabela clínica (ADR 0464 D4).
- **Teste:** `AssociacoesEmpresasContratoTest` — `UC-ASSOCE-07`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Seletor de empresa para o profissional que atende duas associações (ADR 0464, trade-off).
- **[BACKLOG]** Contrato de operador LGPD aceito na adesão (US-ASSOC-006, ADR 0463 D1).

## Trilha do tempo
- 2026-12-02 · [CC] nasce no lote T1 (ADR 0464), carimbada do PT-02 por `criar-tela.mjs`; UCs derivados da ADR, não do `.tsx`.
- 2026-12-02 · [CC] rebase sobre o #11766: vínculo unificado em `empresa_id`; UC-ASSOCE-06 (um caminho só) e UC-ASSOCE-07 (dossiê sem dado de associada).
