// @memcofre
//   tela: /associacoes/m/{token}/aposentadoria
//   module: Associacoes
//   stories: US-ASSOC-038 (UC-AMAPOS-01..06) · ADR 0486 D3
//   permissao: pública (sem login) — mesmo link + PIN da área do associado
//
// "Minha aposentadoria": quanto tempo falta pela lei da pessoa com deficiência (LC 142). Conta SÓ TEMPO,
// sobre o extrato do CNIS que o associado envia; mostra os três graus porque quem define o grau é a
// avaliação do INSS, e o resultado é ESTIMATIVA. Desenho aprovado no protótipo (AppAssociado.dc.html,
// telas "aposentadoria" e "aposSemCnis"). Celular primeiro, letra de 16 px, alvos de 44 px.
import { Head } from '@inertiajs/react';
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Check, ExternalLink, FileText, Info, Landmark, Trash2, Upload, Users } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { cn } from '@/Lib/utils';
import { useConfirmar } from '../_components/ConfirmarAcao';

type Campo = 'extrato' | 'sexo' | 'nascimento' | 'deficiencia_desde';
interface Grau { grau: 'grave' | 'moderada' | 'leve'; requisito_anos: number; requisito_meses: number; apurado_meses: number; falta_meses: number; atingido: boolean }
interface Conta {
  total_meses: number; com_deficiencia_meses: number; sem_deficiencia_meses: number; graus: Grau[];
  idade: { idade_minima: number; requisito_meses: number; apurado_meses: number; falta_meses: number; falta_anos_idade: number | null; atingido: boolean | null };
}
interface Estado {
  extrato: { lido_em: string | null; vinculos: number; pendencias: number; nao_lidas: number } | null;
  dados: { sexo: 'F' | 'M' | null; nascimento: string | null; deficiencia_desde: string | null };
  falta: Campo[];
  conta: Conta | null;
}
interface Props extends Estado { token: string; associacao: string | null }

const GRAU = { grave: 'Grave', moderada: 'Moderada', leve: 'Leve' } as const;
const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const MEU_INSS = 'https://meu.inss.gov.br';

const dataBr = (iso: string | null | undefined) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '—');
const mesAno = (iso: string) => `${MESES[Number(iso.slice(5, 7)) - 1] ?? ''} de ${iso.slice(0, 4)}`;
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

/** "8 anos e 7 meses", "3 anos", "5 meses". */
function tempo(meses: number): string {
  const a = Math.floor(meses / 12);
  const m = meses % 12;
  const ta = a === 1 ? '1 ano' : `${a} anos`;
  const tm = m === 1 ? '1 mês' : `${m} meses`;
  if (a === 0) return tm;
  return m === 0 ? ta : `${ta} e ${tm}`;
}

async function chamar(metodo: 'POST' | 'DELETE', url: string, corpo?: FormData | Record<string, unknown>) {
  const json = !(corpo instanceof FormData);
  const res = await fetch(url, {
    method: metodo,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', ...(json && corpo ? { 'Content-Type': 'application/json' } : {}) },
    body: corpo === undefined ? undefined : corpo instanceof FormData ? corpo : JSON.stringify(corpo),
  });
  const r = (await res.json().catch(() => ({}))) as Partial<Estado> & { message?: string; errors?: Record<string, string[]> };
  return { ok: res.ok, json: r, erro: r.errors ? Object.values(r.errors)[0]?.[0] : r.message };
}

