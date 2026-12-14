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
import { Input } from '@/Components/ui/input';
import { FieldError } from '@/Components/ui/field-state';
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

  // Período ao contrário é avisado antes de enviar (o servidor continua validando).
  const periodoInvertido = inicio !== '' && fim !== '' && inicio > fim;

  async function confirmar() {
    if (periodoInvertido) {
      setErros({ periodo_fim: 'A data "Até" precisa ser depois de "Dados desde".' });
      return;
    }
    setEnviando(true);
    setErros({});
    const corpo = { codigo, finalidade, tipos, periodo_inicio: inicio || null, periodo_fim: fim || null, validade, valido_ate: ate || null, aceito };
    try {
      const r = await enviar('POST', `/fisio/p/${props.token}/envio`, corpo);
      if (r.status === 201) setFeito(true);
      else setErros(r.status === 422 ? errosDe(r.json) : { geral: 'Não foi possível registrar agora. Tente de novo.' });
    } catch {
      setErros({ geral: 'Sem conexão. Confira a internet e tente de novo: nada foi registrado.' });
    } finally {
      setEnviando(false);
    }
  }

  // Erros que não têm campo próprio na tela aparecem junto do geral.
  const CAMPOS = ['codigo', 'finalidade', 'tipos', 'periodo_inicio', 'periodo_fim', 'valido_ate', 'aceito', 'geral'];
  const outros = Object.entries(erros).filter(([k]) => !CAMPOS.includes(k) && !k.startsWith('tipos.')).map(([, v]) => v);
  const erroTipos = erros.tipos ?? Object.entries(erros).find(([k]) => k.startsWith('tipos.'))?.[1];
  const ligar = (campo: string, id: string) => ({
    'aria-invalid': erros[campo] ? true : undefined,
    'aria-describedby': erros[campo] ? id : undefined,
  });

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
                <Input id="np-codigo" className="h-11 uppercase" value={codigo} maxLength={20}
                  autoComplete="off" onChange={(e) => setCodigo(e.target.value)} {...ligar('codigo', 'np-codigo-erro')} />
              </label>
              <FieldError id="np-codigo-erro">{erros.codigo}</FieldError>
              <div className="flex flex-col gap-1 text-sm">
                <label htmlFor="np-finalidade" className="font-medium">Para quê</label>
                <Select value={finalidade} onValueChange={setFinalidade}>
                  <SelectTrigger id="np-finalidade" className="h-11" {...ligar('finalidade', 'np-finalidade-erro')}><SelectValue /></SelectTrigger>
                  <SelectContent>
                    {props.finalidades.map((f) => <SelectItem key={f} value={f}>{NOME_FINALIDADE[f] ?? f}</SelectItem>)}
                  </SelectContent>
                </Select>
                <FieldError id="np-finalidade-erro">{erros.finalidade}</FieldError>
              </div>
              <fieldset className="flex flex-col gap-2 text-sm">
                <legend className="font-medium">O que enviar (seus dados de identificação vão sempre)</legend>
                {props.tipos.map((t) => (
                  <label key={t} htmlFor={`np-tipo-${t}`} className="flex items-center gap-2">
                    <Checkbox id={`np-tipo-${t}`} checked={tipos.includes(t)} onCheckedChange={() => alternar(t)} /> {NOME_TIPO[t] ?? t}
                  </label>
                ))}
                {tipos.length === 0 && !erroTipos && <p className="text-xs text-muted-foreground">Marque pelo menos um item para autorizar.</p>}
                <FieldError>{erroTipos}</FieldError>
              </fieldset>
              <div className="grid grid-cols-2 gap-2 text-sm">
                <label htmlFor="np-inicio" className="flex flex-col gap-1">Dados desde (opcional)
                  <Input id="np-inicio" type="date" className="h-11" value={inicio} onChange={(e) => setInicio(e.target.value)} {...ligar('periodo_inicio', 'np-inicio-erro')} /></label>
                <label htmlFor="np-fim" className="flex flex-col gap-1">Até (opcional)
                  <Input id="np-fim" type="date" className="h-11" value={fim} min={inicio || undefined} onChange={(e) => setFim(e.target.value)}
                    aria-invalid={erros.periodo_fim || periodoInvertido ? true : undefined} aria-describedby={erros.periodo_fim || periodoInvertido ? 'np-fim-erro' : undefined} /></label>
                <FieldError id="np-inicio-erro" className="col-span-2">{erros.periodo_inicio}</FieldError>
                <FieldError id="np-fim-erro" className="col-span-2">{erros.periodo_fim ?? (periodoInvertido ? 'A data "Até" precisa ser depois de "Dados desde".' : undefined)}</FieldError>
              </div>
              <fieldset className="flex flex-col gap-2 text-sm">
                <legend className="font-medium">Por quanto tempo</legend>
                <RadioGroup value={validade} onValueChange={(v) => setValidade(v === 'continuo' ? 'continuo' : 'uma_vez')}>
                  <label htmlFor="np-uma-vez" className="flex items-center gap-2"><RadioGroupItem id="np-uma-vez" value="uma_vez" /> Uma vez só</label>
                  <label htmlFor="np-continuo" className="flex items-center gap-2"><RadioGroupItem id="np-continuo" value="continuo" /> Também os próximos, até uma data</label>
                </RadioGroup>
                {validade === 'continuo' && (
                  <label htmlFor="np-ate" className="flex flex-col gap-1">Até
                    <Input id="np-ate" type="date" className="h-11" value={ate} onChange={(e) => setAte(e.target.value)} {...ligar('valido_ate', 'np-ate-erro')} /></label>
                )}
                <FieldError id="np-ate-erro">{erros.valido_ate}</FieldError>
              </fieldset>
              <p data-contract="fisio-envio-texto" className="rounded-lg border bg-card p-3 text-sm">{props.texto}</p>
              <label htmlFor="np-aceito" className="flex items-start gap-2 text-sm">
                <Checkbox id="np-aceito" className="mt-1" checked={aceito} onCheckedChange={(v) => setAceito(v === true)} />
                Li e autorizo (texto {props.texto_versao})
              </label>
              <FieldError>{erros.aceito}</FieldError>
              <FieldError>{[erros.geral, ...outros].filter(Boolean).join(' ') || undefined}</FieldError>
              <Button type="submit" size="lg" className="min-h-11" disabled={enviando || !aceito || codigo.trim() === '' || tipos.length === 0}>
                <Send className="size-4" aria-hidden="true" /> {enviando ? 'Registrando…' : 'Autorizar o envio'}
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
