---
id: resources-js-pages-usuarios-index-casos
casos: Usuários · /users
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a porta de entrada de quem acessa o ERP; usuário de outro negócio na lista ou excluído por engano é incidente.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Usuários

> Thread `sistema/playbook/01`. Derivados do comportamento do `ManageUserController` (Blade
> `manage_user/*`, medido em 2026-10-07 pela baseline `UsuariosContratoTest`), do protótipo
> `usuarios-page.jsx` e das decisões de [W] de 2026-08-19 no `ACESSOS-F1` (D5) — não do `Index.tsx`.
> Testes: [`UsuariosIndexInertiaTest.php`](../../../../tests/Feature/Users/UsuariosIndexInertiaTest.php) ·
> [`UsuariosExcluirTest.php`](../../../../tests/Feature/Users/UsuariosExcluirTest.php) ·
> [`UsuariosDrawerTest.php`](../../../../tests/Feature/Users/UsuariosDrawerTest.php), lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

---

## UC-USUA-01 · /users é só React; as URLs antigas abrem o drawer
- **Persona:** quem administra os acessos do negócio.
- **Aceite:** Dado qualquer empresa · Quando abro `/users` pela URL · Então vejo `Usuarios/Index` (não há mais
  chave nem Blade — thread `sistema/playbook/11`) · E `/users/create`, `/users/{id}/edit` e `/users/{id}`
  levam para `/users?novo=1`, `?editar=ID` e `?usuario=ID`, que abrem o drawer certo.
- **Status: 🧪**

## UC-USUA-02 · A lista é do meu negócio · `[T0]`
- **Aceite:** Dado um usuário meu, um comissionado meu e um usuário de outro negócio · Quando a lista carrega
  (prop deferida `usuarios`) · Então vejo o meu, com a função sem o `#negócio`, e não vejo os outros dois ·
  E a minha própria linha vem marcada como "você".
- **Status: 🧪**

## UC-USUA-03 · Cada ação respeita a permissão
- **Aceite:** Dado só `user.view` · Quando abro a tela · Então `pode` vem só com `ver` · E sem `user.view` nem
  `user.create` a tela responde 403.
- **Status: 🧪**

## UC-USUA-04 · Excluir pela tela usa o endpoint de sempre · `[T0]`
- **Aceite:** Dado um usuário meu · Quando a tela manda o pedido de excluir (verbo `DELETE` com
  `X-Requested-With`, como a Blade) · Então ele é excluído (soft delete) e a resposta traz `success = true` · E o mesmo
  pedido para usuário de outro negócio devolve `success = false` sem excluir.
- **Status: 🧪**

## UC-USUA-05 · Não excluir quem tem venda/OS no nome · `[T0]`
- **Fonte:** decisão [W] 2026-10-07 (D-USU-NOME, `sistema/playbook/_DECISOES-W-2026-10-07.md`): conta como
  "no nome" quem criou a venda/OS, o vendedor da venda e o comissionado. Colunas do schema:
  `transactions.created_by`, `transactions.res_waiter_id`, `transactions.commission_agent` (vendas, `type = sell`)
  e `repair_job_sheets.created_by` (OS).
- **Aceite:** Dado um usuário meu que criou uma venda, ou é o vendedor dela, ou o comissionado, ou criou uma
  OS · Quando peço para excluí-lo · Então a resposta é 422 com `success = false` e o motivo em PT-BR com a
  contagem ("1 venda", "2 vendas", "1 OS") · E ele não é excluído · E sem nenhum vínculo a exclusão acontece ·
  E venda de outro negócio que cita o usuário não bloqueia (só conta o negócio da sessão).
- **Teste:** [`UsuariosExclusaoVinculoTest.php`](../../../../tests/Feature/Users/UsuariosExclusaoVinculoTest.php), lane `acessos-pest.yml`.
- **Status: 🧪**

## UC-USR-11 · Cadastrar, editar e ver a ficha no drawer · `[T0]`
- **Fonte:** [W] 2026-12-01 — "confira o editar e o botão novo usuário… no drawer… pode remover o blade e fazer tudo novo".
- **Aceite:** Dado o drawer de cadastro · Quando preencho nome, e-mail, função, login e senha · Então o usuário
  é gravado no meu negócio, com a extensão no usuário, senha com hash, comissão em ponto ou vírgula e todas as
  lojas · E sem nome, com e-mail já usado ou com login sem senha a resposta é 422 com o motivo e nada é gravado ·
  E ao editar, o drawer traz os dados no formato do formulário · E mandar só a situação desativa sem zerar
  login, senha, comissão, contatos nem função · E ninguém desativa a própria conta · E a ficha traz desde, lojas,
  vendas/OS no nome e a atividade · E usuário de outro negócio responde 404 em edit, ficha e update.
- **Status: 🧪**

## UC-USR-12 · Incluir ou desligar muitas pessoas por planilha · `[T0]`
- **Aceite:** Dado uma planilha com pessoas · Quando confiro · Então cada linha diz se vai dar certo e por quê, e nada é
  gravado · E ao gravar, cada linha passa pelas regras do cadastro (função, e-mail, limite do plano, último
  administrador), as boas entram e as ruins ficam de fora com o motivo · E função e pessoa de outro negócio não são achadas.
- **Status: 🧪**

## UC-USR-13 · A pessoa cria a própria senha por um link · `[T0]`
- **Aceite:** Dado uma pessoa com login · Quando gero o link · Então quem abre cria a senha e entra pelo login · E o link
  vale 7 dias e uma vez, não abre alterado, não sai para pessoa de outro negócio nem para quem eu não posso alterar · E
  posso mandar o convite por e-mail para a própria pessoa, e o envio fica na auditoria.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)
- [BACKLOG] Na tela, trocar o botão de excluir pelo motivo e oferecer desativar quando houver venda/OS no
  nome (D5, [W] 2026-08-19) — hoje a tela mostra o `msg` da recusa no aviso, depois do clique.
- [BACKLOG] Mandar o link do convite por e-mail pelo sistema — hoje quem administra copia e envia.

## Trilha do tempo
- 2026-10-07 · [CL] criado com a thread `sistema/playbook/01`.
- 2026-10-09 · [CL] UC-USUA-05 com a thread `sistema/playbook/10` (guarda de exclusão no `destroy()`).
- 2026-12-01 · [CL] UC-USUA-01 reescrito e UC-USR-11 com a thread `sistema/playbook/11` (Blades removidas, drawer de cadastro/edição/ficha).
- 2026-12-24 · [CL] UC-USR-12 (planilha de pessoas) e UC-USR-13 (link para criar a senha).