function Moldura({ token, associacao, children }: { token: string; associacao: string | null; children: ReactNode }) {
  return (
    <div className="flex min-h-dvh justify-center bg-muted/40 text-foreground" data-screen-label="Associações · Minha aposentadoria">
      <Head title="Minha aposentadoria" />
      <main className="flex w-full max-w-md flex-col gap-5 px-4 pb-10">
        <div className="-mx-4 flex flex-col gap-3 rounded-b-lg bg-gradient-to-br from-primary to-primary/80 px-5 pb-5 pt-5 text-primary-foreground shadow-lg shadow-primary/20">
          <a href={`/associacoes/m/${token}#carteirinha`} className="-ml-2 flex min-h-11 w-fit items-center gap-2 rounded-lg px-2 text-base font-medium text-primary-foreground/90" data-contract="assoc-apos-voltar">
            <ArrowLeft className="size-5" aria-hidden="true" />Voltar
          </a>
          <span className="flex items-center gap-2 text-base text-primary-foreground/85"><Users className="size-4" aria-hidden="true" />{associacao || 'Minha associação'}</span>
          <h1 className="text-2xl font-semibold leading-tight">Minha aposentadoria</h1>
        </div>
        {children}
      </main>
    </div>
  );
}

function Cartao({ children, className, contrato }: { children: ReactNode; className?: string; contrato?: string }) {
  return <div className={cn('flex flex-col gap-4 rounded-lg bg-card p-5 shadow-md shadow-primary/5', className)} data-contract={contrato}>{children}</div>;
}

function Rodape({ icone, children }: { icone: ReactNode; children: ReactNode }) {
  return <div className="flex items-start gap-2.5 border-t border-border/70 pt-3.5 text-base text-muted-foreground">{icone}<span>{children}</span></div>;
}

/** Barra de progresso de um grau: o que já tem sobre o que a lei pede. */
function Barra({ rotulo, exige, falta, atual, max, atingido }: { rotulo: string; exige: string; falta: number; atual: number; max: number; atingido: boolean }) {
  const pct = max > 0 ? Math.round((atual / max) * 100) : 0;
  return (
    <div className="flex flex-col gap-2 border-b border-border/60 py-3.5 last:border-b-0">
      <div className="flex items-start justify-between gap-3">
        <span><strong className="block text-base">{rotulo}</strong><span className="text-base text-muted-foreground">{exige}</span></span>
        <span className={cn('text-right text-base font-semibold', atingido ? 'text-success-fg' : 'text-primary')}>
          {atingido ? 'Já tem o tempo' : `faltam ${tempo(falta)}`}
        </span>
      </div>
      <div className="h-1.5 overflow-hidden rounded-full bg-primary/10" role="progressbar" aria-label={rotulo} aria-valuemin={0} aria-valuemax={max} aria-valuenow={atual}
        aria-valuetext={atingido ? 'já tem o tempo' : `faltam ${tempo(falta)}`}>
        <i className={cn('block h-full rounded-full', atingido ? 'bg-success' : 'bg-primary/60')} style={{ width: `${pct}%` }} />
      </div>
    </div>
  );
}

function SemExtrato({ enviando, escolher }: { enviando: boolean; escolher: () => void }) {
  return (
    <Cartao contrato="assoc-apos-sem-extrato">
      <h2 className="text-lg font-semibold leading-snug">Para fazer a conta, o app precisa do seu extrato do INSS</h2>
      <ol className="flex flex-col gap-3 text-base">
        {['Entre no Meu INSS, pelo aplicativo ou pelo site.', 'Toque em "Extrato de contribuição (CNIS)".', 'Baixe o PDF e envie aqui.'].map((p, i) => (
          <li key={p} className="grid grid-cols-[28px_1fr] items-start gap-3">
            <span className="grid size-7 place-items-center rounded-full bg-primary/10 font-semibold text-primary">{i + 1}</span>
            <span className="pt-0.5">{p}</span>
          </li>
        ))}
      </ol>
      <Button asChild variant="outline" className="h-12 w-full text-base">
        <a href={MEU_INSS} target="_blank" rel="noopener noreferrer">Abrir o Meu INSS<ExternalLink className="size-4" aria-hidden="true" /></a>
      </Button>
      <Button type="button" className="h-12 w-full text-base" disabled={enviando} onClick={escolher} data-contract="assoc-apos-enviar">
        <Upload className="size-5" aria-hidden="true" />{enviando ? 'Lendo o extrato…' : 'Enviar o extrato'}
      </Button>
      <Rodape icone={<Check className="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" />}>
        O app lê o extrato só para esta conta e guarda só as datas dos vínculos, não o PDF. Você apaga quando quiser.
      </Rodape>
    </Cartao>
  );
}

