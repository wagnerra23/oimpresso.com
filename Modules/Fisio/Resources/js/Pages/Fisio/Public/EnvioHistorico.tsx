// @memcofre
//   tela: /fisio/p/{token}/envio
//   module: Fisio (usa Modules/NucleoPaciente)
//   stories: US-NP-005 (UC-FEH-01..05) · US-NP-009 (UC-FEH-06..09)
//   permissao: pública — link + PIN do portal, teleatendimento vigente, pacote nucleopaciente_module
//
// O paciente informa o código que a clínica de destino lhe deu e autoriza o envio do histórico
// (ADR 0459 D5). Só grava a autorização: o envio acontece depois (US-NP-007), e a tela diz isso.
// Mesmo tema do portal: cockpit.css + `.cockpit` com display:contents (ver Confirmacao.tsx).
import '../../../../../../../resources/css/cockpit.css';
import { Deferred, Head } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useTheme } from '@/Hooks/useTheme';
import { enviar, errosDe } from './_components/portal';
import { type Autorizacao, QuemRecebeu } from './_components/QuemRecebeu';

interface Props {
  token: string;
  texto: string;
  texto_versao: string;
  tipos: string[];
  finalidades: string[];
  autorizacoes?: Autorizacao[];
}

const NOME_TIPO: Record<string, string> = {
  Encounter: 'Atendimentos',
  Observation: 'Dor registrada',
  QuestionnaireResponse: 'Questionários',
};
const NOME_FINALIDADE: Record<string, string> = { cuidado: 'Continuar o tratamento', associacao: 'Associação de pacientes' };

