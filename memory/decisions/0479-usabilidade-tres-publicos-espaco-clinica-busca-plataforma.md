---
slug: 0479-usabilidade-tres-publicos-espaco-clinica-busca-plataforma
number: 479
title: "Usabilidade dos três públicos: espaço da clínica por nível, busca de pessoas, app do associado e hub da plataforma (emenda 0475)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
module: null
quarter: 2026-Q4
tags: [clinica, associacoes, plataforma, vivafibro, usabilidade, menu, busca, fibromialgia, multi-tenant]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0475-espaco-por-tipo-de-empresa-associacao
  - 0474-clinica-do-profissional-indicada-pelo-paciente
  - 0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0305-modo-suporte-cross-tenant-exceto-operador
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "a caixa de Mensagens da clínica existir — entra como 6º item do espaço `clinica`, com `permissao`"
  - "[W] decidir que a agenda da recepção é recurso pago — volta a ser \"em breve\" e o U2-04 passa a exigir o plano de gestão"
  - "um terceiro espaço (advogado, município) — outra chave em config/espacos.php e outra fonte em config/busca.php"
---

# ADR 0479 — Usabilidade dos três públicos (associado, clínica, plataforma)

## Contexto

O padrão "Navegação e usabilidade para todos" (aba Comercialização do plano) diz: cada pessoa vê só o seu
espaço (tipo de empresa + nível), que começa pelo "Hoje", tem no máximo 6 itens no menu e põe a pessoa no
centro; busca em qualquer tela; celular primeiro (toque ≥ 44 px, letra ≥ 16 px, contraste AA nos dois temas);
pouco esforço (rascunho salvo sozinho, desfazer em vez de "tem certeza?"); linguagem de gente. O PR U1 aplicou
isso à associação (ADR 0475). O PR U2 aplica ao **associado** (paciente com fibromialgia, no celular, com dor e
cansaço), à **clínica** do profissional (5 níveis — ADR 0474 D6) e à **plataforma** (o superadmin, só agregado —
ADR 0469). A ADR 0475 já previa: "um segundo tipo de empresa (clínica do profissional, C4) pedir o próprio
espaço — entra como outra chave em config/espacos.php, sem código novo".

## Decisão

1. **A clínica é um espaço** (`config/espacos.php` → `clinica`). Quem diz que a empresa é uma clínica é o módulo
   dono (`ClinicaAcesso::ehClinica`: tem a ficha em `clinica_clinicas`, que só nasce pelo cadastro da clínica).
   Menu: Hoje · Pacientes · Agenda · Equipe (Financeiro e Mensagens ficam fora até existirem); Vendas, Fiscal, Estoque e Produção ficam fora, também
   por URL (o mesmo `RespeitaEspacoDaEmpresa`, com o aviso dizendo o espaço certo).
2. **Item de espaço pode exigir permissão** (`permissao`, basta uma). É assim que o menu muda pelo **nível** da
   pessoa sem `if` de nível no código: Recepção vê Agenda e nunca dado clínico; Equipe só o
   Responsável técnico. A rota de cada tela confere a mesma permissão — o menu só esconde o que a URL já barra.
3. **No máximo 6 itens em todo espaço.** A associação passa de 8 para 6: Documentos, diretoria e financeiro
   simples moram em "Associação" (as abas do módulo); o Jurídico entra por "Direitos" (para quem só tem o
   Jurídico) e sempre pela aba Jurídico da ficha única.
4. **Busca de pessoas** (`/busca/pessoas`, contrato `App\Contracts\Busca\FonteDePessoas`, fontes em
   `config/busca.php`): nome, CPF ou telefone (números comparados sem pontuação), só dentro da empresa da sessão
   e só do que o usuário pode ver — a fonte mora no módulo dono e usa o portão dele (pacote + permissão, o mesmo
   das telas). O número compara só de três formas: os 4 últimos dígitos do celular
   (exatamente 4), o celular completo (10 a 13 dígitos, igual sem pontuação) ou o CPF/CNPJ completo (11 ou 14,
   igual); nenhum tamanho intermediário compara. Só essas buscas contam no limite por minuto por pessoa
   (`busca.por_minuto_com_numero`), para ninguém reconstruir um número por tentativas. As listas e buscas de
   contatos do ERP (`/contacts`, `/cliente`, `/check-mobile`…) ficam fora dos espaços (404, também por XHR). No ERP
   todo, o `/check-mobile` (celular já cadastrado?) só atende quem cadastra/edita contato, só compara o celular
   completo (10 a 13 dígitos, igual), conta no mesmo limite e só diz os nomes a quem tem `customer.view` ou
   `supplier.view`; as buscas de contato dos cadastros (associado, paciente Fisio) comparam como a busca global e
   devolvem o celular mascarado (seguimento, refutação r3). A resposta traz só nome, o
   **final** do celular ou do CPF e para onde ir (a Recepção vai à agenda, nunca à ficha). No espaço, a barra do
   topo e o Ctrl/⌘+K abrem a busca; fora de espaço, nada muda.
5. **App do associado**: depois do PIN, começa pelo "Hoje" (o que fazer agora) e tem a **barra inferior** com
   Hoje · Meu laudo · Meus direitos · Documentos · Carteirinha (carteirinha e etapa do laudo a 1 toque); o avatar
   leva à "Minha conta" (dados, autorizações, meus profissionais).
6. **Agenda da recepção no Grátis (proposta — decisão [W]).** O U2-04 pede que a recepção marque uma consulta em
   30 segundos; sem agenda, a Recepção não tem o que fazer. A agenda da recepção (`/clinica/consultas`: marcar,
   cancelar com Desfazer) entra no Grátis, sem cobrança; o "em breve" do plano de gestão fica para o que é
   gestão: o paciente marcar sozinho pelo celular ("Agenda online"), lembretes por WhatsApp, financeiro e NFS-e.
   Nenhum preço (sai do piloto). **Se [W] decidir que a agenda é paga, reverte-se este item** (review trigger).
7. **Rascunho do atendimento** salvo sozinho (`clinica_rascunhos`), cifrado como o prontuário, um por pessoa ×
   paciente, **só o autor lê**; registrar apaga.
8. **Mensagens de erro em linguagem de gente** (`App\Support\Validacao\ValidacaoHumana`): a frase começa pelo
   que fazer ("Preencha", "Confira", "Escolha") e nunca mostra o nome técnico do campo. Não depende do idioma
   da sessão (o portal e o cadastro público rodam sem usuário) e não mexe no `lang/` do core.
9. **Hub da plataforma** (`/plataforma`, só `superadmin`): 6 abas — Painel · Clientes · Indicações · Leis e
   mapa · Acessos · Suporte —, só agregado: o Painel conta; Clientes mostra o nome da EMPRESA cliente, o tipo e
   QUANTAS pessoas ela cuida, nunca quem; entrar numa empresa é pelo Suporte, com motivo e registro (ADR 0305).

## Consequências

- Nova chave de espaço + nova fonte de busca = novo público, sem código no shell.
- Os testes do U1 que fixavam o menu de 8 itens foram corrigidos no mesmo PR (precedência: o padrão da
  Comercialização é mais novo que o U1).
- O espaço segue sendo recorte de **experiência**: a segurança continua no pacote + permissão do módulo dono e
  no escopo de empresa (ADR 0093).

## Verificação

`Modules/Clinica/Tests/Feature/UsabilidadeU2ContratoTest.php` (U2-01, U2-02, U2-04, U2-05, U2-06) ·
`e2e/u2/usabilidade-u2.spec.ts` (U2-01..U2-08, celular 390 px e computador) · grade `u2-grade-telas` do e2e-gate.