function SobreVoce({ dados, salvando, salvar, cancelar }: {
  dados: Estado['dados']; salvando: boolean; salvar: (d: Estado['dados']) => void; cancelar?: () => void;
}) {
  const [f, setF] = useState({ sexo: dados.sexo, nascimento: dados.nascimento ?? '', desde: dados.deficiencia_desde?.slice(0, 7) ?? '' });
  const enviar = (ev: FormEvent) => {
    ev.preventDefault();
    salvar({ sexo: f.sexo, nascimento: f.nascimento || null, deficiencia_desde: f.desde || null });
  };
  return (
    <Cartao contrato="assoc-apos-dados">
      <form onSubmit={enviar} className="flex flex-col gap-4">
        <h2 className="text-lg font-semibold">Sobre você</h2>
        <fieldset className="flex flex-col gap-2">
          <legend className="mb-2 text-base font-medium">Para a lei, a conta é diferente para mulher e para homem</legend>
          <div className="grid grid-cols-2 gap-2" role="group" aria-label="Mulher ou homem">
            {([['F', 'Mulher'], ['M', 'Homem']] as const).map(([v, r]) => (
              <Button key={v} type="button" variant={f.sexo === v ? 'default' : 'outline'} aria-pressed={f.sexo === v} className="h-12 text-base" onClick={() => setF({ ...f, sexo: v })}>{r}</Button>
            ))}
          </div>
        </fieldset>
        <div className="flex flex-col gap-2">
          <Label htmlFor="apos-nasc" className="text-base">Data de nascimento</Label>
          <Input id="apos-nasc" type="date" className="h-12 text-base" value={f.nascimento} onChange={(e) => setF({ ...f, nascimento: e.target.value })} />
        </div>
        <div className="flex flex-col gap-2">
          <Label htmlFor="apos-desde" className="text-base">Tenho a deficiência desde</Label>
          <Input id="apos-desde" type="month" className="h-12 text-base" value={f.desde} onChange={(e) => setF({ ...f, desde: e.target.value })} aria-describedby="apos-desde-dica" />
          <span id="apos-desde-dica" className="text-base text-muted-foreground">Mês e ano. Pode ser aproximado: o INSS confirma na avaliação.</span>
        </div>
        <Button type="submit" className="h-12 w-full text-base" disabled={salvando}>{salvando ? 'Salvando…' : 'Salvar e ver a conta'}</Button>
        {cancelar && <Button type="button" variant="ghost" className="h-11 text-base" onClick={cancelar}>Cancelar</Button>}
      </form>
    </Cartao>
  );
}

