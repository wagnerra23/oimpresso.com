// @memcofre
//   tela: /cadastro/profissional · /convite/profissional/{token}
//   module: Clinica
//   stories: US-CLIN-001 (UC-CLINCAD-01..05) · PR C4 (C4-01, C4-02, C4-12)
//   permissao: pública (sem login)
//
// "Sou profissional": o profissional cria a clínica grátis, pelo site ou pelo convite do paciente.
// Pele da entrada VivaFibro (public/uniafibro/login-vivafibro.css). Celular primeiro: uma coluna,
// campos de 52 px, letra de 16 px. Os planos pagos aparecem "em breve", sem preço e sem cobrança.
import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

interface Profissao { chave: string; rotulo: string; conselho: string }
interface Recurso { chave: string; titulo: string; ganho: string }
interface Planos {
  gratis: { nome: string; resumo: string; inclui: string[] };
  pagos: { chave: string; nome: string; resumo: string; em_breve: boolean; recursos: Recurso[] }[];
}
interface Convite { token: string; paciente: string; profissional: string; expira_em: string; permissoes: string[] }
interface Props {
  erro: 'convite_invalido' | null;
  convite: Convite | null;
  profissoes: Profissao[];
  planos: Planos;
}
interface Flash { success?: 0 | 1; msg?: string }

const UFS = 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO'.split(' ');
const dataBr = (iso: string) => iso.split('-').reverse().join('/');

function Campo({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: React.ReactNode }) {
  return (
    <div className="vfl-campo">
      <label htmlFor={id}>{rotulo}</label>
      <div className="vfl-input">{children}</div>
      {erro && <p className="vfl-erro" role="alert">{erro}</p>}
    </div>
  );
}

