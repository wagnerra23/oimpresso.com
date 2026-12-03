// Site/CadastroVivaFibro — "Criar conta" da associação no VivaFibro (PR C1 · ADR 0476 · C1-01/02/08/12).
// Mesma pele da entrada VivaFibro (public/uniafibro/login-vivafibro.css): a associação nunca vê a marca oimpresso.
// Preços chegam do servidor (config/vivafibro.php, fonte única) e são formatados aqui; nenhum valor fixo nesta tela.
import { type FormEvent } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Checkbox } from '@/Components/ui/checkbox';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';

interface Faixa { ate: number; mensal: number; anual: number }
interface Plano { chave: string; nome: string; faixas: Faixa[] }
interface Documento { chave: string; titulo: string; versao: string; url: string }
interface Props { planos: Plano[]; trialDias: number; mesesAnual: number; documentos: Documento[] }

const brl = (v: number) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 }).format(v);

export default function CadastroVivaFibro({ planos, trialDias, mesesAnual, documentos }: Props) {
  const { props } = usePage<{ flash?: { error?: unknown } }>();
  const alerta = typeof props.flash?.error === 'string' ? props.flash.error : null;
  const aceitar = documentos.filter((d) => d.chave !== 'ripd');
  const ripd = documentos.find((d) => d.chave === 'ripd');
  const form = useForm({
    associacao: '', cnpj: '', cidade: '', uf: '', nome: '', email: '', usuario: '', senha: '',
    plano: planos[0]?.chave ?? 'associacao', ciclo: 'mensal',
    aceites: Object.fromEntries(aceitar.map((d) => [d.chave, false])) as Record<string, boolean>,
  });
  const erros = form.errors as Record<string, string | undefined>;

  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/cadastro/vivafibro', { preserveScroll: true, onFinish: () => form.reset('senha') });
  };

  const campo = (id: keyof typeof form.data, rotulo: string, extra: { type?: string; autoComplete?: string; maxLength?: number } = {}) => (
    <div className="vfl-campo">
      <label htmlFor={`vfc-${id}`}>{rotulo}</label>
      <div className="vfl-input">
        <input id={`vfc-${id}`} name={id} type={extra.type ?? 'text'} autoComplete={extra.autoComplete} maxLength={extra.maxLength}
          value={form.data[id] as string} aria-invalid={erros[id] ? true : undefined}
          onChange={(e) => form.setData(id, e.target.value as never)} />
      </div>
      {erros[id] && <p className="vfl-erro">{erros[id]}</p>}
    </div>
  );

  return (
    <>
      <Head title="Criar conta">
        <link rel="stylesheet" href="/uniafibro/login-vivafibro.css" />
        <link rel="stylesheet" href="/uniafibro/cadastro-vivafibro.css" />
        <link rel="icon" type="image/png" href="/uniafibro/vivafibro-favicon.png" />
      </Head>
      <div className="vfl">
        <aside className="vfl-arte" aria-hidden="true">
          <img className="vfl-logo" src="/uniafibro/vivafibro-logo-negativa.svg" alt="" />
          <div className="vfl-msg">
            <h2>{trialDias} dias grátis, sem cartão.</h2>
            <p>Crie a conta da sua associação agora. Se não seguir, você continua lendo tudo; nenhuma leitura ou exportação que a plataforma oferece é bloqueada.</p>
            <ul className="vfl-lista">
              <li><i />Cada associação tem o seu espaço, separado das outras</li>
              <li><i />Registros da equipe de cuidado cifrados no banco (listados no item 'Textos cifrados' do relatório de impacto)</li>
              <li><i />Sem fidelidade: cancele quando quiser</li>
            </ul>
          </div>
          <p className="vfl-rodape">VivaFibro é uma plataforma da WR Sistemas.</p>
        </aside>
        <main className="vfl-form">
          <div className="vfl-caixa vfc-caixa">
            <div className="vfl-topo">
              <img src="/uniafibro/vivafibro-logo.svg" alt="VivaFibro" />
              <a href="/entrar/vivafibro">Já tenho conta</a>
            </div>
            <h1>Criar conta da associação</h1>
            <p className="vfl-sub">Teste grátis por {trialDias} dias. Ao fim do teste, a assinatura começa no plano escolhido; para não continuar, peça o cancelamento antes do fim do teste e nada é cobrado (cancelada no teste, a conta fica em só leitura na hora).</p>
            {alerta && <p className="vfl-alerta" role="alert">{alerta}</p>}
            <form onSubmit={enviar} noValidate>
              <fieldset className="vfc-grupo">
                <legend>A associação</legend>
                {campo('associacao', 'Nome da associação', { maxLength: 191 })}
                {campo('cnpj', 'CNPJ', { maxLength: 18 })}
                <div className="vfc-dupla">
                  {campo('cidade', 'Cidade', { maxLength: 120 })}
                  {campo('uf', 'UF', { maxLength: 2 })}
                </div>
              </fieldset>
              <fieldset className="vfc-grupo">
                <legend>Quem vai administrar</legend>
                {campo('nome', 'Seu nome', { autoComplete: 'name', maxLength: 120 })}
                {campo('email', 'E-mail', { type: 'email', autoComplete: 'email', maxLength: 191 })}
                {campo('usuario', 'Usuário para entrar', { autoComplete: 'username', maxLength: 60 })}
                {campo('senha', 'Senha (mínimo 8 caracteres)', { type: 'password', autoComplete: 'new-password', maxLength: 120 })}
              </fieldset>
              <fieldset className="vfc-grupo">
                <legend>Plano depois do teste</legend>
                <RadioGroup className="vfc-planos" aria-label="Plano" value={form.data.plano} onValueChange={(v) => form.setData('plano', v)}>
                  {planos.map((p) => (
                    <label key={p.chave} htmlFor={`vfc-plano-${p.chave}`} className="vfc-plano" data-ativo={form.data.plano === p.chave || undefined}>
                      <RadioGroupItem id={`vfc-plano-${p.chave}`} value={p.chave} className="vfc-radio" />
                      <strong>{p.nome}</strong>
                      <span>a partir de {brl(p.faixas[0]?.mensal ?? 0)}/mês</span>
                      <small>{p.faixas.map((f) => `até ${f.ate} ativos: ${brl(f.mensal)}`).join(' · ')}</small>
                    </label>
                  ))}
                </RadioGroup>
                <RadioGroup className="vfc-ciclo" aria-label="Ciclo" value={form.data.ciclo} onValueChange={(v) => form.setData('ciclo', v)}>
                  <label htmlFor="vfc-ciclo-mensal"><RadioGroupItem id="vfc-ciclo-mensal" value="mensal" /> Mensal</label>
                  <label htmlFor="vfc-ciclo-anual"><RadioGroupItem id="vfc-ciclo-anual" value="anual" /> Anual (paga {mesesAnual} meses)</label>
                </RadioGroup>
                <p className="vfc-nota">O preço segue o número de associados ativos e muda de faixa no ciclo seguinte. Sem fidelidade.</p>
              </fieldset>
              <fieldset className="vfc-grupo">
                <legend>Documentos</legend>
                {aceitar.map((d) => (
                  <label key={d.chave} className="vfl-lembrar vfc-aceite" htmlFor={`vfc-aceite-${d.chave}`}>
                    <Checkbox id={`vfc-aceite-${d.chave}`} className="vfl-check" checked={form.data.aceites[d.chave] === true}
                      onCheckedChange={(v) => form.setData('aceites', { ...form.data.aceites, [d.chave]: v === true })} />
                    <span>Li e aceito: <a className="vfl-link" href={d.url} target="_blank" rel="noopener">{d.titulo}</a> (versão {d.versao})</span>
                  </label>
                ))}
                {erros.aceites && <p className="vfl-erro">{erros.aceites}</p>}
                {ripd && <p className="vfc-nota">A associação é a controladora dos dados; a plataforma é a operadora. Veja o <a className="vfl-link" href={ripd.url} target="_blank" rel="noopener">{ripd.titulo}</a>.</p>}
              </fieldset>
              <button className="vfl-botao" type="submit" disabled={form.processing}>{form.processing ? 'Criando…' : 'Criar conta e começar o teste'}</button>
            </form>
          </div>
        </main>
      </div>
    </>
  );
}