function Resultado({ e, alterar }: { e: Estado & { conta: Conta }; alterar: () => void }) {
  const c = e.conta;
  const desde = e.dados.deficiencia_desde;
  return (
    <>
      <Cartao className="bg-primary/5 shadow-none" contrato="assoc-apos-total">
        <div className="flex items-center justify-between gap-2">
          <span className="text-base text-muted-foreground">Seu tempo de contribuição</span>
          <span className="rounded-full bg-card px-3 py-1 text-base font-semibold text-primary">Estimativa</span>
        </div>
        <p className="text-4xl font-bold leading-none tracking-tight text-primary">
          {tempo(c.total_meses)} <span className="block pt-2 text-lg font-medium text-muted-foreground">registrados no INSS</span>
        </p>
        <div className="flex flex-wrap gap-2">
          <span className="rounded-full bg-card px-3 py-1 text-base font-medium">{tempo(c.com_deficiencia_meses)} com deficiência</span>
          <span className="rounded-full bg-card px-3 py-1 text-base font-medium">{tempo(c.sem_deficiencia_meses)} sem deficiência</span>
        </div>
        <button type="button" onClick={alterar} className="flex min-h-12 items-center justify-between gap-3 border-t border-border/70 pt-3 text-left" data-contract="assoc-apos-alterar">
          <span><span className="block text-base text-muted-foreground">Tenho a deficiência desde</span><strong className="text-base">{desde ? mesAno(desde) : '—'}</strong></span>
          <span className="text-base font-semibold text-primary">Alterar ›</span>
        </button>
      </Cartao>

      <Cartao contrato="assoc-apos-falta">
        <div className="flex flex-col gap-1">
          <h2 className="text-lg font-semibold">Quanto falta</h2>
          <p className="text-base text-muted-foreground">
            Por grau de deficiência.{c.sem_deficiencia_meses > 0 && ` O tempo sem deficiência entra convertido, valendo um pouco menos, como manda a lei.`}
          </p>
        </div>
        <div>
          {c.graus.map((g) => (
            <Barra key={g.grau} rotulo={GRAU[g.grau]} exige={`exige ${g.requisito_anos} anos`} falta={g.falta_meses} atual={g.apurado_meses} max={g.requisito_meses} atingido={g.atingido} />
          ))}
          <Barra
            rotulo="Por idade"
            exige={`aos ${c.idade.idade_minima} anos, com 15 anos de contribuição com deficiência`}
            falta={c.idade.falta_meses}
            atual={c.idade.apurado_meses}
            max={c.idade.requisito_meses}
            atingido={c.idade.falta_meses === 0}
          />
        </div>
        {c.idade.falta_anos_idade !== null && c.idade.falta_anos_idade > 0 && (
          <p className="text-base text-muted-foreground">Pela idade, faltam também {c.idade.falta_anos_idade === 1 ? '1 ano' : `${c.idade.falta_anos_idade} anos`} para chegar aos {c.idade.idade_minima}.</p>
        )}
        <Rodape icone={<Landmark className="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" />}>
          É uma estimativa. O grau e a data da deficiência quem define é a avaliação do INSS, com perícia e assistente social. Por isso o app mostra os três.
        </Rodape>
      </Cartao>
    </>
  );
}

