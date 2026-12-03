// Site/LoginVivaFibro — entrada com a marca VivaFibro em vivafibro.com.br (US-ASSOC-017 · [W] 2026-12-02).
// Mesma autenticação do sistema (POST /login); só a pele muda: a associação nunca vê a marca oimpresso.
// Estilo em public/uniafibro/login-vivafibro.css, idêntico à prévia aprovada (nota acima de 9,75).
import { useState, type FormEvent } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Checkbox } from '@/Components/ui/checkbox';

const WHATSAPP = 'https://wa.me/5548999872822?text=Ol%C3%A1%21%20Quero%20conhecer%20a%20VivaFibro%20para%20a%20minha%20associa%C3%A7%C3%A3o.';

interface Flash { success?: 0 | 1; msg?: string }

export default function LoginVivaFibro() {
  const { props } = usePage<{ status?: Flash | string; flash?: { success?: unknown; error?: unknown } }>();
  const flash = props.status;
  const compartilhado = props.flash ?? {};
  const alerta = (typeof flash === 'object' && flash && flash.success === 0 ? flash.msg ?? null : null)
    ?? (typeof compartilhado.error === 'string' ? compartilhado.error : null);
  // Conta recém-criada pelo cadastro (PR C1): a mesma faixa de aviso, em tom de sucesso.
  // O ->with('status', [success=>1, msg]) chega pelo flash compartilhado (HandleInertiaRequests).
  const sucesso = typeof compartilhado.success === 'string' ? compartilhado.success : null;
  const form = useForm({ username: '', password: '', remember: true });
  const [verSenha, setVerSenha] = useState(false);

  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/login', { preserveScroll: true, onFinish: () => form.reset('password') });
  };

  return (
    <>
      <Head title="Entrar">
        <link rel="stylesheet" href="/uniafibro/login-vivafibro.css" />
        <link rel="icon" type="image/png" href="/uniafibro/vivafibro-favicon.png" />
      </Head>
      <div className="vfl">
        <aside className="vfl-arte" aria-hidden="true">
          <img className="vfl-logo" src="/uniafibro/vivafibro-logo-negativa.svg" alt="" />
          <div className="vfl-msg">
            <h2>Sua associação, organizada num só lugar.</h2>
            <p>Associados, documentos, leis e verbas da associação, com o cuidado que cada pessoa com fibromialgia merece.</p>
            <ul className="vfl-lista">
              <li><i />Dossiê com as leis e as verbas da sua associação</li>
              <li><i />Documentos e certidões com aviso de vencimento</li>
              <li><i />Dados dos associados protegidos pela LGPD</li>
            </ul>
          </div>
          <p className="vfl-rodape">VivaFibro é uma plataforma da WR Sistemas.</p>
        </aside>
        <main className="vfl-form">
          <div className="vfl-caixa">
            <div className="vfl-topo">
              <img src="/uniafibro/vivafibro-logo.svg" alt="VivaFibro" />
              <a href="/">Voltar ao site</a>
            </div>
            <h1>Entrar</h1>
            <p className="vfl-sub">Acesse o sistema da sua associação.</p>
            {alerta && <p className="vfl-alerta" role="alert">{alerta}</p>}
            {sucesso && <p className="vfl-alerta vfl-sucesso" role="status">{sucesso}</p>}
            <form onSubmit={enviar} noValidate>
              <div className="vfl-campo">
                <label htmlFor="vfl-usuario">Usuário</label>
                <div className="vfl-input">
                  <input id="vfl-usuario" autoComplete="username" value={form.data.username}
                    aria-invalid={form.errors.username ? true : undefined}
                    onChange={(e) => form.setData('username', e.target.value)} />
                </div>
                {form.errors.username && <p className="vfl-erro">{form.errors.username}</p>}
              </div>
              <div className="vfl-campo">
                <label htmlFor="vfl-senha">Senha</label>
                <div className="vfl-input">
                  <input id="vfl-senha" type={verSenha ? 'text' : 'password'} autoComplete="current-password" value={form.data.password}
                    aria-invalid={form.errors.password ? true : undefined}
                    onChange={(e) => form.setData('password', e.target.value)} />
                  <button type="button" className="vfl-olho" onClick={() => setVerSenha((v) => !v)} aria-pressed={verSenha}>
                    {verSenha ? 'Ocultar' : 'Mostrar'}
                  </button>
                </div>
                {form.errors.password && <p className="vfl-erro">{form.errors.password}</p>}
              </div>
              <div className="vfl-linha">
                <label className="vfl-lembrar" htmlFor="vfl-lembrar">
                  <Checkbox id="vfl-lembrar" className="vfl-check" checked={form.data.remember} onCheckedChange={(v) => form.setData('remember', v === true)} />
                  Manter conectado
                </label>
                <a className="vfl-link" href="/password/reset">Esqueci a senha</a>
              </div>
              <button className="vfl-botao" type="submit" disabled={form.processing}>{form.processing ? 'Entrando…' : 'Entrar'}</button>
            </form>
            <p className="vfl-ajuda">Sua associação ainda não usa? <a href="/cadastro/vivafibro">Comece o teste grátis</a> ou <a href={WHATSAPP} rel="noopener">fale com a gente</a></p>
          </div>
        </main>
      </div>
    </>
  );
}