export default function SouProfissional({ erro, convite, profissoes, planos }: Props) {
  const { props } = usePage<{ status?: Flash | string; errors?: Record<string, string> }>();
  const alerta = typeof props.status === 'object' && props.status?.success === 0 ? props.status.msg ?? null : null;
  const form = useForm({
    nome: '', email: '', usuario: '', senha: '', profissao: profissoes[0]?.chave ?? '', numero: '', uf_conselho: 'SC',
    clinica: '', cidade: '', uf: 'SC', aceite: false, token: convite?.token ?? '',
  });
  const conselho = profissoes.find((p) => p.chave === form.data.profissao)?.conselho ?? 'conselho';
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/cadastro/profissional', { preserveScroll: true, onFinish: () => form.reset('senha') });
  };
  const e = form.errors as Record<string, string | undefined>;

  return (
    <>
      <Head title="Sou profissional">
        <link rel="stylesheet" href="/uniafibro/login-vivafibro.css" />
        <link rel="icon" type="image/png" href="/uniafibro/vivafibro-favicon.png" />
      </Head>
      <div className="vfl" data-screen-label="Clínica · Sou profissional">
        <aside className="vfl-arte" aria-hidden="true">
          <img className="vfl-logo" src="/uniafibro/vivafibro-logo-negativa.svg" alt="" />
          <div className="vfl-msg">
            <h2>Sua clínica, junto com a equipe do paciente.</h2>
            <p>Prontuário grátis, sem prazo. Você vê só o que o paciente liberar, e ele acompanha cada etapa.</p>
          </div>
          <p className="vfl-rodape">VivaFibro é uma plataforma da WR Sistemas.</p>
        </aside>
        <main className="vfl-form">
          <div className="vfl-caixa">
            <div className="vfl-topo">
              <img src="/uniafibro/vivafibro-logo.svg" alt="VivaFibro" />
              <a href="/entrar/vivafibro">Já tenho conta</a>
            </div>
            <h1>Sou profissional</h1>
            {erro === 'convite_invalido' ? (
              <p className="vfl-alerta" role="alert" data-contract="convite-invalido">
                Este convite não abre mais: ele já foi usado, venceu ou foi cancelado. Peça ao paciente um convite novo,
                ou crie a sua clínica pelo formulário abaixo.
              </p>
            ) : convite ? (
              <div className="vfl-sub" data-contract="convite">
                <p><strong>{convite.paciente}</strong> indicou você. Ao criar a conta, a clínica já nasce com {convite.paciente} e você vê:</p>
                <ul>{convite.permissoes.length ? convite.permissoes.map((p) => <li key={p}>{p}</li>) : <li>nada além do nome, até {convite.paciente} liberar</li>}</ul>
                <p>O convite vale até {dataBr(convite.expira_em)} e funciona uma vez.</p>
              </div>
            ) : (
              <p className="vfl-sub">Crie a sua clínica no plano Grátis. Leva 2 minutos.</p>
            )}
            {alerta && <p className="vfl-alerta" role="alert">{alerta}</p>}
            {e.convite && <p className="vfl-alerta" role="alert">{e.convite}</p>}
            <form onSubmit={enviar} noValidate data-contract="formulario">
              <Campo id="sp-nome" rotulo="Seu nome" erro={e.nome}>
                <input id="sp-nome" autoComplete="name" value={form.data.nome} onChange={(ev) => form.setData('nome', ev.target.value)} />
              </Campo>
              <Campo id="sp-profissao" rotulo="Profissão" erro={e.profissao}>
                <select id="sp-profissao" value={form.data.profissao} onChange={(ev) => form.setData('profissao', ev.target.value)}>
                  {profissoes.map((p) => <option key={p.chave} value={p.chave}>{p.rotulo}</option>)}
                </select>
              </Campo>
              <Campo id="sp-numero" rotulo={`Número no ${conselho}`} erro={e.numero}>
                <input id="sp-numero" inputMode="numeric" value={form.data.numero} onChange={(ev) => form.setData('numero', ev.target.value)} />
              </Campo>
              <Campo id="sp-ufc" rotulo={`UF do ${conselho}`} erro={e.uf_conselho}>
                <select id="sp-ufc" value={form.data.uf_conselho} onChange={(ev) => form.setData('uf_conselho', ev.target.value)}>
                  {UFS.map((u) => <option key={u}>{u}</option>)}
                </select>
              </Campo>
              <p className="vfl-sub">Conferimos o seu registro na consulta pública do conselho. Até lá, você lê, mas ainda não escreve no prontuário.</p>
              <Campo id="sp-clinica" rotulo="Nome da clínica ou consultório" erro={e.clinica}>
                <input id="sp-clinica" value={form.data.clinica} onChange={(ev) => form.setData('clinica', ev.target.value)} />
              </Campo>
              <Campo id="sp-cidade" rotulo="Cidade" erro={e.cidade}>
                <input id="sp-cidade" autoComplete="address-level2" value={form.data.cidade} onChange={(ev) => form.setData('cidade', ev.target.value)} />
              </Campo>
              <Campo id="sp-uf" rotulo="UF" erro={e.uf}>
                <select id="sp-uf" value={form.data.uf} onChange={(ev) => form.setData('uf', ev.target.value)}>
                  {UFS.map((u) => <option key={u}>{u}</option>)}
                </select>
              </Campo>
              <Campo id="sp-email" rotulo="E-mail" erro={e.email}>
                <input id="sp-email" type="email" autoComplete="email" value={form.data.email} onChange={(ev) => form.setData('email', ev.target.value)} />
              </Campo>
              <Campo id="sp-usuario" rotulo="Usuário para entrar" erro={e.usuario}>
                <input id="sp-usuario" autoComplete="username" value={form.data.usuario} onChange={(ev) => form.setData('usuario', ev.target.value)} />
              </Campo>
              <Campo id="sp-senha" rotulo="Senha (8 ou mais caracteres)" erro={e.senha}>
                <input id="sp-senha" type="password" autoComplete="new-password" value={form.data.senha} onChange={(ev) => form.setData('senha', ev.target.value)} />
              </Campo>
              <label className="vfl-lembrar" htmlFor="sp-aceite">
                <input id="sp-aceite" type="checkbox" checked={form.data.aceite} onChange={(ev) => form.setData('aceite', ev.target.checked)} />
                Li e aceito os termos de uso e a política de privacidade.
              </label>
              {e.aceite && <p className="vfl-erro" role="alert">{e.aceite}</p>}
              <button type="submit" className="vfl-botao" disabled={form.processing}>
                {form.processing ? 'Criando…' : convite ? 'Aceitar e criar minha clínica' : 'Criar minha clínica grátis'}
              </button>
            </form>
            <section aria-labelledby="sp-planos" data-contract="planos">
              <h2 id="sp-planos">Planos</h2>
              <p><strong>{planos.gratis.nome}</strong> — {planos.gratis.resumo}</p>
              <ul>{planos.gratis.inclui.map((i) => <li key={i}>{i}</li>)}</ul>
              {planos.pagos.map((p) => (
                <div key={p.chave} data-contract="plano-em-breve">
                  <p><strong>{p.nome}</strong> · em breve — {p.resumo}</p>
                  <ul>{p.recursos.map((r) => <li key={r.chave}>{r.titulo}</li>)}</ul>
                </div>
              ))}
            </section>
          </div>
        </main>
      </div>
    </>
  );
}