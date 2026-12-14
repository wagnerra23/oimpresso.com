// @memcofre
//   tela: /fisio/consulta/{consulta}/escalas
//   module: Fisio
//   stories: US-FISIO-100 (UC-FESC-01..03) · E1-03
//   permissao: pública (sem login, sem PIN) — link assinado de um atendimento, vence no fim dele
//
// "Como você está?" antes da consulta (PR E1 · ADR 0478). Três perguntas de 0 a 10, um toque cada,
// com botões grandes (≥ 44 px) e as duas pontas escritas. Não mostra o que a pessoa respondeu antes
// nem nada clínico: só clínica, dia e hora. O software não interpreta os números (RDC 657/2022).
import '../../../../../../../resources/css/cockpit.css';
import { Head, router } from '@inertiajs/react';
import { Check, HeartPulse } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { useTheme } from '@/Hooks/useTheme';
import { cn } from '@/Lib/utils';
import { FieldError } from '@/Components/ui/field-state';
import { teclasRadio } from '../_components/teclasRadio';

export interface Escala { chave: string; rotulo: string; min: string; max: string }

export interface Props {
  clinica: string;
  quando: string;
  escalas: Escala[];
  situacao: 'aberta' | 'respondida' | 'encerrada' | 'sem_autorizacao';
  enviar: string;
}

const PERGUNTA: Record<string, string> = {
  dor: 'Quanta dor você sentiu nos últimos dias?',
  fadiga: 'Quanto cansaço você sentiu?',
  funcao: 'Quanto do que queria fazer você conseguiu?',
};

const MENSAGEM: Record<Exclude<Props['situacao'], 'aberta'>, { titulo: string; texto: string }> = {
  respondida: { titulo: 'Obrigado! Já chegou para a sua fisio.', texto: 'Ela vai ver antes de chamar você.' },
  encerrada: { titulo: 'Esta consulta já passou', texto: 'Na próxima, a clínica manda um link novo.' },
  sem_autorizacao: { titulo: 'Fale com a clínica', texto: 'Para responder por aqui, autorize o acompanhamento pelo app no link do seu programa.' },
};

export default function Escalas({ clinica, quando, escalas, situacao, enviar }: Props) {
  const { effective } = useTheme();
  const [valores, setValores] = useState<Record<string, number | null>>(() => Object.fromEntries(escalas.map((e) => [e.chave, null])));
  const [enviando, setEnviando] = useState(false);
  const completo = escalas.every((e) => valores[e.chave] !== null);
  const [falha, setFalha] = useState('');
  // Sem rede ou erro do servidor: avisa e mantém as respostas para tentar de novo.
  const mandar = () => {
    setEnviando(true);
    setFalha('');
    router.post(enviar, valores, {
      preserveScroll: true,
      preserveState: true,
      onFinish: () => setEnviando(false),
      onError: (erros) => setFalha(Object.values(erros)[0] ?? 'Não deu para enviar. Tente de novo.'),
      onNetworkError: () => { setFalha('Sem internet agora. Suas respostas continuam aqui: toque em enviar de novo.'); },
      onHttpException: () => { setFalha('Não deu para enviar agora. Suas respostas continuam aqui: tente de novo em instantes.'); },
    });
  };

  return (
    <div className="cockpit" data-theme={effective} style={{ display: 'contents' }}>
      <div className="flex min-h-dvh justify-center bg-background text-foreground" data-screen-label="Fisio · Como você está">
        <Head title="Como você está?" />
        <main className="flex w-full max-w-md flex-col gap-5 px-4 pt-6 pb-8">
          <div className="flex items-center gap-2 text-sm text-muted-foreground">
            <span className="flex size-8 items-center justify-center rounded-full bg-primary text-primary-foreground">
              <HeartPulse className="size-4" aria-hidden="true" />
            </span>
            <span className="font-medium">{clinica}</span>
          </div>

          {situacao !== 'aberta' ? (
            <section className="flex flex-col gap-2 rounded-lg border bg-card p-5" role="status" data-contract="escalas-fim">
              {situacao === 'respondida' && <Check className="size-8 text-success" aria-hidden="true" />}
              <h1 className="text-xl font-semibold">{MENSAGEM[situacao].titulo}</h1>
              <p className="text-base text-muted-foreground">{MENSAGEM[situacao].texto}</p>
            </section>
          ) : (
            <>
              <header className="flex flex-col gap-1">
                <h1 className="text-2xl font-semibold leading-tight">Como você está?</h1>
                <p className="text-base text-muted-foreground">Antes da sessão de {quando}. Três toques e pronto.</p>
              </header>
              {escalas.map((e, i) => (
                <fieldset key={e.chave} className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4" data-contract={`escala-${e.chave}`}>
                  <legend className="sr-only">{e.rotulo}</legend>
                  <p className="text-base font-medium"><span className="text-muted-foreground">{i + 1}/3 · </span>{PERGUNTA[e.chave] ?? e.rotulo}</p>
                  <div className="grid grid-cols-11 gap-1" role="radiogroup" aria-label={e.rotulo}>
                    {Array.from({ length: 11 }, (_, n) => (
                      <button key={n} type="button" role="radio" aria-checked={valores[e.chave] === n} aria-label={`${e.rotulo}: ${n}`}
                        tabIndex={valores[e.chave] === n || (valores[e.chave] === null && n === 0) ? 0 : -1} onKeyDown={teclasRadio}
                        onClick={() => setValores((v) => ({ ...v, [e.chave]: n }))}
                        className={cn('min-h-11 min-w-0 rounded-md border px-0 font-mono text-sm tabular-nums transition-colors sm:text-base',
                          valores[e.chave] === n ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-background hover:bg-muted')}>
                        {n}
                      </button>
                    ))}
                  </div>
                  <div className="flex justify-between text-sm text-muted-foreground"><span>0 · {e.min}</span><span>10 · {e.max}</span></div>
                </fieldset>
              ))}
              <FieldError>{falha || undefined}</FieldError>
              <Button size="lg" className="min-h-12 text-base" disabled={!completo || enviando} onClick={mandar}>
                {enviando ? 'Enviando…' : 'Enviar para a minha fisio'}
              </Button>
              <p className="text-xs text-muted-foreground">Só a sua clínica vê. Os números ajudam a conversa; quem avalia é a profissional.</p>
            </>
          )}
        </main>
      </div>
    </div>
  );
}