export default function EnvioHistorico(props: Props) {
  const { effective } = useTheme();
  const [codigo, setCodigo] = useState('');
  const [finalidade, setFinalidade] = useState(props.finalidades[0] ?? '');
  const [tipos, setTipos] = useState<string[]>(props.tipos);
  const [inicio, setInicio] = useState('');
  const [fim, setFim] = useState('');
  const [validade, setValidade] = useState<'uma_vez' | 'continuo'>('uma_vez');
  const [ate, setAte] = useState('');
  const [aceito, setAceito] = useState(false);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [feito, setFeito] = useState(false);
  const [enviando, setEnviando] = useState(false);

  const alternar = (t: string) => setTipos((atual) => (atual.includes(t) ? atual.filter((x) => x !== t) : [...atual, t]));

  async function confirmar() {
    setEnviando(true);
    const corpo = { codigo, finalidade, tipos, periodo_inicio: inicio || null, periodo_fim: fim || null, validade, valido_ate: ate || null, aceito };
    const r = await enviar('POST', `/fisio/p/${props.token}/envio`, corpo);
    setEnviando(false);
    if (r.status === 201) setFeito(true);
    else setErros(r.status === 422 ? errosDe(r.json) : { geral: 'Não foi possível registrar agora. Tente de novo.' });
  }

  return (
    <div className="cockpit" data-theme={effective} style={{ display: 'contents' }}>
      <div className="flex min-h-dvh justify-center bg-background text-foreground" data-screen-label="Fisio · Enviar meu histórico">
        <Head title="Enviar meu histórico" />
        <main className="flex w-full max-w-md flex-col gap-4 px-4 pt-6 pb-4">
          <h1 className="text-lg font-semibold">Enviar meu histórico para outra clínica</h1>
          {feito ? (
            <p role="status" data-contract="fisio-envio-registrado" className="rounded-lg border bg-muted p-4 text-sm">
              Autorização registrada. Nada foi enviado ainda: o envio acontece depois, e a clínica que recebe precisa aceitar.
            </p>
          ) : (
            <form className="flex flex-col gap-4" onSubmit={(e) => { e.preventDefault(); void confirmar(); }}>
              <p className="rounded-lg border bg-muted p-3 text-sm">Nada é enviado nesta tela: aqui você só autoriza. O envio acontece depois.</p>
              <label htmlFor="np-codigo" className="flex flex-col gap-1 text-sm font-medium">
                Código que a clínica de destino lhe deu
                <input id="np-codigo" className="h-11 rounded-md border bg-card px-3 uppercase" value={codigo} maxLength={20}
                  autoComplete="off" onChange={(e) => setCodigo(e.target.value)} aria-describedby={erros.codigo ? 'np-codigo-erro' : undefined} />
              </label>
              {erros.codigo && <p id="np-codigo-erro" role="alert" className="text-sm text-destructive">{erros.codigo}</p>}
              <div className="flex flex-col gap-1 text-sm">
                <label htmlFor="np-finalidade" className="font-medium">Para quê</label>
                <Select value={finalidade} onValueChange={setFinalidade}>
                  <SelectTrigger id="np-finalidade" className="h-11"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    {props.finalidades.map((f) => <SelectItem key={f} value={f}>{NOME_FINALIDADE[f] ?? f}</SelectItem>)}
                  </SelectContent>
                </Select>
              </div>
              <fieldset className="flex flex-col gap-2 text-sm">
                <legend className="font-medium">O que enviar (seus dados de identificação vão sempre)</legend>
                {props.tipos.map((t) => (
                  <label key={t} htmlFor={`np-tipo-${t}`} className="flex items-center gap-2">
                    <Checkbox id={`np-tipo-${t}`} checked={tipos.includes(t)} onCheckedChange={() => alternar(t)} /> {NOME_TIPO[t] ?? t}
                  </label>
                ))}
              </fieldset>
              <div className="grid grid-cols-2 gap-2 text-sm">
                <label htmlFor="np-inicio" className="flex flex-col gap-1">Dados desde (opcional)
                  <input id="np-inicio" type="date" className="h-11 rounded-md border bg-card px-2" value={inicio} onChange={(e) => setInicio(e.target.value)} /></label>
                <label htmlFor="np-fim" className="flex flex-col gap-1">Até (opcional)
                  <input id="np-fim" type="date" className="h-11 rounded-md border bg-card px-2" value={fim} onChange={(e) => setFim(e.target.value)} /></label>
              </div>
              <fieldset className="flex flex-col gap-2 text-sm">
                <legend className="font-medium">Por quanto tempo</legend>
                <RadioGroup value={validade} onValueChange={(v) => setValidade(v === 'continuo' ? 'continuo' : 'uma_vez')}>
                  <label htmlFor="np-uma-vez" className="flex items-center gap-2"><RadioGroupItem id="np-uma-vez" value="uma_vez" /> Uma vez só</label>
                  <label htmlFor="np-continuo" className="flex items-center gap-2"><RadioGroupItem id="np-continuo" value="continuo" /> Também os próximos, até uma data</label>
                </RadioGroup>
                {validade === 'continuo' && (
                  <label htmlFor="np-ate" className="flex flex-col gap-1">Até
                    <input id="np-ate" type="date" className="h-11 rounded-md border bg-card px-2" value={ate} onChange={(e) => setAte(e.target.value)} /></label>
                )}
              </fieldset>
              <p data-contract="fisio-envio-texto" className="rounded-lg border bg-card p-3 text-sm">{props.texto}</p>
              <label htmlFor="np-aceito" className="flex items-start gap-2 text-sm">
                <Checkbox id="np-aceito" className="mt-1" checked={aceito} onCheckedChange={(v) => setAceito(v === true)} />
                Li e autorizo (texto {props.texto_versao})
              </label>
              {erros.geral && <p role="alert" className="text-sm text-destructive">{erros.geral}</p>}
              <Button type="submit" size="lg" className="min-h-11" disabled={enviando || !aceito || codigo.trim() === '' || tipos.length === 0}>
                <Send className="size-4" aria-hidden="true" /> Autorizar o envio
              </Button>
            </form>
          )}
          <Deferred data="autorizacoes" fallback={<p className="text-sm text-muted-foreground">Carregando quem recebeu seus dados…</p>}>
            <QuemRecebeu token={props.token} autorizacoes={props.autorizacoes ?? []} nomeTipo={NOME_TIPO} />
          </Deferred>
          <a className="self-center text-sm text-primary underline-offset-4 hover:underline" href={`/fisio/p/${props.token}`}>Voltar</a>
        </main>
      </div>
    </div>
  );
}