export default function MinhaAposentadoria({ token, associacao, ...inicial }: Props) {
  const [e, setE] = useState<Estado>(inicial);
  const [editando, setEditando] = useState(false);
  const [ocupado, setOcupado] = useState<null | 'extrato' | 'dados' | 'apagar'>(null);
  const [msg, setMsg] = useState<string | null>(null);
  const arquivo = useRef<HTMLInputElement>(null);
  const base = `/associacoes/m/${token}/aposentadoria`;

  const aplicar = (j: Partial<Estado>) => setE((o) => ({ ...o, ...j }));
  const enviarPdf = async (f: File | undefined) => {
    if (!f) return;
    setOcupado('extrato');
    setMsg(null);
    const fd = new FormData();
    fd.append('pdf', f);
    const r = await chamar('POST', `${base}/extrato`, fd);
    setOcupado(null);
    if (arquivo.current) arquivo.current.value = '';
    if (!r.ok) return setMsg(r.erro ?? 'Não deu para ler agora. Tente de novo.');
    aplicar(r.json);
    setMsg('Extrato lido.');
  };
  const salvar = async (d: Estado['dados']) => {
    setOcupado('dados');
    setMsg(null);
    const r = await chamar('POST', `${base}/dados`, d);
    setOcupado(null);
    if (!r.ok) return setMsg(r.erro ?? 'Não deu para salvar agora. Tente de novo.');
    aplicar(r.json);
    setEditando(false);
  };
  const [pedirConfirmacao, dialogoConfirmacao] = useConfirmar();
  const apagarDeVez = async () => {
    setOcupado('apagar');
    setMsg(null);
    const r = await chamar('DELETE', base);
    setOcupado(null);
    if (!r.ok) return setMsg(r.erro ?? 'Não deu para apagar agora. Tente de novo.');
    aplicar(r.json); setEditando(false); setMsg('Apagado.');
  };
  const apagar = () => pedirConfirmacao({
    titulo: 'Apagar o extrato e as datas?',
    descricao: 'Some o extrato e as datas que você informou para esta conta. Para fazer a conta de novo, é só mandar o extrato outra vez.',
    rotulo: 'Apagar',
    destrutiva: true,
    aoConfirmar: () => { void apagarDeVez(); },
  });

  const faltaDados = e.falta.some((c) => c !== 'extrato');
  const temAlgo = e.extrato !== null || e.dados.sexo !== null || e.dados.nascimento !== null || e.dados.deficiencia_desde !== null;

  return (
    <Moldura token={token} associacao={associacao}>
      {dialogoConfirmacao}
      <p className="flex items-start gap-3 rounded-lg bg-primary/5 p-4 text-base" data-contract="assoc-apos-intro">
        <Info className="mt-0.5 size-5 shrink-0 text-primary" aria-hidden="true" />
        <span>Conta só o tempo, pela lei da pessoa com deficiência (LC 142). O valor e o grau, o advogado e o INSS confirmam.</span>
      </p>

      <input ref={arquivo} type="file" accept="application/pdf,.pdf" className="sr-only" tabIndex={-1} aria-hidden="true" onChange={(ev) => enviarPdf(ev.target.files?.[0])} />

      {e.extrato === null && <SemExtrato enviando={ocupado === 'extrato'} escolher={() => arquivo.current?.click()} />}

      {(faltaDados || editando) && (
        <SobreVoce key={JSON.stringify(e.dados)} dados={e.dados} salvando={ocupado === 'dados'} salvar={salvar} cancelar={editando && !faltaDados ? () => setEditando(false) : undefined} />
      )}

      {e.conta && !editando && <Resultado e={e as Estado & { conta: Conta }} alterar={() => setEditando(true)} />}

      <p className="min-h-6 text-base" role="status" aria-live="polite">{msg}</p>

      {e.extrato && (
        <Cartao className="gap-3" contrato="assoc-apos-extrato">
          <div className="flex items-center gap-3">
            <span className="grid size-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><FileText className="size-5" aria-hidden="true" /></span>
            <span className="flex-1">
              <strong className="block text-base">Extrato do INSS (CNIS)</strong>
              <span className="text-base text-muted-foreground">Lido em {dataBr(e.extrato.lido_em)} · {e.extrato.vinculos} {e.extrato.vinculos === 1 ? 'vínculo' : 'vínculos'}</span>
            </span>
          </div>
          {(e.extrato.pendencias > 0 || e.extrato.nao_lidas > 0) && (
            <p className="rounded-lg bg-warning-soft p-3 text-base text-warning-fg">
              {e.extrato.pendencias > 0 && `${e.extrato.pendencias} ${e.extrato.pendencias === 1 ? 'vínculo tem' : 'vínculos têm'} pendência no INSS. `}
              {e.extrato.nao_lidas > 0 && `${e.extrato.nao_lidas} ${e.extrato.nao_lidas === 1 ? 'linha não foi lida' : 'linhas não foram lidas'}. `}
              O advogado ajuda a acertar.
            </p>
          )}
          <Button type="button" variant="outline" className="h-11 text-base" disabled={ocupado === 'extrato'} onClick={() => arquivo.current?.click()}>
            <Upload className="size-4" aria-hidden="true" />{ocupado === 'extrato' ? 'Lendo o extrato…' : 'Enviar um extrato mais novo'}
          </Button>
        </Cartao>
      )}

      <p className="text-base text-muted-foreground">
        Para o valor do benefício e o melhor caminho, fale com o advogado da sua associação. Só você vê esta conta: a associação não vê.
      </p>

      {temAlgo && (
        <Button type="button" variant="ghost" className="h-11 self-start text-base text-muted-foreground" disabled={ocupado === 'apagar'} onClick={apagar} data-contract="assoc-apos-apagar">
          <Trash2 className="size-4" aria-hidden="true" />Apagar meus dados desta conta
        </Button>
      )}
    </Moldura>
  );
}
